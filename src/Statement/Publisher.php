<?php
/**
 * Publishes a statement as a WordPress page.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

use Accessus\Contracts\Registrable;
use Accessus\Repository\StatementRepository;

/**
 * The statement's page (M3-06): one per language, made of core blocks
 * (Renderer::blocks()), so it can be edited like any page.
 *
 * - **Republishing** updates the same page. When someone edited it by hand
 *   since it was published (its content no longer matches the hash kept
 *   with it), publishing stops and says what differs, until it's confirmed.
 *   The page's content before the update is kept as a revision.
 * - **A page in the trash or deleted** is replaced with a new one.
 * - **Language:** when the statement isn't in the site's language, its
 *   content is marked with its own language on the front end.
 * - **Translations:** with WPML or Polylang, the pages are linked as
 *   translations of each other (Translations).
 */
final class Publisher implements Registrable {

	/** Post meta: the statement's language. */
	public const META_LANG = '_accessus_statement';

	/** Post meta: the hash of the content as published. */
	public const META_HASH = '_accessus_statement_hash';

	/**
	 * Statements.
	 *
	 * @var StatementRepository
	 */
	private $statements;

	/**
	 * Writes the statement.
	 *
	 * @var Renderer
	 */
	private $renderer;

	/**
	 * Links translations.
	 *
	 * @var Translations
	 */
	private $translations;

	/**
	 * Constructor.
	 *
	 * @param StatementRepository $statements   Statements.
	 * @param Renderer            $renderer     Writes the statement.
	 * @param Translations|null   $translations Links translations.
	 */
	public function __construct( StatementRepository $statements, Renderer $renderer, ?Translations $translations = null ) {
		$this->statements   = $statements;
		$this->renderer     = $renderer;
		$this->translations = $translations ?? new Translations();
	}

	/**
	 * Mark the content's language on the front end.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'the_content', array( $this, 'mark_language' ), 20 );
	}

	/**
	 * The page a language's statement is published on, or 0.
	 *
	 * @param string $lang Language.
	 * @return int
	 */
	public function page_for( string $lang ): int {
		foreach ( $this->statements->versions( $lang ) as $version ) {
			$id = (int) $version['published_page_id'];
			if ( $id < 1 ) {
				continue;
			}
			$page = get_post( $id );
			return $page instanceof \WP_Post && 'page' === $page->post_type && 'trash' !== $page->post_status ? $id : 0;
		}
		return 0;
	}

	/**
	 * Whether a statement page was edited since it was published.
	 *
	 * @param int $page_id Page.
	 * @return bool
	 */
	public static function edited( int $page_id ): bool {
		$page = get_post( $page_id );
		if ( ! $page instanceof \WP_Post ) {
			return false;
		}
		return (string) get_post_meta( $page_id, self::META_HASH, true ) !== self::hash( (string) $page->post_content );
	}

	/**
	 * What differs between the page as it is and what publishing would
	 * write: the paragraphs only on the page now, and only in the new one.
	 *
	 * @param int                  $page_id Page.
	 * @param array<string, mixed> $data    The statement's data.
	 * @param string               $lang    Its language.
	 * @return array{removed: string[], added: string[]}
	 */
	public function changes( int $page_id, array $data, string $lang = Languages::DEFAULT ): array {
		$page = get_post( $page_id );
		$now  = self::pieces( $page instanceof \WP_Post ? (string) $page->post_content : '' );
		$new  = self::pieces( $this->renderer->blocks( $data, $lang ) );
		return array(
			'removed' => array_values( array_diff( $now, $new ) ),
			'added'   => array_values( array_diff( $new, $now ) ),
		);
	}

	/**
	 * Write a language's statement to its page.
	 *
	 * @param string               $lang Language.
	 * @param array<string, mixed> $data The statement's data.
	 * @return int|\WP_Error The page.
	 */
	public function write( string $lang, array $data ) {
		$page_id = $this->page_for( $lang );
		$post    = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $this->renderer->title( $lang ),
			'post_content' => $this->renderer->blocks( $data, $lang ),
		);
		if ( $page_id > 0 ) {
			// Keep what's on the page now, edited or not, as a revision.
			wp_save_post_revision( $page_id );
			$post['ID'] = $page_id;
			$result     = wp_update_post( wp_slash( $post ), true );
		} else {
			$post['post_name'] = Languages::DEFAULT === $lang ? 'accessibility-statement' : 'accessibility-statement-' . $lang;
			$result            = wp_insert_post( wp_slash( $post ), true );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$page_id = (int) $result;
		$saved   = get_post( $page_id );
		update_post_meta( $page_id, self::META_LANG, $lang );
		update_post_meta( $page_id, self::META_HASH, self::hash( $saved instanceof \WP_Post ? (string) $saved->post_content : '' ) );
		$this->translations->link( $this->pages( array( $lang => $page_id ) ) );
		return $page_id;
	}

	/**
	 * Every language's page.
	 *
	 * @param array<string, int> $known Pages already known, by language.
	 * @return array<string, int>
	 */
	public function pages( array $known = array() ): array {
		$pages = array();
		foreach ( Languages::CODES as $code ) {
			$page = $known[ $code ] ?? $this->page_for( $code );
			if ( $page > 0 ) {
				$pages[ $code ] = $page;
			}
		}
		return $pages;
	}

	/**
	 * On the_content: mark a statement page's content with its language,
	 * when that isn't the site's.
	 *
	 * @param mixed $content Content.
	 * @return mixed
	 */
	public function mark_language( $content ) {
		if ( ! is_string( $content ) || ! is_singular( 'page' ) || ! in_the_loop() ) {
			return $content;
		}
		$lang = (string) get_post_meta( (int) get_the_ID(), self::META_LANG, true );
		if ( '' === $lang || strtolower( substr( (string) get_locale(), 0, 2 ) ) === $lang ) {
			return $content;
		}
		return '<div lang="' . esc_attr( $lang ) . '">' . $content . '</div>';
	}

	/**
	 * The hash of a page's content, ignoring spaces between blocks.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function hash( string $content ): string {
		return hash( 'sha256', (string) preg_replace( '/\s+/', ' ', trim( $content ) ) );
	}

	/**
	 * A page's content as its paragraphs of text.
	 *
	 * @param string $content Content.
	 * @return string[]
	 */
	private static function pieces( string $content ): array {
		$content = (string) preg_replace( '/<!--.*?-->/s', '', $content );
		$content = (string) preg_replace( '#<br\s*/?>#i', ' ', $content );
		$parts   = preg_split( '#</?(?:p|h[1-6]|li|ul|ol|div|table|tr|td|th|figure|blockquote)\b[^>]*>#i', $content );
		$pieces  = array();
		foreach ( false === $parts ? array() : $parts as $part ) {
			$text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $part ), ENT_QUOTES, 'UTF-8' ) ) );
			if ( '' !== $text ) {
				$pieces[] = $text;
			}
		}
		return array_values( array_unique( $pieces ) );
	}
}
