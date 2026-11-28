<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, Check, GraduationCap, Save, Search, Trash2 } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';
import AcademicWorkflowFooter from '@/components/AcademicWorkflowFooter.vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

type Subject = { id: number; name: string; code: string; type: 'core' | 'elective' | 'other' };
type Teacher = { id: number; name: string; employee_number: string; designation: string | null; has_photo: boolean };
type Assignment = { subject_id: number; teacher_id: number | null; subject: Subject; teacher: { id: number; name: string } | null };
type Section = { id: number; class_id: number; class_name: string; class_code: string; name: string; class_teacher_id: number | null; class_teacher_name: string | null; assignments: Assignment[] };
type ClassDiagram = { id: number; name: string; code: string; sections: Section[] };
type AssignmentPayload = { section_id: number; subject_id: number; teacher_id: number | null };
const props = defineProps<{
    schoolName: string;
    academicYears: { id: number; name: string; is_current: boolean }[];
    selectedAcademicYearId: number | null;
    classes: { id: number; name: string; code: string }[];
    selectedClassId: number | 'all' | null;
    sections: Section[];
    classDiagrams: ClassDiagram[];
    subjects: Subject[];
    teachers: Teacher[];
}>();

const selectedYearId = ref(props.selectedAcademicYearId ? String(props.selectedAcademicYearId) : '');
const selectedClass = ref(props.selectedClassId ? String(props.selectedClassId) : '');
const draftSections = ref<Section[]>([]);
const baseline = ref('');
const success = ref('');
const showBy = ref<'class' | 'teacher'>('class');
const teacherSearch = ref('');
const summaryFilter = ref<'all' | 'assigned' | 'missing-subject' | 'missing-class'>('all');
const subjectSelectorValues = ref<Record<string, string>>({});
const dirty = computed(() => JSON.stringify(draftSections.value) !== baseline.value);
const allAssignmentRows = computed(() => draftSections.value.flatMap((section) => section.assignments.map((assignment) => ({ section, assignment }))));
const teacherAssignedCount = computed(() => allAssignmentRows.value.filter(({ assignment }) => assignment.teacher_id !== null).length);
const subjectAssignmentCount = computed(() => allAssignmentRows.value.length);
const unassignedTeacherCount = computed(() => subjectAssignmentCount.value - teacherAssignedCount.value);
const classTeacherCount = computed(() => draftSections.value.filter((section) => section.class_teacher_id !== null).length);
const activeClass = computed(() => props.classes.find((item) => String(item.id) === selectedClass.value));
const sectionsById = computed(() => new Map(draftSections.value.map((section) => [section.id, section])));
const visibleClassDiagrams = computed(() => props.classDiagrams
    .filter((item) => selectedClass.value === 'all' || String(item.id) === selectedClass.value)
    .map((item) => ({ ...item, sections: item.sections
        .map((section) => sectionsById.value.get(section.id) ?? section)
        .map((section) => ({ ...section, assignments: section.assignments.filter((assignment) => summaryFilter.value === 'all' || (summaryFilter.value === 'assigned' ? assignment.teacher_id !== null : summaryFilter.value === 'missing-subject' ? assignment.teacher_id === null : section.class_teacher_id === null)) }))
        .filter((section) => summaryFilter.value === 'all' || (summaryFilter.value === 'assigned' ? section.assignments.length > 0 || section.class_teacher_id !== null : summaryFilter.value === 'missing-subject' ? section.assignments.length > 0 : section.class_teacher_id === null)) })));
const teacherDiagram = computed(() => {
    if (summaryFilter.value !== 'all' && summaryFilter.value !== 'assigned') return [];
    type TeacherConnection = { section: Section; className: string; isClassTeacher: boolean; subjects: Assignment[] };
    const connectionsByTeacher = new Map<number, Map<number, TeacherConnection>>();
    const connectionFor = (teacherId: number, section: Section) => {
        let bySection = connectionsByTeacher.get(teacherId);
        if (!bySection) {
            bySection = new Map<number, TeacherConnection>();
            connectionsByTeacher.set(teacherId, bySection);
        }
        let connection = bySection.get(section.id);
        if (!connection) {
            connection = { section, className: section.class_name || activeClass.value?.name || 'Class', isClassTeacher: false, subjects: [] };
            bySection.set(section.id, connection);
        }
        return connection;
    };
    for (const section of draftSections.value) {
        if (selectedClass.value !== 'all' && String(section.class_id) !== selectedClass.value) continue;
        if (section.class_teacher_id !== null) connectionFor(section.class_teacher_id, section).isClassTeacher = true;
        for (const assignment of section.assignments) {
            if (assignment.teacher_id !== null) connectionFor(assignment.teacher_id, section).subjects.push(assignment);
        }
    }
    const query = teacherSearch.value.trim().toLocaleLowerCase();
    return props.teachers
        .filter((teacher) => !query || `${teacher.name} ${teacher.employee_number} ${teacher.designation ?? ''}`.toLocaleLowerCase().includes(query))
        .map((teacher) => ({ ...teacher, connections: [...(connectionsByTeacher.get(teacher.id)?.values() ?? [])] }))
        .filter((teacher) => teacher.connections.length > 0);
});
const unassignedSections = computed(() => draftSections.value.filter((section) => (selectedClass.value === 'all' || String(section.class_id) === selectedClass.value)
    && (summaryFilter.value === 'missing-subject' ? section.assignments.some((assignment) => assignment.teacher_id === null) : summaryFilter.value === 'missing-class' ? section.class_teacher_id === null : false)));
const teacherMapVisible = computed(() => summaryFilter.value === 'all' || summaryFilter.value === 'assigned');
const UNASSIGNED_TEACHER = '__unassigned__';
function availableSubjectsFor(section: Section) {
    const source = draftSections.value.find((item) => item.id === section.id) ?? section;
    return props.subjects.filter((subject) => !source.assignments.some((assignment) => assignment.subject_id === subject.id));
}
function subjectsForAssignment(section: Section, currentSubjectId: number) {
    const source = draftSections.value.find((item) => item.id === section.id) ?? section;
    return props.subjects.filter((subject) => subject.id === currentSubjectId || !source.assignments.some((assignment) => assignment.subject_id === subject.id));
}
function subjectSelectorKey(sectionId: number, teacherId?: number) {
    return `${teacherId ?? 'class'}:${sectionId}`;
}
function normalizeTeacherId(value: unknown): number | null {
    if (value === null || value === undefined || value === '' || value === UNASSIGNED_TEACHER) return null;
    const id = Number(value);
    return Number.isInteger(id) && id > 0 ? id : null;
}
const form = useForm({ academic_year_id: selectedYearId.value, class_id: selectedClass.value === 'all' ? String(props.classes[0]?.id ?? '') : selectedClass.value, all_classes: false, assignments: [] as AssignmentPayload[], class_teachers: [] as { section_id: number; teacher_id: number | null }[] });
const field = 'h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm font-medium text-[#365168] outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10';

watch(() => props.sections, (sections) => {
    draftSections.value = sections.map((section) => ({ ...section, assignments: section.assignments.map((assignment) => ({ ...assignment })) }));
    baseline.value = JSON.stringify(draftSections.value);
}, { immediate: true });

function updateContext(yearId = selectedYearId.value, classId = selectedClass.value) {
    if (form.processing) return;
    if (dirty.value && !window.confirm('Discard unsaved assignment changes and switch the view?')) return;
    selectedYearId.value = yearId;
    selectedClass.value = classId;
    success.value = '';
    router.get('/admin/teaching-assignments', { academic_year_id: yearId || undefined, class_id: classId || undefined }, { preserveScroll: true, preserveState: true });
}
function setDiagramView(view: 'class' | 'teacher') {
    showBy.value = view;
}
function addSubject(section: Section, subjectId: number, teacherId: number | null = null) {
    const source = draftSections.value.find((item) => item.id === section.id);
    if (!source || source.assignments.some((assignment) => assignment.subject_id === subjectId)) return false;
    const subject = props.subjects.find((item) => item.id === subjectId);
    if (!subject) return false;
    const teacher = props.teachers.find((item) => item.id === teacherId);
    source.assignments.push({ subject_id: subject.id, teacher_id: teacher?.id ?? null, subject, teacher: teacher ? { id: teacher.id, name: teacher.name } : null });
    if (showBy.value === 'class' && summaryFilter.value !== 'all') summaryFilter.value = 'all';
    return true;
}
async function addSubjectToSection(section: Section, value: unknown, teacherId: number | null = null, selectorKey = subjectSelectorKey(section.id)) {
    const subjectId = Number(value);
    if (!Number.isInteger(subjectId) || subjectId < 1) return;
    subjectSelectorValues.value[selectorKey] = String(subjectId);
    addSubject(section, subjectId, teacherId);
    await nextTick();
    subjectSelectorValues.value[selectorKey] = '';
}
function removeSubject(section: Section, subjectId: number) {
    const source = draftSections.value.find((item) => item.id === section.id);
    if (!source) return;
    source.assignments = source.assignments.filter((assignment) => assignment.subject_id !== subjectId);
}
function changeAssignedSubject(section: Section, assignment: Assignment, subjectId: number) {
    const source = draftSections.value.find((item) => item.id === section.id);
    if (!source || source.assignments.some((item) => item !== assignment && item.subject_id === subjectId)) return;
    const subject = props.subjects.find((item) => item.id === subjectId);
    if (!subject || subject.id === assignment.subject_id) return;
    const sourceAssignment = source.assignments.find((item) => item === assignment || item.subject_id === assignment.subject_id);
    if (!sourceAssignment) return;
    sourceAssignment.subject_id = subject.id;
    sourceAssignment.subject = subject;
}
function assignTeacher(assignment: Assignment, teacherId: number | null) {
    const teacher = teacherId === null ? undefined : props.teachers.find((item) => item.id === teacherId);
    assignment.teacher_id = teacher?.id ?? null;
    assignment.teacher = teacher ? { id: teacher.id, name: teacher.name } : null;
}
function assignClassTeacher(section: Section, teacherId: number | null) {
    const source = draftSections.value.find((item) => item.id === section.id);
    if (!source) return;
    const teacher = props.teachers.find((item) => item.id === teacherId);
    source.class_teacher_id = teacher?.id ?? null;
    source.class_teacher_name = teacher?.name ?? null;
}
function saveAssignments() {
    const savedSnapshot = JSON.stringify(draftSections.value);
    form.academic_year_id = selectedYearId.value;
    form.all_classes = selectedClass.value === 'all';
    form.class_id = selectedClass.value === 'all' ? String(props.classes[0]?.id ?? '') : selectedClass.value;
    form.assignments = draftSections.value.flatMap((section) => section.assignments.map((assignment) => ({
        section_id: section.id,
        subject_id: assignment.subject_id,
        teacher_id: assignment.teacher_id,
    })));
    form.class_teachers = draftSections.value.map((section) => ({ section_id: section.id, teacher_id: section.class_teacher_id }));
    form.put('/admin/teaching-assignments', {
        preserveScroll: true,
        onSuccess: () => {
            baseline.value = savedSnapshot;
            success.value = 'Teaching assignments saved.';
        },
    });
}
</script>

<template>
    <Head title="Teaching assignments · Eduminio" />
    <SchoolAdminLayout title="Teaching assignments" :school-name="schoolName">
        <header class="mb-6 flex flex-col gap-5 border-b border-[#e2eaf0] pb-6 xl:flex-row xl:items-end xl:justify-between">
            <div><p class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.14em] text-[#168f82]"><GraduationCap class="size-4" />Academics</p><h2 class="mt-2 text-3xl font-semibold tracking-tight text-[#17324d]">Teaching assignments</h2><p class="mt-2 max-w-2xl text-sm leading-6 text-[#708496]">View each class as a map of its sections, class teachers, subjects, and subject teachers.</p></div>
            <div class="grid gap-2 sm:grid-cols-2"><label class="text-xs font-semibold text-[#536b7d]">Academic year<select :value="selectedYearId" :disabled="!academicYears.length" :class="`${field} mt-1 min-w-48`" @change="updateContext(($event.target as HTMLSelectElement).value, selectedClass)"><option value="" disabled>Select an academic year</option><option v-for="year in academicYears" :key="year.id" :value="String(year.id)">{{ year.name }}{{ year.is_current ? ' · Current' : '' }}</option></select></label><label class="text-xs font-semibold text-[#536b7d]">View class<select :value="selectedClass" :disabled="!classes.length" :class="`${field} mt-1 min-w-48`" @change="updateContext(selectedYearId, ($event.target as HTMLSelectElement).value)"><option value="all">All classes</option><option v-for="item in classes" :key="item.id" :value="String(item.id)">{{ item.name }}</option></select></label></div>
        </header>

        <div v-if="success" role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"><Check class="mr-2 inline size-4" />{{ success }}</div>
        <div v-if="form.errors.assignments" role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ form.errors.assignments }}</div>
        <div v-if="form.errors.class_teachers" role="alert" class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ form.errors.class_teachers }}</div>

        <div v-if="!academicYears.length || !classes.length" class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-950"><strong>Setup needed.</strong> Add an academic year and at least one class with an active section before creating teaching assignments. Existing records are managed from their own setup pages.</div>
        <div v-else-if="!subjects.length" class="mb-5 flex flex-col gap-3 rounded-2xl border border-[#dce6ed] bg-white p-5 sm:flex-row sm:items-center sm:justify-between"><div><h3 class="font-semibold text-[#17324d]">Add subjects to begin</h3><p class="mt-1 text-sm text-[#708496]">Create each subject once in the catalog, then return here to assign it to sections.</p></div><Link href="/admin/subjects" class="inline-flex h-10 items-center justify-center rounded-xl bg-[#168f82] px-4 text-sm font-semibold text-white">Open subject catalog</Link></div>
        <div v-else-if="!teachers.length" class="mb-5 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm leading-6 text-blue-900">No active teacher profiles are available. You can assign subjects now and connect teachers later.</div>

        <template v-if="academicYears.length && classes.length">
            <section class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <button type="button" :aria-pressed="summaryFilter === 'all'" class="rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-[#a9d8cf] hover:shadow-md focus:outline-none focus:ring-2 focus:ring-[#168f82]/30" :class="summaryFilter === 'all' ? 'border-[#168f82] ring-1 ring-[#168f82]/20' : 'border-[#e2eaf0]'" @click="summaryFilter = 'all'"><span class="block text-xs text-[#708496]">Subject placements · {{ selectedClass === 'all' ? 'All classes' : activeClass?.name ?? 'Class' }}</span><span class="mt-1 block text-2xl font-semibold text-[#17324d]">{{ subjectAssignmentCount }}</span></button>
                <button type="button" :aria-pressed="summaryFilter === 'assigned'" class="rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-[#a9d8cf] hover:shadow-md focus:outline-none focus:ring-2 focus:ring-[#168f82]/30" :class="summaryFilter === 'assigned' ? 'border-[#168f82] ring-1 ring-[#168f82]/20' : 'border-[#e2eaf0]'" @click="summaryFilter = 'assigned'"><span class="block text-xs text-[#708496]">Teachers assigned</span><span class="mt-1 block text-2xl font-semibold text-[#11796f]">{{ teacherAssignedCount }}</span></button>
                <button type="button" :aria-pressed="summaryFilter === 'missing-subject'" class="rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-amber-300 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-amber-500/30" :class="summaryFilter === 'missing-subject' ? 'border-amber-500 ring-1 ring-amber-500/20' : 'border-[#e2eaf0]'" @click="summaryFilter = 'missing-subject'"><span class="block text-xs text-[#708496]">Subject teachers missing</span><span class="mt-1 block text-2xl font-semibold text-amber-700">{{ unassignedTeacherCount }}</span></button>
                <button type="button" :aria-pressed="summaryFilter === 'missing-class'" class="rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-500/30" :class="summaryFilter === 'missing-class' ? 'border-indigo-500 ring-1 ring-indigo-500/20' : 'border-[#e2eaf0]'" @click="summaryFilter = 'missing-class'"><span class="block text-xs text-[#708496]">Class teachers</span><span class="mt-1 block text-2xl font-semibold text-indigo-700">{{ classTeacherCount }} <span class="text-sm font-medium text-[#8293a0]">/ {{ draftSections.length }}</span></span><span class="mt-0.5 block text-[10px] text-[#8293a0]">Click to show sections without one</span></button>
            </section>

            <div v-if="!selectedYearId || !selectedClass" class="rounded-2xl border border-dashed border-[#d5e0e8] bg-white p-8 text-center text-sm text-[#708496]">Choose an academic year and class to load its sections.</div>
            <div v-else-if="!draftSections.length" class="rounded-2xl border border-dashed border-[#d5e0e8] bg-white p-8 text-center"><h3 class="font-semibold text-[#17324d]">{{ activeClass?.name }} has no active sections</h3><p class="mt-1 text-sm text-[#708496]">Add sections from Classes & sections, then return here to assign subjects and teachers.</p><Link href="/admin/classes" class="mt-3 inline-flex text-sm font-semibold text-[#11796f] hover:underline">Open Classes & sections</Link></div>
            <div v-else class="space-y-5">
                <section aria-labelledby="assignment-map-title" class="overflow-hidden rounded-2xl border border-[#dce6ed] bg-white shadow-sm">
                    <header class="flex flex-col gap-3 border-b border-[#e8eef2] bg-gradient-to-r from-[#f1f8f7] via-white to-[#f5f7fb] px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div><div class="flex flex-wrap items-center gap-2"><p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#168f82]">Relationship map</p><span class="rounded-full bg-[#eaf5f3] px-2 py-0.5 text-[9px] font-semibold text-[#11796f]">{{ academicYears.find((item) => String(item.id) === selectedYearId)?.name }}</span><span v-if="showBy === 'teacher'" class="rounded-full bg-[#eef2fa] px-2 py-0.5 text-[9px] font-semibold text-[#536b7d]">{{ selectedClass === 'all' ? 'All classes' : activeClass?.name ?? 'Selected class' }}</span></div><h4 id="assignment-map-title" class="mt-1 text-base font-semibold text-[#17324d]">{{ showBy === 'class' ? `${selectedClass === 'all' ? 'All classes' : activeClass?.name ?? 'Class'} teaching structure` : 'Teacher assignment paths' }}</h4><p class="mt-1 text-xs text-[#708496]">{{ showBy === 'class' ? 'Trace each section to its class teacher, subjects, and assigned teachers.' : `Showing teacher assignments for ${selectedClass === 'all' ? 'all classes' : activeClass?.name ?? 'the selected class'}. Use the class filter above to narrow this view.` }}</p></div>
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="inline-flex rounded-xl border border-[#dce6ed] bg-white p-1 shadow-sm" role="group" aria-label="Show assignment diagram by">
                                <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold transition" :class="showBy === 'class' ? 'bg-[#17324d] text-white shadow-sm' : 'text-[#536b7d] hover:bg-[#f5f8fa]'" @click="setDiagramView('class')">Show by class</button>
                                <button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold transition" :class="showBy === 'teacher' ? 'bg-[#17324d] text-white shadow-sm' : 'text-[#536b7d] hover:bg-[#f5f8fa]'" @click="setDiagramView('teacher')">Show by teacher</button>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <label v-if="showBy === 'teacher'" class="relative"><span class="sr-only">Search teachers by name or employee ID</span><Search class="absolute left-3 top-2.5 size-4 text-[#8293a0]"/><input v-model="teacherSearch" type="search" placeholder="Find a teacher…" class="h-9 w-48 rounded-xl border border-[#d5e0e8] bg-white pl-9 pr-3 text-xs outline-none focus:border-[#168f82]"/></label>
                                <div v-if="showBy === 'class'" class="flex flex-wrap gap-2 text-[10px] font-semibold"><span class="rounded-full bg-indigo-50 px-2.5 py-1 text-indigo-800">Class teacher</span><span class="rounded-full bg-violet-50 px-2.5 py-1 text-violet-800">Subject</span><span class="rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-800">Assigned teacher</span></div>
                            </div>
                        </div>
                    </header>
                    <div v-if="showBy === 'class'" class="space-y-7 p-4 sm:p-5">
                        <section v-for="classItem in visibleClassDiagrams" :key="classItem.id" aria-label="Class and section assignment map" class="relative">
                            <div class="mx-auto flex w-fit items-center gap-2.5 rounded-xl border border-[#bde5dd] bg-[#eff9f6] px-4 py-2 shadow-sm"><span class="flex size-8 items-center justify-center rounded-lg bg-white text-[#168f82]"><GraduationCap class="size-4" /></span><div><p class="text-[9px] font-bold uppercase tracking-wide text-[#168f82]">Class</p><p class="text-sm font-semibold text-[#17324d]">{{ classItem.name }} <span class="font-mono text-[10px] text-[#708496]">{{ classItem.code }}</span></p></div></div>
                            <div class="mx-auto h-4 w-px bg-[#c9d8df]"></div>
                            <div class="flex flex-wrap justify-center gap-3">
                                <article v-for="section in classItem.sections" :key="`map-${section.id}`" class="w-full max-w-[320px] rounded-xl border border-[#dce6ed] bg-[#fbfcfd] p-3 transition hover:border-[#b9ded6] hover:shadow-sm">
                                    <div class="mb-2 flex items-center gap-2 rounded-lg border border-[#e5ecf1] bg-white px-2.5 py-2"><span class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-[#17324d] text-[10px] font-bold text-white">{{ section.name }}</span><span class="min-w-0 flex-1"><span class="block text-xs font-semibold text-[#17324d]">Section {{ section.name }}</span><span class="block text-[9px] text-[#8293a0]">{{ section.assignments.length }} subjects</span></span></div>
                                    <div class="mb-2 rounded-lg border border-indigo-100 bg-indigo-50/70 px-2.5 py-2"><span class="mb-1.5 inline-flex rounded-md bg-indigo-100 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-indigo-800">Class teacher</span><Select :model-value="section.class_teacher_id === null ? UNASSIGNED_TEACHER : String(section.class_teacher_id)" @update:model-value="(value) => assignClassTeacher(section, normalizeTeacherId(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Class teacher for ${classItem.name}, section ${section.name}`" class="!h-9 !w-full !rounded-lg !border-indigo-200 !bg-white !text-xs !text-[#365168] !shadow-none focus:!ring-2 focus:!ring-indigo-200"><SelectValue placeholder="Choose a class teacher" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem :value="UNASSIGNED_TEACHER" class="!rounded-lg !py-2 !text-xs text-[#708496] focus:!bg-indigo-50">No class teacher</SelectItem><SelectItem v-for="teacher in teachers" :key="teacher.id" :value="String(teacher.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-indigo-50 focus:!text-indigo-900">{{ teacher.name }}<span v-if="teacher.designation"> · {{ teacher.designation }}</span></SelectItem></SelectContent></Select></div>
                                    <div class="space-y-1.5">
                                        <div v-for="assignment in section.assignments" :key="assignment.subject_id" class="rounded-lg border border-[#e6eaf4] bg-white p-2 transition hover:border-violet-200">
                                            <div class="grid grid-cols-[minmax(0,0.85fr)_14px_minmax(0,1.15fr)_26px] items-end gap-1.5">
                                                <label class="min-w-0"><span class="mb-0.5 inline-flex rounded-md bg-violet-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-violet-800">Subject</span><Select :model-value="String(assignment.subject_id)" @update:model-value="(value) => changeAssignedSubject(section, assignment, Number(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Subject for ${classItem.name}, section ${section.name}`" class="!h-9 !w-full !min-w-0 !rounded-lg !border-violet-200 !bg-violet-50 !px-2 !text-[10px] !font-semibold !text-violet-950 !shadow-none focus:!ring-2 focus:!ring-violet-200"><SelectValue :placeholder="assignment.subject.name" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem v-for="subject in subjectsForAssignment(section, assignment.subject_id)" :key="subject.id" :value="String(subject.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-violet-50 focus:!text-violet-900">{{ subject.name }}<span class="font-mono text-[10px] text-[#708496]"> · {{ subject.code }}</span></SelectItem></SelectContent></Select></label>
                                                <ArrowRight aria-hidden="true" class="mb-2 size-3 text-[#a4b2bc]" />
                                                <label class="min-w-0"><span class="mb-0.5 inline-flex rounded-md bg-teal-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-teal-800">Subject teacher</span><Select :model-value="assignment.teacher_id === null ? UNASSIGNED_TEACHER : String(assignment.teacher_id)" @update:model-value="(value) => assignTeacher(assignment, normalizeTeacherId(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Teacher for ${assignment.subject.name}, ${classItem.name}, section ${section.name}`" class="!h-8 !w-full !min-w-0 !rounded-lg !border-[#c9dedb] !bg-[#f7fbfa] !px-2 !text-[10px] !font-medium !text-[#365168] !shadow-none hover:!border-[#168f82] focus:!ring-2 focus:!ring-[#168f82]/20"><SelectValue placeholder="Choose teacher" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem :value="UNASSIGNED_TEACHER" class="!rounded-lg !py-2 !text-xs text-[#708496] focus:!bg-teal-50">No subject teacher</SelectItem><SelectItem v-for="teacher in teachers" :key="teacher.id" :value="String(teacher.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-teal-50 focus:!text-teal-900">{{ teacher.name }}<span v-if="teacher.designation"> · {{ teacher.designation }}</span></SelectItem></SelectContent></Select></label>
                                                <button type="button" :disabled="form.processing" :aria-label="`Remove ${assignment.subject.name} from ${classItem.name}, section ${section.name}`" :title="`Remove ${assignment.subject.name}`" class="mb-0.5 inline-flex size-7 items-center justify-center rounded-lg text-[#9a5260] transition hover:bg-rose-50 hover:text-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-300 disabled:opacity-40" @click="removeSubject(section, assignment.subject_id)"><Trash2 class="size-3.5" /></button>
                                            </div>
                                        </div>
                                        <p v-if="!section.assignments.length" class="rounded-lg border border-dashed border-[#d5e0e8] bg-white px-2 py-3 text-center text-[10px] text-[#8293a0]">No subjects linked yet.</p>
                                    </div>
                                    <div v-if="availableSubjectsFor(section).length" class="mt-2"><span class="mb-1 inline-flex rounded-md bg-emerald-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-emerald-800">Add a subject</span><Select :model-value="subjectSelectorValues[subjectSelectorKey(section.id)] || undefined" @update:model-value="(value) => addSubjectToSection(section, value, null, subjectSelectorKey(section.id))"><SelectTrigger :disabled="form.processing" :aria-label="`Add subject to ${classItem.name}, section ${section.name}`" class="!h-9 !w-full !rounded-lg !border-dashed !border-[#9bcfc5] !bg-[#f5fbf9] !px-3 !text-[10px] !font-semibold !text-[#11796f] !shadow-none hover:!border-[#168f82] focus:!ring-2 focus:!ring-[#168f82]/15"><SelectValue placeholder="Choose a subject to add…" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem v-for="subject in availableSubjectsFor(section)" :key="subject.id" :value="String(subject.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-emerald-50 focus:!text-emerald-900">{{ subject.name }}<span class="font-mono text-[10px] text-[#708496]"> · {{ subject.code }}</span></SelectItem></SelectContent></Select></div>
                                </article>
                                <p v-if="!classItem.sections.length" class="w-full rounded-xl border border-dashed border-[#d5e0e8] p-5 text-center text-xs text-[#8293a0]">No active sections in this class.</p>
                            </div>
                        </section>
                    </div>
                    <div v-if="showBy === 'teacher'" class="space-y-5 p-3 sm:p-4">
                        <div v-if="!teacherMapVisible" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs leading-5 text-amber-950">This view is filtered to unassigned work. Assign a teacher below; the row will then appear in that teacher’s profile map.</div>
                        <section v-if="teacherMapVisible" class="grid gap-3 lg:grid-cols-2 2xl:grid-cols-3">
                        <article v-for="teacher in teacherDiagram" :key="teacher.id" class="relative flex flex-col items-center rounded-2xl border border-[#dce6ed] bg-gradient-to-b from-[#f8fbfc] to-white p-3">
                            <div class="z-10 flex max-w-full items-center gap-2.5 rounded-full border border-[#cfe1e8] bg-white py-1.5 pl-1.5 pr-4 shadow-sm ring-4 ring-[#f2f7f8]">
                                <img v-if="teacher.has_photo" :src="`/admin/staff/${teacher.id}/photo`" :alt="`${teacher.name} profile`" class="size-10 rounded-full object-cover ring-2 ring-[#e3f2ef]">
                                <span v-else class="flex size-10 items-center justify-center rounded-full bg-[#e8f5f2] text-xs font-bold text-[#11796f] ring-2 ring-[#d8eee8]">{{ teacher.name.split(' ').map((part) => part[0]).slice(0, 2).join('').toUpperCase() }}</span>
                                <span class="min-w-0"><span class="block truncate text-sm font-bold text-[#17324d]">{{ teacher.name }}</span><Link :href="`/admin/staff/${teacher.id}`" class="block truncate font-mono text-[10px] text-[#11796f] underline decoration-[#b9ded6] underline-offset-2 hover:text-[#0e625a]">{{ teacher.employee_number }} · View staff profile</Link><span class="block truncate text-[10px] text-[#708496]">{{ teacher.designation || 'Teacher' }}</span></span>
                            </div>
                            <div class="h-5 w-px bg-[#b8cbd4]"></div>
                            <div class="mb-2 flex w-full items-center justify-between gap-2"><h5 class="text-xs font-bold uppercase tracking-wide text-[#536b7d]">Classes, sections & subjects</h5><span class="rounded-full bg-[#f1f5f7] px-2.5 py-1 text-[10px] font-semibold text-[#536b7d]">{{ teacher.connections.length }} section{{ teacher.connections.length === 1 ? '' : 's' }}</span></div>
                            <div class="w-full space-y-2">
                                <article v-for="connection in teacher.connections" :key="connection.section.id" class="rounded-xl border border-[#e4ebf0] bg-white p-2 transition hover:border-[#bdded7] hover:shadow-sm">
                                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-semibold text-[#17324d]">{{ connection.className }} · Section {{ connection.section.name }}</span><span v-if="connection.isClassTeacher" class="rounded-full bg-indigo-50 px-2 py-1 text-[8px] font-bold text-indigo-800">Class teacher</span></div>
                                    <div class="mb-2 rounded-lg border border-indigo-100 bg-indigo-50/70 px-2 py-1.5"><span class="mb-1 inline-flex rounded-md bg-indigo-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-indigo-800">Class teacher</span><Select :model-value="connection.section.class_teacher_id === null ? UNASSIGNED_TEACHER : String(connection.section.class_teacher_id)" @update:model-value="(value) => assignClassTeacher(connection.section, normalizeTeacherId(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Class teacher for ${connection.className}, section ${connection.section.name}`" class="!h-8 !w-full !rounded-lg !border-indigo-200 !bg-white !px-2 !text-[11px] !text-[#365168] !shadow-none focus:!ring-2 focus:!ring-indigo-200"><SelectValue placeholder="Choose a class teacher" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem :value="UNASSIGNED_TEACHER" class="!rounded-lg !py-2 !text-xs text-[#708496] focus:!bg-indigo-50">No class teacher</SelectItem><SelectItem v-for="candidate in teachers" :key="candidate.id" :value="String(candidate.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-indigo-50 focus:!text-indigo-900">{{ candidate.name }}<span v-if="candidate.designation"> · {{ candidate.designation }}</span></SelectItem></SelectContent></Select></div>
                                    <div v-if="connection.subjects.length" class="space-y-1.5"><div v-for="subject in connection.subjects" :key="subject.subject_id" class="rounded-lg border border-[#e6eaf4] bg-white p-1.5"><div class="grid grid-cols-[minmax(0,0.85fr)_14px_minmax(0,1.15fr)_26px] items-end gap-1"><label class="min-w-0"><span class="mb-0.5 inline-flex rounded-md bg-violet-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-violet-800">Subject</span><Select :model-value="String(subject.subject_id)" @update:model-value="(value) => changeAssignedSubject(connection.section, subject, Number(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Subject for ${connection.className}, section ${connection.section.name}`" class="!h-8 !w-full !min-w-0 !rounded-lg !border-violet-200 !bg-violet-50 !px-2 !text-[10px] !font-semibold !text-violet-950 !shadow-none focus:!ring-2 focus:!ring-violet-200"><SelectValue :placeholder="subject.subject.name" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem v-for="candidate in subjectsForAssignment(connection.section, subject.subject_id)" :key="candidate.id" :value="String(candidate.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-violet-50 focus:!text-violet-900">{{ candidate.name }}<span class="font-mono text-[10px] text-[#708496]"> · {{ candidate.code }}</span></SelectItem></SelectContent></Select></label><ArrowRight aria-hidden="true" class="mb-2 size-3 text-[#a4b2bc]" /><label class="min-w-0"><span class="mb-0.5 inline-flex rounded-md bg-teal-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-teal-800">Subject teacher</span><Select :model-value="subject.teacher_id === null ? UNASSIGNED_TEACHER : String(subject.teacher_id)" @update:model-value="(value) => assignTeacher(subject, normalizeTeacherId(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Teacher for ${subject.subject.name}, ${connection.className}, section ${connection.section.name}`" class="!h-8 !w-full !min-w-0 !rounded-lg !border-[#c9dedb] !bg-[#f7fbfa] !px-2 !text-[10px] !font-medium !text-[#365168] !shadow-none hover:!border-[#168f82] focus:!ring-2 focus:!ring-[#168f82]/20"><SelectValue placeholder="Choose teacher" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem :value="UNASSIGNED_TEACHER" class="!rounded-lg !py-2 !text-xs text-[#708496] focus:!bg-teal-50">No subject teacher</SelectItem><SelectItem v-for="candidate in teachers" :key="candidate.id" :value="String(candidate.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-teal-50 focus:!text-teal-900">{{ candidate.name }}<span v-if="candidate.designation"> · {{ candidate.designation }}</span></SelectItem></SelectContent></Select></label><button type="button" :disabled="form.processing" :aria-label="`Remove ${subject.subject.name} from ${connection.className}, section ${connection.section.name}`" :title="`Remove ${subject.subject.name}`" class="mb-0.5 inline-flex size-7 items-center justify-center rounded-lg text-[#9a5260] transition hover:bg-rose-50 hover:text-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-300 disabled:opacity-40" @click="removeSubject(connection.section, subject.subject_id)"><Trash2 class="size-3.5" /></button></div></div></div>
                                    <p v-else class="text-xs text-[#708496]">Class teacher for this section.</p>
                                    <div v-if="availableSubjectsFor(connection.section).length" class="mt-2"><span class="mb-1 inline-flex rounded-md bg-emerald-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-emerald-800">Add a subject for {{ teacher.name.split(' ')[0] }}</span><Select :model-value="subjectSelectorValues[subjectSelectorKey(connection.section.id, teacher.id)] || undefined" @update:model-value="(value) => addSubjectToSection(connection.section, value, teacher.id, subjectSelectorKey(connection.section.id, teacher.id))"><SelectTrigger :disabled="form.processing" :aria-label="`Add subject to ${connection.className}, section ${connection.section.name}, and assign it to ${teacher.name}`" class="!h-8 !w-full !rounded-lg !border-dashed !border-[#9bcfc5] !bg-[#f5fbf9] !px-2 !text-[10px] !font-semibold !text-[#11796f] !shadow-none hover:!border-[#168f82] focus:!ring-2 focus:!ring-[#168f82]/15"><SelectValue placeholder="Choose a subject to add…" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem v-for="candidate in availableSubjectsFor(connection.section)" :key="candidate.id" :value="String(candidate.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-emerald-50 focus:!text-emerald-900">{{ candidate.name }}<span class="font-mono text-[10px] text-[#708496]"> · {{ candidate.code }}</span></SelectItem></SelectContent></Select></div>
                                </article>
                                <p v-if="!teacher.connections.length" class="rounded-xl border border-dashed border-[#d5e0e8] bg-white p-4 text-center text-xs text-[#8293a0]">No class or subject assignments yet.</p>
                            </div>
                        </article>
                        <div v-if="!teacherDiagram.length" class="rounded-2xl border border-dashed border-[#d5e0e8] p-8 text-center text-sm text-[#708496]">{{ teacherSearch ? 'No teachers match that search. Try a name or employee ID.' : 'No active teacher profiles are available for this school.' }}</div>
                        </section>
                        <section v-if="unassignedSections.length" class="rounded-2xl border border-amber-200 bg-[#fffdfa] p-4 sm:p-5">
                            <header class="mb-3 flex flex-wrap items-center justify-between gap-2"><div><p class="text-[10px] font-bold uppercase tracking-[0.12em] text-amber-700">Needs assignment</p><h5 class="mt-1 text-sm font-semibold text-[#17324d]">Unassigned teaching work</h5></div><span class="rounded-full bg-amber-100 px-2.5 py-1 text-[10px] font-semibold text-amber-900">{{ summaryFilter === 'missing-class' ? unassignedSections.length + ' sections' : unassignedSections.reduce((count, section) => count + section.assignments.filter((assignment) => assignment.teacher_id === null).length, 0) + ' subjects' }}</span></header>
                            <div class="grid gap-3 lg:grid-cols-2">
                                <article v-for="section in unassignedSections" :key="`unassigned-${section.id}`" class="rounded-xl border border-[#eadfca] bg-white p-3">
                                    <h6 class="mb-3 text-xs font-bold text-[#17324d]">{{ section.class_name }} · Section {{ section.name }}</h6>
                                    <div v-if="summaryFilter === 'missing-class'" class="mb-2"><span class="mb-1 inline-flex rounded-md bg-indigo-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-indigo-800">Class teacher · unassigned</span><Select :model-value="UNASSIGNED_TEACHER" @update:model-value="(value) => assignClassTeacher(section, normalizeTeacherId(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Class teacher for ${section.class_name}, section ${section.name}`" class="!h-9 !w-full !rounded-lg !border-indigo-200 !bg-indigo-50/60 !text-xs !text-[#365168] !shadow-none focus:!ring-2 focus:!ring-indigo-200"><SelectValue placeholder="Choose a class teacher" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem :value="UNASSIGNED_TEACHER" class="!rounded-lg !py-2 !text-xs text-[#708496]">No class teacher</SelectItem><SelectItem v-for="candidate in teachers" :key="candidate.id" :value="String(candidate.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-indigo-50 focus:!text-indigo-900">{{ candidate.name }}<span v-if="candidate.designation"> · {{ candidate.designation }}</span></SelectItem></SelectContent></Select></div>
                                    <div v-if="summaryFilter === 'missing-subject'" class="space-y-1.5"><div v-for="assignment in section.assignments.filter((item) => item.teacher_id === null)" :key="assignment.subject_id" class="rounded-lg bg-amber-50/70 p-2"><div class="grid gap-2 sm:grid-cols-2"><label class="min-w-0"><span class="mb-1 inline-flex rounded-md bg-violet-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-violet-800">Subject</span><Select :model-value="String(assignment.subject_id)" @update:model-value="(value) => changeAssignedSubject(section, assignment, Number(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Subject for ${section.class_name}, section ${section.name}`" class="!h-9 !w-full !rounded-lg !border-violet-200 !bg-white !px-2 !text-xs !font-semibold !text-violet-950 !shadow-none"><SelectValue :placeholder="assignment.subject.name" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem v-for="candidate in subjectsForAssignment(section, assignment.subject_id)" :key="candidate.id" :value="String(candidate.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-violet-50 focus:!text-violet-900">{{ candidate.name }}<span class="font-mono text-[10px] text-[#708496]"> · {{ candidate.code }}</span></SelectItem></SelectContent></Select></label><label class="min-w-0"><span class="mb-1 inline-flex rounded-md bg-teal-100 px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-wide text-teal-800">Subject teacher</span><Select :model-value="UNASSIGNED_TEACHER" @update:model-value="(value) => assignTeacher(assignment, normalizeTeacherId(value))"><SelectTrigger :disabled="form.processing" :aria-label="`Assign teacher to ${assignment.subject.name}, ${section.class_name}, section ${section.name}`" class="!h-9 !w-full !rounded-lg !border-amber-200 !bg-white !text-xs !text-[#365168] !shadow-none focus:!ring-2 focus:!ring-amber-200"><SelectValue placeholder="Choose a subject teacher" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem :value="UNASSIGNED_TEACHER" class="!rounded-lg !py-2 !text-xs text-[#708496]">No subject teacher</SelectItem><SelectItem v-for="candidate in teachers" :key="candidate.id" :value="String(candidate.id)" class="!rounded-lg !py-2 !text-xs focus:!bg-teal-50 focus:!text-teal-900">{{ candidate.name }}<span v-if="candidate.designation"> · {{ candidate.designation }}</span></SelectItem></SelectContent></Select></label></div></div></div>
                                </article>
                            </div>
                        </section>
                        <div v-else-if="!teacherMapVisible" class="rounded-xl border border-dashed border-[#d5e0e8] p-7 text-center text-sm text-[#708496]">There are no unassigned rows for this filter.</div>
                    </div>
                </section>

            </div>        </template>

        <footer v-if="draftSections.length && academicYears.length && classes.length" class="sticky bottom-2 z-20 mt-6 rounded-2xl border border-[#dce6ed] bg-white/95 p-2 shadow-[0_12px_40px_-16px_rgba(23,50,77,0.35)] backdrop-blur-md sm:px-3">
            <AcademicWorkflowFooter :active-step="3" :sticky="false" compact class="!mt-0 !border-0 !bg-transparent !p-0 !shadow-none">
                <template #actions>
                    <div class="flex w-full items-center justify-between gap-2 sm:w-auto sm:justify-end">
                        <p class="flex min-w-0 items-center gap-1.5 text-[10px] text-[#536b7d] sm:text-xs"><span class="size-2 shrink-0 rounded-full" :class="dirty ? 'bg-amber-500' : 'bg-emerald-500'"></span><span class="truncate">{{ dirty ? 'Unsaved changes' : 'All changes saved' }}</span></p>
                        <button type="button" :disabled="!dirty || form.processing || !selectedYearId" class="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-[#168f82] px-3 text-xs font-semibold text-white shadow-sm transition hover:bg-[#11796f] disabled:cursor-not-allowed disabled:opacity-45" @click="saveAssignments"><Save class="size-3.5" />{{ form.processing ? 'Saving…' : 'Save' }}</button>
                    </div>
                </template>
            </AcademicWorkflowFooter>
        </footer>
    </SchoolAdminLayout>
</template>

