// Shkaf-kupe formulasi — app/Services/Pricing/WardrobeCalculator.php bilan bir xil (butun son, tiyin).
// w·h·M·d 2^53 dan oshadi, shuning uchun BigInt.
export interface Formula {
    materials: Record<string, number>; // so‘m / m²
    doorPrice: number; // so‘m
    baseDepth: number;
    lowBps: number;
    highBps: number;
}

export interface WardrobeParams {
    w: number;
    h: number;
    d: number;
    doors: number;
    material: string;
    color: number;
}

// Fasad ranglari — mahsulot ma’lumoti (dizayn tokeni emas), Kalkulyator-desktop skriptidan
export const FACADES = [
    { key: 'kraft', hex: '#E9DCC6' },
    { key: 'sonoma', hex: '#C9A47E' },
    { key: 'walnut', hex: '#7B5537' },
    { key: 'graphite', hex: '#4A4B4D' },
    { key: 'gloss', hex: '#F4F2EE' },
] as const;

export function estimate(p: WardrobeParams, f: Formula): { low: number; high: number } {
    const m2 = BigInt(f.materials[p.material]) * 100n;
    const base = (BigInt(p.w) * BigInt(p.h) * m2 * BigInt(p.d)) / (1_000_000n * BigInt(f.baseDepth)) + BigInt(p.doors) * BigInt(f.doorPrice) * 100n;
    return { low: Number((base * BigInt(f.lowBps)) / 10_000n), high: Number((base * BigInt(f.highBps)) / 10_000n) };
}

/** Materialning eng arzonidan necha foiz qimmatligi (matn formuladan: “MDF +32%”). */
export function surchargePct(f: Formula, material: string): number {
    const min = Math.min(...Object.values(f.materials));
    return Math.round((f.materials[material] / min - 1) * 100);
}

/** Fasad maydoni m², 2 xona: 6,24 */
export function area(p: WardrobeParams): string {
    return (Math.round((p.w * p.h) / 10_000) / 100).toFixed(2).replace('.', ',');
}
