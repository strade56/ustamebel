<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import Avatar from './Avatar.vue';
import Badge from './Badge.vue';
import Button from './Button.vue';
import MoneyText from './MoneyText.vue';
import WorkPhotos from './WorkPhotos.vue';
import type { MasterSummary } from './MasterCard.vue';

export interface OfferSummary {
    id: number;
    price: number; // tiyin
    days: number;
    warrantyMonths: number;
    comment: string;
    material?: string | null;
    hardware?: string | null;
    expired?: boolean; // eskirgan taklif tanlanmaydi
    highlight?: string; // "Eng yaxshi muvozanat"
    morePhotos?: number;
    master: MasterSummary;
}

defineProps<{ offer: OfferSummary; selecting?: boolean }>();
defineEmits<{ select: [id: number] }>();
</script>

<template>
    <article class="card flex flex-col gap-3 p-4" :class="offer.highlight && 'border-2 border-accent'">
        <Badge v-if="offer.highlight" kind="escrow" class="self-start">{{ offer.highlight }}</Badge>
        <div class="relative flex items-center gap-3">
            <Avatar :initials="offer.master.initials" :color="offer.master.color" />
            <div class="flex flex-1 flex-col gap-1">
                <component :is="offer.master.verified ? Link : 'b'" :href="offer.master.verified ? `/ustalar/${offer.master.id}` : undefined" class="font-display text-base font-bold text-ink" :class="offer.master.verified && 'after:absolute after:inset-0'">{{ offer.master.name }}</component>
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
        <WorkPhotos :photos="offer.master.photos" :more="offer.morePhotos" />
        <p v-if="offer.material || offer.hardware" class="text-[13.5px] font-semibold">{{ [offer.material, offer.hardware].filter(Boolean).join(' · ') }}</p>
        <p v-if="offer.comment" class="text-[13.5px] leading-[1.45] text-ink-2">“{{ offer.comment }}”</p>
        <Button class="h-11" :loading="selecting" :disabled="offer.expired" @click="$emit('select', offer.id)">{{ trans(offer.expired ? 'offers.expired' : 'offer.select') }}</Button>
    </article>
</template>
