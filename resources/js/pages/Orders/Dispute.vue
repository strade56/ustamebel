<script setup lang="ts">
// "Muammo bor" formasi. shortcut: alohida preview yo‘q — Kuzatuv-nizo’dagi sabablar va dalillar asosida.
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import Button from '@/components/ui/Button.vue';
import Chip from '@/components/ui/Chip.vue';
import Icon from '@/components/ui/Icon.vue';
import { shrink } from '@/lib/image';

const props = defineProps<{ order: { id: number; number: string; stage: string }; reasons: string[] }>();

const pickFiles = async (e: Event) => (form.files = await Promise.all(Array.from((e.target as HTMLInputElement).files ?? []).map(shrink)));
const form = useForm<{ reasons: string[]; description: string; files: File[] }>({ reasons: [], description: '', files: [] });
const toggle = (r: string) => (form.reasons = form.reasons.includes(r) ? form.reasons.filter((x) => x !== r) : [...form.reasons, r]);
const submit = () => form.post(`/buyurtma/${props.order.id}/nizo`, { forceFormData: true });
const fileErrors = () => Object.entries(form.errors).filter(([k]) => k.startsWith('files')).map(([, v]) => v);
</script>

<template>
    <Head :title="trans('dispute.form_title')" />
    <AppHeader class="hidden lg:block" />
    <div class="lg:hidden"><PageBar :title="trans('dispute.form_title')" :subtitle="`#${order.number} · ${order.stage}`" :back="`/buyurtma/${order.id}`" /></div>

    <main class="mx-auto box-border flex max-w-[560px] flex-col gap-3.5 px-4 pt-2 pb-10 lg:pt-10">
        <h1 class="hidden text-[28px] lg:block">{{ trans('dispute.form_title') }}</h1>
        <div class="flex items-start gap-3 rounded-btn bg-danger-tint-2 px-4 py-3.5 text-sm leading-normal text-danger-text">
            <span class="mt-0.5 text-danger"><Icon name="shield" /></span>
            <p>{{ trans('dispute.form_note') }}</p>
        </div>

        <form class="card flex flex-col gap-4 p-[18px]" @submit.prevent="submit">
            <fieldset class="m-0 flex flex-col gap-2.5 border-0 p-0">
                <legend class="lbl mb-2.5">{{ trans('dispute.reasons') }}</legend>
                <div class="flex flex-wrap gap-2">
                    <Chip v-for="r in reasons" :key="r" :active="form.reasons.includes(r)" @click="toggle(r)">{{ trans(`dispute.reason.${r}`) }}</Chip>
                </div>
                <p v-if="form.errors.reasons || form.errors['reasons.0']" class="text-[13px] text-danger">{{ form.errors.reasons ?? form.errors['reasons.0'] }}</p>
            </fieldset>

            <div class="flex flex-col gap-2">
                <label for="d-desc" class="lbl">{{ trans('dispute.description') }}</label>
                <textarea id="d-desc" v-model="form.description" rows="5" class="inp h-auto py-3" :placeholder="trans('dispute.description_ph')" />
                <p v-if="form.errors.description" class="text-[13px] text-danger">{{ form.errors.description }}</p>
            </div>

            <div class="flex flex-col gap-2">
                <label for="d-files" class="lbl">{{ trans('dispute.files') }}</label>
                <input id="d-files" type="file" multiple accept="image/*,video/mp4,video/quicktime" class="text-sm" @change="pickFiles" />
                <span class="muted text-xs">{{ trans('dispute.files_hint') }}</span>
                <p v-for="msg in fileErrors()" :key="msg" class="text-[13px] text-danger">{{ msg }}</p>
            </div>
            <p v-if="(form.errors as Record<string, string>).dispute" class="text-[13px] text-danger" role="alert">{{ (form.errors as Record<string, string>).dispute }}</p>

            <Button type="submit" variant="danger" block icon="alert" :loading="form.processing">{{ trans('dispute.submit') }}</Button>
        </form>
    </main>
</template>
