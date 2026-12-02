import { defineConfig } from '@playwright/test';

// Used by compat/run.sh only; the base URL, credentials and version come from its environment.
export default defineConfig({
  testDir: '.',
  testMatch: '*.spec.ts',
  timeout: 60_000,
  expect: { timeout: 15_000 },
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL: process.env.COMPAT_BASE_URL,
    headless: true,
    viewport: { width: 1280, height: 900 },
    actionTimeout: 10_000,
  },
});
