<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, reactive, ref, watch } from 'vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import MasterCard, { type MasterSummary } from '@/components/ui/MasterCard.vue';
import Select from '@/components/ui/Select.vue';
import Skeleton from '@/components/ui/Skeleton.vue';
import { useSlow } from '@/lib/slow';

const props = defineProps<{
    masters: MasterSummary[];
    total: number;
    districts: { value: number; label: string }[];
    types: { value: number; label: string }[];
    filters: { q: string; district: number | ''; type: number | ''; rating: string; sort: string; certified: boolean };
}>();

const form = reactive({ q: props.filters.q, district: props.filters.district as number | string, sort: props.filters.sort, certified: props.filters.certified, type: props.filters.type as number | string, rating: props.filters.rating });
const typeOptions = computed(() => [{ value: '', label: trans('masters.all_types') }, ...props.types]);
const ratingOptions = computed(() => [{ value: '', label: trans('masters.any_rating') }, { value: '4', label: '★ 4+' }, { value: '4.5', label: '★ 4,5+' }]);
const sorts = computed(() => ['rating', 'reviews', 'orders'].map((k) => ({ value: k, label: trans(`masters.sort.${k}`) })));
const options = computed(() => [{ value: '', label: trans('masters.all_districts') }, ...props.districts]);

// Solishtirish uchun 3 tagacha usta belgilanadi; ro‘yxat filtrdan keyin qayta yuklansa ham tanlov saqlanadi
const picked = ref<number[]>([]);
const toggle = (id: number) => (picked.value = picked.value.includes(id) ? picked.value.filter((x) => x !== id) : picked.value.length < 3 ? [...picked.value, id] : picked.value);
const compareUrl = computed(() => `/ustalar/solishtirish?${picked.value.map((id) => `id[]=${id}`).join('&')}`);
const { slow, track } = useSlow();
const go = (more = false) =>
    router.get('/ustalar', { soni: more ? props.masters.length + 24 : undefined, q: form.q || undefined, district: form.district || undefined, sort: form.sort === 'rating' ? undefined : form.sort, sertifikat: form.certified ? 1 : undefined, yonalish: form.type || undefined, reyting: form.rating || undefined }, { preserveState: true, preserveScroll: true, replace: true, ...(more ? {} : track) });
let timer: ReturnType<typeof setTimeout>;
watch(() => form.q, () => { clearTimeout(timer); timer = setTimeout(() => go(), 300); });
watch(() => [form.district, form.sort, form.certified, form.type, form.rating], () => go());
</script>

<template>
    <Head :title="trans('nav.masters')" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[1200px] flex-col gap-5 px-4 py-6 lg:gap-8 lg:px-10 lg:py-12">
        <div class="flex flex-col gap-1.5">
            <h1 class="text-[26px] lg:text-[40px]">{{ trans('nav.masters') }}</h1>
            <p class="muted">{{ trans('masters.count', { n: String(total) }) }}</p>
            <Link v-if="$page.props.auth?.user" href="/saralanganlar" class="self-start text-[14px] font-semibold underline">{{ trans('favorites.title') }}</Link>
        </div>
        <form class="grid gap-3 sm:grid-cols-3 lg:max-w-[900px]" @submit.prevent="go()">
            <label class="flex flex-col gap-2">
                <span class="lbl">{{ trans('masters.search') }}</span>
                <input v-model="form.q" type="search" maxlength="60" class="inp" :placeholder="trans('masters.search_ph')" />
            </label>
            <Select v-model="form.district" :label="trans('request.district')" :options="options" />
            <Select v-model="form.type" :label="trans('masters.type')" :options="typeOptions" />
            <Select v-model="form.rating" :label="trans('masters.rating')" :options="ratingOptions" />
            <Select v-model="form.sort" :label="trans('masters.sort_by')" :options="sorts" />
            <label class="flex min-h-11 items-center gap-2 text-[14px] sm:col-span-3">
                <input v-model="form.certified" type="checkbox" class="size-5" />
                {{ trans('masters.certified_only') }}
            </label>
        </form>
        <Skeleton v-if="slow" shape="offer" :count="6" class="md:grid md:grid-cols-[repeat(auto-fill,minmax(300px,1fr))] md:gap-5" />
        <div v-else-if="masters.length" class="grid gap-5 md:grid-cols-[repeat(auto-fill,minmax(300px,1fr))]">
            <div v-for="m in masters" :key="m.id" class="flex flex-col gap-2">
                <MasterCard :master="m" :href="`/ustalar/${m.id}`" />
                <label class="flex min-h-11 items-center gap-2 text-[14px]">
                    <input type="checkbox" class="size-5" :checked="picked.includes(m.id)" :disabled="!picked.includes(m.id) && picked.length >= 3" @change="toggle(m.id)" />
                    {{ trans('compare.add') }}
                </label>
            </div>
        </div>
        <!-- Server 240 tadan ortiq bermaydi: tugma bosilsa ham ro‘yxat o‘smaydi, o‘rniga qidiruvni toraytirish aytiladi -->
        <button v-if="!slow && masters.length < total && masters.length < 240" type="button" class="btn btn-s h-11 self-center" @click="go(true)">{{ trans('masters.more') }}</button>
        <p v-else-if="!slow && masters.length < total" class="muted self-center text-[14px]">{{ trans('masters.capped') }}</p>
        <div v-if="picked.length" class="on-dark sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-[14px] bg-ink p-3 text-white shadow-lg">
            <span class="text-[14px]">{{ trans('compare.picked', { n: String(picked.length) }) }}</span>
            <div class="flex gap-2">
                <button type="button" class="btn btn-s h-11" @click="picked = []">{{ trans('compare.clear') }}</button>
                <Link v-if="picked.length >= 2" :href="compareUrl" class="btn btn-p h-11 no-underline">{{ trans('compare.go') }}</Link>
            </div>
        </div>
        <div v-if="!slow && !masters.length" class="card flex">
            <EmptyState icon="search" :title="trans('masters.empty')" :text="trans('masters.empty_text')"><Link href="/ustalar" class="btn btn-p h-11 no-underline">{{ trans('masters.reset') }}</Link></EmptyState>
        </div>
    </main>
    <AppFooter class="hidden lg:block" />
    <div class="h-10 lg:hidden" />
</template>
