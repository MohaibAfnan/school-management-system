<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolClassSection;
use App\Queries\StudentDirectoryQuery;
use App\Support\GuardianIdentity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class BenchmarkStudentSearch extends Command
{
    protected $signature = 'students:benchmark {--students=100000} {--runs=5}';

    protected $description = 'Measure directory searches against synthetic records in an isolated temporary SQLite database';

    public function handle(StudentDirectoryQuery $directory): int
    {
        if (app()->isProduction()) {
            $this->error('Run this benchmark only in development.');

            return self::FAILURE;
        }
        $count = (int) $this->option('students');
        $runs = (int) $this->option('runs');
        if ($count < 1000 || $count > 200000 || $runs < 1 || $runs > 20) {
            $this->error('Use 1,000–200,000 students and 1–20 runs.');

            return self::FAILURE;
        }
        $original = config('database.default');
        $folder = storage_path('app/private');
        if (! is_dir($folder)) {
            mkdir($folder, 0755, true);
        }
        $path = tempnam($folder, 'student-benchmark-');
        config(['database.connections.benchmark' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true]]);

        try {
            DB::setDefaultConnection('benchmark');
            Artisan::call('migrate', ['--database' => 'benchmark', '--force' => true]);
            $this->info('Building isolated synthetic dataset; your school database is not used.');
            $school = School::create(['name' => 'Benchmark School', 'slug' => 'benchmark', 'email' => 'school@example.test', 'phone' => '00000000000', 'address' => 'Synthetic', 'city' => 'Quetta', 'province' => 'Balochistan', 'status' => 'active']);
            $year = AcademicYear::create(['school_id' => $school->id, 'name' => 'Benchmark year', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_current' => true]);
            $sections = [];
            for ($grade = 1; $grade <= 8; $grade++) {
                $class = SchoolClass::create(['school_id' => $school->id, 'name' => 'Grade '.$grade, 'code' => 'G'.$grade, 'sort_order' => $grade, 'is_active' => true]);
                foreach (['A', 'B'] as $name) {
                    $sections[] = SchoolClassSection::create(['school_class_id' => $class->id, 'name' => $name, 'is_active' => true]);
                }
            }
            $now = now()->toDateTimeString();
            $names = ['Ayan', 'Ayesha', 'Hamza', 'Zara', 'Hassan', 'Eman', 'Bilal', 'Fatima'];
            for ($offset = 0; $offset < $count; $offset += 500) {
                $students = $guardians = $links = $enrollments = [];
                for ($id = $offset + 1; $id <= min($count, $offset + 500); $id++) {
                    $guardianId = (int) ceil($id / 2);
                    $section = $sections[($id - 1) % count($sections)];
                    $students[] = ['id' => $id, 'school_id' => $school->id, 'first_name' => $names[$id % 8], 'last_name' => 'Khan', 'gender' => 'male', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
                    if ($id % 2 === 1) {
                        $guardians[] = ['id' => $guardianId, 'school_id' => $school->id, 'name' => 'Guardian'.sprintf('%06d', $guardianId), 'phone' => sprintf('%011d', $guardianId), 'email' => 'guardian'.$guardianId.'@example.test', 'cnic_lookup_hash' => GuardianIdentity::lookupHash(sprintf('%013d', $guardianId)), 'created_at' => $now, 'updated_at' => $now];
                    }
                    $links[] = ['school_id' => $school->id, 'student_id' => $id, 'guardian_id' => $guardianId, 'relationship' => 'Father', 'is_primary' => true, 'created_at' => $now, 'updated_at' => $now];
                    $enrollments[] = ['school_id' => $school->id, 'student_id' => $id, 'academic_year_id' => $year->id, 'school_class_section_id' => $section->id, 'roll_number' => sprintf('%06d', $id).'BENCH26', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
                }
                DB::transaction(function () use ($students, $guardians, $links, $enrollments) {
                    DB::table('students')->insert($students);
                    DB::table('guardians')->insert($guardians);
                    DB::table('student_guardians')->insert($links);
                    DB::table('student_enrollments')->insert($enrollments);
                });
                if (($offset + 500) % 25000 === 0) {
                    $this->info('Seeded '.min($count, $offset + 500).' students.');
                }
            }
            DB::statement('ANALYZE');
            $cases = ['directory' => [], 'name prefix' => ['search' => 'Ayan'], 'roll number' => ['search' => '000500BENCH26'],
                'guardian name' => ['search' => 'Guardian000123'], 'guardian email' => ['search' => 'guardian123@'],
                'guardian CNIC' => ['search' => '0000000000123'], 'no matches' => ['search' => 'MissingName'],
                'class and section' => ['class' => $sections[0]->school_class_id, 'section' => $sections[0]->id]];
            $results = [];
            foreach ($cases as $label => $filters) {
                $times = [];
                for ($run = 0; $run < $runs; $run++) {
                    DB::flushQueryLog();
                    DB::enableQueryLog();
                    $start = hrtime(true);
                    $page = $directory->forSchool($school->id, $filters)->paginate(15, ['*'], 'page', 1);
                    $page->toArray();
                    $times[] = (hrtime(true) - $start) / 1e6;
                    $queries = count(DB::getQueryLog());
                    DB::disableQueryLog();
                }
                sort($times);
                $results[] = ['case' => $label, 'matches' => $page->total(), 'median_ms' => round($times[(int) floor(count($times) / 2)], 2), 'max_ms' => round(max($times), 2), 'queries' => $queries];
                $this->line($label.': '.end($results)['median_ms'].' ms median');
            }
            $report = ['students' => $count, 'guardians' => (int) ceil($count / 2), 'runs' => $runs, 'database' => 'isolated SQLite', 'measured_at' => now()->toIso8601String(), 'results' => $results];
            file_put_contents($folder.'/student-benchmark-latest.json', json_encode($report, JSON_PRETTY_PRINT));
            $this->info('Report: '.$folder.'/student-benchmark-latest.json');

            return self::SUCCESS;
        } finally {
            DB::disconnect('benchmark');
            DB::purge('benchmark');
            DB::setDefaultConnection($original);
            if (is_file($path)) {
                unlink($path);
            }
            foreach (['-wal', '-shm', '-journal'] as $suffix) {
                if (is_file($path.$suffix)) {
                    unlink($path.$suffix);
                }
            }
        }
    }
}
