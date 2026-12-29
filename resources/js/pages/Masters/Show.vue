<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge from '@/components/ui/Badge.vue';
import Chip from '@/components/ui/Chip.vue';
import { askText } from '@/lib/confirm';
import { money, moneyRange, type Locale } from '@/lib/format';
import Icon from '@/components/ui/Icon.vue';
import MasterCard, { type MasterSummary } from '@/components/ui/MasterCard.vue';

const props = defineProps<{
    reviewOrderId: number | null;
    questions: { id: number; body: string; answer: string; date: string }[];
    specialties: { name: string; done: number; rating: number | null; photos: number; from: number | null }[];
    hours: { days: number[]; from: string; to: string } | null;
    lead: { min: number; max: number } | null;
    warrantyTerms: string | null;
    social: { kind: 'telegram' | 'instagram'; handle: string; url: string }[];
    favorite: boolean;
    response: { minutes: number; count: number } | null;
    recommend: { percent: number | null; total: number; quotes: { id: number; rating: number; body: string; author: string | null }[] };
    payShares: number[];
    history: { id: number; month: string; type: string; district: string; rating: number | null }[];
    awards: string[];
    stats: { closed: number; repeat: number; smooth: number | null; since: string | null };
    prices: { type: string; min: number; max: number; count: number }[];
    certificates: { id: number; title: string; issuer: string | null; year: number | null; url: string }[];
    filters: { stars: number | null; photos: boolean };
    phone: string | null;
    similar: MasterSummary[];
    distribution: { stars: number; count: number }[];
    master: MasterSummary & { since: number | null; warranty: number; areas: string[]; types: string[] };
    portfolio: { id: number; caption: string; typeId: number | null; type: string | null; url: string | null; full: string | null }[];
    reviews: { id: number; rating: number; body: string | null; tags: string[]; author: string | null; date: string; photos: string[]; reply: string | null }[];
}>();
const total = computed(() => props.distribution.reduce((a, d) => a + d.count, 0));
// Sharh filtri: faqat sharhlar ro‘yxati qayta yuklanadi, sahifa joyida qoladi
const filter = (stars: number | null, photos: boolean) =>
    router.get(window.location.pathname, { baho: stars ?? undefined, foto: photos ? 1 : undefined }, { only: ['reviews', 'filters'], preserveState: true, preserveScroll: true, replace: true });
const STEPS = ['advance', 'measurement', 'estimate', 'production', 'installation', 'acceptance'];
// Ish namunalari: tur bo‘yicha filtr va kattalashtirib ko‘rish
const workType = ref<number | null>(null);
const workTypes = computed(() => [...new Map(props.portfolio.filter((p) => p.typeId && p.type).map((p) => [p.typeId as number, p.type as string] as [number, string])).entries()]);
const works = computed(() => props.portfolio.filter((p) => workType.value === null || p.typeId === workType.value));
const zoom = ref<{ url: string; caption: string } | null>(null);
const showZoom = (el: unknown) => el instanceof HTMLDialogElement && !el.open && el.showModal();
// Mehmon kirgach shu ustaga qaytadi (UX-117)
const loginUrl = `/kirish?qaytish=/ustalar/${props.master.id}`;
const toggleFavorite = () => (usePage().props.auth?.user ? router.post(`/ustalar/${props.master.id}/saralash`, {}, { preserveScroll: true }) : router.visit(loginUrl));
// Qidiruv tizimlari va ulashish oldindan ko‘rinishi uchun qisqa tavsif
const description = computed(() =>
    [props.master.district, props.master.types.join(', '), props.master.reviews ? `★ ${String(props.master.rating).replace('.', ',')} (${props.master.reviews})` : null].filter(Boolean).join(' · '));
// Median vaqtni tushunarli oraliqqa aylantiramiz (aniq daqiqa ko‘rsatish chalg‘itadi)
const responseKey = computed(() => {
    const m = props.response?.minutes;
    return m === undefined ? null : m <= 60 ? 'hour' : m <= 180 ? 'three' : m <= 1440 ? 'day' : 'later';
});
const ask = useForm({ body: '' });
const asked = ref(false);
const sendQuestion = () => ask.post(`/ustalar/${props.master.id}/savol`, { preserveScroll: true, onSuccess: () => { asked.value = true; ask.reset(); } });
const REASONS = ['fraud', 'off_platform', 'quality', 'fake_reviews', 'other'];
const reporting = ref(false);
const sent = ref(false);
const report = useForm({ reason: 'fraud', note: '' });
const sendReport = () =>
    report.post(`/ustalar/${props.master.id}/shikoyat`, {
        preserveScroll: true,
        onSuccess: () => {
            sent.value = true;
            reporting.value = false;
            report.reset();
        },
    });
const locale = computed(() => usePage().props.locale as Locale);
// Haqorat, telefon raqami yoki begona foto: shikoyat moderatorga boradi (FUNC-17)
const reportReview = async (id: number) => {
    const note = await askText(trans('report.review_prompt'));
    if (note !== null) router.post(`/ustalar/${props.master.id}/shikoyat`, { reason: 'other', review_id: id, note }, { preserveScroll: true });
};
const reviewError = computed(() => (usePage().props.errors as Record<string, string | undefined>).reason);
const copied = ref(false);
// Telefonda tizim ulashish oynasi, kompyuterda havolani nusxalash
const share = async () => {
    const data = { title: props.master.name, url: window.location.href };
    try {
        if (navigator.share) {
            await navigator.share(data);
            return;
        }
        await navigator.clipboard.writeText(data.url);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2500);
    } catch {
        // foydalanuvchi ulashishni bekor qilgan — hech narsa qilinmaydi
    }
};
const PH = ['bg-photo', 'bg-photo-3', 'bg-photo-4'];
</script>

<template>
    <Head :title="master.name">
        <meta head-key="description" name="description" :content="description" />
    </Head>
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[1200px] flex-col gap-6 px-4 py-6 lg:gap-10 lg:px-10 lg:py-12">
        <Link href="/ustalar" class="muted text-[13px]">← {{ trans('nav.masters') }}</Link>

        <header class="card flex flex-col gap-4 p-5 lg:p-8">
            <div class="flex flex-wrap items-center gap-4">
                <Avatar :initials="master.initials" :color="master.color" :size="72" />
                <div class="flex min-w-[10rem] flex-1 flex-col gap-1">
                    <h1 class="text-[26px] lg:text-[36px]">{{ master.name }}</h1>
                    <span class="muted">{{ master.district }}</span>
                </div>
                <div class="flex flex-wrap gap-2 max-sm:w-full">
                <a v-if="phone" :href="`tel:+${phone.replace(/\D/g, '')}`" class="btn btn-p h-11 flex-none no-underline">
                    <Icon name="phone" :size="18" />{{ trans('track.call') }}
                </a>
                <Link :href="`/sorov/yangi?usta=${master.id}`" class="btn btn-p h-11 flex-none no-underline">{{ trans('master.send_request') }}</Link>
                <button type="button" class="btn btn-s h-11 flex-none" :aria-pressed="favorite" @click="toggleFavorite">
                    <Icon name="bookmark" :size="18" />{{ favorite ? trans('favorites.saved') : trans('favorites.save') }}
                </button>
                <button type="button" class="btn btn-s h-11 flex-none" @click="share">
                    <Icon name="share" :size="18" />{{ copied ? trans('master.link_copied') : trans('master.share') }}
                </button>
                </div>
            </div>
            <div class="flex flex-wrap gap-1.5">
                <Badge v-if="master.verified" kind="verified">{{ trans('trust.verified') }}</Badge>
                <Badge kind="rating" :rating="master.rating" :count="master.reviews" />
                <Badge kind="wood">{{ trans('trust.orders_done_n', { n: String(master.orders) }) }}</Badge>
                <Badge v-if="master.since" kind="wood">{{ trans('trust.experience_n', { n: String(new Date().getFullYear() - master.since) }) }}</Badge>
                <Badge kind="wood">{{ trans('offer.warranty_n', { n: String(master.warranty) }) }}</Badge>
            </div>
        </header>

        <section v-if="specialties.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.specialty') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="s in specialties" :key="s.name" class="card flex flex-col gap-1.5 p-5">
                    <b class="text-[16px]">{{ s.name }}</b>
                    <span class="muted text-[13px]">
                        {{ [s.done ? trans('master.specialty_done', { n: String(s.done) }) : null, s.photos ? trans('master.specialty_photos', { n: String(s.photos) }) : null].filter(Boolean).join(' · ') || trans('master.specialty_none') }}
                    </span>
                    <span v-if="s.from" class="text-[14px] font-semibold">{{ trans('master.from_price', { price: money(s.from, locale) }) }}</span>
                    <Badge v-if="s.rating" kind="rating" :rating="s.rating" />
                </div>
            </div>
            <p v-if="specialties.some((s) => s.from)" class="muted text-[13px]">{{ trans('master.from_price_note') }}</p>
        </section>

        <section v-if="master.areas.length" class="grid gap-5 lg:grid-cols-2">
            <div class="flex flex-col gap-2.5">
                <h2 class="text-[18px]">{{ trans('master.areas') }}</h2>
                <div class="flex flex-wrap gap-2"><Badge v-for="a in master.areas" :key="a" kind="wood">{{ a }}</Badge></div>
            </div>
        </section>

        <section class="flex flex-col gap-2.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.contacts') }}</h2>
            <ul class="flex flex-col gap-2 text-[15px]">
                <li><Link :href="`/sorov/yangi?usta=${master.id}`" class="font-semibold underline">{{ trans('master.send_request') }}</Link> <span class="muted">— {{ trans('contacts.request') }}</span></li>
                <li v-if="phone"><a :href="`tel:+${phone.replace(/\D/g, '')}`" class="font-semibold underline">{{ phone }}</a></li>
                <li v-for="s in social" :key="s.kind"><span class="muted">{{ trans(`contacts.${s.kind}`) }}:</span> <a :href="s.url" target="_blank" rel="noopener noreferrer" class="font-semibold underline">{{ s.handle }}</a></li>
            </ul>
            <p v-if="!phone" class="muted text-[13px]">{{ trans('contacts.locked') }}</p>
        </section>

        <section v-if="recommend.percent !== null || recommend.quotes.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.recommend') }}</h2>
            <p v-if="recommend.percent !== null" class="text-[16px]"><b>{{ trans('recommend.percent', { p: String(recommend.percent) }) }}</b> <span class="muted text-[13px]">({{ trans('recommend.of', { n: String(recommend.total) }) }})</span></p>
            <div class="grid gap-3 lg:grid-cols-3">
                <blockquote v-for="q in recommend.quotes" :key="q.id" class="card flex flex-col gap-2 p-5">
                    <Badge kind="rating" :rating="q.rating" />
                    <p>“{{ q.body }}”</p>
                    <footer class="muted text-[13px]">— {{ q.author ?? trans('master.client') }}</footer>
                </blockquote>
            </div>
        </section>

        <section class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.pay_guarantee') }}</h2>
            <p>{{ trans('payg.lead') }}</p>
            <ol class="grid gap-3 lg:grid-cols-3">
                <li v-for="(s, i) in ['advance', 'production', 'installation']" :key="s" class="card flex flex-col gap-1 p-5">
                    <span class="font-display text-[26px] font-extrabold">{{ payShares[i] }}%</span>
                    <b class="text-[15px]">{{ trans(`order.stage.${s}`) }}</b>
                    <span class="muted text-[13px]">{{ trans(`payg.${s}`) }}</span>
                </li>
            </ol>
            <p class="muted text-[13px]">{{ trans('payg.dispute') }}</p>
        </section>

        <section v-if="history.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.history') }}</h2>
            <ol class="flex flex-col">
                <li v-for="h in history" :key="h.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-sand-200 py-3 first:border-0">
                    <span class="muted w-[72px] text-[14px]">{{ h.month }}</span>
                    <b class="text-[15px]">{{ h.type }}</b>
                    <span class="muted text-[14px]">{{ h.district }}</span>
                    <Badge v-if="h.rating" kind="rating" :rating="h.rating" />
                </li>
            </ol>
            <p class="muted text-[13px]">{{ trans('history.note') }}</p>
        </section>

        <section v-if="awards.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.awards') }}</h2>
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="a in awards" :key="a" class="card flex items-start gap-3 p-5">
                    <Icon name="shield" :size="26" class="mt-0.5 text-accent" />
                    <span class="flex flex-col gap-0.5">
                        <b class="text-[15px]">{{ trans(`award.${a}`) }}</b>
                        <span class="muted text-[13px]">{{ trans(`award.${a}_hint`) }}</span>
                    </span>
                </li>
            </ul>
            <p class="muted text-[13px]">{{ trans('award.note') }}</p>
        </section>

        <section v-if="stats.closed || stats.repeat || stats.smooth !== null || stats.since" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.stats') }}</h2>
            <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div v-if="stats.closed" class="card flex flex-col gap-1 p-5"><dd class="font-display text-[26px] font-extrabold">{{ stats.closed }}</dd><dt class="muted text-[13px]">{{ trans('stats.closed') }}</dt></div>
                <div v-if="stats.repeat" class="card flex flex-col gap-1 p-5"><dd class="font-display text-[26px] font-extrabold">{{ stats.repeat }}</dd><dt class="muted text-[13px]">{{ trans('stats.repeat') }}</dt></div>
                <div v-if="stats.smooth !== null" class="card flex flex-col gap-1 p-5"><dd class="font-display text-[26px] font-extrabold">{{ stats.smooth }}%</dd><dt class="muted text-[13px]">{{ trans('stats.smooth') }}</dt></div>
                <div v-if="stats.since" class="card flex flex-col gap-1 p-5"><dd class="font-display text-[26px] font-extrabold">{{ stats.since }}</dd><dt class="muted text-[13px]">{{ trans('stats.since') }}</dt></div>
            </dl>
        </section>

        <section v-if="responseKey" class="flex flex-col gap-2.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.response') }}</h2>
            <p class="text-[16px]"><b>{{ trans(`response.${responseKey}`) }}</b></p>
            <p class="muted text-[13px]">{{ trans('response.note', { n: String(response?.count) }) }}</p>
        </section>

        <section v-if="master.warranty || warrantyTerms" class="flex flex-col gap-2.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.warranty_terms') }}</h2>
            <p v-if="master.warranty" class="text-[16px]"><b>{{ trans('master.process_warranty', { n: String(master.warranty) }) }}</b></p>
            <p v-if="warrantyTerms" class="whitespace-pre-line">{{ warrantyTerms }}</p>
        </section>

        <section v-if="lead" class="flex flex-col gap-2.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.lead') }}</h2>
            <p class="text-[16px]"><b>{{ lead.min === lead.max ? trans('lead.days_one', { n: String(lead.min) }) : trans('lead.days_range', { a: String(lead.min), b: String(lead.max) }) }}</b></p>
            <p class="muted text-[13px]">{{ trans('lead.note') }}</p>
        </section>

        <section v-if="hours" class="flex flex-col gap-2.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.hours') }}</h2>
            <p class="text-[16px]"><b>{{ hours.days.map((d) => trans(`day.${d}`)).join(', ') }}</b> · {{ hours.from }}–{{ hours.to }}</p>
        </section>

        <section class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.process') }}</h2>
            <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="(s, i) in STEPS" :key="s" class="card flex gap-3 p-5">
                    <span class="font-display text-[22px] font-extrabold text-accent">{{ i + 1 }}</span>
                    <span class="flex flex-col gap-0.5">
                        <b class="text-[15px]">{{ trans(`order.stage.${s}`) }}</b>
                        <span class="muted text-[13px]">{{ trans(`master.process_${s}`) }}</span>
                    </span>
                </li>
            </ol>
        </section>

        <section v-if="prices.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.prices') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="p in prices" :key="p.type" class="card flex flex-col gap-1 p-4">
                    <b class="text-[15px]">{{ p.type }}</b>
                    <span class="font-display text-[18px] font-extrabold">{{ p.min === p.max ? money(p.min, locale) : moneyRange(p.min, p.max, locale) }}</span>
                    <span class="muted text-[13px]">{{ trans('trust.orders_n', { n: String(p.count) }) }}</span>
                </div>
            </div>
            <p class="muted text-[13px]">{{ trans('master.prices_note') }}</p>
        </section>

        <section v-if="certificates.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.certificates') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <a v-for="c in certificates" :key="c.id" :href="c.url" target="_blank" rel="noopener" class="card flex items-center gap-3 p-4 no-underline">
                    <Icon name="file" :size="24" />
                    <span class="flex min-w-0 flex-col">
                        <b class="text-[15px]">{{ c.title }}</b>
                        <span class="muted text-[13px]">{{ [c.issuer, c.year].filter(Boolean).join(', ') }}</span>
                    </span>
                </a>
            </div>
        </section>

        <section v-if="portfolio.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.portfolio') }}</h2>
            <div v-if="workTypes.length > 1" class="flex flex-wrap gap-2" role="group" :aria-label="trans('master.portfolio')">
                <Chip :active="workType === null" @click="workType = null">{{ trans('master.all') }}</Chip>
                <Chip v-for="[id, name] in workTypes" :key="id" :active="workType === id" @click="workType = id">{{ name }}</Chip>
            </div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <figure v-for="(p, i) in works" :key="p.id" class="flex flex-col gap-1.5">
                    <component :is="p.url ? 'button' : 'div'" :type="p.url ? 'button' : undefined" class="ph aspect-square" :class="[PH[i % 3], p.url && 'cursor-zoom-in']" :aria-label="p.url ? trans('master.zoom') : undefined" @click="p.url && (zoom = { url: p.full ?? p.url, caption: p.caption })">
                        <img v-if="p.url" :src="p.url" :alt="p.caption" loading="lazy" class="size-full rounded-[10px] object-cover" />
                        <template v-else>{{ p.caption }}</template>
                    </component>
                    <figcaption v-if="p.url" class="muted text-[13px]">{{ p.caption }}</figcaption>
                </figure>
            </div>
        </section>

        <!-- Native dialog: fokus ichkarida qoladi, yopilganda rasmga qaytadi (UX-11) -->
        <dialog v-if="zoom" :ref="showZoom" class="on-dark m-0 flex h-dvh max-h-none w-screen max-w-none items-center justify-center bg-black/80 p-4" :aria-label="zoom.caption" @click="($event.currentTarget as HTMLDialogElement).close()" @close="zoom = null">
            <img :src="zoom.url" :alt="zoom.caption" class="max-h-full max-w-full rounded-[10px] object-contain" />
            <button type="button" class="ib absolute right-4 top-4 size-11 bg-white" :aria-label="trans('master.close')" autofocus><Icon name="close" :size="20" /></button>
        </dialog>

        <section class="flex flex-col gap-3.5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.reviews') }}</h2>
                <Link v-if="reviewOrderId" :href="`/buyurtma/${reviewOrderId}/sharh`" class="btn btn-s h-11">{{ trans('master.write_review') }}</Link>
            </div>
            <div v-if="total" class="card flex flex-col gap-2 p-5 lg:max-w-[480px]" role="group" :aria-label="trans('master.distribution')">
                <div v-for="d in distribution" :key="d.stars" class="flex items-center gap-3 text-[13px]">
                    <span class="w-4 text-right font-semibold">{{ d.stars }}</span>
                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-sand-200">
                        <div class="h-full rounded-full bg-accent" :style="{ width: `${(d.count / total) * 100}%` }" />
                    </div>
                    <span class="muted w-8">{{ d.count }}</span>
                </div>
            </div>
            <div v-if="total" class="flex flex-wrap gap-2" role="group" :aria-label="trans('master.filter')">
                <Chip :active="!filters.stars && !filters.photos" @click="filter(null, false)">{{ trans('master.all') }}</Chip>
                <Chip v-for="n in [5, 4, 3, 2, 1]" :key="n" :active="filters.stars === n" @click="filter(n, filters.photos)">★ {{ n }}</Chip>
                <Chip :active="filters.photos" @click="filter(filters.stars, !filters.photos)">{{ trans('master.with_photo') }}</Chip>
            </div>
            <p v-if="!reviews.length" class="muted">{{ trans('master.no_reviews') }}</p>
            <p v-if="reviewError && !reporting" class="text-[13px] text-danger" role="alert">{{ reviewError }}</p>
            <article v-for="r in reviews" :key="r.id" class="card flex flex-col gap-2 p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <Badge kind="rating" :rating="r.rating" />
                    <b>{{ r.author ?? trans('master.client') }}</b>
                    <span class="muted text-[13px]">{{ r.date }}</span>
                </div>
                <p v-if="r.body">{{ r.body }}</p>
                <div v-if="r.photos.length" class="flex flex-wrap gap-2">
                    <a v-for="(u, i) in r.photos" :key="u" :href="u" target="_blank" rel="noopener"><img :src="u" :alt="trans('seller.orders.photo_n', { n: String(i + 1) })" loading="lazy" class="size-24 rounded-[10px] object-cover" /></a>
                </div>
                <div v-if="r.tags.length" class="flex flex-wrap gap-1.5">
                    <Badge v-for="t in r.tags" :key="t" kind="wood">{{ trans(`review.tag.${t}`) }}</Badge>
                </div>
                <div v-if="r.reply" class="rounded-[10px] bg-sand p-3.5">
                    <b class="text-[13px]">{{ trans('review.reply_by', { name: master.name }) }}</b>
                    <p class="mt-1 whitespace-pre-line text-[14px]">{{ r.reply }}</p>
                </div>
                <button v-if="$page.props.auth?.user" type="button" class="muted min-h-11 self-start text-[13px] underline" @click="reportReview(r.id)">{{ trans('report.review') }}</button>
            </article>
        </section>

        <section class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('question.title') }}</h2>
            <article v-for="q in questions" :key="q.id" class="card flex flex-col gap-2 p-5">
                <b>{{ q.body }}</b>
                <p>{{ q.answer }}</p>
                <span class="muted text-[13px]">{{ q.date }}</span>
            </article>
            <p v-if="!questions.length" class="muted">{{ trans('question.empty') }}</p>
            <p v-if="asked" class="text-[14px] text-success" role="status">{{ trans('question.sent') }}</p>
            <form v-else-if="$page.props.auth?.user" class="flex flex-col gap-2 lg:max-w-[560px]" @submit.prevent="sendQuestion">
                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('question.label') }}</span>
                    <textarea v-model="ask.body" rows="2" maxlength="500" required class="inp h-auto py-3" />
                </label>
                <p v-if="ask.errors.body" class="text-[13px] text-danger" role="alert">{{ ask.errors.body }}</p>
                <button type="submit" class="btn btn-s h-11 self-start" :disabled="ask.processing">{{ trans('question.submit') }}</button>
            </form>
            <Link v-else :href="loginUrl" class="btn btn-s h-11 self-start">{{ trans('question.login') }}</Link>
        </section>

        <section v-if="similar.length" class="flex flex-col gap-3.5">
            <h2 class="text-[22px] lg:text-[28px]">{{ trans('master.similar') }}</h2>
            <div class="grid gap-5 lg:grid-cols-3">
                <MasterCard v-for="m in similar" :key="m.id" :master="m" :href="`/ustalar/${m.id}`" />
            </div>
        </section>

        <section class="flex flex-col gap-3">
            <p v-if="sent" class="text-[14px] text-success" role="status">{{ trans('report.sent') }}</p>
            <button v-else-if="!reporting" type="button" class="muted min-h-11 self-start text-[13px] underline" @click="$page.props.auth?.user ? (reporting = true) : router.visit(loginUrl)">{{ trans('report.open') }}</button>
            <form v-else class="card flex flex-col gap-3 p-5 lg:max-w-[560px]" @submit.prevent="sendReport">
                <h2 class="text-[18px]">{{ trans('report.title') }}</h2>
                <label class="flex flex-col gap-2">
                    <span class="lbl">{{ trans('report.reason_label') }}</span>
                    <select v-model="report.reason" class="inp">
                        <option v-for="r in REASONS" :key="r" :value="r">{{ trans(`report.reason.${r}`) }}</option>
                    </select>
                    <span v-if="report.errors.reason" class="text-[13px] text-danger">{{ report.errors.reason }}</span>
                </label>
                <label class="flex flex-col gap-2">
                    <span class="lbl">{{ trans('report.note') }}</span>
                    <textarea v-model="report.note" rows="3" maxlength="1000" class="inp h-auto py-3" />
                </label>
                <div class="flex gap-2">
                    <button type="submit" class="btn btn-p h-11" :disabled="report.processing">{{ trans('report.submit') }}</button>
                    <button type="button" class="btn btn-s h-11" @click="reporting = false">{{ trans('report.cancel') }}</button>
                </div>
            </form>
        </section>
    </main>
    <AppFooter class="hidden lg:block" />
    <div class="h-10 lg:hidden" />
</template>
