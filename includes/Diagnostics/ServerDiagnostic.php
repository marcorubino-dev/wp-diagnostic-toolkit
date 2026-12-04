<?php

/**
 * PHP and server configuration diagnostics.
 */

namespace WPDT\\Diagnostics;

use WPDT\\Core\\DiagnosticInterface;

class ServerDiagnostic implements DiagnosticInterface
{
    /**
     * Get the diagnostic identifier.
     *
     * @return string
     */
    public function get_id()
    {
        return 'server';
    }

    /**
     * Get the diagnostic name.
     *
     * @return string
     */
    public function get_name()
    {
        return 'PHP & Server Configuration';
    }

    /**
     * Build a versioned evidence record for a server configuration check.
     *
     * @param string $summary        Human-readable evidence summary.
     * @param string $source         Configuration source identifier.
     * @param string $method         Inspection method.
     * @param mixed  $observed_value Scalar value actually observed.
     * @param array  $limitations    Limits of the observation.
     *
     * @return array
     */
    private function create_evidence($summary, $source, $method, $observed_value, $limitations = array())
    {
        return array(
            'schema'         => 'wpdt.evidence.v1',
            'summary'        => $summary,
            'source'         => $source,
            'method'         => $method,
            'observed_value' => is_scalar($observed_value) ? $observed_value : null,
            'limitations'    => $limitations,
        );
    }

    /**
     * Run server configuration checks.
     *
     * @return array
     */
    public function run()
    {
        $memory_limit = ini_get('memory_limit');
        $upload_max_filesize = ini_get('upload_max_filesize');
        $post_max_size = ini_get('post_max_size');
        $max_execution_time = ini_get('max_execution_time');

        $results = array(
            array(
                'name'           => 'PHP memory limit',
                'id'             => 'server.php_memory_limit',
                'value'          => $memory_limit,
                'status'         => 'info',
                'description'    => 'PHP memory limit configured for the current process.',
                'evidence'       => $this->create_evidence(
                    'The PHP memory_limit directive was read from the current runtime configuration.',
                    "ini_get('memory_limit')",
                    'PHP configuration directive lookup',
                    $memory_limit,
                    array('The configured directive does not measure memory currently available to the process or guarantee that the host permits the full amount.')
                ),
            ),
            array(
                'name'           => 'Upload max filesize',
                'id'             => 'server.upload_max_filesize',
                'value'          => $upload_max_filesize,
                'status'         => 'info',
                'description'    => 'Maximum size allowed for an uploaded file.',
                'evidence'       => $this->create_evidence(
                    'The PHP upload_max_filesize directive was read from the current runtime configuration.',
                    "ini_get('upload_max_filesize')",
                    'PHP configuration directive lookup',
                    $upload_max_filesize,
                    array('This is the PHP upload limit; request handling may also be constrained by post_max_size, web server limits, and application rules.')
                ),
            ),
            array(
                'name'           => 'POST max size',
                'id'             => 'server.post_max_size',
                'value'          => $post_max_size,
                'status'         => 'info',
                'description'    => 'Maximum size allowed for POST request data.',
                'evidence'       => $this->create_evidence(
                    'The PHP post_max_size directive was read from the current runtime configuration.',
                    "ini_get('post_max_size')",
                    'PHP configuration directive lookup',
                    $post_max_size,
                    array('The configured directive does not include limits imposed by the web server, proxy, or application.')
                ),
            ),
            array(
                'name'           => 'Maximum execution time',
                'id'             => 'server.max_execution_time',
                'value'          => $max_execution_time . ' seconds',
                'status'         => 'info',
                'description'    => 'Maximum execution time configured for PHP scripts.',
                'evidence'       => $this->create_evidence(
                    'The PHP max_execution_time directive was read from the current runtime configuration.',
                    "ini_get('max_execution_time')",
                    'PHP configuration directive lookup',
                    $max_execution_time,
                    array('This reports the PHP directive and does not account for independent web server, proxy, or hosting request timeouts.')
                ),
            ),
        );

        return array_merge(
            $results,
            $this->get_extension_diagnostics()
        );
    }

    /**
     * Get the PHP extension groups inspected by this diagnostic.
     *
     * These groups are a practical subset, not an exhaustive list of
     * every WordPress hosting recommendation.
     *
     * @return array
     */
    private function get_extension_groups()
    {
        return array(
            'core' => array(
                'label'      => 'Core runtime',
                'extensions' => array(
                    'json',
                    'mysqli',
                ),
                'required'   => true,
            ),
            'recommended' => array(
                'label'      => 'Recommended compatibility',
                'extensions' => array(
                    'curl',
                    'mbstring',
                    'openssl',
                    'xml',
                    'zip',
                ),
                'required'   => false,
            ),
        );
    }

    /**
     * Get aggregate and individual PHP extension diagnostics.
     *
     * @return array
     */
    private function get_extension_diagnostics()
    {
        $results = array();
        $groups = $this->get_extension_groups();

        foreach ($groups as $group_id => $group) {
            $extensions = $group['extensions'];
            $loaded = array();
            $missing = array();

            foreach ($extensions as $extension) {
                if (extension_loaded($extension)) {
                    $loaded[] = $extension;
                } else {
                    $missing[] = $extension;
                }
            }

            $is_required = $group['required'];
            $all_loaded = empty($missing);
            $summary_status = $all_loaded
                ? 'pass'
                : ($is_required ? 'critical' : 'info');
            $extension_summary = 'Loaded: ' . (empty($loaded) ? 'none' : implode(', ', $loaded))
                . ' | Missing: ' . (empty($missing) ? 'none' : implode(', ', $missing));

            $results[] = array(
                'name'           => $group['label'] . ' PHP extensions',
                'id'             => 'server.' . $group_id . '_php_extensions',
                'value'          => count($loaded) . '/' . count($extensions) . ' loaded',
                'status'         => $summary_status,
                'description'    => $all_loaded
                    ? 'All extensions in this group are available.'
                    : ($is_required
                        ? 'One or more baseline runtime extensions are missing.'
                        : 'One or more recommended extensions are not available. Some WordPress or plugin features may have reduced compatibility.'),
                'recommendation' => $all_loaded
                    ? 'No action required.'
                    : ($is_required
                        ? 'Ask the hosting provider to enable the missing extensions: ' . implode(', ', $missing) . '.'
                        : 'Review whether the missing extensions are needed by your site, plugins, or integrations: ' . implode(', ', $missing) . '.'),
                'evidence'       => $this->create_evidence(
                    'The availability of each extension in this configured group was checked.',
                    'extension_loaded()',
                    'PHP extension availability checks',
                    $extension_summary,
                    array('The configured groups are a practical subset and do not represent every extension a particular site or plugin may require.')
                ),
            );

            foreach ($extensions as $extension) {
                $is_loaded = in_array($extension, $loaded, true);
                $extension_required = $is_required;

                $results[] = array(
                    'name'           => 'PHP extension: ' . $extension,
                    'id'             => 'server.php_extension_' . $extension,
                    'value'          => $is_loaded ? 'Loaded' : 'Not loaded',
                    'status'         => $is_loaded
                        ? 'pass'
                        : ($extension_required ? 'critical' : 'info'),
                    'description'    => $is_loaded
                        ? 'Extension is available.'
                        : ($extension_required
                            ? 'This extension is part of the baseline runtime checks.'
                            : 'This extension is recommended for compatibility with common WordPress features and integrations.'),
                    'recommendation' => $is_loaded
                        ? 'No action required.'
                        : ($extension_required
                            ? 'Ask the hosting provider to enable the ' . $extension . ' PHP extension.'
                            : 'Check whether your active plugins or integrations require the ' . $extension . ' PHP extension.'),
                    'evidence'       => $this->create_evidence(
                        'The PHP runtime was checked for the availability of the ' . $extension . ' extension.',
                        "extension_loaded('" . $extension . "')",
                        'PHP extension availability check',
                        $is_loaded,
                        array('Availability does not establish whether a specific plugin or feature is configured correctly or functioning as expected.')
                    ),
                );
            }
        }

        return $results;
    }
}
