<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\ClassTeacherAssignment;
use App\Models\TeachingAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeachingAssignmentController extends Controller
{
    public function index(Request $request): Response
    {
        $school = $request->user()->school()->firstOrFail();
        $years = $school->academicYears()->orderByDesc('start_date')->get(['id', 'name', 'is_current']);
        $requestedYear = $request->integer('academic_year_id');
        $year = $requestedYear
            ? $years->firstWhere('id', $requestedYear)
            : ($years->firstWhere('is_current', true) ?? $years->first());
        abort_if($requestedYear && ! $year, 404);

        $classes = $school->schoolClasses()->where('is_active', true)
            ->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'school_id', 'name', 'code']);
        $requestedClassId = $request->input('class_id');
        $showAllClasses = $requestedClassId === 'all';
        $class = is_numeric($requestedClassId)
            ? $classes->firstWhere('id', (int) $requestedClassId)
            : $classes->first();
        abort_if(is_numeric($requestedClassId) && ! $class, 404);

        $sectionIds = $classes->flatMap(fn ($item) => $item->sections->pluck('id'));
        $classTeachers = $year ? ClassTeacherAssignment::query()->where('school_id', $school->id)
            ->where('academic_year_id', $year->id)->whereIn('school_class_section_id', $sectionIds)
            ->with('teacher:id,first_name,last_name')->get()->keyBy('school_class_section_id') : collect();
        $assignmentsBySection = $year ? TeachingAssignment::query()->where('school_id', $school->id)
            ->where('academic_year_id', $year->id)->whereIn('school_class_section_id', $sectionIds)
            ->with(['subject:id,name,code,type', 'teacher:id,first_name,last_name,employee_number'])
            ->get()->groupBy('school_class_section_id') : collect();
        $sectionPayloads = $classes->flatMap(function ($item) use ($assignmentsBySection, $classTeachers) {
            return $item->sections->map(function ($section) use ($assignmentsBySection, $classTeachers, $item) {
                $assignments = $assignmentsBySection->get($section->id, collect())
                    ->map(fn (TeachingAssignment $assignment) => [
                        'subject_id' => $assignment->subject_id,
                        'teacher_id' => $assignment->teacher_profile_id,
                        'subject' => $assignment->subject,
                        'teacher' => $assignment->teacher ? [
                            'id' => $assignment->teacher->id,
                            'name' => trim($assignment->teacher->first_name.' '.$assignment->teacher->last_name),
                        ] : null,
                    ]);

                return [
                    'id' => $section->id,
                    'class_id' => $item->id,
                    'class_name' => $item->name,
                    'class_code' => $item->code,
                    'name' => $section->name,
                    'class_teacher_id' => $classTeachers->get($section->id)?->teacher_profile_id,
                    'class_teacher_name' => $classTeachers->get($section->id)?->teacher
                        ? trim($classTeachers->get($section->id)->teacher->first_name.' '.$classTeachers->get($section->id)->teacher->last_name)
                        : null,
                    'assignments' => $assignments,
                ];
            });
        })->values();
        $selectedClassSections = $showAllClasses
            ? $sectionPayloads
            : $sectionPayloads->where('class_id', $class?->id)->values();
        $classDiagrams = $classes->map(fn ($item) => [
            'id' => $item->id, 'name' => $item->name, 'code' => $item->code,
            'sections' => $sectionPayloads->where('class_id', $item->id)->values(),
        ]);

        $teachers = $school->staffProfiles()->where('status', 'active')->whereHas('category', fn ($query) => $query->where('is_teaching', true))
            ->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name', 'employee_number', 'designation', 'photo_path'])
            ->map(fn ($teacher) => [
                'id' => $teacher->id,
                'name' => trim($teacher->first_name.' '.$teacher->last_name),
                'employee_number' => $teacher->employee_number,
                'designation' => $teacher->designation,
                'has_photo' => filled($teacher->photo_path),
            ]);

        return Inertia::render('school-admin/TeachingAssignments', [
            'schoolName' => $school->name,
            'academicYears' => $years,
            'selectedAcademicYearId' => $year?->id,
            'classes' => $classes->map(fn ($item) => $item->only('id', 'name', 'code')),
            'classDiagrams' => $classDiagrams,
            'selectedClassId' => $showAllClasses ? 'all' : $class?->id,
            'sections' => $selectedClassSections,
            'subjects' => $school->subjects()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'type']),
            'teachers' => $teachers,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')->where('school_id', $school->id)->where('is_active', true)],
            'all_classes' => ['sometimes', 'boolean'],
            'assignments' => ['present', 'array', 'max:1000'],
            'assignments.*.section_id' => ['required', 'integer', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
            'assignments.*.subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('school_id', $school->id)->where('is_active', true)],
            'assignments.*.teacher_id' => ['nullable', 'integer', Rule::exists('school_staff_profiles', 'id')->where('school_id', $school->id)->where('status', 'active')],
            'class_teachers' => ['present', 'array', 'max:500'],
            'class_teachers.*.section_id' => ['required', 'integer', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
            'class_teachers.*.teacher_id' => ['nullable', 'integer', Rule::exists('school_staff_profiles', 'id')->where('school_id', $school->id)->where('status', 'active')],
        ]);

        $teacherIds = collect($data['assignments'])->pluck('teacher_id')
            ->merge(collect($data['class_teachers'])->pluck('teacher_id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($teacherIds->isNotEmpty()) {
            $validTeacherCount = $school->staffProfiles()->whereIn('id', $teacherIds)->where('status', 'active')
                ->whereHas('category', fn ($query) => $query->where('is_teaching', true))->count();
            if ($validTeacherCount !== $teacherIds->count()) {
                return back()->withErrors(['assignments' => 'Choose active staff members in a teaching category.']);
            }
        }

        $class = $school->schoolClasses()->where('is_active', true)->findOrFail($data['class_id']);
        $sectionIds = ! empty($data['all_classes'])
            ? DB::table('school_class_sections')->join('school_classes', 'school_classes.id', '=', 'school_class_sections.school_class_id')
                ->where('school_classes.school_id', $school->id)->where('school_classes.is_active', true)
                ->where('school_class_sections.is_active', true)->pluck('school_class_sections.id')->map(fn ($id) => (int) $id)->all()
            : $class->sections()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $receivedSectionIds = collect($data['assignments'])->pluck('section_id')->map(fn ($id) => (int) $id)->unique()->all();
        $notInClass = array_diff($receivedSectionIds, $sectionIds);
        if ($notInClass) {
            return back()->withErrors(['assignments' => 'A section in this assignment does not belong to the selected class.']);
        }

        $classTeacherSectionIds = collect($data['class_teachers'])->pluck('section_id')->map(fn ($id) => (int) $id)->all();
        if (count($classTeacherSectionIds) !== count(array_unique($classTeacherSectionIds)) || array_diff($classTeacherSectionIds, $sectionIds) || array_diff($sectionIds, $classTeacherSectionIds)) {
            return back()->withErrors(['class_teachers' => 'Class teacher selections must belong to this class, with one selection per section.']);
        }

        $slots = collect($data['assignments'])->map(fn ($assignment) => $assignment['section_id'].'-'.$assignment['subject_id']);
        if ($slots->unique()->count() !== $slots->count()) {
            return back()->withErrors(['assignments' => 'Each subject can be assigned only once per section.']);
        }

        $existingAssignments = TeachingAssignment::query()->where('school_id', $school->id)
            ->where('academic_year_id', $data['academic_year_id'])
            ->whereIn('school_class_section_id', $sectionIds)->get()->keyBy(fn ($assignment) => $assignment->school_class_section_id.'-'.$assignment->subject_id);
        $incomingKeys = $slots->all();
        foreach ($existingAssignments as $key => $existing) {
            if (! in_array($key, $incomingKeys, true) && $existing->timetableEntries()->exists()) {
                return back()->withErrors(['assignments' => 'A subject with timetable lessons cannot be removed. Remove or move its lessons in the timetable first.']);
            }
        }

        foreach ($data['assignments'] as $assignment) {
            $key = $assignment['section_id'].'-'.$assignment['subject_id'];
            $existing = $existingAssignments->get($key);
            $newTeacherId = $assignment['teacher_id'] ?? null;
            if (! $existing || ! $newTeacherId || $existing->teacher_profile_id === (int) $newTeacherId) continue;

            $hasConflict = DB::table('school_timetable_entries as current_entry')
                ->join('school_timetable_entries as other_entry', function ($join) {
                    $join->on('other_entry.weekday', '=', 'current_entry.weekday')
                        ->on('other_entry.school_timetable_period_id', '=', 'current_entry.school_timetable_period_id')
                        ->on('other_entry.id', '!=', 'current_entry.id');
                })
                ->join('teaching_assignments as other_assignment', 'other_assignment.id', '=', 'other_entry.teaching_assignment_id')
                ->where('current_entry.school_id', $school->id)
                ->where('current_entry.academic_year_id', $data['academic_year_id'])
                ->where('current_entry.teaching_assignment_id', $existing->id)
                ->where('other_assignment.teacher_profile_id', $newTeacherId)
                ->exists();
            if ($hasConflict) {
                return back()->withErrors(['assignments' => 'This teacher already has a lesson in one of the selected timetable periods. Change the timetable first, then save the teacher assignment.']);
            }
        }

        DB::transaction(function () use ($school, $class, $data, $sectionIds, $existingAssignments, $incomingKeys): void {
            foreach ($existingAssignments as $key => $existing) {
                if (! in_array($key, $incomingKeys, true)) $existing->delete();
            }

            ClassTeacherAssignment::query()->where('school_id', $school->id)
                ->where('academic_year_id', $data['academic_year_id'])
                ->whereIn('school_class_section_id', $sectionIds)
                ->delete();

            foreach ($data['assignments'] as $assignment) {
                $key = $assignment['section_id'].'-'.$assignment['subject_id'];
                $record = $existingAssignments->get($key) ?? new TeachingAssignment;
                $record->fill([
                    'school_id' => $school->id,
                    'academic_year_id' => $data['academic_year_id'],
                    'school_class_section_id' => $assignment['section_id'],
                    'subject_id' => $assignment['subject_id'],
                    'teacher_profile_id' => $assignment['teacher_id'] ?? null,
                ])->save();
            }

            foreach ($data['class_teachers'] as $classTeacher) {
                if (empty($classTeacher['teacher_id'])) continue;

                ClassTeacherAssignment::create([
                    'school_id' => $school->id,
                    'academic_year_id' => $data['academic_year_id'],
                    'school_class_section_id' => $classTeacher['section_id'],
                    'teacher_profile_id' => $classTeacher['teacher_id'],
                ]);
            }
        });

        return redirect()->route('admin.teaching-assignments.index', [
            'academic_year_id' => $data['academic_year_id'],
            'class_id' => ! empty($data['all_classes']) ? 'all' : $class->id,
        ])->with('success', 'Teaching assignments saved.');
    }
}
