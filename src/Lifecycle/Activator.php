<?php
/**
 * Plugin activation.
 *
 * @package Accessus
 */

namespace Accessus\Lifecycle;

use Accessus\Capabilities;
use Accessus\Database\Migrations;
use Accessus\Database\Migrator;
use Accessus\Options;

/**
 * Sets up a site: default options, then database migrations.
 *
 * Safe to run any number of times: add_option() never overwrites existing values
 * and migrations only apply versions newer than the stored one.
 */
final class Activator {

	/**
	 * Activation hook callback.
	 *
	 * On network activation nothing runs here: each site is set up the first time
	 * it loads (see Plugin::init()), so activating on a large network can't time out.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			return;
		}

		self::install_site( new Migrator( Migrations::all() ) );
	}

	/**
	 * Add default options, grant default capabilities and run pending migrations
	 * for the current site.
	 *
	 * @param Migrator $migrator Migration runner.
	 * @return bool True when the site's database is up to date.
	 */
	public static function install_site( Migrator $migrator ): bool {
		add_option( Options::SETTINGS, Options::default_settings() );
		add_option( Options::INSTALLED_AT, time(), '', false );
		Capabilities::maybe_grant_defaults();

		return $migrator->run();
	}
}
