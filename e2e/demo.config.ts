import { defineConfig } from '@playwright/test';
import { tmpdir } from 'node:os';
import path from 'node:path';

/**
 * Demo videos against the operator's local WordPress (demo/*.demo.ts). Captions and
 * highlights come from demo/overlay.ts; demo/record.sh stitches the clips into one mp4.
 * Live-site demos live under live/demo and run through live/scripts/demo.sh.
 */
export const DEMO_DIR = process.env.PF_DEMO_DIR ?? path.join(tmpdir(), 'pixelflow-demo');

export default defineConfig({
  testDir: './demo',
  testMatch: /\.demo\.ts$/,
  outputDir: path.join(DEMO_DIR, 'test-results'),
  timeout: 5 * 60_000,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL: 'http://localhost',
    headless: process.env.PF_HEADED !== '1',
    viewport: { width: 1280, height: 900 },
    video: { mode: 'on', size: { width: 1280, height: 900 } },
    launchOptions: { slowMo: 120 },
    ignoreHTTPSErrors: true,
  },
});
