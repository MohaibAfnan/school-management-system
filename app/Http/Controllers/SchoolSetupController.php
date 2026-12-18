<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolClassSection;
use App\Models\SchoolHoliday;
use App\Models\StudentEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SchoolSetupController extends Controller
{
    private const HOLIDAY_CATEGORIES = ['public', 'religious', 'school', 'winter', 'summer', 'other'];

    public function index(Request $request): Response
    {
        $school = $this->school($request);
        $academicYears = $school->academicYears()->orderByDesc('start_date')->get();
        $academicYears->each(fn (AcademicYear $year) => $year->setAttribute('usage', $this->academicYearUsage($school, $year)));
        $requestedYearId = $request->integer('academic_year_id');
        $selectedYear = $requestedYearId
            ? $academicYears->firstWhere('id', $requestedYearId)
            : ($academicYears->firstWhere('is_current', true) ?? $academicYears->first());
        abort_if($requestedYearId && ! $selectedYear, 404);

        return Inertia::render('school-admin/AcademicSetup', [
            'school' => $school->only('id', 'name'),
            'academicYears' => $academicYears,
            'selectedAcademicYearId' => $selectedYear?->id,
            'holidays' => $school->holidays()->with('holidayCategory')->where(function ($query) use ($selectedYear): void {
                $query->whereNull('academic_year_id');
                if ($selectedYear) $query->orWhere('academic_year_id', $selectedYear->id);
            })->orderBy('start_date')->get(),
            'holidayCategories' => $school->holidayCategories()->orderBy('name')->get(['id', 'name', 'slug']),
        ]);
    }

    public function storeHolidayCategory(Request $request): RedirectResponse
    {
        $school = $this->school($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $name = trim($data['name']);
        $slug = Str::slug(mb_strtolower($name));

        if ($slug === '' || in_array($slug, self::HOLIDAY_CATEGORIES, true)) {
            return back()->withErrors(['name' => 'That name is already one of the built-in categories.']);
        }
        if ($school->holidayCategories()->where('slug', $slug)->exists()) {
            return back()->withErrors(['name' => 'A category with this name already exists in your school.']);
        }

        $school->holidayCategories()->create(['name' => $name, 'slug' => $slug]);

        return back()->with('success', 'Custom holiday category added.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $school = $this->school($request);
        $data = $this->validateHoliday($request, $school);
        $data['academic_year_id'] = $data['recurrence'] === 'yearly' ? null : ($data['academic_year_id'] ?? null);
        $school->holidays()->create($data);

        return back()->with('success', 'Holiday added to the school calendar.');
    }

    public function updateHoliday(Request $request, SchoolHoliday $holiday): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($holiday->school_id === $school->id, 404);
        $data = $this->validateHoliday($request, $school);
        $data['academic_year_id'] = $data['recurrence'] === 'yearly' ? null : ($data['academic_year_id'] ?? null);
        $holiday->update($data);

        return back()->with('success', 'Holiday updated.');
    }

    public function destroyHoliday(Request $request, SchoolHoliday $holiday): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($holiday->school_id === $school->id, 404);
        $holiday->delete();

        return back()->with('success', 'Holiday removed from the school calendar.');
    }

    public function classes(Request $request): Response
    {
        $school = $this->school($request);
        $academicYears = $school->academicYears()->orderByDesc('start_date')->get();
        $yearFilter = $request->input('academic_year_id');
        $showAllYears = $yearFilter === 'all';
        $requestedYearId = is_numeric($yearFilter) ? (int) $yearFilter : 0;
        if ($requestedYearId) {
            $selectedYear = $academicYears->firstWhere('id', $requestedYearId);
        } elseif ($showAllYears) {
            $selectedYear = null;
        } else {
            $selectedYear = $academicYears->firstWhere('is_current', true) ?? $academicYears->first();
        }
        abort_if($yearFilter !== null && ! $showAllYears && ! $selectedYear, 404);

        $classes = $school->schoolClasses()->with(['sections' => fn ($query) => $query->orderBy('name')])
            ->orderBy('sort_order')->orderBy('name')->get();
        $enrollmentCounts = StudentEnrollment::query()->where('school_id', $school->id)->where('status', 'active')
            ->when($selectedYear, fn ($query) => $query->where('academic_year_id', $selectedYear->id))
            ->whereNotNull('school_class_section_id')
            ->whereHas('student', fn ($query) => $query->where('status', 'active'))
            ->selectRaw('school_class_section_id, COUNT(*) AS student_count')
            ->groupBy('school_class_section_id')->pluck('student_count', 'school_class_section_id');
        foreach ($classes as $class) {
            $classCount = 0;
            foreach ($class->sections as $section) {
                $count = (int) ($enrollmentCounts->get($section->id) ?? 0);
                $section->setAttribute('students_count', $count);
                $classCount += $count;
            }
            $class->setAttribute('students_count', $classCount);
        }

        return Inertia::render('school-admin/Classes', [
            'schoolName' => $school->name,
            'academicYears' => $academicYears->map(fn ($year) => $year->only('id', 'name', 'is_current')),
            'selectedAcademicYearId' => $showAllYears ? 'all' : $selectedYear?->id,
            'classes' => $classes,
        ]);
    }

    public function storeAcademicYear(Request $request): RedirectResponse
    {
        $school = $this->school($request);
        $data = $this->validateAcademicYear($request, $school);

        $academicYear = DB::transaction(function () use ($school, $data): AcademicYear {
            if ($data['is_current']) {
                $school->academicYears()->update(['is_current' => false]);
            }

            return $school->academicYears()->create($data);
        });

        return redirect()->route('admin.setup.index', ['academic_year_id' => $academicYear->id])
            ->with('success', 'Academic year added.');
    }

    public function updateAcademicYear(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($academicYear->school_id === $school->id, 404);
        $data = $this->validateAcademicYear($request, $school, $academicYear->id);

        DB::transaction(function () use ($school, $academicYear, $data): void {
            if (DB::table('result_exams')->where('school_id', $school->id)->where('academic_year_id', $academicYear->id)
                ->where(fn ($query) => $query->whereDate('exam_date', '<', $data['start_date'])->orWhereDate('exam_date', '>', $data['end_date']))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['start_date' => 'These dates would exclude an existing exam. Keep all exam dates inside the academic year.']);
            }
            if ($data['is_current']) {
                $school->academicYears()->whereKeyNot($academicYear->id)->update(['is_current' => false]);
            } elseif ($academicYear->is_current) {
                $replacement = $school->academicYears()->whereKeyNot($academicYear->id)->orderByDesc('start_date')->first();
                if (! $replacement) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'is_current' => 'This is the only academic year. Keep it current or add another year first.',
                    ]);
                }
                $replacement->update(['is_current' => true]);
            }

            $academicYear->update($data);
        });

        return back()->with('success', 'Academic year updated.');
    }

    public function destroyAcademicYear(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($academicYear->school_id === $school->id, 404);

        $replacementId = DB::transaction(function () use ($school, $academicYear): ?int {
            $year = $school->academicYears()->lockForUpdate()->findOrFail($academicYear->id);
            $usage = $this->academicYearUsage($school, $year);
            $linkedCount = array_sum($usage);

            if ($linkedCount > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'academic_year' => "This year still has $linkedCount linked records. Move or remove its enrollments, movements, assignments, timetable data, and one-time holidays before deleting it.",
                ]);
            }

            $wasCurrent = $year->is_current;
            $year->delete();

            if (! $wasCurrent) {
                return null;
            }

            $replacement = $school->academicYears()->orderByDesc('start_date')->first();
            $replacement?->update(['is_current' => true]);

            return $replacement?->id;
        });

        $redirect = $replacementId
            ? redirect()->route('admin.setup.index', ['academic_year_id' => $replacementId])
            : redirect()->route('admin.setup.index');

        return $redirect->with('success', 'Academic year deleted.');
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $school = $this->school($request);
        $data = $this->validateClass($request, $school);

        DB::transaction(function () use ($school, $data): void {
            $sections = $this->sectionsFrom($data['sections'] ?? '');
            $class = $school->schoolClasses()->create(collect($data)->except('sections')->all());
            foreach ($sections as $section) {
                $class->sections()->create(['name' => $section]);
            }
        });

        return back()->with('success', 'Class and sections created.');
    }

    public function updateClass(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($schoolClass->school_id === $school->id, 404);
        $data = $this->validateClass($request, $school, $schoolClass->id);

        DB::transaction(function () use ($schoolClass, $data): void {
            $schoolClass->update(collect($data)->except('sections')->all());
            if (array_key_exists('sections', $data)) {
                $sectionNames = $this->sectionsFrom($data['sections'] ?? '');
                $schoolClass->sections()->whereNotIn('name', $sectionNames)->update(['is_active' => false]);
                foreach ($sectionNames as $name) {
                    $schoolClass->sections()->updateOrCreate(['name' => $name], ['is_active' => true]);
                }
            }
        });

        return back()->with('success', 'Class and sections updated.');
    }

    public function archiveClass(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($schoolClass->school_id === $school->id, 404);
        $schoolClass->update(['is_active' => false]);

        return back()->with('success', 'Class archived. Existing records remain preserved.');
    }

    public function storeSection(Request $request, SchoolClass $schoolClass): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($schoolClass->school_id === $school->id && $schoolClass->is_active, 404);
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('school_class_sections', 'name')->where('school_class_id', $schoolClass->id)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ]);
        $data['name'] = trim($data['name']);
        $schoolClass->sections()->create($data);

        return back()->with('success', 'Section added.');
    }

    public function updateSection(Request $request, SchoolClass $schoolClass, SchoolClassSection $section): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($schoolClass->school_id === $school->id && $section->school_class_id === $schoolClass->id, 404);
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('school_class_sections', 'name')->where('school_class_id', $schoolClass->id)->ignore($section->id)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['name'] = trim($data['name']);
        $section->update($data);

        return back()->with('success', 'Section updated.');
    }

    public function archiveSection(Request $request, SchoolClass $schoolClass, SchoolClassSection $section): RedirectResponse
    {
        $school = $this->school($request);
        abort_unless($schoolClass->school_id === $school->id && $section->school_class_id === $schoolClass->id, 404);
        $section->update(['is_active' => false]);

        return back()->with('success', 'Section archived; student records remain preserved.');
    }

    private function school(Request $request): School
    {
        return $request->user()->school()->firstOrFail();
    }

    private function validateAcademicYear(Request $request, School $school, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:20', Rule::unique('academic_years', 'name')->where('school_id', $school->id)->ignore($ignoreId)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'summer_break_start' => ['nullable', 'date'],
            'summer_break_end' => ['nullable', 'date', 'after_or_equal:summer_break_start'],
            'winter_break_start' => ['nullable', 'date'],
            'winter_break_end' => ['nullable', 'date', 'after_or_equal:winter_break_start'],
            'is_current' => ['required', 'boolean'],
        ]);
    }

    private function academicYearUsage(School $school, AcademicYear $year): array
    {
        $schoolId = $school->id;
        $yearId = $year->id;

        return [
            'student_enrollments' => DB::table('student_enrollments')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
            'student_movements' => DB::table('student_movements')->where('school_id', $schoolId)
                ->where(fn ($query) => $query->where('from_academic_year_id', $yearId)->orWhere('to_academic_year_id', $yearId))->count(),
            'teaching_assignments' => DB::table('teaching_assignments')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
            'class_teacher_assignments' => DB::table('class_teacher_assignments')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
            'holidays' => DB::table('school_holidays')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
            'result_exams' => DB::table('result_exams')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
            'timetable_settings' => DB::table('school_timetable_settings')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
            'timetable_periods' => DB::table('school_timetable_periods')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
            'timetable_requirements' => DB::table('school_timetable_requirements')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
            'timetable_entries' => DB::table('school_timetable_entries')->where('school_id', $schoolId)->where('academic_year_id', $yearId)->count(),
        ];
    }

    private function validateHoliday(Request $request, School $school): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'holiday_category_id' => ['required', 'integer', Rule::exists('school_holiday_categories', 'id')->where('school_id', $school->id)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'recurrence' => ['required', Rule::in(['once', 'yearly'])],
            'academic_year_id' => ['nullable', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function validateClass(Request $request, School $school, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:40', Rule::unique('school_classes', 'code')->where('school_id', $school->id)->ignore($ignoreId)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'sections' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function sectionsFrom(string $sections): array
    {
        return collect(preg_split('/[,\r\n]+/', $sections) ?: [])
            ->map(fn (string $name) => trim($name))
            ->filter()
            ->unique(fn (string $name) => mb_strtolower($name))
            ->values()
            ->all();
    }
}
