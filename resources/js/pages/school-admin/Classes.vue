<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Archive, BookOpen, GraduationCap, Plus, Search, UsersRound, X } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';
import AcademicWorkflowFooter from '@/components/AcademicWorkflowFooter.vue';

type AcademicYear = { id: number; name: string; is_current: boolean };
type ClassSection = { id: number; name: string; capacity: number | null; is_active: boolean; students_count: number };
type SchoolClass = { id: number; name: string; code: string; sort_order: number; is_active: boolean; students_count: number; sections: ClassSection[] };
const props = defineProps<{ schoolName: string; academicYears: AcademicYear[]; selectedAcademicYearId: number | 'all' | null; classes: SchoolClass[] }>();

const message = ref('');
const search = ref('');
const yearFilter = ref(props.selectedAcademicYearId === 'all' ? 'all' : props.selectedAcademicYearId ? String(props.selectedAcademicYearId) : 'all');
const showClassForm = ref(false);
const editingClass = ref<number | null>(null);
const editingSection = ref<number | null>(null);
const addingSectionTo = ref<number | null>(null);
const classForm = useForm({ name: '', code: '', sort_order: props.classes.length + 1, sections: 'A, B', is_active: true });
const classForms = reactive<Record<number, ReturnType<typeof useForm>>>({});
const sectionForms = reactive<Record<number, ReturnType<typeof useForm>>>({});
const newSectionForms = reactive<Record<number, ReturnType<typeof useForm>>>({});
const field = 'mt-1 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10';
const sectionTarget = computed(() => props.classes.find((item) => item.id === addingSectionTo.value) ?? null);

watch(() => props.classes, (classes) => {
    for (const item of classes) {
        if (!classForms[item.id]) classForms[item.id] = useForm({
            name: item.name,
            code: item.code,
            sort_order: item.sort_order,
            is_active: item.is_active,
        });
        if (!newSectionForms[item.id]) newSectionForms[item.id] = useForm({ name: '', capacity: null as number | null });
        for (const section of item.sections) {
            if (!sectionForms[section.id]) sectionForms[section.id] = useForm({ name: section.name, capacity: section.capacity, is_active: section.is_active });
        }
    }
}, { immediate: true });

watch(yearFilter, (value) => {
    router.get('/admin/classes', { academic_year_id: value || 'all' }, { preserveState: true, preserveScroll: true, replace: true });
});

const activeClasses = computed(() => props.classes.filter((item) => item.is_active).length);
const activeSections = computed(() => props.classes.reduce((total, item) => total + item.sections.filter((section) => section.is_active).length, 0));
const enrollmentCount = computed(() => props.classes.reduce((total, item) => total + item.students_count, 0));
const statusFilter = ref('active');
const filteredClasses = computed(() => {
    const term = search.value.trim().toLocaleLowerCase();
    return props.classes.filter((item) => {
        const matchesStatus = statusFilter.value === 'all' || (statusFilter.value === 'active' ? item.is_active : !item.is_active);
        const matchesSearch = !term || `${item.name} ${item.code} ${item.sections.map((section) => section.name).join(' ')}`.toLocaleLowerCase().includes(term);
        return matchesStatus && matchesSearch;
    });
});

function addClass() {
    classForm.post('/admin/classes', { preserveScroll: true, onSuccess: () => { message.value = 'Class and sections added.'; showClassForm.value = false; classForm.reset(); classForm.sort_order = props.classes.length + 1; classForm.sections = 'A, B'; } });
}
function openClassDialog() {
    addingSectionTo.value = null;
    classForm.clearErrors();
    showClassForm.value = true;
}
function openSectionDialog(classId: number) {
    showClassForm.value = false;
    addingSectionTo.value = classId;
    newSectionForms[classId]?.clearErrors();
}
function editClass(id: number) { editingClass.value = id; }
function saveClass(id: number) { classForms[id].put(`/admin/classes/${id}`, { preserveScroll: true, onSuccess: () => { editingClass.value = null; message.value = 'Class details saved.'; } }); }
function archiveClass(item: SchoolClass) {
    if (window.confirm(`Archive ${item.name}? Student records will be retained, and this class will no longer be available for new admissions.`)) {
        router.delete(`/admin/classes/${item.id}`, { preserveScroll: true, onSuccess: () => { classForms[item.id].is_active = false; message.value = 'Class archived.'; } });
    }
}
function addSection(classId: number) {
    newSectionForms[classId].post(`/admin/classes/${classId}/sections`, { preserveScroll: true, onSuccess: () => { message.value = 'Section added.'; newSectionForms[classId].reset(); addingSectionTo.value = null; } });
}
function saveSection(classId: number, sectionId: number) {
    sectionForms[sectionId].transform((data) => ({ ...data, _method: 'PATCH' })).post(`/admin/classes/${classId}/sections/${sectionId}`, { forceFormData: true, preserveScroll: true, onSuccess: () => { editingSection.value = null; message.value = 'Section saved.'; } });
}
function archiveSection(classId: number, section: ClassSection) {
    const action = section.is_active ? 'Archive' : 'Restore';
    if (window.confirm(`${action} section ${section.name}? Existing student records remain preserved.`)) {
        const nextActive = !section.is_active;
        sectionForms[section.id].is_active = nextActive;
        sectionForms[section.id].transform((data) => ({ ...data, _method: 'PATCH' })).post(`/admin/classes/${classId}/sections/${section.id}`, { forceFormData: true, preserveScroll: true, onSuccess: () => { message.value = `Section ${nextActive ? 'restored' : 'archived'}.`; } });
    }
}
function yearName(id: number | 'all' | null) {
    return id === 'all' || id === null ? 'All academic years' : props.academicYears.find((year) => year.id === id)?.name ?? 'Selected year';
}
</script>

<template>
    <Head title="Classes & sections · Eduminio" />
    <SchoolAdminLayout title="Classes & sections" :school-name="schoolName">
        <header class="mb-6 flex flex-col gap-5 border-b border-[#e2eaf0] pb-6 xl:flex-row xl:items-end xl:justify-between">
            <div><div class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.14em] text-[#168f82]"><BookOpen class="size-4" />Academics</div><h2 class="mt-2 text-3xl font-semibold tracking-tight text-[#17324d]">Classes & sections</h2><p class="mt-2 max-w-2xl text-sm leading-6 text-[#708496]">Manage grade levels and their sections. Student admissions use the active classes and sections you set up here.</p></div>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <label class="text-xs font-semibold text-[#536b7d]">Enrollment year<select v-model="yearFilter" class="mt-1 block h-11 w-full min-w-48 rounded-xl border border-[#d5e0e8] bg-white px-3.5 text-sm font-medium text-[#17324d] outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10"><option value="all">All academic years</option><option v-for="year in academicYears" :key="year.id" :value="String(year.id)">{{ year.name }}{{ year.is_current ? ' · Current' : '' }}</option></select></label>
                <button type="button" class="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-[#168f82] px-4 text-sm font-semibold text-white shadow-sm hover:bg-[#11796f]" @click="openClassDialog"><Plus class="size-4" />Add class</button>
            </div>
        </header>

        <div v-if="message" role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">{{ message }}</div>
        <div v-if="!academicYears.length" class="mb-5 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950 sm:flex-row sm:items-center sm:justify-between"><span>Add an academic year to enable student admissions. You can still prepare the class and section structure now.</span><Link href="/admin/setup" class="font-semibold underline underline-offset-4">Set up academic year</Link></div>

        <div class="grid gap-3 sm:grid-cols-3">
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><div class="flex items-center gap-3"><span class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><GraduationCap class="size-5" /></span><div><p class="text-xs font-medium text-[#708496]">Active classes</p><p class="mt-0.5 text-2xl font-semibold text-[#17324d]">{{ activeClasses }}</p></div></div></article>
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><div class="flex items-center gap-3"><span class="rounded-xl bg-[#edf2fb] p-2.5 text-[#5574a0]"><BookOpen class="size-5" /></span><div><p class="text-xs font-medium text-[#708496]">Active sections</p><p class="mt-0.5 text-2xl font-semibold text-[#17324d]">{{ activeSections }}</p></div></div></article>
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><div class="flex items-center gap-3"><span class="rounded-xl bg-[#f5f0ff] p-2.5 text-[#7753a4]"><UsersRound class="size-5" /></span><div><p class="text-xs font-medium text-[#708496]">Active students · {{ yearName(selectedAcademicYearId) }}</p><p class="mt-0.5 text-2xl font-semibold text-[#17324d]">{{ enrollmentCount }}</p></div></div></article>
        </div>

        <section class="mt-6 overflow-hidden rounded-2xl border border-[#e2eaf0] bg-white shadow-sm">
            <div class="flex flex-col gap-4 border-b border-[#edf1f4] p-4 sm:p-5 xl:flex-row xl:items-center xl:justify-between">
                <div><h3 class="text-lg font-semibold text-[#17324d]">Class directory</h3><p class="mt-1 text-xs text-[#8293a0]">{{ filteredClasses.length }} {{ filteredClasses.length === 1 ? 'class' : 'classes' }} · Enrollment for {{ yearName(selectedAcademicYearId) }}</p></div>
                <div class="grid gap-2 sm:grid-cols-[minmax(220px,1fr)_170px]"><label class="relative"><span class="sr-only">Search classes</span><Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-[#94a3ae]" /><input v-model="search" type="search" placeholder="Search class or section" class="h-10 w-full rounded-xl border border-[#dce6ed] pl-9 pr-3 text-sm outline-none focus:border-[#168f82]"></label><select v-model="statusFilter" aria-label="Filter classes by status" class="h-10 rounded-xl border border-[#dce6ed] bg-white px-3 text-sm outline-none focus:border-[#168f82]"><option value="active">Active classes</option><option value="all">All classes</option><option value="archived">Archived classes</option></select></div>
            </div>

            <div v-if="filteredClasses.length" class="divide-y divide-[#e8eef2]">
                <article v-for="item in filteredClasses" :key="item.id" :class="!item.is_active ? 'bg-[#fafbfc]' : ''">
                    <div class="flex flex-col gap-4 bg-[#f8fafb] px-4 py-4 sm:px-5 lg:flex-row lg:items-center lg:justify-between">
                        <div class="flex min-w-0 items-center gap-3"><span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-[#e8f5f2] text-[#168f82]"><GraduationCap class="size-5" /></span><div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><h4 class="text-base font-semibold text-[#17324d]">{{ item.name }}</h4><span class="rounded-md bg-white px-2 py-1 font-mono text-[11px] font-semibold text-[#536b7d] ring-1 ring-inset ring-[#dce6ed]">{{ item.code }}</span><span v-if="!item.is_active" class="rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-800">Archived</span></div><p class="mt-1 text-xs text-[#708496]">{{ item.students_count }} active students · {{ item.sections.filter((section) => section.is_active).length }} active {{ item.sections.filter((section) => section.is_active).length === 1 ? 'section' : 'sections' }}</p></div></div>
                        <div class="flex flex-wrap gap-2 lg:justify-end"><button v-if="editingClass !== item.id" type="button" class="rounded-lg border border-[#d5e0e8] bg-white px-3 py-2 text-xs font-semibold text-[#365168] hover:bg-[#f1f7f6]" @click="editClass(item.id)">Edit class</button><button v-if="editingClass === item.id" type="button" class="rounded-lg border border-[#d5e0e8] bg-white px-3 py-2 text-xs font-semibold text-[#365168] hover:bg-[#f1f7f6]" @click="editingClass = null">Close editor</button><button v-if="item.is_active" type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50" @click="archiveClass(item)"><Archive class="size-3.5" />Archive class</button></div>
                    </div>

                    <form v-if="editingClass === item.id" class="grid gap-3 border-b border-[#e8eef2] bg-white p-4 sm:grid-cols-2 xl:grid-cols-4" @submit.prevent="saveClass(item.id)">
                        <label class="text-xs font-semibold text-[#536b7d]">Class name<input v-model="classForms[item.id].name" required :class="field"><small v-if="classForms[item.id].errors.name" class="text-red-700">{{ classForms[item.id].errors.name }}</small></label>
                        <label class="text-xs font-semibold text-[#536b7d]">Code<input v-model="classForms[item.id].code" required :class="field"><small v-if="classForms[item.id].errors.code" class="text-red-700">{{ classForms[item.id].errors.code }}</small></label>
                        <label class="text-xs font-semibold text-[#536b7d]">Display order<input v-model.number="classForms[item.id].sort_order" required min="0" type="number" :class="field"><small v-if="classForms[item.id].errors.sort_order" class="text-red-700">{{ classForms[item.id].errors.sort_order }}</small></label>
                        <div class="flex items-end gap-3"><label class="flex h-11 items-center gap-2 text-sm font-medium text-[#365168]"><input v-model="classForms[item.id].is_active" type="checkbox" class="size-4 accent-[#168f82]">Active</label><button :disabled="classForms[item.id].processing" class="h-11 rounded-xl bg-[#168f82] px-4 text-sm font-semibold text-white">Save changes</button></div>
                    </form>

                    <div class="px-4 pb-4 pt-3 sm:px-5 sm:pb-5">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><div><h5 class="text-sm font-semibold text-[#365168]">Sections</h5><p class="mt-0.5 text-xs text-[#8293a0]">Enrollment and seat limits for {{ yearName(selectedAcademicYearId) }}</p></div><button v-if="item.is_active" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-[#cfe8e2] bg-[#f7fbfa] px-3 py-2 text-xs font-semibold text-[#11796f] hover:bg-[#e8f5f2]" @click="openSectionDialog(item.id)"><Plus class="size-3.5" />Add section</button></div>

                        <div v-if="item.sections.length" class="overflow-x-auto rounded-xl border border-[#e2eaf0]"><table class="w-full min-w-[700px] text-left text-sm"><thead class="bg-[#f8fafb] text-[10px] uppercase tracking-wide text-[#8293a0]"><tr><th class="px-4 py-3 font-semibold">Section</th><th class="px-4 py-3 font-semibold">Enrolled</th><th class="px-4 py-3 font-semibold">Seat limit</th><th class="px-4 py-3 font-semibold">Status</th><th class="px-4 py-3 text-right font-semibold">Actions</th></tr></thead><tbody class="divide-y divide-[#edf1f4]"><tr v-for="section in item.sections" :key="section.id" :class="!section.is_active ? 'bg-[#fafbfc] text-[#8293a0]' : 'bg-white'">
                            <template v-if="editingSection === section.id"><td class="px-4 py-3"><label class="sr-only">Section name</label><input v-model="sectionForms[section.id].name" required maxlength="40" :class="field"><small v-if="sectionForms[section.id].errors.name" class="text-red-700">{{ sectionForms[section.id].errors.name }}</small></td><td class="px-4 py-3"><Link :href="`/admin/students?class=${item.id}&section=${section.id}`" class="font-medium text-[#536b7d] hover:text-[#11796f] hover:underline">{{ section.students_count }} students</Link></td><td class="px-4 py-3"><input v-model.number="sectionForms[section.id].capacity" type="number" min="1" max="65535" :class="field" placeholder="No limit"><small v-if="sectionForms[section.id].errors.capacity" class="text-red-700">{{ sectionForms[section.id].errors.capacity }}</small></td><td class="px-4 py-3"><span class="rounded-full bg-[#f1f5f7] px-2.5 py-1 text-xs font-semibold">{{ section.is_active ? 'Active' : 'Archived' }}</span></td><td class="px-4 py-3"><div class="flex justify-end gap-2"><button type="button" :disabled="sectionForms[section.id].processing" class="rounded-lg bg-[#168f82] px-3 py-2 text-xs font-semibold text-white" @click="saveSection(item.id, section.id)">Save</button><button type="button" class="rounded-lg px-2 py-2 text-xs font-semibold text-[#5c7182] hover:bg-[#f1f5f7]" @click="editingSection = null">Cancel</button></div></td></template>
                            <template v-else><td class="px-4 py-3"><span class="font-semibold text-[#17324d]">{{ section.name }}</span></td><td class="px-4 py-3"><Link :href="`/admin/students?class=${item.id}&section=${section.id}`" class="font-medium text-[#536b7d] hover:text-[#11796f] hover:underline">{{ section.students_count }} students</Link></td><td class="px-4 py-3"><span :class="section.capacity && section.students_count > section.capacity ? 'font-semibold text-red-700' : 'text-[#536b7d]'">{{ section.capacity ? `${section.capacity} seats` : 'No limit set' }}</span><small v-if="section.capacity && section.students_count > section.capacity" class="ml-2 text-xs text-red-700">Over limit</small></td><td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="section.is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'">{{ section.is_active ? 'Active' : 'Archived' }}</span></td><td class="px-4 py-3"><div class="flex justify-end gap-1"><button type="button" class="rounded-lg px-2.5 py-2 text-xs font-semibold text-[#536b7d] hover:bg-[#f1f5f7]" @click="editingSection = section.id">Edit</button><button type="button" class="rounded-lg px-2.5 py-2 text-xs font-semibold" :class="section.is_active ? 'text-red-700 hover:bg-red-50' : 'text-[#11796f] hover:bg-[#e8f5f2]'" @click="archiveSection(item.id, section)">{{ section.is_active ? 'Archive' : 'Restore' }}</button></div></td></template>
                        </tr></tbody></table></div>
                        <div v-else class="rounded-xl border border-dashed border-[#d5e0e8] bg-[#fbfcfd] px-4 py-8 text-center"><p class="text-sm font-medium text-[#536b7d]">No sections in this class yet</p><p class="mt-1 text-xs text-[#8293a0]">Add a section so students can be placed into this class.</p></div>
                    </div>
                </article>
            </div>
            <div v-else class="px-6 py-14 text-center"><div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#f1f5f7] text-[#8293a0]"><GraduationCap class="size-6" /></div><h3 class="mt-4 font-semibold text-[#17324d]">{{ search ? 'No classes match your search' : statusFilter === 'archived' ? 'No archived classes' : props.classes.length ? 'No active classes' : 'No classes yet' }}</h3><p class="mt-1 text-sm text-[#708496]">{{ search ? 'Try searching by another class or section name.' : props.classes.length ? 'Switch to all classes or restore an archived class.' : 'Create your first class to begin organizing student enrollment.' }}</p><button v-if="!search && statusFilter !== 'archived' && !props.classes.length" type="button" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-[#168f82] px-4 py-2.5 text-sm font-semibold text-white" @click="showClassForm = true"><Plus class="size-4" />Add class</button></div>
        </section>
        <div v-if="showClassForm" class="fixed inset-0 z-[80] flex items-end justify-center bg-[#10283c]/45 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="showClassForm = false">
            <section role="dialog" aria-modal="true" aria-labelledby="class-form-title" class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-2xl sm:rounded-2xl sm:p-6">
                <div class="flex items-start justify-between gap-3"><div><p class="inline-flex rounded-md bg-[#e8f5f2] px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-[#11796f]">Class setup</p><h3 id="class-form-title" class="mt-2 text-xl font-semibold text-[#17324d]">Create a class and its first sections</h3><p class="mt-1 text-sm text-[#708496]">You can add more sections and seat limits after saving.</p></div><button type="button" aria-label="Close class form" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" @click="showClassForm = false"><X class="size-5" /></button></div>
                <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="addClass">
                    <label class="text-sm font-medium text-[#365168]">Class name<input v-model="classForm.name" required maxlength="80" :class="field" placeholder="Grade 10"><small v-if="classForm.errors.name" class="mt-1 block text-xs text-red-700">{{ classForm.errors.name }}</small></label>
                    <label class="text-sm font-medium text-[#365168]">Class code<input v-model="classForm.code" required maxlength="40" :class="field" placeholder="G10"><small v-if="classForm.errors.code" class="mt-1 block text-xs text-red-700">{{ classForm.errors.code }}</small></label>
                    <label class="text-sm font-medium text-[#365168]">Display order<input v-model.number="classForm.sort_order" required type="number" min="0" :class="field"><small v-if="classForm.errors.sort_order" class="mt-1 block text-xs text-red-700">{{ classForm.errors.sort_order }}</small></label>
                    <label class="text-sm font-medium text-[#365168]">Initial sections<textarea v-model="classForm.sections" :class="field" rows="1" placeholder="A, B, C"></textarea><small class="mt-1 block text-xs font-normal text-[#8293a0]">Enter section names separated by commas.</small><small v-if="classForm.errors.sections" class="mt-1 block text-xs text-red-700">{{ classForm.errors.sections }}</small></label>
                    <div class="flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:col-span-2 sm:flex-row sm:justify-end"><button type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9]" @click="showClassForm = false">Cancel</button><button :disabled="classForm.processing" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"><Plus class="size-4" />{{ classForm.processing ? 'Saving…' : 'Create class' }}</button></div>
                </form>
            </section>
        </div>
        <div v-if="addingSectionTo !== null && sectionTarget" class="fixed inset-0 z-[80] flex items-end justify-center bg-[#10283c]/45 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="addingSectionTo = null">
            <section role="dialog" aria-modal="true" aria-labelledby="section-form-title" class="w-full rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-lg sm:rounded-2xl sm:p-6">
                <div class="flex items-start justify-between gap-3"><div><p class="inline-flex rounded-md bg-[#e8f5f2] px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-[#11796f]">{{ sectionTarget.name }} · sections</p><h3 id="section-form-title" class="mt-2 text-xl font-semibold text-[#17324d]">Add a section</h3><p class="mt-1 text-sm text-[#708496]">A section separates students within this class, such as A or B.</p></div><button type="button" aria-label="Close section form" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" @click="addingSectionTo = null"><X class="size-5" /></button></div>
                <form v-if="newSectionForms[sectionTarget.id]" class="mt-5 space-y-4" @submit.prevent="addSection(sectionTarget.id)">
                    <label class="block text-sm font-medium text-[#365168]">Section name<input v-model="newSectionForms[sectionTarget.id].name" required maxlength="40" :class="field" placeholder="e.g. C"><small v-if="newSectionForms[sectionTarget.id].errors.name" class="mt-1 block text-xs text-red-700">{{ newSectionForms[sectionTarget.id].errors.name }}</small></label>
                    <label class="block text-sm font-medium text-[#365168]">Seat limit <span class="font-normal text-[#8293a0]">Optional</span><input v-model.number="newSectionForms[sectionTarget.id].capacity" type="number" min="1" max="65535" :class="field" placeholder="No limit"></label>
                    <div class="flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:flex-row sm:justify-end"><button type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9]" @click="addingSectionTo = null">Cancel</button><button :disabled="newSectionForms[sectionTarget.id].processing" class="rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60">{{ newSectionForms[sectionTarget.id].processing ? 'Saving…' : 'Add section' }}</button></div>
                </form>
            </section>
        </div>
        <p class="mt-4 text-xs leading-5 text-[#8293a0]">Class structures are shared across academic years. Student totals follow the selected year; student history stays attached to its original year.</p>
        <AcademicWorkflowFooter :active-step="1" compact />
    </SchoolAdminLayout>
</template>
