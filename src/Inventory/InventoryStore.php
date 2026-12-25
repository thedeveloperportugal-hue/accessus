<?php
/**
 * Writes inventory candidates to the URLs table.
 *
 * @package Accessus
 */

namespace Accessus\Inventory;

use Accessus\Repository\UrlRepository;

/**
 * Stores candidates as URL rows: active, or excluded with the reason. Rows
 * keep their ID, scan history and issues; the inventory fields are updated.
 */
final class InventoryStore {

	/**
	 * URL storage.
	 *
	 * @var UrlRepository
	 */
	private $urls;

	/**
	 * Constructor.
	 *
	 * @param UrlRepository $urls URL storage.
	 */
	public function __construct( UrlRepository $urls ) {
		$this->urls = $urls;
	}

	/**
	 * Store candidates.
	 *
	 * @param array<int, array<string, mixed>> $candidates Candidates (Sources::candidate()).
	 * @param Exclusions                       $exclusions Exclusion rules.
	 * @param string                           $seen_at    UTC "Y-m-d H:i:s".
	 * @return array{listed: int, excluded: int}
	 */
	public function store( array $candidates, Exclusions $exclusions, string $seen_at ): array {
		$counts = array(
			'listed'   => 0,
			'excluded' => 0,
		);
		foreach ( $candidates as $candidate ) {
			$reason = $exclusions->reason( $candidate );
			$this->urls->upsert(
				array(
					'url'            => (string) $candidate['url'],
					'object_type'    => (string) $candidate['object_type'],
					'object_subtype' => (string) $candidate['object_subtype'],
					'object_id'      => (int) $candidate['object_id'],
					'lang'           => (string) $candidate['lang'],
					'source'         => (string) $candidate['source'],
					'status'         => '' === $reason ? 'active' : 'excluded',
					'exclude_reason' => $reason,
					'inventoried_at' => $seen_at,
				)
			);
			++$counts[ '' === $reason ? 'listed' : 'excluded' ];
		}
		return $counts;
	}
}
