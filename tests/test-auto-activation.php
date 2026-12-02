<?php
/**
 * PixelFlow turns "Activate PixelFlow" on by itself, once, when the credentials are first stored.
 *
 * The decision marker is `enabled_decided` in pixelflow_general_options. The first credentials
 * save with none stored and nothing decided writes enabled = 1 and enabled_decided = 1 in the same
 * request and answers `activated: true`; after that only a request that knows about the decision
 * changes `enabled`. WordPress runs the settings sanitizer a second time inside update_option(),
 * which the stub update_option() does not, so the sanitizer is also run on its own output here.
 *
 * Covers: auto-activation / PixelFlow activates itself once on first connection.
 *
 * Run: php tests/test-auto-activation.php
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap-activation.php';

$failures = [];
$passes   = 0;

pf_act_case('The first credentials save turns the site on, records the decision and reports it (ACT-01)', function () {
    $answer = pf_act_post_credentials();
    $stored = pf_act_general();

    if ($answer['success'] !== true || ($answer['data']['activated'] ?? null) !== true) {
        return 'answer ' . json_encode($answer);
    }
    if ((int) ($stored['enabled'] ?? 0) !== 1 || (int) ($stored['enabled_decided'] ?? 0) !== 1) {
        return 'stored ' . json_encode($stored);
    }
    if (get_option('pixelflow_script_params')['siteExternalId'] !== PF_ACT_SITE) {
        return 'credentials not stored: ' . json_encode(get_option('pixelflow_script_params'));
    }

    return true;
}, $failures, $passes);

pf_act_case('The activation keeps the options already stored and adds only the two keys (ACT-01)', function () {
    update_option('pixelflow_general_options', [
        'enabled'               => 0,
        'woo_enabled'           => 1,
        'forms_enabled'         => 1,
        'woo_product_id_format' => 'legacy',
        'excluded_user_roles'   => ['editor'],
    ]);
    pf_act_post_credentials();
    $stored = pf_act_general();

    $kept = $stored['woo_enabled'] === 1 && $stored['forms_enabled'] === 1
        && $stored['woo_product_id_format'] === 'legacy' && $stored['excluded_user_roles'] === ['editor'];

    return $kept && $stored['enabled'] === 1 && ($stored['enabled_decided'] ?? 0) === 1 ? true : json_encode($stored);
}, $failures, $passes);

pf_act_case('Storing the credentials again is not a first connection: no activated key, nothing changes (ACT-01)', function () {
    pf_act_post_credentials();
    $before = pf_act_general();
    $answer = pf_act_post_credentials();

    return $answer['success'] === true
        && ! array_key_exists('activated', $answer['data'])
        && pf_act_general() === $before
        ? true
        : json_encode([$answer, pf_act_general()]);
}, $failures, $passes);

pf_act_case('A credential with an empty half counts as none stored, and the full pair then activates (ACT-01)', function () {
    update_option('pixelflow_script_params', ['siteExternalId' => PF_ACT_SITE, 'apiKey' => '']);
    $answer = pf_act_post_credentials();

    return ($answer['data']['activated'] ?? null) === true && (int) pf_act_general()['enabled'] === 1
        ? true
        : json_encode([$answer, pf_act_general()]);
}, $failures, $passes);

pf_act_case('A save that stores no usable credentials does not activate and does not decide', function () {
    $answer = pf_act_post_credentials(['siteExternalId' => '', 'apiKey' => '', 'apiEndpoint' => '', 'cdnUrl' => '']);

    return $answer['success'] === true
        && ! array_key_exists('activated', $answer['data'])
        && get_option('pixelflow_general_options') === false
        ? true
        : json_encode([$answer, get_option('pixelflow_general_options')]);
}, $failures, $passes);

pf_act_case('The owner turned it off: Regenerate script (credentials removed, then stored) leaves it off (ACT-03)', function () {
    update_option('pixelflow_general_options', ['enabled' => 0, 'enabled_decided' => 1]);
    update_option('pixelflow_script_params', []);
    $answer = pf_act_post_credentials();
    $stored = pf_act_general();

    return $answer['success'] === true
        && ! array_key_exists('activated', $answer['data'])
        && (int) $stored['enabled'] === 0 && (int) ($stored['enabled_decided'] ?? 0) === 1
        ? true
        : json_encode([$answer, $stored]);
}, $failures, $passes);

pf_act_case('The owner turned it on before the first pixel: the first credentials save leaves it on, unreported (ACT-04)', function () {
    update_option('pixelflow_general_options', ['enabled' => 1, 'enabled_decided' => 1]);
    $answer = pf_act_post_credentials();
    $stored = pf_act_general();

    return $answer['success'] === true
        && ! array_key_exists('activated', $answer['data'])
        && (int) $stored['enabled'] === 1 && (int) ($stored['enabled_decided'] ?? 0) === 1
        ? true
        : json_encode([$answer, $stored]);
}, $failures, $passes);

pf_act_case('Another setting saved on the same page after the activation does not undo it (ACT-05)', function () {
    pf_act_post_credentials();
    // The page copy after the activation: the two keys updated, the owner then edits a checkbox.
    $copy = pf_act_general();
    $copy['woo_enabled'] = 1;
    $answer = pf_act_post_settings($copy);
    $stored = pf_act_general();

    return $answer['success'] === true && (int) $stored['enabled'] === 1 && (int) $stored['woo_enabled'] === 1
        ? true
        : json_encode([$answer, $stored]);
}, $failures, $passes);

pf_act_case('A save from a page copy loaded before the decision cannot switch the site off (ACT-06)', function () {
    pf_act_post_credentials();
    // Another tab: enabled = 0, no enabled_decided.
    $answer = pf_act_post_settings(['enabled' => '0', 'woo_enabled' => '1']);
    $stored = pf_act_general();

    return $answer['success'] === true
        && (int) $stored['enabled'] === 1 && (int) ($stored['enabled_decided'] ?? 0) === 1 && (int) $stored['woo_enabled'] === 1
        ? true
        : json_encode([$answer, $stored]);
}, $failures, $passes);

pf_act_case('A stale save keeps an owner-chosen off as well (ACT-06)', function () {
    update_option('pixelflow_general_options', ['enabled' => 0, 'enabled_decided' => 1]);
    pf_act_post_settings(['enabled' => '1']);

    return (int) pf_act_general()['enabled'] === 0 ? true : json_encode(pf_act_general());
}, $failures, $passes);

pf_act_case('The toggle (enabled_decided = 1 in the request) still switches enabled both ways (ACT-07)', function () {
    update_option('pixelflow_general_options', ['enabled' => 1, 'enabled_decided' => 1]);
    pf_act_post_settings(['enabled' => '0', 'enabled_decided' => '1']);
    $off = (int) pf_act_general()['enabled'];
    pf_act_post_settings(['enabled' => '1', 'enabled_decided' => '1']);
    $on = (int) pf_act_general()['enabled'];

    return $off === 0 && $on === 1 && (int) (pf_act_general()['enabled_decided'] ?? 0) === 1
        ? true
        : json_encode([$off, $on, pf_act_general()]);
}, $failures, $passes);

pf_act_case('Before any decision a save carrying enabled works as it always did and records nothing (ACT-07)', function () {
    pf_act_post_settings(['enabled' => '1']);
    $stored = pf_act_general();

    return (int) $stored['enabled'] === 1 && (int) ($stored['enabled_decided'] ?? 0) === 0 ? true : json_encode($stored);
}, $failures, $passes);

pf_act_case('The sanitizer keeps enabled_decided at 1 when the request omits it or sends 0 (ACT-08)', function () {
    update_option('pixelflow_general_options', ['enabled' => 1, 'enabled_decided' => 1]);
    $plugin  = pf_act_plugin();
    $omitted = $plugin->sanitize_general_options(['enabled' => 1]);
    $zeroed  = $plugin->sanitize_general_options(['enabled' => 1, 'enabled_decided' => 0]);

    return ($omitted['enabled_decided'] ?? 0) === 1 && ($zeroed['enabled_decided'] ?? 0) === 1 ? true : json_encode([$omitted, $zeroed]);
}, $failures, $passes);

pf_act_case('The sanitizer is idempotent: running it on its own output changes nothing (ACT-08)', function () {
    $plugin = pf_act_plugin();

    $stored_variants = [
        'nothing stored'      => null,
        'decided, on'         => ['enabled' => 1, 'enabled_decided' => 1],
        'decided, off'        => ['enabled' => 0, 'enabled_decided' => 1],
        'not decided, on'     => ['enabled' => 1, 'enabled_decided' => 0],
    ];
    $inputs = [
        'stale save, off'     => ['enabled' => '0'],
        'stale save, on'      => ['enabled' => '1', 'woo_enabled' => '1'],
        'toggle off'          => ['enabled' => '0', 'enabled_decided' => '1'],
        'toggle on'           => ['enabled' => '1', 'enabled_decided' => '1'],
        'empty request'       => [],
    ];

    foreach ($stored_variants as $stored_label => $stored) {
        foreach ($inputs as $input_label => $input) {
            $GLOBALS['__pf_options'] = $stored === null ? [] : ['pixelflow_general_options' => $stored];
            $once  = $plugin->sanitize_general_options($input);
            $twice = $plugin->sanitize_general_options($once);
            if ($once !== $twice) {
                return "{$stored_label} / {$input_label}: " . json_encode([$once, $twice]);
            }
        }
    }

    return true;
}, $failures, $passes);

pf_act_case('The activation path is idempotent under the second pass too (ACT-08)', function () {
    pf_act_post_credentials();
    $stored = pf_act_general();
    $again  = pf_act_plugin()->sanitize_general_options($stored);

    return $again === $stored ? true : json_encode([$stored, $again]);
}, $failures, $passes);

pf_act_case('The credentials route verifies the nonce and refuses a user who cannot manage options, storing nothing', function () {
    $GLOBALS['__pf_capabilities'] = ['edit_posts'];
    $answer = pf_act_post_credentials();

    if ($GLOBALS['__pf_nonce_checks'] !== [['pixelflow_settings_nonce', 'nonce']]) {
        return 'nonce checks ' . json_encode($GLOBALS['__pf_nonce_checks']);
    }

    return $answer['success'] === false && $answer['status'] === 403
        && get_option('pixelflow_script_params') === false && get_option('pixelflow_general_options') === false
        ? true
        : json_encode($answer);
}, $failures, $passes);

pf_act_case('The credentials route refuses a malformed payload with 400 and stores nothing', function () {
    $_POST = ['params' => 'not base64 !!'];
    $bad_base64 = pf_act_run('ajax_save_script_params');

    $_POST = ['params' => base64_encode('{broken')];
    $bad_json = pf_act_run('ajax_save_script_params');

    $_POST = ['params' => base64_encode((string) json_encode(['siteExternalId' => 'x']))];
    $missing = pf_act_run('ajax_save_script_params');

    foreach ([$bad_base64, $bad_json, $missing] as $answer) {
        if ($answer['success'] !== false || $answer['status'] !== 400) {
            return json_encode($answer);
        }
    }

    return get_option('pixelflow_script_params') === false && get_option('pixelflow_general_options') === false
        ? true
        : 'something was stored';
}, $failures, $passes);

pf_act_finish($failures, $passes);
