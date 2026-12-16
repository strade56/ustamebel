<script setup lang="ts">
import Icon from './Icon.vue';

// Xato: nima bo‘ldi, pul holati (text) va chiqish yo‘li (actions slot).
defineProps<{ title: string; text?: string; code?: string; tone?: 'danger' | 'warning' }>();
</script>

<template>
    <div class="flex flex-col gap-3.5">
        <div
            v-if="tone === 'warning'"
            role="alert"
            class="flex items-start gap-3 rounded-[14px] bg-warning-bg p-3.5 text-warning"
        >
            <Icon name="offline" :size="24" />
            <div>
                <b class="text-[15px]">{{ title }}</b>
                <p v-if="text" class="mt-1 text-[13.5px] leading-[1.45]">{{ text }}</p>
            </div>
        </div>
        <div v-else role="alert" class="card flex flex-col gap-2.5 border-2 border-danger bg-danger-tint-2 p-[18px]">
            <div class="flex items-center gap-2.5 text-danger">
                <Icon name="alert" :size="24" />
                <b class="text-base text-danger-dark">{{ title }}</b>
            </div>
            <p v-if="text" class="text-sm leading-normal text-danger-text">{{ text }}</p>
            <span v-if="code" class="muted text-[12.5px]">{{ code }}</span>
        </div>
        <slot />
        <slot name="actions" />
    </div>
</template>
