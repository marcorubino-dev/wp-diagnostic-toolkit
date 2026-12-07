<?php

/**
 * Lightweight CLI tests for update and compatibility diagnostics.
 *
 * Run from the repository root: php tests/UpdatesCompatibilityDiagnosticTest.php
 */

require_once __DIR__ . '/../includes/Core/DiagnosticInterface.php';
require_once __DIR__ . '/../includes/Diagnostics/UpdatesCompatibilityDiagnostic.php';

$GLOBALS['wpdt_update_plugins'] = array();
$GLOBALS['wpdt_update_themes'] = array();
$GLOBALS['wpdt_update_plugin_transient'] = (object) array('response' => array());
$GLOBALS['wpdt_update_theme_transient'] = (object) array('response' => array());
$GLOBALS['wpdt_update_core_transient'] = (object) array('updates' => array());
$GLOBALS['wpdt_update_auto'] = array('core' => false, 'plugin' => false, 'theme' => false);
$GLOBALS['wpdt_update_php'] = '8.2.0';
$GLOBALS['wpdt_update_wp'] = '6.7.0';

class WPDT_Update_Test_Theme
{
    private $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function get($field)
    {
        return isset($this->data[$field]) ? $this->data[$field] : '';
    }
}

function get_plugins()
{
    return $GLOBALS['wpdt_update_plugins'];
}

function wp_get_themes()
{
    return $GLOBALS['wpdt_update_themes'];
}

function get_site_transient($name)
{
    if ('update_plugins' === $name) {
        return $GLOBALS['wpdt_update_plugin_transient'];
    }
    if ('update_themes' === $name) {
        return $GLOBALS['wpdt_update_theme_transient'];
    }
    if ('update_core' === $name) {
        return $GLOBALS['wpdt_update_core_transient'];
    }

    return false;
}

function wp_is_auto_update_enabled_for_type($type)
{
    return !empty($GLOBALS['wpdt_update_auto'][$type]);
}

function get_bloginfo($show)
{
    return 'version' === $show ? $GLOBALS['wpdt_update_wp'] : '';
}

function wpdt_update_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }

    echo 'PASS: ' . $message . PHP_EOL;
}

function wpdt_update_result(array $results, $id)
{
    foreach ($results as $result) {
        if ($id === $result['id']) {
            return $result;
        }
    }

    return null;
}

$diagnostic = new \\WPDT\\Diagnostics\\UpdatesCompatibilityDiagnostic();
$results = $diagnostic->run();

$expected_ids = array(
    'updates_compatibility.core_updates',
    'updates_compatibility.plugin_updates',
    'updates_compatibility.theme_updates',
    'updates_compatibility.declared_requirements',
    'updates_compatibility.core_auto_updates',
    'updates_compatibility.plugin_auto_updates',
    'updates_compatibility.theme_auto_updates',
);
$actual_ids = array_column($results, 'id');
sort($expected_ids);
sort($actual_ids);
wpdt_update_assert($expected_ids === $actual_ids, 'returns the complete stable check ID set');
wpdt_update_assert('pass' === wpdt_update_result($results, 'updates_compatibility.core_updates')['status'], 'reports no core upgrade when the cached response has no upgrade entry');
wpdt_update_assert('0 available' === wpdt_update_result($results, 'updates_compatibility.plugin_updates')['value'], 'reports zero installed plugin updates');
wpdt_update_assert('0 available' === wpdt_update_result($results, 'updates_compatibility.theme_updates')['value'], 'reports zero installed theme updates');

$GLOBALS['wpdt_update_plugins'] = array(
    'active/active.php' => array('Name' => 'Active plugin', 'RequiresPHP' => '8.0', 'RequiresWP' => '6.5'),
    'inactive/inactive.php' => array('Name' => 'Inactive plugin', 'RequiresPHP' => '8.3', 'RequiresWP' => '6.8'),
    'unknown/unknown.php' => array('Name' => 'Unknown plugin'),
);
$GLOBALS['wpdt_update_themes'] = array(
    'example-theme' => new WPDT_Update_Test_Theme(array(
        'Name' => 'Example theme',
        'RequiresPHP' => '7.4',
        'RequiresWP' => '6.0',
    )),
);
$GLOBALS['wpdt_update_plugin_transient'] = (object) array(
    'response' => array(
        'active/active.php' => (object) array(),
        'inactive/inactive.php' => (object) array(),
        'not-installed/not-installed.php' => (object) array(),
    ),
);
$GLOBALS['wpdt_update_theme_transient'] = (object) array(
    'response' => array(
        'example-theme' => (object) array('new_version' => '2.0'),
        'not-installed-theme' => (object) array('new_version' => '3.0'),
    ),
);
$GLOBALS['wpdt_update_core_transient'] = (object) array(
    'updates' => array((object) array('response' => 'upgrade', 'version' => '6.8.1')),
);
$GLOBALS['wpdt_update_auto'] = array('core' => true, 'plugin' => false, 'theme' => true);
$GLOBALS['wpdt_update_php'] = '8.2.0';
$GLOBALS['wpdt_update_wp'] = '6.7.0';

$results = $diagnostic->run();
wpdt_update_assert('warning' === wpdt_update_result($results, 'updates_compatibility.core_updates')['status'], 'detects a reported WordPress core upgrade');
wpdt_update_assert('6.8.1' === wpdt_update_result($results, 'updates_compatibility.core_updates')['value'], 'reports the available core version');
wpdt_update_assert('2 available' === wpdt_update_result($results, 'updates_compatibility.plugin_updates')['value'], 'counts updates for installed active and inactive plugins only');
wpdt_update_assert('1 available' === wpdt_update_result($results, 'updates_compatibility.theme_updates')['value'], 'counts updates for installed themes only');
wpdt_update_assert('warning' === wpdt_update_result($results, 'updates_compatibility.declared_requirements')['status'], 'detects declared PHP and WordPress minimum requirements above the runtime');
wpdt_update_assert('Enabled' === wpdt_update_result($results, 'updates_compatibility.core_auto_updates')['value'], 'reports enabled core automatic updates');
wpdt_update_assert('Disabled' === wpdt_update_result($results, 'updates_compatibility.plugin_auto_updates')['value'], 'reports disabled plugin automatic updates');
wpdt_update_assert('Enabled' === wpdt_update_result($results, 'updates_compatibility.theme_auto_updates')['value'], 'reports enabled theme automatic updates');
wpdt_update_assert(
    false !== strpos(wpdt_update_result($results, 'updates_compatibility.declared_requirements')['value'], '1 component(s) without requirement metadata'),
    'distinguishes missing requirement metadata from a confirmed compatibility conflict'
);

$GLOBALS['wpdt_update_core_transient'] = false;
$GLOBALS['wpdt_update_plugin_transient'] = false;
$GLOBALS['wpdt_update_theme_transient'] = false;
$results = $diagnostic->run();
wpdt_update_assert('info' === wpdt_update_result($results, 'updates_compatibility.core_updates')['status'], 'treats unavailable core update data as unknown');
wpdt_update_assert('info' === wpdt_update_result($results, 'updates_compatibility.plugin_updates')['status'], 'treats unavailable plugin update data as unknown');
wpdt_update_assert('info' === wpdt_update_result($results, 'updates_compatibility.theme_updates')['status'], 'treats unavailable theme update data as unknown');

echo 'All updates and compatibility diagnostic tests passed.' . PHP_EOL;
