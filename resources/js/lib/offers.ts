/** Takliflarni solishtirish: "Tavsiya" bali va saralashlar (Takliflar-mobil/desktop). */
export interface Rankable {
    id: number;
    price: number;
    days: number;
    warrantyMonths: number;
    master: { rating: number };
}

export type SortKey = 'recommended' | 'cheaper' | 'faster' | 'rating';
export const SORTS: SortKey[] = ['recommended', 'cheaper', 'faster', 'rating'];

/** Bal 0..1: narx 40%, reyting 25%, muddat 20%, kafolat 15% (eng yaxshisiga nisbatan). */
export function scores<T extends Rankable>(offers: T[]): Map<number, number> {
    const minPrice = Math.min(...offers.map((o) => o.price));
    const minDays = Math.min(...offers.map((o) => o.days));
    const maxWarranty = Math.max(1, ...offers.map((o) => o.warrantyMonths));
    return new Map(
        offers.map((o) => [
            o.id,
            0.4 * (minPrice / o.price) + 0.25 * (o.master.rating / 5) + 0.2 * (minDays / o.days) + 0.15 * (o.warrantyMonths / maxWarranty),
        ]),
    );
}

/** Eng yaxshi muvozanat — kamida 2 ta taklif bo‘lsa. */
export function bestId<T extends Rankable>(offers: T[]): number | null {
    if (offers.length < 2) return null;
    const s = scores(offers);
    return [...offers].sort((a, b) => s.get(b.id)! - s.get(a.id)!)[0].id;
}

export function sortOffers<T extends Rankable>(offers: T[], key: SortKey): T[] {
    const s = scores(offers);
    const by: Record<SortKey, (a: T, b: T) => number> = {
        recommended: (a, b) => s.get(b.id)! - s.get(a.id)!,
        cheaper: (a, b) => a.price - b.price || b.master.rating - a.master.rating,
        faster: (a, b) => a.days - b.days || a.price - b.price,
        rating: (a, b) => b.master.rating - a.master.rating || a.price - b.price,
    };
    return [...offers].sort(by[key]);
}
