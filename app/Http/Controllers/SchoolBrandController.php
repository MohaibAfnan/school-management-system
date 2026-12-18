<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SchoolBrandController extends Controller
{
    public function index(Request $request): Response
    {
        $school = $request->user()->school()->firstOrFail();

        return Inertia::render('school-admin/SchoolSettings', [
            'school' => $school->only('name', 'email', 'phone', 'address', 'city', 'province', 'country', 'education_zone'),
            'schoolName' => $school->name,
            'logoUrl' => $school->logo_path ? route('school.brand.logo', ['v' => md5($school->logo_path)]) : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'max:100'],
            'education_zone' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(2048)],
            'remove_logo' => ['nullable', 'boolean'],
        ]);
        $oldLogo = $school->logo_path;
        $newLogo = null;
        if ($request->hasFile('logo')) {
            $newLogo = $request->file('logo')->store("schools/{$school->id}/logos", 'local');
            abort_unless($newLogo, 500, 'Unable to store the school logo.');
        }
        try {
            $school->fill(collect($data)->only(['name', 'email', 'phone', 'address', 'city', 'province', 'country', 'education_zone'])->all());
            if ($newLogo || ($data['remove_logo'] ?? false)) {
                $school->logo_path = $newLogo;
            }
            $school->save();
        } catch (\Throwable $error) {
            if ($newLogo) {
                Storage::disk('local')->delete($newLogo);
            }
            throw $error;
        }
        if ($oldLogo && $oldLogo !== $school->logo_path) {
            Storage::disk('local')->delete($oldLogo);
        }

        return back()->with('success', 'School profile updated. New report cards use these details.');
    }

    public function logo(Request $request): BinaryFileResponse
    {
        $school = $request->user()->school()->firstOrFail();
        abort_unless($school->logo_path && Storage::disk('local')->exists($school->logo_path), 404);

        $response = response()->file(Storage::disk('local')->path($school->logo_path));
        $response->setPrivate();
        $response->setMaxAge(300);

        return $response;
    }
}
