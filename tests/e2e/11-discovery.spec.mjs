import { test, expect } from '@playwright/test';
test('sitemap.xml: XML, bosh sahifa va ustalar ro‘yxati bor', async ({ request }) => {
  const r = await request.get('/sitemap.xml');
  expect(r.status()).toBe(200); expect(r.headers()['content-type']).toMatch(/xml/);
  const t = await r.text(); expect(t).toContain('<urlset'); expect(t).toMatch(/<loc>[^<]*\/ustalar<\/loc>/);
  expect(t).not.toMatch(/\/(admin|usta|buyurtma|hisob)[/<]/); // yopiq bo‘limlar kirmaydi
});
test('robots.txt yopiq bo‘limlarni taqiqlaydi', async ({ request }) => {
  const t = await (await request.get('/robots.txt')).text();
  for (const p of ['/admin', '/usta/', '/buyurtma', '/hisob', '/api', '/2fa']) expect(t).toContain(`Disallow: ${p}`);
});
