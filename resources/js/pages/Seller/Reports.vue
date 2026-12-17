<script setup lang="ts">
// Hisobotlar: oxirgi 6 oy — takliflar, yutilgan buyurtmalar, aylanma, o‘rtacha baho.
import { Head, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import SellerLayout from '@/components/SellerLayout.vue';
import { money, type Locale } from '@/lib/format';

interface Row { month: string; offers: number; won: number; conversion: number | null; closed: number; turnover: number; rating: number | null; reviews: number }
const props = defineProps<{ rows: Row[] }>();
const locale = computed(() => usePage().props.locale as Locale);
const total = computed(() => ({
    offers: props.rows.reduce((a, r) => a + r.offers, 0),
    won: props.rows.reduce((a, r) => a + r.won, 0),
    closed: props.rows.reduce((a, r) => a + r.closed, 0),
    turnover: props.rows.reduce((a, r) => a + r.turnover, 0),
}));
const monthName = (m: string) => m.split('-').reverse().join('.'); // 12.2026 — brauzerda o‘zbekcha oy nomlari yo‘q
</script>

<template>
    <Head :title="trans('reports.title')" />
    <SellerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4 max-lg:px-4 max-lg:pt-4 max-lg:pb-3">
            <div>
                <h1 class="text-[30px] max-lg:text-xl">{{ trans('reports.title') }}</h1>
                <p class="muted mt-1.5 text-[15px] max-lg:text-[13px]">{{ trans('reports.sub') }}</p>
            </div>
            <a href="/usta/hisobotlar/eksport.csv" class="btn btn-s h-11 no-underline">{{ trans('reports.csv') }}</a>
        </div>
        <div class="card overflow-x-auto p-0 max-lg:mx-4">
            <table class="w-full min-w-[640px] border-collapse text-left text-[14px]">
                <thead>
                    <tr class="muted text-[12px]">
                        <th class="p-3.5" scope="col">{{ trans('reports.month') }}</th>
                        <th class="p-3.5" scope="col">{{ trans('reports.offers') }}</th>
                        <th class="p-3.5" scope="col">{{ trans('reports.won') }}</th>
                        <th class="p-3.5" scope="col">{{ trans('reports.closed') }}</th>
                        <th class="p-3.5" scope="col">{{ trans('reports.turnover') }}</th>
                        <th class="p-3.5" scope="col">{{ trans('reports.rating') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.month" class="border-t border-sand-200">
                        <th class="p-3.5 font-semibold" scope="row">{{ monthName(r.month) }}</th>
                        <td class="p-3.5">{{ r.offers }}</td>
                        <td class="p-3.5">{{ r.won }}<span v-if="r.conversion !== null" class="muted"> · {{ r.conversion }}%</span></td>
                        <td class="p-3.5">{{ r.closed }}</td>
                        <td class="p-3.5">{{ r.turnover ? money(r.turnover, locale) : '—' }}</td>
                        <td class="p-3.5">{{ r.rating !== null ? `★ ${String(r.rating).replace('.', ',')} (${r.reviews})` : '—' }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-sand-200 font-bold">
                        <th class="p-3.5" scope="row">{{ trans('reports.total') }}</th>
                        <td class="p-3.5">{{ total.offers }}</td>
                        <td class="p-3.5">{{ total.won }}</td>
                        <td class="p-3.5">{{ total.closed }}</td>
                        <td class="p-3.5">{{ total.turnover ? money(total.turnover, locale) : '—' }}</td>
                        <td />
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="muted text-[13px] max-lg:px-4">{{ trans('reports.note') }}</p>
    </SellerLayout>
</template>
