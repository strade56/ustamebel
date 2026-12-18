<script setup lang="ts">
// Buyurtmalarim. shortcut: alohida preview yo‘q — Kuzatuv kartalari uslubida oddiy ro‘yxat.
import { Head, Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import Badge, { type OrderStatus } from '@/components/ui/Badge.vue';
import BottomNav from '@/components/ui/BottomNav.vue';
import Button from '@/components/ui/Button.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import StageTimeline, { type TimelineStage } from '@/components/ui/StageTimeline.vue';
import { money, type Locale } from '@/lib/format';

type Row = { id: number; number: string; status: OrderStatus; type: string; master: string; total: number; stages: Record<string, string> };
type Req = { id: number; number: string; type: string; district: string; open: boolean; offers: number };
defineProps<{ orders: Row[]; requests: Req[] }>();

const locale = computed(() => usePage().props.locale as Locale);
const segments = (o: Row): TimelineStage[] => {
    const entries = Object.entries(o.stages);
    const cur = entries.findIndex(([, s]) => s !== 'confirmed' && s !== 'pending');
    return entries.map(([code, s], i) => ({ key: code, label: code, state: s === 'confirmed' ? 'done' : s === 'disputed' ? 'dispute' : i === cur ? 'current' : 'pending' }));
};
const done = (o: Row) => Object.values(o.stages).filter((s) => s === 'confirmed').length;
</script>

<template>
    <Head :title="trans('nav.my_orders')" />
    <AppHeader class="hidden lg:block" />
    <div class="lg:hidden"><PageBar :title="trans('nav.my_orders')" back="/" /></div>

    <main class="mx-auto box-border flex max-w-[820px] flex-col gap-3.5 px-4 pt-2 pb-[100px] lg:pt-10">
        <h1 class="hidden text-[34px] lg:block">{{ trans('nav.my_orders') }}</h1>
        <EmptyState v-if="!orders.length && !requests.length" icon="box" :title="trans('orders.empty')" :text="trans('orders.empty_sub')">
            <Button href="/kalkulyator">{{ trans('orders.empty_cta') }}</Button>
        </EmptyState>
        <Link v-for="o in orders" :key="o.id" :href="`/buyurtma/${o.id}`" class="card flex flex-col gap-3 p-[18px] text-ink no-underline hover:border-line-strong">
            <div class="flex items-center justify-between gap-3">
                <b class="font-display text-base">#{{ o.number }}</b>
                <Badge kind="status" :status="o.status" />
            </div>
            <div class="flex justify-between gap-3 text-sm">
                <span>{{ o.type }} · {{ o.master }}</span>
                <b>{{ money(o.total, locale) }}</b>
            </div>
            <StageTimeline :stages="segments(o)" variant="compact" :closed="o.status === 'closed'" :label="trans('order.progress_sr', { done: String(done(o))})" />
        </Link>
        <section v-if="requests.length" class="flex flex-col gap-3" aria-labelledby="my-requests">
            <h2 id="my-requests" class="mt-4 text-[22px]">{{ trans('orders.requests') }}</h2>
            <Link v-for="r in requests" :key="r.id" :href="`/sorov/${r.id}/takliflar`" class="card flex items-center justify-between gap-3 p-[18px] text-ink no-underline hover:border-line-strong">
                <div class="flex flex-col gap-0.5 text-sm">
                    <b class="font-display text-base">#{{ r.number }}</b>
                    <span class="muted">{{ r.type }} · {{ r.district }}</span>
                </div>
                <div class="flex flex-col items-end gap-1.5 text-[13px]">
                    <Badge :kind="r.open ? 'success' : 'draft'">{{ trans(r.open ? 'orders.request_open' : 'feed.closed') }}</Badge>
                    <span class="muted">{{ trans('feed.offers_n', { n: String(r.offers) }) }}</span>
                </div>
            </Link>
        </section>
    </main>
    <div class="lg:hidden">
        <BottomNav :items="[{ href: '/', label: trans('nav.home'), icon: 'home' }, { href: '/buyurtmalarim', label: trans('nav.orders'), icon: 'box' }]" :label="trans('nav.main')" />
    </div>
</template>
