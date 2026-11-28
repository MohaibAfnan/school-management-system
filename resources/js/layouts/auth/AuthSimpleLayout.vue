<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-[#f5f8fb] p-6 text-[#17324d] md:p-10"
    >
        <div class="w-full max-w-sm">
            <div class="flex flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        :href="home()"
                        aria-label="Eduminio home"
                        class="mb-1 flex items-center gap-3 rounded-lg font-medium focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#168f82]"
                    >
                        <AppLogo />
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-xl font-medium">{{ title }}</h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <section class="rounded-2xl border border-[#e2eaf0] bg-white p-6 shadow-sm">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
