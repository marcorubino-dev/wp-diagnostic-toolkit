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

echo "PASS: preserves skipped status and presents all confidence levels accurately.\n";
exit(0);
