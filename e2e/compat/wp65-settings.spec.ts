import { test, expect } from '@playwright/test';

/**
 * WordPress 6.5 smoke (change externalize-admin-react), against the disposable site started by
 * compat/run.sh.
 *
 * Covers:
 *  - admin-settings-app / The settings page works on the oldest WordPress the plugin supports /
 *      WordPress without the JSX runtime script
 */

const USER = process.env.COMPAT_ADMIN_USER ?? '';
const PASS = process.env.COMPAT_ADMIN_PASS ?? '';

test('the settings page renders on WordPress 6.5 without a react-jsx-runtime script', async ({ page }) => {
  // Arrange
  expect(USER && PASS, 'run this spec through compat/run.sh').toBeTruthy();
  expect(process.env.COMPAT_WP_VERSION ?? '', 'the site runs WordPress 6.5').toMatch(/^6\.5/);
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(`pageerror: ${error.message}`));
  page.on('console', (message) => {
    // A failed network request (for example the PixelFlow API) is not a script error.
    if (message.type() === 'error' && !message.text().startsWith('Failed to load resource')) {
      errors.push(`console: ${message.text()}`);
    }
  });
  await page.goto('/wp-login.php');
  await page.fill('#user_login', USER);
  await page.fill('#user_pass', PASS);
  await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');

  // Act
  await page.goto('/wp-admin/options-general.php?page=pixelflow-settings');
  await page.waitForLoadState('networkidle');

  // Assert: core of this version has no JSX runtime script, and the page loads none.
  const sources = await page
    .locator('script[src]')
    .evaluateAll((nodes) => nodes.map((node) => (node as HTMLScriptElement).src));
  expect(sources.some((src) => /react-jsx-runtime/.test(src)), 'no react-jsx-runtime script').toBe(false);
  expect(sources.some((src) => /\/app\/dist\/index\.js/.test(src)), 'the admin script is loaded').toBe(true);
  const reactVersion = await page.evaluate(
    () => (window as unknown as { React: { version: string } }).React.version
  );
  expect(reactVersion).toMatch(/^18\./);

  // The app rendered inside its root and its tabs switch.
  await expect(page.locator('#pixelflowroot *').first()).toBeAttached();
  await expect(page.locator('#enablePixelflow')).toBeVisible();
  await page.locator('text=Form Settings').first().click();
  await expect(page.locator('#forms-enabled')).toBeVisible();
  await page.locator('text=Advanced Settings').first().click();
  await expect(page.locator('#forms-enabled')).toHaveCount(0);

  expect(errors, 'no console or page errors').toEqual([]);
});
