<?php

use App\Models\{ClassTeacherAssignment, SchoolStaffProfile, StaffAttendanceRecord, Student, StudentAttendanceRecord, StudentEnrollment, User};
use App\Services\AttendanceService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SchoolScenario;

beforeEach(function () { $this->withoutVite(); });

function attendanceStaff(array $s): SchoolStaffProfile
{
    $user = User::factory()->create(['school_id' => $s['school']->id]);
    $user->schoolMemberships()->create(['school_id' => $s['school']->id, 'role' => 'teacher', 'is_active' => true]);
    return SchoolStaffProfile::create(['school_id' => $s['school']->id, 'user_id' => $user->id,
        'staff_category_id' => $s['school']->staffCategories()->first()->id, 'employee_number' => 'EMP-'.$user->id,
        'first_name' => 'Ayesha', 'last_name' => 'Khan', 'hire_date' => now()->subYear()->toDateString(), 'status' => 'active']);
}

function attendanceStudent(array $s): StudentEnrollment
{
    $student = Student::create(['school_id' => $s['school']->id, 'first_name' => 'Ali', 'last_name' => 'Khan',
        'admission_date' => now()->startOfYear()->toDateString(), 'status' => 'active']);
    return StudentEnrollment::create(['school_id' => $s['school']->id, 'student_id' => $student->id,
        'academic_year_id' => $s['year']->id, 'school_class_section_id' => $s['section']->id, 'roll_number' => 'STU-'.$student->id, 'status' => 'active']);
}

function attendanceMark(int $person, int $version = 0, string $status = 'present'): array
{
    return ['person_id' => $person, 'version' => $version, 'status' => $status, 'check_in' => null, 'check_out' => null, 'notes' => null, 'reason' => 'Correction requested'];
}

test('staff attendance supports audited create update clear and restore with conflict protection', function () {
    $s = SchoolScenario::create(); $staff = attendanceStaff($s); $date = now('Asia/Karachi')->toDateString();
    $this->actingAs($s['admin']);
    $url = '/admin/attendance/staff';
    $this->post($url, ['date' => $date, 'records' => [attendanceMark($staff->id)]])->assertSessionHasNoErrors()->assertRedirect();
    $record = StaffAttendanceRecord::firstOrFail(); $created = $record->created_at->toISOString();
    $this->post($url, ['date' => $date, 'records' => [attendanceMark($staff->id)]])->assertSessionHasErrors('records');
    $this->post($url, ['date' => $date, 'records' => [attendanceMark($staff->id, 1, 'late')]])->assertSessionHasNoErrors();
    $this->delete($url.'/'.$record->id, ['version' => 2, 'reason' => 'Wrong register'])->assertSessionHasNoErrors();
    expect($record->fresh()->deleted_at)->not->toBeNull();
    $this->post($url, ['date' => $date, 'records' => [attendanceMark($staff->id, 3)]])->assertSessionHasNoErrors();
    expect($record->fresh()->deleted_at)->toBeNull()->and($record->fresh()->created_at->toISOString())->toBe($created);
    $this->assertDatabaseCount('staff_attendance_records', 1);
    $this->assertDatabaseCount('attendance_changes', 4);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('school-admin/Attendance')->where('summary.present', 1)->has('people.data', 1));
    $this->getJson($url.'/history/'.$staff->id)->assertOk()->assertJsonCount(4, 'changes');
    $this->get($url.'/export')->assertOk();
});

test('arrival and departure counts use saved times and attendance reports stay within the school', function () {
    $school = SchoolScenario::create();
    $student = attendanceStudent($school);
    $staff = attendanceStaff($school);
    $other = SchoolScenario::create();
    $otherStudent = attendanceStudent($other);
    $date = now('Asia/Karachi')->toDateString();
    $service = app(AttendanceService::class);
    $service->save($school['admin'], 'student', $date, [[...attendanceMark($student->id, 0, 'half_day'), 'check_in' => '08:15', 'check_out' => '13:30']]);
    $service->save($school['admin'], 'staff', $date, [[...attendanceMark($staff->id, 0, 'late'), 'check_in' => '09:10']]);
    $service->save($other['admin'], 'student', $date, [[...attendanceMark($otherStudent->id), 'check_in' => '08:00']]);

    $this->actingAs($school['admin'])->get('/admin/attendance/student?year_id='.$school['year']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('timeCounts.arrivals', 1)->where('timeCounts.departures', 1)->where('timeCounts.awaiting_departure', 0));
    $this->get('/admin/attendance/staff')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('timeCounts.arrivals', 1)->where('timeCounts.departures', 0)->where('timeCounts.awaiting_departure', 0));
    $this->get('/admin/attendance/reports?kind=student&year_id='.$school['year']->id.'&from='.$date.'&to='.$date)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('school-admin/AttendanceReports')
            ->where('summary.recorded', 1)->where('summary.arrivals', 1)->where('summary.departures', 1)->has('entries.data', 1));
    $this->get('/admin/attendance/reports?kind=staff&from='.$date.'&to='.$date)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('summary.recorded', 1)->where('summary.late', 1)->has('entries.data', 1));
    $this->get('/admin/pages/attendance-reports')->assertRedirect('/admin/attendance/reports');
    expect($this->get('/admin/attendance/student/export?date='.$date)->assertOk()->streamedContent())->toContain($student->roll_number);
    $csv = $this->get('/admin/attendance/reports/export?kind=student&year_id='.$school['year']->id.'&from='.$date.'&to='.$date)
        ->assertOk()->streamedContent();
    expect($csv)->toContain($student->roll_number)->toContain('08:15')->toContain('13:30')->not->toContain($otherStudent->roll_number);
    $this->get('/admin/attendance/reports?kind=student&year_id='.$other['year']->id)->assertNotFound();
    $this->delete('/admin/attendance/student/'.StudentAttendanceRecord::where('school_id', $school['school']->id)->value('id'),
        ['version' => 1, 'reason' => 'Test correction'])->assertSessionHasNoErrors();
    $this->get('/admin/attendance/reports?kind=student&year_id='.$school['year']->id.'&from='.$date.'&to='.$date)
        ->assertInertia(fn (Assert $page) => $page->where('summary.recorded', 0)->has('entries.data', 0));
});

test('same-day departure completion is audited without treating it as a correction', function () {
    $scenario = SchoolScenario::create();
    $staff = attendanceStaff($scenario);
    $date = now('Asia/Karachi')->toDateString();
    $this->actingAs($scenario['admin']);
    $url = '/admin/attendance/staff';
    $this->post($url, ['date' => $date, 'records' => [[...attendanceMark($staff->id, 0, 'half_day'), 'check_in' => '08:00']]])
        ->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('timeCounts.awaiting_departure', 1));
    $this->post($url, ['date' => $date, 'records' => [[...attendanceMark($staff->id, 1, 'half_day'), 'check_in' => '08:00', 'check_out' => '13:00', 'reason' => null]]])
        ->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('timeCounts.awaiting_departure', 0));
    $record = StaffAttendanceRecord::firstOrFail();
    expect($record->check_out)->toBe('13:00');
    expect(DB::table('attendance_changes')->orderByDesc('id')->value('reason'))->toBe('Completed arrival / departure times');
    $this->post($url, ['date' => $date, 'records' => [[...attendanceMark($staff->id, 2, 'half_day'), 'check_in' => '08:00', 'check_out' => '14:00', 'reason' => null]]])
        ->assertSessionHasErrors('records');
});

test('register identifies saved present marks without arrival times and updates after time entry', function () {
    $scenario = SchoolScenario::create();
    $student = attendanceStudent($scenario);
    $staff = attendanceStaff($scenario);
    $date = now('Asia/Karachi')->toDateString();
    $service = app(AttendanceService::class);
    $service->save($scenario['admin'], 'student', $date, [attendanceMark($student->id)]);
    $service->save($scenario['admin'], 'staff', $date, [attendanceMark($staff->id)]);

    $this->actingAs($scenario['admin'])->get('/admin/attendance/student?year_id='.$scenario['year']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('summary.present', 1)->where('timeCounts.arrivals', 0)->where('timeCounts.missing_arrival', 1));
    $this->get('/admin/attendance/staff')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.present', 1)->where('timeCounts.arrivals', 0)->where('timeCounts.missing_arrival', 1));
    expect($this->get('/admin/attendance/student/export?date='.$date.'&year_id='.$scenario['year']->id)
        ->assertOk()->streamedContent())->toContain($student->roll_number)->toContain('Not recorded');

    $this->post('/admin/attendance/student', ['date' => $date, 'records' => [[
        ...attendanceMark($student->id, 1), 'check_in' => '08:15', 'reason' => null,
    ]]])->assertSessionHasNoErrors();
    $this->get('/admin/attendance/student?year_id='.$scenario['year']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('timeCounts.arrivals', 1)->where('timeCounts.missing_arrival', 0)
            ->where('timeCounts.awaiting_departure', 0));
    expect($this->get('/admin/attendance/student/export?date='.$date.'&year_id='.$scenario['year']->id)
        ->assertOk()->streamedContent())->toContain($student->roll_number)->toContain('08:15')->not->toContain('Not recorded');
});

test('a known past arrival can be corrected and exported without inventing a time', function () {
    $scenario = SchoolScenario::create();
    $student = attendanceStudent($scenario);
    $date = now('Asia/Karachi')->subDay()->toDateString();
    $this->actingAs($scenario['admin']);

    $this->post('/admin/attendance/student', ['date' => $date, 'records' => [attendanceMark($student->id)]])
        ->assertSessionHasNoErrors();
    expect($this->get('/admin/attendance/student/export?date='.$date.'&year_id='.$scenario['year']->id)
        ->assertOk()->streamedContent())->toContain('Not recorded');

    $this->post('/admin/attendance/student', ['date' => $date, 'records' => [[
        ...attendanceMark($student->id, 1), 'check_in' => '08:15', 'reason' => 'Checked the gate register',
    ]]])->assertSessionHasNoErrors();
    $this->get('/admin/attendance/student?date='.$date.'&year_id='.$scenario['year']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('people.data.0.check_in', '08:15')->where('timeCounts.missing_arrival', 0));
    expect($this->get('/admin/attendance/student/export?date='.$date.'&year_id='.$scenario['year']->id)
        ->assertOk()->streamedContent())->toContain($student->roll_number)->toContain('08:15')->not->toContain('Not recorded');
});

test('early departures are limited to excused and half day for students and staff', function () {
    $scenario = SchoolScenario::create();
    $student = attendanceStudent($scenario);
    $staff = attendanceStaff($scenario);
    $date = now('Asia/Karachi')->toDateString();
    $this->actingAs($scenario['admin']);

    foreach (['present', 'late'] as $status) {
        foreach (['student' => $student->id, 'staff' => $staff->id] as $kind => $id) {
            $this->post('/admin/attendance/'.$kind, ['date' => $date, 'records' => [[
                ...attendanceMark($id, 0, $status), 'check_in' => '08:00', 'check_out' => '11:00',
            ]]])->assertSessionHasErrors('records.0.check_out');
        }
    }

    $this->post('/admin/attendance/student', ['date' => $date, 'records' => [[
        ...attendanceMark($student->id, 0, 'half_day'), 'check_in' => '08:00', 'check_out' => '11:00',
    ]]])->assertSessionHasNoErrors();
    $this->post('/admin/attendance/staff', ['date' => $date, 'records' => [[
        ...attendanceMark($staff->id, 0, 'excused'), 'check_in' => '08:00', 'check_out' => '10:30',
    ]]])->assertSessionHasNoErrors();

    $this->get('/admin/attendance/student?year_id='.$scenario['year']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('timeCounts.departures', 1)->where('timeCounts.awaiting_departure', 0));
    $this->get('/admin/attendance/staff')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('timeCounts.departures', 1)->where('timeCounts.awaiting_departure', 0));
    $this->get('/admin/attendance/reports?kind=staff&from='.$date.'&to='.$date)
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('summary.departures', 1)->where('summary.awaiting_departure', 0));
    expect($this->get('/admin/attendance/staff/export?date='.$date)->assertOk()->streamedContent())
        ->toContain($staff->employee_number)->toContain('10:30');
});

test('same-day early departure from present saves without a correction reason for students and staff', function () {
    $scenario = SchoolScenario::create();
    $student = attendanceStudent($scenario);
    $staff = attendanceStaff($scenario);
    $date = now('Asia/Karachi')->toDateString();
    $this->actingAs($scenario['admin']);

    foreach (['student' => [$student->id, 'excused'], 'staff' => [$staff->id, 'half_day']] as $kind => [$id, $outcome]) {
        $url = '/admin/attendance/'.$kind;
        $this->post($url, ['date' => $date, 'records' => [[
            ...attendanceMark($id), 'check_in' => '08:00',
        ]]])->assertSessionHasNoErrors();
        $this->post($url, ['date' => $date, 'records' => [[
            ...attendanceMark($id, 1, $outcome), 'check_in' => '08:00', 'check_out' => '10:30', 'notes' => '', 'reason' => null,
        ]]])->assertSessionHasNoErrors();
    }

    expect(StudentAttendanceRecord::firstOrFail()->status)->toBe('excused');
    expect(StaffAttendanceRecord::firstOrFail()->status)->toBe('half_day');
    expect(DB::table('attendance_changes')->where('action', 'updated')->pluck('reason')->all())
        ->toBe(['Early departure recorded', 'Early departure recorded']);

    $this->post('/admin/attendance/student', ['date' => $date, 'records' => [[
        ...attendanceMark($student->id, 2, 'present'), 'check_in' => '08:00', 'reason' => null,
    ]]])->assertSessionHasErrors('records');
});

test('detailed attendance logs include cleared history and obey school, kind and action filters', function () {
    $school = SchoolScenario::create();
    $student = attendanceStudent($school);
    $staff = attendanceStaff($school);
    $other = SchoolScenario::create();
    $otherStudent = attendanceStudent($other);
    $date = now('Asia/Karachi')->toDateString();
    $service = app(AttendanceService::class);
    $service->save($school['admin'], 'student', $date, [[...attendanceMark($student->id), 'check_in' => '08:00']]);
    $service->save($school['admin'], 'student', $date, [[
        ...attendanceMark($student->id, 1, 'excused'), 'check_in' => '08:00', 'check_out' => '10:30', 'reason' => null,
    ]]);
    $record = StudentAttendanceRecord::where('school_id', $school['school']->id)->firstOrFail();
    $service->delete($school['admin'], 'student', $record->id, 2, 'Wrong student');
    $service->save($school['admin'], 'staff', $date, [attendanceMark($staff->id)]);
    $service->save($other['admin'], 'student', $date, [attendanceMark($otherStudent->id)]);

    $url = '/admin/attendance/reports?tab=logs&kind=student&year_id='.$school['year']->id.'&from='.$date.'&to='.$date;
    $this->actingAs($school['admin'])->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.tab', 'logs')->where('logs.total', 3)->has('logs.data', 3)
        ->where('logs.data.0.event', 'Cleared')->where('logs.data.0.reason', 'Wrong student')
        ->where('logs.data.1.event', 'Updated')->where('logs.data.1.reason', 'Early departure recorded')
        ->where('logs.data.1.changes.0.label', 'Status')
        ->where('logs.data.1.changes.0.before', 'present')->where('logs.data.1.changes.0.after', 'excused')
        ->where('logs.data.2.event', 'Created'));
    $this->get($url.'&status=excused&log_action=updated')->assertInertia(fn (Assert $page) => $page
        ->where('logs.total', 1)->where('logs.data.0.event', 'Updated'));
    $this->get($url.'&section_id='.$school['section']->id.'&log_action=deleted')->assertInertia(fn (Assert $page) => $page
        ->where('logs.total', 1)->where('logs.data.0.event', 'Cleared'));
    $this->get(str_replace('kind=student', 'kind=staff', $url))->assertInertia(fn (Assert $page) => $page
        ->where('filters.kind', 'staff')->where('logs.total', 1)->where('logs.data.0.code', $staff->employee_number));
    $this->get(str_replace('kind=student', 'kind=staff', $url).'&category_id='.$staff->staff_category_id)
        ->assertInertia(fn (Assert $page) => $page->where('logs.total', 1));
    $this->get('/admin/attendance/reports?tab=logs&kind=student&year_id='.$other['year']->id)
        ->assertNotFound();
});

test('admin leave ranges create audited daily marks and cancellation restores the register safely', function () {
    $school = SchoolScenario::create(); $student = attendanceStudent($school); $staff = attendanceStaff($school);
    $other = SchoolScenario::create(); $foreign = attendanceStudent($other);
    $today = now('Asia/Karachi')->toDateString(); $yesterday = now('Asia/Karachi')->subDay()->toDateString();
    $this->actingAs($school['admin']);
    $this->post('/admin/attendance/leaves', ['kind' => 'student', 'person_id' => $foreign->id,
        'starts_on' => $today, 'ends_on' => $today, 'type' => 'sick'])->assertNotFound();
    $this->post('/admin/attendance/leaves', ['kind' => 'student', 'person_id' => $student->id,
        'starts_on' => $yesterday, 'ends_on' => $today, 'type' => 'other'])->assertSessionHasErrors('reason');
    $payload = ['kind' => 'student', 'person_id' => $student->id, 'starts_on' => $yesterday,
        'ends_on' => $today, 'type' => 'other', 'reason' => 'Family ceremony'];
    $this->post('/admin/attendance/leaves', $payload)->assertSessionHasNoErrors();
    $this->getJson('/admin/attendance/leaves/people?kind=student&search=Ali')->assertOk()->assertJsonCount(1);
    $this->get('/admin/attendance/leaves?kind=student&search=Ali')->assertInertia(fn (Assert $page) => $page->where('leaves.total', 1));
    $this->get('/admin/attendance/leaves?kind=student&person_id='.$student->id)->assertInertia(fn (Assert $page) => $page
        ->where('preselectedPerson.code', $student->roll_number));
    $this->get('/admin/attendance/leaves?kind=student&person_id='.$foreign->id)->assertNotFound();
    $this->assertDatabaseCount('student_attendance_records', 2);
    $this->assertDatabaseHas('student_attendance_records', ['school_id' => $school['school']->id, 'attendance_date' => $today, 'status' => 'leave']);
    $leave = DB::table('attendance_leaves')->where('school_id', $school['school']->id)->first();
    $this->post('/admin/attendance/leaves', $payload)->assertSessionHasErrors('starts_on');
    $this->post('/admin/attendance/student', ['date' => $today, 'records' => [attendanceMark($student->id, 1)]])->assertSessionHasErrors('records');
    $this->get('/admin/attendance/student?date='.$today.'&year_id='.$school['year']->id)->assertInertia(fn (Assert $page) => $page
        ->where('summary.leave', 1)->where('people.data.0.status', 'leave')->has('people.data', 1));
    $this->get('/admin/attendance/reports?kind=student&year_id='.$school['year']->id.'&from='.$yesterday.'&to='.$today)
        ->assertInertia(fn (Assert $page) => $page->where('summary.leave', 2)->where('summary.recorded', 2));
    $this->post('/admin/attendance/leaves', ['kind' => 'staff', 'person_id' => $staff->id,
        'starts_on' => $today, 'ends_on' => $today, 'type' => 'sick'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('staff_attendance_records', ['school_id' => $school['school']->id, 'attendance_date' => $today, 'status' => 'leave']);
    $this->get('/admin/attendance/leaves?kind=staff&status=approved')->assertInertia(fn (Assert $page) => $page
        ->where('filters.kind', 'staff')->where('leaves.total', 1));
    $this->get('/admin/attendance/reports?kind=staff&from='.$today.'&to='.$today)
        ->assertInertia(fn (Assert $page) => $page->where('summary.leave', 1));
    $this->post('/admin/attendance/leaves/'.$leave->id.'/cancel', ['reason' => 'Leave withdrawn'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('attendance_leaves', ['id' => $leave->id, 'status' => 'cancelled']);
    expect(StudentAttendanceRecord::where('school_id', $school['school']->id)->where('attendance_date', $today)->exists())->toBeFalse();
    $this->post('/admin/attendance/student', ['date' => $today, 'records' => [attendanceMark($student->id, 2)]])->assertSessionHasNoErrors();
    expect(StudentAttendanceRecord::withTrashed()->where('school_id', $school['school']->id)->where('attendance_date', $today)->first()->attendance_leave_id)->toBeNull();
});

test('attendance refuses other schools people and history', function () {
    $a = SchoolScenario::create(); $b = SchoolScenario::create(); $staff = attendanceStaff($b);
    $this->actingAs($a['admin'])->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [attendanceMark($staff->id)]])->assertNotFound();
    $this->getJson('/admin/attendance/staff/history/'.$staff->id)->assertNotFound();
    $this->assertDatabaseCount('staff_attendance_records', 0);
});

test('student register is scoped to academic year and saved section with live filtering', function () {
    $s = SchoolScenario::create(); $enrollment = attendanceStudent($s);
    $this->actingAs($s['admin'])->post('/admin/attendance/student', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [attendanceMark($enrollment->id, 0, 'absent')]])->assertSessionHasNoErrors();
    $this->get('/admin/attendance/student?year_id='.$s['year']->id.'&section_id='.$s['section']->id.'&search=Ali&status=absent')
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('people.data', 1)->where('summary.absent', 1));
    expect(StudentAttendanceRecord::first()->section_id)->toBe($s['section']->id);
    expect(DB::select('PRAGMA foreign_key_check'))->toBeEmpty();
});

test('the daily register prioritizes unmarked students and does not count future admissions as missing', function () {
    $s = SchoolScenario::create();
    $marked = attendanceStudent($s);
    $unmarked = attendanceStudent($s);
    $unmarked->student->update(['first_name' => 'Zara']);
    $future = attendanceStudent($s);
    $future->student->update(['first_name' => 'Zed', 'admission_date' => now('Asia/Karachi')->addDay()->toDateString()]);
    app(AttendanceService::class)->save($s['admin'], 'student', now('Asia/Karachi')->toDateString(), [attendanceMark($marked->id)]);
    $this->actingAs($s['admin'])->get('/admin/attendance/student?year_id='.$s['year']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('people.data.0.first_name', 'Zara')
            ->where('people.data.1.first_name', 'Ali')
            ->where('people.data.2.first_name', 'Zed')
            ->where('summary.unmarked', 1)
            ->where('summary.not_started', 1));
});

test('future admission and hire dates stay visible without allowing an early attendance mark', function () {
    $s = SchoolScenario::create();
    $enrollment = attendanceStudent($s);
    $enrollment->student->update(['admission_date' => now('Asia/Karachi')->addDay()->toDateString()]);
    $staff = attendanceStaff($s);
    $staff->update(['hire_date' => now('Asia/Karachi')->addDay()->toDateString()]);
    $this->actingAs($s['admin']);
    $this->get('/admin/attendance/student?year_id='.$s['year']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('people.data', 1)
            ->where('people.data.0.can_mark', false)->where('people.data.0.status', 'not_started')
            ->where('summary.not_started', 1)->where('years.0.start_date', $s['year']->start_date->toDateString()));
    $this->get('/admin/attendance/staff')->assertOk()->assertInertia(fn (Assert $page) => $page->has('people.data', 1)
        ->where('people.data.0.can_mark', false)->where('people.data.0.status', 'not_started')->where('summary.not_started', 1));
    $this->post('/admin/attendance/student', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [attendanceMark($enrollment->id)]])->assertSessionHasErrors('records');
    $this->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [attendanceMark($staff->id)]])->assertSessionHasErrors('records');
    $this->assertDatabaseCount('student_attendance_records', 0);
    $this->assertDatabaseCount('staff_attendance_records', 0);
});

test('future dates invalid times and corrections without a reason are rejected', function () {
    $s = SchoolScenario::create(); $staff = attendanceStaff($s); $row = attendanceMark($staff->id);
    $this->actingAs($s['admin']);
    $this->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->addDay()->toDateString(), 'records' => [$row]])->assertSessionHasErrors('date');
    $this->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [[...$row, 'check_in' => '10:00', 'check_out' => '09:00']]])->assertSessionHasErrors();
    $this->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [[...$row, 'check_out' => '13:00']]])->assertSessionHasErrors();
    $this->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [[...$row, 'status' => 'absent', 'check_in' => '08:00']]])->assertSessionHasErrors();
    $this->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [$row]])->assertSessionHasNoErrors();
    $this->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [[...$row, 'version' => 1, 'reason' => '']]])->assertSessionHasErrors('records');
});

test('class teachers can delete only their own marks within sixty seconds and cannot manage staff attendance', function () {
    $s = SchoolScenario::create(); $staff = attendanceStaff($s); $e = attendanceStudent($s); $service = app(AttendanceService::class);
    ClassTeacherAssignment::create(['school_id' => $s['school']->id, 'academic_year_id' => $s['year']->id, 'school_class_section_id' => $s['section']->id, 'teacher_profile_id' => $staff->id]);
    $service->save($staff->user, 'student', now('Asia/Karachi')->toDateString(), [attendanceMark($e->id)]);
    $record = StudentAttendanceRecord::firstOrFail();
    $this->travel(59)->seconds();
    $service->delete($staff->user, 'student', $record->id, 1, 'Mistake');
    $service->save($staff->user, 'student', $record->attendance_date, [attendanceMark($e->id, 2)]);
    $this->travel(1)->seconds();
    try { $service->delete($staff->user, 'student', $record->id, 3, 'Too late'); $this->fail('Expired deletion was allowed'); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { expect($exception->getStatusCode())->toBe(403); }
    $this->actingAs($staff->user)->get('/admin/attendance/staff')->assertForbidden();
    $service->delete($s['admin'], 'student', $record->id, 3, 'Admin correction');
    expect($record->fresh()->deleted_at)->not->toBeNull();
});

test('teacher cannot mark an unassigned class and bulk failures roll back all marks', function () {
    $s = SchoolScenario::create(); $staff = attendanceStaff($s); $e = attendanceStudent($s);
    try { app(AttendanceService::class)->save($staff->user, 'student', now('Asia/Karachi')->toDateString(), [attendanceMark($e->id)]); $this->fail('Unassigned class allowed'); }
    catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) { expect($exception->getStatusCode())->toBe(403); }
    $other = SchoolScenario::create(); $foreign = attendanceStaff($other);
    $this->actingAs($s['admin'])->post('/admin/attendance/staff', ['date' => now('Asia/Karachi')->toDateString(), 'records' => [attendanceMark($staff->id), attendanceMark($foreign->id)]])->assertNotFound();
    $this->assertDatabaseCount('staff_attendance_records', 0);
});
