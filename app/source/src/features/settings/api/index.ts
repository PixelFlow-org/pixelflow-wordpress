/**
 * @fileoverview WordPress Settings API
 * @description RTK Query endpoints for managing PixelFlow settings via WordPress AJAX
 */

/** API */
import { authApi } from '@pixelflow-org/plugin-core/dist';

/** Adapters */
import { wordpressAdapter } from '@/adapters';

/** Utils */
import { getWordPressAjaxConfig } from '@/features/settings/utils/wordpress-config';

/** Types */
import type { FetchBaseQueryError } from '@reduxjs/toolkit/query';
import type {
  SettingsResponse,
  SaveSettingsRequest,
} from '@/features/settings/types/settings.types.ts';

// Extract WordPress AJAX config once at module load
const { nonce, ajaxUrl } = getWordPressAjaxConfig();

/**
 * WordPress settings API endpoints
 * @description Injects settings-related endpoints into the base PixelFlow API
 */
const wordpressSettingsApi = authApi.injectEndpoints({
  endpoints: (builder) => ({
    /**
     * Get all plugin settings
     * @description Fetches current settings from WordPress backend
     */
    getSettings: builder.query<SettingsResponse, void>({
      queryFn: async () => {
        try {
          const formData = new FormData();
          formData.append('action', 'pixelflow_get_settings');
          formData.append('nonce', nonce);

          const response = await fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
          });

          const data = await response.json();

          if (data.success) {
            return { data: data.data as SettingsResponse };
          }
          return {
            error: {
              status: 'CUSTOM_ERROR',
              error: data.data?.message || 'Failed to load settings',
            } as FetchBaseQueryError,
          };
        } catch {
          return {
            error: {
              status: 'FETCH_ERROR',
              error: 'Network error while loading settings',
            } as FetchBaseQueryError,
          };
        }
      },
    }),

    /**
     * Save plugin settings
     * @description Persists settings changes to WordPress database with server-side validation
     */
    saveSettings: builder.mutation<SettingsResponse, SaveSettingsRequest>({
      queryFn: async ({ generalOptions }) => {
        try {
          const formData = new FormData();
          formData.append('action', 'pixelflow_save_settings');
          formData.append('nonce', nonce);

          Object.entries(generalOptions).forEach(([key, value]) => {
            if (
              (key === 'excluded_user_roles' || key === 'woo_excluded_skus') &&
              Array.isArray(value)
            ) {
              // Send array as comma-separated string
              formData.append(`general_options[${key}]`, value.join(','));
            } else {
              formData.append(`general_options[${key}]`, String(value));
            }
          });

          const response = await fetch(ajaxUrl, {
            method: 'POST',
            body: formData,
          });

          const data = await response.json();

          if (data.success) {
            return { data: data.data as SettingsResponse };
          }
          return {
            error: {
              status: 'CUSTOM_ERROR',
              error: data.data?.message || 'Failed to save settings',
            } as FetchBaseQueryError,
          };
        } catch {
          return {
            error: {
              status: 'FETCH_ERROR',
              error: 'Network error while saving settings',
            } as FetchBaseQueryError,
          };
        }
      },
    }),

    /**
     * Save tracking script parameters
     * @description Persists tracking script parameters to WordPress database via adapter
     * PHP will generate the script from these params when needed
     */
    saveScriptCode: builder.mutation<
      { message: string; activated: boolean },
      {
        siteExternalId: string;
        apiKey: string;
        apiEndpoint: string;
        cdnUrl: string;
      }
    >({
      queryFn: async (params) => {
        try {
          // Save params only - PHP generates script from params
          const { activated } = await wordpressAdapter.saveParams(
            params.siteExternalId,
            params.apiKey,
            params.apiEndpoint,
            params.cdnUrl
          );
          return { data: { message: 'Script parameters saved successfully', activated } };
        } catch (error) {
          return {
            error: {
              status: 'FETCH_ERROR',
              error: error instanceof Error ? error.message : 'Failed to save script parameters',
            } as FetchBaseQueryError,
          };
        }
      },
    }),

    /**
     * Clear WooCommerce debug log file
     * @description Deletes the debug log file server-side; no parameters are accepted
     */
    clearDebugLog: builder.mutation<{ message: string }, void>({
      queryFn: async () => {
        try {
          const formData = new FormData();
          formData.append('action', 'pixelflow_clear_debug_log');
          formData.append('nonce', nonce);

          const response = await fetch(ajaxUrl, { method: 'POST', body: formData });
          const data = await response.json();

          if (data.success) {
            return { data: data.data as { message: string } };
          }
          return {
            error: {
              status: 'CUSTOM_ERROR',
              error: data.data?.message || 'Failed to clear log file',
            } as FetchBaseQueryError,
          };
        } catch {
          return {
            error: {
              status: 'FETCH_ERROR',
              error: 'Network error while clearing log file',
            } as FetchBaseQueryError,
          };
        }
      },
    }),

    /**
     * Remove tracking script code
     * @description Deletes the stored tracking script from WordPress database via adapter
     */
    removeScriptCode: builder.mutation<{ message: string }, void>({
      queryFn: async () => {
        try {
          await wordpressAdapter.removeScript();
          return { data: { message: 'Script removed successfully' } };
        } catch (error) {
          return {
            error: {
              status: 'FETCH_ERROR',
              error: error instanceof Error ? error.message : 'Failed to remove script code',
            } as FetchBaseQueryError,
          };
        }
      },
    }),

    getDebugLog: builder.query<{ content: string; message?: string }, void>({
      queryFn: async () => {
        try {
          const formData = new FormData();
          formData.append('action', 'pixelflow_get_debug_log');
          formData.append('nonce', nonce);

          const response = await fetch(ajaxUrl, { method: 'POST', body: formData });
          const data = await response.json();

          if (data.success) {
            return { data: data.data as { content: string; message?: string } };
          }
          return {
            error: {
              status: 'CUSTOM_ERROR',
              error: data.data?.message || 'Failed to fetch log file',
            } as FetchBaseQueryError,
          };
        } catch (error) {
          return {
            error: {
              status: 'FETCH_ERROR',
              error:
                error instanceof Error ? error.message : 'Network error while fetching log file',
            } as FetchBaseQueryError,
          };
        }
      },
    }),
  }),
  overrideExisting: false,
});

export const {
  useSaveSettingsMutation,
  useSaveScriptCodeMutation,
  useRemoveScriptCodeMutation,
  useClearDebugLogMutation,
  useLazyGetDebugLogQuery,
} = wordpressSettingsApi;
