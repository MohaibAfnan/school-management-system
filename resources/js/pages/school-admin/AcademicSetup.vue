<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, ChevronLeft, ChevronRight, Plus, X, Trash2, Pencil, Repeat, Settings2 } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';

type AcademicYear = { id: number; name: string; start_date: string; end_date: string; summer_break_start: string | null; summer_break_end: string | null; winter_break_start: string | null; winter_break_end: string | null; is_current: boolean; usage: Record<string, number> };
type HolidayCategory = { id: number; name: string; slug: string };
type Holiday = { id: number; academic_year_id: number | null; holiday_category_id: number; title: string; category: string; category_name: string; start_date: string; end_date: string; recurrence: 'once' | 'yearly'; notes: string | null };
type CalendarDay = { date: Date; key: string; inMonth: boolean; events: Holiday[] };

const props = defineProps<{
    school: { id: number; name: string };
    academicYears: AcademicYear[]; selectedAcademicYearId: number | null; holidays: Holiday[]; holidayCategories: HolidayCategory[];
}>();

const success = ref('');
const selectedAcademicYearId = ref(props.selectedAcademicYearId ? String(props.selectedAcademicYearId) : '');
const selectedYear = computed(() => props.academicYears.find((year) => String(year.id) === selectedAcademicYearId.value) ?? null);
const editingAcademicYear = computed(() => props.academicYears.find((year) => year.id === editingAcademicYearId.value) ?? null);
const latestAcademicYear = computed(() => [...props.academicYears].sort((a, b) => b.start_date.localeCompare(a.start_date))[0] ?? null);
const today = new Date();
const initialStart = selectedYear.value?.start_date ? new Date(`${selectedYear.value.start_date.slice(0, 10)}T00:00:00`) : today;
const monthCursor = ref(new Date(initialStart.getFullYear(), initialStart.getMonth(), 1));
const selectedDate = ref(dateKey(initialStart.getFullYear() === today.getFullYear() && initialStart.getMonth() === today.getMonth() ? today : initialStart));
const calendarView = ref<'month' | 'year'>('month');
const showHolidayModal = ref(false);
const showAcademicYearModal = ref(false);
const showManageYears = ref(false);
const showDeleteYearModal = ref(false);
const editingAcademicYearId = ref<number | null>(null);
const yearToDelete = ref<AcademicYear | null>(null);
const showBreakFields = ref(false);
const academicYearNameEdited = ref(false);
const showCategoryInput = ref(false);
const editingHolidayId = ref<number | null>(null);
const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const field = 'mt-1 w-full rounded-xl border border-[#d5e0e8] bg-white px-3 py-2.5 text-sm text-[#17324d] outline-none focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/10';
const errorClass = 'mt-1 block text-xs text-red-700';

function dateKey(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}
function parseDate(value: string): Date {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    return new Date(year, month - 1, day);
}
function nextAcademicYearDates() {
    if (latestAcademicYear.value) {
        const start = parseDate(latestAcademicYear.value.end_date);
        start.setDate(start.getDate() + 1);
        const end = new Date(start);
        end.setFullYear(end.getFullYear() + 1);
        end.setDate(end.getDate() - 1);
        return { start_date: dateKey(start), end_date: dateKey(end) };
    }

    const year = today.getFullYear() + 1;
    return { start_date: `${year}-01-01`, end_date: `${year}-12-31` };
}
function suggestedAcademicYearName(startDate: string, endDate: string): string {
    if (!startDate || !endDate) return '';
    return `${parseDate(startDate).getFullYear()}-${parseDate(endDate).getFullYear()}`;
}
function monthGrid(year: number, month: number): CalendarDay[] {
    const first = new Date(year, month, 1);
    const offset = (first.getDay() + 6) % 7;
    const days = new Date(year, month + 1, 0).getDate();
    const count = Math.ceil((offset + days) / 7) * 7;
    return Array.from({ length: count }, (_, index) => {
        const date = new Date(year, month, 1 - offset + index);
        return { date, key: dateKey(date), inMonth: date.getMonth() === month, events: [] };
    });
}
const visibleDays = computed(() => monthGrid(monthCursor.value.getFullYear(), monthCursor.value.getMonth()).map((day) => ({ ...day, events: holidaysOnDate(day.date) })));
const yearMonths = computed(() => Array.from({ length: 12 }, (_, month) => ({
    month,
    name: new Intl.DateTimeFormat('en', { month: 'long' }).format(new Date(monthCursor.value.getFullYear(), month, 1)),
    days: monthGrid(monthCursor.value.getFullYear(), month).map((day) => ({ ...day, events: holidaysOnDate(day.date) })),
})));
const monthTitle = computed(() => new Intl.DateTimeFormat('en', { month: 'long', year: 'numeric' }).format(monthCursor.value));
const selectedDateTitle = computed(() => new Intl.DateTimeFormat('en', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }).format(parseDate(selectedDate.value)));
const selectedDateEvents = computed(() => holidaysOnDate(parseDate(selectedDate.value)));
const monthHolidayCount = computed(() => {
    const month = monthCursor.value.getMonth();
    const year = monthCursor.value.getFullYear();
    return new Set(monthGrid(year, month).flatMap((day) => holidaysOnDate(day.date).map((holiday) => holiday.id))).size;
});

function annualDate(anchor: string, year: number): Date {
    const [, monthText, dayText] = anchor.slice(0, 10).split('-');
    const month = Number(monthText) - 1;
    const day = Math.min(Number(dayText), new Date(year, month + 1, 0).getDate());
    return new Date(year, month, day);
}
function holidayIncludesDate(holiday: Holiday, date: Date): boolean {
    if (holiday.recurrence === 'once') return dateKey(date) >= holiday.start_date.slice(0, 10) && dateKey(date) <= holiday.end_date.slice(0, 10);
    const startParts = holiday.start_date.slice(5, 10);
    const endParts = holiday.end_date.slice(5, 10);
    const wrapsYear = endParts < startParts;
    for (const startYear of [date.getFullYear() - 1, date.getFullYear()]) {
        const start = annualDate(holiday.start_date, startYear);
        const end = annualDate(holiday.end_date, startYear + (wrapsYear ? 1 : 0));
        if (dateKey(date) >= dateKey(start) && dateKey(date) <= dateKey(end)) return true;
    }
    return false;
}
function holidaysOnDate(date: Date): Holiday[] {
    return props.holidays.filter((holiday) => holidayIncludesDate(holiday, date));
}
function moveMonth(amount: number) {
    monthCursor.value = new Date(monthCursor.value.getFullYear(), monthCursor.value.getMonth() + amount, 1);
}
function goToday() {
    monthCursor.value = new Date(today.getFullYear(), today.getMonth(), 1);
    selectedDate.value = dateKey(today);
    calendarView.value = 'month';
}
function selectYear(value: string) {
    selectedAcademicYearId.value = value;
    const year = props.academicYears.find((item) => String(item.id) === value);
    if (year) {
        const start = parseDate(year.start_date);
        monthCursor.value = new Date(start.getFullYear(), start.getMonth(), 1);
        selectedDate.value = dateKey(start);
    }
    router.get('/admin/setup', { academic_year_id: value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
}
function syncSelectedYear(value: number | null) {
    if (!value) return;
    selectedAcademicYearId.value = String(value);
    const year = props.academicYears.find((item) => item.id === value);
    if (!year) return;
    const start = parseDate(year.start_date);
    monthCursor.value = new Date(start.getFullYear(), start.getMonth(), 1);
    selectedDate.value = dateKey(start);
}
function selectDay(day: CalendarDay) {
    selectedDate.value = day.key;
    if (!day.inMonth) monthCursor.value = new Date(day.date.getFullYear(), day.date.getMonth(), 1);
}
function categoryClass(category: string) {
    const colors = ['bg-indigo-50 text-indigo-800', 'bg-rose-50 text-rose-800', 'bg-cyan-50 text-cyan-800', 'bg-lime-50 text-lime-800', 'bg-orange-50 text-orange-800'];
    const builtIns = { public: 'bg-violet-50 text-violet-800', religious: 'bg-fuchsia-50 text-fuchsia-800', school: 'bg-[#e8f5f2] text-[#11796f]', winter: 'bg-sky-50 text-sky-800', summer: 'bg-amber-50 text-amber-800', other: 'bg-slate-100 text-slate-700' } as Record<string, string>;
    if (builtIns[category]) return builtIns[category];
    const hash = [...category].reduce((sum, character) => sum + character.charCodeAt(0), 0);
    return colors[hash % colors.length];
}
function categoryLabel(category: string) {
    return categoryOptions.value.find((option) => option.slug === category)?.label ?? category;
}
function holidayDates(holiday: Holiday) {
    const start = parseDate(holiday.start_date);
    const end = parseDate(holiday.end_date);
    const format = (date: Date) => new Intl.DateTimeFormat('en', { month: 'short', day: 'numeric' }).format(date);
    return dateKey(start) === dateKey(end) ? format(start) : `${format(start)} – ${format(end)}`;
}

const defaultCategoryId = () => String(props.holidayCategories.find((category) => category.slug === 'school')?.id ?? '');
const holidayForm = useForm({ title: '', holiday_category_id: defaultCategoryId(), start_date: selectedDate.value, end_date: selectedDate.value, recurrence: 'once', academic_year_id: selectedAcademicYearId.value, notes: '' });
const deletingAcademicYear = useForm({ academic_year: '' });
const academicYearDefaults = nextAcademicYearDates();
const academicYearForm = useForm({
    name: suggestedAcademicYearName(academicYearDefaults.start_date, academicYearDefaults.end_date),
    ...academicYearDefaults,
    summer_break_start: '', summer_break_end: '', winter_break_start: '', winter_break_end: '',
    is_current: props.academicYears.length === 0,
});
const categoryForm = useForm({ name: '' });
const categoryOptions = computed(() => props.holidayCategories.map((category) => ({ value: String(category.id), label: category.name, slug: category.slug })));
watch(() => [academicYearForm.start_date, academicYearForm.end_date], () => {
    if (!academicYearNameEdited.value) {
        academicYearForm.name = suggestedAcademicYearName(academicYearForm.start_date, academicYearForm.end_date);
    }
});
watch(() => props.selectedAcademicYearId, syncSelectedYear);
function openAcademicYearModal(year?: AcademicYear) {
    editingAcademicYearId.value = year?.id ?? null;
    academicYearForm.reset();
    academicYearForm.clearErrors();
    if (year) {
        academicYearForm.name = year.name;
        academicYearForm.start_date = year.start_date.slice(0, 10);
        academicYearForm.end_date = year.end_date.slice(0, 10);
        academicYearForm.summer_break_start = year.summer_break_start?.slice(0, 10) ?? '';
        academicYearForm.summer_break_end = year.summer_break_end?.slice(0, 10) ?? '';
        academicYearForm.winter_break_start = year.winter_break_start?.slice(0, 10) ?? '';
        academicYearForm.winter_break_end = year.winter_break_end?.slice(0, 10) ?? '';
        academicYearForm.is_current = year.is_current;
        academicYearNameEdited.value = true;
        showBreakFields.value = Boolean(year.summer_break_start || year.summer_break_end || year.winter_break_start || year.winter_break_end);
    } else {
        const dates = nextAcademicYearDates();
        academicYearForm.name = suggestedAcademicYearName(dates.start_date, dates.end_date);
        academicYearForm.start_date = dates.start_date;
        academicYearForm.end_date = dates.end_date;
        academicYearForm.summer_break_start = '';
        academicYearForm.summer_break_end = '';
        academicYearForm.winter_break_start = '';
        academicYearForm.winter_break_end = '';
        academicYearForm.is_current = props.academicYears.length === 0;
        academicYearNameEdited.value = false;
        showBreakFields.value = false;
    }
    showAcademicYearModal.value = true;
}
function restoreSuggestedYearName() {
    academicYearNameEdited.value = false;
    academicYearForm.name = suggestedAcademicYearName(academicYearForm.start_date, academicYearForm.end_date);
}
function closeAcademicYearModal() {
    if (!academicYearForm.processing) showAcademicYearModal.value = false;
}
function saveAcademicYear() {
    const yearId = editingAcademicYearId.value;
    const yearName = academicYearForm.name;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showAcademicYearModal.value = false;
            showManageYears.value = false;
            success.value = yearId ? `Academic year ${yearName} updated.` : `Academic year ${yearName} added.`;
        },
    };
    if (yearId) academicYearForm.put(`/admin/setup/academic-years/${yearId}`, options);
    else academicYearForm.post('/admin/setup/academic-years', options);
}
const usageNames: Record<string, string> = {
    result_exams: 'exam sessions',
    student_enrollments: 'student enrollments', student_movements: 'student movements',
    teaching_assignments: 'subject teacher assignments', class_teacher_assignments: 'class teacher assignments',
    holidays: 'one-time holidays', timetable_settings: 'timetable settings', timetable_periods: 'timetable periods',
    timetable_requirements: 'timetable requirements', timetable_entries: 'timetable entries',
};
function usageTotal(year: AcademicYear) {
    return Object.values(year.usage ?? {}).reduce((total, count) => total + Number(count), 0);
}
function usageDetails(year: AcademicYear) {
    return Object.entries(year.usage ?? {}).filter(([, count]) => count > 0)
        .map(([key, count]) => `${count} ${usageNames[key] ?? key}`);
}
function editAcademicYear(year: AcademicYear) {
    showManageYears.value = false;
    openAcademicYearModal(year);
}
function openDeleteAcademicYear(year: AcademicYear) {
    yearToDelete.value = year;
    deletingAcademicYear.clearErrors();
    showDeleteYearModal.value = true;
}
function deleteAcademicYear() {
    if (!yearToDelete.value || usageTotal(yearToDelete.value) > 0) return;
    const name = yearToDelete.value.name;
    deletingAcademicYear.delete(`/admin/setup/academic-years/${yearToDelete.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteYearModal.value = false;
            showManageYears.value = false;
            yearToDelete.value = null;
            success.value = `Academic year ${name} deleted.`;
        },
    });
}
function openHolidayForm(date = selectedDate.value, holiday?: Holiday) {
    editingHolidayId.value = holiday?.id ?? null;
    holidayForm.clearErrors();
    if (holiday) {
        holidayForm.title = holiday.title;
        holidayForm.holiday_category_id = String(holiday.holiday_category_id);
        holidayForm.start_date = holiday.start_date.slice(0, 10);
        holidayForm.end_date = holiday.end_date.slice(0, 10);
        holidayForm.recurrence = holiday.recurrence;
        holidayForm.academic_year_id = holiday.academic_year_id ? String(holiday.academic_year_id) : '';
        holidayForm.notes = holiday.notes ?? '';
    } else {
        holidayForm.reset();
        holidayForm.title = '';
        holidayForm.holiday_category_id = defaultCategoryId();
        holidayForm.start_date = date;
        holidayForm.end_date = date;
        holidayForm.recurrence = 'once';
        holidayForm.academic_year_id = selectedAcademicYearId.value;
        holidayForm.notes = '';
    }
    showHolidayModal.value = true;
}
function saveHoliday() {
    const options = { preserveScroll: true, onSuccess: () => { showHolidayModal.value = false; success.value = editingHolidayId.value ? 'Holiday updated.' : 'Holiday added.'; } };
    if (editingHolidayId.value) holidayForm.put(`/admin/setup/holidays/${editingHolidayId.value}`, options);
    else holidayForm.post('/admin/setup/holidays', options);
}
function addCustomCategory() {
    const name = categoryForm.name.trim();
    categoryForm.name = name;
    categoryForm.post('/admin/setup/holidays/categories', {
        preserveScroll: true,
        onSuccess: () => {
            const created = props.holidayCategories.find((category) => category.name.toLowerCase() === name.toLowerCase());
            if (created) holidayForm.holiday_category_id = String(created.id);
            categoryForm.reset();
            showCategoryInput.value = false;
            success.value = 'Custom holiday category added.';
        },
    });
}
function deleteHoliday(holiday: Holiday) {
    if (window.confirm(`Remove “${holiday.title}” from the school calendar?`)) {
        router.delete(`/admin/setup/holidays/${holiday.id}`, { preserveScroll: true, onSuccess: () => { success.value = 'Holiday removed.'; } });
    }
}
</script>

<template>
    <Head title="Academic calendar · Eduminio" />
    <SchoolAdminLayout title="Academic calendar" :school-name="school.name">
        <header class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div><p class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.14em] text-[#168f82]"><CalendarDays class="size-4" />Academics</p><h2 class="mt-2 text-3xl font-semibold tracking-tight text-[#17324d]">Academic calendar</h2><p class="mt-2 max-w-2xl text-sm leading-6 text-[#708496]">View your school calendar by month or year, and manage one-time or recurring holidays.</p></div>
            <div class="flex flex-wrap gap-2 self-start sm:self-auto"><button type="button" class="inline-flex h-11 items-center gap-2 rounded-xl border border-[#d5e0e8] bg-white px-4 text-sm font-semibold text-[#365168] shadow-sm transition hover:border-[#168f82] hover:bg-[#f7fbfa] hover:text-[#11796f]" @click="showManageYears = true"><Settings2 class="size-4" />Manage academic years</button><button type="button" class="inline-flex h-11 items-center gap-2 rounded-xl border border-[#d5e0e8] bg-white px-4 text-sm font-semibold text-[#365168] shadow-sm transition hover:border-[#168f82] hover:bg-[#f7fbfa] hover:text-[#11796f]" @click="openAcademicYearModal()"><CalendarDays class="size-4" />Add academic year</button><button type="button" class="inline-flex h-11 items-center gap-2 rounded-xl bg-[#168f82] px-4 text-sm font-semibold text-white shadow-sm hover:bg-[#11796f]" @click="openHolidayForm()"><Plus class="size-4" />Add holiday</button></div>
        </header>
        <div v-if="success" role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ success }}</div>

        <div v-if="!academicYears.length" class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-950">No academic years are available yet. One-time holidays will be school-wide, and yearly holidays will repeat every year.</div>

        <section class="overflow-hidden rounded-2xl border border-[#e2eaf0] bg-white shadow-sm">
            <div class="flex flex-col gap-4 border-b border-[#edf1f4] p-4 sm:p-5 xl:flex-row xl:items-center xl:justify-between">
                <div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">Calendar view</p><h3 class="mt-1 text-xl font-semibold text-[#17324d]">{{ monthTitle }}</h3><p class="mt-1 text-xs text-[#8293a0]">{{ monthHolidayCount }} holiday {{ monthHolidayCount === 1 ? 'event' : 'events' }} this month<span v-if="selectedYear"> · {{ selectedYear.name }}</span></p></div>
                <div class="flex flex-wrap items-center gap-2">
                    <label v-if="academicYears.length" class="sr-only" for="academic-year-select">Select academic year</label><select v-if="academicYears.length" id="academic-year-select" :value="selectedAcademicYearId ?? ''" class="h-10 min-w-40 rounded-xl border border-[#d5e0e8] bg-white px-3 text-sm font-medium text-[#365168] outline-none focus:border-[#168f82]" @change="selectYear(($event.target as HTMLSelectElement).value)"><option v-for="year in academicYears" :key="year.id" :value="String(year.id)">{{ year.name }}{{ year.is_current ? ' · Current' : '' }}</option></select>
                    <div class="flex items-center rounded-xl border border-[#d5e0e8] p-1"><button type="button" aria-label="Month view" class="rounded-lg px-3 py-1.5 text-xs font-semibold" :class="calendarView === 'month' ? 'bg-[#e8f5f2] text-[#11796f]' : 'text-[#708496]'" @click="calendarView = 'month'">Month</button><button type="button" aria-label="Year view" class="rounded-lg px-3 py-1.5 text-xs font-semibold" :class="calendarView === 'year' ? 'bg-[#e8f5f2] text-[#11796f]' : 'text-[#708496]'" @click="calendarView = 'year'">Year</button></div>
                    <button type="button" class="h-10 rounded-xl border border-[#d5e0e8] px-3 text-sm font-semibold text-[#365168] hover:bg-[#f7fafb]" @click="goToday">Today</button>
                    <div class="flex items-center gap-1"><button type="button" aria-label="Previous month" class="flex size-10 items-center justify-center rounded-xl border border-[#d5e0e8] text-[#536b7d] hover:bg-[#f7fafb]" @click="moveMonth(-1)"><ChevronLeft class="size-4" /></button><button type="button" aria-label="Next month" class="flex size-10 items-center justify-center rounded-xl border border-[#d5e0e8] text-[#536b7d] hover:bg-[#f7fafb]" @click="moveMonth(1)"><ChevronRight class="size-4" /></button></div>
                </div>
            </div>

            <div v-if="calendarView === 'month'" class="grid gap-0 xl:grid-cols-[minmax(0,1fr)_310px]">
                <div class="min-w-0 p-3 sm:p-5">
                    <div class="overflow-x-auto">
                        <div class="min-w-[700px]">
                            <div class="grid grid-cols-7 border-b border-[#edf1f4] pb-2 text-center text-[10px] font-bold uppercase tracking-wide text-[#8293a0]">
                                <div v-for="weekday in weekdays" :key="weekday" class="py-2">{{ weekday }}</div>
                            </div>
                            <div class="grid grid-cols-7">
                                <button v-for="day in visibleDays" :key="day.key" type="button" class="relative min-h-[92px] border-b border-r border-[#edf1f4] p-1.5 text-left transition hover:bg-[#f7fafb] sm:min-h-[112px] sm:p-2" :class="[!day.inMonth ? 'bg-[#fafbfc] text-[#b1bcc5]' : 'bg-white text-[#365168]', day.key === selectedDate ? 'z-10 ring-2 ring-inset ring-[#168f82]' : '']" :aria-label="`${day.key}${day.events.length ? `, ${day.events.map((event) => event.title).join(', ')}` : ''}`" @click="selectDay(day)">
                                    <span class="inline-flex size-7 items-center justify-center rounded-full text-xs font-semibold" :class="day.key === dateKey(today) ? 'bg-[#17324d] text-white' : day.key === selectedDate ? 'bg-[#e8f5f2] text-[#11796f]' : ''">{{ day.date.getDate() }}</span>
                                    <div class="mt-1 space-y-1">
                                        <span v-for="holiday in day.events.slice(0, 2)" :key="holiday.id" class="block truncate rounded px-1.5 py-1 text-[9px] font-semibold leading-3 sm:text-[10px]" :class="categoryClass(holiday.category)">{{ holiday.title }}</span>
                                        <span v-if="day.events.length > 2" class="block px-1 text-[9px] font-semibold text-[#708496]">+{{ day.events.length - 2 }} more</span>
                                    </div>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <aside class="border-t border-[#e2eaf0] bg-[#fbfcfd] p-4 sm:p-5 xl:border-l xl:border-t-0">
                    <div class="flex items-start justify-between gap-3">
                        <div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">Selected day</p><h4 class="mt-1 font-semibold text-[#17324d]">{{ selectedDateTitle }}</h4></div>
                        <button type="button" class="flex size-9 items-center justify-center rounded-lg border border-[#dce6ed] bg-white text-[#536b7d] hover:bg-[#f1f7f6]" aria-label="Add holiday on selected day" @click="openHolidayForm(selectedDate)"><Plus class="size-4" /></button>
                    </div>
                    <div v-if="selectedDateEvents.length" class="mt-4 space-y-3">
                        <article v-for="holiday in selectedDateEvents" :key="holiday.id" class="rounded-xl border border-[#e2eaf0] bg-white p-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0"><span class="rounded-full px-2 py-1 text-[10px] font-bold uppercase" :class="categoryClass(holiday.category)">{{ categoryLabel(holiday.category) }}</span><h5 class="mt-2 font-semibold text-[#17324d]">{{ holiday.title }}</h5><p class="mt-1 text-xs text-[#708496]">{{ holidayDates(holiday) }} · {{ holiday.recurrence === 'yearly' ? 'Repeats yearly' : 'One-time' }}</p><p v-if="holiday.notes" class="mt-2 whitespace-pre-line text-xs leading-5 text-[#536b7d]">{{ holiday.notes }}</p></div>
                                <div class="flex shrink-0 gap-1"><button type="button" class="rounded-md p-1.5 text-[#536b7d] hover:bg-[#f1f5f7]" :aria-label="`Edit ${holiday.title}`" @click="openHolidayForm(selectedDate, holiday)"><Pencil class="size-3.5" /></button><button type="button" class="rounded-md p-1.5 text-red-700 hover:bg-red-50" :aria-label="`Delete ${holiday.title}`" @click="deleteHoliday(holiday)"><Trash2 class="size-3.5" /></button></div>
                            </div>
                        </article>
                    </div>
                    <div v-else class="mt-4 rounded-xl border border-dashed border-[#d5e0e8] bg-white p-4 text-sm text-[#708496]"><p>No holidays on this date.</p><button type="button" class="mt-2 font-semibold text-[#11796f] hover:underline" @click="openHolidayForm(selectedDate)">Add a holiday</button></div>
                    <div class="mt-5 border-t border-[#e2eaf0] pt-4">
                        <p class="text-[10px] font-bold uppercase tracking-wide text-[#8293a0]">Holiday key</p>
                        <div class="mt-3 grid grid-cols-2 gap-2 text-xs"><span class="inline-flex items-center gap-2"><i class="size-2 rounded-full bg-violet-500"></i>Public</span><span class="inline-flex items-center gap-2"><i class="size-2 rounded-full bg-fuchsia-500"></i>Religious</span><span class="inline-flex items-center gap-2"><i class="size-2 rounded-full bg-[#168f82]"></i>School</span><span class="inline-flex items-center gap-2"><i class="size-2 rounded-full bg-sky-500"></i>Winter</span><span class="inline-flex items-center gap-2"><i class="size-2 rounded-full bg-amber-500"></i>Summer</span><span class="inline-flex items-center gap-2"><i class="size-2 rounded-full bg-slate-500"></i>Other</span></div>
                    </div>
                </aside>
            </div>

            <div v-else class="grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 sm:p-5"><article v-for="month in yearMonths" :key="month.month" class="rounded-xl border border-[#e2eaf0] p-3"><h4 class="mb-2 text-sm font-semibold text-[#17324d]">{{ month.name }}</h4><div class="grid grid-cols-7 text-center text-[9px] font-semibold text-[#94a3ae]"><span v-for="weekday in weekdays" :key="weekday" class="py-1">{{ weekday.slice(0, 1) }}</span></div><div class="grid grid-cols-7 text-center"> <button v-for="day in month.days" :key="day.key" type="button" class="relative mx-auto flex size-7 items-center justify-center rounded-full text-[10px]" :class="[day.inMonth ? 'text-[#536b7d] hover:bg-[#f1f7f6]' : 'text-[#c3ccd3]', day.events.length ? 'font-bold text-[#11796f]' : '', day.key === dateKey(today) ? 'bg-[#17324d] text-white' : '']" :aria-label="`${day.key}${day.events.length ? `, ${day.events.map((event) => event.title).join(', ')}` : ''}`" @click="selectDay(day); calendarView = 'month'"><span>{{ day.date.getDate() }}</span><i v-if="day.events.length && day.key !== dateKey(today)" class="absolute bottom-0.5 size-1 rounded-full bg-[#168f82]"></i></button></div></article></div>
        </section>

        <div v-if="showManageYears" class="fixed inset-0 z-[84] flex items-end justify-center bg-[#10283c]/50 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="showManageYears = false"><section role="dialog" aria-modal="true" aria-labelledby="manage-years-title" class="max-h-[90vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-3xl sm:rounded-2xl sm:p-6"><div class="flex items-start justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">School calendar</p><h3 id="manage-years-title" class="mt-1 text-xl font-semibold text-[#17324d]">Manage academic years</h3><p class="mt-1 max-w-xl text-sm leading-5 text-[#708496]">Edit year dates and status. Linked school records are counted before deletion so important history stays safe.</p></div><button type="button" aria-label="Close academic year manager" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" @click="showManageYears = false"><X class="size-5" /></button></div><div v-if="!academicYears.length" class="mt-5 rounded-xl border border-dashed border-[#d5e0e8] p-8 text-center text-sm text-[#708496]">No academic years have been created yet.</div><div v-else class="mt-5 space-y-3"><article v-for="year in academicYears" :key="year.id" class="rounded-2xl border border-[#dfe8ed] bg-[#fbfcfd] p-4"><div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"><div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><h4 class="font-semibold text-[#17324d]">{{ year.name }}</h4><span v-if="year.is_current" class="rounded-full bg-[#e8f5f2] px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-[#11796f]">Current</span></div><p class="mt-1 text-sm text-[#536b7d]">{{ year.start_date.slice(0, 10) }} – {{ year.end_date.slice(0, 10) }}</p><p class="mt-2 text-xs text-[#708496]">{{ usageTotal(year) }} linked {{ usageTotal(year) === 1 ? 'record' : 'records' }}</p><div v-if="usageDetails(year).length" class="mt-2 flex flex-wrap gap-1.5"><span v-for="item in usageDetails(year)" :key="item" class="rounded-full border border-[#e2eaf0] bg-white px-2.5 py-1 text-[10px] text-[#536b7d]">{{ item }}</span></div></div><div class="flex shrink-0 gap-2"><button type="button" class="inline-flex items-center gap-2 rounded-xl border border-[#d5e0e8] bg-white px-3 py-2 text-sm font-semibold text-[#365168] hover:border-[#168f82] hover:text-[#11796f]" @click="editAcademicYear(year)"><Pencil class="size-4" />Edit</button><button type="button" class="inline-flex items-center gap-2 rounded-xl border border-rose-200 bg-white px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50" @click="openDeleteAcademicYear(year)"><Trash2 class="size-4" />Delete</button></div></div></article></div><div class="mt-5 flex justify-end border-t border-[#edf1f4] pt-4"><button type="button" class="rounded-xl bg-[#17324d] px-4 py-2.5 text-sm font-semibold text-white" @click="showManageYears = false">Done</button></div></section></div>

        <div v-if="showAcademicYearModal" class="fixed inset-0 z-[85] flex items-end justify-center bg-[#10283c]/50 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="closeAcademicYearModal" @keydown.esc="closeAcademicYearModal"><section role="dialog" aria-modal="true" aria-labelledby="academic-year-form-title" class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-2xl sm:rounded-2xl sm:p-6"><div class="flex items-start justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">School calendar</p><h3 id="academic-year-form-title" class="mt-1 text-xl font-semibold text-[#17324d]">{{ editingAcademicYearId ? 'Edit academic year' : 'Add academic year' }}</h3><p class="mt-1 max-w-lg text-sm leading-5 text-[#708496]">{{ editingAcademicYearId ? 'Updates apply to the selected year and all records that reference it. Review the dates carefully before saving.' : 'We’ll suggest the next date range from your latest academic year. Review and adjust the dates before saving.' }}</p></div><button type="button" aria-label="Close academic year form" :disabled="academicYearForm.processing" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7] disabled:opacity-50" @click="closeAcademicYearModal"><X class="size-5" /></button></div>
            <div v-if="editingAcademicYearId && editingAcademicYear && usageTotal(editingAcademicYear)" class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm leading-5 text-amber-950"><strong>Dates affect linked records.</strong> This academic year has {{ usageTotal(editingAcademicYear) }} linked records. Updating dates will not move those records, so check that your new range still matches the school year.</div>
            <form class="mt-5 space-y-4" @submit.prevent="saveAcademicYear"><div class="grid gap-3 sm:grid-cols-2"><label class="block text-sm font-medium text-[#365168]">Academic year name<span class="mt-1 flex items-center gap-2"><input v-model="academicYearForm.name" required maxlength="20" :class="field" placeholder="2027-2028" @input="academicYearNameEdited = true"><button v-if="academicYearNameEdited && !editingAcademicYearId" type="button" class="shrink-0 text-xs font-semibold text-[#11796f] hover:underline" @click="restoreSuggestedYearName">Use suggested</button></span><small v-if="academicYearForm.errors.name" :class="errorClass">{{ academicYearForm.errors.name }}</small><small v-else-if="!editingAcademicYearId" class="mt-1 block text-xs font-normal text-[#8293a0]">Suggested from the start and end dates; you can rename it.</small></label><div class="flex items-center rounded-xl border border-[#dce6ed] bg-[#f8fafb] px-3 py-3 text-xs leading-5 text-[#536b7d]"><CalendarDays class="mr-2 size-4 shrink-0 text-[#168f82]" /><span v-if="editingAcademicYear">Editing <strong class="text-[#17324d]">{{ editingAcademicYear.name }}</strong></span><span v-else-if="latestAcademicYear">Next after <strong class="text-[#17324d]">{{ latestAcademicYear.name }}</strong></span><span v-else>This will be your school’s first academic year.</span></div><label class="block text-sm font-medium text-[#365168]">Starts<input v-model="academicYearForm.start_date" required type="date" :class="field"><small v-if="academicYearForm.errors.start_date" :class="errorClass">{{ academicYearForm.errors.start_date }}</small></label><label class="block text-sm font-medium text-[#365168]">Ends<input v-model="academicYearForm.end_date" required type="date" :min="academicYearForm.start_date" :class="field"><small v-if="academicYearForm.errors.end_date" :class="errorClass">{{ academicYearForm.errors.end_date }}</small></label></div>
                <button type="button" class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#11796f] hover:underline" @click="showBreakFields = !showBreakFields"><Plus v-if="!showBreakFields" class="size-3.5" /><X v-else class="size-3.5" />{{ showBreakFields ? 'Hide optional holiday periods' : 'Add optional summer and winter break dates' }}</button>
                <div v-if="showBreakFields" class="grid gap-3 rounded-xl border border-[#dce6ed] bg-[#f8fafb] p-3 sm:grid-cols-2"><label class="block text-xs font-semibold text-[#536b7d]">Summer break starts<input v-model="academicYearForm.summer_break_start" type="date" :class="field"><small v-if="academicYearForm.errors.summer_break_start" :class="errorClass">{{ academicYearForm.errors.summer_break_start }}</small></label><label class="block text-xs font-semibold text-[#536b7d]">Summer break ends<input v-model="academicYearForm.summer_break_end" type="date" :min="academicYearForm.summer_break_start || academicYearForm.start_date" :class="field"><small v-if="academicYearForm.errors.summer_break_end" :class="errorClass">{{ academicYearForm.errors.summer_break_end }}</small></label><label class="block text-xs font-semibold text-[#536b7d]">Winter break starts<input v-model="academicYearForm.winter_break_start" type="date" :class="field"><small v-if="academicYearForm.errors.winter_break_start" :class="errorClass">{{ academicYearForm.errors.winter_break_start }}</small></label><label class="block text-xs font-semibold text-[#536b7d]">Winter break ends<input v-model="academicYearForm.winter_break_end" type="date" :min="academicYearForm.winter_break_start || academicYearForm.start_date" :class="field"><small v-if="academicYearForm.errors.winter_break_end" :class="errorClass">{{ academicYearForm.errors.winter_break_end }}</small></label><p class="text-xs leading-5 text-[#8293a0] sm:col-span-2">These dates are optional planning notes. Add individual holidays in the calendar when you need them to appear as events.</p></div>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-[#dce6ed] p-3"><input v-model="academicYearForm.is_current" type="checkbox" :disabled="academicYears.length === 0" class="mt-0.5 size-4 rounded border-[#c7d3dc] accent-[#168f82] disabled:opacity-60"><span><span class="block text-sm font-semibold text-[#365168]">Make this the current academic year</span><span class="mt-0.5 block text-xs leading-5 text-[#8293a0]">{{ academicYears.length === 0 ? 'The first academic year is automatically marked current.' : academicYearForm.is_current ? 'The current-year marker will move from ' + (academicYears.find((year) => year.is_current)?.name ?? 'the existing year') + ' to this year.' : 'The existing current academic year will remain active until you change it.' }}</span></span></label><small v-if="academicYearForm.errors.is_current" :class="errorClass">{{ academicYearForm.errors.is_current }}</small>
                <div class="flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:flex-row sm:justify-end"><button type="button" :disabled="academicYearForm.processing" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9] disabled:opacity-50" @click="closeAcademicYearModal">Cancel</button><button :disabled="academicYearForm.processing" class="inline-flex items-center justify-center gap-2 rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#11796f] disabled:opacity-60"><span v-if="academicYearForm.processing" class="size-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></span><Pencil v-else-if="editingAcademicYearId" class="size-4" /><Plus v-else class="size-4" />{{ academicYearForm.processing ? 'Saving…' : editingAcademicYearId ? 'Save changes' : 'Create academic year' }}</button></div></form>
        </section></div>

        <div v-if="showDeleteYearModal && yearToDelete" class="fixed inset-0 z-[95] flex items-end justify-center bg-[#10283c]/60 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="showDeleteYearModal = false"><section role="alertdialog" aria-modal="true" aria-labelledby="delete-year-title" class="w-full rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-lg sm:rounded-2xl sm:p-6"><div class="flex items-start gap-3"><span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-700"><Trash2 class="size-5" /></span><div><p class="text-xs font-bold uppercase tracking-wide text-rose-700">Permanent action</p><h3 id="delete-year-title" class="mt-1 text-xl font-semibold text-[#17324d]">Delete {{ yearToDelete.name }}?</h3><p class="mt-2 text-sm leading-6 text-[#536b7d]">Deleting an academic year cannot be undone. Student attendance and academic records depend on their enrollment history.</p></div></div><div v-if="usageTotal(yearToDelete)" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4"><p class="text-sm font-semibold text-amber-950">Deletion is blocked while records are linked.</p><p class="mt-1 text-xs leading-5 text-amber-900">Move or remove the records below first. This keeps student history and timetable data intact.</p><ul class="mt-2 space-y-1 text-xs text-amber-950"><li v-for="item in usageDetails(yearToDelete)" :key="item">• {{ item }}</li></ul></div><div v-else class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm leading-5 text-rose-900">No linked records were found. Confirm only if you are sure this school year was created by mistake.</div><p v-if="deletingAcademicYear.errors.academic_year" role="alert" class="mt-3 text-sm text-rose-700">{{ deletingAcademicYear.errors.academic_year }}</p><div class="mt-5 flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:flex-row sm:justify-end"><button type="button" :disabled="deletingAcademicYear.processing" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9]" @click="showDeleteYearModal = false">Cancel</button><button type="button" :disabled="usageTotal(yearToDelete) > 0 || deletingAcademicYear.processing" class="inline-flex items-center justify-center gap-2 rounded-xl bg-rose-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-rose-800 disabled:cursor-not-allowed disabled:opacity-40" @click="deleteAcademicYear"><span v-if="deletingAcademicYear.processing" class="size-4 animate-spin rounded-full border-2 border-white/40 border-t-white"></span><Trash2 v-else class="size-4" />{{ deletingAcademicYear.processing ? 'Deleting…' : 'Delete academic year' }}</button></div></section></div>

        <div v-if="showHolidayModal" class="fixed inset-0 z-[80] flex items-end justify-center bg-[#10283c]/45 p-0 backdrop-blur-[2px] sm:items-center sm:p-5" @click.self="showHolidayModal = false"><section role="dialog" aria-modal="true" aria-labelledby="holiday-form-title" class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-xl sm:rounded-2xl sm:p-6"><div class="flex items-start justify-between gap-3"><div><p class="text-xs font-bold uppercase tracking-wide text-[#168f82]">School calendar</p><h3 id="holiday-form-title" class="mt-1 text-xl font-semibold text-[#17324d]">{{ editingHolidayId ? 'Edit holiday' : 'Add holiday' }}</h3><p class="mt-1 text-sm text-[#708496]">Set a date or a date range, then choose whether it repeats yearly.</p></div><button type="button" aria-label="Close holiday form" class="rounded-lg p-2 text-[#708496] hover:bg-[#f1f5f7]" @click="showHolidayModal = false"><X class="size-5" /></button></div>
                <form class="mt-5 space-y-4" @submit.prevent="saveHoliday"><label class="block text-sm font-medium text-[#365168]">Holiday name<input v-model="holidayForm.title" required maxlength="120" :class="field" placeholder="Winter break, Eid holiday, Independence Day"><small v-if="holidayForm.errors.title" :class="errorClass">{{ holidayForm.errors.title }}</small></label><div class="grid gap-3 sm:grid-cols-2"><div><label class="block text-sm font-medium text-[#365168]">Category<select v-model="holidayForm.holiday_category_id" required :class="field"><option v-for="category in categoryOptions" :key="category.value" :value="category.value">{{ category.label }}</option></select><small v-if="holidayForm.errors.holiday_category_id" :class="errorClass">{{ holidayForm.errors.holiday_category_id }}</small></label><button type="button" class="mt-2 text-xs font-semibold text-[#11796f] hover:underline" @click="showCategoryInput = !showCategoryInput">{{ showCategoryInput ? 'Cancel custom category' : '+ Add custom category' }}</button><div v-if="showCategoryInput" class="mt-2 rounded-xl border border-[#dce6ed] bg-[#f7fafb] p-3"><label class="block text-xs font-semibold text-[#536b7d]">Category name<input v-model="categoryForm.name" required maxlength="60" :class="field" placeholder="Sports day"><small v-if="categoryForm.errors.name" :class="errorClass">{{ categoryForm.errors.name }}</small></label><button type="button" :disabled="categoryForm.processing" class="mt-2 rounded-lg bg-[#17324d] px-3 py-2 text-xs font-semibold text-white disabled:opacity-60" @click="addCustomCategory">{{ categoryForm.processing ? 'Saving…' : 'Save category' }}</button></div></div><label class="text-sm font-medium text-[#365168]">Repeat<select v-model="holidayForm.recurrence" required :class="field"><option value="once">One time</option><option value="yearly">Every year</option></select><small v-if="holidayForm.errors.recurrence" :class="errorClass">{{ holidayForm.errors.recurrence }}</small></label><label class="text-sm font-medium text-[#365168]">Starts<input v-model="holidayForm.start_date" required type="date" :class="field"><small v-if="holidayForm.errors.start_date" :class="errorClass">{{ holidayForm.errors.start_date }}</small></label><label class="text-sm font-medium text-[#365168]">Ends<input v-model="holidayForm.end_date" required type="date" :min="holidayForm.start_date" :class="field"><small v-if="holidayForm.errors.end_date" :class="errorClass">{{ holidayForm.errors.end_date }}</small></label></div><p v-if="holidayForm.recurrence === 'yearly'" class="rounded-lg bg-[#f2f7f8] p-3 text-xs leading-5 text-[#536b7d]"><Repeat class="mr-1 inline size-3.5" />This event repeats using the same month and day every year and is shared across academic years.</p><p v-else-if="selectedYear" class="rounded-lg bg-[#f2f7f8] p-3 text-xs leading-5 text-[#536b7d]">This one-time holiday will be saved for <strong>{{ selectedYear.name }}</strong>.</p><label class="block text-sm font-medium text-[#365168]">Notes <span class="font-normal text-[#8293a0]">Optional</span><textarea v-model="holidayForm.notes" rows="2" maxlength="2000" :class="field" placeholder="School notice or details for staff"></textarea><small v-if="holidayForm.errors.notes" :class="errorClass">{{ holidayForm.errors.notes }}</small></label><div class="flex flex-col-reverse gap-2 border-t border-[#edf1f4] pt-4 sm:flex-row sm:justify-end"><button type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-[#5c7182] hover:bg-[#f4f7f9]" @click="showHolidayModal = false">Cancel</button><button :disabled="holidayForm.processing" class="rounded-xl bg-[#168f82] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60">{{ holidayForm.processing ? 'Saving…' : editingHolidayId ? 'Save holiday' : 'Add holiday' }}</button></div></form>
            </section></div>
    </SchoolAdminLayout>
</template>
