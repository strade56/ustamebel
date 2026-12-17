<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, reactive, watch } from 'vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import MasterCard, { type MasterSummary } from '@/components/ui/MasterCard.vue';
import Select from '@/components/ui/Select.vue';

const props = defineProps<{
    masters: MasterSummary[];
    districts: { value: number; label: string }[];
    filters: { q: string; district: number | ''; sort: string };
}>();

const form = reactive({ q: props.filters.q, district: props.filters.district as number | string, sort: props.filters.sort });
const sorts = computed(() => ['rating', 'reviews', 'orders'].map((k) => ({ value: k, label: trans(`masters.sort.${k}`) })));
const options = computed(() => [{ value: '', label: trans('masters.all_districts') }, ...props.districts]);

const go = () =>
    router.get('/ustalar', { q: form.q || undefined, district: form.district || undefined, sort: form.sort === 'rating' ? undefined : form.sort }, { preserveState: true, preserveScroll: true, replace: true });
let timer: ReturnType<typeof setTimeout>;
watch(() => form.q, () => { clearTimeout(timer); timer = setTimeout(go, 300); });
watch(() => [form.district, form.sort], go);
</script>

<template>
    <Head :title="trans('nav.masters')" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[1200px] flex-col gap-5 px-4 py-6 lg:gap-8 lg:px-10 lg:py-12">
        <div class="flex flex-col gap-1.5">
            <h1 class="text-[26px] lg:text-[40px]">{{ trans('nav.masters') }}</h1>
            <p class="muted">{{ trans('masters.count', { n: String(masters.length) }) }}</p>
            <Link v-if="$page.props.auth?.user" href="/saralanganlar" class="self-start text-[14px] font-semibold underline">{{ trans('favorites.title') }}</Link>
        </div>
        <form class="grid gap-3 sm:grid-cols-3 lg:max-w-[900px]" @submit.prevent="go">
            <label class="flex flex-col gap-2">
                <span class="lbl">{{ trans('masters.search') }}</span>
                <input v-model="form.q" type="search" maxlength="60" class="inp" :placeholder="trans('masters.search_ph')" />
            </label>
            <Select v-model="form.district" :label="trans('request.district')" :options="options" />
            <Select v-model="form.sort" :label="trans('masters.sort_by')" :options="sorts" />
        </form>
        <div v-if="masters.length" class="grid gap-5 lg:grid-cols-[repeat(auto-fill,minmax(300px,1fr))]">
            <MasterCard v-for="m in masters" :key="m.id" :master="m" :href="`/ustalar/${m.id}`" />
        </div>
        <p v-else class="muted">{{ trans('masters.empty') }}</p>
    </main>
    <AppFooter class="hidden lg:block" />
    <div class="h-10 lg:hidden" />
</template>
