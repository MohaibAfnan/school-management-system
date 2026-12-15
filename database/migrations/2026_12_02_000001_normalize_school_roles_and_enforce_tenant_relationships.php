<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->assertExistingTenantLinks();
        $this->moveUserRolesToMemberships();
        $this->scopeClassSections();
        $this->scopeUserProfilesAndMemberships();
        $this->scopeStaffDocuments();
        $this->scopeAcademicRelationships();
        $this->scopeMovements();
    }

    private function assertExistingTenantLinks(): void
    {
        // Preserve any tenant user whose membership was not backfilled by an earlier deployment.
        DB::statement('INSERT INTO school_memberships (school_id, user_id, role, is_active, created_at, updated_at) SELECT u.school_id, u.id, u.role, u.is_active, u.created_at, u.updated_at FROM users u WHERE u.school_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM school_memberships m WHERE m.school_id = u.school_id AND m.user_id = u.id)');

        $checks = [
            'user memberships' => 'SELECT COUNT(*) AS amount FROM school_memberships m JOIN users u ON u.id = m.user_id WHERE u.school_id IS NULL OR m.school_id <> u.school_id',
            'student accounts' => 'SELECT COUNT(*) AS amount FROM students s JOIN users u ON u.id = s.user_id WHERE u.school_id IS NULL OR s.school_id <> u.school_id',
            'staff accounts' => 'SELECT COUNT(*) AS amount FROM school_staff_profiles p JOIN users u ON u.id = p.user_id WHERE u.school_id IS NULL OR p.school_id <> u.school_id',
            'class sections' => 'SELECT COUNT(*) AS amount FROM school_class_sections s JOIN school_classes c ON c.id = s.school_class_id WHERE s.school_id <> c.school_id',
            'teaching assignment years' => 'SELECT COUNT(*) AS amount FROM teaching_assignments a JOIN academic_years y ON y.id = a.academic_year_id WHERE a.school_id <> y.school_id',
            'teaching assignment sections' => 'SELECT COUNT(*) AS amount FROM teaching_assignments a JOIN school_class_sections s ON s.id = a.school_class_section_id WHERE a.school_id <> s.school_id',
            'teaching assignment subjects' => 'SELECT COUNT(*) AS amount FROM teaching_assignments a JOIN subjects s ON s.id = a.subject_id WHERE a.school_id <> s.school_id',
            'teaching assignment teachers' => 'SELECT COUNT(*) AS amount FROM teaching_assignments a JOIN school_staff_profiles p ON p.id = a.teacher_profile_id WHERE a.school_id <> p.school_id',
            'class teacher assignments' => 'SELECT COUNT(*) AS amount FROM class_teacher_assignments a JOIN academic_years y ON y.id = a.academic_year_id WHERE a.school_id <> y.school_id',
            'class teacher sections' => 'SELECT COUNT(*) AS amount FROM class_teacher_assignments a JOIN school_class_sections s ON s.id = a.school_class_section_id WHERE a.school_id <> s.school_id',
            'class teacher profiles' => 'SELECT COUNT(*) AS amount FROM class_teacher_assignments a JOIN school_staff_profiles p ON p.id = a.teacher_profile_id WHERE a.school_id <> p.school_id',
            'holiday academic years' => 'SELECT COUNT(*) AS amount FROM school_holidays h JOIN academic_years y ON y.id = h.academic_year_id WHERE h.school_id <> y.school_id',
            'timetable periods' => 'SELECT COUNT(*) AS amount FROM school_timetable_periods p JOIN academic_years y ON y.id = p.academic_year_id WHERE p.school_id <> y.school_id',
            'timetable sections' => 'SELECT COUNT(*) AS amount FROM school_timetable_entries e JOIN school_class_sections s ON s.id = e.school_class_section_id WHERE e.school_id <> s.school_id',
            'timetable period years' => 'SELECT COUNT(*) AS amount FROM school_timetable_entries e JOIN school_timetable_periods p ON p.id = e.school_timetable_period_id WHERE e.school_id <> p.school_id OR e.academic_year_id <> p.academic_year_id',
            'timetable assignments' => 'SELECT COUNT(*) AS amount FROM school_timetable_entries e JOIN teaching_assignments a ON a.id = e.teaching_assignment_id WHERE e.school_id <> a.school_id OR e.academic_year_id <> a.academic_year_id OR e.school_class_section_id <> a.school_class_section_id',
            'timetable settings' => 'SELECT COUNT(*) AS amount FROM school_timetable_settings t JOIN academic_years y ON y.id = t.academic_year_id WHERE t.school_id <> y.school_id',
            'timetable requirements' => 'SELECT COUNT(*) AS amount FROM school_timetable_requirements r JOIN academic_years y ON y.id = r.academic_year_id JOIN teaching_assignments a ON a.id = r.teaching_assignment_id WHERE r.school_id <> y.school_id OR r.school_id <> a.school_id OR r.academic_year_id <> a.academic_year_id',
            'movement students' => 'SELECT COUNT(*) AS amount FROM student_movements m JOIN students s ON s.id = m.student_id WHERE m.school_id <> s.school_id',
            'movement actors' => 'SELECT COUNT(*) AS amount FROM student_movements m JOIN users u ON u.id = m.performed_by WHERE u.school_id IS NULL OR m.school_id <> u.school_id',
            'movement years' => 'SELECT COUNT(*) AS amount FROM student_movements m JOIN academic_years y ON y.id = m.from_academic_year_id OR y.id = m.to_academic_year_id WHERE m.school_id <> y.school_id',
            'movement classes' => 'SELECT COUNT(*) AS amount FROM student_movements m JOIN school_classes c ON c.id = m.from_school_class_id OR c.id = m.to_school_class_id WHERE m.school_id <> c.school_id',
            'movement sections' => 'SELECT COUNT(*) AS amount FROM student_movements m JOIN school_class_sections s ON s.id = m.from_school_class_section_id OR s.id = m.to_school_class_section_id WHERE m.school_id <> s.school_id',
            'movement source class and section' => 'SELECT COUNT(*) AS amount FROM student_movements m JOIN school_class_sections s ON s.id = m.from_school_class_section_id WHERE m.from_school_class_id IS NOT NULL AND m.from_school_class_id <> s.school_class_id',
            'movement destination class and section' => 'SELECT COUNT(*) AS amount FROM student_movements m JOIN school_class_sections s ON s.id = m.to_school_class_section_id WHERE m.to_school_class_id IS NOT NULL AND m.to_school_class_id <> s.school_class_id',
        ];

        foreach ($checks as $label => $sql) {
            if ((int) DB::selectOne($sql)->amount > 0) {
                throw new RuntimeException("Cannot add tenant constraints: mismatched {$label} were found. Correct those records before retrying this migration.");
            }
        }

        if (DB::table('school_memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->whereColumn('m.role', '!=', 'u.role')->exists()) {
            throw new RuntimeException('Cannot normalize user roles: a school membership has a different role from its legacy user record. Review that membership before retrying.');
        }

        if (DB::table('school_class_sections')->whereNull('school_id')->exists()) {
            throw new RuntimeException('Cannot scope class sections: a section has no school identifier. Restore its school from the parent class before retrying.');
        }

        if (DB::table('users')->whereNull('school_id')->whereNotIn('role', ['platform_admin', 'student'])->exists()) {
            throw new RuntimeException('Cannot normalize user roles: a non-platform user has no school membership context. Assign that user to a school before retrying.');
        }
    }

    private function moveUserRolesToMemberships(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('system_role', 40)->nullable()->after('school_id');
        });

        DB::table('users')->where('role', 'platform_admin')->update(['system_role' => 'platform_admin']);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_school_role_active_index');
            $table->dropIndex('users_role_index');
            $table->unique(['school_id', 'id'], 'users_school_record_unique');
            $table->index(['school_id', 'is_active'], 'users_school_active_index');
            $table->dropColumn('role');
        });

        Schema::table('school_memberships', function (Blueprint $table): void {
            $this->dropForeign($table, 'school_memberships_user_id_foreign', ['user_id']);
            $table->foreign(['school_id', 'user_id'], 'membership_user_tenant_fk')
                ->references(['school_id', 'id'])->on('users')->cascadeOnDelete();
        });
    }

    private function scopeClassSections(): void
    {
        Schema::table('school_class_sections', function (Blueprint $table): void {
            $table->unsignedBigInteger('school_id')->nullable(false)->change();
            $table->unique(['school_id', 'school_class_id', 'id'], 'class_section_school_class_record_unique');
            $table->foreign('school_id', 'class_sections_school_fk')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign(['school_id', 'school_class_id'], 'class_section_class_tenant_fk')
                ->references(['school_id', 'id'])->on('school_classes')->restrictOnDelete();
        });
    }

    private function scopeUserProfilesAndMemberships(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $this->dropForeign($table, 'students_user_id_foreign', ['user_id']);
            $table->foreign(['school_id', 'user_id'], 'student_user_tenant_fk')
                ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
        });

        Schema::table('school_staff_profiles', function (Blueprint $table): void {
            $this->dropForeign($table, 'school_staff_profiles_user_id_foreign', ['user_id']);
            $table->foreign(['school_id', 'user_id'], 'staff_user_tenant_fk')
                ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    private function scopeStaffDocuments(): void
    {
        Schema::table('school_staff_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('school_id')->nullable()->after('id');
        });

        DB::statement('UPDATE school_staff_documents SET school_id = (SELECT school_id FROM school_staff_profiles WHERE school_staff_profiles.id = school_staff_documents.school_staff_profile_id)');

        Schema::table('school_staff_documents', function (Blueprint $table): void {
            $table->unsignedBigInteger('school_id')->nullable(false)->change();
            $this->dropForeign($table, 'school_staff_documents_school_staff_profile_id_foreign', ['school_staff_profile_id']);
            $table->foreign('school_id', 'staff_documents_school_fk')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign(['school_id', 'school_staff_profile_id'], 'staff_document_profile_tenant_fk')
                ->references(['school_id', 'id'])->on('school_staff_profiles')->cascadeOnDelete();
        });
    }

    private function scopeAcademicRelationships(): void
    {
        Schema::table('subjects', function (Blueprint $table): void {
            $table->unique(['school_id', 'id'], 'subjects_school_record_unique');
        });
        Schema::table('teaching_assignments', function (Blueprint $table): void {
            $table->unique(['school_id', 'academic_year_id', 'id'], 'teaching_school_year_id_unique');
            $table->unique(['school_id', 'academic_year_id', 'school_class_section_id', 'id'], 'teaching_section_record_unique');
            $table->foreign(['school_id', 'academic_year_id'], 'teaching_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'school_class_section_id'], 'teaching_section_tenant_fk')
                ->references(['school_id', 'id'])->on('school_class_sections')->restrictOnDelete();
            $table->foreign(['school_id', 'subject_id'], 'teaching_subject_tenant_fk')
                ->references(['school_id', 'id'])->on('subjects')->restrictOnDelete();
            $table->foreign(['school_id', 'teacher_profile_id'], 'teaching_staff_tenant_fk')
                ->references(['school_id', 'id'])->on('school_staff_profiles')->restrictOnDelete();
        });

        Schema::table('class_teacher_assignments', function (Blueprint $table): void {
            $table->foreign(['school_id', 'academic_year_id'], 'class_teacher_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'school_class_section_id'], 'class_teacher_section_tenant_fk')
                ->references(['school_id', 'id'])->on('school_class_sections')->restrictOnDelete();
            $table->foreign(['school_id', 'teacher_profile_id'], 'class_teacher_staff_tenant_fk')
                ->references(['school_id', 'id'])->on('school_staff_profiles')->restrictOnDelete();
        });

        Schema::table('school_holidays', function (Blueprint $table): void {
            $table->foreign(['school_id', 'academic_year_id'], 'holiday_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
        });

        Schema::table('school_timetable_settings', function (Blueprint $table): void {
            $table->foreign(['school_id', 'academic_year_id'], 'timetable_setting_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
        });
        Schema::table('school_timetable_periods', function (Blueprint $table): void {
            $table->unique(['school_id', 'academic_year_id', 'id'], 'timetable_period_tenant_record_unique');
            $table->foreign(['school_id', 'academic_year_id'], 'timetable_period_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
        });
        Schema::table('school_timetable_requirements', function (Blueprint $table): void {
            $table->foreign(['school_id', 'academic_year_id'], 'timetable_requirement_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'academic_year_id', 'teaching_assignment_id'], 'timetable_requirement_assignment_tenant_fk')
                ->references(['school_id', 'academic_year_id', 'id'])->on('teaching_assignments')->restrictOnDelete();
        });
        Schema::table('school_timetable_entries', function (Blueprint $table): void {
            $table->foreign(['school_id', 'academic_year_id'], 'timetable_entry_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'school_class_section_id'], 'timetable_entry_section_tenant_fk')
                ->references(['school_id', 'id'])->on('school_class_sections')->restrictOnDelete();
            $table->foreign(['school_id', 'academic_year_id', 'school_timetable_period_id'], 'timetable_entry_period_tenant_fk')
                ->references(['school_id', 'academic_year_id', 'id'])->on('school_timetable_periods')->restrictOnDelete();
            $table->foreign(['school_id', 'academic_year_id', 'school_class_section_id', 'teaching_assignment_id'], 'timetable_entry_assignment_tenant_fk')
                ->references(['school_id', 'academic_year_id', 'school_class_section_id', 'id'])->on('teaching_assignments')->restrictOnDelete();
        });
    }

    private function scopeMovements(): void
    {
        Schema::table('student_movements', function (Blueprint $table): void {
            $table->foreign(['school_id', 'student_id'], 'movement_student_tenant_fk')
                ->references(['school_id', 'id'])->on('students')->cascadeOnDelete();
            $table->foreign(['school_id', 'from_academic_year_id'], 'movement_from_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'to_academic_year_id'], 'movement_to_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'from_school_class_id'], 'movement_from_class_tenant_fk')
                ->references(['school_id', 'id'])->on('school_classes')->restrictOnDelete();
            $table->foreign(['school_id', 'to_school_class_id'], 'movement_to_class_tenant_fk')
                ->references(['school_id', 'id'])->on('school_classes')->restrictOnDelete();
            $table->foreign(['school_id', 'from_school_class_section_id'], 'movement_from_section_tenant_fk')
                ->references(['school_id', 'id'])->on('school_class_sections')->restrictOnDelete();
            $table->foreign(['school_id', 'to_school_class_section_id'], 'movement_to_section_tenant_fk')
                ->references(['school_id', 'id'])->on('school_class_sections')->restrictOnDelete();
            $table->foreign(['school_id', 'from_school_class_id', 'from_school_class_section_id'], 'movement_from_class_section_tenant_fk')
                ->references(['school_id', 'school_class_id', 'id'])->on('school_class_sections')->restrictOnDelete();
            $table->foreign(['school_id', 'to_school_class_id', 'to_school_class_section_id'], 'movement_to_class_section_tenant_fk')
                ->references(['school_id', 'school_class_id', 'id'])->on('school_class_sections')->restrictOnDelete();
            $table->foreign(['school_id', 'performed_by'], 'movement_actor_tenant_fk')
                ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_movements', function (Blueprint $table): void {
            $this->dropForeign($table, 'movement_to_section_tenant_fk', ['school_id', 'to_school_class_section_id']);
            $this->dropForeign($table, 'movement_from_section_tenant_fk', ['school_id', 'from_school_class_section_id']);
            $this->dropForeign($table, 'movement_to_class_tenant_fk', ['school_id', 'to_school_class_id']);
            $this->dropForeign($table, 'movement_from_class_tenant_fk', ['school_id', 'from_school_class_id']);
            $this->dropForeign($table, 'movement_to_year_tenant_fk', ['school_id', 'to_academic_year_id']);
            $this->dropForeign($table, 'movement_from_year_tenant_fk', ['school_id', 'from_academic_year_id']);
            $this->dropForeign($table, 'movement_student_tenant_fk', ['school_id', 'student_id']);
            $this->dropForeign($table, 'movement_to_class_section_tenant_fk', ['school_id', 'to_school_class_id', 'to_school_class_section_id']);
            $this->dropForeign($table, 'movement_from_class_section_tenant_fk', ['school_id', 'from_school_class_id', 'from_school_class_section_id']);
            $this->dropForeign($table, 'movement_actor_tenant_fk', ['school_id', 'performed_by']);
        });

        Schema::table('school_timetable_entries', function (Blueprint $table): void {
            $this->dropForeign($table, 'timetable_entry_assignment_tenant_fk', ['school_id', 'academic_year_id', 'school_class_section_id', 'teaching_assignment_id']);
            $this->dropForeign($table, 'timetable_entry_period_tenant_fk', ['school_id', 'academic_year_id', 'school_timetable_period_id']);
            $this->dropForeign($table, 'timetable_entry_section_tenant_fk', ['school_id', 'school_class_section_id']);
            $this->dropForeign($table, 'timetable_entry_year_tenant_fk', ['school_id', 'academic_year_id']);
        });
        Schema::table('school_timetable_requirements', function (Blueprint $table): void {
            $this->dropForeign($table, 'timetable_requirement_assignment_tenant_fk', ['school_id', 'academic_year_id', 'teaching_assignment_id']);
            $this->dropForeign($table, 'timetable_requirement_year_tenant_fk', ['school_id', 'academic_year_id']);
        });
        Schema::table('school_timetable_periods', function (Blueprint $table): void {
            $this->dropForeign($table, 'timetable_period_year_tenant_fk', ['school_id', 'academic_year_id']);
            $table->dropUnique('timetable_period_tenant_record_unique');
        });
        Schema::table('school_timetable_settings', function (Blueprint $table): void {
            $this->dropForeign($table, 'timetable_setting_year_tenant_fk', ['school_id', 'academic_year_id']);
        });
        Schema::table('school_holidays', function (Blueprint $table): void {
            $this->dropForeign($table, 'holiday_year_tenant_fk', ['school_id', 'academic_year_id']);
        });
        Schema::table('class_teacher_assignments', function (Blueprint $table): void {
            $this->dropForeign($table, 'class_teacher_staff_tenant_fk', ['school_id', 'teacher_profile_id']);
            $this->dropForeign($table, 'class_teacher_section_tenant_fk', ['school_id', 'school_class_section_id']);
            $this->dropForeign($table, 'class_teacher_year_tenant_fk', ['school_id', 'academic_year_id']);
        });
        Schema::table('teaching_assignments', function (Blueprint $table): void {
            $this->dropForeign($table, 'teaching_staff_tenant_fk', ['school_id', 'teacher_profile_id']);
            $this->dropForeign($table, 'teaching_subject_tenant_fk', ['school_id', 'subject_id']);
            $this->dropForeign($table, 'teaching_section_tenant_fk', ['school_id', 'school_class_section_id']);
            $this->dropForeign($table, 'teaching_year_tenant_fk', ['school_id', 'academic_year_id']);
            $table->dropUnique('teaching_section_record_unique');
            $table->dropUnique('teaching_school_year_id_unique');
        });
        Schema::table('school_staff_documents', function (Blueprint $table): void {
            $this->dropForeign($table, 'staff_document_profile_tenant_fk', ['school_id', 'school_staff_profile_id']);
            $this->dropForeign($table, 'staff_documents_school_fk', ['school_id']);
            $table->dropColumn('school_id');
            $table->foreign('school_staff_profile_id')->references('id')->on('school_staff_profiles')->cascadeOnDelete();
        });
        Schema::table('school_staff_profiles', function (Blueprint $table): void {
            $this->dropForeign($table, 'staff_user_tenant_fk', ['school_id', 'user_id']);
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('students', function (Blueprint $table): void {
            $this->dropForeign($table, 'student_user_tenant_fk', ['school_id', 'user_id']);
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
        Schema::table('school_memberships', function (Blueprint $table): void {
            $this->dropForeign($table, 'membership_user_tenant_fk', ['school_id', 'user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('school_class_sections', function (Blueprint $table): void {
            $this->dropForeign($table, 'class_section_class_tenant_fk', ['school_id', 'school_class_id']);
            $this->dropForeign($table, 'class_sections_school_fk', ['school_id']);
            $table->dropUnique('class_section_school_class_record_unique');
            $table->unsignedBigInteger('school_id')->nullable()->change();
        });
        Schema::table('subjects', function (Blueprint $table): void {
            $table->dropUnique('subjects_school_record_unique');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role')->default('student');
        });
        DB::statement("UPDATE users SET role = COALESCE((SELECT role FROM school_memberships WHERE school_memberships.user_id = users.id AND school_memberships.school_id = users.school_id), system_role, 'student')");
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_school_record_unique');
            $table->dropIndex('users_school_active_index');
            $table->dropColumn('system_role');
            $table->index(['school_id', 'role', 'is_active'], 'users_school_role_active_index');
            $table->index('role', 'users_role_index');
        });
    }

    private function dropForeign(Blueprint $table, string $name, array $columns): void
    {
        $table->dropForeign(DB::connection()->getDriverName() === 'sqlite' ? $columns : $name);
    }
};
