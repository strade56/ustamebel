<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { money, moneyRange, group, type Locale } from '@/lib/format';

const props = withDefaults(
    defineProps<{
        tiyin: number;
        high?: number; // berilsa — oraliq: "7,9 – 9,4 mln so‘m"
        bare?: boolean; // faqat raqam: "4 300 000"
        size?: 'sm' | 'md' | 'lg' | 'xl' | 'inherit';
    }>(),
    { size: 'inherit' },
);

const locale = computed(() => (usePage().props.locale as Locale) ?? 'uz');
const text = computed(() =>
    props.high !== undefined ? moneyRange(props.tiyin, props.high, locale.value) : props.bare ? group(props.tiyin) : money(props.tiyin, locale.value),
);
const cls = {
    inherit: '',
    sm: 'font-display text-base font-bold',
    md: 'font-display text-xl font-bold',
    lg: 'font-display text-2xl font-extrabold',
    xl: 'font-display text-[30px] leading-[1.1] font-extrabold',
};
</script>

<template>
    <span class="tabular-nums whitespace-nowrap" :class="cls[size]">{{ text }}</span>
</template>
