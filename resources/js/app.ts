import '../css/app.css';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import ConsentHost from '@/components/ConsentHost.vue';
import ConfirmHost from '@/components/ConfirmHost.vue';
import FlashHost from '@/components/FlashHost.vue';
import { watchErrors } from '@/lib/a11y';
import { notice } from '@/lib/notice';
import { getActiveLanguage, i18nVue, loadLanguageAsync } from 'laravel-vue-i18n';

createInertiaApp({
    title: (title) => (title ? `${title} — UstaMebel` : 'UstaMebel'),
    resolve: (name) => {
        // O‘lchovchi sahifalari asosiy faylda: internet yo‘q joyda ham ochilishi kerak (sw.js). Qolganlari alohida yuklanadi (UX-15)
        const offline = import.meta.glob<DefineComponent>('./pages/Measurer/*.vue', { eager: true });
        const pages = import.meta.glob<DefineComponent>(['./pages/**/*.vue', '!./pages/Measurer/*.vue']);
        const path = `./pages/${name}.vue`;
        return offline[path] ?? pages[path]();
    },
    async setup({ el, App, props, plugin }) {
        const locale = (props.initialPage.props.locale as string) ?? 'uz';
        const langs = import.meta.glob<{ default: Record<string, string> }>('../../lang/*.json');
        // Tarjima oldindan yuklanadi: birinchi ko‘rinishda kalitlar chiqmasin (UX-107). Yuklanmasa ham sahifa ochiladi
        await langs[`../../lang/${locale}.json`]?.().catch(() => undefined);
        createApp({ render: () => [h(App, props), h(FlashHost), h(ConfirmHost), h(ConsentHost)] })
            .use(plugin)
            .use(i18nVue, {
                lang: locale,
                fallbackLang: 'uz',
                resolve: async (lang: string) => await langs[`../../lang/${lang}.json`](),
            })
            .mount(el);

        // Til almashtirilganda (POST /til/{locale} -> back; bir xil URL bo‘lgani uchun navigate emas, success) tarjimalarni va <html lang> ni yangilash
        watchErrors();
        // Skip-link nishoni va xatoda birinchi noto‘g‘ri maydonga yoki guruhga fokus (UX-10, UX-23)
        // Buyurtma sahifasida mobil va desktop uchun alohida <main> bor: ko‘rinayotgani belgilanadi
        const markMain = () => {
            const all = [...document.querySelectorAll('main')];
            const shown = all.find((m) => m.getClientRects().length) ?? all[0];
            all.forEach((m) => (m === shown ? (m.id = 'main') : m.removeAttribute('id')));
        };
        markMain();
        window.addEventListener('resize', markMain);
        router.on('navigate', () => queueMicrotask(markMain));
        router.on('error', () => setTimeout(() => document.querySelector<HTMLElement>('[aria-invalid="true"], [data-invalid]')?.focus(), 50));
        // Tarmoq uzilsa yoki server Inertia bo‘lmagan javob bersa (masalan, 502) so‘rov jim tugamasin (UX-26)
        router.on('networkError', () => {
            notice.value = 'error.network';
            return false;
        });
        router.on('httpException', (event) => {
            if (import.meta.env.DEV || event.detail.response.headers['x-inertia']) return;
            notice.value = 'error.server';
            return false;
        });
        router.on('start', () => (notice.value = null));
        router.on('success', (event) => {
            const next = (event.detail.page.props.locale as string) ?? 'uz';
            if (next !== getActiveLanguage()) loadLanguageAsync(next);
            document.documentElement.lang = next.replace('_', '-');
        });
    },
    progress: { color: 'var(--progress)' },
});
