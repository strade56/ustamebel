<script setup lang="ts">
// Sandbox: provayder kalitlari yo‘q muhitda Payme/Click/bank sahifasi o‘rnida. Prod’da o‘chiq (payments.sandbox).
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import { money, type Locale } from '@/lib/format';

const props = defineProps<{ payment: { id: number; provider: string; amount: number; months: number | null; order: string; payable: boolean } }>();
const locale = computed(() => usePage().props.locale as Locale);
const busy = ref<'success' | 'fail' | null>(null);
const send = (outcome: 'success' | 'fail') =>
    router.post(`/tolov/sinov/${props.payment.id}`, { outcome }, { onStart: () => (busy.value = outcome), onFinish: () => (busy.value = null) });
</script>

<template>
    <Head :title="trans('sandbox.title')" />
    <main class="mx-auto box-border flex min-h-screen max-w-[440px] flex-col justify-center gap-4 px-4 py-10">
        <span class="bdg self-start bg-warning-bg text-warning">{{ trans('sandbox.badge') }}</span>
        <section class="card flex flex-col gap-3 p-6">
            <span class="muted text-sm">{{ trans(`payment.provider.${payment.provider}`) }} · #{{ payment.order }}</span>
            <p class="font-display text-[30px] font-extrabold">{{ money(payment.amount, locale) }}</p>
            <p v-if="payment.months" class="muted text-sm">{{ trans('pay.n_months', { n: String(payment.months)}) }}</p>
            <p class="muted text-sm leading-normal">{{ trans('sandbox.text') }}</p>
        </section>
        <template v-if="payment.payable">
            <Button block :loading="busy === 'success'" :disabled="busy !== null" @click="send('success')">{{ trans('sandbox.success') }}</Button>
            <Button variant="danger" block :loading="busy === 'fail'" :disabled="busy !== null" @click="send('fail')">{{ trans('sandbox.fail') }}</Button>
        </template>
        <p v-else class="text-sm text-danger" role="alert">{{ trans('sandbox.not_payable') }}</p>
    </main>
</template>
