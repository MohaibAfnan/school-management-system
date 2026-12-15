<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeftRight, ArrowRight, CalendarDays, Check, CircleAlert, GraduationCap, History, LoaderCircle, Search, UsersRound, X } from '@lucide/vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';

type Section = { id: number; name: string; capacity: number | null; current_enrolled: number; promotion_enrolled: number };
type SchoolClass = { id: number; name: string; code: string; sections: Section[] };
type AcademicYear = { id: number; name: string; is_current: boolean; start_date: string; end_date: string };
type Student = {
    id: number; admission_number: string; name: string; gender: string | null; photo_url: string | null;
    class_id: number | null; class_name: string | null; section_id: number | null; section_name: string | null;
    academic_year_id: number | null; academic_year_name: string | null; suggested_action: 'promote' | 'graduate' | null;
    suggested_class_id: number | null; suggested_class_name: string | null; suggested_section_id: number | null; suggested_section_name: string | null;
};
type PageData<T> = { data: T[]; current_page: number; last_page: number; total: number; from: number | null; to: number | null; prev_page_url: string | null; next_page_url: string | null };
type Movement = {
    id: number; type: string; effective_date: string; student_id: number; student_name: string; admission_number: string | null; from_roll_number: string | null; to_roll_number: string | null; photo_url: string | null;
    from_year: string | null; to_year: string | null; from_class: string | null; from_section: string | null;
    to_class: string | null; to_section: string | null; destination_school: string | null; reason: string | null; performed_by: string | null;
};
function movementRollLabel(movement: Movement): string {
    if (movement.from_roll_number && movement.to_roll_number && movement.from_roll_number !== movement.to_roll_number) {
        return `${movement.from_roll_number} → ${movement.to_roll_number}`;
    }

    return movement.from_roll_number ?? movement.admission_number ?? 'Student record unavailable';
}
type Tab = 'promotion' | 'transfer' | 'history';
type Disposition = 'promote' | 'repeat' | 'graduate';

const props = defineProps<{
    schoolName: string;
    academicYears: AcademicYear[];
    selectedFromYearId: number | null;
    selectedToYearId: number | null;
    classes: SchoolClass[];
    students: PageData<Student>;
    movements: PageData<Movement>;
    activeCount: number;
    filters: { tab: Tab; class_id: number | null; section_id: number | null; search: string; movement_type: string };
}>();

const page = usePage();
const filterSelectTrigger = '!h-10 !w-full !rounded-xl !border-[#dce6ed] !bg-white !px-3 !text-sm !font-medium !text-[#365168] !shadow-none hover:!border-[#b8cbd7] focus:!ring-2 focus:!ring-[#168f82]/15';
const filterSelectContent = '!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl';
const filterSelectItem = '!rounded-lg !py-2 text-sm focus:!bg-[#e8f5f2] focus:!text-[#11796f]';
const activeTab = ref<Tab>(props.filters.tab);
const fromYearId = ref(props.selectedFromYearId ? String(props.selectedFromYearId) : '');
const toYearId = ref(props.selectedToYearId ? String(props.selectedToYearId) : '');
const classFilter = ref(props.filters.class_id ? String(props.filters.class_id) : '');
const sectionFilter = ref(props.filters.section_id ? String(props.filters.section_id) : '');
const search = ref(props.filters.search);
const movementFilter = ref(props.filters.movement_type);
const failedMovementPhotos = ref<number[]>([]);
const transferMode = ref<'internal' | 'outgoing'>('internal');
const targetClassId = ref('');
const targetSectionId = ref('');
const effectiveDate = ref(new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10));
const destinationSchool = ref('');
const reason = ref('');
const selectedIds = ref<number[]>([]);
const dispositions = ref<Record<number, Disposition>>({});
const sectionOverrides = ref<Record<number, string>>({});
const reviewAction = ref<'promotion' | 'internal' | 'outgoing' | null>(null);
const filtering = ref(false);
let filterTimer: ReturnType<typeof setTimeout>;
let syncingFromServer = false;
const submitting = computed(() => promotionForm.processing || transferForm.processing || outgoingForm.processing);
const successMessage = computed(() => (page.props.flash as { success?: string } | undefined)?.success ?? '');
const hasYears = computed(() => props.academicYears.length > 0);
const targetYear = computed(() => props.academicYears.find((year) => String(year.id) === toYearId.value));
const sourceYear = computed(() => props.academicYears.find((year) => String(year.id) === fromYearId.value));
const selectedStudents = computed(() => props.students.data.filter((student) => selectedIds.value.includes(student.id)));
const allVisibleSelected = computed(() => props.students.data.length > 0 && props.students.data.every((student) => selectedIds.value.includes(student.id)));
const filteredSections = computed(() => props.classes.flatMap((item) => item.sections.map((section) => ({ ...section, class_id: item.id, class_name: item.name })))
    .filter((section) => !classFilter.value || String(section.class_id) === classFilter.value));
const targetSections = computed(() => props.classes.find((item) => String(item.id) === targetClassId.value)?.sections ?? []);
const hasMissingDestinationSection = computed(() => selectedStudents.value.some((student) => actionFor(student) !== 'graduate' && !sectionFor(student)));
const promotionCapacityIssues = computed(() => {
    if (!targetYear.value) return [] as string[];
    const planned = new Map<number, { section: Section; className: string; incoming: number }>();
    for (const student of selectedStudents.value) {
        if (actionFor(student) === 'graduate') continue;
        const target = destinationClassFor(student);
        const sectionId = sectionFor(student);
        const section = target?.sections.find((item) => item.id === sectionId);
        if (!target || !section) continue;
        const current = planned.get(section.id) ?? { section, className: target.name, incoming: 0 };
        current.incoming += 1;
        planned.set(section.id, current);
    }
    return [...planned.values()].flatMap(({ section, className, incoming }) => {
        if (section.capacity === null || section.promotion_enrolled + incoming <= section.capacity) return [];
        const seats = Math.max(0, section.capacity - section.promotion_enrolled);
        return [`${className} · Section ${section.name} has ${seats} seat(s) available, but ${incoming} selected student(s) are assigned there.`];
    });
});
const transferDestinationSection = computed(() => targetSections.value.find((section) => String(section.id) === targetSectionId.value));
const transferAlreadyInDestination = computed(() => selectedStudents.value.some((student) =>
    student.class_id === Number(targetClassId.value) && student.section_id === Number(targetSectionId.value)));
const transferIncomingCount = computed(() => selectedStudents.value.filter((student) =>
    student.class_id !== Number(targetClassId.value) || student.section_id !== Number(targetSectionId.value)).length);
const transferCapacityIssue = computed(() => {
    const section = transferDestinationSection.value;
    if (transferMode.value !== 'internal' || !section || section.capacity === null) return '';
    const seats = Math.max(0, section.capacity - section.current_enrolled);
    return transferIncomingCount.value > seats
        ? `Section ${section.name} has ${seats} seat(s) available, but ${transferIncomingCount.value} selected student(s) would move into it.`
        : '';
});
const actionCounts = computed(() => selectedStudents.value.reduce((counts, student) => {
    counts[actionFor(student)] += 1;
    return counts;
}, { promote: 0, repeat: 0, graduate: 0 }));
const pageError = computed(() => [
    ...Object.values(promotionForm.errors),
    ...Object.values(transferForm.errors),
    ...Object.values(outgoingForm.errors),
].find(Boolean) ?? '');

const promotionForm = useForm({
    from_academic_year_id: props.selectedFromYearId ?? '',
    to_academic_year_id: props.selectedToYearId ?? '',
    effective_date: effectiveDate.value,
    reason: '',
    students: [] as { student_id: number; action: Disposition; to_section_id: number | null }[],
});
const transferForm = useForm({
    academic_year_id: props.selectedFromYearId ?? '',
    student_ids: [] as number[],
    to_school_class_id: '',
    to_school_class_section_id: '',
    effective_date: effectiveDate.value,
    reason: '',
});
const outgoingForm = useForm({
    academic_year_id: props.selectedFromYearId ?? '',
    student_ids: [] as number[],
    effective_date: effectiveDate.value,
    destination_school: '',
    reason: '',
});

watch(() => props.filters, (filters) => {
    syncingFromServer = true;
    activeTab.value = filters.tab;
    classFilter.value = filters.class_id ? String(filters.class_id) : '';
    sectionFilter.value = filters.section_id ? String(filters.section_id) : '';
    search.value = filters.search;
    movementFilter.value = filters.movement_type;
    queueMicrotask(() => { syncingFromServer = false; });
}, { deep: true, flush: 'sync' });
watch(() => [props.selectedFromYearId, props.selectedToYearId], ([from, to]) => {
    syncingFromServer = true;
    fromYearId.value = from ? String(from) : '';
    toYearId.value = to ? String(to) : '';
    promotionForm.from_academic_year_id = from ?? '';
    promotionForm.to_academic_year_id = to ?? '';
    transferForm.academic_year_id = from ?? '';
    queueMicrotask(() => { syncingFromServer = false; });
}, { flush: 'sync' });
watch([fromYearId, toYearId, classFilter, sectionFilter, search, movementFilter], () => {
    if (syncingFromServer) return;
    clearTimeout(filterTimer);
    filterTimer = setTimeout(applyFilters, 250);
}, { flush: 'sync' });
watch(() => props.students.data, () => {
    selectedIds.value = [];
    dispositions.value = {};
    sectionOverrides.value = {};
});
watch(targetClassId, (value) => {
    if (!targetSections.value.some((section) => String(section.id) === targetSectionId.value)) {
        const sectionWithRoom = targetSections.value.find((section) => section.capacity === null || section.current_enrolled < section.capacity);
        targetSectionId.value = value ? String(sectionWithRoom?.id ?? targetSections.value[0]?.id ?? '') : '';
    }
});

function applyFilters() {
    clearTimeout(filterTimer);
    filtering.value = true;
    router.get('/admin/transfers', {
        tab: activeTab.value,
        from_year: fromYearId.value || undefined,
        to_year: activeTab.value === 'promotion' ? (toYearId.value || undefined) : undefined,
        class_id: classFilter.value || undefined,
        section_id: sectionFilter.value || undefined,
        search: search.value || undefined,
        movement_type: activeTab.value === 'history' ? (movementFilter.value || undefined) : undefined,
    }, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
        only: ['students', 'movements', 'activeCount', 'classes', 'selectedFromYearId', 'selectedToYearId', 'filters', 'flash'],
        onFinish: () => { filtering.value = false; },
    });
}
function changeTab(tab: Tab) {
    activeTab.value = tab;
    selectedIds.value = [];
    applyFilters();
}
function selectFromYear(value: string) {
    fromYearId.value = value;
    const source = props.academicYears.find((year) => String(year.id) === value);
    const next = source ? props.academicYears.find((year) => year.start_date > source.start_date) : undefined;
    toYearId.value = next ? String(next.id) : '';
}
function setClassFilter(value: unknown) {
    classFilter.value = value === 'all' ? '' : String(value);
    sectionFilter.value = '';
}
function setSectionFilter(value: unknown) {
    sectionFilter.value = value === 'all' ? '' : String(value);
}
function setMovementFilter(value: unknown) {
    movementFilter.value = value === 'all' ? '' : String(value);
}
function handleMovementPhotoError(movementId: number) {
    if (!failedMovementPhotos.value.includes(movementId)) failedMovementPhotos.value.push(movementId);
}
function studentInitials(name: string): string {
    return name.trim().split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || 'ST';
}
function toggleStudent(id: number) {
    selectedIds.value = selectedIds.value.includes(id) ? selectedIds.value.filter((selected) => selected !== id) : [...selectedIds.value, id];
}
function toggleVisibleStudents() {
    selectedIds.value = allVisibleSelected.value ? selectedIds.value.filter((id) => !props.students.data.some((student) => student.id === id))
        : [...new Set([...selectedIds.value, ...props.students.data.map((student) => student.id)])];
}
function actionFor(student: Student): Disposition {
    return dispositions.value[student.id] ?? student.suggested_action ?? 'graduate';
}
function setAction(student: Student, action: Disposition) {
    dispositions.value[student.id] = action;
    sectionOverrides.value[student.id] = '';
}
function destinationClassFor(student: Student) {
    const action = actionFor(student);
    const id = action === 'promote' ? student.suggested_class_id : action === 'repeat' ? student.class_id : null;
    return props.classes.find((item) => item.id === id) ?? null;
}
function defaultSectionFor(student: Student): number | null {
    const target = destinationClassFor(student);
    if (!target) return null;
    const preferredId = actionFor(student) === 'promote' ? student.suggested_section_id : null;
    const preferred = target.sections.find((section) => section.id === preferredId)
        ?? target.sections.find((section) => section.name === student.section_name);
    const hasRoom = (section: Section) => section.capacity === null || section.promotion_enrolled < section.capacity;
    return (preferred && hasRoom(preferred) ? preferred : null)?.id
        ?? target.sections.find(hasRoom)?.id
        ?? preferred?.id
        ?? target.sections[0]?.id
        ?? null;
}
function sectionFor(student: Student): number | null {
    return Number(sectionOverrides.value[student.id]) || defaultSectionFor(student);
}
function reviewPromotion() {
    if (!selectedStudents.value.length || !sourceYear.value || !targetYear.value || hasMissingDestinationSection.value || promotionCapacityIssues.value.length) return;
    promotionForm.from_academic_year_id = sourceYear.value.id;
    promotionForm.to_academic_year_id = targetYear.value.id;
    promotionForm.effective_date = effectiveDate.value;
    promotionForm.reason = reason.value;
    promotionForm.students = selectedStudents.value.map((student) => ({
        student_id: student.id,
        action: actionFor(student),
        to_section_id: actionFor(student) === 'graduate' ? null : sectionFor(student),
    }));
    reviewAction.value = 'promotion';
}
function reviewTransfer() {
    if (!selectedIds.value.length || !sourceYear.value) return;
    if (transferMode.value === 'internal') {
        if (transferCapacityIssue.value || transferAlreadyInDestination.value) return;
        transferForm.academic_year_id = sourceYear.value.id;
        transferForm.student_ids = [...selectedIds.value];
        transferForm.to_school_class_id = targetClassId.value;
        transferForm.to_school_class_section_id = targetSectionId.value;
        transferForm.effective_date = effectiveDate.value;
        transferForm.reason = reason.value;
        reviewAction.value = 'internal';
    } else {
        outgoingForm.academic_year_id = sourceYear.value.id;
        outgoingForm.student_ids = [...selectedIds.value];
        outgoingForm.effective_date = effectiveDate.value;
        outgoingForm.destination_school = destinationSchool.value;
        outgoingForm.reason = reason.value;
        reviewAction.value = 'outgoing';
    }
}
function submitReviewedAction() {
    if (reviewAction.value === 'promotion') {
        promotionForm.post('/admin/transfers/promote', { preserveScroll: true, onSuccess: closeReview });
    } else if (reviewAction.value === 'internal') {
        transferForm.post('/admin/transfers/within-school', { preserveScroll: true, onSuccess: closeReview });
    } else if (reviewAction.value === 'outgoing') {
        outgoingForm.post('/admin/transfers/transfer-out', { preserveScroll: true, onSuccess: closeReview });
    }
}
function closeReview() {
    reviewAction.value = null;
    selectedIds.value = [];
    promotionForm.clearErrors();
    transferForm.clearErrors();
    outgoingForm.clearErrors();
}
function movementLabel(type: string) {
    return ({ promotion: 'Promoted', repeat: 'Repeated year', graduation: 'Graduated', internal_transfer: 'Internal transfer', transfer_out: 'Transferred out' } as Record<string, string>)[type] ?? 'Placement update';
}
function movementTone(type: string) {
    if (type === 'promotion') return 'bg-emerald-50 text-emerald-800';
    if (type === 'graduation') return 'bg-violet-50 text-violet-800';
    if (type === 'transfer_out') return 'bg-amber-50 text-amber-800';
    if (type === 'repeat') return 'bg-blue-50 text-blue-800';
    return 'bg-slate-100 text-slate-700';
}
</script>

<template>
    <Head title="Promotion & transfers · Eduminio" />
    <SchoolAdminLayout title="Promotion & transfers" :school-name="schoolName">
        <main class="mx-auto max-w-[1440px] pb-28">
            <header class="mb-6 flex flex-col gap-4 border-b border-[#e2eaf0] pb-5 xl:flex-row xl:items-end xl:justify-between">
                <div><p class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.14em] text-[#168f82]"><ArrowLeftRight class="size-4" />People operations</p><h1 class="mt-2 text-3xl font-semibold tracking-tight text-[#17324d]">Promotion & transfers</h1><p class="mt-2 max-w-2xl text-sm leading-6 text-[#708496]">Move students into the next school year, change sections, or record a transfer out while keeping their school history connected.</p></div>
                <div class="flex flex-wrap items-center gap-2 text-xs text-[#536b7d]"><span class="inline-flex items-center gap-1.5 rounded-full border border-[#dce6ed] bg-white px-3 py-2"><span class="size-2 rounded-full bg-emerald-500"></span>Original roll numbers stay with the student</span><span class="inline-flex items-center gap-1.5 rounded-full border border-[#dce6ed] bg-white px-3 py-2"><History class="size-3.5" />Every move is recorded</span></div>
            </header>

            <div v-if="successMessage" role="status" class="mb-5 flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900"><Check class="mt-0.5 size-4 shrink-0" />{{ successMessage }}</div>
            <div v-if="pageError" role="alert" class="mb-5 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"><CircleAlert class="mt-0.5 size-4 shrink-0" />{{ pageError }}</div>

            <section class="mb-5 grid gap-3 sm:grid-cols-3">
                <article class="rounded-2xl border border-[#dce6ed] bg-white p-4 shadow-sm"><div class="flex items-center justify-between"><p class="text-xs text-[#708496]">Active students · {{ sourceYear?.name ?? 'All years' }}</p><UsersRound class="size-4 text-[#168f82]" /></div><p class="mt-2 text-2xl font-semibold text-[#17324d]">{{ activeCount }}</p><p class="mt-0.5 text-xs text-[#8293a0]">In the selected academic year</p></article>
                <article class="rounded-2xl border border-[#dce6ed] bg-white p-4 shadow-sm"><div class="flex items-center justify-between"><p class="text-xs text-[#708496]">Selected on this page</p><Check class="size-4 text-indigo-600" /></div><p class="mt-2 text-2xl font-semibold text-indigo-700">{{ selectedIds.length }}</p><p class="mt-0.5 text-xs text-[#8293a0]">Select up to 25 students at a time</p></article>
                <article class="rounded-2xl border border-[#dce6ed] bg-gradient-to-br from-[#f0faf7] to-white p-4 shadow-sm"><div class="flex items-center justify-between"><p class="text-xs text-[#708496]">Next academic year</p><CalendarDays class="size-4 text-[#168f82]" /></div><p class="mt-2 text-xl font-semibold text-[#17324d]">{{ targetYear?.name ?? 'Not set up' }}</p><p class="mt-0.5 text-xs text-[#8293a0]">Choose an existing year for rollover</p></article>
            </section>

            <nav class="mb-5 flex flex-wrap gap-2 rounded-2xl border border-[#dce6ed] bg-white p-2 shadow-sm" aria-label="Student movement sections">
                <button type="button" class="inline-flex h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold transition" :class="activeTab === 'promotion' ? 'bg-[#17324d] text-white shadow-sm' : 'text-[#536b7d] hover:bg-[#f3f7f9]'" @click="changeTab('promotion')"><GraduationCap class="size-4" />Promote students</button>
                <button type="button" class="inline-flex h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold transition" :class="activeTab === 'transfer' ? 'bg-[#17324d] text-white shadow-sm' : 'text-[#536b7d] hover:bg-[#f3f7f9]'" @click="changeTab('transfer')"><ArrowLeftRight class="size-4" />Transfer students</button>
                <button type="button" class="inline-flex h-10 items-center gap-2 rounded-xl px-4 text-sm font-semibold transition" :class="activeTab === 'history' ? 'bg-[#17324d] text-white shadow-sm' : 'text-[#536b7d] hover:bg-[#f3f7f9]'" @click="changeTab('history')"><History class="size-4" />Movement history</button>
            </nav>

            <section v-if="!hasYears" class="mb-5 flex flex-col gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-5 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="font-semibold text-amber-950">Set up an academic year first</h2><p class="mt-1 text-sm leading-6 text-amber-900">Student placement changes need an existing source year. Promotion also needs the next year set up.</p></div><Link href="/admin/setup" class="inline-flex h-10 shrink-0 items-center justify-center rounded-xl bg-[#17324d] px-4 text-sm font-semibold text-white">Open academic setup</Link></section>

            <section v-if="activeTab !== 'history' && hasYears" class="mb-5 rounded-2xl border border-[#dce6ed] bg-white p-4 shadow-sm">
                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <label class="text-xs font-semibold text-[#536b7d]">Current academic year<Select :model-value="fromYearId" @update:model-value="selectFromYear(String($event))"><SelectTrigger :class="filterSelectTrigger" class="mt-1"><SelectValue placeholder="Choose an academic year" /></SelectTrigger><SelectContent :class="filterSelectContent"><SelectItem v-for="year in academicYears" :key="year.id" :value="String(year.id)" :class="filterSelectItem">{{ year.name }}<span v-if="year.is_current" class="ml-1 text-[10px] text-[#168f82]">· Current</span></SelectItem></SelectContent></Select></label>
                    <label v-if="activeTab === 'promotion'" class="text-xs font-semibold text-[#536b7d]">Promote into<Select :model-value="toYearId || 'none'" @update:model-value="toYearId = $event === 'none' ? '' : String($event)"><SelectTrigger :class="filterSelectTrigger" class="mt-1"><SelectValue placeholder="Choose the next year" /></SelectTrigger><SelectContent :class="filterSelectContent"><SelectItem value="none" disabled :class="filterSelectItem">Choose the next year</SelectItem><SelectItem v-for="year in academicYears.filter((item) => !sourceYear || item.start_date > sourceYear.start_date)" :key="year.id" :value="String(year.id)" :class="filterSelectItem">{{ year.name }}</SelectItem></SelectContent></Select></label>
                    <label class="text-xs font-semibold text-[#536b7d]">Class<Select :model-value="classFilter || 'all'" @update:model-value="setClassFilter"><SelectTrigger :class="filterSelectTrigger" class="mt-1"><SelectValue placeholder="All classes" /></SelectTrigger><SelectContent :class="filterSelectContent"><SelectItem value="all" :class="filterSelectItem">All classes</SelectItem><SelectItem v-for="item in classes" :key="item.id" :value="String(item.id)" :class="filterSelectItem">{{ item.name }}</SelectItem></SelectContent></Select></label>
                    <label class="text-xs font-semibold text-[#536b7d]">Section<Select :model-value="sectionFilter || 'all'" @update:model-value="setSectionFilter"><SelectTrigger :class="filterSelectTrigger" class="mt-1"><SelectValue placeholder="All sections" /></SelectTrigger><SelectContent :class="filterSelectContent"><SelectItem value="all" :class="filterSelectItem">All sections</SelectItem><SelectItem v-for="section in filteredSections" :key="section.id" :value="String(section.id)" :class="filterSelectItem">{{ section.class_name }} · Section {{ section.name }}</SelectItem></SelectContent></Select></label>
                    <label class="relative text-xs font-semibold text-[#536b7d] md:col-span-2 xl:col-span-4">Find a student<span class="sr-only"> by name, roll number, or guardian</span><Search class="absolute left-3 top-[2.15rem] size-4 text-[#8293a0]" /><input v-model="search" type="search" placeholder="Name, guardian, or roll number" class="mt-1 h-10 w-full rounded-xl border border-[#dce6ed] bg-white pl-9 pr-10 text-sm text-[#17324d] outline-none transition placeholder:text-[#9aa8b3] hover:border-[#b8cbd7] focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10" @keydown.enter.prevent="applyFilters"><button v-if="search" type="button" aria-label="Clear student search" class="absolute right-2 top-[2rem] rounded-lg p-1.5 text-[#8293a0] hover:bg-[#f1f5f7] hover:text-[#365168]" @click="search = ''"><X class="size-4" /></button></label>
                </div>
                <div class="mt-3 flex min-h-5 items-center justify-between gap-3 border-t border-[#edf1f4] pt-3 text-xs text-[#8293a0]"><span>{{ students.total }} students match these filters. Results update as you type or choose a filter.</span><span v-if="filtering" role="status" class="inline-flex shrink-0 items-center gap-1.5 font-medium text-[#168f82]"><LoaderCircle class="size-3.5 animate-spin" />Updating</span></div>
            </section>

            <template v-if="activeTab === 'promotion' && hasYears">
                <section class="mb-4 flex flex-col gap-3 rounded-2xl border border-[#cfe8e2] bg-gradient-to-r from-[#f0faf7] via-white to-[#f8fbfd] p-4 sm:flex-row sm:items-start"><span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white text-[#168f82] shadow-sm"><GraduationCap class="size-5" /></span><div><h2 class="text-sm font-semibold text-[#17324d]">Review the suggested rollover for each student</h2><p class="mt-1 max-w-4xl text-xs leading-5 text-[#708496]">Students move to the next active class by class order. Sections match by name where possible; otherwise the first active section is suggested. You can change a student to repeat or graduate and adjust their destination section.</p></div></section>
                <section class="mb-5 grid gap-3 rounded-2xl border border-[#dce6ed] bg-white p-4 shadow-sm sm:grid-cols-[220px_minmax(0,1fr)]"><label class="text-xs font-semibold text-[#536b7d]">Effective date<input v-model="effectiveDate" type="date" class="mt-1 h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm font-medium text-[#365168] outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10"></label><label class="text-xs font-semibold text-[#536b7d]">Reason (optional)<input v-model="reason" type="text" maxlength="1000" placeholder="For example, end-of-year promotion" class="mt-1 h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#365168] outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10"></label></section>
                <section class="overflow-hidden rounded-2xl border border-[#dce6ed] bg-white shadow-sm">
                    <header class="flex flex-col gap-2 border-b border-[#e8eef2] px-4 py-4 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="font-semibold text-[#17324d]">Student rollover</h2><p class="mt-1 text-xs text-[#8293a0]">{{ students.from ?? 0 }}–{{ students.to ?? 0 }} of {{ students.total }} students · Changes are saved in one batch</p></div><div class="inline-flex items-center gap-2 rounded-full bg-[#f1f6f7] px-3 py-1.5 text-xs text-[#536b7d]"><span class="size-2 rounded-full bg-emerald-500"></span>Roll numbers and portal IDs stay unchanged</div></header>
                    <div v-if="!targetYear" class="m-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-950"><CircleAlert class="mt-0.5 size-4 shrink-0" /><p>No later academic year is available. Create the next year in <Link href="/admin/setup" class="font-semibold underline">Academic setup</Link> before promoting students.</p></div>
                    <div v-if="!students.data.length" class="p-10 text-center"><UsersRound class="mx-auto size-8 text-[#a8b8c4]" /><h3 class="mt-3 font-semibold text-[#17324d]">No active students found</h3><p class="mt-1 text-sm text-[#8293a0]">Adjust the academic year or filters to find students for this action.</p></div>
                    <div v-else class="overflow-x-auto"><table class="w-full min-w-[1000px] text-left text-sm"><thead class="bg-[#f8fafb] text-[11px] font-semibold uppercase tracking-wide text-[#8293a0]"><tr><th class="w-12 px-5 py-3"><input type="checkbox" :checked="allVisibleSelected" aria-label="Select all visible students" class="size-4 rounded border-[#c7d3dc] accent-[#168f82]" @change="toggleVisibleStudents"></th><th class="px-5 py-3">Student</th><th class="px-5 py-3">Current placement</th><th class="min-w-[340px] px-5 py-3">Next placement & outcome</th></tr></thead><tbody class="divide-y divide-[#edf1f3]"><tr v-for="student in students.data" :key="student.id" class="transition hover:bg-[#f9fbfb]" :class="selectedIds.includes(student.id) ? 'bg-[#f0faf7]' : ''"><td class="px-5 py-4"><input type="checkbox" :checked="selectedIds.includes(student.id)" :aria-label="`Select ${student.name}`" class="size-4 rounded border-[#c7d3dc] accent-[#168f82]" @change="toggleStudent(student.id)"></td><td class="px-5 py-4"><Link :href="`/admin/students/${student.id}`" class="flex min-w-0 items-center gap-3 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#168f82]/30"><img v-if="student.photo_url" :src="student.photo_url" :alt="`${student.name} profile`" class="size-10 rounded-full object-cover"><span v-else class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#e6f4f0] text-xs font-bold text-[#11796f]">{{ student.name.split(' ').map((part) => part[0]).slice(0, 2).join('').toUpperCase() }}</span><span class="min-w-0"><span class="block truncate text-sm font-semibold text-[#17324d]">{{ student.name }}</span><span class="mt-0.5 block font-mono text-[10px] text-[#708496]">{{ student.admission_number }}</span></span></Link></td><td class="px-5 py-4"><span class="block text-sm font-medium text-[#365168]">{{ student.class_name ?? 'Class not assigned' }}<span v-if="student.section_name"> · Section {{ student.section_name }}</span></span><span class="mt-1 block text-[10px] text-[#8293a0]">{{ student.academic_year_name ?? sourceYear?.name ?? 'Academic year missing' }}</span></td><td class="px-5 py-4"><div class="grid grid-cols-[minmax(150px,0.9fr)_minmax(170px,1.1fr)] gap-2"><label><span class="sr-only">Outcome for {{ student.name }}</span><Select :model-value="actionFor(student)" @update:model-value="(value) => setAction(student, value as Disposition)"><SelectTrigger :aria-label="'Outcome for ' + student.name" class="!h-9 !w-full !rounded-lg !border-[#dce6ed] !bg-white !px-2 !text-xs !font-semibold !text-[#365168] !shadow-none focus:!ring-2 focus:!ring-[#168f82]/15"><SelectValue /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem value="promote" :disabled="!student.suggested_class_id" class="!rounded-lg !py-2 text-xs focus:!bg-[#e8f5f2]">{{ student.suggested_class_name ? "Promote · " + student.suggested_class_name : "Promote" }}</SelectItem><SelectItem value="repeat" :disabled="!student.class_id" class="!rounded-lg !py-2 text-xs focus:!bg-[#e8f5f2]">Repeat current class</SelectItem><SelectItem value="graduate" class="!rounded-lg !py-2 text-xs focus:!bg-violet-50">Graduate</SelectItem></SelectContent></Select></label><label v-if="destinationClassFor(student)?.sections.length"><span class="sr-only">Destination section for {{ student.name }}</span><Select :model-value="String(sectionFor(student) ?? '')" @update:model-value="(value) => sectionOverrides[student.id] = String(value)"><SelectTrigger :aria-label="'Destination section for ' + student.name" class="!h-9 !w-full !rounded-lg !border-[#dce6ed] !bg-white !px-2 !text-xs !text-[#365168] !shadow-none focus:!ring-2 focus:!ring-[#168f82]/15"><SelectValue placeholder="Choose section" /></SelectTrigger><SelectContent class="!z-[70] !rounded-xl !border-[#dce6ed] !bg-white !p-1 !shadow-xl"><SelectItem v-for="section in destinationClassFor(student)?.sections ?? []" :key="section.id" :value="String(section.id)" :disabled="section.capacity !== null && section.promotion_enrolled >= section.capacity && sectionFor(student) !== section.id" class="!rounded-lg !py-2 text-xs focus:!bg-[#e8f5f2]">Section {{ section.name }} · {{ section.promotion_enrolled }}{{ section.capacity !== null ? ' / ' + section.capacity : '' }} enrolled{{ section.capacity !== null && section.promotion_enrolled >= section.capacity ? ' · Full' : '' }}</SelectItem></SelectContent></Select></label><span v-else-if="destinationClassFor(student)" class="inline-flex h-9 items-center gap-1 rounded-lg bg-amber-50 px-3 text-[11px] font-semibold text-amber-800">No active sections — <Link href="/admin/classes" class="underline underline-offset-2">add one</Link></span><span v-else class="inline-flex h-9 items-center rounded-lg bg-violet-50 px-3 text-xs font-semibold text-violet-800">Completing final class</span></div><p v-if="destinationClassFor(student) && sectionFor(student)" class="mt-1.5 text-[10px] text-[#8293a0]">Destination: {{ destinationClassFor(student)?.name }} · Section {{ destinationClassFor(student)?.sections.find((section) => section.id === sectionFor(student))?.name }}</p></td></tr></tbody></table></div>
                    <footer v-if="students.last_page > 1" class="flex items-center justify-between border-t border-[#edf1f3] px-4 py-3 text-xs text-[#708496]"><span>Page {{ students.current_page }} of {{ students.last_page }}</span><div class="flex gap-2"><Link v-if="students.prev_page_url" :href="students.prev_page_url" class="rounded-lg border border-[#dce6ed] px-3 py-2 hover:bg-[#f6f8f9]">Previous</Link><span v-else class="rounded-lg border border-[#edf1f3] px-3 py-2 text-[#b2bec6]">Previous</span><Link v-if="students.next_page_url" :href="students.next_page_url" class="rounded-lg border border-[#dce6ed] px-3 py-2 hover:bg-[#f6f8f9]">Next</Link><span v-else class="rounded-lg border border-[#edf1f3] px-3 py-2 text-[#b2bec6]">Next</span></div></footer>
                </section>
                <footer v-if="selectedIds.length" class="sticky bottom-2 z-20 mt-4 flex flex-col gap-3 rounded-2xl border border-[#dce6ed] bg-white/95 p-3 shadow-[0_12px_40px_-16px_rgba(23,50,77,0.35)] backdrop-blur-md sm:flex-row sm:items-center sm:justify-between"><div><p class="text-sm text-[#536b7d]"><strong class="text-[#17324d]">{{ selectedIds.length }} selected</strong><span class="ml-2 text-xs">{{ actionCounts.promote }} promote · {{ actionCounts.repeat }} repeat · {{ actionCounts.graduate }} graduate</span></p><p v-if="hasMissingDestinationSection" class="mt-1 text-xs text-amber-800">Add an active section to each destination class before reviewing.</p><p v-for="warning in promotionCapacityIssues" :key="warning" role="alert" class="mt-1 text-xs text-rose-700">{{ warning }}</p></div><button type="button" :disabled="!targetYear || submitting || hasMissingDestinationSection || promotionCapacityIssues.length > 0" class="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-[#168f82] px-4 text-sm font-semibold text-white hover:bg-[#11796f] disabled:cursor-not-allowed disabled:opacity-45" @click="reviewPromotion">Review changes <ArrowRight class="size-4" /></button></footer>
            </template>

            <template v-if="activeTab === 'transfer' && hasYears">
                <section class="mb-5 grid gap-3 md:grid-cols-2">
                    <button type="button" class="rounded-2xl border p-4 text-left transition" :class="transferMode === 'internal' ? 'border-[#168f82] bg-[#f0faf7] ring-1 ring-[#168f82]/20' : 'border-[#dce6ed] bg-white hover:border-[#b9d8d1]'" @click="transferMode = 'internal'"><span class="flex items-center gap-2 text-sm font-semibold text-[#17324d]"><ArrowLeftRight class="size-4 text-[#168f82]" />Move within this school</span><span class="mt-1 block pl-6 text-xs leading-5 text-[#708496]">Change a student’s class or section during the same academic year.</span></button>
                    <button type="button" class="rounded-2xl border p-4 text-left transition" :class="transferMode === 'outgoing' ? 'border-amber-500 bg-amber-50 ring-1 ring-amber-500/20' : 'border-[#dce6ed] bg-white hover:border-amber-200'" @click="transferMode = 'outgoing'"><span class="flex items-center gap-2 text-sm font-semibold text-[#17324d]"><ArrowRight class="size-4 text-amber-700" />Transfer out of this school</span><span class="mt-1 block pl-6 text-xs leading-5 text-[#708496]">Record the destination and reason; student portal access is deactivated.</span></button>
                </section>

                <section v-if="transferMode === 'internal'" class="mb-5 grid gap-3 rounded-2xl border border-[#dce6ed] bg-white p-4 shadow-sm md:grid-cols-4"><div class="md:col-span-4"><h2 class="text-sm font-semibold text-[#17324d]">Choose a destination for the selected students</h2><p class="mt-1 text-xs text-[#8293a0]">All selected students will move to this class and section in {{ sourceYear?.name ?? 'the selected year' }}.</p></div><label class="text-xs font-semibold text-[#536b7d]">Destination class<Select :model-value="targetClassId || 'none'" @update:model-value="targetClassId = $event === 'none' ? '' : String($event)"><SelectTrigger :class="filterSelectTrigger" class="mt-1"><SelectValue placeholder="Choose a class" /></SelectTrigger><SelectContent :class="filterSelectContent"><SelectItem value="none" disabled :class="filterSelectItem">Choose a class</SelectItem><SelectItem v-for="item in classes" :key="item.id" :value="String(item.id)" :class="filterSelectItem">{{ item.name }}</SelectItem></SelectContent></Select></label><label class="text-xs font-semibold text-[#536b7d]">Destination section<Select :model-value="targetSectionId || 'none'" @update:model-value="targetSectionId = $event === 'none' ? '' : String($event)"><SelectTrigger :disabled="!targetSections.length" :class="filterSelectTrigger" class="mt-1"><SelectValue placeholder="Choose a section" /></SelectTrigger><SelectContent :class="filterSelectContent"><SelectItem value="none" disabled :class="filterSelectItem">Choose a section</SelectItem><SelectItem v-for="section in targetSections" :key="section.id" :value="String(section.id)" :disabled="section.capacity !== null && section.current_enrolled >= section.capacity && String(section.id) !== targetSectionId" :class="filterSelectItem">Section {{ section.name }} · {{ section.current_enrolled }}{{ section.capacity !== null ? ' / ' + section.capacity : '' }} enrolled{{ section.capacity !== null && section.current_enrolled >= section.capacity ? ' · Full' : '' }}</SelectItem></SelectContent></Select></label><label class="text-xs font-semibold text-[#536b7d]">Effective date<input v-model="effectiveDate" type="date" class="mt-1 h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#365168] outline-none focus:border-[#168f82]"></label><label class="text-xs font-semibold text-[#536b7d]">Reason (optional)<input v-model="reason" type="text" maxlength="1000" placeholder="For example, timetable adjustment" class="mt-1 h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#365168] outline-none focus:border-[#168f82]"></label></section>

                <section v-else class="mb-5 grid gap-3 rounded-2xl border border-amber-200 bg-white p-4 shadow-sm md:grid-cols-3"><div class="md:col-span-3"><h2 class="text-sm font-semibold text-[#17324d]">Record a student’s departure</h2><p class="mt-1 text-xs leading-5 text-[#708496]">This archives the active enrollment and disables portal sign-in. Student, attendance, result, and fee records remain saved.</p></div><label class="text-xs font-semibold text-[#536b7d]">Effective date<input v-model="effectiveDate" type="date" class="mt-1 h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#365168] outline-none focus:border-[#168f82]"></label><label class="text-xs font-semibold text-[#536b7d]">Destination school (optional)<input v-model="destinationSchool" type="text" maxlength="180" placeholder="School or institute name" class="mt-1 h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#365168] outline-none focus:border-[#168f82]"></label><label class="text-xs font-semibold text-[#536b7d]">Reason for transfer<input v-model="reason" type="text" maxlength="1000" placeholder="Required for the student record" class="mt-1 h-10 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#365168] outline-none focus:border-[#168f82]"></label></section>

                <section class="overflow-hidden rounded-2xl border border-[#dce6ed] bg-white shadow-sm"><header class="border-b border-[#e8eef2] px-4 py-4"><h2 class="font-semibold text-[#17324d]">Students in {{ sourceYear?.name ?? 'the selected year' }}</h2><p class="mt-1 text-xs text-[#8293a0]">Select students from the current roster, then review the move before saving.</p></header><div v-if="!students.data.length" class="p-10 text-center"><UsersRound class="mx-auto size-8 text-[#a8b8c4]" /><h3 class="mt-3 font-semibold text-[#17324d]">No active students found</h3><p class="mt-1 text-sm text-[#8293a0]">Try another class, section, or academic year.</p></div><div v-else class="overflow-x-auto"><table class="w-full min-w-[780px] text-left"><thead class="bg-[#f8fafb] text-[11px] font-semibold uppercase tracking-wide text-[#8293a0]"><tr><th class="w-12 px-5 py-3"><input type="checkbox" :checked="allVisibleSelected" aria-label="Select all visible students" class="size-4 rounded border-[#c7d3dc] accent-[#168f82]" @change="toggleVisibleStudents"></th><th class="px-5 py-3">Student</th><th class="px-5 py-3">Current placement</th><th class="px-5 py-3">Status</th></tr></thead><tbody class="divide-y divide-[#edf1f3]"><tr v-for="student in students.data" :key="student.id" class="transition hover:bg-[#f9fbfb]" :class="selectedIds.includes(student.id) ? 'bg-[#f0faf7]' : ''"><td class="px-5 py-4"><input type="checkbox" :checked="selectedIds.includes(student.id)" :aria-label="`Select ${student.name}`" class="size-4 rounded border-[#c7d3dc] accent-[#168f82]" @change="toggleStudent(student.id)"></td><td class="px-5 py-4"><Link :href="`/admin/students/${student.id}`" class="flex items-center gap-3"><span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#e6f4f0] text-[10px] font-bold text-[#11796f]">{{ student.name.split(' ').map((part) => part[0]).slice(0, 2).join('').toUpperCase() }}</span><span><span class="block text-sm font-semibold text-[#17324d]">{{ student.name }}</span><span class="font-mono text-[10px] text-[#708496]">{{ student.admission_number }}</span></span></Link></td><td class="px-4 py-3.5 text-sm text-[#365168]">{{ student.class_name ?? 'Class not assigned' }}<span v-if="student.section_name"> · Section {{ student.section_name }}</span></td><td class="px-5 py-4"><span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-800">Active</span></td></tr></tbody></table></div><footer v-if="students.last_page > 1" class="flex items-center justify-between border-t border-[#edf1f3] px-4 py-3 text-xs text-[#708496]"><span>Page {{ students.current_page }} of {{ students.last_page }}</span><div class="flex gap-2"><Link v-if="students.prev_page_url" :href="students.prev_page_url" class="rounded-lg border border-[#dce6ed] px-3 py-2 hover:bg-[#f6f8f9]">Previous</Link><span v-else class="rounded-lg border border-[#edf1f3] px-3 py-2 text-[#b2bec6]">Previous</span><Link v-if="students.next_page_url" :href="students.next_page_url" class="rounded-lg border border-[#dce6ed] px-3 py-2 hover:bg-[#f6f8f9]">Next</Link><span v-else class="rounded-lg border border-[#edf1f3] px-3 py-2 text-[#b2bec6]">Next</span></div></footer></section>
                <footer v-if="selectedIds.length" class="sticky bottom-2 z-20 mt-4 flex flex-col gap-3 rounded-2xl border border-[#dce6ed] bg-white/95 p-3 shadow-[0_12px_40px_-16px_rgba(23,50,77,0.35)] backdrop-blur-md sm:flex-row sm:items-center sm:justify-between"><div><p class="text-sm text-[#536b7d]"><strong class="text-[#17324d]">{{ selectedIds.length }} selected</strong><span class="ml-2 text-xs">{{ transferMode === 'internal' ? `Destination: ${classes.find((item) => String(item.id) === targetClassId)?.name ?? 'choose a class'}` : 'Portal access will be turned off' }}</span></p><p v-if="transferCapacityIssue" role="alert" class="mt-1 text-xs text-rose-700">{{ transferCapacityIssue }}</p><p v-else-if="transferAlreadyInDestination && transferMode === 'internal'" role="alert" class="mt-1 text-xs text-amber-800">A selected student is already in this section. Choose a different destination or remove that student from the selection.</p></div><button type="button" :disabled="submitting || (transferMode === 'internal' && (!targetClassId || !targetSectionId || Boolean(transferCapacityIssue) || transferAlreadyInDestination)) || (transferMode === 'outgoing' && !reason.trim())" class="inline-flex h-10 items-center justify-center gap-2 rounded-xl px-4 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-45" :class="transferMode === 'outgoing' ? 'bg-amber-700 hover:bg-amber-800' : 'bg-[#168f82] hover:bg-[#11796f]'" @click="reviewTransfer">{{ transferMode === 'internal' ? 'Review transfer' : 'Review transfer out' }}<ArrowRight class="size-4" /></button></footer>
            </template>

            <template v-if="activeTab === 'history'">
                <section class="mb-4 rounded-2xl border border-[#dce6ed] bg-white p-4 shadow-sm">
                    <div class="grid gap-3 sm:grid-cols-[minmax(220px,1fr)_280px] sm:items-end">
                        <label class="relative text-xs font-semibold text-[#536b7d]">Search history<span class="sr-only"> by student, roll number, or destination</span><Search class="absolute left-3 top-[2.15rem] size-4 text-[#8293a0]"/><input v-model="search" type="search" placeholder="Student name, roll number, or destination" class="mt-1 h-10 w-full rounded-xl border border-[#dce6ed] bg-white pl-9 pr-10 text-sm text-[#17324d] outline-none transition placeholder:text-[#9aa8b3] hover:border-[#b8cbd7] focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10" @keydown.enter.prevent="applyFilters"><button v-if="search" type="button" aria-label="Clear history search" class="absolute right-2 top-[2rem] rounded-lg p-1.5 text-[#8293a0] hover:bg-[#f1f5f7] hover:text-[#365168]" @click="search = ''"><X class="size-4" /></button></label>
                        <label class="text-xs font-semibold text-[#536b7d]">Movement type<Select :model-value="movementFilter || 'all'" @update:model-value="setMovementFilter"><SelectTrigger :class="filterSelectTrigger" class="mt-1"><SelectValue placeholder="All movement types" /></SelectTrigger><SelectContent :class="filterSelectContent"><SelectItem value="all" :class="filterSelectItem">All movement types</SelectItem><SelectItem value="promotion" :class="filterSelectItem">Promoted</SelectItem><SelectItem value="repeat" :class="filterSelectItem">Repeated year</SelectItem><SelectItem value="graduation" :class="filterSelectItem">Graduated</SelectItem><SelectItem value="internal_transfer" :class="filterSelectItem">Internal transfer</SelectItem><SelectItem value="transfer_out" :class="filterSelectItem">Transferred out</SelectItem></SelectContent></Select></label>
                    </div>
                    <div class="mt-3 flex min-h-5 items-center justify-between gap-3 border-t border-[#edf1f4] pt-3 text-xs text-[#8293a0]"><span>{{ movements.total }} recorded movements. Results update as you type or change the filter.</span><span v-if="filtering" role="status" class="inline-flex shrink-0 items-center gap-1.5 font-medium text-[#168f82]"><LoaderCircle class="size-3.5 animate-spin" />Updating</span></div>
                </section>
                <section class="overflow-hidden rounded-2xl border border-[#dce6ed] bg-white shadow-sm"><header class="flex items-center justify-between border-b border-[#e8eef2] px-4 py-4"><div><h2 class="font-semibold text-[#17324d]">Student movement history</h2><p class="mt-1 text-xs text-[#8293a0]">A permanent, searchable record of placement changes</p></div><History class="size-5 text-[#168f82]" /></header><div v-if="!movements.data.length" class="p-12 text-center"><History class="mx-auto size-8 text-[#a8b8c4]" /><h3 class="mt-3 font-semibold text-[#17324d]">No movements recorded yet</h3><p class="mt-1 text-sm text-[#8293a0]">Completed promotions and transfers will appear here.</p></div><div v-else class="divide-y divide-[#edf1f3]"><article v-for="movement in movements.data" :key="movement.id" class="grid gap-3 px-4 py-4 md:grid-cols-[minmax(220px,1fr)_minmax(220px,1.2fr)_minmax(200px,1.2fr)_130px]"><div><span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-bold" :class="movementTone(movement.type)">{{ movementLabel(movement.type) }}</span><p class="mt-2 text-xs font-medium text-[#536b7d]">{{ new Date(`${movement.effective_date}T00:00:00`).toLocaleDateString() }}</p></div><div class="min-w-0"><Link v-if="movement.student_id" :href="`/admin/students/${movement.student_id}`" class="group flex min-w-0 items-center gap-3 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#168f82]/30"><img v-if="movement.photo_url && !failedMovementPhotos.includes(movement.id)" :src="movement.photo_url" :alt="`${movement.student_name} profile`" loading="lazy" class="size-10 shrink-0 rounded-full border border-[#dce6ed] object-cover" @error="handleMovementPhotoError(movement.id)"><span v-else class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#e6f4f0] text-xs font-bold text-[#11796f]">{{ studentInitials(movement.student_name) }}</span><span class="min-w-0"><span class="block truncate text-sm font-semibold text-[#17324d] group-hover:text-[#11796f] group-hover:underline">{{ movement.student_name }}</span><span class="mt-0.5 block font-mono text-[10px] text-[#708496]">{{ movementRollLabel(movement) }}</span></span></Link><div v-else class="flex min-w-0 items-center gap-3"><span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#e6f4f0] text-xs font-bold text-[#11796f]">{{ studentInitials(movement.student_name) }}</span><span class="min-w-0"><span class="block truncate text-sm font-semibold text-[#17324d]">{{ movement.student_name }}</span><span class="mt-0.5 block font-mono text-[10px] text-[#708496]">{{ movementRollLabel(movement) }}</span></span></div></div><div class="text-xs leading-5 text-[#536b7d]"><p><span class="font-semibold text-[#8293a0]">From</span> · {{ movement.from_class ?? '—' }}<span v-if="movement.from_section"> · {{ movement.from_section }}</span><span v-if="movement.from_year"> · {{ movement.from_year }}</span></p><p class="mt-1"><span class="font-semibold text-[#8293a0]">To</span> · {{ movement.to_class ?? movement.destination_school ?? 'No new class' }}<span v-if="movement.to_section"> · {{ movement.to_section }}</span><span v-if="movement.to_year"> · {{ movement.to_year }}</span></p><p v-if="movement.reason" class="mt-1 text-[#8293a0]">{{ movement.reason }}</p></div><div class="text-xs text-[#708496]">Recorded by <span class="font-semibold text-[#536b7d]">{{ movement.performed_by ?? 'School admin' }}</span></div></article></div><footer v-if="movements.last_page > 1" class="flex items-center justify-between border-t border-[#edf1f3] px-4 py-3 text-xs text-[#708496]"><span>Page {{ movements.current_page }} of {{ movements.last_page }}</span><div class="flex gap-2"><Link v-if="movements.prev_page_url" :href="movements.prev_page_url" class="rounded-lg border border-[#dce6ed] px-3 py-2 hover:bg-[#f6f8f9]">Previous</Link><span v-else class="rounded-lg border border-[#edf1f3] px-3 py-2 text-[#b2bec6]">Previous</span><Link v-if="movements.next_page_url" :href="movements.next_page_url" class="rounded-lg border border-[#dce6ed] px-3 py-2 hover:bg-[#f6f8f9]">Next</Link><span v-else class="rounded-lg border border-[#edf1f3] px-3 py-2 text-[#b2bec6]">Next</span></div></footer></section>
            </template>

            <div v-if="reviewAction" class="fixed inset-0 z-50 flex items-center justify-center bg-[#102b43]/45 p-4 backdrop-blur-sm" role="presentation" @click.self="reviewAction = null">
                <section role="dialog" aria-modal="true" aria-labelledby="movement-review-title" class="w-full max-w-xl overflow-hidden rounded-2xl border border-[#dce6ed] bg-white shadow-2xl">
                    <header class="border-b border-[#e8eef2] px-5 py-4"><p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#168f82]">Final review</p><h2 id="movement-review-title" class="mt-1 text-lg font-semibold text-[#17324d]">{{ reviewAction === 'promotion' ? 'Confirm academic rollover' : reviewAction === 'internal' ? 'Confirm internal transfer' : 'Confirm transfer out' }}</h2><p class="mt-1 text-sm text-[#708496]">{{ reviewAction === 'promotion' ? `${selectedIds.length} selected student(s) · ${sourceYear?.name} → ${targetYear?.name}` : `${selectedIds.length} selected student(s) · effective ${new Date(`${effectiveDate}T00:00:00`).toLocaleDateString()}` }}</p></header>
                    <div class="max-h-[55vh] space-y-3 overflow-y-auto p-5"><div v-if="reviewAction === 'promotion'" class="grid grid-cols-3 gap-2 text-center"><div class="rounded-xl bg-emerald-50 p-3"><span class="block text-lg font-semibold text-emerald-800">{{ actionCounts.promote }}</span><span class="text-[10px] font-semibold text-emerald-800">Promote</span></div><div class="rounded-xl bg-blue-50 p-3"><span class="block text-lg font-semibold text-blue-800">{{ actionCounts.repeat }}</span><span class="text-[10px] font-semibold text-blue-800">Repeat</span></div><div class="rounded-xl bg-violet-50 p-3"><span class="block text-lg font-semibold text-violet-800">{{ actionCounts.graduate }}</span><span class="text-[10px] font-semibold text-violet-800">Graduate</span></div></div><ul class="divide-y divide-[#edf1f3] rounded-xl border border-[#e8eef2]"><li v-for="student in selectedStudents.slice(0, 8)" :key="student.id" class="flex items-center justify-between gap-3 px-3 py-2.5"><span class="min-w-0"><span class="block truncate text-sm font-semibold text-[#17324d]">{{ student.name }}</span><span class="font-mono text-[10px] text-[#8293a0]">{{ student.admission_number }}</span></span><span class="shrink-0 text-right text-xs text-[#536b7d]">{{ reviewAction === 'promotion' ? (actionFor(student) === 'graduate' ? 'Complete final class' : `${destinationClassFor(student)?.name} · ${destinationClassFor(student)?.sections.find((section) => section.id === sectionFor(student))?.name ?? 'section'}`) : reviewAction === 'internal' ? `${classes.find((item) => item.id === Number(targetClassId))?.name} · Section ${targetSections.find((section) => String(section.id) === targetSectionId)?.name ?? ''}` : 'Transfer out' }}</span></li></ul><p v-if="selectedStudents.length > 8" class="text-center text-xs text-[#8293a0]">Plus {{ selectedStudents.length - 8 }} more selected students</p><p class="rounded-xl bg-[#f4f7f8] p-3 text-xs leading-5 text-[#536b7d]">Student identity and portal login stay stable. Roll numbers follow placement changes, and each change is saved in Movement history.</p><p v-if="pageError" role="alert" class="rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-800">{{ pageError }}</p></div>
                    <footer class="flex justify-end gap-2 border-t border-[#e8eef2] bg-[#fafcfc] px-5 py-4"><button type="button" :disabled="submitting" class="h-10 rounded-xl border border-[#d5e0e8] bg-white px-4 text-sm font-semibold text-[#536b7d] hover:bg-[#f5f8f9]" @click="reviewAction = null">Go back</button><button type="button" :disabled="submitting" class="inline-flex h-10 items-center justify-center gap-2 rounded-xl px-4 text-sm font-semibold text-white disabled:opacity-50" :class="reviewAction === 'outgoing' ? 'bg-amber-700 hover:bg-amber-800' : 'bg-[#168f82] hover:bg-[#11796f]'" @click="submitReviewedAction"><span v-if="submitting" class="size-3.5 animate-spin rounded-full border-2 border-white/40 border-t-white"></span><Check v-else class="size-4" />{{ submitting ? 'Saving…' : 'Confirm and save' }}</button></footer>
                </section>
            </div>
        </main>
    </SchoolAdminLayout>
</template>
