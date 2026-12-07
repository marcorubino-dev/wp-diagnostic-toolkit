<?php

/**
 * WordPress update and declared compatibility diagnostics.
 *
 * This module summarizes cached WordPress update data and declared minimum
 * requirements. It does not install updates or prove runtime compatibility.
 */

namespace WPDT\\Diagnostics;

use WPDT\\Core\\DiagnosticInterface;

class UpdatesCompatibilityDiagnostic implements DiagnosticInterface
{
    public function get_id()
    {
        return 'updates_compatibility';
    }

    public function get_name()
    {
        return 'Updates & Compatibility';
    }

    /**
     * Create structured evidence using the shared result evidence contract.
     *
     * @param string $summary Evidence summary.
     * @param string $source Data source.
     * @param string $method Inspection method.
     * @param mixed  $observed_value Observed scalar value.
     * @param array  $limitations Evidence limitations.
     * @return array
     */
    private function evidence($summary, $source, $method, $observed_value = null, $limitations = array())
    {
        return array(
            'schema' => 'wpdt.evidence.v1',
            'summary' => $summary,
            'source' => $source,
            'method' => $method,
            'observed_value' => is_scalar($observed_value) ? $observed_value : null,
            'limitations' => $limitations,
        );
    }

    /**
     * Inspect the cached WordPress core update response.
     *
     * @return array
     */
    private function core_updates()
    {
        $updates = get_site_transient('update_core');

        if (!is_object($updates) || !isset($updates->updates) || !is_array($updates->updates)) {
            return array(
                'value' => 'Not available',
                'status' => 'info',
                'description' => 'WordPress core update information is unavailable or has an unexpected structure.',
                'recommendation' => 'Refresh WordPress update information and run the diagnostics again.',
                'evidence' => $this->evidence(
                    'The cached WordPress core update response could not be inspected.',
                    'get_site_transient(update_core)',
                    'Validate the updates collection in the core update transient',
                    null,
                    array('A missing or malformed transient does not establish whether a core update exists.')
                ),
            );
        }

        foreach ($updates->updates as $update) {
            if (!is_object($update) || !isset($update->response)) {
                continue;
            }

            if (in_array($update->response, array('upgrade', 'autoupdate'), true)) {
                $version = isset($update->version) ? (string) $update->version : 'Version not supplied';

                return array(
                    'value' => $version,
                    'status' => 'warning',
                    'description' => 'WordPress reports an available core update.',
                    'recommendation' => 'Review the release and verify backups, PHP compatibility, and extensions before updating.',
                    'evidence' => $this->evidence(
                        'WordPress returned a core update entry marked as an upgrade.',
                        'get_site_transient(update_core)',
                        'Inspect the response and version fields in the cached core update collection',
                        $version,
                        array('The cached response does not prove that an update is safe for this site or that the update will complete successfully.')
                    ),
                );
            }
        }

        return array(
            'value' => 'No update reported',
            'status' => 'pass',
            'description' => 'The current cached WordPress core response does not report an upgrade.',
            'recommendation' => 'No core update action is indicated by the current cached response.',
            'evidence' => $this->evidence(
                'No core update entry marked as upgrade or autoupdate was found.',
                'get_site_transient(update_core)',
                'Inspect response values in the cached core update collection',
                'No upgrade entry',
                array('This is based on cached WordPress update data and does not independently contact the update service.')
            ),
        );
    }

    /**
     * Count update entries that correspond to installed plugins.
     *
     * @return array
     */
    private function plugin_updates()
    {
        $installed = get_plugins();
        $updates = get_site_transient('update_plugins');

        if (!is_array($installed) || false === $updates || !is_object($updates)
            || !isset($updates->response) || !is_array($updates->response)
        ) {
            return array(
                'value' => 'Not available',
                'status' => 'info',
                'description' => 'Installed plugin update information is unavailable or malformed.',
                'recommendation' => 'Refresh WordPress update information and run the diagnostics again.',
                'evidence' => $this->evidence(
                    'The installed plugin inventory or cached update response could not be inspected.',
                    'get_plugins() and get_site_transient(update_plugins)',
                    'Validate the installed plugin collection and update response',
                    null,
                    array('The result cannot establish whether plugin updates are pending when either source is unavailable.')
                ),
            );
        }

        $count = 0;
        foreach ($updates->response as $plugin_file => $update) {
            if (array_key_exists($plugin_file, $installed)) {
                $count++;
            }
        }

        return array(
            'value' => $count . ' available',
            'status' => $count > 0 ? 'warning' : 'pass',
            'description' => $count > 0
                ? $count . ' installed plugin(s) have an update reported by WordPress, including inactive plugins.'
                : 'WordPress reports no updates for installed plugins.',
            'recommendation' => $count > 0
                ? 'Review each update and assess dependencies and site-specific changes before applying it.'
                : 'No plugin update action is indicated by the current cached response.',
            'evidence' => $this->evidence(
                'Installed plugin files were matched against the cached plugin update response.',
                'get_plugins() and get_site_transient(update_plugins)',
                'Count update response entries whose plugin file exists in the installed plugin inventory',
                $count,
                array('The count includes active and inactive installed plugins. It does not establish compatibility or update success.')
            ),
        );
    }

    /**
     * Count update entries that correspond to installed themes.
     *
     * @return array
     */
    private function theme_updates()
    {
        $installed = wp_get_themes();
        $updates = get_site_transient('update_themes');

        if (!is_array($installed) || false === $updates || !is_object($updates)
            || !isset($updates->response) || !is_array($updates->response)
        ) {
            return array(
                'value' => 'Not available',
                'status' => 'info',
                'description' => 'Installed theme update information is unavailable or malformed.',
                'recommendation' => 'Refresh WordPress update information and run the diagnostics again.',
                'evidence' => $this->evidence(
                    'The installed theme inventory or cached update response could not be inspected.',
                    'wp_get_themes() and get_site_transient(update_themes)',
                    'Validate the installed theme collection and update response',
                    null,
                    array('The result cannot establish whether theme updates are pending when either source is unavailable.')
                ),
            );
        }

        $count = 0;
        foreach ($updates->response as $stylesheet => $update) {
            if (array_key_exists($stylesheet, $installed)) {
                $count++;
            }
        }

        return array(
            'value' => $count . ' available',
            'status' => $count > 0 ? 'warning' : 'pass',
            'description' => $count > 0
                ? $count . ' installed theme(s) have an update reported by WordPress.'
                : 'WordPress reports no updates for installed themes.',
            'recommendation' => $count > 0
                ? 'Review theme updates and account for child themes and customizations before applying them.'
                : 'No theme update action is indicated by the current cached response.',
            'evidence' => $this->evidence(
                'Installed theme stylesheet identifiers were matched against the cached theme update response.',
                'wp_get_themes() and get_site_transient(update_themes)',
                'Count update response entries whose stylesheet key exists in the installed theme inventory',
                $count,
                array('The count covers installed themes, not only the active theme. It does not establish compatibility or update success.')
            ),
        );
    }

    /**
     * Report whether automatic updates are enabled for one update type.
     *
     * @param string $type Update type.
     * @param string $label Display label.
     * @return array
     */
    private function auto_update_setting($type, $label)
    {
        if (!function_exists('wp_is_auto_update_enabled_for_type')) {
            return array(
                'name' => $label . ' automatic updates',
                'id' => 'updates_compatibility.' . $type . '_auto_updates',
                'value' => 'Not available',
                'status' => 'info',
                'description' => 'This WordPress installation does not expose the automatic-update inspection API.',
                'recommendation' => 'Review the update settings supported by this WordPress version.',
                'evidence' => $this->evidence(
                    'The automatic-update API is unavailable.',
                    'wp_is_auto_update_enabled_for_type()',
                    'Check whether the WordPress API exists before querying the setting'
                ),
            );
        }

        $enabled = (bool) wp_is_auto_update_enabled_for_type($type);

        return array(
            'name' => $label . ' automatic updates',
            'id' => 'updates_compatibility.' . $type . '_auto_updates',
            'value' => $enabled ? 'Enabled' : 'Disabled',
            'status' => 'info',
            'description' => $enabled
                ? 'Automatic updates are enabled for ' . strtolower($label) . '.'
                : 'Automatic updates are disabled for ' . strtolower($label) . '. This is a configuration state, not proof of a fault.',
            'recommendation' => 'Confirm that this setting matches the site owner\'s maintenance and release policy.',
            'evidence' => $this->evidence(
                'WordPress reported the automatic-update setting for ' . strtolower($label) . '.',
                'wp_is_auto_update_enabled_for_type()',
                'Query the automatic-update policy for the ' . $type . ' update type',
                $enabled,
                array('The setting does not prove that an update is available, will be applied, or will complete successfully.')
            ),
        );
    }

    /**
     * Compare declared minimum PHP and WordPress requirements with the runtime.
     *
     * @return array
     */
    private function declared_requirements()
    {
        $plugins = get_plugins();
        $themes = wp_get_themes();
        $php_conflicts = array();
        $wp_conflicts = array();
        $missing = 0;
        $checked = 0;
        $wp_version = get_bloginfo('version');
        $php_version = PHP_VERSION;

        foreach ($plugins as $file => $plugin) {
            $label = isset($plugin['Name']) ? $plugin['Name'] : $file;
            $php_required = isset($plugin['RequiresPHP']) ? trim($plugin['RequiresPHP']) : '';
            $wp_required = isset($plugin['RequiresWP']) ? trim($plugin['RequiresWP']) : '';

            if ($php_required !== '') {
                $checked++;
                if (version_compare($php_version, $php_required, '<')) {
                    $php_conflicts[] = $label;
                }
            } elseif ($wp_required === '') {
                $missing++;
            }

            if ($wp_required !== '' && version_compare($wp_version, $wp_required, '<')) {
                $wp_conflicts[] = $label;
            }
        }

        foreach ($themes as $stylesheet => $theme) {
            $label = $theme->get('Name') ? $theme->get('Name') : $stylesheet;
            $php_required = trim((string) $theme->get('RequiresPHP'));
            $wp_required = trim((string) $theme->get('RequiresWP'));

            if ($php_required !== '') {
                $checked++;
                if (version_compare($php_version, $php_required, '<')) {
                    $php_conflicts[] = $label;
                }
            } elseif ($wp_required === '') {
                $missing++;
            }

            if ($wp_required !== '' && version_compare($wp_version, $wp_required, '<')) {
                $wp_conflicts[] = $label;
            }
        }

        $conflicts = count($php_conflicts) + count($wp_conflicts);
        $status = $conflicts > 0 ? 'warning' : (($missing > 0 || 0 === $checked) ? 'info' : 'pass');

        if ($conflicts > 0) {
            $description = sprintf(
                '%d installed extension(s) declare minimum PHP or WordPress requirements above the versions currently running.',
                $conflicts
            );
            $recommendation = 'Review the affected extension requirements before updating or activating those components.';
        } elseif ($missing > 0 || 0 === $checked) {
            $description = 'No declared minimum-version conflict was detected, but some installed components do not expose enough requirement metadata for a complete comparison.';
            $recommendation = 'Treat components without declared requirements as unverified; consult their vendor documentation when planning updates.';
        } else {
            $description = 'All inspected declared minimum PHP and WordPress requirements are met by the current runtime.';
            $recommendation = 'No minimum-version conflict was found in the metadata inspected.';
        }

        return array(
            'value' => sprintf('%d conflict(s); %d component(s) without requirement metadata', $conflicts, $missing),
            'status' => $status,
            'description' => $description,
            'recommendation' => $recommendation,
            'evidence' => $this->evidence(
                'Declared minimum PHP and WordPress requirements were compared with the current runtime versions.',
                'get_plugins(), wp_get_themes(), PHP_VERSION, get_bloginfo(version)',
                'Compare RequiresPHP and RequiresWP metadata when present using version_compare()',
                sprintf(
                    'PHP conflicts: %d; WordPress conflicts: %d; components without minimum requirement metadata: %d; PHP requirements inspected: %d',
                    count($php_conflicts),
                    count($wp_conflicts),
                    $missing,
                    $checked
                ),
                array(
                    'Missing requirement headers are not evidence of compatibility.',
                    'Declared minimum versions do not prove runtime compatibility, successful operation, or compatibility with other plugins and themes.',
                    'This check does not interpret vendor-specific notices or tested-up-to metadata.'
                )
            ),
        );
    }

    /**
     * Run update and compatibility checks.
     *
     * @return array
     */
    public function run()
    {
        $core = $this->core_updates();
        $plugins = $this->plugin_updates();
        $themes = $this->theme_updates();
        $requirements = $this->declared_requirements();

        return array(
            array(
                'name' => 'WordPress core updates',
                'id' => 'updates_compatibility.core_updates',
                'value' => $core['value'],
                'status' => $core['status'],
                'description' => $core['description'],
                'recommendation' => $core['recommendation'],
                'evidence' => $core['evidence'],
            ),
            array(
                'name' => 'Installed plugin updates',
                'id' => 'updates_compatibility.plugin_updates',
                'value' => $plugins['value'],
                'status' => $plugins['status'],
                'description' => $plugins['description'],
                'recommendation' => $plugins['recommendation'],
                'evidence' => $plugins['evidence'],
            ),
            array(
                'name' => 'Installed theme updates',
                'id' => 'updates_compatibility.theme_updates',
                'value' => $themes['value'],
                'status' => $themes['status'],
                'description' => $themes['description'],
                'recommendation' => $themes['recommendation'],
                'evidence' => $themes['evidence'],
            ),
            array(
                'name' => 'Declared minimum requirements',
                'id' => 'updates_compatibility.declared_requirements',
                'value' => $requirements['value'],
                'status' => $requirements['status'],
                'description' => $requirements['description'],
                'recommendation' => $requirements['recommendation'],
                'evidence' => $requirements['evidence'],
            ),
            $this->auto_update_setting('core', 'WordPress core'),
            $this->auto_update_setting('plugin', 'Plugin'),
            $this->auto_update_setting('theme', 'Theme'),
        );
    }
}
