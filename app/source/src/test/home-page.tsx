/**
 * @fileoverview Shared support for tests that render the settings page (`Home`)
 * @description Stubs admin-ajax and renders Home inside the app's real providers. Each test
 * file keeps its own `vi.hoisted` page settings and `vi.mock` of `@pixelflow-org/plugin-features`
 * (both must be hoisted per file); everything else lives here.
 */
import { vi } from 'vitest';
import { render, screen } from '@testing-library/react';
import { configureStore } from '@reduxjs/toolkit';
import { Provider } from 'react-redux';
import { authApi } from '@pixelflow-org/plugin-core/dist';
import { ThemeProvider, TooltipProvider } from '@pixelflow-org/plugin-ui';
import type { PlatformAdapter } from '@pixelflow-org/plugin-core';

export const fetchMock = vi.fn();

/** A WordPress JSON envelope. */
export function envelope(body: unknown): { json: () => Promise<unknown> } {
  return { json: () => Promise.resolve(body) };
}

/** Fields of the FormData a request carried. */
export function fields(init: { body: FormData }): Record<string, string> {
  return Object.fromEntries(Array.from(init.body.entries()).map(([k, v]) => [k, String(v)]));
}

/** The requests made so far for one admin-ajax action. */
export function requestsFor(action: string): Record<string, string>[] {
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

/** One answer to a credentials save: the data PHP returns, or a refusal. */
export type ScriptParamsAnswer = Record<string, unknown> | 'refused';

/**
 * Stubs admin-ajax. `scriptParams` answers each credentials save in turn; once exhausted the
 * last answer repeats.
 */
export function stubServer(scriptParams: ScriptParamsAnswer[]): void {
  let saves = 0;
  fetchMock.mockImplementation((_url: string, init: { body: FormData }) => {
    const posted = fields(init);
    if (posted.action === 'pixelflow_save_script_params') {
      const data = scriptParams[Math.min(saves, scriptParams.length - 1)];
      saves += 1;
      return Promise.resolve(
        data === 'refused'
          ? envelope({ success: false, data: { message: 'Refused' } })
          : envelope({ success: true, data })
      );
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

export const SAVED = { message: 'Script parameters saved successfully' };
export const SAVED_AND_ACTIVATED = { ...SAVED, activated: true };

export const adapter = {
  getSiteId: () => Promise.resolve('site-1'),
  showNotification: vi.fn(),
} as unknown as PlatformAdapter;

/** Renders Home with the shared settings provider, the redux store and the UI providers. */
export async function renderHome(): Promise<void> {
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

export function activateSwitch(): HTMLElement {
  return screen.getByRole('switch', { name: 'Activate PixelFlow' });
}
