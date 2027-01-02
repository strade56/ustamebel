<script setup lang="ts">
// Admin — nizolar: ochiq nizolar ro‘yxati, dalillar, qaror (to‘liq / qisman / chiqarish / asossiz), uzaytirish.
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import MeasurementCard from '@/components/order/MeasurementCard.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Input from '@/components/ui/Input.vue';
import { money, type Locale } from '@/lib/format';
import { ask as askConfirm } from '@/lib/confirm';
import type { Measurement } from '@/types/order';

interface Row { id: number; number: string; status: string; hours: number; late: boolean; order: string; type: string; seller: string; frozen: number; second: boolean; waiting: string | null; appealed: boolean }
interface FileRef { name: string; url: string; image: boolean }
interface Detail {
    id: number; number: string; stage: string; order: { id: number; number: string; type: string; total: number }; buyer: string; seller: string; openedAt: string;
    frozen: number; paidOut: number; hours: number; extended: boolean; reasons: string[]; description: string; buyerFiles: FileRef[]; sellerReply: string | null; sellerFiles: FileRef[];
    needsSecond: boolean; proposal: { mine: boolean; by: string | null; decision: string; refund: number; justification: string } | null;
    ruling: { by: string | null; decision: string; refund: number; justification: string; mine: boolean; until: string | null } | null;
    appeal: { seller: boolean; body: string } | null;
    chat: { mine: boolean; name: string; day: string; text: string | null }[]; chatCount: number; measurement: Measurement | null;
}
const props = defineProps<{ rows: Row[]; frozenTotal: number; selected: Detail | null }>();
const locale = computed(() => usePage().props.locale as Locale);

const form = useForm({ decision: 'full_refund', buyer_som: '' as string | number, justification: '' });
const frozenSom = computed(() => Math.floor((props.selected?.frozen ?? 0) / 100));
const buyerSom = computed(() => Number(form.buyer_som) || 0);
const sellerSom = computed(() => Math.max(0, frozenSom.value - buyerSom.value));
const errors = computed(() => Object.entries(form.errors).filter(([k]) => k !== 'justification').map(([, v]) => v));
const hoursText = (h: number, late: boolean) => (late ? trans('verify.sla_late') : trans('dispute.admin.hours', { n: String(h) }));
const go = (id: number) => router.get('/admin/nizolar', { nizo: id }, { preserveScroll: true, preserveState: false });
// Birinchi qaror 48 soat kutadi, shikoyatdan keyingisi darhol bajariladi va qaytmaydi
const effect = () => trans(props.selected?.appeal ? 'dispute.admin.final_note' : 'dispute.admin.appeal_note');
// Pul qarori: kim qancha olishini ko‘rsatib tasdiq so‘raymiz
const submit = async () => {
    if (!props.selected) return;
    // Asos yoki summa noto‘g‘ri bo‘lsa tasdiq so‘ramaymiz: server xatoni ko‘rsatadi
    const bad = form.justification.trim().length < 10 || (form.decision === 'partial' && (buyerSom.value < 1 || buyerSom.value >= frozenSom.value));
    if (bad) return void form.post(`/admin/nizolar/${props.selected.id}/qaror`, { preserveScroll: true });
    const buyer = form.decision === 'full_refund' ? frozenSom.value : form.decision === 'release' ? 0 : buyerSom.value;
    const question = form.decision === 'rejected' ? trans('dispute.admin.confirm_rejected') : trans('dispute.admin.confirm', { buyer: money(buyer * 100, locale.value), seller: money((frozenSom.value - buyer) * 100, locale.value) });
    // Boshqa xodimning taklifi bilan bir xil qaror — bu ikkinchi tasdiqning o‘zi (DisputeService::resolve)
    const p = props.selected.proposal;
    const confirms = p && !p.mine && p.decision === form.decision && p.refund === (form.decision === 'full_refund' ? props.selected.frozen : buyer * 100);
    const second = props.selected.needsSecond && !confirms && form.decision !== 'rejected' ? `${trans('dispute.admin.second_note')} ` : '';
    if (await askConfirm(`${second}${effect()} ${question}`)) form.post(`/admin/nizolar/${props.selected.id}/qaror`, { preserveScroll: true });
};
// Ikkinchi xodim aynan taklif qilingan qarorni yuboradi: shu orada taklif o‘zgargan bo‘lsa server uni bajarmaydi
const approve = async () => {
    const p = props.selected?.proposal;
    if (!props.selected || !p) return;
    if (await askConfirm(`${effect()} ${trans('dispute.admin.confirm', { buyer: money(p.refund, locale.value), seller: money(props.selected.frozen - p.refund, locale.value) })}`))
        router.post(`/admin/nizolar/${props.selected.id}/qaror`, { decision: p.decision, buyer_som: p.decision === 'partial' ? p.refund / 100 : null, justification: p.justification }, { preserveScroll: true, onError: (e) => form.setError(e as Record<string, string>) });
};
const extend = () => props.selected && router.post(`/admin/nizolar/${props.selected.id}/uzaytirish`, {}, { preserveScroll: true });
const openChat = async () => {
    if (props.selected && (await askConfirm(trans('admin.order.chat_ask')))) router.get(`/admin/buyurtmalar/${props.selected.order.id}`, { chat: 1 });
};
const DECISIONS = ['full_refund', 'partial', 'release', 'rejected'] as const;
</script>

<template>
    <Head :title="trans('dispute.admin.title')" />
    <AdminLayout>
        <div class="flex flex-col gap-1">
            <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('dispute.admin.title') }}</h1>
            <p class="muted text-[15px]">{{ trans('dispute.admin.subtitle', { n: String(rows.length), sum: money(frozenTotal, locale) }) }}</p>
        </div>

        <div class="flex flex-wrap items-start gap-5">
            <section class="flex min-w-0 max-w-[360px] flex-[1_1_280px] flex-col gap-2.5 max-lg:max-w-none">
                <button v-for="r in rows" :key="r.id" type="button" class="card flex cursor-pointer flex-col gap-1.5 p-3.5 text-left" :class="selected?.id === r.id && '!border-accent bg-accent-50'" @click="go(r.id)">
                    <div class="flex items-center justify-between gap-2">
                        <b class="text-sm">{{ r.number }}</b>
                        <span v-if="r.waiting" class="bdg bg-info-bg text-info">{{ trans('dispute.admin.waiting', { until: r.waiting }) }}</span>
                        <span v-else class="bdg" :class="r.late ? 'bg-danger-bg text-danger' : r.hours <= 12 ? 'bg-warning-tint text-walnut' : 'bg-sand-200 text-walnut'">{{ hoursText(r.hours, r.late) }}</span>
                    </div>
                    <span class="text-[13.5px]">{{ r.order }} · {{ r.type }}</span>
                    <span class="muted text-[13px]">{{ r.seller }} · {{ money(r.frozen, locale) }}</span>
                    <span v-if="r.appealed" class="text-[13px] font-semibold text-danger">{{ trans('dispute.admin.appealed') }}</span>
                    <span v-if="r.second" class="text-[13px] font-semibold text-warning">{{ trans('dispute.admin.second_wait') }}</span>
                </button>
                <div v-if="!rows.length" class="card flex"><EmptyState icon="check" :title="trans('dispute.admin.empty')" /></div>
            </section>

            <section v-if="selected" class="flex min-w-0 flex-[2_1_480px] flex-col gap-4">
                <div class="card flex flex-col gap-3 p-[22px]">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-xl">{{ trans('dispute.admin.heading', { number: selected.number, stage: trans(`order.stage.${selected.stage}`) }) }}</h2>
                            <p class="muted mt-1 text-[13.5px]"><Link :href="`/admin/buyurtmalar/${selected.order.id}`" class="font-semibold">{{ selected.order.type }} #{{ selected.order.number }}</Link> · {{ money(selected.order.total, locale) }}</p>
                            <p class="muted text-[13.5px]">{{ trans('dispute.admin.parties', { buyer: selected.buyer, seller: selected.seller, at: selected.openedAt }) }}</p>
                        </div>
                        <div class="rounded-btn bg-sand p-3 text-right">
                            <span class="muted text-xs">{{ trans('dispute.admin.frozen') }}</span>
                            <b class="block text-lg">{{ money(selected.frozen, locale) }}</b>
                        </div>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="card flex flex-col gap-2.5 p-[18px]">
                        <span class="sec">{{ trans('dispute.admin.buyer_side') }}</span>
                        <p class="text-sm leading-normal">{{ selected.description }}</p>
                        <div class="flex flex-wrap gap-1.5"><span v-for="r in selected.reasons" :key="r" class="bdg bg-sand-200 text-walnut">{{ trans(`dispute.reason.${r}`) }}</span></div>
                        <div class="flex flex-wrap gap-2"><a v-for="f in selected.buyerFiles" :key="f.url" :href="f.url" target="_blank" class="text-[13px] font-semibold">{{ f.name }}</a></div>
                    </div>
                    <div class="card flex flex-col gap-2.5 p-[18px]">
                        <span class="sec">{{ trans('dispute.admin.seller_side') }}</span>
                        <p v-if="selected.sellerReply" class="text-sm leading-normal">{{ selected.sellerReply }}</p>
                        <p v-else class="muted text-sm">{{ trans('dispute.admin.no_reply') }}</p>
                        <div class="flex flex-wrap gap-2"><a v-for="f in selected.sellerFiles" :key="f.url" :href="f.url" target="_blank" class="text-[13px] font-semibold">{{ f.name }}</a></div>
                    </div>
                </div>

                <div v-if="selected.measurement" class="card p-[18px]"><MeasurementCard :m="selected.measurement" /></div>

                <div v-if="selected.chat.length" class="card flex flex-col gap-2 p-[18px]">
                    <span class="sec">{{ trans('dispute.admin.chat', { n: String(selected.chat.length), total: String(selected.chatCount) }) }}</span>
                    <p v-for="(m, i) in selected.chat" :key="i" class="text-sm leading-normal"><b>{{ m.name }}</b> <span class="muted">· {{ m.day }}</span> — {{ m.text }}</p>
                    <button v-if="selected.chatCount > selected.chat.length" type="button" class="btn btn-s h-11 self-start" @click="openChat">{{ trans('admin.order.chat_open') }}</button>
                </div>

                <section v-if="selected.appeal" class="card flex flex-col gap-2 border-2 border-danger bg-danger-tint-2 p-[22px]">
                    <h3 class="text-base">{{ trans(selected.appeal.seller ? 'dispute.admin.appeal_seller' : 'dispute.admin.appeal_buyer') }}</h3>
                    <p class="text-sm break-words whitespace-pre-line">{{ selected.appeal.body }}</p>
                </section>

                <section v-if="selected.ruling" class="card flex flex-col gap-2.5 p-[22px]">
                    <h3 class="text-base">{{ trans('dispute.admin.ruling_title', { name: selected.ruling.by ?? '—' }) }}</h3>
                    <p class="text-sm"><b>{{ trans(`dispute.admin.d.${selected.ruling.decision}`) }}</b><template v-if="selected.ruling.decision !== 'rejected'"> · {{ trans('dispute.admin.second_sums', { buyer: money(selected.ruling.refund, locale), seller: money(selected.frozen - selected.ruling.refund, locale) }) }}</template></p>
                    <p class="text-sm break-words whitespace-pre-line">{{ selected.ruling.justification }}</p>
                    <p v-if="selected.ruling.until" class="text-[13px] font-semibold text-info">{{ trans('dispute.admin.ruling_until', { until: selected.ruling.until }) }}</p>
                    <p v-else-if="selected.ruling.mine" class="text-[13px] font-semibold text-warning">{{ trans('dispute.error.same_staff') }}</p>
                </section>

                <section v-if="selected.proposal" class="card flex flex-col gap-2.5 border-2 border-warning-bar bg-warning-tint p-[22px]">
                    <h3 class="text-base">{{ trans('dispute.admin.second_title', { name: selected.proposal.by ?? '—' }) }}</h3>
                    <p class="text-sm"><b>{{ trans(`dispute.admin.d.${selected.proposal.decision}`) }}</b> · {{ trans('dispute.admin.second_sums', { buyer: money(selected.proposal.refund, locale), seller: money(selected.frozen - selected.proposal.refund, locale) }) }}</p>
                    <p class="text-sm break-words whitespace-pre-line">{{ selected.proposal.justification }}</p>
                    <p v-if="selected.proposal.mine" class="muted text-[13px]">{{ trans('dispute.admin.second_mine') }}</p>
                    <button v-else type="button" class="btn btn-p self-start" @click="approve">{{ trans('dispute.admin.second_approve') }}</button>
                </section>

                <form v-if="!selected.ruling || (!selected.ruling.until && !selected.ruling.mine)" class="card flex flex-col gap-3.5 p-[22px]" @submit.prevent="submit">
                    <span class="sec">{{ trans('dispute.admin.decision') }}</span>
                    <p v-if="selected.needsSecond" class="muted text-[13px]">{{ trans('dispute.admin.second_note') }}</p>
                    <label v-for="d in DECISIONS" :key="d" class="flex cursor-pointer items-start gap-3 rounded-btn border p-3.5" :class="form.decision === d ? 'border-accent bg-accent-50' : 'border-line'">
                        <input v-model="form.decision" type="radio" name="decision" :value="d" class="mt-1 size-[18px] accent-accent" />
                        <span class="flex flex-1 flex-col gap-1">
                            <b class="text-[15px]">{{ trans(`dispute.admin.d.${d}`) }}</b>
                            <span class="muted text-[13px]">{{ trans(`dispute.admin.d.${d}_sub`, { sum: money(selected.frozen, locale) }) }}</span>
                            <span v-if="d === 'full_refund' && selected.paidOut" class="text-[13px] font-semibold text-warning">{{ trans('dispute.admin.paid_out', { sum: money(selected.paidOut, locale) }) }}</span>
                            <span v-if="d === 'partial' && form.decision === 'partial'" class="mt-1.5 grid grid-cols-2 gap-2">
                                <span class="flex flex-col gap-1"><span class="lbl">{{ trans('dispute.admin.to_buyer') }}</span><input v-model="form.buyer_som" type="number" min="1" :max="frozenSom - 1" class="inp" /></span>
                                <span class="flex flex-col gap-1"><span class="lbl">{{ trans('dispute.admin.to_seller') }}</span><input :value="sellerSom" readonly class="inp bg-sand" tabindex="-1" /></span>
                            </span>
                        </span>
                    </label>
                    <Input id="just" v-model="form.justification" :label="trans('dispute.admin.justification')" rows="4" maxlength="2000" :error="form.errors.justification" />
                    <p v-for="e in errors" :key="e" role="alert" class="text-[13px] text-danger">{{ e }}</p>
                    <div class="flex flex-wrap gap-2.5">
                        <button type="submit" class="btn btn-p" :disabled="form.processing">{{ trans('dispute.admin.submit') }}</button>
                        <button type="button" class="btn btn-s" :disabled="selected.extended" @click="extend">{{ trans('dispute.admin.extend') }}</button>
                    </div>
                </form>
            </section>
        </div>
    </AdminLayout>
</template>
