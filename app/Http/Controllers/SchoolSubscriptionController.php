<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolRenewalRequest;
use App\Models\SchoolSubscription;
use App\Services\SchoolEmailDeliveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SchoolSubscriptionController extends Controller
{
    public function show(Request $request)
    {
        $school = $request->user()->school()->firstOrFail();
        $canRenew = $request->user()->hasRole('school_admin');

        return Inertia::render('school-admin/Subscription', [
            'schoolName' => $school->name, 'canRenew' => $canRenew,
            'active' => $school->subscriptions()->where('status', 'active')->where('starts_at', '<=', now())->where('ends_at', '>', now())->exists(),
            'subscription' => $canRenew ? $school->subscriptions()->with('plan:id,name')->orderByDesc('ends_at')->first() : null,
            'plans' => $canRenew ? Plan::where('is_active', true)->orderBy('price_pkr')->get(['id', 'name', 'price_pkr', 'duration_months']) : [],
            'renewals' => $canRenew ? SchoolRenewalRequest::where('school_id', $school->id)->with('plan:id,name')->latest()->limit(20)->get() : [],
            'paymentDetails' => $canRenew ? config('school.payments') : null,
            'contact' => $canRenew ? config('school.contact') : null,
        ]);
    }

    public function store(Request $request, SchoolEmailDeliveryService $mail)
    {
        $school = $request->user()->school()->firstOrFail();
        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'payment_method' => ['required', Rule::in(['bank_transfer', 'easypaisa'])],
            'transaction_reference' => ['required', 'string', 'max:120'],
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $path = $request->file('receipt')->store('renewal-receipts', 'local');
        try {
            $renewal = DB::transaction(function () use ($school, $data, $path) {
                School::whereKey($school->id)->lockForUpdate()->firstOrFail();
                if (SchoolRenewalRequest::where('school_id', $school->id)->where('status', 'pending_review')->exists()) {
                    throw ValidationException::withMessages(['plan_id' => 'Your payment is already awaiting review. Please wait for a decision before submitting another.']);
                }
                $plan = Plan::whereKey($data['plan_id'])->where('is_active', true)->firstOrFail();

                return SchoolRenewalRequest::create([...collect($data)->except('receipt')->all(), 'school_id' => $school->id,
                    'amount_pkr' => $plan->price_pkr, 'duration_months' => $plan->duration_months, 'receipt_path' => $path]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        $mail->send($mail->record('renewal_review', config('school.owner_email'), 'Eduminio subscription renewal',
            "{$school->name} submitted renewal #{$renewal->id} for PKR {$renewal->amount_pkr}. Review: ".route('developer.dashboard'), ['school_id' => $school->id]));

        return back()->with('success', 'Payment proof saved. Your renewal is awaiting manual verification.');
    }

    public function review(Request $request, SchoolRenewalRequest $renewal)
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])],
            'review_notes' => ['nullable', 'required_if:decision,reject', 'string', 'max:2000']]);
        DB::transaction(function () use ($renewal, $data, $request) {
            $renewal = SchoolRenewalRequest::whereKey($renewal->id)->lockForUpdate()->firstOrFail();
            abort_unless($renewal->status === 'pending_review', 409, 'This renewal has already been reviewed.');
            School::whereKey($renewal->school_id)->lockForUpdate()->firstOrFail();
            $subscriptionId = null;
            if ($data['decision'] === 'approve') {
                $last = SchoolSubscription::where('school_id', $renewal->school_id)->where('status', 'active')->orderByDesc('ends_at')->first();
                $start = $last?->ends_at && $last->ends_at->isFuture() ? $last->ends_at : now();
                $subscriptionId = SchoolSubscription::create(['school_id' => $renewal->school_id, 'plan_id' => $renewal->plan_id,
                    'price_pkr' => $renewal->amount_pkr, 'status' => 'active', 'starts_at' => $start,
                    'ends_at' => $start->copy()->addMonthsNoOverflow($renewal->duration_months)])->id;
            }
            $renewal->update(['status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                'school_subscription_id' => $subscriptionId, 'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(), 'review_notes' => $data['review_notes'] ?? null]);
        });

        return back()->with('success', $data['decision'] === 'approve' ? 'Renewal approved. Subscription access has been extended.' : 'Renewal rejected. The school can read your note and submit corrected proof.');
    }

    public function receipt(Request $request, SchoolRenewalRequest $renewal)
    {
        abort_unless($request->user()->hasRole('platform_admin') ||
            ($request->user()->hasRole('school_admin') && (int) $request->user()->school_id === (int) $renewal->school_id), 404);
        abort_unless(Storage::disk('local')->exists($renewal->receipt_path), 404);

        return Storage::disk('local')->download($renewal->receipt_path);
    }
}
