<script setup lang="ts">
// Kuzatuv-nizo: nizo kartasi, shikoyat, nizo tarixi, bosqichlar va harakatlar.
import { router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import Icon from '@/components/ui/Icon.vue';
import StageTimeline, { type TimelineStage } from '@/components/ui/StageTimeline.vue';
import { money, type Locale } from '@/lib/format';
import { shrink } from '@/lib/image';
import { doneCount } from '@/lib/order';
import type { OrderDispute, OrderView } from '@/types/order';
import { ask } from '@/lib/confirm';

const props = defineProps<{ order: OrderView; dispute: OrderDispute }>();
const locale = computed(() => usePage().props.locale as Locale);

const stageName = computed(() => (props.dispute.stage ? trans(`order.stage.${props.dispute.stage}`) : trans('order.status.disputed')));
const compact = computed<TimelineStage[]>(() =>
    props.order.stages.map((s) => ({ key: s.code, label: s.code, state: s.status === 'confirmed' ? 'done' : s.status === 'disputed' ? 'dispute' : 'pending' })),
);
const DOT: Record<string, string> = { opened: 'bg-danger', seller_reply: 'bg-walnut', evidence: 'bg-danger', appealed: 'bg-danger', ruled: 'bg-walnut', withdrawn: 'bg-accent' };

const adding = ref(false);
const pickFiles = async (e: Event) => (form.files = await Promise.all(Array.from((e.target as HTMLInputElement).files ?? []).map(shrink)));
const form = useForm<{ body: string; files: File[] }>({ body: '', files: [] });
// Qaror e’lon qilingan va shikoyat muddati o‘tmagan: shu forma dalil emas, shikoyat yuboradi
const appealing = computed(() => props.dispute.appealUntil !== null);
function submit() {
    form.post(`/nizo/${props.dispute.id}/${appealing.value ? 'shikoyat' : 'dalil'}`, { forceFormData: true, preserveScroll: true, onSuccess: () => ((adding.value = false), form.reset()) });
}
async function withdraw() {
    if (await ask(trans('dispute.withdraw_confirm'))) router.post(`/nizo/${props.dispute.id}/yopish`, {}, { preserveScroll: true });
}
const eventText = (e: OrderDispute['events'][number]) => {
    const files = [e.photos ? trans('dispute.n_photos', { n: String(e.photos)}) : '', e.videos ? trans('dispute.n_videos', { n: String(e.videos)}) : ''].filter(Boolean).join(', ');
    return [e.at, files].filter(Boolean).join(' · ');
};
</script>

<template>
    <section class="card flex flex-col gap-3 border-2 border-danger bg-danger-tint-2 p-[18px]">
        <div class="flex items-center justify-between">
            <span class="bdg bg-danger-bg text-danger"><Icon name="alert" :size="14" />{{ trans('dispute.badge', { number: dispute.number }) }}</span>
            <span class="muted text-[13px]">{{ dispute.openedAt }}</span>
        </div>
        <h2 class="text-[21px] leading-tight text-danger-dark">{{ trans('dispute.stopped', { stage: stageName }) }}</h2>
        <p class="text-sm leading-[1.45] text-danger-text">{{ appealing ? trans('dispute.ruled', { until: dispute.appealUntil! }) : trans(dispute.ruling ? 'dispute.rereviewing' : 'dispute.reviewing', { deadline: dispute.deadline }) }}</p>
        <div class="flex items-center gap-2.5 rounded-btn border border-danger-line-2 bg-white p-3">
            <span class="text-danger"><Icon name="shield" /></span>
            <div class="flex-1">
                <span class="muted text-[12.5px]">{{ trans('dispute.frozen') }}</span>
                <p class="font-display text-xl font-extrabold">{{ money(dispute.frozen, locale) }}</p>
            </div>
            <span class="muted text-right text-xs leading-[1.3] whitespace-pre-line">{{ trans('dispute.nobody') }}</span>
        </div>
    </section>

    <section v-if="dispute.ruling" class="card flex flex-col gap-2 p-[18px]">
        <h3 class="text-base">{{ trans(appealing ? 'dispute.ruling' : 'dispute.ruling_first') }}</h3>
        <b class="text-[15px]">{{ trans(`dispute.admin.d.${dispute.ruling.decision}`) }}</b>
        <p v-if="dispute.ruling.decision !== 'rejected'" class="text-sm">{{ trans('dispute.ruling_sums', { buyer: money(dispute.ruling.refund, locale), seller: money(dispute.frozen - dispute.ruling.refund, locale) }) }}</p>
        <p class="text-sm leading-normal break-words whitespace-pre-line">{{ dispute.ruling.justification }}</p>
    </section>

    <section class="card flex flex-col gap-3.5 p-[18px]">
        <h3 class="text-base">{{ trans(dispute.mine ? 'dispute.your_complaint' : 'dispute.complaint') }}</h3>
        <div class="flex flex-wrap gap-1.5">
            <span v-for="r in dispute.reasons" :key="r" class="bdg bg-sand-200 text-walnut">{{ trans(`dispute.reason.${r}`) }}</span>
        </div>
        <p class="text-sm leading-normal">{{ dispute.description }}</p>
        <div v-if="dispute.files.length" class="grid grid-cols-4 gap-1.5">
            <a v-for="(f, i) in dispute.files" :key="f.url" :href="f.url" target="_blank" class="ph aspect-square overflow-hidden p-0">
                <img v-if="!f.video" :src="f.url" :alt="trans('seller.orders.photo_n', { n: String(i + 1) })" class="size-full object-cover" loading="lazy" />
                <span v-else class="p-1.5">{{ trans('dispute.video') }}</span>
            </a>
        </div>
    </section>

    <section class="card flex flex-col p-[18px]">
        <h3 class="mb-3.5 text-base">{{ trans('dispute.history') }}</h3>
        <ol>
            <li v-for="(e, i) in dispute.events" :key="i" class="flex gap-3">
                <div class="flex flex-col items-center">
                    <div class="mt-[5px] size-2.5 rounded-full" :class="DOT[e.type] ?? 'bg-accent'" />
                    <div class="w-0.5 flex-1 bg-danger-line-2" />
                </div>
                <div class="pb-3.5">
                    <b class="text-sm">{{ trans(`dispute.event.${e.type}${e.mine ? '_mine' : ''}`) }}</b>
                    <p class="muted text-[13px] leading-[1.45]"><template v-if="e.body">“{{ e.body }}” · </template>{{ eventText(e) }}</p>
                </div>
            </li>
            <li v-if="dispute.status !== 'resolved' && !appealing" class="flex gap-3">
                <div class="mt-[5px] size-2.5 flex-none rounded-full bg-accent" />
                <div>
                    <b class="text-sm">{{ trans('dispute.event.moderator') }}</b>
                    <p class="muted text-[13px]">{{ trans('dispute.moderator_until', { deadline: dispute.deadline }) }}</p>
                </div>
            </li>
        </ol>
    </section>

    <section class="card flex flex-col gap-2.5 px-[18px] py-4">
        <div class="flex items-center justify-between">
            <b class="text-[15px]">{{ trans('track.stages') }}</b>
            <span class="muted text-[13px]">{{ trans('track.done_of', { n: String(doneCount(order.stages))}) }}</span>
        </div>
        <StageTimeline :stages="compact" variant="compact" :label="trans('order.progress_sr', { done: String(doneCount(order.stages))})" />
        <p class="text-[13px] font-semibold text-danger-dark">{{ trans('dispute.paused', { stage: stageName }) }}</p>
    </section>

    <form v-if="adding" class="card flex flex-col gap-3 p-[18px]" @submit.prevent="submit">
        <label class="lbl" for="ev-body">{{ trans(appealing ? 'dispute.appeal_note' : 'dispute.add_note') }}</label>
        <textarea id="ev-body" v-model="form.body" rows="3" class="inp h-auto py-3" />
        <p v-if="form.errors.body" class="text-[13px] text-danger">{{ form.errors.body }}</p>
        <div class="flex flex-col gap-2">
            <input type="file" multiple accept="image/*,video/mp4,video/quicktime" class="text-sm" :aria-label="trans('dispute.files')" @change="pickFiles" />
            <p v-if="appealing" class="muted text-[13px]">{{ trans('dispute.appeal_hint') }}</p>
            <p v-for="[k, msg] in Object.entries(form.errors).filter(([k]) => k !== 'body')" :key="k" class="text-[13px] text-danger">{{ msg }}</p>
        </div>
        <Button type="submit" block :loading="form.processing">{{ trans('dispute.send') }}</Button>
    </form>

    <div class="flex flex-col gap-2">
        <Button v-if="!adding" block :icon="appealing ? 'alert' : 'camera'" @click="adding = true">{{ trans(appealing ? 'dispute.appeal' : 'dispute.add_evidence') }}</Button>
        <Button variant="secondary" block icon="chat" :href="`/yordam?buyurtma=${order.id}`">{{ trans('dispute.write_moderator') }}</Button>
        <Button v-if="dispute.mine && !dispute.ruling" variant="ghost" block @click="withdraw">{{ trans('dispute.withdraw') }}</Button>
    </div>
</template>
