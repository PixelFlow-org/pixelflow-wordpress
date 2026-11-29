/**
 * @fileoverview "Not active" warning and "Regenerate script" on the settings page
 * @description The warning appears once the page's first automatic credentials save has ended
 * (stored, failed, no API key, site not found) and never before, so a site that activates itself
 * never flashes it. "Regenerate script" stores the credentials again and, when a prerequisite is
 * missing, sends nothing. Home, the shared settings provider, the toggle, the credentials
 * mutation and the WordPress adapter are real; only the network (admin-ajax) and the PixelFlow
 * account hooks are stubbed.
 */
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
  SAVED,
  SAVED_AND_ACTIVATED,
  activateSwitch,
  adapter,
  fetchMock,
  renderHome,
  requestsFor,
  stubServer,
} from '@/test/home-page';

const SETTINGS = vi.hoisted(() => {
  const generalOptions: Record<string, unknown> = {};
  // Inlined by PHP before the bundle, so it exists before any module of the app loads.
  (window as unknown as { pixelflowSettings: unknown }).pixelflowSettings = {
    general_options: generalOptions,
    script_code: '',
    nonce: 'nonce-test',
    ajax_url: 'https://example.test/wp-admin/admin-ajax.php',
    is_woocommerce_active: true,
  };
  return { generalOptions };
});

// What the PixelFlow account hooks answer. Tests change the fields; the references each render
// sees stay constant, because Home's effects depend on them.
const ACCOUNT = vi.hoisted(() => {
  const connected = { sites: [{ id: 1, external_id: 'site-1', currency: 'USD' }] };
  return {
    connected,
    elsewhere: { sites: [{ id: 2, external_id: 'another-site', currency: 'USD' }] },
    user: connected as { sites: unknown[] } | null,
    pixels: [{ id: 1 }] as unknown[],
    urlTriggers: [] as unknown[],
    apiKey: 'api-key',
    // The first automatic attempt waits here, so a test can look at the page while it is running.
    gate: Promise.resolve(),
  };
});

vi.mock('@pixelflow-org/plugin-features', () => {
  const nothing = () => null;
  return {
    DEFAULT_NAV_PANEL_CONFIG: { tabs: [] },
    useAuth: () => ({
      user: ACCOUNT.user,
      handleAuthSuccess: vi.fn(),
      handleLogout: vi.fn(),
      checkExistingAuth: vi.fn(),
    }),
    usePixelsData: () => ({ pixels: ACCOUNT.pixels, arePixelsLoading: false }),
    useUrlTriggersData: () => ({ urlTriggers: ACCOUNT.urlTriggers, eventTypes: [] }),
    useEventsData: () => ({ events: [], areEventsLoading: false, refreshEvents: vi.fn() }),
    useUsersData: () => ({
      getHashedApiKey: () => ACCOUNT.gate.then(() => ACCOUNT.apiKey),
    }),
    AuthScreen: nothing,
    NavPanel: nothing,
    PixelsModule: nothing,
    UrlTriggersModule: nothing,
    EventsModule: nothing,
  };
});

const WARNING = 'PixelFlow is not active — your site is not sending any events';

/** Whether the warning text was ever added to the page, even for one render. */
let warningEverRendered = false;
let observer: MutationObserver;

/** Holds the first automatic attempt until the returned function is called. */
function holdAutomaticAttempt(): () => void {
  let release: () => void = () => undefined;
  ACCOUNT.gate = new Promise<void>((resolve) => {
    release = resolve;
  });
  return release;
}

beforeEach(() => {
  vi.stubGlobal('fetch', fetchMock);
  fetchMock.mockReset();
  vi.mocked(adapter.showNotification).mockReset();
  // A connected owner with a pixel and "Activate PixelFlow" off.
  for (const key of Object.keys(SETTINGS.generalOptions)) delete SETTINGS.generalOptions[key];
  Object.assign(SETTINGS.generalOptions, { enabled: 0, enabled_decided: 0, woo_enabled: 0 });
  ACCOUNT.user = ACCOUNT.connected;
  ACCOUNT.pixels = [{ id: 1 }];
  ACCOUNT.apiKey = 'api-key';
  ACCOUNT.gate = Promise.resolve();
  warningEverRendered = false;
  observer = new MutationObserver((records) => {
    for (const record of records) {
      record.addedNodes.forEach((node) => {
        if (node.textContent?.includes(WARNING)) warningEverRendered = true;
      });
    }
  });
  observer.observe(document.body, { childList: true, subtree: true });
});

afterEach(() => {
  observer.disconnect();
  vi.unstubAllGlobals();
});

describe('"not active" warning on the settings page', () => {
  it('should show no warning when the owner is not connected', async () => {
    ACCOUNT.user = null;
    stubServer([SAVED]);

    await renderHome();

    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'false'));
    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();
    expect(warningEverRendered).toBe(false);
  });

  it('should show no warning when the site has no pixel, even once the attempt has ended', async () => {
    // The site is not in the owner's account, which ends the attempt; no pixel still blocks it.
    ACCOUNT.user = ACCOUNT.elsewhere;
    ACCOUNT.pixels = [];
    stubServer([SAVED]);

    await renderHome();

    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'false'));
    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();
    expect(warningEverRendered).toBe(false);
  });

  it('should never render the warning while the first automatic save activates the site', async () => {
    const release = holdAutomaticAttempt();
    stubServer([SAVED_AND_ACTIVATED]);
    await renderHome();
    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();

    release();

    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'true'));
    expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1);
    expect(warningEverRendered).toBe(false);
  });

  it('should show the warning after the first automatic save stored the credentials without activating', async () => {
    stubServer([SAVED]);

    await renderHome();

    expect(await screen.findByText(WARNING, { exact: false })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Activate PixelFlow' })).toBeInTheDocument();
  });

  it('should show the warning only once the first automatic save has failed', async () => {
    const release = holdAutomaticAttempt();
    stubServer(['refused']);
    await renderHome();
    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();

    release();

    expect(await screen.findByText(WARNING, { exact: false })).toBeInTheDocument();
  });

  it('should show the warning only once the attempt found no API key', async () => {
    ACCOUNT.apiKey = '';
    const release = holdAutomaticAttempt();
    stubServer([SAVED]);
    await renderHome();
    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();

    release();

    expect(await screen.findByText(WARNING, { exact: false })).toBeInTheDocument();
    expect(requestsFor('pixelflow_save_script_params')).toHaveLength(0);
  });

  it('should show the warning when the site is not in the owner account', async () => {
    ACCOUNT.user = ACCOUNT.elsewhere;
    stubServer([SAVED]);

    await renderHome();

    expect(await screen.findByText(WARNING, { exact: false })).toBeInTheDocument();
    expect(requestsFor('pixelflow_save_script_params')).toHaveLength(0);
  });

  it('should turn Activate PixelFlow on and drop the warning when its button is pressed', async () => {
    stubServer([SAVED]);
    await renderHome();

    await userEvent.click(await screen.findByRole('button', { name: 'Activate PixelFlow' }));

    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'true'));
    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();
    const [saved] = requestsFor('pixelflow_save_settings');
    expect(saved['general_options[enabled]']).toBe('1');
    expect(saved['general_options[enabled_decided]']).toBe('1');
  });
});

describe('"Regenerate script" on the settings page', () => {
  it('should store the credentials again without removing them first and report success', async () => {
    SETTINGS.generalOptions.enabled = 1;
    stubServer([SAVED]);
    await renderHome();
    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1));

    await userEvent.click(screen.getByRole('button', { name: 'Regenerate script' }));

    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(2));
    await waitFor(() =>
      expect(adapter.showNotification).toHaveBeenCalledWith(
        'Tracking script regenerated successfully',
        'success'
      )
    );
    expect(requestsFor('pixelflow_remove_script_params')).toHaveLength(0);
  });

  it('should ask for a pixel and send no request when the site has no pixel', async () => {
    SETTINGS.generalOptions.enabled = 1;
    ACCOUNT.pixels = [];
    stubServer([SAVED]);
    await renderHome();

    await userEvent.click(screen.getByRole('button', { name: 'Regenerate script' }));

    expect(
      await screen.findByText('Add at least one pixel before generating script')
    ).toBeInTheDocument();
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('should report the missing API key and send no request', async () => {
    SETTINGS.generalOptions.enabled = 1;
    ACCOUNT.apiKey = '';
    stubServer([SAVED]);
    await renderHome();
    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'true'));

    await userEvent.click(screen.getByRole('button', { name: 'Regenerate script' }));

    expect(
      await screen.findByText('API key is missing. Please contact support.')
    ).toBeInTheDocument();
    expect(fetchMock).not.toHaveBeenCalled();
  });
});
