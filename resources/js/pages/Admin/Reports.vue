<script setup lang="ts">
// Admin — ustalarga shikoyatlar: ochiq shikoyatlar yuqorida, "ko‘rib chiqildi" belgisi.
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AdminLayout from '@/components/AdminLayout.vue';
import Badge from '@/components/ui/Badge.vue';

defineProps<{ rows: { id: number; seller: { id: number; name: string; user: number }; reporter: string; reason: string; note: string | null; date: string; open: boolean }[] }>();
const done = (id: number) => router.post(`/admin/shikoyatlar/${id}/korildi`, {}, { preserveScroll: true });
</script>

<template>
    <Head :title="trans('admin.reports.title')" />
    <AdminLayout>
        <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.reports.title') }}</h1>
        <p v-if="!rows.length" class="muted">{{ trans('admin.reports.empty') }}</p>
        <article v-for="r in rows" :key="r.id" class="card flex flex-col gap-2 p-[22px]" :class="!r.open && 'opacity-60'">
            <div class="flex flex-wrap items-center gap-2">
                <Link :href="`/ustalar/${r.seller.id}`" class="font-display text-[17px] font-bold">{{ r.seller.name }}</Link>
                <Badge :kind="r.open ? 'warning' : 'draft'">{{ trans(`report.reason.${r.reason}`) }}</Badge>
                <span class="muted text-[13px]">{{ r.reporter }} · {{ r.date }}</span>
            </div>
            <p v-if="r.note">{{ r.note }}</p>
            <div class="flex flex-wrap gap-2">
                <button v-if="r.open" type="button" class="btn btn-s h-11" @click="done(r.id)">{{ trans('admin.reports.done') }}</button>
                <Link :href="`/admin/foydalanuvchilar/${r.seller.user}`" class="btn btn-s h-11 no-underline">{{ trans('admin.reports.card') }}</Link>
            </div>
        </article>
    </AdminLayout>
</template>
