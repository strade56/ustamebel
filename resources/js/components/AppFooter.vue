<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import { masterLink } from '@/lib/roles';
import Logo from './ui/Logo.vue';

const masters = computed(() => masterLink(usePage().props.auth.user?.roles));
</script>

<template>
    <footer class="mt-24 border-t border-line bg-white">
        <div class="mx-auto flex max-w-[1280px] flex-wrap justify-between gap-6 p-8 text-sm">
            <Logo />
            <div class="muted flex flex-wrap items-center gap-6">
                <a href="tel:+998712004545" class="text-ink-muted no-underline">+998 71 200 45 45</a>
                <Link href="/yordam" class="text-ink-muted">{{ trans('support.title') }}</Link>
                <Link v-if="masters" :href="masters" class="text-ink-muted">{{ trans('footer.for_masters') }}</Link>
                <Link href="/oferta" class="text-ink-muted">{{ trans('footer.offer') }}</Link>
                <!-- shortcut: Telegram kanal havolasi hali yo‘q (ochiq savol 15) — manzil kelgach qo‘shiladi -->
            </div>
        </div>
    </footer>
</template>
