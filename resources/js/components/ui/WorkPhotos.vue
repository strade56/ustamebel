<script setup lang="ts">
// Usta ishlaridan 3 ta namuna; bosilsa kattalashadi (native <dialog>: fokus tuzog‘i va Esc brauzerdan).
import { trans } from 'laravel-vue-i18n';
import { nextTick, ref } from 'vue';
import Icon from './Icon.vue';
import type { MasterSummary } from './MasterCard.vue';

defineProps<{ photos?: MasterSummary['photos']; more?: number; ratio?: string }>();
const PH = ['bg-photo', 'bg-photo-3', 'bg-photo-4'];
const zoom = ref<{ url: string; caption: string } | null>(null);
const dialog = ref<HTMLDialogElement | null>(null);
const enlarge = async (url: string, caption: string) => {
    zoom.value = { url, caption };
    await nextTick();
    dialog.value?.showModal();
};
</script>

<template>
    <div v-if="photos?.length" class="grid grid-cols-3 gap-1.5">
        <template v-for="(p, i) in photos.slice(0, 3)" :key="i">
            <button v-if="p.url" type="button" class="ph relative cursor-zoom-in overflow-hidden p-0" :class="[PH[i], ratio ?? 'aspect-[4/3]']" :aria-label="`${trans('master.zoom')}: ${p.caption}`" @click="enlarge(p.full ?? p.url, p.caption)">
                <img :src="p.url" :alt="p.caption" loading="lazy" class="size-full object-cover" />
                <span v-if="i === 2 && more" class="absolute bottom-1.5 left-1.5 rounded-md bg-white/90 px-1.5 py-0.5">+{{ more }}</span>
            </button>
            <div v-else class="ph" :class="[PH[i], ratio ?? 'aspect-[4/3]']">{{ p.caption }}</div>
        </template>
        <dialog v-if="zoom" ref="dialog" class="m-auto max-h-[92vh] max-w-[94vw] bg-transparent p-0 backdrop:bg-black/80" :aria-label="zoom.caption" @close="zoom = null" @click="dialog?.close()">
            <img :src="zoom.url" :alt="zoom.caption" class="max-h-[92vh] max-w-full rounded-[10px] object-contain" />
            <button type="button" class="ib absolute top-2 right-2 size-11 bg-white" :aria-label="trans('master.close')"><Icon name="close" :size="20" /></button>
        </dialog>
    </div>
</template>
