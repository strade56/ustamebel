<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import MeasurerLayout from '@/components/measurer/MeasurerLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import Pager from '@/components/ui/Pager.vue';

defineProps<{ reports: { id: number; number: string; title: string; signed: string; size: string; skew: boolean }[]; prev: string | null; next: string | null }>();
</script>

<template>
    <Head :title="trans('measurer.nav.reports')" />
    <MeasurerLayout>
        <h1 class="px-4 pt-5 pb-2 text-[22px]">{{ trans('measurer.nav.reports') }}</h1>
        <div v-if="!reports.length" class="card mx-4 mt-2"><EmptyState :title="trans('measurer.reports_empty')" :text="trans('measurer.empty_text')" /></div>
        <ul class="m-0 flex list-none flex-col gap-2 p-4">
            <li v-for="r in reports" :key="r.id" class="card flex items-start gap-3 px-3.5 py-3.5">
                <span class="mt-0.5 text-success"><Icon name="check" :size="20" :stroke="3" /></span>
                <span class="min-w-0 flex-1">
                    <b class="block text-sm">#{{ r.number }} · {{ r.title }}</b>
                    <span class="muted block text-[12.5px]">{{ r.signed }} · {{ trans('measurement.mm', { n: r.size }) }}</span>
                    <span v-if="r.skew" class="mt-1 inline-block text-[12.5px] font-semibold text-warning">{{ trans('measurer.skew_flag') }}</span>
                </span>
            </li>
        </ul>
        <Pager :prev="prev" :next="next" class="px-4 pb-4" />
    </MeasurerLayout>
</template>
