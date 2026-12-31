<script setup lang="ts">
// Kuzatuv: xaridor harakati (to‘lash, smeta, bosqichni tasdiqlash). Mobil — bosqichlar ichida, desktop — alohida karta.
import { Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import Button from '@/components/ui/Button.vue';
import Icon from '@/components/ui/Icon.vue';
import { money, type Locale } from '@/lib/format';
import type { Focus } from '@/lib/order';
import type { OrderView } from '@/types/order';
import { ask } from '@/lib/confirm';

const props = defineProps<{ order: OrderView; focus: Focus; desktop?: boolean }>();

const locale = computed(() => usePage().props.locale as Locale);
const busy = ref(false);
const sum = (t: number) => money(t, locale.value);
const base = computed(() => `/buyurtma/${props.order.id}`);

async function post(url: string, question?: string, data: { price?: number } = {}) {
    if (question && !(await ask(question))) return;
    router.post(url, data, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
}

const settled = computed(() => props.focus.kind === 'confirm' && props.focus.evidence.settled);
const evidence = computed(() => (props.focus.kind === 'confirm' ? props.focus.evidence : null));
const photos = computed(() => evidence.value?.photos ?? []);
const shown = computed(() => photos.value.slice(0, props.desktop ? 4 : 3));
const auto = computed(() => (props.order.autoConfirm ? trans('track.auto_confirm', { date: props.order.autoConfirm }) : null));
const more = computed(() => photos.value.length - shown.value.length);
</script>

<template>
    <div class="flex flex-col" :class="desktop ? 'gap-5' : 'gap-3'">
        <!-- Usta topshirgan dalillar -->
        <div v-if="evidence" class="flex flex-col gap-2.5 rounded-btn bg-sand" :class="desktop ? 'px-4 py-3.5' : 'p-3'">
            <div class="flex gap-2.5" :class="desktop ? 'gap-3' : 'items-center'">
                <Avatar :initials="order.master.initials" :color="order.master.color" :size="desktop ? 40 : 32" :class="!desktop && 'rounded-[9px]'" />
                <div class="leading-[1.4]" :class="desktop ? 'text-sm leading-normal' : 'text-[13px]'">
                    <b>{{ order.master.name }}</b>
                    <span v-if="evidence.submittedAt" class="muted"> · {{ evidence.submittedAt }}</span>
                    <br />
                    <span :class="!desktop && 'muted'">{{ evidence.note ?? trans('track.evidence_default', { n: String(photos.length)}) }}</span>
                </div>
            </div>
            <div v-if="shown.length && !desktop" class="grid grid-cols-3 gap-1.5">
                <a v-for="(src, i) in shown" :key="src" :href="src" target="_blank" class="relative block aspect-square overflow-hidden rounded-[10px] bg-photo">
                    <img :src="src" :alt="`${trans('track.photo')} ${i + 1}`" class="size-full object-cover" loading="lazy" />
                    <span v-if="i === shown.length - 1 && more > 0" class="absolute inset-0 flex items-end bg-ink/40 p-1.5 text-[11px] font-semibold text-white">+{{ more }} {{ trans('track.photo') }}</span>
                </a>
            </div>
            <div v-if="evidence.acts.length" class="flex flex-col gap-1">
                <a v-for="a in evidence.acts" :key="a.url" :href="a.url" target="_blank" class="text-sm font-semibold">{{ a.name ?? trans('track.act') }}</a>
            </div>
        </div>
        <div v-if="desktop && shown.length" class="grid grid-cols-4 gap-2.5">
            <a v-for="(src, i) in shown" :key="src" :href="src" target="_blank" class="relative block aspect-[4/3] overflow-hidden rounded-[10px] bg-photo">
                <img :src="src" :alt="`${trans('track.photo')} ${i + 1}`" class="size-full object-cover" loading="lazy" />
                <span v-if="i === shown.length - 1 && more > 0" class="absolute inset-0 flex items-end bg-ink/40 p-1.5 text-[11px] font-semibold text-white">+{{ more }}</span>
            </a>
        </div>

        <!-- Tugmalar -->
        <div :class="desktop ? 'flex flex-wrap items-center gap-3 border-t border-line-soft pt-5' : 'flex flex-col gap-2'">
            <template v-if="focus.kind === 'pay'">
                <Button :href="`${base}/tolov/${focus.stage}`" :block="!desktop" :class="desktop && 'h-[52px] px-7'">
                    {{ trans('track.pay_btn', { sum: sum(focus.amount) }) }}
                </Button>
                <Button v-if="order.status === 'awaiting_advance'" variant="secondary" :block="!desktop" :disabled="busy" :class="desktop && 'h-[52px]'" @click="post(`${base}/bekor`, trans('track.cancel_confirm'))">
                    {{ trans('track.cancel') }}
                </Button>
            </template>
            <template v-else-if="focus.kind === 'estimate'">
                <div v-if="order.estimateNote" class="flex w-full flex-col gap-1 rounded-btn bg-sand p-3">
                    <b class="text-sm">{{ trans('track.estimate_note') }}</b>
                    <p class="text-[13px] break-words whitespace-pre-line">{{ order.estimateNote }}</p>
                </div>
                <a :href="`${base}/smeta.pdf`" target="_blank" class="text-sm font-semibold">{{ trans('track.estimate_pdf') }}</a>
                <div v-if="order.actions.revision" class="flex w-full flex-col gap-2 rounded-btn bg-sand p-3" role="status">
                    <b class="text-sm">{{ trans('track.revision_title', { sum: sum(order.actions.revision) }) }}</b>
                    <span class="muted text-[13px]">{{ trans('track.revision_text') }}</span>
                    <div class="flex gap-2">
                        <Button size="sm" :loading="busy" @click="post(`${base}/smeta/narx-qabul`, trans('track.revision_accept_ask', { sum: sum(order.actions.revision) }), { price: order.actions.revision })">{{ trans('track.revision_accept') }}</Button>
                        <Button size="sm" variant="secondary" :disabled="busy" @click="post(`${base}/smeta/narx-rad`, trans('track.revision_decline_ask'))">{{ trans('track.revision_decline') }}</Button>
                    </div>
                </div>
                <Button :block="!desktop" icon="check" :loading="busy" :class="desktop && 'h-[52px] px-7'" @click="post(`${base}/smeta/tasdiq`, trans('track.estimate_approve_ask'))">
                    {{ trans('track.estimate_approve') }}
                </Button>
                <Button variant="secondary" :block="!desktop" :disabled="busy" :class="desktop && 'h-[52px]'" @click="post(`${base}/smeta/rad`, trans('track.estimate_reject_confirm'))">
                    {{ trans('track.estimate_reject') }}
                </Button>
            </template>
            <template v-else-if="focus.kind === 'confirm'">
                <Button
                    :block="!desktop"
                    :icon="desktop ? 'check' : undefined"
                    :loading="busy"
                    :class="desktop && 'h-[52px] px-7'"
                    @click="post(`${base}/bosqich/${focus.stage}/tasdiq`, trans(`track.${settled ? 'confirm_settled_ask' : 'confirm_ask'}.${focus.stage}`, { sum: sum(focus.amount) }))"
                >
                    {{ trans(settled ? `track.confirm_settled_btn.${focus.stage}` : desktop ? `track.confirm_btn_long.${focus.stage}` : `track.confirm_btn.${focus.stage}`, { sum: sum(focus.amount) }) }}
                </Button>
            </template>
            <Link
                v-if="order.actions.dispute && focus.kind !== 'pay'"
                :href="`${base}/nizo`"
                class="btn btn-d no-underline"
                :class="desktop ? 'h-[52px]' : 'w-full'"
            >
                <Icon name="alert" :size="18" />
                {{ trans('track.problem') }}
            </Link>
            <span v-if="desktop" class="muted min-w-[200px] flex-1 text-[13px]">{{ focus.kind === 'pay' ? trans('track.pay_hint') : (auto ?? trans('track.hold_hint')) }}</span>
        </div>
        <p v-if="!desktop && focus.kind !== 'pay'" class="muted text-xs leading-[1.4]">{{ auto ?? trans('track.no_auto') }}</p>
    </div>
</template>
