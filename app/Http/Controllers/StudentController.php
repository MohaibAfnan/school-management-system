<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolClassSection;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentMovement;
use App\Models\User;
use App\Queries\StudentDirectoryQuery;
use App\Support\GuardianIdentity;
use App\Support\StudentRollNumber;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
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
        $students = app(StudentDirectoryQuery::class)->forSchool($school->id, $request->only('search', 'class', 'section'))
            ->paginate(15)->withQueryString();

        $students->getCollection()->each(fn (Student $student) => $this->applyNormalizedProfile($student));

        return Inertia::render('school-admin/students/Index', [
            'students' => $students, 'filters' => $request->only('search', 'class', 'section'), 'schoolName' => $school->name,
            'classes' => fn () => $school->schoolClasses()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'code']),
            'sections' => fn () => $school->schoolClasses()->where('is_active', true)->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('sort_order')->get(['id', 'name'])->flatMap(fn ($class) => $class->sections->map(fn ($section) => ['id' => $section->id, 'name' => $section->name, 'school_class_id' => $class->id, 'class_name' => $class->name]))->values(),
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
        $student = $school->students()->with([
            'user:id,name,email,login_id',
            'primaryGuardian:id,school_id,name,phone,secondary_phone,email,occupation,address,city,district',
            'currentEnrollment.section.schoolClass:id,name,code', 'currentEnrollment.academicYear:id,name', 'enrollments.academicYear:id,name',
        ])->findOrFail($student->id);
        $this->applyNormalizedProfile($student);

        return Inertia::render('school-admin/students/Show', [
            'schoolName' => $school->name, 'student' => $student, 'portalLoginId' => $student->user?->login_id,
            'classes' => $school->schoolClasses()->where('is_active', true)->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('sort_order')->get(['id', 'name', 'code']),
            'academicYears' => $school->academicYears()->orderByDesc('start_date')->get(['id', 'name', 'is_current']),
            'portalMessage' => $request->session()->get('portal_message'),
            'temporaryPassword' => $request->session()->get('portal_temporary_password'),
        ]);
    }

    public function lookupGuardian(Request $request)
    {
        $school = $request->user()->school()->firstOrFail();
        $validator = Validator::make($request->all(), [
            'guardian_cnic' => ['required', 'string', 'max:30'],
            'guardian_name' => ['nullable', 'string', 'max:160'],
            'guardian_phone' => ['nullable', 'string', 'max:40'],
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => 'Enter the guardian CNIC to search this school’s records.', 'errors' => $validator->errors()], 422);
        }

        $normalizedCnic = GuardianIdentity::normalizeCnic($request->string('guardian_cnic')->toString());
        if (! $normalizedCnic || strlen($normalizedCnic) !== 13) {
            return response()->json(['message' => 'Enter a valid 13-digit CNIC.'], 422);
        }

        $guardian = $school->guardians()->where('cnic_lookup_hash', GuardianIdentity::lookupHash($normalizedCnic))->first();
        $matchType = 'cnic';
        $legacyMatches = collect();

        if ($guardian) {
            $legacyMatches = $this->matchingLegacyGuardianRecords($school, $guardian->name, [$guardian->phone, $guardian->secondary_phone]);
        } elseif ($request->filled('guardian_name') && $request->filled('guardian_phone')) {
            $legacyMatches = $this->matchingLegacyGuardianRecords(
                $school,
                trim($request->string('guardian_name')->toString()),
                [$request->string('guardian_phone')->toString()],
            );
            $guardian = $legacyMatches->first();
            if ($guardian) {
                $matchType = 'legacy_contact';
            }
        }

        if (! $guardian) {
            return response()->json(['found' => false, 'message' => 'No matching guardian is saved in this school. A new guardian record can be created.']);
        }

        $guardianIds = collect([$guardian->id])->merge($legacyMatches->pluck('id'))->unique()->values();
        $students = $school->students()->whereHas('guardians', fn ($query) => $query->whereIn('guardians.id', $guardianIds))
            ->with(['currentEnrollment.section.schoolClass:id,name,code', 'currentEnrollment.academicYear:id,name'])
            ->orderBy('first_name')->orderBy('last_name')->get();
        $legacyDuplicateCount = $matchType === 'legacy_contact'
            ? max(0, $legacyMatches->count() - 1)
            : $legacyMatches->count();
        $legacyNote = $legacyDuplicateCount > 0
            ? " {$legacyDuplicateCount} matching older guardian record(s) will be consolidated."
            : '';
        $message = $matchType === 'legacy_contact'
            ? 'An older guardian record matches this name and phone but has no CNIC. Confirm to attach the CNIC and reuse the saved family record.'.$legacyNote
            : 'We found this guardian by CNIC. Confirm to reuse the saved record.'.$legacyNote;

        return response()->json([
            'found' => true,
            'match_type' => $matchType,
            'legacy_duplicate_count' => $legacyDuplicateCount,
            'message' => $message,
            'guardian' => ['id' => $guardian->id, 'name' => $guardian->name, 'phone' => $guardian->phone,
                'secondary_phone' => $guardian->secondary_phone, 'email' => $guardian->email, 'occupation' => $guardian->occupation,
                'address' => $guardian->address, 'city' => $guardian->city, 'district' => $guardian->district],
            'students' => $students->map(fn (Student $child) => [
                'id' => $child->id,
                'name' => trim($child->first_name.' '.($child->middle_name ?? '').' '.$child->last_name),
                'roll_number' => $child->currentEnrollment?->roll_number ?? $child->admission_number,
                'class' => $child->currentEnrollment?->section?->schoolClass?->name ?? $child->schoolClass?->name,
                'section' => $child->currentEnrollment?->section?->name ?? $child->section?->name,
                'academic_year' => $child->currentEnrollment?->academicYear?->name ?? $child->academicYear?->name,
            ])->values(),
        ]);
    }

    public function resetPortalPassword(Request $request, Student $student): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $student = $school->students()->with('user')->findOrFail($student->id);
        abort_unless($student->user, 404);

        if ($student->student_email) {
            try {
                $status = Password::broker()->sendResetLink(['email' => $student->user->email]);
                if ($status === Password::RESET_LINK_SENT) {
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
                'student_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($student->user_id)],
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
            if (! $matches) {
                return back()->withErrors(['school_class_section_id' => 'Choose a section belonging to this class.']);
            }
        }

        if ($photo) {
            $oldPhoto = $student->photo_path;
            $student->photo_path = $photo->store("students/{$school->id}/{$student->id}", 'local');
            $student->save();
            if ($oldPhoto) {
                Storage::disk('local')->delete($oldPhoto);
            }
        }
        if ($data && $section === 'admission') {
            DB::transaction(function () use ($school, $student, $data, $request): void {
                $previousYearId = (int) $student->academic_year_id;
                $previousClassId = (int) $student->school_class_id;
                $placementChanged = $student->school_class_id !== (int) $data['school_class_id']
                    || $student->school_class_section_id !== (int) $data['school_class_section_id']
                    || $student->academic_year_id !== (int) $data['academic_year_id'];
                if ($student->status === 'active' && $placementChanged) {
                    $destination = $this->lockSectionForPlacement($school, (int) $data['school_class_id'], (int) $data['school_class_section_id']);
                    $this->ensureSectionHasCapacity($destination, (int) $data['academic_year_id'], $student->id);
                }
                $fromRollNumber = $student->admission_number;
                $enrollment = $this->syncEnrollment($student, $data, placementChanged: $placementChanged,
                    previousYearId: $previousYearId, previousClassId: $previousClassId);
                $this->recordPlacementChange($student, $data, $request->user()->id, $fromRollNumber, $enrollment->roll_number);
                $student->update(collect($data)->only(['admission_date', 'admission_type', 'previous_school'])->all());
            });
        } elseif ($data && $section === 'guardian') {
            DB::transaction(function () use ($student, $data): void {
                $this->syncPrimaryGuardian($student, $data);
            });
        } elseif ($data && $section === 'address') {
            DB::transaction(function () use ($student, $data): void {
                $guardian = $student->primaryGuardian()->first();
                if (! $guardian) {
                    throw ValidationException::withMessages(['address' => 'Add a primary guardian before saving the family address.']);
                }

                $location = collect($data)->only(['address', 'city', 'district'])->all();
                $guardian->update($location);
                $sameAsGuardian = ($data['emergency_contact_name'] ?? null) === $guardian->name
                    && ($data['emergency_contact_phone'] ?? null) === $guardian->phone
                    && ($data['emergency_contact_relationship'] ?? null) === $guardian->pivot->relationship;
                DB::table('student_guardians')->where('school_id', $student->school_id)
                    ->where('student_id', $student->id)->where('guardian_id', $guardian->id)
                    ->update(['is_emergency_contact' => $sameAsGuardian, 'updated_at' => now()]);

                $student->update($sameAsGuardian
                    ? ['emergency_contact_name' => null, 'emergency_contact_phone' => null, 'emergency_contact_relationship' => null]
                    : collect($data)->only(['emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship'])->all());
            });
        } elseif ($data && $section !== 'guardian') {
            $student->update(collect($data)->except(['student_email'])->all());
        }
        if ($section === 'personal' && $student->user) {
            $studentEmail = $data['student_email'] ?? null;
            $loginEmail = $studentEmail ?: Str::lower($student->user->login_id ?: $student->admission_number).'@students.eduminio.local';
            $emailChanged = $student->user->email !== $loginEmail;
            $student->user->update([
                'name' => trim($student->first_name.' '.($student->middle_name ?? '').' '.$student->last_name),
                'email' => $loginEmail,
                'email_verified_at' => $emailChanged && $studentEmail ? null : $student->user->email_verified_at,
            ]);
            if ($emailChanged && $studentEmail) {
                try {
                    $student->user->sendEmailVerificationNotification();
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }
        if ($section === 'personal') {
            $student->user?->update(['name' => trim($student->first_name.' '.($student->middle_name ?? '').' '.$student->last_name)]);
        }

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
            'student_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($student->user_id)],
            'admission_date' => ['required', 'date'], 'admission_type' => ['required', Rule::in(['new', 'transfer', 'returning'])],
            'school_class_id' => ['required', Rule::exists('school_classes', 'id')->where('school_id', $school->id)->where('is_active', true)],
            'school_class_section_id' => ['required', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
            'academic_year_id' => ['required', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'guardian_name' => ['required', 'string', 'max:160'], 'guardian_relationship' => ['required', 'string', 'max:60'], 'guardian_phone' => ['required', 'string', 'max:40'],
            'guardian_email' => ['nullable', 'email', 'max:255'], 'secondary_contact' => ['nullable', 'string', 'max:40'], 'guardian_occupation' => ['nullable', 'string', 'max:100'],
            'emergency_contact_name' => ['nullable', 'string', 'max:160'], 'emergency_contact_phone' => ['nullable', 'string', 'max:40'], 'emergency_contact_relationship' => ['nullable', 'string', 'max:60'],
            'emergency_contact_same_as_guardian' => ['sometimes', 'boolean'],
            'address' => ['nullable', 'string', 'max:2000'], 'city' => ['nullable', 'string', 'max:100'], 'district' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:80'], 'identification_number' => ['nullable', 'string', 'max:80'], 'previous_school' => ['nullable', 'string', 'max:180'],
            'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])], 'allergies' => ['nullable', 'string', 'max:2000'], 'medical_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $sectionMatchesClass = $school->schoolClasses()->whereKey($data['school_class_id'])->whereHas('sections', fn ($query) => $query->whereKey($data['school_class_section_id'])->where('is_active', true))->exists();
        if (! $sectionMatchesClass) {
            return back()->withErrors(['school_class_section_id' => 'Choose a section belonging to the selected class.'])->withInput($request->except('guardian_cnic'));
        }
        $verificationEmailChanged = false;
        DB::transaction(function () use ($school, $student, $data, $request, &$verificationEmailChanged): void {
            $previousYearId = (int) $student->academic_year_id;
            $previousClassId = (int) $student->school_class_id;
            $placementChanged = $student->school_class_id !== (int) $data['school_class_id']
                || $student->school_class_section_id !== (int) $data['school_class_section_id']
                || $student->academic_year_id !== (int) $data['academic_year_id'];
            if ($student->status === 'active' && $placementChanged) {
                $destination = $this->lockSectionForPlacement($school, (int) $data['school_class_id'], (int) $data['school_class_section_id']);
                $this->ensureSectionHasCapacity($destination, (int) $data['academic_year_id'], $student->id);
            }
            $fromRollNumber = $student->admission_number;
            $enrollment = $this->syncEnrollment($student, $data, placementChanged: $placementChanged,
                previousYearId: $previousYearId, previousClassId: $previousClassId);
            $this->recordPlacementChange($student, $data, $request->user()->id, $fromRollNumber, $enrollment->roll_number);
            $student->update(collect($data)->except([
                'student_email', 'school_class_id', 'school_class_section_id', 'academic_year_id',
                'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_email', 'secondary_contact', 'guardian_occupation',
                'address', 'city', 'district', 'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship',
                'emergency_contact_same_as_guardian',
            ])->all());
            $this->syncPrimaryGuardian($student, $data);
            if ($student->user) {
                $loginEmail = $data['student_email'] ?: Str::lower($student->user->login_id ?: $student->admission_number).'@students.eduminio.local';
                $verificationEmailChanged = (bool) $data['student_email'] && $student->user->email !== $loginEmail;
                $student->user->update([
                    'name' => trim($data['first_name'].' '.($data['middle_name'] ?? '').' '.$data['last_name']),
                    'email' => $loginEmail,
                    'email_verified_at' => $verificationEmailChanged ? null : $student->user->email_verified_at,
                ]);
            }
        });

        if ($verificationEmailChanged && $student->user) {
            try {
                $student->user->sendEmailVerificationNotification();
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return redirect()->route('admin.students.show', $student)->with('admission_notice', 'Student profile updated. Placement history and roll number were saved; the portal login ID remains unchanged.');
    }

    public function archive(Request $request, Student $student): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $student = $school->students()->with('user')->findOrFail($student->id);
        $student->update(['status' => 'inactive']);
        StudentEnrollment::query()->where('school_id', $school->id)->where('student_id', $student->id)
            ->orderByDesc('created_at')->orderByDesc('id')->first()?->update(['status' => 'inactive']);
        $student->user?->update(['is_active' => false]);

        return redirect()->route('admin.students.index')->with('admission_notice', 'Student archived. Their school records remain preserved.');
    }

    public function store(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $request->merge(['guardian_cnic' => GuardianIdentity::normalizeCnic($request->input('guardian_cnic'))]);
        $validator = Validator::make($request->all(), [
            'first_name' => ['required', 'string', 'max:100'], 'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'], 'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['required', Rule::in(['female', 'male', 'other'])], 'student_email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'admission_date' => ['required', 'date'], 'admission_type' => ['required', Rule::in(['new', 'transfer', 'returning'])],
            'school_class_id' => ['required', 'integer', Rule::exists('school_classes', 'id')->where('school_id', $school->id)->where('is_active', true)],
            'school_class_section_id' => ['required', 'integer', Rule::exists('school_class_sections', 'id')->where('is_active', true)],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('school_id', $school->id)],
            'guardian_name' => ['required', 'string', 'max:160'], 'guardian_relationship' => ['required', 'string', 'max:60'],
            'guardian_phone' => ['required', 'string', 'max:40'], 'guardian_email' => ['nullable', 'email', 'max:255'],
            'guardian_cnic' => ['required', 'digits:13'],
            'existing_guardian_id' => ['nullable', 'integer', Rule::exists('guardians', 'id')->where('school_id', $school->id)],
            'secondary_contact' => ['nullable', 'string', 'max:40'], 'guardian_occupation' => ['nullable', 'string', 'max:100'],
            'emergency_contact_name' => ['nullable', 'string', 'max:160'], 'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:60'], 'address' => ['nullable', 'string', 'max:2000'],
            'emergency_contact_same_as_guardian' => ['required', 'boolean'],
            'city' => ['nullable', 'string', 'max:100'], 'district' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:80'], 'identification_number' => ['nullable', 'string', 'max:80'],
            'previous_school' => ['nullable', 'string', 'max:180'], 'blood_group' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
            'allergies' => ['nullable', 'string', 'max:2000'], 'medical_notes' => ['nullable', 'string', 'max:2000'],
            'email_credentials' => ['required', 'boolean'],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->except('guardian_cnic'));
        }
        $data = $validator->validated();

        $sectionMatchesClass = $school->schoolClasses()->whereKey($data['school_class_id'])->whereHas('sections', fn ($query) => $query->whereKey($data['school_class_section_id'])->where('is_active', true))->exists();
        if (! $sectionMatchesClass) {
            return back()->withErrors(['school_class_section_id' => 'Choose a section belonging to the selected class.'])->withInput($request->except('guardian_cnic'));
        }
        if ($data['admission_type'] === 'transfer' && empty($data['previous_school'])) {
            return back()->withErrors(['previous_school' => 'Enter the previous school for a transfer admission.'])->withInput($request->except('guardian_cnic'));
        }
        if ($data['email_credentials'] && empty($data['student_email'])) {
            return back()->withErrors(['student_email' => 'Enter a student email before choosing email delivery.'])->withInput($request->except('guardian_cnic'));
        }

        $password = Str::password(14);
        $student = DB::transaction(function () use ($school, $data, $password): Student {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $destination = $this->lockSectionForPlacement($school, (int) $data['school_class_id'], (int) $data['school_class_section_id']);
            $this->ensureSectionHasCapacity($destination, (int) $data['academic_year_id']);
            $class = SchoolClass::query()->where('school_id', $school->id)->findOrFail($data['school_class_id']);
            $year = $school->academicYears()->findOrFail($data['academic_year_id']);
            $rollNumber = StudentRollNumber::nextFor($school, $class, $year);
            $loginId = 'STU-'.Str::upper((string) Str::ulid());
            $loginEmail = ($data['student_email'] ?? null) ?: Str::lower($loginId).'@students.eduminio.local';
            $user = User::create([
                'name' => trim($data['first_name'].' '.($data['middle_name'] ?? '').' '.$data['last_name']), 'email' => $loginEmail,
                'login_id' => $loginId, 'password' => $password, 'school_id' => $school->id,
                'is_active' => true, 'email_verified_at' => now(),
            ]);
            $user->schoolMemberships()->create(['school_id' => $school->id, 'role' => 'student', 'is_active' => true]);

            $studentData = collect($data)->except([
                'email_credentials', 'student_email', 'school_class_id', 'school_class_section_id', 'academic_year_id',
                'guardian_cnic', 'existing_guardian_id', 'emergency_contact_same_as_guardian',
                'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_email', 'secondary_contact', 'guardian_occupation',
                'address', 'city', 'district', 'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relationship',
            ])->all();
            $student = $school->students()->create([...$studentData, 'user_id' => $user->id, 'status' => 'active']);
            $this->syncPrimaryGuardian($student, $data, $data['guardian_cnic'] ?? null, isset($data['existing_guardian_id']) ? (int) $data['existing_guardian_id'] : null);
            $this->syncEnrollment($student, $data, $rollNumber, true);

            return $student->load('user');
        });

        $loginId = $student->user?->login_id ?? '';
        $notice = 'Admission saved. Student roll number: '.$student->admission_number.'. Portal login ID: '.$loginId;
        if ($data['email_credentials']) {
            try {
                Mail::raw("Welcome to {$school->name}. Your student portal login ID is {$loginId}. Student roll number: {$student->admission_number}. Password: {$password}\nSign in at ".url('/login'), function ($message) use ($data, $school) {
                    $message->to($data['student_email'])->subject("Student portal access - {$school->name}");
                });
                $notice .= '. Credentials emailed to the student.';
            } catch (\Throwable $exception) {
                report($exception);
                $request->session()->flash('generated_credentials', ['rollNumber' => $student->admission_number, 'loginId' => $loginId, 'password' => $password]);
                $notice .= '. Email could not be sent; one-time credentials are shown below.';
            }
        } else {
            $request->session()->flash('generated_credentials', ['rollNumber' => $student->admission_number, 'loginId' => $loginId, 'password' => $password]);
            $notice .= '. Copy the one-time password and share it securely with the student.';
        }

        return redirect()->route('admin.students.index')->with('admission_notice', $notice);
    }

    private function applyNormalizedProfile(Student $student): Student
    {
        $student->loadMissing(['currentEnrollment.section.schoolClass', 'currentEnrollment.academicYear']);
        if ($student->relationLoaded('user')) {
            $student->setAttribute('student_email', $student->student_email);
        }

        $guardian = $student->primaryGuardian->first();
        if ($guardian) {
            $student->setAttribute('guardian_name', $guardian->name);
            $student->setAttribute('guardian_relationship', $guardian->pivot->relationship);
            $student->setAttribute('guardian_phone', $guardian->phone);
            $student->setAttribute('guardian_email', $guardian->email);
            $student->setAttribute('secondary_contact', $guardian->secondary_phone);
            $student->setAttribute('guardian_occupation', $guardian->occupation);
            $student->setAttribute('address', $guardian->address);
            $student->setAttribute('city', $guardian->city);
            $student->setAttribute('district', $guardian->district);
            if ($guardian->pivot->is_emergency_contact) {
                $student->setAttribute('emergency_contact_name', $guardian->name);
                $student->setAttribute('emergency_contact_phone', $guardian->phone);
                $student->setAttribute('emergency_contact_relationship', $guardian->pivot->relationship);
            }
        }

        return $student;
    }

    private function syncPrimaryGuardian(Student $student, array $data, ?string $cnic = null, ?int $requestedGuardianId = null): Guardian
    {
        $school = School::query()->findOrFail($student->school_id);
        $normalizedCnic = GuardianIdentity::normalizeCnic($cnic);
        $lookupHash = GuardianIdentity::lookupHash($normalizedCnic);
        $guardian = null;
        $matchedByCnic = false;

        if ($requestedGuardianId) {
            if (! $lookupHash) {
                throw ValidationException::withMessages(['guardian_cnic' => 'Enter the guardian CNIC before selecting a previous guardian record.']);
            }

            $guardian = $school->guardians()->whereKey($requestedGuardianId)->firstOrFail();
            if (filled($guardian->cnic_lookup_hash)) {
                if (! hash_equals((string) $guardian->cnic_lookup_hash, $lookupHash)) {
                    throw ValidationException::withMessages(['guardian_cnic' => 'The selected guardian does not match the CNIC entered. Search again and choose the matching record.']);
                }
            } else {
                $legacyMatches = $this->matchingLegacyGuardianRecords($school, $data['guardian_name'], [$data['guardian_phone'] ?? null]);
                if (! $legacyMatches->contains('id', $guardian->id)) {
                    throw ValidationException::withMessages(['guardian_cnic' => 'The saved guardian does not match the name and phone entered. Search again before reusing the record.']);
                }

                try {
                    $guardian->update(['cnic' => $normalizedCnic, 'cnic_lookup_hash' => $lookupHash]);
                } catch (QueryException $exception) {
                    throw ValidationException::withMessages(['guardian_cnic' => 'Another guardian record was just saved with this CNIC. Search again and select that record.']);
                }
            }
            $matchedByCnic = true;
        } elseif ($lookupHash) {
            $guardian = $school->guardians()->where('cnic_lookup_hash', $lookupHash)->first();
            $matchedByCnic = (bool) $guardian;
        }

        if (! $guardian && ! $lookupHash) {
            $guardian = $student->primaryGuardian()->first();
        }

        if (! $guardian) {
            try {
                $guardian = $school->guardians()->create([
                    'name' => $data['guardian_name'],
                    'phone' => $data['guardian_phone'] ?? null,
                    'secondary_phone' => $data['secondary_contact'] ?? null,
                    'email' => $data['guardian_email'] ?? null,
                    'occupation' => $data['guardian_occupation'] ?? null,
                    'address' => $data['address'] ?? null,
                    'city' => $data['city'] ?? null,
                    'district' => $data['district'] ?? null,
                    'cnic' => $normalizedCnic,
                    'cnic_lookup_hash' => $lookupHash,
                ]);
            } catch (QueryException $exception) {
                $guardian = $lookupHash ? $school->guardians()->where('cnic_lookup_hash', $lookupHash)->first() : null;
                if (! $guardian) {
                    throw $exception;
                }
                $matchedByCnic = true;
            }
        } elseif (! $matchedByCnic && ! $lookupHash) {
            $guardian->update([
                'name' => $data['guardian_name'], 'phone' => $data['guardian_phone'] ?? null,
                'secondary_phone' => $data['secondary_contact'] ?? null, 'email' => $data['guardian_email'] ?? null,
                'occupation' => $data['guardian_occupation'] ?? null,
                'address' => $data['address'] ?? $guardian->address, 'city' => $data['city'] ?? $guardian->city,
                'district' => $data['district'] ?? $guardian->district,
            ]);
        }

        if ($matchedByCnic) {
            $locationChanges = [];
            foreach (['address', 'city', 'district'] as $field) {
                if (filled($data[$field] ?? null) && $guardian->{$field} !== $data[$field]) {
                    $locationChanges[$field] = $data[$field];
                }
            }
            if ($locationChanges) {
                $guardian->update($locationChanges);
            }
            $this->mergeLegacyGuardianRecords($school, $guardian);
        }

        $now = now();
        $existingLink = DB::table('student_guardians')->where('school_id', $school->id)
            ->where('student_id', $student->id)->where('guardian_id', $guardian->id)->first();
        $isEmergencyContact = array_key_exists('emergency_contact_same_as_guardian', $data)
            ? (bool) $data['emergency_contact_same_as_guardian']
            : (bool) ($existingLink?->is_emergency_contact ?? false);
        DB::table('student_guardians')->where('school_id', $school->id)->where('student_id', $student->id)->update(['is_primary' => false, 'updated_at' => $now]);
        $link = [
            'school_id' => $school->id,
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'relationship' => $data['guardian_relationship'] ?? 'Guardian',
            'is_primary' => true,
            'is_emergency_contact' => $isEmergencyContact,
            'can_pick_up' => false,
            'receives_notifications' => true,
            'updated_at' => $now,
        ];
        $exists = DB::table('student_guardians')->where('school_id', $school->id)
            ->where('student_id', $student->id)->where('guardian_id', $guardian->id)->exists();
        if ($exists) {
            DB::table('student_guardians')->where('school_id', $school->id)->where('student_id', $student->id)
                ->where('guardian_id', $guardian->id)->update(collect($link)->except(['school_id', 'student_id', 'guardian_id'])->all());
        } else {
            DB::table('student_guardians')->insert([...$link, 'created_at' => $now]);
        }

        $studentContact = [];
        if ($isEmergencyContact) {
            $studentContact['emergency_contact_name'] = null;
            $studentContact['emergency_contact_phone'] = null;
            $studentContact['emergency_contact_relationship'] = null;
        } elseif (array_key_exists('emergency_contact_same_as_guardian', $data)
            || array_key_exists('emergency_contact_name', $data)
            || array_key_exists('emergency_contact_phone', $data)
            || array_key_exists('emergency_contact_relationship', $data)) {
            $studentContact['emergency_contact_name'] = $data['emergency_contact_name'] ?? null;
            $studentContact['emergency_contact_phone'] = $data['emergency_contact_phone'] ?? null;
            $studentContact['emergency_contact_relationship'] = $data['emergency_contact_relationship'] ?? null;
        }
        if ($studentContact) {
            $student->forceFill($studentContact);
            $student->save();
        }

        return $guardian;
    }

    private function matchingLegacyGuardianRecords(School $school, string $name, array $phoneNumbers)
    {
        $name = trim($name);
        $phoneDigits = collect($phoneNumbers)->map(fn ($phone) => $this->guardianPhoneDigits($phone))
            ->filter()->unique()->values();
        if ($name === '' || $phoneDigits->isEmpty()) {
            return collect();
        }

        return $school->guardians()->whereNull('cnic_lookup_hash')->where('name', $name)
            ->orderBy('id')->get()->filter(function (Guardian $guardian) use ($phoneDigits): bool {
                return $phoneDigits->contains($this->guardianPhoneDigits($guardian->phone))
                    || $phoneDigits->contains($this->guardianPhoneDigits($guardian->secondary_phone));
            })->values();
    }

    private function guardianPhoneDigits(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }

    private function mergeLegacyGuardianRecords(School $school, Guardian $canonical): void
    {
        $duplicates = $this->matchingLegacyGuardianRecords($school, $canonical->name, [$canonical->phone, $canonical->secondary_phone]);

        foreach ($duplicates as $duplicate) {
            $links = DB::table('student_guardians')->where('school_id', $school->id)
                ->where('guardian_id', $duplicate->id)->get();

            foreach ($links as $link) {
                $canonicalLink = DB::table('student_guardians')->where('school_id', $school->id)
                    ->where('student_id', $link->student_id)->where('guardian_id', $canonical->id)->first();

                if ($canonicalLink) {
                    DB::table('student_guardians')->where('id', $canonicalLink->id)->update([
                        'relationship' => $canonicalLink->relationship === 'Guardian' ? $link->relationship : $canonicalLink->relationship,
                        'is_primary' => (bool) ($canonicalLink->is_primary || $link->is_primary),
                        'is_emergency_contact' => (bool) ($canonicalLink->is_emergency_contact || $link->is_emergency_contact),
                        'can_pick_up' => (bool) ($canonicalLink->can_pick_up || $link->can_pick_up),
                        'receives_notifications' => (bool) ($canonicalLink->receives_notifications || $link->receives_notifications),
                        'updated_at' => now(),
                    ]);
                    DB::table('student_guardians')->where('id', $link->id)->delete();
                } else {
                    DB::table('student_guardians')->where('id', $link->id)->update([
                        'guardian_id' => $canonical->id,
                        'updated_at' => now(),
                    ]);
                }

                if ($link->is_emergency_contact) {
                    Student::query()->where('school_id', $school->id)->whereKey($link->student_id)->update([
                        'emergency_contact_name' => null,
                        'emergency_contact_phone' => null,
                        'emergency_contact_relationship' => null,
                    ]);
                }
            }

            $missingDetails = [];
            foreach (['phone', 'secondary_phone', 'email', 'occupation', 'address', 'city', 'district'] as $field) {
                if (blank($canonical->{$field}) && filled($duplicate->{$field})) {
                    $missingDetails[$field] = $duplicate->{$field};
                }
            }
            if ($missingDetails) {
                $canonical->update($missingDetails);
            }
            $school->guardians()->whereKey($duplicate->id)->delete();
        }
    }

    private function syncEnrollment(
        Student $student,
        array $data,
        ?string $rollNumber = null,
        bool $placementChanged = false,
        ?int $previousYearId = null,
        ?int $previousClassId = null,
    ): StudentEnrollment {
        $school = School::query()->findOrFail($student->school_id);
        $yearId = (int) ($data['academic_year_id'] ?? $student->academic_year_id);
        $sectionId = isset($data['school_class_section_id']) ? (int) $data['school_class_section_id'] : null;
        $classId = (int) ($data['school_class_id'] ?? $student->school_class_id);
        $existing = StudentEnrollment::query()->where('school_id', $school->id)->where('student_id', $student->id)
            ->where('academic_year_id', $yearId)->first();

        $sameYearClassChanged = $placementChanged && $previousYearId === $yearId && $previousClassId !== $classId;
        if (! $rollNumber && ! $sameYearClassChanged) {
            $rollNumber = $existing?->roll_number;
        }
        if (! $rollNumber && $placementChanged) {
            $class = $school->schoolClasses()->findOrFail($classId);
            $year = $school->academicYears()->findOrFail($yearId);
            $rollNumber = StudentRollNumber::nextFor($school, $class, $year);
        }
        $rollNumber ??= $student->admission_number;

        $enrollment = StudentEnrollment::query()->updateOrCreate(
            ['school_id' => $school->id, 'student_id' => $student->id, 'academic_year_id' => $yearId],
            [
                'school_class_section_id' => $sectionId,
                'roll_number' => $rollNumber,
                'status' => $student->status ?: 'active',
            ],
        );

        if ($previousYearId && $previousYearId !== $yearId) {
            StudentEnrollment::query()->where('school_id', $school->id)->where('student_id', $student->id)
                ->where('academic_year_id', $previousYearId)->where('status', 'active')->update(['status' => 'completed']);
        }

        return $enrollment;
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
        if ($section->capacity === null) {
            return;
        }

        $enrolled = StudentEnrollment::query()->where('school_id', $section->school_id)
            ->where('academic_year_id', $academicYearId)
            ->where('school_class_section_id', $section->id)->where('status', 'active')
            ->whereHas('student', fn ($query) => $query->where('status', 'active'))
            ->when($excludingStudentId, fn ($query) => $query->where('student_id', '!=', $excludingStudentId))
            ->lockForUpdate()->count();

        if ($enrolled >= $section->capacity) {
            throw ValidationException::withMessages([
                'school_class_section_id' => "Section {$section->name} is at capacity ({$enrolled}/{$section->capacity}). Choose another section or increase its capacity.",
            ]);
        }
    }

    private function recordPlacementChange(Student $student, array $data, int $actorId, ?string $fromRollNumber = null, ?string $toRollNumber = null): void
    {
        $toClassId = (int) ($data['school_class_id'] ?? $student->school_class_id);
        $toSectionId = (int) ($data['school_class_section_id'] ?? $student->school_class_section_id);
        $toYearId = (int) ($data['academic_year_id'] ?? $student->academic_year_id);
        $fromClassId = $student->school_class_id;
        $fromSectionId = $student->school_class_section_id;
        $fromYearId = $student->academic_year_id;

        if ($fromClassId === $toClassId && $fromSectionId === $toSectionId && $fromYearId === $toYearId) {
            return;
        }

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
            'from_roll_number' => $fromRollNumber ?? $student->admission_number,
            'to_roll_number' => $toRollNumber ?? $student->admission_number,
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
