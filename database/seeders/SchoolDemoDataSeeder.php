<?php

namespace Database\Seeders;

use App\Models\ClassTeacherAssignment;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\TeachingAssignment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SchoolDemoDataSeeder extends Seeder
{
    public function run(?int $targetSchoolId = null): void
    {
        $schoolId = $targetSchoolId ?? env('DEMO_SCHOOL_ID');
        $school = $schoolId
            ? School::query()->findOrFail($schoolId)
            : School::query()->whereHas('users.schoolMemberships', fn ($query) => $query->where('role', 'school_admin')->where('is_active', true))->first();

        if (! $school) {
            throw new \RuntimeException('No school with a school admin was found. Set DEMO_SCHOOL_ID in .env and run this seeder again.');
        }

        DB::transaction(function () use ($school): void {
            $year = $school->academicYears()->where('is_current', true)->first()
                ?? $school->academicYears()->orderByDesc('start_date')->first();

            if (! $year) {
                $startYear = (int) now('Asia/Karachi')->format('n') >= 3 ? (int) now('Asia/Karachi')->format('Y') : (int) now('Asia/Karachi')->format('Y') - 1;
                $year = $school->academicYears()->create([
                    'name' => $startYear.'-'.($startYear + 1),
                    'start_date' => $startYear.'-03-01',
                    'end_date' => Carbon::create($startYear + 1, 3, 1)->subDay()->toDateString(),
                    'is_current' => true,
                ]);
            }

            $classDefinitions = [
                ['Nursery', 'NUR'],
                ['Grade 1', 'G1'], ['Grade 2', 'G2'], ['Grade 3', 'G3'], ['Grade 4', 'G4'],
                ['Grade 5', 'G5'], ['Grade 6', 'G6'], ['Grade 7', 'G7'], ['Grade 8', 'G8'],
            ];
            $classes = collect($classDefinitions)->map(function (array $definition, int $index) use ($school) {
                [$name, $code] = $definition;
                $class = $school->schoolClasses()->firstOrCreate(
                    ['code' => $code],
                    ['name' => $name, 'sort_order' => $index + 1, 'is_active' => true],
                );

                foreach (['A', 'B'] as $sectionName) {
                    $class->sections()->firstOrCreate(
                        ['name' => $sectionName],
                        ['capacity' => 30, 'is_active' => true],
                    );
                }

                return $class->load('sections');
            });

            $subjectDefinitions = [
                ['Mathematics', 'DEMO-MATH', 'core'],
                ['English', 'DEMO-ENG', 'core'],
                ['Urdu', 'DEMO-URD', 'core'],
                ['General Science', 'DEMO-SCI', 'core'],
                ['Social Studies', 'DEMO-SOC', 'core'],
                ['Islamiat', 'DEMO-ISL', 'core'],
                ['Computer Studies', 'DEMO-COMP', 'elective'],
                ['Art & Craft', 'DEMO-ART', 'other'],
            ];
            $subjects = collect($subjectDefinitions)->mapWithKeys(function (array $definition) use ($school) {
                [$name, $code, $type] = $definition;
                $subject = $school->subjects()->firstOrCreate(
                    ['code' => $code],
                    ['name' => $name, 'type' => $type, 'description' => 'Sample subject for demonstrating Eduminio features.', 'is_active' => true],
                );

                return [$code => $subject];
            });

            $teacherDefinitions = [
                ['Ayesha', 'Khan', 'Mathematics teacher', 'Mathematics'],
                ['Hamza', 'Ahmed', 'English teacher', 'Languages'],
                ['Zara', 'Baloch', 'Urdu teacher', 'Languages'],
                ['Bilal', 'Shah', 'Science teacher', 'Science'],
                ['Mariam', 'Ali', 'Social studies teacher', 'Humanities'],
                ['Usman', 'Raza', 'Islamiat teacher', 'Humanities'],
                ['Noor', 'Mengal', 'Computer teacher', 'Technology'],
                ['Daniyal', 'Kakar', 'Arts teacher', 'Arts'],
                ['Sana', 'Bugti', 'Primary teacher', 'Primary'],
            ];
            $teacherCategory = $school->staffCategories()->firstOrCreate(
                ['slug' => 'teacher'],
                ['name' => 'Teacher', 'is_teaching' => true],
            );
            $teachers = collect($teacherDefinitions)->map(function (array $definition, int $index) use ($school, $teacherCategory) {
                [$first, $last, $designation, $department] = $definition;

                return $school->staffProfiles()->firstOrCreate(
                    ['employee_number' => 'DEMO-T-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)],
                    [
                        'first_name' => $first,
                        'last_name' => $last,
                        'contact_email' => 'teacher'.($index + 1).'@demo.eduminio.test',
                        'phone' => '+92-300-555-'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                        'gender' => $index % 2 === 0 ? 'female' : 'male',
                        'staff_category_id' => $teacherCategory->id,
                        'designation' => $designation,
                        'department' => $department,
                        'hire_date' => '2024-08-01',
                        'qualifications' => 'Sample qualification for demonstration only.',
                        'status' => 'active',
                    ],
                );
            })->values();

            $subjectTeacherIndex = [
                'DEMO-MATH' => 0, 'DEMO-ENG' => 1, 'DEMO-URD' => 2, 'DEMO-SCI' => 3,
                'DEMO-SOC' => 4, 'DEMO-ISL' => 5, 'DEMO-COMP' => 6, 'DEMO-ART' => 7,
            ];
            $subjectCodesByGrade = [
                ['DEMO-MATH', 'DEMO-ENG', 'DEMO-URD', 'DEMO-ART'],
                ['DEMO-MATH', 'DEMO-ENG', 'DEMO-URD', 'DEMO-SCI', 'DEMO-ISL'],
                ['DEMO-MATH', 'DEMO-ENG', 'DEMO-URD', 'DEMO-SCI', 'DEMO-SOC', 'DEMO-ISL', 'DEMO-COMP'],
            ];

            foreach ($classes as $classIndex => $class) {
                $classTeacher = $teachers[$classIndex];
                $codes = $classIndex === 0 ? $subjectCodesByGrade[0] : ($classIndex <= 4 ? $subjectCodesByGrade[1] : $subjectCodesByGrade[2]);

                foreach ($class->sections as $section) {
                    ClassTeacherAssignment::query()->firstOrCreate(
                        ['academic_year_id' => $year->id, 'school_class_section_id' => $section->id],
                        ['school_id' => $school->id, 'teacher_profile_id' => $classTeacher->id],
                    );

                    foreach ($codes as $code) {
                        TeachingAssignment::query()->firstOrCreate(
                            ['academic_year_id' => $year->id, 'school_class_section_id' => $section->id, 'subject_id' => $subjects[$code]->id],
                            ['school_id' => $school->id, 'teacher_profile_id' => $teachers[$subjectTeacherIndex[$code]]->id],
                        );
                    }
                }
            }

            $studentNames = [
                ['Ali', 'Khan'], ['Ayesha', 'Baloch'], ['Hassan', 'Ahmed'], ['Fatima', 'Shah'],
                ['Bilal', 'Mengal'], ['Maryam', 'Raza'], ['Zain', 'Kakar'], ['Hira', 'Bugti'],
                ['Omar', 'Durrani'], ['Noor', 'Baloch'], ['Sara', 'Ahmed'], ['Hamza', 'Khan'],
                ['Zoya', 'Shah'], ['Danish', 'Raza'], ['Mina', 'Kakar'], ['Saad', 'Mengal'],
                ['Eman', 'Bugti'], ['Yousuf', 'Ahmed'],
            ];
            $schoolCode = mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $school->slug) ?: 'SCH');
            $yearCode = Carbon::parse($year->start_date)->format('y');

            foreach ($classes as $classIndex => $class) {
                $prefix = mb_strtoupper($schoolCode.$class->code).$yearCode;
                $sequence = 1;
                foreach ($class->sections as $sectionIndex => $section) {
                    for ($studentInSection = 0; $studentInSection < 2; $studentInSection++) {
                        [$firstName, $lastName] = $studentNames[($classIndex * 2 + $sectionIndex + $studentInSection) % count($studentNames)];
                        $rollNumber = str_pad((string) $sequence++, 2, '0', STR_PAD_LEFT).$prefix;
                        $placement = StudentEnrollment::query()->where('school_id', $school->id)
                            ->where('academic_year_id', $year->id)->where('roll_number', $rollNumber)->first();
                        if ($placement) {
                            continue;
                        }

                        $student = Student::query()->create([
                            'school_id' => $school->id,
                            'first_name' => $firstName,
                            'last_name' => $lastName,
                            'date_of_birth' => Carbon::parse($year->start_date)->subYears($classIndex === 0 ? 5 : 6 + $classIndex)->toDateString(),
                            'gender' => ($studentInSection + $classIndex) % 2 === 0 ? 'female' : 'male',
                            'admission_date' => $year->start_date,
                            'admission_type' => 'new',
                            'identification_number' => 'DEMO-'.$rollNumber,
                            'nationality' => 'Pakistani',
                            'status' => 'active',
                        ]);
                        StudentEnrollment::query()->create([
                            'school_id' => $school->id,
                            'student_id' => $student->id,
                            'academic_year_id' => $year->id,
                            'school_class_section_id' => $section->id,
                            'roll_number' => $rollNumber,
                            'status' => 'active',
                        ]);

                        $familyPhone = '+92-300-555-'.str_pad((string) (array_search($lastName, ['Khan', 'Baloch', 'Ahmed', 'Shah', 'Mengal', 'Bugti', 'Kakar', 'Raza'], true) + 1), 4, '0', STR_PAD_LEFT);
                        $guardian = Guardian::query()->firstOrCreate(
                            ['school_id' => $school->id, 'phone' => $familyPhone],
                            ['name' => 'Demo '.$lastName.' Family'],
                        );
                        DB::table('student_guardians')->updateOrInsert(
                            ['school_id' => $school->id, 'student_id' => $student->id, 'guardian_id' => $guardian->id],
                            ['relationship' => 'Parent', 'is_primary' => true, 'is_emergency_contact' => false, 'can_pick_up' => true,
                                'receives_notifications' => true, 'created_at' => now(), 'updated_at' => now()],
                        );
                    }
                }
            }
        });

        $this->command?->info("Demo data is ready for {$school->name}. Safe to run again; existing records are kept.");
    }
}
