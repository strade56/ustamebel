<script setup lang="ts">
// Xaridor imzosi: canvas, barmoq/qalam bilan; PNG blob sifatida olinadi.
import { trans } from 'laravel-vue-i18n';
import { onMounted, ref } from 'vue';

const emit = defineEmits<{ change: [hasInk: boolean] }>();
const canvas = ref<HTMLCanvasElement | null>(null);
const inked = ref(false);
let drawing = false;

function ctx() {
    const c = canvas.value!.getContext('2d')!;
    c.lineWidth = 2.5;
    c.lineCap = 'round';
    c.lineJoin = 'round';
    c.strokeStyle = getComputedStyle(canvas.value!).color // matn rangi (ink);

    return c;
}
function pos(e: PointerEvent) {
    const r = canvas.value!.getBoundingClientRect();

    return { x: ((e.clientX - r.left) * canvas.value!.width) / r.width, y: ((e.clientY - r.top) * canvas.value!.height) / r.height };
}
function down(e: PointerEvent) {
    drawing = true;
    canvas.value!.setPointerCapture(e.pointerId);
    const { x, y } = pos(e);
    const c = ctx();
    c.beginPath();
    c.moveTo(x, y);
    c.lineTo(x + 0.01, y);
    c.stroke();
}
function move(e: PointerEvent) {
    if (!drawing) return;
    const { x, y } = pos(e);
    const c = ctx();
    c.lineTo(x, y);
    c.stroke();
    if (!inked.value) {
        inked.value = true;
        emit('change', true);
    }
}
function up() {
    if (drawing && inked.value) emit('change', true); // qoralama har chiziqdan keyin saqlanadi
    drawing = false;
}

function clear() {
    canvas.value!.getContext('2d')!.clearRect(0, 0, canvas.value!.width, canvas.value!.height);
    inked.value = false;
    emit('change', false);
}
const toBlob = () => new Promise<Blob | null>((resolve) => canvas.value!.toBlob(resolve, 'image/png'));
async function restore(blob: Blob) {
    const img = await createImageBitmap(blob);
    canvas.value?.getContext('2d')!.drawImage(img, 0, 0);
    inked.value = true;
    emit('change', true);
}

onMounted(() => {
    canvas.value!.width = 640;
    canvas.value!.height = 240;
});
defineExpose({ clear, toBlob, restore });
</script>

<template>
    <div class="flex flex-col gap-2">
        <div class="flex items-center justify-between">
            <span class="text-[15px] font-bold">{{ trans('measurer.signature') }}</span>
            <button type="button" class="cursor-pointer border-0 bg-transparent p-0 text-[13px] font-semibold text-accent underline" @click="clear">{{ trans('measurer.clear') }}</button>
        </div>
        <div class="relative overflow-hidden rounded-btn border-[1.5px] border-dashed border-dash bg-sand-100">
            <canvas ref="canvas" class="block h-[120px] w-full touch-none" :aria-label="trans('measurer.signature')" @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up" />
            <span v-if="!inked" class="pointer-events-none absolute inset-0 flex items-center justify-center text-[13px] text-ink-muted">{{ trans('measurer.sign_here') }}</span>
        </div>
    </div>
</template>
