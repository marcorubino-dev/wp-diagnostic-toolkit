<?php

defined('ABSPATH') || exit;

$results = isset($diagnostic['results']) && is_array($diagnostic['results'])
    ? $diagnostic['results']
    : array();

$format_observed_value = function ($value) {
    if ($value === null) {
        return 'null';
    }

    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }

    return $value === '' ? '""' : (string) $value;
};

$format_evidence_data = function ($evidence) {
    if (! is_array($evidence)) {
        return null;
    }

    $encoded = json_encode(
        $evidence,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    return $encoded !== false ? $encoded : null;
};

$counts = array(
    'pass'     => 0,
    'info'     => 0,
    'skipped'  => 0,
    'warning'  => 0,
    'critical'        => 0,
    'diagnostic_error' => 0,
    'unclassified'    => 0,
);

$report_lines = array(
    'WP Diagnostic Toolkit — ' . $diagnostic['name'] . ' report',
    'Checks: ' . count($results),
    '',
);

foreach ($results as $check) {
    $status = isset($check['status']) && is_string($check['status'])
        ? strtolower(trim($check['status']))
        : 'unclassified';

    $outcome = isset($check['outcome']) && is_string($check['outcome'])
        ? strtolower(trim($check['outcome']))
        : '';

    if ($outcome === 'error') {
        $counts['diagnostic_error']++;
    } elseif ($outcome === 'skipped' || $status === 'skipped') {
        $counts['skipped']++;
    } else {
        if (! isset($counts[$status])) {
            $status = 'unclassified';
        }

        $counts[$status]++;
    }

    $report_lines[] = 'Module: ' . (isset($check['module']) ? $check['module'] : (isset($diagnostic['id']) ? $diagnostic['id'] : 'unknown'));
    $report_lines[] = 'Check ID: ' . (isset($check['id']) ? $check['id'] : 'unavailable');
    $report_lines[] = 'Check: ' . (isset($check['name']) ? $check['name'] : 'Unnamed check');
    $report_lines[] = 'Status: ' . strtoupper($status);
    $report_lines[] = 'Evidence basis: ' . (isset($check['confidence_label']) ? $check['confidence_label'] : 'Not assessed');
    if ($outcome !== '') {
        $report_lines[] = 'Outcome: ' . strtoupper($outcome);
    }
    if ($outcome === 'error' && ! empty($check['error_code'])) {
        $report_lines[] = 'Error code: ' . $check['error_code'];
    }
    if (array_key_exists('value', $check) && (is_scalar($check['value']) || $check['value'] === null)) {
        $report_lines[] = 'Observed value: ' . $format_observed_value($check['value']);
    }

    foreach (array('description' => 'Interpretation', 'evidence' => 'Observed evidence', 'recommendation' => 'Next step') as $key => $label) {
        if (! empty($check[$key])) {
            $report_lines[] = $label . ': ' . $check[$key];
        }
    }

    $evidence_data = isset($check['evidence_data']) ? $format_evidence_data($check['evidence_data']) : null;
    if ($evidence_data !== null) {
        $report_lines[] = 'Evidence data (JSON):';
        foreach (explode("\\n", $evidence_data) as $evidence_line) {
            $report_lines[] = '  ' . $evidence_line;
        }
    }

    $report_lines[] = '';
}

array_splice(
    $report_lines,
    2,
    0,
    array(
        'Completed checks: ' . ($counts['pass'] + $counts['info'] + $counts['warning'] + $counts['critical']),
        'Passed: ' . $counts['pass'],
        'Info: ' . $counts['info'],
        'Skipped: ' . $counts['skipped'],
        'Warnings: ' . $counts['warning'],
        'Diagnostic errors: ' . $counts['diagnostic_error'],
        'Critical: ' . $counts['critical'],
        'Unclassified: ' . $counts['unclassified'],
        '',
    )
);

$module_status = $counts['critical'] > 0
    ? 'CRITICAL'
    : ($counts['diagnostic_error'] > 0
        ? 'DIAGNOSTIC ERRORS'
        : ($counts['warning'] > 0
            ? 'NEEDS ATTENTION'
            : ($counts['unclassified'] > 0 || $counts['skipped'] > 0 ? 'NEEDS REVIEW' : (empty($results) ? 'NO DATA' : 'OK'))));

$status_class = $counts['critical'] > 0
    ? 'critical'
    : ($counts['diagnostic_error'] > 0
        ? 'error'
        : ($counts['warning'] > 0 || $counts['unclassified'] > 0 || $counts['skipped'] > 0
            ? 'warning'
            : (empty($results) ? 'empty' : 'pass')));

$report_text = implode("\n", $report_lines);
?>

<div class="wrap wpdt-admin">
    <div class="wpdt-header">
        <div>
            <h1><?php echo esc_html($diagnostic['name']); ?></h1>
            <p><?php echo esc_html(isset($page_description) ? $page_description : 'Read-only diagnostic results for this module.'); ?></p>
        </div>
    </div>

    <div class="wpdt-status-card">
        <div class="wpdt-status-card-header">
            <div>
                <span class="wpdt-label">MODULE STATUS</span>
                <h2 class="wpdt-status wpdt-status-<?php echo esc_attr($status_class); ?>">
                    <?php if ($status_class === 'critical') : ?>
                        <span aria-hidden="true">✕</span>
                    <?php elseif ($status_class === 'error') : ?>
                        <span aria-hidden="true">!</span>
                    <?php elseif ($status_class === 'empty') : ?>
                        <span aria-hidden="true">—</span>
                    <?php elseif ($status_class === 'warning' && $counts['unclassified'] > 0 && $counts['warning'] === 0) : ?>
                        <span aria-hidden="true">?</span>
                    <?php elseif ($status_class === 'warning') : ?>
                        <span aria-hidden="true">⚠</span>
                    <?php else : ?>
                        <span aria-hidden="true">✓</span>
                    <?php endif; ?>
                    <?php echo esc_html($module_status); ?>
                </h2>
                <p class="wpdt-status-description">
                    <?php
                    if ($counts['critical'] > 0) {
                        echo esc_html(sprintf('%d critical finding(s) require attention.', $counts['critical']));
                    } elseif ($counts['diagnostic_error'] > 0) {
                        echo esc_html(sprintf('%d diagnostic error(s) occurred. Review this module before trusting its results.', $counts['diagnostic_error']));
                    } elseif (empty($results)) {
                        echo esc_html('No diagnostic checks are available for this module.');
                    } elseif ($counts['warning'] > 0) {
                        echo esc_html(sprintf('%d warning(s) require attention.', $counts['warning']));
                    } elseif ($counts['unclassified'] > 0 || $counts['skipped'] > 0) {
                        echo esc_html(sprintf('%d check(s) were skipped and %d have an unknown or missing status; review diagnostic coverage.', $counts['skipped'], $counts['unclassified']));
                    } else {
                        echo esc_html(count($results) . ' diagnostic checks. No warnings or unclassified results.');
                    }
                    ?>
                </p>
            </div>

            <div class="wpdt-summary">
                <?php foreach (array('pass' => 'passed', 'info' => 'info', 'skipped' => 'skipped', 'warning' => 'warnings', 'diagnostic_error' => 'diagnostic errors', 'critical' => 'critical', 'unclassified' => 'unclassified') as $status => $label) : ?>
                    <?php $summary_class = $status === 'diagnostic_error' ? 'error' : ($status === 'unclassified' ? 'info' : $status); ?>
                    <div class="wpdt-summary-item wpdt-summary-<?php echo esc_attr($summary_class); ?>">
                        <span class="wpdt-summary-icon" aria-hidden="true">
                            <?php echo $status === 'pass' ? '✓' : ($status === 'warning' ? '⚠' : ($status === 'diagnostic_error' ? '!' : ($status === 'critical' ? '✕' : ($status === 'unclassified' ? '?' : ($status === 'skipped' ? '↷' : 'ℹ'))))); ?>
                        </span>
                        <strong><?php echo esc_html($counts[$status]); ?></strong>
                        <span><?php echo esc_html($label); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="wpdt-total-checks">
            <?php
            $completed_checks = $counts['pass'] + $counts['info'] + $counts['warning'] + $counts['critical'];
            echo esc_html(sprintf('%1$d of %2$d checks completed', $completed_checks, count($results)));
            ?>
        </div>
    </div>

    <section class="wpdt-section">
        <div class="wpdt-section-header wpdt-section-header-actions">
            <div>
                <h2>Diagnostic Checks</h2>
                <p>What the check observed, what it means, and what to investigate next.</p>
            </div>
            <div class="wpdt-copy-control">
                <button type="button" class="button button-secondary wpdt-copy-button" data-wpdt-copy>
                    Copy module report
                </button>
                <textarea class="wpdt-copy-source" hidden readonly tabindex="-1" aria-hidden="true"><?php echo esc_textarea($report_text); ?></textarea>
                <span class="wpdt-copy-feedback" aria-live="polite"></span>
            </div>
        </div>

        <div class="wpdt-module-table">
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Check</th>
                        <th>Value</th>
                        <th>Status</th>
                        <th>Interpretation and next step</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($results)) : ?>
                        <tr>
                            <td colspan="4">NO DATA: No diagnostic checks are available for this module.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($results as $check) : ?>
                        <?php
                        $status = isset($check['status']) && is_string($check['status'])
                            ? strtolower(trim($check['status']))
                            : 'unclassified';
                        $outcome = isset($check['outcome']) && is_string($check['outcome'])
                            ? strtolower(trim($check['outcome']))
                            : '';
                        if ($outcome === 'error') {
                            $status = 'error';
                            $icon = '!';
                        } elseif ($outcome === 'skipped' || $status === 'skipped') {
                            $status = 'skipped';
                            $icon = '↷';
                        } else {
                            if (! isset($counts[$status])) {
                                $status = 'unclassified';
                            }
                            $icon = $status === 'critical'
                                ? '✕'
                                : ($status === 'warning' ? '⚠' : ($status === 'pass' ? '✓' : ($status === 'unclassified' ? '?' : ($status === 'skipped' ? '↷' : 'ℹ'))));
                        }
                        ?>
                        <tr>
                            <td><strong><?php echo esc_html(isset($check['name']) ? $check['name'] : 'Unnamed check'); ?></strong></td>
                            <td><?php echo esc_html(array_key_exists('value', $check) && (is_scalar($check['value']) || $check['value'] === null) ? $format_observed_value($check['value']) : ''); ?></td>
                            <td>
                                <span class="wpdt-check-status wpdt-check-status-<?php echo esc_attr($status); ?>">
                                    <span aria-hidden="true"><?php echo esc_html($icon); ?></span>
                                    <?php echo esc_html(strtoupper($status)); ?>
                                </span>
                            </td>
                            <td>
                                <div class="wpdt-confidence">
                                    <strong>Evidence basis:</strong>
                                    <?php echo esc_html(isset($check['confidence_label']) ? $check['confidence_label'] : 'Not assessed'); ?>
                                </div>
                                <div class="wpdt-check-interpretation">
                                    <strong>Interpretation:</strong>
                                    <?php echo esc_html(isset($check['description']) ? $check['description'] : ''); ?>
                                </div>
                                <?php if (! empty($check['recommendation'])) : ?>
                                    <div class="wpdt-check-recommendation">
                                        <strong>Next step:</strong>
                                        <?php echo esc_html($check['recommendation']); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (! empty($check['evidence'])) : ?>
                                    <div class="wpdt-check-evidence">
                                        <strong>Observed evidence:</strong>
                                        <?php echo esc_html($check['evidence']); ?>
                                        <div class="wpdt-copy-control wpdt-copy-control-inline">
                                            <button type="button" class="button button-small wpdt-copy-button" data-wpdt-copy>Copy evidence</button>
                                            <textarea class="wpdt-copy-source" hidden readonly tabindex="-1" aria-hidden="true"><?php echo esc_textarea($check['evidence']); ?></textarea>
                                            <span class="wpdt-copy-feedback" aria-live="polite"></span>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>