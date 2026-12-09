<?php

/**
 * Read-only checks for WooCommerce and multilingual integrations.
 */

namespace WPDT\Diagnostics;

use WPDT\Core\DiagnosticInterface;

class MultilingualWooCommerceDiagnostic implements DiagnosticInterface
{
    /**
     * Known multilingual plugin files.
     *
     * @var array
     */
    private $multilingual_plugins = array(
        'sitepress-multilingual-cms/sitepress.php' => 'WPML',
        'polylang/polylang.php' => 'Polylang',
        'translatepress-multilingual/index.php' => 'TranslatePress',
        'weglot/weglot.php' => 'Weglot',
        'qtranslate-xt/qtranslate.php' => 'qTranslate-XT',
    );

    public function get_id()
    {
        return 'multilingual_woocommerce';
    }

    public function get_name()
    {
        return 'Multilingual & WooCommerce';
    }

    /**
     * Build a versioned evidence record for an integration check.
     *
     * @param string $summary        Human-readable evidence summary.
     * @param string $source         WordPress API or runtime source.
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
     * Run read-only environment checks.
     *
     * @return array
     */
    public function run()
    {
        $results = array();
        $active_plugins = $this->get_active_plugins();
        $installed_plugins = $this->get_installed_plugins();

        $woocommerce_file = 'woocommerce/woocommerce.php';
        $woocommerce_runtime = class_exists('WooCommerce') || defined('WC_VERSION');
        $inventory_available = is_array($installed_plugins);
        $woocommerce_installed = $inventory_available && isset($installed_plugins[$woocommerce_file]);
        $woocommerce_active = $woocommerce_runtime || in_array($woocommerce_file, $active_plugins, true);

        if ($woocommerce_active) {
            $woocommerce_status = 'pass';
            $woocommerce_description = 'WooCommerce is active on this site.';
            $woocommerce_value = defined('WC_VERSION')
                ? WC_VERSION
                : 'Active; version unavailable';
            $woocommerce_recommendation = 'No action required.';
        } elseif ($woocommerce_installed) {
            $woocommerce_status = 'info';
            $woocommerce_description = 'WooCommerce is installed but is not active.';
            $woocommerce_value = 'Installed; inactive';
            $woocommerce_recommendation = 'Activate WooCommerce only if this site is intended to run an online store.';
        } elseif (! $inventory_available) {
            $woocommerce_status = 'info';
            $woocommerce_description = 'WooCommerce availability could not be determined because the installed plugin inventory is unavailable.';
            $woocommerce_value = 'Inventory unavailable';
            $woocommerce_recommendation = 'Restore access to the WordPress plugin inventory and re-run the diagnostic.';
        } else {
            $woocommerce_status = 'info';
            $woocommerce_description = 'WooCommerce is not installed. WooCommerce-specific checks are not applicable.';
            $woocommerce_value = 'Not installed';
            $woocommerce_recommendation = 'No action required unless this site is intended to use WooCommerce.';
        }

        $results[] = array(
            'id' => 'multilingual_woocommerce.woocommerce_detected',
            'name' => 'WooCommerce availability',
            'status' => $woocommerce_status,
            'description' => $woocommerce_description,
            'value' => $woocommerce_value,
            'evidence' => $this->create_evidence(
                'WooCommerce availability was evaluated using the installed plugin inventory, active plugin entries, and runtime markers.',
                'get_plugins(), get_option(active_plugins), class_exists(WooCommerce), WC_VERSION',
                'Compare the WooCommerce plugin file and runtime markers',
                $woocommerce_active ? $woocommerce_value : ($inventory_available ? $woocommerce_value : 'Inventory unavailable'),
                array('A plugin inventory is not available in every restricted or non-standard WordPress bootstrap. Runtime markers can confirm activity, but an unavailable inventory cannot establish that WooCommerce is absent.')
            ),
            'recommendation' => $woocommerce_recommendation,
        );

        $integration_states = array();
        $active_integrations = array();
        $inactive_integrations = array();

        foreach ($this->multilingual_plugins as $plugin_file => $plugin_name) {
            if (in_array($plugin_file, $active_plugins, true)) {
                $active_integrations[] = $plugin_name;
                $integration_states[] = $plugin_name . ': active';
            } elseif (isset($installed_plugins[$plugin_file])) {
                $inactive_integrations[] = $plugin_name;
                $integration_states[] = $plugin_name . ': installed, inactive';
            }
        }

        // Runtime APIs can confirm integrations even when their plugin file is
        // not present in the regular active_plugins option (for example, custom
        // loading or network-level setups).
        if (function_exists('pll_current_language') && ! in_array('Polylang', $active_integrations, true)) {
            $active_integrations[] = 'Polylang';
            $integration_states[] = 'Polylang: runtime API detected';
        }

        if (defined('ICL_SITEPRESS_VERSION') && ! in_array('WPML', $active_integrations, true)) {
            $active_integrations[] = 'WPML';
            $integration_states[] = 'WPML: runtime API detected';
        }

        if (! empty($active_integrations)) {
            $multilingual_status = 'pass';
            $multilingual_description = 'One or more supported multilingual integrations are active. Detection does not verify translation configuration.';
            $multilingual_value = implode(', ', $integration_states);
            $multilingual_recommendation = 'Verify the translation relationship for the affected products and categories.';
        } elseif (! empty($inactive_integrations)) {
            $multilingual_status = 'info';
            $multilingual_description = 'Supported multilingual plugin(s) are installed but inactive.';
            $multilingual_value = implode(', ', $integration_states);
            $multilingual_recommendation = 'Activate the intended multilingual plugin if this site is meant to serve translated content.';
        } elseif (! $inventory_available) {
            $multilingual_status = 'info';
            $multilingual_description = 'Multilingual plugin availability could not be determined because the installed plugin inventory is unavailable.';
            $multilingual_value = 'Inventory unavailable';
            $multilingual_recommendation = 'Restore access to the WordPress plugin inventory and re-run the diagnostic.';
        } else {
            $multilingual_status = 'info';
            $multilingual_description = 'No supported multilingual plugin is installed.';
            $multilingual_value = 'None installed';
            $multilingual_recommendation = 'No action required unless this site is intended to serve multilingual content.';
        }

        $results[] = array(
            'id' => 'multilingual_woocommerce.multilingual_plugin_detection',
            'name' => 'Multilingual integration detection',
            'status' => $multilingual_status,
            'description' => $multilingual_description,
            'value' => $multilingual_value,
            'evidence' => $this->create_evidence(
                'Supported multilingual integrations were checked against plugin inventory, active plugin entries, and available runtime APIs.',
                'get_plugins(), get_option(active_plugins), pll_current_language(), ICL_SITEPRESS_VERSION',
                'Match known plugin files and inspect WPML and Polylang runtime markers',
                ! empty($active_integrations) ? implode(', ', $active_integrations) : (! $inventory_available ? 'Inventory unavailable' : (! empty($inactive_integrations) ? implode(', ', $inactive_integrations) : 'None detected')),
                array('Only the supported plugin list and the WPML and Polylang runtime markers are inspected. Detection does not verify language configuration, translated content, or compatibility.')
            ),
            'recommendation' => $multilingual_recommendation,
        );

        $results[] = array(
            'id' => 'multilingual_woocommerce.cart_session_scope',
            'name' => 'Cart/session diagnostic limitation',
            'status' => 'info',
            'description' => 'The admin snapshot does not represent a visitor’s live WooCommerce cart or prove whether the session survives a language switch.',
            'value' => 'Frontend reproduction and before/after capture required',
            'evidence' => $this->create_evidence(
                'The diagnostic runs in an administrative request and does not inspect customer cart or session contents.',
                'Diagnostic execution context',
                'Read-only scope boundary',
                'Customer sessions not inspected',
                array('A separate frontend reproduction is required to determine whether cart state survives a language switch.')
            ),
            'recommendation' => 'Reproduce the issue in a test session and compare product IDs, quantities, prices, language, URL, and cart contents before and after switching languages.',
        );

        $results[] = array(
            'id' => 'multilingual_woocommerce.translation_mapping',
            'name' => 'Product translation mapping',
            'status' => 'info',
            'description' => 'Translation mappings are not inferred from matching product IDs. Different languages may legitimately use different product IDs.',
            'value' => 'Not inspected in this initial version',
            'evidence' => $this->create_evidence(
                'Product translation relationships are not inspected by this version of the diagnostic.',
                'Multilingual integration APIs',
                'No adapter-specific translation mapping query is performed',
                'Not inspected',
                array('Product IDs can legitimately differ across languages. A mapping must be read through the detected integration API; matching IDs are not proof of translation equivalence.')
            ),
            'recommendation' => 'Next iteration: add adapter-specific checks for the detected multilingual plugin and compare the source product with its translated counterpart.',
        );

        return $results;
    }

    /**
     * Get plugin files active on this site, including network activation.
     *
     * @return array
     */
    private function get_active_plugins()
    {
        $active_plugins = (array) get_option('active_plugins', array());

        if (is_multisite()) {
            $network_plugins = array_keys(
                (array) get_site_option('active_sitewide_plugins', array())
            );

            $active_plugins = array_merge($active_plugins, $network_plugins);
        }

        return array_values(array_unique($active_plugins));
    }

    /**
     * Get the installed plugin inventory.
     *
     * @return array
     */
    private function get_installed_plugins()
    {
        if (! function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        if (! function_exists('get_plugins')) {
            return array();
        }

        $plugins = get_plugins();

        return is_array($plugins) ? $plugins : null;
    }
}
