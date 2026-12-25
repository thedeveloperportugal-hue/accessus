<?php
/**
 * Recounts issue groups when a scan run ends or the inventory changes.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

use Accessus\Contracts\Registrable;
use Accessus\Repository\Contracts\GroupStore;

/**
 * Ingestion updates the groups of each page's issues as it goes (M1-16), but
 * two workers posting at once can each count before the other's page is in.
 * So when a run ends, every group is counted again
 * (IssueGroupRepository::recalculate_all()).
 *
 * Pages that leave the inventory still hold issues, and pages that come back
 * have theirs again, with no scan to say so. So a post or term that changes
 * has its own groups counted again, and a full inventory build all of them.
 */
final class GroupRecount implements Registrable {

	/**
	 * Groups.
	 *
	 * @var GroupStore
	 */
	private $groups;

	/**
	 * Constructor.
	 *
	 * @param GroupStore $groups Groups.
	 */
	public function __construct( GroupStore $groups ) {
		$this->groups = $groups;
	}

	/**
	 * Hook into run endings and inventory changes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'accessus_run_finished', array( $this, 'recount' ) );
		add_action( 'accessus_inventory_built', array( $this, 'recount' ) );
		add_action( 'accessus_inventory_object_changed', array( $this, 'recount_object' ), 10, 2 );
	}

	/**
	 * Count every group again.
	 *
	 * @return void
	 */
	public function recount(): void {
		$this->groups->recalculate_all( gmdate( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Count the groups of a post's or term's issues again.
	 *
	 * @param string $object_type Object type, e.g. 'post' or 'term'.
	 * @param int    $object_id   Object ID.
	 * @return void
	 */
	public function recount_object( string $object_type, int $object_id ): void {
		$this->groups->recalculate_object( $object_type, $object_id, gmdate( 'Y-m-d H:i:s' ) );
	}
}
