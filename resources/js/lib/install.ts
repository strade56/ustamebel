// Usta kabinetini telefonga o‘rnatish. Chrome taklifni bir marta, kabinetning birinchi sahifasida beradi: profilgacha saqlab turamiz.
import { shallowRef } from 'vue';

type InstallEvent = Event & { prompt: () => Promise<unknown> };

export const installEvent = shallowRef<InstallEvent | null>(null);
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    installEvent.value = e as InstallEvent;
});
window.addEventListener('appinstalled', () => (installEvent.value = null));

// Taklif bir martalik: rad etilsa, Chrome keyin yangisini beradi
export const install = () => {
    void installEvent.value?.prompt();
    installEvent.value = null;
};

// iPhone’da o‘rnatish tugmasi yo‘q, faqat “Ulashish” menyusi orqali; o‘rnatilgan ilovada standalone = true
export const iosManual = (navigator as { standalone?: boolean }).standalone === false && navigator.maxTouchPoints > 0;
