<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_timetable_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->json('working_days');
            $table->timestamps();
            $table->unique(['school_id', 'academic_year_id'], 'timetable_settings_school_year_unique');
        });

        Schema::create('school_timetable_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('label', 40);
            $table->string('kind', 12)->default('lesson');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['academic_year_id', 'position'], 'timetable_period_year_position_unique');
            $table->index(['school_id', 'academic_year_id', 'kind']);
        });

        Schema::create('school_timetable_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teaching_assignment_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('periods_per_week')->default(0);
            $table->timestamps();
            $table->unique('teaching_assignment_id', 'timetable_requirement_assignment_unique');
            $table->index(['school_id', 'academic_year_id']);
        });

        Schema::create('school_timetable_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_timetable_period_id')->constrained('school_timetable_periods')->restrictOnDelete();
            $table->foreignId('teaching_assignment_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->boolean('is_locked')->default(false);
            $table->timestamps();
            $table->unique(['school_class_section_id', 'weekday', 'school_timetable_period_id'], 'timetable_section_day_period_unique');
            $table->index(['school_id', 'academic_year_id', 'weekday', 'school_timetable_period_id'], 'timetable_schedule_lookup_index');
            $table->index(['teaching_assignment_id', 'weekday', 'school_timetable_period_id'], 'timetable_teacher_conflict_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_timetable_entries');
        Schema::dropIfExists('school_timetable_requirements');
        Schema::dropIfExists('school_timetable_periods');
        Schema::dropIfExists('school_timetable_settings');
    }
};
