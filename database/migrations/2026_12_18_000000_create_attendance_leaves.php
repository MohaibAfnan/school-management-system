<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('attendance_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('student_enrollment_id')->nullable();
            $table->unsignedBigInteger('staff_profile_id')->nullable();
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments')->restrictOnDelete();
            $table->foreign(['school_id', 'staff_profile_id'])->references(['school_id', 'id'])->on('school_staff_profiles')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('type', 40);
            $table->string('reason', 500)->nullable();
            $table->string('status', 20)->default('approved');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'id']);
            $table->index(['school_id', 'status', 'starts_on', 'ends_on']);
        });
        foreach (['student', 'staff'] as $kind) {
            Schema::table($kind.'_attendance_records', function (Blueprint $table) {
                $table->unsignedBigInteger('attendance_leave_id')->nullable();
                $table->foreign(['school_id', 'attendance_leave_id'])->references(['school_id', 'id'])->on('attendance_leaves')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['student', 'staff'] as $kind) Schema::table($kind.'_attendance_records', fn (Blueprint $table) => $table->dropForeign(['school_id', 'attendance_leave_id']));
        foreach (['student', 'staff'] as $kind) Schema::table($kind.'_attendance_records', fn (Blueprint $table) => $table->dropColumn('attendance_leave_id'));
        Schema::dropIfExists('attendance_leaves');
    }
};
