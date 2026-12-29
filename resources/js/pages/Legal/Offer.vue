<script setup lang="ts">
// Ommaviy oferta: matn lang/*.json (offer.*) da. Yuridik ko‘rikdan o‘tkazilishi kerak (BUG-001).
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
</script>

<template>
    <Head :title="trans('offer.title')" />
    <AppHeader />
    <main class="mx-auto flex max-w-[760px] flex-col gap-6 px-4 py-8 lg:py-12">
        <h1 class="text-[26px] lg:text-[40px]">{{ trans('offer.title') }}</h1>
        <section v-for="n in 6" :key="n" class="flex flex-col gap-2">
            <h2 class="text-lg font-semibold">{{ trans(`offer.s${n}.t`) }}</h2>
            <p class="text-ink-muted leading-relaxed">{{ trans(`offer.s${n}.b`) }}</p>
        </section>
    </main>
    <AppFooter />
</template>
