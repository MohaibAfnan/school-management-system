<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, CalendarDays, Check, Clock3, LockKeyhole, Pencil, Plus, Save, Settings2, Sparkles, Target, Trash2, TriangleAlert, UserRound, UsersRound, X, Zap } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';
import TimetableSelect from '@/components/TimetableSelect.vue';

type Year = { id: number; name: string; is_current: boolean };
type SchoolClass = { id: number; name: string; code: string };
type Section = { id: number; class_id: number; class_name: string; class_code: string; name: string };
type Teacher = { id: number; name: string; employee_number: string | null; designation: string | null; has_photo: boolean };
type Assignment = { id: number; section_id: number; subject_id: number; subject: string; subject_code: string | null; teacher_id: number | null; teacher: string | null; teacher_number: string | null; teacher_active: boolean; periods_per_week: number };
type Period = { id: number; label: string; kind: 'lesson' | 'break'; start_time: string; end_time: string; position: number };
type Entry = { id: number; weekday: number; period_id: number; section_id: number; assignment_id: number; is_locked: boolean; period: string; subject: string; subject_code: string | null; teacher_id: number | null; teacher: string | null; class_name: string; class_code: string; section_name: string };
const props = defineProps<{
    schoolName: string; academicYears: Year[]; selectedAcademicYearId: number | null; selectedClassId: number | null;
    selectedSectionId: number | null; selectedTeacherId: number | null; workingDays: number[];
    dayOptions: Record<number, string>; periods: Period[]; classes: SchoolClass[]; sections: Section[];
    teachers: Teacher[]; assignments: Assignment[]; classTeachers: Record<number, string>; entries: Entry[];
}>();
const page = usePage<{ errors: Record<string, string> }>();
const yearId = ref(props.selectedAcademicYearId ? String(props.selectedAcademicYearId) : '');
const classId = ref(props.selectedClassId ? String(props.selectedClassId) : '');
const sectionId = ref(props.selectedSectionId ? String(props.selectedSectionId) : '');
const teacherId = ref(props.selectedTeacherId ? String(props.selectedTeacherId) : '');
const viewMode = ref<'class' | 'teacher'>('class');
const notice = ref('');
const showSettings = ref(false);
const showTargets = ref(false);
const showSlotEditor = ref(false);
const activeYear = computed(() => props.academicYears.find((year) => String(year.id) === yearId.value));
const availableSections = computed(() => props.sections.filter((section) => String(section.class_id) === classId.value));
const selectedSection = computed(() => props.sections.find((section) => String(section.id) === sectionId.value));
const selectedTeacher = computed(() => props.teachers.find((teacher) => String(teacher.id) === teacherId.value));
const selectedSectionNeedsTeachers = computed(() => props.assignments.filter((assignment) => assignment.section_id === Number(sectionId.value) && (!assignment.teacher_id || !assignment.teacher_active)).length);
const workingDayOptions = computed(() => props.workingDays.map((day) => ({ id: day, label: props.dayOptions[day] ?? 'Day ' + day })));
const yearOptions = computed(() => props.academicYears.map((year) => ({ value: String(year.id), label: year.name, description: year.is_current ? 'Current academic year' : 'Academic year' })));
const classOptions = computed(() => props.classes.map((schoolClass) => ({ value: String(schoolClass.id), label: schoolClass.name, description: schoolClass.code })));
const sectionOptions = computed(() => availableSections.value.map((section) => ({ value: String(section.id), label: 'Section ' + section.name, description: section.class_name })));
const teacherOptions = computed(() => props.teachers.map((teacher) => ({ value: String(teacher.id), label: teacher.name, description: [teacher.employee_number, teacher.designation].filter(Boolean).join(' · ') || 'Teacher' })));
const slotSectionOptions = computed(() => props.sections.map((section) => ({ value: section.id, label: section.class_name + ' · Section ' + section.name, description: section.class_code })));
const slotAssignmentOptions = computed(() => slotAssignments.value.map((assignment) => ({ value: assignment.id, label: assignment.subject, description: assignment.teacher || 'Teacher not assigned' })));
const periodKindOptions = [
    { value: 'lesson', label: 'Lesson', description: 'Scheduled teaching period' },
    { value: 'break', label: 'Break', description: 'Reserved break time' },
];
const lessonPeriods = computed(() => props.periods.filter((period) => period.kind === 'lesson'));
const targetsTotal = computed(() => props.assignments.reduce((sum, assignment) => sum + assignment.periods_per_week, 0));
const setupNeeded = computed(() => props.assignments.filter((assignment) => !assignment.teacher_id || !assignment.teacher_active || assignment.periods_per_week < 1).length);
const teacherConflicts = computed(() => {
    const keys = new Set<string>();
    return props.entries.filter((entry) => {
        if (!entry.teacher_id) return false;
        const key = entry.teacher_id + '-' + entry.weekday + '-' + entry.period_id;
        if (keys.has(key)) return true;
        keys.add(key);
        return false;
    }).length;
});
const visibleEntries = computed(() => props.entries.filter((entry) => viewMode.value === 'class'
    ? entry.section_id === Number(sectionId.value) : entry.teacher_id === Number(teacherId.value)));
watch(availableSections, (sections) => {
    if (!sections.some((section) => String(section.id) === sectionId.value)) sectionId.value = sections[0] ? String(sections[0].id) : '';
});
watch(yearId, (value) => {
    if (value) router.get('/admin/timetable', { academic_year_id: value }, { preserveScroll: true, preserveState: true, replace: true });
});
watch(() => props.selectedAcademicYearId, (value) => { yearId.value = value ? String(value) : ''; });
watch(() => props.selectedClassId, (value) => { if (value) classId.value = String(value); });
watch(() => props.selectedSectionId, (value) => { if (value) sectionId.value = String(value); });
watch(() => props.selectedTeacherId, (value) => { if (value) teacherId.value = String(value); });
function entryAt(day: number, period: Period): Entry | undefined { return visibleEntries.value.find((entry) => entry.weekday === day && entry.period_id === period.id); }
function assignmentFor(entry?: Entry) { return props.assignments.find((assignment) => assignment.id === entry?.assignment_id); }
function assignmentsFor(section: number) { return props.assignments.filter((assignment) => assignment.section_id === section && assignment.teacher_id && assignment.teacher_active); }
function setView(mode: 'class' | 'teacher') {
    viewMode.value = mode;
    if (mode === 'teacher' && !teacherId.value && props.teachers[0]) teacherId.value = String(props.teachers[0].id);
}

const slotForm = useForm({ academic_year_id: props.selectedAcademicYearId ?? 0, entry_id: null as number | null, section_id: props.selectedSectionId ?? 0, weekday: 1, period_id: 0, assignment_id: '' as string | number });
const slotAssignments = computed(() => assignmentsFor(Number(slotForm.section_id)).filter((assignment) => viewMode.value !== 'teacher' || assignment.teacher_id === Number(teacherId.value)));
watch(() => slotForm.section_id, () => {
    if (!slotAssignments.value.some((assignment) => assignment.id === Number(slotForm.assignment_id))) slotForm.assignment_id = slotAssignments.value[0]?.id ?? '';
});
function openSlot(day: number, period: Period, entry?: Entry) {
    if (period.kind !== 'lesson' || !activeYear.value) return;
    const teacherAssignment = props.assignments.find((item) => item.teacher_id === Number(teacherId.value));
    const targetSection = entry?.section_id ?? (viewMode.value === 'class' ? Number(sectionId.value) : teacherAssignment?.section_id ?? 0);
    slotForm.clearErrors();
    slotForm.academic_year_id = Number(yearId.value);
    slotForm.entry_id = entry?.id ?? null;
    slotForm.section_id = targetSection || Number(sectionId.value) || props.sections[0]?.id || 0;
    slotForm.weekday = day;
    slotForm.period_id = period.id;
    slotForm.assignment_id = assignmentFor(entry)?.id ?? assignmentsFor(Number(slotForm.section_id))[0]?.id ?? '';
    showSlotEditor.value = true;
}
function saveSlot() {
    slotForm.post('/admin/timetable/entries', { preserveScroll: true, onSuccess: () => { showSlotEditor.value = false; notice.value = 'Lesson saved and protected from automatic draft generation.'; } });
}
function removeSlot(entry: Entry) {
    if (!window.confirm('Remove ' + entry.subject + ' from ' + entry.class_name + ' · ' + entry.section_name + '?')) return;
    router.delete('/admin/timetable/entries/' + entry.id, { preserveScroll: true, onSuccess: () => { notice.value = 'Lesson removed.'; } });
}
const settingsForm = useForm({ academic_year_id: props.selectedAcademicYearId ?? 0, working_days: [...props.workingDays], periods: props.periods.map((period) => ({ ...period })) });
watch(() => props.periods, (periods) => {
    settingsForm.periods = periods.map((period) => ({ ...period }));
    settingsForm.working_days = [...props.workingDays];
}, { deep: true });
function openSettings() {
    settingsForm.clearErrors();
    settingsForm.academic_year_id = Number(yearId.value);
    settingsForm.periods = props.periods.map((period) => ({ ...period }));
    settingsForm.working_days = [...props.workingDays];
    showSettings.value = true;
}
function addPeriod(kind: 'lesson' | 'break') {
    const count = settingsForm.periods.filter((period) => period.kind === kind).length;
    settingsForm.periods.push({ id: 0, label: kind === 'lesson' ? 'Period ' + (count + 1) : 'Break', kind, start_time: '12:20', end_time: '12:40', position: settingsForm.periods.length + 1 });
}
function saveSettings() {
    settingsForm.put('/admin/timetable/settings', { preserveScroll: true, onSuccess: () => { showSettings.value = false; notice.value = 'School days and periods updated.'; } });
}
const targetsForm = useForm({ academic_year_id: props.selectedAcademicYearId ?? 0, targets: props.assignments.map((assignment) => ({ assignment_id: assignment.id, periods_per_week: assignment.periods_per_week })) });
watch(() => props.assignments, (assignments) => {
    targetsForm.targets = assignments.map((assignment) => ({ assignment_id: assignment.id, periods_per_week: assignment.periods_per_week }));
}, { deep: true });
function openTargets() {
    targetsForm.clearErrors();
    targetsForm.academic_year_id = Number(yearId.value);
    targetsForm.targets = props.assignments.map((assignment) => ({ assignment_id: assignment.id, periods_per_week: assignment.periods_per_week }));
    showTargets.value = true;
}
function saveTargets() {
    targetsForm.put('/admin/timetable/targets', { preserveScroll: true, onSuccess: () => { showTargets.value = false; notice.value = 'Weekly lesson targets saved.'; } });
}
const generateForm = useForm({ academic_year_id: props.selectedAcademicYearId ?? 0 });
function generateDraft() {
    if (!window.confirm('Generate a fresh draft? Manually locked lessons stay in place; other generated lessons will be replaced.')) return;
    generateForm.academic_year_id = Number(yearId.value);
    generateForm.post('/admin/timetable/generate', { preserveScroll: true, onSuccess: () => { notice.value = ''; } });
}
const field = 'mt-1 h-11 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#25445d] outline-none transition focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10';
const errorClass = 'mt-1 block text-xs font-medium text-rose-700';
</script>

<template>
    <Head title="Timetable · Eduminio" />
    <SchoolAdminLayout title="Timetable" :school-name="schoolName">
        <section v-if="!academicYears.length" class="mx-auto max-w-2xl rounded-3xl border border-[#dce6ed] bg-white p-8 text-center shadow-sm sm:p-12">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-[#e8f5f2] text-[#168f82]"><CalendarDays class="size-7" /></div>
            <p class="mt-5 text-xs font-bold uppercase tracking-[0.15em] text-[#168f82]">Timetable setup</p><h2 class="mt-2 text-2xl font-semibold tracking-tight text-[#17324d]">Create an academic year first</h2>
            <p class="mx-auto mt-2 max-w-lg text-sm leading-6 text-[#708496]">A schedule belongs to a school year. Set up the year, classes, sections, and teacher assignments; then we can build your weekly timetable around them.</p>
            <Link href="/admin/setup" class="mt-6 inline-flex h-11 items-center gap-2 rounded-xl bg-[#168f82] px-5 text-sm font-semibold text-white hover:bg-[#11796f]">Open academic setup <ArrowRight class="size-4" /></Link>
        </section>
        <template v-else>
            <header class="mb-5 flex flex-col gap-4 border-b border-[#e2eaf0] pb-5 xl:flex-row xl:items-end xl:justify-between">
                <div><div class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.15em] text-[#168f82]"><CalendarDays class="size-4" />Academic operations</div><h2 class="mt-2 text-3xl font-semibold tracking-tight text-[#17324d]">A clearer week for every class.</h2><p class="mt-2 max-w-2xl text-sm leading-6 text-[#708496]">Build a conflict-aware weekly plan from your existing classes, subjects, and teacher assignments.</p></div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="min-w-48"><TimetableSelect v-model="yearId" :options="yearOptions" label="Academic year" placeholder="Choose an academic year" :searchable="true" search-placeholder="Find an academic year…" /></div>
                    <button type="button" class="inline-flex h-11 items-center gap-2 rounded-xl border border-[#d5e0e8] bg-white px-4 text-sm font-semibold text-[#365168] hover:bg-[#f7fafb]" @click="openTargets"><Target class="size-4 text-[#168f82]" />Lesson targets</button>
                    <button type="button" class="inline-flex h-11 items-center gap-2 rounded-xl border border-[#d5e0e8] bg-white px-4 text-sm font-semibold text-[#365168] hover:bg-[#f7fafb]" @click="openSettings"><Settings2 class="size-4" />Days & periods</button>
                </div>
            </header>
            <div v-if="notice" role="status" class="mb-4 flex items-start justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"><span><Check class="mr-2 inline size-4" />{{ notice }}</span><button class="rounded p-1 hover:bg-emerald-100" aria-label="Dismiss notice" @click="notice = ''"><X class="size-4" /></button></div>
            <div v-if="Object.values(page.props.errors ?? {}).length" role="alert" class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"><TriangleAlert class="mr-2 inline size-4" />{{ Object.values(page.props.errors ?? {})[0] }}</div>
            <section class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><p class="text-xs font-medium text-[#8293a0]">Scheduled lessons</p><p class="mt-1 text-2xl font-semibold tracking-tight text-[#17324d]">{{ entries.length }}<span class="ml-2 text-xs font-medium text-[#8293a0]">this week</span></p></article>
                <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><p class="text-xs font-medium text-[#8293a0]">Weekly lesson targets</p><p class="mt-1 text-2xl font-semibold tracking-tight text-[#17324d]">{{ targetsTotal }}<span class="ml-2 text-xs font-medium text-[#8293a0]">periods</span></p></article>
                <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><p class="text-xs font-medium text-[#8293a0]">Needs setup</p><p class="mt-1 text-2xl font-semibold tracking-tight" :class="setupNeeded ? 'text-amber-700' : 'text-emerald-700'">{{ setupNeeded }}<span class="ml-2 text-xs font-medium text-[#8293a0]">subjects or teachers</span></p></article>
                <article class="rounded-2xl border border-[#e2eaf0] bg-white p-4 shadow-sm"><p class="text-xs font-medium text-[#8293a0]">Teacher conflicts</p><p class="mt-1 text-2xl font-semibold tracking-tight" :class="teacherConflicts ? 'text-rose-700' : 'text-emerald-700'">{{ teacherConflicts }}<span class="ml-2 text-xs font-medium text-[#8293a0]">{{ teacherConflicts ? 'to resolve' : 'clear' }}</span></p></article>
            </section>
            <section class="overflow-hidden rounded-2xl border border-[#dce6ed] bg-white shadow-sm">
                <div class="flex flex-col gap-4 border-b border-[#e8eef2] bg-gradient-to-r from-[#f4faf9] via-white to-[#f8f7ff] px-4 py-4 sm:px-5 xl:flex-row xl:items-center xl:justify-between">
                    <div><p class="text-[10px] font-bold uppercase tracking-[0.15em] text-[#168f82]">Weekly schedule map</p><h3 class="mt-1 text-lg font-semibold text-[#17324d]">{{ activeYear?.name }} timetable</h3><p class="mt-1 text-xs text-[#708496]">Select any open lesson slot to add a class. Manual edits stay protected when you regenerate.</p></div>
                    <div class="flex flex-wrap items-center gap-2"><div class="inline-flex rounded-xl border border-[#dce6ed] bg-white p-1"><button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold transition" :class="viewMode === 'class' ? 'bg-[#17324d] text-white shadow-sm' : 'text-[#536b7d] hover:bg-[#f4f7f9]'" @click="setView('class')"><BookOpen class="mr-1 inline size-3.5" />By class</button><button type="button" class="rounded-lg px-3 py-2 text-xs font-semibold transition" :class="viewMode === 'teacher' ? 'bg-[#17324d] text-white shadow-sm' : 'text-[#536b7d] hover:bg-[#f4f7f9]'" @click="setView('teacher')"><UsersRound class="mr-1 inline size-3.5" />By teacher</button></div><button type="button" class="inline-flex h-10 items-center gap-2 rounded-xl bg-[#168f82] px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-[#11796f] disabled:cursor-not-allowed disabled:opacity-50" :disabled="generateForm.processing || !assignments.length || targetsTotal < 1" :title="!assignments.length ? 'Add class subject assignments first' : targetsTotal < 1 ? 'Set weekly lesson targets first' : ''" @click="generateDraft"><Sparkles class="size-4" />{{ generateForm.processing ? 'Building draft…' : 'Generate draft' }}</button></div>
                </div>
                <div class="flex flex-col gap-3 border-b border-[#edf1f4] px-4 py-3 sm:px-5 md:flex-row md:items-end md:justify-between">
                    <div class="flex flex-wrap items-end gap-2"><div v-if="viewMode === 'class'" class="min-w-40"><span class="block text-[11px] font-semibold text-[#708496]">Class</span><span class="mt-1 block"><TimetableSelect v-model="classId" :options="classOptions" label="Class" placeholder="Choose class" :searchable="true" search-placeholder="Search classes…" /></span></div><div v-if="viewMode === 'class'" class="min-w-36"><span class="block text-[11px] font-semibold text-[#708496]">Section</span><span class="mt-1 block"><TimetableSelect v-model="sectionId" :options="sectionOptions" label="Section" placeholder="Choose section" :searchable="true" search-placeholder="Search sections…" /></span></div><div v-else class="min-w-64"><span class="block text-[11px] font-semibold text-[#708496]">Teacher</span><span class="mt-1 block"><TimetableSelect v-model="teacherId" :options="teacherOptions" label="Teacher" placeholder="Search and choose a teacher" :searchable="true" search-placeholder="Type a name, staff ID, or role…" empty-message="No teachers match your search" /></span></div></div>
                    <div v-if="viewMode === 'class' && selectedSection" class="flex flex-wrap items-center gap-2 text-xs text-[#708496]"><span class="flex size-7 items-center justify-center rounded-lg bg-[#e8f5f2] text-[#168f82]"><UserRound class="size-4" /></span><span>Class teacher: <strong :class="classTeachers[selectedSection.id] ? 'font-semibold text-[#365168]' : 'font-semibold text-amber-700'">{{ classTeachers[selectedSection.id] || 'Not assigned' }}</strong></span><Link v-if="!classTeachers[selectedSection.id] || selectedSectionNeedsTeachers" :href="'/admin/teaching-assignments?academic_year_id=' + yearId + '&class_id=' + classId" class="inline-flex items-center gap-1 rounded-lg border border-[#f0d59d] bg-[#fffaf0] px-2.5 py-1.5 font-semibold text-[#986819] transition hover:border-[#e6bf68] hover:bg-[#fff4d9]">{{ !classTeachers[selectedSection.id] ? 'Assign teacher' : selectedSectionNeedsTeachers + ' subjects need teachers' }} <ArrowRight class="size-3.5" /></Link></div><p v-else-if="selectedTeacher" class="flex items-center gap-2 text-xs text-[#708496]"><span class="flex size-7 items-center justify-center rounded-full bg-[#e8f5f2] text-xs font-bold text-[#168f82]">{{ selectedTeacher.name.split(' ').map((part) => part[0]).slice(0, 2).join('') }}</span><strong class="font-semibold text-[#365168]">{{ selectedTeacher.name }}</strong><span>{{ selectedTeacher.designation || 'Teacher' }}</span></p>
                </div>
                <div v-if="!assignments.length" class="px-5 py-12 text-center"><span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#f1f7f6] text-[#168f82]"><BookOpen class="size-6" /></span><h4 class="mt-4 font-semibold text-[#17324d]">No subjects are assigned for this academic year</h4><p class="mx-auto mt-1 max-w-lg text-sm text-[#708496]">Connect subjects and teachers to class sections first; the timetable uses those assignments to prevent scheduling conflicts.</p><Link href="/admin/teaching-assignments" class="mt-4 inline-flex items-center gap-2 rounded-xl border border-[#cfe8e2] px-4 py-2.5 text-sm font-semibold text-[#11796f] hover:bg-[#f1f8f6]">Open teaching assignments <ArrowRight class="size-4" /></Link></div>
                <div v-else-if="!workingDays.length || !lessonPeriods.length" class="px-5 py-12 text-center"><h4 class="font-semibold text-[#17324d]">Choose the school’s active days and lesson periods</h4><p class="mt-1 text-sm text-[#708496]">The timetable map needs at least one school day and one lesson period.</p><button class="mt-4 rounded-xl bg-[#168f82] px-4 py-2.5 text-sm font-semibold text-white" @click="openSettings">Set days & periods</button></div>
                <div v-else class="overflow-x-auto">
                    <table class="w-full min-w-[900px] table-fixed border-separate border-spacing-0 text-left">
                        <thead><tr>
                            <th class="sticky left-0 z-10 w-36 border-b border-r border-[#e8eef2] bg-[#f8fafb] px-4 py-3 text-[10px] font-bold uppercase tracking-wider text-[#536b7d]">Period</th>
                            <th v-for="day in workingDayOptions" :key="day.id" class="border-b border-r border-[#e8eef2] bg-[#f8fafb] px-3 py-3 last:border-r-0"><span class="block text-xs font-bold text-[#17324d]">{{ day.label }}</span><span class="mt-0.5 block text-[10px] font-medium text-[#708496]">{{ activeYear?.name }}</span></th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="period in periods" :key="period.id">
                                <th class="sticky left-0 z-[1] border-b border-r border-[#e3eaf0] px-4 py-3 align-top" :class="period.kind === 'break' ? 'bg-[#f3f6f7]' : 'bg-[#fbfcfd]'">
                                    <span class="block text-xs font-bold" :class="period.kind === 'break' ? 'text-[#536b7d]' : 'text-[#17324d]'">{{ period.label }}</span>
                                    <span class="mt-1 block font-mono text-[10px] font-semibold text-[#536b7d]">{{ period.start_time }} – {{ period.end_time }}</span>
                                </th>
                                <td v-for="day in workingDayOptions" :key="day.id + '-' + period.id" class="h-[104px] border-b border-r border-[#edf1f4] p-2 align-top last:border-r-0" :class="period.kind === 'break' ? 'bg-[#f7f9fa]' : 'bg-white'">
                                    <div v-if="period.kind === 'break'" class="flex h-full items-center justify-center text-[10px] font-bold uppercase tracking-wider text-[#536b7d]"><Clock3 class="mr-1.5 size-3.5" />Break</div>
                                    <template v-else>
                                        <article v-if="entryAt(day.id, period)" class="group relative h-full rounded-xl border border-[#cfe8e2] bg-gradient-to-br from-[#f1faf7] to-white p-2.5 shadow-[0_1px_2px_rgba(23,50,77,0.04)] transition hover:border-[#8ecfc1] hover:shadow-sm">
                                            <span v-if="entryAt(day.id, period)?.is_locked" class="absolute right-2 top-2 text-[#168f82]" title="Manual lesson protected from draft generation"><LockKeyhole class="size-3" /></span>
                                            <p class="truncate pr-5 text-xs font-bold text-[#17324d]">{{ entryAt(day.id, period)?.subject }}</p><p class="mt-1 truncate text-[10px] font-medium text-[#168f82]">{{ entryAt(day.id, period)?.teacher || 'Teacher unassigned' }}</p>
                                            <p v-if="viewMode === 'teacher'" class="mt-1 truncate text-[10px] text-[#708496]">{{ entryAt(day.id, period)?.class_name }} · {{ entryAt(day.id, period)?.section_name }}</p>
                                            <div class="absolute bottom-1.5 right-1.5 flex gap-0.5 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100"><button type="button" class="rounded-md bg-white p-1.5 text-[#536b7d] shadow-sm hover:text-[#11796f]" aria-label="Edit lesson" @click="openSlot(day.id, period, entryAt(day.id, period))"><Pencil class="size-3.5" /></button><button type="button" class="rounded-md bg-white p-1.5 text-[#8f4650] shadow-sm hover:bg-rose-50" aria-label="Remove lesson" @click="removeSlot(entryAt(day.id, period)!)"><Trash2 class="size-3.5" /></button></div>
                                        </article>
                                        <button v-else type="button" class="flex h-full w-full flex-col items-center justify-center rounded-xl border border-dashed border-[#dce6ed] text-[#9aa8b3] transition hover:border-[#8ecfc1] hover:bg-[#f6fbfa] hover:text-[#168f82] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#168f82]/30" :aria-label="'Add lesson on ' + day.label + ', ' + period.label" @click="openSlot(day.id, period)"><Plus class="size-4" /><span class="mt-1 text-[10px] font-medium">Add lesson</span></button>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-col gap-2 border-t border-[#edf1f4] bg-[#fbfcfd] px-4 py-3 text-[11px] text-[#8293a0] sm:flex-row sm:items-center sm:justify-between sm:px-5"><span class="flex items-center gap-2"><span class="size-2 rounded-full bg-[#168f82]"></span>{{ workingDays.length }} school days <span class="text-[#c5d0d8]">·</span> {{ lessonPeriods.length }} lesson periods/day <span class="text-[#c5d0d8]">·</span> {{ visibleEntries.length }} lessons in this view</span><span class="flex items-center gap-1.5"><LockKeyhole class="size-3.5 text-[#168f82]" />Manual lessons stay fixed during draft generation</span></div>
            </section>
            <section class="mt-5 grid gap-4 xl:grid-cols-[1.2fr_0.8fr]"><article class="rounded-2xl border border-[#e2eaf0] bg-white p-5 shadow-sm"><div class="flex items-start gap-3"><span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#e8f5f2] text-[#168f82]"><Zap class="size-5" /></span><div><h3 class="font-semibold text-[#17324d]">Build a balanced first draft</h3><p class="mt-1 max-w-2xl text-sm leading-6 text-[#708496]">Eduminio spreads subjects across the week, prevents section and teacher double-booking, and keeps manual edits in place. If targets exceed available slots, it reports remaining placements for review.</p></div></div><div class="mt-4 flex flex-wrap gap-2"><button type="button" class="inline-flex items-center gap-2 rounded-xl bg-[#17324d] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#244763]" @click="openTargets"><Target class="size-4" />Set weekly lesson targets</button><Link href="/admin/teaching-assignments" class="inline-flex items-center gap-2 rounded-xl border border-[#d5e0e8] px-4 py-2.5 text-sm font-semibold text-[#536b7d] hover:bg-[#f7fafb]">Review teacher assignments <ArrowRight class="size-4" /></Link></div></article><article class="rounded-2xl border border-[#e2eaf0] bg-gradient-to-br from-white to-[#f7fbfa] p-5 shadow-sm"><div class="flex items-center gap-2"><span class="flex size-9 items-center justify-center rounded-xl bg-white text-[#168f82] shadow-sm"><Check class="size-4" /></span><h3 class="font-semibold text-[#17324d]">Schedule checks</h3></div><ul class="mt-4 space-y-2.5 text-xs text-[#536b7d]"><li class="flex items-center gap-2"><Check class="size-4 shrink-0 text-emerald-600" />A teacher cannot teach two classes in the same period.</li><li class="flex items-center gap-2"><Check class="size-4 shrink-0 text-emerald-600" />A section cannot have two lessons in one time slot.</li><li class="flex items-center gap-2"><Check class="size-4 shrink-0 text-emerald-600" />Breaks and non-working days are excluded.</li></ul></article></section>
        </template>

        <div v-if="showSlotEditor" class="fixed inset-0 z-[90] flex items-end justify-center bg-[#10283c]/45 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="showSlotEditor = false">
            <section role="dialog" aria-modal="true" aria-labelledby="slot-title" class="max-h-[90vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-lg sm:rounded-2xl sm:p-6">
                <div class="flex items-start justify-between"><div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">{{ dayOptions[slotForm.weekday] }} · {{ periods.find((item) => item.id === slotForm.period_id)?.label }}</p><h3 id="slot-title" class="mt-1 text-xl font-semibold text-[#17324d]">{{ slotForm.entry_id ? 'Edit lesson' : 'Add a lesson' }}</h3><p class="mt-1 text-sm text-[#708496]">Choose an assigned subject. Teacher and section conflicts are checked before saving.</p></div><button type="button" aria-label="Close" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" @click="showSlotEditor = false"><X class="size-5" /></button></div>
                <form class="mt-5 space-y-4" @submit.prevent="saveSlot">
                    <div><span class="block text-sm font-semibold text-[#365168]">Class section</span><span class="mt-1.5 block"><TimetableSelect v-model="slotForm.section_id" :options="slotSectionOptions" label="Class section" placeholder="Choose a class section" :searchable="true" search-placeholder="Search classes and sections…" /></span></div>
                    <div><span class="block text-sm font-semibold text-[#365168]">Subject and assigned teacher</span><span class="mt-1.5 block"><TimetableSelect v-model="slotForm.assignment_id" :options="slotAssignmentOptions" label="Subject and assigned teacher" placeholder="Choose an assigned subject" :searchable="true" search-placeholder="Search subjects or teachers…" empty-message="No assigned subjects found" :disabled="!slotAssignments.length" /></span><span v-if="!slotAssignments.length" class="mt-2 flex flex-wrap items-center gap-2 text-xs font-medium text-amber-800">This section needs a subject teacher.<Link :href="'/admin/teaching-assignments?academic_year_id=' + yearId + '&class_id=' + classId" class="inline-flex items-center gap-1 font-bold text-[#11796f] underline decoration-[#9ed7cd] underline-offset-2 hover:text-[#0c625a]">Assign a teacher <ArrowRight class="size-3.5" /></Link></span></div>
                    <p v-if="page.props.errors.slot" :class="errorClass">{{ page.props.errors.slot }}</p><p v-if="slotForm.errors.assignment_id" :class="errorClass">{{ slotForm.errors.assignment_id }}</p>
                    <div class="flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:flex-row sm:justify-end"><button type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9]" @click="showSlotEditor = false">Cancel</button><button :disabled="slotForm.processing || !slotForm.assignment_id" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"><Save class="size-4" />{{ slotForm.processing ? 'Saving…' : 'Save lesson' }}</button></div>
                </form>
            </section>
        </div>

        <div v-if="showSettings" class="fixed inset-0 z-[90] flex items-end justify-center bg-[#10283c]/45 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="showSettings = false">
            <section role="dialog" aria-modal="true" aria-labelledby="settings-title" class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-3xl sm:rounded-2xl sm:p-6">
                <div class="flex items-start justify-between"><div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">{{ activeYear?.name }} configuration</p><h3 id="settings-title" class="mt-1 text-xl font-semibold text-[#17324d]">School days & periods</h3><p class="mt-1 text-sm text-[#708496]">Set when lessons and breaks happen; the planner uses this timeline.</p></div><button type="button" aria-label="Close" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" @click="showSettings = false"><X class="size-5" /></button></div>
                <form class="mt-5 space-y-5" @submit.prevent="saveSettings">
                    <fieldset><legend class="text-sm font-semibold text-[#365168]">Working days</legend><div class="mt-2 flex flex-wrap gap-2"><label v-for="(label, key) in dayOptions" :key="key" class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold" :class="settingsForm.working_days.includes(Number(key)) ? 'border-[#9ed7cd] bg-[#eff9f6] text-[#11796f]' : 'border-[#e2eaf0] bg-white text-[#708496]'"><input v-model="settingsForm.working_days" type="checkbox" :value="Number(key)" class="size-3.5 accent-[#168f82]">{{ label }}</label></div><p v-if="settingsForm.errors.working_days" :class="errorClass">{{ settingsForm.errors.working_days }}</p></fieldset>
                    <div><div class="mb-2 flex items-center justify-between gap-2"><h4 class="text-sm font-semibold text-[#365168]">Daily timeline</h4><div class="flex gap-2"><button type="button" class="rounded-lg border border-[#d5e0e8] px-3 py-2 text-xs font-semibold text-[#536b7d] hover:bg-[#f7fafb]" @click="addPeriod('break')"><Plus class="mr-1 inline size-3.5" />Break</button><button type="button" class="rounded-lg border border-[#cfe8e2] bg-[#f4faf8] px-3 py-2 text-xs font-semibold text-[#11796f] hover:bg-[#e8f5f2]" @click="addPeriod('lesson')"><Plus class="mr-1 inline size-3.5" />Lesson</button></div></div>
                        <div class="space-y-2"><div v-for="(period, index) in settingsForm.periods" :key="period.id || 'new-' + index" class="grid items-center gap-2 rounded-xl border border-[#e5ecf1] bg-[#fbfcfd] p-2 sm:grid-cols-[minmax(120px,1fr)_145px_110px_110px_36px]"><input v-model="period.label" required maxlength="40" :aria-label="'Period name ' + (index + 1)" class="h-10 rounded-lg border border-[#d5e0e8] px-3 text-sm text-[#17324d] outline-none focus:border-[#168f82]"><TimetableSelect v-model="period.kind" :options="periodKindOptions" :label="'Type for ' + period.label" placeholder="Choose type" /><input v-model="period.start_time" type="time" :aria-label="'Start time for ' + period.label" class="h-10 rounded-lg border border-[#d5e0e8] bg-white px-2 text-sm font-medium text-[#25445d] outline-none focus:border-[#168f82]"><input v-model="period.end_time" type="time" :aria-label="'End time for ' + period.label" class="h-10 rounded-lg border border-[#d5e0e8] bg-white px-2 text-sm font-medium text-[#25445d] outline-none focus:border-[#168f82]"><button type="button" class="flex size-9 items-center justify-center rounded-lg text-[#9b5961] hover:bg-rose-50" :aria-label="'Remove ' + period.label" @click="settingsForm.periods.splice(index, 1)"><Trash2 class="size-4" /></button></div></div>
                        <p v-if="settingsForm.errors.periods" :class="errorClass">{{ settingsForm.errors.periods }}</p><p class="mt-2 text-xs text-[#8293a0]">Times cannot overlap. Scheduled periods cannot be removed before their lessons are moved.</p>
                    </div>
                    <div class="flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:flex-row sm:justify-end"><button type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182]" @click="showSettings = false">Cancel</button><button :disabled="settingsForm.processing" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"><Save class="size-4" />{{ settingsForm.processing ? 'Saving…' : 'Save timetable setup' }}</button></div>
                </form>
            </section>
        </div>

        <div v-if="showTargets" class="fixed inset-0 z-[90] flex items-end justify-center bg-[#10283c]/45 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="showTargets = false">
            <section role="dialog" aria-modal="true" aria-labelledby="targets-title" class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-2xl sm:rounded-2xl sm:p-6">
                <div class="flex items-start justify-between"><div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">Automation inputs</p><h3 id="targets-title" class="mt-1 text-xl font-semibold text-[#17324d]">Weekly lesson targets</h3><p class="mt-1 text-sm text-[#708496]">Set the number of weekly lessons for each subject in its class section.</p></div><button type="button" aria-label="Close" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" @click="showTargets = false"><X class="size-5" /></button></div>
                <form class="mt-5" @submit.prevent="saveTargets">
                    <div v-if="assignments.length" class="max-h-[55vh] space-y-2 overflow-y-auto pr-1">
                        <div v-for="(assignment, index) in assignments" :key="assignment.id" class="grid grid-cols-[minmax(0,1fr)_105px] items-center gap-3 rounded-xl border border-[#e5ecf1] bg-[#fbfcfd] p-3">
                            <div class="min-w-0"><p class="truncate text-sm font-semibold text-[#365168]">{{ assignment.subject }} <span v-if="assignment.subject_code" class="font-mono text-[10px] text-[#8293a0]">{{ assignment.subject_code }}</span></p><p class="mt-0.5 truncate text-xs text-[#8293a0]">{{ sections.find((section) => section.id === assignment.section_id)?.class_name }} · Section {{ sections.find((section) => section.id === assignment.section_id)?.name }}</p>
                                <div class="mt-1 flex flex-wrap items-center gap-2"><span class="text-xs" :class="assignment.teacher_active ? 'text-[#708496]' : 'font-semibold text-amber-700'">{{ assignment.teacher_active ? assignment.teacher : assignment.teacher ? 'Inactive: ' + assignment.teacher : 'Not assigned' }}</span><Link v-if="!assignment.teacher_active" :href="'/admin/teaching-assignments?academic_year_id=' + yearId + '&class_id=' + (sections.find((section) => section.id === assignment.section_id)?.class_id || classId)" class="inline-flex items-center gap-1 text-[11px] font-bold text-[#11796f] underline decoration-[#9ed7cd] underline-offset-2 hover:text-[#0c625a]">Assign teacher <ArrowRight class="size-3" /></Link></div>
                            </div>
                            <label class="text-[10px] font-semibold uppercase tracking-wide text-[#708496]">Periods / week<input v-model.number="targetsForm.targets[index].periods_per_week" type="number" min="0" max="140" required class="mt-1 h-10 w-full rounded-lg border border-[#d5e0e8] bg-white px-2 text-center text-sm font-bold text-[#17324d] outline-none focus:border-[#168f82]"></label>
                        </div>
                    </div>
                    <div v-else class="rounded-xl bg-[#f8fafb] p-6 text-center text-sm text-[#708496]">Add teaching assignments before setting targets.</div>
                    <p v-if="targetsForm.errors.targets" :class="errorClass">{{ targetsForm.errors.targets }}</p>
                    <div class="mt-4 flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:flex-row sm:justify-end"><button type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182]" @click="showTargets = false">Cancel</button><button :disabled="targetsForm.processing || !assignments.length" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"><Save class="size-4" />{{ targetsForm.processing ? 'Saving…' : 'Save lesson targets' }}</button></div>
                </form>
            </section>
        </div>
    </SchoolAdminLayout>
</template>
