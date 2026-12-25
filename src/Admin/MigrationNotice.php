<?php
/**
 * Admin notice for failed database migrations.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Contracts\Registrable;
use Accessus\Options;

/**
 * Tells administrators when a database update failed and that it will be retried.
 */
final class MigrationNotice implements Registrable {

	/**
	 * Hook the notice.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Print the notice when the last migration failed.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$error = get_option( Options::MIGRATION_ERROR );
		if ( ! is_array( $error ) || ! isset( $error['version'] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p><p>%3$s</p></div>',
			esc_html__( 'Accessus could not update its database.', 'accessus' ),
			esc_html(
				sprintf(
					/* translators: 1: migration step number, 2: step description, 3: database error message. */
					__( 'Step %1$d (%2$s) failed: %3$s', 'accessus' ),
					(int) $error['version'],
					isset( $error['description'] ) ? (string) $error['description'] : '',
					isset( $error['message'] ) ? (string) $error['message'] : ''
				)
			),
			esc_html__( 'Your existing data is safe. The update will be retried automatically within an hour. If this keeps happening, check that the database user can create and alter tables.', 'accessus' )
		);
	}
}
