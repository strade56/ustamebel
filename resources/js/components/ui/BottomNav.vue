<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon, { type IconName } from './Icon.vue';

export interface NavItem {
    href: string;
    label: string;
    icon: IconName;
    badge?: number | null;
    badgeTone?: 'wood' | 'accent' | 'danger';
}

const props = defineProps<{ items: NavItem[]; label: string }>();
const url = computed(() => usePage().url);
const isActive = (href: string) => (href === '/' ? url.value === '/' : url.value.startsWith(href));
const active = computed(() => props.items.map((i) => isActive(i.href)));
</script>

<template>
    <nav
        :aria-label="label"
        class="fixed inset-x-0 bottom-0 z-20 flex h-[76px] border-t border-line bg-white pb-[env(safe-area-inset-bottom)]"
    >
        <Link
            v-for="(item, i) in items"
            :key="item.href"
            :href="item.href"
            class="flex flex-1 flex-col items-center gap-1 pt-2.5 text-[11px] font-semibold no-underline"
            :class="active[i] ? 'text-accent hover:text-accent' : 'text-ink-muted hover:text-ink'"
            :aria-current="active[i] ? 'page' : undefined"
        >
            <Icon :name="item.icon" :size="22" />
            {{ item.label }}
        </Link>
    </nav>
</template>
