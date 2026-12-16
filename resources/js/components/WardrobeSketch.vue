<script setup lang="ts">
// Sxematik eskiz: o‘lcham 300/4000 masshtabda, 3+ eshikda o‘rtadagisi oyna (Kalkulyator-desktop skripti).
import { computed } from 'vue';

const props = withDefaults(defineProps<{ w: number; h: number; doors: number; color: string; scale?: number; frame?: number }>(), {
    scale: 300 / 4000,
    frame: 4,
});
const mirror = computed(() => (props.doors >= 3 ? Math.floor(props.doors / 2) : -1));
</script>

<template>
    <div
        class="box-border flex border-solid border-wood-frame bg-wood-frame"
        :style="{ width: `${Math.round(w * scale)}px`, height: `${Math.round(h * scale)}px`, borderWidth: `${frame}px`, borderTopWidth: `${frame * 2}px` }"
        aria-hidden="true"
    >
        <div
            v-for="i in doors"
            :key="i"
            class="flex-1 border-2 border-wood-frame"
            :class="[i > 1 && '-ml-0.5', i - 1 === mirror && 'bg-linear-135 from-ill-mirror-a via-ill-mirror-b via-55% to-ill-mirror-a']"
            :style="i - 1 === mirror ? undefined : { background: color }"
        />
    </div>
</template>
