import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';

/** SMS qayta yuborish taymeri (dizayn: "Qayta yuborish · 0:42"). Manba o‘zgarsa qaytadan boshlanadi. */
export function useCountdown(source: () => number) {
    const left = ref(source());
    let timer: ReturnType<typeof setInterval> | undefined;
    watch(
        source,
        (v) => {
            left.value = v;
            clearInterval(timer);
            timer = setInterval(() => (left.value = Math.max(0, left.value - 1)), 1000);
        },
        { immediate: true },
    );
    onBeforeUnmount(() => clearInterval(timer));
    const mmss = computed(() => `${Math.floor(left.value / 60)}:${String(left.value % 60).padStart(2, '0')}`);
    return { left, mmss };
}

/** Yopilishgacha qolgan butun daqiqalar (manfiy bo‘lmaydi). */
export function minutesLeft(iso: string, now: number): number {
    return Math.max(0, Math.floor((Date.parse(iso) - now) / 60_000));
}

/** "5 soat 20 daq qoldi" / "11 soat qoldi" / "48 daq qoldi" (lenta badge’i); short — "5 s 20 d" (taklif formasi). */
export function leftText(min: number, short = false): string {
    const h = Math.floor(min / 60);
    const m = min % 60;
    const p = short ? 'feed.left_short' : 'feed.left';
    if (!h) return trans(`${p}_m`, { m: String(m) });
    return m ? trans(`${p}_hm`, { h: String(h), m: String(m) }) : trans(`${p}_h`, { h: String(h) });
}
