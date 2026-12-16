<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import Avatar from './ui/Avatar.vue';
import Button from './ui/Button.vue';
import LangSwitch from './ui/LangSwitch.vue';
import Logo from './ui/Logo.vue';

const user = computed(() => usePage().props.auth.user);
const links = computed(() => [
    { href: '/#turlar', label: trans('nav.types') },
    { href: '/kalkulyator', label: trans('nav.calculator') },
    { href: '/ustalar', label: trans('nav.masters') },
    { href: '/#qanday', label: trans('nav.how') },
]);
</script>

<template>
    <header class="border-b border-line bg-white">
        <div class="mx-auto flex h-[72px] max-w-[1280px] items-center gap-8 px-4 md:px-8">
            <Link href="/" class="no-underline" :aria-label="trans('nav.home')"><Logo /></Link>
            <nav :aria-label="trans('nav.main')" class="hidden flex-1 gap-6 text-[15px] font-medium lg:flex">
                <Link v-for="l in links" :key="l.href" :href="l.href" class="text-ink-2 no-underline hover:text-accent">{{ l.label }}</Link>
            </nav>
            <div class="ml-auto flex items-center gap-3 lg:ml-0">
                <LangSwitch class="hidden sm:flex" />
                <template v-if="user">
                    <Button href="/buyurtmalarim" variant="secondary" size="sm" icon="box" class="hidden sm:inline-flex">{{ trans('nav.my_orders') }}</Button>
                    <Avatar :initials="user.initials || '•'" :size="40" round light />
                </template>
                <Button v-else href="/kirish" variant="secondary" size="sm">{{ trans('nav.login') }}</Button>
            </div>
        </div>
    </header>
</template>
