<script setup lang="ts">
// Admin — buyurtma kartasi (faqat o‘qish): taraflar, bosqichlar, pul, nizolar, dalolatnoma, yozishma.
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import MeasurementCard from '@/components/order/MeasurementCard.vue';
import WarrantyPanel from '@/components/order/WarrantyPanel.vue';
import Badge from '@/components/ui/Badge.vue';
import EscrowCard from '@/components/ui/EscrowCard.vue';
import Select from '@/components/ui/Select.vue';
import Input from '@/components/ui/Input.vue';
import { ask } from '@/lib/confirm';
import { money, type Locale } from '@/lib/format';
import type { OrderView } from '@/types/order';

const props = defineProps<{
    order: OrderView;
    buyer: { id: number; name: string; phone: string };
    sellerUserId: number;
    measurerId: number | null;
    measureDate: string;
    measurers: { value: number; label: string }[]; // faqat o‘lchash bosqichida
    canRemeasure: boolean;
    payments: { id: number; provider: string; status: string; amount: number; stages: string[] | null; date: string; error: string | null }[];
    refunds: { id: number; status: string; amount: number; date: string; error: string | null }[];
    disputes: { id: number; number: string; open: boolean; date: string; text: string | null }[];
    chatCount: number;
    chat: { id: number; name: string | null; at: string; text: string | null; photo: string | null }[] | null;
}>();
const locale = computed(() => usePage().props.locale as Locale);
const sum = (t: number | null) => (t ? money(t, locale.value) : '—');
const errors = computed(() => Object.entries(usePage().props.errors as Record<string, string>).filter(([k]) => !['date', 'reason'].includes(k)).map(([, v]) => v));
const base = `/admin/buyurtmalar/${props.order.id}`;
const assign = useForm({ measurer_id: props.measurerId ?? ('' as number | '') });
const redo = useForm({ date: '', reason: '' });
const remeasure = async () => {
    if (await ask(trans('admin.order.remeasure_ask'))) redo.post(`${base}/qayta-olchash`, { preserveScroll: true, onSuccess: () => redo.reset() });
};
// Shaxsiy yozishma: ochilgani audit jurnaliga tushadi, shuning uchun avval ogohlantiramiz
const openChat = async () => {
    if (await ask(trans('admin.order.chat_ask'))) router.get(`/admin/buyurtmalar/${props.order.id}`, { chat: 1 }, { preserveScroll: true });
};
</script>

<template>
    <Head :title="trans('order.title', { number: order.number })" />
    <AdminLayout>
        <Link href="/admin/buyurtmalar" class="self-start text-sm font-semibold">← {{ trans('admin.nav.orders') }}</Link>
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-[34px] max-lg:text-[28px]">#{{ order.number }}</h1>
            <Badge kind="status" :status="order.status" />
            <Badge v-if="order.isLate" kind="danger">{{ trans('track.late') }}</Badge>
        </div>
        <p class="muted text-[15px]">{{ [order.type, order.dims, order.material, order.address, trans('track.started', { date: order.startedAt })].filter(Boolean).join(' · ') }}</p>

        <p v-for="e in errors" :key="e" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ e }}</p>

        <div class="grid gap-4 md:grid-cols-2">
            <section class="card flex flex-col gap-1.5 p-[18px]">
                <h2 class="sec">{{ trans('admin.order.buyer') }}</h2>
                <Link :href="`/admin/foydalanuvchilar/${buyer.id}`" class="font-semibold">{{ buyer.name }}</Link>
                <span class="muted text-sm">{{ buyer.phone }}</span>
            </section>
            <section class="card flex flex-col gap-1.5 p-[18px]">
                <h2 class="sec">{{ trans('admin.order.seller') }}</h2>
                <Link :href="`/admin/foydalanuvchilar/${sellerUserId}`" class="font-semibold">{{ order.master.name }}</Link>
                <span class="muted text-sm">{{ order.master.phone }}</span>
            </section>
        </div>

        <EscrowCard :escrow="order.escrow.escrow" :breakdown="order.escrow" list />

        <section class="card overflow-x-auto p-[22px]">
            <h2 class="mb-3 text-lg">{{ trans('track.stages') }}</h2>
            <table class="t min-w-[560px]">
                <thead>
                    <tr>
                        <th scope="col">{{ trans('admin.order.stage') }}</th>
                        <th scope="col">{{ trans('admin.orders.status') }}</th>
                        <th scope="col">{{ trans('track.col.date') }}</th>
                        <th scope="col">{{ trans('admin.order.evidence') }}</th>
                        <th scope="col" class="text-right">{{ trans('track.col.amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in order.stages" :key="s.code">
                        <td>{{ trans(`order.stage.${s.code}`) }}</td>
                        <td>{{ trans(`admin.stage_status.${s.status}`) }}</td>
                        <td class="muted">{{ s.done ?? s.due ?? '—' }}</td>
                        <td>
                            <a v-for="(url, i) in s.photos" :key="url" :href="url" target="_blank" rel="noopener" class="mr-2 text-[13px] font-semibold">{{ trans('seller.orders.photo_n', { n: String(i + 1) }) }}</a>
                            <a v-for="a in s.acts" :key="a.url" :href="a.url" target="_blank" rel="noopener" class="mr-2 text-[13px] font-semibold">{{ a.name ?? trans('seller.orders.act') }}</a>
                        </td>
                        <td class="text-right">{{ sum(s.amount) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section v-if="measurers.length || order.status === 'measuring'" class="card flex flex-col gap-3 p-[22px]">
            <h2 class="text-lg">{{ trans('admin.order.measurer') }}</h2>
            <p class="text-sm" :class="order.measurer ? 'muted' : 'text-danger'">{{ order.measurer ?? trans('admin.order.measurer_none') }} · {{ measureDate }}</p>
            <form v-if="measurers.length" class="flex flex-wrap items-end gap-3" @submit.prevent="assign.post(`${base}/olchovchi`, { preserveScroll: true })">
                <Select v-model="assign.measurer_id" class="flex-[0_1_320px]" :label="trans('admin.order.measurer_pick')" :options="measurers" />
                <button type="submit" class="btn btn-s" :disabled="assign.processing || !assign.measurer_id || assign.measurer_id === measurerId">{{ trans('admin.order.measurer_save') }}</button>
            </form>
        </section>
        <form v-if="canRemeasure" class="card flex flex-col gap-3 p-[22px]" @submit.prevent="remeasure">
            <h2 class="text-lg">{{ trans('admin.order.remeasure') }}</h2>
            <p class="muted text-sm">{{ trans('admin.order.remeasure_hint') }}</p>
            <div class="flex flex-wrap items-start gap-3">
                <Input v-model="redo.date" type="date" required :label="trans('admin.order.remeasure_date')" :error="redo.errors.date" />
                <div class="flex-[1_1_260px]"><Input v-model="redo.reason" :label="trans('admin.order.remeasure_reason')" required minlength="5" maxlength="300" :error="redo.errors.reason" /></div>
                <button type="submit" class="btn btn-s sm:mt-[25px]" :disabled="redo.processing">{{ trans('admin.order.remeasure') }}</button>
            </div>
        </form>

        <section v-if="order.measurement" class="card p-[22px]"><MeasurementCard :m="order.measurement" :measurer="order.measurer" /></section>

        <section class="card flex flex-col gap-2.5 p-[22px]">
            <h2 class="text-lg">{{ trans('admin.order.money') }}</h2>
            <p v-if="!payments.length && !refunds.length" class="muted text-sm">{{ trans('admin.order.no_money') }}</p>
            <div v-for="p in payments" :key="`p${p.id}`" class="flex flex-wrap justify-between gap-2 text-sm">
                <span>{{ trans(`payment.provider.${p.provider}`) }} · {{ (p.stages ?? []).map((c) => trans(`order.stage.${c}`)).join(', ') }} <span class="muted">· {{ p.date }}</span><span v-if="p.error" class="block text-[13px] text-danger">{{ p.error }}</span></span>
                <span>{{ trans(`admin.payment_status.${p.status}`) }} · <b>{{ sum(p.amount) }}</b></span>
            </div>
            <div v-for="r in refunds" :key="`r${r.id}`" class="flex flex-wrap justify-between gap-2 text-sm">
                <span>{{ trans('admin.order.refund') }} <span class="muted">· {{ r.date }}</span><span v-if="r.error" class="block text-[13px] text-danger">{{ r.error }}</span></span>
                <span>{{ trans(`admin.refunds.status.${r.status}`) }} · <b>{{ sum(r.amount) }}</b></span>
            </div>
        </section>

        <section v-if="disputes.length" class="card flex flex-col gap-2.5 p-[22px]">
            <h2 class="text-lg">{{ trans('admin.nav.disputes') }}</h2>
            <p v-for="d in disputes" :key="d.id" class="text-sm leading-normal">
                <Link v-if="d.open" :href="`/admin/nizolar?nizo=${d.id}`" class="font-semibold">{{ d.number }}</Link><b v-else>{{ d.number }}</b>
                <span class="muted"> · {{ d.date }}</span> — {{ d.text }}
            </p>
        </section>

        <section v-if="order.warranty.claims.length" class="card flex flex-col gap-2.5 p-[22px]">
            <h2 class="text-lg">{{ trans('support.topic.warranty') }}</h2>
            <WarrantyPanel :order-id="order.id" :warranty="order.warranty" />
        </section>

        <section class="card flex flex-col gap-2 p-[22px]">
            <h2 class="text-lg">{{ trans('track.history') }}</h2>
            <p v-for="(h, i) in order.history" :key="i" class="flex justify-between gap-3 text-sm"><span><span class="muted">{{ h.at }}</span> · {{ h.text }}</span><b v-if="h.amount" class="shrink-0">{{ sum(h.amount) }}</b></p>
        </section>

        <section class="card flex flex-col gap-2 p-[22px]">
            <h2 class="text-lg">{{ trans('admin.order.chat', { n: String(chatCount) }) }}</h2>
            <template v-if="chat">
                <p v-for="m in chat" :key="m.id" class="text-sm leading-normal"><b>{{ m.name }}</b> <span class="muted">· {{ m.at }}</span> — {{ m.text }} <a v-if="m.photo" :href="m.photo" target="_blank" rel="noopener" class="font-semibold">{{ trans('seller.orders.photo') }}</a></p>
            </template>
            <button v-else-if="chatCount" type="button" class="btn btn-s h-11 self-start" @click="openChat">{{ trans('admin.order.chat_open') }}</button>
        </section>
    </AdminLayout>
</template>
