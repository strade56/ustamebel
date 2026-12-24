<script setup lang="ts">
// Sotuvchi kabineti: desktopda yon panel (Sorovlar-desktop .side), mobilda pastki navigatsiya (Sorovlar-mobil).
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import BottomNav, { type NavItem } from '@/components/ui/BottomNav.vue';
import SellerSidebar from '@/components/ui/SellerSidebar.vue';

withDefaults(defineProps<{ bottomNav?: boolean }>(), { bottomNav: true });

const page = usePage();
const seller = computed(() => page.props.seller);
const status = computed(() => page.props.flash.status);
const error = computed(() => page.props.flash.error);

const mobileItems = computed<NavItem[]>(() => [
    { href: '/usta/sorovlar', label: trans('seller.nav.requests_short'), icon: 'list' },
    { href: '/usta/buyurtmalar', label: trans('seller.nav.orders'), icon: 'box' },
    { href: '/usta/xabarlar', label: trans('seller.nav.messages'), icon: 'chat' },
    { href: '/usta/moliya', label: trans('seller.nav.finance'), icon: 'wallet' },
    { href: '/usta/profil', label: trans('measurer.nav.profile'), icon: 'user' }, // mobilda til va chiqish shu yerda
]);
</script>

<template>
    <div class="min-h-dvh bg-sand" :class="bottomNav !== false && 'pb-[92px] lg:pb-0'">
        <div class="mx-auto box-border flex max-w-[1440px] flex-wrap gap-6 lg:p-6">
            <SellerSidebar v-if="seller" class="hidden lg:flex" :seller="seller" :counts="seller.counts" />
            <main class="flex min-w-0 flex-[999_1_600px] flex-col gap-5 max-lg:gap-0">
                <p v-if="status" role="status" class="rounded-btn bg-accent-50 px-3.5 py-3 text-[13.5px] text-accent-ink max-lg:mx-4 max-lg:mt-3">{{ status }}</p>
                <p v-if="error" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger max-lg:mx-4 max-lg:mt-3">{{ error }}</p>
                <slot />
            </main>
        </div>
        <BottomNav v-if="bottomNav !== false" class="lg:hidden" :items="mobileItems" :label="trans('seller.nav.label')" />
    </div>
</template>
