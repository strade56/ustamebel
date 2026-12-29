<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import Avatar from './Avatar.vue';
import SideNav from './SideNav.vue';
import type { NavItem } from './BottomNav.vue';

const props = defineProps<{
    user: { name: string; initials: string; role: string };
    counts?: { verification?: number; disputes?: number; reports?: number; certificates?: number; refunds?: number; payouts?: number; support?: number };
}>();

const items = computed<NavItem[]>(() => [
    { href: '/admin/tekshirish', label: trans('admin.nav.verification'), icon: 'verified', badge: props.counts?.verification, badgeTone: 'accent' },
    { href: '/admin/nizolar', label: trans('admin.nav.disputes'), icon: 'scale', badge: props.counts?.disputes, badgeTone: 'danger' },
    { href: '/admin/buyurtmalar', label: trans('admin.nav.orders'), icon: 'box' },
    { href: '/admin/foydalanuvchilar', label: trans('admin.nav.users'), icon: 'user' },
    { href: '/admin/shikoyatlar', label: trans('admin.nav.reports'), icon: 'alert', badge: props.counts?.reports, badgeTone: 'danger' },
    { href: '/admin/murojaatlar', label: trans('admin.nav.support'), icon: 'chat', badge: props.counts?.support, badgeTone: 'danger' },
    { href: '/admin/sertifikatlar', label: trans('admin.nav.certificates'), icon: 'file', badge: props.counts?.certificates, badgeTone: 'accent' },
    { href: '/admin/qaytarishlar', label: trans('admin.nav.refunds'), icon: 'wallet', badge: props.counts?.refunds, badgeTone: 'danger' },
    { href: '/admin/yechishlar', label: trans('admin.nav.payouts'), icon: 'wallet', badge: props.counts?.payouts, badgeTone: 'danger' },
    // Moliya va sozlamalar faqat adminda (SEC-01)
    ...(usePage().props.auth.user?.roles.includes('admin')
        ? [
              { href: '/admin/moliya', label: trans('admin.nav.finance'), icon: 'chart' as const },
              { href: '/admin/sozlamalar', label: trans('admin.nav.settings'), icon: 'gear' as const },
          ]
        : []),
]);
</script>

<template>
    <SideNav :items="items" :label="trans('admin.nav.label')" :section="trans('admin.nav.label')">
        <template #footer>
            <div class="mt-5 flex items-center gap-2.5 rounded-btn bg-sand px-3.5 py-3">
                <Avatar :initials="user.initials" :size="34" round accent />
                <div>
                    <b class="text-[13.5px]">{{ user.name }}</b>
                    <p class="muted text-xs">{{ user.role }}</p>
                </div>
            </div>
            <Link href="/chiqish" method="post" as="button" class="btn btn-s btn-sm mt-3 w-full">{{ trans('auth.logout') }}</Link>
        </template>
    </SideNav>
</template>
