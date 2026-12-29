<script setup lang="ts">
// Server xabarlari (flash.status / flash.error) uchun bitta umumiy joy (UX-104): har sahifada ko‘rinadi, layout’ga bog‘liq emas.
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import { notice } from '@/lib/notice';

const page = usePage();
const closed = ref(false);
watch(() => page.props.flash, () => (closed.value = false)); // har to‘liq javobda yangi obyekt keladi
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 top-3 z-50 mx-auto flex w-[min(92vw,520px)] flex-col gap-2">
        <template v-for="kind in ['status', 'error'] as const" :key="kind">
            <div :role="kind === 'error' ? 'alert' : 'status'">
                <div
                    v-if="page.props.flash?.[kind] && !closed"
                    class="pointer-events-auto flex items-start gap-2 rounded-btn border px-3.5 py-2 text-[14px] shadow-[0_10px_30px_rgba(60,40,20,.12)]"
                    :class="kind === 'error' ? 'border-danger bg-danger-bg text-danger' : 'border-accent bg-accent-50 text-accent-ink'"
                >
                    <p class="flex-1 py-1.5">{{ page.props.flash[kind] }}</p>
                    <button type="button" class="grid size-9 shrink-0 cursor-pointer place-items-center" :aria-label="trans('action.close')" @click="closed = true"><Icon name="close" :size="16" /></button>
                </div>
            </div>
        </template>
        <div role="alert">
            <div v-if="notice" class="pointer-events-auto flex items-start gap-2 rounded-btn border border-danger bg-danger-bg px-3.5 py-2 text-[14px] text-danger shadow-[0_10px_30px_rgba(60,40,20,.12)]">
                <p class="flex-1 py-1.5">{{ trans(notice) }}</p>
                <button type="button" class="grid size-9 shrink-0 cursor-pointer place-items-center" :aria-label="trans('action.close')" @click="notice = null"><Icon name="close" :size="16" /></button>
            </div>
        </div>
    </div>
</template>
