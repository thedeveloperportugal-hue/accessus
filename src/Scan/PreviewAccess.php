<?php
/**
 * Scan-mode access to draft previews.
 *
 * @package Accessus
 */

namespace Accessus\Scan;

/**
 * Lets one scan request see one draft or pending post through its preview URL
 * (M1-10).
 *
 * Scan requests render as a logged-out visitor, and WordPress loads a draft for
 * a single-post request but then empties the result for logged-out visitors.
 * reveal() runs on `the_posts`, after that check, and puts the post back. It
 * only does so for the post the token's URL previews, when the user who minted
 * the token can edit it. The post itself is not changed (its status stays
 * "draft"), so nothing wrong can be cached.
 */
final class PreviewAccess {

	/** Statuses scanned through a preview. Their links are ?p= or ?page_id= URLs. */
	public const STATUSES = array( 'draft', 'pending' );

	/**
	 * Post the token's URL previews.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Constructor.
	 *
	 * @param int $post_id Previewed post ID.
	 */
	public function __construct( int $post_id ) {
		$this->post_id = $post_id;
	}

	/**
	 * The post a preview URL shows: preview=true with p or page_id, as
	 * get_preview_post_link() builds for drafts ("?p=12&preview=true",
	 * "?page_id=7&preview=true", "?post_type=book&p=9&preview=true").
	 *
	 * @param string $url URL.
	 * @return int Post ID, or 0 when the URL isn't a preview URL.
	 */
	public static function post_id( string $url ): int {
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( ! is_string( $query ) || '' === $query ) {
			return 0;
		}
		parse_str( $query, $args );
		if ( 'true' !== ( $args['preview'] ?? null ) ) {
			return 0;
		}
		foreach ( array( 'p', 'page_id' ) as $key ) {
			$value = $args[ $key ] ?? null;
			if ( is_string( $value ) && ctype_digit( $value ) && (int) $value > 0 ) {
				return (int) $value;
			}
		}
		return 0;
	}

	/**
	 * Whether a user may see a URL row's results (M1-24): public URLs, yes;
	 * a draft preview only when they can edit the post, as for minting its
	 * token, because its snippets are unpublished content.
	 *
	 * @param array<string, mixed> $url     URL row: is_preview, object_id, url.
	 * @param int|null             $user_id User ID; the current user when null.
	 * @return bool
	 */
	public static function can_view( array $url, ?int $user_id = null ): bool {
		if ( empty( $url['is_preview'] ) ) {
			return true;
		}
		$post_id = (int) ( $url['object_id'] ?? 0 );
		if ( $post_id <= 0 ) {
			$post_id = self::post_id( (string) ( $url['url'] ?? '' ) );
		}
		if ( $post_id <= 0 ) {
			return false;
		}
		return null === $user_id
			? current_user_can( 'edit_post', $post_id )
			: user_can( $user_id, 'edit_post', $post_id );
	}

	/**
	 * Whether a URL is a draft preview URL.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_preview( string $url ): bool {
		return self::post_id( $url ) > 0;
	}

	/**
	 * `the_posts` filter: return the previewed post for the main single-post
	 * query when WordPress hid it from the logged-out scan request.
	 *
	 * @param mixed $posts Posts found.
	 * @param mixed $query Query.
	 * @return mixed
	 */
	public function reveal( $posts, $query ) {
		if (
			! empty( $posts )
			|| ! $query instanceof \WP_Query
			|| ! $query->is_main_query()
			|| ! $query->is_singular()
			|| (int) ( $query->get( 'p' ) ? $query->get( 'p' ) : $query->get( 'page_id' ) ) !== $this->post_id
		) {
			return $posts;
		}

		$post = get_post( $this->post_id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_status, self::STATUSES, true ) ) {
			return $posts;
		}

		$query->is_preview = true;
		return array( $post );
	}
}
