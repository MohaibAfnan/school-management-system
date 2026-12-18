<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { Building2, ImagePlus, Save, ShieldCheck } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';

type SchoolProfile = { name: string; email: string; phone: string; address: string; city: string; province: string; country: string; education_zone: string | null };
const props = defineProps<{ school: SchoolProfile; schoolName: string; logoUrl: string | null }>();
const page = usePage();
const notice = computed(() => (page.props.flash as { success?: string } | undefined)?.success);
const form = useForm({ ...props.school, education_zone: props.school.education_zone ?? '', logo: null as File | null, remove_logo: false });
const preview = ref<string | null>(null);
const logo = computed(() => form.remove_logo ? null : preview.value ?? props.logoUrl);
const field = 'mt-1.5 h-11 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10';
function chooseLogo(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    if (preview.value) URL.revokeObjectURL(preview.value);
    form.logo = file;
    preview.value = file ? URL.createObjectURL(file) : null;
    form.remove_logo = false;
}
function removeLogo() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = null;
    form.logo = null;
    form.remove_logo = true;
}
function save() {
    form.post('/admin/school-settings', { forceFormData: true, preserveScroll: true, onSuccess: () => {
        if (preview.value) URL.revokeObjectURL(preview.value);
        preview.value = null;
        form.logo = null;
        form.remove_logo = false;
    } });
}
onBeforeUnmount(() => { if (preview.value) URL.revokeObjectURL(preview.value); });
</script>

<template>
    <Head title="School settings" />
    <SchoolAdminLayout title="School settings" :school-name="schoolName">
        <div class="mx-auto max-w-5xl space-y-5 pb-8 text-[#17324d]">
            <header><p class="text-xs font-bold uppercase tracking-[0.16em] text-[#168f82]">School identity</p><h1 class="mt-2 text-3xl font-semibold tracking-tight">School settings</h1><p class="mt-2 text-sm leading-6 text-[#708496]">Keep your school details accurate. Your name and logo appear on report cards and exports.</p></header>
            <p v-if="notice" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">{{ notice }}</p>
            <form class="space-y-5" @submit.prevent="save">
                <section class="rounded-2xl border border-[#dfe8ed] bg-white p-5 shadow-sm sm:p-6"><div class="flex items-center gap-3"><span class="rounded-xl bg-[#e8f5f2] p-3 text-[#168f82]"><Building2 class="size-5" /></span><div><h2 class="font-semibold">Name and logo</h2><p class="text-xs text-[#708496]">Use the identity students and families recognize.</p></div></div>
                    <div class="mt-5 grid gap-5 sm:grid-cols-[160px_1fr]"><div><div class="flex size-36 items-center justify-center overflow-hidden rounded-2xl border border-[#d5e0e8] bg-[#f3f8f7]"><img v-if="logo" :src="logo" alt="School logo preview" class="max-h-full max-w-full object-contain p-2" /><Building2 v-else class="size-12 text-[#9ab8b0]" /></div><label class="mt-3 inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-[#11796f]"><ImagePlus class="size-4" />Choose logo<input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="chooseLogo" /></label><button v-if="logo" type="button" class="mt-2 block text-xs font-semibold text-rose-700" @click="removeLogo">Remove logo</button><p class="mt-2 text-[11px] text-[#708496]">PNG, JPG or WebP · up to 2 MB</p><p v-if="form.errors.logo" role="alert" class="mt-2 text-xs text-rose-700">{{ form.errors.logo }}</p></div><div class="grid content-start gap-4"><label class="text-sm font-medium">School name<input v-model="form.name" required maxlength="160" :class="field" /></label><p v-if="form.errors.name" role="alert" class="text-xs text-rose-700">{{ form.errors.name }}</p><div class="flex items-start gap-2 rounded-xl bg-[#f4f8fa] p-3 text-xs leading-5 text-[#61798b]"><ShieldCheck class="mt-0.5 size-4 shrink-0 text-[#168f82]" />The logo is stored privately and displayed only to signed-in members of your school.</div></div></div>
                </section>
                <section class="rounded-2xl border border-[#dfe8ed] bg-white p-5 shadow-sm sm:p-6"><h2 class="font-semibold">Contact details</h2><div class="mt-4 grid gap-4 sm:grid-cols-2"><label class="text-sm font-medium">School email<input v-model="form.email" type="email" required :class="field" /><span v-if="form.errors.email" class="mt-1 block text-xs text-rose-700">{{ form.errors.email }}</span></label><label class="text-sm font-medium">Phone<input v-model="form.phone" required :class="field" /><span v-if="form.errors.phone" class="mt-1 block text-xs text-rose-700">{{ form.errors.phone }}</span></label></div></section>
                <section class="rounded-2xl border border-[#dfe8ed] bg-white p-5 shadow-sm sm:p-6"><h2 class="font-semibold">Location</h2><div class="mt-4 grid gap-4 sm:grid-cols-2"><label class="text-sm font-medium sm:col-span-2">Address<input v-model="form.address" required maxlength="500" :class="field" /><span v-if="form.errors.address" class="mt-1 block text-xs text-rose-700">{{ form.errors.address }}</span></label><label class="text-sm font-medium">City<input v-model="form.city" required :class="field" /><span v-if="form.errors.city" class="mt-1 block text-xs text-rose-700">{{ form.errors.city }}</span></label><label class="text-sm font-medium">Province<input v-model="form.province" required :class="field" /><span v-if="form.errors.province" class="mt-1 block text-xs text-rose-700">{{ form.errors.province }}</span></label><label class="text-sm font-medium">Country<input v-model="form.country" required :class="field" /><span v-if="form.errors.country" class="mt-1 block text-xs text-rose-700">{{ form.errors.country }}</span></label><label class="text-sm font-medium">Education zone <span class="text-[#8293a0]">(optional)</span><input v-model="form.education_zone" :class="field" /><span v-if="form.errors.education_zone" class="mt-1 block text-xs text-rose-700">{{ form.errors.education_zone }}</span></label></div></section>
                <div class="flex items-center justify-end"><button :disabled="form.processing" class="inline-flex items-center gap-2 rounded-xl bg-[#168f82] px-5 py-3 text-sm font-semibold text-white disabled:opacity-50"><Save class="size-4" />{{ form.processing ? 'Saving…' : 'Save school settings' }}</button></div>
            </form>
        </div>
    </SchoolAdminLayout>
</template>
