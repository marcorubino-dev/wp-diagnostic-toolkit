<?php

/**
 * CLI regression tests for normalized diagnostic result presentation.
 *
 * Run from the repository root: php tests/DiagnosticResultPresenterTest.php
 */

require_once __DIR__ . '/../includes/Core/RuleResult.php';
require_once __DIR__ . '/../includes/Core/DiagnosticResultPresenter.php';

use WPDT\Core\DiagnosticResultPresenter;
use WPDT\Core\RuleResult;

$presenter = new DiagnosticResultPresenter();
$base = array(
    'id' => 'environment.optional_check',
    'title' => 'Optional integration check',
    'outcome' => RuleResult::OUTCOME_SKIPPED,
    'severity' => RuleResult::SEVERITY_NONE,
    'description' => 'The integration was not available for inspection.',
    'module' => 'environment',
);

$result = $presenter->present(new RuleResult($base));
if ($result['status'] !== 'skipped' || $result['outcome'] !== RuleResult::OUTCOME_SKIPPED) {
    fwrite(STDERR, "FAIL: preserves skipped as a distinct presentation status.\n");
    exit(1);
}
if ($result['confidence_label'] !== 'Not assessed') {
    fwrite(STDERR, "FAIL: labels unknown confidence as not assessed.\n");
    exit(1);
}

$error_result = $presenter->present(new RuleResult(array(
    'id' => 'environment.module_failure',
    'title' => 'Module execution',
    'outcome' => RuleResult::OUTCOME_ERROR,
    'error_code' => RuleResult::ERROR_CODE_MODULE_EXECUTION,
    'severity' => RuleResult::SEVERITY_NONE,
    'description' => 'The diagnostic module could not complete.',
    'module' => 'environment',
)));
if ($error_result['error_code'] !== RuleResult::ERROR_CODE_MODULE_EXECUTION) {
    fwrite(STDERR, "FAIL: preserves stable diagnostic error codes.\\n");
    exit(1);
}

$direct = $base;
$direct['confidence'] = RuleResult::CONFIDENCE_DIRECT;
$direct_result = $presenter->present(new RuleResult($direct));
if ($direct_result['confidence_label'] !== 'Direct observation') {
    fwrite(STDERR, "FAIL: labels direct confidence accurately.\n");
    exit(1);
}

$inferred = $base;
$inferred['confidence'] = RuleResult::CONFIDENCE_INFERRED;
$inferred_result = $presenter->present(new RuleResult($inferred));
if ($inferred_result['confidence_label'] !== 'Inferred') {
    fwrite(STDERR, "FAIL: labels inferred confidence accurately.\n");
    exit(1);
}

$evidence_result = $presenter->present(new RuleResult(array(
    'id' => 'environment.php_version',
    'title' => 'PHP version',
    'outcome' => RuleResult::OUTCOME_PASS,
    'severity' => RuleResult::SEVERITY_NONE,
    'description' => 'PHP version meets the configured requirement.',
    'module' => 'environment',
    'evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'The PHP runtime version was read.',
        'source' => 'PHP_VERSION',
        'method' => 'PHP runtime constant',
        'observed_value' => '8.2.29',
        'limitations' => array('This does not assess the hosting provider support policy.'),
    ),
)));

$expected_evidence = implode("\n", array(
    'The PHP runtime version was read.',
    'Source: PHP_VERSION',
    'Method: PHP runtime constant',
    'Observed value: 8.2.29',
    'Limitations: This does not assess the hosting provider support policy.',
));

if ($evidence_result['evidence'] !== $expected_evidence
    || $evidence_result['evidence_data']['schema'] !== RuleResult::EVIDENCE_SCHEMA_V1
) {
    fwrite(STDERR, "FAIL: formats structured evidence and retains the original envelope.\\n");
    exit(1);
}

if ($evidence_result['evidence_data'] !== array(
    'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
    'summary' => 'The PHP runtime version was read.',
    'source' => 'PHP_VERSION',
    'method' => 'PHP runtime constant',
    'observed_value' => '8.2.29',
    'limitations' => array('This does not assess the hosting provider support policy.'),
)) {
    fwrite(STDERR, "FAIL: presenter retains every structured evidence field without mutation.\\n");
    exit(1);
}

$invalid_utf8_result = $presenter->present(new RuleResult(array(
    'id' => 'environment.legacy_evidence',
    'title' => 'Legacy evidence',
    'outcome' => RuleResult::OUTCOME_PASS,
    'severity' => RuleResult::SEVERITY_NONE,
    'description' => 'Legacy evidence contains a malformed UTF-8 byte.',
    'module' => 'environment',
    'evidence' => array(
        'source' => "runtime\xB1metadata",
    ),
)));

if (strpos($invalid_utf8_result['evidence'], "runtime�metadata") === false
    || $invalid_utf8_result['evidence'] === 'Structured evidence could not be encoded.'
    || $invalid_utf8_result['evidence_data']['source'] !== "runtime\xB1metadata"
) {
    fwrite(STDERR, "FAIL: preserves legacy evidence when invalid UTF-8 bytes are encountered.\\n");
    exit(1);
}


$presentation_cases = array(
    array(RuleResult::OUTCOME_PASS, RuleResult::SEVERITY_NONE, 'pass'),
    array(RuleResult::OUTCOME_FINDING, RuleResult::SEVERITY_INFO, 'info'),
    array(RuleResult::OUTCOME_FINDING, RuleResult::SEVERITY_WARNING, 'warning'),
    array(RuleResult::OUTCOME_FINDING, RuleResult::SEVERITY_CRITICAL, 'critical'),
    array(RuleResult::OUTCOME_ERROR, RuleResult::SEVERITY_NONE, 'warning'),
    array(RuleResult::OUTCOME_SKIPPED, RuleResult::SEVERITY_NONE, 'skipped'),
);

foreach ($presentation_cases as $index => $case) {
    $case_result = $presenter->present(new RuleResult(array(
        'id' => 'environment.presentation_case_' . $index,
        'title' => 'Presentation case ' . $index,
        'outcome' => $case[0],
        'severity' => $case[1],
        'description' => 'A status mapping regression case.',
        'module' => 'environment',
    )));

    if ($case_result['status'] !== $case[2]
        || $case_result['outcome'] !== $case[0]
        || $case_result['severity'] !== $case[1]
        || $case_result['title'] !== 'Presentation case ' . $index
        || $case_result['name'] !== $case_result['title']
        || $case_result['description'] !== 'A status mapping regression case.'
    ) {
        fwrite(STDERR, "FAIL: maps normalized outcomes and preserves source fields for case " . $index . ".\\n");
        exit(1);
    }
}

if ($error_result['status'] !== 'warning'
    || $error_result['outcome'] !== RuleResult::OUTCOME_ERROR
    || $error_result['severity'] !== RuleResult::SEVERITY_NONE
    || $error_result['error_code'] !== RuleResult::ERROR_CODE_MODULE_EXECUTION
) {
    fwrite(STDERR, "FAIL: keeps error semantics distinct while using the legacy warning status.\\n");
    exit(1);
}

$string_evidence_result = $presenter->present(new RuleResult(array(
    'id' => 'environment.string_evidence',
    'title' => 'String evidence',
    'outcome' => RuleResult::OUTCOME_PASS,
    'severity' => RuleResult::SEVERITY_NONE,
    'description' => 'Legacy string evidence remains compatible.',
    'module' => 'environment',
    'evidence' => 'Legacy evidence text.',
)));

if ($string_evidence_result['evidence'] !== 'Legacy evidence text.'
    || array_key_exists('evidence_data', $string_evidence_result)
) {
    fwrite(STDERR, "FAIL: preserves legacy string evidence without fabricating structured data.\\n");
    exit(1);
}

$null_evidence_result = $presenter->present(new RuleResult(array(
    'id' => 'environment.null_evidence',
    'title' => 'No evidence',
    'outcome' => RuleResult::OUTCOME_PASS,
    'severity' => RuleResult::SEVERITY_NONE,
    'description' => 'No evidence was supplied.',
    'module' => 'environment',
    'evidence' => null,
)));

if ($null_evidence_result['evidence'] !== null
    || array_key_exists('evidence_data', $null_evidence_result)
) {
    fwrite(STDERR, "FAIL: preserves absent evidence without adding an empty payload.\\n");
    exit(1);
}

$boolean_evidence_result = $presenter->present(new RuleResult(array(
    'id' => 'environment.boolean_evidence',
    'title' => 'Boolean evidence',
    'outcome' => RuleResult::OUTCOME_PASS,
    'severity' => RuleResult::SEVERITY_NONE,
    'description' => 'Boolean observations use explicit text.',
    'module' => 'environment',
    'evidence' => array(
        'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
        'summary' => 'The feature flag was inspected.',
        'observed_value' => false,
    ),
)));

if ($boolean_evidence_result['evidence'] !== "The feature flag was inspected.\nObserved value: false"
    || $boolean_evidence_result['evidence_data']['observed_value'] !== false
) {
    fwrite(STDERR, "FAIL: formats boolean observations without losing their original type.\\n");
    exit(1);
}


$observed_value_cases = array(
    array('null', null),
    array('zero', 0),
    array('false', false),
    array('empty', ''),
);

foreach ($observed_value_cases as $index => $case) {
    $case_result = $presenter->present(new RuleResult(array(
        'id' => 'environment.evidence_value_' . $index,
        'title' => 'Evidence value ' . $case[0],
        'outcome' => RuleResult::OUTCOME_PASS,
        'severity' => RuleResult::SEVERITY_NONE,
        'description' => 'Structured evidence edge case.',
        'module' => 'environment',
        'evidence' => array(
            'schema' => RuleResult::EVIDENCE_SCHEMA_V1,
            'summary' => 'An explicit value was observed.',
            'observed_value' => $case[1],
        ),
    )));

    $expected_value = $case[0] === 'empty' ? '""' : ($case[0] === 'zero' ? '0' : $case[0]);
    if (strpos($case_result['evidence'], 'Observed value: ' . $expected_value) === false
        || $case_result['evidence_data']['observed_value'] !== $case[1]
    ) {
        fwrite(STDERR, "FAIL: formats and preserves structured " . $case[0] . " observed values.\\n");
        exit(1);
    }
}

echo "PASS: preserves skipped status, presents confidence levels, and formats structured evidence.\\n";
exit(0);
