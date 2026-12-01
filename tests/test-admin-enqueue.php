<?php
/**
 * The settings page loads its app as one classic footer script that depends on the React
 * WordPress ships.
 *
 * - On `settings_page_pixelflow-settings` the plugin registers `pixelflow-admin` once, with the
 *   bundle as its source, dependencies exactly `react` and `react-dom` (no `react-jsx-runtime`,
 *   which WordPress 6.5 does not register), in the footer, and enqueues it.
 * - `window.pixelflowSettings` is added as an inline script `before` that same handle.
 * - The script is not a script module: no `wp_enqueue_script_module()` call and no `type` data.
 * - On any other admin page nothing is registered or enqueued.
 * - `readme.txt` and the `pixelflow.php` header both say `Requires at least: 6.5`.
 *
 * Covers: admin-settings-app / The settings app uses the React that WordPress ships;
 * admin-settings-app / The settings page works on the oldest WordPress the plugin supports.
 *
 * Run: php tests/test-admin-enqueue.php
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap-activation.php';

// Stand-ins for the registration calls admin_enqueue_scripts() makes; each call is recorded.
function admin_url($path = '')
{
    return 'https://example.test/wp-admin/' . $path;
}
function wp_create_nonce($action = -1)
{
    return 'nonce-test';
}
function wp_generate_password($length = 12, $special_chars = true)
{
    return 'password-test';
}
function content_url($path = '')
{
    return 'https://example.test/wp-content/' . $path;
}
function wp_register_style(...$args)
{
    $GLOBALS['__pf_enq']['styles'][] = $args;
}
function wp_enqueue_style(...$args)
{
    $GLOBALS['__pf_enq']['styles_enqueued'][] = $args[0] ?? null;
}
function wp_enqueue_script_module(...$args)
{
    $GLOBALS['__pf_enq']['modules'][] = $args;
}
function wp_script_add_data(...$args)
{
    $GLOBALS['__pf_enq']['script_data'][] = $args;
}
function wp_register_script(...$args)
{
    $GLOBALS['__pf_enq']['registered'][] = $args;
}
function wp_enqueue_script(...$args)
{
    $GLOBALS['__pf_enq']['scripts_enqueued'][] = $args[0] ?? null;
}
function wp_add_inline_script($handle, $data, $position = 'after')
{
    $GLOBALS['__pf_enq']['inline'][] = [$handle, $data, $position];
}

$failures = [];
$passes   = 0;

/** What the plugin registers for the given admin page hook. */
function pf_enq_run(string $hook): array
{
    $GLOBALS['__pf_enq'] = [];
    pf_act_plugin()->admin_enqueue_scripts($hook);

    return $GLOBALS['__pf_enq'];
}

/** The registrations of the admin script handle. */
function pf_enq_admin_registrations(array $calls): array
{
    return array_values(array_filter(
        $calls['registered'] ?? [],
        static fn(array $args): bool => ($args[0] ?? null) === 'pixelflow-admin'
    ));
}

/** The header line `Requires at least:` of a file, or null. */
function pf_enq_requires_at_least(string $file): ?string
{
    $text = (string) file_get_contents($file);

    return preg_match('/^[ *]*Requires at least:\s*(\S+)\s*$/mi', $text, $m) ? $m[1] : null;
}

const PF_ENQ_PAGE = 'settings_page_pixelflow-settings';

pf_act_case('The settings page registers pixelflow-admin once, with the bundle as its source', function () {
    $registrations = pf_enq_admin_registrations(pf_enq_run(PF_ENQ_PAGE));

    if (count($registrations) !== 1) {
        return 'registrations: ' . count($registrations);
    }
    $src = (string) ($registrations[0][1] ?? '');

    return substr($src, -strlen('app/dist/index.js')) === 'app/dist/index.js' ? true : $src;
}, $failures, $passes);

pf_act_case('The admin script depends on react and react-dom and nothing else', function () {
    $registrations = pf_enq_admin_registrations(pf_enq_run(PF_ENQ_PAGE));
    $deps          = $registrations[0][2] ?? null;

    return $deps === ['react', 'react-dom'] ? true : json_encode($deps);
}, $failures, $passes);

pf_act_case('The admin script does not depend on react-jsx-runtime, which WordPress 6.5 lacks', function () {
    $registrations = pf_enq_admin_registrations(pf_enq_run(PF_ENQ_PAGE));
    $deps          = $registrations[0][2] ?? [];

    return is_array($deps) && ! in_array('react-jsx-runtime', $deps, true) ? true : json_encode($deps);
}, $failures, $passes);

pf_act_case('The admin script loads in the footer, after the root element exists', function () {
    $registrations = pf_enq_admin_registrations(pf_enq_run(PF_ENQ_PAGE));
    $args          = $registrations[0][4] ?? null;
    $in_footer     = is_array($args) ? ($args['in_footer'] ?? false) : $args;

    return $in_footer === true ? true : json_encode($args);
}, $failures, $passes);

pf_act_case('The admin script is enqueued', function () {
    $calls = pf_enq_run(PF_ENQ_PAGE);

    return in_array('pixelflow-admin', $calls['scripts_enqueued'] ?? [], true)
        ? true
        : json_encode($calls['scripts_enqueued'] ?? null);
}, $failures, $passes);

pf_act_case('window.pixelflowSettings is added once, before the admin script', function () {
    $calls  = pf_enq_run(PF_ENQ_PAGE);
    $inline = $calls['inline'] ?? [];

    if (count($inline) !== 1) {
        return 'inline scripts: ' . count($inline);
    }
    [$handle, $data, $position] = $inline[0];

    return $handle === 'pixelflow-admin'
        && $position === 'before'
        && strpos((string) $data, 'window.pixelflowSettings = {') === 0
        ? true
        : json_encode($inline[0]);
}, $failures, $passes);

pf_act_case('The admin script is a classic script: no script module and no type data', function () {
    $calls = pf_enq_run(PF_ENQ_PAGE);

    if (($calls['modules'] ?? []) !== []) {
        return 'wp_enqueue_script_module called: ' . json_encode($calls['modules']);
    }

    return ($calls['script_data'] ?? []) === [] ? true : json_encode($calls['script_data']);
}, $failures, $passes);

pf_act_case('The admin style keeps its handle', function () {
    $calls = pf_enq_run(PF_ENQ_PAGE);

    return ($calls['styles'][0][0] ?? null) === 'pixelflow-admin'
        && in_array('pixelflow-admin', $calls['styles_enqueued'] ?? [], true)
        ? true
        : json_encode($calls['styles'] ?? null);
}, $failures, $passes);

pf_act_case('Nothing is registered or enqueued on other admin pages', function () {
    $calls = pf_enq_run('plugins.php');

    return $calls === [] ? true : json_encode(array_keys($calls));
}, $failures, $passes);

pf_act_case('The readme and the plugin header both declare Requires at least 6.5', function () {
    $root   = dirname(__DIR__);
    $readme = pf_enq_requires_at_least($root . '/readme.txt');
    $header = pf_enq_requires_at_least($root . '/pixelflow.php');

    return $readme === '6.5' && $header === '6.5' ? true : json_encode(['readme' => $readme, 'header' => $header]);
}, $failures, $passes);

pf_act_finish($failures, $passes);
