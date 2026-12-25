<?php
/**
 * The group reader over the plugin's repositories.
 *
 * @package Accessus
 */

namespace Accessus\Api\Adapters;

use Accessus\Api\GroupReader;
use Accessus\Repository\IssueGroupRepository;

/**
 * GroupReader over IssueGroupRepository.
 */
final class Groups implements GroupReader {

	/**
	 * Repository.
	 *
	 * @var IssueGroupRepository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param IssueGroupRepository $repository Repository.
	 */
	public function __construct( IssueGroupRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Group ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		return $this->repository->find( $id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return array<string, mixed>|null
	 */
	public function by_fingerprint( string $fingerprint ): ?array {
		return $this->repository->find_by_fingerprint( $fingerprint );
	}
}
