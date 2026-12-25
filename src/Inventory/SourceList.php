<?php
/**
 * Inventory URL sources, as the builder and hooks use them.
 *
 * @package Accessus
 */

namespace Accessus\Inventory;

/**
 * Implemented by Sources; tests use a fake.
 */
interface SourceList {

	/**
	 * Pages that aren't one post or term.
	 *
	 * @param string[] $custom_urls Custom URLs.
	 * @return array<int, array<string, mixed>>
	 */
	public function fixed( array $custom_urls ): array;

	/**
	 * The next published posts after an ID.
	 *
	 * @param int $after Last post ID done.
	 * @param int $limit Most posts.
	 * @return array{0: int, 1: array<int, array<string, mixed>>}
	 */
	public function posts_after( int $after, int $limit ): array;

	/**
	 * The next term archives after a term_taxonomy_id.
	 *
	 * @param int $after Last term_taxonomy_id done.
	 * @param int $limit Most terms.
	 * @return array{0: int, 1: array<int, array<string, mixed>>}
	 */
	public function terms_after( int $after, int $limit ): array;

	/**
	 * Candidate for a post, or null when it isn't listed.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>|null
	 */
	public function post_candidate( \WP_Post $post ): ?array;

	/**
	 * Candidate for a term archive, or null when it isn't listed.
	 *
	 * @param \WP_Term $term Term.
	 * @return array<string, mixed>|null
	 */
	public function term_candidate( \WP_Term $term ): ?array;
}
