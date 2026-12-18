<script setup lang="ts">
// Admin — xaridorga qaytarishlar: qo‘lda ko‘rish kerak bo‘lganlar (failed) yuqorida, qayta urinish tugmasi.
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import Badge from '@/components/ui/Badge.vue';
import { money, type Locale } from '@/lib/format';

defineProps<{
    rows: { id: number; order: string; buyer: string; amount: number; provider: string | null; status: 'pending' | 'refunded' | 'failed'; attempts: number; error: string | null; date: string; retry: boolean }[];
}>();
const locale = computed(() => usePage().props.locale as Locale);
const kind = { pending: 'warning', refunded: 'success', failed: 'danger' } as const;
const retry = (id: number) => router.post(`/admin/qaytarishlar/${id}/qayta`, {}, { preserveScroll: true });
</script>

<template>
    <Head :title="trans('admin.refunds.title')" />
    <AdminLayout>
        <div class="flex flex-col gap-1">
            <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.refunds.title') }}</h1>
            <p class="muted text-[15px]">{{ trans('admin.refunds.sub') }}</p>
        </div>
        <p v-if="!rows.length" class="muted">{{ trans('admin.refunds.empty') }}</p>
        <article v-for="r in rows" :key="r.id" class="card flex flex-col gap-2 p-[22px]" :class="r.status === 'refunded' && 'opacity-60'">
            <div class="flex flex-wrap items-center gap-2">
                <b class="font-display text-[17px]">{{ money(r.amount, locale) }}</b>
                <Badge :kind="kind[r.status]">{{ trans(`admin.refunds.status.${r.status}`) }}</Badge>
                <span class="muted text-[13px]">{{ r.order }} · {{ r.buyer }} · {{ r.provider ?? '—' }} · {{ r.date }}</span>
            </div>
            <p v-if="r.error" class="text-[13.5px] text-danger">{{ r.error }} ({{ trans('admin.refunds.attempts', { n: String(r.attempts) }) }})</p>
            <button v-if="r.retry" type="button" class="btn btn-s h-11 self-start" @click="retry(r.id)">{{ trans('admin.refunds.retry') }}</button>
        </article>
    </AdminLayout>
</template>
