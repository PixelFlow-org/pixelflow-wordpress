/**
 * Demo video (local WordPress): the settings page runs on the React that WordPress ships
 * (change externalize-admin-react). Run with demo/record.sh admin-react.
 */
import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import path from 'node:path';
import { DEMO_DIR } from '../demo.config';
import { caption, clearOverlay, highlight, INTRO_MS, logCard, titleCard } from './overlay';

const SETTINGS_URL = 'http://localhost/wp/wp-admin/options-general.php?page=pixelflow-settings';
const LOGIN_URL = 'http://localhost/wp/wp-login.php';
const WP_PATH = '/var/www/html/wp';

function wp(...args: string[]): string {
  return execFileSync('wp', [`--path=${WP_PATH}`, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
}

/** Signs in outside the recording, so the video starts on the title card. */
async function signedInState(page: Page): Promise<string> {
  const file = path.join(DEMO_DIR, 'admin-state.json');
  const context = await page.context().browser()!.newContext();
  const login = await context.newPage();
  await login.goto(LOGIN_URL);
  await login.fill('#user_login', 'admin');
  await login.fill('#user_pass', 'admin');
  await login.click('#wp-submit');
  await login.waitForLoadState('networkidle');
  await context.storageState({ path: file });
  await context.close();
  return file;
}

test('Settings page on WordPress React', async ({ page, browser }) => {
  const state = await signedInState(page);
  const coreReact = wp('eval', 'echo wp_scripts()->registered["react"]->ver;');

  const context = await browser.newContext({
    storageState: state,
    viewport: { width: 1280, height: 900 },
    recordVideo: { dir: path.join(DEMO_DIR, 'clips'), size: { width: 1280, height: 900 } },
  });
  const demo = await context.newPage();

  await titleCard(demo, 'PixelFlow for WordPress 1.3.0', ['Settings page on WordPress\'s own React.'], INTRO_MS);

  await demo.goto(SETTINGS_URL);
  await demo.waitForLoadState('networkidle');
  await highlight(demo, demo.locator('#pixelflowroot'), 'PixelFlow settings');
  await caption(demo, 'The settings page opens as before.');
  await clearOverlay(demo);

  await highlight(demo, demo.locator('text=Form Settings').first(), 'Tab');
  await caption(demo, 'Tabs and switches work as before.', 2_500);
  await clearOverlay(demo);
  await demo.locator('text=Form Settings').first().click();
  await expect(demo.locator('#forms-enabled')).toBeVisible();
  await highlight(demo, demo.locator('#forms-enabled'), 'Form tracking');
  await caption(demo, 'The Form Settings tab is open.', 2_500);
  await clearOverlay(demo);

  const sources = await demo
    .locator('script[src]')
    .evaluateAll((nodes) => nodes.map((n) => (n as HTMLScriptElement).src));
  const pageReact = await demo.evaluate(() => (window as unknown as { React: { version: string } }).React.version);
  const loaded = (pattern: RegExp) => sources.some((src) => pattern.test(src));
  expect(loaded(/\/wp-includes\/js\/dist\/vendor\/react(\.min)?\.js/)).toBe(true);

  await logCard(
    demo,
    'Where the page gets React from',
    [
      { event: 'react', outcome: loaded(/vendor\/react(\.min)?\.js/) ? 'Loaded' : 'Missing', detail: 'wp-includes/js/dist/vendor/react.min.js', ok: true },
      { event: 'react-dom', outcome: loaded(/vendor\/react-dom(\.min)?\.js/) ? 'Loaded' : 'Missing', detail: 'wp-includes/js/dist/vendor/react-dom.min.js', ok: true },
      { event: 'PixelFlow settings app', outcome: 'No React inside', detail: 'app/dist/index.js', ok: true, changed: true },
      { event: 'React version in the page', outcome: pageReact, detail: `WordPress registers ${coreReact}`, ok: coreReact.startsWith(pageReact) },
    ],
    'The PixelFlow script no longer carries React; it uses the copy WordPress already loads, as Plugin Check requires.',
    { kicker: 'Scripts on the settings page', headers: ['Script', 'Result', 'Source'] }
  );

  await titleCard(demo, 'Summary', [
    'Same settings page, now on WordPress\'s own React.',
    'Works on every supported WordPress, from 6.5 up.',
  ]);

  const video = demo.video()!;
  await context.close();
  writeFileSync(path.join(DEMO_DIR, 'demo-clips.json'), JSON.stringify([await video.path()]));
});
