<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, UserRoundCog, Upload, FileText, X } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';

const props = defineProps<{ schoolName: string; categories: string[] }>();
const form = useForm({ first_name: '', middle_name: '', last_name: '', email: '', phone: '', gender: '', date_of_birth: '', staff_type: 'teacher', designation: '', department: '', hire_date: new Date().toISOString().slice(0, 10), qualifications: '', address: '', emergency_contact_name: '', emergency_contact_phone: '', email_credentials: true, documents: [] as File[] });
const field = 'mt-1.5 w-full rounded-xl border border-[#d5e0e8] bg-white px-3.5 py-3 text-sm outline-none focus:border-[#168f82] focus:ring-4 focus:ring-[#168f82]/10';
const documentError = ref('');
const categoryChoice = ref('teacher');
function chooseCategory(value: string) {
    categoryChoice.value = value;
    form.staff_type = value === '__custom__' ? '' : value;
}
function submit() { form.post('/admin/staff'); }
function selectDocuments(event: Event) {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    documentError.value = files.length > 3 ? 'Choose up to three files.' : '';
    if (files.length <= 3) form.documents = files;
    input.value = '';
}
function removeDocument(index: number) { form.documents.splice(index, 1); documentError.value = ''; }
function formatSize(size: number) { return size < 1024 * 1024 ? `${Math.ceil(size / 1024)} KB` : `${(size / (1024 * 1024)).toFixed(1)} MB`; }
</script>

<template>
    <Head title="Add staff member · Eduminio" />
    <SchoolAdminLayout title="Add staff member" :school-name="schoolName">
        <div class="mx-auto max-w-4xl">
            <Link href="/admin/staff" class="mb-5 inline-flex items-center gap-2 text-sm font-semibold text-[#5c7182]"><ArrowLeft class="size-4" />Staff directory</Link>
            <header class="mb-6"><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">People</p><h2 class="mt-1 text-3xl font-semibold">Add staff or teacher</h2><p class="mt-2 text-sm text-[#708496]">Add their work and contact details, then create their school portal account.</p></header>
            <form class="space-y-5" @submit.prevent="submit">
                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5 flex items-center gap-3"><span class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><UserRoundCog class="size-5" /></span><div><h3 class="font-semibold">Personal information</h3><p class="text-xs text-[#8293a0]">Employee number and portal login are generated automatically.</p></div></div>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-sm font-medium">First name<input v-model="form.first_name" required :class="field"><small v-if="form.errors.first_name" class="text-red-700">{{ form.errors.first_name }}</small></label>
                        <label class="text-sm font-medium">Middle name <span class="text-xs text-[#8293a0]">Optional</span><input v-model="form.middle_name" :class="field"></label>
                        <label class="text-sm font-medium">Last name<input v-model="form.last_name" required :class="field"><small v-if="form.errors.last_name" class="text-red-700">{{ form.errors.last_name }}</small></label>
                        <label class="text-sm font-medium">Gender<select v-model="form.gender" :class="field"><option value="">Not specified</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other</option></select></label>
                        <label class="text-sm font-medium">Date of birth<input v-model="form.date_of_birth" type="date" :class="field"></label>
                        <label class="text-sm font-medium">Phone<input v-model="form.phone" type="tel" :class="field"></label>
                        <label class="text-sm font-medium sm:col-span-2">Email address <span class="text-xs text-[#8293a0]">Optional</span><input v-model="form.email" type="email" :class="field" placeholder="teacher@example.com"><small v-if="form.errors.email" class="text-red-700">{{ form.errors.email }}</small></label>
                    </div>
                </section>

                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <h3 class="font-semibold">Employment details</h3>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-sm font-medium">Staff category<select :value="categoryChoice" required :class="field" @change="chooseCategory(($event.target as HTMLSelectElement).value)"><option value="teacher">Teacher</option><option value="office">Office staff</option><option value="support">Support staff</option><option v-for="category in props.categories.filter((item) => !['teacher', 'office', 'support'].includes(item))" :key="category" :value="category" class="capitalize">{{ category }}</option><option value="__custom__">Add custom category…</option></select><input v-if="categoryChoice === '__custom__'" v-model="form.staff_type" required maxlength="80" :class="`${field} mt-2`" placeholder="Enter a staff category, such as Librarian"><small class="mt-1 block text-xs font-normal text-[#8293a0]">Keep the standard categories, reuse a school category, or add a new one.</small><small v-if="form.errors.staff_type" class="text-red-700">{{ form.errors.staff_type }}</small></label>
                        <label class="text-sm font-medium">Designation<input v-model="form.designation" required :class="field" placeholder="Mathematics teacher"><small v-if="form.errors.designation" class="text-red-700">{{ form.errors.designation }}</small></label>
                        <label class="text-sm font-medium">Department <span class="text-xs text-[#8293a0]">Optional</span><input v-model="form.department" :class="field" placeholder="Science or Administration"><small class="mt-1 block text-xs font-normal text-[#8293a0]">Subject assignments can be added later.</small></label>
                        <label class="text-sm font-medium">Hire date<input v-model="form.hire_date" type="date" required :class="field"></label>
                        <label class="text-sm font-medium sm:col-span-2">Qualifications<textarea v-model="form.qualifications" rows="2" :class="field" placeholder="Degrees, certifications, or relevant experience"></textarea></label>
                    </div>
                </section>

                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <div><h3 class="font-semibold">Staff documents <span class="text-sm font-normal text-[#8293a0]">Optional · up to 3</span></h3><p class="mt-1 text-sm text-[#708496]">Upload a CV, certificate, identification document, or another staff file. Each file can be up to 5 MB.</p></div>
                    <label class="mt-4 inline-flex cursor-pointer items-center gap-2 rounded-xl border border-[#cbd9e2] bg-white px-4 py-3 text-sm font-semibold text-[#365168] hover:bg-[#f7fafb]"><Upload class="size-4" />Choose documents<input type="file" class="sr-only" multiple accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/jpeg,image/png" @change="selectDocuments"></label>
                    <p class="mt-2 text-xs text-[#8293a0]">PDF, Word, JPG, or PNG. Only school administrators can access these files.</p>
                    <p v-if="documentError || form.errors.documents || form.errors['documents.0'] || form.errors['documents.1'] || form.errors['documents.2']" role="alert" class="mt-2 text-sm text-red-700">{{ documentError || form.errors.documents || form.errors['documents.0'] || form.errors['documents.1'] || form.errors['documents.2'] }}</p>
                    <ul v-if="form.documents.length" class="mt-4 divide-y divide-[#e8eef2] rounded-xl border border-[#e2eaf0]">
                        <li v-for="(file, index) in form.documents" :key="`${file.name}-${index}`" class="flex items-center gap-3 p-3"><FileText class="size-5 shrink-0 text-[#168f82]" /><span class="min-w-0 flex-1 truncate text-sm font-medium">{{ file.name }}<small class="ml-2 text-xs font-normal text-[#8293a0]">{{ formatSize(file.size) }}</small></span><button type="button" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" :aria-label="`Remove ${file.name}`" @click="removeDocument(index)"><X class="size-4" /></button></li>
                    </ul>
                </section>

                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7"><h3 class="font-semibold">Address and emergency contact</h3><div class="mt-4 grid gap-4 sm:grid-cols-2"><label class="text-sm font-medium sm:col-span-2">Address<textarea v-model="form.address" rows="2" :class="field"></textarea></label><label class="text-sm font-medium">Emergency contact name<input v-model="form.emergency_contact_name" :class="field"></label><label class="text-sm font-medium">Emergency phone<input v-model="form.emergency_contact_phone" type="tel" :class="field"></label></div></section>
                <section class="rounded-2xl border border-[#cfe8e2] bg-[#f7fbfa] p-5 sm:p-7"><h3 class="font-semibold">Staff portal access</h3><p class="mt-1 text-sm text-[#708496]">They sign in with the employee number and a randomly generated password.</p><label class="mt-4 flex items-start gap-3 rounded-xl border border-[#e2eaf0] bg-white p-4"><input v-model="form.email_credentials" type="checkbox" class="mt-1 size-4 accent-[#168f82]"><span class="text-sm font-medium">Send a secure password setup link by email<span class="mt-1 block text-xs font-normal text-[#708496]">If no email is added, we’ll show a temporary password once for you to share privately.</span></span></label></section>
                <div class="sticky bottom-3 flex flex-col-reverse gap-3 rounded-2xl border border-[#e2eaf0] bg-white/95 p-3 shadow-lg backdrop-blur sm:flex-row sm:justify-end"><Link href="/admin/staff" class="rounded-xl px-4 py-3 text-center text-sm font-semibold text-[#5c7182]">Cancel</Link><button :disabled="form.processing" class="rounded-xl bg-[#168f82] px-5 py-3 text-sm font-semibold text-white disabled:opacity-60">{{ form.processing ? 'Saving…' : 'Save staff profile' }}</button></div>
                <p v-if="form.hasErrors" role="alert" class="rounded-xl bg-red-50 p-4 text-sm text-red-800">Please correct the highlighted fields.</p>
            </form>
        </div>
    </SchoolAdminLayout>
</template>
