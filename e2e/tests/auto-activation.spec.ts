import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

/**
 * Auto-activation (change add-auto-activation), against the operator's local WordPress.
 *
 * There is no PixelFlow account here, so the automatic save that a real login and pixel trigger
 * is not driven. The credentials save is posted from the settings page with its own nonce, the
 * same request the page makes (`pixelflow_save_script_params`), with fictional credentials.
 * Rules already proven by the PHP suite (sanitizer, stale-save guard) are not repeated.
 *
 * Covers:
 *  - auto-activation / PixelFlow activates itself once on first connection
 *  - auto-activation / An upgrade does not activate an existing site
 *
 * pixelflow_general_options, pixelflow_script_params and pixelflow_db_version are put back as
 * they were, deleted when they were absent.
 */

const SETTINGS_URL = 'http://localhost/wp/wp-admin/options-general.php?page=pixelflow-settings';
const LOGIN_URL = 'http://localhost/wp/wp-login.php';
const STOREFRONT_URL = 'http://localhost/wp/';
const WP_PATH = '/var/www/html/wp';
const OPTIONS = ['pixelflow_general_options', 'pixelflow_script_params', 'pixelflow_db_version'] as const;
const SITE_ID = 'e2e-site';
const API_KEY = 'e2e-key';
// The inline tracking script carries the site id as `p[f].siteId="<id>"`.
const SCRIPT_MARKER = `siteId="${SITE_ID}"`;

function wp(...args: string[]): string {
  return execFileSync('wp', [`--path=${WP_PATH}`, ...args], {
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'ignore'],
  }).trim();
}

function getOption(name: string): unknown {
  try {
    return JSON.parse(wp('option', 'get', name, '--format=json'));
  } catch {
    return undefined;
  }
}

function setOption(name: string, value: unknown): void {
  wp('option', 'update', name, JSON.stringify(value), '--format=json');
}

function deleteOption(name: string): void {
  try {
    wp('option', 'delete', name);
  } catch {
    // already absent
  }
}

function seedCredentials(): void {
  setOption('pixelflow_script_params', {
    siteExternalId: SITE_ID,
    apiKey: API_KEY,
    apiEndpoint: 'https://api.example.test',
    cdnUrl: 'https://cdn.example.test/pixelflow.js',
  });
}

test.describe.configure({ mode: 'serial', timeout: 60_000 });

const saved = new Map<string, unknown>();

test.beforeAll(() => {
  for (const name of OPTIONS) saved.set(name, getOption(name));
});

test.afterAll(() => {
  for (const name of OPTIONS) {
    const value = saved.get(name);
    if (value === undefined) deleteOption(name);
    else setOption(name, value);
  }
});

async function login(page: Page): Promise<void> {
  await page.goto(LOGIN_URL);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'admin');
  await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');
}

type AjaxAnswer = { success: boolean; data: { message?: string; activated?: boolean } };

/** Posts an admin-ajax action from the settings page with the nonce the page was given. */
async function ajax(page: Page, action: string, params?: Record<string, string>): Promise<AjaxAnswer> {
  return page.evaluate(
    async ({ action, params }) => {
      const settings = (window as unknown as { pixelflowSettings: { nonce: string; ajax_url: string } })
        .pixelflowSettings;
      const body = new FormData();
      body.append('action', action);
      body.append('nonce', settings.nonce);
      if (params) body.append('params', btoa(JSON.stringify(params)));
      const response = await fetch(settings.ajax_url, { method: 'POST', body });
      return response.json();
    },
    { action, params }
  );
}

const credentialsParams = {
  siteExternalId: SITE_ID,
  apiKey: API_KEY,
  apiEndpoint: 'https://api.example.test',
  cdnUrl: 'https://cdn.example.test/pixelflow.js',
};

async function saveCredentials(page: Page): Promise<AjaxAnswer> {
  return ajax(page, 'pixelflow_save_script_params', credentialsParams);
}

/** Storefront page as an anonymous visitor (the request fixture carries no cookies). */
async function storefrontHasScript(request: import('@playwright/test').APIRequestContext): Promise<boolean> {
  const response = await request.get(`${STOREFRONT_URL}?pf_e2e=${Date.now()}`);
  expect(response.ok()).toBeTruthy();
  return (await response.text()).includes(SCRIPT_MARKER);
}

function generalOptions(): Record<string, unknown> {
  return (getOption('pixelflow_general_options') ?? {}) as Record<string, unknown>;
}

test('a fresh site activates on its first credentials save and the storefront prints the script', async ({
  page,
  request,
}) => {
  // Arrange: fresh install, nothing stored, upgrade routine already current.
  deleteOption('pixelflow_script_params');
  deleteOption('pixelflow_general_options');
  deleteOption('pixelflow_db_version');
  await login(page);
  await page.goto(SETTINGS_URL);
  await page.waitForLoadState('networkidle');
  expect(await storefrontHasScript(request), 'no script before the connection').toBe(false);

  // Act: the first credentials save.
  const first = await saveCredentials(page);

  // Assert: response, stored decision and storefront.
  expect(first.success).toBe(true);
  expect(first.data.activated, 'the response reports the activation').toBe(true);
  expect(Number(generalOptions().enabled)).toBe(1);
  expect(Number(generalOptions().enabled_decided)).toBe(1);
  expect(await storefrontHasScript(request), 'the storefront prints the tracking script').toBe(true);

  // Storing the credentials again is not a first connection: nothing is reported or changed.
  const again = await saveCredentials(page);
  expect(again.success).toBe(true);
  expect(again.data.activated).toBeUndefined();
  expect(Number(generalOptions().enabled)).toBe(1);
});

test('a pre-1.3.0 site is marked decided, stays off, and shows the settings panel when logged out of PixelFlow', async ({
  page,
  request,
}) => {
  // Arrange: a site connected before this version — credentials stored, "Activate" off,
  // no stored version, no general options at all.
  seedCredentials();
  deleteOption('pixelflow_general_options');
  deleteOption('pixelflow_db_version');
  await login(page);

  // Act: the first admin request runs the upgrade routine.
  await page.goto(SETTINGS_URL);
  await page.waitForLoadState('networkidle');

  // Assert: decision recorded, activation value untouched, version stored.
  const stored = generalOptions();
  expect(Number(stored.enabled_decided), 'the decision is recorded').toBe(1);
  expect(Number(stored.enabled ?? 0), 'the site stays off').toBe(0);
  expect(getOption('pixelflow_db_version')).toBeTruthy();

  // Settings panel instead of the login screen, with the toggle off.
  await expect(page.locator('#pixelflow-configured')).toHaveAttribute('value', '1');
  const toggle = page.locator('#enablePixelflow');
  await expect(toggle).toBeVisible();
  await expect(toggle).toHaveAttribute('aria-checked', 'false');

  // "Regenerate script": the credentials are removed, then stored again.
  const removed = await ajax(page, 'pixelflow_remove_script_params');
  expect(removed.success).toBe(true);
  const regenerated = await saveCredentials(page);
  expect(regenerated.success).toBe(true);
  expect(regenerated.data.activated, 'a regenerate does not activate').toBeUndefined();
  expect(Number(generalOptions().enabled ?? 0)).toBe(0);
  expect(await storefrontHasScript(request), 'no tracking script is printed').toBe(false);
});
