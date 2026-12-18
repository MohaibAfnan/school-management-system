<?php

namespace App\Http\Controllers;

use App\Models\{SchoolStaffProfile, StudentEnrollment};
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AttendanceLeaveController extends Controller
{
    public const TYPES = [
        'student' => ['sick' => 'Sick leave', 'family' => 'Family matter', 'emergency' => 'Emergency', 'appointment' => 'Medical appointment', 'other' => 'Other reason'],
        'staff' => ['sick' => 'Sick leave', 'casual' => 'Casual leave', 'annual' => 'Annual leave', 'unpaid' => 'Unpaid leave', 'parental' => 'Parental leave', 'other' => 'Other reason'],
    ];

    public function index(Request $request)
    {
        $data = $request->validate(['kind' => ['nullable', Rule::in(['student', 'staff'])], 'status' => ['nullable', Rule::in(['all', 'approved', 'cancelled'])], 'search' => ['nullable', 'string', 'max:100'], 'person_id' => ['nullable', 'integer']]);
        $kind = $data['kind'] ?? 'student';
        $schoolId = $request->user()->school_id;
        $query = DB::table('attendance_leaves as l')->where('l.school_id', $schoolId)->whereNotNull('l.'.$kind.'_'.($kind === 'staff' ? 'profile' : 'enrollment').'_id');
        if ($kind === 'student') {
            $query->join('student_enrollments as e', fn ($join) => $join->on('e.id', '=', 'l.student_enrollment_id')->on('e.school_id', '=', 'l.school_id'))
                ->join('students as p', fn ($join) => $join->on('p.id', '=', 'e.student_id')->on('p.school_id', '=', 'l.school_id'))
                ->select('e.roll_number as code', 'p.id as profile_id', 'p.first_name', 'p.last_name');
            $code = 'e.roll_number';
        } else {
            $query->join('school_staff_profiles as p', fn ($join) => $join->on('p.id', '=', 'l.staff_profile_id')->on('p.school_id', '=', 'l.school_id'))
                ->select('p.employee_number as code', 'p.id as profile_id', 'p.first_name', 'p.last_name');
            $code = 'p.employee_number';
        }
        if (($data['status'] ?? 'all') !== 'all') $query->where('l.status', $data['status']);
        if (trim($data['search'] ?? '') !== '') {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($data['search'])).'%';
            $query->where(fn ($q) => $q->whereRaw("p.first_name LIKE ? ESCAPE '\\'", [$term])
                ->orWhereRaw("p.last_name LIKE ? ESCAPE '\\'", [$term])->orWhereRaw("$code LIKE ? ESCAPE '\\'", [$term]));
        }
        $leaves = $query->addSelect('l.id', 'l.starts_on', 'l.ends_on', 'l.type', 'l.reason', 'l.status', 'l.created_at')
            ->orderByDesc('l.id')->paginate(20)->withQueryString();
        $preselected = null;
        if (! empty($data['person_id'])) {
            $person = ($kind === 'student' ? StudentEnrollment::with('student') : SchoolStaffProfile::query())
                ->where('school_id', $schoolId)->findOrFail($data['person_id']);
            $preselected = ['id' => $person->id, 'code' => $kind === 'student' ? $person->roll_number : $person->employee_number,
                'first_name' => $kind === 'student' ? $person->student->first_name : $person->first_name,
                'last_name' => $kind === 'student' ? $person->student->last_name : $person->last_name, 'detail' => null];
        }
        return Inertia::render('school-admin/AttendanceLeaves', [
            'schoolName' => $request->user()->school()->firstOrFail()->name,
            'filters' => ['kind' => $kind, 'status' => $data['status'] ?? 'all', 'search' => $data['search'] ?? ''],
            'types' => self::TYPES, 'leaves' => $leaves, 'today' => now('Asia/Karachi')->toDateString(), 'preselectedPerson' => $preselected,
        ]);
    }

    public function people(Request $request)
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['student', 'staff'])], 'search' => ['required', 'string', 'min:2', 'max:100']]);
        $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($data['search'])).'%';
        $schoolId = $request->user()->school_id;
        if ($data['kind'] === 'student') {
            $query = DB::table('student_enrollments as e')->join('students as p', fn ($join) => $join->on('p.id', '=', 'e.student_id')->on('p.school_id', '=', 'e.school_id'))
                ->join('academic_years as y', fn ($join) => $join->on('y.id', '=', 'e.academic_year_id')->on('y.school_id', '=', 'e.school_id'))
                ->where('e.school_id', $schoolId)->where('e.status', 'active')
                ->select('e.id', 'e.roll_number as code', 'p.first_name', 'p.last_name', 'y.name as detail');
            $code = 'e.roll_number';
        } else {
            $query = DB::table('school_staff_profiles as p')->where('p.school_id', $schoolId)->where('p.status', 'active')
                ->select('p.id', 'p.employee_number as code', 'p.first_name', 'p.last_name', 'p.designation as detail');
            $code = 'p.employee_number';
        }
        return response()->json($query->where(fn ($q) => $q->whereRaw("p.first_name LIKE ? ESCAPE '\\'", [$term])
            ->orWhereRaw("p.last_name LIKE ? ESCAPE '\\'", [$term])->orWhereRaw("$code LIKE ? ESCAPE '\\'", [$term]))
            ->orderBy('p.first_name')->limit(15)->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['student', 'staff'])], 'person_id' => ['required', 'integer'],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'type' => ['required', 'string', 'max:40'], 'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $kind = $data['kind'];
        if (! array_key_exists($data['type'], self::TYPES[$kind])) throw ValidationException::withMessages(['type' => 'Choose a valid leave type.']);
        if ($data['type'] === 'other' && ! trim($data['reason'] ?? '')) throw ValidationException::withMessages(['reason' => 'Describe the other leave reason.']);
        $start = CarbonImmutable::parse($data['starts_on']);
        $end = CarbonImmutable::parse($data['ends_on']);
        if ($start->diffInDays($end) > 365) throw ValidationException::withMessages(['ends_on' => 'Choose no more than 366 days.']);
        $actor = $request->user();
        $person = ($kind === 'student' ? StudentEnrollment::with('academicYear', 'student') : SchoolStaffProfile::query())
            ->where('school_id', $actor->school_id)->where('status', 'active')->findOrFail($data['person_id']);
        if ($kind === 'student') {
            if (! $person->school_class_section_id) throw ValidationException::withMessages(['person_id' => 'Assign a class section first.']);
            if ($data['starts_on'] < $person->academicYear->start_date->toDateString() || $data['ends_on'] > $person->academicYear->end_date->toDateString())
                throw ValidationException::withMessages(['starts_on' => 'Student leave must stay within the selected enrollment’s academic year.']);
            if ($person->student->admission_date && $data['starts_on'] < $person->student->admission_date->toDateString())
                throw ValidationException::withMessages(['starts_on' => 'Leave cannot start before admission.']);
        } elseif ($person->hire_date && $data['starts_on'] < $person->hire_date->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => 'Leave cannot start before the hire date.']);
        }
        DB::transaction(function () use ($actor, $data, $kind, $person, $start, $end) {
            $personColumn = $kind === 'student' ? 'student_enrollment_id' : 'staff_profile_id';
            $overlap = DB::table('attendance_leaves')->where('school_id', $actor->school_id)->where($personColumn, $person->id)
                ->where('status', 'approved')->where('starts_on', '<=', $data['ends_on'])->where('ends_on', '>=', $data['starts_on'])->exists();
            if ($overlap) throw ValidationException::withMessages(['starts_on' => 'This person already has approved leave in the selected range.']);
            $model = app(AttendanceService::class)->model($kind);
            $existing = $model::withTrashed()->where('school_id', $actor->school_id)->where('person_id', $person->id)
                ->whereBetween('attendance_date', [$data['starts_on'], $data['ends_on']])->lockForUpdate()->get()->keyBy(fn ($record) => $record->attendance_date);
            if ($existing->contains(fn ($record) => ! $record->trashed()))
                throw ValidationException::withMessages(['starts_on' => 'A saved attendance mark already exists in this range. Correct it before approving leave.']);
            $now = now();
            $leaveId = DB::table('attendance_leaves')->insertGetId(['school_id' => $actor->school_id, $personColumn => $person->id,
                'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'type' => $data['type'], 'reason' => trim($data['reason'] ?? '') ?: null,
                'status' => 'approved', 'created_by' => $actor->id, 'updated_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
            $label = self::TYPES[$kind][$data['type']];
            for ($date = $start; $date <= $end; $date = $date->addDay()) {
                $day = $date->toDateString();
                $record = $existing->get($day);
                $before = $record?->only(['status', 'check_in', 'check_out', 'notes', 'version', 'deleted_at']);
                $values = ['status' => 'leave', 'check_in' => null, 'check_out' => null, 'notes' => $label.(! empty($data['reason']) ? ': '.trim($data['reason']) : ''),
                    'attendance_leave_id' => $leaveId, 'version' => ($record?->version ?? 0) + 1, 'updated_by' => $actor->id, 'deleted_at' => null];
                if ($record) $record->update($values);
                else $record = $model::create($values + ['school_id' => $actor->school_id, 'person_id' => $person->id,
                    'attendance_date' => $day, 'created_by' => $actor->id] + ($kind === 'student' ? ['section_id' => $person->school_class_section_id] : []));
                DB::table('attendance_changes')->insert(['school_id' => $actor->school_id, $kind.'_record_id' => $record->id,
                    'actor_id' => $actor->id, 'action' => $before ? 'updated' : 'created', 'before' => $before ? json_encode($before) : null,
                    'after' => json_encode($record->only(['status', 'check_in', 'check_out', 'notes', 'version', 'deleted_at'])),
                    'reason' => 'Approved '.$label.' leave', 'created_at' => now()]);
            }
        });
        return back()->with('success', 'Leave approved and added to the attendance register.');
    }

    public function cancel(Request $request, int $leave)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $actor = $request->user();
        DB::transaction(function () use ($actor, $leave, $data) {
            $item = DB::table('attendance_leaves')->where('school_id', $actor->school_id)->where('status', 'approved')->where('id', $leave)->lockForUpdate()->first();
            abort_unless($item, 404);
            $kind = $item->student_enrollment_id ? 'student' : 'staff';
            $model = app(AttendanceService::class)->model($kind);
            $records = $model::where('school_id', $actor->school_id)->where('attendance_leave_id', $leave)->lockForUpdate()->get();
            foreach ($records as $record) {
                $before = $record->only(['status', 'check_in', 'check_out', 'notes', 'version', 'deleted_at']);
                $record->update(['version' => $record->version + 1, 'updated_by' => $actor->id]);
                $record->delete();
                DB::table('attendance_changes')->insert(['school_id' => $actor->school_id, $kind.'_record_id' => $record->id,
                    'actor_id' => $actor->id, 'action' => 'deleted', 'before' => json_encode($before),
                    'after' => json_encode($record->only(['status', 'check_in', 'check_out', 'notes', 'version', 'deleted_at'])),
                    'reason' => $data['reason'], 'created_at' => now()]);
            }
            DB::table('attendance_leaves')->where('id', $leave)->update(['status' => 'cancelled', 'updated_by' => $actor->id, 'updated_at' => now()]);
        });
        return back()->with('success', 'Leave cancelled. Attendance history was kept.');
    }
}
