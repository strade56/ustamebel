<script setup lang="ts">
withDefaults(defineProps<{ size?: number; text?: boolean }>(), { size: 34, text: true });
</script>

<template>
    <span class="inline-flex items-center gap-2.5">
        <svg :width="size" :height="size" viewBox="0 0 44 44" aria-hidden="true">
            <rect width="44" height="44" rx="11" class="fill-accent" />
            <rect x="11" y="10" width="22" height="25" rx="2" fill="none" class="stroke-sand-200" stroke-width="2.5" />
            <path d="M22 10v25" class="stroke-sand-200" stroke-width="2.5" />
            <path d="M18.5 21v3M25.5 21v3" class="stroke-logo-handle" stroke-width="2.5" stroke-linecap="round" />
        </svg>
        <span v-if="text" class="font-display text-[21px] leading-none font-extrabold tracking-[-0.02em] text-ink">UstaMebel</span>
    </span>
</template>
