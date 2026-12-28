<script setup lang="ts">
// Yordam: murojaat formasi va avvalgi murojaatlar javobi bilan. Mehmon ham yozadi (telefon raqami bilan).
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import Badge from '@/components/ui/Badge.vue';
import PhoneInput from '@/components/ui/PhoneInput.vue';
import Select from '@/components/ui/Select.vue';

const props = defineProps<{
    topics: string[];
    orders: { id: number; number: string }[];
    order: number | null;
    tickets: { id: number; topic: string; body: string; reply: string | null; date: string }[];
}>();
const user = computed(() => usePage().props.auth.user);
const known = props.orders.some((o) => o.id === props.order) ? props.order : null;
const form = useForm({ topic: known ? 'order' : user.value ? 'payment' : 'login', order_id: (known ?? '') as number | '', phone: '+998 ', body: '' });
const topicOptions = computed(() => props.topics.map((t) => ({ value: t, label: trans(`support.topic.${t}`) })));
const orderOptions = computed(() => [{ value: '', label: trans('support.no_order') }, ...props.orders.map((o) => ({ value: o.id, label: o.number }))]);
const send = () => form.post('/yordam', { preserveScroll: true, onSuccess: () => form.reset('body') });
</script>

<template>
    <Head :title="trans('support.title')" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[720px] flex-col gap-6 px-4 py-6 lg:px-10 lg:py-12">
        <div class="flex flex-col gap-2">
            <h1 class="text-[26px] lg:text-[40px]">{{ trans('support.title') }}</h1>
            <p class="muted text-[15px]">{{ trans(user ? 'support.sub' : 'support.sub_guest') }}</p>
        </div>

        <form class="card flex flex-col gap-4 p-6" novalidate @submit.prevent="send">
            <Select v-model="form.topic" :label="trans('support.topic')" :options="topicOptions" :error="form.errors.topic" />
            <Select v-if="orders.length" v-model="form.order_id" :label="trans('support.order')" :options="orderOptions" :error="form.errors.order_id" />
            <PhoneInput v-if="!user" v-model="form.phone" :label="trans('auth.phone_label')" :error="form.errors.phone" />
            <label class="flex flex-col gap-2">
                <span class="lbl">{{ trans('support.body') }}</span>
                <textarea v-model="form.body" rows="5" maxlength="2000" class="inp h-auto py-3" :aria-invalid="!!form.errors.body || undefined" :aria-describedby="form.errors.body ? 'support-body-e' : undefined" />
                <span v-if="form.errors.body" id="support-body-e" class="text-[12.5px] text-danger" role="alert">{{ form.errors.body }}</span>
            </label>
            <button type="submit" class="btn btn-p h-11 self-start" :disabled="form.processing">{{ trans('support.send') }}</button>
        </form>

        <section v-if="tickets.length" class="flex flex-col gap-3">
            <h2 class="text-[19px]">{{ trans('support.mine') }}</h2>
            <article v-for="t in tickets" :key="t.id" class="card flex flex-col gap-2 p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <b class="text-[14px]">{{ trans(`support.topic.${t.topic}`) }}</b>
                    <Badge :kind="t.reply ? 'success' : 'warning'">{{ trans(t.reply ? 'support.status.answered' : 'support.status.open') }}</Badge>
                    <span class="muted text-[13px]">{{ t.date }}</span>
                </div>
                <p class="text-[14px] break-words whitespace-pre-line">{{ t.body }}</p>
                <p v-if="t.reply" class="rounded-[10px] bg-sand p-3 text-[14px] break-words whitespace-pre-line">{{ t.reply }}</p>
            </article>
        </section>
    </main>
    <AppFooter />
</template>
