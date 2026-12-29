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

    <!-- Mobil: Kalkulyator-mobil -->
    <div class="relative min-h-dvh pb-[140px] lg:hidden">
        <PageBar :title="trans('calc.title')" :subtitle="trans('calc.step1')" back="/" />
        <form class="flex flex-col gap-3.5 px-4 pt-2" @submit.prevent="submit">
            <div class="card relative box-border flex h-[230px] items-end justify-center bg-sand-100 px-5 pt-[30px] pb-[18px]">
                <span class="absolute inset-x-0 top-2.5 text-center text-xs font-semibold text-ink-muted">{{ trans('measurement.mm', { n: String(safe.w) }) }}</span>
                <span class="absolute top-1/2 left-3.5 origin-top-left -rotate-90 text-xs font-semibold text-ink-muted">{{ trans('measurement.mm', { n: String(safe.h) }) }}</span>
                <WardrobeSketch :w="safe.w" :h="safe.h" :doors="form.doors" :color="facade.hex" :scale="170 / 2400" />
            </div>
            <div class="card flex flex-col gap-[18px] p-[18px]">
                <div class="grid grid-cols-3 gap-2.5">
                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans('calc.width') }}</span>
                        <input v-model.number="form.w" class="inp px-2.5" inputmode="numeric" @blur="fix" :aria-invalid="!!form.errors.w || undefined" />
                    </label>
                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans('calc.height') }}</span>
                        <input v-model.number="form.h" class="inp px-2.5" inputmode="numeric" @blur="fix" :aria-invalid="!!form.errors.h || undefined" />
                    </label>
                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans('calc.depth') }}</span>
                        <input v-model.number="form.d" class="inp px-2.5" inputmode="numeric" @blur="fix" :aria-invalid="!!form.errors.d || undefined" />
                    </label>
                </div>
                <span class="muted -mt-2.5 text-xs">{{ trans('calc.mm_hint') }}</span>
                <p v-if="fixedNote" class="-mt-2.5 text-xs text-danger" role="status">{{ fixedNote }}</p>
                <fieldset class="flex flex-col gap-2">
                    <legend class="lbl mb-2">{{ trans('calc.doors') }}</legend>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="n in [2, 3, 4]"
                            :key="n"
                            type="button"
                            class="chip h-11 justify-center"
                            :class="form.doors === n && 'chip-on'"
                            :aria-pressed="form.doors === n"
                            @click="form.doors = n"
                        >
                            {{ n }}
                        </button>
                    </div>
                </fieldset>
                <fieldset class="flex flex-col gap-2">
                    <legend class="lbl mb-2">{{ trans('calc.material') }}</legend>
                    <button
                        v-for="m in materials"
                        :key="m"
                        type="button"
                        class="flex cursor-pointer items-center justify-between rounded-btn px-3.5 py-3 text-left font-[inherit] text-ink"
                        :class="form.material === m ? 'border-2 border-accent bg-accent-50' : 'border border-line-strong bg-white'"
                        :aria-pressed="form.material === m"
                        @click="form.material = m"
                    >
                        <span>
                            <b class="font-display text-[15px] font-bold">{{ m }}</b>
                            <span class="muted block text-[12.5px]">
                                {{ surchargePct(formula, m) ? trans(`calc.mat_short.${m}`, { pct: String(surchargePct(formula, m)) }) : trans(`calc.mat_short.${m}`) }}
                            </span>
                        </span>
                        <Icon v-if="form.material === m" name="check" :stroke="2.5" class="text-accent" />
                    </button>
                </fieldset>
                <fieldset class="flex flex-col gap-2">
                    <legend class="lbl mb-2">{{ trans('calc.facade') }} · {{ trans(`calc.color.${facade.key}`) }}</legend>
                    <div class="flex gap-2.5">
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
            <div class="fixed inset-x-0 bottom-0 flex flex-col gap-2.5 border-t border-line bg-white px-4 pt-3.5 pb-[18px]">
                <p v-if="err" class="text-[13px] text-danger" role="alert">{{ err }}</p>
                <div class="flex items-baseline justify-between">
                    <span class="muted text-[13px]">{{ trans('calc.estimate_short') }}</span>
                    <b class="font-display text-[22px] font-extrabold" aria-live="polite">{{ price }}</b>
                </div>
                <button type="submit" class="btn btn-p w-full" :aria-busy="form.processing || undefined" :disabled="form.processing">{{ trans('calc.continue') }}</button>
            </div>
        </form>
    </div>

    <!-- Desktop: Kalkulyator-desktop -->
    <div class="hidden lg:block">
        <AppHeader />
        <main class="mx-auto box-border flex max-w-[1280px] flex-col gap-6 px-8 pt-7 pb-16">
            <div class="flex flex-col gap-2">
                <span class="sec">{{ trans('calc.sec') }}</span>
                <h1 class="text-[34px]">{{ trans('calc.heading') }}</h1>
                <p class="muted text-[15px]">{{ trans('calc.lead') }}</p>
            </div>
            <form class="flex flex-wrap items-start gap-6" @submit.prevent="submit">
                <div class="card flex min-w-0 flex-[999_1_520px] flex-col gap-[26px] p-7">
                    <div v-for="k in SLIDERS" :key="k" class="flex flex-col gap-2.5">
                        <div class="flex items-center justify-between">
                            <label class="lbl" :for="`k${k}`">{{ trans(`calc.${NAMES[k]}`) }}</label>
                            <span class="flex items-center gap-2 text-[15px] font-bold">
                                <input v-model.number="form[k]" class="inp h-11 w-24 px-2.5 text-right" inputmode="numeric" :aria-label="`${trans(`calc.${NAMES[k]}`)}, ${mm('').trim()}`" :aria-invalid="!!form.errors[k] || undefined" @blur="fix" />
                                {{ mm('').trim() }}
                            </span>
                        </div>
                        <input :id="`k${k}`" v-model.number="form[k]" type="range" :min="LIMITS[k][0]" :max="LIMITS[k][1]" step="50" :aria-valuetext="mm(safe[k])" class="w-full accent-accent" />
                        <div class="muted flex justify-between text-xs"><span>{{ LIMITS[k][0] }}</span><span>{{ LIMITS[k][1] }}</span></div>
                    </div>
                    <p v-if="fixedNote" class="-mt-2.5 text-xs text-danger" role="status">{{ fixedNote }}</p>
                    <fieldset class="flex flex-col gap-2.5">
                        <legend class="lbl mb-2.5">{{ trans('calc.depth') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="d in [450, 600, 650]" :key="d" type="button" class="chip" :class="form.d === d && 'chip-on'" :aria-pressed="form.d === d" @click="form.d = d">{{ trans('measurement.mm', { n: String(d) }) }}</button>
                        </div>
                    </fieldset>
                    <fieldset class="flex flex-col gap-2.5">
                        <legend class="lbl mb-2.5">{{ trans('calc.doors') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            <button v-for="n in [2, 3, 4]" :key="n" type="button" class="chip" :class="form.doors === n && 'chip-on'" :aria-pressed="form.doors === n" @click="form.doors = n">
                                {{ trans('calc.doors_n', { n: String(n) }) }}
                            </button>
                        </div>
                    </fieldset>
                    <fieldset class="flex flex-col gap-2.5">
                        <legend class="lbl mb-2.5">{{ trans('calc.material') }}</legend>
                        <div class="grid grid-cols-3 gap-2.5">
                            <button
                                v-for="m in materials"
                                :key="m"
                                type="button"
                                class="flex cursor-pointer flex-col items-start gap-1 rounded-btn p-3.5 text-left font-[inherit] text-ink"
                                :class="form.material === m ? 'border-2 border-accent bg-accent-50' : 'border border-line-strong bg-white'"
                                :aria-pressed="form.material === m"
                                @click="form.material = m"
                            >
                                <b class="font-display text-base font-bold">{{ m }}</b>
                                <span class="muted text-[12.5px]">{{ trans(`calc.mat.${m}`) }}</span>
                            </button>
                        </div>
                    </fieldset>
                    <fieldset class="flex flex-col gap-2.5">
                        <legend class="lbl mb-2.5">{{ trans('calc.facade') }} · {{ trans(`calc.color.${facade.key}`) }}</legend>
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
                <aside class="flex min-w-0 flex-[1_1_380px] flex-col gap-5">
                    <div class="card flex flex-col gap-4 p-6">
                        <div class="flex items-center justify-between">
                            <b class="text-[15px]">{{ trans('calc.sketch') }}</b><span class="muted text-[13px]">{{ safe.w }} × {{ safe.h }} × {{ safe.d }}</span>
                        </div>
                        <div class="relative box-border flex h-[340px] items-end justify-center rounded-btn bg-sand-100 p-5">
                            <div class="absolute inset-x-0 top-3 text-center text-xs font-semibold text-ink-muted">{{ mm(safe.w) }}</div>
                            <WardrobeSketch :w="safe.w" :h="safe.h" :doors="form.doors" :color="facade.hex" />
                        </div>
                    </div>
                    <div class="on-dark card flex flex-col gap-3.5 border-accent bg-accent p-6 text-white">
                        <span class="text-[13px] text-accent-ondark">{{ trans('calc.estimate') }}</span>
                        <p class="font-display text-[32px] leading-[1.1] font-extrabold" aria-live="polite">{{ price }}</p>
                        <p class="text-[13.5px] leading-[1.45] text-accent-ondark">
                            {{ trans('calc.summary', { area: area(safe), n: String(form.doors), mat: form.material }) }}
                        </p>
                        <p v-if="err" class="rounded-btn bg-white px-3 py-2 text-[13px] text-danger" role="alert">{{ err }}</p>
                        <button type="submit" class="btn h-[52px] bg-white text-accent" :aria-busy="form.processing || undefined" :disabled="form.processing">
                            {{ trans('calc.send_request') }}
                        </button>
                        <span class="inline-flex items-center gap-2 text-[13px] text-accent-ondark"><Icon name="shield" :size="16" />{{ trans('calc.escrow_note') }}</span>
                    </div>
                </aside>
            </form>
        </main>
    </div>
</template>
