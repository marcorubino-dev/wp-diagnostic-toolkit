<?php

/**
 * Lightweight CLI tests for RuleResult; no PHPUnit or WordPress bootstrap needed.
 *
 * Run from the repository root: php tests/RuleResultTest.php
 */

require_once __DIR__ . '/../includes/Core/RuleResult.php';
require_once __DIR__ . '/../includes/Core/LegacyResultAdapter.php';

use WPDT\Core\RuleResult;
use WPDT\Core\LegacyResultAdapter;

$passed = 0;
$failed = 0;

function check_result($condition, $message)
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "PASS: " . $message . PHP_EOL;
    } else {
        $failed++;
        echo "FAIL: " . $message . PHP_EOL;
    }
}

function valid_result_data($overrides = array())
{
    return array_merge(
        array(
            'id'             => 'environment.php_version',
            'title'          => 'PHP version',
            'outcome'        => RuleResult::OUTCOME_PASS,
            'severity'       => RuleResult::SEVERITY_NONE,
            'confidence'     => RuleResult::CONFIDENCE_DIRECT,
            'description'    => 'The PHP version meets the configured requirement.',
            'value'          => '8.2.29',
            'recommendation' => null,
            'evidence'       => array('source' => 'PHP_VERSION'),
            'module'         => 'environment',
        ),
        $overrides
    );
}

function expect_invalid_result($data, $message)
{
    try {
        new RuleResult($data);
        check_result(false, $message);
    } catch (InvalidArgumentException $exception) {
        check_result(true, $message);
    }
}

function expect_invalid_legacy_result($adapter, $legacy, $message)
{
    try {
        $adapter->adapt('environment', $legacy);
        check_result(false, $message);
    } catch (InvalidArgumentException $exception) {
        check_result(true, $message);
    }
}

expect_invalid_result(
    valid_result_data(array('module' => 'Environment')),
    'rejects an unstable module identifier'
);
expect_invalid_result(
    valid_result_data(array('module' => '123', 'id' => '123.check')),
    'rejects a numeric-only module identifier'
);

expect_invalid_result(
    valid_result_data(array('module' => 'environment diagnostics')),
    'rejects a module identifier containing spaces'
);
expect_invalid_result(
    valid_result_data(array('recommendation' => array('unexpected'))),
    'rejects a non-string recommendation'
);
expect_invalid_result(
    valid_result_data(array('evidence' => 123)),
    'rejects evidence that is neither a string nor an array'
);
expect_invalid_result(
    valid_result_data(array('evidence' => array('schema' => RuleResult::EVIDENCE_SCHEMA_V1, 'source' => 'PHP_VERSION'))),
    'rejects structured evidence without a summary'
);
expect_invalid_result(
    valid_result_data(array('evidence' => array('schema' => 'wpdt.evidence.v2', 'summary' => 'A summary.'))),
    'rejects an unsupported structured evidence schema'
);
expect_invalid_result(
    valid_result_data(array('evidence' => array('schema' => RuleResult::EVIDENCE_SCHEMA_V1, 'summary' => 'A summary.', 'limitations' => array('')))),
    'rejects empty structured evidence limitations'
);

expect_invalid_result(
    valid_result_data(array('evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'A summary.',
        'unexpected' => 'not part of v1',
    ))),
    'rejects unknown fields in structured evidence'
);
expect_invalid_result(
    valid_result_data(array('evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'A summary.',
        'source' => '   ',
    ))),
    'rejects blank structured evidence sources'
);

expect_invalid_result(
    valid_result_data(array('evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'A summary.',
        'source' => null,
    ))),
    'rejects an explicitly null structured evidence source'
);
expect_invalid_result(
    valid_result_data(array('evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'A summary.',
        'method' => null,
    ))),
    'rejects an explicitly null structured evidence method'
);
expect_invalid_result(
    valid_result_data(array('evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'A summary.',
        'limitations' => null,
    ))),
    'rejects explicitly null structured evidence limitations'
);
expect_invalid_result(
    valid_result_data(array('evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'A summary.',
        'observed_value' => array('not', 'scalar'),
    ))),
    'rejects non-scalar structured observed values'
);

$minimal_structured_evidence = new RuleResult(valid_result_data(array(
    'evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'Only the required summary is available.',
    ),
)));
check_result(
    $minimal_structured_evidence->get('evidence')['summary'] === 'Only the required summary is available.',
    'accepts the documented minimal v1 envelope with optional metadata omitted'
);

$result = new RuleResult(valid_result_data());
check_result($result->get('outcome') === 'pass', 'accepts a valid passing result');
check_result($result->get('severity') === 'none', 'passing result has no severity');
check_result($result->get('confidence') === 'direct', 'preserves direct confidence');
check_result($result->get('error_code') === null, 'defaults the optional error code to null');
check_result($result->to_array()['id'] === 'environment.php_version', 'exports the normalized fields');
check_result($result->get('evidence')['source'] === 'PHP_VERSION', 'preserves structured evidence');

$renamed_result = new RuleResult(valid_result_data(array(
    'title' => 'PHP runtime',
)));
$changed_state_result = new RuleResult(valid_result_data(array(
    'outcome' => RuleResult::OUTCOME_FINDING,
    'severity' => RuleResult::SEVERITY_WARNING,
)));
check_result(
    $renamed_result->get('id') === $result->get('id')
        && $changed_state_result->get('id') === $result->get('id'),
    'keeps check identity independent from title and diagnostic state'
);

$structured_evidence = new RuleResult(valid_result_data(array(
    'evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'PHP runtime version was read.',
        'source' => 'PHP_VERSION',
        'method' => 'PHP runtime constant',
        'observed_value' => '8.2.29',
        'limitations' => array(),
    ),
)));
check_result(
    $structured_evidence->get('evidence')['schema'] === RuleResult::EVIDENCE_SCHEMA_V1,
    'accepts a valid versioned structured evidence record'
);

$unknown_confidence = new RuleResult(valid_result_data(array('confidence' => RuleResult::CONFIDENCE_UNKNOWN)));
check_result($unknown_confidence->get('confidence') === 'unknown', 'accepts unknown confidence');

$inferred_confidence = new RuleResult(valid_result_data(array('confidence' => RuleResult::CONFIDENCE_INFERRED)));
check_result($inferred_confidence->get('confidence') === 'inferred', 'accepts inferred confidence');

$default_confidence = new RuleResult(valid_result_data(array('confidence' => null)));
check_result($default_confidence->get('confidence') === 'unknown', 'defaults omitted confidence to unknown');

expect_invalid_result(
    valid_result_data(array('error_code' => RuleResult::ERROR_CODE_MODULE_OUTPUT)),
    'rejects an error code on a non-error outcome'
);
expect_invalid_result(
    valid_result_data(array('outcome' => RuleResult::OUTCOME_ERROR, 'error_code' => 'unknown_failure')),
    'rejects an unsupported error code'
);
$error_result = new RuleResult(valid_result_data(array(
    'outcome' => RuleResult::OUTCOME_ERROR,
    'severity' => RuleResult::SEVERITY_NONE,
    'error_code' => RuleResult::ERROR_CODE_MODULE_OUTPUT,
)));
check_result($error_result->get('error_code') === 'module_output', 'accepts a supported error code on an error outcome');

$finding = new RuleResult(valid_result_data(array(
    'outcome' => RuleResult::OUTCOME_FINDING,
    'severity' => RuleResult::SEVERITY_WARNING,
)));
check_result($finding->get('outcome') === 'finding', 'accepts a finding with a severity');

expect_invalid_result(
    valid_result_data(array('outcome' => 'healthy-ish')),
    'rejects an unknown outcome'
);
expect_invalid_result(
    valid_result_data(array('severity' => 'urgent')),
    'rejects an unknown severity'
);
expect_invalid_result(
    valid_result_data(array('confidence' => 'speculative')),
    'rejects an unknown confidence value'
);
expect_invalid_result(
    valid_result_data(array('outcome' => 'pass', 'severity' => 'warning')),
    'rejects a passing result with warning severity'
);
expect_invalid_result(
    valid_result_data(array('outcome' => 'finding', 'severity' => 'none')),
    'rejects a finding with no severity'
);
expect_invalid_result(
    valid_result_data(array('outcome' => 'error', 'severity' => 'critical')),
    'rejects an error marked as a confirmed critical finding'
);
expect_invalid_result(
    valid_result_data(array('id' => 'PHP Version')),
    'rejects an unstable identifier format'
);
expect_invalid_result(
    valid_result_data(array('id' => 'php_version')),
    'rejects a check ID without its module namespace'
);
expect_invalid_result(
    valid_result_data(array('id' => 'environment.123_check')),
    'rejects a check ID that does not start with a letter'
);

expect_invalid_result(
    valid_result_data(array('id' => 'plugins.php_version')),
    'rejects an ID namespaced to a different module'
);
expect_invalid_result(
    valid_result_data(array('module' => 'environment.runtime')),
    'rejects a module identifier containing a namespace separator'
);
expect_invalid_result(
    valid_result_data(array('module' => 'environment__runtime')),
    'rejects consecutive separators in a module identifier'
);
expect_invalid_result(
    valid_result_data(array('value' => array('unexpected'))),
    'rejects a non-scalar value'
);

try {
    $result->get('missing');
    check_result(false, 'rejects access to an unknown field');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'rejects access to an unknown field');
}

$adapter = new LegacyResultAdapter();

expect_invalid_legacy_result(
    $adapter,
    array('name' => 'Invalid value', 'status' => 'pass', 'value' => array('unexpected')),
    'adapter rejects a non-scalar legacy value'
);
expect_invalid_legacy_result(
    $adapter,
    array('name' => 'Invalid recommendation', 'status' => 'pass', 'recommendation' => array('unexpected')),
    'adapter rejects a non-string legacy recommendation'
);
expect_invalid_legacy_result(
    $adapter,
    array('name' => 'Invalid evidence', 'status' => 'pass', 'evidence' => new stdClass()),
    'adapter rejects object legacy evidence'
);
expect_invalid_legacy_result(
    $adapter,
    array('name' => 'Invalid description', 'status' => 'pass', 'description' => array('unexpected')),
    'adapter rejects a non-string legacy description instead of silently replacing it'
);

$legacy_pass = $adapter->adapt('environment', array(
    'name' => 'PHP version',
    'value' => '8.2.29',
    'status' => 'pass',
    'description' => 'Version check passed.',
    'recommendation' => 'No action required.',
    'evidence' => 'PHP_VERSION',
));
check_result($legacy_pass->get('id') === 'environment.php_version', 'adapter creates a namespaced check ID when no explicit ID exists');
check_result($legacy_pass->get('outcome') === 'pass', 'adapter maps legacy pass status');
check_result($legacy_pass->get('severity') === 'none', 'adapter maps legacy pass severity');
check_result($legacy_pass->get('confidence') === 'unknown', 'adapter assigns unknown confidence to legacy results');
check_result($legacy_pass->get('value') === '8.2.29', 'adapter preserves legacy value');
check_result($legacy_pass->get('evidence') === 'PHP_VERSION', 'adapter preserves legacy evidence');

$adapter_structured_evidence = array(
    'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
    'summary' => 'The PHP runtime version was read.',
    'source' => 'PHP_VERSION',
    'method' => 'PHP runtime constant',
    'observed_value' => '8.2.29',
    'limitations' => array('Does not assess provider support policy.'),
);
$legacy_structured = $adapter->adapt('environment', array(
    'id' => 'php_version',
    'name' => 'PHP version',
    'status' => 'pass',
    'evidence' => $adapter_structured_evidence,
));
check_result(
    $legacy_structured->get('evidence') === $adapter_structured_evidence,
    'adapter preserves the complete structured evidence envelope without mutation'
);

$legacy_explicit_id = $adapter->adapt('woocommerce', array(
    'id' => 'cart_session_scope',
    'name' => 'Cart session scope',
    'status' => 'warning',
));
check_result($legacy_explicit_id->get('id') === 'woocommerce.cart_session_scope', 'adapter qualifies an unnamespaced legacy ID with its module');

$legacy_namespaced_id = $adapter->adapt('environment', array(
    'id' => 'environment.php_version',
    'name' => 'PHP runtime',
    'status' => 'pass',
));
check_result($legacy_namespaced_id->get('id') === 'environment.php_version', 'adapter preserves an already namespaced legacy ID');

$legacy_info = $adapter->adapt('plugins', array(
    'name' => 'Installed plugins',
    'value' => 12,
    'status' => 'info',
    'description' => 'Total number of installed plugins.',
));
check_result($legacy_info->get('outcome') === 'finding', 'adapter maps legacy info to finding');
check_result($legacy_info->get('severity') === 'info', 'adapter maps legacy info severity');

try {
    $adapter->adapt('environment', array('id' => '123_check', 'name' => 'Numeric check ID', 'status' => 'pass'));
    check_result(false, 'adapter rejects explicit legacy check IDs that start with a digit');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'adapter rejects explicit legacy check IDs that start with a digit');
}

try {
    $adapter->adapt('environment', array('id' => 'plugins.php_version', 'name' => 'PHP version', 'status' => 'pass'));
    check_result(false, 'adapter rejects an explicit legacy ID belonging to another module');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'adapter rejects an explicit legacy ID belonging to another module');
}

try {
    $adapter->adapt('environment', array('id' => 'Invalid ID', 'name' => 'PHP version', 'status' => 'pass'));
    check_result(false, 'adapter rejects an invalid explicit legacy ID instead of silently replacing it');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'adapter rejects an invalid explicit legacy ID instead of silently replacing it');
}

try {
    $adapter->adapt('environment', array('name' => 'Unknown status', 'status' => 'mystery'));
    check_result(false, 'adapter rejects an unknown legacy status');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'adapter rejects an unknown legacy status');
}

try {
    $adapter->adapt('environment', array('name' => 'Missing status'));
    check_result(false, 'adapter rejects a legacy result without status');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'adapter rejects a legacy result without status');
}

try {
    $adapter->adapt('123', array('name' => 'PHP version', 'status' => 'pass'));
    check_result(false, 'adapter rejects numeric-only module IDs');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'adapter rejects numeric-only module IDs');
}

try {
    $adapter->adapt('Environment', array('name' => 'PHP version', 'status' => 'pass'));
    check_result(false, 'adapter rejects unstable module IDs');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'adapter rejects unstable module IDs');
}

$adapted_list = $adapter->adapt_all('environment', array(
    array('id' => 'php_version', 'name' => 'PHP version', 'status' => 'pass'),
    array('id' => 'wp_version', 'name' => 'WordPress version', 'status' => 'info'),
));
check_result(
    array_keys($adapted_list) === array(0, 1)
        && $adapted_list[0] instanceof RuleResult
        && $adapted_list[1] instanceof RuleResult,
    'returns adapted results as an ordered list rather than an ID-keyed map'
);
check_result(
    $adapted_list[0]->get('id') === 'environment.php_version'
        && $adapted_list[1]->get('id') === 'environment.wp_version',
    'preserves each stable result ID while maintaining input order'
);

try {
    $adapter->adapt_all('environment', array(
        array('name' => 'PHP version', 'status' => 'pass'),
        array('name' => 'PHP-version', 'status' => 'pass'),
    ));
    check_result(false, 'strict bulk adapter rejects duplicate generated check IDs');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'strict bulk adapter rejects duplicate generated check IDs');
}

try {
    $adapter->adapt_all('woocommerce', array(
        array('id' => 'cart_session_scope', 'name' => 'Cart session scope', 'status' => 'warning'),
        array('id' => 'cart_session_scope', 'name' => 'Cart session duplicate', 'status' => 'warning'),
    ));
    check_result(false, 'strict bulk adapter rejects duplicate explicit check IDs');
} catch (InvalidArgumentException $exception) {
    check_result(true, 'strict bulk adapter rejects duplicate explicit check IDs');
}

echo PHP_EOL . sprintf('%d passed, %d failed.', $passed, $failed) . PHP_EOL;
exit($failed === 0 ? 0 : 1);
