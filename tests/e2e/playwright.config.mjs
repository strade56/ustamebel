import { defineConfig, devices } from '@playwright/test';
export default defineConfig({
  testDir: '.', testMatch: /.*\.spec\.mjs/, timeout: 90_000, workers: 1, retries: 0,
  globalSetup: './global-setup.mjs',
  use: { baseURL: process.env.QA_BASE_URL ?? 'http://localhost:8000', screenshot: 'only-on-failure', trace: 'retain-on-failure' },
  projects: [
    { name: 'chromium', use: devices['Desktop Chrome'] },
    { name: 'firefox', use: devices['Desktop Firefox'] },
    { name: 'webkit', use: devices['Desktop Safari'] },
  ],
});
