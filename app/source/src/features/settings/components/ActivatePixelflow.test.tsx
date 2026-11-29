/**
 * @fileoverview "Activate PixelFlow" toggle, the "not active" warning and "Regenerate script"
 * @description Flipping the toggle is the owner's decision: the save it sends carries
 * `enabled_decided = 1` together with the new `enabled`, whichever way it goes. The warning's
 * button is the same decision. The shared settings provider, the toggle and the save mutation
 * are real; only admin-ajax is stubbed.
 */
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { configureStore } from '@reduxjs/toolkit';
import { Provider } from 'react-redux';
import { authApi } from '@pixelflow-org/plugin-core/dist';
import { TooltipProvider } from '@pixelflow-org/plugin-ui';
import type { User } from '@pixelflow-org/plugin-core';

const SETTINGS = vi.hoisted(() => {
  const generalOptions: Record<string, unknown> = {};
  const pageSettings = {
    general_options: generalOptions,
    script_code: '',
    nonce: 'nonce-test',
    ajax_url: 'https://example.test/wp-admin/admin-ajax.php',
    is_woocommerce_active: false,
  };
  // Inlined by PHP before the bundle, so it exists before any module of the app loads.
  (window as unknown as { pixelflowSettings: unknown }).pixelflowSettings = pageSettings;
  return { generalOptions, pageSettings };
});

const fetchMock = vi.fn();

/** Fields of the FormData the last request carried. */
function lastPosted(): Record<string, string> {
  const init = fetchMock.mock.calls[fetchMock.mock.calls.length - 1][1] as { body: FormData };
  return Object.fromEntries(Array.from(init.body.entries()).map(([k, v]) => [k, String(v)]));
}

/** PHP answers a settings save with the stored general options. */
function answerWithStoredOptions(): void {
  fetchMock.mockImplementation((_url: string, init: { body: FormData }) => {
    const options: Record<string, unknown> = {};
    for (const [key, value] of init.body.entries()) {
      const match = /^general_options\[(.+)\]$/.exec(key);
      if (match) options[match[1]] = /^\d+$/.test(String(value)) ? Number(value) : String(value);
    }
    return Promise.resolve({
      json: () => Promise.resolve({ success: true, data: { general_options: options } }),
    });
  });
}

interface RenderOptions {
  user?: User | null;
  showNotActiveWarning?: boolean;
  onRegenerateScript?: () => void;
}

const OWNER = { sites: [] } as unknown as User;
const WARNING = 'PixelFlow is not active — your site is not sending any events';

async function renderToggle(options: RenderOptions = {}): Promise<HTMLElement> {
  const [{ ActivatePixelflow }, { SettingsProvider }] = await Promise.all([
    import('@/features/settings/components/ActivatePixelflow'),
    import('@/features/settings'),
  ]);
  const store = configureStore({
    reducer: { [authApi.reducerPath]: authApi.reducer },
    middleware: (getDefault) => getDefault().concat(authApi.middleware),
  });
  render(
    <Provider store={store}>
      <TooltipProvider>
        <SettingsProvider>
          <ActivatePixelflow
            onRegenerateScript={options.onRegenerateScript ?? vi.fn()}
            user={options.user ?? null}
            showNotActiveWarning={options.showNotActiveWarning ?? false}
          />
        </SettingsProvider>
      </TooltipProvider>
    </Provider>
  );
  return screen.getByRole('switch', { name: 'Activate PixelFlow' });
}

function seed(options: Record<string, unknown>): void {
  for (const key of Object.keys(SETTINGS.generalOptions)) delete SETTINGS.generalOptions[key];
  Object.assign(SETTINGS.generalOptions, options);
}

beforeEach(() => {
  vi.stubGlobal('fetch', fetchMock);
  fetchMock.mockReset();
  answerWithStoredOptions();
  SETTINGS.pageSettings.script_code = '';
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe('ActivatePixelflow toggle', () => {
  it('should send enabled 1 and enabled_decided 1 when the owner turns it on', async () => {
    seed({ enabled: 0, enabled_decided: 0 });
    const toggle = await renderToggle();

    await userEvent.click(toggle);

    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
    expect(lastPosted()).toMatchObject({
      action: 'pixelflow_save_settings',
      'general_options[enabled]': '1',
      'general_options[enabled_decided]': '1',
    });
    await waitFor(() => expect(toggle).toHaveAttribute('aria-checked', 'true'));
  });

  it('should send enabled 0 and enabled_decided 1 when the owner turns it off', async () => {
    seed({ enabled: 1, enabled_decided: 1 });
    const toggle = await renderToggle();

    await userEvent.click(toggle);

    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
    expect(lastPosted()).toMatchObject({
      'general_options[enabled]': '0',
      'general_options[enabled_decided]': '1',
    });
    await waitFor(() => expect(toggle).toHaveAttribute('aria-checked', 'false'));
  });

  it('should send enabled_decided 1 even when the page copy did not have it yet', async () => {
    // A page loaded before the decision carries no enabled_decided at all.
    seed({ enabled: 1 });
    const toggle = await renderToggle();

    await userEvent.click(toggle);

    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
    expect(lastPosted()['general_options[enabled_decided]']).toBe('1');
  });
});

describe('"not active" warning', () => {
  it('should show the warning and its button when the page allows it and the toggle is off', async () => {
    seed({ enabled: 0, enabled_decided: 0 });
    await renderToggle({ showNotActiveWarning: true });

    expect(screen.getByText(WARNING, { exact: false })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Activate PixelFlow' })).toBeInTheDocument();
  });

  it('should turn Activate PixelFlow on as the owner decision and drop the warning without a reload', async () => {
    seed({ enabled: 0, enabled_decided: 0 });
    const toggle = await renderToggle({ showNotActiveWarning: true });

    await userEvent.click(screen.getByRole('button', { name: 'Activate PixelFlow' }));

    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));
    expect(lastPosted()).toMatchObject({
      action: 'pixelflow_save_settings',
      'general_options[enabled]': '1',
      'general_options[enabled_decided]': '1',
    });
    await waitFor(() => expect(toggle).toHaveAttribute('aria-checked', 'true'));
    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Activate PixelFlow' })).not.toBeInTheDocument();
  });

  it('should show no warning when Activate PixelFlow is on', async () => {
    seed({ enabled: 1, enabled_decided: 1 });
    await renderToggle({ showNotActiveWarning: true });

    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();
  });

  it('should show no warning when the page does not allow it', async () => {
    seed({ enabled: 0, enabled_decided: 0 });
    await renderToggle({ showNotActiveWarning: false });

    expect(screen.queryByText(WARNING, { exact: false })).not.toBeInTheDocument();
  });
});

describe('Regenerate script button', () => {
  it('should read Regenerate script whether or not a script is stored', async () => {
    seed({ enabled: 1, enabled_decided: 1 });
    SETTINGS.pageSettings.script_code = '<script>stored</script>';
    await renderToggle({ user: OWNER });

    expect(screen.getByRole('button', { name: 'Regenerate script' })).toBeInTheDocument();
  });

  it('should read Regenerate script when no script is stored', async () => {
    seed({ enabled: 1, enabled_decided: 1 });
    await renderToggle({ user: OWNER });

    expect(screen.getByRole('button', { name: 'Regenerate script' })).toBeInTheDocument();
  });

  it('should read Regenerating… and be disabled while it runs, then go back', async () => {
    seed({ enabled: 1, enabled_decided: 1 });
    let finish: () => void = () => undefined;
    const onRegenerateScript = vi.fn(
      () =>
        new Promise<void>((resolve) => {
          finish = resolve;
        })
    );
    await renderToggle({ user: OWNER, onRegenerateScript });

    await userEvent.click(screen.getByRole('button', { name: 'Regenerate script' }));

    const running = await screen.findByRole('button', { name: 'Regenerating…' });
    expect(running).toBeDisabled();
    finish();
    expect(await screen.findByRole('button', { name: 'Regenerate script' })).toBeEnabled();
  });

  it('should not offer Regenerate script to a visitor who is not connected', async () => {
    seed({ enabled: 1, enabled_decided: 1 });
    await renderToggle({ user: null });

    expect(screen.queryByRole('button', { name: /Regenerate script/ })).not.toBeInTheDocument();
  });
});
