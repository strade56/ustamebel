<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import Avatar from './Avatar.vue';
import Badge from './Badge.vue';
import Button from './Button.vue';
import Icon from './Icon.vue';
import MoneyText from './MoneyText.vue';
import type { MasterSummary } from './MasterCard.vue';

export interface OfferSummary {
    id: number;
    price: number; // tiyin
    days: number;
    warrantyMonths: number;
    comment: string;
    highlight?: string; // "Eng yaxshi muvozanat"
    morePhotos?: number;
    master: MasterSummary;
}

defineProps<{ offer: OfferSummary; selecting?: boolean }>();
defineEmits<{ select: [id: number]; chat: [id: number] }>();
const PH = ['bg-photo', 'bg-photo-3', 'bg-photo-4'];
</script>

<template>
    <article class="card flex flex-col gap-3 p-4" :class="offer.highlight && 'border-2 border-accent'">
        <Badge v-if="offer.highlight" kind="escrow" class="self-start">{{ offer.highlight }}</Badge>
        <div class="flex items-center gap-3">
            <Avatar :initials="offer.master.initials" :color="offer.master.color" />
            <div class="flex flex-1 flex-col gap-1">
                <b class="font-display text-base font-bold">{{ offer.master.name }}</b>
                <span class="muted text-[12.5px]">{{ offer.master.district }} · {{ trans('trust.orders_n', { n: String(offer.master.orders) }) }}</span>
            </div>
            <Badge v-if="offer.master.verified" kind="verified">{{ trans('trust.verified_short') }}</Badge>
        </div>
        <div class="flex gap-1.5">
            <Badge kind="rating" :rating="offer.master.rating" :count="offer.master.reviews" />
            <Badge kind="wood">{{ trans('offer.warranty_n', { n: String(offer.warrantyMonths) }) }}</Badge>
        </div>
        <div class="flex items-end justify-between">
            <div>
                <span class="muted text-[12.5px]">{{ trans('offer.price') }}</span>
                <p><MoneyText :tiyin="offer.price" size="lg" /></p>
            </div>
            <div class="text-right">
                <span class="muted text-[12.5px]">{{ trans('offer.duration') }}</span>
                <p class="font-display text-[17px] font-bold">{{ trans('offer.days_n', { n: String(offer.days) }) }}</p>
            </div>
        </div>
        <div v-if="offer.master.photos?.length" class="grid grid-cols-3 gap-1.5">
            <div
                v-for="(p, i) in offer.master.photos.slice(0, 3)"
                :key="i"
                class="ph aspect-[4/3] bg-cover bg-center"
                :class="PH[i]"
                :style="p.url ? { backgroundImage: `url(${p.url})` } : undefined"
            >
                <template v-if="i === 2 && offer.morePhotos">+{{ offer.morePhotos }}</template>
                <template v-else-if="!p.url">{{ p.caption }}</template>
            </div>
        </div>
        <p v-if="offer.comment" class="text-[13.5px] leading-[1.45] text-ink-2">“{{ offer.comment }}”</p>
        <div class="grid grid-cols-[1fr_2fr] gap-2">
            <button type="button" class="btn btn-s h-11" :aria-label="trans('offer.chat_with', { name: offer.master.name })" @click="$emit('chat', offer.id)">
                <Icon name="chat" :size="18" />
            </button>
            <Button class="h-11" :loading="selecting" @click="$emit('select', offer.id)">{{ trans('offer.select') }}</Button>
        </div>
    </article>
</template>
