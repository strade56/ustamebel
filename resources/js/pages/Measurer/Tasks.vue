<script setup lang="ts">
// Olchovchi-vazifalar: bugungi vazifalar, yo‘l va daromad, joriy vazifa (Yo‘l / Qo‘ng‘iroq / Boshlash).
import { Head, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import MeasurerLayout from '@/components/measurer/MeasurerLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import { group } from '@/lib/format';

export interface Task {
    id: number;
    number: string;
    state: 'done' | 'current' | 'next';
    slot: string;
    late: boolean;
    address: string;
    buyer: string;
    phone: string;
    phoneText: string;
    type: string;
    seller: string;
    floor: string | null;
    route: string;
    at?: string;
}

defineProps<{ date: string; tasks: Task[]; done: number; total: number; km: number | null; earned: number }>();
const name = computed(() => usePage().props.auth.user?.name ?? '');
</script>

<template>
    <Head :title="trans('measurer.today')" />
    <MeasurerLayout>
        <div class="flex items-start justify-between gap-3 px-4 pt-5 pb-3">
            <div>
                <h1 class="text-[22px]">{{ trans('measurer.today') }}</h1>
                <span class="muted text-[13px]">{{ date }} · {{ name }}</span>
            </div>
        </div>

        <div class="grid gap-2 px-4" :class="earned ? 'grid-cols-3' : 'grid-cols-2'">
            <div class="card flex flex-col gap-0.5 px-3.5 py-3">
                <span class="muted text-xs">{{ trans('measurer.stat_tasks') }}</span>
                <b class="font-display text-lg font-extrabold">{{ done }} / {{ total }}</b>
            </div>
            <div class="card flex flex-col gap-0.5 px-3.5 py-3">
                <span class="muted text-xs">{{ trans('measurer.stat_road') }}</span>
                <b class="font-display text-lg font-extrabold">{{ km === null ? '—' : trans('feed.km', { n: String(km) }) }}</b>
            </div>
            <!-- O‘lchash haqini kim to‘lashi hal bo‘lmagan (ochiq savol 12): summa yo‘q paytda «0» chalg‘itadi -->
            <div v-if="earned" class="card flex flex-col gap-0.5 px-3.5 py-3">
                <span class="muted text-xs">{{ trans('measurer.stat_earned') }}</span>
                <b class="font-display text-lg font-extrabold">{{ group(earned) }}</b>
            </div>
        </div>

        <div v-if="!tasks.length" class="card mx-4 mt-3"><EmptyState :title="trans('measurer.empty_title')" :text="trans('measurer.empty_text')" /></div>

        <ul v-else class="m-0 flex list-none flex-col gap-2.5 p-4">
            <li v-for="t in tasks" :key="t.id">
                <!-- Bajarilgan -->
                <div v-if="t.state === 'done'" class="card flex items-center gap-3 bg-white/70 px-3.5 py-3">
                    <span class="flex size-9 flex-none items-center justify-center rounded-full bg-success text-white"><Icon name="check" :size="18" :stroke="3" /></span>
                    <span class="min-w-0">
                        <b class="block text-sm">{{ t.at }} · {{ t.buyer }}</b>
                        <span class="muted block text-[12.5px]">{{ t.address }} · {{ trans('measurer.sent') }}</span>
                    </span>
                </div>

                <!-- Joriy -->
                <div v-else-if="t.state === 'current'" class="card flex flex-col gap-2.5 border-2 border-accent p-4">
                    <div class="flex items-center justify-between gap-2">
                        <span class="bdg bg-accent text-white">{{ trans('measurer.now', { slot: t.slot }) }}</span>
                        <span v-if="t.late" class="text-[13px] font-semibold text-danger">{{ trans('measurer.late') }}</span>
                    </div>
                    <b class="font-display text-[17px] leading-tight">{{ t.address }}</b>
                    <span class="muted text-[13.5px] leading-[1.45]">
                        {{ t.buyer }} · {{ t.phoneText }}<br />{{ t.type }} · {{ t.seller }}<template v-if="t.floor"> · {{ t.floor }}</template>
                    </span>
                    <div class="grid grid-cols-[1fr_1fr_1.1fr] gap-2">
                        <a :href="t.route" target="_blank" rel="noopener" class="btn btn-s h-11 min-w-0 px-1.5 text-[13px]"><Icon name="locate" :size="18" />{{ trans('measurer.route') }}</a>
                        <a :href="`tel:+${t.phone}`" class="btn btn-s h-11 min-w-0 px-1.5 text-[13px]"><Icon name="phone" :size="18" />{{ trans('measurer.call') }}</a>
                        <a :href="`/olchovchi/buyurtma/${t.id}/dalolatnoma`" class="btn btn-p h-11 min-w-0 px-1.5 text-[13px]">{{ trans('measurer.start') }}</a>
                    </div>
                </div>

                <!-- Keyingi -->
                <a v-else :href="`/olchovchi/buyurtma/${t.id}/dalolatnoma`" class="card flex items-center gap-3 px-3.5 py-3.5 text-ink no-underline">
                    <b class="font-display text-[15px]">{{ t.slot }}</b>
                    <span class="min-w-0 flex-1">
                        <b class="block text-sm">{{ t.address }}</b>
                        <span class="muted block text-[12.5px]">{{ t.buyer }} · {{ t.type }} · {{ t.seller }}</span>
                    </span>
                    <span class="rotate-180 text-ink-muted"><Icon name="back" :size="18" /></span>
                </a>
            </li>
        </ul>
    </MeasurerLayout>
</template>
