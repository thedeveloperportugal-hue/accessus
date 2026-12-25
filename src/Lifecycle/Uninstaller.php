<?php
/**
 * Plugin uninstall.
 *
 * @package Accessus
 */

namespace Accessus\Lifecycle;

use Accessus\Capabilities;
use Accessus\Database\Migrations;
use Accessus\Jobs\Scheduler;
use Accessus\Options;

/**
 * Removes plugin data, but only on sites where the owner enabled
 * "delete data on uninstall". Otherwise everything is kept so a reinstall
 * picks up where it left off.
 *
 * Runs from uninstall.php, where the plugin's hooks are not loaded, so every
 * cleanup step must be called from here directly.
 */
final class Uninstaller {

	/**
	 * Database handle.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Base table names to drop.
	 *
	 * @var string[]
	 */
	private $tables;

	/**
	 * Constructor.
	 *
	 * @param \wpdb    $wpdb   Database handle.
	 * @param string[] $tables Base table names, without the site prefix.
	 */
	public function __construct( \wpdb $wpdb, array $tables ) {
		$this->wpdb   = $wpdb;
		$this->tables = $tables;
	}

	/**
	 * Entry point from uninstall.php.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		global $wpdb;
		( new self( $wpdb, Migrations::tables() ) )->run();
	}

	/**
	 * Uninstall on this site, or on every site of a network.
	 *
	 * User meta is shared across a network, so it is removed only when the main
	 * site opted in to deleting data.
	 *
	 * @return void
	 */
	public function run(): void {
		if ( ! is_multisite() ) {
			$this->delete_scheduled_actions();
			if ( Options::delete_data_on_uninstall() ) {
				$this->delete_site_data();
				$this->delete_user_meta();
			}
			return;
		}

		$main_site_opted_in = false;
		$site_ids           = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			$this->delete_scheduled_actions();
			if ( Options::delete_data_on_uninstall() ) {
				if ( get_main_site_id() === (int) $site_id ) {
					$main_site_opted_in = true;
				}
				$this->delete_site_data();
			}
			restore_current_blog();
		}

		if ( $main_site_opted_in ) {
			$this->delete_user_meta();
		}
	}

	/**
	 * Remove the plugin's Action Scheduler actions and their logs (M2-07),
	 * whatever the data setting: without the plugin, pending ones would only
	 * fail. Action Scheduler isn't loaded during uninstall, so this works on its
	 * tables directly, when they exist. The tables stay: other plugins use them.
	 *
	 * @return void
	 */
	private function delete_scheduled_actions(): void {
		$wpdb    = $this->wpdb;
		$groups  = $wpdb->prefix . 'actionscheduler_groups';
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		$logs    = $wpdb->prefix . 'actionscheduler_logs';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Action Scheduler isn't loaded during uninstall.
		if ( $groups !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $groups ) ) ) ) {
			return;
		}
		$group_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT group_id FROM %i WHERE slug = %s', $groups, Scheduler::GROUP ) );
		if ( $group_id < 1 ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE l FROM %i l INNER JOIN %i a ON l.action_id = a.action_id WHERE a.group_id = %d', $logs, $actions, $group_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE group_id = %d', $actions, $group_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE group_id = %d', $groups, $group_id ) );
		// phpcs:enable
	}

	/**
	 * Remove the plugin's capabilities from the current site's roles, drop its
	 * tables and delete its options and transients.
	 *
	 * Capabilities granted to individual users (rather than roles), e.g. by a role
	 * editor plugin, are left in place.
	 *
	 * @return void
	 */
	private function delete_site_data(): void {
		Capabilities::remove_from_all_roles();

		$wpdb = $this->wpdb;

		foreach ( $this->tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own tables.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
		}

		$prefixes = array(
			Options::PREFIX,
			'_transient_' . Options::PREFIX,
			'_transient_timeout_' . Options::PREFIX,
		);
		foreach ( $prefixes as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk delete by prefix on uninstall.
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE option_name LIKE %s',
					$wpdb->options,
					$wpdb->esc_like( $prefix ) . '%'
				)
			);
		}

		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Delete the plugin's user meta for all users.
	 *
	 * @return void
	 */
	private function delete_user_meta(): void {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk delete by prefix on uninstall.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE meta_key LIKE %s',
				$wpdb->usermeta,
				$wpdb->esc_like( Options::PREFIX ) . '%'
			)
		);
	}
}
