<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_enrollments', fn (Blueprint $t) => $t->unique(['school_id', 'academic_year_id', 'id'], 'enrollment_results_year_key'));
        Schema::create('result_exams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('academic_year_id');
            $t->string('name', 100);
            $t->date('exam_date');
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('published_at')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['school_id', 'academic_year_id', 'name']);
            $t->unique(['school_id', 'id']);
            $t->unique(['school_id', 'academic_year_id', 'id'], 'result_exam_year_key');
            $t->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
        });
        Schema::create('result_grade_bands', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('exam_id');
            $t->string('label', 20);
            $t->decimal('minimum_percent', 5, 2);
            $t->unique(['exam_id', 'minimum_percent']);
            $t->foreign(['school_id', 'exam_id'])->references(['school_id', 'id'])->on('result_exams')->cascadeOnDelete();
        });
        Schema::create('result_assessments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('academic_year_id');
            $t->unsignedBigInteger('exam_id');
            $t->unsignedBigInteger('section_id');
            $t->unsignedBigInteger('subject_id');
            $t->decimal('maximum_marks', 7, 2);
            $t->decimal('passing_marks', 7, 2);
            $t->timestamps();
            $t->unique(['exam_id', 'section_id', 'subject_id']);
            $t->unique(['school_id', 'academic_year_id', 'id'], 'result_assessment_year_key');
            $t->unique(['school_id', 'id']);
            $t->foreign(['school_id', 'academic_year_id', 'exam_id'], 'result_assessment_exam_fk')->references(['school_id', 'academic_year_id', 'id'])->on('result_exams')->restrictOnDelete();
            $t->foreign(['school_id', 'section_id'])->references(['school_id', 'id'])->on('school_class_sections')->restrictOnDelete();
            $t->foreign(['school_id', 'subject_id'])->references(['school_id', 'id'])->on('subjects')->restrictOnDelete();
        });
        Schema::create('result_candidates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('academic_year_id');
            $t->unsignedBigInteger('assessment_id');
            $t->unsignedBigInteger('enrollment_id');
            $t->timestamps();
            $t->unique(['assessment_id', 'enrollment_id']);
            $t->unique(['school_id', 'id']);
            $t->foreign(['school_id', 'academic_year_id', 'assessment_id'], 'result_candidate_assessment_fk')->references(['school_id', 'academic_year_id', 'id'])->on('result_assessments')->restrictOnDelete();
            $t->foreign(['school_id', 'academic_year_id', 'enrollment_id'], 'result_candidate_enrollment_fk')->references(['school_id', 'academic_year_id', 'id'])->on('student_enrollments')->restrictOnDelete();
        });
        Schema::create('result_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('candidate_id');
            $t->decimal('marks', 7, 2)->nullable();
            $t->string('status', 20);
            $t->string('remarks', 1000)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->unsignedTinyInteger('teacher_edits')->default(0);
            $t->timestamp('first_submitted_at');
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique('candidate_id');
            $t->unique(['school_id', 'id']);
            $t->foreign(['school_id', 'candidate_id'])->references(['school_id', 'id'])->on('result_candidates')->restrictOnDelete();
        });
        Schema::create('result_correction_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('entry_id');
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->string('status', 20)->default('submitted');
            $t->text('explanation');
            $t->json('requested_fields');
            $t->foreignId('forwarded_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->text('teacher_note')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->text('admin_note')->nullable();
            $t->json('allowed_fields')->nullable();
            $t->unsignedInteger('expected_version')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('consumed_at')->nullable();
            $t->timestamps();
            $t->foreign(['school_id', 'entry_id'])->references(['school_id', 'id'])->on('result_entries')->restrictOnDelete();
            $t->index(['school_id', 'status']);
        });
        Schema::create('result_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->string('entity', 30);
            $t->unsignedBigInteger('entity_id');
            $t->string('action', 30);
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('reason', 1000)->nullable();
            $t->timestamp('created_at');
            $t->index(['school_id', 'entity', 'entity_id']);
        });
    }

    public function down(): void
    {
        foreach (['result_changes', 'result_correction_requests', 'result_entries', 'result_candidates', 'result_assessments', 'result_grade_bands', 'result_exams'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('student_enrollments', fn (Blueprint $t) => $t->dropUnique('enrollment_results_year_key'));
    }
};
