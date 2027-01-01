<script setup lang="ts">
import { useId } from 'vue';

defineProps<{ label: string; options: { value: string | number; label: string }[]; error?: string }>();
const model = defineModel<string | number | null>();
const id = useId();
</script>

<template>
    <div class="flex flex-col gap-2">
        <label :for="id" class="lbl">{{ label }}</label>
        <select :id="id" v-model="model" class="inp" :class="error && 'border-danger'" :aria-invalid="!!error || undefined" :aria-describedby="error ? `${id}-e` : undefined">
            <option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>
        <span v-if="error" :id="`${id}-e`" class="text-[13px] text-danger" role="alert">{{ error }}</span>
    </div>
</template>
