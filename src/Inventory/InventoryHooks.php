<?php
/**
 * Keeps the URL inventory current between full builds.
 *
 * @package Accessus
 */

namespace Accessus\Inventory;

use Accessus\Contracts\Registrable;
use Accessus\Repository\UrlRepository;

/**
 * On publish, update and trash, and on term changes, updates the inventory row
 * of that post or term: listed (or excluded) at its current URL, and gone at
 * any old URL, such as after a slug change.
 *
 * Runs on wp_after_insert_post, after terms and meta (noindex settings) are
 * saved and after Scan\PreviewPromotion moved a draft's results on publish.
 */
final class InventoryHooks implements Registrable {

	/**
	 * URL sources.
	 *
	 * @var SourceList
	 */
	private $sources;

	/**
	 * Candidate writer.
	 *
	 * @var InventoryStore
	 */
	private $store;

	/**
	 * URL storage.
	 *
	 * @var UrlRepository
	 */
	private $urls;

	/**
	 * Settings.
	 *
	 * @var InventorySettings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param SourceList        $sources  URL sources.
	 * @param InventoryStore    $store    Candidate writer.
	 * @param UrlRepository     $urls     URL storage.
	 * @param InventorySettings $settings Settings.
	 */
	public function __construct( SourceList $sources, InventoryStore $store, UrlRepository $urls, InventorySettings $settings ) {
		$this->sources  = $sources;
		$this->store    = $store;
		$this->urls     = $urls;
		$this->settings = $settings;
	}

	/**
	 * Hook content changes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_after_insert_post', array( $this, 'sync_post' ), 20, 1 );
		add_action( 'deleted_post', array( $this, 'post_deleted' ), 10, 1 );
		add_action( 'saved_term', array( $this, 'sync_term' ), 20, 3 );
		add_action( 'delete_term', array( $this, 'term_deleted' ), 10, 1 );
	}

	/**
	 * A post was saved, published, unpublished or trashed.
	 *
	 * @param int|\WP_Post $post Post or ID.
	 * @return void
	 */
	public function sync_post( $post ): void {
		$post = get_post( $post );
		if ( ! $post instanceof \WP_Post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		$candidate = $this->sources->post_candidate( $post );
		$this->sync( 'post', (int) $post->ID, $candidate );
	}

	/**
	 * A post was deleted.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function post_deleted( $post_id ): void {
		$this->urls->mark_object_gone( 'post', (int) $post_id );
		self::changed( 'post', (int) $post_id );
	}

	/**
	 * A term was created or edited.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public function sync_term( $term_id, $tt_id = 0, $taxonomy = '' ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassBeforeLastUsed -- saved_term signature.
		$term = get_term( (int) $term_id, (string) $taxonomy );
		if ( ! $term instanceof \WP_Term ) {
			return;
		}
		$this->sync( 'term', (int) $term->term_id, $this->sources->term_candidate( $term ) );
	}

	/**
	 * A term was deleted.
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public function term_deleted( $term_id ): void {
		$this->urls->mark_object_gone( 'term', (int) $term_id );
		self::changed( 'term', (int) $term_id );
	}

	/**
	 * Store an object's candidate, and mark its other inventory URLs gone.
	 *
	 * @param string                    $object_type 'post' or 'term'.
	 * @param int                       $object_id   Object ID.
	 * @param array<string, mixed>|null $candidate   Candidate, or null when it's no longer listed.
	 * @return void
	 */
	private function sync( string $object_type, int $object_id, ?array $candidate ): void {
		if ( null === $candidate ) {
			$this->urls->mark_object_gone( $object_type, $object_id );
		} else {
			$settings = $this->settings->get();
			$this->store->store( array( $candidate ), new Exclusions( $settings['exclude_patterns'], home_url( '/' ) ), UrlRepository::now() );
			$this->urls->mark_object_gone( $object_type, $object_id, (string) $candidate['url'] );
		}
		self::changed( $object_type, $object_id );
	}

	/**
	 * Tell the rest of the plugin that an object's URLs changed.
	 *
	 * @param string $object_type 'post' or 'term'.
	 * @param int    $object_id   Object ID.
	 * @return void
	 */
	private static function changed( string $object_type, int $object_id ): void {
		/**
		 * A post's or term's URLs may have joined or left the inventory.
		 * Before accessus_results_changed, so what that clears is rebuilt from
		 * the new counts.
		 *
		 * @param string $object_type 'post' or 'term'.
		 * @param int    $object_id   Object ID.
		 */
		do_action( 'accessus_inventory_object_changed', $object_type, $object_id );
		/** This action is documented in src/Scan/ResultsIngestor.php */
		do_action( 'accessus_results_changed' );
	}
}
