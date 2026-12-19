<script setup lang="ts">
// Shaxsiy ma’lumotlarga rozilik oynasi (SEC-23): rozilik berilmaguncha yopilmaydi; rad etsa — chiqib ketadi.
import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const page = usePage();
const need = computed(() => page.props.needsConsent === true);
const el = ref<HTMLDialogElement | null>(null);
const busy = ref(false);
watch(
    [need, el],
    ([n]) => {
        if (n && !el.value?.open) el.value?.showModal();
        if (!n && el.value?.open) el.value.close();
    },
    { flush: 'post' },
);
const accept = () => router.post('/rozilik', {}, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
const decline = () => router.post('/chiqish');
</script>

<template>
    <dialog v-if="need" ref="el" class="card m-auto w-[min(92vw,460px)] border-0 p-6 backdrop:bg-black/40" aria-labelledby="consent-title" @cancel.prevent>
        <div class="flex flex-col gap-4">
            <h2 id="consent-title" class="text-[18px] font-semibold">{{ trans('consent.title') }}</h2>
            <p class="text-[15px] leading-[1.5]">{{ trans('consent.body') }}</p>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-s h-11" @click="decline">{{ trans('consent.decline') }}</button>
                <button type="button" class="btn btn-p h-11" :disabled="busy" @click="accept">{{ trans('consent.accept') }}</button>
            </div>
        </div>
    </dialog>
</template>
