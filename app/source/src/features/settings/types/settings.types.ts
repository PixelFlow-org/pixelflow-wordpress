// General plugin options (enabled/disabled toggles)
export interface PixelFlowGeneralOptions {
  enabled: number;
  enabled_decided: number; // 1 once "Activate PixelFlow" was decided, by the owner or the first connection
  woo_enabled: number;
  woo_disable_add_to_cart: number; // Disable Add to Cart event for all products
  woo_disable_initiate_checkout: number; // Disable Initiate Checkout event for all products
  woo_disable_purchase: number; // Disable Purchase event for all products
  woo_disable_add_to_cart_freebies: number; // Disable Add to Cart event tracking for free products
  woo_disable_initiate_checkout_freebies: number; // Disable Initiate Checkout event tracking for free products
  woo_disable_purchase_freebies: number; // Disable Purchase event tracking for free products
  woo_purchase_first_only: number; // Send Purchase only for a customer's first paid order
  woo_purchase_first_only_lookback: string; // 'all' | 'days'
  woo_purchase_first_only_days: number | string; // Window in days when lookback is 'days'; a digit string when too large for a number
  woo_purchase_first_only_ignore_free: number; // Earlier orders with nothing paid do not count
  excluded_user_roles: string[]; // Array of role keys to exclude from script injection
  woo_excluded_skus: string[]; // Array of product SKUs to exclude from all WooCommerce event tracking
  woo_product_id_format: string; // 'product_id' | 'prefixed' | 'sku' | 'legacy' | 'off'
  remove_on_uninstall: number; // Remove all plugin settings when plugin is uninstalled
  woo_debug_enabled: number; // Log WooCommerce event data to a debug file
  forms_enabled: number; // Send form submissions as Meta events
  forms_debug_enabled: number; // Log form event outcomes to the debug file
  onboarding_woo_answered: number; // 1 once the onboarding window's WooCommerce step was answered
  onboarding_forms_answered: number; // 1 once the onboarding window's forms step was answered
}

// A supported form plugin that is active on the site
export interface ActiveFormPlugin {
  id: string;
  label: string;
}

// User role structure parsed from WordPress
export interface UserRole {
  key: string; // 'administrator', 'editor', etc.
  label: string; // 'Administrator', 'Editor', etc.
}

export interface PixelFlowSettings {
  general_options: PixelFlowGeneralOptions;
  script_code: string; // Managed separately via ajax_save_script_code
  nonce: string;
  ajax_url: string;
  is_woocommerce_active: boolean;
  active_form_plugins?: ActiveFormPlugin[]; // Empty when no supported form plugin is active
  woo_debug_log_url?: string;
  /** PixelFlow service addresses of the installed build, from includes/config.php */
  config?: ServiceConfig;
}

export interface ServiceConfig {
  apiBaseUrl: string;
  uiBaseUrl: string;
  cdnUrl: string;
}

// RTK Query types
export interface SettingsResponse {
  general_options: PixelFlowGeneralOptions;
  script_code: string;
  is_woocommerce_active: boolean;
}

export interface SaveSettingsRequest {
  generalOptions: PixelFlowGeneralOptions;
}

declare global {
  interface Window {
    pixelflowSettings?: PixelFlowSettings;
  }
}
