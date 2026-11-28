<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Archive, BookOpen, Check, Pencil, Plus, Search, UsersRound, X } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';
import AcademicWorkflowFooter from '@/components/AcademicWorkflowFooter.vue';

type Subject = { id: number; name: string; code: string; type: 'core' | 'elective' | 'other'; description: string | null; is_active: boolean; teaching_assignments_count: number };
const props = defineProps<{ schoolName: string; subjects: Subject[]; summary: { total: number; active: number; assigned: number } }>();
const success = ref('');
const search = ref('');
const typeFilter = ref('all');
const statusFilter = ref('active');
const modalOpen = ref(false);
const editingId = ref<number | null>(null);
const codeManuallyEdited = ref(false);
const form = useForm({ name: '', code: '', type: 'core', description: '' });
const field = 'mt-1 w-full rounded-xl border border-[#d5e0e8] bg-white px-3.5 py-2.5 text-sm text-[#17324d] outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10';
const errorClass = 'mt-1 block text-xs text-red-700';

watch(() => form.name, (name) => {
    if (!editingId.value && !codeManuallyEdited.value) {
        const words = name.trim().split(/\s+/).filter(Boolean);
        form.code = words.length > 1 ? words.map((word) => word[0]).join('').slice(0, 8).toUpperCase() : (words[0] ?? '').slice(0, 4).toUpperCase();
    }
});

const filteredSubjects = computed(() => {
    const term = search.value.trim().toLocaleLowerCase();
    return props.subjects.filter((subject) => {
        const statusMatches = statusFilter.value === 'all' || (statusFilter.value === 'active' ? subject.is_active : !subject.is_active);
        const typeMatches = typeFilter.value === 'all' || subject.type === typeFilter.value;
        const searchMatches = !term || `${subject.name} ${subject.code} ${subject.description ?? ''}`.toLocaleLowerCase().includes(term);
        return statusMatches && typeMatches && searchMatches;
    });
});

function openCreate() {
    editingId.value = null;
    codeManuallyEdited.value = false;
    form.reset();
    form.clearErrors();
    modalOpen.value = true;
}
function openEdit(subject: Subject) {
    editingId.value = subject.id;
    codeManuallyEdited.value = true;
    form.clearErrors();
    form.name = subject.name;
    form.code = subject.code;
    form.type = subject.type;
    form.description = subject.description ?? '';
    modalOpen.value = true;
}
function saveSubject() {
    const options = { preserveScroll: true, onSuccess: () => { modalOpen.value = false; success.value = editingId.value ? 'Subject details saved.' : 'Subject added to the catalog.'; } };
    if (editingId.value) form.put(`/admin/subjects/${editingId.value}`, options);
    else form.post('/admin/subjects', options);
}
function setStatus(subject: Subject) {
    if (!subject.is_active && !window.confirm(`Restore ${subject.name} to the active subject catalog?`)) return;
    router.patch(`/admin/subjects/${subject.id}/status`, { is_active: !subject.is_active }, {
        preserveScroll: true,
        onSuccess: () => { success.value = subject.is_active ? 'Subject archived.' : 'Subject restored.'; },
    });
}
function typeClass(type: Subject['type']) {
    return type === 'core' ? 'bg-[#e8f5f2] text-[#11796f]' : type === 'elective' ? 'bg-violet-50 text-violet-800' : 'bg-slate-100 text-slate-700';
}
</script>

<template>
    <Head title="Subjects · Eduminio" />
    <SchoolAdminLayout title="Subjects" :school-name="schoolName">
        <header class="mb-6 flex flex-col gap-5 border-b border-[#e2eaf0] pb-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.14em] text-[#168f82]"><BookOpen class="size-4" />Academics</p>
                <h2 class="mt-2 text-3xl font-semibold tracking-tight text-[#17324d]">Subject catalog</h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-[#708496]">Add each subject once, then reuse it across any class and section.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link href="/admin/teaching-assignments" class="inline-flex h-11 items-center gap-2 rounded-xl border border-[#d5e0e8] bg-white px-4 text-sm font-semibold text-[#365168] hover:bg-[#f7fafb]"><UsersRound class="size-4" />Teaching assignments</Link>
                <button type="button" class="inline-flex h-11 items-center gap-2 rounded-xl bg-[#168f82] px-4 text-sm font-semibold text-white shadow-sm hover:bg-[#11796f]" @click="openCreate"><Plus class="size-4" />Add subject</button>
            </div>
        </header>

        <div v-if="success" role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"><Check class="mr-2 inline size-4" />{{ success }}</div>

        <section class="grid gap-3 sm:grid-cols-3">
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><div class="flex items-center gap-3"><span class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><BookOpen class="size-5" /></span><div><p class="text-xs text-[#708496]">Subjects in catalog</p><p class="text-xl font-semibold">{{ summary.total }}</p></div></div></article>
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><div class="flex items-center gap-3"><span class="rounded-xl bg-emerald-50 p-2.5 text-emerald-700"><Check class="size-5" /></span><div><p class="text-xs text-[#708496]">Active subjects</p><p class="text-xl font-semibold">{{ summary.active }}</p></div></div></article>
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><div class="flex items-center gap-3"><span class="rounded-xl bg-violet-50 p-2.5 text-violet-700"><UsersRound class="size-5" /></span><div><p class="text-xs text-[#708496]">Used in assignments</p><p class="text-xl font-semibold">{{ summary.assigned }}</p></div></div></article>
        </section>

        <section class="mt-6 overflow-hidden rounded-2xl border border-[#e2eaf0] bg-white shadow-sm">
            <div class="flex flex-col gap-4 border-b border-[#edf1f4] p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between">
                <div><h3 class="font-semibold text-[#17324d]">All subjects <span class="ml-1 text-sm font-normal text-[#8293a0]">{{ filteredSubjects.length }}</span></h3><p class="mt-1 text-xs text-[#8293a0]">Changes here are available across the school.</p></div>
                <div class="grid gap-2 sm:grid-cols-3">
                    <label class="relative"><span class="sr-only">Search subjects</span><Search class="absolute left-3 top-3 size-4 text-[#8293a0]" /><input v-model="search" type="search" placeholder="Search subjects…" class="h-10 w-full rounded-xl border border-[#d5e0e8] pl-9 pr-3 text-sm outline-none focus:border-[#168f82]"></label>
                    <label><span class="sr-only">Filter subject type</span><select v-model="typeFilter" class="h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm outline-none focus:border-[#168f82]"><option value="all">All types</option><option value="core">Core</option><option value="elective">Elective</option><option value="other">Other</option></select></label>
                    <label><span class="sr-only">Filter subject status</span><select v-model="statusFilter" class="h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm outline-none focus:border-[#168f82]"><option value="active">Active</option><option value="archived">Archived</option><option value="all">All statuses</option></select></label>
                </div>
            </div>
            <div v-if="filteredSubjects.length" class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-[#f7f9fa] text-[10px] font-bold uppercase tracking-wide text-[#8293a0]"><tr><th class="px-5 py-3">Subject</th><th class="px-5 py-3">Code</th><th class="px-5 py-3">Type</th><th class="px-5 py-3">Class assignments</th><th class="px-5 py-3">Status</th><th class="px-5 py-3 text-right">Actions</th></tr></thead>
                    <tbody class="divide-y divide-[#edf1f4]"><tr v-for="subject in filteredSubjects" :key="subject.id" class="hover:bg-[#fbfcfd]"><td class="px-5 py-4"><p class="font-semibold text-[#17324d]">{{ subject.name }}</p><p v-if="subject.description" class="mt-1 max-w-md truncate text-xs text-[#8293a0]">{{ subject.description }}</p></td><td class="px-5 py-4 font-mono text-xs font-semibold text-[#536b7d]">{{ subject.code }}</td><td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-semibold capitalize" :class="typeClass(subject.type)">{{ subject.type }}</span></td><td class="px-5 py-4 text-[#536b7d]">{{ subject.teaching_assignments_count }}</td><td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="subject.is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700'">{{ subject.is_active ? 'Active' : 'Archived' }}</span></td><td class="px-5 py-4"><div class="flex justify-end gap-1"><button type="button" :aria-label="`Edit ${subject.name}`" class="rounded-lg p-2 text-[#536b7d] hover:bg-[#edf5f3] hover:text-[#11796f]" @click="openEdit(subject)"><Pencil class="size-4" /></button><button type="button" :aria-label="`${subject.is_active ? 'Archive' : 'Restore'} ${subject.name}`" :disabled="subject.is_active && subject.teaching_assignments_count > 0" :title="subject.is_active && subject.teaching_assignments_count > 0 ? 'Remove assignments before archiving this subject.' : ''" class="rounded-lg p-2 text-[#708496] hover:bg-amber-50 hover:text-amber-800 disabled:cursor-not-allowed disabled:opacity-30" @click="setStatus(subject)"><Archive class="size-4" /></button></div></td></tr></tbody>
                </table>
            </div>
            <div v-else class="p-10 text-center"><div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#f1f7f6] text-[#168f82]"><BookOpen class="size-6" /></div><h3 class="mt-4 font-semibold text-[#17324d]">{{ subjects.length ? 'No subjects match these filters' : 'Start your subject catalog' }}</h3><p class="mx-auto mt-1 max-w-md text-sm leading-6 text-[#708496]">{{ subjects.length ? 'Try a different search or filter.' : 'Create a subject once and assign it to as many classes and sections as needed.' }}</p><button v-if="!subjects.length" type="button" class="mt-4 rounded-xl bg-[#168f82] px-4 py-2.5 text-sm font-semibold text-white" @click="openCreate">Add first subject</button></div>
        </section>

        <div v-if="modalOpen" class="fixed inset-0 z-[80] flex items-end justify-center bg-[#10283c]/45 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="modalOpen = false">
            <section role="dialog" aria-modal="true" aria-labelledby="subject-form-title" class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-xl sm:rounded-2xl sm:p-6">
                <div class="flex items-start justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">School catalog</p><h3 id="subject-form-title" class="mt-1 text-xl font-semibold text-[#17324d]">{{ editingId ? 'Edit subject' : 'Add subject' }}</h3><p class="mt-1 text-sm text-[#708496]">This subject can be reused in any class and section.</p></div><button type="button" aria-label="Close subject form" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" @click="modalOpen = false"><X class="size-5" /></button></div>
                <form class="mt-5 space-y-4" @submit.prevent="saveSubject">
                    <label class="block text-sm font-medium text-[#365168]">Subject name<input v-model="form.name" required maxlength="100" :class="field" placeholder="Mathematics"><small v-if="form.errors.name" :class="errorClass">{{ form.errors.name }}</small></label>
                    <div class="grid gap-3 sm:grid-cols-2"><label class="text-sm font-medium text-[#365168]">Short code<input v-model="form.code" required maxlength="20" :class="field" placeholder="MATH" @input="codeManuallyEdited = true"><small class="mt-1 block text-xs font-normal text-[#8293a0]">Suggested from the name; you can change it.</small><small v-if="form.errors.code" :class="errorClass">{{ form.errors.code }}</small></label><label class="text-sm font-medium text-[#365168]">Subject type<select v-model="form.type" required :class="field"><option value="core">Core</option><option value="elective">Elective</option><option value="other">Other</option></select><small v-if="form.errors.type" :class="errorClass">{{ form.errors.type }}</small></label></div>
                    <label class="block text-sm font-medium text-[#365168]">Description <span class="font-normal text-[#8293a0]">Optional</span><textarea v-model="form.description" rows="3" maxlength="1000" :class="field" placeholder="A short note about this subject"></textarea><small v-if="form.errors.description" :class="errorClass">{{ form.errors.description }}</small></label>
                    <div class="flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:flex-row sm:justify-end"><button type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9]" @click="modalOpen = false">Cancel</button><button :disabled="form.processing" class="rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60">{{ form.processing ? 'Saving…' : editingId ? 'Save subject' : 'Add subject' }}</button></div>
                </form>
            </section>
        </div>
        <AcademicWorkflowFooter :active-step="2" compact />
    </SchoolAdminLayout>
</template>
