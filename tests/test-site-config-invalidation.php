<?php
/**
 * Storing new credentials drops the kept Consent mode answers of the old and the new Site, so an
 * answer read with other credentials never decides an event.
 *
 * Covers: consent-resolution / The plugin learns the Site's Consent mode from PixelFlow (the
 * credentials the answer belongs to).
 *
 * Run: php tests/test-site-config-invalidation.php
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap-activation.php';

$failures = [];
$passes   = 0;

/** The transient a Site's kept answer lives in. */
function pf_site_consent_transient(string $site_id): string
{
    return PIXELFLOW_SITE_CONSENT_MODE_TRANSIENT_PREFIX . md5($site_id);
}

pf_act_case('A credentials save drops the kept answer of the old Site and of the new one', function () {
    update_option('pixelflow_script_params', ['siteExternalId' => 'site-old', 'apiKey' => 'old-key']);

    $answer  = pf_act_post_credentials();
    $dropped = $GLOBALS['__pf_deleted_transients'];

    if ($answer['success'] !== true) {
        return 'answer ' . json_encode($answer);
    }
    $expected = [pf_site_consent_transient('site-old'), pf_site_consent_transient(PF_ACT_SITE)];
    sort($expected);
    sort($dropped);

    return $dropped === $expected ? true : 'dropped ' . json_encode($dropped);
}, $failures, $passes);

pf_act_case('The first credentials save drops the new Site\'s answer only', function () {
    pf_act_post_credentials();

    return $GLOBALS['__pf_deleted_transients'] === [pf_site_consent_transient(PF_ACT_SITE)]
        ? true
        : 'dropped ' . json_encode($GLOBALS['__pf_deleted_transients']);
}, $failures, $passes);

pf_act_finish($failures, $passes);
