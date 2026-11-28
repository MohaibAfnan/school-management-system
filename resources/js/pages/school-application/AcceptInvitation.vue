<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import AppPageShell from '@/components/AppPageShell.vue';

defineProps<{ email: string; name: string; school: string; token: string }>();
</script>

<template>
    <AppPageShell>
        <Head title="Create school admin login" />
        <section class="mx-auto my-8 max-w-lg rounded-3xl border border-[#e2eaf0] bg-white p-7 shadow-sm sm:p-9">
            <p class="text-sm font-semibold uppercase tracking-wide text-[#168f82]">Secure invitation</p>
            <h1 class="mt-2 text-2xl font-semibold">Set up your school account</h1>
            <p class="mt-2 leading-6 text-[#5f7486]">Create a password to finish setting up administrator access for <strong class="text-[#17324d]">{{ school }}</strong>.</p>

            <div class="mt-5 rounded-xl bg-[#f5f8fb] p-4 text-sm">
                <p class="font-medium">{{ name }}</p>
                <p class="mt-1 text-[#708496]">{{ email }}</p>
            </div>

            <Form :action="`/school-admin/invitation/${token}`" method="post" v-slot="{ errors, processing }" class="mt-6 space-y-4">
                <label class="block text-sm font-medium" for="password">
                    Password
                    <input id="password" name="password" type="password" minlength="10" autocomplete="new-password" required class="mt-1 w-full rounded-lg border border-[#d4e0e8] p-3 outline-none transition focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/15" />
                    <span class="mt-1 block text-xs font-normal text-[#708496]">Use at least 10 characters.</span>
                    <span v-if="errors.password" class="mt-1 block text-sm text-red-600">{{ errors.password }}</span>
                </label>
                <label class="block text-sm font-medium" for="password_confirmation">
                    Confirm password
                    <input id="password_confirmation" name="password_confirmation" type="password" minlength="10" autocomplete="new-password" required class="mt-1 w-full rounded-lg border border-[#d4e0e8] p-3 outline-none transition focus:border-[#168f82] focus:ring-2 focus:ring-[#168f82]/15" />
                </label>
                <button :disabled="processing" class="w-full rounded-xl bg-[#17324d] p-3 font-semibold text-white transition hover:bg-[#23496b] disabled:cursor-not-allowed disabled:opacity-60">
                    {{ processing ? 'Creating your account…' : 'Create account and continue' }}
                </button>
            </Form>
        </section>
    </AppPageShell>
</template>
