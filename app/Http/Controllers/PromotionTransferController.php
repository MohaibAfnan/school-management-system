<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolClassSection;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentMovement;
use App\Support\StudentRollNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PromotionTransferController extends Controller
{
    public function index(Request $request): Response
    {
        $school = $request->user()->school()->firstOrFail();
        $years = $school->academicYears()->orderBy('start_date')->get(['id', 'name', 'start_date', 'end_date', 'is_current']);
        $fromYear = $years->firstWhere('id', $request->integer('from_year'))
            ?? $years->firstWhere('is_current', true)
            ?? $years->last();
        $toYear = $years->firstWhere('id', $request->integer('to_year'));
        if (! $toYear || ($fromYear && $toYear->start_date->lte($fromYear->start_date))) {
            $toYear = $fromYear
                ? $years->first(fn (AcademicYear $year) => $year->start_date->gt($fromYear->start_date))
                : null;
        }

        $classes = $school->schoolClasses()->where('is_active', true)
            ->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'school_id', 'name', 'code', 'sort_order']);
        $enrollmentCounts = $fromYear || $toYear
            ? StudentEnrollment::query()->where('school_id', $school->id)->where('status', 'active')
                ->whereIn('academic_year_id', collect([$fromYear?->id, $toYear?->id])->filter()->unique())
                ->whereNotNull('school_class_section_id')
                ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                ->selectRaw('academic_year_id, school_class_section_id, COUNT(*) AS student_count')
                ->groupBy('academic_year_id', 'school_class_section_id')->get()
                ->keyBy(fn ($row) => $row->academic_year_id.':'.$row->school_class_section_id)
            : collect();
        $classId = $request->integer('class_id') ?: null;
        if ($classId && ! $classes->contains('id', $classId)) $classId = null;
        $sectionId = $request->integer('section_id') ?: null;
        if ($sectionId && ! $classes->contains(fn (SchoolClass $class) => $class->sections->contains('id', $sectionId))) $sectionId = null;
        $tab = in_array($request->input('tab'), ['promotion', 'transfer', 'history'], true) ? $request->input('tab') : 'promotion';
        $search = mb_substr(trim((string) $request->input('search', '')), 0, 120);
        $movementType = in_array($request->input('movement_type'), ['promotion', 'repeat', 'graduation', 'internal_transfer', 'transfer_out'], true)
            ? $request->input('movement_type')
            : '';

        $studentQuery = $school->students()->where('status', 'active')
            ->when($fromYear, fn ($query) => $query->whereHas('enrollments', fn ($enrollments) => $enrollments
                ->where('academic_year_id', $fromYear->id)->where('status', 'active')
                ->when($classId, fn ($rows) => $rows->whereHas('section', fn ($sections) => $sections->where('school_class_id', $classId)))
                ->when($sectionId, fn ($rows) => $rows->where('school_class_section_id', $sectionId))))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(fn ($nested) => $nested
                    ->where('first_name', 'like', '%'.$search.'%')
                    ->orWhere('middle_name', 'like', '%'.$search.'%')
                    ->orWhere('last_name', 'like', '%'.$search.'%')
                    ->orWhereHas('enrollments', fn ($enrollments) => $enrollments->where('roll_number', 'like', '%'.$search.'%'))
                    ->orWhereHas('guardians', fn ($guardians) => $guardians->where('guardians.name', 'like', '%'.$search.'%')));
            });

        $activeCount = $fromYear
            ? StudentEnrollment::query()->where('school_id', $school->id)->where('academic_year_id', $fromYear->id)
                ->where('status', 'active')->whereHas('student', fn ($query) => $query->where('status', 'active'))->count()
            : $school->students()->where('status', 'active')->count();
        $students = $studentQuery->with([
            'enrollments' => fn ($query) => $query->when($fromYear, fn ($rows) => $rows->where('academic_year_id', $fromYear->id))
                ->with(['section.schoolClass:id,name,code,sort_order', 'academicYear:id,name']),
        ])->orderBy('first_name')->orderBy('last_name')
            ->paginate(25)->withQueryString();
        $orderedClasses = $classes->values();
        $students->through(function (Student $student) use ($orderedClasses): array {
            $placement = $student->enrollments->first();
            $section = $placement?->section;
            $schoolClass = $section?->schoolClass;
            $currentIndex = $orderedClasses->search(fn (SchoolClass $class) => $class->id === $schoolClass?->id);
            $nextClass = $currentIndex === false ? null : $orderedClasses->get($currentIndex + 1);
            $suggestedSection = $nextClass
                ? ($nextClass->sections->firstWhere('name', $section?->name) ?? $nextClass->sections->first())
                : null;

            return [
                'id' => $student->id,
                'admission_number' => $placement?->roll_number,
                'name' => trim($student->first_name.' '.($student->middle_name ?? '').' '.$student->last_name),
                'gender' => $student->gender,
                'photo_url' => $student->photo_path ? route('admin.students.photo', $student->id) : null,
                'class_id' => $schoolClass?->id,
                'class_name' => $schoolClass?->name,
                'section_id' => $section?->id,
                'section_name' => $section?->name,
                'academic_year_id' => $placement?->academic_year_id,
                'academic_year_name' => $placement?->academicYear?->name,
                'suggested_action' => $schoolClass ? ($nextClass ? 'promote' : 'graduate') : null,
                'suggested_class_id' => $nextClass?->id,
                'suggested_class_name' => $nextClass?->name,
                'suggested_section_id' => $suggestedSection?->id,
                'suggested_section_name' => $suggestedSection?->name,
            ];
        });

        $movements = StudentMovement::query()->where('school_id', $school->id)
            ->when($movementType, fn ($query) => $query->where('movement_type', $movementType))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested->where('destination_school', 'like', '%'.$search.'%')
                        ->orWhere('from_roll_number', 'like', '%'.$search.'%')
                        ->orWhere('to_roll_number', 'like', '%'.$search.'%')
                        ->orWhereHas('student', fn ($student) => $student
                            ->where('first_name', 'like', '%'.$search.'%')
                            ->orWhere('last_name', 'like', '%'.$search.'%')
                            ->orWhereHas('enrollments', fn ($enrollments) => $enrollments->where('roll_number', 'like', '%'.$search.'%')));
                });
            })
            ->with([
                'student:id,first_name,middle_name,last_name,photo_path',
                'student.currentEnrollment',
                'fromAcademicYear:id,name', 'toAcademicYear:id,name',
                'fromClass:id,name', 'fromSection:id,name', 'toClass:id,name', 'toSection:id,name',
                'performedBy:id,name',
            ])->latest('effective_date')->latest('id')->paginate(20)->withQueryString();
        $movements->through(fn (StudentMovement $movement): array => [
            'id' => $movement->id,
            'type' => $movement->movement_type,
            'effective_date' => $movement->effective_date->toDateString(),
            'student_id' => $movement->student_id,
            'student_name' => $movement->student ? trim($movement->student->first_name.' '.($movement->student->middle_name ?? '').' '.$movement->student->last_name) : 'Archived student',
            'admission_number' => $movement->student?->admission_number,
            'from_roll_number' => $movement->from_roll_number,
            'to_roll_number' => $movement->to_roll_number,
            'photo_url' => $movement->student?->photo_path ? route('admin.students.photo', $movement->student_id) : null,
            'from_year' => $movement->from_academic_year_name ?? $movement->fromAcademicYear?->name,
            'to_year' => $movement->to_academic_year_name ?? $movement->toAcademicYear?->name,
            'from_class' => $movement->from_class_name ?? $movement->fromClass?->name,
            'from_section' => $movement->from_section_name ?? $movement->fromSection?->name,
            'to_class' => $movement->to_class_name ?? $movement->toClass?->name,
            'to_section' => $movement->to_section_name ?? $movement->toSection?->name,
            'destination_school' => $movement->destination_school,
            'reason' => $movement->reason,
            'performed_by' => $movement->performedBy?->name,
        ]);

        return Inertia::render('school-admin/PromotionTransfers', [
            'schoolName' => $school->name,
            'academicYears' => $years->map(fn (AcademicYear $year) => [
                'id' => $year->id, 'name' => $year->name, 'is_current' => $year->is_current,
                'start_date' => $year->start_date->toDateString(), 'end_date' => $year->end_date->toDateString(),
            ]),
            'selectedFromYearId' => $fromYear?->id,
            'selectedToYearId' => $toYear?->id,
            'classes' => $classes->map(fn (SchoolClass $class) => [
                'id' => $class->id, 'name' => $class->name, 'code' => $class->code,
                'sections' => $class->sections->map(fn (SchoolClassSection $section) => [
                    'id' => $section->id,
                    'name' => $section->name,
                    'capacity' => $section->capacity,
                    'current_enrolled' => (int) ($enrollmentCounts->get(($fromYear?->id ?? 0).':'.$section->id)?->student_count ?? 0),
                    'promotion_enrolled' => (int) ($enrollmentCounts->get(($toYear?->id ?? 0).':'.$section->id)?->student_count ?? 0),
                ])->values(),
            ])->values(),
            'students' => $students,
            'movements' => $movements,
            'activeCount' => $activeCount,
            'filters' => [
                'tab' => $tab, 'class_id' => $classId, 'section_id' => $sectionId,
                'search' => $search, 'movement_type' => $movementType,
            ],
        ]);
    }

    public function promote(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'from_academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'to_academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'effective_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'students' => ['required', 'array', 'min:1', 'max:300'],
            'students.*.student_id' => ['required', 'integer', 'distinct'],
            'students.*.action' => ['required', Rule::in(['promote', 'repeat', 'graduate'])],
            'students.*.to_section_id' => ['nullable', 'integer', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
        ]);

        $fromYear = $school->academicYears()->findOrFail($data['from_academic_year_id']);
        $toYear = $school->academicYears()->findOrFail($data['to_academic_year_id']);
        if ($toYear->start_date->lte($fromYear->start_date)) {
            throw ValidationException::withMessages(['to_academic_year_id' => 'Choose an academic year that starts after the current year.']);
        }

        $classes = $school->schoolClasses()->where('is_active', true)
            ->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'school_id', 'name', 'code', 'sort_order'])->values();
        $studentInputs = collect($data['students'])->keyBy('student_id');

        DB::transaction(function () use ($school, $data, $fromYear, $toYear, $classes, $studentInputs, $request): void {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $students = $school->students()->whereIn('id', $studentInputs->keys())
                ->where('status', 'active')
                ->whereHas('enrollments', fn ($query) => $query->where('academic_year_id', $fromYear->id)->where('status', 'active'))
                ->with(['enrollments' => fn ($query) => $query->where('academic_year_id', $fromYear->id)
                    ->with(['section.schoolClass:id,name,code,sort_order', 'academicYear:id,name']), 'user'])
                ->lockForUpdate()->get()->keyBy('id');
            if ($students->count() !== $studentInputs->count()) {
                throw ValidationException::withMessages(['students' => 'Some selected students are no longer active in the chosen academic year. Refresh the list and try again.']);
            }

            $plannedTransitions = [];
            $plannedBySection = [];
            foreach ($studentInputs as $studentId => $input) {
                /** @var Student $student */
                $student = $students->get((int) $studentId);
                /** @var StudentEnrollment|null $sourceEnrollment */
                $sourceEnrollment = $student->enrollments->first();
                $sourceSection = $sourceEnrollment?->section;
                $sourceClass = $sourceSection?->schoolClass;
                $sourceIndex = $classes->search(fn (SchoolClass $class) => $class->id === $sourceClass?->id);
                $targetClass = match ($input['action']) {
                    'repeat' => $sourceIndex === false ? null : $classes->get($sourceIndex),
                    'promote' => $sourceIndex === false ? null : $classes->get($sourceIndex + 1),
                    default => null,
                };

                if (in_array($input['action'], ['promote', 'repeat'], true) && ! $targetClass) {
                    throw ValidationException::withMessages(['students' => "{$student->first_name} {$student->last_name} has no active target class. Update their placement or mark them as graduating."]);
                }

                $targetSection = null;
                if ($targetClass) {
                    $requestedSectionId = $input['to_section_id'] ?? null;
                    $targetSection = $requestedSectionId
                        ? $targetClass->sections->firstWhere('id', (int) $requestedSectionId)
                        : ($targetClass->sections->firstWhere('name', $sourceSection?->name) ?? $targetClass->sections->first());
                    if (! $targetSection) {
                        throw ValidationException::withMessages(['students' => "{$targetClass->name} has no active section. Add a section before moving students into it."]);
                    }
                    $plannedBySection[$targetSection->id] = ($plannedBySection[$targetSection->id] ?? 0) + 1;
                }

                $plannedTransitions[] = [
                    'student' => $student,
                    'input' => $input,
                    'target_class' => $targetClass,
                    'target_section' => $targetSection,
                ];
            }

            $lockedSections = collect();
            if ($plannedBySection) {
                $lockedSections = SchoolClassSection::query()->whereIn('id', array_keys($plannedBySection))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                foreach ($plannedTransitions as &$transition) {
                    $targetClass = $transition['target_class'];
                    if (! $targetClass) continue;

                    $section = $lockedSections->get($transition['target_section']->id);
                    if (! $section || ! $section->is_active || $section->school_class_id !== $targetClass->id) {
                        throw ValidationException::withMessages(['students' => 'A destination section changed while this rollover was being prepared. Refresh and review the placements again.']);
                    }
                    $transition['target_section'] = $section;
                }
                unset($transition);

                foreach ($plannedBySection as $sectionId => $incomingCount) {
                    $section = $lockedSections->get($sectionId);
                    $enrolled = StudentEnrollment::query()->where('school_id', $school->id)
                        ->where('academic_year_id', $toYear->id)->where('school_class_section_id', $sectionId)
                        ->where('status', 'active')->whereHas('student', fn ($query) => $query->where('status', 'active'))
                        ->lockForUpdate()->count();
                    if ($section->capacity !== null && $enrolled + $incomingCount > $section->capacity) {
                        $className = $classes->firstWhere('id', $section->school_class_id)?->name ?? 'the destination class';
                        throw ValidationException::withMessages(['students' => "Section {$section->name} in {$className} has room for ".max(0, $section->capacity - $enrolled)." more student(s), but this rollover would add {$incomingCount}. Choose another section or adjust its capacity."]);
                    }
                }
            }

            foreach ($plannedTransitions as $transition) {
                /** @var Student $student */
                $student = $transition['student'];
                $input = $transition['input'];
                /** @var SchoolClass|null $targetClass */
                $targetClass = $transition['target_class'];
                /** @var SchoolClassSection|null $targetSection */
                $targetSection = $transition['target_section'];
                /** @var StudentEnrollment|null $sourceEnrollment */
                $sourceEnrollment = $student->enrollments->first();
                $sourceSection = $sourceEnrollment?->section;
                $sourceClass = $sourceSection?->schoolClass;
                $fromRollNumber = $sourceEnrollment?->roll_number;
                $toRollNumber = $fromRollNumber;
                if ($targetClass && $targetSection) {
                    $existingPlacement = StudentEnrollment::query()->where('school_id', $school->id)
                        ->where('student_id', $student->id)->where('academic_year_id', $toYear->id)
                        ->with('section:id,school_class_id')->first();
                    $sameClassPlacement = $existingPlacement?->section?->school_class_id === $targetClass->id;
                    $toRollNumber = ($sameClassPlacement ? $existingPlacement?->roll_number : null)
                        ?? StudentRollNumber::nextFor($school, $targetClass, $toYear);
                    StudentEnrollment::query()->updateOrCreate(
                        ['school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $toYear->id],
                        [
                            'school_class_section_id' => $targetSection->id,
                            'roll_number' => $toRollNumber,
                            'status' => 'active',
                        ],
                    );
                    StudentEnrollment::query()->where('school_id', $school->id)->where('student_id', $student->id)
                        ->where('academic_year_id', $fromYear->id)->where('status', 'active')->update(['status' => 'completed']);
                } else {
                    StudentEnrollment::query()->where('school_id', $school->id)->where('student_id', $student->id)
                        ->where('academic_year_id', $fromYear->id)->where('status', 'active')->update(['status' => 'graduated']);
                }
                $movementType = match ($input['action']) {
                    'promote' => 'promotion',
                    'repeat' => 'repeat',
                    default => 'graduation',
                };
                StudentMovement::create([
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'from_roll_number' => $fromRollNumber,
                    'to_roll_number' => $toRollNumber,
                    'movement_type' => $movementType,
                    'effective_date' => $data['effective_date'],
                    'from_academic_year_id' => $sourceEnrollment?->academic_year_id,
                    'to_academic_year_id' => $toYear->id,
                    'from_academic_year_name' => $sourceEnrollment?->academicYear?->name ?? $fromYear->name,
                    'to_academic_year_name' => $toYear->name,
                    'from_school_class_id' => $sourceClass?->id,
                    'from_school_class_section_id' => $sourceSection?->id,
                    'from_class_name' => $sourceClass?->name,
                    'from_section_name' => $sourceSection?->name,
                    'to_school_class_id' => $targetClass?->id,
                    'to_school_class_section_id' => $targetSection?->id,
                    'to_class_name' => $targetClass?->name,
                    'to_section_name' => $targetSection?->name,
                    'reason' => $data['reason'] ?? null,
                    'performed_by' => $request->user()->id,
                ]);

                $student->update(['status' => $input['action'] === 'graduate' ? 'inactive' : 'active']);
                if ($input['action'] === 'graduate') $student->user?->update(['is_active' => false]);
            }
        });

        return redirect()->route('admin.transfers.index', [
            'tab' => 'promotion', 'from_year' => $toYear->id,
        ])->with('success', count($data['students']).' student placement'.(count($data['students']) === 1 ? '' : 's').' updated. New-year roll numbers were recorded; stable portal login IDs were preserved.');
    }

    public function transferWithinSchool(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'student_ids' => ['required', 'array', 'min:1', 'max:300'],
            'student_ids.*' => ['required', 'integer', 'distinct'],
            'to_school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')->where('school_id', $school->id)->where('is_active', true)],
            'to_school_class_section_id' => ['required', 'integer', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
            'effective_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $targetClass = $school->schoolClasses()->where('is_active', true)->with('sections')->findOrFail($data['to_school_class_id']);
        if (! $targetClass->sections->contains(fn (SchoolClassSection $section) => $section->id === (int) $data['to_school_class_section_id'] && $section->is_active)) {
            throw ValidationException::withMessages(['to_school_class_section_id' => 'Choose an active section within the selected destination class.']);
        }

        DB::transaction(function () use ($school, $data, $targetClass, $request): void {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $students = $school->students()->whereIn('id', $data['student_ids'])
                ->where('status', 'active')
                ->whereHas('enrollments', fn ($query) => $query->where('academic_year_id', $data['academic_year_id'])->where('status', 'active'))
                ->with(['user', 'enrollments' => fn ($query) => $query->where('academic_year_id', $data['academic_year_id'])
                    ->with(['section.schoolClass:id,name', 'academicYear:id,name'])])->lockForUpdate()->get();
            if ($students->count() !== count($data['student_ids'])) {
                throw ValidationException::withMessages(['student_ids' => 'Some selected students are no longer active in this academic year. Refresh and try again.']);
            }

            $targetSection = SchoolClassSection::query()->whereKey($data['to_school_class_section_id'])
                ->lockForUpdate()->first();
            if (! $targetSection || ! $targetSection->is_active || $targetSection->school_class_id !== $targetClass->id) {
                throw ValidationException::withMessages(['to_school_class_section_id' => 'Choose an active section within the selected destination class.']);
            }

            foreach ($students as $student) {
                $placement = $student->enrollments->first();
                $sourceSection = $placement?->section;
                $sourceClass = $sourceSection?->schoolClass;
                if ($sourceClass?->id === $targetClass->id && $sourceSection?->id === (int) $data['to_school_class_section_id']) {
                    throw ValidationException::withMessages(['to_school_class_section_id' => "{$student->first_name} {$student->last_name} is already in this section."]);
                }
            }

            $enrolled = StudentEnrollment::query()->where('school_id', $school->id)
                ->where('academic_year_id', $data['academic_year_id'])
                ->where('school_class_section_id', $targetSection->id)->where('status', 'active')
                ->whereHas('student', fn ($query) => $query->where('status', 'active'))
                ->lockForUpdate()->count();
            if ($targetSection->capacity !== null && $enrolled + $students->count() > $targetSection->capacity) {
                throw ValidationException::withMessages(['to_school_class_section_id' => "Section {$targetSection->name} has room for ".max(0, $targetSection->capacity - $enrolled)." more student(s), but you selected {$students->count()}. Choose another section or adjust its capacity."]);
            }

            foreach ($students as $student) {
                $placement = $student->enrollments->first();
                $sourceSection = $placement?->section;
                $sourceClass = $sourceSection?->schoolClass;
                $fromRollNumber = $placement?->roll_number;
                $targetPlacement = StudentEnrollment::query()->where('school_id', $school->id)->where('student_id', $student->id)
                    ->where('academic_year_id', $data['academic_year_id'])->first();
                $classChanged = $sourceClass?->id !== $targetClass->id;
                $toRollNumber = $targetPlacement?->roll_number;
                if (! $toRollNumber || $classChanged) {
                    $year = $school->academicYears()->findOrFail($data['academic_year_id']);
                    $toRollNumber = StudentRollNumber::nextFor($school, $targetClass, $year);
                }
                StudentMovement::create([
                    'school_id' => $school->id, 'student_id' => $student->id,
                    'from_roll_number' => $fromRollNumber, 'to_roll_number' => $toRollNumber,
                    'movement_type' => 'internal_transfer', 'effective_date' => $data['effective_date'],
                    'from_academic_year_id' => $placement?->academic_year_id, 'to_academic_year_id' => $placement?->academic_year_id,
                    'from_academic_year_name' => $placement?->academicYear?->name,
                    'to_academic_year_name' => $placement?->academicYear?->name,
                    'from_school_class_id' => $sourceClass?->id, 'from_school_class_section_id' => $sourceSection?->id,
                    'from_class_name' => $sourceClass?->name,
                    'from_section_name' => $sourceSection?->name,
                    'to_school_class_id' => $targetClass->id, 'to_school_class_section_id' => (int) $data['to_school_class_section_id'],
                    'to_class_name' => $targetClass->name,
                    'to_section_name' => $targetSection->name,
                    'reason' => $data['reason'] ?? null, 'performed_by' => $request->user()->id,
                ]);
                StudentEnrollment::query()->updateOrCreate(
                    ['school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $data['academic_year_id']],
                    [
                        'school_class_section_id' => $targetSection->id,
                        'roll_number' => $toRollNumber,
                        'status' => 'active',
                    ],
                );
            }
        });

        return redirect()->route('admin.transfers.index', ['tab' => 'transfer', 'from_year' => $data['academic_year_id']])
            ->with('success', count($data['student_ids']).' student'.(count($data['student_ids']) === 1 ? '' : 's').' moved. Roll numbers were updated where needed; portal login IDs remain unchanged.');
    }

    public function transferOut(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'student_ids' => ['required', 'array', 'min:1', 'max:300'],
            'student_ids.*' => ['required', 'integer', 'distinct'],
            'effective_date' => ['required', 'date'],
            'destination_school' => ['nullable', 'string', 'max:180'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($school, $data, $request): void {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $students = $school->students()->whereIn('id', $data['student_ids'])
                ->where('status', 'active')
                ->whereHas('enrollments', fn ($query) => $query->where('academic_year_id', $data['academic_year_id'])->where('status', 'active'))
                ->with(['user', 'enrollments' => fn ($query) => $query->where('academic_year_id', $data['academic_year_id'])
                    ->with(['section.schoolClass:id,name', 'academicYear:id,name'])])->lockForUpdate()->get();
            if ($students->count() !== count($data['student_ids'])) {
                throw ValidationException::withMessages(['student_ids' => 'Some selected students are no longer active in this academic year. Refresh and try again.']);
            }

            foreach ($students as $student) {
                $placement = $student->enrollments->first();
                $section = $placement?->section;
                $schoolClass = $section?->schoolClass;
                StudentMovement::create([
                    'school_id' => $school->id, 'student_id' => $student->id,
                    'from_roll_number' => $placement?->roll_number,
                    'movement_type' => 'transfer_out', 'effective_date' => $data['effective_date'],
                    'from_academic_year_id' => $placement?->academic_year_id,
                    'from_academic_year_name' => $placement?->academicYear?->name,
                    'from_school_class_id' => $schoolClass?->id,
                    'from_school_class_section_id' => $section?->id,
                    'from_class_name' => $schoolClass?->name,
                    'from_section_name' => $section?->name,
                    'destination_school' => $data['destination_school'] ?? null,
                    'reason' => $data['reason'], 'performed_by' => $request->user()->id,
                ]);
                $student->update(['status' => 'inactive']);
                StudentEnrollment::query()->where('school_id', $school->id)->where('student_id', $student->id)
                    ->where('academic_year_id', $placement?->academic_year_id)->where('status', 'active')->update(['status' => 'transferred_out']);
                $student->user?->update(['is_active' => false]);
            }
        });

        return redirect()->route('admin.transfers.index', ['tab' => 'transfer', 'from_year' => $data['academic_year_id']])
            ->with('success', count($data['student_ids']).' student'.(count($data['student_ids']) === 1 ? '' : 's').' marked as transferred out. Their records and roll numbers were preserved.');
    }
}
