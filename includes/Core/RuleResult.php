<?php

/**
 * Normalized result for a single diagnostic check.
 *
 * This class is compatible with PHP 7.4 and intentionally has no WordPress
 * dependencies so its validation can be tested in isolation.
 *
 * @package WPDT\Core
 */

namespace WPDT\Core;

final class RuleResult
{
    const OUTCOME_PASS = 'pass';
    const OUTCOME_FINDING = 'finding';
    const OUTCOME_ERROR = 'error';
    const OUTCOME_SKIPPED = 'skipped';

    const SEVERITY_NONE = 'none';
    const SEVERITY_INFO = 'info';
    const SEVERITY_WARNING = 'warning';
    const SEVERITY_CRITICAL = 'critical';

    const CONFIDENCE_DIRECT = 'direct';
    const CONFIDENCE_INFERRED = 'inferred';
    const CONFIDENCE_UNKNOWN = 'unknown';

    const EVIDENCE_SCHEMA_V1 = 'wpdt.evidence.v1';

    const ERROR_CODE_MODULE_EXECUTION = 'module_execution';
    const ERROR_CODE_MODULE_OUTPUT = 'module_output';
    const ERROR_CODE_INVALID_RESULT = 'invalid_result';
    const ERROR_CODE_DUPLICATE_RESULT = 'duplicate_result';

    /** @var array<string, mixed> */
    private $data;

    /**
     * @param array $data Normalized result data.
     * @throws \InvalidArgumentException When fields or state combinations are invalid.
     */
    public function __construct(array $data)
    {
        $required = array('id', 'title', 'outcome', 'severity', 'description', 'module');

        foreach ($required as $field) {
            if (!isset($data[$field]) || !is_string($data[$field]) || trim($data[$field]) === '') {
                throw new \InvalidArgumentException(sprintf('Field "%s" must be a non-empty string.', $field));
            }
        }

        if (!preg_match('/^[a-z][a-z0-9]*(?:[_-][a-z0-9]+)*$/', $data['module'])) {
            throw new \InvalidArgumentException('Field "module" must be a stable lowercase identifier without dots.');
        }

        $expected_id_pattern = '/^' . preg_quote($data['module'], '/') . '\.[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/';
        if (!preg_match($expected_id_pattern, $data['id'])) {
            throw new \InvalidArgumentException(
                'Field "id" must use the "module_id.check_id" format and match the result module.'
            );
        }

        $allowed_outcomes = array(
            self::OUTCOME_PASS,
            self::OUTCOME_FINDING,
            self::OUTCOME_ERROR,
            self::OUTCOME_SKIPPED,
        );

        if (!in_array($data['outcome'], $allowed_outcomes, true)) {
            throw new \InvalidArgumentException('Unsupported outcome.');
        }

        $allowed_severities = array(
            self::SEVERITY_NONE,
            self::SEVERITY_INFO,
            self::SEVERITY_WARNING,
            self::SEVERITY_CRITICAL,
        );

        if (!in_array($data['severity'], $allowed_severities, true)) {
            throw new \InvalidArgumentException('Unsupported severity.');
        }

        $confidence = isset($data['confidence']) ? $data['confidence'] : self::CONFIDENCE_UNKNOWN;
        $allowed_confidences = array(
            self::CONFIDENCE_DIRECT,
            self::CONFIDENCE_INFERRED,
            self::CONFIDENCE_UNKNOWN,
        );

        if (!is_string($confidence) || !in_array($confidence, $allowed_confidences, true)) {
            throw new \InvalidArgumentException('Unsupported confidence.');
        }

        if ($data['outcome'] === self::OUTCOME_PASS && $data['severity'] !== self::SEVERITY_NONE) {
            throw new \InvalidArgumentException('A passing result must have severity "none".');
        }

        if ($data['outcome'] === self::OUTCOME_FINDING && $data['severity'] === self::SEVERITY_NONE) {
            throw new \InvalidArgumentException('A finding must have a non-none severity.');
        }

        if (in_array($data['outcome'], array(self::OUTCOME_ERROR, self::OUTCOME_SKIPPED), true)
            && $data['severity'] !== self::SEVERITY_NONE
        ) {
            throw new \InvalidArgumentException('Error and skipped results must have severity "none".');
        }

        $error_code = isset($data['error_code']) ? $data['error_code'] : null;
        $allowed_error_codes = array(
            self::ERROR_CODE_MODULE_EXECUTION,
            self::ERROR_CODE_MODULE_OUTPUT,
            self::ERROR_CODE_INVALID_RESULT,
            self::ERROR_CODE_DUPLICATE_RESULT,
        );
        if ($error_code !== null
            && (!is_string($error_code)
                || !in_array($error_code, $allowed_error_codes, true)
                || $data['outcome'] !== self::OUTCOME_ERROR)
        ) {
            throw new \InvalidArgumentException('Field "error_code" must be a supported code on an error result.');
        }

        $value = isset($data['value']) ? $data['value'] : null;
        if (!is_scalar($value) && $value !== null) {
            throw new \InvalidArgumentException('Field "value" must be scalar or null.');
        }

        $recommendation = isset($data['recommendation']) ? $data['recommendation'] : null;
        if ($recommendation !== null && !is_string($recommendation)) {
            throw new \InvalidArgumentException('Field "recommendation" must be a string or null.');
        }

        $evidence = isset($data['evidence']) ? $data['evidence'] : null;
        if ($evidence !== null && !is_string($evidence) && !is_array($evidence)) {
            throw new \InvalidArgumentException('Field "evidence" must be a string, array, or null.');
        }

        if (is_array($evidence) && array_key_exists('schema', $evidence)) {
            $this->validate_structured_evidence($evidence);
        }

        $this->data = array(
            'id'             => $data['id'],
            'title'          => $data['title'],
            'outcome'        => $data['outcome'],
            'error_code'     => $error_code,
            'severity'       => $data['severity'],
            'confidence'     => $confidence,
            'description'    => $data['description'],
            'value'          => $value,
            'recommendation' => $recommendation,
            'evidence'       => $evidence,
            'module'         => $data['module'],
        );
    }

    /**
     * Validate the versioned structured evidence envelope.
     *
     * Legacy strings and unversioned arrays remain accepted during migration.
     *
     * @param array $evidence Evidence envelope.
     * @return void
     * @throws \InvalidArgumentException When the envelope is malformed.
     */
    private function validate_structured_evidence(array $evidence)
    {
        $allowed_keys = array('schema', 'summary', 'source', 'method', 'observed_value', 'limitations');

        if ($evidence['schema'] !== self::EVIDENCE_SCHEMA_V1) {
            throw new \InvalidArgumentException('Unsupported structured evidence schema.');
        }

        if (array_diff(array_keys($evidence), $allowed_keys)) {
            throw new \InvalidArgumentException('Structured evidence contains unsupported fields.');
        }

        if (!isset($evidence['summary']) || !is_string($evidence['summary']) || trim($evidence['summary']) === '') {
            throw new \InvalidArgumentException('Structured evidence requires a non-empty summary.');
        }

        foreach (array('source', 'method') as $field) {
            if (array_key_exists($field, $evidence)
                && (!is_string($evidence[$field]) || trim($evidence[$field]) === '')
            ) {
                throw new \InvalidArgumentException(sprintf('Structured evidence field "%s" must be a non-empty string when provided.', $field));
            }
        }

        if (array_key_exists('observed_value', $evidence)
            && !is_scalar($evidence['observed_value'])
            && $evidence['observed_value'] !== null
        ) {
            throw new \InvalidArgumentException('Structured evidence field "observed_value" must be scalar or null.');
        }

        if (array_key_exists('limitations', $evidence)) {
            if (!is_array($evidence['limitations'])) {
                throw new \InvalidArgumentException('Structured evidence field "limitations" must be an array.');
            }

            foreach ($evidence['limitations'] as $limitation) {
                if (!is_string($limitation) || trim($limitation) === '') {
                    throw new \InvalidArgumentException('Each structured evidence limitation must be a non-empty string.');
                }
            }
        }
    }

    /**
     * Return the normalized result as an associative array.
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        return $this->data;
    }

    /**
     * Read one normalized field.
     *
     * @param string $field Field name.
     * @return mixed
     * @throws \InvalidArgumentException When the field does not exist.
     */
    public function get($field)
    {
        if (!array_key_exists($field, $this->data)) {
            throw new \InvalidArgumentException(sprintf('Unknown result field "%s".', $field));
        }

        return $this->data[$field];
    }
}
