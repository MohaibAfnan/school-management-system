<script setup lang="ts">
import { computed, defineComponent, h, ref } from 'vue';
import { Form, Head } from '@inertiajs/vue3';
import AppPageShell from '@/components/AppPageShell.vue';

type Plan = { id: number; name: string; description: string | null; price_pkr: number; duration_months: number; features: string[] | null };
const props = defineProps<{ plans: Plan[]; selectedPlanId: number | null; paymentDetails: { bank: Record<string, string>; easypaisa: Record<string, string> }; contact: { phone: string; email: string } }>();
const selectedId = ref(props.selectedPlanId ?? props.plans[0]?.id ?? null);
const selectedPlan = computed(() => props.plans.find((plan) => plan.id === selectedId.value));
const receiptInput = ref<HTMLInputElement | null>(null);
const selectedReceipt = ref<File | null>(null);
const receiptError = ref('');

const selectReceipt = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    receiptError.value = '';
    selectedReceipt.value = null;

    if (!file) return;

    const extension = file.name.split('.').pop()?.toLowerCase();
    if (!['jpg', 'jpeg', 'png', 'pdf'].includes(extension ?? '')) {
        receiptError.value = 'Choose a JPG, PNG, or PDF payment receipt.';
        input.value = '';
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        receiptError.value = 'The file is larger than 5 MB. Choose a smaller receipt.';
        input.value = '';
        return;
    }

    selectedReceipt.value = file;
};

const clearReceipt = () => {
    if (receiptInput.value) receiptInput.value.value = '';
    selectedReceipt.value = null;
    receiptError.value = '';
};

const formatFileSize = (bytes: number) => `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
const Field = defineComponent({
    props: {
        label: { type: String, required: true },
        name: { type: String, required: true },
        type: { type: String, default: 'text' },
        error: String,
        required: Boolean,
    },
    setup(fieldProps) {
        return () => h('label', { class: 'block text-sm font-medium' }, [
            fieldProps.label,
            h('input', {
                name: fieldProps.name,
                type: fieldProps.type,
                required: fieldProps.required,
                autocomplete: 'off',
                class: 'mt-1 w-full rounded-lg border border-[#d4e0e8] p-2.5',
            }),
            fieldProps.error ? h('span', { class: 'mt-1 block text-sm text-red-600' }, fieldProps.error) : null,
        ]);
    },
});
</script>

<template>
    <Head title="Apply for a school plan" />
    <AppPageShell>
        <div class="pb-8">
            <header class="mb-8 max-w-2xl">
                <p class="text-sm font-semibold uppercase tracking-wide text-[#168f82]">School onboarding</p>
                <h1 class="mt-2 text-3xl font-semibold">Apply for your school workspace</h1>
                <p class="mt-3 text-[#5f7486]">Choose a plan, transfer the exact amount, and send your school details with payment proof. We review transfers manually before activating access.</p>
            </header>
            <div v-if="!plans.length" class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-amber-950">
                <h2 class="font-semibold">Plans are being prepared</h2>
                <p class="mt-2 text-sm">Contact Eduminio to discuss a plan: <a :href="`https://wa.me/${contact.phone}`" class="underline">WhatsApp {{ contact.phone }}</a> or <a :href="`mailto:${contact.email}`" class="underline">{{ contact.email }}</a>.</p>
            </div>
            <Form v-else action="/school-application" method="post" enctype="multipart/form-data" v-slot="{ errors, processing }" class="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
                <section class="space-y-6 rounded-2xl border border-[#e2eaf0] bg-white p-6 shadow-sm">
                    <div>
                        <h2 class="text-lg font-semibold">School information</h2>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <Field label="School name" name="school_name" :error="errors.school_name" required />
                            <Field label="School email" name="school_email" type="email" :error="errors.school_email" required />
                            <Field label="School phone" name="school_phone" :error="errors.school_phone" required />
                            <Field label="City" name="city" :error="errors.city" required />
                            <Field label="Province" name="province" :error="errors.province" required />
                            <Field label="School address" name="school_address" :error="errors.school_address" required />
                        </div>
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold">Administrator account</h2>
                        <p class="mt-1 text-sm text-[#708496]">We send a private, expiring setup link after payment approval.</p>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <Field label="Administrator name" name="administrator_name" :error="errors.administrator_name" required />
                            <Field label="Administrator email" name="administrator_email" type="email" :error="errors.administrator_email" required />
                            <Field label="Administrator phone" name="administrator_phone" :error="errors.administrator_phone" required />
                        </div>
                    </div>
                    <div>
                        <h2 class="text-lg font-semibold">Choose a plan</h2>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <label v-for="plan in plans" :key="plan.id" class="cursor-pointer rounded-xl border p-4" :class="selectedId === plan.id ? 'border-[#168f82] bg-[#f1faf8]' : 'border-[#dce6ed]'">
                                <input v-model="selectedId" type="radio" name="plan_id" :value="plan.id" class="mr-2 accent-[#168f82]" />
                                <strong>{{ plan.name }}</strong>
                                <p class="mt-2 text-lg font-semibold">PKR {{ plan.price_pkr.toLocaleString() }} <span class="text-sm font-normal text-[#708496]">/ {{ plan.duration_months }} months</span></p>
                                <p class="mt-1 text-sm text-[#708496]">{{ plan.description }}</p>
                                <ul v-if="plan.features?.length" class="mt-2 list-inside list-disc text-sm text-[#536a7c]"><li v-for="feature in plan.features" :key="feature">{{ feature }}</li></ul>
                            </label>
                        </div>
                        <p v-if="errors.plan_id" class="mt-2 text-sm text-red-600">{{ errors.plan_id }}</p>
                    </div>
                </section>
                <aside class="h-fit space-y-5 rounded-2xl border border-[#e2eaf0] bg-white p-6 shadow-sm">
                    <div>
                        <h2 class="text-lg font-semibold">Payment</h2>
                        <p class="mt-1 text-sm text-[#708496]">Transfer {{ selectedPlan ? `PKR ${selectedPlan.price_pkr.toLocaleString()}` : 'the plan amount' }} to one of these accounts.</p>
                    </div>
                    <div class="rounded-xl bg-[#f5f8fb] p-4 text-sm leading-6">
                        <p class="font-semibold">Bank transfer · {{ paymentDetails.bank.bank }}</p>
                        <p>{{ paymentDetails.bank.account_holder }}</p><p>IBAN: {{ paymentDetails.bank.iban }}</p><p>Account: {{ paymentDetails.bank.account_number }}</p><p>{{ paymentDetails.bank.branch }} · Code {{ paymentDetails.bank.branch_code }}</p>
                    </div>
                    <div class="rounded-xl bg-[#f5f8fb] p-4 text-sm leading-6">
                        <p class="font-semibold">Easypaisa</p><p>{{ paymentDetails.easypaisa.account_holder }}</p><p>{{ paymentDetails.easypaisa.phone }}</p>
                    </div>
                    <label class="block text-sm font-medium">Payment method<select name="payment_method" required class="mt-1 w-full rounded-lg border border-[#d4e0e8] p-2.5"><option value="bank_transfer">Bank transfer</option><option value="easypaisa">Easypaisa</option></select></label>
                    <label class="block text-sm font-medium">Transfer reference (if available)<input name="transaction_reference" class="mt-1 w-full rounded-lg border border-[#d4e0e8] p-2.5" /></label>
                    <div>
                        <label for="receipt" class="block text-sm font-medium">Payment receipt <span class="text-red-600">*</span></label>
                        <input
                            id="receipt"
                            ref="receiptInput"
                            name="receipt"
                            type="file"
                            accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                            required
                            class="sr-only"
                            aria-describedby="receipt-help receipt-error"
                            @change="selectReceipt"
                        />
                        <div class="mt-2 flex flex-col gap-4 rounded-xl border border-dashed border-[#b8cbd7] bg-[#f8fbfc] p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex items-start gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[#e2f5f1] text-[#168f82]" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" class="size-5" stroke="currentColor" stroke-width="1.8"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 15.5v3A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5v-3" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="font-medium">Choose a clear image or PDF of your transfer receipt</p>
                                    <p id="receipt-help" class="mt-1 text-xs leading-5 text-[#708496]">JPG, PNG, or PDF · Maximum 5 MB. Make sure the amount and transaction details are readable.</p>
                                </div>
                            </div>
                            <label for="receipt" class="inline-flex min-h-10 shrink-0 cursor-pointer items-center justify-center rounded-lg bg-[#17324d] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#23496b] focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-[#168f82]">
                                Browse files
                            </label>
                        </div>
                        <div v-if="selectedReceipt" class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[#dce6ed] bg-white px-3 py-2.5 text-sm">
                            <span class="min-w-0 break-all font-medium text-[#29465e]">{{ selectedReceipt.name }} <span class="font-normal text-[#8092a0]">({{ formatFileSize(selectedReceipt.size) }})</span></span>
                            <button type="button" class="rounded px-2 py-1 font-medium text-[#536a7c] underline hover:text-[#17324d]" @click="clearReceipt">Remove</button>
                        </div>
                        <p v-if="receiptError || errors.receipt" id="receipt-error" role="alert" class="mt-2 text-sm text-red-600">{{ receiptError || errors.receipt }}</p>
                    </div>
                    <input type="hidden" name="amount_pkr" :value="selectedPlan?.price_pkr ?? ''" />
                    <button :disabled="processing || !selectedPlan" class="w-full rounded-xl bg-[#17324d] px-5 py-3 font-semibold text-white disabled:opacity-50">{{ processing ? 'Submitting…' : 'Submit for payment review' }}</button>
                    <p v-if="errors.amount_pkr" class="text-sm text-red-600">{{ errors.amount_pkr }}</p>
                    <p class="text-xs leading-5 text-[#8092a0]">Need help? <a :href="`https://wa.me/${contact.phone}`" class="underline">WhatsApp {{ contact.phone }}</a> · <a :href="`mailto:${contact.email}`" class="underline">Email us</a></p>
                </aside>
            </Form>
        </div>
    </AppPageShell>
</template>
