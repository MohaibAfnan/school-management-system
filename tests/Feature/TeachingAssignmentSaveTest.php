<?php

use App\Models\AcademicYear;
use App\Models\ClassTeacherAssignment;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolClassSection;
use App\Models\SchoolStaffProfile;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;

test('school admins can change class and subject teachers and save a subject reassignment', function () {
    $school = School::create([
        'name' => 'Assignment Test School',
        'slug' => 'assignment-test-school',
        'email' => 'school@example.test',
        'phone' => '03000000000',
        'address' => 'Test Street',
        'city' => 'Quetta',
        'province' => 'Balochistan',
        'country' => 'Pakistan',
        'status' => 'active',
    ]);
    $admin = User::factory()->create([
        'school_id' => $school->id,
        'email_verified_at' => now(),
    ]);
    $admin->schoolMemberships()->create(['school_id' => $school->id, 'role' => 'school_admin', 'is_active' => true]);
    $plan = Plan::create(['name' => 'Test plan', 'code' => 'test-plan', 'price_pkr' => 1000, 'duration_months' => 12, 'is_active' => true]);
    $school->subscriptions()->create(['plan_id' => $plan->id, 'price_pkr' => 1000, 'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addYear()]);
    $year = AcademicYear::create([
        'school_id' => $school->id,
        'name' => '2026-2027',
        'start_date' => '2026-04-01',
        'end_date' => '2027-03-31',
        'is_current' => true,
    ]);
    $class = SchoolClass::create([
        'school_id' => $school->id,
        'name' => 'Grade 8',
        'code' => 'G8',
        'sort_order' => 8,
        'is_active' => true,
    ]);
    $section = SchoolClassSection::create([
        'school_class_id' => $class->id,
        'name' => 'A',
        'is_active' => true,
    ]);
    $previousTeacher = SchoolStaffProfile::create([
        'school_id' => $school->id,
        'employee_number' => 'T-OLD',
        'first_name' => 'Old',
        'last_name' => 'Teacher',
        'staff_category_id' => $school->staffCategories()->where('slug', 'teacher')->value('id'),
        'status' => 'active',
    ]);
    $newTeacher = SchoolStaffProfile::create([
        'school_id' => $school->id,
        'employee_number' => 'T-NEW',
        'first_name' => 'New',
        'last_name' => 'Teacher',
        'staff_category_id' => $school->staffCategories()->where('slug', 'teacher')->value('id'),
        'status' => 'active',
    ]);
    $previousSubject = Subject::create([
        'school_id' => $school->id,
        'name' => 'Old Subject',
        'code' => 'OLD',
        'type' => 'core',
        'is_active' => true,
    ]);
    $newSubject = Subject::create([
        'school_id' => $school->id,
        'name' => 'New Subject',
        'code' => 'NEW',
        'type' => 'core',
        'is_active' => true,
    ]);

    TeachingAssignment::create([
        'school_id' => $school->id,
        'academic_year_id' => $year->id,
        'school_class_section_id' => $section->id,
        'subject_id' => $previousSubject->id,
        'teacher_profile_id' => $previousTeacher->id,
    ]);
    ClassTeacherAssignment::create([
        'school_id' => $school->id,
        'academic_year_id' => $year->id,
        'school_class_section_id' => $section->id,
        'teacher_profile_id' => $previousTeacher->id,
    ]);

    $response = $this->actingAs($admin)->put(route('admin.teaching-assignments.save'), [
        'academic_year_id' => $year->id,
        'class_id' => $class->id,
        'all_classes' => false,
        'assignments' => [[
            'section_id' => $section->id,
            'subject_id' => $newSubject->id,
            'teacher_id' => $newTeacher->id,
        ]],
        'class_teachers' => [[
            'section_id' => $section->id,
            'teacher_id' => $newTeacher->id,
        ]],
    ]);

    $response->assertRedirect(route('admin.teaching-assignments.index', [
        'academic_year_id' => $year->id,
        'class_id' => $class->id,
    ]));
    $this->assertDatabaseHas('teaching_assignments', [
        'school_id' => $school->id,
        'academic_year_id' => $year->id,
        'school_class_section_id' => $section->id,
        'subject_id' => $newSubject->id,
        'teacher_profile_id' => $newTeacher->id,
    ]);
    $this->assertDatabaseMissing('teaching_assignments', [
        'school_class_section_id' => $section->id,
        'subject_id' => $previousSubject->id,
    ]);
    $this->assertDatabaseHas('class_teacher_assignments', [
        'school_id' => $school->id,
        'academic_year_id' => $year->id,
        'school_class_section_id' => $section->id,
        'teacher_profile_id' => $newTeacher->id,
    ]);
});
