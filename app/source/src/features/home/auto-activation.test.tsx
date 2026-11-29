/**
 * @fileoverview Automatic activation on the settings page
 * @description The server turns "Activate PixelFlow" on while it stores the credentials for the
 * first time and says so in its response. The page mirrors that in its settings copy without a
 * reload, and later saves carry it. Home, the shared settings provider, the toggle, the
 * credentials mutation and the WordPress adapter are real; only the network (admin-ajax) and
 * the PixelFlow account hooks are stubbed.
 */
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { configureStore } from '@reduxjs/toolkit';
import { Provider } from 'react-redux';
import { authApi } from '@pixelflow-org/plugin-core/dist';
import { ThemeProvider, TooltipProvider } from '@pixelflow-org/plugin-ui';
import type { PlatformAdapter } from '@pixelflow-org/plugin-core';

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

// A signed-in owner whose site has a pixel. Constant references: Home's effect depends on them.
const ACCOUNT = vi.hoisted(() => ({
  user: { sites: [{ id: 1, external_id: 'site-1', currency: 'USD' }] },
  pixels: [{ id: 1 }],
  urlTriggers: [] as unknown[],
  getHashedApiKey: () => Promise.resolve('api-key'),
}));

// The package cannot be imported under vitest (directory import in its ESM build), so it is
// replaced whole: the account hooks answer for a signed-in owner, the panels render nothing.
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
    useUsersData: () => ({ getHashedApiKey: ACCOUNT.getHashedApiKey }),
    AuthScreen: nothing,
    NavPanel: nothing,
    PixelsModule: nothing,
    UrlTriggersModule: nothing,
    EventsModule: nothing,
  };
});

const fetchMock = vi.fn();

/** A WordPress JSON envelope. */
function envelope(body: unknown): { json: () => Promise<unknown> } {
  return { json: () => Promise.resolve(body) };
}

/** Fields of the FormData a request carried. */
function fields(init: { body: FormData }): Record<string, string> {
  return Object.fromEntries(Array.from(init.body.entries()).map(([k, v]) => [k, String(v)]));
}

/** The requests made so far for one admin-ajax action. */
function requestsFor(action: string): Record<string, string>[] {
  return fetchMock.mock.calls
    .map(([, init]) => fields(init))
    .filter((posted) => posted.action === action);
}

/** What PHP echoes back from a settings save: the posted general options, typed. */
function echoedGeneralOptions(posted: Record<string, string>): Record<string, unknown> {
  const options: Record<string, unknown> = {};
  for (const [key, value] of Object.entries(posted)) {
    const match = /^general_options\[(.+)\]$/.exec(key);
    if (!match) continue;
    const name = match[1];
    if (name === 'excluded_user_roles' || name === 'woo_excluded_skus') {
      options[name] = value.split(',').filter(Boolean);
    } else {
      options[name] = /^\d+$/.test(value) ? Number(value) : value;
    }
  }
  return options;
}

/**
 * Stubs admin-ajax. `scriptParams` answers each credentials save in turn; once exhausted the
 * last answer repeats.
 */
function stubServer(scriptParams: Record<string, unknown>[]): void {
  let saves = 0;
  fetchMock.mockImplementation((_url: string, init: { body: FormData }) => {
    const posted = fields(init);
    if (posted.action === 'pixelflow_save_script_params') {
      const data = scriptParams[Math.min(saves, scriptParams.length - 1)];
      saves += 1;
      return Promise.resolve(envelope({ success: true, data }));
    }
    if (posted.action === 'pixelflow_remove_script_params') {
      return Promise.resolve(envelope({ success: true, data: { message: 'Removed' } }));
    }
    if (posted.action === 'pixelflow_save_settings') {
      return Promise.resolve(
        envelope({ success: true, data: { general_options: echoedGeneralOptions(posted) } })
      );
    }
    return Promise.resolve(envelope({ success: false, data: { message: 'unexpected' } }));
  });
}

const SAVED = { message: 'Script parameters saved successfully' };
const SAVED_AND_ACTIVATED = { ...SAVED, activated: true };

const adapter = {
  getSiteId: () => Promise.resolve('site-1'),
  showNotification: vi.fn(),
} as unknown as PlatformAdapter;

async function renderHome(): Promise<void> {
  const [{ default: Home }, { SettingsProvider }] = await Promise.all([
    import('@/features/home'),
    import('@/features/settings'),
  ]);
  const store = configureStore({
    reducer: { [authApi.reducerPath]: authApi.reducer },
    middleware: (getDefault) => getDefault().concat(authApi.middleware),
  });
  render(
    <Provider store={store}>
      <ThemeProvider themeDetector={() => 'light'} onThemeChange={() => () => undefined}>
        <TooltipProvider>
          <SettingsProvider>
            <Home adapter={adapter} />
          </SettingsProvider>
        </TooltipProvider>
      </ThemeProvider>
    </Provider>
  );
}

function activateSwitch(): HTMLElement {
  return screen.getByRole('switch', { name: 'Activate PixelFlow' });
}

beforeEach(() => {
  vi.stubGlobal('fetch', fetchMock);
  fetchMock.mockReset();
  // A fresh site: nothing decided yet.
  for (const key of Object.keys(SETTINGS.generalOptions)) delete SETTINGS.generalOptions[key];
  Object.assign(SETTINGS.generalOptions, { enabled: 0, enabled_decided: 0, woo_enabled: 0 });
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe('automatic activation on first connection', () => {
  it('should show the toggle on without a reload when the credentials save activated it', async () => {
    stubServer([SAVED_AND_ACTIVATED]);

    await renderHome();

    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'true'));
    expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1);
  });

  it('should keep the toggle off when the credentials save did not activate it', async () => {
    stubServer([SAVED]);

    await renderHome();

    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1));
    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'false'));
    expect(requestsFor('pixelflow_save_settings')).toHaveLength(0);
  });

  it('should send enabled and enabled_decided as 1 in a later save of another setting', async () => {
    stubServer([SAVED_AND_ACTIVATED]);
    await renderHome();
    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'true'));

    await userEvent.click(
      screen.getByRole('switch', { name: /Track WooCommerce eCommerce Events/ })
    );

    await waitFor(() => expect(requestsFor('pixelflow_save_settings')).toHaveLength(1));
    const [saved] = requestsFor('pixelflow_save_settings');
    expect(saved['general_options[woo_enabled]']).toBe('1');
    expect(saved['general_options[enabled]']).toBe('1');
    expect(saved['general_options[enabled_decided]']).toBe('1');
    expect(activateSwitch()).toHaveAttribute('aria-checked', 'true');
  });

  it('should mirror an activation that "Save Changes & Update Script" returns', async () => {
    stubServer([SAVED, SAVED_AND_ACTIVATED]);
    await renderHome();
    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1));
    expect(activateSwitch()).toHaveAttribute('aria-checked', 'false');

    await userEvent.click(screen.getByRole('button', { name: /Update Script|Insert Script/ }));

    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'true'));
    expect(requestsFor('pixelflow_save_script_params')).toHaveLength(2);
  });

  it('should keep an unsaved edit made while the credentials were being saved', async () => {
    let answer: (value: unknown) => void = () => undefined;
    const pending = new Promise((resolve) => {
      answer = resolve;
    });
    stubServer([SAVED_AND_ACTIVATED]);
    const base = fetchMock.getMockImplementation()!;
    fetchMock.mockImplementation((url: string, init: { body: FormData }) =>
      fields(init).action === 'pixelflow_save_script_params'
        ? pending.then(() => base(url, init))
        : base(url, init)
    );
    await renderHome();
    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1));

    // The owner edits another setting while the credentials request is still in flight.
    await userEvent.click(
      screen.getByRole('switch', { name: /Track WooCommerce eCommerce Events/ })
    );
    await waitFor(() => expect(requestsFor('pixelflow_save_settings')).toHaveLength(1));
    answer(undefined);

    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'true'));
    expect(
      screen.getByRole('switch', { name: /Track WooCommerce eCommerce Events/ })
    ).toHaveAttribute('aria-checked', 'true');
  });
});
