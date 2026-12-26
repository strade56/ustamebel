<script setup lang="ts">
// Xodimlar uchun ikki bosqichli kirish: birinchi marta autentifikator sozlanadi, keyin 6 xonali kod so‘raladi.
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import Logo from '@/components/ui/Logo.vue';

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
                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('twofa.setup_code') }}</span>
                    <input v-model="form.setup_code" class="inp" inputmode="numeric" autocomplete="off" maxlength="8" required :aria-invalid="!!form.errors.setup_code" />
                    <span v-if="form.errors.setup_code" class="text-[12.5px] text-danger" role="alert">{{ form.errors.setup_code }}</span>
                    <span v-else class="muted text-[12.5px]">{{ trans('twofa.setup_code_hint') }}</span>
                </label>
                <p class="muted text-[14px]">{{ trans('twofa.setup_hint') }}</p>
                <code class="block rounded-btn bg-sand-100 p-3 text-[15px] font-semibold tracking-wider break-all select-all">{{ secret }}</code>
                <a v-if="uri" :href="uri" class="text-[13px] text-accent underline">{{ trans('twofa.open_app') }}</a>
            </template>
            <p v-else class="muted text-[14px]">{{ trans('twofa.hint') }}</p>
            <label class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('twofa.code') }}</span>
                <input v-model="form.code" class="inp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus :aria-invalid="!!form.errors.code" />
                <span v-if="form.errors.code" class="text-[12.5px] text-danger" role="alert">{{ form.errors.code }}</span>
            </label>
            <button type="submit" class="btn btn-p h-11" :disabled="form.processing || form.code.length !== 6">{{ trans('action.confirm') }}</button>
        </form>
    </main>
</template>
