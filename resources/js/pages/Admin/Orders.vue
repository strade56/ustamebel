<script setup lang="ts">
// Admin — buyurtmalar ro‘yxati: qidiruv va holat filtri (FUNC-19).
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import Badge, { type OrderStatus } from '@/components/ui/Badge.vue';
import Select from '@/components/ui/Select.vue';
import { money, type Locale } from '@/lib/format';

const props = defineProps<{
    q: string;
    status: OrderStatus | null;
    statuses: OrderStatus[];
    rows: { id: number; number: string; type: string; buyer: string; seller: string; status: OrderStatus; total: number; late: boolean; date: string }[];
    prev: string | null;
    next: string | null;
}>();
const locale = computed(() => usePage().props.locale as Locale);
const q = ref(props.q);
const status = ref<string>(props.status ?? '');
const options = computed(() => [{ value: '', label: trans('admin.orders.all') }, ...props.statuses.map((s) => ({ value: s, label: trans(`order.status.${s}`) }))]);
const go = () => router.get('/admin/buyurtmalar', { q: q.value || undefined, holat: status.value || undefined }, { preserveState: true });
</script>

<template>
    <Head :title="trans('admin.nav.orders')" />
    <AdminLayout>
        <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.nav.orders') }}</h1>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="go">
            <label class="flex flex-[1_1_260px] flex-col gap-2">
                <span class="lbl">{{ trans('admin.search') }}</span>
                <input v-model="q" type="search" maxlength="60" class="inp" :placeholder="trans('admin.orders.search_ph')" />
            </label>
            <Select v-model="status" class="flex-[0_1_220px]" :label="trans('admin.orders.status')" :options="options" />
            <button type="submit" class="btn btn-p">{{ trans('admin.find') }}</button>
        </form>
        <p v-if="!rows.length" class="muted card p-5 text-center text-sm">{{ trans('admin.not_found') }}</p>
        <Link v-for="o in rows" :key="o.id" :href="`/admin/buyurtmalar/${o.id}`" class="card flex flex-wrap items-center justify-between gap-3 px-[18px] py-3.5 text-ink no-underline">
            <span class="flex min-w-0 flex-col gap-1">
                <b class="text-[15px]">#{{ o.number }} · {{ o.type }}</b>
                <span class="muted text-[13px]">{{ o.buyer }} → {{ o.seller }} · {{ o.date }}</span>
            </span>
            <span class="flex flex-wrap items-center gap-2.5">
                <Badge v-if="o.late" kind="danger">{{ trans('track.late') }}</Badge>
                <Badge kind="status" :status="o.status" />
                <b class="text-sm">{{ money(o.total, locale) }}</b>
            </span>
        </Link>
        <nav v-if="prev || next" class="flex gap-2.5" :aria-label="trans('admin.pages')">
            <Link v-if="prev" :href="prev" class="btn btn-s no-underline">{{ trans('admin.prev') }}</Link>
            <Link v-if="next" :href="next" class="btn btn-s no-underline">{{ trans('admin.next') }}</Link>
        </nav>
    </AdminLayout>
</template>
