<script setup lang="ts">
import { decimal } from '@/lib/format';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, reactive, ref } from 'vue';
import SellerLayout from '@/components/SellerLayout.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge from '@/components/ui/Badge.vue';
import Button from '@/components/ui/Button.vue';
import Chip from '@/components/ui/Chip.vue';
import Icon, { type IconName } from '@/components/ui/Icon.vue';
import LangSwitch from '@/components/ui/LangSwitch.vue';
import { ask } from '@/lib/confirm';
import { shrink } from '@/lib/image';

type Option = { id: number; name: string };
type DocStatus = 'missing' | 'pending' | 'approved' | 'needs_info' | 'rejected';

const props = defineProps<{
    profile: {
        name: string; initials: string; color: string | null; verified: boolean; status: string; reviewNote: string | null;
        rating: number; reviews: number; orders: number; since: number | null;
        owner: string | null; phone: string; address: string | null; capacity: string | null; warranty: number; payoutEnabled: boolean; telegram: boolean;
    };
    documents: { type: string; status: DocStatus; detail: string | null; note: string | null }[];
    areas: number[];
    types: number[];
    allDistricts: Option[];
    allTypes: Option[];
    reports: { id: number; reason: string; date: string; status: 'open' | 'reviewed' }[];
    reviewsToAnswer: { id: number; rating: number; body: string | null; author: string | null; reply: string | null }[];
    notifyOn: string[];
    notices: { id: string; text: string; url: string | null; date: string; unread: boolean }[];
    typePrices: { id: number; name: string; som: number | null }[];
    social: { telegram: string | null; instagram: string | null };
    warrantyTerms: string | null;
    lead: { min: number | null; max: number | null };
    hours: { days: number[]; from: string | null; to: string | null };
    questions: { id: number; body: string; answer: string | null }[];
    certificates: { id: number; title: string; issuer: string | null; year: number | null; status: 'pending' | 'approved' | 'rejected'; reason: string | null }[];
    portfolio: { id: number; caption: string; typeId: number | null; url: string | null }[];
}>();

// --- Asosiy ma’lumotlar
const editing = ref(false);
const info = useForm({
    brand_name: props.profile.name,
    workshop_address: props.profile.address ?? '',
    experience_since: props.profile.since,
    warranty_months: props.profile.warranty,
    monthly_capacity: props.profile.capacity ?? '',
});
const saveInfo = () => info.put('/usta/profil', { preserveScroll: true, onSuccess: () => (editing.value = false) });

// --- Hujjatlar
const DOC_ICON: Record<string, IconName> = { passport: 'user', license: 'file', workshop_photo: 'home', bank_details: 'wallet' };
const DOC_TONE: Record<DocStatus, 'success' | 'warning' | 'danger' | 'draft'> = { approved: 'success', pending: 'warning', needs_info: 'danger', rejected: 'danger', missing: 'draft' };
const approved = computed(() => props.documents.filter((d) => d.status === 'approved').length);
const docErrors = ref<Record<string, string>>({});
async function uploadDoc(type: string, e: Event) {
    const picked = (e.target as HTMLInputElement).files?.[0];
    if (!picked) return;
    const file = await shrink(picked);
    router.post(`/usta/profil/hujjatlar/${type}`, { file }, {
        preserveScroll: true,
        forceFormData: true,
        onError: (errs) => (docErrors.value = { ...docErrors.value, [type]: errs.file ?? '' }),
        onSuccess: () => delete docErrors.value[type],
    });
}

// --- Hududlar va turlar
const editingAreas = ref(false);
const areas = useForm({ district_ids: [...props.areas], furniture_type_ids: [...props.types] });
const name = (list: Option[], id: number) => list.find((o) => o.id === id)?.name ?? '';
const toggle = (list: number[], id: number) => (list.includes(id) ? list.filter((x) => x !== id) : [...list, id]);
async function removeArea(id: number) {
    if (areas.district_ids.length === 1 || !(await ask(trans('profile.area_remove_confirm', { name: name(props.allDistricts, id) })))) return;
    areas.district_ids = toggle(areas.district_ids, id);
    areas.put('/usta/profil/hududlar', { preserveScroll: true });
}
const saveAreas = () => areas.put('/usta/profil/hududlar', { preserveScroll: true, onSuccess: () => (editingAreas.value = false) });

// --- Portfolio
const filter = ref<number | null>(null);
const portfolioTypes = computed(() => props.allTypes.filter((t) => props.portfolio.some((p) => p.typeId === t.id)));
const shown = computed(() => (filter.value === null ? props.portfolio : props.portfolio.filter((p) => p.typeId === filter.value)));
const uploading = ref(false);
const photoError = ref('');
async function uploadPhoto(e: Event) {
    const input = e.target as HTMLInputElement;
    const picked = input.files?.[0];
    if (!picked) return;
    uploading.value = true;
    const photo = await shrink(picked);
    router.post('/usta/portfolio', { photo, furniture_type_id: filter.value }, {
        preserveScroll: true,
        forceFormData: true,
        onError: (errs) => (photoError.value = errs.photo ?? Object.values(errs)[0] ?? ''),
        onSuccess: () => (photoError.value = ''),
        onFinish: () => {
            uploading.value = false;
            input.value = '';
        },
    });
}
const cert = useForm({ title: '', issuer: '', year: '' as string | number, file: null as File | null });
const sendCert = () => cert.post('/usta/sertifikatlar', { forceFormData: true, preserveScroll: true, onSuccess: () => cert.reset() });
const replyText = reactive<Record<number, string>>({});
const sendReply = (id: number) => router.put(`/usta/sharhlar/${id}/javob`, { reply: replyText[id] }, { preserveScroll: true, onSuccess: () => delete replyText[id] });
const removeReply = async (id: number) => (await ask(trans('review.reply_delete_confirm'))) && router.delete(`/usta/sharhlar/${id}/javob`, { preserveScroll: true });
const NOTIFY = ['requests', 'questions', 'certificates'];
const notify = useForm({ on: [...props.notifyOn] });
const saveNotify = () => notify.put('/usta/bildirishnomalar/sozlamalar', { preserveScroll: true });
const unread = computed(() => props.notices.filter((n) => n.unread).length);
const markRead = () => router.post('/usta/bildirishnomalar/oqildi', {}, { preserveScroll: true });
const tp = useForm({ prices: Object.fromEntries(props.typePrices.map((t) => [t.id, t.som ?? ''])) as Record<number, number | string | null> });
const saveTp = () => tp.transform((d) => ({ prices: Object.fromEntries(Object.entries(d.prices).map(([k, v]) => [k, v === '' ? null : v])) })).put('/usta/profil/narxlar', { preserveScroll: true });
const soc = useForm({ telegram_username: props.social.telegram ?? '', instagram_username: props.social.instagram ?? '' });
const saveSoc = () => soc.put('/usta/profil/tarmoqlar', { preserveScroll: true });
const wt = useForm({ warranty_terms: props.warrantyTerms ?? '' });
const saveWt = () => wt.put('/usta/profil/kafolat', { preserveScroll: true });
const lead = useForm({ lead_days_min: props.lead.min ?? '' as number | string, lead_days_max: props.lead.max ?? '' as number | string });
const saveLead = () => lead.put('/usta/profil/muddat', { preserveScroll: true });
const hrs = useForm({ work_days: [...props.hours.days], work_from: props.hours.from ?? '09:00', work_to: props.hours.to ?? '18:00' });
const saveHours = () => hrs.put('/usta/profil/soatlar', { preserveScroll: true });
const replies = reactive<Record<number, string>>({});
const reply = (id: number) => router.put(`/usta/savollar/${id}`, { answer: replies[id] }, { preserveScroll: true, onSuccess: () => delete replies[id] });
const removeQuestion = async (id: number) => (await ask(trans('question.delete_confirm'))) && router.delete(`/usta/savollar/${id}`, { preserveScroll: true });
const removeCert = async (id: number) => (await ask(trans('certificate.delete_confirm'))) && router.delete(`/usta/sertifikatlar/${id}`, { preserveScroll: true });
async function removePhoto(id: number) {
    if (await ask(trans('profile.portfolio_delete_confirm'))) router.delete(`/usta/portfolio/${id}`, { preserveScroll: true });
}
</script>

<template>
    <Head :title="trans('profile.title')" />
    <SellerLayout>
        <div class="flex flex-col gap-5 max-lg:px-4 max-lg:pt-4">
            <!-- Sarlavha kartasi -->
            <div class="card flex flex-wrap items-center gap-5 p-6 max-lg:p-4">
                <Avatar :initials="profile.initials" :color="profile.color" :size="80" class="rounded-[20px]" />
                <div class="flex flex-[1_1_300px] flex-col gap-2">
                    <h1 class="text-[28px] max-lg:text-[22px]">{{ profile.name }}</h1>
                    <div class="flex flex-wrap gap-1.5">
                        <Badge v-if="profile.verified" kind="verified" />
                        <Badge v-else kind="warning">{{ trans(`profile.status.${profile.status}`) }}</Badge>
                        <Badge v-if="profile.reviews" kind="rating" :rating="profile.rating">
                            {{ trans('profile.rating', { r: decimal(profile.rating, 1), n: String(profile.reviews) }) }}
                        </Badge>
                        <Badge kind="wood">{{ trans('profile.orders_n', { n: String(profile.orders) }) }}</Badge>
                        <Badge v-if="profile.since" kind="wood">{{ trans('profile.since', { y: String(profile.since) }) }}</Badge>
                    </div>
                    <p class="muted text-sm">{{ [profile.owner, profile.phone, profile.address].filter(Boolean).join(' · ') }}</p>
                </div>
                <Button variant="secondary" icon="pen" @click="editing = !editing">{{ trans('profile.edit') }}</Button>
            </div>

            <!-- Tahrirlash formasi -->
            <form v-if="editing" class="card grid gap-3.5 px-6 py-[22px] max-lg:px-4 sm:grid-cols-2" novalidate @submit.prevent="saveInfo">
                <label v-for="f in (['brand_name', 'workshop_address', 'experience_since', 'warranty_months', 'monthly_capacity'] as const)" :key="f" class="flex flex-col gap-1.5">
                    <span class="lbl">{{ trans(`validation.attributes.${f}`) }}</span>
                    <input v-model="info[f]" class="inp" :inputmode="f === 'experience_since' || f === 'warranty_months' ? 'numeric' : undefined" :aria-invalid="!!info.errors[f]" />
                    <span v-if="info.errors[f]" class="text-[12.5px] text-danger">{{ info.errors[f] }}</span>
                </label>
                <div class="flex items-end gap-2">
                    <Button type="submit" :loading="info.processing">{{ trans('action.save') }}</Button>
                    <Button variant="ghost" @click="editing = false">{{ trans('action.cancel') }}</Button>
                </div>
            </form>

            <div class="flex flex-wrap items-start gap-5">
                <!-- Tekshiruv holati -->
                <section class="card min-w-0 flex-[1_1_420px] px-6 py-[22px] max-lg:px-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-[19px]">{{ trans('profile.verification') }}</h2>
                        <span class="muted text-[13px]">{{ approved }} / {{ documents.length }}</span>
                    </div>
                    <div class="mt-3.5 mb-1 flex gap-1" aria-hidden="true">
                        <div v-for="d in documents" :key="d.type" class="h-1.5 flex-1 rounded-[3px]" :class="d.status === 'approved' ? 'bg-accent' : 'bg-warning-bar'" />
                    </div>
                    <p v-if="profile.reviewNote" class="mt-3 rounded-btn bg-danger-bg px-3.5 py-3 text-[13.5px] text-danger"><b>{{ trans('verify.note') }}:</b> {{ profile.reviewNote }}</p>
                    <div v-for="d in documents" :key="d.type" role="group" :aria-label="trans(`profile.doc.${d.type}`)" class="flex items-center gap-3.5 border-b border-line-soft py-3.5">
                        <span class="flex size-10 flex-none items-center justify-center rounded-[10px] bg-sand-200 text-walnut"><Icon :name="DOC_ICON[d.type] ?? 'file'" /></span>
                        <div class="min-w-0 flex-1">
                            <b class="text-[14.5px]">{{ trans(`profile.doc.${d.type}`) }}</b>
                            <p class="muted text-[13px]">{{ d.note ?? d.detail ?? trans('profile.doc_hint') }}</p>
                            <p v-if="docErrors[d.type]" class="text-[12.5px] text-danger">{{ docErrors[d.type] }}</p>
                        </div>
                        <div class="flex flex-none flex-col items-end gap-1.5">
                            <Badge v-if="d.status === 'approved' || d.status === 'pending'" :kind="DOC_TONE[d.status]">{{ trans(`profile.doc_status.${d.status}`) }}</Badge>
                            <label v-if="d.status !== 'approved'" class="btn btn-s btn-sm cursor-pointer">
                                <Icon name="upload" :size="16" />{{ trans(d.status === 'pending' ? 'profile.replace' : 'profile.upload') }}
                                <input type="file" class="sr-only" accept=".jpg,.jpeg,.png,.webp,.pdf" @change="uploadDoc(d.type, $event)" />
                            </label>
                        </div>
                    </div>
                    <p v-if="!profile.payoutEnabled" class="muted mt-3 text-[13px] leading-[1.45]">{{ trans('profile.payout_note') }}</p>
                </section>

                <!-- Xizmat hududlari -->
                <section class="card flex min-w-0 flex-[1_1_420px] flex-col gap-3.5 px-6 py-[22px] max-lg:px-4">
                    <h2 class="text-[19px]">{{ trans('profile.areas') }}</h2>
                    <template v-if="!editingAreas">
                        <div class="flex flex-wrap gap-2">
                            <Chip v-for="id in areas.district_ids" :key="id" active :aria-label="trans('profile.area_remove', { name: name(allDistricts, id) })" @click="removeArea(id)">
                                {{ name(allDistricts, id) }} <Icon name="close" :size="14" />
                            </Chip>
                            <Chip @click="editingAreas = true"><Icon name="plus" :size="16" />{{ trans('profile.area_add') }}</Chip>
                        </div>
                        <div class="flex flex-col gap-2 border-t border-line-soft pt-3.5">
                            <span class="lbl">{{ trans('profile.types') }}</span>
                            <div class="flex flex-wrap gap-2">
                                <Badge v-for="id in areas.furniture_type_ids" :key="id" kind="wood">{{ name(allTypes, id) }}</Badge>
                            </div>
                        </div>
                    </template>
                    <form v-else class="flex flex-col gap-3" @submit.prevent="saveAreas">
                        <div class="flex flex-wrap gap-2" role="group" :aria-label="trans('profile.areas')">
                            <Chip v-for="d in allDistricts" :key="d.id" :active="areas.district_ids.includes(d.id)" @click="areas.district_ids = toggle(areas.district_ids, d.id)">{{ d.name }}</Chip>
                            <span v-if="areas.errors.district_ids" class="w-full text-[12.5px] text-danger">{{ areas.errors.district_ids }}</span>
                        </div>
                        <span class="lbl border-t border-line-soft pt-3.5">{{ trans('profile.types') }}</span>
                        <div class="flex flex-wrap gap-2" role="group" :aria-label="trans('profile.types')">
                            <Chip v-for="t in allTypes" :key="t.id" :active="areas.furniture_type_ids.includes(t.id)" @click="areas.furniture_type_ids = toggle(areas.furniture_type_ids, t.id)">{{ t.name }}</Chip>
                            <span v-if="areas.errors.furniture_type_ids" class="w-full text-[12.5px] text-danger">{{ areas.errors.furniture_type_ids }}</span>
                        </div>
                        <div class="flex gap-2">
                            <Button type="submit" size="sm" :loading="areas.processing">{{ trans('action.save') }}</Button>
                            <Button variant="ghost" size="sm" @click="editingAreas = false">{{ trans('action.cancel') }}</Button>
                        </div>
                    </form>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="rounded-btn bg-sand p-3">
                            <span class="muted text-xs">{{ trans('profile.capacity') }}</span>
                            <p class="font-display text-[17px] font-extrabold">{{ profile.capacity ? trans('profile.capacity_n', { n: profile.capacity }) : '—' }}</p>
                        </div>
                        <div class="rounded-btn bg-sand p-3">
                            <span class="muted text-xs">{{ trans('profile.warranty') }}</span>
                            <p class="font-display text-[17px] font-extrabold">{{ trans('profile.months_n', { n: String(profile.warranty) }) }}</p>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Bildirishnomalar -->
            <section v-if="notices.length" class="card flex flex-col gap-3 px-6 py-[22px] max-lg:px-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-[19px]">{{ trans('notices.title') }} <Badge v-if="unread" kind="warning">{{ unread }}</Badge></h2>
                    <button v-if="unread" type="button" class="btn btn-s h-10" @click="markRead">{{ trans('notices.mark_read') }}</button>
                </div>
                <ul class="flex flex-col gap-2">
                    <li v-for="n in notices" :key="n.id" class="flex flex-col gap-0.5 border-t border-sand-200 pt-2 first:border-0 first:pt-0">
                        <component :is="n.url ? Link : 'span'" :href="n.url ?? undefined" :class="n.unread ? 'font-semibold' : 'muted'" class="text-[14px]">{{ n.text }}</component>
                        <span class="muted text-[12px]">{{ n.date }}</span>
                    </li>
                </ul>
            </section>

            <!-- Shikoyatlar tarixi -->
            <section v-if="reports.length" class="card flex flex-col gap-3 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('reports_history.title') }}</h2>
                <p class="muted text-[13px]">{{ trans('reports_history.hint') }}</p>
                <ul class="flex flex-col gap-2">
                    <li v-for="r in reports" :key="r.id" class="flex flex-wrap items-center gap-2 border-t border-sand-200 pt-2 first:border-0 first:pt-0">
                        <b class="text-[14px]">{{ trans(`report.reason.${r.reason}`) }}</b>
                        <span class="muted text-[13px]">{{ r.date }}</span>
                        <Badge :kind="r.status === 'reviewed' ? 'success' : 'warning'">{{ trans(`reports_history.status.${r.status}`) }}</Badge>
                    </li>
                </ul>
            </section>

            <!-- Sharhlarga javob -->
            <section v-if="reviewsToAnswer.length" class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('review.reply_title') }}</h2>
                <p class="muted text-[13px]">{{ trans('review.reply_hint') }}</p>
                <div v-for="r in reviewsToAnswer" :key="r.id" class="flex flex-col gap-2 border-t border-sand-200 pt-3 first:border-0 first:pt-0">
                    <div class="flex flex-wrap items-center gap-2"><Badge kind="rating" :rating="r.rating" /><b class="text-[14px]">{{ r.author ?? trans('master.client') }}</b></div>
                    <p v-if="r.body" class="text-[14px]">{{ r.body }}</p>
                    <div v-if="r.reply" class="flex items-start justify-between gap-2 rounded-[10px] bg-sand p-3">
                        <p class="text-[14px]">{{ r.reply }}</p>
                        <button type="button" class="ib shrink-0" :aria-label="trans('review.reply_delete')" @click="removeReply(r.id)"><Icon name="trash" :size="16" /></button>
                    </div>
                    <form v-else class="flex flex-col gap-2 sm:flex-row" @submit.prevent="sendReply(r.id)">
                        <input v-model="replyText[r.id]" class="inp flex-1" maxlength="1000" required :placeholder="trans('review.reply_ph')" :aria-label="trans('review.reply_ph')" />
                        <button type="submit" class="btn btn-p h-11">{{ trans('review.reply_send') }}</button>
                    </form>
                </div>
            </section>

            <!-- Bildirishnoma sozlamalari -->
            <section class="card flex flex-col gap-3 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('notices.settings') }}</h2>
                <p class="muted text-[13px]">{{ trans(profile.telegram ? 'notices.settings_hint' : 'notices.settings_no_tg') }}</p>
                <form class="flex flex-col gap-2" @submit.prevent="saveNotify">
                    <label v-for="g in NOTIFY" :key="g" class="flex min-h-11 items-center gap-2 text-[14px]">
                        <input v-model="notify.on" type="checkbox" :value="g" class="size-5" />
                        {{ trans(`notices.group.${g}`) }}
                    </label>
                    <button type="submit" class="btn btn-p h-11 self-start" :disabled="notify.processing">{{ trans('action.save') }}</button>
                </form>
            </section>

            <!-- Mutaxassislik bo‘yicha narx -->
            <section v-if="typePrices.length" class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('typeprice.title') }}</h2>
                <p class="muted text-[13px]">{{ trans('typeprice.hint') }}</p>
                <form class="flex flex-col gap-3" @submit.prevent="saveTp">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label v-for="t in typePrices" :key="t.id" class="flex flex-col gap-1.5">
                            <span class="lbl">{{ t.name }}</span>
                            <input v-model="tp.prices[t.id]" type="number" min="10000" max="1000000000" step="1000" class="inp" :placeholder="trans('typeprice.placeholder')" />
                        </label>
                    </div>
                    <p v-for="e in Object.values(tp.errors)" :key="e" class="text-[12.5px] text-danger" role="alert">{{ e }}</p>
                    <button type="submit" class="btn btn-p h-11 self-start" :disabled="tp.processing">{{ trans('action.save') }}</button>
                </form>
            </section>

            <!-- Aloqa usullari -->
            <section class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('master.contacts') }}</h2>
                <p class="muted text-[13px]">{{ trans('contacts.hint') }}</p>
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="saveSoc">
                    <label class="flex flex-col gap-1.5"><span class="lbl">Telegram</span><input v-model="soc.telegram_username" class="inp" maxlength="33" placeholder="@username" /></label>
                    <label class="flex flex-col gap-1.5"><span class="lbl">Instagram</span><input v-model="soc.instagram_username" class="inp" maxlength="31" placeholder="@username" /></label>
                    <button type="submit" class="btn btn-p h-11" :disabled="soc.processing">{{ trans('action.save') }}</button>
                </form>
                <p v-for="e in Object.values(soc.errors)" :key="e" class="text-[12.5px] text-danger" role="alert">{{ e }}</p>
            </section>

            <!-- Kafolat shartlari -->
            <section class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('master.warranty_terms') }}</h2>
                <p class="muted text-[13px]">{{ trans('warranty.hint') }}</p>
                <form class="flex flex-col gap-3" @submit.prevent="saveWt">
                    <textarea v-model="wt.warranty_terms" rows="4" maxlength="1000" class="inp h-auto py-3" :placeholder="trans('warranty.placeholder')" :aria-label="trans('master.warranty_terms')" />
                    <p v-if="wt.errors.warranty_terms" class="text-[12.5px] text-danger" role="alert">{{ wt.errors.warranty_terms }}</p>
                    <button type="submit" class="btn btn-p h-11 self-start" :disabled="wt.processing">{{ trans('action.save') }}</button>
                </form>
            </section>

            <!-- Yetkazib berish muddati -->
            <section class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('master.lead') }}</h2>
                <p class="muted text-[13px]">{{ trans('lead.hint') }}</p>
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="saveLead">
                    <label class="flex flex-col gap-1.5"><span class="lbl">{{ trans('lead.from') }}</span><input v-model="lead.lead_days_min" type="number" min="1" max="365" class="inp w-28" /></label>
                    <label class="flex flex-col gap-1.5"><span class="lbl">{{ trans('lead.to') }}</span><input v-model="lead.lead_days_max" type="number" min="1" max="365" class="inp w-28" /></label>
                    <button type="submit" class="btn btn-p h-11" :disabled="lead.processing">{{ trans('action.save') }}</button>
                </form>
                <p v-for="e in Object.values(lead.errors)" :key="e" class="text-[12.5px] text-danger" role="alert">{{ e }}</p>
            </section>

            <!-- Ish soatlari -->
            <section class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('master.hours') }}</h2>
                <p class="muted text-[13px]">{{ trans('hours.hint') }}</p>
                <form class="flex flex-col gap-3" @submit.prevent="saveHours">
                    <div class="flex flex-wrap gap-2" role="group" :aria-label="trans('master.hours')">
                        <Chip v-for="d in 7" :key="d" :active="hrs.work_days.includes(d)" @click="hrs.work_days = hrs.work_days.includes(d) ? hrs.work_days.filter((x) => x !== d) : [...hrs.work_days, d]">{{ trans(`day.${d}`) }}</Chip>
                    </div>
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="flex flex-col gap-1.5"><span class="lbl">{{ trans('hours.from') }}</span><input v-model="hrs.work_from" type="time" class="inp" /></label>
                        <label class="flex flex-col gap-1.5"><span class="lbl">{{ trans('hours.to') }}</span><input v-model="hrs.work_to" type="time" class="inp" /></label>
                        <button type="submit" class="btn btn-p h-11" :disabled="hrs.processing">{{ trans('action.save') }}</button>
                    </div>
                    <p v-for="e in Object.values(hrs.errors)" :key="e" class="text-[12.5px] text-danger" role="alert">{{ e }}</p>
                </form>
            </section>

            <!-- Savol-javob -->
            <section v-if="questions.length" class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('question.cabinet') }}</h2>
                <p class="muted text-[13px]">{{ trans('question.cabinet_hint') }}</p>
                <div v-for="q in questions" :key="q.id" class="flex flex-col gap-2">
                    <div class="flex items-start justify-between gap-2">
                        <b class="text-[14px]">{{ q.body }}</b>
                        <button type="button" class="ib shrink-0" :aria-label="trans('question.delete')" @click="removeQuestion(q.id)"><Icon name="trash" :size="16" /></button>
                    </div>
                    <p v-if="q.answer" class="muted text-[14px]">{{ q.answer }}</p>
                    <form v-else class="flex flex-col gap-2 sm:flex-row" @submit.prevent="reply(q.id)">
                        <input v-model="replies[q.id]" class="inp flex-1" maxlength="1000" required :placeholder="trans('question.answer_ph')" :aria-label="trans('question.answer_ph')" />
                        <button type="submit" class="btn btn-p h-11">{{ trans('question.answer') }}</button>
                    </form>
                </div>
            </section>

            <!-- Sertifikatlar -->
            <section class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <h2 class="text-[19px]">{{ trans('certificate.title') }}</h2>
                <p class="muted text-[13px]">{{ trans('certificate.hint') }}</p>
                <ul v-if="certificates.length" class="flex flex-col gap-2">
                    <li v-for="c in certificates" :key="c.id" class="flex flex-wrap items-center gap-2">
                        <b class="text-[14px]">{{ c.title }}</b>
                        <span class="muted text-[13px]">{{ [c.issuer, c.year].filter(Boolean).join(', ') }}</span>
                        <Badge :kind="c.status === 'approved' ? 'success' : c.status === 'rejected' ? 'danger' : 'warning'">{{ trans(`certificate.status.${c.status}`) }}</Badge>
                        <button type="button" class="ib" :aria-label="trans('certificate.delete')" @click="removeCert(c.id)"><Icon name="trash" :size="16" /></button>
                        <p v-if="c.reason" class="w-full text-[13px] text-danger">{{ trans('certificate.reason', { reason: c.reason }) }}</p>
                    </li>
                </ul>
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="sendCert">
                    <label class="flex flex-col gap-1.5"><span class="lbl">{{ trans('certificate.name') }}</span><input v-model="cert.title" class="inp" maxlength="80" required /></label>
                    <label class="flex flex-col gap-1.5"><span class="lbl">{{ trans('certificate.issuer') }}</span><input v-model="cert.issuer" class="inp" maxlength="80" /></label>
                    <label class="flex flex-col gap-1.5"><span class="lbl">{{ trans('certificate.year') }}</span><input v-model="cert.year" type="number" min="1980" :max="new Date().getFullYear()" class="inp" /></label>
                    <label class="flex flex-col gap-1.5"><span class="lbl">{{ trans('certificate.file') }}</span><input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="inp py-2" required @input="cert.file = ($event.target as HTMLInputElement).files?.[0] ?? null" /></label>
                    <p v-for="e in Object.values(cert.errors)" :key="e" class="text-[12.5px] text-danger sm:col-span-2" role="alert">{{ e }}</p>
                    <button type="submit" class="btn btn-p h-11 sm:col-span-2 sm:justify-self-start" :disabled="cert.processing">{{ trans('certificate.submit') }}</button>
                </form>
            </section>

            <!-- Portfolio -->
            <section class="card flex flex-col gap-4 px-6 py-[22px] max-lg:px-4">
                <div class="flex flex-wrap items-center justify-between gap-2.5">
                    <h2 class="text-[19px]">{{ trans('profile.portfolio_n', { n: String(portfolio.length) }) }}</h2>
                    <div class="flex flex-wrap gap-2">
                        <Chip :active="filter === null" @click="filter = null">{{ trans('profile.all') }}</Chip>
                        <Chip v-for="t in portfolioTypes" :key="t.id" :active="filter === t.id" @click="filter = t.id">{{ t.name }}</Chip>
                        <label class="btn btn-p btn-sm cursor-pointer" :aria-busy="uploading || undefined">
                            <Icon :name="uploading ? 'loading' : 'upload'" :size="16" />{{ trans('profile.upload') }}
                            <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp" :disabled="uploading" @change="uploadPhoto" />
                        </label>
                    </div>
                </div>
                <p v-if="photoError" role="alert" class="text-[12.5px] text-danger">{{ photoError }}</p>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-3.5 max-lg:grid-cols-2">
                    <div v-for="p in shown" :key="p.id" class="group relative flex flex-col gap-1.5">
                        <div class="ph aspect-[4/3] w-full bg-cover bg-center" :style="p.url ? { backgroundImage: `url(${p.url})` } : undefined">{{ p.url ? '' : p.caption }}</div>
                        <span class="text-[13px] font-semibold">{{ p.caption }}</span>
                        <button type="button" class="ib absolute top-1.5 right-1.5 lg:opacity-0 lg:group-hover:opacity-100 lg:focus-visible:opacity-100" :aria-label="trans('profile.portfolio_delete')" @click="removePhoto(p.id)">
                            <Icon name="trash" :size="16" />
                        </button>
                    </div>
                </div>
            </section>

            <!-- Mobilda yon panel yo‘q -->
            <LangSwitch class="self-start lg:hidden" />
            <Link href="/chiqish" method="post" as="button" class="btn btn-s h-11 lg:hidden">{{ trans('auth.logout') }}</Link>
        </div>
    </SellerLayout>
</template>
