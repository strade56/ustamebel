import { test } from 'node:test';
import assert from 'node:assert/strict';
import { classify, flush, type QueueItem, type QueueStore, type Sender } from '../../resources/js/lib/offline-queue.ts';

function memory(items: QueueItem[]): QueueStore & { items: Map<string, QueueItem> } {
    const map = new Map(items.map((i) => [i.id, i]));
    return {
        items: map,
        all: async () => [...map.values()],
        put: async (i) => void map.set(i.id, i),
        remove: async (id) => void map.delete(id),
    };
}
const item = (id: string, createdAt: number): QueueItem => ({ id, orderId: 1, fields: {}, files: {}, createdAt });

test('classify: 200/201 sent, 4xx rejected, network and 5xx retry', () => {
    assert.deepEqual(classify(201), { status: 'sent' });
    assert.deepEqual(classify(200), { status: 'sent' });
    assert.equal(classify(422, 'x').status, 'rejected');
    assert.equal(classify(409).status, 'rejected');
    assert.equal(classify(419).status, 'retry');
    assert.equal(classify(503).status, 'retry');
});

test('flush sends oldest first and removes the sent ones', async () => {
    const store = memory([item('b', 2), item('a', 1)]);
    const order: string[] = [];
    const send: Sender = async (i) => (order.push(i.id), { status: 'sent' });

    assert.deepEqual(await flush(store, send), { sent: 2, rejected: 0, pending: 0 });
    assert.deepEqual(order, ['a', 'b']);
    assert.equal(store.items.size, 0);
});

test('flush stops at the first network failure and keeps the rest', async () => {
    const store = memory([item('a', 1), item('b', 2), item('c', 3)]);
    let calls = 0;
    const send: Sender = async () => (++calls === 1 ? { status: 'sent' } : { status: 'retry' });

    assert.deepEqual(await flush(store, send), { sent: 1, rejected: 0, pending: 2 });
    assert.equal(calls, 2);
    assert.deepEqual([...store.items.keys()], ['b', 'c']);
});

test('413 is a rejection, so one huge photo does not block the queue', () => {
    assert.equal(classify(413).status, 'rejected');
    assert.equal(classify(500).status, 'retry');
});

test('a rejected item is kept with its error and never retried', async () => {
    const store = memory([item('a', 1)]);
    const send: Sender = async () => ({ status: 'rejected', message: 'Allaqachon o‘lchangan' });

    assert.deepEqual(await flush(store, send), { sent: 0, rejected: 1, pending: 0 });
    assert.equal(store.items.get('a')?.error, 'Allaqachon o‘lchangan');

    let called = false;
    await flush(store, async () => ((called = true), { status: 'sent' }));
    assert.equal(called, false);
});
