<script setup lang="ts">
// Admin paneli: yon panel (Admin-*.html .side) + kontent. Desktop-first; mobilda panel tepada.
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminSidebar from '@/components/ui/AdminSidebar.vue';
import LangSwitch from '@/components/ui/LangSwitch.vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const counts = computed(() => page.props.admin?.counts);
const status = computed(() => page.props.flash.status);
const error = computed(() => page.props.flash.error);
const role = computed(() => user.value?.roles.includes('admin') ? trans('admin.role.admin') : trans('admin.role.moderator'));
</script>

<template>
    <div class="min-h-dvh bg-sand">
        <div class="mx-auto box-border flex max-w-[1440px] flex-wrap gap-6 p-4 lg:p-6">
            <AdminSidebar v-if="user" :user="{ name: user.name ?? '', initials: user.initials, role }" :counts="counts" />
            <main class="flex min-w-0 flex-[999_1_600px] flex-col gap-5">
                <LangSwitch class="self-end" />
                <p v-if="status" role="status" class="rounded-btn bg-accent-50 px-3.5 py-3 text-[13.5px] text-accent-ink">{{ status }}</p>
                <p v-if="error" role="alert" class="rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger">{{ error }}</p>
                <slot />
            </main>
        </div>
    </div>
</template>
