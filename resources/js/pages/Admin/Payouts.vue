<script setup lang="ts">
// Admin — ustalarga yechishlar: rekvizitlarni tasdiqlash; kutayotgan yechishlar yuqorida, admin o‘tkazib yoki tekshirib “to‘landi” yoki “qaytarildi” deb yopadi.
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import AdminList from '@/components/AdminList.vue';
import Badge from '@/components/ui/Badge.vue';
import { group4, money, type Locale } from '@/lib/format';
import { ask, askText } from '@/lib/confirm';

interface Account { account: string; mfo: string; bank: string }
defineProps<{
    accounts: (Account & { id: number; seller: string; owner: string | null; legal: string; stir: string | null; status: string })[];
    q: string;
    prev: string | null;
    next: string | null;
    rows: { id: number; seller: string; amount: number; card: string; source: 'manual' | 'auto'; status: 'pending' | 'paid' | 'failed'; error: string | null; date: string; decide: boolean; manual: boolean; to: Account | null }[];
}>();
const locale = computed(() => usePage().props.locale as Locale);
const kind = { pending: 'warning', paid: 'success', failed: 'danger' } as const;
const askNote = async (text: string) => {
    let note = await askText(text);
    while (note !== null && note.length < 5) note = await askText(text); // qisqa izoh jim yo‘qolmasin
    return note;
};
const review = async (id: number, account: string, result: 'approved' | 'rejected') => {
    const note = result === 'rejected' ? await askNote(trans('admin.payouts.account.prompt')) : null;
    if (result === 'approved' ? await ask(trans('admin.payouts.account.ask')) : note) router.post(`/admin/yechishlar/rekvizit/${id}`, { result, account, note }, { preserveScroll: true });
};
const decide = async (id: number, result: 'paid' | 'failed') => {
    const note = await askNote(trans(`admin.payouts.prompt.${result}`));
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
        <section v-if="accounts.length" class="flex flex-col gap-3">
            <h2 class="text-[19px]">{{ trans('admin.payouts.account.title') }}</h2>
            <p class="muted text-[13.5px]">{{ trans('admin.payouts.account.hint') }}</p>
            <article v-for="a in accounts" :key="a.id" class="card flex flex-col gap-2 p-[22px]">
                <b class="font-display text-[17px]">{{ a.seller }}</b>
                <span class="muted text-[13px]">{{ a.owner }} · {{ trans(`onboarding.legal_${a.legal}`) }} · {{ trans('validation.attributes.stir') }} {{ a.stir }}</span>
                <p class="text-[13.5px] break-words">{{ trans('finance.account.line', { account: group4(a.account), mfo: a.mfo, bank: a.bank }) }}</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-p h-11" @click="review(a.id, a.account, 'approved')">{{ trans('admin.payouts.account.approve') }}</button>
                    <button type="button" class="btn btn-s h-11" @click="review(a.id, a.account, 'rejected')">{{ trans('admin.payouts.account.reject') }}</button>
                </div>
            </article>
        </section>
        <AdminList action="/admin/yechishlar" :q="q" :placeholder="trans('admin.payouts.search_ph')" :empty="trans('admin.payouts.empty')" :count="rows.length" :prev="prev" :next="next">
            <article v-for="r in rows" :key="r.id" class="card flex flex-col gap-2 p-[22px]">
                <div class="flex flex-wrap items-center gap-2">
                    <b class="font-display text-[17px]">{{ money(r.amount, locale) }}</b>
                    <Badge :kind="kind[r.status]">{{ trans(`admin.payouts.status.${r.status === 'pending' && r.manual ? 'manual' : r.status}`) }}</Badge>
                    <span class="muted text-[13px]">#{{ r.id }} · {{ r.seller }} · •••• {{ r.card }} · {{ trans(`admin.payouts.source.${r.source}`) }} · {{ r.date }}</span>
                </div>
                <p v-if="r.to" class="text-[13.5px] break-words">{{ trans('finance.account.line', { account: group4(r.to.account), mfo: r.to.mfo, bank: r.to.bank }) }}</p>
                <p v-if="r.error" class="text-[13.5px] text-danger">{{ r.error }}</p>
                <div v-if="r.decide" class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-s h-11" @click="decide(r.id, 'paid')">{{ trans('admin.payouts.paid') }}</button>
                    <button type="button" class="btn btn-s h-11" @click="decide(r.id, 'failed')">{{ trans('admin.payouts.failed') }}</button>
                </div>
            </article>
        </AdminList>
    </AdminLayout>
</template>
