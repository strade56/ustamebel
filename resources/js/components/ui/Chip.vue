<script setup lang="ts">
defineProps<{ active?: boolean }>();
</script>

<template>
    <button type="button" class="chip" :class="active && 'chip-on'" :aria-pressed="active ?? false">
        <slot />
    </button>
</template>
