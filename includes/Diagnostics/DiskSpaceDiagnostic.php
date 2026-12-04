<?php

/**
 * Disk space diagnostics.
 */

namespace WPDT\Diagnostics;

use WPDT\Core\DiagnosticInterface;

class DiskSpaceDiagnostic implements DiagnosticInterface
{
    /**
     * Get the diagnostic identifier.
     *
     * @return string
     */
    public function get_id()
    {
        return 'disk_space';
    }

    /**
     * Get the diagnostic name.
     *
     * @return string
     */
    public function get_name()
    {
        return 'Disk Space';
    }

    /**
     * Build a versioned evidence record for filesystem capacity checks.
     *
     * @param string $summary        Human-readable evidence summary.
     * @param string $method         Filesystem inspection method.
     * @param mixed  $observed_value Scalar values actually observed.
     * @param array  $limitations    Limits of the observation.
     *
     * @return array
     */
    private function create_evidence($summary, $method, $observed_value, $limitations = array())
    {
        return array(
            'schema'         => 'wpdt.evidence.v1',
            'summary'        => $summary,
            'source'         => 'WordPress installation filesystem',
            'method'         => $method,
            'observed_value' => is_scalar($observed_value) ? $observed_value : null,
            'limitations'    => $limitations,
        );
    }

    /**
     * Run disk space checks.
     *
     * @return array
     */
    public function run()
    {
        $path = defined('ABSPATH') ? ABSPATH : __DIR__;

        if (! function_exists('disk_free_space') || ! function_exists('disk_total_space')) {
            return array(
                array(
                    'name'           => 'Filesystem disk space',
                    'id'             => 'disk_space.filesystem_capacity',
                    'value'          => 'Not available',
                    'status'         => 'info',
                    'description'    => 'PHP does not provide the filesystem space functions required by this check.',
                    'evidence'       => $this->create_evidence(
                        'Filesystem capacity could not be inspected because the required PHP functions are unavailable.',
                        'Function availability checks for disk_free_space() and disk_total_space()',
                        null,
                        array('No filesystem capacity values were collected.')
                    ),
                    'recommendation' => 'Check disk capacity through the hosting control panel or server monitoring.',
                ),
            );
        }

        $free_space = @disk_free_space($path);
        $total_space = @disk_total_space($path);

        if (
            false === $free_space
            || false === $total_space
            || $total_space <= 0
            || $free_space < 0
            || $free_space > $total_space
        ) {
            return array(
                array(
                    'name'           => 'Filesystem disk space',
                    'id' => 'disk_space.filesystem_capacity',
                    'value'          => 'Not available',
                    'status'         => 'info',
                    'description'    => 'The filesystem did not provide reliable total and free space values for the WordPress installation path.',
                    'evidence'       => $this->create_evidence(
                        'The filesystem did not return valid total and free capacity values for the WordPress installation location.',
                        'disk_free_space() and disk_total_space()',
                        null,
                        array('The returned values were unavailable, inconsistent, or reported a non-positive total capacity. The cause is not inferred.')
                    ),
                    'recommendation' => 'Check disk capacity through the hosting control panel or server monitoring.',
                ),
            );
        }

        $used_space = $total_space - $free_space;
        $used_percent = ($used_space / $total_space) * 100;
        $free_percent = ($free_space / $total_space) * 100;

        $status = 'info';
        $recommendation = 'No immediate action indicated by this filesystem capacity check.';

        if ($free_percent < 5) {
            $status = 'critical';
            $recommendation = 'Free disk space is critically low. Review filesystem usage and safely free or expand capacity.';
        } elseif ($free_percent < 10) {
            $status = 'warning';
            $recommendation = 'Free disk space is low. Review filesystem usage and plan to free or expand capacity.';
        }

        return array(
            array(
                'name'           => 'Filesystem disk space',
                'id' => 'disk_space.filesystem_capacity',
                'value'          => $this->format_bytes($free_space) . ' free of ' . $this->format_bytes($total_space),
                'status'         => $status,
                'description'    => sprintf(
                    'The filesystem containing the WordPress installation has %.1f%% free capacity.',
                    $free_percent
                ),
                'recommendation' => $recommendation,
                'evidence'       => $this->create_evidence(
                    'Filesystem capacity metrics were read for the location containing the WordPress installation.',
                    'disk_free_space() and disk_total_space()',
                    sprintf(
                        'Used: %s (%.1f%%); free: %s (%.1f%%); total: %s',
                        $this->format_bytes($used_space),
                        $used_percent,
                        $this->format_bytes($free_space),
                        $free_percent,
                        $this->format_bytes($total_space)
                    ),
                    array(
                        'The measurement describes the filesystem visible to PHP for the WordPress installation path; it may not represent hosting-account quotas or per-directory limits.',
                        'Other processes may change filesystem usage immediately after the measurement.',
                        'The absolute installation path is intentionally not included in the evidence.'
                    )
                ),
            ),
        );
    }

    /**
     * Format a byte count as a human-readable size.
     *
     * @param float|int $bytes Byte count.
     * @return string
     */
    private function format_bytes($bytes)
    {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        $size = (float) $bytes;
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return number_format($size, 2) . ' ' . $units[$unit];
    }
}
