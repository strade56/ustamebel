import { test } from 'node:test';
import assert from 'node:assert/strict';
import { currentStage, doneCount, focusOf } from '../../resources/js/lib/order.ts';

const CODES = ['advance', 'measurement', 'estimate', 'production', 'installation', 'acceptance', 'closed'] as const;
const AMOUNTS: Record<string, number> = { advance: 258_000_000, production: 430_000_000, installation: 172_000_000 };

// eslint-disable-next-line @typescript-eslint/no-explicit-any
function order(status: string, statuses: string[], actions: Partial<Record<string, unknown>> = {}): any {
    return {
        status,
        stages: CODES.map((code, i) => ({ code, status: statuses[i] ?? 'pending', amount: AMOUNTS[code] ?? null })),
        actions: { pay: null, approveEstimate: false, confirm: null, dispute: false, ...actions },
    };
}

test('buyer must confirm production — the Kuzatuv preview', () => {
    const o = order('production', ['confirmed', 'confirmed', 'confirmed', 'awaiting_confirmation'], { confirm: 'production' });
    const f = focusOf(o);
    assert.equal(f.kind, 'confirm');
    assert.equal(f.kind === 'confirm' && f.amount, 430_000_000);
    assert.equal(currentStage(o.stages)?.code, 'production');
    assert.equal(doneCount(o.stages), 3);
});

test('acceptance shows installation evidence and amount', () => {
    const f = focusOf(order('acceptance', ['confirmed', 'confirmed', 'confirmed', 'confirmed', 'confirmed', 'awaiting_confirmation'], { confirm: 'acceptance' }));
    assert.ok(f.kind === 'confirm' && f.evidence.code === 'installation' && f.amount === 172_000_000);
});

test('payment and estimate come first, otherwise we wait', () => {
    assert.deepEqual(focusOf(order('awaiting_advance', ['awaiting_funding'], { pay: 'advance' })), { kind: 'pay', stage: 'advance', amount: 258_000_000 });
    assert.deepEqual(focusOf(order('estimate_approval', ['confirmed', 'confirmed', 'awaiting_confirmation'], { approveEstimate: true })), { kind: 'estimate', amount: 258_000_000 });
    const seller = focusOf(order('production', ['confirmed', 'confirmed', 'confirmed', 'awaiting_confirmation']));
    assert.equal(seller.kind === 'wait' && seller.key, 'production_confirm');
    const funding = focusOf(order('estimate_approval', ['confirmed', 'confirmed', 'confirmed', 'awaiting_funding']));
    assert.equal(funding.kind === 'wait' && funding.key, 'estimate_approval_funding');
});
