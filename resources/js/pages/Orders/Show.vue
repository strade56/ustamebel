<script setup lang="ts">
// Kuzatuv: Kuzatuv-mobil, Kuzatuv-desktop, Kuzatuv-nizo, Kuzatuv-yopilgan.
import { Head, Link, usePage, usePoll } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import CancelPanel from '@/components/order/CancelPanel.vue';
import MeasurementCard from '@/components/order/MeasurementCard.vue';
import OrderAction from '@/components/order/OrderAction.vue';
import OrderClosed from '@/components/order/OrderClosed.vue';
import OrderDispute from '@/components/order/OrderDispute.vue';
import ProblemCard from '@/components/order/ProblemCard.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge from '@/components/ui/Badge.vue';
import BottomNav from '@/components/ui/BottomNav.vue';
import EscrowCard from '@/components/ui/EscrowCard.vue';
import Icon from '@/components/ui/Icon.vue';
import StageTimeline, { type TimelineStage } from '@/components/ui/StageTimeline.vue';
import { decimal, group, money, type Locale } from '@/lib/format';
import { currentStage, focusOf } from '@/lib/order';
import type { OrderStage, OrderView } from '@/types/order';

const props = defineProps<{ order: OrderView; paying: boolean }>();

const page = usePage();
const locale = computed(() => page.props.locale as Locale);
const error = computed(() => (page.props.errors as Record<string, string>).order);
const sum = (t: number | null) => money(t ?? 0, locale.value);

const o = computed(() => props.order);
const focus = computed(() => focusOf(o.value));
const current = computed(() => currentStage(o.value.stages));
const view = computed(() => (o.value.status === 'disputed' && o.value.dispute ? 'dispute' : o.value.status === 'closed' ? 'closed' : o.value.status === 'cancelled' ? 'cancelled' : 'track'));

// Provayderdan qaytdi, webhook kutilmoqda: 5 soniyada bir so‘raymiz. 2 daqiqadan keyin to‘lash tugmasi ogohlantirish bilan qaytadi (UX-112)
const unpaid = computed(() => props.paying && focus.value.kind === 'pay');
const slow = ref(false);
const checking = computed(() => unpaid.value && !slow.value);
const poll = usePoll(5000, { only: ['order', 'paying'] }, { autoStart: false });
let slowTimer: ReturnType<typeof setTimeout> | undefined;
onMounted(() => {
    if (!unpaid.value) return;
    poll.start();
    slowTimer = setTimeout(() => (slow.value = true), 120_000);
});
watch(unpaid, (v) => !v && poll.stop());
onBeforeUnmount(() => clearTimeout(slowTimer));

const acting = computed(() => focus.value.kind !== 'wait' && !checking.value);
// Tugma OrderAction’da bor (to‘lovdan tashqari); qolgan holatlarda uni ProblemCard ko‘rsatadi
const problem = computed(() => o.value.actions.dispute && (!acting.value || focus.value.kind === 'pay'));

const PROVIDER: Record<string, string> = { payme: 'Payme', click: 'Click', installment: 'payment.provider.installment' };
const providerName = (p: string | null) => (p ? (p === 'installment' ? trans(PROVIDER[p]) : PROVIDER[p]) : '');

function stageItems(desktop: boolean): TimelineStage[] {
    return o.value.stages.map((s: OrderStage) => {
        const isCurrent = s === current.value;
        const state = s.status === 'confirmed' ? 'done' : s.status === 'disputed' ? 'dispute' : isCurrent ? 'current' : 'pending';
        const label = state === 'done' && !desktop ? trans(`track.done.${s.code}`) : trans(`order.stage.${s.code}`);
        let sub: string | undefined;
        let meta: string | undefined;
        if (state === 'done') {
            sub = {
                advance: [sum(s.amount), providerName(s.provider)].filter(Boolean).join(' · '),
                measurement: [o.value.measurer, trans('track.act_short')].filter(Boolean).join(' · '),
                estimate: trans('track.done_sub.estimate'),
                production: trans('track.done_sub.released', { sum: sum(s.amount) }),
            }[s.code as string];
            meta = desktop && s.code === 'advance' && s.amount ? `${s.done} · ${group(s.amount)}` : (s.done ?? undefined);
        } else if (state === 'pending') {
            sub = {
                measurement: s.due ?? undefined,
                production: s.amount ? sum(s.amount) : undefined,
                installation: [s.due, s.amount ? sum(s.amount) : null].filter(Boolean).join(' · '),
                acceptance: trans('track.pending_sub.acceptance'),
                closed: trans('track.pending_sub.closed'),
            }[s.code as string];
            meta = desktop ? (s.due ?? '—') : undefined;
        } else {
            sub = s.status === 'awaiting_funding' && s.amount ? trans('track.awaiting_payment', { sum: sum(s.amount) }) : undefined;
            meta = s.due ? trans('track.until', { date: s.due }) : desktop ? '—' : undefined;
        }
        return { key: s.code, label, sub: desktop ? undefined : sub || undefined, meta, metaTone: state === 'current' && s.due ? 'warning' : 'muted', state };
    });
}
const vertical = computed(() => stageItems(false));
const horizontal = computed(() => stageItems(true));

const head = computed(() => {
    const f = focus.value;
    if (checking.value) return { title: trans('track.checking'), sub: trans('track.checking_sub'), desk: '' };
    const stage = current.value;
    const date = stage?.due ?? '';
    switch (f.kind) {
        case 'pay':
            return { title: trans('track.head.pay', { stage: trans(`order.stage.${f.stage}`), sum: sum(f.amount) }), sub: trans(`track.sub.pay.${f.stage}`), desk: '' };
        case 'estimate':
            return { title: trans('track.head.estimate'), sub: trans('track.sub.estimate', { sum: sum(f.amount) }), desk: '' };
        case 'confirm':
            return { title: trans(`track.head.confirm.${f.stage}`), sub: trans(`track.sub.confirm.${f.stage}`, { sum: sum(f.amount) }), desk: trans(`track.head.confirm_desk.${f.stage}`) };
        default:
            return { title: trans(`track.wait.${f.key}`, { date }), sub: trans(`track.wait_sub.${f.key}`, { date }), desk: '' };
    }
});
const position = computed(() => (current.value ? o.value.stages.indexOf(current.value) + 1 : 7));
const daysText = computed(() =>
    o.value.isLate ? trans('track.late') : o.value.daysLeft !== null ? trans('track.days_left', { n: String(o.value.daysLeft)}) : '',
);
const title = computed(() =>
    o.value.doors ? trans('track.title_doors', { type: o.value.type, n: String(o.value.doors), number: o.value.number }) : trans('track.title', { type: o.value.type, number: o.value.number }),
);
const subline = computed(() => [o.value.dims, o.value.material, o.value.address, trans('track.started', { date: o.value.startedAt })].filter(Boolean).join(' · '));
// Xaridorda avans va smeta bosqichlarida o‘z tugmalari bor (OrderAction): ikkinchisini ko‘rsatmaymiz
const cancel = computed(() => (o.value.cancel?.free && o.value.role === 'buyer' && o.value.status !== 'measuring' ? null : o.value.cancel));
const nav = computed(() => [
    { href: '/', label: trans('nav.home'), icon: 'home' as const },
    { href: '/buyurtmalarim', label: trans('nav.orders'), icon: 'box' as const },
]);
</script>

<template>
    <Head :title="trans('order.title', { number: order.number })" />
    <AppHeader class="hidden lg:block" />

    <!-- ============ MOBIL ============ -->
    <div class="lg:hidden">
        <div class="flex items-center gap-3 px-4 pt-4 pb-3">
            <Link href="/buyurtmalarim" class="ib" :aria-label="trans('action.back')"><Icon name="back" /></Link>
            <div class="flex flex-1 flex-col gap-0.5">
                <h1 class="text-lg">{{ trans('order.title', { number: order.number }) }}</h1>
                <span class="muted text-[13px]">{{ order.type }} · {{ order.master.name }}</span>
            </div>
            <Link v-if="view !== 'closed'" :href="`/buyurtma/${order.id}/chat`" class="ib" :aria-label="trans('nav.chat')"><Icon name="chat" /></Link>
        </div>

        <main class="flex flex-col gap-3.5 px-4 pt-1 pb-[100px]">
            <p v-if="error" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ error }}</p>

            <OrderDispute v-if="view === 'dispute'" :order="order" :dispute="order.dispute!" />
            <OrderClosed v-else-if="view === 'closed'" :order="order" />
            <section v-else-if="view === 'cancelled'" class="card flex flex-col gap-2 p-[18px]">
                <Badge kind="status" status="cancelled" class="self-start" />
                <h2 class="text-[21px]">{{ trans('track.cancelled') }}</h2>
                <p class="muted text-sm leading-[1.45]">{{ trans('track.cancelled_sub') }}</p>
                <Link v-if="order.offersUrl" :href="order.offersUrl" class="btn btn-p self-start no-underline">{{ trans('track.other_offers') }}</Link>
            </section>
            <template v-else>
                <p v-if="unpaid && slow" role="alert" class="rounded-btn bg-warning-bg px-3.5 py-3 text-[13.5px] text-warning">{{ trans('track.checking_slow') }}</p>
                <section class="card flex flex-col gap-3.5 p-[18px]" :role="checking ? 'status' : undefined" :class="acting && 'border-warning-bar bg-warning-tint'">
                    <div class="flex items-center justify-between">
                        <span class="bdg bg-info-bg text-info">{{ trans(`order.stage.${current?.code ?? 'closed'}`) }} · {{ position }}/7</span>
                        <span v-if="daysText" class="text-[13px] font-semibold" :class="order.isLate ? 'text-danger' : 'text-warning'">{{ daysText }}</span>
                    </div>
                    <h2 class="text-[21px] leading-tight">{{ head.title }}</h2>
                    <p class="muted text-sm leading-[1.45]">{{ head.sub }}</p>
                </section>

                <EscrowCard :escrow="order.escrow.escrow" :breakdown="order.escrow" />

                <section class="card px-[18px] pt-[18px] pb-1.5">
                    <h3 class="mb-4 text-[17px]">{{ trans('track.stages') }}</h3>
                    <StageTimeline :stages="vertical" variant="vertical">
                        <template #current>
                            <OrderAction v-if="acting" :order="order" :focus="focus" />
                        </template>
                    </StageTimeline>
                </section>
            </template>

            <template v-if="view !== 'closed'">
                <section class="card flex flex-col gap-3.5 p-4">
                    <div class="flex items-center gap-3">
                        <Avatar :initials="order.master.initials" :color="order.master.color" :size="48" />
                        <div class="flex flex-1 flex-col gap-1">
                            <b class="font-display text-base font-bold">{{ order.master.name }}</b>
                            <span class="muted text-[13px]">★ {{ decimal(order.master.rating, 1) }} · {{ trans('trust.orders_n', { n: String(order.master.orders)}) }} · {{ order.master.district }}</span>
                        </div>
                        <Badge v-if="order.master.verified" kind="verified">{{ trans('trust.verified_short') }}</Badge>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <Link :href="`/buyurtma/${order.id}/chat`" class="btn btn-s h-11 no-underline"><Icon name="chat" :size="18" />{{ trans('track.write') }}</Link>
                        <a v-if="order.master.phone" :href="`tel:+${order.master.phone.replace(/\D/g, '')}`" class="btn btn-s h-11 no-underline"><Icon name="phone" :size="18" />{{ trans('track.call') }}</a>
                        <span v-else class="muted self-center text-[12.5px] leading-tight">{{ trans('track.phone') }}: {{ trans('track.phone_locked') }}</span>
                    </div>
                </section>

                <section class="card flex flex-col gap-2.5 p-4">
                    <h3 class="text-base">{{ trans('track.details') }}</h3>
                    <div v-if="order.dims" class="flex justify-between gap-3 text-sm"><span class="muted">{{ trans('track.size') }}</span><b class="text-right">{{ order.dims }}</b></div>
                    <div v-if="order.doors" class="flex justify-between gap-3 text-sm"><span class="muted">{{ trans('track.doors') }}</span><b class="text-right">{{ trans('track.doors_n', { n: String(order.doors)}) }}</b></div>
                    <div v-if="order.material" class="flex justify-between gap-3 text-sm"><span class="muted">{{ trans('offers.material') }}</span><b class="text-right">{{ order.material }}</b></div>
                    <div class="flex justify-between gap-3 text-sm"><span class="muted">{{ trans('track.address') }}</span><b class="text-right">{{ order.address }}</b></div>
                </section>
            </template>
            <ProblemCard v-if="view === 'track' && problem" :order-id="order.id" link class="p-4" />
            <CancelPanel v-if="cancel" :order-id="order.id" :cancel="cancel" class="card p-4" />
            <section v-if="order.measurement" class="card p-4"><MeasurementCard :m="order.measurement" :measurer="order.measurer" /></section>
        </main>
        <BottomNav :items="nav" :label="trans('nav.main')" />
    </div>

    <!-- ============ DESKTOP ============ -->
    <main class="mx-auto box-border hidden max-w-[1280px] flex-col gap-6 px-8 pt-7 pb-16 lg:flex">
        <nav class="muted flex gap-2 text-sm" :aria-label="trans('track.breadcrumb')">
            <Link href="/buyurtmalarim" class="text-ink-muted">{{ trans('nav.my_orders') }}</Link><span>/</span><span>#{{ order.number }}</span>
        </nav>
        <p v-if="error" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ error }}</p>

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-2.5">
                <div class="flex gap-2">
                    <Badge kind="status" :status="order.status" />
                    <Badge v-if="order.escrow.escrow > 0" kind="escrow" />
                </div>
                <h1 class="text-[34px]">{{ title }}</h1>
                <p class="muted text-[15px]">{{ subline }}</p>
            </div>
            <div class="flex gap-2.5">
                <Link :href="`/buyurtma/${order.id}/chat`" class="btn btn-s no-underline"><Icon name="chat" :size="18" />{{ trans(order.role === 'seller' ? 'chat.open' : 'track.chat') }}</Link>
            </div>
        </div>

        <section class="card overflow-x-auto px-7 pt-7 pb-6">
            <div class="min-w-[840px]"><StageTimeline :stages="horizontal" /></div>
        </section>

        <div class="flex flex-wrap items-start gap-6">
            <div class="flex min-w-0 flex-[999_1_560px] flex-col gap-6">
                <div v-if="view === 'dispute'" class="flex flex-col gap-3.5"><OrderDispute :order="order" :dispute="order.dispute!" /></div>
                <div v-else-if="view === 'closed'" class="flex flex-col gap-3.5"><OrderClosed :order="order" /></div>
                <section v-else-if="view === 'cancelled'" class="card flex flex-col gap-2 p-7">
                    <h2 class="text-2xl">{{ trans('track.cancelled') }}</h2>
                    <p class="muted text-[15px]">{{ trans('track.cancelled_sub') }}</p>
                    <Link v-if="order.offersUrl" :href="order.offersUrl" class="btn btn-p self-start no-underline">{{ trans('track.other_offers') }}</Link>
                </section>
                <section v-else class="card flex flex-col gap-5 p-7" :role="checking ? 'status' : undefined" :class="acting && 'border-warning-bar'">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-col gap-1.5">
                            <span class="sec">{{ trans('track.step', { n: String(position), stage: trans(`order.stage.${current?.code ?? 'closed'}`) }) }}</span>
                            <h2 class="text-2xl">{{ head.desk || head.title }}</h2>
                        </div>
                        <span v-if="current?.due" class="bdg bg-warning-bg text-warning">
                            <Icon name="clock" :size="14" />{{ trans('track.due_badge', { date: current.due }) }}<template v-if="order.daysLeft !== null"> · {{ trans('track.days_n', { n: String(order.daysLeft)}) }}</template>
                        </span>
                    </div>
                    <p v-if="unpaid && slow" role="alert" class="rounded-btn bg-warning-bg px-3.5 py-3 text-[13.5px] text-warning">{{ trans('track.checking_slow') }}</p>
                    <OrderAction v-if="acting" :order="order" :focus="focus" desktop />
                    <p v-else class="muted text-[15px] leading-normal">{{ head.sub }}</p>
                </section>

                <section v-if="order.measurement" class="card px-7 py-6"><MeasurementCard :m="order.measurement" :measurer="order.measurer" /></section>

                <section class="card px-7 py-6">
                    <h3 class="mb-4 text-lg">{{ trans('track.history') }}</h3>
                    <table class="t">
                        <thead>
                            <tr>
                                <th scope="col" class="w-[18%]">{{ trans('track.col.date') }}</th>
                                <th scope="col" class="w-[52%]">{{ trans('track.col.event') }}</th>
                                <th scope="col" class="w-[30%] text-right">{{ trans('track.col.amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(h, i) in order.history" :key="i">
                                <td class="muted">{{ h.at }}</td>
                                <td :class="h.tone === 'danger' && 'text-danger'">{{ h.text }}</td>
                                <td class="text-right" :class="[h.amount && 'font-semibold', h.tone === 'success' && 'text-success']">{{ h.amount ? sum(h.amount) : '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </div>

            <aside class="flex min-w-0 flex-[1_1_340px] flex-col gap-5">
                <EscrowCard :escrow="order.escrow.escrow" :breakdown="order.escrow" list />
                <section class="card flex flex-col gap-3.5 p-[22px]">
                    <div class="flex items-center gap-3">
                        <Avatar :initials="order.master.initials" :color="order.master.color" :size="52" />
                        <div class="flex flex-1 flex-col gap-1">
                            <b class="font-display text-[17px] font-bold">{{ order.master.name }}</b>
                            <span class="muted text-[13px]">{{ [order.master.district, order.master.experience ? trans('trust.experience_n', { n: String(order.master.experience)}) : ''].filter(Boolean).join(' · ') }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <Badge v-if="order.master.verified" kind="verified" />
                        <Badge kind="rating" :rating="order.master.rating" :count="order.master.reviews" />
                        <Badge kind="wood">{{ trans('trust.orders_n', { n: String(order.master.orders)}) }}</Badge>
                    </div>
                    <div class="flex flex-col gap-2 text-sm">
                        <div class="flex justify-between gap-3"><span class="muted">{{ trans('track.phone') }}</span><b v-if="order.master.phone">{{ order.master.phone }}</b><span v-else class="text-right">{{ trans('track.phone_locked') }}</span></div>
                        <div v-if="order.measurer" class="flex justify-between"><span class="muted">{{ trans('track.measurer') }}</span><b>{{ order.measurer }}</b></div>
                    </div>
                </section>
                <CancelPanel v-if="cancel" :order-id="order.id" :cancel="cancel" class="card p-[22px]" />
                <ProblemCard v-if="view === 'track' && order.actions.dispute" :order-id="order.id" :link="problem" class="px-[22px] py-[18px]" />
            </aside>
        </div>
    </main>
</template>
