<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import Icon from '@/components/ui/Icon.vue';
import OtpInput from '@/components/ui/OtpInput.vue';
import PhoneInput from '@/components/ui/PhoneInput.vue';
import Select from '@/components/ui/Select.vue';
import { useCountdown } from '@/lib/countdown';
import { useDraft } from '@/lib/draft';
import { shrink } from '@/lib/image';
import { moneyRange, phone as formatPhone, type Locale } from '@/lib/format';

type Option = { value: number; label: string };
const props = defineProps<{
    estimate: { low: number; high: number } | null;
    typeId: number | null;
    invite: { id: number; name: string } | null;
    types: Option[];
    districts: Option[];
    dates: { value: string; dow: number; day: number }[];
    slots: string[];
    smsPhone: string | null;
    resendIn: number;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const locale = computed(() => page.props.locale as Locale);

const form = useForm({
    furniture_type_id: props.typeId ?? props.types[0]?.value,
    district_id: null as number | null,
    address: '',
    apartment: '',
    floor: '',
    lat: null as number | null,
    lng: null as number | null,
    preferred_date: props.dates[0]?.value,
    preferred_slot: props.slots[1] ?? props.slots[0],
    invited_seller_id: props.invite?.id ?? null,
    photos: [] as File[],
    code: '',
});

const clearDraft = useDraft(`request:${user.value?.id ?? 'guest'}`, form, [
    ...(props.typeId ? [] : (['furniture_type_id'] as const)), 'district_id', 'address', 'apartment', 'floor', 'lat', 'lng', 'preferred_date', 'preferred_slot',
]);
if (!props.dates.some((d) => d.value === form.preferred_date)) form.preferred_date = props.dates[0]?.value; // eskirgan kun

// Joylashuv: brauzer geolokatsiyasi. shortcut: Yandex xarita va geokoder kaliti kelguncha statik xarita (ochiq savol 15)
const locating = ref(false);
const locateError = ref('');
function locate() {
    if (!navigator.geolocation) return (locateError.value = trans('request.locate_unavailable'));
    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (p) => {
            form.lat = Math.round(p.coords.latitude * 1e6) / 1e6;
            form.lng = Math.round(p.coords.longitude * 1e6) / 1e6;
            locating.value = false;
            locateError.value = '';
        },
        () => {
            locating.value = false;
            locateError.value = trans('request.locate_denied');
        },
        { timeout: 10_000 },
    );
}

// Fotolar: tanlangan fayllar ko‘rinishi (serverga forma bilan birga ketadi)
const MAX_PHOTOS = 6;
const fileInput = ref<HTMLInputElement>();
const previews = ref<string[]>([]);
async function addPhotos(e: Event) {
    const input = e.target as HTMLInputElement;
    const picked = await Promise.all(Array.from(input.files ?? []).map(shrink));
    const files = picked.slice(0, MAX_PHOTOS - form.photos.length);
    form.photos.push(...files);
    previews.value.push(...files.map((f) => URL.createObjectURL(f)));
    input.value = '';
}
function removePhoto(i: number) {
    URL.revokeObjectURL(previews.value[i]);
    form.photos.splice(i, 1);
    previews.value.splice(i, 1);
}
onBeforeUnmount(() => previews.value.forEach((u) => URL.revokeObjectURL(u)));
const photoError = computed(() => Object.entries(form.errors).find(([k]) => k.startsWith('photos'))?.[1]);

// Telefon tasdig‘i (faqat mehmon uchun): kod /kirish/sms orqali, forma holati saqlanadi
const phoneInput = ref(props.smsPhone ? formatPhone(props.smsPhone) : '+998 ');
const sending = ref(false);
const sendError = ref('');
const { left, mmss } = useCountdown(() => props.resendIn);
function sendCode() {
    router.post(
        '/kirish/sms',
        { phone: phoneInput.value },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => (sending.value = true),
            onFinish: () => (sending.value = false),
            onError: (e) => (sendError.value = e.phone ?? ''),
            onSuccess: () => (sendError.value = ''),
        },
    );
}

const submit = () =>
    form.transform((d) => ({ ...d, phone: props.smsPhone ?? '' })).post('/sorov', { forceFormData: true, preserveScroll: true, onSuccess: clearDraft, onError: () => form.reset('code') });
const dow = (n: number) => trans(`date.dow_short.${n}`);
</script>

<template>
    <Head :title="trans('request.title')" />
    <AppHeader class="hidden lg:block" />
    <main class="relative mx-auto min-h-dvh max-w-[560px] pb-[150px] lg:pt-6 lg:pb-16">
        <PageBar :title="trans('request.title')" :subtitle="trans('request.step2')" back="/kalkulyator" />
        <form class="flex flex-col gap-3.5 px-4 pt-2" novalidate @submit.prevent="submit">
            <div class="flex gap-1" aria-hidden="true">
                <div class="h-1 flex-1 rounded-sm bg-accent" />
                <div class="h-1 flex-1 rounded-sm bg-accent" />
            </div>

            <div v-if="invite" class="card px-3.5 py-3 text-[14px]">{{ trans('request.invited', { name: invite.name }) }}</div>
            <div v-if="estimate" class="card flex items-center justify-between gap-3 px-3.5 py-3">
                <span class="muted text-[13px]">{{ trans('calc.estimate_short') }}</span>
                <b class="font-display text-base font-extrabold">{{ moneyRange(estimate.low, estimate.high, locale) }}</b>
            </div>
            <div v-else class="card p-3.5">
                <Select v-model="form.furniture_type_id" :label="trans('home.type')" :options="types" :error="form.errors.furniture_type_id" />
            </div>

            <!-- Manzil -->
            <div class="card overflow-hidden">
                <div class="relative">
                    <svg width="100%" height="170" viewBox="0 0 358 170" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                        <rect width="358" height="170" class="fill-map" />
                        <path d="M0 60h358M0 128h358M90 0v170M230 0v170M0 20l358 110" class="stroke-white" stroke-width="10" />
                        <path d="M0 60h358M90 0v170" class="stroke-map-road" stroke-width="6" />
                        <rect x="110" y="76" width="44" height="36" rx="3" class="fill-map-block" />
                        <rect x="250" y="76" width="60" height="38" rx="3" class="fill-map-block" />
                        <rect x="20" y="78" width="54" height="34" rx="3" class="fill-map-park" />
                        <path d="M179 98c0-14 22-14 22 0 0 10-11 20-11 20s-11-10-11-20z" class="fill-accent" />
                        <circle cx="190" cy="98" r="4" class="fill-white" />
                    </svg>
                    <button type="button" class="btn btn-s btn-sm absolute right-2.5 bottom-2.5" :aria-busy="locating || undefined" @click="locate">
                        <Icon name="locate" :size="16" />{{ form.lat ? trans('request.located') : trans('request.my_location') }}
                    </button>
                </div>
                <div class="flex flex-col gap-2.5 p-3.5">
                    <p v-if="locateError" class="text-[13px] text-warning" role="status">{{ locateError }}</p>
                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans('request.address') }}</span>
                        <input v-model="form.address" class="inp" autocomplete="street-address" :placeholder="trans('request.address_ph')" :aria-invalid="!!form.errors.address || undefined" />
                        <span v-if="form.errors.address" class="text-[13px] text-danger">{{ form.errors.address }}</span>
                    </label>
                    <Select v-model="form.district_id" :label="trans('request.district')" :options="districts" :error="form.errors.district_id" />
                    <div class="grid grid-cols-2 gap-2.5">
                        <label class="flex flex-col gap-1.5">
                            <span class="lbl">{{ trans('request.apartment') }}</span>
                            <input v-model="form.apartment" class="inp" maxlength="20" />
                        </label>
                        <label class="flex flex-col gap-1.5">
                            <span class="lbl">{{ trans('request.floor') }}</span>
                            <input v-model="form.floor" class="inp" maxlength="40" :placeholder="trans('request.floor_ph')" />
                        </label>
                    </div>
                </div>
            </div>

            <!-- Sana va vaqt -->
            <fieldset class="card flex flex-col gap-2.5 p-3.5">
                <legend class="lbl float-left mb-2.5">{{ trans('request.date') }}</legend>
                <div class="grid grid-cols-5 gap-1.5">
                    <button
                        v-for="d in dates"
                        :key="d.value"
                        type="button"
                        class="chip h-[58px] flex-col justify-center gap-0.5 rounded-btn p-0"
                        :class="form.preferred_date === d.value && 'chip-on'"
                        :aria-pressed="form.preferred_date === d.value"
                        @click="form.preferred_date = d.value"
                    >
                        <span class="text-[11px]" :class="form.preferred_date === d.value ? 'text-accent-ondark' : 'muted'">{{ dow(d.dow) }}</span>{{ d.day }}
                    </button>
                </div>
                <div class="grid grid-cols-3 gap-1.5" role="group" :aria-label="trans('request.slot')">
                    <button
                        v-for="s in slots"
                        :key="s"
                        type="button"
                        class="chip justify-center"
                        :class="form.preferred_slot === s && 'chip-on'"
                        :aria-pressed="form.preferred_slot === s"
                        @click="form.preferred_slot = s"
                    >
                        {{ s.replace('-', '–') }}
                    </button>
                </div>
                <span v-if="form.errors.preferred_date" class="text-[13px] text-danger">{{ form.errors.preferred_date }}</span>
            </fieldset>

            <!-- Fotolar -->
            <div class="card flex flex-col gap-2.5 p-3.5" role="group" :aria-label="trans('request.photos')">
                <span class="lbl">{{ trans('request.photos') }}</span>
                <div class="grid grid-cols-4 gap-1.5">
                    <div v-for="(src, i) in previews" :key="src" class="relative aspect-square">
                        <img :src="src" :alt="trans('request.photo_n', { n: String(i + 1) })" class="size-full rounded-[10px] object-cover" />
                        <button
                            type="button"
                            class="absolute top-1 right-1 flex size-7 items-center justify-center rounded-full bg-white/90 text-ink after:absolute after:-inset-2 after:content-['']"
                            :aria-label="trans('request.photo_remove', { n: String(i + 1) })"
                            @click="removePhoto(i)"
                        >
                            <Icon name="close" :size="14" />
                        </button>
                    </div>
                    <button
                        v-if="form.photos.length < MAX_PHOTOS"
                        type="button"
                        class="flex aspect-square cursor-pointer flex-col items-center justify-center gap-0.5 rounded-[10px] border-[1.5px] border-dashed border-dash bg-sand-100 text-[11px] font-semibold text-walnut"
                        @click="fileInput?.click()"
                    >
                        <Icon name="camera" />{{ trans('request.photo_add') }}
                    </button>
                </div>
                <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" tabindex="-1" aria-hidden="true" @change="addPhotos" />
                <span v-if="photoError" class="text-[13px] text-danger">{{ photoError }}</span>
            </div>

            <!-- Telefon tasdig‘i -->
            <div v-if="!user" class="card flex flex-col gap-2.5 p-3.5">
                <template v-if="!smsPhone">
                    <PhoneInput v-model="phoneInput" :label="trans('request.confirm_phone')" :error="sendError" />
                    <button type="button" class="btn btn-s" :aria-busy="sending || undefined" :disabled="sending" @click="sendCode">{{ trans('auth.send_code') }}</button>
                </template>
                <template v-else>
                    <span class="lbl">{{ trans('request.confirm_phone') }}</span>
                    <input class="inp" :value="formatPhone(smsPhone)" readonly :aria-label="trans('auth.phone_label')" />
                    <OtpInput v-model="form.code" :error="form.errors.code || sendError" />
                    <div class="flex justify-between text-[13px]">
                        <span class="muted">{{ trans('auth.code_sent') }}</span>
                        <span v-if="left > 0" class="font-semibold text-ink-muted">{{ trans('auth.resend_in', { time: mmss }) }}</span>
                        <button v-else type="button" class="min-h-11 px-2 font-semibold text-accent" @click="phoneInput = formatPhone(smsPhone); sendCode()">{{ trans('auth.resend') }}</button>
                    </div>
                </template>
            </div>

            <div class="fixed inset-x-0 bottom-0 flex flex-col gap-2 border-t border-line bg-white px-4 pt-3.5 pb-[18px] lg:static lg:rounded-card lg:border">
                <p v-if="form.hasErrors" class="text-[13px] text-danger" role="alert">{{ (form.errors as Record<string, string>).limit ?? trans('request.fix_errors') }}</p>
                <button type="submit" class="btn btn-p w-full" :aria-busy="form.processing || undefined" :disabled="form.processing || (!user && !smsPhone)">
                    {{ trans('request.submit') }}
                </button>
                <span v-if="!user && !smsPhone" class="text-center text-xs text-danger" role="status">{{ trans('request.send_hint') }}</span>
                <span class="muted text-center text-xs">{{ trans('auth.privacy') }}</span>
            </div>
        </form>
    </main>
</template>
