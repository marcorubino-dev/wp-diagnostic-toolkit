<?php

/**
 * Plugin Name: WP Diagnostic Toolkit
 * Description: Read-only diagnostics for WordPress environments.
 * Version: 0.3.1
 * Requires PHP: 7.4
 * Author: Marco Rubino
 * License: GPL-2.0-or-later
 * Text Domain: wp-diagnostic-toolkit
 */

defined('ABSPATH') || exit;

define('WPDT_VERSION', '0.3.1');
define('WPDT_PATH', plugin_dir_path(__FILE__));
define('WPDT_URL', plugin_dir_url(__FILE__));

spl_autoload_register(
    function ($class) {
        $prefix = 'WPDT\\';

        if (strpos($class, $prefix) !== 0) {
            return;
        }

        $relative_class = substr($class, strlen($prefix));

        $file = WPDT_PATH . 'includes/' . str_replace(
            '\\',
            '/',
            $relative_class
        ) . '.php';

        if (file_exists($file)) {
            require_once $file;
        }
    }
);

$diagnostic_manager = new WPDT\Core\DiagnosticManager();

$diagnostic_manager->register(
    new WPDT\Diagnostics\EnvironmentDiagnostic()
);

$diagnostic_manager->register(
    new WPDT\Diagnostics\HttpSslDiagnostic()
);

$diagnostic_manager->register(
    new WPDT\Diagnostics\PluginDiagnostic()
);

$diagnostic_manager->register(
    new WPDT\Diagnostics\ThemeDiagnostic()
);

$diagnostic_manager->register(
    new WPDT\Diagnostics\ServerDiagnostic()
);

$diagnostic_manager->register(
    new WPDT\Diagnostics\DiskSpaceDiagnostic()
);

$diagnostic_manager->register(
    new WPDT\Diagnostics\MultilingualWooCommerceDiagnostic()
);

$diagnostic_manager->register(
    new WPDT\Diagnostics\UpdatesCompatibilityDiagnostic()
);

$diagnostic_manager->register(
    new WPDT\Diagnostics\PluginConflictDiagnostic()
);

$admin = new WPDT\Admin\Admin($diagnostic_manager);

add_action(
    'admin_menu',
    array($admin, 'register_menu')
);

add_action(
    'admin_enqueue_scripts',
    array($admin, 'enqueue_assets')
);
