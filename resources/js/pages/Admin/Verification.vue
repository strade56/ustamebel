<script setup lang="ts">
// Admin — sotuvchilarni tekshirish: navbat (SLA) + ariza tafsiloti + qaror.
import { Head, router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';
import AdminLayout from '@/components/AdminLayout.vue';
import Chip from '@/components/ui/Chip.vue';
import Icon from '@/components/ui/Icon.vue';
import Input from '@/components/ui/Input.vue';
import { ask } from '@/lib/confirm';

interface Row { id: number; name: string; district: string; arrived: string; docs: number; docsTotal: number; sla: { hours: number; late: boolean } }
interface Detail {
    id: number; name: string; owner: string; phone: string; district: string; address: string | null; status: string; note: string | null;
    sla: { hours: number; late: boolean };
    documents: { type: string; status: string | null; url: string | null }[];
    checks: { key: string; ok: boolean; value: string | null }[];
}
const props = defineProps<{ tab: string; counts: Record<string, number>; rows: Row[]; selected: Detail | null }>();

const TABS = ['pending', 'needs_info', 'rejected'] as const;
const form = useForm({ note: '', identity: false });
const open = computed(() => props.selected && ['pending', 'needs_info'].includes(props.selected.status));
const slaText = (s: { hours: number; late: boolean }) => (s.late ? trans('verify.sla_late') : trans('verify.sla_hours', { n: String(s.hours) }));
const slaTone = (s: { hours: number; late: boolean }) => (s.late ? 'bg-danger-bg text-danger' : s.hours <= 4 ? 'bg-warning-tint text-walnut' : 'bg-sand-200 text-walnut');
const go = (params: Record<string, string | number>) => router.get('/admin/tekshirish', params, { preserveScroll: true, preserveState: false });
const act = async (kind: 'tasdiq' | 'qoshimcha' | 'rad') => {
    if (!props.selected) return;
    const { id, name } = props.selected;
    // Izohsiz rad etishda savol berilmaydi: server xatoni ko‘rsatadi
    const question = kind === 'tasdiq' && form.identity ? 'verify.approve_ask' : kind === 'rad' && form.note.trim() ? 'verify.reject_ask' : null;
    if (question && !(await ask(trans(question, { name })))) return;
    form.post(`/admin/tekshirish/${id}/${kind}`, { preserveScroll: true, onSuccess: () => form.reset() });
};
</script>

<template>
    <Head :title="trans('verify.title')" />
    <AdminLayout>
        <div class="flex flex-col gap-1">
            <h1 class="text-[34px] max-lg:text-[28px]">{{ trans('verify.title') }}</h1>
            <p class="muted text-[15px]">{{ trans('verify.subtitle', { n: String(counts.pending ?? 0) }) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <Chip v-for="t in TABS" :key="t" :active="tab === t" @click="go({ tab: t })">{{ trans(`verify.tab.${t}`) }}<template v-if="t !== 'rejected'"> · {{ counts[t] ?? 0 }}</template></Chip>
        </div>

        <div class="flex flex-wrap items-start gap-5">
            <section class="card min-w-0 flex-[2_1_480px] overflow-x-auto p-0">
                <table class="t min-w-[520px]">
                    <thead>
                        <tr>
                            <th scope="col">{{ trans('verify.col.name') }}</th>
                            <th scope="col">{{ trans('verify.col.district') }}</th>
                            <th scope="col">{{ trans('verify.col.arrived') }}</th>
                            <th scope="col">{{ trans('verify.col.docs') }}</th>
                            <th scope="col">{{ trans('verify.col.sla') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in rows" :key="r.id" class="cursor-pointer" :class="selected?.id === r.id && 'bg-accent-50'" @click="go({ tab, ariza: r.id })">
                            <td><button type="button" class="cursor-pointer text-left font-bold" :aria-current="selected?.id === r.id || undefined" @click.stop="go({ tab, ariza: r.id })">{{ r.name }}</button></td>
                            <td class="muted">{{ r.district }}</td>
                            <td class="muted">{{ r.arrived }}</td>
                            <td>{{ r.docs }}/{{ r.docsTotal }}</td>
                            <td><span class="bdg" :class="slaTone(r.sla)">{{ slaText(r.sla) }}</span></td>
                        </tr>
                        <tr v-if="!rows.length"><td colspan="5" class="muted py-8 text-center">{{ trans('verify.empty') }}</td></tr>
                    </tbody>
                </table>
            </section>

            <aside v-if="selected" class="card flex min-w-0 max-w-[460px] flex-[1_1_360px] flex-col gap-4 p-[22px] max-lg:max-w-none" :aria-label="selected.name">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="text-xl">{{ selected.name }}</h2>
                        <span v-if="open" class="bdg" :class="slaTone(selected.sla)">{{ slaText(selected.sla) }}</span>
                    </div>
                    <p class="muted mt-1 text-[13.5px]">{{ selected.owner }} · +{{ selected.phone }} · {{ selected.district }}<template v-if="selected.address">, {{ selected.address }}</template></p>
                </div>

                <div class="flex flex-col gap-1">
                    <span class="sec">{{ trans('verify.documents') }}</span>
                    <div v-for="d in selected.documents" :key="d.type" class="flex h-11 items-center gap-3 border-b border-line-soft text-sm last:border-0">
                        <span class="text-accent"><Icon name="file" :size="18" /></span>
                        <span class="flex-1">{{ trans(`verify.doc.${d.type}`) }}</span>
                        <a v-if="d.url" :href="d.url" target="_blank" class="text-[13px] font-semibold">{{ trans('verify.open') }}</a>
                        <span v-else-if="d.status" class="muted text-[13px]">{{ trans('verify.no_file') }}</span>
                        <span v-else class="bdg bg-danger-bg text-danger">{{ trans('verify.missing') }}</span>
                    </div>
                </div>

                <div class="flex flex-col gap-1">
                    <span class="sec">{{ trans('verify.checklist') }}</span>
                    <div v-for="c in selected.checks" :key="c.key" class="flex items-center justify-between gap-3 py-1.5 text-sm">
                        <span>{{ trans(`verify.check.${c.key}`) }}</span>
                        <span class="bdg" :class="c.ok ? 'bg-success-bg text-success' : 'bg-warning-tint text-walnut'">{{ c.value ?? trans(c.ok ? 'verify.ok' : 'verify.check_it') }}</span>
                    </div>
                </div>

                <template v-if="open">
                    <div class="flex flex-col gap-2">
                        <Input id="note" v-model="form.note" :label="trans('verify.note')" rows="3" maxlength="1000" :placeholder="trans('verify.note_ph')" :error="form.errors.note" />
                        <p v-if="(form.errors as Record<string, string>).seller" role="alert" class="text-[13px] text-danger">{{ (form.errors as Record<string, string>).seller }}</p>
                    </div>
                    <div class="flex flex-col gap-2">
                        <label class="flex min-h-11 cursor-pointer items-start gap-2.5 py-1.5 text-sm leading-normal"><input v-model="form.identity" type="checkbox" class="mt-0.5 size-[18px] shrink-0 accent-accent" />{{ trans('verify.identity') }}</label>
                        <p v-if="form.errors.identity" role="alert" class="text-[13px] text-danger">{{ trans('verify.identity_required') }}</p>
                        <button type="button" class="btn btn-p" :disabled="form.processing" @click="act('tasdiq')">{{ trans('verify.approve') }}</button>
                        <button type="button" class="btn btn-s" :disabled="form.processing" @click="act('qoshimcha')">{{ trans('verify.ask_more') }}</button>
                        <button type="button" class="btn btn-s !text-danger" :disabled="form.processing" @click="act('rad')">{{ trans('verify.reject') }}</button>
                    </div>
                </template>
                <p v-else-if="selected.note" class="muted rounded-btn bg-sand p-3.5 text-sm">{{ selected.note }}</p>
            </aside>
        </div>
    </AdminLayout>
</template>
