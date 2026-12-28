<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, onUnmounted, ref } from 'vue';
import Avatar from './ui/Avatar.vue';
import Button from './ui/Button.vue';
import Icon from './ui/Icon.vue';
import LangSwitch, { LOCALES } from './ui/LangSwitch.vue';
import Logo from './ui/Logo.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const unread = computed(() => page.props.unread);
const accountLabel = computed(() => (unread.value ? trans('account.with_unread', { n: String(unread.value) }) : trans('account.title')));
const isSeller = computed(() => !!user.value?.roles?.includes('seller'));
const links = computed(() => [
    { href: '/#turlar', label: trans('nav.types') },
    { href: '/kalkulyator', label: trans('nav.calculator') },
    { href: '/ustalar', label: trans('nav.masters') },
    { href: '/#qanday', label: trans('nav.how') },
    ...(isSeller.value ? [] : [{ href: '/usta-bolish', label: trans('onboarding.cta') }]),
]);

// Mobil (Bosh-mobil): bitta "O‘z" tugmasi — bosilganda keyingi tilga o‘tadi
const idx = computed(() => Math.max(0, LOCALES.findIndex((l) => l.code === page.props.locale)));
const next = computed(() => LOCALES[(idx.value + 1) % LOCALES.length]);
const cycle = () => router.post(`/til/${next.value.code}`, {}, { preserveScroll: true, preserveState: true });

const open = ref(false);
onUnmounted(router.on('navigate', () => (open.value = false)));
</script>

<template>
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-btn focus:bg-white focus:px-4 focus:py-2">{{ trans('nav.skip') }}</a>
    <header class="lg:border-b lg:border-line lg:bg-white">
        <div class="mx-auto flex items-center gap-8 px-4 py-3.5 lg:h-[72px] lg:max-w-[1280px] lg:px-8 lg:py-0">
            <Link href="/" class="no-underline" :aria-label="trans('nav.home')"><Logo /></Link>
            <nav :aria-label="trans('nav.main')" class="hidden flex-1 gap-6 text-[15px] font-medium lg:flex">
                <Link v-for="l in links" :key="l.href" :href="l.href" class="text-ink-2 no-underline hover:text-accent">{{ l.label }}</Link>
            </nav>
            <div class="hidden items-center gap-3 lg:flex">
                <LangSwitch />
                <template v-if="user">
                    <Button v-if="isSeller" href="/usta/sorovlar" variant="secondary" size="sm">{{ trans('nav.cabinet') }}</Button>
                    <Button href="/buyurtmalarim" variant="secondary" size="sm" icon="box">{{ trans('nav.my_orders') }}</Button>
                    <Link href="/hisob" class="relative no-underline" :aria-label="accountLabel">
                        <Avatar :initials="user.initials || '•'" :size="40" round light />
                        <span v-if="unread" class="absolute -top-1 -right-1 min-w-[18px] rounded-full bg-danger px-1 text-center text-[11px] leading-[18px] font-bold text-white" aria-hidden="true">{{ unread > 99 ? '99+' : unread }}</span>
                    </Link>
                </template>
                <Button v-else href="/kirish" variant="secondary" size="sm">{{ trans('nav.login') }}</Button>
            </div>
            <div class="ml-auto flex gap-2 lg:hidden">
                <button
                    type="button"
                    class="btn btn-sm btn-s h-10 px-2.5"
                    :lang="LOCALES[idx].code.replace('_', '-')"
                    :aria-label="trans('nav.language_next', { lang: next.name })"
                    @click="cycle"
                >
                    {{ LOCALES[idx].label }}
                </button>
                <button type="button" class="ib relative" :aria-label="trans('nav.menu')" :aria-expanded="open" aria-controls="mobil-menyu" @click="open = !open">
                    <Icon :name="open ? 'close' : 'list'" />
                    <span v-if="unread" class="absolute top-1 right-1 size-2.5 rounded-full bg-danger" aria-hidden="true" />
                </button>
            </div>
        </div>
        <nav v-if="open" id="mobil-menyu" :aria-label="trans('nav.main')" class="card mx-4 mb-2 flex flex-col gap-1 p-3 lg:hidden">
            <Link v-for="l in links" :key="l.href" :href="l.href" class="flex h-11 items-center rounded-[10px] px-3 text-ink-2 no-underline hover:bg-sand">{{ l.label }}</Link>
            <Link v-if="isSeller" href="/usta/sorovlar" class="flex h-11 items-center rounded-[10px] px-3 font-semibold no-underline hover:bg-sand">{{ trans('nav.cabinet') }}</Link>
            <Link v-if="user" href="/buyurtmalarim" class="flex h-11 items-center rounded-[10px] px-3 text-ink-2 no-underline hover:bg-sand">{{ trans('nav.my_orders') }}</Link>
            <Link v-if="user" href="/hisob" class="flex h-11 items-center rounded-[10px] px-3 text-ink-2 no-underline hover:bg-sand">{{ accountLabel }}</Link>
            <Link v-else href="/kirish" class="flex h-11 items-center rounded-[10px] px-3 font-semibold no-underline hover:bg-sand">{{ trans('nav.login') }}</Link>
            <LangSwitch class="mt-2 self-start" />
        </nav>
    </header>
</template>
