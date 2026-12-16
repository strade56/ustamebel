<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';

// Qum gradientidagi skelet, spinner yo‘q. `shape` — preview’dagi tayyor shakllar.
withDefaults(defineProps<{ shape?: 'offer' | 'order' | 'line'; count?: number; width?: string; height?: string }>(), {
    shape: 'line',
    count: 1,
});
</script>

<template>
    <div role="status" aria-live="polite" class="flex flex-col gap-3">
        <span class="sr-only">{{ trans('state.loading') }}</span>
        <template v-for="n in count" :key="n">
            <div v-if="shape === 'offer'" class="card flex flex-col gap-3 p-4" aria-hidden="true">
                <div class="flex items-center gap-3">
                    <div class="sk size-12 rounded-btn" />
                    <div class="flex flex-1 flex-col gap-2"><div class="sk h-3.5 w-3/5" /><div class="sk h-3 w-2/5" /></div>
                </div>
                <div class="sk h-6 w-1/2" />
                <div class="grid grid-cols-3 gap-1.5"><div v-for="i in 3" :key="i" class="sk h-[70px] rounded-[10px]" /></div>
                <div class="sk h-11 rounded-btn" />
            </div>
            <div v-else-if="shape === 'order'" class="card flex flex-col gap-2.5 p-3.5" aria-hidden="true">
                <div class="flex justify-between"><div class="sk h-3 w-[30%]" /><div class="sk h-[18px] w-[18%] rounded-[9px]" /></div>
                <div class="sk h-4 w-[70%]" />
                <div class="sk h-3 w-1/2" />
                <div class="flex gap-[3px]"><div v-for="i in 7" :key="i" class="sk h-1 w-full rounded-sm" /></div>
            </div>
            <div v-else class="sk" :style="{ width: width ?? '100%', height: height ?? '14px' }" aria-hidden="true" />
        </template>
    </div>
</template>
