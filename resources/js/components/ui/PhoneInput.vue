<script setup lang="ts">
import { useId } from 'vue';
import { maskPhone } from '@/lib/format';

defineProps<{ label: string; error?: string }>();
const model = defineModel<string>({ default: '+998 ' });
const id = useId();
const onInput = (e: Event) => {
    const el = e.target as HTMLInputElement;
    model.value = maskPhone(el.value);
    el.value = model.value;
};
</script>

<template>
    <label :for="id" class="flex flex-col gap-2">
        <span class="lbl">{{ label }}</span>
        <input
            :id="id"
            :value="model"
            type="tel"
            inputmode="tel"
            autocomplete="tel"
            maxlength="17"
            placeholder="+998 90 123 45 67"
            class="inp"
            :class="error && 'border-danger focus:border-danger'"
            :aria-invalid="!!error || undefined"
            :aria-describedby="error ? `${id}-e` : undefined"
            @input="onInput"
        />
        <span v-if="error" :id="`${id}-e`" class="text-[13px] text-danger">{{ error }}</span>
    </label>
</template>
