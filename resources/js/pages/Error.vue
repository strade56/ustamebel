<script setup lang="ts">
// Xato sahifasi (403 / 404 / 413 / 429 / 500 / 503). Umumiy props (auth, locale) bo‘lmasligi mumkin — shuning uchun AppHeader ishlatilmaydi.
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import Logo from '@/components/ui/Logo.vue';

const props = defineProps<{ status: number }>();
const back = () => window.history.back();
const key = computed(() => ([403, 404, 413, 429, 503].includes(props.status) ? props.status : 500));
</script>

<template>
    <Head :title="trans(`error.${key}.title`)" />
    <main class="mx-auto flex min-h-dvh max-w-[480px] flex-col justify-center gap-6 px-4 py-10">
        <Logo />
        <ErrorState :title="trans(`error.${key}.title`)" :text="trans(`error.${key}.text`)" :code="String(status)" :tone="key === 503 ? 'warning' : 'danger'">
            <template #actions>
                <div class="flex flex-wrap gap-2.5">
                    <Link href="/" class="btn btn-p no-underline">{{ trans('error.home') }}</Link>
                    <button type="button" class="btn btn-s" @click="back">{{ trans('action.back') }}</button>
                </div>
            </template>
        </ErrorState>
    </main>
</template>
