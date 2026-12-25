<script setup lang="ts">
// Admin — foydalanuvchi kartasi: bloklash, ustani to‘xtatish, buyurtmalari (FUNC-15, FUNC-19).
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import Badge, { type OrderStatus } from '@/components/ui/Badge.vue';
import { ask, askText } from '@/lib/confirm';
import { money, type Locale } from '@/lib/format';
import type { AdminUserRow } from '@/types/admin';

const props = defineProps<{
    user: AdminUserRow & { telegram: boolean; reason: string | null; sellerNote: string | null };
    can: { block: boolean; unblock: boolean; suspend: boolean; restore: boolean };
    orders: { id: number; number: string; status: OrderStatus; total: number; as: 'buyer' | 'seller'; date: string }[];
    log: { id: number; event: string; reason: string | null; at: string }[];
}>();
const page = usePage();
const locale = computed(() => page.props.locale as Locale);
const errors = computed(() => Object.values(page.props.errors as Record<string, string>));

const userUrl = `/admin/foydalanuvchilar/${props.user.id}`;
const sellerUrl = `/admin/ustalar/${props.user.seller?.id}`;
async function withReason(url: string, question: string) {
    const reason = await askText(trans(question));
    if (reason) router.post(url, { reason }, { preserveScroll: true });
}
async function plain(url: string, question: string) {
    if (await ask(trans(question))) router.post(url, {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="user.name ?? user.phone" />
    <AdminLayout>
        <Link href="/admin/foydalanuvchilar" class="self-start text-sm font-semibold">← {{ trans('admin.nav.users') }}</Link>
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-[34px] max-lg:text-[28px]">{{ user.name ?? user.phone }}</h1>
            <Badge v-if="user.blocked" kind="danger">{{ trans('admin.user.blocked') }}</Badge>
        </div>
        <p v-for="e in errors" :key="e" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ e }}</p>

        <section class="card flex flex-col gap-2.5 p-[22px] text-sm">
            <p><span class="muted">{{ trans('track.phone') }}:</span> <b>{{ user.phone }}</b></p>
            <p><span class="muted">{{ trans('admin.user.roles') }}:</span> {{ user.roles.map((r) => trans(`admin.user_role.${r}`)).join(', ') || '—' }}</p>
            <p><span class="muted">{{ trans('admin.user.since') }}:</span> {{ user.since ?? '—' }}</p>
            <p><span class="muted">Telegram:</span> {{ trans(user.telegram ? 'admin.user.tg_on' : 'admin.user.tg_off') }}</p>
            <p v-if="user.reason" class="text-danger">{{ trans('admin.user.reason', { text: user.reason }) }}</p>
            <div class="flex flex-wrap gap-2.5">
                <button v-if="can.block" type="button" class="btn btn-s text-danger" @click="withReason(`${userUrl}/bloklash`, 'moderation.ask.block')">{{ trans('moderation.block') }}</button>
                <button v-if="can.unblock" type="button" class="btn btn-s" @click="plain(`${userUrl}/ochish`, 'moderation.ask.unblock')">{{ trans('moderation.unblock') }}</button>
            </div>
        </section>

        <section v-if="user.seller" class="card flex flex-col gap-2.5 p-[22px] text-sm">
            <div class="flex flex-wrap items-center gap-2.5">
                <h2 class="text-lg">{{ user.seller.name ?? '—' }}</h2>
                <Badge :kind="user.seller.status === 'verified' ? 'success' : user.seller.status === 'suspended' ? 'danger' : 'draft'">{{ trans(`profile.status.${user.seller.status}`) }}</Badge>
            </div>
            <p v-if="user.sellerNote" class="text-danger">{{ trans('admin.user.reason', { text: user.sellerNote }) }}</p>
            <p v-if="can.suspend" class="muted">{{ trans('moderation.suspend_hint') }}</p>
            <div class="flex flex-wrap gap-2.5">
                <Link v-if="user.seller.status === 'verified'" :href="`/ustalar/${user.seller.id}`" class="btn btn-s no-underline">{{ trans('admin.user.public') }}</Link>
                <button v-if="can.suspend" type="button" class="btn btn-s text-danger" @click="withReason(`${sellerUrl}/toxtatish`, 'moderation.ask.suspend')">{{ trans('moderation.suspend') }}</button>
                <button v-if="can.restore" type="button" class="btn btn-s" @click="plain(`${sellerUrl}/tiklash`, 'moderation.ask.restore')">{{ trans('moderation.restore') }}</button>
            </div>
        </section>

        <section class="card flex flex-col gap-2.5 p-[22px]">
            <h2 class="text-lg">{{ trans('admin.nav.orders') }}</h2>
            <p v-if="!orders.length" class="muted text-sm">{{ trans('admin.not_found') }}</p>
            <div v-for="o in orders" :key="o.id" class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span><Link :href="`/admin/buyurtmalar/${o.id}`" class="font-semibold">#{{ o.number }}</Link> <span class="muted">· {{ trans(`admin.order.${o.as}`) }} · {{ o.date }}</span></span>
                <span class="flex items-center gap-2.5"><Badge kind="status" :status="o.status" /><b>{{ money(o.total, locale) }}</b></span>
            </div>
        </section>

        <section v-if="log.length" class="card flex flex-col gap-2 p-[22px]">
            <h2 class="text-lg">{{ trans('admin.user.log') }}</h2>
            <p v-for="l in log" :key="l.id" class="text-sm"><span class="muted">{{ l.at }}</span> · {{ trans(`moderation.event.${l.event}`) }}<template v-if="l.reason"> — {{ l.reason }}</template></p>
        </section>
    </AdminLayout>
</template>
