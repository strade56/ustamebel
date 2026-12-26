<script setup lang="ts">
// “Usta bo‘lish” arizasi: brend, STIR, hudud, mebel turlari. Hujjatlar keyin profil sahifasida yuklanadi.
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import Chip from '@/components/ui/Chip.vue';
import { useDraft } from '@/lib/draft';

interface Opt {
    value: number;
    label: string;
}
const props = defineProps<{ districts: Opt[]; types: Opt[]; name: string | null }>();
const form = useForm({
    owner: props.name ?? '',
    brand_name: '',
    legal_type: 'yatt',
    stir: '',
    district_id: null as number | null,
    workshop_address: '',
    areas: [] as number[],
    types: [] as number[],
});
const clearDraft = useDraft(`onboarding:${usePage().props.auth.user?.id}`, form, ['owner', 'brand_name', 'legal_type', 'stir', 'district_id', 'workshop_address', 'areas', 'types']);
const toggle = (list: number[], id: number) => (list.includes(id) ? list.splice(list.indexOf(id), 1) : list.push(id));
const submit = () => form.post('/usta-bolish', { onSuccess: clearDraft });
</script>

<template>
    <Head :title="trans('onboarding.title')" />
    <AppHeader />
    <main class="mx-auto flex w-full max-w-[720px] flex-col gap-6 px-4 py-6 lg:px-10 lg:py-12">
        <div class="flex flex-col gap-2">
            <h1 class="text-[26px] lg:text-[40px]">{{ trans('onboarding.title') }}</h1>
            <p class="muted text-[15px]">{{ trans('onboarding.lead') }}</p>
        </div>

        <form class="card flex flex-col gap-4 p-6" @submit.prevent="submit">
            <label class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('onboarding.owner') }}</span>
                <input v-model="form.owner" class="inp" maxlength="60" required :aria-invalid="!!form.errors.owner" />
                <span v-if="form.errors.owner" class="text-[12.5px] text-danger" role="alert">{{ form.errors.owner }}</span>
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('onboarding.brand') }}</span>
                <input v-model="form.brand_name" class="inp" maxlength="80" required :aria-invalid="!!form.errors.brand_name" />
                <span v-if="form.errors.brand_name" class="text-[12.5px] text-danger" role="alert">{{ form.errors.brand_name }}</span>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('onboarding.legal') }}</span>
                    <select v-model="form.legal_type" class="inp">
                        <option value="yatt">{{ trans('onboarding.legal_yatt') }}</option>
                        <option value="mchj">{{ trans('onboarding.legal_mchj') }}</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans('onboarding.stir') }}</span>
                    <input v-model="form.stir" class="inp" inputmode="numeric" maxlength="9" required :aria-invalid="!!form.errors.stir" />
                    <span v-if="form.errors.stir" class="text-[12.5px] text-danger" role="alert">{{ form.errors.stir }}</span>
                </label>
            </div>
            <label class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('onboarding.district') }}</span>
                <select v-model="form.district_id" class="inp" required :aria-invalid="!!form.errors.district_id">
                    <option :value="null" disabled>—</option>
                    <option v-for="d in districts" :key="d.value" :value="d.value">{{ d.label }}</option>
                </select>
                <span v-if="form.errors.district_id" class="text-[12.5px] text-danger" role="alert">{{ form.errors.district_id }}</span>
            </label>
            <label class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('onboarding.address') }}</span>
                <input v-model="form.workshop_address" class="inp" maxlength="255" required :aria-invalid="!!form.errors.workshop_address" />
                <span v-if="form.errors.workshop_address" class="text-[12.5px] text-danger" role="alert">{{ form.errors.workshop_address }}</span>
            </label>
            <fieldset class="flex flex-col gap-2">
                <legend class="lbl">{{ trans('onboarding.areas') }}</legend>
                <div class="flex flex-wrap gap-2">
                    <Chip v-for="d in districts" :key="d.value" :active="form.areas.includes(d.value)" @click="toggle(form.areas, d.value)">{{ d.label }}</Chip>
                </div>
                <span v-if="form.errors.areas" class="text-[12.5px] text-danger" role="alert">{{ form.errors.areas }}</span>
            </fieldset>
            <fieldset class="flex flex-col gap-2">
                <legend class="lbl">{{ trans('onboarding.types') }}</legend>
                <div class="flex flex-wrap gap-2">
                    <Chip v-for="t in types" :key="t.value" :active="form.types.includes(t.value)" @click="toggle(form.types, t.value)">{{ t.label }}</Chip>
                </div>
                <span v-if="form.errors.types" class="text-[12.5px] text-danger" role="alert">{{ form.errors.types }}</span>
            </fieldset>
            <p class="muted text-[13px]">{{ trans('onboarding.next') }}</p>
            <button type="submit" class="btn btn-p h-11 self-start" :disabled="form.processing">{{ trans('onboarding.submit') }}</button>
        </form>
    </main>
    <AppFooter />
</template>
