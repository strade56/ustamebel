<script setup lang="ts">
// Admin — sozlamalar: escrow ulushlari, tarif komissiyalari, lid narxlari. shortcut: kalkulyator formulasi tahriri keyin.
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import Input from '@/components/ui/Input.vue';

const props = defineProps<{
    split: number[];
    plans: { id: number; code: string; commission: number }[];
    leads: { max_budget: number | null; price: number }[];
    secondApproval: number;
    measurerFee: number;
    holidays: string[];
}>();
const form = useForm({ holidays: props.holidays.join(', '), second_approval: props.secondApproval, measurer_fee: props.measurerFee, split: [...props.split], plans: props.plans.map((p) => ({ id: p.id, commission: p.commission })), leads: props.leads.map((l) => ({ ...l })) });
const save = () => form.transform((d) => ({ ...d, holidays: d.holidays.split(/[\s,;]+/).filter(Boolean) })).post('/admin/sozlamalar', { preserveScroll: true });
const sum = computed(() => Math.round(form.split.reduce((a, b) => a + Number(b || 0), 0) * 100) / 100);
const err = (k: string) => Object.entries(form.errors).find(([x]) => x === k || (k === 'holidays' && x.startsWith('holidays')))?.[1];
// Maydon ostida ko‘rsatilmagan xatolar (masalan, ulushlar yig‘indisi)
const errors = computed(() => Object.entries(form.errors).filter(([k]) => !/^(split\.\d|plans\.\d+\.commission|leads\.\d+\.(max_budget|price)|second_approval|measurer_fee|holidays)/.test(k)).map(([, v]) => v));
const STAGES = ['advance', 'production', 'installation'] as const;
</script>

<template>
    <Head :title="trans('admin.settings.title')" />
    <AdminLayout>
        <div class="flex flex-col gap-1">
            <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.settings.title') }}</h1>
            <p class="muted text-[15px]">{{ trans('admin.settings.subtitle') }}</p>
        </div>

        <form class="flex max-w-[720px] flex-col gap-5" @submit.prevent="save">
            <section class="card flex flex-col gap-3 p-[22px]">
                <h2 class="text-lg">{{ trans('admin.settings.split') }}</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <Input v-for="(s, i) in STAGES" :key="s" v-model.number="form.split[i]" type="number" min="1" max="100" step="0.5" :label="`${trans(`order.stage.${s}`)}, %`" :error="err(`split.${i}`)" />
                </div>
                <p class="text-[13px]" :class="sum === 100 ? 'text-success' : 'text-danger'">{{ trans('admin.settings.split_total', { n: String(sum) }) }}</p>
            </section>

            <section class="card flex flex-col gap-3 p-[22px]">
                <h2 class="text-lg">{{ trans('admin.settings.commission') }}</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    <Input v-for="(p, i) in form.plans" :key="p.id" v-model.number="p.commission" type="number" min="0" max="30" step="0.1" :label="`${trans(`plan.${plans[i].code}`)}, %`" :error="err(`plans.${i}.commission`)" />
                </div>
            </section>

            <section class="card flex flex-col gap-3 p-[22px]">
                <h2 class="text-lg">{{ trans('admin.settings.leads') }}</h2>
                <div v-for="(l, i) in form.leads" :key="i" class="grid gap-3 sm:grid-cols-2">
                    <Input v-model.number="l.max_budget" type="number" min="1" :label="trans('admin.settings.budget_to')" :placeholder="trans('admin.settings.unlimited')" :error="err(`leads.${i}.max_budget`)" />
                    <Input v-model.number="l.price" type="number" min="1" :label="trans('admin.settings.lead_price')" :error="err(`leads.${i}.price`)" />
                </div>
            </section>

            <section class="card flex flex-col gap-3 p-[22px]">
                <h2 class="text-lg">{{ trans('admin.nav.disputes') }}</h2>
                <Input v-model.number="form.second_approval" type="number" min="0" :label="trans('admin.settings.second_approval')" :error="form.errors.second_approval" />
                <p class="muted text-[13px]">{{ trans('admin.settings.second_approval_hint') }}</p>
            </section>

            <section class="card flex flex-col gap-3 p-[22px]">
                <h2 class="text-lg">{{ trans('admin.settings.measurer') }}</h2>
                <Input v-model.number="form.measurer_fee" :label="trans('admin.settings.measurer_fee')" type="number" min="0" :hint="trans('admin.settings.measurer_fee_hint')" :error="form.errors.measurer_fee" />
            </section>

            <section class="card flex flex-col gap-3 p-[22px]">
                <h2 class="text-lg">{{ trans('admin.settings.holidays') }}</h2>
                <Input v-model="form.holidays" :label="trans('admin.settings.holidays_label')" placeholder="10.03.2027, 17.05.2027" :error="err('holidays')" />
                <p class="muted text-[13px]">{{ trans('admin.settings.holidays_hint') }}</p>
            </section>

            <p v-for="e in errors" :key="e" role="alert" class="text-[13px] text-danger">{{ e }}</p>
            <button type="submit" class="btn btn-p self-start" :disabled="form.processing">{{ trans('admin.settings.save') }}</button>
        </form>
    </AdminLayout>
</template>
