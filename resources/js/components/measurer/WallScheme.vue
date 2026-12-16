<script setup lang="ts">
// Devor sxemasi: kiritilgan o‘lchamlar bo‘yicha jonli chiziladi (Olchash-dalolatnoma).
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const props = defineProps<{ width: number; height: number; plinth: number; socket: number }>();

const W = 300;
const H = 200;
// O‘lcham hali kiritilmagan bo‘lsa, xira namunaviy devor
const empty = computed(() => !(props.width > 0 && props.height > 0));
const dw = computed(() => (empty.value ? 2400 : props.width));
const dh = computed(() => (empty.value ? 2600 : props.height));
const k = computed(() => Math.min((W - 90) / dw.value, (H - 60) / dh.value));
const w = computed(() => dw.value * k.value);
const h = computed(() => dh.value * k.value);
const x0 = computed(() => (W - w.value) / 2 + 12);
const y0 = computed(() => 14 + (H - 60 - h.value) / 2);
const plinthH = computed(() => Math.max(3, props.plinth * k.value));
const socketY = computed(() => y0.value + h.value - props.socket * k.value);
</script>

<template>
    <svg :viewBox="`0 0 ${W} ${H}`" class="block h-auto w-full rounded-btn bg-sand-100" :class="empty && 'opacity-40'" role="img" :aria-label="trans('measurer.scheme')">
        <rect :x="x0" :y="y0" :width="w" :height="h" class="fill-sand-100 stroke-walnut" stroke-width="3" />
        <rect :x="x0" :y="y0 + h - plinthH" :width="w" :height="plinthH" class="fill-oak" />
        <text :x="x0 + w / 2" :y="y0 + h - plinthH - 4" text-anchor="middle" class="fill-walnut font-serif text-[9px]">{{ trans('measurer.plinth_short', { n: String(plinth) }) }}</text>
        <rect v-if="socket > 0" :x="x0 + w * 0.78" :y="socketY - 6" width="14" height="12" rx="2" class="fill-sand-200 stroke-walnut" />
        <text v-if="socket > 0" :x="x0 + w * 0.78 + 14" :y="socketY - 10" text-anchor="end" class="fill-walnut font-serif text-[9px]">{{ trans('measurer.socket_short', { n: String(socket) }) }}</text>
        <!-- o‘lcham chiziqlari -->
        <line :x1="x0" :x2="x0 + w" :y1="y0 + h + 14" :y2="y0 + h + 14" class="stroke-accent" stroke-width="1.5" />
        <text :x="x0 + w / 2" :y="y0 + h + 26" text-anchor="middle" class="fill-accent font-serif text-[11px] font-bold">{{ empty ? '' : width }}</text>
        <line :x1="x0 - 14" :x2="x0 - 14" :y1="y0" :y2="y0 + h" class="stroke-accent" stroke-width="1.5" />
        <text :x="x0 - 20" :y="y0 + h / 2" text-anchor="middle" :transform="`rotate(-90 ${x0 - 20} ${y0 + h / 2})`" class="fill-accent font-serif text-[11px] font-bold">{{ empty ? '' : height }}</text>
    </svg>
</template>
