<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, reactive } from 'vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import FurnitureArt from '@/components/FurnitureArt.vue';
import WardrobeSketch from '@/components/WardrobeSketch.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge from '@/components/ui/Badge.vue';
import Icon, { type IconName } from '@/components/ui/Icon.vue';
import MasterCard, { type MasterSummary } from '@/components/ui/MasterCard.vue';
import { millions, money, type Locale } from '@/lib/format';

const props = defineProps<{
    types: { slug: string; name: string; from: number; days: [number, number] }[];
    masters: MasterSummary[];
    verifiedCount: number;
}>();

const locale = computed(() => usePage().props.locale as Locale);
const mln = (t: number) => trans('home.from_mln', { n: millions(t) });

// Hero formasi: tur + o‘lcham -> kalkulyator (shkaf-kupe) yoki so‘rov (boshqa turlar)
const form = reactive({ type: props.types[0]?.slug ?? 'shkaf-kupe', w: '2400', h: '2600' });
const go = () => router.get(`/kalkulyator/${form.type}`, form.type === 'shkaf-kupe' ? { w: form.w, h: form.h } : {});

const steps: { icon: IconName; key: string }[] = [
    { icon: 'ruler', key: 'measure' },
    { icon: 'list', key: 'offers' },
    { icon: 'verified', key: 'choose' },
    { icon: 'shield', key: 'pay' },
];
const splits = [
    { pct: '30%', key: 'advance' },
    { pct: '50%', key: 'production' },
    { pct: '20%', key: 'installation' },
];
</script>

<template>
    <Head />
    <AppHeader />
    <main class="mx-auto box-border flex max-w-[1280px] flex-col gap-10 px-4 pt-2 lg:gap-24 lg:px-8 lg:pt-14">
        <!-- Hero -->
        <section class="flex flex-wrap items-center gap-12">
            <div class="flex min-w-0 flex-[1_1_520px] flex-col gap-4 lg:gap-6">
                <Badge v-if="verifiedCount" kind="verified" class="self-start lg:h-[30px] lg:text-[13.5px]">
                    <span class="lg:hidden">{{ trans('home.hero_badge_short', { n: String(verifiedCount) }) }}</span>
                    <span class="hidden lg:inline">{{ trans('home.hero_badge', { n: String(verifiedCount) }) }}</span>
                </Badge>
                <h1 class="text-[32px] leading-[1.1] tracking-[-0.02em] lg:text-[54px] lg:leading-[1.06] lg:tracking-[-0.025em]">{{ trans('home.hero_title') }}</h1>
                <p class="muted max-w-[560px] text-[15.5px] leading-normal lg:text-lg lg:leading-[1.55]">
                    <span class="hidden lg:inline">{{ trans('home.hero_text_lead') }}</span>{{ ' ' }}{{ trans('home.hero_text') }}
                </p>
                <form class="card flex flex-col gap-3 p-4 lg:flex-row lg:flex-wrap lg:items-end lg:p-[18px] lg:shadow-[0_10px_30px_rgba(60,40,20,.06)]" @submit.prevent="go">
                    <label class="flex flex-col gap-1.5 lg:flex-[1.3_1_160px]">
                        <span class="lbl">{{ trans('home.type') }}</span>
                        <select v-model="form.type" class="inp">
                            <option v-for="t in types" :key="t.slug" :value="t.slug">{{ t.name }}</option>
                        </select>
                    </label>
                    <div class="grid grid-cols-2 gap-2.5 lg:contents">
                        <label class="flex flex-col gap-1.5 lg:flex-[1_1_110px]">
                            <span class="lbl">{{ trans('calc.width_mm') }}</span>
                            <input v-model="form.w" class="inp" inputmode="numeric" :disabled="form.type !== 'shkaf-kupe'" />
                        </label>
                        <label class="flex flex-col gap-1.5 lg:flex-[1_1_110px]">
                            <span class="lbl">{{ trans('calc.height_mm') }}</span>
                            <input v-model="form.h" class="inp" inputmode="numeric" :disabled="form.type !== 'shkaf-kupe'" />
                        </label>
                    </div>
                    <button type="submit" class="btn btn-p w-full lg:w-auto lg:flex-[1_1_140px]">{{ trans('home.get_price') }}</button>
                </form>
                <div class="flex flex-col gap-2.5 text-sm font-semibold text-ink-2 lg:flex-row lg:flex-wrap lg:gap-[22px]">
                    <span class="inline-flex items-center gap-2"><Icon name="shield" :size="18" class="text-accent" />{{ trans('trust.protected') }}</span>
                    <span class="inline-flex items-center gap-2"><Icon name="verified" :size="18" class="text-accent" />{{ trans('home.trust_docs') }}</span>
                    <span class="hidden items-center gap-2 lg:inline-flex"><Icon name="clock" :size="18" class="text-accent" />{{ trans('home.trust_deadline') }}</span>
                </div>
            </div>
            <!-- Illyustratsiya: demo raqamlar (marketing), haqiqiy buyurtma emas -->
            <div class="hidden min-w-0 flex-[1_1_440px] lg:block" aria-hidden="true">
                <div class="relative flex h-[440px] items-end justify-center overflow-hidden rounded-3xl bg-photo-2">
                    <div class="absolute inset-x-0 bottom-0 h-[70px] bg-ill-floor" />
                    <WardrobeSketch :w="2400" :h="2720" :doors="3" color="var(--color-ill-fasad)" :scale="300 / 2400" :frame="8" class="relative mb-10" />
                    <div class="card absolute top-9 left-7 flex items-center gap-3 px-4 py-3.5 shadow-[0_10px_30px_rgba(60,40,20,.12)]">
                        <Avatar initials="AM" :size="40" />
                        <div>
                            <b class="text-sm">Akmal Mebel · {{ trans('home.offer') }}</b>
                            <p class="font-display text-lg font-extrabold">{{ money(860_000_000, locale) }}</p>
                            <span class="muted text-xs">{{ trans('home.demo_meta') }}</span>
                        </div>
                    </div>
                    <div class="card absolute right-6 bottom-14 border-accent bg-accent px-4 py-3.5 text-white shadow-[0_10px_30px_rgba(31,93,76,.25)]">
                        <span class="inline-flex items-center gap-1.5 text-[12.5px] text-accent-ondark"><Icon name="shield" :size="15" />{{ trans('escrow.in_escrow') }}</span>
                        <p class="font-display text-xl font-extrabold">{{ money(430_000_000, locale) }}</p>
                    </div>
                    <div class="card absolute top-[150px] right-[22px] flex items-center gap-2 px-3.5 py-2.5">
                        <Icon name="clock" :size="18" class="text-accent" /><b class="text-[13px]">{{ trans('home.five_offers') }}</b>
                    </div>
                </div>
            </div>
        </section>

        <!-- Mebel turlari -->
        <section id="turlar" class="flex flex-col gap-3.5 lg:gap-6">
            <div class="flex items-end justify-between">
                <h2 class="text-[22px] lg:text-[34px]">
                    <span class="lg:hidden">{{ trans('nav.types') }}</span><span class="hidden lg:inline">{{ trans('home.types_title') }}</span>
                </h2>
                <Link href="/sorov/yangi" class="hidden font-semibold lg:inline">{{ trans('home.all_types') }}</Link>
            </div>
            <div class="grid grid-cols-2 gap-2.5 lg:grid-cols-[repeat(auto-fit,minmax(240px,1fr))] lg:gap-5">
                <Link v-for="t in types" :key="t.slug" :href="`/kalkulyator/${t.slug}`" class="card flex flex-col overflow-hidden text-ink no-underline hover:text-ink">
                    <div class="flex h-[110px] items-end justify-center overflow-hidden bg-photo-2 lg:h-[150px]">
                        <FurnitureArt :slug="t.slug" class="h-[88px] w-[120px] lg:h-[110px] lg:w-[150px]" />
                    </div>
                    <div class="flex flex-col gap-1 p-3 lg:px-[18px] lg:py-4">
                        <b class="font-display text-[15px] font-bold lg:text-[17px]">{{ t.name }}</b>
                        <span class="muted text-[12.5px]">
                            {{ mln(t.from) }}<span class="hidden lg:inline"> · {{ trans('home.days', { from: String(t.days[0]), to: String(t.days[1]) }) }}</span>
                        </span>
                    </div>
                </Link>
            </div>
        </section>

        <!-- Qanday ishlaydi -->
        <section id="qanday" class="flex flex-col gap-[18px] lg:gap-8">
            <h2 class="text-[22px] lg:text-[34px]">{{ trans('nav.how') }}</h2>
            <ol class="m-0 grid list-none gap-[18px] p-0 lg:grid-cols-[repeat(auto-fit,minmax(240px,1fr))] lg:gap-8">
                <li v-for="(s, i) in steps" :key="s.key" class="flex gap-3.5 lg:flex-col">
                    <div class="relative flex size-12 flex-none items-center justify-center rounded-[14px] bg-accent-50 text-accent">
                        <Icon :name="s.icon" :size="24" />
                        <span class="absolute -top-1.5 -right-1.5 size-[22px] rounded-full bg-accent text-center font-display text-xs leading-[22px] font-extrabold text-white">{{ i + 1 }}</span>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <b class="font-display text-base font-bold lg:text-lg">{{ trans(`home.step.${s.key}`) }}</b>
                        <p class="muted text-sm leading-normal">{{ trans(`home.step.${s.key}_text`) }}</p>
                    </div>
                </li>
            </ol>
        </section>

        <!-- Escrow -->
        <section class="on-dark flex flex-col gap-3.5 rounded-[20px] bg-accent p-[22px] text-white lg:flex-row lg:flex-wrap lg:items-center lg:gap-10 lg:rounded-[28px] lg:p-12">
            <div class="flex flex-col gap-3.5 lg:flex-[1_1_340px] lg:gap-4">
                <span class="inline-flex items-center gap-2 text-sm font-semibold text-accent-soft lg:gap-2.5 lg:text-base">
                    <Icon name="shield" :size="22" /><span class="lg:hidden">Escrow</span><span class="hidden lg:inline">{{ trans('home.escrow_label') }}</span>
                </span>
                <h2 class="text-[23px] leading-[1.2] lg:text-4xl lg:leading-[1.15]">
                    <span class="lg:hidden">{{ trans('home.escrow_title_short') }}</span><span class="hidden lg:inline">{{ trans('home.escrow_title') }}</span>
                </h2>
                <p class="hidden text-base leading-[1.55] text-accent-ondark lg:block">{{ trans('home.escrow_text') }}</p>
            </div>
            <div class="grid gap-3.5 lg:flex-[2_1_520px] lg:grid-cols-[repeat(auto-fit,minmax(170px,1fr))]">
                <div v-for="s in splits" :key="s.key" class="flex flex-col gap-2 rounded-2xl border border-white/16 bg-white/8 p-5">
                    <span class="font-display text-[26px] font-extrabold text-accent-soft lg:text-[34px]">{{ s.pct }}</span>
                    <b class="text-base">{{ trans(`order.stage.${s.key}`) }}</b>
                    <p class="text-sm leading-normal text-accent-ondark">{{ trans(`home.split.${s.key}`) }}</p>
                </div>
            </div>
        </section>

        <!-- Eng yaxshi ustalar -->
        <section v-if="masters.length" class="flex flex-col gap-3.5 lg:gap-6">
            <div class="flex items-end justify-between">
                <h2 class="text-[22px] lg:text-[34px]">{{ trans('home.best_masters') }}</h2>
                <Link href="/ustalar" class="hidden font-semibold lg:inline">{{ trans('home.all_masters', { n: String(verifiedCount) }) }}</Link>
            </div>
            <div class="grid gap-5 lg:grid-cols-[repeat(auto-fit,minmax(300px,1fr))]">
                <MasterCard v-for="(m, i) in masters" :key="m.id" :master="m" :href="`/ustalar/${m.id}`" :class="i > 0 && 'hidden lg:flex'" />
            </div>
        </section>
    </main>
    <AppFooter class="hidden lg:block" />
    <div class="h-10 lg:hidden" />
</template>
