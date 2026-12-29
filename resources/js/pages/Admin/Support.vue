<script setup lang="ts">
// Admin — murojaatlar: ochiqlari yuqorida. Mehmonga javob yuborilmaydi: xodim telefon qilib, natijani yozib yopadi.
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { reactive } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import AdminList from '@/components/AdminList.vue';
import Badge from '@/components/ui/Badge.vue';
import { ask } from '@/lib/confirm';

defineProps<{
    q: string;
    prev: string | null;
    next: string | null;
    canAnonymize: boolean;
    rows: { id: number; topic: string; body: string; reply: string | null; phone: string; user: { id: number; name: string | null } | null; order: { id: number; number: string } | null; date: string; open: boolean }[];
}>();
const replies = reactive<Record<number, string | undefined>>({});
const errors = reactive<Record<number, string | undefined>>({});
const send = (id: number) =>
    router.post(`/admin/murojaatlar/${id}`, { reply: replies[id] }, { preserveScroll: true, onSuccess: () => (errors[id] = undefined), onError: (e) => (errors[id] = e.reply) });
const anonymize = async (id: number) =>
    (await ask(trans('admin.support.anonymize_confirm'))) &&
    router.post(`/admin/murojaatlar/${id}/anonim`, {}, { preserveScroll: true, onSuccess: () => (errors[id] = undefined), onError: (e) => (errors[id] = e.moderation) });
</script>

<template>
    <Head :title="trans('admin.support.title')" />
    <AdminLayout>
        <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.support.title') }}</h1>
        <AdminList action="/admin/murojaatlar" :q="q" :placeholder="trans('admin.support.search_ph')" :empty="trans('admin.support.empty')" :count="rows.length" :prev="prev" :next="next">
            <article v-for="r in rows" :key="r.id" class="card flex flex-col gap-2 p-[22px]" :class="!r.open && 'opacity-60'">
                <div class="flex flex-wrap items-center gap-2">
                    <Link v-if="r.user" :href="`/admin/foydalanuvchilar/${r.user.id}`" class="font-display text-[17px] font-bold">{{ r.user.name ?? r.phone }}</Link>
                    <b v-else class="font-display text-[17px]">{{ trans('admin.support.guest') }}</b>
                    <Badge :kind="r.open ? 'warning' : 'draft'">{{ trans(`support.topic.${r.topic}`) }}</Badge>
                    <a :href="`tel:${r.phone.replaceAll(' ', '')}`" class="text-[13px]">{{ r.phone }}</a>
                    <Link v-if="r.order" :href="`/admin/buyurtmalar/${r.order.id}`" class="text-[13px]">{{ r.order.number }}</Link>
                    <span class="muted text-[13px]">{{ r.date }}</span>
                </div>
                <p class="break-words whitespace-pre-line">{{ r.body }}</p>
                <p v-if="r.reply" class="rounded-[10px] bg-sand p-3 text-[14px] break-words whitespace-pre-line">{{ r.reply }}</p>
                <form v-if="r.open" class="flex flex-col gap-2" @submit.prevent="send(r.id)">
                    <label class="flex flex-col gap-1.5">
                        <span class="lbl">{{ trans(r.user ? 'admin.support.reply' : 'admin.support.reply_guest') }}</span>
                        <textarea v-model="replies[r.id]" rows="3" maxlength="2000" required class="inp h-auto py-3" />
                    </label>
                    <p v-if="errors[r.id]" class="text-[13px] text-danger" role="alert">{{ errors[r.id] }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-p h-11">{{ trans(r.user ? 'admin.support.send' : 'admin.support.close') }}</button>
                        <button v-if="canAnonymize && r.topic === 'deletion' && r.user" type="button" class="btn btn-d h-11" @click="anonymize(r.id)">{{ trans('admin.support.anonymize') }}</button>
                    </div>
                </form>
            </article>
        </AdminList>
    </AdminLayout>
</template>
