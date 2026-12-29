<script setup lang="ts">
import { decimal } from '@/lib/format';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import Avatar from '@/components/ui/Avatar.vue';
import type { MasterSummary } from '@/components/ui/MasterCard.vue';

type M = MasterSummary & {
    since: number | null;
    warranty: number;
    lead: { min: number; max: number } | null;
    hours: { days: number[]; from: string; to: string } | null;
    areas: number;
    types: string[];
};
const props = defineProps<{ masters: M[] }>();

const dash = '—';
const days = (l: M['lead']) => (l ? (l.min === l.max ? trans('lead.days_one', { n: String(l.min) }) : trans('lead.days_range', { a: String(l.min), b: String(l.max) })) : dash);
// Qatorlar: [yorliq, qiymat, "eng yaxshi" ni aniqlash uchun son (ko‘pi yaxshi bo‘lsa +, kami yaxshi bo‘lsa -)]
const rows = computed(() => [
    { label: trans('compare.rating'), cells: props.masters.map((m) => (m.reviews ? `★ ${decimal(m.rating)} (${m.reviews})` : dash)), score: props.masters.map((m) => (m.reviews ? m.rating : null)) },
    { label: trans('compare.orders'), cells: props.masters.map((m) => String(m.orders)), score: props.masters.map((m) => m.orders) },
    { label: trans('compare.since'), cells: props.masters.map((m) => (m.since ? String(m.since) : dash)), score: props.masters.map((m) => (m.since ? -m.since : null)) },
    { label: trans('profile.warranty'), cells: props.masters.map((m) => (m.warranty ? trans('profile.months_n', { n: String(m.warranty) }) : dash)), score: props.masters.map((m) => m.warranty || null) },
    { label: trans('master.lead'), cells: props.masters.map((m) => days(m.lead)), score: props.masters.map((m) => (m.lead ? -m.lead.max : null)) },
    { label: trans('master.hours'), cells: props.masters.map((m) => (m.hours ? `${m.hours.days.map((d) => trans(`day.${d}`)).join(', ')} · ${m.hours.from}–${m.hours.to}` : dash)), score: null },
    { label: trans('request.district'), cells: props.masters.map((m) => m.district || dash), score: null },
    { label: trans('master.areas'), cells: props.masters.map((m) => String(m.areas)), score: null },
    { label: trans('master.types'), cells: props.masters.map((m) => m.types.join(', ') || dash), score: null },
]);
const best = (score: (number | null)[] | null, i: number) => {
    if (!score || score[i] === null) return false;
    const vals = score.filter((v): v is number => v !== null);
    return vals.length > 1 && score[i] === Math.max(...vals) && new Set(vals).size > 1;
};
</script>

<template>
    <Head :title="trans('compare.title')" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[1200px] flex-col gap-5 px-4 py-6 lg:gap-8 lg:px-10 lg:py-12">
        <div class="flex flex-col gap-1.5">
            <h1 class="text-[26px] lg:text-[40px]">{{ trans('compare.title') }}</h1>
            <Link href="/ustalar" class="self-start text-[14px] font-semibold underline">{{ trans('compare.back') }}</Link>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[560px] border-collapse text-left text-[15px]">
                <thead>
                    <tr>
                        <th class="w-40 p-3" scope="col"><span class="sr-only">{{ trans('compare.title') }}</span></th>
                        <th v-for="m in masters" :key="m.id" class="p-3 align-top" scope="col">
                            <Link :href="`/ustalar/${m.id}`" class="flex items-center gap-2.5 no-underline">
                                <Avatar :initials="m.initials" :color="m.color" :size="44" />
                                <b class="text-[16px]">{{ m.name }}</b>
                            </Link>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.label" class="border-t border-sand-200">
                        <th class="muted p-3 text-[13px] font-semibold" scope="row">{{ r.label }}</th>
                        <td v-for="(c, i) in r.cells" :key="i" class="p-3" :class="best(r.score, i) && 'font-bold text-success'">{{ c }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="muted text-[13px]">{{ trans('compare.note') }}</p>
    </main>
    <AppFooter />
</template>
