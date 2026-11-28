<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';

withDefaults(defineProps<{ wide?: boolean; showSignIn?: boolean }>(), {
    wide: false,
    showSignIn: true,
});
</script>

<template>
    <div class="flex min-h-svh flex-col bg-[#f5f8fb] px-5 text-[#17324d] sm:px-8">
        <header class="mx-auto flex h-20 w-full max-w-7xl items-center justify-between">
            <Link href="/" aria-label="Eduminio home" class="rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#168f82]">
                <AppLogo />
            </Link>
            <slot name="actions">
                <Link
                    v-if="showSignIn"
                    href="/admin/login"
                    class="rounded-lg px-4 py-2 text-sm font-semibold text-[#425b70] transition hover:bg-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#168f82]"
                >
                    Sign in
                </Link>
            </slot>
        </header>
        <main class="mx-auto w-full flex-1 py-7" :class="wide ? 'max-w-7xl' : 'max-w-5xl'">
            <slot />
        </main>
        <footer class="mx-auto flex min-h-14 w-full max-w-7xl items-center justify-between border-t border-[#dce6ed] text-xs text-[#8293a0]">
            <span>© {{ new Date().getFullYear() }} Eduminio</span>
            <span>School management workspace</span>
        </footer>
    </div>
</template>
