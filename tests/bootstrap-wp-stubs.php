<?php
/**
 * Minimal WordPress/WooCommerce function stubs for standalone `php` execution
 * of the PixelFlow_WooCommerce_Cart_Hooks repro test (T-001).
 *
 * This project has no PHPUnit/composer setup, so this is a lightweight,
 * dependency-free stand-in for wp-load.php: it defines just enough of the
 * WordPress hook system and the handful of core functions that
 * includes/helpers.php and includes/woo/hooks/class-woocommerce-hooks.php
 * touch on the code paths exercised by this test.
 *
 * Not a general-purpose WP test harness — only extend it if a future test
 * in this directory needs another stub.
 */

if ( ! defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

// No service configuration unless a test opts in with its own PIXELFLOW_CONFIG_FILE, and never
// the includes/config.php a build writes into the working tree.
if ( ! defined('PIXELFLOW_CONFIG_FILE')) {
    define('PIXELFLOW_CONFIG_FILE', __DIR__ . '/fixtures/no-such-config.php');
}

// ---------------------------------------------------------------------
// Minimal action hook system (mirrors wp-includes/class-wp-hook.php just
// enough to reproduce the same call-boundary behavior: do_action() slices
// the passed args down to the callback's registered $accepted_args and
// invokes it with call_user_func_array(), which is exactly where PHP's
// argument-type enforcement fires for a strictly-typed callback param).
// ---------------------------------------------------------------------
$GLOBALS['__pf_test_actions'] = [];

function add_action($hook, $callback, $priority = 10, $accepted_args = 1)
{
    $GLOBALS['__pf_test_actions'][$hook][] = [
        'callback'      => $callback,
        'accepted_args' => $accepted_args,
    ];
}

function do_action($hook, ...$args)
{
    if (empty($GLOBALS['__pf_test_actions'][$hook])) {
        return;
    }
    foreach ($GLOBALS['__pf_test_actions'][$hook] as $registration) {
        $call_args = array_slice($args, 0, $registration['accepted_args']);
        call_user_func_array($registration['callback'], $call_args);
    }
}

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1)
{
    // Recorded only, never applied by apply_filters() below: a test that stands in for
    // WordPress or WooCommerce code running a filter reads the registrations from here.
    $GLOBALS['__pf_test_added_filters'][$hook][] = $callback;
}

function remove_filter($hook, $callback, $priority = 10)
{
    foreach ($GLOBALS['__pf_test_added_filters'][$hook] ?? [] as $i => $registered) {
        if ($registered === $callback) {
            unset($GLOBALS['__pf_test_added_filters'][$hook][$i]);
        }
    }
}

/**
 * Simplified apply_filters(): returns the provided default value, matching
 * WordPress's own behavior when no callback is hooked to the given tag. A test
 * that needs a filtered value sets $GLOBALS['__pf_test_filters'][$tag] instead
 * of registering a callback, since add_filter() here is a no-op.
 *
 * A test that needs the arguments a filter was called with — the $context of
 * pixelflow_external_id, say — registers a callable under the same tag in
 * $GLOBALS['__pf_test_filter_callbacks'] and receives ($value, ...$args).
 */
function apply_filters($tag, $value, ...$args)
{
    if (isset($GLOBALS['__pf_test_filter_callbacks'][$tag])) {
        return call_user_func_array(
            $GLOBALS['__pf_test_filter_callbacks'][$tag],
            array_merge([$value], $args)
        );
    }

    if (isset($GLOBALS['__pf_test_filters'][$tag])) {
        return $GLOBALS['__pf_test_filters'][$tag];
    }

    return $value;
}

/** Records the hooks the plugin file registers for its own activation and deactivation. */
function register_activation_hook($file, $callback)
{
    $GLOBALS['__pf_lifecycle_hooks']['activation'] = $callback;
}

function register_deactivation_hook($file, $callback)
{
    $GLOBALS['__pf_lifecycle_hooks']['deactivation'] = $callback;
}

function is_admin(): bool
{
    // A test that needs an admin-side request sets $GLOBALS['__pf_admin'].
    return ! empty($GLOBALS['__pf_admin']);
}

function is_user_logged_in(): bool
{
    // Signed out unless a test sets $GLOBALS['__pf_user'] to an object with `roles`.
    return ($GLOBALS['__pf_user'] ?? null) !== null;
}

function wp_get_current_user()
{
    return $GLOBALS['__pf_user'] ?? null;
}

function sanitize_text_field($str)
{
    return is_string($str) ? trim($str) : $str;
}

function wp_unslash($value)
{
    return $value;
}

function wp_json_encode($data, $options = 0, $depth = 512)
{
    return json_encode($data, $options, $depth);
}

/**
 * wc_get_product() stub: records the id it was called with (so the test
 * can assert product-id resolution / AC-2) and returns null, which makes
 * pf_add_to_cart_hook() return early at its "if (!$product) return;"
 * guard — deliberately, so this harness does not need to stub the rest of
 * WooCommerce (WC_Product, wc_get_price_to_display, wp_remote_post, etc.)
 * to prove the TypeError / null-handling behavior this test targets.
 */
function wc_get_product($id)
{
    $GLOBALS['__pf_test_last_wc_get_product_id'] = $id;

    // Defaults to null, which is what the null-variation test needs. A test that has to drive a
    // hook past the product lookup registers its own product under this key instead.
    return $GLOBALS['__pf_test_products'][$id] ?? null;
}

/**
 * wp_remote_get() stub for a test of an outbound GET (the PixelFlow site configuration): records
 * the request into $GLOBALS['__pf_http_get'] and returns $GLOBALS['__pf_get_response'] — an
 * array response, a WP_Error, or a Closure receiving ($url, $args). With nothing scripted it is
 * an unreachable service (404), never a real network call.
 */
if ( ! function_exists('wp_remote_get')) {
    function wp_remote_get($url, $args = [])
    {
        $GLOBALS['__pf_http_get'][] = ['url' => $url, 'args' => $args];

        $scripted = $GLOBALS['__pf_get_response'] ?? null;
        if ($scripted instanceof Closure) {
            return $scripted($url, $args);
        }

        return $scripted ?? ['response' => ['code' => 404, 'message' => 'Not Found'], 'body' => ''];
    }
}

/**
 * Companions of wp_remote_get() for the site configuration client, which every consent gate reaches
 * once a hold or a denial would block an event. Declared only when the test file has not, because
 * the form and site-consent-mode suites declare their own.
 */
if ( ! function_exists('wp_remote_retrieve_response_code')) {
    function wp_remote_retrieve_response_code($response)
    {
        return is_array($response) ? ($response['response']['code'] ?? '') : '';
    }
}

if ( ! function_exists('wp_remote_retrieve_body')) {
    function wp_remote_retrieve_body($response)
    {
        return is_array($response) ? ($response['body'] ?? '') : '';
    }
}

/**
 * get_option() over $GLOBALS['__pf_options'] for the suites that run a gate without an options
 * store of their own: with no stored credentials the site configuration client asks nothing.
 */
if ( ! function_exists('get_option')) {
    function get_option($option, $default = false)
    {
        return array_key_exists($option, $GLOBALS['__pf_options'] ?? []) ? $GLOBALS['__pf_options'][$option] : $default;
    }
}
