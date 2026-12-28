<script setup lang="ts">
// Hisobim: bildirishnomalar, ism, telefon (faqat ko‘rish) va Telegram ulanishi — buyurtma va shikoyat xabarlari uchun.
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import Badge from '@/components/ui/Badge.vue';
import { ask } from '@/lib/confirm';

const props = defineProps<{ account: { name: string; phone: string; telegram: boolean; bot: boolean; deletionRequested: boolean }; notices: { id: string; text: string; url: string | null; date: string; unread: boolean }[] }>();
const form = useForm({ name: props.account.name });
const save = () => form.put('/hisob', { preserveScroll: true });
const disconnect = async () => (await ask(trans('account.telegram_off_confirm'))) && router.delete('/hisob/telegram', { preserveScroll: true });
const requestDeletion = async () => (await ask(trans('account.delete_confirm'))) && router.post('/hisob/ochirish', {}, { preserveScroll: true });
</script>

<template>
    <Head :title="trans('account.title')" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[720px] flex-col gap-6 px-4 py-6 lg:px-10 lg:py-12">
        <h1 class="text-[26px] lg:text-[40px]">{{ trans('account.title') }}</h1>

        <section class="card flex flex-col gap-3 p-6">
            <h2 class="text-[19px]">{{ trans('notices.title') }}</h2>
            <p v-if="!notices.length" class="muted text-[14px]">{{ trans('notices.empty') }}</p>
            <ul v-else class="flex max-h-[420px] flex-col gap-2 overflow-y-auto" tabindex="0" :aria-label="trans('notices.title')">
                <li v-for="n in notices" :key="n.id" class="flex flex-col gap-0.5 border-t border-sand-200 pt-2 first:border-0 first:pt-0">
                    <component :is="n.url ? Link : 'span'" :href="n.url ?? undefined" class="text-[14px]" :class="n.unread && 'font-semibold'">{{ n.text }}</component>
                    <span class="muted text-[12px]">{{ n.date }}</span>
                </li>
            </ul>
        </section>

        <form class="card flex flex-col gap-4 p-6" @submit.prevent="save">
            <label class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('account.name') }}</span>
                <input v-model="form.name" class="inp" maxlength="60" required :aria-invalid="!!form.errors.name" />
                <span v-if="form.errors.name" class="text-[12.5px] text-danger" role="alert">{{ form.errors.name }}</span>
            </label>
            <div class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('account.phone') }}</span>
                <p class="text-[16px] font-semibold">{{ account.phone }}</p>
                <span class="muted text-[13px]">{{ trans('account.phone_hint') }}</span>
            </div>
            <button type="submit" class="btn btn-p h-11 self-start" :disabled="form.processing">{{ trans('action.save') }}</button>
        </form>

        <section class="card flex flex-col gap-3 p-6">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-[19px]">Telegram</h2>
                <Badge :kind="account.telegram ? 'success' : 'draft'">{{ trans(account.telegram ? 'account.telegram_on' : 'account.telegram_none') }}</Badge>
            </div>
            <p class="muted text-[14px]">{{ trans('account.telegram_hint') }}</p>
            <button v-if="account.telegram" type="button" class="btn btn-s h-11 self-start" @click="disconnect">{{ trans('account.telegram_disconnect') }}</button>
            <a v-else-if="account.bot" href="/hisob/telegram" class="btn btn-p h-11 self-start no-underline">{{ trans('account.telegram_connect') }}</a>
            <p v-else class="muted text-[13px]">{{ trans('seller.telegram_unavailable') }}</p>
        </section>

        <section class="card flex flex-col gap-3 p-6">
            <h2 class="text-[19px]">{{ trans('account.delete_title') }}</h2>
            <p class="muted text-[14px]">{{ trans(account.deletionRequested ? 'account.delete_pending' : 'account.delete_text') }}</p>
            <button v-if="!account.deletionRequested" type="button" class="btn btn-d h-11 self-start" @click="requestDeletion">{{ trans('account.delete_btn') }}</button>
        </section>

        <Link href="/yordam" class="btn btn-s h-11 self-start no-underline">{{ trans('support.title') }}</Link>
        <Link href="/chiqish" method="post" as="button" class="btn btn-s h-11 self-start">{{ trans('auth.logout') }}</Link>
    </main>
    <AppFooter />
</template>
