<?php
/**
 * The issue reader over the plugin's repositories.
 *
 * @package Accessus
 */

namespace Accessus\Api\Adapters;

use Accessus\Api\IssueReader;
use Accessus\Repository\IssueListRepository;
use Accessus\Repository\IssueRepository;

/**
 * IssueReader over IssueRepository and IssueListRepository.
 */
final class Issues implements IssueReader {

	/**
	 * Issues.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * The issues list.
	 *
	 * @var IssueListRepository
	 */
	private $list;

	/**
	 * Constructor.
	 *
	 * @param IssueRepository     $issues     Issues.
	 * @param IssueListRepository $issue_list The issues list.
	 */
	public function __construct( IssueRepository $issues, IssueListRepository $issue_list ) {
		$this->issues = $issues;
		$this->list   = $issue_list;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Issue ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		return $this->issues->find( $id );
	}

	/**
	 * {@inheritDoc} An unknown sort or order falls back to the list's own.
	 *
	 * @param array<string, mixed> $filters  Filters.
	 * @param string               $sort     Sort column.
	 * @param string               $order    'asc' or 'desc'.
	 * @param int                  $page     Page, from 1.
	 * @param int                  $per_page Rows per page.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function list( array $filters, string $sort = 'severity', string $order = 'asc', int $page = 1, int $per_page = 20 ): array {
		return $this->list->page(
			$filters,
			in_array( $sort, IssueListRepository::SORTS, true ) ? $sort : 'severity',
			'desc' === $order ? 'desc' : 'asc',
			max( 1, $page ),
			min( 100, max( 1, $per_page ) )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $fingerprint Fingerprint.
	 * @return array<string, mixed>|null
	 */
	public function by_fingerprint( string $fingerprint ): ?array {
		return $this->issues->first_by_fingerprint( $fingerprint );
	}
}
