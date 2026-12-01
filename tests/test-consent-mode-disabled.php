<?php
/**
 * Consent mode disabled: the script's not-required cookie sends every server event.
 *
 * A Site with Consent mode disabled ignores consent signals for every Ad Platform, so a
 * visitor's earlier decline and the WP Consent API must not block, hold or drop events.
 *
 * Run: php tests/test-consent-mode-disabled.php
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap-wp-stubs.php';

if ( ! defined('PIXELFLOW_PLUGIN_BASENAME')) {
    define('PIXELFLOW_PLUGIN_BASENAME', 'pixelflow/pixelflow.php');
}

require_once dirname(__DIR__) . '/includes/consent.php';
require_once dirname(__DIR__) . '/includes/blocked-events.php';
require_once dirname(__DIR__) . '/includes/held-events.php';

$GLOBALS['__pf_test_consent_type']      = '';
$GLOBALS['__pf_test_marketing_consent'] = true;

if ( ! function_exists('wp_get_consent_type')) {
    function wp_get_consent_type(): string
    {
        return (string) ($GLOBALS['__pf_test_consent_type'] ?? '');
    }
}

if ( ! function_exists('wp_has_consent')) {
    function wp_has_consent(string $category, ?string $requested_by = null): bool
    {
        if ($category === 'marketing') {
            return (bool) ($GLOBALS['__pf_test_marketing_consent'] ?? false);
        }

        return false;
    }
}

/**
 * Builds a cookie value the way the script writes it.
 *
 * @param string $state  Decision state
 * @param string $source Decision source
 * @return string Base64 cookie value
 */
function pf_mode_cookie(string $state, string $source = 'consent_mode_disabled'): string
{
    return base64_encode(
        wp_json_encode(
            [
                's'   => $state,
                't'   => 1764590000000,
                'src' => $source,
                'v'   => 1,
            ]
        )
    );
}

/**
 * Whether the send gate lets the event through.
 *
 * @param string|null $consent_raw     Saved `_pf_consent` from order meta
 * @param string|null $no_decision_raw Saved hold cookie from order meta
 * @param bool        $allow_live      False when the request is not the buyer's
 * @return bool
 */
function pf_mode_gate_sends(?string $consent_raw = null, ?string $no_decision_raw = null, bool $allow_live = true): bool
{
    return pixelflow_resolve_blocked_event_reason($consent_raw, $no_decision_raw, null, null, $allow_live) === null;
}

$failures = [];
$passes   = 0;

/**
 * Runs one case on a clean request.
 *
 * @param string   $label    Case name
 * @param callable $fn       Returns true or a failure message
 * @param array    $failures Collected failures
 * @param int      $passes   Pass count
 * @return void
 */
function pf_run_mode_case(string $label, callable $fn, array &$failures, int &$passes): void
{
    $_COOKIE                                = [];
    $GLOBALS['__pf_test_consent_type']      = '';
    $GLOBALS['__pf_test_marketing_consent'] = true;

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

pf_run_mode_case(
    'The decoder accepts not-required from the Consent mode switch',
    /** @return bool|string */
    function () {
        $decoded = pixelflow_decode_consent_cookie(pf_mode_cookie('not-required'));
        if ($decoded === null || $decoded['state'] !== 'not-required' || $decoded['source'] !== 'consent_mode_disabled') {
            return 'expected a not-required / consent_mode_disabled decision';
        }

        return true;
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'The decoder rejects not-required under a CMP source',
    /** @return bool|string */
    function () {
        if (pixelflow_decode_consent_cookie(pf_mode_cookie('not-required', 'cookieyes')) !== null) {
            return 'only the Consent mode switch may claim not-required';
        }

        return true;
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'not-required sends the event',
    /** @return bool|string */
    function () {
        $_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME] = pf_mode_cookie('not-required');

        return pf_mode_gate_sends() ? true : 'expected a send';
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'not-required sends even when the WP Consent API reports no marketing consent',
    /** @return bool|string */
    function () {
        $GLOBALS['__pf_test_consent_type']      = 'optin';
        $GLOBALS['__pf_test_marketing_consent'] = false;
        $_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME] = pf_mode_cookie('not-required');

        return pf_mode_gate_sends() ? true : 'the WP Consent API must not be asked on a Consent mode disabled Site';
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'not-required lifts a leftover hold cookie',
    /** @return bool|string */
    function () {
        $_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME]              = pf_mode_cookie('not-required');
        $_COOKIE[PIXELFLOW_NO_CONSENT_DECISION_COOKIE_NAME] = 'true';

        return pf_mode_gate_sends() ? true : 'nothing waits on consent when Consent mode is disabled';
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'A held queue resolves to send on not-required',
    /** @return bool|string */
    function () {
        $_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME] = pf_mode_cookie('not-required');
        $disposition                            = pixelflow_held_events_disposition();

        return $disposition === 'send' ? true : "expected send, got {$disposition}";
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'A bot is still blocked on not-required',
    /** @return bool|string */
    function () {
        $_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME] = pf_mode_cookie('not-required');
        $row                                    = pixelflow_resolve_blocked_event_reason(null, null, 'googlebot');

        return ($row['reason'] ?? '') === 'bot' ? true : 'expected a bot row';
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'The payload carries the not-required consent block',
    /** @return bool|string */
    function () {
        $_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME] = pf_mode_cookie('not-required');
        $payload                                = ['eventData' => []];
        pixelflow_append_consent_to_payload($payload);
        $consent = $payload['eventData']['consent'] ?? [];
        if (($consent['state'] ?? '') !== 'not-required' || ($consent['source'] ?? '') !== 'consent_mode_disabled') {
            return 'expected not-required / consent_mode_disabled on the payload';
        }

        return true;
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'Order meta not-required sends in a request that is not the buyer\'s',
    /** @return bool|string */
    function () {
        $_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME] = pf_mode_cookie('denied', 'cookieyes');

        return pf_mode_gate_sends(pf_mode_cookie('not-required'), null, false)
            ? true
            : 'the decision saved at checkout decides for a stranger\'s request';
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'A not-required decision can be written onto an order',
    /** @return bool|string */
    function () {
        $encoded = pixelflow_encode_consent_cookie(
            [
                'state'     => 'not-required',
                'source'    => 'consent_mode_disabled',
                'timestamp' => 1764590000000,
            ]
        );
        $decoded = $encoded === '' ? null : pixelflow_decode_consent_cookie($encoded);

        return ($decoded['state'] ?? '') === 'not-required' ? true : 'expected the order meta to round-trip not-required';
    },
    $failures,
    $passes
);

pf_run_mode_case(
    'Consent mode enabled: a denied cookie still skips the send',
    /** @return bool|string */
    function () {
        $_COOKIE[PIXELFLOW_CONSENT_COOKIE_NAME] = pf_mode_cookie('denied', 'cookieyes');

        return pf_mode_gate_sends() ? 'denied must still block' : true;
    },
    $failures,
    $passes
);

echo "\n{$passes} passed, " . count($failures) . " failed\n";

exit(count($failures) > 0 ? 1 : 0);
