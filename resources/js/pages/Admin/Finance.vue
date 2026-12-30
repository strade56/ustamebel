<script setup lang="ts">
// Admin — moliyaviy ko‘rinish: escrow balansi, daromad (komissiya + obuna + lid), tarkib, escrow taqsimoti, voronka, KPI, XLSX.
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import Chip from '@/components/ui/Chip.vue';
import { decimal, group, money, type Locale } from '@/lib/format';

type Source = 'commission' | 'subscriptions' | 'leads';
type Fee = { count: number; amount: number };
type Kpi = { closed: number; turnover: number; avgOrder: number | null; firstOfferHours: number | null; cancelledPct: number | null; disputedPct: number | null };
const props = defineProps<{
    period: string;
    asOf: string;
    escrow: { balance: number; active: number; buckets: Record<string, { amount: number; orders: number }> };
    revenue: Record<Source, number>;
    total: number;
    avgCommissionBps: number;
    leadsSold: number;
    plans: { pro: number; standard: number };
    rows: { key: Source; amount: number; share: number; change: number | null }[];
    totalChange: number | null;
    months: { label: string; amount: number }[];
    funnel: Record<'requests' | 'offered' | 'selected' | 'paid' | 'closed', number>;
    kpi: { now: Kpi; prev: Kpi };
    measurers: { name: string; now: Fee; prev: Fee }[];
}>();
const locale = computed(() => usePage().props.locale as Locale);
const isAdmin = computed(() => usePage().props.auth.user?.roles.includes('admin'));
const day = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const now = new Date();
const from = ref(day(new Date(now.getFullYear(), now.getMonth(), 1)));
const to = ref(day(now));
const PERIODS = ['week', 'month', 'quarter', 'year'] as const;
const max = computed(() => Math.max(1, ...props.months.map((m) => m.amount)));
const pct = (n: number | null) => (n === null ? '—' : `${n > 0 ? '+' : ''}${n}%`);
const steps = computed(() =>
    Object.entries(props.funnel).map(([key, n], i, all) => ({ key, n, all: share(n, props.funnel.requests), prev: i ? share(n, all[i - 1][1]) : '—' })),
);
const share = (n: number, of: number) => (of > 0 ? `${Math.round((n * 100) / of)}%` : '—');
const KPIS = ['closed', 'turnover', 'avgOrder', 'firstOfferHours', 'cancelledPct', 'disputedPct'] as const;
const kpiText = (key: keyof Kpi, v: number | null) => (v === null ? '—' : key === 'turnover' || key === 'avgOrder' ? group(v) : decimal(v));
</script>

<template>
    <Head :title="trans('admin.fin.title')" />
    <AdminLayout>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="flex flex-col gap-1">
                <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.fin.title') }}</h1>
                <p class="muted text-[15px]">{{ trans('admin.fin.as_of', { date: asOf }) }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Chip v-for="p in PERIODS" :key="p" :active="period === p" @click="router.get('/admin/moliya', { davr: p }, { preserveScroll: true })">{{ trans(`admin.fin.period.${p}`) }}</Chip>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card flex flex-col gap-1 p-[18px]">
                <span class="muted text-[13px]">{{ trans('admin.fin.escrow_balance') }}</span>
                <b class="font-display text-2xl">{{ money(escrow.balance, locale) }}</b>
                <span class="muted text-[13px]">{{ trans('admin.fin.active_orders', { n: String(escrow.active) }) }}</span>
            </div>
            <div class="card flex flex-col gap-1 p-[18px]">
                <span class="muted text-[13px]">{{ trans('admin.fin.src.commission') }}</span>
                <b class="font-display text-2xl">{{ money(revenue.commission, locale) }}</b>
                <span class="muted text-[13px]">{{ trans('admin.fin.avg_commission', { n: decimal(avgCommissionBps / 100) }) }}</span>
            </div>
            <div class="card flex flex-col gap-1 p-[18px]">
                <span class="muted text-[13px]">{{ trans('admin.fin.src.leads') }}</span>
                <b class="font-display text-2xl">{{ money(revenue.leads, locale) }}</b>
                <span class="muted text-[13px]">{{ trans('admin.fin.leads_sold', { n: String(leadsSold) }) }}</span>
            </div>
            <div class="card flex flex-col gap-1 p-[18px]">
                <span class="muted text-[13px]">{{ trans('admin.fin.src.subscriptions') }}</span>
                <b class="font-display text-2xl">{{ money(revenue.subscriptions, locale) }}</b>
                <span class="muted text-[13px]">{{ trans('admin.fin.plans', { pro: String(plans.pro), std: String(plans.standard) }) }}</span>
            </div>
        </div>

        <section class="card flex flex-col gap-4 p-[22px]">
            <div>
                <h2 class="text-lg">{{ trans('admin.fin.chart_title') }}</h2>
                <p class="muted text-[13px]">{{ trans('admin.fin.chart_sub') }}</p>
            </div>
            <div class="flex h-48 items-end gap-3" role="img" :aria-label="trans('admin.fin.chart_title')">
                <div v-for="m in months" :key="m.label" class="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1.5">
                    <span class="muted text-xs">{{ group(m.amount) }}</span>
                    <div class="w-full max-w-14 rounded-t-[6px] bg-accent" :style="{ height: `${Math.max(2, (m.amount / max) * 80)}%` }" />
                    <span class="text-[13px] font-semibold">{{ trans(`date.month_nom.${m.label}`) }}</span>
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-start gap-5">
            <section class="card min-w-0 flex-[1_1_420px] overflow-x-auto p-0">
                <h2 class="px-4 pt-4 pb-2 text-lg">{{ trans('admin.fin.composition') }}</h2>
                <table class="t min-w-[420px]">
                    <thead><tr>
                        <th scope="col">{{ trans('admin.fin.source') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.sum_som') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.share') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.change') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.key">
                            <td>{{ trans(`admin.fin.src.${r.key}`) }}</td>
                            <td class="text-right">{{ group(r.amount) }}</td>
                            <td class="text-right">{{ decimal(r.share) }}%</td>
                            <td class="text-right" :class="(r.change ?? 0) > 0 && 'text-success'">{{ pct(r.change) }}</td>
                        </tr>
                        <tr>
                            <td><b>{{ trans('admin.fin.total') }}</b></td>
                            <td class="text-right"><b>{{ group(total) }}</b></td>
                            <td class="text-right">{{ total > 0 ? '100%' : '—' }}</td>
                            <td class="text-right">{{ pct(totalChange) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="card min-w-0 flex-[1_1_420px] overflow-x-auto p-0">
                <div class="flex items-center justify-between gap-3 px-4 pt-4 pb-2">
                    <h2 class="text-lg">{{ trans('admin.fin.distribution') }}</h2>
                    <a :href="`/admin/moliya/eksport.xlsx?davr=${period}`" class="btn btn-s btn-sm no-underline">{{ trans('admin.fin.export') }}</a>
                </div>
                <table class="t min-w-[420px]">
                    <thead><tr>
                        <th scope="col">{{ trans('admin.fin.status') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.sum_som') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.orders') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="(b, key) in escrow.buckets" :key="key">
                            <td>{{ trans(`admin.fin.bucket.${key}`) }}</td>
                            <td class="text-right">{{ group(b.amount) }}</td>
                            <td class="text-right">{{ b.orders }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>

        <div class="flex flex-wrap items-start gap-5">
            <section class="card min-w-0 flex-[1_1_420px] overflow-x-auto p-0">
                <div class="px-4 pt-4 pb-2">
                    <h2 class="text-lg">{{ trans('admin.fin.funnel.title') }}</h2>
                    <p class="muted text-[13px]">{{ trans('admin.fin.funnel.sub') }}</p>
                </div>
                <table class="t min-w-[420px]">
                    <thead><tr>
                        <th scope="col">{{ trans('admin.fin.funnel.step') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.funnel.count') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.funnel.of_all') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.funnel.of_prev') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="s in steps" :key="s.key">
                            <td>{{ trans(`admin.fin.funnel.${s.key}`) }}</td>
                            <td class="text-right">{{ s.n }}</td>
                            <td class="text-right">{{ s.all }}</td>
                            <td class="text-right">{{ s.prev }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="card min-w-0 flex-[1_1_420px] overflow-x-auto p-0">
                <div class="px-4 pt-4 pb-2">
                    <h2 class="text-lg">{{ trans('admin.fin.kpi.title') }}</h2>
                    <p class="muted text-[13px]">{{ trans('admin.fin.kpi.sub') }}</p>
                </div>
                <table class="t min-w-[420px]">
                    <thead><tr>
                        <th scope="col">{{ trans('admin.fin.kpi.name') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.kpi.now') }}</th>
                        <th scope="col" class="text-right">{{ trans('admin.fin.kpi.prev') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="k in KPIS" :key="k">
                            <td>{{ trans(`admin.fin.kpi.${k}`) }}</td>
                            <td class="text-right">{{ kpiText(k, kpi.now[k]) }}</td>
                            <td class="text-right">{{ kpiText(k, kpi.prev[k]) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>

        <section v-if="measurers.length" class="card overflow-x-auto p-0">
            <div class="px-4 pt-4 pb-2">
                <h2 class="text-lg">{{ trans('admin.fin.measurers.title') }}</h2>
                <p class="muted text-[13px]">{{ trans('admin.fin.measurers.sub') }}</p>
            </div>
            <table class="t min-w-[560px]">
                <thead><tr>
                    <th scope="col">{{ trans('admin.fin.measurers.name') }}</th>
                    <th scope="col" class="text-right">{{ trans('admin.fin.measurers.prev_count') }}</th>
                    <th scope="col" class="text-right">{{ trans('admin.fin.measurers.prev') }}</th>
                    <th scope="col" class="text-right">{{ trans('admin.fin.measurers.now_count') }}</th>
                    <th scope="col" class="text-right">{{ trans('admin.fin.measurers.now') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="(m, i) in measurers" :key="i">
                        <td>{{ m.name }}</td>
                        <td class="text-right">{{ m.prev.count }}</td>
                        <td class="text-right"><b>{{ group(m.prev.amount) }}</b></td>
                        <td class="text-right">{{ m.now.count }}</td>
                        <td class="text-right">{{ group(m.now.amount) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section v-if="isAdmin" class="card flex flex-col gap-4 p-[22px]">
            <div>
                <h2 class="text-lg">{{ trans('admin.fin.journal.title') }}</h2>
                <p class="muted text-[13px]">{{ trans('admin.fin.journal.sub') }}</p>
            </div>
            <form action="/admin/moliya/jurnal.xlsx" method="get" class="flex flex-wrap items-end gap-3">
                <label class="flex flex-col gap-2"><span class="lbl">{{ trans('admin.fin.journal.from') }}</span><input v-model="from" type="date" name="dan" required :max="to" class="inp" /></label>
                <label class="flex flex-col gap-2"><span class="lbl">{{ trans('admin.fin.journal.to') }}</span><input v-model="to" type="date" name="gacha" required :min="from" class="inp" /></label>
                <button type="submit" class="btn btn-s">{{ trans('admin.fin.journal.download') }}</button>
            </form>
        </section>
    </AdminLayout>
</template>
