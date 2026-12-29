<script setup lang="ts">
// Kafolat murojaatlari (FUNC-14): xaridor yozadi, usta javob beradi, hal bo‘lmasa moderatorga. Xodim faqat o‘qiydi.
import { router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import { ask } from '@/lib/confirm';
import { shrink } from '@/lib/image';
import type { OrderView } from '@/types/order';

const props = defineProps<{ orderId: number; warranty: OrderView['warranty'] }>();
const error = computed(() => (usePage().props.errors as Record<string, string>).warranty);
const writing = ref(false);
const form = useForm<{ description: string; photos: File[] }>({ description: '', photos: [] });
const reply = useForm({ reply: '' });
const photoError = computed(() => Object.entries(form.errors).find(([k]) => k.startsWith('photos'))?.[1]);
const pick = async (e: Event) => (form.photos = await Promise.all(Array.from((e.target as HTMLInputElement).files ?? []).map(shrink)));
const send = () => form.post(`/buyurtma/${props.orderId}/kafolat`, { forceFormData: true, preserveScroll: true, onSuccess: () => (form.reset(), (writing.value = false)) });
const answer = (id: number) => reply.post(`/kafolat/${id}/javob`, { preserveScroll: true, onSuccess: () => reply.reset() });
const act = async (id: number, path: 'hal' | 'moderator') => (await ask(trans(`warranty.ask.${path}`))) && router.post(`/kafolat/${id}/${path}`, {}, { preserveScroll: true });
const badge = (c: OrderView['warranty']['claims'][number]) => (c.status === 'resolved' ? 'resolved' : c.escalated ? 'escalated' : c.status);
const KIND = { open: 'warning', answered: 'info', escalated: 'danger', resolved: 'success' } as const;
</script>

<template>
    <div class="flex flex-col gap-3">
        <p v-if="error" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ error }}</p>
        <article v-for="c in warranty.claims" :key="c.id" class="flex flex-col gap-2.5 rounded-btn border border-line bg-white p-3.5">
            <div class="flex flex-wrap items-center gap-2">
                <b class="text-[14px]">{{ trans('warranty.claim', { date: c.date }) }}</b>
                <Badge :kind="KIND[badge(c)]">{{ trans(`warranty.status.${badge(c)}`) }}</Badge>
            </div>
            <p class="text-sm break-words whitespace-pre-line">{{ c.description }}</p>
            <div v-if="c.photos.length" class="flex flex-wrap gap-x-3">
                <a v-for="(url, i) in c.photos" :key="url" :href="url" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center text-[13px] font-semibold">{{ trans('seller.orders.photo_n', { n: String(i + 1) }) }}</a>
            </div>
            <div v-if="c.reply" class="rounded-[10px] bg-sand p-3 text-sm">
                <b>{{ trans('warranty.seller_reply') }}</b>
                <p class="mt-1 break-words whitespace-pre-line">{{ c.reply }}</p>
            </div>
            <p v-else-if="c.status === 'open'" class="muted text-[13px]">{{ trans('warranty.due', { date: c.due }) }}</p>
            <form v-if="c.canAnswer" class="flex flex-col gap-2" @submit.prevent="answer(c.id)">
                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('warranty.reply_label') }}</span>
                    <textarea v-model="reply.reply" rows="3" maxlength="2000" class="inp h-auto py-3" :aria-invalid="!!reply.errors.reply || undefined" />
                </label>
                <p v-if="reply.errors.reply" role="alert" class="text-[13px] text-danger">{{ reply.errors.reply }}</p>
                <Button type="submit" class="self-start" :loading="reply.processing">{{ trans('action.send') }}</Button>
            </form>
            <div v-if="c.canResolve || c.canEscalate" class="flex flex-wrap gap-2">
                <button v-if="c.canResolve" type="button" class="btn btn-p h-11" @click="act(c.id, 'hal')">{{ trans('warranty.resolve') }}</button>
                <button v-if="c.canEscalate" type="button" class="btn btn-s h-11" @click="act(c.id, 'moderator')">{{ trans('warranty.escalate') }}</button>
            </div>
        </article>

        <template v-if="warranty.canClaim">
            <button v-if="!writing" type="button" class="btn btn-s h-11 self-start" @click="writing = true">{{ trans('warranty.open') }}</button>
            <form v-else class="flex flex-col gap-3" @submit.prevent="send">
                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('warranty.what') }}</span>
                    <textarea v-model="form.description" rows="4" maxlength="2000" class="inp h-auto py-3" :aria-invalid="!!form.errors.description || undefined" />
                </label>
                <p v-if="form.errors.description" role="alert" class="text-[13px] text-danger">{{ form.errors.description }}</p>
                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('warranty.photos') }}</span>
                    <input type="file" multiple accept="image/*" class="text-sm" @change="pick" />
                </label>
                <p v-if="photoError" role="alert" class="text-[13px] text-danger">{{ photoError }}</p>
                <div class="flex flex-wrap gap-2">
                    <Button type="submit" class="h-11" :loading="form.processing">{{ trans('action.send') }}</Button>
                    <button type="button" class="btn btn-s h-11" @click="writing = false">{{ trans('action.cancel') }}</button>
                </div>
            </form>
        </template>
    </div>
</template>
