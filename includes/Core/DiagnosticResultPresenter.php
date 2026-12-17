<?php

/**
 * Presents normalized diagnostic results to the existing admin interface.
 *
 * @package WPDT\Core
 */

namespace WPDT\Core;

final class DiagnosticResultPresenter
{
    /**
     * Convert a normalized result into the backward-compatible admin shape.
     *
     * @param RuleResult $result Normalized diagnostic result.
     * @return array
     */
    public function present(RuleResult $result)
    {
        $data = $result->to_array();

        if ($data['outcome'] === RuleResult::OUTCOME_PASS) {
            $status = 'pass';
        } elseif ($data['outcome'] === RuleResult::OUTCOME_FINDING) {
            $status = $data['severity'];
        } elseif ($data['outcome'] === RuleResult::OUTCOME_ERROR) {
            $status = 'warning';
        } elseif ($data['outcome'] === RuleResult::OUTCOME_SKIPPED) {
            $status = 'skipped';
        } else {
            $status = 'info';
        }

        $confidence_labels = array(
            RuleResult::CONFIDENCE_DIRECT   => 'Direct observation',
            RuleResult::CONFIDENCE_INFERRED => 'Inferred',
            RuleResult::CONFIDENCE_UNKNOWN  => 'Not assessed',
        );

        $data['name'] = $data['title'];
        $data['status'] = $status;
        $data['confidence_label'] = $confidence_labels[$data['confidence']];

        if (is_array($data['evidence'])) {
            $data['evidence_data'] = $data['evidence'];

            if (isset($data['evidence']['schema']) && $data['evidence']['schema'] === RuleResult::EVIDENCE_SCHEMA_V1) {
                $data['evidence'] = $this->format_structured_evidence($data['evidence']);
            } else {
                $encoded_evidence = json_encode(
                    $data['evidence'],
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                );

                $data['evidence'] = $encoded_evidence !== false
                    ? $encoded_evidence
                    : 'Structured evidence could not be encoded.';
            }
        }

        return $data;
    }

    /**
     * Format scalar observations without conflating false, null, zero, or empty strings.
     *
     * @param mixed $value Observed scalar value.
     * @return string
     */
    private function format_observed_value($value)
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return $value === '' ? '""' : (string) $value;
    }

    /**
     * Format validated v1 evidence for existing text-based admin templates.
     *
     * @param array $evidence Evidence envelope.
     * @return string
     */
    private function format_structured_evidence(array $evidence)
    {
        $lines = array($evidence['summary']);

        if (isset($evidence['source'])) {
            $lines[] = 'Source: ' . $evidence['source'];
        }
        if (isset($evidence['method'])) {
            $lines[] = 'Method: ' . $evidence['method'];
        }
        if (array_key_exists('observed_value', $evidence)) {
            $lines[] = 'Observed value: ' . $this->format_observed_value($evidence['observed_value']);
        }
        if (!empty($evidence['limitations'])) {
            $lines[] = 'Limitations: ' . implode('; ', $evidence['limitations']);
        }

        return implode("\n", $lines);
    }
}
