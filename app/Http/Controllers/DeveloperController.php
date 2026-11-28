<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolAdminInvitation;
use App\Models\SchoolApplication;
use App\Models\SchoolPayment;
use App\Models\SchoolSubscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DeveloperController extends Controller
{
    public function dashboard(): Response
    {
        return Inertia::render('developer/Dashboard', [
            'stats' => [
                'schools' => School::count(),
                'activeSchools' => School::where('status', 'active')->count(),
                'pendingApplications' => SchoolApplication::where('status', 'payment_submitted')->count(),
                'plans' => Plan::count(),
            ],
            'applications' => SchoolApplication::with(['plan:id,name,price_pkr', 'payments:id,school_application_id,amount_pkr,transaction_reference,status'])
                ->whereIn('status', ['payment_submitted', 'awaiting_payment'])->latest()->get(),
            'plans' => Plan::orderBy('price_pkr')->get(),
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'alpha_dash', 'max:60', 'unique:plans,code'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_pkr' => ['required', 'integer', 'min:1'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:36'],
            'features_text' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        Plan::create([...collect($data)->except('features_text')->all(), 'features' => $this->features($data['features_text'] ?? ''), 'is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Subscription plan created.');
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'alpha_dash', 'max:60', Rule::unique('plans', 'code')->ignore($plan->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_pkr' => ['required', 'integer', 'min:1'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:36'],
            'features_text' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $plan->update([...collect($data)->except('features_text')->all(), 'features' => $this->features($data['features_text'] ?? ''), 'is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Subscription plan updated.');
    }

    public function reviewPayment(Request $request, SchoolApplication $application): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'review_notes' => ['nullable', 'string', 'max:2000']]);
        abort_unless($application->status === 'payment_submitted', 409, 'This application has already been reviewed.');

        $token = Str::random(64);
        DB::transaction(function () use ($request, $application, $data, $token) {
            $payment = $application->payments()->where('status', 'pending_review')->lockForUpdate()->firstOrFail();
            $payment->update(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_notes' => $data['review_notes'] ?? null]);
            $application->update(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_notes' => $data['review_notes'] ?? null]);

            if ($data['decision'] === 'approve') {
                $this->provisionSchool($application, $token);
            }
        });
        if ($data['decision'] === 'approve') {
            $this->sendInvitation($application->administrator_email, $application->school_name, $token);
        }

        return back()->with('success', $data['decision'] === 'approve' ? 'Payment approved; school workspace and admin invitation created.' : 'Application rejected with review notes.');
    }

    public function storeSchool(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:160'], 'school_email' => ['required', 'email', 'max:255'],
            'school_phone' => ['required', 'string', 'max:40'], 'school_address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'], 'province' => ['required', 'string', 'max:100'],
            'administrator_name' => ['required', 'string', 'max:160'], 'administrator_email' => ['required', 'email', 'max:255', 'unique:users,email', 'unique:school_applications,administrator_email'],
            'administrator_phone' => ['required', 'string', 'max:40'], 'plan_id' => ['required', 'exists:plans,id'],
        ]);
        $plan = Plan::whereKey($data['plan_id'])->where('is_active', true)->firstOrFail();
        $application = new SchoolApplication([...$data, 'reference' => (string) Str::uuid(), 'payment_method' => 'contact_sales', 'status' => 'approved', 'country' => 'Pakistan', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        $token = Str::random(64);
        DB::transaction(function () use ($application, $plan, $token) {
            $application->save();
            $this->provisionSchool($application, $token);
        });
        $this->sendInvitation($application->administrator_email, $application->school_name, $token);

        return back()->with('success', 'School created and admin invitation sent.');
    }

    public function receipt(SchoolPayment $payment)
    {
        abort_unless($payment->receipt_path && \Illuminate\Support\Facades\Storage::disk('local')->exists($payment->receipt_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($payment->receipt_path);
    }

    private function provisionSchool(SchoolApplication $application, string $token): void
    {
        $plan = Plan::findOrFail($application->plan_id);
        $slug = Str::slug($application->school_name);
        $base = $slug;
        for ($index = 2; School::where('slug', $slug)->exists(); $index++) {
            $slug = $base.'-'.$index;
        }
        $school = School::create([
            'name' => $application->school_name, 'slug' => $slug, 'email' => $application->school_email,
            'phone' => $application->school_phone, 'address' => $application->school_address,
            'city' => $application->city, 'province' => $application->province, 'country' => $application->country, 'status' => 'active',
        ]);
        SchoolSubscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'price_pkr' => $plan->price_pkr,
            'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addMonths($plan->duration_months),
        ]);
        SchoolAdminInvitation::create([
            'school_id' => $school->id, 'school_application_id' => $application->id,
            'email' => $application->administrator_email, 'name' => $application->administrator_name,
            'phone' => $application->administrator_phone, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7),
        ]);
    }

    private function sendInvitation(string $email, string $school, string $token): void
    {
        $url = route('school-invitation.accept', ['token' => $token]);
        try {
            Mail::raw("Your Eduminio school workspace for {$school} is ready. Create your school administrator login using this one-time link (expires in 7 days): {$url}", function ($message) use ($email) {
                $message->to($email)->subject('Your Eduminio school admin invitation');
            });
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function features(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: [])));
    }
}
