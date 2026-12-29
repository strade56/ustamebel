<script setup lang="ts">
// Admin — ustalar sertifikatlari: tasdiqlangandan keyin usta profilida ommaviy ko‘rinadi.
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { reactive } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import EmptyState from '@/components/ui/EmptyState.vue';

defineProps<{ rows: { id: number; seller: string; title: string; issuer: string | null; year: number | null; date: string; url: string }[] }>();
// Rad etishda sabab majburiy: usta kabinetida ko‘rsatiladi
const reasons = reactive<Record<number, string | undefined>>({});
const errors = reactive<Record<number, string | undefined>>({});
const decide = (id: number, decision: 'approve' | 'reject') =>
    router.post(`/admin/sertifikatlar/${id}`, { decision, reason: reasons[id] }, { preserveScroll: true, onError: (e) => (errors[id] = e.reason) });
</script>

<template>
    <Head :title="trans('admin.certs.title')" />
    <AdminLayout>
        <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('admin.certs.title') }}</h1>
        <div v-if="!rows.length" class="card flex"><EmptyState icon="check" :title="trans('admin.certs.empty')" /></div>
        <article v-for="r in rows" :key="r.id" class="card flex flex-col gap-2 p-[22px]">
            <b class="font-display text-[17px]">{{ r.title }}</b>
            <span class="muted text-[13px]">{{ r.seller }} · {{ [r.issuer, r.year].filter(Boolean).join(', ') }} · {{ r.date }}</span>
            <a :href="r.url" target="_blank" rel="noopener" class="text-[14px] font-semibold">{{ trans('admin.certs.open') }}</a>
            <label class="flex flex-col gap-1.5">
                <span class="lbl">{{ trans('admin.certs.reason') }}</span>
                <input v-model="reasons[r.id]" class="inp" maxlength="255" :placeholder="trans('admin.certs.reason_ph')" />
            </label>
            <p v-if="errors[r.id]" class="text-[13px] text-danger" role="alert">{{ errors[r.id] }}</p>
            <div class="flex gap-2">
                <button type="button" class="btn btn-p h-11" @click="decide(r.id, 'approve')">{{ trans('admin.certs.approve') }}</button>
                <button type="button" class="btn btn-s h-11" @click="decide(r.id, 'reject')">{{ trans('admin.certs.reject') }}</button>
            </div>
        </article>
    </AdminLayout>
</template>
