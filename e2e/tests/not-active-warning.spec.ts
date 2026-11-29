import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

/**
 * Not-active warning (change add-not-active-warning), against the operator's local WordPress.
 *
 * There is no PixelFlow account here, so only the state this suite can reach is covered: a
 * configured site with "Activate PixelFlow" off and nobody logged in to PixelFlow. The connected
 * states (stuck site, no pixel, active site, attempt timing) are covered by vitest.
 *
 * Covers:
 *  - activation-status / The settings page says when the site is not sending / Not connected
 *
 * pixelflow_general_options and pixelflow_db_version are put back as they were, deleted when they
 * were absent.
 */

const SETTINGS_URL = 'http://localhost/wp/wp-admin/options-general.php?page=pixelflow-settings';
const LOGIN_URL = 'http://localhost/wp/wp-login.php';
const WP_PATH = '/var/www/html/wp';
const SCREENSHOTS_DIR = `${__dirname}/../screenshots`;
const OPTIONS = ['pixelflow_general_options', 'pixelflow_db_version'] as const;
const WARNING_TEXT = 'PixelFlow is not active — your site is not sending any events';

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

test('a configured site with Activate PixelFlow off shows the toggle and no warning when nobody is logged in to PixelFlow', async ({
  page,
}) => {
  // Arrange: "Activate PixelFlow" off and decided, so nothing changes it; upgrade routine current.
  setOption('pixelflow_general_options', { enabled: 0, enabled_decided: 1 });
  deleteOption('pixelflow_db_version');
  await login(page);

  // Act
  await page.goto(SETTINGS_URL);
  await page.waitForLoadState('networkidle');

  // Assert: the settings panel renders (not the login screen), the toggle is off, no warning.
  await expect(page.locator('#pixelflow-configured')).toHaveAttribute('value', '1');
  const toggle = page.locator('#enablePixelflow');
  await expect(toggle).toBeVisible();
  await expect(toggle).toHaveAttribute('aria-checked', 'false');
  await expect(page.getByText(WARNING_TEXT)).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Activate PixelFlow' })).toHaveCount(0);

  // The site is still off: viewing the page did not change the decision.
  expect(Number((getOption('pixelflow_general_options') as Record<string, unknown>).enabled)).toBe(0);

  await page.screenshot({
    path: `${SCREENSHOTS_DIR}/not-active-warning-not-connected.png`,
    clip: { x: 0, y: 0, width: 1280, height: 600 },
  });
});
