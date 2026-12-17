<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge from '@/components/ui/Badge.vue';
import type { MasterSummary } from '@/components/ui/MasterCard.vue';

defineProps<{
    reviewOrderId: number | null;
    master: MasterSummary & { since: number | null; warranty: number; areas: string[]; types: string[] };
    portfolio: { id: number; caption: string; url: string | null }[];
    reviews: { id: number; rating: number; body: string | null; tags: string[]; author: string | null; date: string; photos: string[] }[];
}>();
const PH = ['bg-photo', 'bg-photo-3', 'bg-photo-4'];
</script>

<template>
    <Head :title="master.name" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[1200px] flex-col gap-6 px-4 py-6 lg:gap-10 lg:px-10 lg:py-12">
        <Link href="/ustalar" class="muted text-[13px]">← {{ trans('nav.masters') }}</Link>

        <header class="card flex flex-col gap-4 p-5 lg:p-8">
            <div class="flex items-center gap-4">
                <Avatar :initials="master.initials" :color="master.color" :size="72" />
                <div class="flex flex-col gap-1">
                    <h1 class="text-[26px] lg:text-[36px]">{{ master.name }}</h1>
                    <span class="muted">{{ master.district }}</span>
                </div>
            </div>
            <div class="flex flex-wrap gap-1.5">
                <Badge v-if="master.verified" kind="verified">{{ trans('trust.verified') }}</Badge>
                <Badge kind="rating" :rating="master.rating" :count="master.reviews" />
                <Badge kind="wood">{{ trans('trust.orders_done_n', { n: String(master.orders) }) }}</Badge>
                <Badge v-if="master.since" kind="wood">{{ trans('trust.experience_n', { n: String(new Date().getFullYear() - master.since) }) }}</Badge>
                <Badge kind="wood">{{ trans('offer.warranty_n', { n: String(master.warranty) }) }}</Badge>
            </div>
        </header>

        <section v-if="master.types.length || master.areas.length" class="grid gap-5 lg:grid-cols-2">
            <div v-if="master.types.length" class="flex flex-col gap-2.5">
                <h2 class="text-[18px]">{{ trans('master.types') }}</h2>
                <div class="flex flex-wrap gap-2"><Badge v-for="t in master.types" :key="t" kind="wood">{{ t }}</Badge></div>
            </div>
            <div v-if="master.areas.length" class="flex flex-col gap-2.5">
                <h2 class="text-[18px]">{{ trans('master.areas') }}</h2>
                <div class="flex flex-wrap gap-2"><Badge v-for="a in master.areas" :key="a" kind="wood">{{ a }}</Badge></div>
            </div>
        </section>

        <section v-if="portfolio.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.portfolio') }}</h2>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <figure v-for="(p, i) in portfolio" :key="p.id" class="flex flex-col gap-1.5">
                    <div class="ph aspect-square" :class="PH[i % 3]">
                        <img v-if="p.url" :src="p.url" :alt="p.caption" class="size-full rounded-[10px] object-cover" />
                        <template v-else>{{ p.caption }}</template>
                    </div>
                    <figcaption v-if="p.url" class="muted text-[13px]">{{ p.caption }}</figcaption>
                </figure>
            </div>
        </section>

        <section class="flex flex-col gap-3.5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.reviews') }}</h2>
                <Link v-if="reviewOrderId" :href="`/buyurtma/${reviewOrderId}/sharh`" class="btn btn-s h-11">{{ trans('master.write_review') }}</Link>
            </div>
            <p v-if="!reviews.length" class="muted">{{ trans('master.no_reviews') }}</p>
            <article v-for="r in reviews" :key="r.id" class="card flex flex-col gap-2 p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge kind="rating" :rating="r.rating" />
                    <b>{{ r.author ?? trans('master.client') }}</b>
                    <span class="muted text-[13px]">{{ r.date }}</span>
                </div>
                <p v-if="r.body">{{ r.body }}</p>
                <div v-if="r.photos.length" class="flex flex-wrap gap-2">
                    <a v-for="u in r.photos" :key="u" :href="u" target="_blank" rel="noopener"><img :src="u" alt="" loading="lazy" class="size-24 rounded-[10px] object-cover" /></a>
                </div>
                <div v-if="r.tags.length" class="flex flex-wrap gap-1.5">
                    <Badge v-for="t in r.tags" :key="t" kind="wood">{{ trans(`review.tag.${t}`) }}</Badge>
                </div>
            </article>
        </section>
    </main>
    <AppFooter class="hidden lg:block" />
    <div class="h-10 lg:hidden" />
</template>
