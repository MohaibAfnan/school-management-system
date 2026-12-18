<?php

namespace App\Http\Controllers;

use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AttendanceReportController extends Controller
{
    private function context(Request $request): array
    {
        $school = $request->user()->school()->firstOrFail();
        $today = now('Asia/Karachi')->toDateString();
        $data = $request->validate([
            'kind' => ['nullable', Rule::in(['student', 'staff'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'year_id' => ['nullable', 'integer'], 'section_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(['all', ...AttendanceService::STATUSES])],
            'search' => ['nullable', 'string', 'max:100'],
            'tab' => ['nullable', Rule::in(['overview', 'logs'])],
            'log_action' => ['nullable', Rule::in(['all', 'created', 'updated', 'deleted'])],
        ]);
        $kind = $data['kind'] ?? 'student';
        $from = $data['from'] ?? now('Asia/Karachi')->subDays(29)->toDateString();
        $to = $data['to'] ?? $today;
        if ($from > $to || CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 365) {
            throw ValidationException::withMessages(['from' => 'Choose a date range of up to 366 days, with the start before the end.']);
        }
        $years = $school->academicYears()->orderByDesc('is_current')->orderByDesc('start_date')->get(['id', 'name', 'start_date', 'end_date']);
        $sections = DB::table('school_class_sections as sec')->join('school_classes as cls', 'cls.id', '=', 'sec.school_class_id')
            ->where('sec.school_id', $school->id)->orderBy('cls.sort_order')->orderBy('sec.name')
            ->get(['sec.id', 'sec.name', 'cls.name as class_name']);
        $categories = $school->staffCategories()->orderBy('name')->get(['id', 'name']);
        $yearId = $data['year_id'] ?? $years->first(fn ($year) => $to >= $year->start_date->toDateString() && $to <= $year->end_date->toDateString())?->id ?? $years->first()?->id;
        if ($kind === 'student' && $yearId) abort_unless($years->contains('id', (int) $yearId), 404);
        if (! empty($data['section_id'])) abort_unless($sections->contains('id', (int) $data['section_id']), 404);
        if (! empty($data['category_id'])) abort_unless($categories->contains('id', (int) $data['category_id']), 404);

        return [$school, $years, $sections, $categories, [
            'kind' => $kind, 'from' => $from, 'to' => $to,
            'year_id' => $kind === 'student' ? $yearId : null,
            'section_id' => $kind === 'student' ? ($data['section_id'] ?? null) : null,
            'category_id' => $kind === 'staff' ? ($data['category_id'] ?? null) : null,
            'status' => $data['status'] ?? 'all', 'search' => $data['search'] ?? '',
            'tab' => $data['tab'] ?? 'overview', 'log_action' => $data['log_action'] ?? 'all',
        ]];
    }

    private function records(int $schoolId, array $filters)
    {
        $kind = $filters['kind'];
        $query = DB::table($kind.'_attendance_records as a')
            ->where('a.school_id', $schoolId)->whereNull('a.deleted_at')
            ->whereBetween('a.attendance_date', [$filters['from'], $filters['to']]);
        if ($kind === 'student') {
            $query->join('student_enrollments as e', fn ($join) => $join->on('e.id', '=', 'a.person_id')->on('e.school_id', '=', 'a.school_id'))
                ->join('students as p', fn ($join) => $join->on('p.id', '=', 'e.student_id')->on('p.school_id', '=', 'a.school_id'))
                ->join('school_class_sections as sec', fn ($join) => $join->on('sec.id', '=', 'a.section_id')->on('sec.school_id', '=', 'a.school_id'))
                ->join('school_classes as cls', fn ($join) => $join->on('cls.id', '=', 'sec.school_class_id')->on('cls.school_id', '=', 'a.school_id'))
                ->where('e.academic_year_id', $filters['year_id'])
                ->select('a.id', 'a.attendance_date', 'a.status', 'a.check_in', 'a.check_out', 'a.notes',
                    'p.id as profile_id', 'p.first_name', 'p.last_name', 'e.roll_number as code', 'sec.name as section_name', 'cls.name as class_name');
            if ($filters['section_id']) $query->where('a.section_id', $filters['section_id']);
            $code = 'e.roll_number';
        } else {
            $query->join('school_staff_profiles as p', fn ($join) => $join->on('p.id', '=', 'a.person_id')->on('p.school_id', '=', 'a.school_id'))
                ->leftJoin('school_staff_categories as cat', fn ($join) => $join->on('cat.id', '=', 'p.staff_category_id')->on('cat.school_id', '=', 'a.school_id'))
                ->select('a.id', 'a.attendance_date', 'a.status', 'a.check_in', 'a.check_out', 'a.notes',
                    'p.id as profile_id', 'p.first_name', 'p.last_name', 'p.employee_number as code', 'cat.name as category_name');
            if ($filters['category_id']) $query->where('p.staff_category_id', $filters['category_id']);
            $code = 'p.employee_number';
        }
        if ($filters['status'] !== 'all') $query->where('a.status', $filters['status']);
        if ($filters['search'] !== '') {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search'])).'%';
            $query->where(fn ($q) => $q->whereRaw("p.first_name LIKE ? ESCAPE '\\'", [$term])
                ->orWhereRaw("p.last_name LIKE ? ESCAPE '\\'", [$term])->orWhereRaw("$code LIKE ? ESCAPE '\\'", [$term]));
        }
        return $query;
    }

    private function logs(int $schoolId, array $filters)
    {
        $kind = $filters['kind'];
        $timezone = config('app.timezone', 'UTC');
        $from = CarbonImmutable::parse($filters['from'], 'Asia/Karachi')->startOfDay()->setTimezone($timezone)->toDateTimeString();
        $to = CarbonImmutable::parse($filters['to'], 'Asia/Karachi')->endOfDay()->setTimezone($timezone)->toDateTimeString();
        $query = DB::table('attendance_changes as change')
            ->join($kind.'_attendance_records as a', fn ($join) => $join->on('a.id', '=', 'change.'.$kind.'_record_id')->on('a.school_id', '=', 'change.school_id'))
            ->leftJoin('users as actor', fn ($join) => $join->on('actor.id', '=', 'change.actor_id')->on('actor.school_id', '=', 'change.school_id'))
            ->where('change.school_id', $schoolId)->whereBetween('change.created_at', [$from, $to])
            ->select('change.id', 'change.action', 'change.reason', 'change.before', 'change.after', 'change.created_at',
                'a.attendance_date', 'actor.name as actor_name');

        if ($kind === 'student') {
            $query->join('student_enrollments as e', fn ($join) => $join->on('e.id', '=', 'a.person_id')->on('e.school_id', '=', 'a.school_id'))
                ->join('students as p', fn ($join) => $join->on('p.id', '=', 'e.student_id')->on('p.school_id', '=', 'a.school_id'))
                ->join('school_class_sections as sec', fn ($join) => $join->on('sec.id', '=', 'a.section_id')->on('sec.school_id', '=', 'a.school_id'))
                ->join('school_classes as cls', fn ($join) => $join->on('cls.id', '=', 'sec.school_class_id')->on('cls.school_id', '=', 'a.school_id'))
                ->where('e.academic_year_id', $filters['year_id'])
                ->addSelect('p.id as profile_id', 'p.first_name', 'p.last_name', 'e.roll_number as code',
                    'sec.name as section_name', 'cls.name as class_name');
            if ($filters['section_id']) $query->where('a.section_id', $filters['section_id']);
            $code = 'e.roll_number';
        } else {
            $query->join('school_staff_profiles as p', fn ($join) => $join->on('p.id', '=', 'a.person_id')->on('p.school_id', '=', 'a.school_id'))
                ->leftJoin('school_staff_categories as cat', fn ($join) => $join->on('cat.id', '=', 'p.staff_category_id')->on('cat.school_id', '=', 'a.school_id'))
                ->addSelect('p.id as profile_id', 'p.first_name', 'p.last_name', 'p.employee_number as code', 'cat.name as category_name');
            if ($filters['category_id']) $query->where('p.staff_category_id', $filters['category_id']);
            $code = 'p.employee_number';
        }
        if ($filters['status'] !== 'all') $query->where('change.after->status', $filters['status']);
        if ($filters['log_action'] !== 'all') $query->where('change.action', $filters['log_action']);
        if ($filters['search'] !== '') {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search'])).'%';
            $query->where(fn ($q) => $q->whereRaw("p.first_name LIKE ? ESCAPE '\\'", [$term])
                ->orWhereRaw("p.last_name LIKE ? ESCAPE '\\'", [$term])->orWhereRaw("$code LIKE ? ESCAPE '\\'", [$term]));
        }

        return $query->orderByDesc('change.id')->paginate(25)->withQueryString()->through(function ($row) use ($timezone) {
            $before = json_decode($row->before ?? 'null', true) ?: [];
            $after = json_decode($row->after ?? 'null', true) ?: [];
            $changes = [];
            foreach (['status' => 'Status', 'check_in' => 'Arrival', 'check_out' => 'Departure', 'notes' => 'Note'] as $key => $label) {
                $old = $before[$key] ?? null;
                $new = $after[$key] ?? null;
                if ($old !== $new) $changes[] = ['label' => $label, 'before' => $old, 'after' => $new];
            }
            $wasCleared = ! empty($before['deleted_at']);
            $isCleared = ! empty($after['deleted_at']);
            if ($wasCleared !== $isCleared) $changes[] = ['label' => 'Record', 'before' => $wasCleared ? 'Cleared' : 'Saved', 'after' => $isCleared ? 'Cleared' : 'Saved'];
            $row->event = $isCleared ? 'Cleared' : ($wasCleared ? 'Restored' : ucfirst($row->action));
            $row->actor_name ??= 'Former administrator';
            $row->changes = $changes;
            $row->changed_at = CarbonImmutable::parse($row->created_at, $timezone)->setTimezone('Asia/Karachi')->format('Y-m-d H:i');
            unset($row->before, $row->after, $row->created_at);

            return $row;
        });
    }

    public function index(Request $request)
    {
        [$school, $years, $sections, $categories, $filters] = $this->context($request);
        $summary = [];
        $daily = [];
        $entries = ['data' => [], 'total' => 0, 'from' => null, 'to' => null, 'current_page' => 1, 'last_page' => 1];
        $logs = null;
        if ($filters['tab'] === 'logs') {
            $logs = $this->logs($school->id, $filters);
        } else {
            $base = $this->records($school->id, $filters);
            $summary = (clone $base)->reorder()->select([])->selectRaw("COUNT(*) as recorded, COUNT(DISTINCT a.person_id) as people, SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present, SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent, SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late, SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused, SUM(CASE WHEN a.status = 'half_day' THEN 1 ELSE 0 END) as half_day, SUM(CASE WHEN a.status = 'leave' THEN 1 ELSE 0 END) as leave, SUM(CASE WHEN a.check_in IS NOT NULL THEN 1 ELSE 0 END) as arrivals, SUM(CASE WHEN a.check_out IS NOT NULL THEN 1 ELSE 0 END) as departures, SUM(CASE WHEN a.status IN ('excused', 'half_day') AND a.check_in IS NOT NULL AND a.check_out IS NULL THEN 1 ELSE 0 END) as awaiting_departure")->first();
            $daily = (clone $base)->reorder()->select('a.attendance_date')->selectRaw("COUNT(*) as recorded, SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent, SUM(CASE WHEN a.check_in IS NOT NULL THEN 1 ELSE 0 END) as arrivals, SUM(CASE WHEN a.check_out IS NOT NULL THEN 1 ELSE 0 END) as departures")
                ->groupBy('a.attendance_date')->orderBy('a.attendance_date')->get();
            $entries = $base->orderByDesc('a.attendance_date')->orderByDesc('a.id')->paginate(30)->withQueryString();
        }
        return Inertia::render('school-admin/AttendanceReports', [
            'schoolName' => $school->name, 'filters' => $filters, 'years' => $years,
            'sections' => $sections, 'categories' => $categories, 'summary' => $summary,
            'daily' => $daily, 'entries' => $entries, 'logs' => $logs, 'today' => now('Asia/Karachi')->toDateString(),
        ]);
    }

    public function export(Request $request)
    {
        [$school, , , , $filters] = $this->context($request);
        return response()->streamDownload(function () use ($school, $filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $write = fn (array $values) => fputcsv($out, array_map(fn ($value) => is_string($value) && preg_match('/^\s*[=+\-@]/u', $value) ? "'".$value : $value, $values), ',', '"', '');
            $write(['Date', 'ID', 'Name', 'Class / category', 'Status', 'Arrival', 'Departure', 'Notes']);
            foreach ($this->records($school->id, $filters)->orderBy('a.attendance_date')->orderBy('a.id')->cursor() as $row) {
                $group = $filters['kind'] === 'student' ? $row->class_name.' · '.$row->section_name : $row->category_name;
                $write([$row->attendance_date, $row->code, trim($row->first_name.' '.$row->last_name), $group,
                    ucfirst(str_replace('_', ' ', $row->status)),
                    $row->check_in ? substr($row->check_in, 0, 5) : (in_array($row->status, ['present', 'late', 'half_day'], true) ? 'Not recorded' : ''),
                    $row->check_out ? substr($row->check_out, 0, 5) : '', $row->notes]);
            }
            fclose($out);
        }, $filters['kind'].'-attendance-report-'.$filters['from'].'-'.$filters['to'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
