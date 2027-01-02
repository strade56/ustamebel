<script setup lang="ts">
// Cloudflare Turnstile: faqat server so‘raganda chiqadi, belgi tayyor bo‘lgach kod so‘rovi o‘zi qayta ketadi (SEC-07).
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { onBeforeUnmount, onMounted, ref } from 'vue';

interface Turnstile { render: (el: HTMLElement, o: Record<string, unknown>) => string; remove: (id: string) => void }
const SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
const emit = defineEmits<{ token: [string] }>();
const box = ref<HTMLElement>();
const failed = ref(false);
const api = () => (window as unknown as { turnstile?: Turnstile }).turnstile;
let id: string | undefined;
let gone = false;

const load = () =>
    new Promise<void>((resolve, reject) => {
        if (api()) return resolve();
        const s = document.createElement('script');
        s.src = SRC;
        s.onload = () => resolve();
        s.onerror = () => (s.remove(), reject(new Error('turnstile')));
        document.head.append(s);
    });

onMounted(async () => {
    try {
        await load();
        if (!gone) id = api()!.render(box.value!, { sitekey: usePage().props.captchaKey, size: 'flexible', theme: 'light', callback: (t: string) => emit('token', t), 'error-callback': () => (failed.value = true) });
    } catch {
        failed.value = true;
    }
});
onBeforeUnmount(() => {
    gone = true;
    if (id) api()?.remove(id);
});
</script>

<template>
    <div class="flex flex-col gap-2">
        <p role="alert" class="text-[13px] text-ink-muted">{{ trans(failed ? 'auth.captcha_failed' : 'auth.captcha') }}</p>
        <div ref="box"></div>
    </div>
</template>
