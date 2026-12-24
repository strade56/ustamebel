<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import Badge from './Badge.vue';
import Icon from './Icon.vue';
import LangSwitch from './LangSwitch.vue';
import SideNav from './SideNav.vue';
import type { NavItem } from './BottomNav.vue';

const props = defineProps<{
    seller: { name: string; plan: 'free' | 'standard' | 'pro'; verified: boolean; telegram: boolean };
    counts?: { requests?: number; orders?: number; messages?: number };
}>();

const items = computed<NavItem[]>(() => [
    { href: '/usta/sorovlar', label: trans('seller.nav.requests'), icon: 'list', badge: props.counts?.requests, badgeTone: 'accent' },
    { href: '/usta/buyurtmalar', label: trans('seller.nav.orders'), icon: 'box', badge: props.counts?.orders },
    { href: '/usta/xabarlar', label: trans('seller.nav.messages'), icon: 'chat', badge: props.counts?.messages },
    { href: '/usta/moliya', label: trans('seller.nav.finance'), icon: 'wallet' },
    { href: '/usta/hisobotlar', label: trans('seller.nav.reports'), icon: 'chart' },
    { href: '/usta/profil', label: trans('seller.nav.profile'), icon: 'user' },
]);
</script>

<template>
    <SideNav :items="items" :label="trans('seller.nav.label')">
        <template #footer>
            <div class="mt-5 flex flex-col gap-2 rounded-btn bg-sand p-3.5">
                <div class="flex items-center justify-between">
                    <b class="text-sm">{{ seller.name }}</b>
                    <Badge kind="escrow" class="h-[22px] text-[11px]">{{ trans(`plan.${seller.plan}`) }}</Badge>
                </div>
                <Badge v-if="seller.verified" kind="verified" class="self-start" />
                <a href="/usta/telegram/ulash" class="inline-flex items-center gap-1.5 text-[13px]">
                    <Icon name="telegram" :size="16" />
                    {{ seller.telegram ? trans('seller.telegram_on') : trans('seller.telegram_off') }}
                </a>
            </div>
            <LangSwitch class="mt-3 self-start" />
            <Link href="/chiqish" method="post" as="button" class="btn btn-s btn-sm mt-3 w-full">{{ trans('auth.logout') }}</Link>
        </template>
    </SideNav>
</template>
