<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\SchoolApplication;
use App\Models\SchoolPayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SchoolApplicationController extends Controller
{
    public function create(Request $request): Response
    {
        $plans = Plan::query()->where('is_active', true)->orderBy('price_pkr')->get(['id', 'name', 'description', 'price_pkr', 'duration_months', 'features']);
        $selectedPlanId = $plans->firstWhere('id', $request->integer('plan'))?->id ?? $plans->first()?->id;

        return Inertia::render('school-application/Create', [
            'plans' => $plans,
            'selectedPlanId' => $selectedPlanId,
            'paymentDetails' => config('school.payments'),
            'contact' => config('school.contact'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_name' => ['required', 'string', 'max:160'],
            'school_email' => ['required', 'email', 'max:255'],
            'school_phone' => ['required', 'string', 'max:40'],
            'school_address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'administrator_name' => ['required', 'string', 'max:160'],
            'administrator_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email'), Rule::unique('school_applications', 'administrator_email')],
            'administrator_phone' => ['required', 'string', 'max:40'],
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'payment_method' => ['required', Rule::in(['bank_transfer', 'easypaisa'])],
            'amount_pkr' => ['required', 'integer', 'min:1'],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:5120'],
        ]);

        $plan = Plan::query()->whereKey($data['plan_id'])->where('is_active', true)->firstOrFail();
        if ((int) $data['amount_pkr'] !== (int) $plan->price_pkr) {
            return back()->withErrors(['amount_pkr' => 'The amount must match the selected plan price.'])->withInput();
        }

        $application = SchoolApplication::create([
            ...collect($data)->except(['amount_pkr', 'transaction_reference', 'receipt'])->all(),
            'country' => 'Pakistan',
            'reference' => (string) Str::uuid(),
            'status' => 'payment_submitted',
        ]);

        $path = $request->file('receipt')->store('payment-receipts', 'local');
        SchoolPayment::create([
            'school_application_id' => $application->id,
            'amount_pkr' => $data['amount_pkr'],
            'transaction_reference' => $data['transaction_reference'] ?? null,
            'receipt_path' => $path,
            'status' => 'pending_review',
        ]);

        try {
            $dashboardUrl = route('developer.dashboard');
            Mail::raw("A school submitted a subscription payment for manual review.\nApplication: {$application->reference}\nSchool: {$application->school_name}\nPlan: {$plan->name}\nAmount: PKR {$plan->price_pkr}\nReview: {$dashboardUrl}", function ($message) use ($application) {
                $message->to(config('school.owner_email'))
                    ->subject("Eduminio payment review: {$application->school_name}");
            });
        } catch (\Throwable $exception) {
            report($exception);
        }

        return redirect()->route('school-application.received', $application->reference);
    }

    public function received(string $reference): Response
    {
        $application = SchoolApplication::query()->where('reference', $reference)->firstOrFail();

        return Inertia::render('school-application/Received', ['reference' => $application->reference]);
    }
}
