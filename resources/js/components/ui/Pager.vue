<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

defineProps<{ prev: string | null; next: string | null }>();
</script>

<template>
    <nav v-if="prev || next" class="flex gap-2.5" :aria-label="trans('admin.pages')">
        <Link v-if="prev" :href="prev" class="btn btn-s no-underline">{{ trans('admin.prev') }}</Link>
        <Link v-if="next" :href="next" class="btn btn-s no-underline">{{ trans('admin.next') }}</Link>
    </nav>
</template>
