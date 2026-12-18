<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResultService
{
    public const FIELDS = ['marks', 'status', 'remarks'];

    public function school(User $actor): int
    {
        abort_unless($actor->is_active && $actor->school_id && $actor->hasRole('school_admin', 'teacher', 'student'), 403);

        return (int) $actor->school_id;
    }

    public function admin(User $actor): int
    {
        $school = $this->school($actor);
        abort_unless($actor->hasRole('school_admin'), 403);

        return $school;
    }

    public function exam(User $actor, int $id, bool $lock = false): object
    {
        $q = DB::table('result_exams')->where('school_id', $this->school($actor))->where('id', $id);

        return ($lock ? $q->lockForUpdate() : $q)->first() ?? abort(404);
    }

    public function assessment(User $actor, int $id): object
    {
        return DB::table('result_assessments')->where('school_id', $this->school($actor))->whereNull('deleted_at')->where('id', $id)->first() ?? abort(404);
    }

    public function teacher(User $actor, object $assessment): void
    {
        abort_unless($actor->hasRole('teacher') && DB::table('teaching_assignments as a')
            ->join('school_staff_profiles as t', 't.id', '=', 'a.teacher_profile_id')
            ->where('a.school_id', $this->school($actor))->where('a.academic_year_id', $assessment->academic_year_id)
            ->where('a.school_class_section_id', $assessment->section_id)->where('a.subject_id', $assessment->subject_id)
            ->where('t.user_id', $actor->id)->where('t.status', 'active')->exists(), 403, 'Only the assigned subject teacher can manage these results.');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['results' => $message]);
    }

    public function audit(User $actor, string $entity, int $id, string $action, mixed $before, mixed $after, ?string $reason = null): void
    {
        DB::table('result_changes')->insert([
            'school_id' => $this->school($actor), 'actor_id' => $actor->id, 'entity' => $entity, 'entity_id' => $id,
            'action' => $action, 'before' => $before === null ? null : json_encode($before),
            'after' => $after === null ? null : json_encode($after), 'reason' => $reason, 'created_at' => now(),
        ]);
    }

    public function saveExam(User $actor, array $data, ?int $id = null): int
    {
        $data['name'] = trim($data['name']);
        $data['version'] = (int) $data['version'];
        $school = $this->admin($actor);

        return DB::transaction(function () use ($actor, $data, $id, $school) {
            $before = $id ? $this->exam($actor, $id, true) : null;
            if ($before && ($before->status !== 'draft' || $before->version !== $data['version'])) {
                $this->fail('Withdraw the exam before editing, and refresh if another administrator changed it.');
            }
            $year = DB::table('academic_years')->where('school_id', $school)->where('id', $data['academic_year_id'])->first() ?? abort(404);
            if ($before && $before->academic_year_id !== (int) $year->id) {
                $this->fail('An existing exam cannot be moved to another academic year.');
            }
            if ($data['exam_date'] < substr($year->start_date, 0, 10) || $data['exam_date'] > substr($year->end_date, 0, 10)) {
                $this->fail('Choose an exam date within the selected academic year.');
            }
            if (DB::table('result_exams')->where('school_id', $school)->where('academic_year_id', $year->id)->where('name', $data['name'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                $this->fail('An exam with this name already exists in this academic year.');
            }
            $bands = collect($data['bands']);
            if (! $bands->contains(fn ($band) => (float) $band['minimum_percent'] === 0.0) || $bands->pluck('minimum_percent')->map(fn ($v) => (float) $v)->unique()->count() !== $bands->count()) {
                $this->fail('Grade boundaries must be unique and include a band starting at 0%.');
            }
            $values = ['name' => trim($data['name']), 'exam_date' => $data['exam_date'], 'version' => ($before->version ?? 0) + 1, 'updated_at' => now()];
            if ($id) {
                DB::table('result_exams')->where('id', $id)->update($values);
            } else {
                $id = DB::table('result_exams')->insertGetId($values + ['school_id' => $school, 'academic_year_id' => $year->id, 'status' => 'draft', 'created_at' => now()]);
            }
            $previousBands = DB::table('result_grade_bands')->where('exam_id', $id)->get(['label', 'minimum_percent'])->all();
            DB::table('result_grade_bands')->where('exam_id', $id)->delete();
            foreach ($bands as $band) {
                DB::table('result_grade_bands')->insert(['school_id' => $school, 'exam_id' => $id, 'label' => trim($band['label']), 'minimum_percent' => $band['minimum_percent']]);
            }
            $this->audit($actor, 'exam', $id, $before ? 'updated' : 'created', $before ? (array) $before + ['bands' => $previousBands] : null, $values + ['bands' => $bands->all()], $data['reason'] ?? null);

            return $id;
        });
    }

    public function saveAssessment(User $actor, int $examId, array $data, ?int $id = null): int
    {
        $school = $this->admin($actor);
        if ((float) $data['passing_marks'] > (float) $data['maximum_marks']) {
            $this->fail('Passing marks cannot exceed maximum marks.');
        }

        return DB::transaction(function () use ($actor, $examId, $data, $id, $school) {
            $exam = $this->exam($actor, $examId, true);
            if ($exam->status !== 'draft') {
                $this->fail('Withdraw this exam before changing its subjects.');
            }
            $before = $id ? $this->assessment($actor, $id) : null;
            if ($before && $before->exam_id !== $examId) {
                abort(404);
            }
            if ($before && ((int) $before->section_id !== (int) $data['section_id'] || (int) $before->subject_id !== (int) $data['subject_id'])) {
                $this->fail('Section and subject cannot change after an assessment is created.');
            }
            if (! DB::table('teaching_assignments')->where('school_id', $school)->where('academic_year_id', $exam->academic_year_id)
                ->where('school_class_section_id', $data['section_id'])->where('subject_id', $data['subject_id'])->exists()) {
                $this->fail('Add this subject to the section in Teaching assignments first.');
            }
            $existing = DB::table('result_assessments')->where('exam_id', $examId)->where('section_id', $data['section_id'])->where('subject_id', $data['subject_id'])->when($id, fn ($q) => $q->where('id', '!=', $id))->first();
            if ($existing && ! $existing->deleted_at) {
                $this->fail('This subject is already in the exam for this section.');
            }
            if ($existing && $existing->deleted_at && ! $id) {
                $id = $existing->id;
                $before = $existing;
            }
            if ($id && DB::table('result_entries as r')->join('result_candidates as c', 'c.id', '=', 'r.candidate_id')->where('c.assessment_id', $id)->where('r.marks', '>', $data['maximum_marks'])->exists()) {
                $this->fail('Maximum marks cannot be lower than marks already recorded.');
            }
            $values = ['maximum_marks' => $data['maximum_marks'], 'passing_marks' => $data['passing_marks'], 'updated_at' => now()];
            if ($id) {
                DB::table('result_assessments')->where('id', $id)->update($values + ['deleted_at' => null]);
            } else {
                $id = DB::table('result_assessments')->insertGetId($values + ['school_id' => $school, 'academic_year_id' => $exam->academic_year_id, 'exam_id' => $examId, 'section_id' => $data['section_id'], 'subject_id' => $data['subject_id'], 'created_at' => now()]);
            }
            $this->syncCandidates($actor, $id);
            $this->audit($actor, 'assessment', $id, $existing?->deleted_at ? 'restored' : ($before ? 'updated' : 'created'), $before, $values);

            return $id;
        });
    }

    public function syncCandidates(User $actor, int $assessmentId): void
    {
        $this->admin($actor);
        DB::transaction(function () use ($actor, $assessmentId) {
            $a = $this->assessment($actor, $assessmentId);
            $exam = $this->exam($actor, $a->exam_id, true);
            if ($exam->status !== 'draft') {
                $this->fail('Withdraw the exam before adding students.');
            }
            DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
                ->where('e.school_id', $a->school_id)->where('e.academic_year_id', $a->academic_year_id)
                ->where('e.school_class_section_id', $a->section_id)->where('e.status', 'active')->where('s.status', 'active')
                ->where(fn ($q) => $q->whereNull('s.admission_date')->orWhereDate('s.admission_date', '<=', $exam->exam_date))
                ->select('e.id')->orderBy('e.id')->chunk(500, function ($rows) use ($a) {
                    $values = $rows->map(fn ($row) => ['school_id' => $a->school_id, 'academic_year_id' => $a->academic_year_id, 'assessment_id' => $a->id, 'enrollment_id' => $row->id, 'created_at' => now(), 'updated_at' => now()])->all();
                    DB::table('result_candidates')->insertOrIgnore($values);
                });
        });
    }

    public function saveMarks(User $actor, int $assessmentId, array $rows, ?string $reason): void
    {
        DB::transaction(function () use ($actor, $assessmentId, $rows, $reason) {
            $a = $this->assessment($actor, $assessmentId);
            $exam = $this->exam($actor, $a->exam_id, true);
            $admin = $actor->hasRole('school_admin');
            if (! $admin) {
                $this->teacher($actor, $a);
            }
            foreach ($rows as $row) {
                $candidate = DB::table('result_candidates')->where('school_id', $a->school_id)->where('assessment_id', $a->id)->where('id', $row['candidate_id'])->first() ?? abort(404);
                $entry = DB::table('result_entries')->where('candidate_id', $candidate->id)->lockForUpdate()->first();
                if (($entry->version ?? 0) !== $row['version']) {
                    $this->fail('A result was changed in another session. Refresh before saving.');
                }
                $values = ['marks' => $row['status'] === 'scored' ? $row['marks'] : null, 'status' => $row['status'], 'remarks' => trim($row['remarks'] ?? '') ?: null];
                if ($row['status'] === 'scored' && ($row['marks'] === null || $row['marks'] < 0 || $row['marks'] > $a->maximum_marks)) {
                    $this->fail('Marks must be between 0 and the subject maximum.');
                }
                if (! $admin && $row['status'] === 'pending') {
                    $this->fail('Only an administrator can clear a recorded result.');
                }
                $changed = array_values(array_filter(self::FIELDS, function ($key) use ($entry, $values) {
                    if (! $entry) {
                        return true;
                    }

                    return $key === 'marks' ? ($entry->marks === null) !== ($values['marks'] === null) || ($entry->marks !== null && (float) $entry->marks !== (float) $values['marks']) : ($entry->$key ?? null) !== $values[$key];
                }));
                if ($entry && ! $changed) {
                    continue;
                }
                if ($admin && ($entry || $exam->status === 'published') && ! trim($reason ?? '')) {
                    $this->fail('A reason is required to correct saved or published marks.');
                }
                if ($exam->status === 'published' && (! $entry || $row['status'] === 'pending')) {
                    $this->fail('Withdraw the exam before adding or clearing a published result.');
                }
                $approval = null;
                if (! $admin) {
                    if (! $entry && $exam->status !== 'draft') {
                        $this->fail('New marks can only be entered in a draft exam.');
                    }
                    if ($entry) {
                        $approval = isset($row['approval_id']) ? DB::table('result_correction_requests')->where('school_id', $a->school_id)
                            ->where('entry_id', $entry->id)->where('id', $row['approval_id'])->where('status', 'approved')->lockForUpdate()->first() : null;
                        if ($approval) {
                            if ($approval->forwarded_by !== $actor->id || $approval->expected_version !== $entry->version || ! $approval->expires_at || now()->gte(Carbon::parse($approval->expires_at)) || $approval->consumed_at) {
                                $this->fail('This approval has expired, was used, or refers to an older result. Ask the administrator to review it again.');
                            }
                            if (array_diff($changed, json_decode($approval->allowed_fields, true))) {
                                $this->fail('Only the fields approved by the administrator may change.');
                            }
                        } elseif ($exam->status !== 'draft' || $entry->created_by !== $actor->id || $entry->teacher_edits >= 1 || now()->gte(Carbon::parse($entry->first_submitted_at)->addSeconds(60))) {
                            $this->fail('Your one-edit / 60-second correction window is closed. An administrator must approve the specific fields.');
                        }
                    }
                }
                $values += ['version' => ($entry->version ?? 0) + 1, 'updated_by' => $actor->id, 'updated_at' => now()];
                if ($entry) {
                    $values['teacher_edits'] = $entry->teacher_edits + ((! $admin && ! $approval) ? 1 : 0);
                    DB::table('result_entries')->where('id', $entry->id)->update($values);
                    $id = $entry->id;
                } else {
                    $id = DB::table('result_entries')->insertGetId($values + ['school_id' => $a->school_id, 'candidate_id' => $candidate->id, 'created_by' => $actor->id, 'first_submitted_at' => now(), 'created_at' => now()]);
                }
                if ($approval) {
                    DB::table('result_correction_requests')->where('id', $approval->id)->update(['status' => 'resolved', 'consumed_at' => now(), 'updated_at' => now()]);
                }
                $this->audit($actor, 'entry', $id, $entry ? 'corrected' : 'submitted', $entry, $values, $reason);
            }
        });
    }

    public function publish(User $actor, int $id, int $version, string $action, ?string $reason): void
    {
        $this->admin($actor);
        DB::transaction(function () use ($actor, $id, $version, $action, $reason) {
            $exam = $this->exam($actor, $id, true);
            if ($exam->version !== $version) {
                $this->fail('The exam changed. Refresh before continuing.');
            }
            if ($action === 'publish') {
                if ($exam->status !== 'draft') {
                    $this->fail('This exam is already published.');
                }
                $assessments = DB::table('result_assessments')->where('exam_id', $id)->whereNull('deleted_at')->pluck('id');
                if ($assessments->isEmpty()) {
                    $this->fail('Add at least one subject before publishing.');
                }
                foreach ($assessments as $assessmentId) {
                    $assessment = DB::table('result_assessments')->find($assessmentId);
                    $expected = DB::table('result_candidates as c')->join('result_assessments as a', 'a.id', '=', 'c.assessment_id')
                        ->where('a.exam_id', $id)->whereNull('a.deleted_at')->where('a.section_id', $assessment->section_id)->distinct()->count('c.enrollment_id');
                    if (DB::table('result_candidates')->where('assessment_id', $assessmentId)->count() !== $expected) {
                        $this->fail('Student lists differ between subjects in a section. Sync students for each subject before publishing.');
                    }
                    $candidates = DB::table('result_candidates as c')->leftJoin('result_entries as r', 'r.candidate_id', '=', 'c.id')->where('c.assessment_id', $assessmentId);
                    if (! (clone $candidates)->exists() || (clone $candidates)->where(fn ($q) => $q->whereNull('r.id')->orWhere('r.status', 'pending'))->exists()) {
                        $this->fail('Every subject needs students and completed marks. Missing entries must be marked scored, absent, or exempt.');
                    }
                }
                $values = ['status' => 'published', 'published_at' => now(), 'published_by' => $actor->id];
            } else {
                if ($exam->status !== 'published' || ! trim($reason ?? '')) {
                    $this->fail('Provide a reason to withdraw a published exam.');
                }
                $values = ['status' => 'draft', 'published_at' => null, 'published_by' => null];
            }
            $values += ['version' => $exam->version + 1, 'updated_at' => now()];
            DB::table('result_exams')->where('id', $id)->update($values);
            $this->audit($actor, 'exam', $id, $action, $exam, $values, $reason);
        });
    }

    public function delete(User $actor, string $kind, int $id, string $reason): void
    {
        $this->admin($actor);
        DB::transaction(function () use ($actor, $kind, $id, $reason) {
            $a = $kind === 'assessment' ? $this->assessment($actor, $id) : null;
            $exam = $this->exam($actor, $a?->exam_id ?? $id, true);
            if ($exam->status !== 'draft') {
                $this->fail('Withdraw this exam before deleting setup.');
            }
            if ($a) {
                $hasResults = DB::table('result_entries as r')->join('result_candidates as c', 'c.id', '=', 'r.candidate_id')
                    ->where('c.assessment_id', $id)->exists();
                if ($hasResults) {
                    DB::table('result_assessments')->where('id', $id)->update(['deleted_at' => now(), 'updated_at' => now()]);
                } else {
                    DB::table('result_candidates')->where('assessment_id', $id)->delete();
                    DB::table('result_assessments')->where('id', $id)->delete();
                }
            } else {
                if (DB::table('result_assessments')->where('exam_id', $id)->exists()) {
                    $this->fail('An exam with subject history cannot be deleted. Keep the exam for audit, or restore its subjects.');
                }
                DB::table('result_exams')->where('id', $id)->delete();
            }
            $this->audit($actor, $kind, $id, 'deleted', $a ?? $exam, null, $reason);
        });
    }

    public function entryContext(User $actor, int $entryId): object
    {
        return DB::table('result_entries as r')->join('result_candidates as c', 'c.id', '=', 'r.candidate_id')
            ->join('student_enrollments as e', 'e.id', '=', 'c.enrollment_id')->join('students as s', 's.id', '=', 'e.student_id')
            ->join('result_assessments as a', 'a.id', '=', 'c.assessment_id')->join('result_exams as x', 'x.id', '=', 'a.exam_id')
            ->where('r.school_id', $this->school($actor))->whereNull('a.deleted_at')->where('r.id', $entryId)
            ->select('r.*', 's.user_id as student_user_id', 'a.id as assessment_id', 'x.id as exam_id', 'x.status as exam_status')->first() ?? abort(404);
    }

    public function requestCorrection(User $actor, int $entryId, array $data): int
    {
        abort_unless($actor->hasRole('student'), 403);

        return DB::transaction(function () use ($actor, $entryId, $data) {
            $context = $this->entryContext($actor, $entryId);
            $this->exam($actor, $context->exam_id, true);
            $context = $this->entryContext($actor, $entryId);
            abort_unless($context->student_user_id === $actor->id && $context->exam_status === 'published', 403);
            if (DB::table('result_correction_requests')->where('entry_id', $entryId)->whereIn('status', ['submitted', 'forwarded', 'approved'])->exists()) {
                $this->fail('This result already has an open correction request.');
            }
            $id = DB::table('result_correction_requests')->insertGetId(['school_id' => $actor->school_id, 'entry_id' => $entryId, 'requested_by' => $actor->id,
                'explanation' => $data['explanation'], 'requested_fields' => json_encode($data['fields']), 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($actor, 'request', $id, 'requested', null, $data);

            return $id;
        });
    }

    public function reviewRequest(User $actor, int $id, array $data): void
    {
        DB::transaction(function () use ($actor, $id, $data) {
            $request = DB::table('result_correction_requests')->where('school_id', $this->school($actor))->where('id', $id)->first() ?? abort(404);
            $context = $this->entryContext($actor, $request->entry_id);
            $this->exam($actor, $context->exam_id, true);
            $request = DB::table('result_correction_requests')->where('id', $id)->lockForUpdate()->first();
            $context = $this->entryContext($actor, $request->entry_id);
            if ($actor->hasRole('teacher')) {
                $this->teacher($actor, $this->assessment($actor, $context->assessment_id));
                if ($request->status !== 'submitted' || ! in_array($data['action'], ['forward', 'reject'])) {
                    $this->fail('Only new requests may be forwarded or declined by the assigned teacher.');
                }
                $values = ['status' => $data['action'] === 'forward' ? 'forwarded' : 'rejected', 'forwarded_by' => $actor->id, 'teacher_note' => $data['note']];
            } else {
                $this->admin($actor);
                if (! in_array($request->status, ['forwarded', 'approved']) || ! in_array($data['action'], ['approve', 'reject'])) {
                    $this->fail('The assigned teacher must forward this request before administrator review.');
                }
                $values = ['status' => $data['action'] === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $actor->id, 'admin_note' => $data['note']];
                if ($data['action'] === 'approve') {
                    $allowed = $data['fields'] ?? [];
                    if (! $allowed || array_diff($allowed, json_decode($request->requested_fields, true))) {
                        $this->fail('Approve at least one of the requested fields only.');
                    }
                    $values += ['allowed_fields' => json_encode($allowed), 'expected_version' => $context->version, 'expires_at' => now()->addHours(24), 'consumed_at' => null];
                }
            }
            DB::table('result_correction_requests')->where('id', $id)->update($values + ['updated_at' => now()]);
            $this->audit($actor, 'request', $id, $data['action'], $request, $values, $data['note']);
        });
    }
}
