<?php

/**
 * Lightweight CLI tests for multilingual and WooCommerce diagnostics.
 *
 * Run from the repository root: php tests/MultilingualWooCommerceDiagnosticTest.php
 */

require_once __DIR__ . '/../includes/Core/DiagnosticInterface.php';
require_once __DIR__ . '/../includes/Diagnostics/MultilingualWooCommerceDiagnostic.php';

$GLOBALS['wpdt_multilingual_plugins'] = array();
$GLOBALS['wpdt_multilingual_active_plugins'] = array();
$GLOBALS['wpdt_multilingual_inventory_available'] = true;

function get_option($name, $default = false)
{
    return 'active_plugins' === $name
        ? $GLOBALS['wpdt_multilingual_active_plugins']
        : $default;
}

function is_multisite()
{
    return false;
}

function get_plugins()
{
    return $GLOBALS['wpdt_multilingual_inventory_available']
        ? $GLOBALS['wpdt_multilingual_plugins']
        : false;
}

function wpdt_multilingual_check($condition, $message)
{
    if (! $condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }

    echo 'PASS: ' . $message . PHP_EOL;
}

function wpdt_multilingual_assert_evidence($results)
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

        wpdt_multilingual_check($valid, 'result ' . $index . ' exposes valid structured evidence');
    }
}

$diagnostic = new \WPDT\Diagnostics\MultilingualWooCommerceDiagnostic();
$results = $diagnostic->run();
wpdt_multilingual_assert_evidence($results);

$expected_ids = array(
    'multilingual_woocommerce.woocommerce_detected',
    'multilingual_woocommerce.multilingual_plugin_detection',
    'multilingual_woocommerce.cart_session_scope',
    'multilingual_woocommerce.translation_mapping',
);
$actual_ids = array_column($results, 'id');
sort($expected_ids);
sort($actual_ids);

wpdt_multilingual_check(
    $expected_ids === $actual_ids,
    'declares the complete stable multilingual and WooCommerce check ID set'
);
wpdt_multilingual_check(
    'Not installed' === $results[0]['value'],
    'reports WooCommerce as unavailable when it is not installed'
);
wpdt_multilingual_check(
    'None installed' === $results[1]['value'],
    'reports no multilingual integration when none is installed'
);

$GLOBALS['wpdt_multilingual_plugins'] = array(
    'woocommerce/woocommerce.php' => array('Name' => 'WooCommerce'),
    'polylang/polylang.php' => array('Name' => 'Polylang'),
);
$GLOBALS['wpdt_multilingual_active_plugins'] = array(
    'woocommerce/woocommerce.php',
    'polylang/polylang.php',
);

$results = $diagnostic->run();
$actual_ids = array_column($results, 'id');
sort($actual_ids);

wpdt_multilingual_check(
    $expected_ids === $actual_ids,
    'keeps the same stable IDs when integrations are active'
);
wpdt_multilingual_check(
    'pass' === $results[0]['status'],
    'detects active WooCommerce without changing the check identity'
);
wpdt_multilingual_check(
    'pass' === $results[1]['status'],
    'detects an active multilingual integration without changing the check identity'
);

$GLOBALS['wpdt_multilingual_inventory_available'] = false;
$GLOBALS['wpdt_multilingual_plugins'] = array();
$GLOBALS['wpdt_multilingual_active_plugins'] = array();
$results = $diagnostic->run();
wpdt_multilingual_assert_evidence($results);
wpdt_multilingual_check(
    'Inventory unavailable' === $results[0]['value'],
    'does not report WooCommerce as absent when plugin inventory is unavailable'
);
wpdt_multilingual_check(
    'Inventory unavailable' === $results[1]['value'],
    'does not report multilingual integrations as absent when plugin inventory is unavailable'
);

$GLOBALS['wpdt_multilingual_inventory_available'] = true;
$GLOBALS['wpdt_multilingual_plugins'] = array(
    'woocommerce/woocommerce.php' => array('Name' => 'WooCommerce'),
    'polylang/polylang.php' => array('Name' => 'Polylang'),
);
$GLOBALS['wpdt_multilingual_active_plugins'] = array();
$results = $diagnostic->run();
wpdt_multilingual_assert_evidence($results);
wpdt_multilingual_check(
    'Installed; inactive' === $results[0]['value'],
    'distinguishes installed inactive WooCommerce from an absent plugin'
);
wpdt_multilingual_check(
    'info' === $results[1]['status'],
    'does not report installed inactive multilingual plugins as active'
);

echo 'All multilingual and WooCommerce diagnostic tests passed.' . PHP_EOL;
