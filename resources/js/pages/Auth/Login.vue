<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import SmsCaptcha from '@/components/SmsCaptcha.vue';
import Button from '@/components/ui/Button.vue';
import Icon from '@/components/ui/Icon.vue';
import LangSwitch from '@/components/ui/LangSwitch.vue';
import Logo from '@/components/ui/Logo.vue';
import OtpInput from '@/components/ui/OtpInput.vue';
import PhoneInput from '@/components/ui/PhoneInput.vue';
import { useCountdown } from '@/lib/countdown';
import { phone as formatPhone } from '@/lib/format';

const props = defineProps<{ phone: string | null; resendIn: number }>();

const sendForm = useForm({ phone: props.phone ? formatPhone(props.phone) : '+998 ' });
const verifyForm = useForm({ phone: props.phone ?? '', code: '' });
const codeStep = computed(() => !!props.phone);

const { left, mmss } = useCountdown(() => props.resendIn);

const captcha = ref(0); // server so‘rasa oshadi: har safar yangi vidjet
const send = (token = '') =>
    sendForm
        .transform((d) => ({ ...d, captcha: token }))
        .post('/kirish/sms', { preserveScroll: true, onSuccess: () => (captcha.value = 0), onError: (e) => (captcha.value = (e as Record<string, string>).captcha ? captcha.value + 1 : 0) });
const verify = () => {
    verifyForm.phone = props.phone ?? '';
    verifyForm.post('/kirish/tasdiq', { onError: () => verifyForm.reset('code') });
};
watch(
    () => verifyForm.code,
    (c) => c.length === 6 && !verifyForm.processing && verify(),
);
</script>

<template>
    <Head :title="trans('auth.title')" />
    <main class="mx-auto flex min-h-screen max-w-[390px] flex-col gap-6 px-4 py-6">
        <div class="flex items-center justify-between">
            <Link href="/" class="no-underline" :aria-label="trans('nav.home')"><Logo /></Link>
            <LangSwitch />
        </div>

        <div class="flex flex-col gap-2">
            <h1 class="text-[28px] font-bold">{{ trans('auth.title') }}</h1>
            <p class="muted text-[15px] leading-normal">{{ trans('auth.subtitle') }}</p>
        </div>

        <form v-if="!codeStep" class="card flex flex-col gap-3.5 p-4" novalidate @submit.prevent="send()">
            <PhoneInput v-model="sendForm.phone" :label="trans('auth.phone_label')" :error="sendForm.errors.phone" />
            <SmsCaptcha v-if="captcha" :key="captcha" @token="send" />
            <Button type="submit" block :loading="sendForm.processing">{{ trans('auth.send_code') }}</Button>
        </form>

        <form v-else class="card flex flex-col gap-2.5 p-3.5" novalidate @submit.prevent="verify">
            <span class="lbl">{{ trans('auth.code_label') }}</span>
            <div class="flex items-center justify-between">
                <b class="text-base">{{ formatPhone(phone!) }}</b>
                <Link href="/kirish?yangi=1" class="text-[13px] font-semibold">{{ trans('auth.change_phone') }}</Link>
            </div>
            <OtpInput v-model="verifyForm.code" :error="verifyForm.errors.code || verifyForm.errors.phone || sendForm.errors.phone" />
            <div class="flex items-center justify-between text-[13px]">
                <span class="muted">{{ trans('auth.code_sent') }}</span>
                <span v-if="left > 0" class="font-semibold text-ink-muted" aria-live="off">{{ trans('auth.resend_in', { time: mmss }) }}</span>
                <button v-else type="button" class="min-h-11 cursor-pointer font-semibold text-accent" @click="sendForm.phone = formatPhone(phone!); send()">
                    {{ trans('auth.resend') }}
                </button>
            </div>
            <SmsCaptcha v-if="captcha" :key="captcha" @token="send" />
            <Button type="submit" block :loading="verifyForm.processing" :disabled="verifyForm.code.length < 6">{{ trans('auth.submit') }}</Button>
        </form>

        <Link href="/yordam" class="inline-flex min-h-11 items-center self-center text-[14px] font-semibold">{{ trans('support.login_help') }}</Link>
        <p class="muted flex items-center justify-center gap-1.5 text-center text-xs">
            <Icon name="shield" :size="14" />{{ trans('auth.privacy') }}
        </p>
    </main>
</template>
