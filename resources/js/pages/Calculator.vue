<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import WardrobeSketch from '@/components/WardrobeSketch.vue';
import Icon from '@/components/ui/Icon.vue';
import { moneyRange, type Locale } from '@/lib/format';
import { area, estimate, FACADES, surchargePct, type Formula } from '@/lib/wardrobe';

const props = defineProps<{ formula: Formula; initial: { w: number; h: number } }>();
const locale = computed(() => usePage().props.locale as Locale);

const form = useForm({ w: props.initial.w, h: props.initial.h, d: 600, doors: 3, material: 'LDSP', color: 0 });
const materials = computed(() => Object.keys(props.formula.materials));
// Butun mm: narx BigInt bilan hisoblanadi, kasr son uni yiqitadi
const clamp = (v: number, min: number, max: number) => Math.min(max, Math.max(min, Math.round(Number(v)) || min));
// O‘lcham qo‘lda kiritiladi — chegaradan chiqsa narx chegaraviy qiymat bilan ko‘rsatiladi, server baribir tekshiradi
const safe = computed(() => ({ ...form.data(), w: clamp(form.w, 1000, 4000), h: clamp(form.h, 1800, 3000), d: clamp(form.d, 350, 900) }));
// Chegaradan chiqqan o‘lcham blur da to‘g‘rilanadi va foydalanuvchiga aytiladi (UX-09)
const LIMITS = { w: [1000, 4000], h: [1800, 3000], d: [350, 900] } as const;
const NAMES = { w: 'width', h: 'height', d: 'depth' } as const;
const SLIDERS = ['w', 'h'] as const;
const mm = (n: number | string) => trans('measurement.mm', { n: String(n) });
const fixedNote = ref('');
const fix = () => {
    const notes: string[] = [];
    for (const k of ['w', 'h', 'd'] as const) {
        const [min, max] = LIMITS[k];
        const v = clamp(form[k], min, max);
        if (v !== Math.round(form[k])) notes.push(trans('calc.fixed', { name: trans(`calc.${NAMES[k]}`), min: String(min), max: String(max) }));
        form[k] = v;
    }
    fixedNote.value = notes.join(' ');
};
const range = computed(() => estimate(safe.value, props.formula));
const price = computed(() => moneyRange(range.value.low, range.value.high, locale.value));
const facade = computed(() => FACADES[form.color]);
const submit = () => {
    fix(); // Enter blur'siz yuboradi
    form.post('/narx-hisobi');
};
const err = computed(() => Object.values(form.errors)[0]);
</script>

<template>
    <Head :title="trans('calc.title')" />

    <!-- Bitta maket: mobilda Kalkulyator-mobil, lg dan Kalkulyator-desktop -->
    <div class="hidden lg:block"><AppHeader /></div>
    <div class="lg:hidden"><PageBar :title="trans('calc.title')" :subtitle="trans('calc.step1')" back="/" /></div>
    <main class="mx-auto box-border flex max-w-[1280px] flex-col gap-6 px-4 pt-2 pb-[140px] lg:px-8 lg:pt-7 lg:pb-16">
        <div class="hidden flex-col gap-2 lg:flex">
            <span class="sec">{{ trans('calc.sec') }}</span>
            <h1 class="text-[34px]">{{ trans('calc.heading') }}</h1>
            <p class="muted text-[15px]">{{ trans('calc.lead') }}</p>
        </div>
        <form class="flex flex-col gap-3.5 lg:grid lg:grid-cols-[minmax(0,1fr)_380px] lg:grid-rows-[auto_1fr] lg:items-start lg:gap-x-6 lg:gap-y-5" @submit.prevent="submit">
            <div class="card flex flex-col gap-4 bg-sand-100 lg:col-start-2 lg:bg-white lg:p-6">
                <div class="hidden items-center justify-between lg:flex">
                    <b class="text-[15px]">{{ trans('calc.sketch') }}</b><span class="muted text-[13px]">{{ safe.w }} × {{ safe.h }} × {{ safe.d }}</span>
                </div>
                <div class="relative box-border flex h-[230px] items-end justify-center px-5 pt-[30px] pb-[18px] lg:h-[340px] lg:rounded-btn lg:bg-sand-100 lg:p-5">
                    <span class="absolute inset-x-0 top-2.5 text-center text-xs font-semibold text-ink-muted lg:top-3">{{ mm(safe.w) }}</span>
                    <span class="absolute top-1/2 left-3.5 origin-top-left -rotate-90 text-xs font-semibold text-ink-muted lg:hidden">{{ mm(safe.h) }}</span>
                    <!-- 170/2400 : 300/4000 — mobil eskiz desktopnikidan shuncha kichik -->
                    <WardrobeSketch class="origin-bottom scale-[.944] lg:scale-100" :w="safe.w" :h="safe.h" :doors="form.doors" :color="facade.hex" />
                </div>
            </div>

            <div class="card flex min-w-0 flex-col gap-[18px] p-[18px] lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:gap-[26px] lg:p-7">
                <div class="grid grid-cols-3 gap-2.5 lg:grid-cols-1 lg:gap-[26px]">
                    <div v-for="k in SLIDERS" :key="k" class="flex flex-col gap-1.5 lg:gap-2.5">
                        <div class="flex flex-col gap-1.5 lg:flex-row lg:items-center lg:justify-between">
                            <label class="lbl" :for="`k${k}`">{{ trans(`calc.${NAMES[k]}`) }}</label>
                            <span class="flex items-center gap-2 text-[15px] font-bold">
                                <input :id="`k${k}`" v-model.number="form[k]" class="inp px-2.5 lg:h-11 lg:w-24 lg:text-right" inputmode="numeric" :aria-invalid="!!form.errors[k] || undefined" @blur="fix" />
                                <span class="hidden lg:inline">{{ mm('').trim() }}</span>
                            </span>
                        </div>
                        <input v-model.number="form[k]" type="range" :min="LIMITS[k][0]" :max="LIMITS[k][1]" step="50" :aria-label="trans(`calc.${NAMES[k]}`)" :aria-valuetext="mm(safe[k])" class="hidden w-full accent-accent lg:block" />
                        <div class="muted hidden justify-between text-xs lg:flex"><span>{{ LIMITS[k][0] }}</span><span>{{ LIMITS[k][1] }}</span></div>
                    </div>
                    <label class="flex flex-col gap-1.5 lg:hidden">
                        <span class="lbl">{{ trans('calc.depth') }}</span>
                        <input v-model.number="form.d" class="inp px-2.5" inputmode="numeric" :aria-invalid="!!form.errors.d || undefined" @blur="fix" />
                    </label>
                </div>
                <span class="muted -mt-2.5 text-xs lg:hidden">{{ trans('calc.mm_hint') }}</span>
                <p v-if="fixedNote" class="-mt-2.5 text-xs text-danger" role="status">{{ fixedNote }}</p>
                <fieldset class="hidden lg:block">
                    <legend class="lbl mb-2.5">{{ trans('calc.depth') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="d in [450, 600, 650]" :key="d" type="button" class="chip" :class="form.d === d && 'chip-on'" :aria-pressed="form.d === d" @click="form.d = d">{{ mm(d) }}</button>
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="lbl mb-2 lg:mb-2.5">{{ trans('calc.doors') }}</legend>
                    <div class="grid grid-cols-3 gap-2 lg:flex lg:flex-wrap">
                        <button v-for="n in [2, 3, 4]" :key="n" type="button" class="chip h-11 justify-center lg:h-9" :class="form.doors === n && 'chip-on'" :aria-pressed="form.doors === n" @click="form.doors = n">
                            <span class="lg:hidden">{{ n }}</span><span class="hidden lg:inline">{{ trans('calc.doors_n', { n: String(n) }) }}</span>
                        </button>
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="lbl mb-2 lg:mb-2.5">{{ trans('calc.material') }}</legend>
                    <div class="flex flex-col gap-2 lg:grid lg:grid-cols-3 lg:gap-2.5">
                        <button
                            v-for="m in materials"
                            :key="m"
                            type="button"
                            class="flex cursor-pointer items-center justify-between rounded-btn px-3.5 py-3 text-left font-[inherit] text-ink lg:items-start lg:py-3.5"
                            :class="form.material === m ? 'border-2 border-accent bg-accent-50' : 'border border-line-strong bg-white'"
                            :aria-pressed="form.material === m"
                            @click="form.material = m"
                        >
                            <span class="flex flex-col lg:gap-1">
                                <b class="font-display text-[15px] font-bold lg:text-base">{{ m }}</b>
                                <span class="muted text-[12.5px] lg:hidden">
                                    {{ surchargePct(formula, m) ? trans(`calc.mat_short.${m}`, { pct: String(surchargePct(formula, m)) }) : trans(`calc.mat_short.${m}`) }}
                                </span>
                                <span class="muted hidden text-[12.5px] lg:inline">{{ trans(`calc.mat.${m}`) }}</span>
                            </span>
                            <Icon v-if="form.material === m" name="check" :stroke="2.5" class="text-accent lg:hidden" />
                        </button>
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="lbl mb-2 lg:mb-2.5">{{ trans('calc.facade') }} · {{ trans(`calc.color.${facade.key}`) }}</legend>
                    <div class="flex flex-wrap gap-2.5">
                        <button
                            v-for="(c, i) in FACADES"
                            :key="c.key"
                            type="button"
                            class="size-11 cursor-pointer rounded-full"
                            :class="form.color === i ? 'border-3 border-accent shadow-[inset_0_0_0_3px_white]' : 'border border-line-strong'"
                            :style="{ background: c.hex }"
                            :aria-label="trans(`calc.color.${c.key}`)"
                            :aria-pressed="form.color === i"
                            @click="form.color = i"
                        />
                    </div>
                </fieldset>
            </div>

            <div class="fixed inset-x-0 bottom-0 z-10 flex flex-col gap-2.5 border-t border-line bg-white px-4 pt-3.5 pb-[18px] lg:static lg:col-start-2 lg:gap-3.5 lg:rounded-card lg:border lg:border-accent lg:bg-accent lg:p-6 lg:text-white">
                <p v-if="err" class="text-[13px] text-danger lg:order-1 lg:rounded-btn lg:bg-white lg:px-3 lg:py-2" role="alert">{{ err }}</p>
                <div class="flex items-baseline justify-between lg:flex-col lg:gap-3.5">
                    <span class="muted text-[13px] lg:text-accent-ondark"><span class="lg:hidden">{{ trans('calc.estimate_short') }}</span><span class="hidden lg:inline">{{ trans('calc.estimate') }}</span></span>
                    <b class="font-display text-[22px] font-extrabold lg:text-[32px] lg:leading-[1.1]" aria-live="polite">{{ price }}</b>
                </div>
                <p class="hidden text-[13.5px] leading-[1.45] text-accent-ondark lg:block">
                    {{ trans('calc.summary', { area: area(safe), n: String(form.doors), mat: form.material }) }}
                </p>
                <button type="submit" class="btn btn-p w-full lg:order-2 lg:h-[52px] lg:bg-white lg:text-accent lg:hover:bg-white lg:hover:text-accent lg:focus-visible:outline-white" :aria-busy="form.processing || undefined" :disabled="form.processing">
                    <span class="lg:hidden">{{ trans('calc.continue') }}</span><span class="hidden lg:inline">{{ trans('calc.send_request') }}</span>
                </button>
                <span class="hidden items-center gap-2 text-[13px] text-accent-ondark lg:order-3 lg:inline-flex"><Icon name="shield" :size="16" />{{ trans('calc.escrow_note') }}</span>
            </div>
        </form>
    </main>
</template>
