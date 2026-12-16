import { computed, onBeforeUnmount, ref, watch } from 'vue';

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
