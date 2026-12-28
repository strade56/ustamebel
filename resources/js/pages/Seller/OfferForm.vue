<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref } from 'vue';
import SellerLayout from '@/components/SellerLayout.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Icon from '@/components/ui/Icon.vue';
import { group, km, money, moneyRange, type Locale, parseSom } from '@/lib/format';
import { leftText, minutesLeft } from '@/lib/countdown';
import { useDraft } from '@/lib/draft';
import type { FeedItem } from './Feed.vue';

const props = defineProps<{
    request: FeedItem;
    preferredDate: string;
    others: { min: number; max: number } | null;
    portfolio: { id: number; caption: string; url: string | null }[];
    quote: { price: number; base: number; discount_bps: number; plan: 'free' | 'standard' | 'pro' };
    balance: number;
    quotaLeft: number | null;
    warranty: number;
}>();

const locale = computed(() => usePage().props.locale as Locale);
const MAX_PHOTOS = 6;

// Boshlang‘ich narx — xaridor taxminining o‘rtasi (100 000 so‘mgacha yaxlitlangan)
const mid = props.request.low && props.request.high ? Math.round((props.request.low + props.request.high) / 2 / 10_000_000) * 100_000 : null;
const form = useForm({
    price: mid as number | null,
    duration_days: 14,
    material: '',
    hardware: '',
    comment: '',
    portfolio_item_ids: props.portfolio.slice(0, 3).map((p) => p.id),
});

const clearDraft = useDraft(`offer:${usePage().props.auth.user?.id}:${props.request.id}`, form, ['price', 'duration_days', 'material', 'hardware', 'comment']);

const priceText = computed({
    get: () => (form.price ? group(form.price * 100) : ''),
    set: (v: string) => (form.price = parseSom(v)),
});
// "siz o‘rtadasiz" / arzonroq / qimmatroq
const position = computed(() => {
    if (!props.others || !form.price) return null;
    const t = form.price * 100;
    return t < props.others.min ? 'below' : t > props.others.max ? 'above' : 'middle';
});

const setDays = (n: number) => (form.duration_days = Math.min(120, Math.max(1, Math.round(n) || 1)));
const until = computed(() => {
    const d = new Date(`${props.preferredDate}T00:00:00`);
    d.setDate(d.getDate() + form.duration_days);
    return trans('date.day_month', { d: String(d.getDate()), m: trans(`date.month.${d.getMonth() + 1}`) });
});

function togglePhoto(id: number) {
    const ids = form.portfolio_item_ids;
    if (ids.includes(id)) form.portfolio_item_ids = ids.filter((x) => x !== id);
    else if (ids.length < MAX_PHOTOS) form.portfolio_item_ids = [...ids, id];
}

const now = ref(Date.now());
const tick = setInterval(() => (now.value = Date.now()), 60_000);
onBeforeUnmount(() => clearInterval(tick));
const left = computed(() => minutesLeft(props.request.closesAt, now.value));

const discount = computed(() => props.quote.discount_bps / 100);
const short = computed(() => props.balance < props.quote.price);
// Servis xatosi (balans, yopilgan …) maydonga emas, "offer" kalitiga keladi
const offerError = computed(() => (form.errors as Record<string, string | undefined>).offer);
const submit = () => form.post(`/usta/sorovlar/${props.request.id}/taklif`, { preserveScroll: true, onSuccess: clearDraft });
</script>

<template>
    <Head :title="trans('offer.form.title')" />
    <SellerLayout :bottom-nav="false">
        <form class="mx-auto flex w-full max-w-[560px] flex-col pb-40 lg:pb-0" novalidate @submit.prevent="submit">
            <div class="flex items-center gap-3 px-4 pt-4 pb-2 lg:px-0">
                <Link href="/usta/sorovlar" class="ib" :aria-label="trans('action.back')"><Icon name="back" /></Link>
                <div class="flex-1">
                    <h1 class="text-lg">{{ trans('offer.form.title') }}</h1>
                    <span class="muted text-[13px]">{{ trans('offer.form.request_no', { number: request.number }) }}</span>
                </div>
                <Badge v-if="!request.open" kind="draft">{{ trans('feed.closed') }}</Badge>
                <Badge v-else :kind="left < 60 ? 'danger' : 'warning'"><Icon name="clock" :size="14" />{{ leftText(left, true) }}</Badge>
            </div>

            <div class="flex flex-col gap-3.5 px-4 pt-2 lg:px-0">
                <div class="card flex flex-col gap-1.5 bg-sand-100 px-4 py-3.5">
                    <b class="font-display text-base font-bold">{{ request.title }}</b>
                    <span class="muted text-[13px]">{{ request.spec }}</span>
                    <span class="inline-flex items-center gap-1.5 text-[13px]"><Icon name="pin" :size="15" />{{ request.distanceKm === null ? request.place : `${request.place} · ${trans('feed.km', { n: km(request.distanceKm) })}` }}</span>
                    <div v-if="request.low && request.high" class="mt-1 flex justify-between text-[13px]">
                        <span class="muted">{{ trans('offer.form.buyer_estimate') }}</span>
                        <b>{{ moneyRange(request.low, request.high, locale) }}</b>
                    </div>
                </div>

                <p v-if="offerError" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ offerError }}</p>

                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('offer.form.price') }}</span>
                    <input
                        v-model="priceText"
                        class="inp h-14 border-2 border-accent font-display text-[22px] font-extrabold"
                        inputmode="numeric"
                        autocomplete="off"
                        :aria-invalid="!!form.errors.price"
                        @blur="($event.target as HTMLInputElement).value = priceText"
                    />
                    <span v-if="form.errors.price" class="text-[12.5px] text-danger">{{ form.errors.price }}</span>
                    <span v-else-if="others" class="muted text-[12.5px]">
                        {{ trans('offer.form.others', { min: group(others.min), max: group(others.max) }) }}<template v-if="position"> · {{ trans(`offer.form.position.${position}`) }}</template>
                    </span>
                    <span v-else class="muted text-[12.5px]">{{ trans('offer.form.first') }}</span>
                </label>

                <div class="flex flex-col gap-1.5">
                    <span id="days-lbl" class="lbl">{{ trans('offer.form.duration') }}</span>
                    <div class="flex items-center gap-2">
                        <button type="button" class="ib" :aria-label="trans('offer.form.less')" @click="setDays(form.duration_days - 1)"><Icon name="minus" /></button>
                        <input
                            :value="form.duration_days"
                            class="inp flex-1 text-center font-display text-lg font-bold"
                            inputmode="numeric"
                            aria-labelledby="days-lbl"
                            @change="setDays(Number(($event.target as HTMLInputElement).value))"
                        />
                        <button type="button" class="ib" :aria-label="trans('offer.form.more')" @click="setDays(form.duration_days + 1)"><Icon name="plus" /></button>
                    </div>
                    <span v-if="form.errors.duration_days" class="text-[12.5px] text-danger">{{ form.errors.duration_days }}</span>
                    <span v-else class="muted text-[12.5px]">{{ trans('offer.form.until', { date: until }) }}</span>
                </div>

                <label v-for="f in ['material', 'hardware'] as const" :key="f" class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans(`offers.${f}`) }}</span>
                    <input v-model="form[f]" class="inp" maxlength="80" :placeholder="trans(`offer.form.${f}_ph`)" :aria-invalid="!!form.errors[f] || undefined" />
                    <span v-if="form.errors[f]" class="text-[12.5px] text-danger">{{ form.errors[f] }}</span>
                </label>

                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('offer.form.comment') }}</span>
                    <textarea v-model="form.comment" class="inp h-24 resize-none p-3 text-[14.5px] leading-[1.45]" maxlength="1000" />
                    <span v-if="form.errors.comment" class="text-[12.5px] text-danger">{{ form.errors.comment }}</span>
                </label>

                <div v-if="portfolio.length" class="flex flex-col gap-2">
                    <div class="flex justify-between">
                        <span class="lbl">{{ trans('offer.form.photos', { n: String(form.portfolio_item_ids.length), max: String(MAX_PHOTOS) }) }}</span>
                        <Link href="/usta/profil" class="text-[13px] font-semibold">{{ trans('offer.form.all') }}</Link>
                    </div>
                    <div class="grid grid-cols-3 gap-1.5">
                        <button
                            v-for="p in portfolio"
                            :key="p.id"
                            type="button"
                            class="relative cursor-pointer border-0 bg-transparent p-0"
                            :aria-pressed="form.portfolio_item_ids.includes(p.id)"
                            @click="togglePhoto(p.id)"
                        >
                            <span
                                class="ph aspect-square w-full bg-cover bg-center text-left"
                                :class="form.portfolio_item_ids.includes(p.id) && 'outline-3 -outline-offset-3 outline-accent'"
                                :style="p.url ? { backgroundImage: `url(${p.url})` } : undefined"
                            >{{ p.caption }}</span>
                            <span v-if="form.portfolio_item_ids.includes(p.id)" class="absolute top-1.5 right-1.5 flex size-[22px] items-center justify-center rounded-full bg-accent text-white">
                                <Icon name="check" :size="14" :stroke="2.6" />
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="fixed inset-x-0 bottom-0 z-20 flex flex-col gap-2 border-t border-line bg-white px-4 pt-3 pb-[18px] lg:static lg:mt-5 lg:rounded-card lg:border">
                <div class="flex justify-between text-[13px]">
                    <span class="muted">{{ discount ? trans('offer.form.lead_discount', { plan: trans(`plan.${quote.plan}`), pct: String(discount) }) : trans('offer.form.lead') }}</span>
                    <b>{{ trans('offer.form.lead_from_balance', { price: money(quote.price, locale) }) }}</b>
                </div>
                <p v-if="short" class="text-[12.5px] text-danger">{{ trans('offer.form.low_balance', { balance: money(balance, locale) }) }} <Link href="/usta/moliya" class="font-semibold underline">{{ trans('feed.topup') }}</Link></p>
                <p v-else-if="quotaLeft !== null" class="muted text-[12.5px]">{{ trans('offer.form.quota', { n: String(quotaLeft) }) }}</p>
                <Button type="submit" block :loading="form.processing" :disabled="!request.open || short">{{ trans('offer.form.submit') }}</Button>
            </div>
        </form>
    </SellerLayout>
</template>
