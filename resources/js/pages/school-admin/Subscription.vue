<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CreditCard, ShieldCheck, Upload, Clock3 } from '@lucide/vue';
import AppPageShell from '@/components/AppPageShell.vue';
import TimetableSelect from '@/components/TimetableSelect.vue';

type Plan = { id: number; name: string; price_pkr: number; duration_months: number };
type Renewal = { id: number; plan: { name: string }; amount_pkr: number; status: string; review_notes: string | null; created_at: string };
const props = defineProps<{
    schoolName: string; canRenew: boolean; active: boolean;
    subscription: { ends_at: string; plan: { name: string } } | null;
    plans: Plan[]; renewals: Renewal[];
    paymentDetails: { bank: { bank: string; account_holder: string; iban: string; account_number: string }; easypaisa: { account_holder: string; phone: string } } | null;
    contact: { email: string; phone: string } | null;
}>();
const form = useForm({ plan_id: String(props.plans[0]?.id ?? ''), payment_method: 'bank_transfer', transaction_reference: '', receipt: null as File | null });
const pending = computed(() => props.renewals.find(item => item.status === 'pending_review'));
const plan = computed(() => props.plans.find(item => String(item.id) === form.plan_id));
const money = (amount: number) => `PKR ${amount.toLocaleString()}`;
const date = (value: string) => new Date(value).toLocaleDateString('en-PK', { day: 'numeric', month: 'short', year: 'numeric' });
const field = 'mt-2 h-11 w-full rounded-xl border border-[#dce6ed] bg-white px-3 text-sm outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/15';
function chooseReceipt(event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    form.clearErrors('receipt');
    form.receipt = null;
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'application/pdf'].includes(file.type) || file.size > 5 * 1024 * 1024) {
        form.setError('receipt', 'Choose a JPG, PNG or PDF up to 5 MB.'); input.value = ''; return;
    }
    form.receipt = file;
}
function submit() { form.post('/subscription/renew', { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset('receipt', 'transaction_reference') }); }
</script>

<template>
    <AppPageShell wide :show-sign-in="false">
        <Head title="School subscription" />
        <template #actions><Link href="/logout" method="post" as="button" class="rounded-xl border px-4 py-2 text-sm font-semibold">Sign out</Link></template>
        <section class="rounded-3xl bg-[#17324d] p-6 text-white sm:p-9">
            <p class="text-sm font-semibold text-[#a8dcd4]">{{ schoolName }}</p>
            <h1 class="mt-2 text-3xl font-semibold">{{ active ? 'Your school subscription' : 'Renew your school workspace' }}</h1>
            <p class="mt-3 max-w-2xl leading-7 text-white/75">{{ active ? 'Manage your plan and renew before access expires.' : 'Your school records are saved. An approved subscription is required to continue using the workspace.' }}</p>
            <div class="mt-5 flex flex-wrap items-center gap-3 text-sm"><span class="rounded-full bg-white/10 px-3 py-1.5">{{ active ? 'Access active' : 'Renewal required' }}</span><span v-if="subscription">{{ subscription.plan.name }} · Ends {{ date(subscription.ends_at) }}</span><Link v-if="active" :href="canRenew ? '/admin/dashboard' : '/dashboard'" class="ml-auto rounded-xl bg-white px-4 py-2 font-semibold text-[#17324d]">Open workspace →</Link></div>
        </section>
        <div v-if="($page.props.flash as any)?.success" role="status" class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">{{ ($page.props.flash as any).success }}</div>
        <div v-if="!canRenew" class="mt-6 rounded-2xl border bg-white p-6"><ShieldCheck class="mb-3 size-6 text-[#168f82]"/><h2 class="font-semibold">Please contact your school administrator</h2><p class="mt-2 text-sm text-[#708496]">Your administrator manages the school’s subscription. You do not need to buy a personal plan.</p></div>
        <template v-else>
            <div v-if="pending" role="status" class="mt-6 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-950"><Clock3 class="mt-0.5 size-5 shrink-0"/><div><h2 class="font-semibold">Payment awaiting verification</h2><p class="mt-1 text-sm">Your {{ pending.plan.name }} renewal for {{ money(pending.amount_pkr) }} is saved. Access updates after approval. Please do not submit or pay again.</p></div></div>
            <div v-else class="mt-6 grid gap-6 lg:grid-cols-[1.2fr_1fr]">
                <form class="rounded-2xl border border-[#e2eaf0] bg-white p-6" @submit.prevent="submit">
                    <h2 class="flex items-center gap-2 text-xl font-semibold"><CreditCard class="size-5 text-[#168f82]"/>Renew your plan</h2>
                    <p class="mb-5 mt-2 text-sm leading-6 text-[#708496]">Choose a plan, transfer its full amount, then upload your receipt. Any remaining active time is preserved.</p>
                    <template v-if="plans.length">
                        <label class="mb-2 block text-sm font-semibold">Subscription plan</label><TimetableSelect v-model="form.plan_id" label="Subscription plan" :options="plans.map(p => ({ value: String(p.id), label: `${p.name} · ${money(p.price_pkr)} / ${p.duration_months} months` }))"/>
                        <div v-if="plan" class="my-4 rounded-xl bg-[#e8f5f2] p-4 text-[#116b62]"><span class="text-sm">Amount to transfer</span><p class="mt-1 text-2xl font-semibold">{{ money(plan.price_pkr) }}</p></div>
                        <label class="mb-2 mt-4 block text-sm font-semibold">Payment method</label><TimetableSelect v-model="form.payment_method" label="Payment method" :options="[{value: 'bank_transfer', label: 'Bank transfer'}, {value: 'easypaisa', label: 'Easypaisa'}]"/>
                        <label class="mt-4 block text-sm font-semibold">Transaction reference<input v-model="form.transaction_reference" required maxlength="120" :class="field" placeholder="Reference from your receipt" /></label>
                        <div class="mt-5 rounded-xl border border-dashed border-[#a7c4cb] bg-[#f8fbfc] p-4"><label for="renewal-receipt" class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-[#17324d] px-4 py-2.5 text-sm font-semibold text-white"><Upload class="size-4"/>Choose receipt</label><input id="renewal-receipt" type="file" accept="image/jpeg,image/png,application/pdf" class="sr-only" @change="chooseReceipt"/><p class="mt-2 break-all text-xs text-[#708496]">{{ form.receipt?.name || 'JPG, PNG or PDF · Up to 5 MB' }}</p></div>
                        <div v-if="Object.keys(form.errors).length" role="alert" class="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-800"><p v-for="(error, key) in form.errors" :key="key">{{ error }}</p></div>
                        <button :disabled="form.processing || !form.receipt" class="mt-5 w-full rounded-xl bg-[#168f82] px-5 py-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">{{ form.processing ? 'Uploading…' : 'Submit payment for review' }}</button>
                    </template>
                    <p v-else class="rounded-xl bg-amber-50 p-4 text-sm">No plans are available. Contact support below to arrange your renewal.</p>
                </form>
                <aside v-if="paymentDetails" class="space-y-4">
                    <div class="rounded-2xl border border-[#e2eaf0] bg-white p-6"><h2 class="font-semibold">Bank transfer</h2><dl class="mt-4 space-y-3 text-sm"><div><dt class="text-[#708496]">Bank / account holder</dt><dd class="mt-1 font-medium">{{ paymentDetails.bank.bank }} · {{ paymentDetails.bank.account_holder }}</dd></div><div><dt class="text-[#708496]">IBAN</dt><dd class="mt-1 break-all font-mono">{{ paymentDetails.bank.iban }}</dd></div><div><dt class="text-[#708496]">Account number</dt><dd class="mt-1 font-mono">{{ paymentDetails.bank.account_number }}</dd></div></dl></div>
                    <div class="rounded-2xl border border-[#e2eaf0] bg-white p-6"><h2 class="font-semibold">Easypaisa</h2><p class="mt-3 text-sm">{{ paymentDetails.easypaisa.account_holder }}</p><p class="mt-1 font-mono">{{ paymentDetails.easypaisa.phone }}</p></div>
                </aside>
            </div>
            <section v-if="renewals.length" class="mt-6 rounded-2xl border border-[#e2eaf0] bg-white p-6"><h2 class="text-lg font-semibold">Recent renewal requests</h2><div v-for="item in renewals" :key="item.id" class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t pt-4 text-sm"><div><p class="font-semibold">{{ item.plan.name }} · {{ money(item.amount_pkr) }}</p><p class="mt-1 text-[#708496]">{{ date(item.created_at) }} · {{ item.status.replaceAll('_', ' ') }}</p><p v-if="item.review_notes" class="mt-2 text-[#536b7d]">{{ item.review_notes }}</p></div><a :href="`/subscription/receipts/${item.id}`" class="font-semibold text-[#168f82] underline">View receipt</a></div></section>
            <p v-if="contact" class="mt-6 flex flex-wrap gap-4 text-sm text-[#536b7d]">Need help?<a :href="`mailto:${contact.email}`" class="underline">Email support</a><a :href="`https://wa.me/${contact.phone}`" target="_blank" rel="noopener noreferrer" class="underline">WhatsApp support</a></p>
        </template>
    </AppPageShell>
</template>
