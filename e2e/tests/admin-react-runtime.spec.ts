import { test, expect, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

/**
 * The settings app runs on the React WordPress ships (change externalize-admin-react), against
 * the operator's local WordPress.
 *
 * Covers:
 *  - admin-settings-app / The settings app uses the React that WordPress ships /
 *      The packaged admin script carries no React copy (the built file; Plugin Check runs in CI)
 *  - admin-settings-app / The settings app uses the React that WordPress ships /
 *      The settings page renders on WordPress's React
 *
 * Script registration details are proven by tests/test-admin-enqueue.php and are not repeated.
 * The WordPress 6.5 case lives in e2e/compat/. pixelflow_general_options and pixelflow_db_version
 * are put back as they were, deleted when they were absent.
 */

const SETTINGS_URL = 'http://localhost/wp/wp-admin/options-general.php?page=pixelflow-settings';
const LOGIN_URL = 'http://localhost/wp/wp-login.php';
const WP_PATH = '/var/www/html/wp';
const BUNDLE_PATH = path.resolve(__dirname, '../../app/dist/index.js');
const OPTIONS = ['pixelflow_general_options', 'pixelflow_db_version'] as const;

// Strings that only a bundled copy of React DOM carries.
const REACT_DOM_SIGNATURES: Array<string | RegExp> = [
  '__CLIENT_INTERNALS_DO_NOT_USE_OR_WARN_USERS_THEY_CANNOT_UPGRADE',
  '__DOM_INTERNALS_DO_NOT_USE_OR_WARN_USERS_THEY_CANNOT_UPGRADE',
  /rendererPackageName\s*:\s*["']react-dom["']/,
];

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

async function login(page: Page): Promise<void> {
  await page.goto(LOGIN_URL);
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'admin');
  await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');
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

test('the built admin script carries no copy of react or react-dom', () => {
  // Arrange
  const bundle = readFileSync(BUNDLE_PATH, 'utf8');

  // Act + Assert: none of React DOM's signature strings is present.
  for (const signature of REACT_DOM_SIGNATURES) {
    const found = typeof signature === 'string' ? bundle.includes(signature) : signature.test(bundle);
    expect(found, `app/dist/index.js contains ${String(signature)}`).toBe(false);
  }
});

test('the settings page loads WordPress React and the app renders without console errors', async ({ page }) => {
  // Arrange: a decided, configured site so the settings panel (with tabs) renders.
  setOption('pixelflow_general_options', { enabled: 0, enabled_decided: 1 });
  deleteOption('pixelflow_db_version');
  const coreReactVersion = wp('eval', 'echo wp_scripts()->registered["react"]->ver;');
  expect(coreReactVersion, 'core registers a react script version').toMatch(/^\d+\.\d+\./);

  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`));
  page.on('console', (message) => {
    // A failed network request (for example the PixelFlow API) is not a script error.
    if (message.type() === 'error' && !message.text().startsWith('Failed to load resource')) {
      errors.push(`console: ${message.text()}`);
    }
  });
  await login(page);

  // Act
  await page.goto(SETTINGS_URL);
  await page.waitForLoadState('networkidle');

  // Assert: core's react and react-dom scripts are in the page, ahead of the admin script.
  const sources = await page
    .locator('script[src]')
    .evaluateAll((nodes) => nodes.map((node) => (node as HTMLScriptElement).src));
  const indexOf = (pattern: RegExp) => sources.findIndex((src) => pattern.test(src));
  const reactAt = indexOf(/\/wp-includes\/js\/dist\/vendor\/react(\.min)?\.js/);
  const reactDomAt = indexOf(/\/wp-includes\/js\/dist\/vendor\/react-dom(\.min)?\.js/);
  const adminAt = indexOf(/\/app\/dist\/index\.js/);
  expect(reactAt, 'core react script is loaded').toBeGreaterThanOrEqual(0);
  expect(reactDomAt, 'core react-dom script is loaded').toBeGreaterThanOrEqual(0);
  expect(adminAt, 'the admin script is loaded').toBeGreaterThanOrEqual(0);
  expect(reactAt).toBeLessThan(adminAt);
  expect(reactDomAt).toBeLessThan(adminAt);
  // Not asserted: absence of react-jsx-runtime. Other active plugins enqueue it on every admin
  // page; that our script does not depend on it is pinned by tests/test-admin-enqueue.php and
  // proven on a clean WordPress 6.5 site by e2e/compat/.
  await expect(page.locator('script[type="module"][src*="app/dist/index.js"]')).toHaveCount(0);

  // The page runs the React that core registered.
  const pageReactVersion = await page.evaluate(
    () => (window as unknown as { React: { version: string } }).React.version
  );
  expect(coreReactVersion.startsWith(pageReactVersion), `${coreReactVersion} vs ${pageReactVersion}`).toBe(true);

  // The app rendered inside its root and is interactive.
  await expect(page.locator('#pixelflowroot *').first()).toBeAttached();
  await expect(page.locator('#enablePixelflow')).toBeVisible();
  await page.locator('text=Form Settings').first().click();
  await expect(page.locator('#forms-enabled')).toBeVisible();

  expect(errors, 'no console or page errors').toEqual([]);
});

test('the settings page renders and its tabs work when react-jsx-runtime is not loaded', async ({ page }) => {
  // Arrange: a decided, configured site; every request for the JSX runtime script is aborted,
  // whoever enqueues it (core or another active plugin).
  setOption('pixelflow_general_options', { enabled: 0, enabled_decided: 1 });
  deleteOption('pixelflow_db_version');
  await page.route('**/react-jsx-runtime*.js', (route) => route.abort());

  // Only errors that come from our bundle or mention React/jsx count: other plugins may break
  // on the aborted script, and that is not this plugin's failure.
  const errors: string[] = [];
  const ours = (text: string, stack = '') =>
    text.includes('app/dist/index.js') ||
    stack.includes('app/dist/index.js') ||
    /react|jsx/i.test(text);
  page.on('pageerror', (error) => {
    if (ours(error.message, error.stack ?? '')) errors.push(`pageerror: ${error.message}`);
  });
  page.on('console', (message) => {
    if (message.type() !== 'error') return;
    const text = message.text();
    // A failed network request, including the one aborted above, is not a script error.
    if (text.startsWith('Failed to load resource')) return;
    if (ours(text, message.location().url)) errors.push(`console: ${text}`);
  });
  await login(page);

  // Act
  await page.goto(SETTINGS_URL);
  await page.waitForLoadState('networkidle');

  // Assert: the app rendered inside its root and a tab switch works.
  await expect(page.locator('#pixelflowroot *').first()).toBeAttached();
  await expect(page.locator('#enablePixelflow')).toBeVisible();
  await page.locator('text=Form Settings').first().click();
  await expect(page.locator('#forms-enabled')).toBeVisible();
  expect(errors, 'no errors from the PixelFlow bundle or about React/jsx').toEqual([]);
});
