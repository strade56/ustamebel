<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

// 6 ta katak: avtomatik keyingisiga o‘tadi, Backspace orqaga, butun kodni joylashtirish mumkin.
const props = withDefaults(defineProps<{ length?: number; error?: string }>(), { length: 6 });
const model = defineModel<string>({ default: '' });
const boxes = ref<HTMLInputElement[]>([]);

const digits = () => model.value.padEnd(props.length, ' ').slice(0, props.length).split('');
function set(i: number, v: string) {
    const d = digits();
    d[i] = v || ' ';
    model.value = d.join('').replace(/\s+$/, '');
}
function onInput(i: number, e: Event) {
    const el = e.target as HTMLInputElement;
    const v = el.value.replace(/\D/g, '');
    if (v.length > 1) return paste(v);
    set(i, v);
    if (v && i < props.length - 1) boxes.value[i + 1]?.focus();
}
function onKey(i: number, e: KeyboardEvent) {
    if (e.key === 'Backspace' && !digits()[i].trim() && i > 0) boxes.value[i - 1]?.focus();
}
function paste(v: string) {
    model.value = v.slice(0, props.length);
    boxes.value[Math.min(model.value.length, props.length - 1)]?.focus();
}
</script>

<template>
    <fieldset>
        <legend class="sr-only">{{ trans('auth.code_label') }}</legend>
        <div class="grid grid-cols-6 gap-1.5">
            <input
                v-for="i in length"
                :key="i"
                :ref="(el) => (boxes[i - 1] = el as HTMLInputElement)"
                :value="digits()[i - 1].trim()"
                inputmode="numeric"
                :autocomplete="i === 1 ? 'one-time-code' : 'off'"
                maxlength="6"
                class="inp p-0 text-center font-display text-xl font-bold"
                :class="error && 'border-danger'"
                :aria-label="trans('auth.digit_n', { n: String(i) })"
                :aria-invalid="!!error || undefined"
                @focus="($event.target as HTMLInputElement).select()"
                @input="onInput(i - 1, $event)"
                @keydown="onKey(i - 1, $event)"
                @paste.prevent="paste(($event.clipboardData?.getData('text') ?? '').replace(/\D/g, ''))"
            />
        </div>
        <p v-if="error" class="mt-2 text-[13px] text-danger" role="alert">{{ error }}</p>
    </fieldset>
</template>
