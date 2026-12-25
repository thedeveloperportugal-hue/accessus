<?php
/**
 * Accessibility statement storage.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;

/**
 * The statements table (M3-03).
 *
 * - **The draft:** one per language, version 0, saved over and over. Its
 *   revision counts the saves; a save that names an older revision is
 *   refused, so two people editing don't overwrite each other.
 * - **Versions:** each publish copies the draft into a new row with the next
 *   version number for its language, from 1. Versions are never changed,
 *   except for the page they were published to (M3-06).
 * - **Baseline:** each version keeps the types of issue that were open when
 *   it was published (M3-07, Statement\Freshness), as JSON.
 */
class StatementRepository extends Repository {

	public const DRAFT     = 'draft';
	public const PUBLISHED = 'published';

	/** Tries to take the next version number when another publish took it first. */
	private const PUBLISH_TRIES = 3;

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::STATEMENTS;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'lang'              => '%s',
			'version'           => '%d',
			'status'            => '%s',
			'data'              => '%s',
			'revision'          => '%d',
			'published_page_id' => '%d',
			'published_at'      => '%s',
			'baseline'          => '%s',
			'created_by'        => '%d',
			'created_at'        => '%s',
			'updated_at'        => '%s',
		);
	}

	/**
	 * A row with its data decoded.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array{id: int, lang: string, version: int, status: string, data: array<string, mixed>, revision: int, published_page_id: int, published_at: string|null, baseline: array<string, mixed>|null, created_by: int, created_at: string, updated_at: string}
	 */
	private static function decode( array $row ): array {
		$data = json_decode( (string) ( $row['data'] ?? '' ), true );
		return array(
			'id'                => (int) $row['id'],
			'lang'              => (string) $row['lang'],
			'version'           => (int) $row['version'],
			'status'            => (string) $row['status'],
			'data'              => is_array( $data ) ? $data : array(),
			'revision'          => (int) $row['revision'],
			'published_page_id' => (int) $row['published_page_id'],
			'published_at'      => isset( $row['published_at'] ) ? (string) $row['published_at'] : null,
			'baseline'          => self::baseline( $row['baseline'] ?? null ),
			'created_by'        => (int) $row['created_by'],
			'created_at'        => (string) $row['created_at'],
			'updated_at'        => (string) $row['updated_at'],
		);
	}

	/**
	 * A stored baseline, or null when there's none.
	 *
	 * @param mixed $json Column value.
	 * @return array<string, mixed>|null
	 */
	private static function baseline( $json ): ?array {
		$baseline = null === $json ? null : json_decode( (string) $json, true );
		return is_array( $baseline ) ? $baseline : null;
	}

	/**
	 * The draft of a language.
	 *
	 * @param string $lang Language.
	 * @return array<string, mixed>|null As decode() gives it.
	 */
	public function draft( string $lang ): ?array {
		$rows = $this->fetch( 'SELECT * FROM %i WHERE lang = %s AND version = 0 LIMIT 1', array( $this->table(), $lang ) );
		return $rows ? self::decode( $rows[0] ) : null;
	}

	/**
	 * Save a language's draft.
	 *
	 * @param string               $lang     Language.
	 * @param array<string, mixed> $data     Fields.
	 * @param int|null             $revision The revision the change was made to, or null to save regardless.
	 * @param int                  $user     Who saved it.
	 * @param string               $now      Current time, UTC.
	 * @return array<string, mixed>|null The draft as saved, or null when it was saved by someone else since $revision.
	 */
	public function save_draft( string $lang, array $data, ?int $revision, int $user, string $now ): ?array {
		$json    = (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
		$current = $this->draft( $lang );
		if ( null === $current ) {
			if ( null !== $revision && 0 !== $revision ) {
				return null;
			}
			$inserted = $this->quietly(
				'INSERT INTO %i (lang, version, status, data, revision, published_page_id, published_at, created_by, created_at, updated_at) VALUES (%s, 0, %s, %s, 1, 0, NULL, %d, %s, %s)',
				array( $this->table(), $lang, self::DRAFT, $json, $user, $now, $now )
			);
			// Another request made the draft first: its revision is newer.
			return false === $inserted ? null : $this->draft( $lang );
		}
		$expected = $revision ?? (int) $current['revision'];
		$updated  = $this->execute(
			'UPDATE %i SET data = %s, revision = revision + 1, created_by = %d, updated_at = %s WHERE id = %d AND revision = %d',
			array( $this->table(), $json, $user, $now, (int) $current['id'], $expected )
		);
		return 1 === (int) $updated ? $this->draft( $lang ) : null;
	}

	/**
	 * Publish a language's draft as its next version. The draft stays, to go
	 * on editing.
	 *
	 * @param string                    $lang     Language.
	 * @param int                       $user     Who published it.
	 * @param string                    $now      Current time, UTC.
	 * @param array<string, mixed>|null $baseline What was open, kept with the version (M3-07).
	 * @return array<string, mixed>|null The new version, or null without a draft.
	 */
	public function publish( string $lang, int $user, string $now, ?array $baseline = null ): ?array {
		$draft = $this->draft( $lang );
		if ( null === $draft ) {
			return null;
		}
		$json = (string) wp_json_encode( $draft['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
		$kept = null === $baseline ? null : (string) wp_json_encode( (object) $baseline, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
		$sql  = null === $kept
			? 'INSERT INTO %i (lang, version, status, data, revision, published_page_id, published_at, baseline, created_by, created_at, updated_at) VALUES (%s, %d, %s, %s, %d, 0, %s, NULL, %d, %s, %s)'
			: 'INSERT INTO %i (lang, version, status, data, revision, published_page_id, published_at, baseline, created_by, created_at, updated_at) VALUES (%s, %d, %s, %s, %d, 0, %s, %s, %d, %s, %s)';
		for ( $try = 0; $try < self::PUBLISH_TRIES; $try++ ) {
			$next     = $this->latest_version_number( $lang ) + 1;
			$args     = null === $kept
				? array( $this->table(), $lang, $next, self::PUBLISHED, $json, (int) $draft['revision'], $now, $user, $now, $now )
				: array( $this->table(), $lang, $next, self::PUBLISHED, $json, (int) $draft['revision'], $now, $kept, $user, $now, $now );
			$inserted = $this->quietly( $sql, $args );
			if ( false !== $inserted ) {
				return $this->version( $lang, $next );
			}
		}
		return null;
	}

	/**
	 * Keep only a language's latest published versions.
	 *
	 * @param string $lang Language.
	 * @param int    $keep How many to keep, from 1; 0 keeps them all.
	 * @return int Versions deleted.
	 */
	public function prune_versions( string $lang, int $keep ): int {
		if ( $keep < 1 ) {
			return 0;
		}
		$latest = $this->latest_version_number( $lang );
		if ( $latest <= $keep ) {
			return 0;
		}
		return (int) $this->execute( 'DELETE FROM %i WHERE lang = %s AND version > 0 AND version <= %d', array( $this->table(), $lang, $latest - $keep ) );
	}

	/**
	 * The highest version number of a language, or 0 when none is published.
	 *
	 * @param string $lang Language.
	 * @return int
	 */
	public function latest_version_number( string $lang ): int {
		$rows = $this->fetch( 'SELECT MAX(version) AS latest FROM %i WHERE lang = %s', array( $this->table(), $lang ) );
		return (int) ( $rows[0]['latest'] ?? 0 );
	}

	/**
	 * Each language's latest published version, without its data.
	 *
	 * @return array<string, array{version: int, published_at: string|null, baseline: array<string, mixed>|null}> By language.
	 */
	public function latest(): array {
		$latest = array();
		foreach ( $this->fetch(
			'SELECT s.lang, s.version, s.published_at, s.baseline FROM %i s WHERE s.version > 0 AND s.version = ( SELECT MAX(t.version) FROM %i t WHERE t.lang = s.lang ) ORDER BY s.lang',
			array( $this->table(), $this->table() )
		) as $row ) {
			$latest[ (string) $row['lang'] ] = array(
				'version'      => (int) $row['version'],
				'published_at' => isset( $row['published_at'] ) ? (string) $row['published_at'] : null,
				'baseline'     => self::baseline( $row['baseline'] ?? null ),
			);
		}
		return $latest;
	}

	/**
	 * One published version.
	 *
	 * @param string $lang    Language.
	 * @param int    $version Version, from 1.
	 * @return array<string, mixed>|null As decode() gives it.
	 */
	public function version( string $lang, int $version ): ?array {
		if ( $version < 1 ) {
			return null;
		}
		$rows = $this->fetch( 'SELECT * FROM %i WHERE lang = %s AND version = %d LIMIT 1', array( $this->table(), $lang, $version ) );
		return $rows ? self::decode( $rows[0] ) : null;
	}

	/**
	 * A language's published versions, newest first, without their data.
	 *
	 * @param string $lang Language.
	 * @return array<int, array{version: int, published_at: string|null, created_by: int, published_page_id: int}>
	 */
	public function versions( string $lang ): array {
		$versions = array();
		foreach ( $this->fetch(
			'SELECT version, published_at, created_by, published_page_id FROM %i WHERE lang = %s AND version > 0 ORDER BY version DESC',
			array( $this->table(), $lang )
		) as $row ) {
			$versions[] = array(
				'version'           => (int) $row['version'],
				'published_at'      => isset( $row['published_at'] ) ? (string) $row['published_at'] : null,
				'created_by'        => (int) $row['created_by'],
				'published_page_id' => (int) $row['published_page_id'],
			);
		}
		return $versions;
	}

	/**
	 * Record the page a version was published to (M3-06).
	 *
	 * @param string $lang    Language.
	 * @param int    $version Version.
	 * @param int    $page_id Page.
	 * @return bool
	 */
	public function set_page( string $lang, int $version, int $page_id ): bool {
		return false !== $this->execute(
			'UPDATE %i SET published_page_id = %d WHERE lang = %s AND version = %d AND version > 0',
			array( $this->table(), $page_id, $lang, $version )
		);
	}

	/**
	 * Run an insert another request may have beaten, without printing the
	 * duplicate key error.
	 *
	 * @param string            $sql  SQL.
	 * @param array<int, mixed> $args Placeholder values.
	 * @return int|bool
	 */
	private function quietly( string $sql, array $args ) {
		$shown = $this->wpdb->hide_errors();
		try {
			return $this->execute( $sql, $args );
		} finally {
			$this->wpdb->show_errors( $shown );
		}
	}
}
