<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, UserRound, UsersRound, MapPin, HeartPulse, GraduationCap, ShieldCheck, Mail } from '@lucide/vue';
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
    guardian_phone: props.student?.guardian_phone ?? '', guardian_email: props.student?.guardian_email ?? '', secondary_contact: props.student?.secondary_contact ?? '', guardian_occupation: props.student?.guardian_occupation ?? '',
    emergency_contact_name: props.student?.emergency_contact_name ?? '', emergency_contact_phone: props.student?.emergency_contact_phone ?? '', emergency_contact_relationship: props.student?.emergency_contact_relationship ?? '',
    address: props.student?.address ?? '', city: props.student?.city ?? '', district: props.student?.district ?? '', nationality: props.student?.nationality ?? 'Pakistani', identification_number: props.student?.identification_number ?? '', previous_school: props.student?.previous_school ?? '',
    blood_group: props.student?.blood_group ?? '', allergies: props.student?.allergies ?? '', medical_notes: props.student?.medical_notes ?? '', email_credentials: false,
});
const chosenClass = computed(() => props.classes.find((item) => String(item.id) === form.school_class_id));
const currentYear = computed(() => props.academicYears.find((year) => year.is_current) ?? props.academicYears[0]);
if (!props.student && currentYear.value) form.academic_year_id = String(currentYear.value.id);
const field = 'mt-1.5 w-full rounded-xl border border-[#d5e0e8] bg-white px-3.5 py-3 text-sm text-[#17324d] outline-none transition placeholder:text-[#a4b0ba] focus:border-[#168f82] focus:ring-4 focus:ring-[#168f82]/10';
const submit = () => props.student ? form.put(`/admin/students/${props.student.id}`, { preserveScroll: true }) : form.post('/admin/students', { preserveScroll: true });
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
                        <label class="text-sm font-medium">Section<select v-model="form.school_class_section_id" required :disabled="!chosenClass" :class="field"><option value="">{{ chosenClass ? 'Select section' : 'Choose a class first' }}</option><option v-for="section in chosenClass?.sections" :key="section.id" :value="String(section.id)">{{ section.name }}</option></select><small v-if="form.errors.school_class_section_id" class="text-red-700">{{ form.errors.school_class_section_id }}</small></label>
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
                        <label class="text-sm font-medium">Guardian full name<input v-model="form.guardian_name" required :class="field"><small v-if="form.errors.guardian_name" class="text-red-700">{{ form.errors.guardian_name }}</small></label>
                        <label class="text-sm font-medium">Relationship<select v-model="form.guardian_relationship" required :class="field"><option value="">Select relationship</option><option>Mother</option><option>Father</option><option>Guardian</option><option>Grandparent</option><option>Other</option></select><small v-if="form.errors.guardian_relationship" class="text-red-700">{{ form.errors.guardian_relationship }}</small></label>
                        <label class="text-sm font-medium">Primary phone<input v-model="form.guardian_phone" required type="tel" autocomplete="tel" :class="field" placeholder="+92…"><small v-if="form.errors.guardian_phone" class="text-red-700">{{ form.errors.guardian_phone }}</small></label>
                        <label class="text-sm font-medium">Guardian email <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.guardian_email" type="email" :class="field"></label>
                        <label class="text-sm font-medium">Secondary phone <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.secondary_contact" type="tel" :class="field"></label>
                        <label class="text-sm font-medium">Occupation <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.guardian_occupation" :class="field"></label>
                    </div>
                </section>

                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5 flex items-start gap-3"><div class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><MapPin class="size-5" /></div><div><h3 class="font-semibold">Address and emergency contact</h3><p class="mt-1 text-sm text-[#708496]">Optional details help staff contact the family when needed.</p></div></div>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-sm font-medium sm:col-span-2">Home address<textarea v-model="form.address" rows="2" :class="field" autocomplete="street-address"></textarea></label>
                        <label class="text-sm font-medium">City<input v-model="form.city" :class="field" autocomplete="address-level2"></label>
                        <label class="text-sm font-medium">District<input v-model="form.district" :class="field"></label>
                        <label class="text-sm font-medium">Emergency contact name<input v-model="form.emergency_contact_name" :class="field"></label>
                        <label class="text-sm font-medium">Emergency phone<input v-model="form.emergency_contact_phone" type="tel" :class="field"></label>
                        <label class="text-sm font-medium">Emergency contact relationship<input v-model="form.emergency_contact_relationship" :class="field"></label>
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
                    <div class="mb-5 flex items-start gap-3"><div class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><ShieldCheck class="size-5" /></div><div><h3 class="font-semibold">Student portal access</h3><p class="mt-1 text-sm text-[#708496]">We create a secure random password. The student signs in using their roll number.</p></div></div>
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-[#e2eaf0] bg-white p-4">
                        <input v-model="form.email_credentials" type="checkbox" class="mt-1 size-4 accent-[#168f82]">
                        <span><span class="flex items-center gap-2 text-sm font-semibold"><Mail class="size-4 text-[#168f82]" />Email credentials after admission</span><span class="mt-1 block text-xs leading-5 text-[#708496]">Add the student’s email below to send their login details.</span></span>
                    </label>
                    <label class="mt-4 block max-w-xl text-sm font-medium">Student email <span class="font-normal text-[#8293a0]">Optional</span><input v-model="form.student_email" type="email" autocomplete="email" :required="form.email_credentials" :class="field" placeholder="student@example.com"><small v-if="form.errors.student_email" class="text-red-700">{{ form.errors.student_email }}</small></label>
                    <p class="mt-3 text-xs text-[#708496]">If no email is entered, the system creates the account and shows the one-time password on the next screen. Share it privately with the student.</p>
                </section>
                <div class="sticky bottom-3 flex flex-col-reverse gap-3 rounded-2xl border border-[#e2eaf0] bg-white/95 p-3 shadow-lg backdrop-blur sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <p class="px-2 text-xs text-[#708496]">Saved in {{ schoolName }}. Student login details are protected.</p>
                    <div class="flex gap-3"><Link :href="student ? `/admin/students/${student.id}` : '/admin/students'" class="rounded-xl px-4 py-3 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9]">Cancel</Link><button :disabled="form.processing || !classes.length || !academicYears.length" class="rounded-xl bg-[#168f82] px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[#11796f] disabled:cursor-not-allowed disabled:opacity-60">{{ form.processing ? 'Saving…' : student ? 'Save changes' : 'Save admission' }}</button></div>
                </div>
                <p v-if="form.hasErrors" class="rounded-xl bg-red-50 p-4 text-sm text-red-800" role="alert">Please correct the highlighted fields and try again.</p>
            </form>
        </div>
    </SchoolAdminLayout>
</template>
