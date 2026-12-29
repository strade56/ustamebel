<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref } from 'vue';
import SellerLayout from '@/components/SellerLayout.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Chip from '@/components/ui/Chip.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import Skeleton from '@/components/ui/Skeleton.vue';
import { decimal, group, km, millions, money, moneyRange, type Locale, parseSom } from '@/lib/format';
import { leftText, minutesLeft } from '@/lib/countdown';
import { ask } from '@/lib/confirm';
import { useSlow } from '@/lib/slow';

export interface FeedItem {
    id: number;
    number: string;
    title: string;
    spec: string;
    place: string;
    distanceKm: number | null;
    low: number | null;
    high: number | null;
    closesAt: string;
    offersCount: number;
    open: boolean;
    leadPrice: number;
    myOffer: number | null;
    myOfferId: number | null;
    invited: boolean;
}
type Option = { id: number; name: string };
type Filters = { districts: number[]; types: number[]; budget: string; sort: string };

const props = defineProps<{
    items: FeedItem[];
    total: number;
    filters: Filters;
    districts: Option[];
    types: Option[];
    stats: { today: number; avgOffers: number };
    balance: number;
}>();

const locale = computed(() => usePage().props.locale as Locale);
const BUDGETS = ['all', 'lt7', '7-12', '12-18', 'gt18'];
const SORTS = ['new', 'deadline', 'budget'];

// Qolgan vaqt har daqiqada yangilanadi
const now = ref(Date.now());
const tick = setInterval(() => (now.value = Date.now()), 60_000);
onBeforeUnmount(() => clearInterval(tick));

const editing = ref<number | null>(null);
const newPrice = ref('');
const startEdit = (i: FeedItem) => {
    editing.value = i.id;
    newPrice.value = String((i.myOffer ?? 0) / 100);
};
const savePrice = (i: FeedItem) =>
    router.put(`/usta/takliflar/${i.myOfferId}`, { price: parseSom(newPrice.value) }, { preserveScroll: true, onSuccess: () => (editing.value = null) });

const withdraw = async (i: FeedItem) => (await ask(trans('feed.withdraw_confirm'))) && router.delete(`/usta/takliflar/${i.myOfferId}`, { preserveScroll: true });

const showAllDistricts = ref(false);
const showFilters = ref(false); // mobil
const VISIBLE = 6;
// Tanlanganlar oldinda; qolganlari "+N" ortida
const districtChips = computed(() => {
    const sorted = [...props.districts].sort((a, b) => Number(props.filters.districts.includes(b.id)) - Number(props.filters.districts.includes(a.id)));
    return showAllDistricts.value ? sorted : sorted.slice(0, VISIBLE);
});

const { slow, track } = useSlow();
function apply(patch: Partial<Filters>, count?: number) {
    const f = { ...props.filters, ...patch };
    router.get('/usta/sorovlar', { tuman: f.districts, tur: f.types, byudjet: f.budget, saralash: f.sort, soni: count }, { preserveState: true, preserveScroll: true, replace: true, ...(count ? {} : track) });
}
function toggle(key: 'districts' | 'types', id: number) {
    const cur = props.filters[key];
    if (cur.includes(id) && cur.length === 1) return; // kamida bittasi qolsin
    apply({ [key]: cur.includes(id) ? cur.filter((x) => x !== id) : [...cur, id] });
}

const place = (i: FeedItem) => (i.distanceKm === null ? i.place : `${i.place} · ${trans('feed.km', { n: km(i.distanceKm) })}`);
const left = (i: FeedItem) => minutesLeft(i.closesAt, now.value);
const urgent = (i: FeedItem) => i.open && !i.myOffer && left(i) < 60;
</script>

<template>
    <Head :title="trans('feed.title')" />
    <SellerLayout>
        <!-- Sarlavha: desktop -->
        <div class="hidden flex-wrap items-end justify-between gap-4 lg:flex">
            <div>
                <h1 class="text-[30px]">{{ trans('feed.title') }}</h1>
                <p class="muted mt-1.5 text-[15px]">{{ trans('feed.stats', { n: String(stats.today), avg: decimal(stats.avgOffers) }) }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="card flex flex-col px-4 py-2.5">
                    <span class="muted text-xs">{{ trans('feed.balance') }}</span>
                    <b class="font-display text-[17px] font-extrabold">{{ money(balance, locale) }}</b>
                </div>
                <Button variant="secondary" icon="plus" href="/usta/moliya">{{ trans('feed.topup') }}</Button>
            </div>
        </div>

        <!-- Sarlavha: mobil -->
        <div class="flex items-center justify-between px-4 pt-4 pb-2 lg:hidden">
            <div>
                <h1 class="text-xl">{{ trans('feed.title_short') }}</h1>
                <span class="muted text-[13px]">{{ trans('feed.stats_short', { n: String(stats.today), balance: money(balance, locale) }) }}</span>
            </div>
            <button type="button" class="ib" :aria-label="trans('feed.filter')" :aria-expanded="showFilters" @click="showFilters = !showFilters">
                <Icon name="filter" />
            </button>
        </div>
        <div class="flex gap-2 overflow-x-auto px-4 pt-1.5 pb-2.5 [scrollbar-width:none] lg:hidden">
            <Chip active :aria-pressed="undefined" :aria-expanded="showFilters" @click="showFilters = !showFilters">{{ trans('feed.districts_n', { n: String(filters.districts.length) }) }}</Chip>
            <Chip v-for="t in types" :key="t.id" :active="filters.types.includes(t.id)" @click="toggle('types', t.id)">{{ t.name }}</Chip>
        </div>

        <!-- Desktopda bu havola yon panelda bor -->
        <a v-if="!usePage().props.seller?.telegram" href="/usta/telegram/ulash" class="mx-4 mb-3 flex items-center gap-2.5 rounded-btn bg-accent-50 px-3.5 py-3 text-[13.5px] font-semibold text-accent-ink no-underline lg:hidden">
            <Icon name="chat" :size="18" />{{ trans('feed.telegram_hint') }}
        </a>

        <!-- Filtrlar: desktopda doim, mobilda "Filtr" bosilganda -->
        <div class="card flex-col gap-3 px-[18px] py-4 max-lg:mx-4 max-lg:mb-3" :class="showFilters ? 'flex' : 'hidden lg:flex'">
            <div class="flex flex-wrap items-center gap-2">
                <span class="lbl w-[92px]">{{ trans('feed.district') }}</span>
                <Chip v-for="d in districtChips" :key="d.id" :active="filters.districts.includes(d.id)" @click="toggle('districts', d.id)">{{ d.name }}</Chip>
                <Chip v-if="!showAllDistricts && districts.length > VISIBLE" @click="showAllDistricts = true">+{{ districts.length - VISIBLE }}</Chip>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="lbl w-[92px]">{{ trans('feed.type') }}</span>
                <Chip v-for="t in types" :key="t.id" :active="filters.types.includes(t.id)" @click="toggle('types', t.id)">{{ t.name }}</Chip>
                <div class="flex flex-wrap gap-2 max-lg:w-full lg:ml-auto">
                    <select class="inp h-11 w-auto max-lg:w-full lg:text-sm" :aria-label="trans('feed.budget_short')" :value="filters.budget" @change="apply({ budget: ($event.target as HTMLSelectElement).value })">
                        <option v-for="v in BUDGETS" :key="v" :value="v">{{ trans('feed.budget_label', { v: trans(`feed.budget.${v}`) }) }}</option>
                    </select>
                    <select class="inp h-11 w-auto max-lg:w-full lg:text-sm" :aria-label="trans('feed.sort_short')" :value="filters.sort" @change="apply({ sort: ($event.target as HTMLSelectElement).value })">
                        <option v-for="v in SORTS" :key="v" :value="v">{{ trans('feed.sort_label', { v: trans(`feed.sort.${v}`) }) }}</option>
                    </select>
                </div>
            </div>
        </div>

        <Skeleton v-if="slow" shape="offer" :count="3" class="max-lg:px-4" />
        <div v-else class="flex flex-col gap-5 max-lg:gap-3 max-lg:px-4">
            <div v-if="!items.length" class="card">
                <EmptyState :title="trans('feed.empty_title')" :text="trans('feed.empty_text')" />
            </div>

            <article
                v-for="i in items"
                :key="i.id"
                class="card flex gap-5 max-lg:flex-col max-lg:gap-2.5 max-lg:p-4 lg:flex-wrap lg:items-center lg:px-[22px] lg:py-5"
                :class="urgent(i) && 'border-2 border-danger-line'"
            >
                <!-- Holat qatori (mobil) -->
                <div class="flex justify-between gap-2 lg:hidden">
                    <Badge v-if="!i.open" kind="draft">{{ trans('feed.closed') }}</Badge>
                    <Badge v-else :kind="left(i) < 60 ? 'danger' : 'warning'"><Icon name="clock" :size="14" />{{ leftText(left(i)) }}</Badge>
                    <span class="muted text-[12.5px]">{{ trans('feed.offers_short', { n: String(i.offersCount) }) }}</span>
                </div>

                <div class="hidden size-14 flex-none items-center justify-center rounded-[14px] bg-sand-200 text-walnut lg:flex">
                    <Icon name="box" :size="26" :stroke="1.8" />
                </div>
                <div class="flex min-w-0 flex-col gap-1.5 max-lg:gap-2.5 lg:flex-[3_1_280px]">
                    <Badge v-if="i.invited" kind="info" class="self-start">{{ trans('feed.invited') }}</Badge>
                    <b class="font-display text-base font-bold lg:text-[17px]">{{ i.title }}</b>
                    <span class="muted text-[13px] leading-[1.4] lg:text-[13.5px]">{{ i.spec }}</span>
                    <span class="inline-flex items-center gap-1.5 text-[13px] lg:text-[13.5px]"><Icon name="pin" :size="15" />{{ place(i) }}</span>
                </div>

                <!-- Byudjet -->
                <div class="flex items-baseline justify-between border-t border-line-soft pt-2.5 lg:flex-[1_1_150px] lg:flex-col lg:gap-1 lg:border-0 lg:pt-0">
                    <span class="muted text-[12.5px]"><span class="lg:hidden">{{ trans('feed.budget_short') }}</span><span class="max-lg:hidden">{{ trans('feed.budget_estimate') }}</span></span>
                    <b class="font-display text-[17px] font-extrabold lg:text-lg">{{ i.low && i.high ? moneyRange(i.low, i.high, locale) : '—' }}</b>
                </div>

                <div class="hidden flex-[1_1_150px] flex-col items-start gap-1.5 lg:flex">
                    <Badge v-if="!i.open" kind="draft">{{ trans('feed.closed') }}</Badge>
                    <Badge v-else :kind="left(i) < 60 ? 'danger' : 'warning'"><Icon name="clock" :size="14" />{{ leftText(left(i)) }}</Badge>
                    <span class="muted text-[13px]">{{ trans('feed.offers_n', { n: String(i.offersCount) }) }}</span>
                </div>

                <div class="flex flex-col gap-1.5 max-lg:flex-col-reverse max-lg:gap-2.5 lg:flex-[1_1_200px]">
                    <form v-if="i.myOffer && editing === i.id" class="flex gap-1.5" @submit.prevent="savePrice(i)">
                        <input v-model="newPrice" class="inp h-11 min-w-0 flex-1" inputmode="numeric" :aria-label="trans('feed.edit_price')" />
                        <Button type="submit" class="h-11">{{ trans('action.save') }}</Button>
                    </form>
                    <template v-else-if="i.myOffer">
                        <Badge kind="success" class="h-9 justify-center">
                            <Icon name="check" :size="16" />
                            <span class="max-lg:hidden">{{ trans('feed.sent', { mln: millions(i.myOffer) }) }}</span>
                            <span class="lg:hidden">{{ trans('feed.sent_full', { sum: group(i.myOffer) }) }}</span>
                        </Badge>
                        <div v-if="i.myOfferId" class="flex flex-wrap gap-x-6 lg:justify-center">
                            <button v-if="i.open" type="button" class="min-h-11 text-[13px] font-semibold text-accent underline" @click="startEdit(i)">{{ trans('feed.edit_price') }}</button>
                            <button type="button" class="min-h-11 text-[13px] font-semibold text-accent underline" @click="withdraw(i)">{{ trans('feed.withdraw') }}</button>
                        </div>
                    </template>
                    <Button v-else-if="!i.open" variant="secondary" class="h-11 opacity-55" disabled>{{ trans('feed.full') }}</Button>
                    <Button v-else class="h-11" :href="`/usta/sorovlar/${i.id}/taklif`">{{ trans('feed.send') }}</Button>
                    <span class="muted text-[13px] lg:text-center">{{ trans('feed.lead_price') }} <b class="text-ink">{{ money(i.leadPrice, locale) }}</b></span>
                </div>
            </article>
            <div v-if="items.length < total" class="flex flex-col items-center gap-2 py-2">
                <p class="muted text-[14px]">{{ trans('feed.shown', { n: String(items.length), total: String(total) }) }}</p>
                <Button v-if="items.length < 500" variant="secondary" class="h-11" @click="apply({}, items.length + 50)">{{ trans('masters.more') }}</Button>
            </div>
        </div>
    </SellerLayout>
</template>
