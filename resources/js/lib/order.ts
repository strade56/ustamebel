import type { OrderStage, OrderView, StageCode } from '@/types/order';

/** Hozir e’tibor talab qiladigan bosqich (faol, pul yoki tasdiq kutayotgan, nizodagi). */
export function currentStage(stages: OrderStage[]): OrderStage | undefined {
    return stages.find((s) => s.status !== 'confirmed' && s.status !== 'pending');
}

export function doneCount(stages: OrderStage[]): number {
    return stages.filter((s) => s.status === 'confirmed').length;
}

export type Focus =
    | { kind: 'pay'; stage: StageCode; amount: number }
    | { kind: 'estimate'; amount: number } // tasdiqlansa avans ustaga o‘tadi
    | { kind: 'confirm'; stage: 'production' | 'acceptance'; amount: number; evidence: OrderStage }
    | { kind: 'wait'; key: string; stage?: OrderStage };

const amountOf = (o: OrderView, code: StageCode) => o.stages.find((s) => s.code === code)?.amount ?? 0;

/** Kuzatuv sahifasining asosiy kartasi: xaridor nima qilishi kerak yoki nimani kutyapmiz. */
export function focusOf(o: OrderView): Focus {
    const a = o.actions;
    if (a.pay) return { kind: 'pay', stage: a.pay, amount: amountOf(o, a.pay) };
    if (a.approveEstimate) return { kind: 'estimate', amount: amountOf(o, 'advance') };
    if (a.confirm) {
        // qabulda — o‘rnatish dalillari va o‘rnatish summasi
        const code = a.confirm === 'production' ? 'production' : 'installation';
        return { kind: 'confirm', stage: a.confirm, amount: amountOf(o, code), evidence: o.stages.find((s) => s.code === code)! };
    }
    const cur = currentStage(o.stages);
    const suffix = cur?.status === 'awaiting_confirmation' ? '_confirm' : cur?.status === 'awaiting_funding' ? '_funding' : '';
    return { kind: 'wait', key: `${o.status}${suffix}`, stage: cur };
}
