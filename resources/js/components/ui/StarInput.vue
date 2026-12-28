<script setup lang="ts">
// Yulduzcha bilan baho: haqiqiy radio, shuning uchun strelka tugmalari va ekran o‘quvchi ishlaydi (UX-11).
import { trans } from 'laravel-vue-i18n';
import { useId } from 'vue';

defineProps<{ label: string; size?: number }>();
const model = defineModel<number>({ required: true });
const name = useId();
</script>

<template>
    <div class="flex" :class="size ? 'gap-1.5' : ''" role="radiogroup" :aria-label="label">
        <label v-for="i in 5" :key="i" class="cursor-pointer rounded-btn has-focus-visible:outline-2 has-focus-visible:outline-accent" :class="size ? 'p-0.5' : 'p-2.5'">
            <input v-model="model" type="radio" :name="name" :value="i" class="sr-only" :aria-label="trans('review.stars_n', { n: String(i), label: trans(`review.label.${i}`) })" />
            <svg :width="size ?? 24" :height="size ?? 24" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z" :class="i <= model ? 'fill-star' : 'fill-line-track'" /></svg>
        </label>
    </div>
</template>
