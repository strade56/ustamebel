<script setup lang="ts">
// Buyurtmalar-kanban: ustunlar, kartalar va tanlangan buyurtmada "Bosqichni yopish" (foto + dalolatnoma).
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import CancelPanel from '@/components/order/CancelPanel.vue';
import MeasurementCard from '@/components/order/MeasurementCard.vue';
import SellerLayout from '@/components/SellerLayout.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import { ask } from '@/lib/confirm';
import { decimal, group, money, parseSom, type Locale } from '@/lib/format';
import { shrink } from '@/lib/image';
import type { Measurement, OrderCancel } from '@/types/order';

interface Card {
    id: number;
    number: string;
    status: string;
    type: string;
    doors: number | null;
    buyer: string;
    district: string;
    total: number;
    escrow: number;
    done: number;
    steps: number;
    due: string | null;
    slot: string | null;
    daysLeft: number | null;
    late: boolean;
    estimateDraft: boolean;
}
interface Detail extends Card {
    phone: string;
    stageStatus: string | null;
    canSubmit: boolean;
    photos: number;
    payout: number;
    commissionPct: string;
    canRevise: boolean;
    proposed: number | null;
    revisionDeclined: boolean;
    canIcan: boolean;
    icanSent: boolean;
    minPhotos: number;
    measurement: Measurement | null;
    cancel: OrderCancel | null;
}

const props = defineProps<{ columns: { key: string; items: Card[] }[]; total: number; claims: { id: number; order: number; number: string; due: string }[]; escrowTotal: number; selected: Detail | null }>();
const locale = computed(() => usePage().props.locale as Locale);
const orderError = computed(() => (usePage().props.errors as Record<string, string>).order);

// Preview: 5 ta ustun; nizodagilar alohida (faqat bo‘lsa)
const DOT: Record<string, string> = { measuring: 'bg-star', estimate_approval: 'bg-info', production: 'bg-accent', installation: 'bg-walnut', acceptance: 'bg-success', disputed: 'bg-danger' };
const colName = (k: string) => trans(k === 'disputed' ? 'order.status.disputed' : k === 'measuring' ? 'order.stage.measurement' : k === 'estimate_approval' ? 'order.stage.estimate' : `order.stage.${k}`);

const view = ref<'kanban' | 'list'>('kanban');
const title = (c: Card) => (c.doors ? trans('seller.orders.title_doors', { type: c.type, n: String(c.doors) }) : c.type);
const hint = (c: Card) => {
    if (c.status === 'measuring') return [c.due, c.slot?.replace('-', '–')].filter(Boolean).join(' · ');
    if (c.status === 'estimate_approval') return trans(c.estimateDraft ? 'seller.orders.hint_estimate_draft' : 'seller.orders.hint_estimate');
    if (c.status === 'acceptance') return trans('seller.orders.hint_acceptance');
    if (c.status === 'disputed') return trans('seller.orders.hint_dispute');
    return c.late ? trans('seller.orders.hint_late', { date: c.due ?? '' }) : trans('seller.orders.hint_days', { date: c.due ?? '', n: String(c.daysLeft ?? 0) });
};
// Tor ekranda panel kanban ostida ochiladi: ko‘rinmasa, unga suriladi va fokus beriladi (UX-110)
const panel = ref<HTMLElement | null>(null);
const reveal = async () => {
    await nextTick();
    if (!panel.value || panel.value.getBoundingClientRect().top < window.innerHeight / 2) return;
    panel.value.scrollIntoView({ block: 'start' });
    panel.value.focus({ preventScroll: true });
};
const open = (id: number) => router.get('/usta/buyurtmalar', { buyurtma: id }, { preserveScroll: true, preserveState: true, only: ['selected'], onSuccess: reveal });
const close = () => router.get('/usta/buyurtmalar', {}, { preserveScroll: true });

const stageName = computed(() => (props.selected ? colName(props.selected.status) : ''));

// Bosqichni yopish formasi
const form = useForm<{ photos: File[]; act: File | null; note: string }>({ photos: [], act: null, note: '' });
const previews = computed(() => form.photos.map((f) => URL.createObjectURL(f)));
onBeforeUnmount(() => previews.value.forEach((u) => URL.revokeObjectURL(u)));
const pickPhotos = async (e: Event) => {
    const files = await Promise.all(Array.from((e.target as HTMLInputElement).files ?? []).map(shrink));
    form.photos = [...form.photos, ...files].slice(0, 12);
};
const pickAct = (e: Event) => (form.act = (e.target as HTMLInputElement).files?.[0] ?? null);
const errors = computed(() => Object.entries(form.errors).map(([, v]) => v));
const submit = () => selectedId.value && form.post(`/usta/buyurtmalar/${selectedId.value}/yopish`, { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset() });
const selectedId = computed(() => props.selected?.id);
// Summa bo‘shliqlar bilan ko‘rinadi va yuborishdan oldin tasdiqlanadi (NEW-017)
const priceText = (f: { price: number | null }) =>
    computed({ get: () => (f.price ? group(f.price * 100) : ''), set: (v: string) => (f.price = parseSom(v)) });
const confirmPrice = async (price: number | null) => !price || (await ask(trans('seller.orders.confirm_price', { sum: money(price * 100, locale.value) })));
const revision = useForm<{ price: number | null }>({ price: null });
const revisionText = priceText(revision);
const revisionError = computed(() => Object.values(revision.errors)[0]);
const revise = async () => (await confirmPrice(revision.price)) && revision.post(`/usta/buyurtmalar/${selectedId.value}/narx`, { preserveScroll: true, onSuccess: () => revision.reset() });
// O‘lchovdan keyingi smeta: kelishilgan narx oldindan yozilgan, usta o‘zgartirishi mumkin
const estimate = useForm<{ price: number | null; note: string }>({ price: null, note: '' });
watch(selectedId, () => ((estimate.price = props.selected ? Math.floor(props.selected.total / 100) : null), (estimate.note = '')), { immediate: true });
const estimateError = computed(() => Object.values(estimate.errors)[0]);
const estimateText = priceText(estimate);
const sendEstimate = async () => (await confirmPrice(estimate.price)) && estimate.post(`/usta/buyurtmalar/${selectedId.value}/smeta`, { preserveScroll: true });
const ican = () => router.post(`/usta/buyurtmalar/${selectedId.value}/ican`, {}, { preserveScroll: true });
const kb = (n: number) => trans('unit.kb', { n: String(Math.max(1, Math.round(n / 1024))) });
</script>

<template>
    <Head :title="trans('seller.orders.title')" />
    <SellerLayout>
        <div class="flex flex-wrap items-end justify-between gap-4 max-lg:px-4 max-lg:pt-4 max-lg:pb-3">
            <div>
                <h1 class="text-[30px] max-lg:text-xl">{{ trans('seller.orders.title') }}</h1>
                <p class="muted mt-1.5 text-[15px] max-lg:text-[13px]">{{ trans('seller.orders.sub', { n: String(total), sum: money(escrowTotal, locale) }) }}</p>
            </div>
            <div class="flex gap-1 rounded-[12px] border border-line bg-white p-1" role="group" :aria-label="trans('seller.orders.view')">
                <button type="button" class="btn btn-sm" :class="view === 'kanban' ? 'bg-accent text-white' : 'bg-transparent text-ink'" :aria-pressed="view === 'kanban'" @click="view = 'kanban'">
                    <Icon name="box" :size="16" />{{ trans('seller.orders.kanban') }}
                </button>
                <button type="button" class="btn btn-sm" :class="view === 'list' ? 'bg-accent text-white' : 'bg-transparent text-ink'" :aria-pressed="view === 'list'" @click="view = 'list'">
                    <Icon name="list" :size="16" />{{ trans('seller.orders.list') }}
                </button>
            </div>
        </div>

        <Link v-for="c in claims" :key="c.id" :href="`/buyurtma/${c.order}`" class="flex items-center gap-2.5 rounded-btn bg-warning-bg px-3.5 py-3 text-[13.5px] font-semibold text-warning no-underline max-lg:mx-4 max-lg:mb-2">
            <Icon name="shield" :size="18" />{{ trans('warranty.waiting', { number: c.number, date: c.due }) }}
        </Link>

        <div v-if="!total" class="card max-lg:mx-4"><EmptyState :title="trans('seller.orders.empty_title')" :text="trans('seller.orders.empty_text')" /></div>

        <div v-else class="flex flex-wrap items-start gap-5 max-lg:px-4 max-lg:py-3">
            <!-- Kanban -->
            <div v-if="view === 'kanban'" class="min-w-0 flex-[999_1_520px] overflow-x-auto pb-2">
                <div class="flex w-max gap-3.5">
                    <section v-for="col in columns" :key="col.key" class="flex w-[236px] flex-none flex-col gap-2.5" :aria-label="colName(col.key)">
                        <div class="flex items-center gap-2 px-1">
                            <span class="size-2 rounded-full" :class="DOT[col.key]" />
                            <b class="text-sm">{{ colName(col.key) }}</b>
                            <span class="muted text-[13px]">{{ col.items.length }}</span>
                        </div>
                        <div class="flex min-h-[420px] flex-col gap-2 rounded-[14px] bg-sand-300 p-2">
                            <button
                                v-for="c in col.items"
                                :key="c.id"
                                type="button"
                                class="card flex cursor-pointer flex-col gap-2 p-3.5 text-left"
                                :class="selected?.id === c.id && 'border-2 border-accent shadow-[0_6px_18px_rgba(31,93,76,.12)]'"
                                :aria-pressed="selected?.id === c.id"
                                @click="open(c.id)"
                            >
                                <span class="flex w-full justify-between">
                                    <span class="muted text-xs font-semibold">#{{ c.number }}</span>
                                    <Badge v-if="c.escrow > 0" kind="escrow" class="h-5 px-[7px] text-[11px]">{{ trans('seller.orders.escrow_badge') }}</Badge>
                                </span>
                                <b class="text-[14.5px]">{{ title(c) }}</b>
                                <span class="muted text-[12.5px]">{{ c.buyer }} · {{ c.district }}</span>
                                <span class="flex w-full gap-[3px]" aria-hidden="true">
                                    <span v-for="n in c.steps" :key="n" class="h-1 flex-1 rounded-sm" :class="n <= c.done ? 'bg-accent' : 'bg-line-track'" />
                                </span>
                                <span class="flex w-full justify-between gap-2 text-[12.5px]">
                                    <b>{{ group(c.total) }}</b>
                                    <span class="text-right font-semibold" :class="c.late || c.status === 'disputed' ? 'text-danger' : 'text-warning'">{{ hint(c) }}</span>
                                </span>
                            </button>
                        </div>
                    </section>
                </div>
            </div>

            <!-- Ro‘yxat -->
            <div v-else class="card min-w-0 flex-[999_1_520px] overflow-x-auto">
                <table class="t min-w-[560px]">
                    <thead>
                        <tr>
                            <th scope="col">{{ trans('seller.orders.col_order') }}</th>
                            <th scope="col">{{ trans('seller.orders.col_stage') }}</th>
                            <th scope="col" class="text-right">{{ trans('seller.orders.col_sum') }}</th>
                            <th scope="col">{{ trans('seller.orders.col_next') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="col in columns" :key="col.key">
                            <tr v-for="c in col.items" :key="c.id" class="cursor-pointer" tabindex="0" :class="selected?.id === c.id && 'bg-accent-50'" @click="open(c.id)" @keydown.enter.self="open(c.id)" @keydown.space.self.prevent="open(c.id)">
                                <td><b>#{{ c.number }}</b><br /><span class="muted text-[13px]">{{ title(c) }} · {{ c.buyer }}</span></td>
                                <td>{{ colName(col.key) }}</td>
                                <td class="text-right font-bold">{{ group(c.total) }}</td>
                                <td :class="c.late ? 'text-danger' : 'text-warning'">{{ hint(c) }}</td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- Tanlangan buyurtma -->
            <aside v-if="selected" ref="panel" tabindex="-1" class="card flex scroll-mt-4 min-w-0 max-w-[420px] flex-[1_1_360px] flex-col gap-4 p-[22px] max-lg:max-w-none" :aria-label="`#${selected.number}`">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="muted text-[12.5px] font-semibold">#{{ selected.number }} · {{ stageName }}</span>
                        <h2 class="mt-1 text-xl">{{ title(selected) }}</h2>
                        <p class="muted mt-1 text-[13.5px]">{{ selected.buyer }} · {{ selected.phone }}</p>
                        <Link :href="`/buyurtma/${selected.id}/chat`" class="mt-2 inline-flex items-center gap-1.5 text-[13.5px] font-semibold text-accent no-underline"><Icon name="chat" :size="16" />{{ trans('chat.open') }}</Link>
                    </div>
                    <button type="button" class="ib" :aria-label="trans('seller.orders.close_panel')" @click="close"><Icon name="close" /></button>
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <div class="rounded-btn bg-sand p-3">
                        <span class="muted text-xs">{{ trans('escrow.in_escrow') }}</span>
                        <p class="font-display text-[17px] font-extrabold">{{ group(selected.escrow) }}</p>
                    </div>
                    <div class="rounded-btn bg-sand p-3">
                        <span class="muted text-xs">{{ trans('seller.orders.due') }}</span>
                        <p class="font-display text-[17px] font-extrabold" :class="selected.late ? 'text-danger' : 'text-warning'">{{ selected.due ?? '—' }}</p>
                    </div>
                </div>

                <MeasurementCard v-if="selected.measurement" :m="selected.measurement" class="border-t border-line-soft pt-4" />

                <form v-if="selected.estimateDraft" class="flex flex-col gap-3 border-t border-line-soft pt-4" @submit.prevent="sendEstimate">
                    <b class="text-[15px]">{{ trans('seller.orders.estimate_title') }}</b>
                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans('seller.orders.estimate_price') }}</span>
                        <input v-model="estimateText" inputmode="numeric" autocomplete="off" class="inp" required @blur="($event.target as HTMLInputElement).value = estimateText" />
                        <span class="muted text-xs">{{ trans('seller.orders.estimate_price_hint') }}</span>
                    </label>
                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans('seller.orders.estimate_note') }}</span>
                        <textarea v-model="estimate.note" rows="3" maxlength="1000" class="inp h-[88px] resize-none py-2.5 text-sm" :placeholder="trans('seller.orders.estimate_note_ph')" />
                    </label>
                    <span v-if="estimateError" class="text-[13px] text-danger" role="alert">{{ estimateError }}</span>
                    <Button type="submit" block :loading="estimate.processing">{{ trans('seller.orders.estimate_btn') }}</Button>
                </form>

                <form v-if="selected.canRevise" class="flex flex-col gap-2 border-t border-line-soft pt-4" @submit.prevent="revise">
                    <b class="text-[15px]">{{ trans('seller.orders.revision_title') }}</b>
                    <p v-if="selected.proposed" class="text-[13px] text-warning" role="status">{{ trans('seller.orders.revision_pending', { sum: money(selected.proposed, locale) }) }}</p>
                    <p v-else-if="selected.revisionDeclined" class="text-[13px] text-danger" role="status">{{ trans('seller.orders.revision_declined') }}</p>
                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans('seller.orders.revision_price') }}</span>
                        <input v-model="revisionText" inputmode="numeric" autocomplete="off" class="inp" required @blur="($event.target as HTMLInputElement).value = revisionText" />
                    </label>
                    <span class="muted text-xs">{{ trans('seller.orders.revision_hint') }}</span>
                    <span v-if="revisionError" class="text-[13px] text-danger" role="alert">{{ revisionError }}</span>
                    <Button type="submit" variant="secondary" block :loading="revision.processing">{{ trans('seller.orders.revision_btn') }}</Button>
                </form>

                <Button v-if="selected.canIcan" variant="secondary" block icon="box" :disabled="selected.icanSent" @click="ican">
                    {{ trans(selected.icanSent ? 'seller.orders.ican_done' : 'seller.orders.ican') }}
                </Button>

                <!-- Bosqichni yopish: ishlab chiqarish va o‘rnatish -->
                <form v-if="selected.canSubmit" class="flex flex-col gap-3 border-t border-line-soft pt-4" @submit.prevent="submit">
                    <b class="text-[15px]">{{ trans('seller.orders.close_stage') }}</b>
                    <div class="grid grid-cols-4 gap-1.5">
                        <div v-for="(src, i) in previews" :key="src" class="relative aspect-square">
                            <img :src="src" :alt="trans('seller.orders.photo_n', { n: String(i + 1) })" class="size-full rounded-[10px] object-cover" />
                            <button
                                type="button"
                                class="absolute top-1 right-1 flex size-7 items-center justify-center rounded-full bg-white/90 text-ink after:absolute after:-inset-2 after:content-['']"
                                :aria-label="trans('request.photo_remove', { n: String(i + 1) })"
                                @click="form.photos = form.photos.filter((_, k) => k !== i)"
                            >
                                <Icon name="close" :size="14" />
                            </button>
                        </div>
                        <label class="flex aspect-square cursor-pointer flex-col items-center justify-center gap-0.5 rounded-[10px] border-[1.5px] border-dashed border-dash bg-sand-100 text-[11px] font-semibold text-walnut">
                            <Icon name="camera" :size="20" />{{ trans('seller.orders.photo') }}
                            <input type="file" accept="image/*" multiple class="sr-only" @change="pickPhotos" />
                        </label>
                    </div>
                    <span class="muted text-xs">{{ trans('seller.orders.photos_hint', { n: String(selected.minPhotos) }) }}</span>

                    <label class="flex cursor-pointer items-center gap-2.5 rounded-btn border border-line p-3">
                        <span class="text-accent"><Icon name="list" /></span>
                        <span class="flex-1">
                            <b class="text-[13.5px]">{{ form.act?.name ?? trans('seller.orders.act') }}</b>
                            <span class="muted block text-xs">{{ form.act ? kb(form.act.size) : trans('seller.orders.act_hint') }}</span>
                        </span>
                        <span v-if="form.act" class="text-success"><Icon name="check" /></span>
                        <input type="file" accept="application/pdf" class="sr-only" @change="pickAct" />
                    </label>

                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans('seller.orders.note') }}</span>
                        <textarea v-model="form.note" rows="3" maxlength="1000" class="inp h-[72px] resize-none py-2.5 text-sm" />
                    </label>

                    <p v-for="msg in errors" :key="msg" class="text-[13px] text-danger" role="alert">{{ msg }}</p>
                    <Button type="submit" block :loading="form.processing">{{ trans('seller.orders.submit') }}</Button>
                    <p class="muted text-[12.5px] leading-[1.4]">{{ trans('seller.orders.payout_note', { amount: money(selected.payout, locale), pct: decimal(selected.commissionPct) }) }}</p>
                </form>

                <div v-else-if="selected.stageStatus === 'awaiting_confirmation' || selected.status === 'acceptance'" class="rounded-btn bg-warning-tint p-3.5 text-sm leading-normal">
                    <b>{{ trans('seller.orders.waiting_title') }}</b>
                    <p class="muted mt-1">{{ trans('seller.orders.waiting_text', { n: String(selected.photos) }) }}</p>
                </div>
                <p v-else-if="!selected.estimateDraft" class="muted rounded-btn bg-sand p-3.5 text-sm leading-normal">{{ trans(`seller.orders.info_${selected.status}`) }}</p>
                <p v-if="orderError" role="alert" class="text-[13px] text-danger">{{ orderError }}</p>
                <CancelPanel v-if="selected.cancel" :order-id="selected.id" :cancel="selected.cancel" class="border-t border-line-soft pt-4" />
            </aside>
        </div>
    </SellerLayout>
</template>
