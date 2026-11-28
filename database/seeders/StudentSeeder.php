<?php

namespace Database\Seeders;

use App\Models\School;
use App\Models\Student;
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
            : School::query()->whereHas('users', fn ($query) => $query->where('role', 'school_admin'))->orderBy('id')->first()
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
        $schoolCode = $this->schoolCode($school->name);
        $yearCode = $academicYear->start_date->format('y');
        $prefixesByClass = $classes->mapWithKeys(fn ($class) => [
            $class->id => $schoolCode.mb_strtoupper($class->code).$yearCode,
        ]);

        // Continue each class sequence after any students already in this school.
        $nextSequenceByClass = $prefixesByClass->mapWithKeys(function (string $prefix, int|string $classId) use ($school): array {
            $lastSequence = Student::query()
                ->where('school_id', $school->id)
                ->where('admission_number', 'like', '%'.$prefix)
                ->pluck('admission_number')
                ->map(function (string $rollNumber) use ($prefix): int {
                    if (! str_ends_with($rollNumber, $prefix)) {
                        return 0;
                    }

                    $sequence = substr($rollNumber, 0, -strlen($prefix));

                    return ctype_digit($sequence) ? (int) $sequence : 0;
                })
                ->max() ?? 0;

            return [$classId => $lastSequence];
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

            foreach ($students as $student) {
                $placement = $placements[$placementIndex % $placements->count()];
                $placementIndex++;
                $sequence = $nextSequenceByClass[$placement['class_id']] + 1;
                $nextSequenceByClass[$placement['class_id']] = $sequence;
                $rollPrefix = $prefixesByClass[$placement['class_id']];
                $testNumber = $alreadySeeded + $inserted + 1;

                $student->forceFill([
                    'school_id' => $school->id,
                    'user_id' => null,
                    'admission_number' => str_pad((string) $sequence, 2, '0', STR_PAD_LEFT).$rollPrefix,
                    'student_email' => null,
                    'admission_date' => $academicYear->start_date->toDateString(),
                    'admission_type' => 'new',
                    'school_class_id' => $placement['class_id'],
                    'school_class_section_id' => $placement['section_id'],
                    'academic_year_id' => $academicYear->id,
                    'identification_number' => 'EDUM-TEST-'.str_pad((string) $testNumber, 6, '0', STR_PAD_LEFT),
                    'city' => $school->city,
                    'district' => $school->city,
                    'nationality' => 'Pakistani',
                    'status' => 'active',
                ]);

                $attributes = $student->getAttributes();
                unset($attributes['id']);
                $attributes['created_at'] = $timestamp;
                $attributes['updated_at'] = $timestamp;
                $rows[] = $attributes;

                $inserted++;
            }

            // Small transactions keep memory and database locks bounded.
            DB::transaction(fn () => DB::table('students')->insert($rows));

            if ($inserted % 10_000 === 0 || $inserted === $remaining) {
                $this->command?->info("Inserted {$inserted} of {$remaining} remaining test students.");
            }
        }

        $totalSeeded = $alreadySeeded + $inserted;
        $this->command?->info("Done. {$school->name} now has {$totalSeeded} generated test students.");
    }

    private function schoolCode(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $initials = count($words) === 1
            ? mb_substr($words[0], 0, 5)
            : collect($words)->map(fn (string $word) => mb_substr($word, 0, 1))->implode('');

        return mb_strtoupper(mb_substr($initials ?: mb_substr($name, 0, 3), 0, 5));
    }
}
