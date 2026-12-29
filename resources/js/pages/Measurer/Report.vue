<script setup lang="ts">
// Olchash-dalolatnoma: o‘lchamlar, devor sxemasi, 4 majburiy foto, xaridor imzosi. Internet yo‘q bo‘lsa navbatga tushadi.
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import MeasurerLayout from '@/components/measurer/MeasurerLayout.vue';
import SignaturePad from '@/components/measurer/SignaturePad.vue';
import WallScheme from '@/components/measurer/WallScheme.vue';
import PageBar from '@/components/PageBar.vue';
import Button from '@/components/ui/Button.vue';
import Icon from '@/components/ui/Icon.vue';
import { shrink } from '@/lib/image';
import { httpSender, idbStore, newId, type QueueItem } from '@/lib/offline-queue';

const props = defineProps<{
    order: { id: number; number: string; buyer: string; type: string; measured: boolean };
    defaults: { width: number | null; height: number | null; depth: number | null };
    photos: string[];
    skewWarn: number;
}>();

const num = (v: number | null) => (v === null ? '' : String(v));
const f = reactive({ width: num(props.defaults.width), height: num(props.defaults.height), depth: num(props.defaults.depth), skew: '0', socket: '300', plinth: '80', note: '', signer: props.order.buyer, consent: false });
const shots = reactive<Record<string, File | null>>(Object.fromEntries(props.photos.map((p) => [p, null])));
const urls = computed(() => Object.fromEntries(Object.entries(shots).map(([k, v]) => [k, v ? URL.createObjectURL(v) : null])));
onBeforeUnmount(() => Object.values(urls.value).forEach((u) => u && URL.revokeObjectURL(u)));
const have = computed(() => Object.values(shots).filter(Boolean).length);
const pad = ref<InstanceType<typeof SignaturePad> | null>(null);
const inked = ref(false);

const n = (v: string) => Number.parseInt(v, 10) || 0;
const skewed = computed(() => n(f.skew) >= props.skewWarn);

const fields: { key: 'width' | 'height' | 'depth' | 'skew' | 'socket' | 'plinth'; label: string; warn?: boolean }[] = [
    { key: 'width', label: 'measurer.width' },
    { key: 'height', label: 'measurer.height' },
    { key: 'depth', label: 'measurer.depth' },
    { key: 'skew', label: 'measurer.skew', warn: true },
    { key: 'socket', label: 'measurer.socket' },
    { key: 'plinth', label: 'measurer.plinth' },
];
// Tugma doim ochiq: bosilganda nima yetishmayotgani aytiladi (UX-106)
const tried = ref(false);
const missing = computed(() => [
    ...fields.filter((x) => (['width', 'height', 'depth'].includes(x.key) ? n(f[x.key]) <= 0 : String(f[x.key]).trim() === '')).map((x) => trans(x.label)),
    ...props.photos.filter((p) => !shots[p]).map((p) => trans('measurer.missing_photo', { name: trans(`measurer.photo.${p}`) })),
    ...(inked.value ? [] : [trans('measurer.signature')]),
    ...(f.signer.trim() ? [] : [trans('measurer.signer')]),
    ...(f.consent ? [] : [trans('measurer.missing_consent')]),
]);

// Qoralama: orqaga yoki yangilashda o‘lchov, foto va imzo yo‘qolmasin (UX-105). Navbat bilan aralashmasligi uchun alohida baza
const DRAFT_DAYS = 7;
const drafts = idbStore('ustamebel-measurer-draft');
const draftId = String(props.order.id);
const restored = ref(false);
let live = false;
let timer: ReturnType<typeof setTimeout> | undefined;
async function saveDraft() {
    const sig = inked.value ? await pad.value?.toBlob() : null;
    if (!live) return;
    const files = Object.fromEntries(Object.entries(shots).filter(([, v]) => v)) as Record<string, Blob>;
    await drafts.put({ id: draftId, orderId: props.order.id, createdAt: Date.now(), fields: { form: JSON.stringify(f) }, files: sig ? { ...files, signature: sig } : files });
}
const touch = () => {
    if (!live) return;
    clearTimeout(timer);
    timer = setTimeout(() => void saveDraft().catch(() => undefined), 400);
};
async function dropDraft() {
    live = false;
    clearTimeout(timer);
    await drafts.remove(draftId).catch(() => undefined);
}
onMounted(async () => {
    try {
        const all = await drafts.all();
        // Xaridorning fotosi va imzosi qurilmada uzoq qolmasin
        for (const d of all) if (d.createdAt < Date.now() - DRAFT_DAYS * 86_400_000 || (props.order.measured && d.id === draftId)) await drafts.remove(d.id);
        const d = all.find((x) => x.id === draftId && x.createdAt >= Date.now() - DRAFT_DAYS * 86_400_000);
        if (d && !props.order.measured) {
            Object.assign(f, JSON.parse(d.fields.form));
            for (const p of props.photos) if (d.files[p]) shots[p] = d.files[p] as File;
            if (d.files.signature) await pad.value?.restore(d.files.signature);
            restored.value = true;
        }
    } catch {
        /* xotira yopiq: qoralamasiz ishlaydi */
    }
    live = !props.order.measured;
});
watch([f, shots], touch);
onBeforeUnmount(() => {
    if (!live) return;
    clearTimeout(timer);
    void saveDraft().catch(() => undefined);
});
const onInk = (v: boolean) => {
    inked.value = v;
    touch();
};

const pick = async (k: string, e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0];
    shots[k] = file ? await shrink(file) : null;
};

const state = ref<'idle' | 'sending' | 'queued' | 'error'>('idle');
const error = ref('');

async function submit() {
    tried.value = true;
    if (missing.value.length) return;
    state.value = 'sending';
    const sig = await pad.value!.toBlob();
    const when = new Date();
    const item: QueueItem = {
        id: newId(),
        orderId: props.order.id,
        createdAt: when.getTime(),
        fields: {
            width_mm: f.width, height_mm: f.height, depth_mm: f.depth, wall_skew_mm: f.skew, socket_height_mm: f.socket, plinth_mm: f.plinth,
            note: f.note, signer_name: f.signer.trim(), signed_at: when.toISOString(), consent: '1',
        },
        files: { signature: sig!, ...Object.fromEntries(props.photos.map((p) => [`photos[${p}]`, shots[p] as File])) },
    };
    const r = navigator.onLine ? await httpSender(item) : { status: 'retry' as const };
    if (r.status === 'sent') {
        await dropDraft();
        return void (location.href = '/olchovchi');
    }
    if (r.status === 'rejected') {
        error.value = r.message === '413' ? trans('error.413.text') : r.message;
        state.value = 'error';
        return;
    }
    // Internet yo‘q: qurilmada saqlanadi, tarmoq qaytganda o‘zi yuboriladi
    try {
        await idbStore().put(item);
    } catch {
        error.value = trans('measurer.save_failed');
        state.value = 'error';
        return;
    }
    await dropDraft();
    window.dispatchEvent(new Event('ustamebel:queued'));
    state.value = 'queued';
}
</script>

<template>
    <Head :title="trans('measurer.report_title')" />
    <MeasurerLayout :nav="false">
        <PageBar :title="trans('measurer.report_title')" :subtitle="`#${order.number} · ${order.buyer} · ${order.type}`" back="/olchovchi" />

        <div v-if="order.measured" class="card m-4 p-[18px] text-sm">{{ trans('measurer.already') }}<br /><a href="/olchovchi" class="font-semibold">{{ trans('measurer.back_to_tasks') }}</a></div>

        <div v-else-if="state === 'queued'" class="card m-4 flex flex-col gap-3 p-[18px]" role="status">
            <span class="flex items-center gap-2 text-base font-bold"><Icon name="offline" />{{ trans('measurer.queued_title') }}</span>
            <p class="muted text-sm leading-normal">{{ trans('measurer.queued_text') }}</p>
            <a href="/olchovchi" class="btn btn-p">{{ trans('measurer.back_to_tasks') }}</a>
        </div>

        <form v-else class="flex flex-col gap-3 px-4 pt-2 pb-10" novalidate @submit.prevent="submit">
            <p v-if="restored" role="status" class="rounded-btn bg-accent-50 px-3.5 py-3 text-[13.5px] text-accent-ink">{{ trans('measurer.draft_restored') }}</p>
            <section class="card flex flex-col gap-3 p-[14px]">
                <h2 class="text-[15px]">{{ trans('measurer.scheme') }}</h2>
                <WallScheme :width="n(f.width)" :height="n(f.height)" :plinth="n(f.plinth)" :socket="n(f.socket)" />
            </section>

            <section class="card grid grid-cols-2 gap-3 p-[14px]">
                <label v-for="x in fields" :key="x.key" class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans(x.label) }}</span>
                    <span class="relative">
                        <input v-model="f[x.key]" type="number" inputmode="numeric" min="0" class="inp pr-11" :class="x.warn && skewed && 'border-warning-bar bg-warning-tint'" :aria-label="trans(x.label)" required />
                        <span class="muted pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-sm">{{ trans('measurement.mm', { n: '' }).trim() }}</span>
                    </span>
                </label>
            </section>

            <p v-if="skewed" role="status" class="flex items-start gap-2.5 rounded-btn bg-warning-bg px-3.5 py-3 text-[13.5px] leading-normal text-warning">
                <Icon name="alert" :size="18" />{{ trans('measurer.skew_warn', { n: f.skew }) }}
            </p>

            <label class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('measurer.note') }}</span>
                <textarea v-model="f.note" rows="2" maxlength="1000" class="inp h-auto py-2.5 text-sm" />
            </label>

            <section class="card flex flex-col gap-3 p-[14px]">
                <div class="flex items-center justify-between">
                    <h2 class="text-[15px]">{{ trans('measurer.photos', { n: String(have), total: String(photos.length) }) }}</h2>
                    <span v-if="have === photos.length" class="text-success"><Icon name="check" :stroke="3" /></span>
                </div>
                <div class="grid grid-cols-4 gap-2">
                    <label v-for="p in photos" :key="p" class="relative flex aspect-[3/4] cursor-pointer items-end overflow-hidden rounded-[10px] bg-photo p-1.5 text-[11px] font-semibold text-walnut" :class="!shots[p] && 'border-[1.5px] border-dashed border-dash'">
                        <img v-if="urls[p]" :src="urls[p]!" alt="" class="absolute inset-0 size-full object-cover" />
                        <span class="relative z-10 rounded bg-white/80 px-1">{{ trans(`measurer.photo.${p}`) }}</span>
                        <input type="file" accept="image/*" capture="environment" class="sr-only" :aria-label="trans(`measurer.photo.${p}`)" @change="pick(p, $event)" />
                    </label>
                </div>
            </section>

            <section class="card flex flex-col gap-3 p-[14px]">
                <SignaturePad ref="pad" @change="onInk" />
                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('measurer.signer') }}</span>
                    <input v-model="f.signer" class="inp" maxlength="120" required />
                </label>
                <label class="flex items-start gap-2.5 text-sm leading-snug">
                    <input v-model="f.consent" type="checkbox" class="mt-0.5 size-5 accent-accent" />{{ trans('measurer.consent') }}
                </label>
            </section>

            <p v-if="state === 'error'" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ error }}</p>
            <div v-if="tried && missing.length" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">
                <b>{{ trans('measurer.missing') }}</b>
                <ul class="mt-1 list-disc pl-5"><li v-for="m in missing" :key="m">{{ m }}</li></ul>
            </div>
            <Button type="submit" block :loading="state === 'sending'">{{ trans('measurer.submit') }}</Button>
            <p class="muted flex items-center justify-center gap-1.5 text-[12.5px]"><Icon name="offline" :size="14" />{{ trans('measurer.offline_note') }}</p>
        </form>
    </MeasurerLayout>
</template>
