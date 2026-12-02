import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';

/**
 * Tracking onboarding (change add-onboarding-tracking-window), against the operator's local
 * WordPress, which has Contact Form 7 installed.
 *
 * The window itself needs a PixelFlow account and a pixel, which admin E2E does not have, so it is
 * covered by vitest. The rules about the answer keys are proven by the PHP suite. This spec covers
 * what the real WordPress does:
 *  - tracking-onboarding / Existing site after upgrade: a site connected before 1.3.0 gets both
 *    answers recorded by the upgrade step, and its WooCommerce and form tracking keep their values;
 *  - `pixelflowSettings.active_form_plugins` on the settings page lists Contact Form 7 while it is
 *    active.
 *
 * pixelflow_general_options, pixelflow_script_params and pixelflow_db_version are put back as they
 * were (deleted when absent); Contact Form 7 is activated for the run if needed and put back.
 */

const SETTINGS_URL = 'http://localhost/wp/wp-admin/options-general.php?page=pixelflow-settings';
const LOGIN_URL = 'http://localhost/wp/wp-login.php';
const WP_PATH = '/var/www/html/wp';
const CF7_SLUG = 'contact-form-7';
const OPTIONS = ['pixelflow_general_options', 'pixelflow_script_params', 'pixelflow_db_version'] as const;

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

function isCf7Active(): boolean {
  try {
    wp('plugin', 'is-active', CF7_SLUG);
    return true;
  } catch {
    return false;
  }
}

function generalOptions(): Record<string, unknown> {
  return (getOption('pixelflow_general_options') ?? {}) as Record<string, unknown>;
}

async function login(page: Page): Promise<void> {
  await page.goto(LOGIN_URL);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'admin');
  await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');
}

test.describe.configure({ mode: 'serial', timeout: 60_000 });

const saved = new Map<string, unknown>();
let cf7WasActive = false;

test.beforeAll(() => {
  for (const name of OPTIONS) saved.set(name, getOption(name));
  cf7WasActive = isCf7Active();
  if (!cf7WasActive) wp('plugin', 'activate', CF7_SLUG);
});

test.afterAll(() => {
  for (const name of OPTIONS) {
    const value = saved.get(name);
    if (value === undefined) deleteOption(name);
    else setOption(name, value);
  }
  if (!cf7WasActive) wp('plugin', 'deactivate', CF7_SLUG);
});

test('a pre-1.3.0 site gets both onboarding answers recorded and keeps its tracking values', async ({
  page,
}) => {
  // Arrange: connected before 1.3.0 — credentials stored, no stored version, no decision, no
  // answers, WooCommerce tracking off and form tracking on (known, distinct values).
  setOption('pixelflow_script_params', {
    siteExternalId: 'e2e-site',
    apiKey: 'e2e-key',
    apiEndpoint: 'https://api.example.test',
    cdnUrl: 'https://cdn.example.test/pixelflow.js',
  });
  setOption('pixelflow_general_options', { enabled: 1, woo_enabled: 0, forms_enabled: 1 });
  deleteOption('pixelflow_db_version');
  await login(page);

  // Act: the first admin request runs the upgrade routine.
  await page.goto(SETTINGS_URL);
  await page.waitForLoadState('networkidle');

  // Assert: both steps recorded as answered, the tracking values untouched.
  const stored = generalOptions();
  expect(Number(stored.enabled_decided), 'the activation decision is recorded').toBe(1);
  expect(Number(stored.onboarding_woo_answered), 'the WooCommerce step is answered').toBe(1);
  expect(Number(stored.onboarding_forms_answered), 'the forms step is answered').toBe(1);
  expect(Number(stored.woo_enabled), 'WooCommerce tracking keeps its value').toBe(0);
  expect(Number(stored.forms_enabled), 'form tracking keeps its value').toBe(1);
  expect(getOption('pixelflow_db_version')).toBeTruthy();
});

test('the settings page lists the active form plugins with their labels', async ({ page }) => {
  // Arrange: Contact Form 7 is active (beforeAll).
  await login(page);

  // Act
  await page.goto(SETTINGS_URL);
  await page.waitForLoadState('networkidle');

  // Assert
  const active = await page.evaluate(
    () =>
      (window as unknown as { pixelflowSettings: { active_form_plugins: Array<{ id: string; label: string }> } })
        .pixelflowSettings.active_form_plugins
  );
  expect(Array.isArray(active)).toBe(true);
  expect(active).toContainEqual({ id: 'cf7', label: 'Contact Form 7' });
});
