<script setup lang="ts">
// Sotuvchi kabineti: desktopda yon panel (Sorovlar-desktop .side), mobilda pastki navigatsiya (Sorovlar-mobil).
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import SkipLink from '@/components/SkipLink.vue';
import BottomNav, { type NavItem } from '@/components/ui/BottomNav.vue';
import SellerSidebar from '@/components/ui/SellerSidebar.vue';

withDefaults(defineProps<{ bottomNav?: boolean }>(), { bottomNav: true });

const page = usePage();
const seller = computed(() => page.props.seller);

const mobileItems = computed<NavItem[]>(() => [
    { href: '/usta/sorovlar', label: trans('seller.nav.requests_short'), icon: 'list' },
    { href: '/usta/buyurtmalar', label: trans('seller.nav.orders'), icon: 'box' },
    { href: '/usta/moliya', label: trans('seller.nav.finance'), icon: 'wallet' },
    { href: '/usta/profil', label: trans('measurer.nav.profile'), icon: 'user' }, // mobilda til va chiqish shu yerda
]);
</script>

<template>
    <div class="min-h-dvh bg-sand" :class="bottomNav !== false && 'pb-[92px] lg:pb-0'">
        <SkipLink />
        <div class="mx-auto box-border flex max-w-[1440px] flex-wrap gap-6 lg:p-6">
            <SellerSidebar v-if="seller" class="hidden lg:flex" :seller="seller" :counts="seller.counts" />
            <main class="flex min-w-0 flex-[999_1_600px] flex-col gap-5 max-lg:gap-0">
                <slot />
            </main>
        </div>
        <BottomNav v-if="bottomNav !== false" class="lg:hidden" :items="mobileItems" :label="trans('seller.nav.label')" />
    </div>
</template>
