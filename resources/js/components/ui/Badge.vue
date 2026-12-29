<script setup lang="ts">
import { decimal } from '@/lib/format';
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import Icon from './Icon.vue';

export type OrderStatus =
    | 'draft'
    | 'awaiting_advance'
    | 'measuring'
    | 'estimate_approval'
    | 'production'
    | 'installation'
    | 'acceptance'
    | 'closed'
    | 'disputed'
    | 'cancelled';

const props = defineProps<{
    kind: 'verified' | 'escrow' | 'rating' | 'wood' | 'status' | 'danger' | 'warning' | 'info' | 'success' | 'draft';
    status?: OrderStatus;
    rating?: number;
    count?: number;
}>();

const STATUS_TONE: Record<OrderStatus, string> = {
    draft: 'draft',
    awaiting_advance: 'warning',
    measuring: 'info',
    estimate_approval: 'warning',
    production: 'info',
    installation: 'info',
    acceptance: 'warning',
    closed: 'success',
    disputed: 'danger',
    cancelled: 'draft',
};

const TONES: Record<string, string> = {
    verified: 'bg-accent-50 text-accent',
    escrow: 'bg-accent text-white',
    rating: 'bg-sand-200 text-walnut',
    wood: 'bg-sand-200 text-walnut',
    danger: 'bg-danger-bg text-danger',
    warning: 'bg-warning-bg text-warning',
    info: 'bg-info-bg text-info',
    success: 'bg-success-bg text-success',
    draft: 'bg-draft text-ink-label',
};

const tone = computed(() => TONES[props.kind === 'status' && props.status ? STATUS_TONE[props.status] : props.kind]);
const ratingText = computed(() => decimal(props.rating ?? 0, 1));
</script>

<template>
    <span class="bdg" :class="tone">
        <template v-if="kind === 'verified'">
            <Icon name="verified" :size="14" :stroke="2.2" />
            <slot>{{ trans('trust.verified') }}</slot>
        </template>
        <template v-else-if="kind === 'escrow'">
            <Icon name="shield" :size="14" :stroke="2.2" />
            <slot>{{ trans('trust.protected') }}</slot>
        </template>
        <template v-else-if="kind === 'rating'">
            <svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" class="flex-none">
                <path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z" class="fill-star" />
            </svg>
            <span><slot>{{ ratingText }}<template v-if="count !== undefined"> · {{ count }}</template></slot></span>
            <span class="sr-only">{{ trans('trust.rating_sr') }}</span>
        </template>
        <template v-else-if="kind === 'status' && status">{{ trans(`order.status.${status}`) }}</template>
        <slot v-else />
    </span>
</template>
