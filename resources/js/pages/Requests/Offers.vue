<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Chip from '@/components/ui/Chip.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import WorkPhotos from '@/components/ui/WorkPhotos.vue';
import OfferCard, { type OfferSummary } from '@/components/ui/OfferCard.vue';
import { decimal, group, money, moneyRange, type Locale } from '@/lib/format';
import { minutesLeft } from '@/lib/countdown';
import { bestId, SORTS, sortOffers, weightParams, type SortKey } from '@/lib/offers';
import { ask } from '@/lib/confirm';

interface Offer extends OfferSummary {
    material: string | null;
    hardware: string | null;
    measurementFee: number;
    expired: boolean;
    responseMinutes: number | null;
}

const closeRequest = async () => (await ask(trans('request.close_confirm'))) && router.post(`/sorov/${props.request.id}/yopish`, {}, { preserveScroll: true });
const reopenRequest = () => router.post(`/sorov/${props.request.id}/qayta-ochish`, {}, { preserveScroll: true });
const props = defineProps<{
    request: {
        id: number; number: string; type: string; dims: string | null; district: string;
        low: number | null; high: number | null; closesAt: string; open: boolean; offersCount: number; measureDate: string; matched: number; closable: boolean; reopenable: boolean;
    };
    offers: Offer[];
}>();

const page = usePage();
const locale = computed(() => page.props.locale as Locale);
const error = computed(() => ((e) => e.offer ?? e.request)(page.props.errors as Record<string, string | undefined>));

const now = ref(Date.now());
const tick = setInterval(() => (now.value = Date.now()), 60_000);
onBeforeUnmount(() => clearInterval(tick));
const left = computed(() => minutesLeft(props.request.closesAt, now.value));
const leftText = computed(() => (left.value >= 60 ? trans('offers.after_hours', { n: String(Math.round(left.value / 60)) }) : trans('offers.after_minutes', { n: String(left.value) })));
const summary = computed(() =>
    [
        props.request.low && props.request.high ? trans('offers.estimate_was', { range: moneyRange(props.request.low, props.request.high, locale.value) }) : '',
        waiting.value ? trans('offers.waiting_n', { n: String(waiting.value), time: leftText.value }) : '',
    ].filter(Boolean).join(' '),
);
const waiting = computed(() => (props.request.open ? Math.max(0, 5 - props.request.offersCount) : 0));

const sort = ref<SortKey>('recommended');
const best = computed(() => bestId(props.offers));
const sorted = computed(() =>
    sortOffers(props.offers, sort.value).map((o) => ({ ...o, highlight: o.id === best.value ? trans('offer.best_balance') : undefined })),
);
// Mobil: ikkitasi to‘liq, qolganlari ixcham qator (bosilsa ochiladi)
const expanded = ref<number[]>([]);
const full = (o: Offer, i: number) => i < 2 || expanded.value.includes(o.id);

// Solishtirish jadvalida eng yaxshi qiymat yashil
const minPrice = computed(() => Math.min(...props.offers.map((o) => o.price)));
const minDays = computed(() => Math.min(...props.offers.map((o) => o.days)));
const response = (m: number | null) => (m === null ? '—' : m < 60 ? trans('offers.response_min', { n: String(m) }) : trans('offers.response_h', { n: String(Math.round(m / 60)) }));
const measurement = (o: Offer) => `${o.measurementFee ? money(o.measurementFee, locale.value) : trans('offers.free')} · ${props.request.measureDate}`;

const selecting = ref<number | null>(null);
async function select(id: number) {
    const o = props.offers.find((x) => x.id === id);
    if (!o || !(await ask(trans('offers.confirm_select', { name: o.master.name, price: money(o.price, locale.value), date: props.request.measureDate })))) return;
    router.post(`/takliflar/${id}/tanlash`, { price: o.price }, { preserveScroll: true, onStart: () => (selecting.value = id), onFinish: () => (selecting.value = null) });
}
</script>

<template>
    <Head :title="trans('offers.title')" />
    <AppHeader class="hidden lg:block" />

    <!-- Mobil sarlavha -->
    <div class="lg:hidden">
        <PageBar
            :title="offers.length ? trans('offers.title_n', { n: String(offers.length) }) : trans('offers.title')"
            :subtitle="trans('offers.subtitle', { number: request.number, type: request.type })"
            back="/"
        />
    </div>

    <main class="mx-auto box-border flex max-w-[1280px] flex-col gap-3 px-4 pt-2 pb-8 lg:gap-6 lg:px-8 lg:pt-7 lg:pb-16">
        <!-- Desktop sarlavha -->
        <div class="hidden flex-wrap items-end justify-between gap-4 lg:flex">
            <div class="flex flex-col gap-2">
                <span class="sec">{{ [trans('offers.subtitle', { number: request.number, type: request.type }), request.dims].filter(Boolean).join(' ') }}</span>
                <h1 class="text-[34px]">{{ offers.length ? trans('offers.heading_n', { n: String(offers.length) }) : trans('offers.title') }}</h1>
                <p class="muted text-[15px]">{{ summary }}</p>
            </div>
            <div v-if="offers.length > 1" class="flex flex-wrap gap-2">
                <Chip v-for="s in SORTS" :key="s" :active="sort === s" @click="sort = s">{{ trans(`offers.sort.${s}`) }}</Chip>
            </div>
        </div>

        <p v-if="offers.length > 1 && sort === 'recommended'" class="muted text-[13px] leading-normal">{{ trans('offers.recommended_how', weightParams) }}</p>

        <div class="flex items-center gap-2.5 rounded-btn bg-accent-50 px-3.5 py-3 text-accent lg:gap-3 lg:rounded-[14px] lg:px-[18px] lg:py-3.5">
            <Icon name="shield" />
            <p class="flex-1 text-[13px] leading-[1.4] text-accent-ink lg:text-[14.5px]">
                <span class="lg:hidden">{{ trans('offers.escrow_note') }}</span><span class="max-lg:hidden">{{ trans('offers.escrow_note_long') }}</span>
            </p>
        </div>

        <button v-if="request.reopenable" type="button" class="btn btn-s h-11 self-start" @click="reopenRequest">{{ trans('request.reopen') }}</button>
        <button v-if="request.closable" type="button" class="muted min-h-11 self-start text-[13px] underline" @click="closeRequest">{{ trans('request.close') }}</button>

        <p v-if="error" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ error }}</p>

        <!-- Hali taklif yo‘q -->
        <div v-if="!offers.length" class="card mx-auto flex w-full max-w-[560px] flex-col">
            <EmptyState :title="trans('state.empty_offers_title')" :text="trans('state.empty_offers_text', { n: String(request.matched) })">
                <span v-if="request.open" class="bdg bg-sand-200 text-walnut">{{ trans('offers.closes_after', { time: leftText }) }}</span>
                <p v-if="request.low && request.high" class="muted text-[13px]">{{ request.district }} · {{ moneyRange(request.low, request.high, locale) }}</p>
            </EmptyState>
        </div>

        <template v-else>
            <!-- Mobil ro‘yxat -->
            <div class="flex flex-col gap-3 lg:hidden">
                <div v-if="offers.length > 1" class="flex gap-2 overflow-x-auto [scrollbar-width:none]">
                    <Chip v-for="s in SORTS" :key="s" :active="sort === s" @click="sort = s">{{ trans(`offers.sort.${s}`) }}</Chip>
                </div>
                <template v-for="(o, i) in sorted" :key="o.id">
                    <OfferCard v-if="full(o, i)" :offer="o" :selecting="selecting === o.id" @select="select" />
                    <button v-else type="button" class="card flex cursor-pointer items-center gap-3 p-4 text-left" :aria-label="trans('offers.expand', { name: o.master.name })" @click="expanded.push(o.id)">
                        <Avatar :initials="o.master.initials" :color="o.master.color" :size="44" />
                        <span class="flex flex-1 flex-col gap-[3px]">
                            <b class="text-[15px]">{{ o.master.name }}</b>
                            <span class="muted inline-flex items-center gap-1 text-[12.5px]">
                                <svg width="13" height="13" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z" class="fill-star" /></svg>
                                {{ decimal(o.master.rating, 1) }} · {{ trans('offer.days_n', { n: String(o.days) }) }}
                            </span>
                        </span>
                        <b class="font-display text-[17px] font-extrabold">{{ group(o.price) }}</b>
                    </button>
                </template>
            </div>

            <!-- Desktop kartalar -->
            <div class="hidden grid-cols-[repeat(auto-fit,minmax(260px,1fr))] gap-5 lg:grid">
                <article v-for="o in sorted" :key="o.id" class="card flex flex-col gap-3.5 p-5" :class="o.highlight && 'border-2 border-accent'">
                    <Badge v-if="o.highlight" kind="escrow" class="self-start">{{ o.highlight }}</Badge>
                    <span v-else class="h-[26px]" />
                    <div class="relative flex items-center gap-3">
                        <Avatar :initials="o.master.initials" :color="o.master.color" />
                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <component :is="o.master.verified ? Link : 'b'" :href="o.master.verified ? `/ustalar/${o.master.id}` : undefined" class="font-display text-base font-bold text-ink" :class="o.master.verified && 'after:absolute after:inset-0'">{{ o.master.name }}</component>
                            <span class="muted text-[12.5px]">{{ o.master.district }} · {{ trans('trust.orders_n', { n: String(o.master.orders) }) }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <Badge v-if="o.master.verified" kind="verified">{{ trans('trust.verified_short') }}</Badge>
                        <Badge kind="rating" :rating="o.master.rating" :count="o.master.reviews" />
                    </div>
                    <div class="border-t border-line-soft pt-3.5">
                        <span class="muted text-[12.5px]">{{ trans('offer.price') }}</span>
                        <p class="font-display text-[26px] leading-[1.15] font-extrabold">{{ money(o.price, locale) }}</p>
                        <p class="muted mt-1 text-[13px]">{{ trans('offer.days_n', { n: String(o.days) }) }} · {{ trans('offers.warranty_n', { n: String(o.warrantyMonths) }) }}</p>
                    </div>
                    <WorkPhotos :photos="o.master.photos" ratio="aspect-square" />
                    <p v-if="o.material || o.hardware" class="text-[13.5px] font-semibold">{{ [o.material, o.hardware].filter(Boolean).join(' · ') }}</p>
                    <p class="flex-1 text-[13.5px] leading-normal text-ink-2"><template v-if="o.comment">“{{ o.comment }}”</template></p>
                    <div class="flex gap-2">
                        <Button class="h-11 flex-1" :loading="selecting === o.id" :disabled="o.expired" @click="select(o.id)">{{ trans(o.expired ? 'offers.expired' : 'offer.select') }}</Button>
                    </div>
                </article>
            </div>

            <!-- Mobil: yana kutilmoqda -->
            <div v-if="waiting" class="flex items-center gap-3 rounded-card border-[1.5px] border-dashed border-line-strong p-4 lg:hidden">
                <span class="text-oak"><Icon name="clock" /></span>
                <p class="muted text-[13.5px] leading-[1.4]">{{ trans('offers.waiting_n', { n: String(waiting), time: leftText }) }}</p>
            </div>

            <!-- Batafsil solishtirish (tor ekranda yonga suriladi, mezon ustuni joyida qoladi) -->
            <section v-if="offers.length > 1" class="card px-4 py-5 lg:px-7 lg:py-6">
                <h2 class="mb-4 text-xl">{{ trans('offers.compare') }}</h2>
                <div class="overflow-x-auto" tabindex="0" role="region" :aria-label="trans('offers.compare')">
                    <table class="t min-w-[560px] lg:min-w-[760px]">
                        <thead>
                            <tr>
                                <th scope="col" class="sticky left-0 w-1/5">{{ trans('offers.criterion') }}</th>
                                <th v-for="o in sorted" :key="o.id" scope="col" class="w-1/5">{{ o.master.name }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <th scope="row" class="sticky left-0 font-semibold text-ink-label">{{ trans('offer.price') }}</th>
                                <td v-for="o in sorted" :key="o.id" class="font-bold" :class="o.price === minPrice && 'text-success'">{{ group(o.price) }}<span v-if="o.price === minPrice" class="block text-xs">{{ trans('offers.lowest') }}</span></td>
                            </tr>
                            <tr>
                                <th scope="row" class="sticky left-0 font-semibold text-ink-label">{{ trans('offer.duration') }}</th>
                                <td v-for="o in sorted" :key="o.id" :class="o.days === minDays && 'font-bold text-success'">{{ trans('offer.days_n', { n: String(o.days) }) }}<span v-if="o.days === minDays" class="block text-xs">{{ trans('offers.fastest') }}</span></td>
                            </tr>
                            <tr>
                                <th scope="row" class="sticky left-0 font-semibold text-ink-label">{{ trans('offers.material') }}</th>
                                <td v-for="o in sorted" :key="o.id">{{ o.material ?? '—' }}</td>
                            </tr>
                            <tr>
                                <th scope="row" class="sticky left-0 font-semibold text-ink-label">{{ trans('offers.hardware') }}</th>
                                <td v-for="o in sorted" :key="o.id">{{ o.hardware ?? '—' }}</td>
                            </tr>
                            <tr>
                                <th scope="row" class="sticky left-0 font-semibold text-ink-label">{{ trans('offers.warranty') }}</th>
                                <td v-for="o in sorted" :key="o.id">{{ trans('profile.months_n', { n: String(o.warrantyMonths) }) }}</td>
                            </tr>
                            <tr>
                                <th scope="row" class="sticky left-0 font-semibold text-ink-label">{{ trans('offers.measurement') }}</th>
                                <td v-for="o in sorted" :key="o.id">{{ measurement(o) }}</td>
                            </tr>
                            <tr>
                                <th scope="row" class="sticky left-0 font-semibold text-ink-label">{{ trans('offers.response') }}</th>
                                <td v-for="o in sorted" :key="o.id">{{ response(o.responseMinutes) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>
    </main>
</template>
