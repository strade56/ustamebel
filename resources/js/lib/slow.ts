import { ref } from 'vue';

/** Ro‘yxat so‘rovi 250 ms dan uzoq cho‘zilsa `slow` yoqiladi (skelet uchun): tez javobda miltillamaydi. `track` ni router tashrifiga bering. */
export function useSlow() {
    const slow = ref(false);
    let active = 0; // yangi filtr eskisini bekor qiladi: eskisining onFinish’i yangisini o‘chirmasin
    let timer: ReturnType<typeof setTimeout>;
    const track = {
        onStart: () => {
            active++;
            clearTimeout(timer);
            timer = setTimeout(() => (slow.value = active > 0), 250);
        },
        onFinish: () => {
            if (--active > 0) return;
            clearTimeout(timer);
            slow.value = false;
        },
    };
    return { slow, track };
}
