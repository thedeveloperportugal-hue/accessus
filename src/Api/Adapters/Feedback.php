<?php
/**
 * The feedback reader over the plugin's repositories.
 *
 * @package Accessus
 */

namespace Accessus\Api\Adapters;

use Accessus\Api\FeedbackReader;
use Accessus\Repository\FeedbackRepository;

/**
 * FeedbackReader over FeedbackRepository.
 */
final class Feedback implements FeedbackReader {

	/**
	 * Repository.
	 *
	 * @var FeedbackRepository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param FeedbackRepository $repository Repository.
	 */
	public function __construct( FeedbackRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array{new: int, open: int, overdue: int}
	 */
	public function counts(): array {
		return $this->repository->counts( \Accessus\Repository\Repository::now() );
	}
}
