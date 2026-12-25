<?php
/**
 * URL storage used by scan ingestion.
 *
 * @package Accessus
 */

namespace Accessus\Repository\Contracts;

/**
 * The URL operations ingestion needs. Implemented by UrlRepository.
 */
interface UrlStore {

	/**
	 * Find a URL row by ID.
	 *
	 * @param int $id URL ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array;

	/**
	 * Find a URL row.
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|null
	 */
	public function find_by_url( string $url ): ?array;

	/**
	 * Insert or update a URL; returns its ID.
	 *
	 * @param array<string, mixed> $data Columns, including 'url'.
	 * @return int
	 */
	public function upsert( array $data ): int;

	/**
	 * Record a scan outcome; null fingerprints keep the stored ones.
	 *
	 * @param int         $id          URL ID.
	 * @param string|null $content_fp  Content fingerprint.
	 * @param string      $status      Status.
	 * @param string      $error       Error message.
	 * @param string|null $template_fp Template signature.
	 * @return bool
	 */
	public function record_scan( int $id, ?string $content_fp, string $status, string $error = '', ?string $template_fp = null ): bool;
}
