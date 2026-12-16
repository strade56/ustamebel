<script setup lang="ts">
// shortcut: 2-bosqichda faqat kutish holati; takliflar ro‘yxati va solishtirish 4-bosqichda (Takliflar-mobil/desktop).
import { Head, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import { moneyRange, type Locale } from '@/lib/format';

const props = defineProps<{
    request: { number: string; type: string; district: string; low: number | null; high: number | null; closesAt: string; offersCount: number; matched: number };
}>();
const locale = computed(() => usePage().props.locale as Locale);

// "Yopilishiga 23 soat 40 daqiqa qoldi" — har daqiqada yangilanadi
const now = ref(Date.now());
const tick = setInterval(() => (now.value = Date.now()), 60_000);
onBeforeUnmount(() => clearInterval(tick));
const left = computed(() => {
    const min = Math.max(0, Math.floor((Date.parse(props.request.closesAt) - now.value) / 60_000));
    return trans('time.hours_minutes', { h: String(Math.floor(min / 60)), m: String(min % 60) });
});
</script>

<template>
    <Head :title="trans('offers.title')" />
    <AppHeader class="hidden lg:block" />
    <div class="mx-auto flex min-h-dvh max-w-[560px] flex-col lg:min-h-0 lg:pt-6">
        <PageBar :title="request.offersCount ? trans('offers.title_n', { n: String(request.offersCount) }) : trans('offers.title')" :subtitle="trans('offers.subtitle', { number: request.number, type: request.type })" back="/" />
        <div class="flex flex-1 flex-col gap-3 px-4 pt-2 pb-8">
            <div class="flex items-center gap-2.5 rounded-btn bg-accent-50 px-3.5 py-3 text-accent">
                <Icon name="shield" />
                <p class="text-[13px] leading-[1.4] text-accent-ink">{{ trans('offers.escrow_note') }}</p>
            </div>
            <div class="card flex flex-1 flex-col">
                <EmptyState :title="trans('state.empty_offers_title')" :text="trans('state.empty_offers_text', { n: String(request.matched) })">
                    <span class="bdg bg-sand-200 text-walnut">{{ trans('state.closes_in', { time: left }) }}</span>
                    <p v-if="request.low && request.high" class="muted text-[13px]">
                        {{ request.district }} · {{ moneyRange(request.low, request.high, locale) }}
                    </p>
                </EmptyState>
            </div>
        </div>
    </div>
</template>
