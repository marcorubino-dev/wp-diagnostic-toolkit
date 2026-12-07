<?php

/**
 * Read-only plugin dependency and conflict-signal diagnostics.
 *
 * WordPress exposes declared plugin dependencies, but no universal API that
 * can prove arbitrary runtime conflicts between independently developed plugins.
 */

namespace WPDT\Diagnostics;

use WPDT\Core\DiagnosticInterface;

class PluginConflictDiagnostic implements DiagnosticInterface
{
    public function get_id()
    {
        return 'plugin_conflicts';
    }

    public function get_name()
    {
        return 'Plugin Conflict Intelligence';
    }

    /**
     * Build the active plugin file list, including network activation.
     *
     * @return array
     */
    private function active_plugins()
    {
        $active = (array) get_option('active_plugins', array());

        if (is_multisite()) {
            $network = (array) get_site_option('active_sitewide_plugins', array());
            $active = array_merge($active, array_keys($network));
        }

        return array_values(array_unique($active));
    }

    /**
     * Resolve a WordPress.org dependency slug against installed plugin files.
     *
     * @param string $slug Dependency slug.
     * @param array  $installed Installed plugin metadata.
     * @return string|null Matching plugin file, if found.
     */
    private function find_dependency_file($slug, array $installed)
    {
        foreach ($installed as $plugin_file => $metadata) {
            $directory = dirname($plugin_file);
            $directory_slug = '.' === $directory ? basename($plugin_file, '.php') : basename($directory);
            $file_slug = basename($plugin_file, '.php');

            if ($slug === $directory_slug || $slug === $file_slug) {
                return $plugin_file;
            }
        }

        return null;
    }

    /**
     * Inspect dependencies declared by active plugins.
     *
     * @return array
     */
    private function dependency_check()
    {
        if (! function_exists('get_plugins')) {
            return array(
                'value' => 'Not available',
                'status' => 'info',
                'description' => 'WordPress plugin metadata is not available in this request.',
                'recommendation' => 'Run this diagnostic from the WordPress administration environment.',
                'evidence' => 'get_plugins() is unavailable.',
            );
        }

        $installed = get_plugins();
        $active = $this->active_plugins();

        if (! is_array($installed)) {
            return array(
                'value' => 'Not available',
                'status' => 'info',
                'description' => 'The installed plugin inventory could not be inspected.',
                'recommendation' => 'Refresh the administration request and run the diagnostic again.',
                'evidence' => 'get_plugins() did not return an array.',
            );
        }

        $declared = 0;
        $missing = array();
        $inactive = array();
        $resolved = array();

        foreach ($active as $plugin_file) {
            if (! isset($installed[$plugin_file]) || ! is_array($installed[$plugin_file])) {
                continue;
            }

            $plugin = $installed[$plugin_file];
            $requirements = isset($plugin['RequiresPlugins'])
                ? trim((string) $plugin['RequiresPlugins'])
                : '';

            if ('' === $requirements) {
                continue;
            }

            $slugs = preg_split('/[\s,]+/', strtolower($requirements), -1, PREG_SPLIT_NO_EMPTY);

            foreach (array_unique($slugs) as $slug) {
                $slug = preg_replace('/[^a-z0-9_-]/', '', $slug);

                if ('' === $slug) {
                    continue;
                }

                $declared++;
                $dependency_file = $this->find_dependency_file($slug, $installed);

                if (null === $dependency_file) {
                    $missing[] = $plugin['Name'] . ' requires ' . $slug . ', which is not installed.';
                    continue;
                }

                if (! in_array($dependency_file, $active, true)) {
                    $inactive[] = $plugin['Name'] . ' requires ' . $slug . ', which is installed but inactive.';
                    continue;
                }

                $resolved[] = $plugin['Name'] . ' → ' . $slug;
            }
        }

        $issues = count($missing) + count($inactive);

        if ($issues > 0) {
            $status = 'warning';
            $description = sprintf(
                '%d declared plugin dependency issue(s) were found: %d missing and %d installed but inactive.',
                $issues,
                count($missing),
                count($inactive)
            );
            $recommendation = 'Review the affected plugin requirements. Install or activate dependencies only after confirming that the dependent plugin is intended to run.';
        } elseif ($declared > 0) {
            $status = 'pass';
            $description = 'All declared dependencies inspected for active plugins resolve to installed and active plugin files.';
            $recommendation = 'No action is indicated by the declared dependency metadata.';
        } else {
            $status = 'info';
            $description = 'No active plugin declared dependencies through the standard RequiresPlugins header.';
            $recommendation = 'Treat dependency coverage as unknown; plugins may have undocumented or runtime-specific dependencies.';
        }

        $details = array_merge($missing, $inactive);
        if (empty($details) && ! empty($resolved)) {
            $details = $resolved;
        }

        return array(
            'value' => sprintf(
                '%d declared; %d missing; %d inactive',
                $declared,
                count($missing),
                count($inactive)
            ),
            'status' => $status,
            'description' => $description,
            'recommendation' => $recommendation,
            'evidence' => array(
                'schema' => 'wpdt.evidence.v1',
                'summary' => empty($details)
                    ? 'No unresolved declared plugin dependencies were observed.'
                    : implode(' ', $details),
                'source' => 'get_plugins(), get_option(active_plugins), get_site_option(active_sitewide_plugins)',
                'method' => 'Compare RequiresPlugins declarations from active plugin metadata with installed plugin slugs and site/network active plugin files.',
                'observed_value' => $issues,
                'limitations' => array(
                    'Only dependencies declared through the standard RequiresPlugins plugin header are inspected.',
                    'Custom, optional, runtime, and vendor-specific dependencies may not be declared here.',
                    'A resolved dependency does not prove that the two plugins work correctly together.',
                ),
            ),
        );
    }

    /**
     * Explain the limits of generic conflict detection.
     *
     * @return array
     */
    private function conflict_boundary()
    {
        return array(
            'name' => 'Runtime conflict verification',
            'id' => 'plugin_conflicts.conflict_verification_boundary',
            'value' => 'Not established by metadata alone',
            'status' => 'info',
            'description' => 'WordPress does not provide a universal registry of plugin conflicts. Similar features, shared integrations, or co-installation do not prove a runtime conflict.',
            'recommendation' => 'For a reproducible failure, compare behavior with controlled plugin isolation in a staging copy and correlate the result with relevant PHP or browser errors.',
            'evidence' => array(
                'schema' => 'wpdt.evidence.v1',
                'summary' => 'This module inspects declared dependency metadata and does not infer runtime conflicts from plugin names or feature categories.',
                'source' => 'WordPress plugin metadata and activation options',
                'method' => 'Review the available standard dependency declarations; no generic conflict declaration or runtime isolation API is exposed by WordPress core.',
                'observed_value' => 'No universal conflict registry',
                'limitations' => array(
                    'This read-only request does not deactivate plugins, replay frontend requests, inspect customer sessions, or read PHP log contents.',
                    'A clean dependency result is not proof that plugins are mutually compatible.',
                ),
            ),
        );
    }

    /**
     * Run plugin relationship checks.
     *
     * @return array
     */
    public function run()
    {
        $dependencies = $this->dependency_check();

        return array(
            array(
                'name' => 'Declared plugin dependencies',
                'id' => 'plugin_conflicts.declared_dependencies',
                'value' => $dependencies['value'],
                'status' => $dependencies['status'],
                'description' => $dependencies['description'],
                'recommendation' => $dependencies['recommendation'],
                'evidence' => $dependencies['evidence'],
            ),
            $this->conflict_boundary(),
        );
    }
}
