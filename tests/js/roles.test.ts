import { test } from 'node:test';
import assert from 'node:assert/strict';
import { masterLink } from '../../resources/js/lib/roles.ts';

test('“Ustalar uchun” havolasi hech kimni 403 sahifaga olib bormaydi', () => {
    assert.equal(masterLink(undefined), '/usta-bolish');
    assert.equal(masterLink(['buyer']), '/usta-bolish');
    assert.equal(masterLink(['buyer', 'seller']), '/usta/sorovlar');
    for (const r of ['moderator', 'admin', 'measurer']) assert.equal(masterLink(['buyer', r]), null);
});
