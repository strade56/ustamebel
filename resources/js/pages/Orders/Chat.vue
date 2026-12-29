<script setup lang="ts">
// Buyurtma chati (Chat.html): xabarlar, foto, smeta kartasi. shortcut: 5 soniyalik polling — Reverb 10-bosqichda ulanadi.
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import Icon from '@/components/ui/Icon.vue';
import { money, type Locale } from '@/lib/format';
import { usePage } from '@inertiajs/vue3';
import { shrink } from '@/lib/image';

type Msg = { id: number; mine: boolean; text: string | null; caption: string | null; photo: string | null; day: string; time: string; read: boolean };
const props = defineProps<{
    order: { id: number; number: string; status: string; type: string };
    role: 'buyer' | 'seller';
    peer: { name: string; initials: string; color: string | null };
    estimate: { name: string; total: number; url: string; pending: boolean; orderUrl: string } | null;
    messages: Msg[];
    more: boolean;
    back: string;
}>();

const locale = computed(() => usePage().props.locale as Locale);
const list = ref<Msg[]>([...props.messages]);
const text = ref('');
const photo = ref<File | null>(null);
const error = ref('');
const sending = ref(false);
const box = ref<HTMLElement | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);
const base = `/buyurtma/${props.order.id}/chat`;

const cookie = (n: string) => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(`${n}=`))?.split('=')[1] ?? '');
const headers = () => ({ Accept: 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') });
const toBottom = () => nextTick(() => box.value?.scrollTo({ top: box.value.scrollHeight }));

const dayLabel = (d: string) => {
    const iso = (t: Date) => new Date(t.getTime() - t.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    const today = new Date();
    if (d === iso(today)) return trans('chat.today');
    if (d === iso(new Date(today.getTime() - 86400000))) return trans('chat.yesterday');
    const [, m, dd] = d.split('-').map(Number);
    return trans('date.day_month', { d: String(dd), m: trans(`date.month_short.${m}`) });
};
const rows = computed(() => list.value.map((m, i) => ({ m, head: i === 0 || list.value[i - 1].day !== m.day })));

const merge = (incoming: Msg[]) => {
    const known = new Set(list.value.map((m) => m.id));
    const fresh = incoming.filter((m) => !known.has(m.id));
    // Mening xabarlarim "o‘qildi" holati yangilanadi
    const readIds = new Set(incoming.filter((m) => m.read).map((m) => m.id));
    list.value = list.value.map((m) => (readIds.has(m.id) ? { ...m, read: true } : m));
    if (fresh.length) {
        list.value.push(...fresh);
        toBottom();
    }
};

const more = ref(props.more);
const older = async () => {
    try {
        const r = await fetch(`${base}/xabarlar?before=${list.value[0].id}`, { headers: headers() });
        if (!r.ok) throw new Error();
        const { messages } = (await r.json()) as { messages: Msg[] };
        more.value = messages.length === props.messages.length;
        list.value.unshift(...messages);
    } catch {
        error.value = trans('error.network');
    }
};

let timer: number | undefined;
const poll = async () => {
    if (document.hidden) return;
    try {
        const last = list.value.at(-1)?.id ?? 0;
        const r = await fetch(`${base}/xabarlar?after=${last}`, { headers: headers() });
        if (r.ok) merge((await r.json()).messages);
    } catch {
        /* tarmoq yo‘q — keyingi urinish */
    }
};
onMounted(() => {
    toBottom();
    timer = window.setInterval(poll, 5000);
});
onBeforeUnmount(() => window.clearInterval(timer));

const pick = async (e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0];
    photo.value = file ? await shrink(file) : null;
};
const clearPhoto = () => {
    photo.value = null;
    if (fileInput.value) fileInput.value.value = '';
};
const send = async () => {
    if (sending.value || (!text.value.trim() && !photo.value)) return;
    sending.value = true;
    error.value = '';
    const fd = new FormData();
    if (text.value.trim()) fd.append('body', text.value.trim());
    if (photo.value) fd.append('photo', photo.value);
    try {
        const r = await fetch(base, { method: 'POST', headers: headers(), body: fd });
        if (!r.ok) throw new Error(String(r.status));
        merge([(await r.json()).message]);
        text.value = '';
        clearPhoto();
    } catch {
        error.value = trans('chat.failed');
    } finally {
        sending.value = false;
    }
};
</script>

<template>
    <Head :title="trans('nav.chat')" />
    <main class="mx-auto flex h-dvh max-w-[720px] flex-col bg-white lg:border-x lg:border-line">
        <header class="flex items-center gap-3 border-b border-line px-4 py-3">
            <Link :href="back" class="ib" :aria-label="trans('action.back')"><Icon name="back" /></Link>
            <Avatar :initials="peer.initials" :color="peer.color" :size="40" round />
            <div class="flex min-w-0 flex-1 flex-col">
                <h1 class="truncate font-display text-base font-bold">{{ peer.name }}</h1>
                <span class="muted truncate text-[12.5px]">{{ trans('chat.order_line', { number: order.number, type: order.type }) }}</span>
            </div>
        </header>
        <p class="flex items-start gap-2 bg-accent-50 px-4 py-2.5 text-[12.5px] leading-snug text-accent-ink"><Icon name="shield" :size="16" class="shrink-0" />{{ trans('chat.safety') }}</p>

        <div ref="box" class="flex flex-1 flex-col gap-2 overflow-y-auto bg-sand-100 px-4 py-4" aria-live="polite">
            <p v-if="!list.length && !estimate" class="muted m-auto text-center text-sm">{{ trans('chat.empty') }}</p>

            <section v-if="estimate" class="card mx-auto flex w-full max-w-[320px] flex-col gap-2.5 p-3.5">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 items-center justify-center rounded-btn bg-danger-bg text-danger"><Icon name="file" /></span>
                    <div class="flex min-w-0 flex-1 flex-col">
                        <b class="truncate text-sm">{{ estimate.name }}</b>
                        <span class="muted text-[12.5px]">{{ trans('chat.estimate_meta', { sum: money(estimate.total, locale) }) }}</span>
                    </div>
                </div>
                <Link v-if="role === 'buyer' && estimate.pending" :href="estimate.orderUrl" class="btn btn-p h-10 no-underline">{{ trans('chat.estimate_review') }}</Link>
                <a v-else :href="estimate.url" target="_blank" class="btn btn-s h-10 no-underline">{{ trans('chat.estimate_open') }}</a>
            </section>

            <button v-if="more" type="button" class="btn btn-s h-11 self-center" @click="older">{{ trans('chat.older') }}</button>
            <template v-for="{ m, head } in rows" :key="m.id">
                <div v-if="head" class="muted my-1 text-center text-xs font-semibold">{{ dayLabel(m.day) }}</div>
                <div class="flex max-w-[82%] flex-col gap-1" :class="m.mine ? 'items-end self-end' : 'items-start self-start'">
                    <a v-if="m.photo" :href="m.photo" target="_blank" class="block overflow-hidden rounded-card">
                        <img :src="m.photo" :alt="m.caption ?? trans('track.photo')" class="block max-h-64 max-w-full object-cover" loading="lazy" />
                    </a>
                    <div v-if="m.text || m.caption" class="rounded-card px-3.5 py-2.5 text-[14.5px] leading-snug whitespace-pre-wrap" :class="m.mine ? 'bg-accent text-white' : 'bg-white text-ink'">{{ m.text ?? m.caption }}</div>
                    <span class="muted text-[11.5px]">{{ m.time }}<template v-if="m.mine"> · {{ m.read ? '✓✓' : '✓' }}</template></span>
                </div>
            </template>
        </div>

        <form class="flex flex-col gap-1.5 border-t border-line bg-white px-3 py-2.5" @submit.prevent="send">
            <p v-if="error" role="alert" class="text-[13px] text-danger">{{ error }}</p>
            <p v-if="photo" class="muted flex items-center gap-1.5 text-[12.5px]"><Icon name="camera" :size="16" /><span class="min-w-0 truncate">{{ photo.name }}</span><button type="button" class="ib border-0" :aria-label="trans('chat.photo_remove')" @click="clearPhoto"><Icon name="close" :size="16" /></button></p>
            <div class="flex items-end gap-2">
                <button type="button" class="ib" :aria-label="trans('chat.attach')" @click="fileInput?.click()"><Icon name="camera" /></button>
                <input ref="fileInput" type="file" accept="image/*" class="hidden" :aria-label="trans('chat.attach')" @change="pick" />
                <textarea v-model="text" rows="1" maxlength="2000" class="inp !h-auto max-h-28 min-h-11 flex-1 resize-none py-2.5" :placeholder="trans('chat.placeholder')" :aria-label="trans('chat.placeholder')" @keydown.enter.exact.prevent="send" />
                <button type="submit" class="ib !border-accent !bg-accent !text-white" :disabled="sending" :aria-label="trans('chat.send')"><span class="inline-block rotate-180"><Icon name="back" /></span></button>
            </div>
        </form>
    </main>
</template>
