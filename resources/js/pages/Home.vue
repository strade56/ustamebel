<script setup lang="ts">
// shortcut: 1-bosqich uchun vaqtinchalik bosh sahifa; to‘liq ekran (Bosh-desktop/mobil) 2-bosqichda.
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppHeader from '@/components/AppHeader.vue';
import Badge from '@/components/ui/Badge.vue';
</script>

<template>
    <Head />
    <AppHeader />
    <main class="mx-auto flex max-w-[1280px] flex-col gap-6 px-4 pt-14 md:px-8">
        <Badge kind="verified" class="h-[30px] self-start text-[13.5px]">{{ trans('home.hero_badge', { n: '140' }) }}</Badge>
        <h1 class="max-w-[760px] text-[32px] leading-[1.06] font-extrabold tracking-[-0.025em] md:text-[54px]">{{ trans('home.hero_title') }}</h1>
        <p class="muted max-w-[560px] text-lg leading-[1.55]">{{ trans('home.hero_text') }}</p>
    </main>
</template>
