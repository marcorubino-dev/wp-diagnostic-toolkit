<?php

/**
 * Lightweight CLI tests for plugin dependency diagnostics.
 */

require_once __DIR__ . '/../includes/Core/DiagnosticInterface.php';
require_once __DIR__ . '/../includes/Diagnostics/PluginConflictDiagnostic.php';

$GLOBALS['wpdt_conflict_plugins'] = array();
$GLOBALS['wpdt_conflict_active'] = array();
$GLOBALS['wpdt_conflict_network'] = array();
$GLOBALS['wpdt_conflict_multisite'] = false;

function get_plugins()
{
    return $GLOBALS['wpdt_conflict_plugins'];
}

function get_option($name, $default = false)
{
    return 'active_plugins' === $name ? $GLOBALS['wpdt_conflict_active'] : $default;
}

function get_site_option($name, $default = false)
{
    return 'active_sitewide_plugins' === $name ? $GLOBALS['wpdt_conflict_network'] : $default;
}

function is_multisite()
{
    return $GLOBALS['wpdt_conflict_multisite'];
}

function wpdt_conflict_assert($condition, $message)
{
    if (! $condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }

    echo 'PASS: ' . $message . PHP_EOL;
}

function wpdt_conflict_result(array $results, $id)
{
    foreach ($results as $result) {
        if ($id === $result['id']) {
            return $result;
        }
    }

    return null;
}

$GLOBALS['wpdt_conflict_plugins'] = array(
    'shop/shop.php' => array('Name' => 'Shop', 'RequiresPlugins' => 'woocommerce, gateway-core'),
    'woocommerce/woocommerce.php' => array('Name' => 'WooCommerce'),
    'gateway-core/gateway.php' => array('Name' => 'Gateway Core'),
    'simple-tool.php' => array('Name' => 'Simple Tool'),
);
$GLOBALS['wpdt_conflict_active'] = array(
    'shop/shop.php',
    'woocommerce/woocommerce.php',
    'simple-tool.php',
);

$diagnostic = new \WPDT\Diagnostics\PluginConflictDiagnostic();
$results = $diagnostic->run();

$expected_ids = array(
    'plugin_conflicts.declared_dependencies',
    'plugin_conflicts.conflict_verification_boundary',
);
$actual_ids = array_column($results, 'id');
sort($expected_ids);
sort($actual_ids);
wpdt_conflict_assert($expected_ids === $actual_ids, 'returns the complete stable result ID set');

$dependency_result = wpdt_conflict_result($results, 'plugin_conflicts.declared_dependencies');
wpdt_conflict_assert('warning' === $dependency_result['status'], 'flags unresolved declared dependencies');
wpdt_conflict_assert(false !== strpos($dependency_result['value'], '1 inactive'), 'distinguishes installed but inactive dependencies');
wpdt_conflict_assert(false !== strpos($dependency_result['evidence']['summary'], 'installed but inactive'), 'includes evidence for the inactive dependency');
wpdt_conflict_assert('info' === wpdt_conflict_result($results, 'plugin_conflicts.conflict_verification_boundary')['status'], 'keeps generic runtime conflict verification explicitly informational');

$GLOBALS['wpdt_conflict_active'][] = 'gateway-core/gateway.php';
$results = $diagnostic->run();
wpdt_conflict_assert('pass' === wpdt_conflict_result($results, 'plugin_conflicts.declared_dependencies')['status'], 'passes when all declared dependencies are active');

$GLOBALS['wpdt_conflict_plugins']['shop/shop.php']['RequiresPlugins'] = 'woocommerce, missing-addon';
$results = $diagnostic->run();
wpdt_conflict_assert('warning' === wpdt_conflict_result($results, 'plugin_conflicts.declared_dependencies')['status'], 'detects a dependency that is not installed');
wpdt_conflict_assert(false !== strpos(wpdt_conflict_result($results, 'plugin_conflicts.declared_dependencies')['value'], '1 missing'), 'counts missing dependencies');

$GLOBALS['wpdt_conflict_plugins']['shop/shop.php']['RequiresPlugins'] = '';
$results = $diagnostic->run();
wpdt_conflict_assert('info' === wpdt_conflict_result($results, 'plugin_conflicts.declared_dependencies')['status'], 'reports unknown coverage when active plugins declare no standard dependencies');

echo 'All plugin conflict diagnostic tests passed.' . PHP_EOL;
