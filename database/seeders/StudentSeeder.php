<?php

namespace Database\Seeders;

use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Support\StudentRollNumber;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StudentSeeder extends Seeder
{
    private const TARGET_COUNT = 100_000;

    private const BATCH_SIZE = 250;

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Student load-test data can only be generated outside production.');
        }

        // Set STUDENT_SEED_SCHOOL_ID in .env to target a specific school.
        $schoolId = config('student_seed.school_id');
        $school = $schoolId
            ? School::query()->findOrFail($schoolId)
            : School::query()->whereHas('users.schoolMemberships', fn ($query) => $query->where('role', 'school_admin')->where('is_active', true))->orderBy('id')->first()
                ?? School::query()->orderBy('id')->first();

        if (! $school) {
            throw new RuntimeException('No school exists yet. Create a school before seeding students.');
        }

        $academicYear = $school->academicYears()->where('is_current', true)->first()
            ?? $school->academicYears()->orderByDesc('start_date')->first();

        if (! $academicYear) {
            throw new RuntimeException("No academic year exists for {$school->name}. Create an academic year before seeding students.");
        }

        $classes = $school->schoolClasses()
            ->where('is_active', true)
            ->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('sort_order')
            ->get();

        $placements = $classes->flatMap(fn ($class) => $class->sections->map(fn ($section) => [
            'class_id' => $class->id,
            'section_id' => $section->id,
        ]))->values();

        if ($placements->isEmpty()) {
            throw new RuntimeException("No active class sections exist for {$school->name}. Add classes and sections before seeding students.");
        }

        // Use the same roll-number shape as admissions: sequence + school + class + year.
        $suffixesByClass = $classes->mapWithKeys(fn ($class) => [
            $class->id => StudentRollNumber::suffixFor($school, $class, $academicYear),
        ]);

        // Read one aggregate per class instead of loading every existing roll number into PHP.
        $nextSequenceByClass = $classes->mapWithKeys(function ($class) use ($school, $academicYear): array {
            return [$class->id => StudentRollNumber::lastSequenceFor($school, $class, $academicYear)];
        });

        $alreadySeeded = Student::query()
            ->where('school_id', $school->id)
            ->where('identification_number', 'like', 'EDUM-TEST-%')
            ->count();

        if ($alreadySeeded >= self::TARGET_COUNT) {
            $this->command?->info("The {$school->name} test dataset already contains 100,000 students; no rows were added.");

            return;
        }

        $remaining = self::TARGET_COUNT - $alreadySeeded;
        $inserted = 0;
        $placementIndex = 0;
        $timestamp = now();

        while ($inserted < $remaining) {
            $batchCount = min(self::BATCH_SIZE, $remaining - $inserted);
            $students = Student::factory()->count($batchCount)->make();
            $rows = [];
            $placementsForBatch = [];

            foreach ($students as $student) {
                $placement = $placements[$placementIndex % $placements->count()];
                $placementIndex++;
                $sequence = $nextSequenceByClass[$placement['class_id']] + 1;
                $nextSequenceByClass[$placement['class_id']] = $sequence;
                $rollSuffix = $suffixesByClass[$placement['class_id']];
                $testNumber = $alreadySeeded + $inserted + 1;

                $student->forceFill([
                    'school_id' => $school->id,
                    'user_id' => null,
                    'admission_date' => $academicYear->start_date->toDateString(),
                    'admission_type' => 'new',
                    'identification_number' => 'EDUM-TEST-'.str_pad((string) $testNumber, 6, '0', STR_PAD_LEFT),
                    'nationality' => 'Pakistani',
                    'status' => 'active',
                ]);

                $attributes = $student->getAttributes();
                unset($attributes['id']);
                $attributes['created_at'] = $timestamp;
                $attributes['updated_at'] = $timestamp;
                $rows[] = $attributes;
                $placementsForBatch[] = [
                    'identification_number' => $student->identification_number,
                    'school_class_section_id' => $placement['section_id'],
                    'roll_number' => str_pad((string) $sequence, 2, '0', STR_PAD_LEFT).$rollSuffix,
                ];

                $inserted++;
            }

            // Small transactions keep memory and database locks bounded.
            DB::transaction(function () use ($rows, $placementsForBatch, $school, $academicYear, $timestamp): void {
                DB::table('students')->insert($rows);
                $studentIds = DB::table('students')->where('school_id', $school->id)
                    ->whereIn('identification_number', collect($placementsForBatch)->pluck('identification_number'))
                    ->pluck('id', 'identification_number');
                if ($studentIds->count() !== count($placementsForBatch)) {
                    throw new RuntimeException('A generated student could not be linked to the enrollment batch. The transaction was rolled back.');
                }

                $enrollments = collect($placementsForBatch)->map(fn (array $placement): array => [
                    'school_id' => $school->id,
                    'student_id' => $studentIds[$placement['identification_number']],
                    'academic_year_id' => $academicYear->id,
                    'school_class_section_id' => $placement['school_class_section_id'],
                    'roll_number' => $placement['roll_number'],
                    'status' => 'active',
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])->all();
                DB::table('student_enrollments')->insert($enrollments);
            });

            if ($inserted % 10_000 === 0 || $inserted === $remaining) {
                $this->command?->info("Inserted {$inserted} of {$remaining} remaining test students.");
            }
        }

        $totalSeeded = $alreadySeeded + $inserted;
        $this->command?->info("Done. {$school->name} now has {$totalSeeded} generated test students.");
    }

}
