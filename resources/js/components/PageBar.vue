<script setup lang="ts">
// Mobil ekran sarlavhasi: orqaga tugmasi + sarlavha + qadam (Kalkulyator-mobil, Sorov-yuborish).
import { trans } from 'laravel-vue-i18n';
import Icon from './ui/Icon.vue';

defineProps<{ title: string; subtitle?: string; back?: string }>();
const goBack = (href?: string) => (history.length > 1 ? history.back() : (location.href = href ?? '/'));
</script>

<template>
    <div class="flex items-center gap-3 px-4 pt-4 pb-2">
        <button type="button" class="ib" :aria-label="trans('action.back')" @click="goBack(back)"><Icon name="back" /></button>
        <div class="flex-1">
            <h1 class="text-lg font-bold">{{ title }}</h1>
            <span v-if="subtitle" class="muted text-[13px]">{{ subtitle }}</span>
        </div>
    </div>
</template>
