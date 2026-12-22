<?php
/**
 * Shared harness for the activation tests (tests/test-auto-activation.php and
 * tests/test-upgrade-routine.php).
 *
 * Loads the real pixelflow.php on top of bootstrap-wp-stubs.php with options, the AJAX answer
 * and the current user stubbed in memory. update_option() here does NOT run the
 * register_setting() sanitizer that WordPress runs a second time; the tests that care run the
 * sanitizer on its own output instead.
 *
 * wp_send_json_success()/_error() throw, as the real ones die: nothing after the answer runs.
 */

declare(strict_types=1);

// A built plugin's service addresses are not needed here; the stubs point at a missing file.
require_once __DIR__ . '/bootstrap-wp-stubs.php';

if ( ! defined('WP_CONTENT_DIR')) {
    define('WP_CONTENT_DIR', sys_get_temp_dir() . '/pf-activation-test-' . getmypid());
    @mkdir(WP_CONTENT_DIR);
}

function plugin_dir_url($file)
{
    return 'https://example.test/wp-content/plugins/pixelflow/';
}

function plugin_dir_path($file)
{
    return dirname($file) . '/';
}

function plugin_basename($file)
{
    return 'pixelflow/' . basename($file);
}

function __($text, $domain = 'default')
{
    return $text;
}

function esc_url($url)
{
    return $url;
}

function esc_html($text)
{
    return $text;
}

function esc_url_raw($url, $protocols = null)
{
    return $url;
}

function is_wp_error($thing): bool
{
    return false;
}

function get_option($option, $default = false)
{
    return array_key_exists($option, $GLOBALS['__pf_options']) ? $GLOBALS['__pf_options'][$option] : $default;
}

function update_option($option, $value, $autoload = null)
{
    $GLOBALS['__pf_options'][$option] = $value;
    $GLOBALS['__pf_writes'][]         = $option;

    return true;
}

/** Records the transients a credentials save drops (the kept Consent mode answers). */
function delete_transient($name)
{
    $GLOBALS['__pf_deleted_transients'][] = $name;

    return true;
}

function add_option($option, $value = '', $deprecated = '', $autoload = 'yes')
{
    $GLOBALS['__pf_options'][$option] = $value;

    return true;
}

function delete_option($option)
{
    unset($GLOBALS['__pf_options'][$option]);

    return true;
}

function check_ajax_referer($action = -1, $query_arg = false, $die = true)
{
    $GLOBALS['__pf_nonce_checks'][] = [$action, $query_arg];

    return 1;
}

function current_user_can($capability, ...$args)
{
    return in_array($capability, $GLOBALS['__pf_capabilities'], true);
}

/**
 * The plugin triggers report. Records the request and answers with $GLOBALS['__pf_request_response']
 * (an array response, or a Closure receiving ($url, $args)); with nothing scripted, 204.
 */
function wp_remote_request($url, $args = [])
{
    $GLOBALS['__pf_requests'][] = ['url' => $url, 'args' => $args];

    $scripted = $GLOBALS['__pf_request_response'] ?? null;
    if ($scripted instanceof Closure) {
        return $scripted($url, $args);
    }

    return $scripted ?? ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => ''];
}

/** WP-Cron over $GLOBALS['__pf_cron']: the times scheduled under each hook. */
function wp_next_scheduled($hook, $args = [])
{
    return $GLOBALS['__pf_cron'][$hook][0] ?? false;
}

function wp_schedule_single_event($timestamp, $hook, $args = [])
{
    $GLOBALS['__pf_cron'][$hook][] = $timestamp;

    return true;
}

function wp_clear_scheduled_hook($hook, $args = [])
{
    unset($GLOBALS['__pf_cron'][$hook]);

    return 1;
}

/** Thrown by the JSON stubs where WordPress would die, so the code after the answer never runs. */
class PF_Test_Json_Answer extends \Exception
{
}

function wp_send_json_success($data = null, $status_code = null, $options = 0)
{
    $GLOBALS['__pf_json'] = ['success' => true, 'data' => $data, 'status' => $status_code];
    throw new PF_Test_Json_Answer('success');
}

function wp_send_json_error($data = null, $status_code = null, $options = 0)
{
    $GLOBALS['__pf_json'] = ['success' => false, 'data' => $data, 'status' => $status_code];
    throw new PF_Test_Json_Answer('error');
}

// Loading the plugin file defines its constants and, through get_instance(), requires every
// include and registers its hooks against the stubs.
$GLOBALS['__pf_options'] = [];
require_once dirname(__DIR__) . '/pixelflow.php';

const PF_ACT_SITE = 'e2e-site';
const PF_ACT_KEY  = 'e2e-key';

/** Resets every store and the request to a known state: administrator, nothing stored. */
function pf_act_reset(): void
{
    $GLOBALS['__pf_options']            = [];
    $GLOBALS['__pf_writes']             = [];
    $GLOBALS['__pf_deleted_transients'] = [];
    $GLOBALS['__pf_capabilities']       = ['manage_options'];
    $GLOBALS['__pf_nonce_checks']       = [];
    $GLOBALS['__pf_json']               = null;
    $GLOBALS['__pf_requests']           = [];
    $GLOBALS['__pf_request_response']   = null;
    $GLOBALS['__pf_cron']               = [];
    $_POST                              = [];
}

function pf_act_plugin(): PixelFlow
{
    return PixelFlow::get_instance();
}

/** Credentials as the plugin stores them. */
function pf_act_credentials(): array
{
    return [
        'siteExternalId' => PF_ACT_SITE,
        'apiKey'         => PF_ACT_KEY,
        'apiEndpoint'    => 'https://api.example.test',
        'cdnUrl'         => 'https://cdn.example.test/pixelflow.js',
    ];
}

/** Posts the credentials save the way the settings page does and returns the JSON answer. */
function pf_act_post_credentials(?array $params = null): array
{
    $_POST = ['params' => base64_encode((string) json_encode($params ?? pf_act_credentials()))];

    return pf_act_run('ajax_save_script_params');
}

/** Posts a settings save (the whole page copy) and returns the JSON answer. */
function pf_act_post_settings(array $general_options): array
{
    $_POST = ['general_options' => $general_options];

    return pf_act_run('ajax_save_settings');
}

/** Runs an AJAX handler and returns the answer it sent. */
function pf_act_run(string $handler): array
{
    $GLOBALS['__pf_json'] = null;
    try {
        pf_act_plugin()->$handler();
    } catch (PF_Test_Json_Answer $e) {
        // The answer is in $GLOBALS['__pf_json'].
    }

    return $GLOBALS['__pf_json'] ?? ['success' => null, 'data' => 'no answer sent'];
}

function pf_act_general(): array
{
    $options = get_option('pixelflow_general_options', []);

    return is_array($options) ? $options : [];
}

function pf_act_case(string $label, callable $fn, array &$failures, int &$passes): void
{
    pf_act_reset();

    try {
        $result = $fn();
    } catch (\Throwable $e) {
        $result = sprintf('%s: %s', get_class($e), $e->getMessage());
    }

    if ($result === true) {
        $passes++;
        echo "PASS  {$label}\n";
    } else {
        $failures[] = "{$label}: {$result}";
        echo "FAIL  {$label}\n      {$result}\n";
    }
}

function pf_act_finish(array $failures, int $passes): void
{
    echo "\n" . $passes . ' passed, ' . count($failures) . " failed\n";
    exit($failures === [] ? 0 : 1);
}
