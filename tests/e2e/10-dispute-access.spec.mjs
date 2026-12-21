import { test, expect } from '@playwright/test';
import { state } from './helpers.mjs';
test('moderator nizolar sahifasi ochiladi, usta/xaridor kira olmaydi', async ({ browser }) => {
  for (const [role, code] of [['moderator', 200], ['seller', 403], ['buyer', 403]]) {
    const c = await browser.newContext({ storageState: state(role) });
    expect((await c.request.get('/admin/nizolar', { maxRedirects: 0 })).status()).toBe(code); await c.close();
  }
});
test('begona buyurtmada nizo ochib bo‘lmaydi', async ({ browser }) => {
  const c = await browser.newContext({ storageState: state('seller') });
  expect([403, 404]).toContain((await c.request.get('/buyurtma/2/nizo', { maxRedirects: 0 })).status()); await c.close();
});
