<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { CalendarDays, Check, ChevronLeft, ChevronRight, ClipboardCheck, Download, History, Pencil, Search, Trash2 } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';
import TimetableSelect from '@/components/TimetableSelect.vue';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';

type Person = { person_id: number; profile_id: number; first_name: string; last_name: string; code: string; subtitle: string; group_name: string; photo: string | null; record_id: number | null; version: number; status: string; check_in: string | null; check_out: string | null; notes: string | null; deleted_at: string | null; eligibility_date: string | null; can_mark: boolean; date_outside_year: boolean };
type Mark = { person_id: number; version: number; status: string; check_in: string; check_out: string; notes: string; reason: string };
type Filters = { date: string; search: string; status: string; year_id: number | null; section_id: number | null; category_id: number | null };
const props = defineProps<{ kind: 'staff' | 'student'; schoolName: string; filters: Filters; today: string; holidays: string[]; summary: Record<string, number>; timeCounts: { arrivals: number; departures: number; missing_arrival: number; awaiting_departure: number }; years: { id: number; name: string; start_date: string; end_date: string }[]; sections: { id: number; name: string; class_name: string }[]; categories: { id: number; name: string }[]; people: { data: Person[]; total: number; current_page: number; last_page: number; from: number | null; to: number | null } }>();
const page = usePage();
const successMessage = computed(() => (page.props.flash as { success?: string } | undefined)?.success);
const title = computed(() => props.kind === 'staff' ? 'Staff attendance' : 'Student attendance');
const base = computed(() => `/admin/attendance/${props.kind}`);
const filters = reactive({ ...props.filters });
const reportUrl = computed(() => '/admin/attendance/reports?' + new URLSearchParams(Object.entries({
    kind: props.kind, from: filters.date, to: filters.date,
    year_id: props.kind === 'student' ? filters.year_id : null,
    section_id: props.kind === 'student' ? filters.section_id : null,
    category_id: props.kind === 'staff' ? filters.category_id : null,
    status: filters.status === 'unmarked' || filters.status === 'not_started' ? 'all' : filters.status,
    search: filters.search,
}).filter(([, value]) => value !== null && value !== '').map(([key, value]) => [key, String(value)])).toString());
const selectedYear = computed(() => props.years.find(year => year.id === Number(filters.year_id)) ?? null);
const yearForToday = computed(() => props.years.find(year => year.start_date <= props.today && props.today <= year.end_date));
const drafts = reactive<Record<number, Mark>>({});
const correctionReason = ref('');
const changedCount = computed(() => Object.keys(drafts).length);
const corrections = computed(() => Object.values(drafts).some(draft => {
    if (draft.version === 0) return false;
    const saved = props.people.data.find(person => person.person_id === draft.person_id);
    if (!saved || saved.deleted_at || props.filters.date !== props.today || draft.notes !== (saved.notes ?? '')) return true;
    const oldIn = saved.check_in?.slice(0, 5) ?? '';
    const oldOut = saved.check_out?.slice(0, 5) ?? '';
    const completedTimes = draft.status === saved.status
        && (!oldIn || oldIn === draft.check_in) && (!oldOut || oldOut === draft.check_out)
        && ((!oldIn && !!draft.check_in) || (!oldOut && !!draft.check_out));
    const earlyDeparture = ['present', 'late'].includes(saved.status)
        && ['excused', 'half_day'].includes(draft.status)
        && !!oldIn && draft.check_in === oldIn && !oldOut && !!draft.check_out && draft.check_out > oldIn;
    return !completedTimes && !earlyDeparture;
}));
const form = useForm<{ date: string; records: Mark[] }>({ date: props.filters.date, records: [] });
const deleting = useForm({ version: 0, reason: '' });
const deletePerson = ref<Person | null>(null);
const deleteOpen = ref(false);
const editor = ref<Person | null>(null);
const editorOpen = ref(false);
const edit = reactive({ status: 'present', check_in: '', check_out: '', notes: '' });
const timeError = ref('');
const quickError = ref('');
const selected = ref<number[]>([]);
const loading = ref(false);
const historyOpen = ref(false);
const historyLoading = ref(false);
const historyName = ref('');
const historyError = ref('');
const historyData = ref<{ records: { id: number; attendance_date: string; status: string; check_in: string | null; check_out: string | null; notes: string | null; deleted_at: string | null }[]; changes: { action: string; reason: string | null; created_at: string; actor: string }[] }>({ records: [], changes: [] });
const statuses = [
    { value: 'present', label: 'Present', color: 'bg-emerald-50 text-emerald-800 ring-emerald-200', dot: 'bg-emerald-500' },
    { value: 'absent', label: 'Absent', color: 'bg-rose-50 text-rose-800 ring-rose-200', dot: 'bg-rose-500' },
    { value: 'late', label: 'Late', color: 'bg-amber-50 text-amber-800 ring-amber-200', dot: 'bg-amber-500' },
    { value: 'excused', label: 'Excused', color: 'bg-blue-50 text-blue-800 ring-blue-200', dot: 'bg-blue-500' },
    { value: 'half_day', label: 'Half day', color: 'bg-violet-50 text-violet-800 ring-violet-200', dot: 'bg-violet-500' },
];
const displayStatuses = [...statuses, { value: 'leave', label: 'Approved leave', color: 'bg-indigo-50 text-indigo-800 ring-indigo-200', dot: 'bg-indigo-500' }];
const statusInfo = (value: string) => displayStatuses.find(s => s.value === value) ?? { label: 'Not marked', color: 'bg-slate-100 text-slate-600 ring-slate-200', dot: 'bg-slate-400' };
const canDepart = (status: string) => ['excused', 'half_day'].includes(status);
const total = computed(() => Object.values(props.summary).reduce((n, v) => n + Number(v), 0));
const summaryItems = computed(() => [{ value: 'all', label: 'In register', count: total.value }, ...displayStatuses.map(status => ({ value: status.value, label: status.label, count: Number(props.summary[status.value] ?? 0) })), { value: 'unmarked', label: 'Not marked', count: Number(props.summary.unmarked ?? 0) }]);
const eligible = computed(() => total.value - Number(props.summary.not_started ?? 0));
const marked = computed(() => eligible.value - Number(props.summary.unmarked ?? 0));
const previewTimes = computed(() => {
    let arrivals = props.timeCounts.arrivals;
    let departures = props.timeCounts.departures;
    let missingArrival = props.timeCounts.missing_arrival;
    let awaitingDeparture = props.timeCounts.awaiting_departure;
    for (const draft of Object.values(drafts)) {
        const saved = props.people.data.find(person => person.person_id === draft.person_id);
        if (!saved) continue;
        arrivals += Number(Boolean(draft.check_in)) - Number(Boolean(saved.deleted_at ? null : saved.check_in));
        departures += Number(Boolean(draft.check_out)) - Number(Boolean(saved.deleted_at ? null : saved.check_out));
        const needsArrival = (status: string, arrival: string | null) => ['present', 'late', 'half_day'].includes(status) && !arrival;
        missingArrival += Number(needsArrival(draft.status, draft.check_in))
            - Number(needsArrival(saved.deleted_at ? 'unmarked' : saved.status, saved.check_in));
        const needsDeparture = (status: string, arrival: string | null, departure: string | null) => canDepart(status) && !!arrival && !departure;
        awaitingDeparture += Number(needsDeparture(draft.status, draft.check_in, draft.check_out))
            - Number(needsDeparture(saved.deleted_at ? 'unmarked' : saved.status, saved.check_in, saved.check_out));
    }
    return { arrivals, departures, missing_arrival: missingArrival, awaiting_departure: awaitingDeparture };
});
const needsArrivalNow = (p: Person, status: string) => filters.date === props.today
    && ['present', 'late', 'half_day'].includes(status)
    && !(drafts[p.person_id]?.check_in ?? p.check_in);
const missingArrivalFor = (p: Person) => ['present', 'late', 'half_day'].includes(drafts[p.person_id]?.status ?? p.status)
    && !(drafts[p.person_id]?.check_in ?? p.check_in);
const canMark = (p: Person, status: string) => (drafts[p.person_id]?.status ?? p.status) !== status || needsArrivalNow(p, status);
const bulkPresentCandidates = computed(() => props.people.data.filter(p => p.can_mark && p.status !== 'leave' && (selected.value.length
    ? selected.value.includes(p.person_id) && canMark(p, 'present')
    : (drafts[p.person_id]?.status ?? p.status) === 'unmarked')));
const bulkPresentLabel = computed(() => {
    const count = bulkPresentCandidates.value.length;
    if (!count) return selected.value.length ? 'Selected already present' : 'Everyone on this page marked';
    if (!selected.value.length) return `Mark ${count} unmarked present`;
    return bulkPresentCandidates.value.every(p => (drafts[p.person_id]?.status ?? p.status) === 'present')
        ? `Record ${count} arrivals now` : `Mark ${count} selected present`;
});
const canBulkStatus = (status: string) => props.people.data.some(p => p.can_mark && p.status !== 'leave' && selected.value.includes(p.person_id)
    && canMark(p, status));
const allSelected = computed(() => props.people.data.some(p => p.can_mark && p.status !== 'leave') && props.people.data.filter(p => p.can_mark && p.status !== 'leave').every(p => selected.value.includes(p.person_id)));
const exportUrl = computed(() => base.value + '/export?' + new URLSearchParams(Object.entries(props.filters).filter(([, v]) => v !== null).map(([k, v]) => [k, String(v)])).toString());
const field = 'w-full rounded-xl border border-[#d5e0e8] bg-white px-3 py-2.5 text-sm outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10';
const filtersPending = computed(() => (Object.keys(props.filters) as (keyof Filters)[]).some(key => String(filters[key]) !== String(props.filters[key])));
const disabled = computed(() => loading.value || filtersPending.value || form.processing || deleting.processing || filters.date > props.today);
const clearDrafts = () => { Object.keys(drafts).forEach(k => delete drafts[Number(k)]); selected.value = []; correctionReason.value = ''; };
const localTime = () => new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Karachi', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date());
function showToday() {
    if (props.kind === 'student' && !yearForToday.value) return;
    if (props.kind === 'student') filters.year_id = yearForToday.value!.id;
    filters.date = props.today;
}
function clearUnchanged(p: Person) {
    const draft = drafts[p.person_id];
    if (draft && draft.status === p.status && draft.check_in === (p.check_in?.slice(0, 5) ?? '') && draft.check_out === (p.check_out?.slice(0, 5) ?? '') && draft.notes === (p.notes ?? '')) delete drafts[p.person_id];
}
function mark(p: Person, status: string) {
    if (disabled.value || !p.can_mark) return;
    const previous = drafts[p.person_id];
    const restoringSavedStatus = previous && previous.status !== p.status && status === p.status;
    drafts[p.person_id] = { person_id: p.person_id, version: p.version, status,
        check_in: restoringSavedStatus ? p.check_in?.slice(0, 5) ?? '' : previous?.check_in ?? p.check_in?.slice(0, 5) ?? '',
        check_out: restoringSavedStatus ? p.check_out?.slice(0, 5) ?? '' : previous?.check_out ?? p.check_out?.slice(0, 5) ?? '',
        notes: previous?.notes ?? p.notes ?? '', reason: '' };
    if (status === 'absent') { drafts[p.person_id].check_in = ''; drafts[p.person_id].check_out = ''; }
    else {
        if (!canDepart(status) || !drafts[p.person_id].check_in) drafts[p.person_id].check_out = '';
        if (needsArrivalNow(p, status)) drafts[p.person_id].check_in = localTime();
    }
    clearUnchanged(p);
}
function bulkPresent() {
    bulkPresentCandidates.value.forEach(p => mark(p, 'present'));
}
function bulkStatus(status: string) {
    props.people.data.filter(p => p.can_mark && selected.value.includes(p.person_id)).forEach(p => mark(p, status));
}
function quickArrival(p: Person) {
    if (disabled.value || !p.can_mark || filters.date !== props.today) return;
    const status = drafts[p.person_id]?.status ?? p.status;
    if (['absent', 'not_started'].includes(status)) return;
    mark(p, status === 'unmarked' ? 'present' : status);
    if (status === 'excused') {
        drafts[p.person_id] = { person_id: p.person_id, version: p.version, status,
            check_in: localTime(), check_out: '', notes: drafts[p.person_id]?.notes ?? p.notes ?? '', reason: '' };
        clearUnchanged(p);
    }
    quickError.value = '';
}
function quickDeparture(p: Person) {
    if (disabled.value || !p.can_mark || filters.date !== props.today) return;
    const status = drafts[p.person_id]?.status ?? p.status;
    if (!canDepart(status)) return;
    const arrival = drafts[p.person_id]?.check_in ?? p.check_in?.slice(0, 5) ?? '';
    const departure = localTime();
    if (!arrival || departure <= arrival) { quickError.value = 'Departure must be later than the saved arrival time.'; return; }
    mark(p, status);
    const draft = drafts[p.person_id] ?? { person_id: p.person_id, version: p.version, status, check_in: arrival, check_out: '', notes: p.notes ?? '', reason: '' };
    draft.check_out = departure;
    drafts[p.person_id] = draft;
    quickError.value = '';
    clearUnchanged(p);
}
function save() {
    if (disabled.value || !changedCount.value) return;
    form.date = props.filters.date;
    form.records = Object.values(drafts).map(r => ({ ...r, reason: correctionReason.value }));
    form.post(base.value + '?' + new URLSearchParams(Object.entries(props.filters).filter(([, v]) => v !== null).map(([k, v]) => [k, String(v)])).toString(), { preserveScroll: true, onSuccess: clearDrafts });
}
function openEditor(p: Person) {
    editor.value = p;
    timeError.value = '';
    const current = drafts[p.person_id] ?? p;
    Object.assign(edit, { status: current.status === 'unmarked' ? 'present' : current.status, check_in: current.check_in?.slice(0, 5) ?? '', check_out: current.check_out?.slice(0, 5) ?? '', notes: current.notes ?? '' });
    editorOpen.value = true;
}
function applyEdit() {
    if (!editor.value || !editor.value.can_mark) return;
    if (edit.status === 'absent') { edit.check_in = ''; edit.check_out = ''; }
    else if (!canDepart(edit.status)) edit.check_out = '';
    if (edit.check_out && (!edit.check_in || edit.check_out <= edit.check_in)) { timeError.value = 'Departure must be later than arrival on the same day.'; return; }
    timeError.value = '';
    const person = editor.value;
    drafts[person.person_id] = { person_id: person.person_id, version: person.version,
        status: edit.status, check_in: edit.check_in, check_out: edit.check_out, notes: edit.notes, reason: '' };
    clearUnchanged(person);
    editorOpen.value = false;
}
function openDelete(p: Person) {
    deletePerson.value = p; deleting.reset(); deleting.clearErrors(); deleting.version = p.version; deleteOpen.value = true;
}
function remove() {
    if (!deletePerson.value) return;
    deleting.delete(`${base.value}/${deletePerson.value.record_id}`, { preserveScroll: true, onSuccess: () => { deleteOpen.value = false; clearDrafts(); } });
}
let historyAbort: AbortController | undefined;
async function history(p: Person) {
    historyAbort?.abort(); const controller = new AbortController(); historyAbort = controller;
    historyName.value = `${p.first_name} ${p.last_name}`; historyOpen.value = true; historyLoading.value = true; historyError.value = ''; historyData.value = { records: [], changes: [] };
    try {
        const response = await fetch(`${base.value}/history/${p.person_id}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) throw new Error('Could not load history. Please try again.');
        historyData.value = await response.json();
    } catch (error) { if (error instanceof Error && error.name !== 'AbortError') historyError.value = error.message; }
    finally { if (historyAbort === controller) historyLoading.value = false; }
}
let timer: ReturnType<typeof setTimeout>;
let syncing = false;
function restoreFilters() { syncing = true; Object.assign(filters, props.filters); nextTick(() => syncing = false); }
function navigate(pageNumber = 1) {
    if (form.processing || deleting.processing) { restoreFilters(); return; }
    if (changedCount.value && !window.confirm('Discard unsaved attendance changes and change the register?')) { restoreFilters(); return; }
    clearDrafts(); form.clearErrors();
    router.get(base.value, { ...filters, page: pageNumber }, { preserveState: true, preserveScroll: true, onStart: () => loading.value = true, onFinish: () => loading.value = false });
}
watch(() => [filters.year_id, filters.date], () => {
    if (props.kind !== 'student' || !selectedYear.value) return;
    if (filters.date < selectedYear.value.start_date) filters.date = selectedYear.value.start_date;
    else if (filters.date > selectedYear.value.end_date) filters.date = selectedYear.value.end_date;
}, { flush: 'sync' });
watch(() => [filters.date, filters.year_id, filters.section_id, filters.category_id, filters.status, filters.search], () => { if (syncing) return; clearTimeout(timer); timer = setTimeout(() => navigate(), 300); });
watch(() => props.filters, () => restoreFilters(), { flush: 'sync' });
watch(() => props.kind, () => { clearDrafts(); restoreFilters(); });
const stopNavigation = router.on('before', event => {
    if (changedCount.value && event.detail.visit.method === 'get' && !window.confirm('Discard unsaved attendance changes?')) return false;
});
function beforeUnload(event: BeforeUnloadEvent) { if (changedCount.value) { event.preventDefault(); event.returnValue = ''; } }
if (typeof window !== 'undefined') window.addEventListener('beforeunload', beforeUnload);
onBeforeUnmount(() => { clearTimeout(timer); historyAbort?.abort(); stopNavigation(); if (typeof window !== 'undefined') window.removeEventListener('beforeunload', beforeUnload); });
</script>

<template>
    <Head :title="title" />
    <SchoolAdminLayout :title="title" :school-name="schoolName">
        <div class="space-y-5 pb-28 text-[#17324d]" :class="kind === 'staff' ? 'attendance-staff' : 'attendance-student'">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div><p class="mb-2 flex items-center gap-2 text-xs font-bold uppercase tracking-[0.16em]" :class="kind === 'staff' ? 'text-indigo-700' : 'text-[#168f82]'"><ClipboardCheck class="size-4" /> {{ kind === 'staff' ? 'Team daily register' : 'Student daily register' }}</p><h1 class="text-3xl font-semibold tracking-tight">{{ title }}</h1><p class="mt-2 text-sm text-[#708496]">{{ kind === 'staff' ? 'A clear view of your team’s presence, punctuality and daily records.' : 'Every learner accounted for. Mark the day and keep a reliable history.' }}</p></div>
                <div class="flex flex-wrap gap-2"><Link :href="`/admin/attendance/leaves?kind=${kind}`" class="rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-2.5 text-sm font-semibold text-indigo-800">Manage leave</Link><Link :href="reportUrl" class="rounded-xl border border-[#d5e0e8] bg-white px-4 py-2.5 text-sm font-semibold">View reports</Link><Link :href="`/admin/attendance/${kind === 'staff' ? 'student' : 'staff'}`" class="rounded-xl border border-[#d5e0e8] bg-white px-4 py-2.5 text-sm font-semibold">{{ kind === 'staff' ? 'Student attendance' : 'Staff attendance' }}</Link><button v-if="changedCount || filtersPending" type="button" disabled class="flex items-center gap-2 rounded-xl bg-[#17324d] px-4 py-2.5 text-sm font-semibold text-white opacity-50" title="Save changes and wait for filters before exporting"><Download class="size-4" />Save before export</button><a v-else :href="exportUrl" class="flex items-center gap-2 rounded-xl bg-[#17324d] px-4 py-2.5 text-sm font-semibold text-white"><Download class="size-4" />Export CSV</a></div>
            </header>
            <div v-if="successMessage" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ successMessage }}</div>
            <div v-if="Object.keys(form.errors).length" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"><p v-for="error in Object.values(form.errors)" :key="error">{{ error }}</p></div>
            <section class="rounded-2xl border border-[#dfe8ed] bg-white p-2 shadow-sm" :class="kind === 'staff' ? 'border-l-4 border-l-indigo-400' : 'border-l-4 border-l-emerald-400'" aria-label="Attendance overview">
                <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-4 xl:grid-cols-7">
                    <button v-for="item in summaryItems" :key="item.value" type="button" class="rounded-xl px-3 py-2.5 text-left transition hover:bg-[#f3f8f7]" :class="filters.status === item.value ? (kind === 'staff' ? 'bg-indigo-50 ring-1 ring-indigo-200' : 'bg-[#e8f5f2] ring-1 ring-[#98d4c6]') : ''" @click="filters.status = item.value"><span class="text-xl font-semibold tabular-nums">{{ item.count }}</span><span class="mt-0.5 block text-[11px] font-medium text-[#708496]">{{ item.label }}</span></button>
                </div>
            </section>
            <div v-if="summary.not_started" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">{{ summary.not_started }} {{ kind === 'student' ? 'enrolled students' : 'staff members' }} appear below but cannot be marked for {{ filters.date }} because their {{ kind === 'student' ? 'admission' : 'hire' }} dates are later. Open a profile to correct a mistaken date.</div>
            <div v-if="filters.date < today" role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950"><p><strong>Past register: {{ filters.date }}.</strong> The current clock cannot recover an arrival time for this date. Use Edit times for a known past arrival, or switch to today for automatic time capture.</p><button v-if="kind === 'staff' || yearForToday" type="button" @click="showToday" class="shrink-0 rounded-lg border border-amber-300 bg-white px-3 py-2 font-semibold hover:bg-amber-100">Open today · {{ today }}</button></div>
            <section class="rounded-2xl border border-[#dfe8ed] bg-white px-4 py-3 shadow-sm" aria-label="Recorded arrival and departure times"><div class="flex flex-wrap items-center justify-between gap-3"><div class="flex flex-wrap gap-x-7 gap-y-2"><p v-for="item in [{ label: 'Arrivals recorded', value: previewTimes.arrivals }, { label: 'Departures recorded', value: previewTimes.departures }, { label: 'Present, no arrival time', value: previewTimes.missing_arrival }, { label: 'Early leave, no departure', value: previewTimes.awaiting_departure }]" :key="item.label" class="text-xs text-[#708496]"><strong class="mr-1.5 text-lg tabular-nums text-[#17324d]">{{ item.value }}</strong>{{ item.label }}</p></div><span class="text-[11px] text-[#708496]">{{ changedCount ? 'Preview includes unsaved changes' : 'Saved times only' }}</span></div><p class="mt-1 text-[11px] text-[#708496]">Present and Late record arrival only. Excused and Half day can record an early departure after arrival. Use Edit times to correct a time or enter one for a past date.</p></section>
            <p v-if="quickError" role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ quickError }}</p>
            <section class="rounded-2xl border border-[#dfe8ed] bg-white p-4 shadow-sm sm:p-5">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="text-xs font-semibold text-[#708496]">Attendance date<input v-model="filters.date" :disabled="form.processing" type="date" :min="kind === 'student' ? selectedYear?.start_date : undefined" :max="kind === 'student' ? (selectedYear && selectedYear.end_date < today ? selectedYear.end_date : today) : today" class="mt-1 h-11" :class="field" /><span v-if="kind === 'student' && selectedYear" class="mt-1 block text-[11px] font-normal">Valid for {{ selectedYear.name }}: {{ selectedYear.start_date.slice(0, 10) }} – {{ selectedYear.end_date.slice(0, 10) }}</span><span v-if="filters.date < today" class="mt-1 block text-[11px] font-semibold text-amber-800">Past date · automatic arrival is off</span></label>
                    <label v-if="kind === 'student'" class="text-xs font-semibold text-[#708496]">Academic year<div class="mt-1"><TimetableSelect v-model="filters.year_id" :disabled="form.processing" label="Academic year" :options="years.map(y => ({ value: y.id, label: y.name }))" /></div></label>
                    <label class="text-xs font-semibold text-[#708496]">{{ kind === 'staff' ? 'Staff category' : 'Class & section' }}<div class="mt-1"><TimetableSelect v-if="kind === 'staff'" :model-value="filters.category_id ?? ''" @update:model-value="filters.category_id = Number($event) || null" label="Staff category" searchable :options="[{ value: '', label: 'All categories' }, ...categories.map(c => ({ value: c.id, label: c.name }))]" /><TimetableSelect v-else :model-value="filters.section_id ?? ''" @update:model-value="filters.section_id = Number($event) || null" label="Class & section" searchable :options="[{ value: '', label: 'All classes & sections' }, ...sections.map(s => ({ value: s.id, label: `${s.class_name} · ${s.name}` }))]" /></div></label>
                    <label class="text-xs font-semibold text-[#708496]">Attendance status<div class="mt-1"><TimetableSelect v-model="filters.status" label="Attendance status" :options="[{ value: 'all', label: 'All statuses' }, { value: 'unmarked', label: 'Not marked' }, { value: 'not_started', label: 'Starts later' }, ...displayStatuses]" /></div></label>
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-[#edf1f4] pt-4"><label class="relative min-w-60 flex-1"><span class="sr-only">Search by name or ID</span><Search class="absolute left-3 top-3 size-4 text-[#708496]" /><input v-model="filters.search" type="search" placeholder="Search by name or ID…" :class="field" class="pl-9" /></label><span class="text-xs text-[#708496]">{{ marked }} of {{ eligible }} attendance statuses saved · {{ summary.half_day ?? 0 }} half day</span><div class="h-2 w-28 overflow-hidden rounded-full bg-slate-100" role="progressbar" :aria-valuenow="marked" :aria-valuemax="eligible" aria-valuemin="0" aria-label="Attendance statuses saved"><div class="h-full rounded-full bg-[#168f82] transition-all" :style="{ width: `${eligible ? marked / eligible * 100 : 0}%` }" /></div></div>
            </section>
            <div v-if="holidays.length || filters.date > today" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"><CalendarDays class="mr-2 inline size-4" />{{ filters.date > today ? 'Future dates are view only. Attendance can be saved on the day or retrospectively.' : `School holiday · ${holidays.join(', ')}. Only mark attendance if school activities took place.` }}</div>
            <section class="rounded-2xl border border-[#dfe8ed] bg-white shadow-sm" :aria-busy="loading">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#edf1f4] p-4"><div><h2 class="font-semibold">{{ kind === 'staff' ? 'Team register' : 'Class register' }}</h2><p class="mt-1 text-xs text-[#708496]">{{ loading ? 'Updating register…' : filters.date === today ? 'Choose Present, Late, or Half day to capture today’s arrival time, then save.' : 'Past dates need a known arrival time entered with Edit times; then save.' }}</p></div><button :disabled="disabled || !bulkPresentCandidates.length" @click="bulkPresent" class="flex items-center gap-2 rounded-xl bg-[#e8f5f2] px-4 py-2.5 text-sm font-semibold text-[#11796f] disabled:opacity-40"><Check class="size-4" />{{ bulkPresentLabel }}</button></div>
                <div v-if="selected.length" class="flex flex-wrap items-center gap-2 border-b border-[#edf1f4] bg-[#f4faf8] px-4 py-3"><span class="mr-2 text-xs font-semibold text-[#11796f]">{{ selected.length }} selected</span><button v-for="s in statuses" :key="s.value" type="button" :disabled="disabled || !canBulkStatus(s.value)" @click="bulkStatus(s.value)" class="rounded-lg border border-[#cde2dc] bg-white px-3 py-1.5 text-xs font-semibold text-[#25445d] hover:border-[#168f82] disabled:opacity-40">{{ s.label }}</button><button type="button" class="ml-auto text-xs font-semibold text-[#708496] hover:underline" @click="selected = []">Clear selection</button></div>
                <div class="overflow-x-auto"><table class="w-full min-w-[920px] text-sm"><thead class="bg-[#f7fafb] text-left text-xs text-[#708496]"><tr><th class="p-4"><input type="checkbox" aria-label="Select everyone on this page" :checked="allSelected" @change="selected = allSelected ? [] : people.data.filter(p => p.can_mark && p.status !== 'leave').map(p => p.person_id)" /></th><th class="py-4">{{ kind === 'staff' ? 'Staff member' : 'Student' }}</th><th>Mark attendance</th><th>Arrival / early departure</th><th class="pr-4 text-right">Manage</th></tr></thead><tbody class="divide-y divide-[#edf1f4]">
                    <tr v-for="p in people.data" :key="p.person_id" class="transition-colors hover:bg-[#f8fbfc]" :class="drafts[p.person_id] ? 'bg-[#f0faf7]' : ''"><td class="p-4"><input v-model="selected" type="checkbox" :value="p.person_id" :disabled="!p.can_mark || p.status === 'leave'" :aria-label="`Select ${p.first_name} ${p.last_name}`" /></td><td class="py-4 pr-3"><Link :href="`/admin/${kind === 'staff' ? 'staff' : 'students'}/${p.profile_id}`" class="flex items-center gap-3"><img v-if="p.photo" :src="p.photo" alt="" loading="lazy" class="size-10 rounded-full object-cover" /><span v-else class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#e8f5f2] text-xs font-bold text-[#168f82]">{{ p.first_name[0] }}{{ p.last_name?.[0] }}</span><div><p class="font-semibold">{{ p.first_name }} {{ p.last_name }}</p><p class="mt-1 font-mono text-[11px] text-[#708496]">{{ p.code }}</p><p class="mt-0.5 text-[11px] text-[#708496]">{{ p.subtitle }} · {{ p.group_name }}</p></div></Link><Link v-if="p.can_mark && p.status !== 'leave'" :href="`/admin/attendance/leaves?kind=${kind}&person_id=${p.person_id}`" class="mt-1 inline-block text-[11px] font-semibold text-indigo-700 hover:underline">Plan leave</Link><p v-if="!p.can_mark" class="mt-2 text-[11px] font-semibold text-amber-800">{{ p.date_outside_year ? 'Admission date is after this academic year' : (kind === 'student' ? 'Admitted' : 'Hired') + ' ' + p.eligibility_date }} · <Link :href="`/admin/${kind === 'staff' ? 'staff' : 'students'}/${p.profile_id}`" class="underline">Review profile</Link></p></td><td class="py-3 pr-3"><div class="flex gap-1"><span v-if="p.status === 'leave'" class="rounded-lg bg-indigo-50 px-3 py-2 text-xs font-semibold text-indigo-800">Approved leave</span><button v-if="p.status !== 'leave'" v-for="s in statuses" :key="s.value" :disabled="disabled || !p.can_mark" :aria-pressed="(drafts[p.person_id]?.status ?? p.status) === s.value" @click="mark(p, s.value)" class="rounded-lg px-2.5 py-2 text-xs font-semibold transition disabled:opacity-40" :class="(drafts[p.person_id]?.status ?? p.status) === s.value ? `${s.color} ring-1` : 'text-[#708496] hover:bg-slate-100'">{{ s.label }}</button></div><p class="mt-2 text-[11px]" :class="drafts[p.person_id] ? 'text-[#168f82]' : 'text-[#708496]'">{{ drafts[p.person_id] ? 'Unsaved change' : p.status === 'not_started' ? 'Starts later' : p.status === 'unmarked' ? 'Not marked' : 'Saved' }}<span v-if="p.notes"> · {{ p.notes.slice(0, 45) }}</span></p></td><td class="min-w-40 py-3 pr-3 text-xs tabular-nums text-[#708496]"><div class="font-semibold text-[#365168]">{{ (drafts[p.person_id]?.check_in ?? p.check_in)?.slice(0, 5) || '—' }}<span v-if="canDepart(drafts[p.person_id]?.status ?? p.status)"> <span class="mx-1 text-[#a5b5bd]">→</span> {{ (drafts[p.person_id]?.check_out ?? p.check_out)?.slice(0, 5) || '—' }}</span></div><p v-if="missingArrivalFor(p)" class="mt-1 font-medium text-amber-700">Arrival not recorded</p><div v-if="filters.date === today && p.can_mark && !disabled" class="mt-2 flex flex-wrap gap-1"><button v-if="!((drafts[p.person_id]?.check_in ?? p.check_in)) && (drafts[p.person_id]?.status ?? p.status) !== 'absent'" type="button" @click="quickArrival(p)" class="rounded-md bg-[#e8f5f2] px-2 py-1 font-semibold text-[#11796f] hover:bg-[#d5eee7]">Arrive now</button><button v-if="canDepart(drafts[p.person_id]?.status ?? p.status) && (drafts[p.person_id]?.check_in ?? p.check_in) && !(drafts[p.person_id]?.check_out ?? p.check_out)" type="button" @click="quickDeparture(p)" class="rounded-md bg-[#eef3fa] px-2 py-1 font-semibold text-[#365b86] hover:bg-[#dfe9f7]">Depart now</button></div><button v-if="p.can_mark && p.status !== 'leave' && !disabled" type="button" @click="openEditor(p)" class="mt-2 text-xs font-semibold text-[#11796f] underline underline-offset-2 hover:text-[#075e57]">Edit times</button></td><td class="pr-3"><div class="flex justify-end gap-1"><button :disabled="disabled || !p.can_mark || p.status === 'leave'" @click="openEditor(p)" :aria-label="`Edit attendance for ${p.first_name}`" title="Times & notes" class="rounded-lg p-2 hover:bg-[#e8f5f2]"><Pencil class="size-4" /></button><button @click="history(p)" :aria-label="`Attendance history for ${p.first_name}`" title="History" class="rounded-lg p-2 hover:bg-[#e8f5f2]"><History class="size-4" /></button><button v-if="p.record_id && !p.deleted_at && p.status !== 'leave'" :disabled="disabled || changedCount > 0" @click="openDelete(p)" :aria-label="`Clear attendance for ${p.first_name}`" title="Clear saved attendance" class="rounded-lg p-2 text-rose-700 hover:bg-rose-50 disabled:opacity-30"><Trash2 class="size-4" /></button></div></td></tr>
                </tbody></table></div>
                <div v-if="!people.data.length" class="py-16 text-center"><ClipboardCheck class="mx-auto mb-3 size-9 text-[#91a1ad]" /><p class="font-semibold">No people match this register</p><p class="mt-2 text-sm text-[#708496]">Try another academic year, class or search. Add people through the school directory.</p></div>
                <footer class="flex items-center justify-between border-t border-[#edf1f4] p-4 text-xs text-[#708496]"><span>{{ people.from ?? 0 }}–{{ people.to ?? 0 }} of {{ people.total }}</span><div class="flex items-center gap-3"><button aria-label="Previous page" :disabled="people.current_page <= 1 || loading" @click="navigate(people.current_page - 1)" class="rounded-lg border p-2 disabled:opacity-30"><ChevronLeft class="size-4" /></button><span>Page {{ people.current_page }} / {{ people.last_page }}</span><button aria-label="Next page" :disabled="people.current_page >= people.last_page || loading" @click="navigate(people.current_page + 1)" class="rounded-lg border p-2 disabled:opacity-30"><ChevronRight class="size-4" /></button></div></footer>
            </section>
            <div class="sticky bottom-3 z-30 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#cde2dc] bg-white/95 p-4 shadow-lg backdrop-blur"><div class="text-sm"><span class="mr-2 inline-block size-2 rounded-full" :class="changedCount ? 'bg-amber-500' : 'bg-emerald-500'" />{{ changedCount ? `${changedCount} unsaved changes` : 'No changes to save' }}<p class="mt-1 text-xs text-[#708496]">{{ !changedCount ? filters.date === today ? 'Click Present, Late, or Half day to capture an arrival now, or use Edit times to correct it.' : 'Saved statuses do not need saving again. Use Edit times to record or correct past times.' : corrections && !correctionReason.trim() ? 'Enter a correction reason to save changes to existing records.' : 'Review and save your changes. Every saved change has a history.' }}</p></div><input v-if="corrections" v-model="correctionReason" maxlength="500" placeholder="Reason for correcting saved records" aria-label="Correction reason" :class="field" class="max-w-sm" /><div class="flex gap-2"><button v-if="changedCount" @click="clearDrafts" :disabled="form.processing" class="rounded-xl border px-4 py-2.5 text-sm">Discard</button><button @click="save" :disabled="!changedCount || disabled || (corrections && !correctionReason.trim())" class="flex items-center gap-2 rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-40"><Check class="size-4" />{{ form.processing ? 'Saving…' : 'Save attendance' }}</button></div></div>
        </div>

        <Dialog v-model:open="editorOpen"><DialogContent class="sm:max-w-lg"><DialogHeader><DialogTitle>Attendance details</DialogTitle><DialogDescription>{{ editor?.first_name }} {{ editor?.last_name }} · {{ filters.date }}</DialogDescription></DialogHeader><div class="space-y-4"><TimetableSelect v-model="edit.status" label="Attendance status" :options="statuses" /><div class="grid gap-3" :class="canDepart(edit.status) ? 'grid-cols-2' : 'grid-cols-1'"><label v-if="edit.status !== 'absent'" class="text-sm">Arrival<input v-model="edit.check_in" type="time" :class="field" class="mt-1" /></label><label v-if="canDepart(edit.status)" class="text-sm">Early departure<input v-model="edit.check_out" type="time" :class="field" class="mt-1" /></label></div><p v-if="timeError" role="alert" class="text-xs text-rose-700">{{ timeError }}</p><p class="text-xs text-[#708496]">Times use school local time (Asia/Karachi). Early departure is available only for Excused or Half day and must be later than arrival.</p><label class="block text-sm">Note<textarea v-model="edit.notes" maxlength="1000" :class="field" class="mt-1" rows="3" placeholder="Optional attendance note" /></label><button @click="applyEdit" class="w-full rounded-xl bg-[#168f82] py-3 font-semibold text-white">Apply to draft</button></div></DialogContent></Dialog>
        <Dialog v-model:open="deleteOpen"><DialogContent><DialogHeader><DialogTitle>Clear this attendance mark?</DialogTitle><DialogDescription>{{ deletePerson?.first_name }} {{ deletePerson?.last_name }} will return to “Not marked”. The change history will be retained.</DialogDescription></DialogHeader><label class="text-sm">Reason<textarea v-model="deleting.reason" maxlength="500" :class="field" class="mt-1" rows="3" /></label><p v-for="error in Object.values(deleting.errors)" :key="error" class="text-sm text-rose-700">{{ error }}</p><button @click="remove" :disabled="deleting.processing || !deleting.reason.trim()" class="rounded-xl bg-rose-700 py-3 font-semibold text-white disabled:opacity-40">{{ deleting.processing ? 'Clearing…' : 'Clear attendance' }}</button></DialogContent></Dialog>
        <Dialog v-model:open="historyOpen"><DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-2xl"><DialogHeader><DialogTitle>{{ historyName }} · Attendance history</DialogTitle><DialogDescription>Latest 90 recorded days and 100 changes. Cleared records remain visible here.</DialogDescription></DialogHeader><p v-if="historyLoading" class="py-10 text-center text-sm">Loading history…</p><p v-else-if="historyError" role="alert" class="text-sm text-rose-700">{{ historyError }}</p><template v-else><p v-if="!historyData.records.length" class="py-8 text-center text-sm text-[#708496]">No attendance has been recorded yet.</p><div v-for="r in historyData.records" :key="r.id" class="flex items-start justify-between gap-3 rounded-xl border p-3 text-sm"><div><p class="font-semibold">{{ r.attendance_date }}</p><p class="mt-1 text-xs text-[#708496]">{{ r.check_in || '—' }} / {{ r.check_out || '—' }}</p><p v-if="r.notes" class="mt-1 text-xs">{{ r.notes }}</p></div><span class="rounded-full px-3 py-1 text-xs font-semibold" :class="statusInfo(r.deleted_at ? 'unmarked' : r.status).color">{{ r.deleted_at ? 'Cleared' : statusInfo(r.status).label }}</span></div><h3 v-if="historyData.changes.length" class="mt-3 font-semibold">Change history</h3><div v-for="(change, i) in historyData.changes" :key="i" class="border-l-2 border-[#b5dfd5] pl-3 text-xs"><p class="font-semibold">{{ change.actor }} · {{ change.action }}</p><p class="mt-1 text-[#708496]">{{ change.created_at }} UTC</p><p v-if="change.reason" class="mt-1">{{ change.reason }}</p></div></template></DialogContent></Dialog>
    </SchoolAdminLayout>
</template>
