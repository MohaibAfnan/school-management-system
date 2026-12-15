<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\SchoolStaffDocument;
use App\Models\SchoolStaffProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SchoolStaffController extends Controller
{
    public function index(Request $request): Response
    {
        $school = $request->user()->school()->firstOrFail();
        $staff = $school->staffProfiles()->with(['category', 'user'])->when($request->filled('search'), function ($query) use ($request) {
            $term = '%'.$request->string('search')->trim().'%';
            $query->where(fn ($q) => $q->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('employee_number', 'like', $term)->orWhere('designation', 'like', $term)->orWhere('department', 'like', $term)->orWhere('contact_email', 'like', $term)->orWhereHas('user', fn ($user) => $user->where('email', 'like', $term)));
        })->when($request->filled('type'), function ($query) use ($request): void {
            $categorySlug = Str::slug(mb_strtolower($request->string('type')->toString()));
            $query->whereHas('category', fn ($category) => $category->where('slug', $categorySlug));
        })
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('school-admin/staff/Index', [
            'schoolName' => $school->name, 'staff' => $staff, 'filters' => $request->only('search', 'type'),
            'categories' => $school->staffCategories()->orderBy('name')->pluck('name'),
            'count' => $school->staffProfiles()->where('status', 'active')->count(),
            'teacherCount' => $school->staffProfiles()->where('status', 'active')->whereHas('category', fn ($query) => $query->where('is_teaching', true))->count(),
            'portalMessage' => $request->session()->get('portal_message'),
            'temporaryPassword' => $request->session()->get('portal_temporary_password'),
        ]);
    }

    public function create(Request $request): Response
    {
        $school = $request->user()->school()->firstOrFail();
        return Inertia::render('school-admin/staff/Create', [
            'schoolName' => $school->name,
            'categories' => $school->staffCategories()->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'], 'middle_name' => ['nullable', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'], 'phone' => ['nullable', 'string', 'max:40'],
            'gender' => ['nullable', Rule::in(['female', 'male', 'other'])], 'date_of_birth' => ['nullable', 'date', 'before:today'],
            'staff_type' => ['required', 'string', 'max:80'], 'designation' => ['required', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'], 'hire_date' => ['required', 'date'], 'qualifications' => ['nullable', 'string', 'max:3000'],
            'documents' => ['nullable', 'array', 'max:3'],
            'documents.*' => ['file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:5120'],
            'address' => ['nullable', 'string', 'max:2000'], 'emergency_contact_name' => ['nullable', 'string', 'max:160'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'], 'email_credentials' => ['required', 'boolean'],
        ]);
        $categoryName = Str::lower(trim($data['staff_type']));
        if ($data['email_credentials'] && empty($data['email'])) return back()->withErrors(['email' => 'Add an email address before requesting an email reset link.'])->withInput();

        $temporaryPassword = Str::password(16);
        $staff = \Illuminate\Support\Facades\DB::transaction(function () use ($school, $data, $temporaryPassword, $categoryName): SchoolStaffProfile {
            School::query()->whereKey($school->id)->lockForUpdate()->firstOrFail();
            $category = $this->findOrCreateStaffCategory($school, $categoryName);
            $employeeNumber = 'EMP'.str_pad((string) ($school->staffProfiles()->count() + 1), 4, '0', STR_PAD_LEFT);
            $loginEmail = $data['email'] ?: Str::lower($employeeNumber).'@staff.eduminio.local';
            $user = User::create([
                'name' => trim($data['first_name'].' '.($data['middle_name'] ?? '').' '.$data['last_name']), 'email' => $loginEmail,
                'login_id' => $employeeNumber, 'password' => $temporaryPassword, 'school_id' => $school->id,
                'is_active' => true, 'email_verified_at' => now(),
            ]);
            $user->schoolMemberships()->create(['school_id' => $school->id, 'role' => 'teacher', 'is_active' => true]);

            return $school->staffProfiles()->create([...collect($data)->except(['email_credentials', 'documents', 'staff_type', 'email'])->all(), 'staff_category_id' => $category->id, 'employee_number' => $employeeNumber, 'user_id' => $user->id]);
        });

        foreach ($request->file('documents', []) as $document) {
            $path = $document->store("staff/{$school->id}/{$staff->id}/documents", 'local');
            $staff->documents()->create([
                'original_name' => Str::limit(basename($document->getClientOriginalName()), 250, ''),
                'storage_path' => $path,
                'mime_type' => $document->getMimeType(),
                'file_size' => $document->getSize(),
            ]);
        }

        if ($data['email_credentials']) {
            try {
                Password::broker()->sendResetLink(['email' => $data['email']]);
                return redirect()->route('admin.staff.show', $staff)->with('portal_message', 'Staff profile created. A secure password setup link was emailed to '.$data['email'].'.');
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return redirect()->route('admin.staff.show', $staff)
            ->with('portal_message', 'Staff profile created. Copy and share this temporary password privately.')
            ->with('portal_temporary_password', $temporaryPassword);
    }

    public function show(Request $request, SchoolStaffProfile $staff): Response
    {
        $school = $request->user()->school()->firstOrFail();
        $staff = $school->staffProfiles()->with(['documents', 'category', 'user'])->findOrFail($staff->id);

        return Inertia::render('school-admin/staff/Show', [
            'schoolName' => $school->name, 'staff' => $staff,
            'categories' => $school->staffCategories()->orderBy('name')->pluck('name'),
            'portalMessage' => $request->session()->get('portal_message'),
            'temporaryPassword' => $request->session()->get('portal_temporary_password'),
        ]);
    }

    public function updateSection(Request $request, SchoolStaffProfile $staff): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $staff = $school->staffProfiles()->with(['user', 'category'])->findOrFail($staff->id);
        $section = $request->input('section');
        $rules = match ($section) {
            'personal' => [
                'first_name' => ['required', 'string', 'max:100'], 'middle_name' => ['nullable', 'string', 'max:100'], 'last_name' => ['required', 'string', 'max:100'],
                'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff->user_id)],
                'phone' => ['nullable', 'string', 'max:40'], 'gender' => ['nullable', Rule::in(['female', 'male', 'other'])],
                'date_of_birth' => ['nullable', 'date', 'before:today'], 'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            ],
            'employment' => [
                'staff_type' => ['required', 'string', 'max:80'], 'designation' => ['required', 'string', 'max:120'],
                'department' => ['nullable', 'string', 'max:120'], 'hire_date' => ['required', 'date'], 'qualifications' => ['nullable', 'string', 'max:3000'],
            ],
            'contact' => [
                'address' => ['nullable', 'string', 'max:2000'], 'emergency_contact_name' => ['nullable', 'string', 'max:160'],
                'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            ],
            default => abort(404),
        };
        $data = $request->validate($rules);
        $email = $data['email'] ?? null;
        unset($data['email']);
        if (isset($data['staff_type'])) {
            $category = $this->findOrCreateStaffCategory($school, Str::lower(trim($data['staff_type'])));
            unset($data['staff_type']);
            $data['staff_category_id'] = $category->id;
        }
        $photo = $data['photo'] ?? null;
        unset($data['photo']);
        if ($photo) {
            $old = $staff->photo_path;
            $staff->photo_path = $photo->store("staff/{$school->id}/{$staff->id}", 'local');
            $staff->save();
            if ($old) Storage::disk('local')->delete($old);
        }
        if ($section === 'personal' && ! $staff->user_id) {
            $data['contact_email'] = $email;
        }
        if ($data) $staff->update($data);
        if ($section === 'personal' && $staff->user) {
            $loginEmail = $email ?: Str::lower($staff->employee_number).'@staff.eduminio.local';
            $changed = $staff->user->email !== $loginEmail;
            $staff->user->update(['name' => trim($staff->first_name.' '.($staff->middle_name ?? '').' '.$staff->last_name), 'email' => $loginEmail, 'email_verified_at' => $changed && $staff->email ? null : $staff->user->email_verified_at]);
            if ($changed && $email) {
                try { $staff->user->sendEmailVerificationNotification(); } catch (\Throwable $exception) { report($exception); }
            }
        }

        return back()->with('profile_notice', 'Staff details saved.');
    }

    public function photo(Request $request, SchoolStaffProfile $staff)
    {
        $school = $request->user()->school()->firstOrFail();
        $staff = $school->staffProfiles()->findOrFail($staff->id);
        abort_unless($staff->photo_path && Storage::disk('local')->exists($staff->photo_path), 404);
        return response()->file(Storage::disk('local')->path($staff->photo_path), ['Cache-Control' => 'private, max-age=300']);
    }

    public function document(Request $request, SchoolStaffProfile $staff, SchoolStaffDocument $document)
    {
        $school = $request->user()->school()->firstOrFail();
        $staff = $school->staffProfiles()->findOrFail($staff->id);
        abort_unless($document->school_staff_profile_id === $staff->id, 404);
        abort_unless(Storage::disk('local')->exists($document->storage_path), 404);

        return response()->download(
            Storage::disk('local')->path($document->storage_path),
            $document->original_name,
            ['Cache-Control' => 'private, no-store'],
        );
    }

    public function resetPassword(Request $request, SchoolStaffProfile $staff): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $staff = $school->staffProfiles()->with('user')->findOrFail($staff->id);
        abort_unless($staff->user, 404);
        if ($staff->email) {
            try {
                $status = Password::broker()->sendResetLink(['email' => $staff->user->email]);
                if ($status === Password::RESET_LINK_SENT) return back()->with('portal_message', 'A password reset link was emailed to '.$staff->email.'.');
            } catch (\Throwable $exception) { report($exception); }
        }
        $password = Str::password(16);
        $staff->user->update(['password' => $password]);
        return back()->with('portal_message', 'Share this temporary password privately.')
            ->with('portal_temporary_password', $password);
    }

    public function archive(Request $request, SchoolStaffProfile $staff): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $staff = $school->staffProfiles()->with('user')->findOrFail($staff->id);
        $staff->update(['status' => 'inactive']);
        $staff->user?->update(['is_active' => false]);
        return redirect()->route('admin.staff.index')->with('staff_notice', 'Staff member archived; their history is preserved.');
    }

    private function findOrCreateStaffCategory(School $school, string $name): \App\Models\SchoolStaffCategory
    {
        $slug = Str::slug(mb_strtolower($name));
        if ($slug === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['staff_type' => 'Enter a valid staff category name.']);
        }

        return $school->staffCategories()->firstOrCreate(
            ['slug' => $slug],
            ['name' => $name, 'is_teaching' => $slug === 'teacher' || str_contains($slug, 'teacher')],
        );
    }
}
