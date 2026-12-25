<?php
/**
 * Migration 4: draft preview URLs.
 *
 * @package Accessus
 */

namespace Accessus\Database\Migrations;

use Accessus\Database\Migration;
use Accessus\Database\Schema;

/**
 * Adds urls.is_preview: 1 for a draft's preview URL (M1-10), whose results show
 * in the editor but stay out of site-wide lists until the post is published.
 * dbDelta adds the missing column from Schema; existing rows get 0.
 */
final class AddPreviewUrls extends Migration {

	/**
	 * Version.
	 *
	 * @return int
	 */
	public function version(): int {
		return 4;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return 'Add preview URLs';
	}

	/**
	 * Add the column.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;

		$this->db_delta( Schema::create_table_sql( Schema::URLS, $wpdb->prefix, $wpdb->get_charset_collate() ) );
	}
}
