<script setup lang="ts">
// To‘lov oynasi (Tolov.html) va xato holati (Holatlar.html → "To‘lov o‘tmadi").
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import AppHeader from '@/components/AppHeader.vue';
import PageBar from '@/components/PageBar.vue';
import Button from '@/components/ui/Button.vue';
import Icon from '@/components/ui/Icon.vue';
import { group, money, type Locale } from '@/lib/format';

const props = defineProps<{
    order: { id: number; number: string; total: number };
    stage: { code: string; position: number; amount: number; bps: number | null };
    installment: { amount: number; plan: Record<string, number>; available: boolean };
    error: { provider: string; code: string | null; note: string | null; at: string } | null;
}>();

const locale = computed(() => usePage().props.locale as Locale);
const form = useForm<{ provider: 'payme' | 'click' | 'installment'; months: number | null }>({ provider: 'payme', months: null });
const months = computed(() => Object.keys(props.installment.plan).map(Number));
const payAmount = computed(() => (form.provider === 'installment' ? props.installment.amount : props.stage.amount));
const subtitle = computed(() => `#${props.order.number} · ${trans('pay.step', { n: String(props.stage.position), stage: trans(`order.stage.${props.stage.code}`) })}`);
const dismissed = ref(false); // xatodan keyin "Muddatli to‘lovni tanlash" — usullar ro‘yxatiga qaytish
const pct = computed(() => (props.stage.bps ? props.stage.bps / 100 : null));

function pick(p: 'payme' | 'click' | 'installment') {
    form.provider = p;
    if (p === 'installment' && !form.months) form.months = months.value[0];
    if (p !== 'installment') form.months = null;
}
function submit(p?: 'payme' | 'click' | 'installment') {
    if (p) pick(p);
    form.post(`/buyurtma/${props.order.id}/tolov/${props.stage.code}`);
}
</script>

<template>
    <Head :title="trans('pay.title')" />
    <AppHeader class="hidden lg:block" />
    <div class="lg:hidden"><PageBar :title="trans('pay.title')" :subtitle="subtitle" :back="`/buyurtma/${order.id}`" /></div>

    <main class="mx-auto box-border flex max-w-[560px] flex-col gap-3.5 px-4 pt-2 pb-[150px] lg:pt-10 lg:pb-16">
        <div class="hidden flex-col gap-1 lg:flex">
            <h1 class="text-[28px]">{{ trans('pay.title') }}</h1>
            <span class="muted text-sm">{{ subtitle }}</span>
        </div>

        <!-- Xato holati -->
        <template v-if="error && !dismissed">
            <section class="card flex flex-col gap-2.5 border-2 border-danger bg-danger-tint-2 p-[18px]" role="alert">
                <div class="flex items-center gap-2.5 text-danger"><Icon name="alert" /><b class="text-base text-danger-dark">{{ trans('pay.failed') }}</b></div>
                <p class="text-sm leading-normal text-danger-text">{{ trans(`payment.provider.${error.provider}`) }}: {{ error.note }} {{ trans('pay.nothing_charged') }}</p>
                <span class="muted text-[12.5px]">{{ trans('pay.error_code', { code: error.code ?? '—', at: error.at }) }}</span>
            </section>
            <section class="card flex items-center justify-between p-4">
                <span class="muted text-sm">{{ trans('pay.to_pay') }}</span>
                <b class="font-display text-xl font-extrabold">{{ money(stage.amount, locale) }}</b>
            </section>
            <Button block icon="retry" :loading="form.processing" @click="submit(error.provider === 'click' ? 'click' : 'payme')">{{ trans('pay.retry') }}</Button>
            <Button variant="secondary" block :disabled="form.processing" @click="submit(error.provider === 'click' ? 'payme' : 'click')">
                {{ trans('pay.via', { provider: error.provider === 'click' ? 'Payme' : 'Click' }) }}
            </Button>
            <Button v-if="installment.available" variant="ghost" block @click="(dismissed = true), pick('installment')">{{ trans('pay.choose_installment') }}</Button>
            <p class="muted text-center text-[12.5px] leading-[1.4]">{{ trans('pay.support') }}</p>
        </template>

        <template v-else>
            <section class="card flex flex-col items-center gap-2 p-[18px] text-center">
                <span class="muted text-[13px]">{{ trans('pay.to_pay') }}</span>
                <p class="font-display text-[34px] leading-[1.1] font-extrabold">{{ money(payAmount, locale) }}</p>
                <span v-if="pct && form.provider !== 'installment'" class="muted text-[13px]">{{ trans('pay.share', { total: money(order.total, locale), pct: String(pct) }) }}</span>
            </section>
            <div class="flex items-center gap-3 rounded-[14px] bg-accent px-4 py-3.5 text-white">
                <span class="text-accent-soft"><Icon name="shield" /></span>
                <p class="text-sm leading-[1.4]"><b>{{ trans('pay.protected') }}</b> <span class="text-accent-ondark">{{ trans(`pay.protected_sub.${stage.code}`) }}</span></p>
            </div>

            <span class="lbl mt-1">{{ trans('pay.method') }}</span>
            <fieldset class="m-0 flex flex-col gap-3.5 border-0 p-0">
                <legend class="sr-only">{{ trans('pay.method') }}</legend>
                <label class="card flex cursor-pointer items-center gap-3 px-4 py-3.5" :class="form.provider === 'payme' && 'border-2 border-accent'">
                    <input type="radio" name="pm" value="payme" :checked="form.provider === 'payme'" class="m-0 size-5 accent-accent" @change="pick('payme')" />
                    <span class="h-[30px] w-11 rounded-md bg-payme text-center font-display text-[11px] leading-[30px] font-extrabold text-white" aria-hidden="true">Payme</span>
                    <span class="flex-1"><b class="text-[15px]">Payme</b><span class="muted block text-[12.5px]">{{ trans('pay.payme_cards') }}</span></span>
                </label>
                <label class="card flex cursor-pointer items-center gap-3 px-4 py-3.5" :class="form.provider === 'click' && 'border-2 border-accent'">
                    <input type="radio" name="pm" value="click" :checked="form.provider === 'click'" class="m-0 size-5 accent-accent" @change="pick('click')" />
                    <span class="h-[30px] w-11 rounded-md bg-click text-center font-display text-[11px] leading-[30px] font-extrabold text-white" aria-hidden="true">Click</span>
                    <span class="flex-1"><b class="text-[15px]">Click</b><span class="muted block text-[12.5px]">{{ trans('pay.click_app') }}</span></span>
                </label>
                <div v-if="installment.available" class="card flex flex-col gap-3 px-4 py-3.5" :class="form.provider === 'installment' && 'border-2 border-accent'">
                    <label class="flex cursor-pointer items-center gap-3">
                        <input type="radio" name="pm" value="installment" :checked="form.provider === 'installment'" class="m-0 size-5 accent-accent" @change="pick('installment')" />
                        <span class="flex h-[30px] w-11 items-center justify-center rounded-md bg-sand-200 text-walnut" aria-hidden="true"><Icon name="clock" :size="18" /></span>
                        <span class="flex-1"><b class="text-[15px]">{{ trans('pay.installment') }}</b><span class="muted block text-[12.5px]">{{ trans('pay.installment_sub') }}</span></span>
                    </label>
                    <div class="grid grid-cols-3 gap-1.5" role="radiogroup" :aria-label="trans('pay.months')">
                        <button
                            v-for="m in months"
                            :key="m"
                            type="button"
                            role="radio"
                            :aria-checked="form.provider === 'installment' && form.months === m"
                            class="chip h-14 flex-col justify-center gap-0.5 rounded-btn"
                            :class="form.provider === 'installment' && form.months === m && 'chip-on'"
                            @click="(pick('installment'), (form.months = m))"
                        >
                            <b class="text-[13px]">{{ trans('pay.n_months', { n: String(m)}) }}</b>
                            <span class="text-[11.5px]" :class="form.provider === 'installment' && form.months === m ? 'text-accent-ondark' : 'muted'">{{ group(installment.plan[m]) }}</span>
                        </button>
                    </div>
                    <span class="muted text-xs">{{ trans('pay.installment_note') }}</span>
                </div>
            </fieldset>
            <p v-for="(msg, k) in form.errors" :key="k" class="text-[13px] text-danger" role="alert">{{ msg }}</p>

            <div class="fixed inset-x-0 bottom-0 flex flex-col gap-2 border-t border-line bg-white px-4 pt-3.5 pb-[18px] lg:static lg:mt-2 lg:rounded-card lg:border">
                <Button block icon="shield" :loading="form.processing" @click="submit()">{{ trans('pay.pay_btn', { sum: money(payAmount, locale) }) }}</Button>
                <span class="muted text-center text-xs">{{ trans('pay.offer_terms') }}</span>
            </div>
        </template>
    </main>
</template>
