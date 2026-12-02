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
$result = $presenter->present(new RuleResult(array(
    'id' => 'environment.optional_check',
    'title' => 'Optional integration check',
    'outcome' => RuleResult::OUTCOME_SKIPPED,
    'severity' => RuleResult::SEVERITY_NONE,
    'description' => 'The integration was not available for inspection.',
    'module' => 'environment',
)));

if ($result['status'] !== 'skipped' || $result['outcome'] !== RuleResult::OUTCOME_SKIPPED) {
    fwrite(STDERR, "FAIL: preserves skipped as a distinct presentation status.\n");
    exit(1);
}

echo "PASS: preserves skipped as a distinct presentation status.\n";
exit(0);
