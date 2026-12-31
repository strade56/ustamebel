<script setup lang="ts">
// Moliya: balans + yechish, escrowda, o‘tkazmalar tarixi, tarif, lid to‘lovlari.
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import SellerLayout from '@/components/SellerLayout.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Chip from '@/components/ui/Chip.vue';
import Input from '@/components/ui/Input.vue';
import { ask } from '@/lib/confirm';
import { decimal, group, money, type Locale } from '@/lib/format';

interface Plan {
    code: 'free' | 'standard' | 'pro';
    price: number;
    commissionBps: number;
    leadDiscountBps: number;
    quota: number | null;
    current: boolean;
}
interface Transfer {
    at: string;
    number: string;
    stage: string;
    amount: number;
    fee: number;
    status: 'paid' | 'awaiting' | 'disputed';
}

const props = defineProps<{
    month: string;
    balance: number;
    leadBalance: number;
    card: { brand: string; last4: string } | null;
    account: { bank: string | null; mfo: string | null; enabled: boolean };
    inTransit: number;
    minPayout: number;
    escrow: { amount: number; orders: number; disputes: number };
    paid: { amount: number; change: number | null };
    leads: { spent: number; count: number; wins: number };
    transfers: Transfer[];
    plans: Plan[];
    nextCharge: { date: string; amount: number } | null;
    leadRows: { date: string; title: string; price: number; refunded: boolean }[];
}>();
const locale = computed(() => usePage().props.locale as Locale);
const pct = (bps: number) => decimal(bps / 100);
const busy = ref(false);
const withdraw = async () =>
    (await ask(trans('finance.withdraw_ask', { sum: money(props.balance - (props.balance % 100), locale.value), card: `${trans(`finance.card.${props.card!.brand}`)} ···· ${props.card!.last4}` }))) &&
    router.post('/usta/moliya/yechish', {}, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
const AMOUNTS = [100_000, 300_000, 500_000, 1_000_000];
const topAmount = ref(AMOUNTS[1]);
const topup = (provider: 'payme' | 'click') => router.post('/usta/moliya/toldirish', { amount: topAmount.value, provider }, { preserveScroll: true });
const choose = async (p: Plan) =>
    (await ask(trans(p.price ? 'finance.plan_ask' : 'finance.plan_ask_free', { plan: trans(`plan.${p.code}`), sum: money(p.price, locale.value) }))) &&
    router.put('/usta/moliya/tarif', { plan: p.code }, { preserveScroll: true });
const editing = ref(!props.account.bank);
const form = useForm({ account: '', mfo: props.account.mfo ?? '', bank: props.account.bank ?? '' });
const saveAccount = () => form.put('/usta/moliya/rekvizit', { preserveScroll: true, onSuccess: () => { form.reset('account'); editing.value = false; } });
const canWithdraw = computed(() => !!props.card && props.account.enabled && props.balance >= props.minPayout * 100);
const planText = (p: Plan) =>
    [
        p.quota ? trans('finance.plan_quota', { n: String(p.quota) }) : trans('finance.plan_unlimited'),
        p.leadDiscountBps ? trans('finance.plan_discount', { n: pct(p.leadDiscountBps) }) : trans('finance.plan_full_price'),
        trans('finance.plan_commission', { n: pct(p.commissionBps) }),
    ].join(' · ');
const BADGE = { paid: 'success', awaiting: 'warning', disputed: 'danger' } as const;
const errors = computed(() => usePage().props.errors as Record<string, string>);
</script>

<template>
    <Head :title="trans('seller.nav.finance')" />
    <SellerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4 max-lg:px-4 max-lg:pt-4 max-lg:pb-3">
            <div>
                <h1 class="text-[30px] max-lg:text-xl">{{ trans('seller.nav.finance') }}</h1>
                <p class="muted mt-1.5 text-[15px] max-lg:text-[13px]">{{ trans('finance.sub', { month: month }) }}</p>
            </div>
            <Button icon="wallet" :disabled="!canWithdraw" :loading="busy" @click="withdraw">{{ trans('finance.withdraw') }}</Button>
        </div>
        <p v-if="errors.amount" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger max-lg:mx-4" role="alert">{{ errors.amount }}</p>

        <div class="grid grid-cols-[repeat(auto-fit,minmax(210px,1fr))] gap-4 max-lg:px-4 max-lg:pb-3">
            <div class="card flex flex-col gap-1.5 border-accent bg-accent p-5 text-white">
                <span class="text-[13px] text-accent-50">{{ trans('finance.balance') }}</span>
                <b class="font-display text-[26px] font-extrabold">{{ group(balance) }}</b>
                <span class="text-[12.5px] text-accent-50">{{ card ? `${trans(`finance.card.${card.brand}`)} ···· ${card.last4}` : trans('finance.no_card') }}</span>
            </div>
            <div class="card flex flex-col gap-1.5 p-5">
                <span class="muted text-[13px]">{{ trans('finance.escrow') }}</span>
                <b class="font-display text-[26px] font-extrabold">{{ group(escrow.amount) }}</b>
                <span class="muted text-[12.5px]">{{ trans('finance.escrow_sub', { n: String(escrow.orders), d: String(escrow.disputes) }) }}</span>
            </div>
            <div class="card flex flex-col gap-1.5 p-5">
                <span class="muted text-[13px]">{{ trans('finance.paid', { month: month.split(' ')[0].toLowerCase() }) }}</span>
                <b class="font-display text-[26px] font-extrabold">{{ group(paid.amount) }}</b>
                <span class="muted text-[12.5px]">{{ paid.change === null ? '—' : trans('finance.vs_prev', { n: `${paid.change >= 0 ? '+' : '−'}${Math.abs(paid.change)}` }) }}</span>
            </div>
            <div class="card flex flex-col gap-1.5 p-5">
                <span class="muted text-[13px]">{{ trans('finance.leads') }}</span>
                <b class="font-display text-[26px] font-extrabold">{{ group(leads.spent) }}</b>
                <span class="muted text-[12.5px]">{{ trans('finance.leads_sub', { n: String(leads.count), w: String(leads.wins) }) }}</span>
            </div>
        </div>

        <section class="card flex flex-col gap-3 p-5 max-lg:mx-4 max-lg:mb-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-[19px]">{{ trans('finance.account.title') }}</h2>
                <Badge v-if="account.bank" :kind="account.enabled ? 'success' : 'warning'">{{ trans(account.enabled ? 'finance.account.enabled' : 'finance.account.waiting') }}</Badge>
            </div>
            <p v-if="inTransit" class="text-sm">{{ trans('finance.account.in_transit', { sum: money(inTransit, locale) }) }}</p>
            <div v-if="!editing" class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm break-words">{{ trans('finance.account.line', { account: `···· ${card?.last4}`, mfo: account.mfo!, bank: account.bank! }) }}</p>
                <Button variant="secondary" @click="editing = true">{{ trans('finance.account.change') }}</Button>
            </div>
            <form v-else class="flex flex-col gap-3" @submit.prevent="saveAccount">
                <div class="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] items-start gap-3">
                    <Input v-model="form.account" :label="trans('validation.attributes.account')" inputmode="numeric" maxlength="24" autocomplete="off" required :error="form.errors.account" />
                    <Input v-model="form.mfo" :label="trans('validation.attributes.mfo')" inputmode="numeric" maxlength="5" autocomplete="off" required :error="form.errors.mfo" />
                    <Input v-model="form.bank" :label="trans('validation.attributes.bank')" maxlength="80" required :error="form.errors.bank" />
                </div>
                <p class="muted text-[13px]">{{ trans('finance.account.hint') }}</p>
                <Button type="submit" class="self-start" :loading="form.processing">{{ trans('finance.account.save') }}</Button>
            </form>
        </section>

        <section class="card flex flex-col gap-3 p-5 max-lg:mx-4">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-[19px]">{{ trans('finance.topup.title') }}</h2>
                <span class="muted text-[13px]">{{ trans('finance.topup.balance', { sum: money(leadBalance, locale) }) }}</span>
            </div>
            <div class="flex flex-wrap gap-2">
                <Chip v-for="a in AMOUNTS" :key="a" :active="topAmount === a" @click="topAmount = a">{{ money(a * 100, locale) }}</Chip>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button variant="secondary" @click="topup('payme')">{{ trans('finance.topup.via', { provider: 'Payme' }) }}</Button>
                <Button variant="secondary" @click="topup('click')">{{ trans('finance.topup.via', { provider: 'Click' }) }}</Button>
            </div>
        </section>

        <div class="flex flex-wrap items-start gap-5 max-lg:px-4 max-lg:pb-4">
            <div class="card min-w-0 flex-[999_1_560px] overflow-x-auto px-6 py-[22px] max-lg:px-4">
                <h2 class="mb-3.5 text-[19px]">{{ trans('finance.transfers') }}</h2>
                <p v-if="!transfers.length" class="muted text-sm">{{ trans('finance.transfers_empty') }}</p>
                <table v-else class="t min-w-[640px]">
                    <thead>
                        <tr>
                            <th scope="col">{{ trans('finance.col_date') }}</th>
                            <th scope="col">{{ trans('finance.col_order') }}</th>
                            <th scope="col">{{ trans('finance.col_stage') }}</th>
                            <th scope="col" class="text-right">{{ trans('finance.col_sum') }}</th>
                            <th scope="col" class="text-right">{{ trans('finance.col_fee') }}</th>
                            <th scope="col">{{ trans('finance.col_status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(t, i) in transfers" :key="i">
                            <td class="muted whitespace-nowrap">{{ t.at }}</td>
                            <td class="font-semibold">#{{ t.number }}</td>
                            <td>{{ trans(`order.stage.${t.stage}`) }}</td>
                            <td class="text-right font-bold">{{ group(t.amount) }}</td>
                            <td class="muted text-right">−{{ group(t.fee) }}</td>
                            <td><Badge :kind="BADGE[t.status]">{{ trans(`finance.status.${t.status}`) }}</Badge></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex min-w-0 flex-[1_1_300px] flex-col gap-5">
                <div class="card flex flex-col gap-3 p-5">
                    <h2 class="text-[19px]">{{ trans('finance.plan') }}</h2>
                    <button
                        v-for="p in plans"
                        :key="p.code"
                        type="button"
                        class="flex flex-col gap-1.5 rounded-[14px] p-4 text-left"
                        :class="p.current ? 'border-2 border-accent bg-accent-50' : 'cursor-pointer border border-line hover:bg-sand-100'"
                        :disabled="p.current"
                        :aria-pressed="p.current"
                        @click="choose(p)"
                    >
                        <span class="flex w-full items-center justify-between">
                            <b class="font-display text-base font-bold">{{ trans(`plan.${p.code}`) }}</b>
                            <Badge v-if="p.current" kind="escrow">{{ trans('finance.plan_current') }}</Badge>
                        </span>
                        <b class="font-display text-xl font-extrabold">{{ group(p.price) }} <span class="muted font-sans text-[13px] font-medium">{{ trans('finance.per_month') }}</span></b>
                        <span class="muted text-[13px] leading-[1.4]">{{ planText(p) }}</span>
                    </button>
                    <span v-if="nextCharge" class="muted text-[12.5px]">{{ trans('finance.next_charge', { date: nextCharge.date, sum: money(nextCharge.amount, locale) }) }}</span>
                    <p v-if="errors.plan" class="text-[13px] text-danger" role="alert">{{ errors.plan }}</p>
                </div>

                <div class="card p-5">
                    <h2 class="mb-3 text-[19px]">{{ trans('finance.lead_payments') }}</h2>
                    <p v-if="!leadRows.length" class="muted text-sm">{{ trans('finance.leads_empty') }}</p>
                    <table v-else class="t">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('finance.col_date') }}</th>
                                <th scope="col">{{ trans('finance.col_request') }}</th>
                                <th scope="col" class="text-right">{{ trans('finance.col_lead') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(l, i) in leadRows" :key="i">
                                <td class="muted whitespace-nowrap">{{ l.date }}</td>
                                <td>{{ l.title }}</td>
                                <td class="text-right font-semibold">{{ group(l.price) }}<span v-if="l.refunded" class="block text-[12px] text-success">{{ trans('finance.lead_refunded') }}</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </SellerLayout>
</template>
