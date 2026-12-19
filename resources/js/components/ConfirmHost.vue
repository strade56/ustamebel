<script setup lang="ts">
// Bitta umumiy tasdiqlash oynasi (UX-03): native <dialog> — fokus tuzog‘i va Esc brauzerdan.
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';
import { dialog, settle } from '@/lib/confirm';

const el = ref<HTMLDialogElement | null>(null);
watch(
    () => dialog.open,
    (open) => {
        if (open && !el.value?.open) el.value?.showModal();
        if (!open && el.value?.open) el.value.close();
    },
);
</script>

<template>
    <dialog ref="el" class="card m-auto w-[min(92vw,420px)] border-0 p-6 backdrop:bg-black/40" aria-labelledby="confirm-msg" @cancel.prevent="settle(false)">
        <form class="flex flex-col gap-4" @submit.prevent="settle(true)">
            <p id="confirm-msg" class="text-[16px] leading-[1.5]">{{ dialog.message }}</p>
            <input v-if="dialog.input" v-model="dialog.value" class="inp" maxlength="300" :aria-labelledby="'confirm-msg'" />
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-s h-11" @click="settle(false)">{{ trans('action.cancel') }}</button>
                <button type="submit" class="btn btn-p h-11">{{ trans('action.confirm') }}</button>
            </div>
        </form>
    </dialog>
</template>
