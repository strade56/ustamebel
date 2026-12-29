<script setup lang="ts">
// Admin — ustalarga yechishlar: natijasi noma’lum bo‘lganlar yuqorida, admin tekshirib “to‘landi” yoki “qaytarildi” deb yopadi.
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import AdminList from '@/components/AdminList.vue';
import Badge from '@/components/ui/Badge.vue';
import { money, type Locale } from '@/lib/format';
import { askText } from '@/lib/confirm';

defineProps<{
    q: string;
    prev: string | null;
    next: string | null;
    rows: { id: number; seller: string; amount: number; card: string; source: 'manual' | 'auto'; status: 'pending' | 'paid' | 'failed'; error: string | null; date: string; decide: boolean }[];
}>();
const locale = computed(() => usePage().props.locale as Locale);
const kind = { pending: 'warning', paid: 'success', failed: 'danger' } as const;
const decide = async (id: number, result: 'paid' | 'failed') => {
    const text = trans(`admin.payouts.prompt.${result}`);
    let note = await askText(text);
    while (note !== null && note.length < 5) note = await askText(text); // qisqa izoh jim yo‘qolmasin
    if (note) router.post(`/admin/yechishlar/${id}`, { result, note }, { preserveScroll: true });
};
</script>

<template>
    <Head :title="trans('admin.payouts.title')" />
    <AdminLayout>
        <div class="flex flex-col gap-1">
            <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.payouts.title') }}</h1>
            <p class="muted text-[15px]">{{ trans('admin.payouts.sub') }}</p>
        </div>
        <AdminList action="/admin/yechishlar" :q="q" :placeholder="trans('admin.payouts.search_ph')" :empty="trans('admin.payouts.empty')" :count="rows.length" :prev="prev" :next="next">
            <article v-for="r in rows" :key="r.id" class="card flex flex-col gap-2 p-[22px]">
                <div class="flex flex-wrap items-center gap-2">
                    <b class="font-display text-[17px]">{{ money(r.amount, locale) }}</b>
                    <Badge :kind="kind[r.status]">{{ trans(`admin.payouts.status.${r.status}`) }}</Badge>
                    <span class="muted text-[13px]">#{{ r.id }} · {{ r.seller }} · •••• {{ r.card }} · {{ trans(`admin.payouts.source.${r.source}`) }} · {{ r.date }}</span>
                </div>
                <p v-if="r.error" class="text-[13.5px] text-danger">{{ r.error }}</p>
                <div v-if="r.decide" class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-s h-11" @click="decide(r.id, 'paid')">{{ trans('admin.payouts.paid') }}</button>
                    <button type="button" class="btn btn-s h-11" @click="decide(r.id, 'failed')">{{ trans('admin.payouts.failed') }}</button>
                </div>
            </article>
        </AdminList>
    </AdminLayout>
</template>
