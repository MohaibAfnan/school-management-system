<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, UserRound, UsersRound, MapPin, HeartPulse, GraduationCap, ShieldCheck, Mail } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';

type Section = { id: number; name: string };
type SchoolClass = { id: number; name: string; code: string; sections: Section[] };
type StudentFormData = { id: number; first_name: string; middle_name: string | null; last_name: string; date_of_birth: string | null; gender: string; student_email: string | null; admission_date: string | null; admission_type: string | null; school_class_id: number | null; school_class_section_id: number | null; academic_year_id: number | null; guardian_name: string | null; guardian_relationship: string | null; guardian_phone: string | null; guardian_email: string | null; secondary_contact: string | null; guardian_occupation: string | null; emergency_contact_name: string | null; emergency_contact_phone: string | null; emergency_contact_relationship: string | null; address: string | null; city: string | null; district: string | null; nationality: string | null; identification_number: string | null; previous_school: string | null; blood_group: string | null; allergies: string | null; medical_notes: string | null; admission_number: string };
const props = defineProps<{ schoolName: string; classes: SchoolClass[]; academicYears: { id: number; name: string; is_current: boolean }[]; student?: StudentFormData }>();
const asDate = (value?: string | null) => value?.slice(0, 10) ?? '';
const form = useForm({
    first_name: props.student?.first_name ?? '', middle_name: props.student?.middle_name ?? '', last_name: props.student?.last_name ?? '', date_of_birth: asDate(props.student?.date_of_birth), gender: props.student?.gender ?? '', student_email: props.student?.student_email ?? '',
    admission_date: asDate(props.student?.admission_date) || new Date().toISOString().slice(0, 10), admission_type: props.student?.admission_type ?? 'new', school_class_id: String(props.student?.school_class_id ?? ''),
    school_class_section_id: String(props.student?.school_class_section_id ?? ''), academic_year_id: String(props.student?.academic_year_id ?? ''), guardian_name: props.student?.guardian_name ?? '', guardian_relationship: props.student?.guardian_relationship ?? '',
    guardian_phone: props.student?.guardian_phone ?? '', guardian_email: props.student?.guardian_email ?? '', guardian_cnic: '', existing_guardian_id: '', secondary_contact: props.student?.secondary_contact ?? '', guardian_occupation: props.student?.guardian_occupation ?? '',
    emergency_contact_name: props.student?.emergency_contact_name ?? '', emergency_contact_phone: props.student?.emergency_contact_phone ?? '', emergency_contact_relationship: props.student?.emergency_contact_relationship ?? '', emergency_contact_same_as_guardian: !props.student,
    address: props.student?.address ?? '', city: props.student?.city ?? '', district: props.student?.district ?? '', nationality: props.student?.nationality ?? 'Pakistani', identification_number: props.student?.identification_number ?? '', previous_school: props.student?.previous_school ?? '',
    blood_group: props.student?.blood_group ?? '', allergies: props.student?.allergies ?? '', medical_notes: props.student?.medical_notes ?? '', email_credentials: false,
});
const chosenClass = computed(() => props.classes.find((item) => String(item.id) === form.school_class_id));
const chosenSection = computed(() => chosenClass.value?.sections.find((section) => String(section.id) === form.school_class_section_id));
type GuardianLookupState = { status: 'idle' | 'searching' | 'found' | 'accepted' | 'not-found' | 'error'; message: string; matchType?: 'cnic' | 'legacy_contact'; legacyDuplicateCount?: number; guardian?: { id: number; name: string; phone: string | null; secondary_phone: string | null; email: string | null; occupation: string | null; address: string | null; city: string | null; district: string | null }; students: { id: number; name: string; roll_number: string | null; class: string | null; section: string | null; academic_year: string | null }[] };
const guardianLookup = ref<GuardianLookupState>({ status: 'idle', message: '', students: [] });
type GuardianContactDraft = { name: string; phone: string; email: string; secondaryPhone: string; occupation: string; address: string; city: string; district: string; emergencyName: string; emergencyPhone: string; emergencyRelationship: string; emergencySameAsGuardian: boolean };
let guardianDraftBeforeMatch: GuardianContactDraft | null = null;
const guardianNeedsConfirmation = computed(() => guardianLookup.value.status === 'found');
let guardianLookupTimer: ReturnType<typeof setTimeout> | undefined;
let guardianLookupSequence = 0;
function normalizeGuardianCnic(event: Event) { form.guardian_cnic = (event.target as HTMLInputElement).value.replace(/\D/g, '').slice(0, 13); }
function restoreGuardianDraft() {
    if (!guardianDraftBeforeMatch) return;
    form.guardian_name = guardianDraftBeforeMatch.name;
    form.guardian_phone = guardianDraftBeforeMatch.phone;
    form.guardian_email = guardianDraftBeforeMatch.email;
    form.secondary_contact = guardianDraftBeforeMatch.secondaryPhone;
    form.guardian_occupation = guardianDraftBeforeMatch.occupation;
    form.address = guardianDraftBeforeMatch.address;
    form.city = guardianDraftBeforeMatch.city;
    form.district = guardianDraftBeforeMatch.district;
    form.emergency_contact_name = guardianDraftBeforeMatch.emergencyName;
    form.emergency_contact_phone = guardianDraftBeforeMatch.emergencyPhone;
    form.emergency_contact_relationship = guardianDraftBeforeMatch.emergencyRelationship;
    form.emergency_contact_same_as_guardian = guardianDraftBeforeMatch.emergencySameAsGuardian;
    guardianDraftBeforeMatch = null;
}
function useSavedGuardianDetails() {
    const guardian = guardianLookup.value.guardian;
    if (!guardian) return;
    guardianDraftBeforeMatch = {
        name: form.guardian_name, phone: form.guardian_phone, email: form.guardian_email,
        secondaryPhone: form.secondary_contact, occupation: form.guardian_occupation,
        address: form.address, city: form.city, district: form.district,
        emergencyName: form.emergency_contact_name, emergencyPhone: form.emergency_contact_phone,
        emergencyRelationship: form.emergency_contact_relationship, emergencySameAsGuardian: form.emergency_contact_same_as_guardian,
    };
    form.existing_guardian_id = String(guardian.id);
    form.guardian_name = guardian.name;
    form.guardian_phone = guardian.phone ?? '';
    form.guardian_email = guardian.email ?? '';
    form.secondary_contact = guardian.secondary_phone ?? '';
    form.guardian_occupation = guardian.occupation ?? '';
    form.address = guardian.address ?? form.address;
    form.city = guardian.city ?? form.city;
    form.district = guardian.district ?? form.district;
    syncEmergencyFromGuardian();
    const olderRecords = guardianLookup.value.legacyDuplicateCount ?? 0;
    const consolidationNote = olderRecords ? ` Saving will consolidate ${olderRecords} matching older record(s).` : '';
    guardianLookup.value = { ...guardianLookup.value, status: 'accepted', message: `Saved guardian details filled. This record will be reused.${consolidationNote}` };
}
async function findGuardian() {
    const cnic = form.guardian_cnic;
    const sequence = ++guardianLookupSequence;
    if (cnic.length !== 13) {
        guardianLookup.value = { status: 'error', message: 'Enter all 13 CNIC digits to search this school’s records.', students: [] };
        return;
    }
    guardianLookup.value = { status: 'searching', message: 'Checking this school’s guardian records…', students: [] };
    try {
        const xsrfCookie = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='));
        const xsrfToken = xsrfCookie ? decodeURIComponent(xsrfCookie.slice('XSRF-TOKEN='.length)) : '';
        const response = await fetch('/admin/students/guardian-lookup', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': xsrfToken },
            body: JSON.stringify({ guardian_cnic: cnic, guardian_name: form.guardian_name, guardian_phone: form.guardian_phone }),
        });
        const result = await response.json();
        if (sequence !== guardianLookupSequence) return;
        if (!response.ok) throw new Error(result.message ?? 'The guardian lookup could not be completed.');
        if (!result.found) {
            form.existing_guardian_id = '';
            guardianDraftBeforeMatch = null;
            guardianLookup.value = { status: 'not-found', message: result.message, students: [] };
            return;
        }
        guardianDraftBeforeMatch = null;
        guardianLookup.value = { status: 'found', message: result.message, matchType: result.match_type, legacyDuplicateCount: result.legacy_duplicate_count, guardian: result.guardian, students: result.students };
    } catch (error) {
        if (sequence !== guardianLookupSequence) return;
        guardianLookup.value = { status: 'error', message: error instanceof Error ? error.message : 'The lookup failed. Please retry.', students: [] };
    }
}
watch(() => form.guardian_cnic, (cnic) => {
    if (guardianLookupTimer) clearTimeout(guardianLookupTimer);
    guardianLookupSequence++;
    if (guardianLookup.value.status === 'accepted') restoreGuardianDraft();
    form.existing_guardian_id = '';
    guardianLookup.value = { status: 'idle', message: '', students: [] };
    if (cnic.length === 13) guardianLookupTimer = setTimeout(() => void findGuardian(), 350);
});
watch(() => [form.guardian_name, form.guardian_phone], () => {
    if (form.guardian_cnic.length !== 13 || form.existing_guardian_id || guardianLookup.value.status === 'accepted') return;
    if (guardianLookup.value.status === 'found') guardianLookup.value = { status: 'idle', message: '', students: [] };
    if (guardianLookupTimer) clearTimeout(guardianLookupTimer);
    guardianLookupSequence++;
    guardianLookupTimer = setTimeout(() => void findGuardian(), 350);
});
function syncEmergencyFromGuardian() {
    if (!form.emergency_contact_same_as_guardian) return;
    form.emergency_contact_name = form.guardian_name;
    form.emergency_contact_phone = form.guardian_phone;
    form.emergency_contact_relationship = form.guardian_relationship;
}
watch(() => [form.guardian_name, form.guardian_phone, form.guardian_relationship, form.emergency_contact_same_as_guardian], syncEmergencyFromGuardian, { immediate: true });
function updateEmergencyContactMode() { if (form.emergency_contact_same_as_guardian) syncEmergencyFromGuardian(); }
onBeforeUnmount(() => { if (guardianLookupTimer) clearTimeout(guardianLookupTimer); guardianLookupSequence++; });
const currentYear = computed(() => props.academicYears.find((year) => year.is_current) ?? props.academicYears[0]);
if (!props.student && currentYear.value) form.academic_year_id = String(currentYear.value.id);
const field = 'mt-1.5 w-full rounded-xl border border-[#d5e0e8] bg-white px-3.5 py-3 text-sm text-[#17324d] outline-none transition placeholder:text-[#a4b0ba] focus:border-[#168f82] focus:ring-4 focus:ring-[#168f82]/10';
const submit = () => {
    if (guardianNeedsConfirmation.value) return;
    return props.student ? form.put(`/admin/students/${props.student.id}`, { preserveScroll: true }) : form.post('/admin/students', { preserveScroll: true });
};
</script>

<template>
    <Head title="Admit student · Eduminio" />
    <SchoolAdminLayout title="New student admission" :school-name="schoolName">
        <div class="mx-auto max-w-5xl">
            <Link :href="student ? `/admin/students/${student.id}` : '/admin/students'" class="mb-5 inline-flex items-center gap-2 text-sm font-semibold text-[#5c7182] hover:text-[#11796f]"><ArrowLeft class="size-4" /> {{ student ? `Profile · ${student.admission_number}` : 'All students' }}</Link>
            <header class="mb-6">
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#168f82]">Student records</p>
                <h2 class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">{{ student ? 'Edit student details' : 'Admit a student' }}</h2>
                <p class="mt-2 text-sm text-[#708496]">{{ student ? 'Update the profile while keeping the original roll number.' : 'Enter the essential details first. Optional details can be added as you have them.' }}</p>
            </header>
            <div v-if="!classes.length || !academicYears.length" class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">
                <p class="font-semibold">Finish academic setup first</p><p class="mt-1">Add at least one active class with a section and create an academic year before admitting students.</p><Link href="/admin/setup" class="mt-3 inline-flex font-semibold underline">Open academic setup</Link>
            </div>
            <form class="space-y-5" @submit.prevent="submit">
                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5 flex items-start gap-3"><div class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><GraduationCap class="size-5" /></div><div><h3 class="font-semibold">Admission placement</h3><p class="mt-1 text-sm text-[#708496]">Choose the session, class and section for this student.</p></div></div>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-sm font-medium">Admission date<input v-model="form.admission_date" type="date" required :class="field"><small v-if="form.errors.admission_date" class="text-red-700">{{ form.errors.admission_date }}</small></label>
                        <label class="text-sm font-medium">Admission type<select v-model="form.admission_type" required :class="field"><option value="new">New admission</option><option value="transfer">Transfer student</option><option value="returning">Returning student</option></select></label>
                        <label class="text-sm font-medium">Academic year<select v-model="form.academic_year_id" required :class="field"><option value="">Select year</option><option v-for="year in academicYears" :key="year.id" :value="String(year.id)">{{ year.name }}{{ year.is_current ? ' · Current' : '' }}</option></select><small v-if="form.errors.academic_year_id" class="text-red-700">{{ form.errors.academic_year_id }}</small></label>
                        <label class="text-sm font-medium">Class<select v-model="form.school_class_id" required :class="field" @change="form.school_class_section_id = ''"><option value="">Select class</option><option v-for="item in classes" :key="item.id" :value="String(item.id)">{{ item.name }} · {{ item.code }}</option></select><small v-if="form.errors.school_class_id" class="text-red-700">{{ form.errors.school_class_id }}</small></label>
                        <label class="text-sm font-medium">Section<select v-model="form.school_class_section_id" required :disabled="!chosenClass" :class="field"><option value="">{{ chosenClass ? 'Select section' : 'Choose a class first' }}</option><option v-for="section in chosenClass?.sections" :key="section.id" :value="String(section.id)">{{ section.name }}</option></select><small class="mt-1 block font-normal text-[#8293a0]">Sections update with the selected class.</small><small v-if="form.errors.school_class_section_id" class="text-red-700">{{ form.errors.school_class_section_id }}</small></label>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-[#dcece8] bg-[#f5fbf9] px-4 py-3 text-sm" aria-live="polite">
                        <span class="font-medium text-[#60788a]">Selected placement</span>
                        <span class="rounded-lg bg-white px-3 py-1.5 font-semibold text-[#17324d] shadow-sm">{{ chosenClass?.name ?? 'Choose a class' }}</span>
                        <ArrowRight class="size-4 text-[#168f82]" />
                        <span class="rounded-lg bg-white px-3 py-1.5 font-semibold text-[#17324d] shadow-sm">{{ chosenSection?.name ?? 'Choose a section' }}</span>
                    </div>
                    <p v-if="form.admission_type === 'transfer'" class="mt-4 max-w-md"><label class="text-sm font-medium">Previous school <span class="text-red-600">Required for transfer</span><input v-model="form.previous_school" :class="field" placeholder="Name of previous school"><small v-if="form.errors.previous_school" class="text-red-700">{{ form.errors.previous_school }}</small></label></p>
                </section>

                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5 flex items-start gap-3"><div class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><UserRound class="size-5" /></div><div><h3 class="font-semibold">Student information</h3><p class="mt-1 text-sm text-[#708496]">Use the name shown on the student’s official records.</p></div></div>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-sm font-medium">First name<input v-model="form.first_name" required autocomplete="given-name" :class="field" placeholder="First name"><small v-if="form.errors.first_name" class="text-red-700">{{ form.errors.first_name }}</small></label>
                        <label class="text-sm font-medium">Middle name <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.middle_name" autocomplete="additional-name" :class="field"></label>
                        <label class="text-sm font-medium">Last name<input v-model="form.last_name" required autocomplete="family-name" :class="field" placeholder="Last name"><small v-if="form.errors.last_name" class="text-red-700">{{ form.errors.last_name }}</small></label>
                        <label class="text-sm font-medium">Date of birth<input v-model="form.date_of_birth" type="date" :max="new Date().toISOString().slice(0,10)" :class="field"><small v-if="form.errors.date_of_birth" class="text-red-700">{{ form.errors.date_of_birth }}</small></label>
                        <label class="text-sm font-medium">Gender<select v-model="form.gender" required :class="field"><option value="">Select</option><option value="female">Female</option><option value="male">Male</option><option value="other">Other / prefer not to say</option></select><small v-if="form.errors.gender" class="text-red-700">{{ form.errors.gender }}</small></label>
                        <label class="text-sm font-medium">B-Form / ID number <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.identification_number" :class="field" placeholder="Official identification number"></label>
                        <label class="text-sm font-medium">Nationality<input v-model="form.nationality" :class="field"></label>
                    </div>
                </section>

                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5 flex items-start gap-3"><div class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><UsersRound class="size-5" /></div><div><h3 class="font-semibold">Parent or guardian</h3><p class="mt-1 text-sm text-[#708496]">Add the primary person the school should contact.</p></div></div>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label v-if="!student" class="text-sm font-medium">Guardian CNIC <span class="font-normal text-red-700">Required · 13 digits</span><input :value="form.guardian_cnic" required inputmode="numeric" autocomplete="off" maxlength="13" :class="field" placeholder="3520212345671" @input="normalizeGuardianCnic"><small class="mt-1 block font-normal text-[#8293a0]">Required to identify this family and prevent duplicate guardian records in {{ schoolName }}.</small><small v-if="form.errors.guardian_cnic" class="text-red-700">{{ form.errors.guardian_cnic }}</small></label>
                        <div v-else class="rounded-xl border border-[#e2eaf0] bg-[#f8fafb] p-3 text-sm text-[#5c7182]">Guardian CNIC is securely stored and used for school-only family matching.</div>
                        <label class="text-sm font-medium">Guardian full name<input v-model="form.guardian_name" required :disabled="!!form.existing_guardian_id" :class="field"><small v-if="form.errors.guardian_name" class="text-red-700">{{ form.errors.guardian_name }}</small></label>
                        <label class="text-sm font-medium">Relationship<select v-model="form.guardian_relationship" required :class="field"><option value="">Select relationship</option><option>Mother</option><option>Father</option><option>Guardian</option><option>Grandparent</option><option>Other</option></select><small v-if="guardianLookup.status === 'accepted'" class="mt-1 block font-normal text-[#8293a0]">Choose the relationship for this student.</small><small v-if="form.errors.guardian_relationship" class="text-red-700">{{ form.errors.guardian_relationship }}</small></label>
                        <label class="text-sm font-medium">Primary phone<input v-model="form.guardian_phone" required type="tel" autocomplete="tel" :disabled="!!form.existing_guardian_id" :class="field" placeholder="+92…"><small v-if="form.errors.guardian_phone" class="text-red-700">{{ form.errors.guardian_phone }}</small></label>
                        <label class="text-sm font-medium">Guardian email <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.guardian_email" type="email" :disabled="!!form.existing_guardian_id" :class="field"></label>
                        <label class="text-sm font-medium">Secondary phone <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.secondary_contact" type="tel" :disabled="!!form.existing_guardian_id" :class="field"></label>
                        <label class="text-sm font-medium">Occupation <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.guardian_occupation" :disabled="!!form.existing_guardian_id" :class="field"></label>
                    </div>
                    <div v-if="guardianLookup.status !== 'idle'" class="mt-4 rounded-xl border p-4 text-sm" :class="['found', 'accepted'].includes(guardianLookup.status) ? 'border-emerald-200 bg-emerald-50 text-emerald-950' : guardianLookup.status === 'not-found' ? 'border-sky-200 bg-sky-50 text-sky-950' : guardianLookup.status === 'error' ? 'border-red-200 bg-red-50 text-red-900' : 'border-[#dce6ed] bg-[#f8fafb] text-[#536b7d]'" role="status" aria-live="polite">
                        <div class="flex items-start gap-2"><ShieldCheck v-if="['found', 'accepted'].includes(guardianLookup.status)" class="mt-0.5 size-4 shrink-0" /><p>{{ guardianLookup.message }}</p></div>
                        <div v-if="guardianLookup.status === 'found'" class="mt-3 flex flex-wrap gap-2">
                            <button type="button" class="rounded-lg bg-[#168f82] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#11796f]" @click="useSavedGuardianDetails">Yes, auto-fill saved details</button>
                            <button type="button" class="rounded-lg border border-emerald-300 bg-white/80 px-3.5 py-2 text-xs font-semibold text-[#365168] hover:bg-white" @click="form.guardian_cnic = ''">No, change CNIC</button>
                        </div>
                        <ul v-if="guardianLookup.students.length" class="mt-3 grid gap-2 sm:grid-cols-2">
                            <li v-for="child in guardianLookup.students" :key="child.id" class="rounded-lg border border-emerald-200/80 bg-white/80 px-3 py-2">
                                <span class="block font-semibold">{{ child.name }}</span><span class="mt-0.5 block text-xs text-[#536b7d]">{{ child.roll_number || 'No roll number' }}<span v-if="child.class"> · {{ child.class }}<span v-if="child.section"> / {{ child.section }}</span></span><span v-if="child.academic_year"> · {{ child.academic_year }}</span></span>
                            </li>
                        </ul>
                    </div>
                    <small v-if="form.errors.existing_guardian_id" class="mt-2 block text-red-700">{{ form.errors.existing_guardian_id }}</small>
                </section>

                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5 flex items-start gap-3"><div class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><MapPin class="size-5" /></div><div><h3 class="font-semibold">Address and emergency contact</h3><p class="mt-1 text-sm text-[#708496]">A saved guardian address fills here after confirmation. New address details are saved to the family record for future siblings.</p></div></div>
                    <label class="mb-4 flex cursor-pointer items-start gap-3 rounded-xl border border-[#dcece8] bg-[#f5fbf9] p-4">
                        <input v-model="form.emergency_contact_same_as_guardian" type="checkbox" class="mt-1 size-4 accent-[#168f82]" @change="updateEmergencyContactMode">
                        <span><span class="block text-sm font-semibold text-[#17324d]">Use parent or guardian as emergency contact</span><span class="mt-1 block text-xs leading-5 text-[#708496]">Name, phone, and relationship stay in sync. Uncheck to enter a different emergency contact.</span></span>
                    </label>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-sm font-medium sm:col-span-2">Home address<textarea v-model="form.address" rows="2" :class="field" autocomplete="street-address"></textarea></label>
                        <label class="text-sm font-medium">City<input v-model="form.city" :class="field" autocomplete="address-level2"></label>
                        <label class="text-sm font-medium">District<input v-model="form.district" :class="field"></label>
                        <label class="text-sm font-medium">Emergency contact name<input v-model="form.emergency_contact_name" :class="field" :readonly="form.emergency_contact_same_as_guardian" @input="form.emergency_contact_same_as_guardian = false"></label>
                        <label class="text-sm font-medium">Emergency phone<input v-model="form.emergency_contact_phone" type="tel" :class="field" :readonly="form.emergency_contact_same_as_guardian" @input="form.emergency_contact_same_as_guardian = false"></label>
                        <label class="text-sm font-medium">Emergency contact relationship<input v-model="form.emergency_contact_relationship" :class="field" :readonly="form.emergency_contact_same_as_guardian" @input="form.emergency_contact_same_as_guardian = false"></label>
                    </div>
                </section>

                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5 flex items-start gap-3"><div class="rounded-xl bg-amber-50 p-2.5 text-amber-700"><HeartPulse class="size-5" /></div><div><h3 class="font-semibold">Health notes <span class="text-sm font-normal text-[#8293a0]">Optional and sensitive</span></h3><p class="mt-1 text-sm text-[#708496]">Only record information staff need to keep the student safe.</p></div></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="text-sm font-medium">Blood group<select v-model="form.blood_group" :class="field"><option value="">Not provided</option><option v-for="group in ['A+','A-','B+','B-','AB+','AB-','O+','O-']" :key="group">{{ group }}</option></select></label>
                        <label class="text-sm font-medium">Allergies<textarea v-model="form.allergies" rows="2" :class="field" placeholder="Optional"></textarea></label>
                        <label class="text-sm font-medium sm:col-span-2">Medical or learning support notes<textarea v-model="form.medical_notes" rows="2" :class="field" placeholder="Optional; restrict access to authorized staff"></textarea></label>
                    </div>
                </section>

                <section v-if="!student" class="rounded-2xl border border-[#cfe8e2] bg-[#f7fbfa] p-5 shadow-sm sm:p-7">
                    <div class="mb-5 flex items-start gap-3"><div class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><ShieldCheck class="size-5" /></div><div><h3 class="font-semibold">Student portal access</h3><p class="mt-1 text-sm text-[#708496]">We create a unique portal login ID and a secure random password. The academic roll number can change with placement; the portal ID stays the same.</p></div></div>
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-[#e2eaf0] bg-white p-4">
                        <input v-model="form.email_credentials" type="checkbox" class="mt-1 size-4 accent-[#168f82]">
                        <span><span class="flex items-center gap-2 text-sm font-semibold"><Mail class="size-4 text-[#168f82]" />Email credentials after admission</span><span class="mt-1 block text-xs leading-5 text-[#708496]">Add the student’s email below to send their login details.</span></span>
                    </label>
                    <label class="mt-4 block max-w-xl text-sm font-medium">Student email <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.student_email" type="email" autocomplete="email" :required="form.email_credentials" :class="field" placeholder="student@example.com"><small v-if="form.errors.student_email" class="text-red-700">{{ form.errors.student_email }}</small></label>
                    <p class="mt-3 text-xs text-[#708496]">If no email is entered, the system creates the account and shows the one-time password on the next screen. Share it privately with the student.</p>
                </section>
                <div class="sticky bottom-3 flex flex-col-reverse gap-3 rounded-2xl border border-[#e2eaf0] bg-white/95 p-3 shadow-lg backdrop-blur sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <p class="px-2 text-xs text-[#708496]">Saved in {{ schoolName }}. Student login details are protected.</p>
                    <div class="flex gap-3"><Link :href="student ? `/admin/students/${student.id}` : '/admin/students'" class="rounded-xl px-4 py-3 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9]">Cancel</Link><button :disabled="form.processing || !classes.length || !academicYears.length || guardianNeedsConfirmation" class="rounded-xl bg-[#168f82] px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[#11796f] disabled:cursor-not-allowed disabled:opacity-60">{{ form.processing ? 'Saving…' : guardianNeedsConfirmation ? 'Choose guardian action' : student ? 'Save changes' : 'Save admission' }}</button></div>
                </div>
                <p v-if="form.hasErrors" class="rounded-xl bg-red-50 p-4 text-sm text-red-800" role="alert">Please correct the highlighted fields and try again.</p>
            </form>
        </div>
    </SchoolAdminLayout>
</template>
