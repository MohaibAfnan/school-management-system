<?php

use App\Models\SchoolStaffProfile;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\ResultService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SchoolScenario;

beforeEach(function () {
    $this->withoutVite();
});

function resultScenario(): array
{
    $s = SchoolScenario::create();
    $teacher = User::factory()->create(['school_id' => $s['school']->id]);
    $teacher->schoolMemberships()->create(['school_id' => $s['school']->id, 'role' => 'teacher', 'is_active' => true]);
    $staff = SchoolStaffProfile::create(['school_id' => $s['school']->id, 'user_id' => $teacher->id,
        'staff_category_id' => $s['school']->staffCategories()->first()->id, 'employee_number' => 'EMP-'.$teacher->id,
        'first_name' => 'Sara', 'last_name' => 'Khan', 'hire_date' => now()->subYear(), 'status' => 'active']);
    $studentUser = User::factory()->create(['school_id' => $s['school']->id]);
    $studentUser->schoolMemberships()->create(['school_id' => $s['school']->id, 'role' => 'student', 'is_active' => true]);
    $student = Student::create(['school_id' => $s['school']->id, 'user_id' => $studentUser->id, 'first_name' => 'Ali', 'last_name' => 'Khan', 'admission_date' => now()->startOfYear(), 'status' => 'active']);
    $enrollment = StudentEnrollment::create(['school_id' => $s['school']->id, 'student_id' => $student->id, 'academic_year_id' => $s['year']->id,
        'school_class_section_id' => $s['section']->id, 'roll_number' => 'STU-'.$student->id, 'status' => 'active']);
    $subject = Subject::create(['school_id' => $s['school']->id, 'name' => 'Math', 'code' => 'MATH', 'type' => 'core', 'is_active' => true]);
    TeachingAssignment::create(['school_id' => $s['school']->id, 'academic_year_id' => $s['year']->id, 'school_class_section_id' => $s['section']->id, 'subject_id' => $subject->id, 'teacher_profile_id' => $staff->id]);
    $service = app(ResultService::class);
    $exam = $service->saveExam($s['admin'], ['name' => 'First term', 'academic_year_id' => $s['year']->id, 'exam_date' => now()->toDateString(), 'version' => 0,
        'bands' => [['label' => 'A', 'minimum_percent' => 80], ['label' => 'B', 'minimum_percent' => 40], ['label' => 'F', 'minimum_percent' => 0]]]);
    $assessment = $service->saveAssessment($s['admin'], $exam, ['section_id' => $s['section']->id, 'subject_id' => $subject->id, 'maximum_marks' => 100, 'passing_marks' => 40]);
    $candidate = DB::table('result_candidates')->where('assessment_id', $assessment)->value('id');

    return $s + compact('teacher', 'staff', 'studentUser', 'student', 'enrollment', 'subject', 'exam', 'assessment', 'candidate', 'service');
}

function resultRow(array $s, int $version = 0, int $marks = 80): array
{
    return ['candidate_id' => $s['candidate'], 'version' => $version, 'status' => 'scored', 'marks' => $marks, 'remarks' => ''];
}

test('report uses school identity and detailed CSV keeps student text safe', function () {
    $s = resultScenario();
    $s['school']->update(['name' => 'Academy North', 'logo_path' => 'schools/'.$s['school']->id.'/logos/brand.png']);
    $s['student']->update(['first_name' => '=ALI']);
    $s['service']->saveMarks($s['admin'], $s['assessment'], [resultRow($s)], null);
    $this->actingAs($s['admin'])->get('/admin/results/report/'.$s['exam'].'/'.$s['enrollment']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('school-admin/ResultReport')
            ->where('schoolDetails.name', 'Academy North')->has('schoolDetails.logoUrl')
            ->where('subjects.0.class_name', $s['class']->name));

    $response = $this->get('/admin/results/subjects/'.$s['assessment'].'/export')->assertOk();
    $csv = $response->streamedContent();
    $lines = preg_split('/\r\n|\n|\r/', trim($csv));
    expect(str_getcsv(ltrim($lines[0], "\xEF\xBB\xBF")))->toBe(['Subject results']);
    expect(str_getcsv($lines[1]))->toBe(['School', 'Academy North']);
    expect(str_getcsv($lines[2]))->toContain('Current', 'First term');
    $headers = str_getcsv($lines[6]);
    $values = str_getcsv($lines[7]);
    expect($headers)->toBe(['Roll no.', 'Student name', 'Status', 'Marks', 'Maximum', 'Pass mark', 'Percent (%)', 'Grade', 'Outcome', 'Remarks', 'Last update']);
    expect($values[array_search('Student name', $headers)])->toBe("'=ALI Khan");
    expect($values[array_search('Outcome', $headers)])->toBe('Passed');

    $xlsx = $this->get('/admin/results/subjects/'.$s['assessment'].'/export?format=xlsx')->assertOk()->streamedContent();
    $path = tempnam(sys_get_temp_dir(), 'eduminio-xlsx-test-');
    try {
        file_put_contents($path, $xlsx);
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue();
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('<t>Subject results</t>', '<t>Academy North</t>', '<t>=ALI Khan</t>', '<autoFilter ref="A8:K9"');
        expect(simplexml_load_string($sheet))->not->toBeFalse();
        expect(simplexml_load_string($zip->getFromName('xl/styles.xml')))->not->toBeFalse();
        $zip->close();
    } finally {
        @unlink($path);
    }
});

test('published report QR verifies the official result and becomes outdated after a correction', function () {
    $s = resultScenario();
    $s['service']->saveMarks($s['admin'], $s['assessment'], [resultRow($s)], null);
    $s['service']->publish($s['admin'], $s['exam'], 1, 'publish', null);
    $this->actingAs($s['admin']);
    $card = $this->getJson('/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id)->assertOk()->json();
    expect($card['position'])->toBe(['position' => 1, 'cohort_size' => 1]);
    expect($card['verification']['qr'])->toStartWith('data:image/svg+xml;base64,');
    $url = $card['verification']['url'];
    auth()->logout();
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('VerifyReport')->where('valid', true)->where('report.total', 80)->where('report.position.position', 1));
    $this->get($url.'&changed=1')->assertForbidden();
    $s['service']->publish($s['admin'], $s['exam'], 2, 'withdraw', 'Correcting a mark');
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('valid', false));
    $s['service']->saveMarks($s['admin'], $s['assessment'], [resultRow($s, 1, 90)], 'Paper rechecked');
    $s['service']->publish($s['admin'], $s['exam'], 3, 'publish', null);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('valid', false));
    $this->actingAs($s['admin']);
    $fresh = $this->getJson('/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id)->assertOk()->json('verification.url');
    $this->get($fresh)->assertInertia(fn (Assert $page) => $page->where('valid', true)->where('report.total', 90));
});

test('an administrator can preview a saved report before classmates finish their marks', function () {
    $s = resultScenario();
    $other = Student::create(['school_id' => $s['school']->id, 'first_name' => 'Second', 'last_name' => 'Student',
        'admission_date' => now()->startOfYear(), 'status' => 'active']);
    StudentEnrollment::create(['school_id' => $s['school']->id, 'student_id' => $other->id,
        'academic_year_id' => $s['year']->id, 'school_class_section_id' => $s['section']->id,
        'roll_number' => 'STU-'.$other->id, 'status' => 'active']);
    $s['service']->syncCandidates($s['admin'], $s['assessment']);
    $s['service']->saveMarks($s['admin'], $s['assessment'], [resultRow($s)], null);

    $this->actingAs($s['admin'])->get('/admin/results/report/'.$s['exam'].'/'.$s['enrollment']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('school-admin/ResultReport')
            ->where('exam.status', 'draft')->where('total', 80)->where('verification', null)->where('position', null));
    $this->actingAs($s['studentUser'])->getJson('/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id)->assertForbidden();
});

test('class positions rank completed reports across students', function () {
    $s = resultScenario();
    $second = Student::create(['school_id' => $s['school']->id, 'first_name' => 'Sara', 'last_name' => 'Ali',
        'admission_date' => now()->startOfYear(), 'status' => 'active']);
    $enrollment = StudentEnrollment::create(['school_id' => $s['school']->id, 'student_id' => $second->id,
        'academic_year_id' => $s['year']->id, 'school_class_section_id' => $s['section']->id, 'roll_number' => 'STU-'.$second->id, 'status' => 'active']);
    $s['service']->syncCandidates($s['admin'], $s['assessment']);
    $secondCandidate = DB::table('result_candidates')->where('assessment_id', $s['assessment'])->where('enrollment_id', $enrollment->id)->value('id');
    $s['service']->saveMarks($s['admin'], $s['assessment'], [
        resultRow($s, 0, 92),
        ['candidate_id' => $secondCandidate, 'version' => 0, 'status' => 'scored', 'marks' => 82, 'remarks' => ''],
    ], null);
    $s['service']->publish($s['admin'], $s['exam'], 1, 'publish', null);
    $this->actingAs($s['admin'])->getJson('/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id)
        ->assertOk()->assertJsonPath('position.position', 1)->assertJsonPath('position.cohort_size', 2);
    $this->getJson('/results-api/reports/'.$s['exam'].'/'.$enrollment->id)
        ->assertOk()->assertJsonPath('position.position', 2)->assertJsonPath('position.cohort_size', 2);
});

test('results admin register validates marks publishes reports and protects history', function () {
    $s = resultScenario();
    $this->actingAs($s['admin']);
    $this->get('/admin/results?search=Ali')->assertOk()->assertInertia(fn (Assert $page) => $page->component('school-admin/Results')->has('roster.data', 1));
    $this->post('/admin/results/exams/'.$s['exam'].'/publication', ['action' => 'publish', 'version' => 1])->assertSessionHasErrors('results');
    $url = '/results-api/subjects/'.$s['assessment'].'/marks';
    $this->putJson($url, ['records' => [resultRow($s, 0, 101)]])->assertUnprocessable();
    $this->putJson($url, ['records' => [resultRow($s)]])->assertOk();
    $this->putJson($url, ['records' => [resultRow($s, 0, 70)], 'reason' => 'Correction'])->assertUnprocessable();
    $this->putJson($url, ['records' => [resultRow($s, 1, 70)]])->assertUnprocessable();
    $this->putJson($url, ['records' => [resultRow($s, 1, 70)], 'reason' => 'Rechecked paper'])->assertOk();
    $this->post('/admin/results/exams/'.$s['exam'].'/publication', ['action' => 'publish', 'version' => 1])->assertSessionHasNoErrors();
    $this->get('/admin/results/report/'.$s['exam'].'/'.$s['enrollment']->id)->assertOk()->assertInertia(fn (Assert $p) => $p->component('school-admin/ResultReport')->where('outcome', 'Passed'));
    $this->get('/admin/results/subjects/'.$s['assessment'].'/export')->assertOk();
    $this->getJson('/admin/results/entries/'.DB::table('result_entries')->value('id').'/history')->assertJsonCount(2);
    $this->actingAs($s['studentUser'])->getJson('/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id)->assertOk()->assertJsonPath('percentage', 70)->assertJsonPath('grade', 'B');
    $this->getJson('/results-api/my-results')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/results-api/subjects/'.$s['assessment'])->assertForbidden();
    expect(DB::select('PRAGMA foreign_key_check'))->toBeEmpty();
});

test('results teacher gets exactly one correction before sixty seconds and no unassigned access', function () {
    $s = resultScenario();
    $url = '/results-api/subjects/'.$s['assessment'].'/marks';
    $this->actingAs($s['teacher'])->putJson($url, ['records' => [resultRow($s)]])->assertOk();
    $this->travel(59)->seconds();
    $this->putJson($url, ['records' => [resultRow($s, 1, 85)]])->assertOk();
    $this->putJson($url, ['records' => [resultRow($s, 2, 90)]])->assertUnprocessable();
    expect(DB::table('result_entries')->value('teacher_edits'))->toBe(1);
    $other = resultScenario();
    $this->actingAs($other['teacher'])->putJson($url, ['records' => [resultRow($s, 2, 90)]])->assertNotFound();
    $this->actingAs($other['admin'])->getJson('/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id)->assertNotFound();
});

test('results teacher window expires at exactly sixty seconds', function () {
    $s = resultScenario();
    $url = '/results-api/subjects/'.$s['assessment'].'/marks';
    $this->actingAs($s['teacher'])->putJson($url, ['records' => [resultRow($s)]])->assertOk();
    $this->travel(60)->seconds();
    $this->putJson($url, ['records' => [resultRow($s, 1, 85)]])->assertUnprocessable();
});

test('results correction requires teacher forwarding and only approved fields can be edited once', function () {
    $s = resultScenario();
    $url = '/results-api/subjects/'.$s['assessment'].'/marks';
    $s['service']->saveMarks($s['teacher'], $s['assessment'], [resultRow($s)], null);
    $entry = DB::table('result_entries')->value('id');
    $this->actingAs($s['studentUser'])->getJson('/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id)->assertForbidden();
    $s['service']->publish($s['admin'], $s['exam'], 1, 'publish', null);
    $response = $this->postJson('/results-api/entries/'.$entry.'/corrections', ['explanation' => 'Please review the remark.', 'fields' => ['remarks']])->assertCreated();
    $id = $response->json('id');
    $review = '/results-api/corrections/'.$id.'/review';
    $this->actingAs($s['admin'])->postJson($review, ['action' => 'approve', 'note' => 'Approved correction', 'fields' => ['remarks']])->assertUnprocessable();
    $this->actingAs($s['teacher'])->postJson($review, ['action' => 'forward', 'note' => 'I confirm the remark error'])->assertOk();
    $this->actingAs($s['admin'])->postJson($review, ['action' => 'approve', 'note' => 'Correct remarks only', 'fields' => ['marks']])->assertUnprocessable();
    $this->postJson($review, ['action' => 'approve', 'note' => 'Correct remarks only', 'fields' => ['remarks']])->assertOk();
    $this->travel(2)->minutes();
    $row = resultRow($s, 1, 85) + ['approval_id' => $id];
    $row['remarks'] = 'Corrected remark';
    $this->actingAs($s['teacher'])->putJson($url, ['records' => [$row]])->assertUnprocessable();
    $row['marks'] = 80;
    $this->putJson($url, ['records' => [$row]])->assertOk();
    $row['version'] = 2;
    $row['remarks'] = 'Second edit';
    $this->putJson($url, ['records' => [$row]])->assertUnprocessable();
    expect(DB::table('result_correction_requests')->where('id', $id)->value('status'))->toBe('resolved');
});

test('results reject foreign candidate references and preserve saved records on deletion', function () {
    $s = resultScenario();
    $other = resultScenario();
    $this->actingAs($s['admin'])->putJson('/results-api/subjects/'.$s['assessment'].'/marks', ['records' => [resultRow($s), resultRow($other)]])->assertNotFound();
    $this->assertDatabaseCount('result_entries', 0);
    $s['service']->saveMarks($s['admin'], $s['assessment'], [resultRow($s)], null);
    $this->delete('/admin/results/setup/assessment/'.$s['assessment'], ['reason' => 'Remove subject'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('result_entries', 1);
    $this->assertDatabaseHas('result_assessments', ['id' => $s['assessment']]);
    expect(DB::table('result_assessments')->where('id', $s['assessment'])->value('deleted_at'))->not->toBeNull();
    $this->getJson('/results-api/subjects/'.$s['assessment'])->assertNotFound();
    $this->get('/admin/results?exam_id='.$s['exam'])->assertInertia(fn (Assert $page) => $page->has('assessments', 0));
    $this->delete('/admin/setup/academic-years/'.$s['year']->id)->assertSessionHasErrors();
});

test('results exclude exempt subjects and count absence as zero without exposing another students report', function () {
    $s = resultScenario();
    $service = $s['service'];
    $subject = Subject::create(['school_id' => $s['school']->id, 'name' => 'English', 'code' => 'ENG', 'type' => 'core', 'is_active' => true]);
    TeachingAssignment::create(['school_id' => $s['school']->id, 'academic_year_id' => $s['year']->id, 'school_class_section_id' => $s['section']->id, 'subject_id' => $subject->id]);
    $second = $service->saveAssessment($s['admin'], $s['exam'], ['section_id' => $s['section']->id, 'subject_id' => $subject->id, 'maximum_marks' => 50, 'passing_marks' => 20]);
    $secondRow = ['candidate_id' => DB::table('result_candidates')->where('assessment_id', $second)->value('id'), 'version' => 0, 'marks' => null, 'status' => 'exempt'];
    $service->saveMarks($s['admin'], $s['assessment'], [resultRow($s)], null);
    $service->saveMarks($s['admin'], $second, [$secondRow], null);
    $service->publish($s['admin'], $s['exam'], 1, 'publish', null);
    $url = '/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id;
    $this->actingAs($s['studentUser'])->getJson($url)->assertJsonPath('maximum', 100)->assertJsonPath('percentage', 80)->assertJsonPath('outcome', 'Passed');
    $secondRow['version'] = 1;
    $secondRow['status'] = 'absent';
    $service->saveMarks($s['admin'], $second, [$secondRow], 'Confirmed absence');
    $this->getJson($url)->assertJsonPath('maximum', 150)->assertJsonPath('percentage', 53.33)->assertJsonPath('outcome', 'Needs improvement');
    $stranger = User::factory()->create(['school_id' => $s['school']->id]);
    $stranger->schoolMemberships()->create(['school_id' => $s['school']->id, 'role' => 'student', 'is_active' => true]);
    $this->actingAs($stranger)->getJson($url)->assertForbidden();
    $this->getJson('/results-api/my-results')->assertJsonCount(0, 'data');
});

test('results approval expires and rejects a stale result version', function () {
    $s = resultScenario();
    $service = $s['service'];
    $service->saveMarks($s['teacher'], $s['assessment'], [resultRow($s)], null);
    $service->publish($s['admin'], $s['exam'], 1, 'publish', null);
    $entry = DB::table('result_entries')->value('id');
    $id = $service->requestCorrection($s['studentUser'], $entry, ['explanation' => 'Please check score', 'fields' => ['marks']]);
    $service->reviewRequest($s['teacher'], $id, ['action' => 'forward', 'note' => 'Confirmed error']);
    $service->reviewRequest($s['admin'], $id, ['action' => 'approve', 'note' => 'Approved', 'fields' => ['marks']]);
    $this->travel(24)->hours();
    $url = '/results-api/subjects/'.$s['assessment'].'/marks';
    $this->actingAs($s['teacher'])->putJson($url, ['records' => [resultRow($s, 1, 85) + ['approval_id' => $id]]])->assertUnprocessable();
    $service->reviewRequest($s['admin'], $id, ['action' => 'approve', 'note' => 'Renew approval', 'fields' => ['marks']]);
    $service->saveMarks($s['admin'], $s['assessment'], [resultRow($s, 1, 82)], 'Admin rechecked');
    $this->putJson($url, ['records' => [resultRow($s, 2, 85) + ['approval_id' => $id]]])->assertUnprocessable();
});

test('results exam setup supports edit deletion and preserves year tenant constraints', function () {
    $s = resultScenario();
    $this->actingAs($s['admin']);
    $data = ['name' => 'Second term', 'academic_year_id' => $s['year']->id, 'exam_date' => now()->toDateString(), 'version' => '1',
        'bands' => [['label' => 'Pass', 'minimum_percent' => 40], ['label' => 'Fail', 'minimum_percent' => 0]]];
    $this->put('/admin/results/exams/'.$s['exam'], $data)->assertSessionHasNoErrors();
    $this->put('/admin/results/exams/'.$s['exam'], $data)->assertSessionHasErrors();
    $this->delete('/admin/results/setup/assessment/'.$s['assessment'], ['reason' => 'Incorrect subject'])->assertSessionHasNoErrors();
    $this->delete('/admin/results/setup/exam/'.$s['exam'], ['reason' => 'Duplicate exam'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('result_exams', 0);
    $other = SchoolScenario::create();
    $data['academic_year_id'] = $other['year']->id;
    $this->post('/admin/results/exams', $data)->assertNotFound();
});

test('exam setup imports assigned subjects with per subject marks and restores removed history', function () {
    $s = resultScenario();
    $english = Subject::create(['school_id' => $s['school']->id, 'name' => 'English', 'code' => 'ENG', 'type' => 'core', 'is_active' => true]);
    $assignment = TeachingAssignment::create(['school_id' => $s['school']->id, 'academic_year_id' => $s['year']->id,
        'school_class_section_id' => $s['section']->id, 'subject_id' => $english->id, 'teacher_profile_id' => $s['staff']->id]);
    $url = '/admin/results/exams/'.$s['exam'].'/subjects/import';
    $this->actingAs($s['admin'])->post($url, ['items' => [['assignment_id' => $assignment->id, 'maximum_marks' => 10, 'passing_marks' => 20]]])->assertSessionHasErrors();
    $this->assertDatabaseCount('result_assessments', 1);
    $this->actingAs($s['admin'])->post($url, ['items' => [['assignment_id' => $assignment->id, 'maximum_marks' => 50, 'passing_marks' => 20]]])->assertSessionHasNoErrors();
    $assessment = DB::table('result_assessments')->where('exam_id', $s['exam'])->where('subject_id', $english->id)->first();
    expect($assessment->maximum_marks)->toBe(50)->and($assessment->passing_marks)->toBe(20);
    $candidate = DB::table('result_candidates')->where('assessment_id', $assessment->id)->value('id');
    $s['service']->saveMarks($s['admin'], $assessment->id, [['candidate_id' => $candidate, 'version' => 0, 'status' => 'scored', 'marks' => 42]], null);
    $this->delete('/admin/results/setup/assessment/'.$assessment->id, ['reason' => 'Remove from this exam'])->assertSessionHasNoErrors();
    $this->getJson('/results-api/subjects/'.$assessment->id)->assertNotFound();
    $this->get('/admin/results?exam_id='.$s['exam'])->assertInertia(fn (Assert $page) => $page->has('assessments', 1));
    $this->post($url, ['items' => [['assignment_id' => $assignment->id, 'maximum_marks' => 60, 'passing_marks' => 24]]])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('result_assessments', 2);
    $this->assertDatabaseCount('result_entries', 1);
    expect(DB::table('result_assessments')->where('id', $assessment->id)->value('deleted_at'))->toBeNull();
    expect(DB::table('result_assessments')->where('id', $assessment->id)->value('maximum_marks'))->toBe(60);
    $this->post($url, ['items' => [['assignment_id' => $assignment->id, 'maximum_marks' => 60, 'passing_marks' => 24]]])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('result_assessments', 2);
    $other = resultScenario();
    $foreign = TeachingAssignment::where('school_id', $other['school']->id)->firstOrFail();
    $this->post($url, ['items' => [['assignment_id' => $foreign->id, 'maximum_marks' => 100, 'passing_marks' => 40]]])->assertNotFound();
});

test('published exam subjects require withdrawal before removal', function () {
    $s = resultScenario();
    $s['service']->saveMarks($s['admin'], $s['assessment'], [resultRow($s)], null);
    $s['service']->publish($s['admin'], $s['exam'], 1, 'publish', null);

    $this->actingAs($s['admin'])->delete('/admin/results/setup/assessment/'.$s['assessment'], ['reason' => 'Correct exam setup'])->assertSessionHasErrors();
    expect(DB::table('result_assessments')->where('id', $s['assessment'])->value('deleted_at'))->toBeNull();

    $s['service']->publish($s['admin'], $s['exam'], 2, 'withdraw', 'Correct exam setup');
    $this->delete('/admin/results/setup/assessment/'.$s['assessment'], ['reason' => 'Correct exam setup'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/admin/results?year_id='.$s['year']->id.'&exam_id='.$s['exam']);
    expect(DB::table('result_assessments')->where('id', $s['assessment'])->value('deleted_at'))->not->toBeNull();
    $this->assertDatabaseCount('result_entries', 1);
});

test('results guided setup creates the exam and subjects atomically within the school', function () {
    $s = resultScenario();
    $other = resultScenario();
    $assignment = TeachingAssignment::where('school_id', $s['school']->id)->firstOrFail();
    $foreign = TeachingAssignment::where('school_id', $other['school']->id)->firstOrFail();
    $data = ['name' => 'Guided exam', 'academic_year_id' => $s['year']->id, 'exam_date' => now()->toDateString(), 'version' => 0,
        'bands' => [['label' => 'Pass', 'minimum_percent' => 40], ['label' => 'Fail', 'minimum_percent' => 0]],
        'items' => [['assignment_id' => $assignment->id, 'maximum_marks' => 50, 'passing_marks' => 20], ['assignment_id' => $foreign->id, 'maximum_marks' => 50, 'passing_marks' => 20]]];
    $this->actingAs($s['admin'])->post('/admin/results/exams', $data)->assertNotFound();
    $this->assertDatabaseMissing('result_exams', ['name' => 'Guided exam']);
    array_pop($data['items']);
    $this->post('/admin/results/exams', $data)->assertSessionHasNoErrors()->assertRedirect();
    $exam = DB::table('result_exams')->where('name', 'Guided exam')->first();
    $assessment = DB::table('result_assessments')->where('exam_id', $exam->id)->first();
    expect($assessment->maximum_marks)->toBe(50)->and($assessment->passing_marks)->toBe(20);
    $this->assertDatabaseHas('result_candidates', ['assessment_id' => $assessment->id, 'enrollment_id' => $s['enrollment']->id]);
});

test('same day admission appears after syncing every subject in a draft exam', function () {
    $s = resultScenario();
    $date = DB::table('result_exams')->where('id', $s['exam'])->value('exam_date');
    $s['student']->update(['admission_date' => $date]);
    DB::table('result_candidates')->where('assessment_id', $s['assessment'])->delete();

    $this->actingAs($s['admin'])->post('/admin/results/exams/'.$s['exam'].'/sync-students')
        ->assertRedirect()->assertSessionHas('success', 'Added 1 student-subject records. Existing marks were kept.');
    $this->assertDatabaseHas('result_candidates', ['assessment_id' => $s['assessment'], 'enrollment_id' => $s['enrollment']->id]);
    $this->get('/admin/results?exam_id='.$s['exam'].'&class_id='.$s['class']->id.'&section_id='.$s['section']->id)
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('reportStudents.data', 1));

    DB::table('result_candidates')->where('assessment_id', $s['assessment'])->delete();
    $s['student']->update(['admission_date' => \Illuminate\Support\Carbon::parse($date)->addDay()]);
    $this->post('/admin/results/exams/'.$s['exam'].'/sync-students')->assertRedirect()
        ->assertSessionHas('success', 'No new eligible students found. Check the exam date, academic year, class and section, and active enrollment.');
    $this->assertDatabaseMissing('result_candidates', ['assessment_id' => $s['assessment'], 'enrollment_id' => $s['enrollment']->id]);
});

test('results student editor saves all subjects atomically and rejects stale or foreign records', function () {
    $s = resultScenario();
    $subject = Subject::create(['school_id' => $s['school']->id, 'name' => 'English', 'code' => 'ENG', 'type' => 'core', 'is_active' => true]);
    TeachingAssignment::create(['school_id' => $s['school']->id, 'academic_year_id' => $s['year']->id, 'school_class_section_id' => $s['section']->id, 'subject_id' => $subject->id]);
    $assessment = $s['service']->saveAssessment($s['admin'], $s['exam'], ['section_id' => $s['section']->id, 'subject_id' => $subject->id, 'maximum_marks' => 50, 'passing_marks' => 20]);
    $row = ['candidate_id' => DB::table('result_candidates')->where('assessment_id', $assessment)->value('id'), 'version' => 0, 'status' => 'scored', 'marks' => 51];
    $url = '/results-api/reports/'.$s['exam'].'/'.$s['enrollment']->id;
    $this->actingAs($s['admin'])->putJson($url, ['records' => [resultRow($s), $row]])->assertUnprocessable();
    $this->assertDatabaseCount('result_entries', 0);
    $row['marks'] = 40;
    $this->putJson($url, ['records' => [resultRow($s), $row]])->assertOk()->assertJsonPath('total', 120)->assertJsonPath('percentage', 80)->assertJsonPath('outcome', 'Passed');
    $row['version'] = 1;
    $row['marks'] = 45;
    $this->putJson($url, ['records' => [$row, resultRow($s)], 'reason' => 'Stale batch'])->assertUnprocessable();
    $this->assertDatabaseHas('result_entries', ['candidate_id' => $row['candidate_id'], 'marks' => 40, 'version' => 1]);
    $this->actingAs($s['teacher'])->putJson($url, ['records' => [$row]])->assertForbidden();
    $other = resultScenario();
    $this->actingAs($other['admin'])->putJson($url, ['records' => [$row]])->assertNotFound();
    $this->actingAs($s['admin'])->putJson($url, ['records' => [resultRow($other)], 'reason' => 'Wrong student'])->assertNotFound();
});

test('results student filters and summaries match incomplete passed absent and exempt reports', function () {
    $s = resultScenario();
    $base = '/admin/results?exam_id='.$s['exam'].'&year_id='.$s['year']->id;
    $this->actingAs($s['admin'])->get($base.'&result_state=incomplete&search=Ali%20Khan')->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 1)->where('reportStudents.data.0.completed_count', 0));
    $this->get($base.'&class_id='.$s['section']->school_class_id.'&section_id='.$s['section']->id.'&subject_id='.$s['subject']->id)->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 1));
    $this->get($base.'&class_id=999999')->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 0));
    $this->get($base.'&section_id=999999')->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 0));
    $s['service']->saveMarks($s['admin'], $s['assessment'], [resultRow($s)], null);
    $this->get($base.'&result_state=passed&sort=percentage&per_page=50')->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 1)->where('reportStudents.data.0.percentage', 80));
    $this->get($base.'&result_state=incomplete')->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 0));
    $row = resultRow($s, 1); $row['status'] = 'absent'; $row['marks'] = null;
    $s['service']->saveMarks($s['admin'], $s['assessment'], [$row], 'Confirmed absence');
    $this->get($base.'&result_state=absent')->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 1)->where('reportStudents.data.0.percentage', 0));
    $this->get($base.'&result_state=needs_attention')->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 1));
    $row['version'] = 2; $row['status'] = 'exempt';
    $s['service']->saveMarks($s['admin'], $s['assessment'], [$row], 'Approved exemption');
    $this->get($base.'&result_state=exempt')->assertInertia(fn (Assert $p) => $p->has('reportStudents.data', 1)->where('reportStudents.data.0.percentage', null));
});
