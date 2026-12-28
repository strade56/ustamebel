<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import Icon from './Icon.vue';
import MoneyText from './MoneyText.vue';

// Ikki ko‘rinish: oddiy (summa + izoh) va to‘liq (taqsimot chizig‘i bilan, kuzatuv sahifasi).
const props = defineProps<{
    escrow: number; // tiyin
    note?: string;
    breakdown?: { released: number; escrow: number; upcoming: number; total: number };
    helpHref?: string;
    list?: boolean; // desktop kuzatuv: taqsimot qatorlar bilan (Kuzatuv-desktop)
}>();

const pct = (v: number) => (props.breakdown && props.breakdown.total > 0 ? (v / props.breakdown.total) * 100 : 0);
</script>

<template>
    <section class="on-dark card flex flex-col gap-3.5 border-accent bg-accent p-[18px] text-white" :aria-label="trans('trust.protected')">
        <div class="flex items-center justify-between">
            <span class="inline-flex items-center gap-2 text-sm font-semibold"><Icon name="shield" />{{ breakdown ? trans('trust.protected') : trans('escrow.in_escrow') }}</span>
            <a v-if="helpHref" :href="helpHref" class="text-[13px] text-accent-ondark hover:text-white">{{ trans('escrow.how_it_works') }}</a>
        </div>
        <div>
            <span v-if="breakdown" class="text-[13px] text-accent-ondark">{{ trans('escrow.in_escrow') }}</span>
            <p><MoneyText :tiyin="escrow" size="xl" /></p>
        </div>
        <p v-if="note" class="text-sm leading-[1.45] text-accent-ondark">{{ note }}</p>
        <template v-if="breakdown">
            <div class="flex h-2 gap-1" aria-hidden="true">
                <div class="rounded bg-accent-soft" :style="{ flex: pct(breakdown.released) }" />
                <div class="rounded bg-white" :style="{ flex: pct(breakdown.escrow) }" />
                <div class="rounded bg-white/20" :style="{ flex: pct(breakdown.upcoming) }" />
            </div>
            <dl v-if="list" class="flex flex-col gap-2 text-sm text-accent-ondark">
                <div class="flex justify-between"><dt>{{ trans('escrow.released') }}</dt><dd class="font-bold text-white"><MoneyText :tiyin="breakdown.released" bare /></dd></div>
                <div class="flex justify-between"><dt>{{ trans('escrow.in_escrow') }}</dt><dd class="font-bold text-white"><MoneyText :tiyin="breakdown.escrow" bare /></dd></div>
                <div class="flex justify-between"><dt>{{ trans('escrow.upcoming_long') }}</dt><dd class="font-bold text-white"><MoneyText :tiyin="breakdown.upcoming" bare /></dd></div>
                <div class="flex justify-between border-t border-white/20 pt-2.5"><dt>{{ trans('escrow.total_short') }}</dt><dd class="font-bold text-white"><MoneyText :tiyin="breakdown.total" /></dd></div>
            </dl>
            <dl v-else class="grid grid-cols-3 gap-2 text-xs text-accent-ondark">
                <div><dt>{{ trans('escrow.released') }}</dt><dd class="text-[13px] font-bold text-white"><MoneyText :tiyin="breakdown.released" bare /></dd></div>
                <div><dt>{{ trans('escrow.in_escrow') }}</dt><dd class="text-[13px] font-bold text-white"><MoneyText :tiyin="breakdown.escrow" bare /></dd></div>
                <div><dt>{{ trans('escrow.upcoming') }}</dt><dd class="text-[13px] font-bold text-white"><MoneyText :tiyin="breakdown.upcoming" bare /></dd></div>
            </dl>
            <div v-if="!list" class="flex justify-between border-t border-white/20 pt-3 text-[13px] text-accent-ondark">
                <span>{{ trans('escrow.total') }}</span><b class="text-white"><MoneyText :tiyin="breakdown.total" /></b>
            </div>
        </template>
    </section>
</template>
