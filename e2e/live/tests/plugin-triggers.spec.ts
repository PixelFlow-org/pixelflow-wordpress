/**
 * A settings save reports what the plugin tracks, and the production PixelFlow API confirms it:
 * the plugin clears what it owed only on a 2xx answer (includes/plugin-triggers.php).
 *
 * The report is marked owed with the retry wait still running, so neither the WP admin resend nor
 * the background run can send it. Only the save can clear it.
 */
import { test, expect, ADMIN_STATE } from '../fixtures';
import { SettingsPage } from '../pages/settings-page';
import { wp } from '../helpers/ssh';

const PENDING_OPTION = 'pixelflow_plugin_triggers_pending';
const VERSION_OPTION = 'pixelflow_plugin_triggers_version';

/** The options a save from the settings page writes. */
const SETTINGS_OPTIONS = ['pixelflow_general_options', 'pixelflow_debug_options'];

/** An option as JSON, or an empty string when it does not exist. */
function readOption(name: string): string {
  return wp(`option get ${name} --format=json`, { check: false });
}

/** Writes back what readOption() returned, deleting an option that did not exist. */
function writeOption(name: string, json: string): void {
  if (json === '') {
    wp(`option delete ${name}`, { check: false });
    return;
  }
  wp(`option update ${name} '${json.replace(/'/g, `'\\''`)}' --format=json`);
}

test.use({ storageState: ADMIN_STATE });

test('a settings save sends the report and PixelFlow confirms it', async ({ page }) => {
  const settings = new SettingsPage(page);
  const savedSettings = SETTINGS_OPTIONS.map((name) => ({ name, json: readOption(name) }));
  const savedPending = readOption(PENDING_OPTION);
  let confirmed = false;

  // Without credentials a save clears what is owed and sends nothing, so the test would prove nothing.
  const params = JSON.parse(readOption('pixelflow_script_params') || '{}');
  expect(Boolean(params.siteExternalId && params.apiKey), 'the test site is not connected').toBe(
    true
  );

  try {
    // Opened before the report is marked owed, so nothing the page does while loading counts.
    await settings.open();
    await settings.openWooTab();
    await settings.openAdvancedTab();
    const debugSwitch = page.locator('#woo-debug-enabled');
    await expect(debugSwitch).toBeVisible();
    const debugLogging = (await debugSwitch.getAttribute('aria-checked')) === 'true';

    writeOption(
      PENDING_OPTION,
      JSON.stringify({ report: true, clear: {}, retry_after: Math.floor(Date.now() / 1000) + 3600 })
    );

    // Any general setting will do; debug logging does not change what the report lists.
    await settings.setDebugLogging(!debugLogging);

    const pending = JSON.parse(readOption(PENDING_OPTION) || 'null');
    expect(pending, 'PixelFlow did not confirm the report').toMatchObject({
      report: false,
      retry_after: 0,
    });
    expect(Object.keys(pending.clear), 'an old Site is still owed an empty report').toHaveLength(0);

    const deployed = process.env.PF_PLUGIN_VERSION || wp('plugin get pixelflow --field=version');
    expect(wp(`option get ${VERSION_OPTION}`)).toBe(deployed);

    confirmed = true;
  } finally {
    for (const { name, json } of savedSettings) {
      if (readOption(name) !== json) writeOption(name, json);
    }
    // A confirmed send leaves nothing owed; after a failure the option goes back as it was.
    if (!confirmed) writeOption(PENDING_OPTION, savedPending);
  }
});
