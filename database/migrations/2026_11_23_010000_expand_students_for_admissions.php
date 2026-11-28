<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('login_id')->nullable()->unique()->after('email');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('school_id')->constrained()->nullOnDelete();
            $table->foreignId('school_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('school_class_section_id')->nullable()->constrained('school_class_sections')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
            $table->string('middle_name')->nullable();
            $table->string('student_email')->nullable();
            $table->date('admission_date')->nullable();
            $table->string('admission_type')->nullable();
            $table->string('guardian_relationship')->nullable();
            $table->string('guardian_email')->nullable();
            $table->string('secondary_contact')->nullable();
            $table->string('guardian_occupation')->nullable();
            $table->string('emergency_contact_name')->nullable();
            $table->string('emergency_contact_phone')->nullable();
            $table->string('emergency_contact_relationship')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('district')->nullable();
            $table->string('nationality')->nullable();
            $table->string('identification_number')->nullable();
            $table->string('previous_school')->nullable();
            $table->string('blood_group', 5)->nullable();
            $table->text('allergies')->nullable();
            $table->text('medical_notes')->nullable();
            $table->string('photo_path')->nullable();
            $table->index(['school_id', 'school_class_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'school_class_id', 'status']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropConstrainedForeignId('school_class_id');
            $table->dropConstrainedForeignId('school_class_section_id');
            $table->dropConstrainedForeignId('academic_year_id');
            $table->dropColumn([
                'middle_name', 'student_email', 'admission_date', 'admission_type', 'guardian_relationship',
                'guardian_email', 'secondary_contact', 'guardian_occupation', 'emergency_contact_name',
                'emergency_contact_phone', 'emergency_contact_relationship', 'address', 'city', 'district',
                'nationality', 'identification_number', 'previous_school', 'blood_group', 'allergies',
                'medical_notes', 'photo_path',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login_id']);
            $table->dropColumn('login_id');
        });
    }
};
