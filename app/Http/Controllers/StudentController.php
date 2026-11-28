<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolClassSection;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\StudentMovement;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {

        

        $school = $request->user()->school()->firstOrFail();
        $students = $school->students()->with(['schoolClass:id,name,code', 'section:id,school_class_id,name', 'academicYear:id,name'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%'.$request->string('search')->trim().'%';
                $query->where(fn ($q) => $q->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('admission_number', 'like', $term)->orWhere('guardian_name', 'like', $term));
            })
            ->when($request->filled('class'), fn ($query) => $query->where('school_class_id', $request->integer('class')))
            ->when($request->filled('section'), fn ($query) => $query->where('school_class_section_id', $request->integer('section')))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('school-admin/students/Index', [
            'students' => $students, 'filters' => $request->only('search', 'class', 'section'), 'schoolName' => $school->name,
            'classes' => $school->schoolClasses()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'code']),
            'sections' => $school->schoolClasses()->where('is_active', true)->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('sort_order')->get(['id', 'name'])->flatMap(fn ($class) => $class->sections->map(fn ($section) => ['id' => $section->id, 'name' => $section->name, 'school_class_id' => $class->id, 'class_name' => $class->name]))->values(),
            'generatedCredentials' => $request->session()->get('generated_credentials'),
            'notice' => $request->session()->get('admission_notice'),
        ]);
    }

    public function create(Request $request): Response
    {
        $school = $request->user()->school()->firstOrFail();

        return Inertia::render('school-admin/students/Create', [
            'schoolName' => $school->name,
            'classes' => $school->schoolClasses()->where('is_active', true)->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('sort_order')->get(['id', 'name', 'code']),
            'academicYears' => $school->academicYears()->orderByDesc('start_date')->get(['id', 'name', 'is_current']),
        ]);
    }

    public function show(Request $request, Student $student): Response
    {
        $school = $request->user()->school()->firstOrFail();
        $student = $school->students()->with(['schoolClass:id,name,code', 'section:id,school_class_id,name', 'academicYear:id,name'])->findOrFail($student->id);

        return Inertia::render('school-admin/students/Show', [
            'schoolName' => $school->name, 'student' => $student,
            'classes' => $school->schoolClasses()->where('is_active', true)->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('sort_order')->get(['id', 'name', 'code']),
            'academicYears' => $school->academicYears()->orderByDesc('start_date')->get(['id', 'name', 'is_current']),
            'portalMessage' => $request->session()->get('portal_message'),
            'temporaryPassword' => $request->session()->get('portal_temporary_password'),
        ]);
    }

    public function resetPortalPassword(Request $request, Student $student): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $student = $school->students()->with('user')->findOrFail($student->id);
        abort_unless($student->user, 404);

        if ($student->student_email) {
            try {
                $status = \Illuminate\Support\Facades\Password::broker()->sendResetLink(['email' => $student->user->email]);
                if ($status === \Illuminate\Support\Facades\Password::RESET_LINK_SENT) {
                    return back()->with('portal_message', 'A secure password reset link was emailed to '.$student->student_email.'.');
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $temporaryPassword = Str::password(16);
        $student->user->update(['password' => $temporaryPassword]);

        return back()->with('portal_message', $student->student_email
            ? 'We could not send the reset email. A one-time temporary password is shown below.'
            : 'No student email is saved. Share this one-time temporary password securely.')
            ->with('portal_temporary_password', $temporaryPassword);
    }

    public function updateSection(Request $request, Student $student): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $student = $school->students()->with('user')->findOrFail($student->id);
        $section = $request->input('section');
        $rules = match ($section) {
            'personal' => [
                'first_name' => ['required', 'string', 'max:100'], 'middle_name' => ['nullable', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
                'date_of_birth' => ['nullable', 'date', 'before:today'], 'gender' => ['required', Rule::in(['female', 'male', 'other'])],
                'student_email' => ['nullable', 'email', 'max:255', Rule::unique('students', 'student_email')->ignore($student->id), Rule::unique('users', 'email')->ignore($student->user_id)],
                'identification_number' => ['nullable', 'string', 'max:80'], 'nationality' => ['nullable', 'string', 'max:80'],
                'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            ],
            'admission' => [
                'admission_date' => ['required', 'date'], 'admission_type' => ['required', Rule::in(['new', 'transfer', 'returning'])],
                'school_class_id' => ['required', Rule::exists('school_classes', 'id')->where('school_id', $school->id)->where('is_active', true)],
                'school_class_section_id' => ['required', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
                'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
                'previous_school' => ['nullable', 'string', 'max:180'],
            ],
            'guardian' => [
                'guardian_name' => ['required', 'string', 'max:160'], 'guardian_relationship' => ['required', 'string', 'max:60'],
                'guardian_phone' => ['required', 'string', 'max:40'], 'guardian_email' => ['nullable', 'email', 'max:255'],
                'secondary_contact' => ['nullable', 'string', 'max:40'], 'guardian_occupation' => ['nullable', 'string', 'max:100'],
            ],
            'address' => [
                'address' => ['nullable', 'string', 'max:2000'], 'city' => ['nullable', 'string', 'max:100'], 'district' => ['nullable', 'string', 'max:100'],
                'emergency_contact_name' => ['nullable', 'string', 'max:160'], 'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
                'emergency_contact_relationship' => ['nullable', 'string', 'max:60'],
            ],
            'health' => [
                'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
                'allergies' => ['nullable', 'string', 'max:2000'], 'medical_notes' => ['nullable', 'string', 'max:2000'],
            ],
            default => abort(404),
        };
        $data = $request->validate($rules);
        $photo = $data['photo'] ?? null;
        unset($data['photo']);

        if ($section === 'admission') {
            $matches = $school->schoolClasses()->whereKey($data['school_class_id'])->whereHas('sections', fn ($query) => $query->whereKey($data['school_class_section_id'])->where('is_active', true))->exists();
            if (! $matches) return back()->withErrors(['school_class_section_id' => 'Choose a section belonging to this class.']);
        }

        if ($photo) {
            $oldPhoto = $student->photo_path;
            $student->photo_path = $photo->store("students/{$school->id}/{$student->id}", 'local');
            $student->save();
            if ($oldPhoto) Storage::disk('local')->delete($oldPhoto);
        }
        if ($data && $section === 'admission') {
            DB::transaction(function () use ($school, $student, $data, $request): void {
                $placementChanged = $student->school_class_id !== (int) $data['school_class_id']
                    || $student->school_class_section_id !== (int) $data['school_class_section_id']
                    || $student->academic_year_id !== (int) $data['academic_year_id'];
                if ($student->status === 'active' && $placementChanged) {
                    $destination = $this->lockSectionForPlacement($school, (int) $data['school_class_id'], (int) $data['school_class_section_id']);
                    $this->ensureSectionHasCapacity($destination, (int) $data['academic_year_id'], $student->id);
                }
                $this->recordPlacementChange($student, $data, $request->user()->id);
                $student->update($data);
            });
        } elseif ($data) {
            $student->update($data);
        }
        if ($section === 'personal' && $student->user) {
            $loginEmail = $student->student_email ?: Str::lower($student->admission_number).'@students.eduminio.local';
            $emailChanged = $student->user->email !== $loginEmail;
            $student->user->update([
                'name' => trim($student->first_name.' '.($student->middle_name ?? '').' '.$student->last_name),
                'email' => $loginEmail,
                'email_verified_at' => $emailChanged && $student->student_email ? null : $student->user->email_verified_at,
            ]);
            if ($emailChanged && $student->student_email) {
                try { $student->user->sendEmailVerificationNotification(); } catch (\Throwable $exception) { report($exception); }
            }
        }
        if ($section === 'personal') $student->user?->update(['name' => trim($student->first_name.' '.($student->middle_name ?? '').' '.$student->last_name)]);

        return back()->with('profile_notice', ucfirst($section).' details updated.');
    }

    public function photo(Request $request, Student $student)
    {
        $school = $request->user()->school()->firstOrFail();
        $student = $school->students()->findOrFail($student->id);
        abort_unless($student->photo_path && Storage::disk('local')->exists($student->photo_path), 404);

        return response()->file(Storage::disk('local')->path($student->photo_path), ['Cache-Control' => 'private, max-age=300']);
    }

    public function update(Request $request, Student $student): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $student = $school->students()->with('user')->findOrFail($student->id);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'], 'middle_name' => ['nullable', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before:today'], 'gender' => ['required', Rule::in(['female', 'male', 'other'])],
            'student_email' => ['nullable', 'email', 'max:255', Rule::unique('students', 'student_email')->ignore($student->id), Rule::unique('users', 'email')->ignore($student->user_id)],
            'admission_date' => ['required', 'date'], 'admission_type' => ['required', Rule::in(['new', 'transfer', 'returning'])],
            'school_class_id' => ['required', Rule::exists('school_classes', 'id')->where('school_id', $school->id)->where('is_active', true)],
            'school_class_section_id' => ['required', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'guardian_name' => ['required', 'string', 'max:160'], 'guardian_relationship' => ['required', 'string', 'max:60'], 'guardian_phone' => ['required', 'string', 'max:40'],
            'guardian_email' => ['nullable', 'email', 'max:255'], 'secondary_contact' => ['nullable', 'string', 'max:40'], 'guardian_occupation' => ['nullable', 'string', 'max:100'],
            'emergency_contact_name' => ['nullable', 'string', 'max:160'], 'emergency_contact_phone' => ['nullable', 'string', 'max:40'], 'emergency_contact_relationship' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:2000'], 'city' => ['nullable', 'string', 'max:100'], 'district' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:80'], 'identification_number' => ['nullable', 'string', 'max:80'], 'previous_school' => ['nullable', 'string', 'max:180'],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])], 'allergies' => ['nullable', 'string', 'max:2000'], 'medical_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $sectionMatchesClass = $school->schoolClasses()->whereKey($data['school_class_id'])->whereHas('sections', fn ($query) => $query->whereKey($data['school_class_section_id'])->where('is_active', true))->exists();
        if (! $sectionMatchesClass) return back()->withErrors(['school_class_section_id' => 'Choose a section belonging to the selected class.'])->withInput();
        DB::transaction(function () use ($school, $student, $data, $request): void {
            $placementChanged = $student->school_class_id !== (int) $data['school_class_id']
                || $student->school_class_section_id !== (int) $data['school_class_section_id']
                || $student->academic_year_id !== (int) $data['academic_year_id'];
            if ($student->status === 'active' && $placementChanged) {
                $destination = $this->lockSectionForPlacement($school, (int) $data['school_class_id'], (int) $data['school_class_section_id']);
                $this->ensureSectionHasCapacity($destination, (int) $data['academic_year_id'], $student->id);
            }
            $this->recordPlacementChange($student, $data, $request->user()->id);
            $student->update($data);
            $student->user?->update(['name' => trim($data['first_name'].' '.($data['middle_name'] ?? '').' '.$data['last_name'])]);
        });

        return redirect()->route('admin.students.show', $student)->with('admission_notice', 'Student profile updated. The original roll number has been preserved.');
    }

    public function archive(Request $request, Student $student): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $student = $school->students()->with('user')->findOrFail($student->id);
        $student->update(['status' => 'inactive']);
        $student->user?->update(['is_active' => false]);

        return redirect()->route('admin.students.index')->with('admission_notice', 'Student archived. Their school records remain preserved.');
    }

    public function store(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'], 'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'], 'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['required', Rule::in(['female', 'male', 'other'])], 'student_email' => ['nullable', 'email', 'max:255', 'unique:students,student_email', 'unique:users,email'],
            'admission_date' => ['required', 'date'], 'admission_type' => ['required', Rule::in(['new', 'transfer', 'returning'])],
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')->where('school_id', $school->id)->where('is_active', true)],
            'school_class_section_id' => ['required', 'integer', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'guardian_name' => ['required', 'string', 'max:160'], 'guardian_relationship' => ['required', 'string', 'max:60'],
            'guardian_phone' => ['required', 'string', 'max:40'], 'guardian_email' => ['nullable', 'email', 'max:255'],
            'secondary_contact' => ['nullable', 'string', 'max:40'], 'guardian_occupation' => ['nullable', 'string', 'max:100'],
            'emergency_contact_name' => ['nullable', 'string', 'max:160'], 'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:60'], 'address' => ['nullable', 'string', 'max:2000'],
            'city' => ['nullable', 'string', 'max:100'], 'district' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:80'], 'identification_number' => ['nullable', 'string', 'max:80'],
            'previous_school' => ['nullable', 'string', 'max:180'], 'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'allergies' => ['nullable', 'string', 'max:2000'], 'medical_notes' => ['nullable', 'string', 'max:2000'],
            'email_credentials' => ['required', 'boolean'],
        ]);

        $sectionMatchesClass = $school->schoolClasses()->whereKey($data['school_class_id'])->whereHas('sections', fn ($query) => $query->whereKey($data['school_class_section_id'])->where('is_active', true))->exists();
        if (! $sectionMatchesClass) return back()->withErrors(['school_class_section_id' => 'Choose a section belonging to the selected class.'])->withInput();
        if ($data['admission_type'] === 'transfer' && empty($data['previous_school'])) return back()->withErrors(['previous_school' => 'Enter the previous school for a transfer admission.'])->withInput();
        if ($data['email_credentials'] && empty($data['student_email'])) return back()->withErrors(['student_email' => 'Enter a student email before choosing email delivery.'])->withInput();

        $password = Str::password(14);
        $student = DB::transaction(function () use ($school, $data, $password): Student {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $destination = $this->lockSectionForPlacement($school, (int) $data['school_class_id'], (int) $data['school_class_section_id']);
            $this->ensureSectionHasCapacity($destination, (int) $data['academic_year_id']);
            $class = SchoolClass::query()->where('school_id', $school->id)->findOrFail($data['school_class_id']);
            $schoolCode = $this->schoolCode($school->name);
            $yearCode = substr((string) date('Y', strtotime($data['admission_date'])), -2);
            $prefix = $schoolCode.mb_strtoupper($class->code).$yearCode;
            $lastSequence = Student::query()->where('school_id', $school->id)->where('admission_number', 'like', '%'.$prefix)->get(['admission_number'])
                ->map(fn (Student $record) => (int) substr($record->admission_number, 0, strlen($record->admission_number) - strlen($prefix)))->max() ?? 0;
            $rollNumber = str_pad((string) ($lastSequence + 1), 2, '0', STR_PAD_LEFT).$prefix;
            $loginEmail = $data['student_email'] ?: Str::lower($rollNumber).'@students.eduminio.local';
            $user = User::create([
                'name' => trim($data['first_name'].' '.($data['middle_name'] ?? '').' '.$data['last_name']), 'email' => $loginEmail,
                'login_id' => $rollNumber, 'password' => $password, 'school_id' => $school->id, 'role' => 'student',
                'is_active' => true, 'email_verified_at' => now(),
            ]);

            return $school->students()->create([...collect($data)->except('email_credentials')->all(), 'user_id' => $user->id, 'admission_number' => $rollNumber, 'status' => 'active']);
        });

        $notice = 'Admission saved. Student portal login: '.$student->admission_number;
        if ($data['email_credentials']) {
            try {
                Mail::raw("Welcome to {$school->name}. Your student portal login is {$student->admission_number}. Password: {$password}\nSign in at ".url('/login'), function ($message) use ($data, $school) {
                    $message->to($data['student_email'])->subject("Student portal access - {$school->name}");
                });
                $notice .= '. Credentials emailed to the student.';
            } catch (\Throwable $exception) {
                report($exception);
                $request->session()->flash('generated_credentials', ['rollNumber' => $student->admission_number, 'password' => $password]);
                $notice .= '. Email could not be sent; one-time credentials are shown below.';
            }
        } else {
            $request->session()->flash('generated_credentials', ['rollNumber' => $student->admission_number, 'password' => $password]);
            $notice .= '. Copy the one-time password and share it securely with the student.';
        }

        return redirect()->route('admin.students.index')->with('admission_notice', $notice);
    }

    private function schoolCode(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];
        $initials = count($words) === 1 ? mb_substr($words[0], 0, 5) : collect($words)->map(fn (string $word) => mb_substr($word, 0, 1))->implode('');

        return mb_strtoupper(mb_substr($initials ?: mb_substr($name, 0, 3), 0, 5));
    }

    private function lockSectionForPlacement(School $school, int $classId, int $sectionId): SchoolClassSection
    {
        $section = SchoolClassSection::query()
            ->whereKey($sectionId)
            ->where('school_class_id', $classId)
            ->where('is_active', true)
            ->whereHas('schoolClass', fn ($query) => $query->where('school_id', $school->id)->where('is_active', true))
            ->lockForUpdate()
            ->first();

        if (! $section) {
            throw ValidationException::withMessages(['school_class_section_id' => 'Choose an active section within the selected class.']);
        }

        return $section;
    }

    private function ensureSectionHasCapacity(SchoolClassSection $section, int $academicYearId, ?int $excludingStudentId = null): void
    {
        if ($section->capacity === null) return;

        $enrolled = Student::query()->where('status', 'active')
            ->where('academic_year_id', $academicYearId)
            ->where('school_class_section_id', $section->id)
            ->when($excludingStudentId, fn ($query) => $query->where('id', '!=', $excludingStudentId))
            ->lockForUpdate()->count();

        if ($enrolled >= $section->capacity) {
            throw ValidationException::withMessages([
                'school_class_section_id' => "Section {$section->name} is at capacity ({$enrolled}/{$section->capacity}). Choose another section or increase its capacity.",
            ]);
        }
    }

    private function recordPlacementChange(Student $student, array $data, int $actorId): void
    {
        $toClassId = (int) ($data['school_class_id'] ?? $student->school_class_id);
        $toSectionId = (int) ($data['school_class_section_id'] ?? $student->school_class_section_id);
        $toYearId = (int) ($data['academic_year_id'] ?? $student->academic_year_id);
        $fromClassId = $student->school_class_id;
        $fromSectionId = $student->school_class_section_id;
        $fromYearId = $student->academic_year_id;

        if ($fromClassId === $toClassId && $fromSectionId === $toSectionId && $fromYearId === $toYearId) return;

        $fromYear = $fromYearId ? AcademicYear::find($fromYearId) : null;
        $toYear = AcademicYear::find($toYearId);
        $isForwardYearChange = $fromYear && $toYear && $toYear->start_date->gt($fromYear->start_date);
        $fromClassName = $fromClassId ? SchoolClass::where('school_id', $student->school_id)->whereKey($fromClassId)->value('name') : null;
        $toClassName = $toClassId ? SchoolClass::where('school_id', $student->school_id)->whereKey($toClassId)->value('name') : null;
        $fromSectionName = $fromSectionId ? SchoolClassSection::query()->whereKey($fromSectionId)
            ->whereHas('schoolClass', fn ($query) => $query->where('school_id', $student->school_id))->value('name') : null;
        $toSectionName = $toSectionId ? SchoolClassSection::query()->whereKey($toSectionId)
            ->whereHas('schoolClass', fn ($query) => $query->where('school_id', $student->school_id))->value('name') : null;

        StudentMovement::create([
            'school_id' => $student->school_id,
            'student_id' => $student->id,
            'movement_type' => $isForwardYearChange ? 'promotion' : 'internal_transfer',
            'effective_date' => now()->toDateString(),
            'from_academic_year_id' => $fromYearId,
            'to_academic_year_id' => $toYearId,
            'from_academic_year_name' => $fromYear?->name,
            'to_academic_year_name' => $toYear?->name,
            'from_school_class_id' => $fromClassId,
            'from_school_class_section_id' => $fromSectionId,
            'from_class_name' => $fromClassName,
            'from_section_name' => $fromSectionName,
            'to_school_class_id' => $toClassId,
            'to_school_class_section_id' => $toSectionId,
            'to_class_name' => $toClassName,
            'to_section_name' => $toSectionName,
            'reason' => 'Placement updated from the student profile.',
            'performed_by' => $actorId,
        ]);
    }
}
