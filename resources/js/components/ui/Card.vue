<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'default' | 'dispute' | 'closed' | 'escrow' | 'selected'; as?: string }>(), {
    tone: 'default',
    as: 'div',
});
</script>

<template>
    <component
        :is="as"
        class="card"
        :class="{
            'border-danger-line bg-danger-tint': tone === 'dispute',
            'border-success-line bg-success-tint': tone === 'closed',
            'border-accent bg-accent text-white': tone === 'escrow',
            'border-2 border-accent': tone === 'selected',
        }"
    >
        <slot />
    </component>
</template>
