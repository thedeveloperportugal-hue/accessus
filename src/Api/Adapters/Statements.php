<?php
/**
 * The statement reader over the plugin's repositories.
 *
 * @package Accessus
 */

namespace Accessus\Api\Adapters;

use Accessus\Api\StatementReader;
use Accessus\Repository\StatementRepository;

/**
 * StatementReader over StatementRepository.
 */
final class Statements implements StatementReader {

	/**
	 * Repository.
	 *
	 * @var StatementRepository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param StatementRepository $repository Repository.
	 */
	public function __construct( StatementRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array{version: int, published_at: string|null, baseline: array<string, mixed>|null}>
	 */
	public function published(): array {
		return $this->repository->latest();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $lang Language code.
	 * @return array<string, mixed>|null
	 */
	public function draft( string $lang ): ?array {
		return $this->repository->draft( $lang );
	}
}
