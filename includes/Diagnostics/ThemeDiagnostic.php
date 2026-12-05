<?php

/**
 * WordPress theme diagnostics.
 */

namespace WPDT\Diagnostics;

use WPDT\Core\DiagnosticInterface;

class ThemeDiagnostic implements DiagnosticInterface
{
    /**
     * Get the diagnostic identifier.
     *
     * @return string
     */
    public function get_id()
    {
        return 'themes';
    }

    /**
     * Get the diagnostic name.
     *
     * @return string
     */
    public function get_name()
    {
        return 'WordPress Themes';
    }

    /**
     * Build a versioned evidence record for a theme check.
     *
     * @param string $summary        Human-readable evidence summary.
     * @param string $source         WordPress API or theme metadata source.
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
     * Run theme checks.
     *
     * @return array
     */
    public function run()
    {
        $themes = wp_get_themes();
        $active_theme = wp_get_theme();
        $stylesheet = $active_theme->get_stylesheet();
        $template = $active_theme->get_template();
        $is_child_theme = $stylesheet !== $template;

        $results = array(
            array(
                'name'        => 'Installed themes',
                'id' => 'themes.installed_themes',
                'value'       => count($themes),
                'status'      => 'info',
                'description' => 'Total number of themes installed on this site.',
                'evidence'    => $this->create_evidence('WordPress returned the installed theme collection.', 'wp_get_themes()', 'Count the returned theme entries', count($themes), array('The count does not indicate whether installed themes are maintained, compatible, or actively used.')),
            ),
            array(
                'name'        => 'Active theme',
                'id' => 'themes.active_theme',
                'value'       => $active_theme->get('Name'),
                'status'      => 'info',
                'description' => 'Theme currently active on this site.',
                'evidence'    => $this->create_evidence('WordPress identified the active theme.', 'wp_get_theme()', 'Read the active theme name and stylesheet identifier', $active_theme->get('Name') . ' (' . $stylesheet . ')', array('The stylesheet identifier is a directory key, not a security or compatibility assessment.')),
            ),
            array(
                'name'        => 'Active theme version',
                'id' => 'themes.active_theme_version',
                'value'       => $active_theme->get('Version')
                    ? $active_theme->get('Version')
                    : 'Not declared',
                'status'      => 'info',
                'description' => 'Version declared by the active theme stylesheet.',
                'evidence'    => $this->create_evidence('The active theme version was read from its theme metadata.', 'WP_Theme::get(Version)', 'Read the Version theme header', $active_theme->get('Version') ? $active_theme->get('Version') : null, array('A declared version does not establish whether a newer release exists or whether the theme is up to date.')),
            ),
        );

        if ($is_child_theme) {
            $parent_theme = wp_get_theme($template);
            $parent_exists = $parent_theme->exists();

            $results[] = array(
                'name'           => 'Child theme parent',
                'id' => 'themes.child_theme_parent',
                'value'          => $parent_exists
                    ? $parent_theme->get('Name') . ' (' . $template . ')'
                    : $template . ' (missing)',
                'status'         => $parent_exists ? 'pass' : 'warning',
                'description'    => $parent_exists
                    ? 'The active child theme parent is installed.'
                    : 'The active child theme references a parent theme that is not installed.',
                'recommendation' => $parent_exists
                    ? 'No action required.'
                    : 'Install the required parent theme or correct the child theme Template header.',
                'evidence'       => $this->create_evidence('The active theme stylesheet and template identifiers were compared to determine whether a parent theme is required.', 'WP_Theme::get_stylesheet(), WP_Theme::get_template(), WP_Theme::exists()', 'Compare stylesheet and template identifiers, then check the referenced parent theme', $parent_exists ? $parent_theme->get('Name') . ' (' . $template . ')' : $template . ' (missing)', array('The check confirms whether WordPress can resolve the referenced parent theme; it does not assess parent-child compatibility or customizations.')),
            );
        } else {
            $results[] = array(
                'name'        => 'Child theme parent',
                'id' => 'themes.child_theme_parent',
                'value'       => 'Not applicable',
                'status'      => 'info',
                'description' => 'The active theme is not a child theme.',
                'evidence'    => $this->create_evidence('The active theme stylesheet and template identifiers match.', 'WP_Theme::get_stylesheet() and WP_Theme::get_template()', 'Compare active theme stylesheet and template identifiers', $stylesheet, array('A matching identifier means WordPress does not identify this active theme as a child theme.')),
            );
        }

        $update_result = $this->get_active_theme_update($stylesheet);

        $results[] = array(
            'name'           => 'Active theme updates',
            'id' => 'themes.active_theme_updates',
            'value'          => $update_result['value'],
            'status'         => $update_result['status'],
            'description'    => $update_result['description'],
            'recommendation' => $update_result['recommendation'],
            'evidence'       => $update_result['evidence'],
        );

        return $results;
    }

    /**
     * Check whether WordPress reports an update for the active theme.
     *
     * @param string $stylesheet Active theme stylesheet directory.
     * @return array
     */
    private function get_active_theme_update($stylesheet)
    {
        $updates = get_site_transient('update_themes');

        if (
            false === $updates
            || ! isset($updates->response)
            || ! is_array($updates->response)
        ) {
            return array(
                'value'          => 'Not available',
                'status'         => 'info',
                'description'    => 'Theme update information is not currently available.',
                'recommendation' => 'Refresh WordPress update information and re-run the audit.',
                'evidence'       => $this->create_evidence('WordPress theme update information is unavailable.', 'get_site_transient(update_themes)', 'Inspect the update transient and its response collection', null, array('A missing or malformed transient cannot establish whether an update exists.')),
            );
        }

        if (! isset($updates->response[$stylesheet])) {
            return array(
                'value'          => 'No update available',
                'status'         => 'pass',
                'description'    => 'WordPress reports no available update for the active theme.',
                'recommendation' => 'No action required.',
                'evidence'       => $this->create_evidence('WordPress reports no update entry for the active theme stylesheet.', 'get_site_transient(update_themes)', 'Check whether the active stylesheet key exists in the response collection', 'No update entry', array('This reflects the currently cached WordPress update response; it does not independently query the theme vendor.')),
            );
        }

        $update = $updates->response[$stylesheet];
        $new_version = is_object($update) && isset($update->new_version)
            ? $update->new_version
            : 'Available';

        return array(
            'value'          => $new_version,
            'status'         => 'warning',
            'description'    => 'An update is available for the active theme.',
            'recommendation' => 'Review the update and test it in a staging environment before applying it.',
            'evidence'       => $this->create_evidence('WordPress reports an update for the active theme.', 'get_site_transient(update_themes)', 'Read the new_version field for the active stylesheet response', $new_version, array('The update entry comes from cached WordPress update data; it does not establish release authenticity, compatibility, or successful installation.')),
        );
    }
}
