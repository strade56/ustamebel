<script setup lang="ts">
// Admin — ustalarga shikoyatlar: ochiq shikoyatlar yuqorida, "ko‘rib chiqildi" belgisi.
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AdminLayout from '@/components/AdminLayout.vue';
import AdminList from '@/components/AdminList.vue';
import Badge from '@/components/ui/Badge.vue';
import { ask } from '@/lib/confirm';

defineProps<{ q: string; prev: string | null; next: string | null; rows: { id: number; seller: { id: number; name: string; user: number }; reporter: string; reason: string; note: string | null; review: { id: number; rating: number; body: string | null; photos: number; hidden: boolean } | null; date: string; open: boolean }[] }>();
const done = (id: number) => router.post(`/admin/shikoyatlar/${id}/korildi`, {}, { preserveScroll: true });
const toggleReview = async (id: number, hidden: boolean) =>
    (await ask(trans(hidden ? 'admin.reports.restore_confirm' : 'admin.reports.hide_confirm'))) && router.post(`/admin/shikoyatlar/${id}/sharh`, {}, { preserveScroll: true });
</script>

<template>
    <Head :title="trans('admin.reports.title')" />
    <AdminLayout>
        <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.reports.title') }}</h1>
        <AdminList action="/admin/shikoyatlar" :q="q" :placeholder="trans('admin.reports.search_ph')" :empty="trans('admin.reports.empty')" :count="rows.length" :prev="prev" :next="next">
            <article v-for="r in rows" :key="r.id" class="card flex flex-col gap-2 p-[22px]" :class="!r.open && 'opacity-60'">
                <div class="flex flex-wrap items-center gap-2">
                    <Link :href="`/ustalar/${r.seller.id}`" class="font-display text-[17px] font-bold">{{ r.seller.name }}</Link>
                    <Badge :kind="r.open ? 'warning' : 'draft'">{{ trans(`report.reason.${r.reason}`) }}</Badge>
                    <span class="muted text-[13px]">{{ r.reporter }} · {{ r.date }}</span>
                </div>
                <p v-if="r.note">{{ r.note }}</p>
                <blockquote v-if="r.review" class="rounded-[10px] bg-sand p-3.5 text-[14px]">
                    <b>★ {{ r.review.rating }}</b> <span class="muted">{{ trans('admin.reports.review_photos', { n: String(r.review.photos) }) }}</span>
                    <Badge v-if="r.review.hidden" kind="draft" class="ml-2">{{ trans('admin.reports.hidden') }}</Badge>
                    <p v-if="r.review.body" class="mt-1 break-words">{{ r.review.body }}</p>
                </blockquote>
                <div class="flex flex-wrap gap-2">
                    <button v-if="r.open" type="button" class="btn btn-s h-11" @click="done(r.id)">{{ trans('admin.reports.done') }}</button>
                    <button v-if="r.review" type="button" class="btn btn-s h-11" @click="toggleReview(r.id, r.review.hidden)">{{ trans(r.review.hidden ? 'admin.reports.restore' : 'admin.reports.hide') }}</button>
                    <Link :href="`/admin/foydalanuvchilar/${r.seller.user}`" class="btn btn-s h-11 no-underline">{{ trans('admin.reports.card') }}</Link>
                </div>
            </article>
        </AdminList>
    </AdminLayout>
</template>
