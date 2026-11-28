<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    private const TYPES = ['core', 'elective', 'other'];

    public function index(Request $request): Response
    {
        $school = $this->school($request);
        $subjects = $school->subjects()->withCount('teachingAssignments')->orderBy('name')->get();

        return Inertia::render('school-admin/Subjects', [
            'schoolName' => $school->name,
            'subjects' => $subjects,
            'summary' => [
                'total' => $subjects->count(),
                'active' => $subjects->where('is_active', true)->count(),
                'assigned' => $subjects->filter(fn (Subject $subject) => $subject->teaching_assignments_count > 0)->count(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $school = $this->school($request);
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'alpha_dash:ascii', Rule::unique('subjects', 'code')->where('school_id', $school->id)],
            'type' => ['required', Rule::in(self::TYPES)],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['name'] = trim($data['name']);
        $data['code'] = mb_strtoupper(trim($data['code']));
        $school->subjects()->create($data);

        return back()->with('success', 'Subject added to the school catalog.');
    }

    public function update(Request $request, Subject $subject): RedirectResponse
    {
        $school = $this->school($request);
        $subject = $school->subjects()->findOrFail($subject->id);
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'alpha_dash:ascii', Rule::unique('subjects', 'code')->where('school_id', $school->id)->ignore($subject->id)],
            'type' => ['required', Rule::in(self::TYPES)],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['name'] = trim($data['name']);
        $data['code'] = mb_strtoupper(trim($data['code']));
        $subject->update($data);

        return back()->with('success', 'Subject details updated.');
    }

    public function setStatus(Request $request, Subject $subject): RedirectResponse
    {
        $school = $this->school($request);
        $subject = $school->subjects()->findOrFail($subject->id);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        if (! $data['is_active'] && $subject->teachingAssignments()->exists()) {
            return back()->withErrors(['subject' => 'Remove this subject from all class assignments before archiving it.']);
        }

        $subject->update(['is_active' => $data['is_active']]);

        return back()->with('success', $data['is_active'] ? 'Subject restored.' : 'Subject archived.');
    }

    private function school(Request $request): School
    {
        return $request->user()->school()->firstOrFail();
    }
}
