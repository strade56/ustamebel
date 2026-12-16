<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import MeasurerLayout from '@/components/measurer/MeasurerLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import type { Task } from './Tasks.vue';

defineProps<{ days: { date: string; items: Task[] }[] }>();
</script>

<template>
    <Head :title="trans('measurer.nav.schedule')" />
    <MeasurerLayout>
        <h1 class="px-4 pt-5 pb-2 text-[22px]">{{ trans('measurer.nav.schedule') }}</h1>
        <div v-if="!days.length" class="card mx-4 mt-2"><EmptyState :title="trans('measurer.schedule_empty')" :text="trans('measurer.empty_text')" /></div>
        <section v-for="d in days" :key="d.date" class="flex flex-col gap-2 px-4 pt-3">
            <h2 class="sec">{{ d.date }}</h2>
            <a v-for="t in d.items" :key="t.id" :href="`/olchovchi/buyurtma/${t.id}/dalolatnoma`" class="card flex items-center gap-3 px-3.5 py-3.5 text-ink no-underline">
                <b class="font-display text-[15px]">{{ t.slot }}</b>
                <span class="min-w-0 flex-1">
                    <b class="block text-sm">{{ t.address }}</b>
                    <span class="muted block text-[12.5px]">{{ t.buyer }} · {{ t.type }} · {{ t.seller }}</span>
                </span>
            </a>
        </section>
    </MeasurerLayout>
</template>
