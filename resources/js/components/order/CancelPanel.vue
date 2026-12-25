<script setup lang="ts">
// Buyurtmani bekor qilish (FUNC-11): pul ustaga o‘tmagan bo‘lsa — bir taraf o‘zi; keyin — taklif va ikkinchi taraf roziligi.
import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import { ask, askText } from '@/lib/confirm';
import { money, type Locale } from '@/lib/format';
import type { OrderCancel } from '@/types/order';

const props = defineProps<{ orderId: number; cancel: OrderCancel }>();
const busy = ref(false);
const sum = computed(() => money(props.cancel.refund, usePage().props.locale as Locale));
const errors = computed(() => usePage().props.errors as Record<string, string>);

function post(path: string, data: Record<string, string> = {}) {
    router.post(`/buyurtma/${props.orderId}/bekor${path}`, data, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
}
async function start() {
    const reason = await askText(trans(props.cancel.free ? 'cancel.ask_free' : 'cancel.ask_propose', { sum: sum.value }));
    if (reason) post(props.cancel.free ? '' : '/taklif', { reason });
}
async function accept() {
    if (await ask(trans('cancel.ask_accept', { sum: sum.value }))) post('/qabul');
}
</script>

<template>
    <section class="flex flex-col gap-2.5">
        <template v-if="cancel.request">
            <b class="text-[15px]">{{ trans(cancel.request.mine ? 'cancel.mine_title' : 'cancel.theirs_title') }}</b>
            <p class="text-sm leading-normal">{{ cancel.request.reason }}</p>
            <p class="muted text-[13px] leading-normal">{{ trans('cancel.terms', { sum }) }}</p>
            <div class="flex flex-wrap gap-2">
                <Button v-if="!cancel.request.mine" size="sm" :loading="busy" @click="accept">{{ trans('cancel.accept') }}</Button>
                <Button size="sm" variant="secondary" :disabled="busy" @click="post('/rad')">{{ trans(cancel.request.mine ? 'cancel.withdraw' : 'cancel.decline') }}</Button>
            </div>
        </template>
        <template v-else>
            <p class="muted text-[13px] leading-normal">{{ trans(cancel.free ? 'cancel.hint_free' : 'cancel.hint_propose') }}</p>
            <Button size="sm" variant="secondary" class="self-start" :disabled="busy" @click="start">{{ trans(cancel.free ? 'track.cancel' : 'cancel.propose') }}</Button>
        </template>
        <p v-if="errors.reason" role="alert" class="text-[13px] text-danger">{{ errors.reason }}</p>
    </section>
</template>
