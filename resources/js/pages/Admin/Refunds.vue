<script setup lang="ts">
// Admin — xaridorga qaytarishlar: qo‘lda ko‘rish kerak bo‘lganlar (failed) yuqorida, qayta urinish tugmasi.
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import AdminList from '@/components/AdminList.vue';
import Badge from '@/components/ui/Badge.vue';
import { money, type Locale } from '@/lib/format';
import { ask, askText } from '@/lib/confirm';

defineProps<{
    q: string;
    prev: string | null;
    next: string | null;
    rows: { id: number; order: string; buyer: string; amount: number; provider: string | null; status: 'pending' | 'sending' | 'refunded' | 'failed'; attempts: number; error: string | null; date: string; retry: boolean; unknown: boolean; manual: boolean }[];
}>();
const locale = computed(() => usePage().props.locale as Locale);
const kind = { pending: 'warning', sending: 'warning', refunded: 'success', failed: 'danger' } as const;
const manual = async (id: number) => {
    let note = await askText(trans('admin.refunds.manual_prompt'));
    while (note !== null && note.trim().length < 5) note = await askText(trans('admin.refunds.manual_prompt')); // qisqa izoh jim yo‘qolmasin
    if (note) router.post(`/admin/qaytarishlar/${id}/qolda`, { note: note.trim() }, { preserveScroll: true });
};
const retry = async (r: { id: number; unknown: boolean }) => {
    if (r.unknown && !(await ask(trans('admin.refunds.retry_ask')))) return;
    router.post(`/admin/qaytarishlar/${r.id}/qayta`, r.unknown ? { confirm: true } : {}, { preserveScroll: true });
};
</script>

<template>
    <Head :title="trans('admin.refunds.title')" />
    <AdminLayout>
        <div class="flex flex-col gap-1">
            <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.refunds.title') }}</h1>
            <p class="muted text-[15px]">{{ trans('admin.refunds.sub') }}</p>
        </div>
        <AdminList action="/admin/qaytarishlar" :q="q" :placeholder="trans('admin.refunds.search_ph')" :empty="trans('admin.refunds.empty')" :count="rows.length" :prev="prev" :next="next">
            <article v-for="r in rows" :key="r.id" class="card flex flex-col gap-2 p-[22px]" :class="r.status === 'refunded' && 'opacity-60'">
                <div class="flex flex-wrap items-center gap-2">
                    <b class="font-display text-[17px]">{{ money(r.amount, locale) }}</b>
                    <Badge :kind="kind[r.status]">{{ trans(`admin.refunds.status.${r.status}`) }}</Badge>
                    <span class="muted text-[13px]">{{ r.order }} · {{ r.buyer }} · {{ r.provider ?? '—' }} · {{ r.date }}</span>
                </div>
                <p v-if="r.error" class="text-[13.5px] text-danger">{{ r.error }} ({{ trans('admin.refunds.attempts', { n: String(r.attempts) }) }})</p>
                <div v-if="r.manual" class="flex flex-wrap gap-2">
                    <button v-if="r.retry" type="button" class="btn btn-s h-11" @click="retry(r)">{{ trans('admin.refunds.retry') }}</button>
                    <button type="button" class="btn btn-s h-11" @click="manual(r.id)">{{ trans('admin.refunds.manual') }}</button>
                </div>
            </article>
        </AdminList>
    </AdminLayout>
</template>
