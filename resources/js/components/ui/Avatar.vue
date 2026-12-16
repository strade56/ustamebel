<script setup lang="ts">
// Rangni sotuvchi profilidan oladi (preview: #6B4A30, #3D5A4F …); bo‘lmasa yong‘oq.
withDefaults(defineProps<{ initials: string; size?: number; color?: string | null; round?: boolean; light?: boolean; accent?: boolean }>(), { size: 48 });
</script>

<template>
    <div
        class="av"
        :class="[round ? 'rounded-full' : '', light ? 'bg-sand-200 text-walnut' : accent ? 'bg-accent text-white' : '']"
        :style="{ width: `${size}px`, height: `${size}px`, fontSize: `${Math.round(size / 3)}px`, ...(color && !light && !accent ? { background: color } : {}) }"
        aria-hidden="true"
    >
        {{ initials }}
    </div>
</template>
