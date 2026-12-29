import assert from 'node:assert/strict';
import { test } from 'node:test';
import { useSlow } from '../../resources/js/lib/slow.ts';

const wait = (ms: number) => new Promise((r) => setTimeout(r, ms));

test('skelet faqat sekin so‘rovda, bekor bo‘lgan so‘rov yangisini o‘chirmaydi', async () => {
    const { slow, track } = useSlow();
    track.onStart();
    track.onFinish();
    await wait(300);
    assert.equal(slow.value, false);

    track.onStart();
    track.onStart();
    track.onFinish();
    await wait(300);
    assert.equal(slow.value, true);
    track.onFinish();
    assert.equal(slow.value, false);
});
