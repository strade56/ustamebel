<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import MasterCard, { type MasterSummary } from '@/components/ui/MasterCard.vue';

defineProps<{ masters: MasterSummary[] }>();
</script>

<template>
    <Head :title="trans('nav.masters')" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[1200px] flex-col gap-5 px-4 py-6 lg:gap-8 lg:px-10 lg:py-12">
        <div class="flex flex-col gap-1.5">
            <h1 class="text-[26px] lg:text-[40px]">{{ trans('nav.masters') }}</h1>
            <p class="muted">{{ trans('masters.count', { n: String(masters.length) }) }}</p>
        </div>
        <div v-if="masters.length" class="grid gap-5 lg:grid-cols-[repeat(auto-fill,minmax(300px,1fr))]">
            <MasterCard v-for="m in masters" :key="m.id" :master="m" />
        </div>
        <p v-else class="muted">{{ trans('masters.empty') }}</p>
    </main>
    <AppFooter class="hidden lg:block" />
    <div class="h-10 lg:hidden" />
</template>
