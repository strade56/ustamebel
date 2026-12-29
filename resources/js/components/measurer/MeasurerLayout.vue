<script setup lang="ts">
// O‘lchovchi PWA qobig‘i: tor ustun, pastki navigatsiya, offline holat va navbatni yuborish.
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import SkipLink from '@/components/SkipLink.vue';
import BottomNav, { type NavItem } from '@/components/ui/BottomNav.vue';
import Icon from '@/components/ui/Icon.vue';
import { flush, httpSender, idbStore } from '@/lib/offline-queue';

withDefaults(defineProps<{ nav?: boolean }>(), { nav: true });

const items = computed<NavItem[]>(() => [
    { href: '/olchovchi', label: trans('measurer.nav.today'), icon: 'list' },
    { href: '/olchovchi/jadval', label: trans('measurer.nav.schedule'), icon: 'clock' },
    { href: '/olchovchi/dalolatnomalar', label: trans('measurer.nav.reports'), icon: 'file' },
    { href: '/olchovchi/profil', label: trans('measurer.nav.profile'), icon: 'user' },
]);

const online = ref(true);
const pending = ref(0);
const rejected = ref(0);
const store = typeof indexedDB === 'undefined' ? null : idbStore();

async function sync() {
    if (!store) return;
    const r = await flush(store, httpSender);
    pending.value = r.pending;
    rejected.value = (await store.all()).filter((i) => i.error).length;
    // Navbatdan ketgan dalolatnomalar ro‘yxatda ko‘rinsin
    if (r.sent && location.pathname.startsWith('/olchovchi') && !location.pathname.includes('dalolatnoma')) location.reload();
}
const setOnline = () => {
    online.value = navigator.onLine;
    if (online.value) void sync();
};

onMounted(() => {
    if ('serviceWorker' in navigator) void navigator.serviceWorker.register('/sw.js', { scope: '/olchovchi' }).catch(() => undefined);
    window.addEventListener('online', setOnline);
    window.addEventListener('offline', setOnline);
    window.addEventListener('ustamebel:queued', sync);
    setOnline();
    void sync();
});
onBeforeUnmount(() => {
    window.removeEventListener('online', setOnline);
    window.removeEventListener('offline', setOnline);
    window.removeEventListener('ustamebel:queued', sync);
});
</script>

<template>
    <Head>
        <link rel="manifest" href="/manifest.webmanifest" />
        <meta name="theme-color" content="#1F5D4C" />
    </Head>
    <div class="min-h-dvh bg-sand-300">
        <SkipLink />
        <main class="mx-auto min-h-dvh max-w-[480px] bg-sand" :class="nav !== false && 'pb-[92px]'">
            <p v-if="!online" role="status" class="flex items-center gap-2 bg-warning-bg px-4 py-2.5 text-[13px] font-semibold text-warning"><Icon name="offline" :size="16" />{{ trans('measurer.offline') }}</p>
            <p v-if="pending" role="status" class="bg-accent-50 px-4 py-2.5 text-[13px] font-semibold text-accent-ink">{{ trans('measurer.queue_pending', { n: String(pending) }) }}</p>
            <p v-if="rejected" role="alert" class="bg-danger-bg px-4 py-2.5 text-[13px] font-semibold text-danger">{{ trans('measurer.queue_rejected', { n: String(rejected) }) }}</p>
            <slot />
        </main>
        <BottomNav v-if="nav !== false" class="mx-auto max-w-[480px]" :items="items" :label="trans('measurer.nav.label')" />
    </div>
</template>
