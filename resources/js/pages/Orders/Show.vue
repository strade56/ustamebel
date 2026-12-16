<script setup lang="ts">
// shortcut: buyurtma holati va bosqichlari; to‘liq kuzatuv (Kuzatuv-mobil/desktop, to‘lov, tasdiq) 5-bosqichda
import { Head, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge, { type OrderStatus } from '@/components/ui/Badge.vue';
import StageTimeline, { type StageState, type TimelineStage } from '@/components/ui/StageTimeline.vue';
import type { MasterSummary } from '@/components/ui/MasterCard.vue';
import { money, type Locale } from '@/lib/format';

const props = defineProps<{
    order: {
        id: number; number: string; status: OrderStatus; type: string; total: number; deadline: string | null;
        master: MasterSummary;
        stages: { code: string; status: string; amount: number | null }[];
    };
}>();

const page = usePage();
const locale = computed(() => page.props.locale as Locale);
const status = computed(() => page.props.flash.status);

const STATE: Record<string, StageState> = { confirmed: 'done', active: 'current', awaiting_confirmation: 'current', awaiting_funding: 'current', disputed: 'dispute' };
const stages = computed<TimelineStage[]>(() =>
    props.order.stages.map((s) => ({
        key: s.code,
        label: trans(`order.stage.${s.code}`),
        meta: s.amount ? money(s.amount, locale.value) : undefined,
        metaTone: s.status === 'awaiting_funding' ? 'warning' : 'muted',
        state: STATE[s.status] ?? 'pending',
    })),
);
const advance = computed(() => props.order.stages.find((s) => s.code === 'advance'));
</script>

<template>
    <Head :title="trans('order.title', { number: order.number })" />
    <AppHeader class="hidden lg:block" />
    <div class="lg:hidden"><PageBar :title="trans('order.title', { number: order.number })" :subtitle="order.type" back="/" /></div>

    <main class="mx-auto box-border flex max-w-[1280px] flex-col gap-4 px-4 pt-2 pb-8 lg:gap-6 lg:px-8 lg:pt-7">
        <p v-if="status" role="status" class="rounded-btn bg-accent-50 px-3.5 py-3 text-[13.5px] text-accent-ink">{{ status }}</p>

        <div class="card flex flex-wrap items-center gap-4 p-5 lg:p-6">
            <Avatar :initials="order.master.initials" :color="order.master.color" :size="52" />
            <div class="flex flex-[1_1_220px] flex-col gap-1">
                <h1 class="text-xl max-lg:hidden lg:text-[28px]">{{ trans('order.title', { number: order.number }) }}</h1>
                <span class="text-[15px] font-semibold">{{ order.master.name }} · {{ order.type }}</span>
                <span class="muted text-[13px]">{{ trans('order.total', { sum: money(order.total, locale) }) }}</span>
            </div>
            <Badge kind="status" :status="order.status" />
        </div>

        <div v-if="order.status === 'awaiting_advance' && advance?.amount" class="flex items-center gap-2.5 rounded-btn bg-warning-bg px-3.5 py-3 text-[13.5px] text-warning">
            {{ trans('order.next_advance', { sum: money(advance.amount, locale) }) }}
        </div>

        <section class="card px-5 py-6 lg:px-8 lg:pt-8 lg:pb-7">
            <div class="hidden overflow-x-auto lg:block"><div class="min-w-[760px]"><StageTimeline :stages="stages" /></div></div>
            <div class="lg:hidden"><StageTimeline :stages="stages" variant="vertical" /></div>
        </section>
    </main>
</template>
