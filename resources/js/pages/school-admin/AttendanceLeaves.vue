<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { CalendarDays, ChevronLeft, ChevronRight, Plus, Search, X } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';
import TimetableSelect from '@/components/TimetableSelect.vue';

type Kind = 'student' | 'staff';
type Leave = { id: number; starts_on: string; ends_on: string; type: string; reason: string | null; status: string; code: string; profile_id: number; first_name: string; last_name: string };
type Person = { id: number; code: string; first_name: string; last_name: string; detail: string | null };
const props = defineProps<{ schoolName: string; today: string; filters: { kind: Kind; status: string; search: string }; types: Record<Kind, Record<string, string>>; preselectedPerson: Person | null; leaves: { data: Leave[]; total: number; current_page: number; last_page: number; from: number | null; to: number | null } }>();
const page = usePage();
const flash = computed(() => (page.props.flash as { success?: string } | undefined)?.success);
const filters = reactive({ ...props.filters });
const dialog = ref(false);
const month = ref(props.today.slice(0, 7));
const personSearch = ref('');
const people = ref<Person[]>([]);
const searching = ref(false);
const selectedPerson = ref<Person | null>(null);
let settingPerson = false;
const form = useForm<{ kind: Kind; person_id: number | null; starts_on: string; ends_on: string; type: string; reason: string }>({ kind: props.filters.kind, person_id: null, starts_on: '', ends_on: '', type: 'sick', reason: '' });
const cancelling = useForm({ reason: '' });
const cancelTarget = ref<Leave | null>(null);
const typeOptions = computed(() => Object.entries(props.types[form.kind]).map(([value, label]) => ({ value, label })));
const monthTitle = computed(() => new Intl.DateTimeFormat('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(month.value + '-01T12:00:00Z')));
const days = computed(() => {
    const [year, m] = month.value.split('-').map(Number);
    const first = new Date(Date.UTC(year, m - 1, 1));
    const start = (first.getUTCDay() + 6) % 7;
    return Array.from({ length: 42 }, (_, i) => {
        const date = new Date(Date.UTC(year, m - 1, i - start + 1));
        return { key: date.toISOString().slice(0, 10), current: date.getUTCMonth() === m - 1 };
    });
});
function shiftMonth(offset: number) { const [year, m] = month.value.split('-').map(Number); month.value = new Date(Date.UTC(year, m - 1 + offset, 1)).toISOString().slice(0, 7); }
function chooseDay(date: string) {
    if (!form.starts_on || form.ends_on || date < form.starts_on) { form.starts_on = date; form.ends_on = ''; }
    else form.ends_on = date;
}
function open() { form.reset(); form.clearErrors(); form.kind = filters.kind; form.type = 'sick'; selectedPerson.value = null; personSearch.value = ''; people.value = []; month.value = props.today.slice(0, 7); dialog.value = true; }
function selectPerson(person: Person) { settingPerson = true; personSearch.value = `${person.first_name} ${person.last_name}`; selectedPerson.value = person; form.person_id = person.id; people.value = []; }
function save() { if (!form.ends_on) form.ends_on = form.starts_on; form.post('/admin/attendance/leaves', { preserveScroll: true, onSuccess: () => { dialog.value = false; form.reset(); } }); }
function cancelLeave() { if (!cancelTarget.value) return; cancelling.post(`/admin/attendance/leaves/${cancelTarget.value.id}/cancel`, { preserveScroll: true, onSuccess: () => { cancelTarget.value = null; cancelling.reset(); } }); }
function navigate(page = 1) { router.get('/admin/attendance/leaves', { ...filters, page }, { preserveState: true, preserveScroll: true }); }
let filterTimer: ReturnType<typeof setTimeout>;
let searchTimer: ReturnType<typeof setTimeout>;
let controller: AbortController | null = null;
watch(() => [filters.kind, filters.status, filters.search], () => { clearTimeout(filterTimer); filterTimer = setTimeout(() => navigate(), 300); });
watch(() => props.filters, updated => Object.assign(filters, updated));
watch(personSearch, value => {
    if (settingPerson) { settingPerson = false; return; }
    clearTimeout(searchTimer); controller?.abort(); selectedPerson.value = null;
    if (value.trim().length < 2) { people.value = []; searching.value = false; return; }
    searchTimer = setTimeout(async () => {
        controller = new AbortController(); searching.value = true;
        try { const response = await fetch(`/admin/attendance/leaves/people?${new URLSearchParams({ kind: form.kind, search: value.trim() })}`, { signal: controller.signal, credentials: 'same-origin' }); if (response.ok) people.value = await response.json(); }
        catch (error) { if (!(error instanceof DOMException && error.name === 'AbortError')) people.value = []; }
        finally { searching.value = false; }
    }, 250);
});
watch(() => form.kind, () => { personSearch.value = ''; form.person_id = null; });
onBeforeUnmount(() => { clearTimeout(filterTimer); clearTimeout(searchTimer); controller?.abort(); });
onMounted(() => { if (props.preselectedPerson) { open(); selectPerson(props.preselectedPerson); } });
</script>

<template>
    <Head title="Leave management" />
    <SchoolAdminLayout title="Leave management" :school-name="schoolName">
        <div class="mx-auto max-w-7xl space-y-5 pb-10 text-[#17324d]">
            <header class="flex flex-wrap items-end justify-between gap-4"><div><p class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.14em] text-indigo-700"><CalendarDays class="size-4" /> Attendance planning</p><h1 class="mt-2 text-3xl font-semibold tracking-tight">Leave management</h1><p class="mt-2 max-w-2xl text-sm text-[#708496]">Choose a person, a leave type, and one day or a date range. Approved days appear in attendance and reports.</p></div><button type="button" @click="open" class="inline-flex items-center gap-2 rounded-xl bg-[#17324d] px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[#25445d]"><Plus class="size-4" /> Add leave</button></header>
            <div v-if="flash" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ flash }}</div>
            <div class="flex flex-wrap gap-2"><Link href="/admin/attendance/student" class="rounded-xl border border-[#d5e0e8] bg-white px-4 py-2 text-sm font-semibold">Student register</Link><Link href="/admin/attendance/staff" class="rounded-xl border border-[#d5e0e8] bg-white px-4 py-2 text-sm font-semibold">Staff register</Link></div>
            <section class="rounded-2xl border border-[#dfe8ed] bg-white p-4 shadow-sm sm:p-5"><div class="grid gap-3 sm:grid-cols-3"><label class="text-xs font-semibold text-[#708496]">People<TimetableSelect v-model="filters.kind" label="People" :options="[{ value: 'student', label: 'Students' }, { value: 'staff', label: 'Staff & teachers' }]" /></label><label class="text-xs font-semibold text-[#708496]">Status<TimetableSelect v-model="filters.status" label="Status" :options="[{ value: 'all', label: 'All leave' }, { value: 'approved', label: 'Approved' }, { value: 'cancelled', label: 'Cancelled' }]" /></label><label class="relative text-xs font-semibold text-[#708496]">Search<Search class="absolute left-3 top-9 size-4" /><input v-model="filters.search" type="search" placeholder="Name or ID" class="mt-1 block h-11 w-full rounded-xl border border-[#d5e0e8] bg-white pl-9 pr-3 text-sm font-normal" /></label></div></section>
            <section class="overflow-hidden rounded-2xl border border-[#dfe8ed] bg-white shadow-sm"><div class="border-b border-[#e8eef2] p-5"><h2 class="font-semibold">{{ filters.kind === 'student' ? 'Student' : 'Staff' }} leave</h2><p class="mt-1 text-xs text-[#708496]">{{ leaves.total }} records · latest first</p></div><div v-if="!leaves.data.length" class="p-12 text-center text-sm text-[#708496]">No leave matches these filters.</div><div v-else class="divide-y divide-[#edf1f4]"><article v-for="leave in leaves.data" :key="leave.id" class="flex flex-wrap items-center justify-between gap-4 px-5 py-4 hover:bg-[#f8fbfc]"><div><Link :href="`/admin/${filters.kind === 'student' ? 'students' : 'staff'}/${leave.profile_id}`" class="font-semibold hover:underline">{{ leave.first_name }} {{ leave.last_name }}</Link><span class="ml-2 font-mono text-[11px] text-[#708496]">{{ leave.code }}</span><p class="mt-1 text-sm"><strong>{{ types[filters.kind][leave.type] ?? leave.type }}</strong> · {{ leave.starts_on }}{{ leave.ends_on !== leave.starts_on ? ` → ${leave.ends_on}` : '' }}</p><p v-if="leave.reason" class="mt-1 text-xs text-[#708496]">{{ leave.reason }}</p></div><div class="flex items-center gap-3"><span class="rounded-full px-3 py-1 text-xs font-semibold" :class="leave.status === 'approved' ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'">{{ leave.status }}</span><button v-if="leave.status === 'approved'" type="button" @click="cancelTarget = leave; cancelling.reset()" class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Cancel</button></div></article></div><footer class="flex items-center justify-between border-t border-[#edf1f4] p-4 text-xs text-[#708496]"><span>{{ leaves.from ?? 0 }}–{{ leaves.to ?? 0 }} of {{ leaves.total }}</span><div class="flex items-center gap-3"><button type="button" aria-label="Previous page" :disabled="leaves.current_page <= 1" @click="navigate(leaves.current_page - 1)" class="rounded-lg border p-2 disabled:opacity-30"><ChevronLeft class="size-4" /></button>Page {{ leaves.current_page }} / {{ leaves.last_page }}<button type="button" aria-label="Next page" :disabled="leaves.current_page >= leaves.last_page" @click="navigate(leaves.current_page + 1)" class="rounded-lg border p-2 disabled:opacity-30"><ChevronRight class="size-4" /></button></div></footer></section>
        </div>
        <div v-if="dialog" class="fixed inset-0 z-[100] flex items-end justify-center bg-[#10283c]/55 p-0 backdrop-blur-[2px] sm:items-center sm:p-4" @click.self="dialog = false"><section role="dialog" aria-modal="true" aria-labelledby="leave-title" class="max-h-[94vh] w-full max-w-2xl overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:rounded-2xl sm:p-6"><div class="flex items-start justify-between"><div><p class="text-xs font-bold uppercase tracking-wide text-indigo-700">Attendance planning</p><h2 id="leave-title" class="mt-1 text-xl font-semibold">Add approved leave</h2><p class="mt-1 text-sm text-[#708496]">The range includes every selected date. Review school holidays before approval.</p></div><button type="button" aria-label="Close" @click="dialog = false" class="rounded-lg p-2 hover:bg-slate-100"><X class="size-5" /></button></div>
            <form class="mt-5 space-y-4" @submit.prevent="save"><div class="grid gap-3 sm:grid-cols-2"><label class="text-sm font-medium">People<TimetableSelect v-model="form.kind" label="People" :options="[{ value: 'student', label: 'Student' }, { value: 'staff', label: 'Staff or teacher' }]" /></label><label class="text-sm font-medium">Leave type<TimetableSelect v-model="form.type" label="Leave type" :options="typeOptions" /></label></div><div><label class="text-sm font-medium" for="leave-person">Find {{ form.kind === 'student' ? 'student' : 'staff member' }}</label><input id="leave-person" v-model="personSearch" type="search" autocomplete="off" placeholder="Type at least two letters or an ID" class="mt-1 h-11 w-full rounded-xl border border-[#d5e0e8] px-3 text-sm" /><div v-if="selectedPerson" class="mt-2 rounded-xl border border-indigo-200 bg-indigo-50 p-3 text-sm font-semibold">Selected: {{ selectedPerson.first_name }} {{ selectedPerson.last_name }} · {{ selectedPerson.code }}</div><div v-else-if="people.length" class="mt-1 max-h-40 overflow-y-auto rounded-xl border border-[#d5e0e8] bg-white shadow-sm"><button v-for="person in people" :key="person.id" type="button" @click="selectPerson(person)" class="block w-full border-b px-3 py-2 text-left text-sm hover:bg-indigo-50">{{ person.first_name }} {{ person.last_name }} <span class="font-mono text-xs text-[#708496]">{{ person.code }} · {{ person.detail }}</span></button></div><p v-else-if="searching" class="mt-2 text-xs text-[#708496]">Searching…</p><p v-if="form.errors.person_id" class="mt-1 text-xs text-rose-700">{{ form.errors.person_id }}</p></div>
                <div class="rounded-2xl border border-[#dfe8ed] p-3"><div class="mb-3 flex items-center justify-between"><button type="button" aria-label="Previous month" @click="shiftMonth(-1)" class="rounded-lg p-2 hover:bg-slate-100"><ChevronLeft class="size-4" /></button><h3 class="font-semibold">{{ monthTitle }}</h3><button type="button" aria-label="Next month" @click="shiftMonth(1)" class="rounded-lg p-2 hover:bg-slate-100"><ChevronRight class="size-4" /></button></div><div class="grid grid-cols-7 gap-1 text-center text-xs text-[#708496]"><span v-for="day in ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']" :key="day">{{ day }}</span></div><div class="mt-2 grid grid-cols-7 gap-1"><button v-for="day in days" :key="day.key" type="button" :aria-label="`Choose ${day.key}`" :aria-pressed="day.key === form.starts_on || day.key === form.ends_on" @click="chooseDay(day.key)" class="h-9 rounded-lg text-sm tabular-nums transition hover:bg-indigo-100" :class="day.key === form.starts_on || day.key === form.ends_on ? 'bg-indigo-700 font-bold text-white hover:bg-indigo-800' : form.starts_on && form.ends_on && day.key > form.starts_on && day.key < form.ends_on ? 'bg-indigo-50 text-indigo-900' : day.current ? 'text-[#17324d]' : 'text-[#b4c0c9]'">{{ Number(day.key.slice(-2)) }}</button></div><p class="mt-2 text-center text-xs text-[#708496]">Click a start day, then an end day. One day works too.</p></div>
                <div class="grid gap-3 sm:grid-cols-2"><label class="text-sm font-medium">From<input v-model="form.starts_on" required type="date" class="mt-1 block h-11 w-full rounded-xl border border-[#d5e0e8] px-3 text-sm" /></label><label class="text-sm font-medium">To<input v-model="form.ends_on" type="date" :min="form.starts_on" class="mt-1 block h-11 w-full rounded-xl border border-[#d5e0e8] px-3 text-sm" /></label></div><label class="block text-sm font-medium">{{ form.type === 'other' ? 'Other reason (required)' : 'Additional detail (optional)' }}<textarea v-model="form.reason" :required="form.type === 'other'" maxlength="500" rows="2" class="mt-1 block w-full rounded-xl border border-[#d5e0e8] p-3 text-sm" placeholder="Add the reason or helpful context" /></label><div v-if="Object.keys(form.errors).length" role="alert" class="rounded-xl bg-rose-50 p-3 text-xs text-rose-800"><p v-for="error in Object.values(form.errors)" :key="error">{{ error }}</p></div><div class="flex justify-end gap-2"><button type="button" @click="dialog = false" class="rounded-xl border px-4 py-2 text-sm">Close</button><button type="submit" :disabled="form.processing || !form.person_id || !form.starts_on" class="rounded-xl bg-indigo-700 px-5 py-2 text-sm font-semibold text-white disabled:opacity-40">{{ form.processing ? 'Saving…' : 'Approve leave' }}</button></div></form></section></div>
        <div v-if="cancelTarget" class="fixed inset-0 z-[110] flex items-center justify-center bg-[#10283c]/55 p-4" @click.self="cancelTarget = null"><section role="dialog" aria-modal="true" aria-labelledby="cancel-leave-title" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl"><h2 id="cancel-leave-title" class="text-lg font-semibold">Cancel approved leave?</h2><p class="mt-2 text-sm text-[#708496]">The related attendance marks will be cleared. Their history stays in Detailed logs.</p><label class="mt-4 block text-sm font-medium">Reason<textarea v-model="cancelling.reason" rows="2" maxlength="500" class="mt-1 block w-full rounded-xl border border-[#d5e0e8] p-3 text-sm" /></label><p v-if="cancelling.errors.reason" class="mt-2 text-xs text-rose-700">{{ cancelling.errors.reason }}</p><div class="mt-4 flex justify-end gap-2"><button type="button" @click="cancelTarget = null" class="rounded-xl border px-4 py-2 text-sm">Keep leave</button><button type="button" :disabled="cancelling.processing || !cancelling.reason.trim()" @click="cancelLeave" class="rounded-xl bg-rose-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-40">Cancel leave</button></div></section></div>
    </SchoolAdminLayout>
</template>
