<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Construction } from '@lucide/vue';
import SchoolAdminLayout from '@/components/SchoolAdminLayout.vue';

defineProps<{ page: string; schoolName: string }>();
</script>

<template>
    <SchoolAdminLayout :title="page" :school-name="schoolName">
        <section class="mx-auto max-w-3xl rounded-3xl border border-[#e2eaf0] bg-white px-6 py-12 text-center shadow-sm sm:px-12 sm:py-16">
            <div class="mx-auto flex size-16 items-center justify-center rounded-2xl bg-[#e8f5f2] text-[#168f82]"><Construction class="size-8" /></div>
            <p class="mt-6 text-xs font-bold uppercase tracking-[0.16em] text-[#168f82]">In the roadmap</p>
            <h2 class="mt-2 text-2xl font-semibold">{{ page }} is coming soon</h2>
            <p class="mx-auto mt-3 max-w-lg text-sm leading-6 text-[#708496]">This section is included in your school workspace navigation. We’ll build its working features in steps and connect it to your school’s records.</p>
            <Link href="/admin/students" class="mt-7 inline-flex items-center gap-2 rounded-xl bg-[#17324d] px-5 py-3 text-sm font-semibold text-white hover:bg-[#244764]"><ArrowLeft class="size-4" />Go to student management</Link>
        </section>
    </SchoolAdminLayout>
</template>
