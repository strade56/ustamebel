<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import Avatar from './Avatar.vue';
import Badge from './Badge.vue';

export interface MasterSummary {
    id: number;
    name: string;
    initials: string;
    color?: string | null;
    district: string;
    verified: boolean;
    rating: number;
    reviews: number;
    orders: number;
    photos?: { url?: string | null; full?: string | null; caption: string }[]; // full — kattalashtirish uchun
}

defineProps<{ master: MasterSummary; href?: string }>();
const PH = ['bg-photo', 'bg-photo-3', 'bg-photo-4'];
</script>

<template>
    <article class="card relative flex flex-col gap-3.5 p-5">
        <div class="flex items-center gap-3">
            <Avatar :initials="master.initials" :color="master.color" :size="52" />
            <div class="flex flex-1 flex-col gap-1">
                <Link v-if="href" :href="href" class="font-display text-[17px] font-bold text-ink no-underline after:absolute after:inset-0 after:rounded-[inherit]">{{ master.name }}</Link>
                <b v-else class="font-display text-[17px] font-bold text-ink">{{ master.name }}</b>
                <span class="muted text-[13px]">{{ master.district }}</span>
            </div>
        </div>
        <div class="flex flex-wrap gap-1.5">
            <Badge v-if="master.verified" kind="verified">{{ trans('trust.verified_short') }}</Badge>
            <Badge kind="rating" :rating="master.rating" :count="master.reviews" />
            <Badge kind="wood">{{ trans('trust.orders_n', { n: String(master.orders) }) }}</Badge>
        </div>
        <div v-if="master.photos?.length" class="grid grid-cols-3 gap-1.5">
            <div v-for="(p, i) in master.photos.slice(0, 3)" :key="i" class="ph aspect-square" :class="PH[i]">
                <img v-if="p.url" :src="p.url" :alt="p.caption" loading="lazy" class="size-full rounded-[10px] object-cover" />
                <template v-else>{{ p.caption }}</template>
            </div>
        </div>
    </article>
</template>
