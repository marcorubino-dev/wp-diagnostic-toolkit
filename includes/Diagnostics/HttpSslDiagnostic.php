<?php

/**
 * HTTP and SSL diagnostics for the WordPress home URL.
 */

namespace WPDT\Diagnostics;

use WPDT\Core\DiagnosticInterface;

class HttpSslDiagnostic implements DiagnosticInterface
{
    public function get_id()
    {
        return 'http_ssl';
    }

    public function get_name()
    {
        return 'HTTP & SSL';
    }

    /**
     * Build a versioned evidence record for an HTTP or TLS check.
     *
     * @param string $summary        Human-readable evidence summary.
     * @param string $source         WordPress API or configured input.
     * @param string $method         Request or validation method.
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
     * Run read-only HTTP and TLS checks against the configured home URL.
     *
     * @return array
     */
    public function run()
    {
        $url = get_home_url();
        $parts = wp_parse_url($url);
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        $is_https = 'https' === $scheme;

        $request = $this->request_home_url($url);
        $response = $request['response'];
        $method = $request['method'];
        $used_fallback = $request['used_fallback'];

        $results = array();
        $status_code = is_wp_error($response)
            ? 0
            : (int) wp_remote_retrieve_response_code($response);

        if (is_wp_error($response)) {
            $results[] = array(
                'name'           => 'Home URL HTTP response',
                'id' => 'http_ssl.home_url_http_response',
                'value'          => 'Request failed',
                'status'         => 'warning',
                'description'    => 'The configured home URL could not be reached with the WordPress HTTP API.',
                'evidence'       => $this->create_evidence('The configured home URL request failed.', 'WordPress HTTP API', $method, null, array('Transport details are intentionally omitted; inspect server logs. The failure does not establish whether the remote server is unavailable or whether the cause is local network configuration.')),
                'recommendation' => 'Check DNS, hosting availability, firewall rules, redirects, and server response.',
            );
        } else {
            $status = $status_code >= 500
                ? 'critical'
                : ($status_code >= 300 || $status_code < 200 ? 'warning' : 'pass');

            $description = $status_code >= 500
                ? 'The home URL returned a server error.'
                : ($status_code >= 400
                    ? 'The home URL returned a client error.'
                    : ($status_code >= 300
                        ? 'The home URL returned a redirect after the configured redirect limit.'
                        : ($status_code < 200
                            ? 'The home URL did not return a valid final HTTP response.'
                            : 'The home URL responded successfully.')));


            $results[] = array(
                'name'           => 'Home URL HTTP response',
                'id' => 'http_ssl.home_url_http_response',
                'value'          => $status_code,
                'status'         => $status,
                'description'    => $description,
                'evidence'       => $this->create_evidence('The configured home URL returned an HTTP response.', 'WordPress HTTP API', $method, $status_code, array('The status code alone does not establish that all pages, authenticated routes, or background requests work.', $used_fallback ? 'GET was used because HEAD returned a method-not-supported response.' : 'The check uses a bounded request and does not inspect the full response body.')) ,
                'recommendation' => 'Review the HTTP response and redirect configuration if this result is not expected.',
            );
        }

        if (! $is_https) {
            $results[] = array(
                'name'           => 'SSL certificate validation',
                'id' => 'http_ssl.ssl_certificate_validation',
                'value'          => 'Not applicable',
                'status'         => 'info',
                'description'    => 'The configured home URL does not use HTTPS, so a TLS certificate cannot be validated for this URL.',
                'evidence'       => $this->create_evidence('The configured home URL uses HTTP rather than HTTPS.', 'get_home_url()', 'URL scheme inspection', $scheme, array('No TLS certificate validation is applicable to an HTTP URL.')),
                'recommendation' => 'Configure HTTPS if this site is intended to be publicly accessible.',
            );

            return $results;
        }

        if (is_wp_error($response)) {
            $ssl_error = $this->contains_ssl_error($response);

            $results[] = array(
                'name'           => 'SSL certificate validation',
                'id' => 'http_ssl.ssl_certificate_validation',
                'value'          => $ssl_error ? 'Validation failed' : 'Not confirmed',
                'status'         => $ssl_error ? 'critical' : 'info',
                'description'    => $ssl_error
                    ? 'The HTTPS request failed during TLS/SSL validation.'
                    : 'The HTTPS request failed, so certificate validity could not be confirmed.',
                'evidence'       => $this->create_evidence('The HTTPS request failed before certificate validation could be confirmed.', 'WordPress HTTP API', $method, null, array('Raw transport error details are intentionally omitted.')),
                'recommendation' => $ssl_error
                    ? 'Check certificate validity, hostname coverage, certificate chain, and server TLS configuration.'
                    : 'Resolve the connection issue and re-run the diagnostic before drawing conclusions about the certificate.',
            );

            return $results;
        }

        if ($status_code < 200) {
            $results[] = array(
                'name'           => 'SSL certificate validation',
                'id' => 'http_ssl.ssl_certificate_validation',
                'value'          => 'Not confirmed',
                'status'         => 'info',
                'description'    => 'The HTTPS request did not return a valid HTTP response, so TLS validation cannot be confirmed from this result.',
                'evidence'       => $this->create_evidence('The HTTPS request did not produce a completed HTTP response.', 'WordPress HTTP API', $method, $status_code, array('A missing or informational HTTP status does not confirm successful TLS validation.')),
                'recommendation' => 'Resolve the incomplete HTTP response and re-run the diagnostic.',
            );

            return $results;
        }

        $results[] = array(
            'name'           => 'SSL certificate validation',
            'id' => 'http_ssl.ssl_certificate_validation',
            'value'          => 'TLS verification passed',
            'status'         => 'pass',
            'description'    => 'WordPress completed an HTTPS request with certificate verification enabled.',
            'evidence'       => $this->create_evidence('WordPress completed an HTTPS request with certificate verification enabled.', 'WordPress HTTP API', $method . ' with sslverify=true', true, array('This confirms verification for this request only; it does not report the certificate expiry date or validate every hostname and route used by the site.')),
            'recommendation' => 'No action required.',
        );

        return $results;
    }

    /**
     * Request the home URL, falling back to GET when HEAD is unsupported.
     *
     * @param string $url Home URL.
     * @return array
     */
    private function request_home_url($url)
    {
        $args = array(
            'timeout'             => 8,
            'redirection'         => 3,
            'sslverify'           => true,
            'reject_unsafe_urls'  => true,
            'limit_response_size' => 1024,
        );

        $response = wp_remote_head($url, $args);
        $used_fallback = false;
        $method = 'HEAD';

        if (
            ! is_wp_error($response)
            && in_array((int) wp_remote_retrieve_response_code($response), array(405, 501), true)
        ) {
            $response = wp_remote_get($url, $args);
            $method = 'GET';
            $used_fallback = true;
        }

        return array(
            'response'      => $response,
            'method'        => $method,
            'used_fallback' => $used_fallback,
        );
    }

    /**
     * Determine whether a WP_Error message indicates a TLS/SSL failure.
     *
     * @param \WP_Error $error Request error.
     * @return bool
     */
    private function contains_ssl_error($error)
    {
        $message = strtolower($error->get_error_message());

        foreach (array('ssl', 'certificate', 'cert', 'tls') as $term) {
            if (false !== strpos($message, $term)) {
                return true;
            }
        }

        return false;
    }
}
