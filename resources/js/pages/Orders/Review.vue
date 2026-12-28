<script setup lang="ts">
// Baho va sharh (Sharh.html): umumiy baho, 4 mezon, teglar, matn, foto, anonim.
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import Button from '@/components/ui/Button.vue';
import Chip from '@/components/ui/Chip.vue';
import Icon from '@/components/ui/Icon.vue';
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
    missing.value = [form.rating, ...CRITERIA.map((c) => form[c])].some((v) => v === 0);
    if (!missing.value) form.post(`/buyurtma/${props.order.id}/sharh`, { forceFormData: true });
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
                <div class="flex gap-1.5" role="radiogroup" :aria-label="trans('review.overall')">
                    <button v-for="i in 5" :key="i" type="button" role="radio" :aria-checked="form.rating === i" :aria-label="String(i)" class="cursor-pointer border-0 bg-transparent p-0.5" @click="form.rating = i">
                        <svg width="40" height="40" viewBox="0 0 24 24"><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z" :class="i <= form.rating ? 'fill-star' : 'fill-line-track'" /></svg>
                    </button>
                </div>
                <span class="text-sm font-semibold text-accent">{{ form.rating ? trans(`review.label.${form.rating}`) : '\u00A0' }}</span>
            </section>

            <section class="card flex flex-col gap-3 p-[18px]">
                <div v-for="c in CRITERIA" :key="c" class="flex items-center justify-between gap-3">
                    <span class="text-sm">{{ trans(`review.${c}`) }}</span>
                    <div class="flex" role="radiogroup" :aria-label="trans(`review.${c}`)">
                        <button v-for="i in 5" :key="i" type="button" role="radio" :aria-checked="form[c] === i" :aria-label="String(i)" class="cursor-pointer border-0 bg-transparent p-2.5" @click="form[c] = i">
                            <svg width="24" height="24" viewBox="0 0 24 24"><path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z" :class="i <= form[c] ? 'fill-star' : 'fill-line-track'" /></svg>
                        </button>
                    </div>
                </div>
            </section>

            <section class="card flex flex-wrap gap-2 p-[18px]">
                <Chip v-for="t in tags" :key="t" :active="form.tags.includes(t)" @click="toggle(t)">{{ trans(`review.tag.${t}`) }}</Chip>
            </section>

            <section class="card flex flex-col gap-2 p-[18px]">
                <label for="body" class="lbl">{{ trans('review.text') }}</label>
                <textarea id="body" v-model="form.body" rows="4" maxlength="2000" class="inp h-auto py-3" :placeholder="trans('review.text_ph')" />
                <label class="lbl mt-1">{{ trans('review.photos') }}</label>
                <label class="btn btn-s h-11 cursor-pointer"><Icon name="camera" :size="18" />{{ trans('review.add_photo') }}{{ form.photos.length ? ` (${form.photos.length})` : '' }}
                    <input type="file" accept="image/*" multiple class="hidden" @change="pickPhotos" />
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
