<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { BadgeCheck, ChevronRight, ShieldCheck, UserRound } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import { dashboard } from '@/routes';
import { edit as editProfile } from '@/routes/profile';

const page = usePage();
const user = page.props.auth.user;

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Dashboard" />
    

    <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-8 p-6 md:p-10">
        <section class="rounded-3xl bg-[#17324d] px-7 py-9 text-white shadow-lg shadow-[#17324d]/10 sm:px-10">
            <AppLogo />
            <div class="mt-10 max-w-2xl">
                <p class="text-sm font-medium text-[#a8dcd4]">School workspace</p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">Welcome back, {{ user.name }}</h1>
                <p class="mt-3 max-w-xl leading-7 text-white/70">
                    Your Eduminio account is ready. Manage your profile and security settings from your workspace.
                </p>
            </div>
        </section>

        <section class="grid gap-5 md:grid-cols-2">
            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-6 shadow-sm dark:border-sidebar-border dark:bg-card">
                <div class="flex size-11 items-center justify-center rounded-xl bg-[#eaf6f3] text-[#168f82]">
                    <UserRound class="size-5" />
                </div>
                <h2 class="mt-5 text-lg font-semibold">Your account</h2>
                <p class="mt-1 text-sm text-muted-foreground">{{ user.email }}</p>
                <Link :href="editProfile()" class="mt-5 inline-flex items-center gap-1 text-sm font-semibold text-[#168f82] hover:underline">
                    Manage profile <ChevronRight class="size-4" />
                </Link>
            </article>

            <article class="rounded-2xl border border-[#e2eaf0] bg-white p-6 shadow-sm dark:border-sidebar-border dark:bg-card">
                <div class="flex size-11 items-center justify-center rounded-xl bg-[#eef2f9] text-[#45627f]">
                    <component :is="user.email_verified_at ? BadgeCheck : ShieldCheck" class="size-5" />
                </div>
                <h2 class="mt-5 text-lg font-semibold">Account security</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ user.email_verified_at ? 'Your email address is verified.' : 'Verify your email address to secure your account.' }}
                </p>
                <p class="mt-5 text-xs font-medium uppercase tracking-wide text-[#8092a0]">
                    {{ user.email_verified_at ? 'Verified' : 'Email verification required' }}
                </p>
            </article>
        </section>
    </div>
</template>
