import { test } from 'node:test';
import assert from 'node:assert/strict';
import { nextTick, reactive } from 'vue';
import { useDraft } from '../../resources/js/lib/draft.ts';

const box = new Map<string, string>();
Object.assign(globalThis, { sessionStorage: { getItem: (k: string) => box.get(k) ?? null, setItem: (k: string, v: string) => box.set(k, v), removeItem: (k: string) => box.delete(k) } });
const blank = () => reactive({ address: '', areas: [] as number[], phone: '' });

test('draft restores listed fields only and is gone after clear', async () => {
    const a = blank();
    const clear = useDraft('t', a, ['address', 'areas']);
    a.address = 'QA_ko‘cha 1';
    a.areas.push(3);
    a.phone = '998900000001';
    await nextTick();

    const b = blank();
    useDraft('t', b, ['address', 'areas']);
    assert.deepEqual({ ...b, areas: [...b.areas] }, { address: 'QA_ko‘cha 1', areas: [3], phone: '' });

    clear();
    a.address = 'keyin';
    await nextTick();
    assert.equal(box.size, 0);
});

test('draft ignores broken storage', () => {
    box.set('ustamebel-draft:x', '{');
    const f = blank();
    useDraft('x', f, ['address']);
    assert.equal(f.address, '');
});
