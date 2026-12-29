<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
</script>

<template>
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-btn focus:bg-white focus:px-4 focus:py-2">{{ trans('nav.skip') }}</a>
</template>
