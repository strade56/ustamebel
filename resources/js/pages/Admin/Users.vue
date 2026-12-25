<script setup lang="ts">
// Admin — foydalanuvchilar: ism, telefon yoki usta nomi bo‘yicha qidiruv (FUNC-15, FUNC-19).
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import Badge from '@/components/ui/Badge.vue';
import type { AdminUserRow } from '@/types/admin';

const props = defineProps<{ q: string; blocked: boolean; rows: AdminUserRow[]; prev: string | null; next: string | null }>();
const q = ref(props.q);
const blocked = ref(props.blocked);
const go = () => router.get('/admin/foydalanuvchilar', { q: q.value || undefined, bloklangan: blocked.value ? 1 : undefined }, { preserveState: true });
</script>

<template>
    <Head :title="trans('admin.nav.users')" />
    <AdminLayout>
        <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.nav.users') }}</h1>
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="go">
            <label class="flex flex-[1_1_260px] flex-col gap-2">
                <span class="lbl">{{ trans('admin.search') }}</span>
                <input v-model="q" type="search" maxlength="60" class="inp" :placeholder="trans('admin.users.search_ph')" />
            </label>
            <label class="flex min-h-11 items-center gap-2 text-[14px]"><input v-model="blocked" type="checkbox" class="size-5" />{{ trans('admin.users.only_blocked') }}</label>
            <button type="submit" class="btn btn-p">{{ trans('admin.find') }}</button>
        </form>
        <p v-if="!rows.length" class="muted card p-5 text-center text-sm">{{ trans('admin.not_found') }}</p>
        <Link v-for="u in rows" :key="u.id" :href="`/admin/foydalanuvchilar/${u.id}`" class="card flex flex-wrap items-center justify-between gap-3 px-[18px] py-3.5 text-ink no-underline">
            <span class="flex min-w-0 flex-col gap-1">
                <b class="text-[15px]">{{ u.name ?? u.phone }}<template v-if="u.seller?.name"> · {{ u.seller.name }}</template></b>
                <span class="muted text-[13px]">{{ u.phone }} · {{ u.roles.map((r) => trans(`admin.user_role.${r}`)).join(', ') }}</span>
            </span>
            <span class="flex flex-wrap gap-2">
                <Badge v-if="u.blocked" kind="danger">{{ trans('admin.user.blocked') }}</Badge>
                <Badge v-if="u.seller" :kind="u.seller.status === 'verified' ? 'success' : u.seller.status === 'suspended' ? 'danger' : 'draft'">{{ trans(`profile.status.${u.seller.status}`) }}</Badge>
            </span>
        </Link>
        <nav v-if="prev || next" class="flex gap-2.5" :aria-label="trans('admin.pages')">
            <Link v-if="prev" :href="prev" class="btn btn-s no-underline">{{ trans('admin.prev') }}</Link>
            <Link v-if="next" :href="next" class="btn btn-s no-underline">{{ trans('admin.next') }}</Link>
        </nav>
    </AdminLayout>
</template>
