<?php
/**
 * The run reader over the plugin's repositories.
 *
 * @package Accessus
 */

namespace Accessus\Api\Adapters;

use Accessus\Api\RunReader;
use Accessus\Repository\ScanRunRepository;

/**
 * RunReader over ScanRunRepository.
 */
final class Runs implements RunReader {

	/**
	 * Repository.
	 *
	 * @var ScanRunRepository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param ScanRunRepository $repository Repository.
	 */
	public function __construct( ScanRunRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, mixed>|null
	 */
	public function latest(): ?array {
		$latest = $this->repository->paginate( array(), 1, 1, 'id', 'DESC' );
		return $latest ? $latest[0] : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, mixed>|null
	 */
	public function active(): ?array {
		return $this->repository->active();
	}
}
