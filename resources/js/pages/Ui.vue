<script setup lang="ts">
// /ui — komponentlar galereyasi. Tuzilishi preview/Main.html bilan bir xil, solishtirish uchun.
// Namunaviy ma’lumotlar preview’dan olingan (Akmal Mebel, #UM-24817 …).
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AdminSidebar from '@/components/ui/AdminSidebar.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge, { type OrderStatus } from '@/components/ui/Badge.vue';
import BottomNav from '@/components/ui/BottomNav.vue';
import Button from '@/components/ui/Button.vue';
import Card from '@/components/ui/Card.vue';
import Chip from '@/components/ui/Chip.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import EscrowCard from '@/components/ui/EscrowCard.vue';
import Input from '@/components/ui/Input.vue';
import LangSwitch from '@/components/ui/LangSwitch.vue';
import Logo from '@/components/ui/Logo.vue';
import MasterCard, { type MasterSummary } from '@/components/ui/MasterCard.vue';
import MoneyText from '@/components/ui/MoneyText.vue';
import OfferCard from '@/components/ui/OfferCard.vue';
import OtpInput from '@/components/ui/OtpInput.vue';
import PhoneInput from '@/components/ui/PhoneInput.vue';
import Select from '@/components/ui/Select.vue';
import SellerSidebar from '@/components/ui/SellerSidebar.vue';
import Skeleton from '@/components/ui/Skeleton.vue';
import StageTimeline, { type StageState, type TimelineStage } from '@/components/ui/StageTimeline.vue';

const som = (n: number) => n * 100; // tiyin

const KEYS = ['advance', 'measurement', 'estimate', 'production', 'installation', 'acceptance', 'closed'];
const stages = (states: StageState[], metas: (string | undefined)[] = []): TimelineStage[] =>
    KEYS.map((k, i) => ({ key: k, label: trans(`order.stage.${k}`), state: states[i], meta: metas[i], metaTone: states[i] === 'current' ? 'warning' : 'muted' }));

const horizontal = computed(() =>
    stages(['done', 'done', 'done', 'current', 'pending', 'pending', 'pending'], ['2-dek · to‘landi', '4-dek', '5-dek', 'Muddat: 18-dek', '20-dek', '—', '—']),
);
const vertical = computed(() =>
    stages(['done', 'current', 'pending'], ['2-dek', '18-dek gacha']).slice(0, 3).map((s, i) => ({ ...s, label: [trans('order.stage.advance'), trans('order.stage.production'), trans('order.stage.installation')][i] })),
);
const compactActive = computed(() => stages(['done', 'done', 'done', 'current', 'pending', 'pending', 'pending']));
const compactDispute = computed(() => stages(['done', 'done', 'done', 'done', 'dispute', 'pending', 'pending']));
const compactClosed = computed(() => stages(Array(7).fill('done')));

const master: MasterSummary = {
    id: 1, name: 'Akmal Mebel', initials: 'AM', color: null, district: 'Sergeli', verified: true, rating: 4.9, reviews: 212, orders: 148,
    photos: [{ caption: 'Ish' }, { caption: 'Ish' }, { caption: 'Ish' }],
};
const offer = {
    id: 1, price: som(8_600_000), days: 12, warrantyMonths: 24, morePhotos: 18, highlight: trans('offer.best_balance'),
    comment: 'Egger LDSP, Blum relslar. O‘rtadagi eshik — oynali. O‘lchash bepul, ertaga 10:00 dan keyin boramiz.',
    master: { ...master, photos: [{ caption: 'Portfolio' }, { caption: 'Portfolio' }, { caption: '' }] },
};
const statuses: OrderStatus[] = ['awaiting_advance', 'production', 'disputed', 'closed', 'draft'];

const width = ref('2400');
const height = ref('3400');
const district = ref('chilonzor');
const phone = ref('+998 90 123 45 67');
const code = ref('481');
const chip = ref('Tavsiya');
const loading = ref(false);
</script>

<template>
    <Head :title="trans('ui.title')" />
    <div class="mx-auto flex max-w-[1440px] flex-col gap-16 px-4 py-10 pb-32 md:px-20 md:py-[72px]">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <div class="flex flex-col gap-4">
                <Logo :size="44" />
                <h1 class="text-[40px] leading-[1.05] font-bold md:text-[56px]">{{ trans('ui.title') }}</h1>
                <p class="muted max-w-[720px] text-lg leading-normal">{{ trans('ui.subtitle') }}</p>
            </div>
            <LangSwitch />
        </div>

        <div class="grid gap-12 lg:grid-cols-2">
            <section class="flex flex-col gap-6">
                <h2 class="sec">03 · {{ trans('ui.formats') }}</h2>
                <Card class="flex flex-col gap-[18px] p-8">
                    <div class="flex items-baseline justify-between border-b border-line-soft pb-4"><span class="lbl">{{ trans('ui.money') }}</span><MoneyText :tiyin="som(12_500_000)" class="font-display text-[28px] leading-none font-extrabold" /></div>
                    <div class="flex items-baseline justify-between border-b border-line-soft pb-4"><span class="lbl">{{ trans('ui.range') }}</span><MoneyText :tiyin="som(7_866_000)" :high="som(9_405_000)" size="md" /></div>
                    <div class="flex items-baseline justify-between border-b border-line-soft pb-4"><span class="lbl">{{ trans('ui.phone') }}</span><span class="text-lg font-semibold">+998 90 123 45 67</span></div>
                    <div class="flex items-baseline justify-between border-b border-line-soft pb-4"><span class="lbl">{{ trans('ui.date') }}</span><span class="text-lg font-semibold">18-dekabr, 2026</span></div>
                    <div class="flex items-baseline justify-between"><span class="lbl">{{ trans('ui.size') }}</span><span class="text-lg font-semibold">2400 × 2600 × 600 mm</span></div>
                </Card>
            </section>
            <section class="flex flex-col gap-6">
                <h2 class="sec">04 · {{ trans('ui.fields') }}</h2>
                <Card class="grid gap-5 p-8 sm:grid-cols-2">
                    <Input v-model="width" :label="trans('ui.width')" inputmode="numeric" />
                    <PhoneInput v-model="phone" :label="trans('auth.phone_label')" />
                    <Input v-model="height" :label="trans('ui.height')" inputmode="numeric" :error="trans('ui.max_height')" />
                    <Select v-model="district" :label="trans('ui.district')" :options="[{ value: 'chilonzor', label: 'Chilonzor' }, { value: 'sergeli', label: 'Sergeli' }]" />
                    <div class="sm:col-span-2"><OtpInput v-model="code" /></div>
                </Card>
            </section>
        </div>

        <section class="flex flex-col gap-6">
            <h2 class="sec">05 · {{ trans('ui.buttons') }}</h2>
            <Card class="flex flex-wrap items-center gap-4 p-8">
                <Button>{{ trans('action.confirm') }}</Button>
                <Button variant="secondary">{{ trans('action.open_chat') }}</Button>
                <Button variant="ghost">{{ trans('action.details') }}</Button>
                <Button variant="danger" icon="alert">{{ trans('action.problem') }}</Button>
                <Button disabled>{{ trans('action.send') }}</Button>
                <Button :loading="true">{{ trans('action.sending') }}</Button>
                <Button size="sm" :loading="loading" @click="loading = !loading">{{ trans('action.make_offer') }}</Button>
                <Button variant="secondary" size="sm">{{ trans('action.filter') }}</Button>
                <Button variant="payme">Payme</Button>
                <Button variant="click">Click</Button>
                <div class="flex gap-2">
                    <Chip v-for="c in ['Tavsiya', 'Arzonroq', 'Tezroq']" :key="c" :active="chip === c" @click="chip = c">{{ c }}</Chip>
                </div>
            </Card>
        </section>

        <section class="flex flex-col gap-6">
            <h2 class="sec">06 · {{ trans('ui.badges') }}</h2>
            <Card class="flex flex-wrap items-center gap-3.5 p-8">
                <Badge kind="verified" />
                <Badge kind="escrow" />
                <Badge kind="rating" :rating="4.9" :count="212" />
                <Badge kind="wood">{{ trans('trust.orders_done_n', { n: '148' }) }}</Badge>
                <Badge kind="wood">{{ trans('trust.experience_n', { n: '7' }) }}</Badge>
                <span class="h-[26px] w-px bg-line" aria-hidden="true" />
                <Badge v-for="s in statuses" :key="s" kind="status" :status="s" />
            </Card>
        </section>

        <section class="flex flex-col gap-6">
            <h2 class="sec">07 · {{ trans('ui.timeline') }}</h2>
            <Card class="overflow-x-auto px-8 pt-8 pb-7"><div class="min-w-[760px]"><StageTimeline :stages="horizontal" /></div></Card>
            <div class="grid gap-5 md:grid-cols-3">
                <Card class="flex flex-col gap-4 p-6">
                    <span class="lbl">{{ trans('ui.timeline_vertical') }}</span>
                    <StageTimeline :stages="vertical" variant="vertical" />
                </Card>
                <Card tone="dispute" class="flex flex-col gap-3.5 p-6">
                    <Badge kind="status" status="disputed" class="self-start" />
                    <div class="flex items-center gap-3.5">
                        <div class="flex size-7 items-center justify-center rounded-full bg-danger font-display text-base font-extrabold text-white" aria-hidden="true">!</div>
                        <b class="text-[15px]">{{ trans('ui.dispute_stopped') }}</b>
                    </div>
                    <StageTimeline :stages="compactDispute" variant="compact" :label="trans('order.progress_sr', { done: '4' })" />
                    <p class="muted text-[13px] leading-[1.45]">{{ trans('ui.dispute_note') }}</p>
                </Card>
                <Card tone="closed" class="flex flex-col gap-3.5 p-6">
                    <Badge kind="status" status="closed" class="self-start" />
                    <StageTimeline :stages="compactClosed" variant="compact" closed :label="trans('order.progress_sr', { done: '7' })" />
                    <p class="muted text-[13px] leading-[1.45]">{{ trans('ui.timeline_compact') }}. {{ trans('ui.closed_note') }}</p>
                    <StageTimeline :stages="compactActive" variant="compact" :label="trans('order.progress_sr', { done: '3' })" />
                </Card>
            </div>
        </section>

        <section class="flex flex-col gap-6">
            <h2 class="sec">08 · {{ trans('ui.cards') }}</h2>
            <div class="grid gap-5 lg:grid-cols-[1.4fr_1fr_1fr]">
                <OfferCard :offer="offer" />
                <MasterCard :master="master" />
                <div class="flex flex-col gap-5">
                    <EscrowCard :escrow="som(4_300_000)" :note="trans('escrow.production_note')" />
                    <EscrowCard :escrow="som(4_300_000)" help-href="#" :breakdown="{ released: som(2_580_000), escrow: som(4_300_000), upcoming: som(1_720_000), total: som(8_600_000) }" />
                </div>
            </div>
        </section>

        <section class="flex flex-col gap-6">
            <h2 class="sec">09 · {{ trans('ui.states') }}</h2>
            <div class="grid gap-5 lg:grid-cols-3">
                <Card class="p-4"><Skeleton shape="offer" :count="2" /></Card>
                <Card class="flex min-h-[420px] flex-col">
                    <EmptyState :title="trans('state.empty_offers_title')" :text="trans('state.empty_offers_text', { n: '14' })">
                        <div class="flex w-[200px] gap-1" aria-hidden="true"><div class="h-1.5 flex-1 rounded-[3px] bg-accent" /><div class="h-1.5 flex-[3] rounded-[3px] bg-line-track" /></div>
                        <span class="muted text-[13px]">{{ trans('state.closes_in', { time: '21 soat' }) }}</span>
                        <template #actions><Button variant="secondary">{{ trans('state.edit_request') }}</Button></template>
                    </EmptyState>
                </Card>
                <div class="flex flex-col gap-5">
                    <ErrorState :title="trans('state.payment_failed')" :text="trans('state.payment_failed_text')" :code="trans('state.error_code', { code: 'P-51', time: '13-dek, 14:22' })">
                        <template #actions><Button block icon="retry">{{ trans('action.retry') }}</Button></template>
                    </ErrorState>
                    <ErrorState tone="warning" :title="trans('state.offline_title')" :text="trans('state.offline_text')" />
                    <Card class="p-4"><Skeleton shape="order" /></Card>
                </div>
            </div>
        </section>

        <section class="flex flex-col gap-6">
            <h2 class="sec">10 · {{ trans('ui.navigation') }}</h2>
            <div class="flex flex-wrap items-start gap-6">
                <SellerSidebar :seller="{ name: 'Akmal Mebel', plan: 'pro', verified: true, telegram: true }" :counts="{ requests: 18, orders: 7, messages: 3 }" />
                <AdminSidebar :user="{ name: 'Dilnoza Mirzayeva', initials: 'DM', role: trans('role.moderator') }" :counts="{ verification: 12, disputes: 4 }" />
                <div class="flex items-center gap-3"><Avatar initials="AM" /><Avatar initials="SW" color="#3D5A4F" /><Avatar initials="NR" round light :size="40" /></div>
            </div>
        </section>
    </div>
    <BottomNav
        :label="trans('nav.main')"
        :items="[
            { href: '/', label: trans('nav.home'), icon: 'home' },
            { href: '/ui', label: trans('nav.orders'), icon: 'box' },
            { href: '/chat', label: trans('nav.chat'), icon: 'chat' },
            { href: '/profil', label: trans('nav.profile'), icon: 'user' },
        ]"
    />
</template>
