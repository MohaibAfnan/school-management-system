<?php

namespace App\Http\Controllers;

use App\Models\ClassTeacherAssignment;
use App\Models\SchoolTimetableEntry;
use App\Models\SchoolTimetablePeriod;
use App\Models\SchoolTimetableRequirement;
use App\Models\SchoolTimetableSetting;
use App\Models\TeachingAssignment;
use App\Services\TimetableDraftGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TimetableController extends Controller
{
    private const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function index(Request $request): Response
    {
        $school = $request->user()->school()->firstOrFail();
        $years = $school->academicYears()->orderByDesc('start_date')->get(['id', 'name', 'is_current']);
        $requestedYearId = $request->integer('academic_year_id');
        $year = $requestedYearId
            ? $years->firstWhere('id', $requestedYearId)
            : ($years->firstWhere('is_current', true) ?? $years->first());
        abort_if($requestedYearId && ! $year, 404);

        $classes = $school->schoolClasses()->where('is_active', true)
            ->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code']);
        $sections = $classes->flatMap(fn ($class) => $class->sections->map(fn ($section) => [
            'id' => $section->id, 'class_id' => $class->id, 'class_name' => $class->name,
            'class_code' => $class->code, 'name' => $section->name,
        ]))->values();

        $teachers = $school->staffProfiles()->where('status', 'active')->whereHas('category', fn ($query) => $query->where('is_teaching', true))
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'employee_number', 'designation', 'photo_path'])
            ->map(fn ($teacher) => [
                'id' => $teacher->id,
                'name' => trim($teacher->first_name.' '.$teacher->last_name),
                'employee_number' => $teacher->employee_number,
                'designation' => $teacher->designation,
                'has_photo' => filled($teacher->photo_path),
            ])->values();

        $settings = null;
        $periods = collect();
        $assignments = collect();
        $entries = collect();
        $classTeachers = collect();
        if ($year) {
            $settings = SchoolTimetableSetting::query()->firstOrCreate(
                ['school_id' => $school->id, 'academic_year_id' => $year->id],
                ['working_days' => [1, 2, 3, 4, 5]],
            );
            $periods = SchoolTimetablePeriod::query()->where('school_id', $school->id)->where('academic_year_id', $year->id)->orderBy('position')->get();
            if ($periods->isEmpty()) {
                $periods = collect([
                    ['label' => 'Period 1', 'kind' => 'lesson', 'start_time' => '08:00', 'end_time' => '08:40'],
                    ['label' => 'Period 2', 'kind' => 'lesson', 'start_time' => '08:40', 'end_time' => '09:20'],
                    ['label' => 'Period 3', 'kind' => 'lesson', 'start_time' => '09:20', 'end_time' => '10:00'],
                    ['label' => 'Morning break', 'kind' => 'break', 'start_time' => '10:00', 'end_time' => '10:20'],
                    ['label' => 'Period 4', 'kind' => 'lesson', 'start_time' => '10:20', 'end_time' => '11:00'],
                    ['label' => 'Period 5', 'kind' => 'lesson', 'start_time' => '11:00', 'end_time' => '11:40'],
                    ['label' => 'Period 6', 'kind' => 'lesson', 'start_time' => '11:40', 'end_time' => '12:20'],
                ])->values()->map(fn ($period, $index) => SchoolTimetablePeriod::query()->create([
                    'school_id' => $school->id, 'academic_year_id' => $year->id,
                    ...$period, 'position' => $index + 1,
                ]));
            }

            $assignmentRows = TeachingAssignment::query()->where('school_id', $school->id)
                ->where('academic_year_id', $year->id)->whereIn('school_class_section_id', $sections->pluck('id'))
                ->with(['subject:id,name,code', 'teacher:id,first_name,last_name,employee_number,designation,photo_path,status', 'teacher.category:id,name,is_teaching'])
                ->orderBy('school_class_section_id')->get();
            $requirements = SchoolTimetableRequirement::query()->where('school_id', $school->id)
                ->where('academic_year_id', $year->id)->get()->keyBy('teaching_assignment_id');
            $assignments = $assignmentRows->map(fn ($assignment) => [
                'id' => $assignment->id,
                'section_id' => $assignment->school_class_section_id,
                'subject_id' => $assignment->subject_id,
                'subject' => $assignment->subject?->name ?? 'Subject',
                'subject_code' => $assignment->subject?->code,
                'teacher_id' => $assignment->teacher_profile_id,
                'teacher' => $assignment->teacher ? trim($assignment->teacher->first_name.' '.$assignment->teacher->last_name) : null,
                'teacher_number' => $assignment->teacher?->employee_number,
                'teacher_active' => $assignment->teacher?->category?->is_teaching && $assignment->teacher?->status === 'active',
                'periods_per_week' => $requirements->get($assignment->id)?->periods_per_week ?? 0,
            ])->values();

            $classTeachers = ClassTeacherAssignment::query()->where('school_id', $school->id)
                ->where('academic_year_id', $year->id)->whereIn('school_class_section_id', $sections->pluck('id'))
                ->with('teacher:id,first_name,last_name')->get()->mapWithKeys(fn ($row) => [
                    $row->school_class_section_id => trim(($row->teacher?->first_name ?? '').' '.($row->teacher?->last_name ?? '')),
                ]);

            $entries = SchoolTimetableEntry::query()->where('school_id', $school->id)->where('academic_year_id', $year->id)
                ->with(['period:id,label,kind,start_time,end_time,position', 'teachingAssignment.subject:id,name,code', 'teachingAssignment.teacher:id,first_name,last_name,employee_number', 'section.schoolClass:id,name,code'])
                ->get()->map(fn ($entry) => [
                    'id' => $entry->id,
                    'weekday' => $entry->weekday,
                    'period_id' => $entry->school_timetable_period_id,
                    'section_id' => $entry->school_class_section_id,
                    'assignment_id' => $entry->teaching_assignment_id,
                    'is_locked' => $entry->is_locked,
                    'period' => $entry->period?->label,
                    'subject' => $entry->teachingAssignment?->subject?->name ?? 'Subject',
                    'subject_code' => $entry->teachingAssignment?->subject?->code,
                    'teacher_id' => $entry->teachingAssignment?->teacher_profile_id,
                    'teacher' => $entry->teachingAssignment?->teacher ? trim($entry->teachingAssignment->teacher->first_name.' '.$entry->teachingAssignment->teacher->last_name) : null,
                    'class_name' => $entry->section?->schoolClass?->name,
                    'class_code' => $entry->section?->schoolClass?->code,
                    'section_name' => $entry->section?->name,
                ])->values();
        }

        $requestedClassId = $request->integer('class_id');
        $requestedSectionId = $request->integer('section_id');
        $requestedTeacherId = $request->integer('teacher_id');
        $selectedClass = $classes->firstWhere('id', $requestedClassId) ?? $classes->first();
        $sectionsForClass = $sections->where('class_id', $selectedClass?->id)->values();
        $selectedSection = $sectionsForClass->firstWhere('id', $requestedSectionId) ?? $sectionsForClass->first();
        $selectedTeacher = $teachers->firstWhere('id', $requestedTeacherId) ?? $teachers->first();

        return Inertia::render('school-admin/Timetable', [
            'schoolName' => $school->name,
            'academicYears' => $years,
            'selectedAcademicYearId' => $year?->id,
            'selectedClassId' => $selectedClass?->id,
            'selectedSectionId' => $selectedSection['id'] ?? null,
            'selectedTeacherId' => $selectedTeacher['id'] ?? null,
            'workingDays' => $settings?->working_days ?? [],
            'dayOptions' => self::DAYS,
            'periods' => $periods->map(fn ($period) => [
                'id' => $period->id, 'label' => $period->label, 'kind' => $period->kind,
                'start_time' => substr((string) $period->start_time, 0, 5), 'end_time' => substr((string) $period->end_time, 0, 5),
                'position' => $period->position,
            ])->values(),
            'classes' => $classes->map(fn ($class) => $class->only('id', 'name', 'code'))->values(),
            'sections' => $sections,
            'teachers' => $teachers,
            'assignments' => $assignments,
            'classTeachers' => $classTeachers,
            'entries' => $entries,
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'working_days' => ['required', 'array', 'min:1', 'max:7'],
            'working_days.*' => ['required', 'integer', 'distinct', 'between:1,7'],
            'periods' => ['required', 'array', 'min:1', 'max:20'],
            'periods.*.id' => ['nullable', 'integer'],
            'periods.*.label' => ['required', 'string', 'max:40'],
            'periods.*.kind' => ['required', Rule::in(['lesson', 'break'])],
            'periods.*.start_time' => ['required', 'date_format:H:i'],
            'periods.*.end_time' => ['required', 'date_format:H:i'],
        ]);
        if (! collect($data['periods'])->contains('kind', 'lesson')) {
            return back()->withErrors(['periods' => 'Add at least one lesson period.']);
        }
        $data['periods'] = collect($data['periods'])->sortBy('start_time')->values()->all();
        $ordered = collect($data['periods']);
        foreach ($ordered as $period) {
            if ($period['end_time'] <= $period['start_time']) {
                return back()->withErrors(['periods' => 'Every period must end after it starts.']);
            }
        }
        for ($index = 1; $index < $ordered->count(); $index++) {
            if ($ordered[$index]['start_time'] < $ordered[$index - 1]['end_time']) {
                return back()->withErrors(['periods' => 'Periods and breaks cannot overlap. Adjust the start or end times.']);
            }
        }

        $yearId = (int) $data['academic_year_id'];
        $existing = SchoolTimetablePeriod::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->get()->keyBy('id');
        $submittedIds = collect($data['periods'])->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        if (array_diff($submittedIds, $existing->keys()->map(fn ($id) => (int) $id)->all())) {
            return back()->withErrors(['periods' => 'A selected period does not belong to this school year. Refresh and try again.']);
        }
        $requestedDays = array_map('intval', $data['working_days']);
        $currentWorkingDays = SchoolTimetableSetting::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->first()?->working_days ?? [];
        $removedDays = array_diff($currentWorkingDays, $requestedDays);
        if ($removedDays && SchoolTimetableEntry::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->whereIn('weekday', $removedDays)->exists()) {
            return back()->withErrors(['working_days' => 'Move or remove scheduled lessons from a day before disabling it.']);
        }
        foreach ($data['periods'] as $periodData) {
            $period = ! empty($periodData['id']) ? $existing->get((int) $periodData['id']) : null;
            if ($period && $periodData['kind'] === 'break' && $period->kind === 'lesson' && $period->entries()->exists()) {
                return back()->withErrors(['periods' => "{$period->label} has lessons scheduled. Move them before changing it to a break."]);
            }
        }
        foreach ($existing->except($submittedIds) as $period) {
            if ($period->entries()->exists()) {
                return back()->withErrors(['periods' => "{$period->label} still contains scheduled lessons. Move or delete those lessons before removing the period."]);
            }
        }
        DB::transaction(function () use ($school, $data, $yearId): void {
            SchoolTimetableSetting::query()->updateOrCreate(
                ['school_id' => $school->id, 'academic_year_id' => $yearId],
                ['working_days' => array_values(array_map('intval', $data['working_days']))],
            );

            $existing = SchoolTimetablePeriod::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->get()->keyBy('id');
            SchoolTimetablePeriod::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->increment('position', 100);
            $kept = [];
            foreach (array_values($data['periods']) as $position => $periodData) {
                $attributes = [
                    'school_id' => $school->id, 'academic_year_id' => $yearId,
                    'label' => $periodData['label'], 'kind' => $periodData['kind'],
                    'start_time' => $periodData['start_time'], 'end_time' => $periodData['end_time'], 'position' => $position + 1,
                ];
                if (! empty($periodData['id'])) {
                    $period = $existing->get((int) $periodData['id']);
                    abort_unless($period, 404);
                    $period->update($attributes);
                    $kept[] = $period->id;
                } else {
                    $kept[] = SchoolTimetablePeriod::query()->create($attributes)->id;
                }
            }
            foreach ($existing->except($kept) as $period) {
                $period->delete();
            }
        });

        return $this->backToTimetable($yearId)->with('success', 'School days and periods saved.');
    }

    public function saveTargets(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'targets' => ['required', 'array', 'max:1000'],
            'targets.*.assignment_id' => ['required', 'integer', 'distinct'],
            'targets.*.periods_per_week' => ['required', 'integer', 'between:0,140'],
        ]);
        $yearId = (int) $data['academic_year_id'];
        $assignmentIds = collect($data['targets'])->pluck('assignment_id')->map(fn ($id) => (int) $id)->all();
        $assignments = TeachingAssignment::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)
            ->whereIn('id', $assignmentIds)->whereHas('section', fn ($query) => $query->where('is_active', true)->whereHas('schoolClass', fn ($class) => $class->where('is_active', true)))->get();
        if ($assignments->count() !== count($assignmentIds)) {
            return back()->withErrors(['targets' => 'One or more subject assignments no longer exist. Refresh and try again.']);
        }
        $settings = SchoolTimetableSetting::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->first();
        $days = count($settings?->working_days ?? []);
        $lessonPeriods = SchoolTimetablePeriod::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->where('kind', 'lesson')->count();
        $capacity = $days * $lessonPeriods;
        $allTargets = SchoolTimetableRequirement::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->get()->keyBy('teaching_assignment_id');
        foreach ($data['targets'] as $target) $allTargets[(int) $target['assignment_id']] = (object) ['periods_per_week' => (int) $target['periods_per_week']];
        $allAssignments = TeachingAssignment::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)
            ->whereHas('section', fn ($query) => $query->where('is_active', true)->whereHas('schoolClass', fn ($class) => $class->where('is_active', true)))->get();
        foreach ($allAssignments->groupBy('school_class_section_id') as $sectionId => $sectionAssignments) {
            $total = $sectionAssignments->sum(fn ($assignment) => (int) ($allTargets->get($assignment->id)?->periods_per_week ?? 0));
            if ($total > $capacity) {
                return back()->withErrors(['targets' => "The selected weekly lesson targets for section {$sectionId} exceed its {$capacity} available periods."]);
            }
        }

        DB::transaction(function () use ($school, $yearId, $data): void {
            foreach ($data['targets'] as $target) {
                SchoolTimetableRequirement::query()->updateOrCreate(
                    ['teaching_assignment_id' => $target['assignment_id']],
                    ['school_id' => $school->id, 'academic_year_id' => $yearId, 'periods_per_week' => $target['periods_per_week']],
                );
            }
        });

        return $this->backToTimetable($yearId)->with('success', 'Weekly lesson targets saved.');
    }

    public function saveEntry(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'entry_id' => ['nullable', 'integer'],
            'section_id' => ['required', 'integer', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'period_id' => ['required', 'integer'],
            'assignment_id' => ['required', 'integer'],
        ]);
        $yearId = (int) $data['academic_year_id'];
        $settings = SchoolTimetableSetting::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->firstOrFail();
        if (! in_array((int) $data['weekday'], $settings->working_days, true)) {
            return back()->withErrors(['weekday' => 'Choose one of the school’s active days.']);
        }
        $period = SchoolTimetablePeriod::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->where('kind', 'lesson')->findOrFail($data['period_id']);
        $section = DB::table('school_class_sections')->join('school_classes', 'school_classes.id', '=', 'school_class_sections.school_class_id')
            ->where('school_class_sections.id', $data['section_id'])->where('school_classes.school_id', $school->id)
            ->where('school_class_sections.is_active', true)->exists();
        abort_unless($section, 404);
        $assignment = TeachingAssignment::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)
            ->where('school_class_section_id', $data['section_id'])->whereNotNull('teacher_profile_id')->findOrFail($data['assignment_id']);
        $editing = ! empty($data['entry_id'])
            ? SchoolTimetableEntry::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->findOrFail($data['entry_id'])
            : null;
        $occupied = SchoolTimetableEntry::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)
            ->where('weekday', $data['weekday'])->where('school_timetable_period_id', $period->id)
            ->when($editing, fn ($query) => $query->where('id', '!=', $editing->id));
        if ((clone $occupied)->where('school_class_section_id', $data['section_id'])->exists()) {
            return back()->withErrors(['slot' => 'This class section already has a lesson in that period.']);
        }
        if ((clone $occupied)->whereHas('teachingAssignment', fn ($query) => $query->where('teacher_profile_id', $assignment->teacher_profile_id))->exists()) {
            return back()->withErrors(['slot' => 'This teacher is already assigned to another class at that time.']);
        }

        $entry = $editing ?? new SchoolTimetableEntry;
        $entry->fill([
            'school_id' => $school->id, 'academic_year_id' => $yearId,
            'school_class_section_id' => $data['section_id'], 'school_timetable_period_id' => $period->id,
            'teaching_assignment_id' => $assignment->id, 'weekday' => $data['weekday'], 'is_locked' => true,
        ])->save();

        return $this->backToTimetable($yearId, $data['section_id'])->with('success', 'Lesson saved and protected from auto-generation.');
    }

    public function deleteEntry(Request $request, int $entry): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $record = SchoolTimetableEntry::query()->where('school_id', $school->id)->findOrFail($entry);
        $yearId = $record->academic_year_id;
        $sectionId = $record->school_class_section_id;
        $record->delete();

        return $this->backToTimetable($yearId, $sectionId)->with('success', 'Lesson removed from the timetable.');
    }

    public function generate(Request $request, TimetableDraftGenerator $generator): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
        ]);
        $yearId = (int) $data['academic_year_id'];
        $settings = SchoolTimetableSetting::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->firstOrFail();
        $lessonPeriodIds = SchoolTimetablePeriod::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->where('kind', 'lesson')->orderBy('position')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! $lessonPeriodIds || ! $settings->working_days) {
            return $this->backToTimetable($yearId)->withErrors(['generate' => 'Set at least one school day and lesson period before generating a draft.']);
        }

        $assignmentRows = TeachingAssignment::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)
            ->whereHas('section', fn ($query) => $query->where('is_active', true)->whereHas('schoolClass', fn ($class) => $class->where('is_active', true)))
            ->with(['subject:id,name', 'teacher:id,status', 'teacher.category:id,name,is_teaching'])->get();
        $targets = SchoolTimetableRequirement::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->get()->keyBy('teaching_assignment_id');
        $inputs = $assignmentRows->map(fn ($row) => [
            'id' => $row->id, 'section_id' => $row->school_class_section_id,
            'subject_id' => $row->subject_id,
            'teacher_id' => $row->teacher?->category?->is_teaching && $row->teacher?->status === 'active' ? $row->teacher_profile_id : null,
            'target' => $targets->get($row->id)?->periods_per_week ?? 0,
        ])->all();
        $targetCount = array_sum(array_column($inputs, 'target'));
        if ($targetCount === 0) {
            return $this->backToTimetable($yearId)->withErrors(['generate' => 'Set one or more weekly lesson targets before generating the timetable.']);
        }

        $scheduled = DB::transaction(function () use ($school, $yearId, $settings, $lessonPeriodIds, $inputs, $generator): int {
            SchoolTimetableEntry::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->where('is_locked', false)->delete();
            $locked = SchoolTimetableEntry::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->where('is_locked', true)
                ->with('teachingAssignment:id,teacher_profile_id')
                ->get(['school_class_section_id', 'school_timetable_period_id', 'weekday', 'teaching_assignment_id'])
                ->map(fn ($entry) => [
                    'section_id' => $entry->school_class_section_id, 'period_id' => $entry->school_timetable_period_id,
                    'weekday' => $entry->weekday,
                    'teacher_id' => $entry->teachingAssignment?->teacher_profile_id,
                    'assignment_id' => $entry->teaching_assignment_id,
                ])->all();
            $placements = $generator->generate($settings->working_days, $lessonPeriodIds, $inputs, $locked);
            foreach ($placements as $placement) {
                SchoolTimetableEntry::query()->create([
                    'school_id' => $school->id, 'academic_year_id' => $yearId,
                    'school_class_section_id' => $placement['section_id'],
                    'school_timetable_period_id' => $placement['period_id'],
                    'teaching_assignment_id' => $placement['assignment_id'],
                    'weekday' => $placement['weekday'], 'is_locked' => false,
                ]);
            }
            return count($placements);
        });

        $lockedCount = SchoolTimetableEntry::query()->where('school_id', $school->id)->where('academic_year_id', $yearId)->where('is_locked', true)->count();
        $scheduledTotal = $scheduled + $lockedCount;
        $unscheduled = max(0, $targetCount - $scheduledTotal);
        $message = $unscheduled === 0
            ? "Draft generated: {$scheduled} lessons placed and {$lockedCount} manual lessons preserved, with no class or teacher clashes. Review the schedule."
            : "Draft generated with {$scheduledTotal} of {$targetCount} lessons placed. {$unscheduled} still need review; check targets, teacher assignments, and available periods.";

        Inertia::flash('toast', ['type' => $unscheduled ? 'warning' : 'success', 'message' => $message]);

        return $this->backToTimetable($yearId);
    }

    private function backToTimetable(int $yearId, ?int $sectionId = null): RedirectResponse
    {
        $query = ['academic_year_id' => $yearId];
        if ($sectionId) {
            $section = DB::table('school_class_sections')->join('school_classes', 'school_classes.id', '=', 'school_class_sections.school_class_id')
                ->where('school_class_sections.id', $sectionId)->first(['school_class_sections.id', 'school_classes.id as class_id']);
            $query['section_id'] = $sectionId;
            if ($section) $query['class_id'] = $section->class_id;
        }
        return redirect()->route('admin.timetable.index', $query);
    }
}
