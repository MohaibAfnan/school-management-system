<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Expand, FileText, Save, X } from '@lucide/vue';
import TimetableSelect from '@/components/TimetableSelect.vue';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription } from '@/components/ui/dialog';
type Row = { candidate_id: number; entry_id: number | null; version: number | null; subject: string; class_name: string; section_name: string; maximum_marks: number; passing_marks: number; marks: number | string | null; status: string; remarks: string | null };
type Report = { school: string; exam: { name: string; status: string }; student: { student_id: number; photo_path: string | null; first_name: string; last_name: string; roll_number: string; academic_year: string }; subjects: Row[]; bands: { label: string; minimum_percent: number }[] };
const props = defineProps<{ exam: number; enrollment: number | null; studentIds: number[] }>();
const emit = defineEmits<{ close: []; saved: []; navigate: [id: number] }>();
const report = ref<Report | null>(null), baseline = ref<Row[]>([]);
const loading = ref(false), saving = ref(false), expanded = ref(false), discardOpen = ref(false);
const error = ref(''), success = ref(''), reason = ref('');
let pendingAction: (() => void) | null = null;
let request: AbortController | null = null;
const normalize = (r: Row) => ({ candidate_id: r.candidate_id, version: Number(r.version ?? 0), status: r.status, marks: r.status === 'scored' && r.marks !== '' && r.marks !== null ? Number(r.marks) : null, remarks: r.remarks ?? '' });
const changed = computed(() => report.value?.subjects.filter(r => JSON.stringify(normalize(r)) !== JSON.stringify(normalize(baseline.value.find(b => b.candidate_id === r.candidate_id) ?? r))) ?? []);
const dirty = computed(() => changed.value.length > 0);
function invalid(r: Row) { return r.status === 'scored' && (r.marks === null || r.marks === '' || !Number.isFinite(Number(r.marks)) || Number(r.marks) < 0 || Number(r.marks) > Number(r.maximum_marks)); }
const hasInvalid = computed(() => report.value?.subjects.some(invalid) ?? false);
const needsReason = computed(() => changed.value.some(r => !!r.entry_id) || report.value?.exam.status === 'published');
const preview = computed(() => {
    const rows = report.value?.subjects ?? [], included = rows.filter(r => r.status !== 'exempt');
    const total = Math.round(included.reduce((n, r) => n + (r.status === 'scored' && !invalid(r) ? Number(r.marks) : 0), 0) * 100) / 100;
    const maximum = included.reduce((n, r) => n + Number(r.maximum_marks), 0);
    const complete = rows.length > 0 && rows.every(r => r.status !== 'pending' && !invalid(r));
    const percent = maximum ? Math.round(total / maximum * 10000) / 100 : null;
    return { total, maximum, complete, percent, completed: rows.filter(r => r.status !== 'pending' && !invalid(r)).length,
        grade: complete && percent !== null ? report.value?.bands.find(b => percent >= Number(b.minimum_percent))?.label ?? '—' : '—',
        outcome: hasInvalid.value ? 'Check marks' : !complete ? 'Incomplete' : !maximum ? 'Exempt' : included.every(r => r.status === 'scored' && Number(r.marks) >= Number(r.passing_marks)) ? 'Passed' : 'Needs improvement' };
});
const position = computed(() => props.studentIds.indexOf(props.enrollment ?? 0));
const statusOptions = [{ value: 'pending', label: 'Not entered' }, { value: 'scored', label: 'Scored' }, { value: 'absent', label: 'Absent' }, { value: 'exempt', label: 'Exempt' }];
function accept(data: Report) { report.value = data; baseline.value = JSON.parse(JSON.stringify(data.subjects)); reason.value = ''; }
async function load() {
    request?.abort();
    if (!props.enrollment) { report.value = null; loading.value = false; return; }
    const controller = new AbortController(); request = controller; loading.value = true; error.value = ''; success.value = ''; report.value = null;
    try {
        const response = await fetch(`/results-api/reports/${props.exam}/${props.enrollment}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) throw new Error('Unable to load this student. Check your connection and retry.');
        const data = await response.json(); if (!controller.signal.aborted) accept(data);
    } catch (e) { if (!controller.signal.aborted) error.value = (e as Error).message; }
    finally { if (!controller.signal.aborted) loading.value = false; }
}
watch(() => [props.enrollment, props.exam], () => { expanded.value = false; discardOpen.value = false; void load(); }, { immediate: true });
function guarded(action: () => void) { if (saving.value) return; if (dirty.value) { pendingAction = action; discardOpen.value = true; } else action(); }
function close() { guarded(() => { request?.abort(); emit('close'); }); }
function discard() { const action = pendingAction; pendingAction = null; discardOpen.value = false; baseline.value = report.value ? JSON.parse(JSON.stringify(report.value.subjects)) : []; action?.(); }
function move(delta: number) { const id = props.studentIds[position.value + delta]; if (id) guarded(() => emit('navigate', id)); }
function updateStatus(row: Row, value: string | number) { row.status = String(value); if (value !== 'scored') row.marks = null; success.value = ''; }
function beforeUnload(event: BeforeUnloadEvent) { if (dirty.value || saving.value) { event.preventDefault(); event.returnValue = ''; } }
if (typeof window !== 'undefined') window.addEventListener('beforeunload', beforeUnload);
const stopNavigation = router.on('before', event => { if (saving.value) return false; if (dirty.value && event.detail.visit.method === 'get') return window.confirm('Discard unsaved student results and leave?'); });
onBeforeUnmount(() => { request?.abort(); stopNavigation(); if (typeof window !== 'undefined') window.removeEventListener('beforeunload', beforeUnload); });
async function save() {
    if (!report.value || !dirty.value || hasInvalid.value || saving.value || (needsReason.value && !reason.value.trim())) return;
    saving.value = true; error.value = ''; success.value = '';
    try {
        const token = decodeURIComponent(document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))?.slice(11) ?? '');
        const response = await fetch(`/results-api/reports/${props.exam}/${props.enrollment}`, { method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ records: changed.value.map(normalize), reason: reason.value }) });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(response.status === 419 ? 'Your session expired. Reload and sign in again. Your unsaved marks remain shown here.' : Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Save failed. Your changes are still here; please retry.');
        accept(data); success.value = 'Student results saved.';
        saving.value = false; emit('saved');
    } catch (e) { error.value = (e as Error).message; }
    finally { saving.value = false; }
}
const input = 'w-full rounded-xl border border-[#d5e0e8] bg-white px-3 py-2.5 text-sm text-[#17324d] outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10 disabled:bg-[#f4f7f9] disabled:text-[#91a1ad]';
const button = 'inline-flex items-center justify-center gap-2 rounded-xl border border-[#d5e0e8] bg-white px-3 py-2.5 text-sm font-semibold text-[#365168] disabled:opacity-40';
</script>

<template>
    <Dialog :open="enrollment !== null" @update:open="close">
        <DialogContent :show-close-button="false" :class="expanded ? 'h-[96vh] sm:max-w-[96vw]' : 'sm:max-w-6xl'" class="flex max-h-[94vh] flex-col gap-0 overflow-hidden rounded-2xl p-0 text-[#17324d]">
            <DialogHeader class="shrink-0 border-b border-[#e2eaf0] bg-[#f8fbfc] px-5 py-4">
                <div class="flex items-start justify-between gap-3"><div class="flex items-center gap-3"><img v-if="report?.student.photo_path" :src="'/admin/students/'+report.student.student_id+'/photo'" alt="" class="size-12 rounded-xl object-cover" /><span v-else class="flex size-12 items-center justify-center rounded-xl bg-[#e1f2ed] font-bold text-[#11796f]">{{ report?.student.first_name[0] ?? 'S' }}{{ report?.student.last_name?.[0] }}</span><div><DialogTitle class="text-xl">{{ report ? report.student.first_name+' '+report.student.last_name : 'Student results' }}</DialogTitle><DialogDescription class="mt-1">{{ report?.student.roll_number }}<template v-if="report"> · {{ report.subjects[0]?.class_name }} · Section {{ report.subjects[0]?.section_name }}</template></DialogDescription></div></div><div class="flex gap-1"><button :class="button" aria-label="Toggle full view" @click="expanded=!expanded"><Expand class="size-4" /><span class="hidden sm:inline">{{ expanded ? 'Compact' : 'Full view' }}</span></button><button :class="button" :disabled="saving" aria-label="Close student results" @click="close"><X class="size-4" /></button></div></div>
                <div v-if="report" class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs"><span class="text-[#708496]">{{ report.exam.name }} · {{ report.student.academic_year }}</span><span class="rounded-full px-2 py-1 font-semibold" :class="report.exam.status==='published' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">{{ report.exam.status === 'published' ? 'Published · corrections require a reason' : 'Draft · visible to admins only' }}</span></div>
            </DialogHeader>
            <div v-if="discardOpen" role="alert" class="flex flex-wrap items-center gap-3 border-b border-amber-200 bg-amber-50 px-5 py-3 text-sm"><span class="flex-1">Discard unsaved marks for this student?</span><button :class="button" @click="discardOpen=false; pendingAction=null">Keep editing</button><button :class="button" class="text-rose-700" @click="discard">Discard changes</button></div>
            <div class="min-h-0 flex-1 overflow-y-auto p-5">
                <div v-if="error" role="alert" class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><p>{{ error }}</p><button :class="button" class="mt-2" @click="guarded(load)">Reload saved results</button></div>
                <p v-if="success && !dirty" role="status" class="mb-4 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">{{ success }}</p>
                <div v-if="loading" class="space-y-3 py-6" aria-label="Loading student results"><div v-for="i in 4" :key="i" class="h-16 animate-pulse rounded-xl bg-[#eef3f6]" /></div>
                <div v-if="report" class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_300px]">
                    <section class="min-w-0"><div class="mb-4 flex items-center justify-between"><h3 class="font-semibold">Subject marks</h3><span class="text-xs text-[#708496]">{{ preview.completed }} / {{ report.subjects.length }} completed</span></div><div class="hidden grid-cols-[minmax(130px,1.3fr)_100px_155px_minmax(100px,1fr)] gap-3 rounded-t-xl bg-[#f4f8fa] px-3 py-3 text-[10px] font-bold uppercase tracking-wide text-[#708496] lg:grid"><span>Subject</span><span>Obtained</span><span>Status</span><span>Remark</span></div>
                        <div v-for="row in report.subjects" :key="row.candidate_id" class="grid gap-3 border-b border-[#e2eaf0] py-4 lg:grid-cols-[minmax(130px,1.3fr)_100px_155px_minmax(100px,1fr)] lg:items-start lg:px-3"><div><p class="text-sm font-semibold">{{ row.subject }}</p><p class="mt-1 text-[11px] text-[#708496]">Maximum {{ row.maximum_marks }} · Pass {{ row.passing_marks }}</p></div><label><span class="text-xs text-[#708496] lg:sr-only">Obtained marks</span><input v-model.number="row.marks" type="number" min="0" :max="row.maximum_marks" step="0.01" :disabled="saving || ['absent','exempt'].includes(row.status)" :class="input" :aria-label="row.subject+' marks'" :aria-invalid="invalid(row)" @input="row.status='scored'; success=''" /><span v-if="invalid(row)" class="mt-1 block text-[10px] text-rose-700">Enter 0 to {{ row.maximum_marks }}</span></label><div><span class="text-xs text-[#708496] lg:sr-only">Status</span><TimetableSelect :model-value="row.status" :options="statusOptions" :disabled="saving" :label="row.subject+' status'" @update:model-value="updateStatus(row,$event)" /></div><label><span class="text-xs text-[#708496] lg:sr-only">Remark</span><input v-model="row.remarks" :disabled="saving" :class="input" :aria-label="row.subject+' remark'" placeholder="Optional" maxlength="1000" /></label></div><p class="mt-4 text-xs leading-5 text-[#708496]">Zero is a score. Mark absence explicitly. Exempt subjects are excluded from the total.</p>
                    </section>
                    <aside class="rounded-2xl border border-[#d6e7e1] bg-[#f6faf8] p-5 xl:sticky xl:top-0"><div class="flex items-center justify-between"><p class="text-[10px] font-bold uppercase tracking-widest text-[#168f82]">Live result card</p><span class="rounded-full bg-white px-2 py-1 text-[10px] font-semibold">{{ dirty ? 'Unsaved preview' : 'Saved' }}</span></div><h3 class="mt-3 text-lg font-semibold">{{ report.student.first_name }} {{ report.student.last_name }}</h3><p class="mt-1 text-xs text-[#708496]">{{ report.school }}</p><div class="mt-5 space-y-3"><div v-for="row in report.subjects" :key="row.candidate_id" class="flex justify-between gap-3 border-b border-[#e0ebe6] pb-2 text-xs"><span>{{ row.subject }}<span v-if="row.status==='exempt'" class="block text-[10px] text-[#708496]">Excluded</span></span><strong>{{ row.status==='scored' && !invalid(row) ? row.marks : row.status==='absent' ? '0 · Absent' : '—' }} / {{ row.maximum_marks }}</strong></div></div><div class="mt-5 rounded-xl bg-[#17324d] p-4 text-white"><p class="text-xs text-white/60">Total marks</p><p class="mt-1 text-2xl font-bold tabular-nums">{{ preview.total }} <span class="text-sm font-normal text-white/60">/ {{ preview.maximum }}</span></p><div class="mt-3 flex justify-between text-sm"><span>{{ preview.complete && preview.percent !== null ? preview.percent+'%' : 'Awaiting marks' }}</span><strong>{{ preview.grade }}</strong></div></div><p class="mt-4 text-sm font-semibold" :class="['Passed','Exempt'].includes(preview.outcome) ? 'text-[#11796f]' : 'text-amber-800'">{{ preview.outcome }}</p><p class="mt-2 text-[11px] leading-5 text-[#708496]">{{ dirty ? 'This preview updates as you type. Save to record these changes.' : 'Only published results are visible to the student.' }}</p></aside>
                </div>
            </div>
            <footer v-if="report" class="shrink-0 space-y-3 border-t border-[#e2eaf0] bg-white px-5 py-4"><label v-if="dirty && needsReason" class="block text-xs font-semibold text-[#536b7d]">Correction reason<input v-model="reason" :class="input" class="mt-1" maxlength="1000" placeholder="Explain the correction for the history" /></label><div class="flex flex-wrap items-center justify-between gap-3"><div class="flex gap-2"><button :class="button" :disabled="saving || position<=0" aria-label="Previous student" @click="move(-1)"><ChevronLeft class="size-4" /></button><button :class="button" :disabled="saving || position<0 || position >= studentIds.length-1" aria-label="Next student" @click="move(1)"><ChevronRight class="size-4" /></button><a :href="'/admin/results/report/'+exam+'/'+enrollment" :class="button" @click.prevent="guarded(() => router.visit('/admin/results/report/'+exam+'/'+enrollment))"><FileText class="size-4" />Preview report</a></div><div class="flex items-center gap-3"><span class="text-xs text-[#708496]" aria-live="polite">{{ dirty ? changed.length+' unsaved subjects' : 'All changes saved' }}</span><button :disabled="saving || !dirty || hasInvalid || (needsReason && !reason.trim())" class="inline-flex items-center gap-2 rounded-xl bg-[#168f82] px-5 py-3 text-sm font-semibold text-white disabled:opacity-40" @click="save"><Save class="size-4" />{{ saving ? 'Saving...' : 'Save results' }}</button></div></div></footer>
        </DialogContent>
    </Dialog>
</template>
