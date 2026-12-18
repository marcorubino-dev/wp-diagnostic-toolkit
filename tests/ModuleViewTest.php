<?php

/**
 * CLI regression tests for the individual module template.
 *
 * Run from the repository root: php tests/ModuleViewTest.php
 */

define('ABSPATH', __DIR__ . '/');

function esc_attr($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function esc_html($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function esc_textarea($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$passed = 0;
$failed = 0;

function wpdt_module_check($condition, $message)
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

function wpdt_render_module($diagnostic)
{
    $page_description = 'Module regression fixture.';
    $module_path = __DIR__ . '/../includes/Admin/module.php';

    ob_start();
    include $module_path;
    return ob_get_clean();
}

$output = wpdt_render_module(array(
    'name' => 'Test Module',
    'results' => array(
        array(
            'id' => 'environment.php_version',
            'module' => 'environment',
            'name' => 'Passing check',
            'status' => 'pass',
            'description' => 'A passing check.',
        ),
        array(
            'name' => 'Warning check',
            'status' => 'warning',
            'description' => 'A warning check.',
        ),
        array(
            'name' => 'Skipped check',
            'status' => 'skipped',
            'outcome' => 'skipped',
            'description' => 'A skipped check.',
        ),
        array(
            'name' => 'Execution error',
            'status' => 'warning',
            'outcome' => 'error',
            'description' => 'A diagnostic execution error.',
        ),
        array(
            'name' => 'Unclassified check',
            'status' => 'unknown',
            'description' => 'A check with an unknown status.',
        ),
    ),
));

wpdt_module_check(
    strpos($output, '2 of 5 checks completed') !== false,
    'shows completed checks separately from skipped, errored, and unclassified checks'
);

wpdt_module_check(
    strpos($output, 'Completed checks: 2') !== false,
    'includes the completed-check count in the copied module report'
);

wpdt_module_check(
    strpos($output, 'Skipped: 1') !== false
        && strpos($output, 'Diagnostic errors: 1') !== false
        && strpos($output, 'Unclassified: 1') !== false,
    'preserves distinct skipped, diagnostic-error, and unclassified categories in the copied report'
);

wpdt_module_check(
    strpos($output, 'Passed: 1') !== false
        && strpos($output, 'Info: 0') !== false
        && strpos($output, 'Warnings: 1') !== false
        && strpos($output, 'Critical: 0') !== false,
    'includes the complete status breakdown in the copied module report'
);

wpdt_module_check(
    strpos($output, 'Completed checks: 2') !== false,
    'calculates completed checks after classifying the module results'
);

wpdt_module_check(
    strpos($output, 'Module: environment') !== false
        && strpos($output, 'Check ID: environment.php_version') !== false,
    'includes module and stable check identifiers in the copied report'
);


$boolean_output = wpdt_render_module(array(
    'name' => 'Boolean Values',
    'results' => array(
        array(
            'id' => 'environment.feature_enabled',
            'module' => 'environment',
            'name' => 'Feature enabled',
            'status' => 'pass',
            'value' => true,
            'description' => 'The feature is enabled.',
        ),
        array(
            'id' => 'environment.feature_disabled',
            'module' => 'environment',
            'name' => 'Feature disabled',
            'status' => 'pass',
            'value' => false,
            'description' => 'The feature is disabled.',
        ),
    ),
));

wpdt_module_check(
    strpos($boolean_output, '<td>true</td>') !== false
        && strpos($boolean_output, '<td>false</td>') !== false
        && strpos($boolean_output, 'Observed value: true') !== false
        && strpos($boolean_output, 'Observed value: false') !== false,
    'renders true and false explicitly in the module table and copied report'
);


$edge_values_output = wpdt_render_module(array(
    'name' => 'Value edge cases',
    'results' => array(
        array('name' => 'Null value', 'status' => 'pass', 'value' => null, 'description' => 'Null is explicit.'),
        array('name' => 'Zero value', 'status' => 'pass', 'value' => 0, 'description' => 'Zero is explicit.'),
        array('name' => 'False value', 'status' => 'pass', 'value' => false, 'description' => 'False is explicit.'),
        array('name' => 'Empty value', 'status' => 'pass', 'value' => '', 'description' => 'Empty string is explicit.'),
    ),
));

wpdt_module_check(
    strpos($edge_values_output, '<td>null</td>') !== false
        && strpos($edge_values_output, '<td>0</td>') !== false
        && strpos($edge_values_output, '<td>false</td>') !== false
        && strpos($edge_values_output, '<td>&quot;&quot;</td>') !== false,
    'distinguishes null, zero, false, and empty string in the module table'
);
wpdt_module_check(
    strpos($edge_values_output, 'Observed value: null') !== false
        && strpos($edge_values_output, 'Observed value: 0') !== false
        && strpos($edge_values_output, 'Observed value: false') !== false
        && strpos($edge_values_output, 'Observed value: &quot;&quot;') !== false,
    'preserves all explicit edge-case values in the copied module report'
);

$structured_evidence_output = wpdt_render_module(array(
    'name' => 'Structured Evidence',
    'results' => array(
        array(
            'name' => 'Cache inspection',
            'status' => 'pass',
            'description' => 'Cache is configured.',
            'evidence' => 'The cache configuration was inspected.',
            'evidence_data' => array(
                'schema' => 'wpdt.evidence.v1',
                'summary' => 'Cache configuration was inspected.',
                'source' => 'wp-config.php',
                'method' => 'constant inspection',
                'observed_value' => false,
                'limitations' => array('Runtime cache hit rate was not measured.'),
            ),
        ),
    ),
));

wpdt_module_check(
    strpos($structured_evidence_output, 'Evidence data (JSON):') !== false
        && strpos($structured_evidence_output, '&quot;schema&quot;: &quot;wpdt.evidence.v1&quot;') !== false
        && strpos($structured_evidence_output, '&quot;observed_value&quot;: false') !== false
        && strpos($structured_evidence_output, 'Runtime cache hit rate was not measured.') !== false,
    'includes the complete structured evidence payload in the copied module report'
);

echo PHP_EOL . sprintf('%d passed, %d failed.', $passed, $failed) . PHP_EOL;
exit($failed === 0 ? 0 : 1);
