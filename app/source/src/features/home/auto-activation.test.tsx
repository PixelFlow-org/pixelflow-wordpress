/**
 * @fileoverview Automatic activation on the settings page
 * @description The server turns "Activate PixelFlow" on while it stores the credentials for the
 * first time and says so in its response. The page mirrors that in its settings copy without a
 * reload, and later saves carry it. Home, the shared settings provider, the toggle, the
 * credentials mutation and the WordPress adapter are real; only the network (admin-ajax) and
 * the PixelFlow account hooks are stubbed.
 */
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
  SAVED,
  SAVED_AND_ACTIVATED,
  activateSwitch,
  fetchMock,
  fields,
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

  it('should mirror an activation that "Regenerate script" returns', async () => {
    stubServer([SAVED, SAVED_AND_ACTIVATED]);
    await renderHome();
    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1));
    expect(activateSwitch()).toHaveAttribute('aria-checked', 'false');

    await userEvent.click(screen.getByRole('button', { name: /Regenerate script/ }));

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
