import '../css/app.css';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import ConsentHost from '@/components/ConsentHost.vue';
import ConfirmHost from '@/components/ConfirmHost.vue';
import { watchErrors } from '@/lib/a11y';
import { getActiveLanguage, i18nVue, loadLanguageAsync } from 'laravel-vue-i18n';

createInertiaApp({
    title: (title) => (title ? `${title} — UstaMebel` : 'UstaMebel'),
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./pages/**/*.vue', { eager: true });
        return pages[`./pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        const locale = (props.initialPage.props.locale as string) ?? 'uz';
        createApp({ render: () => [h(App, props), h(ConfirmHost), h(ConsentHost)] })
            .use(plugin)
            .use(i18nVue, {
                lang: locale,
                fallbackLang: 'uz',
                resolve: async (lang: string) => {
                    const langs = import.meta.glob<{ default: Record<string, string> }>('../../lang/*.json');
                    return await langs[`../../lang/${lang}.json`]();
                },
            })
            .mount(el);

        // Til almashtirilganda (POST /til/{locale} -> back; bir xil URL bo‘lgani uchun navigate emas, success) tarjimalarni va <html lang> ni yangilash
        watchErrors();
        // Skip-link nishoni va xatoda birinchi noto‘g‘ri maydonga fokus (UX-10, UX-23)
        // Buyurtma sahifasida mobil va desktop uchun alohida <main> bor: ko‘rinayotgani belgilanadi
        const markMain = () => {
            const all = [...document.querySelectorAll('main')];
            const shown = all.find((m) => m.getClientRects().length) ?? all[0];
            all.forEach((m) => (m === shown ? (m.id = 'main') : m.removeAttribute('id')));
        };
        markMain();
        window.addEventListener('resize', markMain);
        router.on('navigate', () => queueMicrotask(markMain));
        router.on('error', () => setTimeout(() => document.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(), 50));
        router.on('success', (event) => {
            const next = (event.detail.page.props.locale as string) ?? 'uz';
            if (next !== getActiveLanguage()) loadLanguageAsync(next);
            document.documentElement.lang = next.replace('_', '-');
        });
    },
    progress: { color: '#9ED3B9' },
});
