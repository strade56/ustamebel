<script setup lang="ts">
import { useId } from 'vue';

defineOptions({ inheritAttrs: false }); // maxlength, required va h.k. <label> ga emas, <input> ga tushadi
const props = defineProps<{
    id?: string;
    label: string;
    error?: string;
    hint?: string;
    type?: string;
    inputmode?: 'text' | 'numeric' | 'tel' | 'decimal';
    autocomplete?: string;
    placeholder?: string;
    /** Berilsa — ko‘p qatorli maydon (textarea) */
    rows?: number | string;
}>();
const model = defineModel<string | number | null>();
const uid = useId();
const id = props.id ?? uid;
</script>

<template>
    <div class="flex flex-col gap-2">
        <label :for="id" class="lbl">{{ label }}</label>
        <textarea
            v-if="rows"
            v-bind="$attrs"
            :id="id"
            v-model="model"
            :rows="rows"
            :placeholder="placeholder"
            class="inp h-auto py-3"
            :class="error && 'border-danger focus:border-danger'"
            :aria-invalid="!!error || undefined"
            :aria-describedby="error || hint ? `${id}-d` : undefined"
        />
        <input
            v-else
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
    </div>
</template>
