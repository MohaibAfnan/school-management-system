<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\User;
use App\Services\ReportCardSeal;
use App\Services\ResultSpreadsheetWriter;
use App\Services\ResultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ResultController extends Controller
{
    public function __construct(private ResultService $results) {}

    public function index(Request $request)
    {
        $school = $this->results->admin($request->user());
        $filters = $request->validate([
            'year_id' => ['nullable', 'integer'], 'exam_id' => ['nullable', 'integer'], 'assessment_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'], 'section_id' => ['nullable', 'integer'], 'class_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['all', 'pending', 'scored', 'absent', 'exempt'])],
            'tab' => ['nullable', Rule::in(['register', 'reports', 'requests', 'setup'])],
            'subject_id' => ['nullable', 'integer'],
            'result_state' => ['nullable', Rule::in(['all', 'incomplete', 'complete', 'passed', 'needs_attention', 'absent', 'exempt'])],
            'sort' => ['nullable', Rule::in(['name', 'roll', 'completion', 'percentage'])],
            'per_page' => ['nullable', Rule::in([30, 50, 100])],
            'request_status' => ['nullable', Rule::in(['all', 'submitted', 'forwarded', 'approved', 'rejected', 'resolved'])],
        ]);
        $years = DB::table('academic_years')->where('school_id', $school)->orderByDesc('is_current')->orderByDesc('start_date')->get(['id', 'name', 'start_date', 'end_date']);
        $filters = array_replace(['year_id' => $years->first()?->id, 'search' => '', 'status' => 'all', 'tab' => 'reports', 'class_id' => null, 'subject_id' => null, 'result_state' => 'all', 'sort' => 'name', 'per_page' => 30, 'request_status' => 'all', 'section_id' => null], array_filter($filters, fn ($v) => $v !== null));
        if ($filters['year_id']) {
            abort_unless($years->contains('id', (int) $filters['year_id']), 404);
        }
        $exams = DB::table('result_exams')->where('school_id', $school)->where('academic_year_id', $filters['year_id'])->orderByDesc('exam_date')->get();
        $filters['exam_id'] = $filters['exam_id'] ?? $exams->first()?->id;
        $exam = $exams->firstWhere('id', (int) $filters['exam_id']);
        if ($filters['exam_id']) {
            abort_unless($exam, 404);
        }
        $assessments = DB::table('result_assessments as a')->join('school_class_sections as sec', 'sec.id', '=', 'a.section_id')
            ->join('school_classes as cl', 'cl.id', '=', 'sec.school_class_id')->join('subjects as sub', 'sub.id', '=', 'a.subject_id')
            ->where('a.school_id', $school)->where('a.exam_id', $exam?->id)->whereNull('a.deleted_at')
            ->select('a.*', 'cl.id as class_id', 'sub.name as subject_name', 'sec.name as section_name', 'cl.name as class_name')
            ->selectRaw('(SELECT COUNT(*) FROM result_candidates c WHERE c.assessment_id = a.id) as candidate_count')
            ->selectRaw("(SELECT COUNT(*) FROM result_candidates c JOIN result_entries r ON r.candidate_id = c.id WHERE c.assessment_id = a.id AND r.status != 'pending') as completed_count")
            ->orderBy('cl.sort_order')->orderBy('sec.name')->orderBy('sub.name')->get();
        $filters['assessment_id'] = $filters['assessment_id'] ?? $assessments->first()?->id;
        $assessment = $assessments->firstWhere('id', (int) $filters['assessment_id']);
        if ($filters['assessment_id']) {
            abort_unless($assessment, 404);
        }
        $assignments = DB::table('teaching_assignments as a')->join('school_class_sections as s', 's.id', '=', 'a.school_class_section_id')
            ->join('school_classes as c', 'c.id', '=', 's.school_class_id')->join('subjects as sub', 'sub.id', '=', 'a.subject_id')
            ->where('a.school_id', $school)->where('a.academic_year_id', $filters['year_id'])
            ->get(['a.id as assignment_id', 'a.school_class_section_id as section_id', 'a.subject_id', 'c.id as class_id', 'c.name as class_name', 's.name as section_name', 'sub.name as subject_name']);

        return Inertia::render('school-admin/Results', [
            'schoolName' => $request->user()->school->name, 'today' => now('Asia/Karachi')->toDateString(), 'years' => $years, 'exams' => $exams, 'exam' => $exam,
            'bands' => $exam ? DB::table('result_grade_bands')->where('exam_id', $exam->id)->orderByDesc('minimum_percent')->get() : [],
            'assessments' => $assessments, 'assessment' => $assessment, 'assignments' => $assignments, 'filters' => $filters,
            'roster' => $assessment ? $this->roster($assessment->id, $filters)->paginate(30, ['*'], 'page')->withQueryString() : null,
            'reportStudents' => $exam ? $this->reportStudents($school, $exam->id, $filters)->paginate((int) $filters['per_page'], ['*'], 'report_page')->withQueryString() : null,
            'requests' => $this->requestQuery($request->user(), $filters['request_status'], $exam?->id)->paginate(20, ['*'], 'request_page')->withQueryString()->through(fn ($row) => $this->decodeRequest($row)),
        ]);
    }

    private function search($query, string $term, string $prefix = 's')
    {
        $term = trim($term);
        if ($term !== '') {
            $escape = fn ($text) => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';
            $query->where(function ($q) use ($term, $prefix, $escape) {
                $q->whereRaw("e.roll_number LIKE ? ESCAPE '\\'", [$escape($term)])
                    ->orWhere(function ($names) use ($term, $prefix, $escape) {
                        foreach (preg_split('/\s+/', $term) as $word) {
                            $names->where(fn ($part) => $part->whereRaw("$prefix.first_name LIKE ? ESCAPE '\\'", [$escape($word)])
                                ->orWhereRaw("$prefix.last_name LIKE ? ESCAPE '\\'", [$escape($word)]));
                        }
                    });
            });
        }
        return $query;
    }

    private function roster(int $assessmentId, array $filters)
    {
        $query = DB::table('result_candidates as c')->join('student_enrollments as e', 'e.id', '=', 'c.enrollment_id')
            ->join('students as s', 's.id', '=', 'e.student_id')->leftJoin('result_entries as r', 'r.candidate_id', '=', 'c.id')
            ->where('c.assessment_id', $assessmentId)
            ->select('c.id as candidate_id', 'e.id as enrollment_id', 's.id as student_id', 's.first_name', 's.last_name', 's.photo_path',
                'e.roll_number', 'r.id as entry_id', 'r.marks', 'r.remarks', 'r.first_submitted_at', 'r.teacher_edits', 'r.created_by', 'r.updated_at')
            ->selectRaw("COALESCE(r.version, 0) as version, COALESCE(r.status, 'pending') as status");
        if (($filters['status'] ?? 'all') === 'pending') {
            $query->where(fn ($q) => $q->whereNull('r.id')->orWhere('r.status', 'pending'));
        } elseif (($filters['status'] ?? 'all') !== 'all') {
            $query->where('r.status', $filters['status']);
        }

        return $this->search($query, $filters['search'] ?? '')->orderBy('s.first_name')->orderBy('c.id');
    }

    private function reportStudents(int $school, int $exam, array $filters)
    {
        $summary = DB::table('result_candidates as c')->join('result_assessments as a', 'a.id', '=', 'c.assessment_id')
            ->join('school_class_sections as sec', 'sec.id', '=', 'a.section_id')
            ->join('school_classes as cl', 'cl.id', '=', 'sec.school_class_id')
            ->leftJoin('result_entries as r', 'r.candidate_id', '=', 'c.id')
            ->where('a.school_id', $school)->where('a.exam_id', $exam)->whereNull('a.deleted_at')
            ->groupBy('c.enrollment_id')->select('c.enrollment_id')
            ->selectRaw("COUNT(*) as subject_count, SUM(CASE WHEN r.status IS NOT NULL AND r.status != 'pending' THEN 1 ELSE 0 END) as completed_count,
                SUM(CASE WHEN r.status = 'scored' THEN r.marks ELSE 0 END) as earned,
                SUM(CASE WHEN r.status = 'exempt' THEN 0 ELSE a.maximum_marks END) as maximum,
                SUM(CASE WHEN r.status = 'absent' THEN 1 ELSE 0 END) as absent_count,
                SUM(CASE WHEN r.status = 'exempt' THEN 1 ELSE 0 END) as exempt_count,
                SUM(CASE WHEN r.status = 'absent' OR (r.status = 'scored' AND r.marks < a.passing_marks) THEN 1 ELSE 0 END) as failed_count,
                MIN(cl.name) as class_name, MIN(sec.name) as section_name");
        $query = DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->joinSub($summary, 'summary', 'summary.enrollment_id', '=', 'e.id')
            ->where('e.school_id', $school)
            ->whereExists(function ($q) use ($exam, $filters) {
                $q->selectRaw('1')->from('result_candidates as c')->join('result_assessments as a', 'a.id', '=', 'c.assessment_id')
                    ->whereColumn('c.enrollment_id', 'e.id')->where('a.exam_id', $exam)->whereNull('a.deleted_at')
                    ->when($filters['class_id'] ?? null, fn ($q, $class) => $q->whereIn('a.section_id', DB::table('school_class_sections')->where('school_class_id', $class)->select('id')))
                    ->when($filters['section_id'] ?? null, fn ($q, $section) => $q->where('a.section_id', $section))
                    ->when($filters['subject_id'] ?? null, fn ($q, $subject) => $q->where('a.subject_id', $subject));
            })->select('e.id as enrollment_id', 'e.roll_number', 's.id as student_id', 's.first_name', 's.last_name', 's.photo_path',
                'summary.subject_count', 'summary.completed_count', 'summary.earned', 'summary.maximum', 'summary.failed_count', 'summary.absent_count', 'summary.exempt_count', 'summary.class_name', 'summary.section_name')
            ->selectRaw('CASE WHEN summary.completed_count = summary.subject_count AND summary.maximum > 0 THEN ROUND(summary.earned * 100.0 / summary.maximum, 2) ELSE NULL END as percentage');
        $state = $filters['result_state'] ?? 'all';
        if ($state === 'incomplete') $query->whereColumn('summary.completed_count', '<', 'summary.subject_count');
        if (in_array($state, ['complete', 'passed', 'needs_attention', 'exempt'])) $query->whereColumn('summary.completed_count', 'summary.subject_count');
        if ($state === 'passed') $query->where('summary.failed_count', 0)->where('summary.maximum', '>', 0);
        if ($state === 'needs_attention') $query->where('summary.failed_count', '>', 0);
        if ($state === 'absent') $query->where('summary.absent_count', '>', 0);
        if ($state === 'exempt') $query->whereColumn('summary.exempt_count', 'summary.subject_count');
        $query = $this->search($query, $filters['search'] ?? '');
        match ($filters['sort'] ?? 'name') {
            'roll' => $query->orderBy('e.roll_number'),
            'completion' => $query->orderByRaw('summary.completed_count * 1.0 / summary.subject_count'),
            'percentage' => $query->orderByDesc('percentage'),
            default => $query->orderBy('s.first_name')->orderBy('s.last_name'),
        };
        return $query->orderBy('e.id');
    }

    public function saveExam(Request $request, ?int $exam = null)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'academic_year_id' => ['required', 'integer'],
            'exam_date' => ['required', 'date_format:Y-m-d'], 'version' => ['required', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'bands' => ['required', 'array', 'min:2', 'max:12'], 'bands.*.label' => ['required', 'string', 'max:20', 'distinct'],
            'bands.*.minimum_percent' => ['required', 'numeric', 'between:0,100'],
            'items' => ['sometimes', 'array', 'min:1', 'max:500'],
            'items.*.assignment_id' => ['required', 'integer', 'distinct'],
            'items.*.maximum_marks' => ['required', 'numeric', 'between:1,10000'],
            'items.*.passing_marks' => ['required', 'numeric', 'min:0', 'lte:items.*.maximum_marks'],
        ]);
        $id = DB::transaction(function () use ($request, $data, $exam) {
            $id = $this->results->saveExam($request->user(), $data, $exam);
            foreach ($data['items'] ?? [] as $item) {
                $assignment = DB::table('teaching_assignments')->where('school_id', $request->user()->school_id)
                    ->where('academic_year_id', $data['academic_year_id'])->where('id', $item['assignment_id'])->first() ?? abort(404);
                $this->results->saveAssessment($request->user(), $id, ['section_id' => $assignment->school_class_section_id,
                    'subject_id' => $assignment->subject_id, 'maximum_marks' => $item['maximum_marks'], 'passing_marks' => $item['passing_marks']]);
            }
            return $id;
        });

        return redirect()->route('admin.results.index', ['year_id' => $data['academic_year_id'], 'exam_id' => $id])->with('success', 'Exam and grading policy saved.');
    }

    public function saveAssessment(Request $request, int $exam, ?int $assessment = null)
    {
        $data = $request->validate(['section_id' => ['required', 'integer'], 'subject_id' => ['required', 'integer'],
            'maximum_marks' => ['required', 'numeric', 'min:1', 'max:10000'], 'passing_marks' => ['required', 'numeric', 'min:0', 'lte:maximum_marks']]);
        $id = $this->results->saveAssessment($request->user(), $exam, $data, $assessment);
        $year = $this->results->exam($request->user(), $exam)->academic_year_id;

        return redirect()->route('admin.results.index', ['year_id' => $year, 'exam_id' => $exam, 'assessment_id' => $id])->with('success', 'Exam subject saved and eligible students added.');
    }

    public function importAssessments(Request $request, int $exam)
    {
        $data = $request->validate(['items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.assignment_id' => ['required', 'integer', 'distinct'],
            'items.*.maximum_marks' => ['required', 'numeric', 'min:1', 'max:10000'],
            'items.*.passing_marks' => ['required', 'numeric', 'min:0', 'lte:items.*.maximum_marks']]);
        $actor = $request->user();
        $school = $this->results->admin($actor);
        $session = $this->results->exam($actor, $exam);
        $assignments = DB::table('teaching_assignments')->where('school_id', $school)
            ->where('academic_year_id', $session->academic_year_id)->whereIn('id', array_column($data['items'], 'assignment_id'))
            ->get(['id', 'school_class_section_id', 'subject_id'])->keyBy('id');
        abort_unless($assignments->count() === count($data['items']), 404);
        DB::transaction(function () use ($actor, $exam, $data, $assignments) {
            foreach ($data['items'] as $item) {
                $assignment = $assignments[(int) $item['assignment_id']];
                $active = DB::table('result_assessments')->where('exam_id', $exam)
                    ->where('section_id', $assignment->school_class_section_id)->where('subject_id', $assignment->subject_id)
                    ->whereNull('deleted_at')->exists();
                if ($active) {
                    continue;
                }
                $this->results->saveAssessment($actor, $exam, ['section_id' => $assignment->school_class_section_id,
                    'subject_id' => $assignment->subject_id, 'maximum_marks' => $item['maximum_marks'], 'passing_marks' => $item['passing_marks']]);
            }
        });

        return back()->with('success', 'Selected class subjects added to the exam. Edit each subject to adjust its marks later.');
    }

    public function sync(Request $request, int $assessment)
    {
        $this->results->syncCandidates($request->user(), $assessment);

        return back()->with('success', 'New eligible students added. Existing candidates and marks are preserved.');
    }

    public function syncExamStudents(Request $request, int $exam)
    {
        $actor = $request->user();
        $this->results->admin($actor);
        $added = DB::transaction(function () use ($actor, $exam) {
            $session = $this->results->exam($actor, $exam, true);
            abort_unless($session->status === 'draft', 422, 'Withdraw the exam before adding students.');
            $ids = DB::table('result_assessments')->where('school_id', $actor->school_id)
                ->where('exam_id', $exam)->whereNull('deleted_at')->pluck('id');
            $before = DB::table('result_candidates')->where('school_id', $actor->school_id)
                ->whereIn('assessment_id', $ids)->count();
            foreach ($ids as $id) {
                $this->results->syncCandidates($actor, (int) $id);
            }

            return DB::table('result_candidates')->where('school_id', $actor->school_id)
                ->whereIn('assessment_id', $ids)->count() - $before;
        });

        return back()->with('success', $added > 0
            ? "Added {$added} student-subject records. Existing marks were kept."
            : 'No new eligible students found. Check the exam date, academic year, class and section, and active enrollment.');
    }

    public function saveMarks(Request $request, int $assessment)
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'], 'records' => ['required', 'array', 'min:1', 'max:30'],
            'records.*.candidate_id' => ['required', 'integer', 'distinct'], 'records.*.version' => ['required', 'integer', 'min:0'],
            'records.*.status' => ['required', Rule::in(['pending', 'scored', 'absent', 'exempt'])],
            'records.*.marks' => ['nullable', 'numeric', 'min:0', 'max:10000'], 'records.*.remarks' => ['nullable', 'string', 'max:1000'],
            'records.*.approval_id' => ['nullable', 'integer'],
        ]);
        $data['records'] = array_map(fn ($row) => [...$row, 'version' => (int) $row['version'], 'marks' => $row['marks'] ?? null], $data['records']);
        $this->results->saveMarks($request->user(), $assessment, $data['records'], $data['reason'] ?? null);

        return $request->expectsJson() ? response()->json(['message' => 'Marks saved.']) : back()->with('success', 'Marks saved. Every change is recorded in history.');
    }

    public function publish(Request $request, int $exam)
    {
        $data = $request->validate(['version' => ['required', 'integer'], 'action' => ['required', Rule::in(['publish', 'withdraw'])], 'reason' => ['nullable', 'string', 'max:1000']]);
        $this->results->publish($request->user(), $exam, (int) $data['version'], $data['action'], $data['reason'] ?? null);

        return back()->with('success', $data['action'] === 'publish' ? 'Results published. Students can now view their own report cards.' : 'Results withdrawn from student access.');
    }

    public function destroy(Request $request, string $kind, int $id)
    {
        abort_unless(in_array($kind, ['exam', 'assessment']), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $assessment = $kind === 'assessment' ? $this->results->assessment($request->user(), $id) : null;
        $exam = $this->results->exam($request->user(), $assessment?->exam_id ?? $id);
        $this->results->delete($request->user(), $kind, $id, $data['reason']);

        return redirect()->route('admin.results.index', $kind === 'assessment'
            ? ['year_id' => $exam->academic_year_id, 'exam_id' => $exam->id]
            : ['year_id' => $exam->academic_year_id])
            ->with('success', $kind === 'assessment'
                ? 'Subject removed from this exam. Saved results and history remain available if you add it again.'
                : 'Empty exam removed. The action remains in history.');
    }

    public function report(Request $request, int $exam, int $enrollment)
    {
        $actor = $request->user();
        $x = $this->results->exam($actor, $exam);
        $student = DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->join('academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->where('e.school_id', $actor->school_id)->where('e.id', $enrollment)->where('e.academic_year_id', $x->academic_year_id)
            ->select('s.first_name', 's.last_name', 's.user_id', 's.id as student_id', 's.photo_path', 'e.roll_number', 'y.name as academic_year')->first() ?? abort(404);
        abort_unless($actor->hasRole('school_admin') || ($actor->hasRole('student') && $student->user_id === $actor->id && $x->status === 'published'), 403);
        unset($student->user_id);

        return response()->json($this->reportPayload($x, $student, $exam, $enrollment, $actor->school_id));
    }

    private function reportPayload(object $x, object $student, int $exam, int $enrollment, int $schoolId): array
    {
        $rows = DB::table('result_candidates as c')->join('result_assessments as a', 'a.id', '=', 'c.assessment_id')
            ->join('subjects as sub', 'sub.id', '=', 'a.subject_id')->join('school_class_sections as sec', 'sec.id', '=', 'a.section_id')
            ->join('school_classes as cl', 'cl.id', '=', 'sec.school_class_id')->leftJoin('result_entries as r', 'r.candidate_id', '=', 'c.id')
            ->where('c.enrollment_id', $enrollment)->where('a.exam_id', $exam)->whereNull('a.deleted_at')
            ->where('c.school_id', $schoolId)->where('a.school_id', $schoolId)
            ->get(['sub.name as subject', 'cl.id as class_id', 'cl.name as class_name', 'sec.name as section_name', 'a.maximum_marks', 'a.passing_marks', 'r.id as entry_id', 'r.version', 'c.id as candidate_id', 'a.id as assessment_id', 'r.marks', 'r.status', 'r.remarks', 'r.updated_at'])->sortBy('subject')->values();
        abort_if($rows->isEmpty(), 404);
        $bands = DB::table('result_grade_bands')->where('exam_id', $exam)->orderByDesc('minimum_percent')->get();
        $earned = 0;
        $maximum = 0;
        $complete = true;
        $passed = true;
        foreach ($rows as $row) {
            $row->status ??= 'pending';
            if ($row->status === 'exempt') {
                $row->grade = 'Exempt';

                continue;
            }
            if ($row->status === 'pending') {
                $complete = false;
            }
            $mark = $row->status === 'scored' ? (float) $row->marks : 0;
            $earned += $mark;
            $maximum += (float) $row->maximum_marks;
            if ($row->status === 'absent' || $mark < (float) $row->passing_marks) {
                $passed = false;
            }
            $percentage = $mark / (float) $row->maximum_marks * 100;
            $row->grade = $row->status === 'pending' ? '—' : ($bands->first(fn ($band) => $percentage >= (float) $band->minimum_percent)?->label ?? '—');
        }
        $percentage = $maximum > 0 ? round($earned / $maximum * 100, 2) : null;
        $school = School::query()->findOrFail($schoolId);
        $payload = ['school' => $school->name,
            'schoolDetails' => ['name' => $school->name, 'email' => $school->email, 'phone' => $school->phone,
                'address' => $school->address, 'city' => $school->city, 'province' => $school->province,
                'logoUrl' => $school->logo_path ? route('school.brand.logo', ['v' => md5($school->logo_path)]) : null],
            'exam' => $x, 'student' => $student, 'subjects' => $rows,
            'bands' => $bands, 'total' => $earned, 'maximum' => $maximum, 'percentage' => $complete ? $percentage : null,
            'grade' => $complete && $percentage !== null ? $bands->first(fn ($band) => $percentage >= (float) $band->minimum_percent)?->label : null,
            'outcome' => ! $complete ? 'Incomplete' : ($maximum === 0 ? 'Exempt' : ($passed ? 'Passed' : 'Needs improvement'))];
        $payload['position'] = $x->status === 'published' && $complete && $maximum > 0
            ? app(ReportCardSeal::class)->position($schoolId, $exam, (int) $rows->first()->class_id, $enrollment) : null;
        $payload['verification'] = null;
        if ($x->status === 'published' && $complete) {
            $seal = app(ReportCardSeal::class);
            $digest = $seal->digest($payload);
            $url = URL::signedRoute('results.verify', ['school' => $schoolId, 'exam' => $exam,
                'enrollment' => $enrollment, 'digest' => $digest]);
            $payload['verification'] = ['url' => $url, 'qr' => $seal->qr($url), 'code' => strtoupper(substr($digest, 0, 12))];
        }

        return $payload;
    }

    public function verifyReport(Request $request, int $school, int $exam, int $enrollment, string $digest)
    {
        $x = DB::table('result_exams')->where('school_id', $school)->where('id', $exam)->first();
        if (! $x || $x->status !== 'published') {
            return Inertia::render('VerifyReport', ['valid' => false])->toResponse($request)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
        }
        $student = DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->join('academic_years as y', 'y.id', '=', 'e.academic_year_id')
            ->where('e.school_id', $school)->where('e.id', $enrollment)->where('e.academic_year_id', $x->academic_year_id)
            ->select('s.first_name', 's.last_name', 's.id as student_id', 's.photo_path', 'e.roll_number', 'y.name as academic_year')->first();
        if (! $student) abort(404);
        $payload = $this->reportPayload($x, $student, $exam, $enrollment, $school);
        $valid = $payload['verification'] && hash_equals(app(ReportCardSeal::class)->digest($payload), $digest);
        return Inertia::render('VerifyReport', [
            'valid' => (bool) $valid,
            'report' => $valid ? ['school' => $payload['school'], 'exam' => $x->name,
                'student' => trim($student->first_name.' '.$student->last_name), 'roll_number' => $student->roll_number,
                'class' => $payload['subjects'][0]->class_name, 'section' => $payload['subjects'][0]->section_name,
                'academic_year' => $student->academic_year, 'total' => $payload['total'], 'maximum' => $payload['maximum'],
                'percentage' => $payload['percentage'], 'grade' => $payload['grade'], 'outcome' => $payload['outcome'],
                'position' => $payload['position'], 'subjects' => $payload['subjects']->map(fn ($row) => [
                    'subject' => $row->subject, 'status' => $row->status, 'marks' => $row->marks,
                    'maximum_marks' => $row->maximum_marks, 'grade' => $row->grade,
                ]), 'code' => $payload['verification']['code']] : null,
        ])->toResponse($request)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function saveStudent(Request $request, int $exam, int $enrollment)
    {
        $this->results->admin($request->user());
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000'], 'records' => ['required', 'array', 'min:1', 'max:100'],
            'records.*.candidate_id' => ['required', 'integer', 'distinct'], 'records.*.version' => ['required', 'integer', 'min:0'],
            'records.*.status' => ['required', Rule::in(['scored', 'absent', 'exempt', 'pending'])],
            'records.*.marks' => ['nullable', 'numeric', 'min:0', 'max:10000'], 'records.*.remarks' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $exam, $enrollment, $data) {
            $this->results->exam($request->user(), $exam, true);
            foreach ($data['records'] as $row) {
                $candidate = DB::table('result_candidates as c')->join('result_assessments as a', 'a.id', '=', 'c.assessment_id')
                    ->where('c.school_id', $request->user()->school_id)->where('c.enrollment_id', $enrollment)->where('a.exam_id', $exam)
                    ->whereNull('a.deleted_at')->where('c.id', $row['candidate_id'])->select('c.assessment_id')->first() ?? abort(404);
                $row['version'] = (int) $row['version'];
                $row['marks'] = $row['marks'] ?? null;
                $this->results->saveMarks($request->user(), $candidate->assessment_id, [$row], $data['reason'] ?? null);
            }
        });
        return $this->report($request, $exam, $enrollment);
    }

    public function myResults(Request $request)
    {
        $actor = $request->user();
        $school = $this->results->school($actor);
        abort_unless($actor->hasRole('student'), 403);

        return response()->json(DB::table('result_exams as x')->join('result_assessments as a', 'a.exam_id', '=', 'x.id')
            ->join('result_candidates as c', 'c.assessment_id', '=', 'a.id')->join('student_enrollments as e', 'e.id', '=', 'c.enrollment_id')
            ->join('students as s', 's.id', '=', 'e.student_id')->where('x.school_id', $school)->where('s.user_id', $actor->id)->where('x.status', 'published')->whereNull('a.deleted_at')
            ->select('x.id as exam_id', 'x.name', 'x.exam_date', 'x.published_at', 'e.id as enrollment_id')->distinct()->orderByDesc('x.exam_date')->paginate(20));
    }

    public function reportPage(Request $request, int $exam, int $enrollment)
    {
        $this->results->admin($request->user());

        return Inertia::render('school-admin/ResultReport', $this->report($request, $exam, $enrollment)->getData(true));
    }

    public function teacherAssessments(Request $request)
    {
        $actor = $request->user();
        $school = $this->results->school($actor);
        abort_unless($actor->hasRole('teacher'), 403);

        return response()->json(DB::table('result_assessments as a')->join('result_exams as x', 'x.id', '=', 'a.exam_id')->join('subjects as s', 's.id', '=', 'a.subject_id')
            ->where('a.school_id', $school)->whereNull('a.deleted_at')->whereExists(function ($q) use ($actor) {
                $q->selectRaw('1')->from('teaching_assignments as t')->join('school_staff_profiles as p', 'p.id', '=', 't.teacher_profile_id')
                    ->whereColumn('t.school_id', 'a.school_id')->whereColumn('t.academic_year_id', 'a.academic_year_id')
                    ->whereColumn('t.school_class_section_id', 'a.section_id')->whereColumn('t.subject_id', 'a.subject_id')
                    ->where('p.user_id', $actor->id)->where('p.status', 'active');
            })->select('a.*', 'x.name as exam_name', 'x.status as exam_status', 's.name as subject_name')->orderByDesc('a.id')->paginate(30));
    }

    public function register(Request $request, int $assessment)
    {
        $a = $this->results->assessment($request->user(), $assessment);
        if (! $request->user()->hasRole('school_admin')) {
            $this->results->teacher($request->user(), $a);
        }
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['all', 'pending', 'scored', 'absent', 'exempt'])]]);

        return response()->json(['assessment' => $a, 'server_time' => now()->toISOString(), 'roster' => $this->roster($assessment, $filters)->paginate(30)]);
    }

    public function requestCorrection(Request $request, int $entry)
    {
        $data = $request->validate(['explanation' => ['required', 'string', 'min:5', 'max:2000'], 'fields' => ['required', 'array', 'min:1', 'max:3'], 'fields.*' => ['required', 'distinct', Rule::in(ResultService::FIELDS)]]);

        return response()->json(['id' => $this->results->requestCorrection($request->user(), $entry, $data), 'message' => 'Your request has been sent to the assigned teacher.'], 201);
    }

    public function reviewRequest(Request $request, int $correction)
    {
        $data = $request->validate(['action' => ['required', Rule::in(['forward', 'approve', 'reject'])], 'note' => ['required', 'string', 'min:3', 'max:1000'],
            'fields' => ['nullable', 'array', 'max:3'], 'fields.*' => ['required', 'distinct', Rule::in(ResultService::FIELDS)]]);
        $this->results->reviewRequest($request->user(), $correction, $data);

        return $request->expectsJson() ? response()->json(['message' => 'Request reviewed.']) : back()->with('success', 'Request reviewed. Approved fields can be corrected once within 24 hours.');
    }

    private function requestQuery(User $actor, string $status = 'all', ?int $exam = null)
    {
        $q = DB::table('result_correction_requests as q')->join('result_entries as r', 'r.id', '=', 'q.entry_id')
            ->join('result_candidates as c', 'c.id', '=', 'r.candidate_id')->join('result_assessments as a', 'a.id', '=', 'c.assessment_id')
            ->join('student_enrollments as e', 'e.id', '=', 'c.enrollment_id')->join('students as s', 's.id', '=', 'e.student_id')
            ->join('subjects as sub', 'sub.id', '=', 'a.subject_id')->join('result_exams as x', 'x.id', '=', 'a.exam_id')
            ->where('q.school_id', $this->results->school($actor))->whereNull('a.deleted_at')->when($exam, fn ($q) => $q->where('x.id', $exam))
            ->when($status !== 'all', fn ($q) => $q->where('q.status', $status))
            ->select('q.*', 'c.id as candidate_id', 'a.id as assessment_id', 's.first_name', 's.last_name', 'e.roll_number', 'sub.name as subject_name', 'x.name as exam_name', 'r.marks', 'r.status as result_status', 'r.remarks', 'r.version as result_version')
            ->orderByDesc('q.id');
        if ($actor->hasRole('student')) {
            $q->where('s.user_id', $actor->id)->where('x.status', 'published');
        } elseif ($actor->hasRole('teacher')) {
            $q->whereExists(function ($t) use ($actor) {
                $t->selectRaw('1')->from('teaching_assignments as ta')->join('school_staff_profiles as p', 'p.id', '=', 'ta.teacher_profile_id')
                    ->whereColumn('ta.school_id', 'a.school_id')->whereColumn('ta.academic_year_id', 'a.academic_year_id')
                    ->whereColumn('ta.school_class_section_id', 'a.section_id')->whereColumn('ta.subject_id', 'a.subject_id')->where('p.user_id', $actor->id)->where('p.status', 'active');
            });
        }

        return $q;
    }

    private function decodeRequest(object $row): object
    {
        $row->requested_fields = json_decode($row->requested_fields, true);
        $row->allowed_fields = $row->allowed_fields ? json_decode($row->allowed_fields, true) : [];

        return $row;
    }

    public function requests(Request $request)
    {
        return response()->json($this->requestQuery($request->user())->paginate(20)->through(fn ($row) => $this->decodeRequest($row)));
    }

    public function history(Request $request, int $entry)
    {
        $this->results->admin($request->user());
        $this->results->entryContext($request->user(), $entry);

        return response()->json(DB::table('result_changes as c')->join('users as u', 'u.id', '=', 'c.actor_id')
            ->where('c.school_id', $request->user()->school_id)->where('c.entity', 'entry')->where('c.entity_id', $entry)
            ->orderByDesc('c.id')->limit(100)->get(['c.action', 'c.before', 'c.after', 'c.reason', 'c.created_at', 'u.name as actor']));
    }

    public function export(Request $request, int $assessment)
    {
        $this->results->admin($request->user());
        $format = $request->validate(['format' => ['nullable', Rule::in(['csv', 'xlsx'])]])['format'] ?? 'csv';
        $a = $this->results->assessment($request->user(), $assessment);
        $exam = $this->results->exam($request->user(), $a->exam_id);
        $year = DB::table('academic_years')->where('school_id', $a->school_id)->find($exam->academic_year_id);
        $subject = DB::table('subjects')->where('school_id', $a->school_id)->find($a->subject_id);
        $section = DB::table('school_class_sections as sec')->join('school_classes as cl', 'cl.id', '=', 'sec.school_class_id')
            ->where('sec.school_id', $a->school_id)->where('sec.id', $a->section_id)
            ->select('sec.name as section_name', 'cl.name as class_name')->first();
        $details = [
            'school' => $request->user()->school->name,
            'year' => $year?->name ?? '',
            'exam' => $exam->name,
            'date' => $exam->exam_date,
            'class' => $section?->class_name ?? '',
            'section' => $section?->section_name ?? '',
            'subject' => $subject?->name ?? '',
            'maximum' => (float) $a->maximum_marks,
            'passing' => (float) $a->passing_marks,
        ];
        $bands = DB::table('result_grade_bands')->where('exam_id', $exam->id)->orderByDesc('minimum_percent')->get();
        $filename = 'results-'.Str::slug($details['class'] ?: 'class').'-'.Str::slug($details['section'] ?: 'section').'-'.Str::slug($details['subject'] ?: 'subject').'-'.$assessment;
        $rows = fn () => $this->exportRows($a, $bands);

        if ($format === 'xlsx') {
            return response()->streamDownload(function () use ($details, $rows) {
                $path = tempnam(sys_get_temp_dir(), 'eduminio-results-');
                if ($path === false) {
                    throw new \RuntimeException('Unable to prepare the result download.');
                }
                try {
                    app(ResultSpreadsheetWriter::class)->write($path, $details, $rows());
                    readfile($path);
                } finally {
                    @unlink($path);
                }
            }, $filename.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        return response()->streamDownload(function () use ($details, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $write = fn (array $values) => fputcsv($out,
                array_map(fn ($v) => is_string($v) && preg_match('/^\s*[=+\-@]/u', $v) ? "'".$v : $v, $values), ',', '"', '');
            $write(['Subject results']);
            $write(['School', $details['school']]);
            $write(['Academic year', $details['year'], 'Exam', $details['exam'], 'Exam date', $details['date']]);
            $write(['Class', $details['class'], 'Section', $details['section'], 'Subject', $details['subject']]);
            $write(['Maximum marks', $details['maximum'], 'Pass mark', $details['passing']]);
            $write(['']);
            $write(['Roll no.', 'Student name', 'Status', 'Marks', 'Maximum', 'Pass mark', 'Percent (%)', 'Grade', 'Outcome', 'Remarks', 'Last update']);
            foreach ($rows() as $values) {
                $write($values);
            }
            fclose($out);
        }, $filename.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function exportRows(object $assessment, $bands): \Generator
    {
        foreach ($this->roster($assessment->id, [])->cursor() as $row) {
            $status = $row->status;
            $marks = $status === 'scored' ? (float) $row->marks : ($status === 'absent' ? 0 : null);
            $percentage = $marks !== null ? round($marks / (float) $assessment->maximum_marks * 100, 2) : null;
            $grade = $status === 'exempt' ? 'Exempt' : ($percentage === null ? '' : ($bands->first(fn ($band) => $percentage >= (float) $band->minimum_percent)?->label ?? ''));
            $outcome = match ($status) {
                'scored' => $marks >= (float) $assessment->passing_marks ? 'Passed' : 'Below pass mark',
                'absent' => 'Absent', 'exempt' => 'Exempt', default => 'Not entered',
            };
            $displayStatus = match ($status) {
                'scored' => 'Scored', 'absent' => 'Absent', 'exempt' => 'Exempt', default => 'Not entered',
            };
            yield [$row->roll_number, trim($row->first_name.' '.$row->last_name), $displayStatus, $marks,
                (float) $assessment->maximum_marks, (float) $assessment->passing_marks, $percentage, $grade,
                $outcome, $row->remarks, $row->updated_at];
        }
    }

}
