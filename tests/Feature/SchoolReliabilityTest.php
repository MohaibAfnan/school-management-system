<?php

use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\SchoolAdminInvitation;
use App\Models\SchoolClass;
use App\Models\SchoolClassSection;
use App\Models\SchoolRenewalRequest;
use App\Models\SchoolStaffProfile;
use App\Models\SchoolTimetablePeriod;
use App\Models\SchoolTimetableSetting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Queries\StudentDirectoryQuery;
use App\Services\SchoolEmailDeliveryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SchoolScenario;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
});

test('siblings reuse one confirmed guardian and normalized enrollments retain stable login IDs after promotion', function () {
    $s = SchoolScenario::create();
    $this->actingAs($s['admin']);
    $this->post('/admin/students', SchoolScenario::admission($s))->assertSessionHasNoErrors()->assertRedirect();
    $guardian = Guardian::firstOrFail();
    $this->postJson('/admin/students/guardian-lookup', ['guardian_cnic' => '5410100000001'])
        ->assertOk()->assertJsonPath('found', true)->assertJsonPath('guardian.id', $guardian->id);
    $this->post('/admin/students', [...SchoolScenario::admission($s, 'Sara'), 'existing_guardian_id' => $guardian->id])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseCount('guardians', 1);
    $this->assertDatabaseCount('student_guardians', 2);
    $this->assertDatabaseCount('student_enrollments', 2);
    $student = Student::firstOrFail();
    $loginId = $student->user->login_id;
    $nextYear = AcademicYear::create(['school_id' => $s['school']->id, 'name' => 'Next year',
        'start_date' => now()->addYear()->startOfYear(), 'end_date' => now()->addYear()->endOfYear()]);
    $this->post('/admin/transfers/promote', ['from_academic_year_id' => $s['year']->id, 'to_academic_year_id' => $nextYear->id,
        'effective_date' => now()->toDateString(), 'students' => [['student_id' => $student->id, 'action' => 'repeat', 'to_section_id' => $s['section']->id]]])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($student->fresh()->user->login_id)->toBe($loginId);
    $this->assertDatabaseCount('student_enrollments', 3);
    $this->assertDatabaseCount('student_movements', 1);
    $this->assertDatabaseCount('guardians', 1);
    expect(DB::select('PRAGMA foreign_key_check'))->toBeEmpty();
});

test('student profiles and guardian CNIC lookup stay inside the signed in school', function () {
    $one = SchoolScenario::create();
    $this->actingAs($one['admin'])->post('/admin/students', SchoolScenario::admission($one))->assertSessionHasNoErrors();
    $student = Student::firstOrFail();
    $two = SchoolScenario::create();
    $this->actingAs($two['admin'])->get('/admin/students/'.$student->id)->assertNotFound();
    $this->postJson('/admin/students/guardian-lookup', ['guardian_cnic' => '5410100000001'])->assertJsonPath('found', false);
    $this->post('/admin/students', [...SchoolScenario::admission($two), 'existing_guardian_id' => Guardian::first()->id])->assertSessionHasErrors('existing_guardian_id');
});

test('expired school admins reach renewal and approved proof restores access exactly once', function () {
    $s = SchoolScenario::create(false);
    $this->actingAs($s['admin'])->get('/admin/students')->assertRedirect('/subscription');
    $this->get('/subscription')->assertOk();
    $payload = ['plan_id' => $s['plan']->id, 'payment_method' => 'bank_transfer', 'transaction_reference' => 'REF-001', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf')];
    $this->post('/subscription/renew', $payload)->assertSessionHasNoErrors()->assertRedirect();
    $this->post('/subscription/renew', $payload)->assertSessionHasErrors('plan_id');
    $renewal = SchoolRenewalRequest::firstOrFail();
    $s['plan']->update(['price_pkr' => 20000, 'duration_months' => 24]);
    $developer = User::factory()->create(['system_role' => 'platform_admin']);
    $this->actingAs($developer)->post('/developer/renewals/'.$renewal->id.'/review', ['decision' => 'approve'])->assertSessionHasNoErrors();
    $renewal->refresh();
    expect($renewal->status)->toBe('approved');
    $this->assertDatabaseHas('school_subscriptions', ['id' => $renewal->school_subscription_id, 'price_pkr' => 12000]);
    $this->post('/developer/renewals/'.$renewal->id.'/review', ['decision' => 'approve'])->assertConflict();
    expect($s['school']->subscriptions()->count())->toBe(2);
    $this->actingAs($s['admin'])->get('/admin/students')->assertOk();
});

test('renewal receipts are private and students cannot submit school payments', function () {
    $s = SchoolScenario::create(false);
    $other = SchoolScenario::create();
    $this->actingAs($s['admin'])->post('/subscription/renew', ['plan_id' => $s['plan']->id, 'payment_method' => 'easypaisa',
        'transaction_reference' => 'EP-123', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
    $renewal = SchoolRenewalRequest::firstOrFail();
    $this->actingAs($other['admin'])->get('/subscription/receipts/'.$renewal->id)->assertNotFound();
    $student = User::factory()->create(['school_id' => $s['school']->id]);
    $student->schoolMemberships()->create(['school_id' => $s['school']->id, 'role' => 'student', 'is_active' => true]);
    $this->actingAs($student)->get('/subscription')->assertOk();
    $this->post('/subscription/renew', [])->assertForbidden();
    $this->post('/developer/renewals/'.$renewal->id.'/review', ['decision' => 'approve'])->assertForbidden();
});

test('early renewal preserves remaining subscription time and rejected proof can be resubmitted', function () {
    $s = SchoolScenario::create();
    $oldEnd = $s['school']->subscriptions()->first()->ends_at;
    $this->actingAs($s['admin']);
    $payload = ['plan_id' => $s['plan']->id, 'payment_method' => 'bank_transfer', 'transaction_reference' => 'EARLY-1', 'receipt' => UploadedFile::fake()->create('receipt.pdf', 20, 'application/pdf')];
    $this->post('/subscription/renew', $payload)->assertSessionHasNoErrors();
    $developer = User::factory()->create(['system_role' => 'platform_admin']);
    $renewal = SchoolRenewalRequest::firstOrFail();
    $this->actingAs($developer)->post('/developer/renewals/'.$renewal->id.'/review', ['decision' => 'reject', 'review_notes' => 'Amount not received'])->assertSessionHasNoErrors();
    $this->actingAs($s['admin'])->post('/subscription/renew', $payload)->assertSessionHasNoErrors();
    $renewal = SchoolRenewalRequest::latest('id')->first();
    $this->actingAs($developer)->post('/developer/renewals/'.$renewal->id.'/review', ['decision' => 'approve'])->assertSessionHasNoErrors();
    $new = $s['school']->subscriptions()->latest('id')->first();
    expect($new->starts_at->equalTo($oldEnd))->toBeTrue();
    expect($new->ends_at->equalTo($oldEnd->copy()->addMonthsNoOverflow(12)))->toBeTrue();
});

test('failed email is recorded safely and can be retried without recreating an account', function () {
    $service = app(SchoolEmailDeliveryService::class);
    $delivery = $service->record('application_review', 'owner@example.test', 'Review needed', 'Synthetic review message');
    $fakeMail = Mail::getFacadeRoot();
    Mail::swap(Mockery::mock()->shouldReceive('raw')->once()->andThrow(new RuntimeException('SMTP unavailable'))->getMock());
    expect($service->send($delivery))->toBeFalse();
    expect($delivery->fresh()->status)->toBe('failed');
    expect($delivery->fresh()->next_attempt_at)->not->toBeNull();
    Mail::swap($fakeMail);
    $developer = User::factory()->create(['system_role' => 'platform_admin']);
    $this->actingAs($developer)->post('/developer/emails/'.$delivery->id.'/retry')->assertSessionHasNoErrors();
    expect($delivery->fresh()->status)->toBe('sent');
    expect($delivery->fresh()->attempts)->toBe(2);
    $this->post('/developer/emails/'.$delivery->id.'/retry')->assertConflict();
    expect($delivery->fresh()->toArray())->not->toHaveKey('payload');
});

test('fresh invitation invalidates old tokens and accepted invitations cannot be reissued', function () {
    $s = SchoolScenario::create();
    $invitation = SchoolAdminInvitation::create(['school_id' => $s['school']->id, 'name' => 'New Admin', 'email' => 'new@example.test', 'phone' => '03000000000', 'token_hash' => hash('sha256', 'old-token'), 'expires_at' => now()->subDay()]);
    $developer = User::factory()->create(['system_role' => 'platform_admin']);
    $this->actingAs($developer)->post('/developer/invitations/'.$invitation->id.'/resend')->assertSessionHasNoErrors();
    expect($invitation->fresh()->token_hash)->not->toBe(hash('sha256', 'old-token'));
    expect($invitation->fresh()->expires_at->isFuture())->toBeTrue();
    $this->assertDatabaseHas('school_email_deliveries', ['school_admin_invitation_id' => $invitation->id, 'status' => 'sent']);
    $this->get('/school-admin/invitation/old-token')->assertNotFound();
    $invitation->update(['accepted_at' => now()]);
    $this->post('/developer/invitations/'.$invitation->id.'/resend')->assertConflict();
});

test('calendar alias opens academic setup', function () {
    $s = SchoolScenario::create();
    $this->actingAs($s['admin'])->get('/admin/pages/calendar')->assertRedirect('/admin/setup');
});

test('indexed directory search returns the right siblings and respects school and current placement', function () {
    $s = SchoolScenario::create();
    $this->actingAs($s['admin'])->post('/admin/students', SchoolScenario::admission($s))->assertSessionHasNoErrors();
    $student = Student::firstOrFail();
    $query = app(StudentDirectoryQuery::class);
    foreach (['ali', '5410100000001', 'Test Guardian', '03001234567', $student->admission_number] as $term) {
        expect($query->forSchool($s['school']->id, ['search' => $term])->pluck('id')->all())->toBe([$student->id]);
    }
    expect($query->forSchool($s['school']->id, ['search' => '%'])->count())->toBe(0);
    $other = SchoolScenario::create();
    expect($query->forSchool($other['school']->id, ['search' => 'Ali'])->count())->toBe(0);
    $newClass = SchoolClass::create(['school_id' => $s['school']->id, 'name' => 'Grade 9', 'code' => 'G9', 'sort_order' => 9, 'is_active' => true]);
    $section = SchoolClassSection::create(['school_class_id' => $newClass->id, 'name' => 'A', 'is_active' => true]);
    $year = AcademicYear::create(['school_id' => $s['school']->id, 'name' => 'Next', 'start_date' => now()->addYear()->startOfYear(), 'end_date' => now()->addYear()->endOfYear()]);
    $student->enrollments()->create(['school_id' => $s['school']->id, 'academic_year_id' => $year->id, 'school_class_section_id' => $section->id, 'roll_number' => 'NEW-ROLL', 'status' => 'active']);
    expect($query->forSchool($s['school']->id, ['class' => $s['class']->id])->count())->toBe(0);
    expect($query->forSchool($s['school']->id, ['class' => $newClass->id, 'section' => $section->id])->count())->toBe(1);
    expect($query->forSchool($s['school']->id, ['search' => 'NEW-ROLL'])->count())->toBe(1);
});

test('timetable refuses a teacher conflict between two sections', function () {
    $s = SchoolScenario::create();
    $schoolId = $s['school']->id;
    $teacher = SchoolStaffProfile::create(['school_id' => $schoolId, 'employee_number' => 'EMP-1',
        'first_name' => 'Teacher', 'last_name' => 'One', 'staff_category_id' => $s['school']->staffCategories()->where('slug', 'teacher')->value('id'), 'status' => 'active']);
    $subject = Subject::create(['school_id' => $schoolId, 'name' => 'Math', 'code' => 'MATH', 'type' => 'core', 'is_active' => true]);
    $second = SchoolClassSection::create(['school_class_id' => $s['class']->id, 'name' => 'B', 'is_active' => true]);
    $assignments = [];
    foreach ([$s['section'], $second] as $section) {
        $assignments[] = TeachingAssignment::create(['school_id' => $schoolId, 'academic_year_id' => $s['year']->id, 'school_class_section_id' => $section->id, 'subject_id' => $subject->id, 'teacher_profile_id' => $teacher->id]);
    }
    SchoolTimetableSetting::create(['school_id' => $schoolId, 'academic_year_id' => $s['year']->id, 'working_days' => [1, 2, 3, 4, 5]]);
    $period = SchoolTimetablePeriod::create(['school_id' => $schoolId, 'academic_year_id' => $s['year']->id, 'label' => 'Period 1', 'kind' => 'lesson', 'start_time' => '08:00', 'end_time' => '08:45', 'position' => 1]);
    $this->actingAs($s['admin']);
    $this->post('/admin/timetable/entries', ['academic_year_id' => $s['year']->id, 'section_id' => $s['section']->id, 'assignment_id' => $assignments[0]->id, 'period_id' => $period->id, 'weekday' => 1])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('school_timetable_entries', 1);
    $this->post('/admin/timetable/entries', ['academic_year_id' => $s['year']->id, 'section_id' => $second->id, 'assignment_id' => $assignments[1]->id, 'period_id' => $period->id, 'weekday' => 1])->assertSessionHasErrors('slot');
    $this->assertDatabaseCount('school_timetable_entries', 1);
});

test('automatic retries respect backoff and never resend successful mail', function () {
    $service = app(SchoolEmailDeliveryService::class);
    $due = $service->record('application_review', 'owner@example.test', 'Due', 'Synthetic');
    $due->update(['status' => 'failed', 'attempts' => 1, 'next_attempt_at' => now()->subMinute()]);
    $future = $service->record('application_review', 'owner@example.test', 'Future', 'Synthetic');
    $future->update(['status' => 'failed', 'attempts' => 1, 'next_attempt_at' => now()->addHour()]);
    $sent = $service->record('application_review', 'owner@example.test', 'Already sent', 'Synthetic');
    $sent->update(['status' => 'sent', 'attempts' => 1]);
    $this->artisan('school-mail:retry')->assertSuccessful();
    expect($due->fresh()->status)->toBe('sent');
    expect($future->fresh()->attempts)->toBe(1);
    expect($sent->fresh()->attempts)->toBe(1);
});
