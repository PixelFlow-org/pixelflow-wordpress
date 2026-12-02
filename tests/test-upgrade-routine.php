<?php
/**
 * The stored-version upgrade routine and its 1.3.0 step.
 *
 * maybe_upgrade() compares the option pixelflow_db_version with PIXELFLOW_VERSION on admin_init
 * (admin-ajax included, so the step finishes before the first credentials save after an update).
 * The 1.3.0 step records "Activate PixelFlow" as decided on a site that already has credentials,
 * leaving its current value alone, and writes nothing on a site without them: a non-empty
 * pixelflow_general_options marks the site configured, so a fresh install must not get one.
 *
 * Covers: auto-activation / An upgrade does not activate an existing site.
 *
 * Run: php tests/test-upgrade-routine.php
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap-activation.php';

$failures = [];
$passes   = 0;

/** What a site connected before this version holds. */
function pf_up_connected_site(array $general_options = ['enabled' => 0]): void
{
    update_option('pixelflow_script_params', pf_act_credentials());
    update_option('pixelflow_general_options', $general_options);
    $GLOBALS['__pf_writes'] = [];
}

pf_act_case('A connected site with "Activate PixelFlow" off is marked decided and stays off (ACT-09)', function () {
    pf_up_connected_site(['enabled' => 0, 'woo_enabled' => 1]);
    pf_act_plugin()->maybe_upgrade();
    $stored = pf_act_general();

    return (int) ($stored['enabled_decided'] ?? 0) === 1 && (int) $stored['enabled'] === 0 && (int) $stored['woo_enabled'] === 1
        ? true
        : json_encode($stored);
}, $failures, $passes);

pf_act_case('After the upgrade a credentials save (Regenerate script) does not activate the site (ACT-09)', function () {
    pf_up_connected_site(['enabled' => 0]);
    pf_act_plugin()->maybe_upgrade();
    update_option('pixelflow_script_params', []);
    $answer = pf_act_post_credentials();

    return $answer['success'] === true
        && ! array_key_exists('activated', $answer['data'])
        && (int) pf_act_general()['enabled'] === 0
        ? true
        : json_encode([$answer, pf_act_general()]);
}, $failures, $passes);

pf_act_case('A connected site with "Activate PixelFlow" on stays on and is marked decided (ACT-10)', function () {
    pf_up_connected_site(['enabled' => 1]);
    pf_act_plugin()->maybe_upgrade();
    $stored = pf_act_general();

    return (int) $stored['enabled'] === 1 && (int) ($stored['enabled_decided'] ?? 0) === 1 ? true : json_encode($stored);
}, $failures, $passes);

pf_act_case('The step keeps every other stored option, the product id format included (ACT-10)', function () {
    pf_up_connected_site([
        'enabled'               => 1,
        'woo_enabled'           => 1,
        'woo_product_id_format' => 'legacy',
        'excluded_user_roles'   => ['editor'],
        'woo_excluded_skus'     => ['A-1', 'B-2'],
    ]);
    pf_act_plugin()->maybe_upgrade();
    $stored = pf_act_general();

    return $stored['woo_product_id_format'] === 'legacy'
        && $stored['excluded_user_roles'] === ['editor']
        && $stored['woo_excluded_skus'] === ['A-1', 'B-2']
        && $stored['woo_enabled'] === 1
        ? true
        : json_encode($stored);
}, $failures, $passes);

pf_act_case('A site without credentials is upgraded with nothing written but the version (ACT-11)', function () {
    pf_act_plugin()->maybe_upgrade();

    return get_option('pixelflow_general_options') === false
        && $GLOBALS['__pf_writes'] === ['pixelflow_db_version']
        && get_option('pixelflow_db_version') === PIXELFLOW_VERSION
        ? true
        : json_encode([$GLOBALS['__pf_writes'], $GLOBALS['__pf_options']]);
}, $failures, $passes);

pf_act_case('A never-connected site that was upgraded activates on its first connection (ACT-11)', function () {
    pf_act_plugin()->maybe_upgrade();
    $answer = pf_act_post_credentials();

    return ($answer['data']['activated'] ?? null) === true && (int) pf_act_general()['enabled'] === 1
        ? true
        : json_encode([$answer, pf_act_general()]);
}, $failures, $passes);

pf_act_case('A site with options but without credentials is not marked decided (ACT-11)', function () {
    update_option('pixelflow_general_options', ['enabled' => 0, 'woo_enabled' => 1]);
    pf_act_plugin()->maybe_upgrade();

    return get_option('pixelflow_general_options') === ['enabled' => 0, 'woo_enabled' => 1]
        ? true
        : json_encode(get_option('pixelflow_general_options'));
}, $failures, $passes);

pf_act_case('Credentials with an empty half count as not stored: nothing is marked (ACT-11)', function () {
    update_option('pixelflow_script_params', ['siteExternalId' => PF_ACT_SITE, 'apiKey' => '']);
    pf_act_plugin()->maybe_upgrade();

    return get_option('pixelflow_general_options') === false ? true : json_encode(get_option('pixelflow_general_options'));
}, $failures, $passes);

pf_act_case('A connected site without pixelflow_general_options gets it created, decided and off (ACT-12)', function () {
    update_option('pixelflow_script_params', pf_act_credentials());
    pf_act_plugin()->maybe_upgrade();
    $stored = pf_act_general();

    return (int) ($stored['enabled_decided'] ?? 0) === 1 && (int) ($stored['enabled'] ?? 1) === 0 ? true : json_encode($stored);
}, $failures, $passes);

pf_act_case('The version is stored and the 1.3.0 step does not run again on the next admin request (ACT-13)', function () {
    pf_up_connected_site(['enabled' => 0]);
    pf_act_plugin()->maybe_upgrade();
    if (get_option('pixelflow_db_version') !== PIXELFLOW_VERSION) {
        return 'version ' . json_encode(get_option('pixelflow_db_version'));
    }

    // If the step ran again it would put the marker back.
    update_option('pixelflow_general_options', ['enabled' => 0]);
    $GLOBALS['__pf_writes'] = [];
    pf_act_plugin()->maybe_upgrade();

    return $GLOBALS['__pf_writes'] === [] && get_option('pixelflow_general_options') === ['enabled' => 0]
        ? true
        : json_encode([$GLOBALS['__pf_writes'], get_option('pixelflow_general_options')]);
}, $failures, $passes);

pf_act_case('A stored version equal to the plugin version returns at once (ACT-13)', function () {
    pf_up_connected_site(['enabled' => 0]);
    update_option('pixelflow_db_version', PIXELFLOW_VERSION);
    $GLOBALS['__pf_writes'] = [];
    pf_act_plugin()->maybe_upgrade();

    return $GLOBALS['__pf_writes'] === [] ? true : json_encode($GLOBALS['__pf_writes']);
}, $failures, $passes);

pf_act_case('A stored version higher than the plugin version (a rollback) returns at once and keeps it (ACT-13)', function () {
    pf_up_connected_site(['enabled' => 0]);
    update_option('pixelflow_db_version', '99.0.0');
    $GLOBALS['__pf_writes'] = [];
    pf_act_plugin()->maybe_upgrade();

    return $GLOBALS['__pf_writes'] === [] && get_option('pixelflow_db_version') === '99.0.0'
        ? true
        : json_encode([$GLOBALS['__pf_writes'], get_option('pixelflow_db_version')]);
}, $failures, $passes);

pf_act_case('A lower stored version runs the step and is replaced by the plugin version (ACT-13)', function () {
    pf_up_connected_site(['enabled' => 0]);
    update_option('pixelflow_db_version', '1.2.0');
    pf_act_plugin()->maybe_upgrade();

    return (int) (pf_act_general()['enabled_decided'] ?? 0) === 1 && get_option('pixelflow_db_version') === PIXELFLOW_VERSION
        ? true
        : json_encode([pf_act_general(), get_option('pixelflow_db_version')]);
}, $failures, $passes);

pf_act_case('The step is not capped at the plugin version, so it already runs on a 1.2.x build (ACT-13)', function () {
    // PIXELFLOW_VERSION is below 1.3.0 until the release bump; the step must still run.
    pf_up_connected_site(['enabled' => 0]);
    pf_act_plugin()->maybe_upgrade();

    return (int) (pf_act_general()['enabled_decided'] ?? 0) === 1 ? true : json_encode(pf_act_general());
}, $failures, $passes);

pf_act_case('A site already marked decided is not rewritten by the step (ACT-13)', function () {
    pf_up_connected_site(['enabled' => 1, 'enabled_decided' => 1]);
    pf_act_plugin()->maybe_upgrade();

    return $GLOBALS['__pf_writes'] === ['pixelflow_db_version'] ? true : json_encode($GLOBALS['__pf_writes']);
}, $failures, $passes);

pf_act_case('maybe_upgrade runs on admin_init, after the product id format migration it must not pre-empt (ACT-13)', function () {
    $callbacks = [];
    foreach ($GLOBALS['__pf_test_actions']['admin_init'] ?? [] as $registration) {
        $callback = $registration['callback'];
        if (is_array($callback)) {
            $callbacks[] = $callback[1];
        }
    }

    $upgrade   = array_search('maybe_upgrade', $callbacks, true);
    $migration = array_search('migrate_product_id_format', $callbacks, true);

    return $upgrade !== false && $migration !== false && $migration < $upgrade
        ? true
        : json_encode($callbacks);
}, $failures, $passes);

pf_act_finish($failures, $passes);
