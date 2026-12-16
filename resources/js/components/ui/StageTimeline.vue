<script setup lang="ts">
import Icon from './Icon.vue';

export type StageState = 'done' | 'current' | 'pending' | 'dispute';
export interface TimelineStage {
    key: string;
    label: string;
    sub?: string; // vertikal: ikkinchi qator
    meta?: string; // sana yoki muddat
    metaTone?: 'muted' | 'warning';
    state: StageState;
}

withDefaults(
    defineProps<{
        stages: TimelineStage[];
        variant?: 'horizontal' | 'vertical' | 'compact';
        closed?: boolean; // compact: hammasi yashil
        label?: string; // compact uchun aria-label
    }>(),
    { variant: 'horizontal' },
);
</script>

<template>
    <!-- Gorizontal — desktop -->
    <ol v-if="variant === 'horizontal'" class="grid grid-cols-7">
        <li v-for="(s, i) in stages" :key="s.key" class="relative flex flex-col gap-2.5" :class="i < stages.length - 1 && 'pr-2'" :aria-current="s.state === 'current' ? 'step' : undefined">
            <div
                v-if="i < stages.length - 1"
                class="absolute top-[15px] right-0 left-8 h-[3px]"
                :class="s.state === 'done' ? 'bg-accent' : s.state === 'dispute' ? 'bg-danger' : 'bg-line-track'"
            />
            <div v-if="s.state === 'done'" class="flex size-8 items-center justify-center rounded-full bg-accent text-white">
                <Icon name="check" :size="16" :stroke="3" />
            </div>
            <div v-else-if="s.state === 'current'" class="box-border flex size-8 items-center justify-center rounded-full border-[3px] border-accent bg-white">
                <div class="size-2.5 rounded-full bg-accent" />
            </div>
            <div v-else-if="s.state === 'dispute'" class="flex size-8 items-center justify-center rounded-full bg-danger font-display text-base font-extrabold text-white">!</div>
            <div v-else class="box-border flex size-8 items-center justify-center rounded-full border-2 border-line-strong bg-white font-display text-[13px] font-bold text-ink-muted">{{ i + 1 }}</div>
            <b class="text-sm" :class="{ 'text-accent': s.state === 'current', 'text-ink-label': s.state === 'pending', 'text-danger': s.state === 'dispute' }">{{ s.label }}</b>
            <span class="text-[12.5px]" :class="s.metaTone === 'warning' ? 'font-semibold text-warning' : 'muted'">{{ s.meta ?? '—' }}</span>
        </li>
    </ol>

    <!-- Vertikal — mobil -->
    <ol v-else-if="variant === 'vertical'">
        <li v-for="(s, i) in stages" :key="s.key" class="flex gap-3.5" :aria-current="s.state === 'current' ? 'step' : undefined">
            <div class="flex flex-col items-center">
                <div v-if="s.state === 'done'" class="flex size-7 flex-none items-center justify-center rounded-full bg-accent text-white">
                    <Icon name="check" :size="14" :stroke="3" />
                </div>
                <div v-else-if="s.state === 'current'" class="box-border flex size-7 flex-none items-center justify-center rounded-full border-[3px] border-accent bg-white">
                    <div class="size-[9px] rounded-full bg-accent" />
                </div>
                <div v-else-if="s.state === 'dispute'" class="flex size-7 flex-none items-center justify-center rounded-full bg-danger font-display text-base font-extrabold text-white">!</div>
                <div v-else class="box-border size-7 flex-none rounded-full border-2 border-line-strong bg-white" />
                <div v-if="i < stages.length - 1" class="min-h-5 w-[3px] flex-1" :class="s.state === 'done' ? 'bg-accent' : s.state === 'dispute' ? 'bg-danger' : 'bg-line-track'" />
            </div>
            <div class="flex flex-1 flex-col gap-3" :class="i < stages.length - 1 ? 'pb-[18px]' : 'pb-1'">
                <div class="flex justify-between gap-2">
                    <div>
                        <b class="text-[15px]" :class="{ 'text-accent': s.state === 'current', 'text-ink-label': s.state === 'pending', 'text-danger': s.state === 'dispute' }">{{ s.label }}</b>
                        <p v-if="s.sub" class="muted mt-0.5 text-[13px]">{{ s.sub }}</p>
                    </div>
                    <span v-if="s.meta" class="text-[13px] whitespace-nowrap" :class="s.metaTone === 'warning' ? 'font-semibold text-warning' : 'muted'">{{ s.meta }}</span>
                </div>
                <slot v-if="s.state === 'current' || s.state === 'dispute'" name="current" :stage="s" />
            </div>
        </li>
    </ol>

    <!-- Ixcham — ro‘yxat va kanban: 7 ta segment -->
    <div v-else class="flex gap-[3px]" role="img" :aria-label="label">
        <div
            v-for="s in stages"
            :key="s.key"
            class="h-1 flex-1 rounded-sm"
            :class="closed ? 'bg-success' : s.state === 'done' ? 'bg-accent' : s.state === 'dispute' ? 'bg-danger' : s.state === 'current' ? 'bg-accent-soft' : 'bg-line-track'"
        />
    </div>
</template>
