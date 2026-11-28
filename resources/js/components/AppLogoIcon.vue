<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 64 64"
        :class="className"
        v-bind="$attrs"
    >
        <rect x="2" y="2" width="60" height="60" rx="19" fill="#17324D" />
        <path d="M14 22.5c7-2.3 13.1-1.1 18 3.1v22c-4.9-4.2-11-5.4-18-3.1v-22Z" fill="#F7FBFC" />
        <path d="M50 22.5c-7-2.3-13.1-1.1-18 3.1v22c4.9-4.2 11-5.4 18-3.1v-22Z" fill="#DDF5EF" />
        <path d="M32 25.6v22" stroke="#25B7A0" stroke-width="3" stroke-linecap="round" />
        <path d="M20 29.5c3.2-.3 6.2.3 8.7 1.9M20 35c3.2-.3 6.2.3 8.7 1.9M44 29.5c-3.2-.3-6.2.3-8.7 1.9M44 35c-3.2-.3-6.2.3-8.7 1.9" stroke="#7694A3" stroke-width="1.8" stroke-linecap="round" />
        <path d="M45.5 12.5v6M42.5 15.5h6" stroke="#F1C56B" stroke-width="2" stroke-linecap="round" />
    </svg>
</template>
