<script setup lang="ts">
import { useId } from 'vue';

defineOptions({ inheritAttrs: false }); // maxlength, required va h.k. <label> ga emas, <input> ga tushadi
defineProps<{
    label: string;
    error?: string;
    hint?: string;
    type?: string;
    inputmode?: 'text' | 'numeric' | 'tel' | 'decimal';
    autocomplete?: string;
    placeholder?: string;
}>();
const model = defineModel<string | number | null>();
const id = useId();
</script>

<template>
    <label :for="id" class="flex flex-col gap-2">
        <span class="lbl">{{ label }}</span>
        <input
            v-bind="$attrs"
            :id="id"
            v-model="model"
            :type="type ?? 'text'"
            :inputmode="inputmode"
            :autocomplete="autocomplete"
            :placeholder="placeholder"
            class="inp"
            :class="error && 'border-danger focus:border-danger'"
            :aria-invalid="!!error || undefined"
            :aria-describedby="error || hint ? `${id}-d` : undefined"
        />
        <span v-if="error" :id="`${id}-d`" class="text-[13px] text-danger" role="alert">{{ error }}</span>
        <span v-else-if="hint" :id="`${id}-d`" class="muted text-[13px]">{{ hint }}</span>
    </label>
</template>
