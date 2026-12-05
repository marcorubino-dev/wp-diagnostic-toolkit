<?php

/**
 * Lightweight CLI tests for environment diagnostics; WordPress APIs are stubbed.
 *
 * Run from the repository root: php tests/EnvironmentDiagnosticTest.php
 */

require_once __DIR__ . '/../includes/Core/DiagnosticInterface.php';
require_once __DIR__ . '/../includes/Diagnostics/EnvironmentDiagnostic.php';

$GLOBALS['wpdb'] = new class {
    public function db_version()
    {
        return '8.0.36';
    }
};

$GLOBALS['wpdt_environment_home_url'] = 'https://example.test';
$GLOBALS['wpdt_environment_site_url'] = 'https://example.test/wp';
$GLOBALS['wpdt_environment_response'] = array('response' => array('code' => 200));

if (! defined('WP_DEBUG')) {
    define('WP_DEBUG', false);
}

function get_home_url()
{
    return $GLOBALS['wpdt_environment_home_url'];
}

function home_url($path = '')
{
    return rtrim($GLOBALS['wpdt_environment_home_url'], '/') . '/' . ltrim($path, '/');
}

function get_site_url()
{
    return $GLOBALS['wpdt_environment_site_url'];
}

function get_bloginfo($show)
{
    return '6.8.2';
}

function wp_parse_url($url, $component = -1)
{
    return parse_url($url, $component);
}

function wp_remote_get($url, $args = array())
{
    $GLOBALS['wpdt_environment_last_request'] = array('url' => $url, 'args' => $args);
    return $GLOBALS['wpdt_environment_response'];
}

function is_wp_error($thing)
{
    return $thing instanceof WP_Error;
}

function wp_remote_retrieve_response_code($response)
{
    return isset($response['response']['code']) ? $response['response']['code'] : 0;
}

class WP_Error
{
    private $message;

    public function __construct($code, $message)
    {
        $this->message = $message;
    }

    public function get_error_message()
    {
        return $this->message;
    }
}

$passed = 0;
$failed = 0;

function wpdt_environment_check($condition, $message)
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo 'PASS: ' . $message . PHP_EOL;
        return;
    }

    $failed++;
    fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
}

function wpdt_environment_assert_stable_ids($results)
{
    $expected_ids = array(
        'environment.wordpress_version',
        'environment.php_version',
        'environment.database_version',
        'environment.wp_debug',
        'environment.wp_memory_limit',
        'environment.home_url_https',
        'environment.site_url_https',
        'environment.loopback_request',
    );
    $actual_ids = array_column($results, 'id');
    sort($expected_ids);
    sort($actual_ids);
    wpdt_environment_check($expected_ids === $actual_ids, 'declares the complete stable environment check ID set');
}

function wpdt_environment_result($results, $name)
{
    foreach ($results as $result) {
        if ($name === $result['name']) {
            return $result;
        }
    }

    return null;
}

function wpdt_environment_assert_structured_evidence($results)
{
    foreach ($results as $index => $result) {
        $evidence = isset($result['evidence']) ? $result['evidence'] : null;
        $valid = is_array($evidence)
            && isset($evidence['schema'], $evidence['summary'], $evidence['source'], $evidence['method'], $evidence['limitations'])
            && 'wpdt.evidence.v1' === $evidence['schema']
            && is_string($evidence['summary'])
            && '' !== $evidence['summary']
            && is_string($evidence['source'])
            && '' !== $evidence['source']
            && is_string($evidence['method'])
            && '' !== $evidence['method']
            && array_key_exists('observed_value', $evidence)
            && (is_scalar($evidence['observed_value']) || null === $evidence['observed_value'])
            && is_array($evidence['limitations']);

        if ($valid) {
            foreach ($evidence['limitations'] as $limitation) {
                $valid = $valid && is_string($limitation) && '' !== $limitation;
            }
        }

        wpdt_environment_check(
            $valid,
            'result ' . $index . ' exposes valid structured evidence'
        );
    }
}

$diagnostic = new \WPDT\Diagnostics\EnvironmentDiagnostic();

$GLOBALS['wpdt_environment_response'] = array('response' => array('code' => 200));
$results = $diagnostic->run();
wpdt_environment_assert_structured_evidence($results);
wpdt_environment_assert_stable_ids($results);

wpdt_environment_check('6.8.2' === wpdt_environment_result($results, 'WordPress version')['value'], 'reports the WordPress version');
wpdt_environment_check('8.0.36' === wpdt_environment_result($results, 'Database version')['value'], 'reports the database version');
$loopback = wpdt_environment_result($results, 'Loopback request');
wpdt_environment_check('pass' === $loopback['status'], 'classifies a successful loopback response as pass');
wpdt_environment_check(
    $loopback['evidence']['schema'] === 'wpdt.evidence.v1'
        && $loopback['evidence']['source'] === 'wp_remote_get'
        && $loopback['evidence']['method'] === 'WordPress HTTP API GET request'
        && $loopback['evidence']['observed_value'] === 200,
    'reports successful loopback evidence with source, method, and HTTP status'
);
wpdt_environment_check(!empty($loopback['evidence']['limitations']), 'documents the limits of a successful loopback response');
$php_version_result = wpdt_environment_result($results, 'PHP version');
wpdt_environment_check(
    isset($php_version_result['evidence']['schema'])
        && $php_version_result['evidence']['schema'] === 'wpdt.evidence.v1'
        && $php_version_result['evidence']['source'] === 'PHP_VERSION'
        && $php_version_result['evidence']['observed_value'] === PHP_VERSION,
    'reports PHP version evidence with explicit source, method, and observed value'
);
wpdt_environment_check('pass' === wpdt_environment_result($results, 'Home URL HTTPS')['status'], 'detects an HTTPS home URL');
wpdt_environment_check('pass' === wpdt_environment_result($results, 'Site URL HTTPS')['status'], 'detects an HTTPS site URL');
wpdt_environment_check(5 === $GLOBALS['wpdt_environment_last_request']['args']['timeout'], 'uses the configured loopback timeout');
wpdt_environment_check(true === $GLOBALS['wpdt_environment_last_request']['args']['reject_unsafe_urls'], 'enables WordPress unsafe-URL rejection for the loopback request');
wpdt_environment_check(1024 === $GLOBALS['wpdt_environment_last_request']['args']['limit_response_size'], 'limits the loopback response body to 1 KB');

$GLOBALS['wpdt_environment_response'] = array('response' => array('code' => 302));
$results = $diagnostic->run();
wpdt_environment_assert_structured_evidence($results);
$loopback = wpdt_environment_result($results, 'Loopback request');
wpdt_environment_check('warning' === $loopback['status'], 'classifies a loopback redirect as warning');
wpdt_environment_check(
    302 === $loopback['evidence']['observed_value']
        && strpos($loopback['evidence']['limitations'][0], 'final destination') !== false,
    'records the redirect status and its evaluation limitation'
);

$GLOBALS['wpdt_environment_response'] = array('response' => array('code' => 404));
$results = $diagnostic->run();
wpdt_environment_assert_structured_evidence($results);
wpdt_environment_check('warning' === wpdt_environment_result($results, 'Loopback request')['status'], 'classifies a loopback 4xx response as warning');

$GLOBALS['wpdt_environment_response'] = array('response' => array('code' => 503));
$results = $diagnostic->run();
wpdt_environment_assert_structured_evidence($results);
wpdt_environment_check('critical' === wpdt_environment_result($results, 'Loopback request')['status'], 'classifies a loopback 5xx response as critical');

$GLOBALS['wpdt_environment_response'] = array('response' => array('code' => 0));
$results = $diagnostic->run();
wpdt_environment_assert_structured_evidence($results);
wpdt_environment_check('warning' === wpdt_environment_result($results, 'Loopback request')['status'], 'does not treat a missing HTTP status as a successful loopback');

$GLOBALS['wpdt_environment_response'] = array('response' => array('code' => 103));
$results = $diagnostic->run();
wpdt_environment_assert_structured_evidence($results);
wpdt_environment_check('warning' === wpdt_environment_result($results, 'Loopback request')['status'], 'does not treat an informational HTTP status as a completed loopback response');

$GLOBALS['wpdt_environment_response'] = new WP_Error('http_request_failed', 'Connection timed out');
$results = $diagnostic->run();
wpdt_environment_assert_structured_evidence($results);
$loopback = wpdt_environment_result($results, 'Loopback request');
wpdt_environment_check('warning' === $loopback['status'], 'classifies a failed loopback request as warning');
wpdt_environment_check(
    $loopback['evidence']['schema'] === 'wpdt.evidence.v1'
        && $loopback['evidence']['source'] === 'wp_remote_get'
        && $loopback['evidence']['observed_value'] === null,
    'reports transport failures without exposing raw error details'
);
wpdt_environment_check(!empty($loopback['evidence']['limitations']), 'documents unavailable transport details');

$GLOBALS['wpdt_environment_home_url'] = 'http://example.test';
$GLOBALS['wpdt_environment_site_url'] = 'http://example.test/wp';
$GLOBALS['wpdt_environment_response'] = array('response' => array('code' => 200));
$results = $diagnostic->run();
wpdt_environment_assert_structured_evidence($results);
wpdt_environment_check('warning' === wpdt_environment_result($results, 'Home URL HTTPS')['status'], 'warns when the home URL does not use HTTPS');
wpdt_environment_check('warning' === wpdt_environment_result($results, 'Site URL HTTPS')['status'], 'warns when the site URL does not use HTTPS');

echo PHP_EOL . sprintf('%d passed, %d failed.', $passed, $failed) . PHP_EOL;
exit($failed === 0 ? 0 : 1);
