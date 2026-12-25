<?php
/**
 * Builds the URL inventory in batches.
 *
 * @package Accessus
 */

namespace Accessus\Inventory;

use Accessus\Repository\UrlRepository;

/**
 * A full inventory build, run one step per request so a site with 50,000
 * posts never hits a timeout. Each step stops starting new work after BUDGET
 * seconds:
 *
 * 1. fixed: home, search, 404 probe, archives, WooCommerce pages, custom URLs
 * 2. posts: published posts, CHUNK at a time, by ID
 * 3. terms: term archives, CHUNK at a time, by term_taxonomy_id
 * 4. cleanup: inventory URLs not seen since the build started become "gone"
 *
 * The state is a small array saved between requests (Options::INVENTORY_BUILD).
 */
final class InventoryBuilder {

	/** Posts or terms read per query. */
	public const CHUNK = 200;

	/**
	 * Seconds of work before a step stops. One more chunk can run after it, so
	 * this stays well below the 2-second target per request.
	 */
	public const BUDGET = 1.0;

	public const STAGES = array( 'fixed', 'posts', 'terms', 'cleanup', 'done' );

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
	 * URL storage, for cleanup.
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
	 * Seconds since some point, for the time budget.
	 *
	 * @var callable(): float
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param SourceList        $sources  URL sources.
	 * @param InventoryStore    $store    Candidate writer.
	 * @param UrlRepository     $urls     URL storage.
	 * @param InventorySettings $settings Settings.
	 * @param callable|null     $clock    Returns seconds as a float; defaults to microtime( true ).
	 */
	public function __construct( SourceList $sources, InventoryStore $store, UrlRepository $urls, InventorySettings $settings, ?callable $clock = null ) {
		$this->sources  = $sources;
		$this->store    = $store;
		$this->urls     = $urls;
		$this->settings = $settings;
		$this->clock    = $clock ?? static function (): float {
			return microtime( true );
		};
	}

	/**
	 * A new build.
	 *
	 * @param string|null $now Start time, UTC "Y-m-d H:i:s".
	 * @return array{started_at: string, stage: string, cursor: int, listed: int, excluded: int, gone: int}
	 */
	public static function start( ?string $now = null ): array {
		return array(
			'started_at' => $now ?? UrlRepository::now(),
			'stage'      => 'fixed',
			'cursor'     => 0,
			'listed'     => 0,
			'excluded'   => 0,
			'gone'       => 0,
		);
	}

	/**
	 * Whether a state is a usable, unfinished build.
	 *
	 * @param mixed $state Saved state.
	 * @return bool
	 */
	public static function is_running( $state ): bool {
		return is_array( $state )
			&& isset( $state['started_at'], $state['stage'] )
			&& in_array( $state['stage'], self::STAGES, true )
			&& 'done' !== $state['stage'];
	}

	/**
	 * Do up to BUDGET seconds of work.
	 *
	 * @param array<string, mixed> $state Build state (start()).
	 * @return array<string, mixed> New state; stage "done" when finished.
	 */
	public function step( array $state ): array {
		$deadline   = call_user_func( $this->clock ) + self::BUDGET;
		$settings   = $this->settings->get();
		$exclusions = new Exclusions( $settings['exclude_patterns'], home_url( '/' ) );
		$seen_at    = (string) $state['started_at'];

		do {
			switch ( $state['stage'] ) {
				case 'fixed':
					$state           = $this->add( $state, $this->store->store( $this->sources->fixed( $settings['custom_urls'] ), $exclusions, $seen_at ) );
					$state['stage']  = 'posts';
					$state['cursor'] = 0;
					break;

				case 'posts':
				case 'terms':
					list( $last, $candidates ) = 'posts' === $state['stage']
						? $this->sources->posts_after( (int) $state['cursor'], self::CHUNK )
						: $this->sources->terms_after( (int) $state['cursor'], self::CHUNK );
					if ( 0 === $last ) {
						$state['stage']  = 'posts' === $state['stage'] ? 'terms' : 'cleanup';
						$state['cursor'] = 0;
						break;
					}
					$state           = $this->add( $state, $this->store->store( $candidates, $exclusions, $seen_at ) );
					$state['cursor'] = $last;
					break;

				case 'cleanup':
					$state['gone']  = $this->urls->mark_unseen_gone( $seen_at );
					$state['stage'] = 'done';
					/**
					 * A full inventory build ended: URLs may have left it, been
					 * excluded or come back.
					 */
					do_action( 'accessus_inventory_built' );
					/** This action is documented in src/Scan/ResultsIngestor.php */
					do_action( 'accessus_results_changed' );
					break;

				default:
					$state['stage'] = 'done';
			}
		} while ( 'done' !== $state['stage'] && call_user_func( $this->clock ) < $deadline );

		return $state;
	}

	/**
	 * Add stored counts to the state.
	 *
	 * @param array<string, mixed>              $state  State.
	 * @param array{listed: int, excluded: int} $counts Counts.
	 * @return array<string, mixed>
	 */
	private function add( array $state, array $counts ): array {
		$state['listed']   = (int) $state['listed'] + $counts['listed'];
		$state['excluded'] = (int) $state['excluded'] + $counts['excluded'];
		return $state;
	}
}
