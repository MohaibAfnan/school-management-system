<script setup lang="ts">
import { ChevronLeft, ChevronRight, History } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';

type Change = { label: string; before: string | null; after: string | null };
type Log = { id: number; event: string; reason: string | null; changed_at: string; actor_name: string; attendance_date: string; profile_id: number; first_name: string; last_name: string; code: string; class_name?: string; section_name?: string; category_name?: string; changes: Change[] };
defineProps<{ kind: 'student' | 'staff'; logs: { data: Log[]; total: number; from: number | null; to: number | null; current_page: number; last_page: number }; loading: boolean }>();
const emit = defineEmits<{ page: [number] }>();
function eventStyle(event: string) {
    return ({ Created: 'bg-emerald-50 text-emerald-800', Updated: 'bg-sky-50 text-sky-800', Cleared: 'bg-rose-50 text-rose-800', Restored: 'bg-violet-50 text-violet-800' })[event] ?? 'bg-slate-100 text-slate-700';
}
function value(value: string | null) { return value === null || value === '' ? '—' : value; }
</script>

<template>
    <section class="overflow-hidden rounded-2xl border border-[#dfe8ed] bg-white shadow-sm" aria-label="Detailed attendance log">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-[#e8eef2] p-5">
            <div><h2 class="flex items-center gap-2 text-lg font-semibold"><History class="size-5" /> Full activity log</h2><p class="mt-1 text-xs text-[#708496]">{{ logs.total }} actions · newest first · times shown in Pakistan time</p></div>
            <span class="rounded-full bg-[#f2f6f8] px-3 py-1 text-xs font-semibold text-[#536b7d]">Created · edited · cleared · restored</span>
        </header>
        <div v-if="!logs.data.length" class="px-6 py-14 text-center"><History class="mx-auto size-9 text-[#a3b7c3]" /><h3 class="mt-3 font-semibold">No activity matches these filters</h3><p class="mt-1 text-sm text-[#708496]">Try a wider date range or choose another action or status.</p></div>
        <div v-else class="divide-y divide-[#edf1f4]">
            <article v-for="log in logs.data" :key="log.id" class="grid gap-3 px-5 py-4 transition hover:bg-[#f8fbfc] md:grid-cols-[minmax(0,1fr)_170px]">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="eventStyle(log.event)">{{ log.event }}</span><Link :href="`/admin/${kind === 'student' ? 'students' : 'staff'}/${log.profile_id}`" class="font-semibold text-[#17324d] hover:underline">{{ log.first_name }} {{ log.last_name }}</Link><span class="font-mono text-[11px] text-[#708496]">{{ log.code }}</span></div>
                    <p class="mt-1 text-xs text-[#708496]">Attendance {{ log.attendance_date }} · {{ kind === 'student' ? `${log.class_name} · ${log.section_name}` : log.category_name || 'Staff member' }}</p>
                    <p v-if="log.reason" class="mt-2 rounded-lg bg-[#f6f8fa] px-3 py-2 text-xs text-[#365168]"><strong>Reason:</strong> {{ log.reason }}</p>
                    <details class="mt-2 text-xs"><summary class="cursor-pointer font-semibold text-[#0d7469] hover:underline">{{ log.changes.length }} field {{ log.changes.length === 1 ? 'change' : 'changes' }} · View details</summary><div v-if="log.changes.length" class="mt-2 grid gap-1 rounded-xl border border-[#e3ebf0] bg-white p-3 sm:grid-cols-2"><p v-for="change in log.changes" :key="change.label" class="min-w-0 break-words"><strong class="text-[#365168]">{{ change.label }}:</strong> <span class="text-[#708496]">{{ value(change.before) }}</span> <span aria-hidden="true">→</span> <span>{{ value(change.after) }}</span></p></div><p v-else class="mt-2 text-[#708496]">No field values changed in this action.</p></details>
                </div>
                <div class="text-xs text-[#708496] md:text-right"><p class="font-semibold tabular-nums text-[#365168]">{{ log.changed_at }} PKT</p><p class="mt-1">By {{ log.actor_name }}</p></div>
            </article>
        </div>
        <footer class="flex items-center justify-between border-t border-[#edf1f4] p-4 text-xs text-[#708496]"><span>{{ logs.from ?? 0 }}–{{ logs.to ?? 0 }} of {{ logs.total }} actions</span><div class="flex items-center gap-3"><button type="button" aria-label="Previous log page" :disabled="logs.current_page <= 1 || loading" @click="emit('page', logs.current_page - 1)" class="rounded-lg border p-2 disabled:opacity-30"><ChevronLeft class="size-4" /></button><span>Page {{ logs.current_page }} / {{ logs.last_page }}</span><button type="button" aria-label="Next log page" :disabled="logs.current_page >= logs.last_page || loading" @click="emit('page', logs.current_page + 1)" class="rounded-lg border p-2 disabled:opacity-30"><ChevronRight class="size-4" /></button></div></footer>
    </section>
</template>
