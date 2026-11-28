<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_teacher_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('teacher_profile_id')->constrained('school_staff_profiles')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['academic_year_id', 'school_class_section_id'], 'class_teacher_section_year_unique');
            $table->index(['teacher_profile_id', 'academic_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_teacher_assignments');
    }
};
