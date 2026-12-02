<?php
/**
 * A form event takes its city, state, postcode and country only from the form's own fields: a
 * pf_loc cookie on the request, which PixelFlow no longer writes, has no effect. Runs with no WC().
 *
 * The WooCommerce request path is covered in test-current-user-customer-data.php.
 *
 * Run: php tests/test-form-location.php
 */

declare(strict_types=1);

// These cases send events, which needs the API address a built plugin carries.
define('PIXELFLOW_CONFIG_FILE', __DIR__ . '/fixtures/config.php');

require_once __DIR__ . '/bootstrap-forms.php';

$failures = [];
$passes   = 0;

function wp_create_nonce($action = -1)
{
    return 'nonce';
}

function wp_send_json_success($data = null)
{
    $GLOBALS['__pf_json'] = ['success' => true, 'data' => $data];
}

/** pf_loc as an older browser script wrote it: each field already hashed. */
function pf_loc_values(): array
{
    return [
        'ct'      => hash('sha256', 'berlin'),
        'st'      => hash('sha256', 'be'),
        'zp'      => hash('sha256', '10115'),
        'country' => hash('sha256', 'de'),
    ];
}

/** Makes the request carry a pf_loc cookie, which the plugin must ignore. */
function pf_with_loc_cookie(?array $values = null): void
{
    $_COOKIE['pf_loc'] = (string) json_encode($values ?? pf_loc_values());
}

/** Reads the debug log written by this case. */
function pf_debug_log(): string
{
    $path = pixelflow_get_debug_log_path();

    return $path !== '' && file_exists($path) ? (string) file_get_contents($path) : '';
}

// ---------------------------------------------------------------------
// Form events
// ---------------------------------------------------------------------

/** Location keys of a customerData array. */
function pf_location_keys(array $customer): array
{
    return array_values(array_intersect(['ct', 'st', 'zp', 'country'], array_keys($customer)));
}

pf_forms_case('An email-only form on a request carrying pf_loc sends no location', function () {
    pf_with_visitor_cookie();
    pf_with_loc_cookie();
    $outcome = PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission([
        'fields' => [['key' => 'your-email', 'type' => 'email', 'label' => 'Email', 'value' => 'ada@example.test']],
    ]));
    $event   = pf_only_event();

    if ($outcome !== 'sent' || $event === null) {
        return "outcome {$outcome}";
    }
    if (pf_location_keys($event['customerData']) !== []) {
        return 'customerData ' . json_encode($event['customerData']);
    }

    return isset($event['customerData']['em']) ? true : 'the email was lost';
}, $failures, $passes);

pf_forms_case('A city field of the form is sent hashed and the other three keys are absent', function () {
    pf_with_visitor_cookie();
    pf_with_loc_cookie();
    PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission([
        'fields' => [
            ['key' => 'your-email', 'type' => 'email', 'label' => 'Email', 'value' => 'ada@example.test'],
            ['key' => 'your-city', 'type' => 'city', 'label' => 'City', 'value' => 'Paris'],
        ],
    ]));
    $customer = pf_only_event()['customerData'] ?? [];
    $form_ct  = hash('sha256', pixelflow_normalize_city('Paris'));

    if (($customer['ct'] ?? null) !== $form_ct) {
        return 'ct is not the form\'s: ' . json_encode($customer['ct'] ?? null);
    }

    return pf_location_keys($customer) === ['ct'] ? true : 'customerData ' . json_encode($customer);
}, $failures, $passes);

pf_forms_case('A form with no cookie sends no location', function () {
    pf_with_visitor_cookie();
    PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission());
    $customer = pf_only_event()['customerData'] ?? null;

    if ($customer === null) {
        return 'no event was sent';
    }

    return pf_location_keys($customer) === [] ? true : 'customerData ' . json_encode($customer);
}, $failures, $passes);

pf_forms_case('A held submission flushed on a request carrying pf_loc sends no location', function () {
    pf_banner_unanswered();
    $outcome = PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission());
    if ($outcome !== 'held') {
        return "outcome {$outcome}";
    }

    pf_decide('granted');
    pf_with_loc_cookie();
    PixelFlow_Form_Dispatcher::resolve_held();
    $customer = pf_only_event()['customerData'] ?? null;

    if ($customer === null) {
        return 'no event was sent after the grant';
    }

    return pf_location_keys($customer) === [] ? true : 'customerData ' . json_encode($customer);
}, $failures, $passes);

pf_forms_case('The debug log names no location key the form did not provide', function () {
    $GLOBALS['__pf_options']['pixelflow_debug_log_key']                          = 'formslocation' . getmypid();
    $GLOBALS['__pf_options']['pixelflow_general_options']['forms_debug_enabled'] = 1;
    @unlink(pixelflow_get_debug_log_path());
    pf_with_visitor_cookie();
    pf_with_loc_cookie();
    PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission());
    $log = pf_debug_log();
    @unlink(pixelflow_get_debug_log_path());

    $entry = json_decode(trim(explode("\n---", $log)[0]), true);
    if ( ! is_array($entry) || ! isset($entry['identifiers'])) {
        return 'no identifiers in the log: ' . $log;
    }
    $location = pf_location_keys(array_flip((array) $entry['identifiers']));

    return $location === [] && in_array('em', (array) $entry['identifiers'], true)
        ? true
        : 'identifiers ' . json_encode($entry['identifiers']);
}, $failures, $passes);

pf_forms_case('A denied submission reports the same blocked row with or without the cookie', function () {
    pf_decide('denied');
    PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission());
    $without = pf_blocked_rows();

    pf_forms_reset();
    pf_decide('denied');
    pf_with_loc_cookie();
    PixelFlow_Form_Dispatcher::dispatch(pf_contact_submission());
    $with = pf_blocked_rows();

    if (count($without) !== 1 || pf_sent_events() !== []) {
        return 'expected one blocked row and no event, rows ' . json_encode($without);
    }
    unset($without[0]['time'], $with[0]['time'], $without[0]['blocked_at'], $with[0]['blocked_at']);

    return $with == $without ? true : 'the row changed: ' . json_encode($with) . ' vs ' . json_encode($without);
}, $failures, $passes);

pf_forms_finish($failures, $passes);
