<script setup lang="ts">
// Admin paneli: yon panel (Admin-*.html .side) + kontent. Desktop-first; lg dan torda menyu tugma ortida (UX-20).
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import SkipLink from '@/components/SkipLink.vue';
import AdminSidebar from '@/components/ui/AdminSidebar.vue';
import Icon from '@/components/ui/Icon.vue';
import LangSwitch from '@/components/ui/LangSwitch.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const counts = computed(() => page.props.admin?.counts);
const open = ref(false);
const waiting = computed(() => Object.values(counts.value ?? {}).reduce((a, b) => a + (b ?? 0), 0));
const role = computed(() => user.value?.roles.includes('admin') ? trans('admin.role.admin') : trans('admin.role.moderator'));
</script>

<template>
    <div class="min-h-dvh bg-sand">
        <SkipLink />
        <div class="mx-auto box-border flex max-w-[1440px] flex-wrap gap-6 p-4 lg:p-6">
            <div class="flex w-full items-center justify-between gap-3 lg:hidden">
                <button type="button" class="btn btn-s h-11" aria-controls="admin-menu" :aria-expanded="open" @click="open = !open">
                    <Icon :name="open ? 'close' : 'list'" :size="18" />{{ trans('admin.nav.menu') }}
                    <span v-if="waiting" class="min-w-[22px] rounded-[11px] bg-danger px-1.5 text-xs leading-[22px] font-bold text-white">{{ waiting }}</span>
                </button>
                <LangSwitch />
            </div>
            <AdminSidebar v-if="user" id="admin-menu" class="max-lg:max-w-none max-lg:basis-full" :class="!open && 'max-lg:hidden'" :user="{ name: user.name ?? '', initials: user.initials, role }" :counts="counts" />
            <main class="flex min-w-0 flex-[999_1_600px] flex-col gap-5">
                <LangSwitch class="self-end max-lg:hidden" />
                <slot />
            </main>
        </div>
    </div>
</template>
