<?php

namespace App\Http\Controllers;

use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'], 'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'unmarked', 'not_started', ...AttendanceService::STATUSES])],
            'year_id' => ['nullable', 'integer'], 'section_id' => ['nullable', 'integer'], 'category_id' => ['nullable', 'integer'],
        ]);
        return ['date' => $data['date'] ?? now('Asia/Karachi')->toDateString(), 'search' => $data['search'] ?? '',
            'status' => $data['status'] ?? 'all', 'year_id' => $data['year_id'] ?? null,
            'section_id' => $data['section_id'] ?? null, 'category_id' => $data['category_id'] ?? null];
    }

    private function roster(Request $request, string $kind, array $filters)
    {
        $this->attendance->model($kind);
        $schoolId = $request->user()->school_id;
        if ($kind === 'staff') {
            $query = DB::table('school_staff_profiles as p')->leftJoin('school_staff_categories as c', 'c.id', '=', 'p.staff_category_id')
                ->select('p.id as person_id', 'p.id as profile_id', 'p.first_name', 'p.last_name', 'p.photo_path',
                    'p.employee_number as code', 'p.designation as subtitle', 'c.name as group_name', 'p.hire_date as eligibility_date');
        } else {
            $query = DB::table('student_enrollments as p')->join('students as s', 's.id', '=', 'p.student_id')
                ->where('p.academic_year_id', $filters['year_id'])
                ->select('p.id as person_id', 's.id as profile_id', 's.first_name', 's.last_name', 's.photo_path',
                    'p.roll_number as code', 'c.name as subtitle', 'sec.name as group_name', 's.admission_date as eligibility_date');
        }
        $query->where('p.school_id', $schoolId)->leftJoin($kind.'_attendance_records as a', function ($join) use ($filters) {
            $join->on('a.person_id', '=', 'p.id')->on('a.school_id', '=', 'p.school_id')->where('a.attendance_date', $filters['date']);
        })->addSelect('a.id as record_id', 'a.status', 'a.check_in', 'a.check_out', 'a.notes', 'a.version', 'a.deleted_at')
            ->where(fn ($q) => $q->where('p.status', 'active')->orWhereNotNull('a.id'));
        if ($kind === 'student') {
            $query->join('school_class_sections as sec', fn ($join) => $join->on('sec.id', '=', DB::raw('COALESCE(a.section_id, p.school_class_section_id)')))
                ->join('school_classes as c', 'c.id', '=', 'sec.school_class_id');
        }
        // Show every enrolled student / staff member. A future admission or hire date
        // is explained in the UI; AttendanceService still blocks an early mark.
        if ($kind === 'student' && $filters['section_id']) {
            $query->whereRaw('COALESCE(a.section_id, p.school_class_section_id) = ?', [(int) $filters['section_id']]);
        }
        if ($kind === 'staff' && $filters['category_id']) $query->where('p.staff_category_id', $filters['category_id']);
        if (trim($filters['search']) !== '') {
            $prefix = $kind === 'staff' ? 'p' : 's';
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search'])).'%';
            $code = $kind === 'staff' ? 'p.employee_number' : 'p.roll_number';
            $query->where(fn ($q) => $q->whereRaw("$prefix.first_name LIKE ? ESCAPE '\\'", [$term])
                ->orWhereRaw("$prefix.last_name LIKE ? ESCAPE '\\'", [$term])->orWhereRaw("$code LIKE ? ESCAPE '\\'", [$term]));
        }
        if ($filters['status'] === 'not_started') $query->whereNull('a.id')->whereDate($kind === 'student' ? 's.admission_date' : 'p.hire_date', '>', $filters['date']);
        elseif ($filters['status'] === 'unmarked') $query->where(fn ($q) => $q->whereNull('a.id')->orWhereNotNull('a.deleted_at'))
            ->where(fn ($q) => $q->whereNotNull('a.id')->orWhereNull($kind === 'student' ? 's.admission_date' : 'p.hire_date')
                ->orWhereDate($kind === 'student' ? 's.admission_date' : 'p.hire_date', '<=', $filters['date']));
        elseif ($filters['status'] !== 'all') $query->where('a.status', $filters['status'])->whereNull('a.deleted_at');
        return $query;
    }

    public function index(Request $request, string $kind)
    {
        $school = $request->user()->school()->firstOrFail();
        $filters = $this->filters($request);
        $years = $school->academicYears()->orderByDesc('is_current')->orderByDesc('start_date')->get(['id', 'name', 'start_date', 'end_date']);
        $filters['year_id'] ??= $years->first(fn ($year) => $filters['date'] >= $year->start_date->toDateString() && $filters['date'] <= $year->end_date->toDateString())?->id ?? $years->first()?->id;
        if ($filters['year_id']) abort_unless($years->contains('id', (int) $filters['year_id']), 404);
        $selectedYear = $years->firstWhere('id', (int) $filters['year_id']);
        if ($kind === 'student' && $selectedYear) {
            // The student register belongs to one academic year. Align the date when a link or year filter
            // supplies a date from a different year, so a fresh register never opens in an invalid state.
            $yearStart = $selectedYear->start_date->toDateString();
            $yearEnd = $selectedYear->end_date->toDateString();
            if ($filters['date'] < $yearStart || $filters['date'] > $yearEnd) {
                $today = now('Asia/Karachi')->toDateString();
                $filters['date'] = $today < $yearStart ? $yearStart : ($today > $yearEnd ? $yearEnd : $today);
            }
        }
        $sections = DB::table('school_class_sections as s')->join('school_classes as c', 'c.id', '=', 's.school_class_id')
            ->where('s.school_id', $school->id)->orderBy('c.sort_order')->orderBy('s.name')
            ->get(['s.id', 's.name', 'c.name as class_name']);
        if ($filters['section_id']) abort_unless($sections->contains('id', (int) $filters['section_id']), 404);
        $categories = $school->staffCategories()->orderBy('name')->get(['id', 'name']);
        if ($filters['category_id']) abort_unless($categories->contains('id', (int) $filters['category_id']), 404);
        $summaryQuery = $this->roster($request, $kind, [...$filters, 'status' => 'all']);
        $eligibilityColumn = $kind === 'student' ? 's.admission_date' : 'p.hire_date';
        $summaryRows = $summaryQuery->reorder()->select([])->selectRaw("CASE WHEN a.id IS NULL AND $eligibilityColumn > ? THEN 'not_started' WHEN a.deleted_at IS NOT NULL OR a.id IS NULL THEN 'unmarked' ELSE a.status END as bucket, COUNT(*) as total, SUM(CASE WHEN a.deleted_at IS NULL AND a.check_in IS NOT NULL THEN 1 ELSE 0 END) as arrivals, SUM(CASE WHEN a.deleted_at IS NULL AND a.check_out IS NOT NULL THEN 1 ELSE 0 END) as departures, SUM(CASE WHEN a.id IS NOT NULL AND a.deleted_at IS NULL AND a.status IN ('present', 'late', 'half_day') AND a.check_in IS NULL THEN 1 ELSE 0 END) as missing_arrival, SUM(CASE WHEN a.id IS NOT NULL AND a.deleted_at IS NULL AND a.status IN ('excused', 'half_day') AND a.check_in IS NOT NULL AND a.check_out IS NULL THEN 1 ELSE 0 END) as awaiting_departure", [$filters['date'].' 23:59:59'])
            ->groupBy('bucket')->get();
        $summary = $summaryRows->pluck('total', 'bucket');
        $timeCounts = ['arrivals' => (int) $summaryRows->sum('arrivals'), 'departures' => (int) $summaryRows->sum('departures'), 'missing_arrival' => (int) $summaryRows->sum('missing_arrival')];
        $timeCounts['awaiting_departure'] = (int) $summaryRows->sum('awaiting_departure');
        $people = $this->roster($request, $kind, $filters)
            ->orderByRaw("CASE WHEN a.id IS NULL AND $eligibilityColumn > ? THEN 2 WHEN a.id IS NULL OR a.deleted_at IS NOT NULL THEN 0 ELSE 1 END", [$filters['date'].' 23:59:59'])
            ->orderBy('first_name')->orderBy('person_id')->paginate(30)->withQueryString();
        $people->through(function ($row) use ($kind, $filters, $selectedYear) {
            $row->eligibility_date = $row->eligibility_date ? substr($row->eligibility_date, 0, 10) : null;
            $row->can_mark = ! $row->eligibility_date || $row->eligibility_date <= $filters['date'] || $row->record_id !== null;
            $row->date_outside_year = $kind === 'student' && $row->eligibility_date && $selectedYear && $row->eligibility_date > $selectedYear->end_date->toDateString();
            $row->photo = $row->photo_path ? '/admin/'.($kind === 'staff' ? 'staff' : 'students').'/'.$row->profile_id.'/photo' : null;
            unset($row->photo_path);
            if ($row->deleted_at || ! $row->record_id) {
                $row->status = $row->can_mark ? 'unmarked' : 'not_started'; $row->check_in = null; $row->check_out = null; $row->notes = null;
            }
            $row->version = (int) ($row->version ?? 0);
            return $row;
        });
        $dayOfYear = substr($filters['date'], 5);
        $holidays = $school->holidays()->where(fn ($q) => $q->whereNull('academic_year_id')->orWhere('academic_year_id', $filters['year_id']))
            ->get()->filter(function ($holiday) use ($filters, $dayOfYear) {
                if ($holiday->recurrence !== 'yearly') return $filters['date'] >= $holiday->start_date->toDateString() && $filters['date'] <= $holiday->end_date->toDateString();
                $start = $holiday->start_date->format('m-d'); $end = $holiday->end_date->format('m-d');
                return $start <= $end ? $dayOfYear >= $start && $dayOfYear <= $end : $dayOfYear >= $start || $dayOfYear <= $end;
            })->pluck('title')->values();
        return Inertia::render('school-admin/Attendance', ['schoolName' => $school->name, 'kind' => $kind,
            'filters' => $filters, 'people' => $people,
            'years' => $years->map(fn ($year) => ['id' => $year->id, 'name' => $year->name,
                'start_date' => $year->start_date->toDateString(), 'end_date' => $year->end_date->toDateString()]), 'sections' => $sections,
            'categories' => $categories, 'summary' => $summary, 'timeCounts' => $timeCounts, 'holidays' => $holidays,
            'today' => now('Asia/Karachi')->toDateString()]);
    }

    public function save(Request $request, string $kind)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Karachi')->toDateString()],
            'records' => ['required', 'array', 'min:1', 'max:30'],
            'records.*.person_id' => ['required', 'integer', 'distinct'], 'records.*.version' => ['required', 'integer', 'min:0'],
            'records.*.status' => ['required', Rule::in(AttendanceService::STATUSES)],
            'records.*.check_in' => ['nullable', 'date_format:H:i'], 'records.*.check_out' => ['nullable', 'date_format:H:i'],
            'records.*.notes' => ['nullable', 'string', 'max:1000'], 'records.*.reason' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $this->attendance->save($request->user(), $kind, $data['date'], $data['records']);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
            throw \Illuminate\Validation\ValidationException::withMessages(['records' => 'Another session saved this attendance first. Refresh the register before saving again.']);
        }
        return back()->with('success', count($data['records']).' attendance records saved.');
    }

    public function destroy(Request $request, string $kind, int $record)
    {
        $data = $request->validate(['version' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:500']]);
        $this->attendance->delete($request->user(), $kind, $record, $data['version'], $data['reason']);
        return back()->with('success', 'Attendance cleared. The change remains in history.');
    }

    public function history(Request $request, string $kind, int $person)
    {
        $this->attendance->person($request->user(), $kind, $person);
        $model = $this->attendance->model($kind);
        $records = $model::withTrashed()->where('school_id', $request->user()->school_id)->where('person_id', $person)
            ->orderByDesc('attendance_date')->limit(90)->get();
        $changes = DB::table('attendance_changes as a')->join('users as u', 'u.id', '=', 'a.actor_id')
            ->where('a.school_id', $request->user()->school_id)->whereIn('a.'.$kind.'_record_id', $records->pluck('id'))
            ->orderByDesc('a.id')->limit(100)->get(['a.action', 'a.reason', 'a.created_at', 'a.before', 'a.after', 'u.name as actor']);
        return response()->json(['records' => $records, 'changes' => $changes]);
    }

    public function export(Request $request, string $kind)
    {
        $filters = $this->filters($request);
        $school = $request->user()->school()->firstOrFail();
        if ($kind === 'student') {
            $years = $school->academicYears()->orderByDesc('is_current')->orderByDesc('start_date')->get();
            $filters['year_id'] ??= $years->first(fn ($year) => $filters['date'] >= $year->start_date->toDateString() && $filters['date'] <= $year->end_date->toDateString())?->id ?? $years->first()?->id;
            $year = $years->firstWhere('id', (int) $filters['year_id']);
            abort_unless($year, 404);
            if ($filters['date'] < $year->start_date->toDateString() || $filters['date'] > $year->end_date->toDateString()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['date' => 'Choose a date within the selected academic year.']);
            }
            if ($filters['section_id']) abort_unless($school->schoolClasses()->whereHas('sections', fn ($q) => $q->whereKey($filters['section_id']))->exists(), 404);
        } elseif ($filters['category_id']) {
            abort_unless($school->staffCategories()->whereKey($filters['category_id'])->exists(), 404);
        }
        return response()->streamDownload(function () use ($request, $kind, $filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Name', 'ID', 'Group', 'Status', 'Arrival', 'Departure', 'Notes'], ',', '"', '');
            foreach ($this->roster($request, $kind, $filters)->orderBy('person_id')->cursor() as $p) {
                $status = $p->deleted_at || ! $p->record_id
                    ? ($p->eligibility_date && substr($p->eligibility_date, 0, 10) > $filters['date'] ? 'not_started' : 'unmarked')
                    : $p->status;
                $arrival = $p->deleted_at ? null : $p->check_in;
                $departure = $p->deleted_at ? null : $p->check_out;
                $values = [$filters['date'], $p->first_name.' '.$p->last_name, $p->code, $p->subtitle.' '.$p->group_name,
                    $status, $arrival ? substr($arrival, 0, 5) : (in_array($status, ['present', 'late', 'half_day'], true) ? 'Not recorded' : ''),
                    $departure ? substr($departure, 0, 5) : '', $p->deleted_at ? '' : $p->notes];
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^\s*[=+\-@]/u', $v) ? "'".$v : $v, $values), ',', '"', '');
            }
            fclose($out);
        }, $kind.'-attendance-'.$filters['date'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
