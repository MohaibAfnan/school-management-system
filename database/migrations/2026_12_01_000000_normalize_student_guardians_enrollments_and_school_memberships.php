<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Composite parent keys let child rows prove that their school and record belong together.
        Schema::table('students', function (Blueprint $table): void {
            $table->unique(['school_id', 'id'], 'students_school_record_unique');
            $table->index(['school_id', 'first_name'], 'students_school_first_name_index');
            $table->index(['school_id', 'last_name'], 'students_school_last_name_index');
            $table->index(['school_id', 'academic_year_id', 'school_class_section_id', 'status'], 'students_placement_search_index');
        });

        Schema::table('academic_years', function (Blueprint $table): void {
            $table->unique(['school_id', 'id'], 'academic_years_school_record_unique');
        });

        Schema::table('school_classes', function (Blueprint $table): void {
            $table->unique(['school_id', 'id'], 'school_classes_school_record_unique');
        });

        Schema::table('school_class_sections', function (Blueprint $table): void {
            // This tenant key is copied from the section's class and scopes enrollment foreign keys.
            $table->unsignedBigInteger('school_id')->nullable()->after('id');
        });

        DB::statement('UPDATE school_class_sections SET school_id = (SELECT school_id FROM school_classes WHERE school_classes.id = school_class_sections.school_class_id)');

        Schema::table('school_class_sections', function (Blueprint $table): void {
            $table->unique(['school_id', 'id'], 'class_sections_school_record_unique');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->index(['school_id', 'role', 'is_active'], 'users_school_role_active_index');
        });

        Schema::create('school_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 40);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'user_id'], 'school_membership_unique');
            $table->index(['user_id', 'is_active'], 'school_memberships_user_active_index');
            $table->index(['school_id', 'role', 'is_active'], 'school_memberships_school_role_index');
        });

        Schema::create('guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('phone', 40)->nullable();
            $table->string('secondary_phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('occupation', 100)->nullable();
            $table->text('cnic')->nullable();
            $table->char('cnic_lookup_hash', 64)->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'id'], 'guardians_school_record_unique');
            $table->unique(['school_id', 'cnic_lookup_hash'], 'guardians_school_cnic_lookup_unique');
            $table->index(['school_id', 'name'], 'guardians_school_name_index');
            $table->index(['school_id', 'phone'], 'guardians_school_phone_index');
        });

        Schema::create('student_guardians', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('guardian_id');
            $table->string('relationship', 60);
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_emergency_contact')->default(false);
            $table->boolean('can_pick_up')->default(false);
            $table->boolean('receives_notifications')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'student_id', 'guardian_id'], 'student_guardian_link_unique');
            $table->index(['school_id', 'guardian_id'], 'student_guardians_lookup_index');
            $table->foreign(['school_id', 'student_id'], 'student_guardians_student_tenant_fk')
                ->references(['school_id', 'id'])->on('students')->cascadeOnDelete();
            $table->foreign(['school_id', 'guardian_id'], 'student_guardians_guardian_tenant_fk')
                ->references(['school_id', 'id'])->on('guardians')->cascadeOnDelete();
        });

        Schema::create('student_enrollments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('school_class_section_id')->nullable();
            $table->string('roll_number', 80);
            $table->date('admission_date')->nullable();
            $table->string('admission_type', 30)->default('new');
            $table->string('previous_school', 180)->nullable();
            $table->string('status', 30)->default('active');
            $table->timestamps();
            $table->unique(['school_id', 'roll_number'], 'student_enrollment_school_roll_unique');
            $table->unique(['school_id', 'student_id', 'academic_year_id'], 'student_enrollment_school_year_unique');
            $table->index(['school_id', 'academic_year_id', 'school_class_section_id', 'status'], 'student_enrollment_roster_index');
            $table->index(['school_id', 'student_id'], 'student_enrollment_history_index');
            $table->foreign(['school_id', 'student_id'], 'student_enrollment_student_tenant_fk')
                ->references(['school_id', 'id'])->on('students')->cascadeOnDelete();
            $table->foreign(['school_id', 'academic_year_id'], 'student_enrollment_year_tenant_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'school_class_section_id'], 'student_enrollment_section_tenant_fk')
                ->references(['school_id', 'id'])->on('school_class_sections')->restrictOnDelete();
        });

        Schema::table('student_movements', function (Blueprint $table): void {
            $table->string('from_roll_number', 80)->nullable();
            $table->string('to_roll_number', 80)->nullable();
            $table->index(['school_id', 'student_id', 'effective_date'], 'student_movements_student_timeline_index');
        });

        $now = now();
        foreach (DB::table('users')->whereNotNull('school_id')->orderBy('id')->get(['id', 'school_id', 'role', 'is_active']) as $user) {
            DB::table('school_memberships')->insertOrIgnore([
                'school_id' => $user->school_id,
                'user_id' => $user->id,
                'role' => $user->role,
                'is_active' => $user->is_active,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Legacy rows have no parent CNIC. Keep each existing contact separate rather than guessing that two families match.
        foreach (DB::table('students')->whereNotNull('school_id')->orderBy('id')->get() as $student) {
            $hasGuardian = filled($student->guardian_name) || filled($student->guardian_phone) || filled($student->guardian_email);
            if ($hasGuardian) {
                $guardianId = DB::table('guardians')->insertGetId([
                    'school_id' => $student->school_id,
                    'name' => $student->guardian_name ?: 'Guardian for '.$student->first_name.' '.$student->last_name,
                    'phone' => $student->guardian_phone,
                    'secondary_phone' => $student->secondary_contact,
                    'email' => $student->guardian_email,
                    'occupation' => $student->guardian_occupation,
                    'cnic' => null,
                    'cnic_lookup_hash' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('student_guardians')->insert([
                    'school_id' => $student->school_id,
                    'student_id' => $student->id,
                    'guardian_id' => $guardianId,
                    'relationship' => $student->guardian_relationship ?: 'Guardian',
                    'is_primary' => true,
                    'is_emergency_contact' => false,
                    'can_pick_up' => false,
                    'receives_notifications' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (! $student->academic_year_id || ! $student->admission_number) {
                continue;
            }

            $yearExists = DB::table('academic_years')->where('id', $student->academic_year_id)->where('school_id', $student->school_id)->exists();
            if (! $yearExists) {
                continue;
            }

            $sectionId = $student->school_class_section_id;
            $section = $sectionId ? DB::table('school_class_sections')->where('id', $sectionId)->where('school_id', $student->school_id)->first() : null;
            DB::table('student_enrollments')->insertOrIgnore([
                'school_id' => $student->school_id,
                'student_id' => $student->id,
                'academic_year_id' => $student->academic_year_id,
                'school_class_section_id' => $section?->id,
                'roll_number' => $student->admission_number,
                'admission_date' => $student->admission_date,
                'admission_type' => $student->admission_type ?: 'new',
                'previous_school' => $student->previous_school,
                'status' => $student->status ?: 'active',
                'created_at' => $student->created_at ?: $now,
                'updated_at' => $student->updated_at ?: $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
        Schema::table('student_movements', function (Blueprint $table): void {
            $table->dropIndex('student_movements_student_timeline_index');
            $table->dropColumn(['from_roll_number', 'to_roll_number']);
        });
        Schema::dropIfExists('student_guardians');
        Schema::dropIfExists('guardians');
        Schema::dropIfExists('school_memberships');

        Schema::table('school_class_sections', function (Blueprint $table): void {
            $table->dropUnique('class_sections_school_record_unique');
            $table->dropColumn('school_id');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_school_role_active_index');
        });

        Schema::table('school_classes', function (Blueprint $table): void {
            $table->dropUnique('school_classes_school_record_unique');
        });

        Schema::table('academic_years', function (Blueprint $table): void {
            $table->dropUnique('academic_years_school_record_unique');
        });

        Schema::table('students', function (Blueprint $table): void {
            $table->dropUnique('students_school_record_unique');
            $table->dropIndex('students_school_first_name_index');
            $table->dropIndex('students_school_last_name_index');
            $table->dropIndex('students_placement_search_index');
        });
    }
};
