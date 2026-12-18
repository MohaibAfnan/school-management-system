<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\SchoolScenario;

test('demo reset replaces one school academic data while preserving its administrator and subscription', function () {
    $school = SchoolScenario::create();
    $other = SchoolScenario::create();

    $this->artisan('school:reset-demo', ['school' => $school['school']->id, '--force' => true])->assertSuccessful();

    $id = $school['school']->id;
    expect(DB::table('students')->where('school_id', $id)->count())->toBe(36)
        ->and(DB::table('student_enrollments')->where('school_id', $id)->count())->toBe(36)
        ->and(DB::table('school_staff_profiles')->where('school_id', $id)->count())->toBe(9)
        ->and(DB::table('school_classes')->where('school_id', $id)->count())->toBe(9)
        ->and(DB::table('result_exams')->where('school_id', $id)->count())->toBe(2)
        ->and(DB::table('student_attendance_records')->where('school_id', $id)->count())->toBe(36)
        ->and(DB::table('staff_attendance_records')->where('school_id', $id)->count())->toBe(9)
        ->and(DB::table('result_entries')->where('school_id', $id)->count())->toBeGreaterThan(60)
        ->and(DB::table('school_subscriptions')->where('school_id', $id)->count())->toBe(1)
        ->and(DB::table('users')->where('id', $school['admin']->id)->exists())->toBeTrue()
        ->and(DB::table('school_classes')->where('school_id', $other['school']->id)->count())->toBe(1);
    $this->assertDatabaseHas('academic_years', ['school_id' => $id, 'is_current' => true]);
    expect(DB::select('PRAGMA foreign_key_check'))->toBeEmpty();

    $this->artisan('school:reset-demo', ['school' => $id, '--force' => true])->assertSuccessful();
    expect(DB::table('students')->where('school_id', $id)->count())->toBe(36)
        ->and(DB::table('result_exams')->where('school_id', $id)->count())->toBe(2)
        ->and(DB::select('PRAGMA foreign_key_check'))->toBeEmpty();
});
