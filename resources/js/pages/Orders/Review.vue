<script setup lang="ts">
// Baho va sharh (Sharh.html): umumiy baho (majburiy), 4 mezon (ixtiyoriy), teglar, matn, foto, anonim.
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import Button from '@/components/ui/Button.vue';
import Chip from '@/components/ui/Chip.vue';
import Icon from '@/components/ui/Icon.vue';
import StarInput from '@/components/ui/StarInput.vue';
import { shrink } from '@/lib/image';

const props = defineProps<{ order: { id: number; number: string; type: string; master: string }; tags: string[]; name: string }>();
const CRITERIA = ['quality', 'deadline', 'communication', 'cleanliness'] as const;

const form = useForm<{ rating: number; quality: number; deadline: number; communication: number; cleanliness: number; tags: string[]; body: string; anonymous: boolean; photos: File[] }>({
    rating: 0, quality: 0, deadline: 0, communication: 0, cleanliness: 0, tags: [], body: '', anonymous: false, photos: [],
});
const missing = ref(false);
const subtitle = computed(() => `${props.order.master} · ${props.order.type} #${props.order.number}`);
const toggle = (t: string) => (form.tags = form.tags.includes(t) ? form.tags.filter((x) => x !== t) : [...form.tags, t]);
const pickPhotos = async (e: Event) => (form.photos = await Promise.all(Array.from((e.target as HTMLInputElement).files ?? []).slice(0, 3).map(shrink)));
const reviewError = computed(() => (form.errors as Record<string, string>).review);
const submit = () => {
    missing.value = form.rating === 0;
    if (!missing.value) form.transform((d) => ({ ...d, ...Object.fromEntries(CRITERIA.map((c) => [c, d[c] || null])) })).post(`/buyurtma/${props.order.id}/sharh`, { forceFormData: true });
};
</script>

<template>
    <Head :title="trans('review.title')" />
    <AppHeader class="hidden lg:block" />
    <div class="lg:hidden"><PageBar :title="trans('review.title')" :subtitle="subtitle" :back="`/buyurtma/${order.id}`" /></div>

    <main class="mx-auto box-border flex max-w-[560px] flex-col gap-3.5 px-4 pt-2 pb-10 lg:pt-10">
        <div class="hidden flex-col gap-1 lg:flex">
            <h1 class="text-[28px]">{{ trans('review.title') }}</h1>
            <p class="muted text-sm">{{ subtitle }}</p>
        </div>

        <form class="flex flex-col gap-3.5" @submit.prevent="submit">
            <section class="card flex flex-col items-center gap-2 p-[18px]">
                <b class="text-[15px]">{{ trans('review.overall') }}</b>
                <StarInput v-model="form.rating" :label="trans('review.overall')" :size="40" />
                <span class="text-sm font-semibold text-accent">{{ form.rating ? trans(`review.label.${form.rating}`) : '\u00A0' }}</span>
            </section>

            <section class="card flex flex-col gap-3 p-[18px]">
                <span class="lbl">{{ trans('review.criteria') }}</span>
                <div v-for="c in CRITERIA" :key="c" class="flex items-center justify-between gap-3">
                    <span class="text-sm">{{ trans(`review.${c}`) }}</span>
                    <StarInput v-model="form[c]" :label="trans(`review.${c}`)" />
                </div>
            </section>

            <section class="card flex flex-wrap gap-2 p-[18px]">
                <Chip v-for="t in tags" :key="t" :active="form.tags.includes(t)" @click="toggle(t)">{{ trans(`review.tag.${t}`) }}</Chip>
            </section>

            <section class="card flex flex-col gap-2 p-[18px]">
                <label for="body" class="lbl">{{ trans('review.text') }}</label>
                <textarea id="body" v-model="form.body" rows="4" maxlength="2000" class="inp h-auto py-3" :placeholder="trans('review.text_ph')" />
                <span class="lbl mt-1">{{ trans('review.photos') }}</span>
                <label class="btn btn-s h-11 cursor-pointer has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent"><Icon name="camera" :size="18" />{{ trans('review.add_photo') }}{{ form.photos.length ? ` (${form.photos.length})` : '' }}
                    <input type="file" accept="image/*" multiple class="sr-only" @change="pickPhotos" />
                </label>
            </section>

            <label class="flex cursor-pointer items-center gap-2.5 text-sm">
                <input v-model="form.anonymous" type="checkbox" class="size-[18px] accent-accent" />{{ trans('review.anonymous', { name }) }}
            </label>

            <p v-if="missing" role="alert" class="text-[13px] text-danger">{{ trans('review.rate_all') }}</p>
            <p v-if="reviewError" role="alert" class="text-[13px] text-danger">{{ reviewError }}</p>
            <Button type="submit" block :loading="form.processing">{{ trans('review.submit') }}</Button>
        </form>
    </main>
</template>
