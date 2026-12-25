<script setup lang="ts">
// O‘lchash dalolatnomasi: xaridor, usta, moderator va admin sahifalarida bir xil (FUNC-101).
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import type { Measurement } from '@/types/order';

const props = defineProps<{ m: Measurement; measurer?: string | null }>();
const SIZES = ['width', 'height', 'depth', 'skew', 'socket', 'plinth'] as const;
const sizes = computed(() => SIZES.filter((k) => props.m[k] !== null));
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-base">{{ trans('measurer.report_title') }}</h3>
            <Badge v-if="m.skewWarn" kind="warning">{{ trans('measurement.skew') }}</Badge>
        </div>
        <dl class="grid grid-cols-2 gap-x-5 gap-y-2 text-sm">
            <div v-for="k in sizes" :key="k" class="flex flex-wrap justify-between gap-x-2">
                <dt class="muted">{{ trans(`measurer.${k}`) }}</dt>
                <dd class="font-semibold">{{ trans('measurement.mm', { n: String(m[k]) }) }}</dd>
            </div>
        </dl>
        <p v-if="m.note" class="text-sm leading-normal">{{ m.note }}</p>
        <div v-if="m.photos.length" class="grid max-w-[460px] grid-cols-4 gap-1.5">
            <a v-for="p in m.photos" :key="p.url" :href="p.url" target="_blank" rel="noopener">
                <img :src="p.url" :alt="trans(`measurer.photo.${p.label}`)" loading="lazy" class="aspect-square w-full rounded-[10px] object-cover" />
            </a>
        </div>
        <div class="flex items-center justify-between gap-3">
            <p class="muted text-[13px] leading-normal">
                {{ trans('measurement.signed', { name: m.signer ?? '—', at: m.signedAt }) }}<template v-if="measurer"><br />{{ trans('track.measurer') }}: {{ measurer }}</template>
            </p>
            <a v-if="m.signature" :href="m.signature" target="_blank" rel="noopener" class="shrink-0"><img :src="m.signature" :alt="trans('measurer.signature')" loading="lazy" class="h-12 w-24 object-contain" /></a>
        </div>
    </div>
</template>
