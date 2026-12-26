import { watch } from 'vue';

/**
 * Forma qoralamasi: sahifa yangilansa ham yozilganlar qoladi (UX-105).
 * sessionStorage: umumiy qurilmada manzil keyingi odamga qolmasin, varaq yopilsa o‘chadi. Telefon va fayllar berilmaydi.
 * Qaytadi: muvaffaqiyatli yuborilgach chaqiriladigan tozalash.
 */
export function useDraft<T extends object>(key: string, form: T, fields: (keyof T & string)[]): () => void {
    const name = `ustamebel-draft:${key}`;
    try {
        const saved = JSON.parse(sessionStorage.getItem(name) ?? '{}') as Partial<T>;
        for (const f of fields) if (f in saved) form[f] = saved[f] as T[typeof f];
    } catch {
        /* xotira yopiq yoki buzilgan: bo‘sh forma */
    }
    const stop = watch(
        () => JSON.stringify(Object.fromEntries(fields.map((f) => [f, form[f]]))),
        (json) => {
            try {
                sessionStorage.setItem(name, json);
            } catch {
                /* maxfiy rejim yoki xotira to‘lgan */
            }
        },
    );

    return () => {
        stop();
        try {
            sessionStorage.removeItem(name);
        } catch {
            /* xotira yopiq */
        }
    };
}
