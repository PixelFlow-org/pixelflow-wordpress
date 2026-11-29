/**
 * @fileoverview Tracking onboarding window on the settings page
 * @description A newly connected site with a pixel and "Activate PixelFlow" on is offered
 * WooCommerce and form tracking once, one pending step at a time. Home, the shared settings
 * provider, the toggle and the WordPress adapter are real; only the network (admin-ajax) and the
 * PixelFlow account hooks are stubbed. "The next visit" is a second render of Home over the
 * settings the first visit's saves would have left on the page.
 */
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { cleanup, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
  SAVED,
  activateSwitch,
  fetchMock,
  renderHome,
  requestsFor,
  stubServer,
} from '@/test/home-page';

const SETTINGS = vi.hoisted(() => {
  const generalOptions: Record<string, unknown> = {};
  const page = {
    general_options: generalOptions,
    script_code: '',
    nonce: 'nonce-test',
    ajax_url: 'https://example.test/wp-admin/admin-ajax.php',
    is_woocommerce_active: true,
    active_form_plugins: [] as { id: string; label: string }[],
  };
  // Inlined by PHP before the bundle, so it exists before any module of the app loads.
  (window as unknown as { pixelflowSettings: unknown }).pixelflowSettings = page;
  return { generalOptions, page };
});

// A signed-in owner whose site has a pixel. Constant references: Home's effects depend on them.
const ACCOUNT = vi.hoisted(() => ({
  user: { sites: [{ id: 1, external_id: 'site-1', currency: 'USD' }] },
  pixels: [{ id: 1 }] as unknown[],
  urlTriggers: [] as unknown[],
}));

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
    useUsersData: () => ({ getHashedApiKey: () => Promise.resolve('api-key') }),
    AuthScreen: nothing,
    NavPanel: nothing,
    PixelsModule: nothing,
    UrlTriggersModule: nothing,
    EventsModule: nothing,
  };
});

const WOO_TITLE = 'Track WooCommerce events?';
const FORMS_TITLE = 'Track form submissions?';
const WOO_WARNING =
  'If PixelFlow URL triggers already send these events, for example on the order-received page, remove them, or the events will be counted twice.';
const FORMS_WARNING =
  'If PixelFlow selector or thank-you-page triggers already track these forms, remove them, or submissions will be counted twice.';
const CF7 = { id: 'cf7', label: 'Contact Form 7' };
const WPFORMS = { id: 'wpforms', label: 'WPForms' };

/** The settings page a newly connected site opens: PixelFlow on, nothing answered yet. */
function seedNewSite(options: Record<string, unknown> = {}): void {
  for (const key of Object.keys(SETTINGS.generalOptions)) delete SETTINGS.generalOptions[key];
  Object.assign(SETTINGS.generalOptions, {
    enabled: 1,
    enabled_decided: 1,
    woo_enabled: 0,
    forms_enabled: 0,
    onboarding_woo_answered: 0,
    onboarding_forms_answered: 0,
    ...options,
  });
}

/** The general options of the last settings save. */
function lastSave(): Record<string, string> {
  const saves = requestsFor('pixelflow_save_settings');
  return saves[saves.length - 1];
}

beforeEach(() => {
  vi.stubGlobal('fetch', fetchMock);
  fetchMock.mockReset();
  seedNewSite();
  SETTINGS.page.is_woocommerce_active = true;
  SETTINGS.page.active_form_plugins = [CF7, WPFORMS];
  ACCOUNT.pixels = [{ id: 1 }];
  stubServer([SAVED]);
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe('tracking onboarding window', () => {
  it('should show the WooCommerce step and then the forms step, each with its warning', async () => {
    await renderHome();

    expect(await screen.findByRole('dialog', { name: WOO_TITLE })).toBeInTheDocument();
    expect(
      screen.getByText('Send add to cart, checkout and purchase events from your store.')
    ).toBeInTheDocument();
    expect(screen.getByText(WOO_WARNING)).toBeInTheDocument();
    expect(screen.queryByText(FORMS_TITLE)).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Skip' }));

    expect(await screen.findByRole('dialog', { name: FORMS_TITLE })).toBeInTheDocument();
    expect(
      screen.getByText(
        'Send submissions from Contact Form 7, WPForms as Meta events. Forms PixelFlow cannot map with confidence wait for your confirmation on the Form Settings tab.'
      )
    ).toBeInTheDocument();
    expect(screen.getByText(FORMS_WARNING)).toBeInTheDocument();
    expect(screen.queryByText(WOO_TITLE)).not.toBeInTheDocument();
  });

  it('should save tracking on and the answer together when Enable is pressed', async () => {
    await renderHome();

    await userEvent.click(await screen.findByRole('button', { name: 'Enable' }));

    await waitFor(() => expect(requestsFor('pixelflow_save_settings')).toHaveLength(1));
    expect(lastSave()).toMatchObject({
      'general_options[woo_enabled]': '1',
      'general_options[onboarding_woo_answered]': '1',
      'general_options[forms_enabled]': '0',
      'general_options[onboarding_forms_answered]': '0',
    });
  });

  it('should leave WooCommerce tracking on, forms off, and show only the forms step next visit', async () => {
    await renderHome();
    await userEvent.click(await screen.findByRole('button', { name: 'Enable' }));
    await screen.findByRole('dialog', { name: FORMS_TITLE });

    await userEvent.click(screen.getByRole('button', { name: 'Close' }));

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(requestsFor('pixelflow_save_settings')).toHaveLength(1);
    expect(lastSave()['general_options[forms_enabled]']).toBe('0');

    // The next visit: what the first visit's save stored.
    cleanup();
    seedNewSite({ woo_enabled: 1, onboarding_woo_answered: 1 });
    await renderHome();

    expect(await screen.findByRole('dialog', { name: FORMS_TITLE })).toBeInTheDocument();
    expect(screen.queryByText(WOO_TITLE)).not.toBeInTheDocument();
  });

  it('should save each answer alone, leave tracking off and close after the last Skip', async () => {
    await renderHome();

    await userEvent.click(await screen.findByRole('button', { name: 'Skip' }));
    await screen.findByRole('dialog', { name: FORMS_TITLE });
    await waitFor(() => expect(requestsFor('pixelflow_save_settings')).toHaveLength(1));
    expect(lastSave()).toMatchObject({
      'general_options[woo_enabled]': '0',
      'general_options[onboarding_woo_answered]': '1',
    });

    await userEvent.click(screen.getByRole('button', { name: 'Skip' }));

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    await waitFor(() => expect(requestsFor('pixelflow_save_settings')).toHaveLength(2));
    expect(lastSave()).toMatchObject({
      'general_options[forms_enabled]': '0',
      'general_options[woo_enabled]': '0',
      'general_options[onboarding_woo_answered]': '1',
      'general_options[onboarding_forms_answered]': '1',
    });
  });

  it('should not show the window on the next visit once both steps were answered', async () => {
    seedNewSite({ onboarding_woo_answered: 1, onboarding_forms_answered: 1 });

    await renderHome();

    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it.each([
    ['the close button', () => userEvent.click(screen.getByRole('button', { name: 'Close' }))],
    ['Escape', () => userEvent.keyboard('{Escape}')],
    ['a click outside', () => userEvent.click(screen.getByRole('dialog'))],
  ])('should close with %s without saving', async (_, close) => {
    await renderHome();
    await screen.findByRole('dialog', { name: WOO_TITLE });

    await close();

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(requestsFor('pixelflow_save_settings')).toHaveLength(0);
  });

  it('should keep the window open when the click lands inside it', async () => {
    await renderHome();
    await screen.findByRole('dialog', { name: WOO_TITLE });

    await userEvent.click(screen.getByText(WOO_WARNING));

    expect(screen.getByRole('dialog', { name: WOO_TITLE })).toBeInTheDocument();
  });

  it('should wait while PixelFlow is off and appear without a reload once it is turned on', async () => {
    seedNewSite({ enabled: 0, enabled_decided: 0 });
    await renderHome();
    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

    await userEvent.click(await screen.findByRole('button', { name: 'Activate PixelFlow' }));

    await waitFor(() => expect(activateSwitch()).toHaveAttribute('aria-checked', 'true'));
    expect(await screen.findByRole('dialog', { name: WOO_TITLE })).toBeInTheDocument();
  });

  it('should show only the WooCommerce step when no form plugin is active', async () => {
    SETTINGS.page.active_form_plugins = [];
    await renderHome();

    await userEvent.click(await screen.findByRole('button', { name: 'Skip' }));

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(screen.queryByText(FORMS_TITLE)).not.toBeInTheDocument();
  });

  it('should show only the WooCommerce step when form tracking is already on', async () => {
    seedNewSite({ forms_enabled: 1, onboarding_forms_answered: 1 });
    await renderHome();

    await userEvent.click(await screen.findByRole('button', { name: 'Skip' }));

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(screen.queryByText(FORMS_TITLE)).not.toBeInTheDocument();
  });

  it('should show only the forms step when WooCommerce is not active', async () => {
    SETTINGS.page.is_woocommerce_active = false;
    await renderHome();

    expect(await screen.findByRole('dialog', { name: FORMS_TITLE })).toBeInTheDocument();
    expect(screen.queryByText(WOO_TITLE)).not.toBeInTheDocument();
  });

  it('should show no window when neither WooCommerce nor a form plugin is active', async () => {
    SETTINGS.page.is_woocommerce_active = false;
    SETTINGS.page.active_form_plugins = [];

    await renderHome();

    await waitFor(() => expect(requestsFor('pixelflow_save_script_params')).toHaveLength(1));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('should show only the Start Setup window when the site has no pixel', async () => {
    ACCOUNT.pixels = [];

    await renderHome();

    expect(await screen.findByRole('dialog', { name: 'Start your Setup' })).toBeInTheDocument();
    expect(screen.queryByText(WOO_TITLE)).not.toBeInTheDocument();
    expect(screen.getAllByRole('dialog')).toHaveLength(1);
  });
});
