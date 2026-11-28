<script setup lang="ts">
import { ArrowRight, Check } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';

withDefaults(defineProps<{ activeStep: 1 | 2 | 3; sticky?: boolean; compact?: boolean }>(), { sticky: true, compact: false });

const steps = [
    { number: 1, label: 'Class & sections', href: '/admin/classes' },
    { number: 2, label: 'Subjects', href: '/admin/subjects' },
    { number: 3, label: 'Teacher assignment', href: '/admin/teaching-assignments' },
] as const;
</script>

<template>
    <div :class="['rounded-2xl border border-[#dce6ed] bg-white shadow-sm', compact ? 'flex flex-col gap-1.5 p-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3 sm:px-3' : 'mt-8 p-3 sm:px-5', sticky && 'sticky bottom-2 z-20 bg-white/95 shadow-[0_12px_40px_-16px_rgba(23,50,77,0.35)] backdrop-blur-md']">
        <div v-if="!compact" class="mb-2 flex items-center justify-between gap-2 px-1"><span class="text-[9px] font-bold uppercase tracking-[0.14em] text-[#8293a0]">Academic workflow</span><span class="rounded-full bg-[#f1f5f7] px-2 py-1 text-[9px] font-bold uppercase tracking-wide text-[#536b7d]">Step {{ activeStep }} of 3</span></div>
        <nav aria-label="Academic setup steps" class="flex min-w-0 items-center justify-between gap-1 overflow-x-auto">
            <template v-for="(step, index) in steps" :key="step.number">
                <Link :href="step.href" :aria-current="activeStep === step.number ? 'step' : undefined" class="flex shrink-0 items-center gap-1.5 rounded-lg px-1.5 py-1.5 transition sm:px-2" :class="activeStep === step.number ? 'bg-[#e8f5f2] text-[#11796f] ring-1 ring-inset ring-[#bde5dd]' : 'text-[#536b7d] hover:bg-[#f5f8fa]'">
                    <span :class="['flex items-center justify-center rounded-full text-[10px] font-bold', compact ? 'size-6' : 'size-7 text-xs', activeStep === step.number ? 'bg-[#168f82] text-white' : activeStep > step.number ? 'bg-emerald-50 text-emerald-700' : 'bg-[#f0f4f6] text-[#708496]']">
                        <Check v-if="activeStep > step.number" class="size-3.5" />
                        <span v-else>{{ step.number }}</span>
                    </span>
                    <span class="whitespace-nowrap text-[10px] font-semibold sm:text-xs">{{ step.number }} · {{ step.label }}</span>
                </Link>
                <ArrowRight v-if="index < steps.length - 1" aria-hidden="true" class="size-3.5 shrink-0 text-[#b4c0c8]" />
            </template>
        </nav>
        <div v-if="compact && $slots.actions" class="flex shrink-0 items-center border-t border-[#e8eef2] pt-1.5 sm:border-l sm:border-t-0 sm:pl-3 sm:pt-0"><slot name="actions" /></div>
    </div>
</template>
