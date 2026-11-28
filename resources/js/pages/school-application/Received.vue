<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppPageShell from '@/components/AppPageShell.vue';

defineProps<{ reference: string }>();
</script>

<template>
    <AppPageShell>
        <Head title="Application received" />
        <section class="mx-auto my-8 max-w-xl rounded-3xl border border-[#e2eaf0] bg-white p-7 text-center shadow-sm sm:p-10">
            <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-[#e2f5f1] text-2xl text-[#168f82]" aria-hidden="true">✓</div>
            <p class="mt-6 text-sm font-semibold uppercase tracking-wide text-[#168f82]">Application received</p>
            <h1 class="mt-2 text-2xl font-semibold">Your payment is being reviewed</h1>
            <p class="mt-3 leading-7 text-[#5f7486]">
                Your school application and payment proof have been saved. We’ll verify the transfer manually. After approval, the school administrator will receive a secure account setup link.
            </p>
            <div class="mt-6 rounded-xl bg-[#f5f8fb] p-4 text-sm">
                <span class="text-[#708496]">Application reference</span>
                <p class="mt-1 break-all font-mono font-semibold">{{ reference }}</p>
            </div>
            <div class="mt-7 flex flex-wrap justify-center gap-3">
                <Link href="/" class="rounded-xl bg-[#17324d] px-5 py-3 text-sm font-semibold text-white transition hover:bg-[#23496b]">Back to Eduminio</Link>
                <Link href="/admin/login" class="rounded-xl border border-[#d6e1e9] px-5 py-3 text-sm font-semibold text-[#29465e] transition hover:bg-[#f5f8fb]">Sign in</Link>
            </div>
        </section>
    </AppPageShell>
</template>
