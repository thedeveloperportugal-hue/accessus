<?php
/**
 * Who may dismiss what.
 *
 * @package Accessus
 */

namespace Accessus\Dismissals;

use Accessus\Capabilities;

/**
 * Dismissal permissions (M1-17):
 *
 * - **On one page:** accessus_dismiss_any, or accessus_dismiss_own when the page is
 *   a post (or its draft preview) the user wrote. Term archives, the home
 *   page and other pages without an author need accessus_dismiss_any.
 * - **Site-wide** (a group, on every page): accessus_dismiss_sitewide.
 * - **Reopening** needs what dismissing in that scope needs.
 */
final class Policy {

	/**
	 * Whether a user has a plugin capability.
	 *
	 * @var callable(string, int): bool
	 */
	private $can;

	/**
	 * A post's author ID, 0 when there is no such post.
	 *
	 * @var callable(int): int
	 */
	private $author_of;

	/**
	 * Constructor.
	 *
	 * @param callable|null $can       (capability, user ID) => bool; defaults to Capabilities::can().
	 * @param callable|null $author_of Post ID => author ID; defaults to the post's post_author.
	 */
	public function __construct( ?callable $can = null, ?callable $author_of = null ) {
		$this->can       = $can ?? array( Capabilities::class, 'can' );
		$this->author_of = $author_of ?? static function ( int $post_id ): int {
			$post = get_post( $post_id );
			return $post instanceof \WP_Post ? (int) $post->post_author : 0;
		};
	}

	/**
	 * Whether a user may dismiss, or reopen, issues on one page.
	 *
	 * @param array<string, mixed> $url     URL row: object_type, object_id.
	 * @param int                  $user_id User ID.
	 * @return bool
	 */
	public function may_dismiss_page( array $url, int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		if ( call_user_func( $this->can, Capabilities::DISMISS_ANY, $user_id ) ) {
			return true;
		}
		$post_id = (int) ( $url['object_id'] ?? 0 );
		return 'post' === ( $url['object_type'] ?? '' )
			&& $post_id > 0
			&& call_user_func( $this->can, Capabilities::DISMISS_OWN, $user_id )
			&& call_user_func( $this->author_of, $post_id ) === $user_id;
	}

	/**
	 * Whether a user may dismiss, or reopen, issues site-wide.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function may_dismiss_sitewide( int $user_id ): bool {
		return $user_id > 0 && call_user_func( $this->can, Capabilities::DISMISS_SITEWIDE, $user_id );
	}

	/**
	 * Whether a user may dismiss anything at all, for route permission checks.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function may_dismiss_something( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		foreach ( array( Capabilities::DISMISS_OWN, Capabilities::DISMISS_ANY, Capabilities::DISMISS_SITEWIDE ) as $cap ) {
			if ( call_user_func( $this->can, $cap, $user_id ) ) {
				return true;
			}
		}
		return false;
	}
}
