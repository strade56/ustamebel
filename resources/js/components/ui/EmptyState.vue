<script setup lang="ts">
import Icon, { type IconName } from './Icon.vue';

// Bo‘sh holat har doim keyingi qadamni taklif qiladi — tugmalar `actions` slotida.
withDefaults(defineProps<{ title: string; text?: string; icon?: IconName }>(), { icon: 'clock' });
</script>

<template>
    <div class="flex flex-1 flex-col items-center justify-center gap-4 p-8 text-center">
        <div class="flex size-[88px] items-center justify-center rounded-full bg-sand-200 text-oak">
            <Icon :name="icon" :size="40" :stroke="1.6" />
        </div>
        <h2 class="text-[21px] font-bold">{{ title }}</h2>
        <p v-if="text" class="muted text-[14.5px] leading-normal">{{ text }}</p>
        <slot />
        <slot name="actions" />
    </div>
</template>
