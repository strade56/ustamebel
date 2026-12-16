<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon, { type IconName } from './Icon.vue';

const props = withDefaults(
    defineProps<{
        variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'payme' | 'click';
        size?: 'md' | 'sm';
        href?: string;
        type?: 'button' | 'submit';
        loading?: boolean;
        disabled?: boolean;
        icon?: IconName;
        block?: boolean;
    }>(),
    { variant: 'primary', size: 'md', type: 'button' },
);

const cls = computed(() => [
    'btn',
    {
        primary: 'btn-p',
        secondary: 'btn-s',
        ghost: 'btn-g',
        danger: 'btn-d',
        payme: 'bg-payme text-white hover:text-white',
        click: 'bg-click text-white hover:text-white',
    }[props.variant],
    props.size === 'sm' && 'btn-sm',
    props.block && 'w-full',
]);
const iconSize = computed(() => (props.size === 'sm' ? 16 : 18));
</script>

<template>
    <Link v-if="href && !disabled" :href="href" :class="cls">
        <Icon v-if="icon" :name="icon" :size="iconSize" />
        <slot />
    </Link>
    <button v-else :type="type" :class="cls" :disabled="disabled || loading" :aria-busy="loading || undefined">
        <!-- Dizaynda yuklanish — statik yoy, aylanmaydi -->
        <Icon v-if="loading" name="loading" :size="iconSize" :stroke="2.4" />
        <Icon v-else-if="icon" :name="icon" :size="iconSize" />
        <slot />
    </button>
</template>
