<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_enrollments', fn (Blueprint $t) => $t->unique(['school_id', 'id'], 'enrollment_attendance_tenant_key'));
        foreach (['staff', 'student'] as $kind) {
            Schema::create($kind.'_attendance_records', function (Blueprint $t) use ($kind) {
                $t->id();
                $t->foreignId('school_id')->constrained()->restrictOnDelete();
                $t->unsignedBigInteger('person_id');
                $parent = $kind === 'staff' ? 'school_staff_profiles' : 'student_enrollments';
                $t->foreign(['school_id', 'person_id'])->references(['school_id', 'id'])->on($parent)->restrictOnDelete();
                if ($kind === 'student') {
                    $t->unsignedBigInteger('section_id');
                    $t->foreign(['school_id', 'section_id'])->references(['school_id', 'id'])->on('school_class_sections')->restrictOnDelete();
                }
                $t->date('attendance_date');
                $t->string('status', 20);
                $t->time('check_in')->nullable();
                $t->time('check_out')->nullable();
                $t->string('notes', 1000)->nullable();
                $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['school_id', 'person_id', 'attendance_date']);
                $t->unique(['school_id', 'id']);
                $t->index(['school_id', 'attendance_date', 'status']);
            });
        }
        Schema::create('attendance_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            foreach (['staff', 'student'] as $kind) {
                $t->unsignedBigInteger($kind.'_record_id')->nullable();
                $t->foreign(['school_id', $kind.'_record_id'])->references(['school_id', 'id'])->on($kind.'_attendance_records')->restrictOnDelete();
            }
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('action', 20);
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('reason', 500)->nullable();
            $t->timestamp('created_at');
            $t->index(['school_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_changes');
        Schema::dropIfExists('student_attendance_records');
        Schema::dropIfExists('staff_attendance_records');
        Schema::table('student_enrollments', fn (Blueprint $t) => $t->dropUnique('enrollment_attendance_tenant_key'));
    }
};
