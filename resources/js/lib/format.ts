// app/Support/Money.php va Phone.php bilan bir xil qoidalar. Pul — tiyinda (butun son).
export type Locale = 'uz' | 'uz_Cyrl' | 'ru';

const NBSP = ' ';
const UNIT: Record<Locale, { som: string; mln: string }> = {
    uz: { som: 'so‘m', mln: 'mln' },
    uz_Cyrl: { som: 'сўм', mln: 'млн' },
    ru: { som: 'сум', mln: 'млн' },
};

/** Tiyin -> butun so‘m, yarmidan yuqoriga (manfiyda ham noldan uzoqqa). */
export function toSom(tiyin: number): number {
    return tiyin >= 0 ? Math.floor((tiyin + 50) / 100) : -Math.floor((-tiyin + 50) / 100);
}

/** 1250000000 -> "12 500 000" */
export function group(tiyin: number): string {
    const som = toSom(tiyin);
    const digits = String(Math.abs(som)).replace(/\B(?=(\d{3})+(?!\d))/g, NBSP);
    return (som < 0 ? '−' : '') + digits;
}

export function money(tiyin: number, locale: Locale = 'uz'): string {
    return group(tiyin) + NBSP + (UNIT[locale] ?? UNIT.uz).som;
}

/** 0,1 mln aniqlikda: 786000000 tiyin -> "7,9"; butun bo‘lsa kasrsiz: "18" */
export function millions(tiyin: number): string {
    const tenths = Math.floor((tiyin + 5_000_000) / 10_000_000);
    return `${Math.floor(tenths / 10)}${tenths % 10 ? `,${tenths % 10}` : ''}`;
}

export function moneyRange(low: number, high: number, locale: Locale = 'uz'): string {
    const u = UNIT[locale] ?? UNIT.uz;
    return `${millions(low)} – ${millions(high)}${NBSP}${u.mln}${NBSP}${u.som}`;
}

/** "998901234567" -> "+998 90 123 45 67" */
export function phone(normalized: string): string {
    return normalized.replace(/^998(\d{2})(\d{3})(\d{2})(\d{2})$/, '+998 $1 $2 $3 $4');
}

/** Kiritilayotgan raqamni mask bilan ko‘rsatish: har qanday matn -> "+998 90 123 45 67" (qisman ham). */
export function maskPhone(input: string): string {
    let d = input.replace(/\D/g, '');
    if (!d.startsWith('998')) d = '998' + d;
    d = d.slice(0, 12);
    const parts = [d.slice(0, 3), d.slice(3, 5), d.slice(5, 8), d.slice(8, 10), d.slice(10, 12)].filter(Boolean);
    return '+' + parts.join(' ');
}

/** "+998 90 123 45 67" -> "998901234567" yoki null */
export function normalizePhone(input: string): string | null {
    let d = input.replace(/\D/g, '');
    if (d.length === 9) d = '998' + d;
    return /^998\d{9}$/.test(d) ? d : null;
}

/** Masofa: 4.2 -> "4,2", 12 -> "12" */
export function km(n: number): string {
    return Number.isInteger(n) ? String(n) : n.toFixed(1).replace('.', ',');
}
