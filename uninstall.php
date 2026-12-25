<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Data is removed only on sites where "delete data on uninstall" is enabled.
 *
 * @package Accessus
 */

namespace Accessus;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
	Lifecycle\Uninstaller::uninstall();
}
