<?php
/**
 * Which pages the page speed check may measure, and how many checks it keeps.
 *
 * @package Accessus
 */

namespace Accessus\Speed;

use Accessus\Repository\UrlRepository;
use Accessus\Rest\ScanTokenController;

/**
 * Accessus checks the speed of the site's home page and keeps its latest
 * check. Add-ons may allow other pages of the site and keep more checks per
 * page (docs/dev/extending.md); a page on another site is never allowed.
 */
final class Policy {

	/** Most checks kept per page, whatever a filter asks. */
	public const MAX_HISTORY = 500;

	/**
	 * The site's home page.
	 *
	 * @var string
	 */
	private $home;

	/**
	 * Constructor.
	 *
	 * @param string|null $home The site's home page; defaults to home_url( '/' ).
	 */
	public function __construct( ?string $home = null ) {
		$this->home = $home ?? home_url( '/' );
	}

	/**
	 * The site's home page.
	 *
	 * @return string
	 */
	public function home(): string {
		return $this->home;
	}

	/**
	 * Whether a URL is the home page.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function is_home( string $url ): bool {
		return UrlRepository::hash( $url ) === UrlRepository::hash( $this->home );
	}

	/**
	 * Whether the speed of a page may be checked.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function allowed( string $url ): bool {
		if ( ! ScanTokenController::is_same_site( $url, $this->home ) ) {
			return false;
		}
		if ( $this->is_home( $url ) ) {
			return true;
		}

		/**
		 * Whether the speed of a page of the site other than its home page may
		 * be checked. Accessus checks the home page only.
		 *
		 * @param bool   $allowed Whether it may; false.
		 * @param string $url     The page, on this site.
		 */
		return true === apply_filters( 'accessus_speed_url_allowed', false, $url );
	}

	/**
	 * Whether pages other than the home page may be checked at all.
	 *
	 * @return bool
	 */
	public function any_page(): bool {
		/**
		 * Whether the speed check offers pages other than the home page.
		 * Allow them with accessus_speed_url_allowed too.
		 *
		 * @param bool $any Whether it does; false.
		 */
		return true === apply_filters( 'accessus_speed_any_page', false );
	}

	/**
	 * How many checks are kept per page, newest first.
	 *
	 * @return int From 1 to MAX_HISTORY.
	 */
	public function history(): int {
		/**
		 * How many speed checks are kept per page. Accessus keeps the latest.
		 *
		 * @param int $checks Checks kept per page; 1.
		 */
		$checks = (int) apply_filters( 'accessus_speed_history', 1 );
		return max( 1, min( self::MAX_HISTORY, $checks ) );
	}
}
