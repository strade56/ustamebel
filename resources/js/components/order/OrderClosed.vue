<script setup lang="ts">
// Kuzatuv-yopilgan: yakun, to‘lov xulosasi, kafolat, sharh taklifi, hujjatlar.
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import Icon from '@/components/ui/Icon.vue';
import StageTimeline, { type TimelineStage } from '@/components/ui/StageTimeline.vue';
import WarrantyPanel from '@/components/order/WarrantyPanel.vue';
import { money, type Locale } from '@/lib/format';
import type { OrderView } from '@/types/order';

const props = defineProps<{ order: OrderView }>();
const locale = computed(() => usePage().props.locale as Locale);
const compact = computed<TimelineStage[]>(() => props.order.stages.map((s) => ({ key: s.code, label: s.code, state: 'done' })));
const acts = computed(() => props.order.stages.flatMap((s) => s.acts));
const photos = computed(() => props.order.stages.flatMap((s) => s.photos));
</script>

<template>
    <section class="card flex flex-col items-start gap-3 border-2 border-success bg-success-tint-2 p-5">
        <div class="flex size-12 items-center justify-center rounded-full bg-success text-white"><Icon name="check" :size="24" :stroke="3" /></div>
        <span class="bdg bg-success-bg text-success">{{ trans('closed.badge', { date: order.closedAt ?? '' }) }}</span>
        <h2 class="text-[22px] leading-tight">{{ trans('closed.title') }}</h2>
        <p class="muted text-sm leading-[1.45]">{{ trans('closed.text') }}</p>
        <div class="w-full"><StageTimeline :stages="compact" variant="compact" closed :label="trans('order.progress_sr', { done: String(7)})" /></div>
    </section>

    <section class="card flex flex-col gap-2.5 p-[18px]">
        <h3 class="mb-0.5 text-base">{{ trans('closed.summary') }}</h3>
        <div class="flex justify-between text-sm"><span class="muted">{{ trans('order.contract_sum') }}</span><b>{{ money(order.total, locale) }}</b></div>
        <div class="flex justify-between text-sm"><span class="muted">{{ trans('closed.released') }}</span><b class="text-success">{{ money(order.escrow.released, locale) }}</b></div>
        <div class="flex justify-between text-sm"><span class="muted">{{ trans('escrow.in_escrow') }}</span><b>{{ money(order.escrow.escrow, locale) }}</b></div>
        <div v-if="order.durationDays !== null" class="flex justify-between text-sm">
            <span class="muted">{{ trans('closed.duration') }}</span>
            <b>{{ trans(order.isLate ? 'closed.days_late' : 'closed.days_on_time', { n: String(order.durationDays)}) }}</b>
        </div>
    </section>

    <section v-if="order.warrantyMonths" class="card flex flex-col gap-3.5 border-sand-line bg-sand-200 p-[18px]">
        <div class="flex items-center gap-3">
            <span class="text-walnut"><Icon name="shield" /></span>
            <div class="flex-1">
                <b class="text-[15px]">{{ trans('closed.warranty', { n: String(order.warrantyMonths)}) }}</b>
                <p class="muted mt-0.5 text-[13px]">{{ trans('closed.warranty_until', { date: order.warrantyUntil ?? '' }) }}</p>
            </div>
        </div>
        <WarrantyPanel v-if="order.warranty.canClaim || order.warranty.claims.length" :order-id="order.id" :warranty="order.warranty" />
    </section>

    <section v-if="order.role === 'buyer'" class="card flex flex-col gap-3.5 p-[18px]">
        <div class="flex items-center gap-3">
            <Avatar :initials="order.master.initials" :color="order.master.color" :size="44" round />
            <div class="flex-1">
                <b class="text-[15px]">{{ trans('closed.rate') }}</b>
                <p class="muted text-[13px]">{{ trans('closed.rate_sub') }}</p>
            </div>
        </div>
        <div class="flex justify-center gap-2" aria-hidden="true">
            <svg v-for="i in 5" :key="i" width="36" height="36" viewBox="0 0 24 24"><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z" :class="i <= (order.reviewRating ?? 0) ? 'fill-star' : 'fill-line-track'" /></svg>
        </div>
        <p v-if="order.reviewRating" class="muted text-center text-[13px]">{{ trans('review.done', { n: String(order.reviewRating) }) }}</p>
        <Link v-else :href="`/buyurtma/${order.id}/sharh`" class="btn btn-p w-full no-underline">{{ trans('closed.review') }}</Link>
    </section>

    <section class="card px-[18px] py-2">
        <a v-for="a in acts" :key="a.url" :href="a.url" target="_blank" class="flex h-[52px] items-center gap-3 border-b border-line-soft text-ink no-underline last:border-0">
            <span class="text-accent"><Icon name="file" /></span>
            <span class="flex-1 text-sm font-medium">{{ a.name ?? trans('track.act') }}</span>
            <span class="muted rotate-180"><Icon name="back" :size="18" /></span>
        </a>
        <a v-if="photos.length" :href="photos[0]" target="_blank" class="flex h-[52px] items-center gap-3 text-ink no-underline">
            <span class="text-accent"><Icon name="camera" /></span>
            <span class="flex-1 text-sm font-medium">{{ trans('closed.photos', { n: String(photos.length)}) }}</span>
            <span class="muted rotate-180"><Icon name="back" :size="18" /></span>
        </a>
        <p v-if="!acts.length && !photos.length" class="muted py-3 text-sm">{{ trans('closed.no_files') }}</p>
    </section>
    <Link v-if="order.role === 'buyer'" href="/sorov/yangi" class="btn btn-s w-full no-underline">{{ trans('closed.again') }}</Link>
</template>
