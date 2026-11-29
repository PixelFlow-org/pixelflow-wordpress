<?php
/**
 * The answers of the onboarding window live in pixelflow_general_options, and the settings page
 * learns which form plugins are active.
 *
 * - `onboarding_woo_answered` / `onboarding_forms_answered` stay 1 once stored, like
 *   `enabled_decided`; a save that stores `woo_enabled = 1` / `forms_enabled = 1` stores the
 *   matching answer too, so a step whose tracking is on is never shown.
 * - The sanitizer is run on its own output: WordPress runs it a second time inside
 *   update_option(), which the stub update_option() does not.
 * - The 1.3.0 upgrade step marks both answers on a site with stored credentials, after its early
 *   return on a stored `enabled_decided`, and leaves woo_enabled / forms_enabled alone.
 * - `pixelflowSettings.active_form_plugins` lists the active supported form plugins as
 *   `{ id, label }`, an empty list when none is active.
 *
 * Covers: tracking-onboarding / The owner chooses WooCommerce and form tracking in an onboarding
 * window.
 *
 * Run: php tests/test-tracking-onboarding.php
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap-activation.php';

// Stand-ins for the script registration admin_enqueue_scripts() performs; the inline script that
// carries window.pixelflowSettings is recorded.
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
}
function wp_enqueue_style(...$args)
{
}
function wp_enqueue_script_module(...$args)
{
}
function wp_script_add_data(...$args)
{
}
function wp_register_script(...$args)
{
}
function wp_enqueue_script(...$args)
{
}
function wp_add_inline_script($handle, $data, $position = 'after')
{
    $GLOBALS['__pf_inline_script'] = $data;
}

$failures = [];
$passes   = 0;

/** window.pixelflowSettings as the settings page receives it. */
function pf_onb_page_settings(): array
{
    $GLOBALS['__pf_inline_script'] = null;
    pf_act_plugin()->admin_enqueue_scripts('settings_page_pixelflow-settings');
    $script = (string) $GLOBALS['__pf_inline_script'];
    $json   = substr($script, strlen('window.pixelflowSettings = '), -1);

    return json_decode($json, true) ?? [];
}

/** What a site connected before 1.3.0 holds. */
function pf_onb_connected_site(array $general_options): void
{
    update_option('pixelflow_script_params', pf_act_credentials());
    update_option('pixelflow_general_options', $general_options);
    $GLOBALS['__pf_writes'] = [];
}

/** The sanitizer run twice, as WordPress runs it on a save. */
function pf_onb_sanitize_twice(array $input): array
{
    $first  = pf_act_plugin()->sanitize_general_options($input);
    $second = pf_act_plugin()->sanitize_general_options($first);

    return $first === $second ? $first : ['__not_idempotent' => [$first, $second]];
}

// ---------------------------------------------------------------------
// active_form_plugins (ONB-10). Cases run with no form plugin first: a class or constant that
// makes an adapter active cannot be undefined again.
// ---------------------------------------------------------------------

pf_act_case('The page settings carry an empty active_form_plugins list when no form plugin is active (ONB-10)', function () {
    $settings = pf_onb_page_settings();

    return array_key_exists('active_form_plugins', $settings) && $settings['active_form_plugins'] === []
        ? true
        : json_encode($settings['active_form_plugins'] ?? 'missing');
}, $failures, $passes);

pf_act_case('The empty active_form_plugins list reaches the page as a JSON list (ONB-10)', function () {
    pf_onb_page_settings();

    return strpos((string) $GLOBALS['__pf_inline_script'], '"active_form_plugins":[]') !== false
        ? true
        : (string) $GLOBALS['__pf_inline_script'];
}, $failures, $passes);

// Contact Form 7 reports itself active once its main class exists. Declared inside a function so
// that it does not exist until the cases above have run (a top-level class is hoisted).
function pf_onb_activate_cf7(): void
{
    class WPCF7_ContactForm
    {
    }
}
pf_onb_activate_cf7();

pf_act_case('An active form plugin is listed with its id and label (ONB-10)', function () {
    $settings = pf_onb_page_settings();

    return $settings['active_form_plugins'] === [['id' => 'cf7', 'label' => 'Contact Form 7']]
        ? true
        : json_encode($settings['active_form_plugins']);
}, $failures, $passes);

define('ELEMENTOR_PRO_VERSION', '3.0.0');

pf_act_case('Several active form plugins are listed as a plain JSON list, in adapter order (ONB-10)', function () {
    $settings = pf_onb_page_settings();

    return $settings['active_form_plugins'] === [
        ['id' => 'cf7', 'label' => 'Contact Form 7'],
        ['id' => 'elementor', 'label' => 'Elementor Pro'],
    ]
        && strpos((string) $GLOBALS['__pf_inline_script'], '"active_form_plugins":[{') !== false
        ? true
        : (string) $GLOBALS['__pf_inline_script'];
}, $failures, $passes);

// ---------------------------------------------------------------------
// The answer keys in the sanitizer (ONB-02, ONB-03, ONB-05, ONB-09)
// ---------------------------------------------------------------------

pf_act_case('Nothing stored and nothing sent leaves both answers 0 (ONB-09)', function () {
    $out = pf_onb_sanitize_twice(['enabled' => 1]);

    return $out['onboarding_woo_answered'] === 0 && $out['onboarding_forms_answered'] === 0 ? true : json_encode($out);
}, $failures, $passes);

pf_act_case('Storing woo_enabled = 1 stores the WooCommerce answer and not the forms one (ONB-09)', function () {
    $out = pf_onb_sanitize_twice(['woo_enabled' => 1]);

    return $out['woo_enabled'] === 1 && $out['onboarding_woo_answered'] === 1 && $out['onboarding_forms_answered'] === 0
        ? true
        : json_encode($out);
}, $failures, $passes);

pf_act_case('Storing forms_enabled = 1 stores the forms answer and not the WooCommerce one (ONB-05, ONB-09)', function () {
    $out = pf_onb_sanitize_twice(['forms_enabled' => 1]);

    return $out['forms_enabled'] === 1 && $out['onboarding_forms_answered'] === 1 && $out['onboarding_woo_answered'] === 0
        ? true
        : json_encode($out);
}, $failures, $passes);

pf_act_case('"Enable" on the WooCommerce step saves the tracking key and the answer together (ONB-02)', function () {
    $answer = pf_act_post_settings(['enabled' => '1', 'woo_enabled' => '1', 'onboarding_woo_answered' => '1']);
    $stored = pf_act_general();

    return $answer['success'] === true
        && $stored['woo_enabled'] === 1 && $stored['onboarding_woo_answered'] === 1
        && $stored['forms_enabled'] === 0 && $stored['onboarding_forms_answered'] === 0
        ? true
        : json_encode([$answer, $stored]);
}, $failures, $passes);

pf_act_case('"Skip" saves the answer alone: tracking stays off and the step is answered (ONB-03)', function () {
    $answer = pf_act_post_settings(['enabled' => '1', 'onboarding_woo_answered' => '1', 'onboarding_forms_answered' => '1']);
    $stored = pf_act_general();

    return $answer['success'] === true
        && $stored['woo_enabled'] === 0 && $stored['forms_enabled'] === 0
        && $stored['onboarding_woo_answered'] === 1 && $stored['onboarding_forms_answered'] === 1
        ? true
        : json_encode([$answer, $stored]);
}, $failures, $passes);

pf_act_case('"Enable" on WooCommerce then closing on the forms step leaves the forms step unanswered (ONB-02)', function () {
    pf_act_post_settings(['enabled' => '1', 'woo_enabled' => '1', 'onboarding_woo_answered' => '1']);
    $stored = pf_act_general();

    return $stored['onboarding_woo_answered'] === 1 && $stored['onboarding_forms_answered'] === 0 && $stored['forms_enabled'] === 0
        ? true
        : json_encode($stored);
}, $failures, $passes);

pf_act_case('An answer stays 1 once stored, whatever a later save carries (ONB-03)', function () {
    update_option('pixelflow_general_options', ['enabled' => 1, 'onboarding_woo_answered' => 1, 'onboarding_forms_answered' => 1]);
    $out = pf_onb_sanitize_twice(['enabled' => 1]);

    return $out['onboarding_woo_answered'] === 1 && $out['onboarding_forms_answered'] === 1 ? true : json_encode($out);
}, $failures, $passes);

pf_act_case('Turning tracking off afterwards does not bring the step back (ONB-09)', function () {
    pf_act_post_settings(['enabled' => '1', 'woo_enabled' => '1', 'forms_enabled' => '1']);
    pf_act_post_settings(['enabled' => '1', 'woo_enabled' => '0', 'forms_enabled' => '0']);
    $stored = pf_act_general();

    return $stored['woo_enabled'] === 0 && $stored['forms_enabled'] === 0
        && $stored['onboarding_woo_answered'] === 1 && $stored['onboarding_forms_answered'] === 1
        ? true
        : json_encode($stored);
}, $failures, $passes);

pf_act_case('A page copy loaded before the answer cannot take it back (ONB-02)', function () {
    pf_act_post_settings(['enabled' => '1', 'woo_enabled' => '1', 'onboarding_woo_answered' => '1']);
    // A second tab still holding the old copy saves without the answer keys.
    pf_act_post_settings(['enabled' => '1', 'woo_enabled' => '0']);

    return pf_act_general()['onboarding_woo_answered'] === 1 ? true : json_encode(pf_act_general());
}, $failures, $passes);

pf_act_case('The sanitizer run on its own output changes nothing, for every answer path (ONB-09)', function () {
    $inputs = [
        ['woo_enabled' => 1, 'forms_enabled' => 1],
        ['onboarding_woo_answered' => 1],
        ['onboarding_forms_answered' => 1, 'woo_enabled' => 1],
        [],
    ];
    foreach ($inputs as $input) {
        $out = pf_onb_sanitize_twice($input);
        if (array_key_exists('__not_idempotent', $out)) {
            return json_encode([$input, $out]);
        }
    }

    return true;
}, $failures, $passes);

pf_act_case('The credentials-save activation keeps stored answers (ONB-02)', function () {
    update_option('pixelflow_general_options', ['woo_enabled' => 1, 'onboarding_woo_answered' => 1, 'onboarding_forms_answered' => 1]);
    $answer = pf_act_post_credentials();
    $stored = pf_act_general();

    return ($answer['data']['activated'] ?? null) === true
        && $stored['onboarding_woo_answered'] === 1 && $stored['onboarding_forms_answered'] === 1
        ? true
        : json_encode([$answer, $stored]);
}, $failures, $passes);

// ---------------------------------------------------------------------
// The 1.3.0 upgrade step (ONB-08)
// ---------------------------------------------------------------------

pf_act_case('A site connected before 1.3.0 gets both answers and keeps its tracking values (ONB-08)', function () {
    pf_onb_connected_site(['enabled' => 1, 'woo_enabled' => 1, 'forms_enabled' => 0]);
    pf_act_plugin()->maybe_upgrade();
    $stored = pf_act_general();

    return $stored['onboarding_woo_answered'] === 1 && $stored['onboarding_forms_answered'] === 1
        && $stored['woo_enabled'] === 1 && $stored['forms_enabled'] === 0 && $stored['enabled'] === 1
        ? true
        : json_encode($stored);
}, $failures, $passes);

pf_act_case('A connected site with both tracking keys off keeps them off and still gets both answers (ONB-08)', function () {
    pf_onb_connected_site(['enabled' => 0]);
    pf_act_plugin()->maybe_upgrade();
    $stored = pf_act_general();

    return $stored['onboarding_woo_answered'] === 1 && $stored['onboarding_forms_answered'] === 1
        && $stored['woo_enabled'] === 0 && $stored['forms_enabled'] === 0
        ? true
        : json_encode($stored);
}, $failures, $passes);

pf_act_case('The upgrade result survives the second sanitizer pass (ONB-08)', function () {
    pf_onb_connected_site(['enabled' => 1]);
    pf_act_plugin()->maybe_upgrade();
    $stored = pf_act_general();

    return pf_act_plugin()->sanitize_general_options($stored) === $stored ? true : json_encode($stored);
}, $failures, $passes);

pf_act_case('A site without credentials is upgraded with no answers written (ONB-08)', function () {
    pf_act_plugin()->maybe_upgrade();

    return get_option('pixelflow_general_options') === false && $GLOBALS['__pf_writes'] === ['pixelflow_db_version']
        ? true
        : json_encode([$GLOBALS['__pf_writes'], $GLOBALS['__pf_options']]);
}, $failures, $passes);

pf_act_case('A site connected on this branch before the bump, already decided, is not marked answered (ONB-08)', function () {
    $before = ['enabled' => 1, 'enabled_decided' => 1];
    pf_onb_connected_site($before);
    pf_act_plugin()->maybe_upgrade();

    return get_option('pixelflow_general_options') === $before ? true : json_encode(get_option('pixelflow_general_options'));
}, $failures, $passes);

pf_act_case('A connected site without pixelflow_general_options gets it created with both answers (ONB-08)', function () {
    update_option('pixelflow_script_params', pf_act_credentials());
    pf_act_plugin()->maybe_upgrade();
    $stored = pf_act_general();

    return $stored['enabled'] === 0 && $stored['onboarding_woo_answered'] === 1 && $stored['onboarding_forms_answered'] === 1
        ? true
        : json_encode($stored);
}, $failures, $passes);

pf_act_finish($failures, $passes);
