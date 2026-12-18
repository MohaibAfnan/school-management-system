<?php

namespace App\Console\Commands;

use App\Models\School;
use Database\Seeders\SchoolDemoActivitySeeder;
use Database\Seeders\SchoolDemoDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ResetSchoolDemoData extends Command
{
    protected $signature = 'school:reset-demo {school : School ID} {--force : Confirm replacement of this school academic data}';

    protected $description = 'Back up SQLite, replace one school academic records, and load complete demo data';

    public function handle(): int
    {
        if (! app()->environment('local', 'testing') || ! $this->option('force')) {
            $this->error('Only available in local/testing with --force.');

            return self::FAILURE;
        }
        $school = School::findOrFail((int) $this->argument('school'));
        $admin = $school->users()->whereHas('schoolMemberships', fn ($q) => $q->where('role', 'school_admin')->where('is_active', true))->first();
        if (! $admin) {
            throw new RuntimeException('The school needs an active administrator before seeding.');
        }
        $this->backup();

        DB::transaction(function () use ($school): void {
            $id = $school->id;
            $accountIds = DB::table('students')->where('school_id', $id)->whereNotNull('user_id')->pluck('user_id')
                ->merge(DB::table('school_staff_profiles')->where('school_id', $id)->whereNotNull('user_id')->pluck('user_id'))->unique()->all();
            foreach (['attendance_changes', 'result_changes', 'result_correction_requests', 'result_entries', 'result_candidates', 'result_grade_bands', 'result_assessments', 'result_exams',
                'staff_attendance_records', 'student_attendance_records', 'school_timetable_entries', 'school_timetable_requirements', 'school_timetable_periods', 'school_timetable_settings',
                'student_movements', 'class_teacher_assignments', 'teaching_assignments', 'school_staff_documents', 'student_guardians', 'student_enrollments',
                'students', 'guardians', 'school_staff_profiles', 'school_holidays', 'school_holiday_categories', 'subjects', 'school_class_sections',
                'school_classes', 'academic_years', 'school_staff_categories'] as $table) {
                DB::table($table)->where('school_id', $id)->delete();
            }
            foreach ($accountIds as $accountId) {
                if (DB::table('school_memberships')->where('user_id', $accountId)->whereNotIn('role', ['student', 'teacher'])->exists()) {
                    continue;
                }
                DB::table('school_memberships')->where('user_id', $accountId)->whereIn('role', ['student', 'teacher'])->delete();
                if (DB::table('school_memberships')->where('user_id', $accountId)->exists()) {
                    continue;
                }
                $email = DB::table('users')->where('id', $accountId)->value('email');
                DB::table('passkeys')->where('user_id', $accountId)->delete();
                DB::table('password_reset_tokens')->where('email', $email)->delete();
                DB::table('users')->where('id', $accountId)->where('school_id', $id)->delete();
            }
            app(SchoolDemoDataSeeder::class)->run($id);
            app(SchoolDemoActivitySeeder::class)->run($id);
        });
        if (DB::getDriverName() === 'sqlite' && DB::select('PRAGMA foreign_key_check')) {
            throw new RuntimeException('Foreign key check failed after demo reset. Restore the backup.');
        }
        $this->info("Demo workspace refreshed for {$school->name}. School admin, subscription and billing records were preserved.");

        return self::SUCCESS;
    }

    private function backup(): void
    {
        if (DB::getDriverName() !== 'sqlite' || DB::getDatabaseName() === ':memory:') {
            return;
        }
        $directory = storage_path('app/private/backups');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
            throw new RuntimeException('Unable to create backup directory.');
        }
        $destination = $directory.'/database-before-demo-reset-'.now()->format('Ymd-His').'.sqlite';
        DB::connection()->getPdo()->exec('VACUUM INTO '.DB::connection()->getPdo()->quote($destination));
        $this->info("Backup: $destination");
    }
}
