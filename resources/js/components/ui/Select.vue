<script setup lang="ts">
import { useId } from 'vue';

defineProps<{ label: string; options: { value: string | number; label: string }[]; error?: string }>();
const model = defineModel<string | number | null>();
const id = useId();
</script>

<template>
    <label :for="id" class="flex flex-col gap-2">
        <span class="lbl">{{ label }}</span>
        <select :id="id" v-model="model" class="inp" :class="error && 'border-danger'" :aria-invalid="!!error || undefined">
            <option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
        <span v-if="error" class="text-[13px] text-danger">{{ error }}</span>
    </label>
</template>
