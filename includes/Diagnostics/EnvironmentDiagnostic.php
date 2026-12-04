<?php

/**
 * WordPress environment diagnostics.
 */

namespace WPDT\Diagnostics;

use WPDT\Core\DiagnosticInterface;

class EnvironmentDiagnostic implements DiagnosticInterface
{
    /**
     * Get the diagnostic identifier.
     *
     * @return string
     */
    public function get_id()
    {
        return 'environment';
    }

    /**
     * Get the diagnostic name.
     *
     * @return string
     */
    public function get_name()
    {
        return 'WordPress Environment';
    }

    /**
     * Evaluate a loopback response.
     *
     * @param mixed $response WordPress HTTP response or WP_Error.
     *
     * @return array
     */
    private function evaluate_loopback_response($response)
    {
        if (is_wp_error($response)) {
            return array(
                'status'         => 'warning',
                'value'          => 'Request failed',
                'description'    => 'WordPress could not successfully reach its own site.',
                'recommendation' => 'Review loopback requests, DNS, firewall, or server configuration.',
                'evidence'       => array(
                    'schema'         => 'wpdt.evidence.v1',
                    'summary'        => 'The WordPress HTTP API returned a transport error for the loopback request.',
                    'source'         => 'wp_remote_get',
                    'method'         => 'WordPress HTTP API GET request',
                    'observed_value' => null,
                    'limitations'    => array('The underlying transport error details are not exposed in this diagnostic result.'),
                ),
            );
        }

        $status_code = (int) wp_remote_retrieve_response_code($response);

        if ($status_code < 200) {
            return array(
                'status'         => 'warning',
                'value'          => $status_code > 0 ? $status_code : 'Invalid response',
                'description'    => 'The loopback request did not return a valid final HTTP response.',
                'recommendation' => 'Inspect the loopback response and server or proxy behavior before treating this check as successful.',
                'evidence'       => array(
                    'schema' => 'wpdt.evidence.v1',
                    'summary' => 'The loopback GET request did not return a valid final HTTP response.',
                    'source' => 'wp_remote_get',
                    'method' => 'WordPress HTTP API GET request',
                    'observed_value' => $status_code,
                    'limitations' => array('An informational or missing status code does not establish whether the WordPress application completed the request.'),
                ),
            );
        }

        if ($status_code >= 500) {
            return array(
                'status'         => 'critical',
                'value'          => $status_code,
                'description'    => 'WordPress reached its own site but received a server error.',
                'recommendation' => 'Inspect server logs and WordPress errors.',
                'evidence'       => array(
                    'schema' => 'wpdt.evidence.v1',
                    'summary' => 'The loopback GET request received an HTTP server error response.',
                    'source' => 'wp_remote_get',
                    'method' => 'WordPress HTTP API GET request',
                    'observed_value' => $status_code,
                    'limitations' => array('The HTTP status alone does not identify the server-side cause.'),
                ),
            );
        }

        if ($status_code >= 400) {
            return array(
                'status'         => 'warning',
                'value'          => $status_code,
                'description'    => 'WordPress reached its own site but received an HTTP client error.',
                'recommendation' => 'Review the loopback URL, authentication, and server configuration.',
                'evidence'       => array(
                    'schema' => 'wpdt.evidence.v1',
                    'summary' => 'The loopback GET request received an HTTP client error response.',
                    'source' => 'wp_remote_get',
                    'method' => 'WordPress HTTP API GET request',
                    'observed_value' => $status_code,
                    'limitations' => array('The HTTP status alone does not identify whether authentication, routing, or application rules caused the response.'),
                ),
            );
        }

        if ($status_code >= 300) {
            return array(
                'status'         => 'warning',
                'value'          => $status_code,
                'description'    => 'WordPress reached its own site but received an HTTP redirect.',
                'recommendation' => 'Review the loopback URL and redirect configuration.',
                'evidence'       => array(
                    'schema' => 'wpdt.evidence.v1',
                    'summary' => 'The loopback GET request received an HTTP redirect response.',
                    'source' => 'wp_remote_get',
                    'method' => 'WordPress HTTP API GET request',
                    'observed_value' => $status_code,
                    'limitations' => array('The final destination and behavior after redirection are not evaluated by this check.'),
                ),
            );
        }

        return array(
            'status'         => 'pass',
            'value'          => $status_code,
            'description'    => 'WordPress successfully reached its own site.',
            'recommendation' => 'No action required.',
            'evidence'       => array(
                'schema' => 'wpdt.evidence.v1',
                'summary' => 'The loopback GET request received a successful HTTP response.',
                'source' => 'wp_remote_get',
                'method' => 'WordPress HTTP API GET request',
                'observed_value' => $status_code,
                'limitations' => array('A successful response does not verify authenticated routes, scheduled events, or background processing.'),
            ),
        );
    }

    /**
     * Run environment checks.
     *
     * @return array
     */
    public function run()
    {
        global $wpdb;

        $debug_enabled = defined('WP_DEBUG') && WP_DEBUG;

        $memory_limit = defined('WP_MEMORY_LIMIT')
            ? WP_MEMORY_LIMIT
            : 'Not explicitly defined';

        $home_url = get_home_url();
        $site_url = get_site_url();

        $home_url_https = wp_parse_url($home_url, PHP_URL_SCHEME) === 'https';
        $site_url_https = wp_parse_url($site_url, PHP_URL_SCHEME) === 'https';

        /*
         * Loopback request.
         */
        $loopback_url = home_url('/');

        $loopback_response = wp_remote_get(
            $loopback_url,
            array(
                'timeout' => 5,
                'reject_unsafe_urls' => true,
                'limit_response_size' => 1024,
            )
        );

        $loopback_result = $this->evaluate_loopback_response($loopback_response);

        $loopback_status = $loopback_result['status'];
        $loopback_value = $loopback_result['value'];
        $loopback_description = $loopback_result['description'];
        $loopback_recommendation = $loopback_result['recommendation'];
        $loopback_evidence = $loopback_result['evidence'];

        /*
         * PHP version.
         */
        $php_version = PHP_VERSION;
        $minimum_php_version = '7.4';

        $php_version_supported = version_compare(
            $php_version,
            $minimum_php_version,
            '>='
        );

        return array(
            array(
                'name'        => 'WordPress version',
                'id' => 'environment.wordpress_version',
                'value'       => get_bloginfo('version'),
                'status'      => 'info',
                'description' => 'Installed WordPress version.',
                'evidence'     => array(
                    'schema'         => 'wpdt.evidence.v1',
                    'summary'        => 'The installed WordPress version was read through the WordPress get_bloginfo() API.',
                    'source'         => 'get_bloginfo(\'version\')',
                    'method'         => 'WordPress core version API',
                    'observed_value' => get_bloginfo('version'),
                    'limitations'    => array('The version string does not establish whether core files are unmodified or fully up to date.'),
                ),
            ),
            array(
                'name'           => 'PHP version',
                'id' => 'environment.php_version',
                'value'          => $php_version,
                'status'         => $php_version_supported ? 'pass' : 'warning',
                'description'    => $php_version_supported
                    ? 'PHP version meets the configured minimum requirement.'
                    : 'PHP version is below the configured minimum requirement.',
                'recommendation' => $php_version_supported
                    ? 'No action required.'
                    : 'Upgrade PHP to a supported version.',
                'evidence'       => array(
                    'schema'         => 'wpdt.evidence.v1',
                    'summary'        => 'The PHP runtime version was read from the PHP_VERSION constant.',
                    'source'         => 'PHP_VERSION',
                    'method'         => 'PHP runtime constant',
                    'observed_value' => $php_version,
                    'limitations'    => array(),
                ),
            ),
            array(
                'name'        => 'Database version',
                'id' => 'environment.database_version',
                'value'       => $wpdb->db_version(),
                'status'      => 'info',
                'description' => 'Database server version reported by WordPress.',
                'evidence'    => array(
                    'schema'         => 'wpdt.evidence.v1',
                    'summary'        => 'The database server version was reported by the WordPress database abstraction.',
                    'source'         => '$wpdb->db_version()',
                    'method'         => 'WordPress database abstraction',
                    'observed_value' => $wpdb->db_version(),
                    'limitations'    => array('The reported version does not verify database health, replication state, or query performance.'),
                ),
            ),
            array(
                'name'        => 'WP_DEBUG',
                'id' => 'environment.wp_debug',
                'value'       => $debug_enabled ? 'Enabled' : 'Disabled',
                'status'      => $debug_enabled ? 'warning' : 'pass',
                'description' => $debug_enabled
                    ? 'Debug mode is enabled. Check the environment before exposing errors publicly.'
                    : 'WordPress debug mode is disabled.',
                'evidence'    => array(
                    'schema'         => 'wpdt.evidence.v1',
                    'summary'        => 'The WP_DEBUG constant was checked to determine whether WordPress debug mode is enabled.',
                    'source'         => 'WP_DEBUG',
                    'method'         => 'PHP constant lookup',
                    'observed_value' => defined('WP_DEBUG') ? WP_DEBUG : false,
                    'limitations'    => array('An undefined WP_DEBUG constant is treated as disabled by this diagnostic.'),
                ),
            ),
            array(
                'name'        => 'WP_MEMORY_LIMIT',
                'id' => 'environment.wp_memory_limit',
                'value'       => $memory_limit,
                'status'      => 'info',
                'description' => 'WordPress memory limit constant, if explicitly defined.',
                'evidence'    => array(
                    'schema'         => 'wpdt.evidence.v1',
                    'summary'        => 'The WP_MEMORY_LIMIT constant was checked for an explicitly configured WordPress memory limit.',
                    'source'         => 'WP_MEMORY_LIMIT',
                    'method'         => 'PHP constant lookup',
                    'observed_value' => defined('WP_MEMORY_LIMIT') ? WP_MEMORY_LIMIT : null,
                    'limitations'    => array('This reports the WordPress constant only; it does not measure the effective PHP process memory limit.'),
                ),
            ),
            array(
                'name'           => 'Home URL HTTPS',
                'id' => 'environment.home_url_https',
                'value'          => $home_url_https ? 'Enabled' : 'Disabled',
                'status'         => $home_url_https ? 'pass' : 'warning',
                'description'    => $home_url_https
                    ? 'The WordPress home URL uses HTTPS.'
                    : 'The WordPress home URL does not use HTTPS.',
                'recommendation' => $home_url_https
                    ? 'No action required.'
                    : 'Configure the home URL to use HTTPS.',
                'evidence'       => array(
                    'schema'         => 'wpdt.evidence.v1',
                    'summary'        => 'The URL scheme returned by get_home_url() was inspected for HTTPS configuration.',
                    'source'         => 'get_home_url()',
                    'method'         => 'WordPress URL API and scheme parsing',
                    'observed_value' => wp_parse_url($home_url, PHP_URL_SCHEME),
                    'limitations'    => array('The configured URL scheme does not verify external reachability, redirects, or TLS certificate validity.'),
                ),
            ),
            array(
                'name'           => 'Site URL HTTPS',
                'id' => 'environment.site_url_https',
                'value'          => $site_url_https ? 'Enabled' : 'Disabled',
                'status'         => $site_url_https ? 'pass' : 'warning',
                'description'    => $site_url_https
                    ? 'The WordPress site URL uses HTTPS.'
                    : 'The WordPress site URL does not use HTTPS.',
                'recommendation' => $site_url_https
                    ? 'No action required.'
                    : 'Configure the site URL to use HTTPS.',
                'evidence'       => array(
                    'schema'         => 'wpdt.evidence.v1',
                    'summary'        => 'The URL scheme returned by get_site_url() was inspected for HTTPS configuration.',
                    'source'         => 'get_site_url()',
                    'method'         => 'WordPress URL API and scheme parsing',
                    'observed_value' => wp_parse_url($site_url, PHP_URL_SCHEME),
                    'limitations'    => array('The configured URL scheme does not verify external reachability, redirects, or TLS certificate validity.'),
                ),
            ),
            array(
                'name'           => 'Loopback request',
                'id' => 'environment.loopback_request',
                'value'          => $loopback_value,
                'status'         => $loopback_status,
                'description'    => $loopback_description,
                'recommendation' => $loopback_recommendation,
                'evidence'       => $loopback_evidence,
            ),
        );
    }
}
