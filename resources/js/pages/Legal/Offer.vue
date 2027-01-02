<script setup lang="ts">
// Ommaviy oferta: matn lang/*.json (offer.*) da. Yuridik ko‘rikdan o‘tkazilishi kerak (BUG-001).
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import { weightParams } from '@/lib/offers';

defineProps<{ updated: string; operator: Record<string, string> | [] }>();
</script>

<template>
    <Head :title="trans('offer.title')" />
    <AppHeader />
    <main class="mx-auto flex max-w-[760px] flex-col gap-6 px-4 py-8 lg:py-12">
        <h1 class="text-[26px] lg:text-[40px]">{{ trans('offer.title') }}</h1>
        <p class="muted text-sm">{{ trans('offer.updated', { date: updated }) }}</p>
        <section v-for="n in 8" :key="n" class="flex flex-col gap-2">
            <h2 class="text-lg font-semibold">{{ trans(`offer.s${n}.t`) }}</h2>
            <p class="text-ink-muted leading-relaxed">{{ trans(`offer.s${n}.b`, weightParams) }}</p>
        </section>
        <section v-if="Object.keys(operator).length" class="flex flex-col gap-2">
            <h2 class="text-lg font-semibold">{{ trans('offer.operator') }}</h2>
            <p v-for="(v, k) in operator" :key="k" class="text-ink-muted leading-relaxed">{{ trans(`offer.operator_${k}`) }}: {{ v }}</p>
        </section>
    </main>
    <AppFooter />
</template>
