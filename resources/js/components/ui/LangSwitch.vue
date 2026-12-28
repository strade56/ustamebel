<script lang="ts">
export const LOCALES = [
    { code: 'uz', label: 'O‘z', name: 'O‘zbekcha (lotin)' },
    { code: 'uz_Cyrl', label: 'Ўз', name: 'Ўзбекча (кирилл)' },
    { code: 'ru', label: 'Ру', name: 'Русский' },
] as const;
</script>

<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';


const current = computed(() => usePage().props.locale as string);
const pick = (code: string) => code !== current.value && router.post(`/til/${code}`, {}, { preserveScroll: true, preserveState: true });
</script>

<template>
    <div class="flex gap-0.5 rounded-[10px] bg-sand p-[3px]" role="group" :aria-label="trans('nav.language')">
        <button
            v-for="l in LOCALES"
            :key="l.code"
            type="button"
            class="btn btn-sm h-[30px] px-2.5 after:-inset-y-[7px]"
            :class="current === l.code ? 'bg-white text-ink shadow-[0_1px_2px_rgba(0,0,0,.08)]' : 'bg-transparent text-ink-label'"
            :aria-pressed="current === l.code"
            :lang="l.code.replace('_', '-')"
            :aria-label="l.name"
            @click="pick(l.code)"
        >
            {{ l.label }}
        </button>
    </div>
</template>
