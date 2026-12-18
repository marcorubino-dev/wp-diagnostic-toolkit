<?php

/**
 * Shared formatting helpers for diagnostic evidence.
 *
 * @package WPDT\Core
 */

namespace WPDT\Core;

final class EvidenceFormatter
{
    /**
     * Format scalar observations without conflating false, null, zero, or empty strings.
     *
     * @param mixed $value Observed scalar value.
     * @return string
     */
    public static function format_observed_value($value)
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
     * Encode evidence consistently for text-based exports.
     *
     * @param array $evidence Evidence data.
     * @param bool  $pretty   Whether to pretty-print the JSON.
     * @return string|false
     */
    public static function encode_json(array $evidence, $pretty = false)
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        return json_encode($evidence, $flags);
    }
}
