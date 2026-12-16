<script setup lang="ts">
// SellerSidebar va AdminSidebar uchun umumiy asos (preview’dagi .side).
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from './Icon.vue';
import Logo from './Logo.vue';
import type { NavItem } from './BottomNav.vue';

defineProps<{ items: NavItem[]; label: string; section?: string }>();
const url = computed(() => usePage().url);

const BADGE = {
    wood: 'bg-sand-200 text-walnut',
    accent: 'bg-accent text-white',
    danger: 'bg-danger text-white',
};
</script>

<template>
    <nav
        :aria-label="label"
        class="box-border flex max-w-[260px] min-w-[220px] flex-[1_1_240px] flex-col gap-1 self-start rounded-card border border-line bg-white px-3 py-[18px]"
    >
        <div class="px-2" :class="section ? 'pb-1.5' : 'pb-4'"><Logo /></div>
        <span v-if="section" class="sec px-2.5 pb-3.5">{{ section }}</span>
        <Link
            v-for="item in items"
            :key="item.href"
            :href="item.href"
            class="flex h-11 items-center gap-3 rounded-[10px] px-3.5 text-[15px] no-underline"
            :class="url.startsWith(item.href) ? 'bg-accent-50 font-semibold text-accent hover:text-accent' : 'font-medium text-ink-2 hover:bg-sand-100 hover:text-ink'"
            :aria-current="url.startsWith(item.href) ? 'page' : undefined"
        >
            <Icon :name="item.icon" />
            {{ item.label }}
            <span
                v-if="item.badge"
                class="ml-auto box-border h-[22px] min-w-[22px] rounded-[11px] px-1.5 text-center text-xs leading-[22px] font-bold"
                :class="BADGE[item.badgeTone ?? 'wood']"
            >{{ item.badge }}</span>
        </Link>
        <slot name="footer" />
    </nav>
</template>
