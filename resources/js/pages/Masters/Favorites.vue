<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import MasterCard, { type MasterSummary } from '@/components/ui/MasterCard.vue';

defineProps<{ masters: MasterSummary[] }>();
</script>

<template>
    <Head :title="trans('favorites.title')" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[1200px] flex-col gap-5 px-4 py-6 lg:gap-8 lg:px-10 lg:py-12">
        <h1 class="text-[26px] lg:text-[40px]">{{ trans('favorites.title') }}</h1>
        <div v-if="masters.length" class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            <MasterCard v-for="m in masters" :key="m.id" :master="m" :href="`/ustalar/${m.id}`" />
        </div>
        <div v-else class="card flex">
            <EmptyState icon="bookmark" :title="trans('favorites.empty_title')" :text="trans('favorites.empty')"><Link href="/ustalar" class="btn btn-p h-11 no-underline">{{ trans('nav.masters') }}</Link></EmptyState>
        </div>
    </main>
    <AppFooter />
</template>
