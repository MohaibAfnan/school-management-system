<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Menu, X, GraduationCap, UsersRound, CalendarDays, BookOpen, Clock3, UserRoundCog, ClipboardCheck, Wallet, ContactRound, ArrowLeftRight, Megaphone, LibraryBig, Bus, BedDouble, Boxes, Banknote, Award, BarChart3, ShieldCheck, ScrollText, CircleHelp, Settings, Search, LogOut, ChevronRight } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';

const props = withDefaults(defineProps<{ title: string; schoolName?: string }>(), { schoolName: 'School workspace' });
const page = usePage();
const mobileOpen = ref(false);
const activeUrl = computed(() => page.url.split('?')[0]);
const searchQuery = ref('');
const suggestionsOpen = ref(false);
const selectedSuggestion = ref(-1);
const searchInput = ref<HTMLInputElement | null>(null);
const expandedGroups = ref<Record<string, boolean>>({ People: true, Academics: true });
const navigation: { label: string; items: { label: string; href: string; icon: Component; keywords?: string }[] }[] = [
    { label: 'People', items: [
        { label: 'Students', href: '/admin/students', icon: UsersRound, keywords: 'learners pupils student records' },
        { label: 'Parents & guardians', href: '/admin/pages/parents', icon: ContactRound, keywords: 'family contacts' },
        { label: 'Staff & teachers', href: '/admin/staff', icon: UserRoundCog, keywords: 'employees faculty teachers' },
        { label: 'Staff attendance', href: '/admin/attendance/staff', icon: ClipboardCheck, keywords: 'teacher check in' },
        { label: 'Promotion & transfers', href: '/admin/transfers', icon: ArrowLeftRight, keywords: 'promote class move student rollover' },
    ] },
    { label: 'Academics', items: [
        { label: 'Academic setup', href: '/admin/setup', icon: CalendarDays, keywords: 'school year calendar holidays events province zone' },
        { label: 'Teaching assignments', href: '/admin/teaching-assignments', icon: UserRoundCog, keywords: 'assign teachers subjects class section' },
        { label: 'Timetable', href: '/admin/timetable', icon: Clock3, keywords: 'schedule periods weekly lesson planner' },
        { label: 'Student attendance', href: '/admin/attendance/student', icon: ClipboardCheck, keywords: 'absence present absent' },
        { label: 'Leave management', href: '/admin/attendance/leaves', icon: CalendarDays, keywords: 'student staff teacher sick annual casual leave request' },
        { label: 'Attendance reports', href: '/admin/attendance/reports', icon: BarChart3, keywords: 'absence statistics arrival departure' },
        { label: 'Results & report cards', href: '/admin/results', icon: Award, keywords: 'exams assessment marks grades scores transcript corrections' },
    ] },
    { label: 'School operations', items: [
        { label: 'Fees & fee structure', href: '/admin/pages/fees', icon: Wallet, keywords: 'tuition charges' },
        { label: 'Invoices & payments', href: '/admin/pages/payments', icon: Banknote, keywords: 'billing receipts' },
        { label: 'Fee reports', href: '/admin/pages/fee-reports', icon: BarChart3, keywords: 'billing analytics' },
        { label: 'Notices & messages', href: '/admin/pages/communication', icon: Megaphone, keywords: 'announcements notify' },
        { label: 'Library', href: '/admin/pages/library', icon: LibraryBig, keywords: 'books lending' },
        { label: 'Transport', href: '/admin/pages/transport', icon: Bus, keywords: 'bus routes' },
        { label: 'Hostel', href: '/admin/pages/hostel', icon: BedDouble, keywords: 'boarding accommodation' },
        { label: 'Inventory', href: '/admin/pages/inventory', icon: Boxes, keywords: 'assets supplies' },
        { label: 'Payroll', href: '/admin/pages/payroll', icon: Banknote, keywords: 'salary payslip' },
        { label: 'Certificates', href: '/admin/pages/certificates', icon: Award, keywords: 'documents leaving enrollment' },
    ] },
    { label: 'Administration', items: [
        { label: 'Subscription', href: '/subscription', icon: Wallet, keywords: 'plan renew payment billing access' },
        { label: 'Reports', href: '/admin/pages/reports', icon: BarChart3 },
        { label: 'User access', href: '/admin/pages/user-access', icon: ShieldCheck },
        { label: 'Audit log', href: '/admin/pages/audit-log', icon: ScrollText },
        { label: 'School settings', href: '/admin/school-settings', icon: Settings },
        { label: 'Help & support', href: '/admin/pages/help', icon: CircleHelp },
    ] },
];
const searchablePages = computed(() => navigation.flatMap((group) => group.items.map((item) => ({ ...item, group: group.label }))));
const matchingPages = computed(() => {
    const query = searchQuery.value.trim().toLocaleLowerCase();
    if (!query) return [];
    return searchablePages.value.filter((item) => `${item.label} ${item.keywords ?? ''} ${item.group}`.toLocaleLowerCase().includes(query));
});
const suggestions = computed(() => matchingPages.value.slice(0, 7));

function clearSearch() {
    searchQuery.value = '';
    selectedSuggestion.value = -1;
    suggestionsOpen.value = false;
    searchInput.value?.focus();
}

function handleSearchKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        suggestionsOpen.value = false;
        selectedSuggestion.value = -1;
    } else if (event.key === 'ArrowDown' && suggestions.value.length) {
        event.preventDefault();
        suggestionsOpen.value = true;
        selectedSuggestion.value = (selectedSuggestion.value + 1) % suggestions.value.length;
    } else if (event.key === 'ArrowUp' && suggestions.value.length) {
        event.preventDefault();
        suggestionsOpen.value = true;
        selectedSuggestion.value = selectedSuggestion.value <= 0 ? suggestions.value.length - 1 : selectedSuggestion.value - 1;
    } else if (event.key === 'Enter' && suggestions.value.length) {
        event.preventDefault();
        router.visit(suggestions.value[Math.max(0, selectedSuggestion.value)]!.href);
    }
}
</script>

<template>
    <Head :title="`${title} · Eduminio`" />
    <div class="min-h-svh bg-[#f5f8fb] text-[#17324d]">
        <div v-if="mobileOpen" class="fixed inset-0 z-40 bg-[#10273b]/45 lg:hidden" @click="mobileOpen = false"></div>
        <aside class="fixed inset-y-0 left-0 z-50 flex w-[286px] flex-col border-r border-[#e2eaf0] bg-white transition-transform lg:translate-x-0" :class="mobileOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="flex h-[76px] items-center justify-between border-b border-[#edf1f4] px-5">
                <Link href="/admin/students" aria-label="Eduminio student management"><AppLogo /></Link>
                <button type="button" aria-label="Close navigation" class="rounded-lg p-2 text-[#708496] hover:bg-[#f3f7f9] lg:hidden" @click="mobileOpen = false"><X class="size-5" /></button>
            </div>
            <div class="border-b border-[#edf1f4] px-5 py-4">
                <div class="flex items-center gap-3 rounded-xl bg-[#f3f7f9] p-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#dff3ef] text-[#168f82]"><GraduationCap class="size-5" /></div>
                    <div class="min-w-0"><p class="text-[11px] font-semibold uppercase tracking-wide text-[#8293a0]">School workspace</p><p class="truncate text-sm font-semibold">{{ schoolName }}</p></div>
                </div>
            </div>
            <div class="relative border-b border-[#edf1f4] px-4 py-4">
                <label for="admin-menu-search" class="mb-2 block text-xs font-semibold text-[#536b7d]">Find a page</label>
                <div class="flex items-center gap-2 rounded-xl border border-[#dce6ed] bg-[#fbfcfd] px-3 focus-within:border-[#168f82] focus-within:ring-2 focus-within:ring-[#168f82]/15">
                    <Search class="size-4 shrink-0 text-[#8293a0]" />
                    <input id="admin-menu-search" ref="searchInput" v-model="searchQuery" type="search" role="combobox" aria-autocomplete="list" aria-controls="admin-menu-suggestions" :aria-expanded="suggestionsOpen && !!searchQuery" autocomplete="off" placeholder="Search pages…" class="h-10 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-[#9aa8b3]" @focus="suggestionsOpen = true" @input="selectedSuggestion = -1" @keydown="handleSearchKeydown" />
                    <button v-if="searchQuery" type="button" class="rounded p-1 text-[#8293a0] hover:bg-[#eef3f5]" aria-label="Clear page search" @click="clearSearch"><X class="size-4" /></button>
                </div>
                <div v-if="suggestionsOpen && searchQuery" id="admin-menu-suggestions" role="listbox" class="absolute inset-x-4 top-[88px] z-50 max-h-72 overflow-y-auto rounded-xl border border-[#e2eaf0] bg-white p-1.5 shadow-xl">
                    <p class="px-3 py-2 text-[10px] font-bold uppercase tracking-wider text-[#94a3ae]">{{ matchingPages.length > 7 ? `Top 7 of ${matchingPages.length} pages` : `${matchingPages.length} matching ${matchingPages.length === 1 ? 'page' : 'pages'}` }}</p>
                    <Link v-for="(item, index) in suggestions" :key="item.href" :href="item.href" role="option" :aria-selected="selectedSuggestion === index" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm text-[#425b70] hover:bg-[#f1f7f6]" :class="selectedSuggestion === index ? 'bg-[#e8f5f2] text-[#11796f]' : ''" @mouseenter="selectedSuggestion = index" @click="suggestionsOpen = false; mobileOpen = false">
                        <component :is="item.icon" class="size-4 shrink-0 text-[#168f82]" /><span class="min-w-0 flex-1 truncate">{{ item.label }}</span><span class="text-[10px] text-[#94a3ae]">{{ item.group }}</span>
                    </Link>
                    <p v-if="!suggestions.length" class="px-3 py-3 text-sm text-[#708496]">No pages match “{{ searchQuery }}”. Try a page name or topic.</p>
                </div>
                <p class="mt-2 text-[10px] text-[#94a3ae]">Search pages and common terms, such as “fees” or “pupils”.</p>
            </div>
            <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-5" aria-label="School administration">
                <section v-for="group in navigation" :key="group.label">
                    <button type="button" class="mb-1 flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-[10px] font-bold uppercase tracking-[0.14em] text-[#94a3ae] hover:bg-[#f7f9fa]" :aria-expanded="!!expandedGroups[group.label]" @click="expandedGroups[group.label] = !expandedGroups[group.label]">
                        {{ group.label }}<ChevronRight class="size-3.5 transition-transform" :class="expandedGroups[group.label] ? 'rotate-90' : ''" />
                    </button>
                    <div v-if="expandedGroups[group.label]" class="space-y-1">
                        <Link v-for="item in group.items" :key="item.href" :href="item.href" @click="mobileOpen = false"
                            class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium transition"
                            :class="activeUrl === item.href ? 'bg-[#e8f5f2] text-[#11796f]' : 'text-[#536b7d] hover:bg-[#f4f7f9] hover:text-[#17324d]'">
                            <component :is="item.icon" class="size-[17px] shrink-0" />
                            <span class="min-w-0 flex-1">{{ item.label }}</span>
                            <span v-if="!['/admin/setup', '/admin/classes', '/admin/students', '/admin/staff', '/admin/subjects', '/admin/teaching-assignments', '/admin/timetable', '/admin/transfers', '/admin/attendance/staff', '/admin/attendance/student', '/admin/attendance/leaves', '/admin/attendance/reports', '/admin/results', '/admin/school-settings', '/subscription'].includes(item.href)" class="rounded-md bg-[#f1f4f6] px-1.5 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-[#8b9ba7]">Soon</span>
                        </Link>
                    </div>
                </section>
            </nav>
            <div class="border-t border-[#edf1f4] p-3">
                <Link href="/logout" method="post" as="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm font-medium text-[#536b7d] hover:bg-[#f4f7f9]">
                    <span class="flex size-8 items-center justify-center rounded-lg bg-[#f1f4f6]"><LogOut class="size-4" /></span>Sign out
                </Link>
            </div>
        </aside>

        <div class="min-h-svh lg:pl-[286px]">
            <header class="sticky top-0 z-30 flex h-[76px] items-center justify-between border-b border-[#e2eaf0] bg-white/95 px-4 backdrop-blur sm:px-7">
                <div class="flex items-center gap-3">
                    <button type="button" aria-label="Open navigation" class="rounded-lg border border-[#e2eaf0] p-2 text-[#536b7d] hover:bg-[#f4f7f9] lg:hidden" @click="mobileOpen = true"><Menu class="size-5" /></button>
                    <div><p class="text-xs font-medium text-[#8293a0]">{{ schoolName }}</p><h1 class="text-base font-semibold">{{ title }}</h1></div>
                </div>
                <div class="hidden items-center gap-2 rounded-full bg-[#f3f7f9] px-3 py-2 text-xs font-medium text-[#708496] sm:flex"><span class="size-2 rounded-full bg-[#28a68f]"></span>School admin</div>
            </header>
            <main class="mx-auto w-full max-w-[1500px] p-4 sm:p-7 lg:p-9"><slot /></main>
            <footer class="mx-auto flex max-w-[1500px] justify-between border-t border-[#e2eaf0] px-4 py-5 text-xs text-[#8293a0] sm:px-7 lg:px-9"><span>© {{ new Date().getFullYear() }} Eduminio</span><span>School management workspace</span></footer>
        </div>
    </div>
</template>
