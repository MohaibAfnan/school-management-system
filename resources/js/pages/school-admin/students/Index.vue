<script setup lang="ts">
import { ref, watch, onBeforeUnmount } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { UserPlus, Search, UsersRound, GraduationCap, CircleAlert, Copy, Check, Eye, Archive } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';

type StudentRow = { id: number; admission_number: string; first_name: string; middle_name: string | null; last_name: string; guardian_name: string | null; guardian_phone: string | null; admission_date: string | null; status: string; school_class: { name: string; code: string } | null; section: { name: string } | null; academic_year: { name: string } | null };
const props = defineProps<{ schoolName: string; students: { data: StudentRow[]; current_page: number; last_page: number; total: number; links: { url: string | null; label: string; active: boolean }[] }; classes: { id: number; name: string; code: string }[]; sections: { id: number; name: string; school_class_id: number; class_name: string }[]; filters: { search?: string; class?: string; section?: string }; generatedCredentials: { rollNumber: string; loginId: string; password: string } | null; notice: string | null }>();
const search = ref(props.filters.search ?? '');
const classId = ref(props.filters.class ?? '');
const sectionId = ref(props.filters.section ?? '');
const copied = ref(false);
const searching = ref(false);
let cancelSearch: (() => void) | undefined;
let timer: ReturnType<typeof setTimeout>;
watch(classId, () => { sectionId.value = ''; });
watch([search, classId, sectionId], () => {
    clearTimeout(timer);
    cancelSearch?.();
    timer = setTimeout(() => router.get('/admin/students', { search: search.value || undefined, class: classId.value || undefined, section: sectionId.value || undefined }, {
        preserveState: true, preserveScroll: true, replace: true, only: ['students', 'filters'],
        onCancelToken: (token) => { cancelSearch = () => token.cancel(); },
        onStart: () => { searching.value = true; },
        onFinish: () => { searching.value = false; },
    }), 250);
});
onBeforeUnmount(() => { clearTimeout(timer); cancelSearch?.(); });
const availableSections = () => props.sections.filter((section) => !classId.value || String(section.school_class_id) === classId.value);
async function copyCredentials(value: string) { await navigator.clipboard.writeText(value); copied.value = true; setTimeout(() => copied.value = false, 1800); }
function archiveStudent(student: StudentRow) { if (window.confirm(`Archive ${student.first_name} ${student.last_name}? Their records will be kept, but their portal access will be disabled.`)) useForm({}).delete(`/admin/students/${student.id}`, { preserveScroll: true }); }
function openStudent(id: number) { router.visit(`/admin/students/${id}`); }
</script>

<template>
    <Head title="Students · Eduminio" />
    <SchoolAdminLayout title="Students" :school-name="schoolName">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div><p class="text-xs font-bold uppercase tracking-[0.14em] text-[#168f82]">People</p><h2 class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">Students</h2><p class="mt-2 text-sm text-[#708496]">Manage student admissions and school records in one place.</p></div>
            <Link href="/admin/students/admit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#168f82] px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[#11796f]"><UserPlus class="size-4" />Admit student</Link>
        </header>
        <div v-if="notice" class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status">{{ notice }}</div>
        <section v-if="generatedCredentials" class="mt-4 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-950" role="alert">
            <div class="flex gap-3"><CircleAlert class="mt-0.5 size-5 shrink-0 text-amber-700" /><div class="min-w-0 flex-1"><h3 class="font-semibold">Copy this one-time password now</h3><p class="mt-1 text-sm">For security, the password is shown once and cannot be retrieved later.</p><div class="mt-3 flex flex-wrap items-center gap-2"><span class="rounded-lg bg-white px-3 py-2 font-mono text-sm">Portal login ID: {{ generatedCredentials.loginId }}</span><span class="rounded-lg bg-white px-3 py-2 font-mono text-sm">Roll number: {{ generatedCredentials.rollNumber }}</span><span class="rounded-lg bg-white px-3 py-2 font-mono text-sm">Password: {{ generatedCredentials.password }}</span><button type="button" class="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm font-semibold hover:bg-amber-100" @click="copyCredentials(`${generatedCredentials.loginId}\n${generatedCredentials.password}`)"><component :is="copied ? Check : Copy" class="size-4" />{{ copied ? 'Copied' : 'Copy login details' }}</button></div></div></div>
        </section>
        <div class="mt-6 grid grid-cols-2 gap-4 sm:max-w-md">
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><div class="flex items-center gap-3"><div class="rounded-xl bg-[#e8f5f2] p-2.5 text-[#168f82]"><UsersRound class="size-5" /></div><div><p class="text-xs text-[#708496]">Enrolled students</p><p class="text-xl font-semibold">{{ students.total }}</p></div></div></article>
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><div class="flex items-center gap-3"><div class="rounded-xl bg-[#edf2fb] p-2.5 text-[#5574a0]"><GraduationCap class="size-5" /></div><div><p class="text-xs text-[#708496]">Classes</p><p class="text-xl font-semibold">{{ classes.length }}</p></div></div></article>
        </div>
        <section class="mt-6 overflow-hidden rounded-2xl border border-[#e2eaf0] bg-white shadow-sm">
            <div class="flex flex-col gap-3 border-b border-[#edf1f4] p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                <div><h3 class="font-semibold">Student directory</h3><p class="mt-1 text-xs text-[#8293a0]" role="status">{{ students.total }} records · {{ searching ? 'Searching…' : 'Updates as you search' }}</p></div>
                <div class="grid gap-2 sm:grid-cols-[minmax(180px,1fr)_150px_150px]">
                    <label class="relative"><span class="sr-only">Search students</span><Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-[#94a3ae]" /><input v-model="search" type="search" placeholder="Name, guardian or roll no." class="h-10 w-full rounded-xl border border-[#dce6ed] pl-9 pr-3 text-sm outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10"></label>
                    <label><span class="sr-only">Filter by class</span><select v-model="classId" class="h-10 w-full rounded-xl border border-[#dce6ed] bg-white px-3 text-sm outline-none focus:border-[#168f82]"><option value="">All classes</option><option v-for="item in classes" :key="item.id" :value="String(item.id)">{{ item.name }}</option></select></label>
                    <label><span class="sr-only">Filter by section</span><select v-model="sectionId" :disabled="!availableSections().length" class="h-10 w-full rounded-xl border border-[#dce6ed] bg-white px-3 text-sm outline-none focus:border-[#168f82] disabled:bg-[#f4f6f7]"><option value="">All sections</option><option v-for="item in availableSections()" :key="item.id" :value="String(item.id)">{{ item.class_name }} · {{ item.name }}</option></select></label>
                </div>
            </div>
            <div v-if="students.data.length" class="overflow-x-auto">
                <table class="w-full min-w-[850px] text-left text-sm">
                    <thead class="bg-[#f8fafb] text-[11px] uppercase tracking-wide text-[#8293a0]"><tr><th class="px-5 py-3 font-semibold">Student</th><th class="px-5 py-3 font-semibold">Roll number</th><th class="px-5 py-3 font-semibold">Class & section</th><th class="px-5 py-3 font-semibold">Guardian</th><th class="px-5 py-3 font-semibold">Admission</th><th class="px-5 py-3 font-semibold">Status</th><th class="px-5 py-3 text-right font-semibold">Actions</th></tr></thead>
                    <tbody class="divide-y divide-[#edf1f4]"><tr v-for="student in students.data" :key="student.id" role="link" tabindex="0" :aria-label="`Open ${student.first_name} ${student.last_name} student profile`" class="cursor-pointer hover:bg-[#fbfcfd] focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-[#168f82]" @click="openStudent(student.id)" @keydown.enter.prevent="openStudent(student.id)"><td class="px-5 py-4"><div class="font-semibold">{{ student.first_name }} {{ student.middle_name ? `${student.middle_name} ` : '' }}{{ student.last_name }}</div><div class="mt-0.5 text-xs text-[#8293a0]">{{ student.academic_year?.name || 'Academic year not set' }}</div></td><td class="px-5 py-4 font-mono text-xs font-semibold text-[#425b70]">{{ student.admission_number }}</td><td class="px-5 py-4">{{ student.school_class?.name || '—' }}<span v-if="student.section" class="text-[#708496]"> · {{ student.section.name }}</span></td><td class="px-5 py-4">{{ student.guardian_name || '—' }}<div class="mt-0.5 text-xs text-[#8293a0]">{{ student.guardian_phone }}</div></td><td class="px-5 py-4 text-[#536b7d]">{{ student.admission_date ? new Date(student.admission_date).toLocaleDateString() : '—' }}</td><td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-semibold capitalize" :class="student.status === 'active' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700'">{{ student.status }}</span></td><td class="px-5 py-4"><div class="flex justify-end gap-1"><button type="button" :aria-label="`View ${student.first_name} profile`" class="rounded-lg p-2 text-[#536b7d] hover:bg-[#edf5f3] hover:text-[#11796f]" @click.stop="openStudent(student.id)"><Eye class="size-4" /></button><button v-if="student.status === 'active'" type="button" :aria-label="`Archive ${student.first_name}`" class="rounded-lg p-2 text-[#708496] hover:bg-red-50 hover:text-red-700" @click.stop="archiveStudent(student)"><Archive class="size-4" /></button></div></td></tr></tbody>
                </table>
            </div>
            <div v-else class="px-6 py-14 text-center"><div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#f1f5f7] text-[#8293a0]"><UsersRound class="size-6" /></div><h3 class="mt-4 font-semibold">{{ search || classId ? 'No students match these filters' : 'No students admitted yet' }}</h3><p class="mt-1 text-sm text-[#708496]">{{ search || classId ? 'Try another search or class.' : 'Add the first student to start building your school directory.' }}</p><Link v-if="!search && !classId" href="/admin/students/admit" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-[#168f82] px-4 py-2.5 text-sm font-semibold text-white"><UserPlus class="size-4" />Admit first student</Link></div>
            <div v-if="students.last_page > 1" class="flex flex-wrap items-center justify-between gap-3 border-t border-[#edf1f4] px-4 py-3"><p class="text-xs text-[#8293a0]">Page {{ students.current_page }} of {{ students.last_page }}</p><div class="flex flex-wrap gap-1"><Link v-for="link in students.links" :key="link.label" :href="link.url || '# '" preserve-scroll class="rounded-lg px-3 py-2 text-xs" :class="link.active ? 'bg-[#17324d] text-white' : link.url ? 'text-[#536b7d] hover:bg-[#f1f5f7]' : 'pointer-events-none text-[#bcc6cd]'" v-html="link.label" /></div></div>
        </section>
    </SchoolAdminLayout>
</template>
