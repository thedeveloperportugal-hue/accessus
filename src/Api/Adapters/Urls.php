<?php
/**
 * The URL reader over the plugin's repositories.
 *
 * @package Accessus
 */

namespace Accessus\Api\Adapters;

use Accessus\Api\UrlReader;
use Accessus\Repository\UrlRepository;

/**
 * UrlReader over UrlRepository.
 */
final class Urls implements UrlReader {

	/**
	 * Repository.
	 *
	 * @var UrlRepository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param UrlRepository $repository Repository.
	 */
	public function __construct( UrlRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id URL ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		return $this->repository->find( $id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $url Address.
	 * @return array<string, mixed>|null
	 */
	public function by_url( string $url ): ?array {
		return $this->repository->find_by_url( $url );
	}
}
