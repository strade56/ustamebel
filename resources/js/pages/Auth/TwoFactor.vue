<script setup lang="ts">
// Xodimlar uchun ikki bosqichli kirish: birinchi marta autentifikator sozlanadi, keyin 6 xonali kod so‘raladi.
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import Logo from '@/components/ui/Logo.vue';
import Input from '@/components/ui/Input.vue';

defineProps<{ setup: boolean; secret: string | null; uri: string | null }>();
const form = useForm({ code: '', setup_code: '' });
const submit = () => form.post('/2fa', { onError: () => form.reset('code') });
</script>

<template>
    <Head :title="trans('twofa.title')" />
    <main class="mx-auto flex min-h-screen w-full max-w-[460px] flex-col justify-center gap-6 px-4 py-10">
        <Logo />
        <form class="card flex flex-col gap-4 p-6" @submit.prevent="submit">
            <h1 class="text-[24px]">{{ trans(setup ? 'twofa.setup_title' : 'twofa.title') }}</h1>
            <template v-if="setup">
                <Input v-model="form.setup_code" :label="trans('twofa.setup_code')" inputmode="numeric" autocomplete="off" maxlength="8" required :hint="trans('twofa.setup_code_hint')" :error="form.errors.setup_code" />
                <p class="muted text-[14px]">{{ trans('twofa.setup_hint') }}</p>
                <code class="block rounded-btn bg-sand-100 p-3 text-[15px] font-semibold tracking-wider break-all select-all">{{ secret }}</code>
                <a v-if="uri" :href="uri" class="text-[13px] text-accent underline">{{ trans('twofa.open_app') }}</a>
            </template>
            <p v-else class="muted text-[14px]">{{ trans('twofa.hint') }}</p>
            <Input v-model="form.code" :label="trans('twofa.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus :error="form.errors.code" />
            <button type="submit" class="btn btn-p h-11" :disabled="form.processing || form.code.length !== 6">{{ trans('action.confirm') }}</button>
        </form>
    </main>
</template>
