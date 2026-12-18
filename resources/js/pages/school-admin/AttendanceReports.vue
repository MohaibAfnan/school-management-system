<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, BarChart3, ChevronLeft, ChevronRight, Clock3, Download, History, Search, UsersRound } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';
import AttendanceLogList from '@/components/AttendanceLogList.vue';
import TimetableSelect from '@/components/TimetableSelect.vue';

type Filters = { kind: 'student' | 'staff'; from: string; to: string; year_id: number | null; section_id: number | null; category_id: number | null; status: string; search: string; tab: 'overview' | 'logs'; log_action: string };
type Entry = { id: number; profile_id: number; attendance_date: string; first_name: string; last_name: string; code: string; class_name?: string; section_name?: string; category_name?: string; status: string; check_in: string | null; check_out: string | null; notes: string | null };
type Daily = { attendance_date: string; recorded: number; absent: number; arrivals: number; departures: number };
const props = defineProps<{
    schoolName: string; today: string; filters: Filters;
    years: { id: number; name: string }[];
    sections: { id: number; name: string; class_name: string }[];
    categories: { id: number; name: string }[];
    summary: Record<string, number | null>;
    daily: Daily[];
    entries: { data: Entry[]; total: number; from: number | null; to: number | null; current_page: number; last_page: number };
    logs: { data: { id: number; event: string; reason: string | null; changed_at: string; actor_name: string; attendance_date: string; profile_id: number; first_name: string; last_name: string; code: string; class_name?: string; section_name?: string; category_name?: string; changes: { label: string; before: string | null; after: string | null }[] }[]; total: number; from: number | null; to: number | null; current_page: number; last_page: number } | null;
}>();
const filters = reactive({ ...props.filters });
const loading = ref(false);
const today = props.today;
const query = computed(() => Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== null && value !== '')));
const exportUrl = computed(() => '/admin/attendance/reports/export?' + new URLSearchParams(Object.entries(props.filters).filter(([, value]) => value !== null).map(([key, value]) => [key, String(value)])).toString());
const registerUrl = computed(() => '/admin/attendance/' + filters.kind + '?' + new URLSearchParams(Object.entries({ date: filters.to, year_id: filters.kind === 'student' ? filters.year_id : null, section_id: filters.kind === 'student' ? filters.section_id : null, category_id: filters.kind === 'staff' ? filters.category_id : null }).filter(([, value]) => value !== null).map(([key, value]) => [key, String(value)])).toString());
const count = (key: string) => Number(props.summary[key] ?? 0);
const attendanceRate = computed(() => count('recorded') > count('leave') ? Math.round((count('present') + count('late') + count('half_day') * 0.5) / (count('recorded') - count('leave')) * 100) : 0);
const awaitingDeparture = computed(() => count('awaiting_departure'));
const chartDays = computed(() => props.daily.slice(-14));
const chartMax = computed(() => Math.max(1, ...chartDays.value.map(day => Number(day.recorded))));
const rangeTooLong = computed(() => filters.from && filters.to && (Date.parse(filters.to + 'T00:00:00Z') - Date.parse(filters.from + 'T00:00:00Z')) / 86400000 > 365);
const statusOptions = [
    { value: 'all', label: 'All statuses' }, { value: 'present', label: 'Present' },
    { value: 'absent', label: 'Absent' }, { value: 'late', label: 'Late' },
    { value: 'excused', label: 'Excused' }, { value: 'half_day', label: 'Half day' }, { value: 'leave', label: 'Approved leave' },
];
function statusStyle(status: string) {
    return ({ present: 'bg-emerald-50 text-emerald-800', absent: 'bg-rose-50 text-rose-800', late: 'bg-amber-50 text-amber-800', excused: 'bg-blue-50 text-blue-800', half_day: 'bg-violet-50 text-violet-800', leave: 'bg-indigo-50 text-indigo-800' })[status] ?? 'bg-slate-100 text-slate-700';
}
function statusLabel(status: string) { return statusOptions.find(option => option.value === status)?.label ?? status; }
function setKind(kind: 'student' | 'staff') { filters.kind = kind; filters.status = 'all'; filters.search = ''; }
function setTab(tab: 'overview' | 'logs') { filters.tab = tab; filters.status = 'all'; }
function navigate(page = 1) {
    if (!filters.from || !filters.to || filters.from > filters.to || filters.to > today || rangeTooLong.value) return;
    router.get('/admin/attendance/reports', { ...query.value, page }, { preserveState: true, preserveScroll: true,
        onStart: () => loading.value = true, onFinish: () => loading.value = false });
}
let timer: ReturnType<typeof setTimeout>;
let syncing = false;
watch(() => [filters.kind, filters.from, filters.to, filters.year_id, filters.section_id, filters.category_id, filters.status, filters.search, filters.tab, filters.log_action], () => {
    if (syncing) return;
    clearTimeout(timer); timer = setTimeout(() => navigate(), 350);
});
watch(() => props.filters, updated => { syncing = true; Object.assign(filters, updated); nextTick(() => syncing = false); }, { flush: 'sync' });
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <Head title="Attendance reports" />
    <SchoolAdminLayout title="Attendance reports" :school-name="schoolName">
        <div class="mx-auto max-w-7xl space-y-5 pb-10 text-[#17324d]" :class="filters.kind === 'staff' ? 'attendance-staff' : 'attendance-student'">
            <header class="flex flex-wrap items-end justify-between gap-4">
                <div><p class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.16em]" :class="filters.kind === 'staff' ? 'text-indigo-700' : 'text-[#168f82]'"><BarChart3 class="size-4" /> {{ filters.kind === 'staff' ? 'Team attendance' : 'Student attendance' }}</p><h1 class="mt-2 text-3xl font-semibold tracking-tight">Attendance reports</h1><p class="mt-2 text-sm text-[#708496]">{{ filters.kind === 'staff' ? 'Review staff presence, punctuality, and every saved change.' : 'Review learner attendance, arrival times, and every saved change.' }}</p></div>
                <div class="flex flex-wrap gap-2"><Link :href="registerUrl" class="inline-flex items-center gap-2 rounded-xl border border-[#d5e0e8] bg-white px-4 py-2.5 text-sm font-semibold"><ArrowLeft class="size-4" />Daily register</Link><a v-if="filters.tab === 'overview'" :href="exportUrl" class="inline-flex items-center gap-2 rounded-xl bg-[#17324d] px-4 py-2.5 text-sm font-semibold text-white"><Download class="size-4" />Download saved marks CSV</a></div>
            </header>
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#dfe8ed] bg-white p-2 shadow-sm">
                <div class="flex gap-1" aria-label="Report for"><button type="button" :aria-pressed="filters.kind === 'student'" @click="setKind('student')" class="rounded-xl px-4 py-2.5 text-sm font-semibold transition" :class="filters.kind === 'student' ? 'bg-[#e8f5f2] text-[#0d7469]' : 'text-[#61798b] hover:bg-[#f4f7f9]'">Students</button><button type="button" :aria-pressed="filters.kind === 'staff'" @click="setKind('staff')" class="rounded-xl px-4 py-2.5 text-sm font-semibold transition" :class="filters.kind === 'staff' ? 'bg-indigo-50 text-indigo-800' : 'text-[#61798b] hover:bg-[#f4f7f9]'">Staff & teachers</button></div>
                <div class="flex gap-1" aria-label="Report view"><button type="button" :aria-pressed="filters.tab === 'overview'" @click="setTab('overview')" class="flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition" :class="filters.tab === 'overview' ? 'bg-[#17324d] text-white' : 'text-[#61798b] hover:bg-[#f4f7f9]'"><BarChart3 class="size-4" />Overview</button><button type="button" :aria-pressed="filters.tab === 'logs'" @click="setTab('logs')" class="flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition" :class="filters.tab === 'logs' ? 'bg-[#17324d] text-white' : 'text-[#61798b] hover:bg-[#f4f7f9]'"><History class="size-4" />Detailed logs</button></div>
            </div>
            <section class="rounded-2xl border border-[#dfe8ed] bg-white p-5 shadow-sm" :class="filters.kind === 'staff' ? 'border-l-4 border-l-indigo-400' : 'border-l-4 border-l-emerald-400'" aria-label="Report filters">
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="text-xs font-semibold text-[#708496]">From<input v-model="filters.from" type="date" :max="filters.to" class="mt-1 block h-11 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#17324d]" /></label>
                    <label class="text-xs font-semibold text-[#708496]">To<input v-model="filters.to" type="date" :min="filters.from" :max="today" class="mt-1 block h-11 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm text-[#17324d]" /></label>
                    <label class="text-xs font-semibold text-[#708496]">Status<TimetableSelect v-model="filters.status" label="Status" :options="statusOptions" /></label>
                    <label v-if="filters.kind === 'student'" class="text-xs font-semibold text-[#708496]">Academic year<TimetableSelect v-model="filters.year_id" label="Academic year" :options="years.map(year => ({ value: year.id, label: year.name }))" /></label>
                    <label v-if="filters.kind === 'student'" class="text-xs font-semibold text-[#708496]">Class & section<TimetableSelect :model-value="filters.section_id ?? ''" @update:model-value="filters.section_id = Number($event) || null" label="Class & section" searchable :options="[{ value: '', label: 'All classes & sections' }, ...sections.map(section => ({ value: section.id, label: `${section.class_name} · ${section.name}` }))]" /></label>
                    <label v-if="filters.kind === 'staff'" class="text-xs font-semibold text-[#708496]">Staff category<TimetableSelect :model-value="filters.category_id ?? ''" @update:model-value="filters.category_id = Number($event) || null" label="Staff category" searchable :options="[{ value: '', label: 'All categories' }, ...categories.map(category => ({ value: category.id, label: category.name }))]" /></label>
                    <label class="relative text-xs font-semibold text-[#708496]">Search by name or ID<Search class="absolute left-3 top-9 size-4 text-[#708496]" /><input v-model="filters.search" type="search" placeholder="Name or ID..." class="mt-1 block h-11 w-full rounded-xl border border-[#d5e0e8] bg-white pl-9 pr-3 text-sm font-normal text-[#17324d]" /></label>
                    <label v-if="filters.tab === 'logs'" class="text-xs font-semibold text-[#708496]">Action<TimetableSelect v-model="filters.log_action" label="Action" :options="[{ value: 'all', label: 'All actions' }, { value: 'created', label: 'Created' }, { value: 'updated', label: 'Updated / restored' }, { value: 'deleted', label: 'Cleared' }]" /></label>
                </div>
                <p v-if="filters.from > filters.to" class="mt-3 text-xs text-rose-700">The start date must be before the end date.</p><p v-else-if="rangeTooLong" class="mt-3 text-xs text-rose-700">Choose up to 366 days at a time.</p><p v-else class="mt-3 text-xs text-[#708496]">{{ loading ? 'Updating report…' : 'Results update as you change filters.' }} {{ filters.tab === 'logs' ? 'The date range filters when changes happened. Status means the status after that change.' : 'The date range filters attendance days. Only saved, uncleared marks are included.' }}</p>
            </section>
            <AttendanceLogList v-if="filters.tab === 'logs' && logs" :kind="filters.kind" :logs="logs" :loading="loading" @page="navigate" />
            <div v-else-if="filters.tab === 'logs'" role="status" class="rounded-2xl border border-[#dfe8ed] bg-white p-10 text-center text-sm text-[#708496]">Loading detailed activity…</div>
            <section v-if="filters.tab === 'overview'" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Attendance totals">
                <div v-for="item in [{ label: 'Recorded marks', value: count('recorded'), icon: UsersRound }, { label: 'Attendance rate', value: attendanceRate + '%', icon: BarChart3 }, { label: 'Arrivals recorded', value: count('arrivals'), icon: Clock3 }, { label: 'Early departures', value: count('departures'), icon: Clock3 }]" :key="item.label" class="rounded-2xl border border-[#dfe8ed] bg-white p-5 shadow-sm"><component :is="item.icon" class="size-5" :class="filters.kind === 'staff' ? 'text-indigo-600' : 'text-[#168f82]'" /><p class="mt-3 text-3xl font-semibold tabular-nums">{{ item.value }}</p><p class="mt-1 text-xs text-[#708496]">{{ item.label }}</p></div>
            </section>
            <div v-if="filters.tab === 'overview'" class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
                <section class="rounded-2xl border border-[#dfe8ed] bg-white p-5 shadow-sm"><div class="flex items-center justify-between gap-3"><div><h2 class="font-semibold">Daily activity</h2><p class="mt-1 text-xs text-[#708496]">Latest 14 days with recorded attendance</p></div><span class="text-xs text-[#708496]">{{ count('people') }} people</span></div><div v-if="chartDays.length" class="mt-6 flex h-44 items-end gap-2 border-b border-[#dfe8ed] pb-2"><div v-for="day in chartDays" :key="day.attendance_date" class="group flex min-w-0 flex-1 flex-col items-center justify-end gap-1" :title="`${day.attendance_date}: ${day.recorded} marks, ${day.absent} absent, ${day.arrivals} arrivals, ${day.departures} departures`"><span class="text-[10px] tabular-nums text-[#708496]">{{ day.recorded }}</span><div class="w-full max-w-10 rounded-t-md bg-[#21a494] transition-colors group-hover:bg-[#137b70]" :style="{ height: `${Math.max(6, Number(day.recorded) / chartMax * 110)}px` }" /><span class="truncate text-[10px] text-[#708496]">{{ day.attendance_date.slice(5) }}</span></div></div><p v-else class="flex h-44 items-center justify-center text-sm text-[#708496]">No attendance recorded in this range.</p></section>
                <section class="rounded-2xl border border-[#dfe8ed] bg-white p-5 shadow-sm"><h2 class="font-semibold">Status breakdown</h2><p class="mt-1 text-xs text-[#708496]">Among the saved marks matching these filters</p><div class="mt-4 space-y-2"><div v-for="status in statusOptions.slice(1)" :key="status.value" class="flex items-center justify-between rounded-xl bg-[#f7fafb] px-3 py-2 text-sm"><span>{{ status.label }}</span><strong class="tabular-nums">{{ count(status.value) }}</strong></div></div><p class="mt-4 border-t border-[#edf1f4] pt-3 text-xs leading-5 text-[#708496]">{{ awaitingDeparture }} Excused or Half day {{ awaitingDeparture === 1 ? 'arrival has' : 'arrivals have' }} no departure time. Present and Late records only need an arrival time. Attendance rate counts half days as half a day.</p></section>
            </div>
            <section v-if="filters.tab === 'overview'" class="overflow-hidden rounded-2xl border border-[#dfe8ed] bg-white shadow-sm"><div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#edf1f4] p-5"><div><h2 class="font-semibold">Recorded attendance</h2><p class="mt-1 text-xs text-[#708496]">{{ entries.total }} records · latest first</p></div><span class="text-xs text-[#708496]">{{ filters.from }} to {{ filters.to }}</span></div><div class="overflow-x-auto"><table class="w-full min-w-[850px] text-left text-sm"><thead class="bg-[#f7fafb] text-xs font-semibold text-[#708496]"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">{{ filters.kind === 'student' ? 'Student' : 'Staff member' }}</th><th class="px-4 py-3">Class / category</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Arrival</th><th class="px-4 py-3">Early departure</th><th class="px-4 py-3">Note</th></tr></thead><tbody class="divide-y divide-[#edf1f4]"><tr v-for="entry in entries.data" :key="entry.id" class="hover:bg-[#f9fcfc]"><td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ entry.attendance_date }}</td><td class="px-4 py-3"><Link :href="`/admin/${filters.kind === 'student' ? 'students' : 'staff'}/${entry.profile_id}`" class="font-semibold text-[#0d7469] hover:underline">{{ entry.first_name }} {{ entry.last_name }}</Link><p class="mt-1 font-mono text-[11px] text-[#708496]">{{ entry.code }}</p></td><td class="px-4 py-3">{{ filters.kind === 'student' ? `${entry.class_name} · ${entry.section_name}` : entry.category_name }}</td><td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="statusStyle(entry.status)">{{ statusLabel(entry.status) }}</span></td><td class="px-4 py-3 tabular-nums">{{ entry.check_in?.slice(0, 5) || '—' }}</td><td class="px-4 py-3 tabular-nums">{{ entry.check_out?.slice(0, 5) || '—' }}</td><td class="max-w-52 truncate px-4 py-3 text-[#708496]" :title="entry.notes ?? ''">{{ entry.notes || '—' }}</td></tr></tbody></table></div><div v-if="!entries.data.length" class="p-12 text-center text-sm text-[#708496]">No saved attendance matches these filters.</div><footer class="flex items-center justify-between border-t border-[#edf1f4] p-4 text-xs text-[#708496]"><span>{{ entries.from ?? 0 }}–{{ entries.to ?? 0 }} of {{ entries.total }}</span><div class="flex items-center gap-3"><button aria-label="Previous page" :disabled="entries.current_page <= 1 || loading" @click="navigate(entries.current_page - 1)" class="rounded-lg border p-2 disabled:opacity-30"><ChevronLeft class="size-4" /></button><span>Page {{ entries.current_page }} / {{ entries.last_page }}</span><button aria-label="Next page" :disabled="entries.current_page >= entries.last_page || loading" @click="navigate(entries.current_page + 1)" class="rounded-lg border p-2 disabled:opacity-30"><ChevronRight class="size-4" /></button></div></footer></section>
        </div>
    </SchoolAdminLayout>
</template>
