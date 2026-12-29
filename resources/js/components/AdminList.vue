<script setup lang="ts">
// Admin navbatlari uchun umumiy: qidiruv, bo‘sh holat va sahifalash (UX-18, UX-26). Qatorlar default slotda.
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Pager from '@/components/ui/Pager.vue';

const props = defineProps<{ action: string; q: string; placeholder: string; empty: string; count: number; prev: string | null; next: string | null }>();
const text = ref(props.q);
const go = () => router.get(props.action, { q: text.value || undefined }, { preserveState: true });
</script>

<template>
    <form class="flex flex-wrap items-end gap-3" role="search" @submit.prevent="go">
        <label class="flex flex-[1_1_260px] flex-col gap-2">
            <span class="lbl">{{ trans('admin.search') }}</span>
            <input v-model="text" type="search" maxlength="60" class="inp" :placeholder="placeholder" />
        </label>
        <button type="submit" class="btn btn-p">{{ trans('admin.find') }}</button>
    </form>
    <div v-if="!count" class="card flex"><EmptyState :icon="q ? 'search' : 'check'" :title="q ? trans('admin.not_found') : empty" /></div>
    <slot />
    <Pager :prev="prev" :next="next" />
</template>
