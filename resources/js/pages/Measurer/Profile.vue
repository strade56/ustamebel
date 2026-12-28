<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import MeasurerLayout from '@/components/measurer/MeasurerLayout.vue';
import Button from '@/components/ui/Button.vue';
import LangSwitch from '@/components/ui/LangSwitch.vue';
import { ask } from '@/lib/confirm';
import { idbStore } from '@/lib/offline-queue';

defineProps<{ name: string; phone: string; initials: string }>();
// Yuborilmagan dalolatnoma bo‘lsa, chiqishdan oldin ogohlantiramiz (SEC-110)
const logout = async () => {
    const waiting = await idbStore().all().catch(() => []);
    if (!waiting.length || (await ask(trans('measurer.logout_pending', { n: String(waiting.length) })))) router.post('/chiqish');
};
</script>

<template>
    <Head :title="trans('measurer.nav.profile')" />
    <MeasurerLayout>
        <h1 class="px-4 pt-5 pb-2 text-[22px]">{{ trans('measurer.nav.profile') }}</h1>
        <div class="card mx-4 mt-2 flex items-center gap-3.5 p-[18px]">
            <span class="av size-14 text-lg">{{ initials }}</span>
            <div>
                <b class="font-display text-base">{{ name }}</b>
                <p class="muted text-sm">{{ phone }}</p>
                <p class="muted text-[12.5px]">{{ trans('measurer.role') }}</p>
            </div>
        </div>
        <div class="flex px-4 pt-4"><LangSwitch /></div>
        <div class="px-4 pt-4"><Button variant="secondary" block @click="logout">{{ trans('auth.logout') }}</Button></div>
    </MeasurerLayout>
</template>
