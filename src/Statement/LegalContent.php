<?php
/**
 * The statement's legal content, from statement/*.json.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

/**
 * Reads the legal content the EAA Center is built from (M3-01): the
 * statement's fields (fields.json), the authorities per member state
 * (authorities.json), the scoping wizard (wizard.json), and the phrases the
 * statement adds around the answers, with how dates read (phrases.json,
 * M3-08).
 *
 * The content is data, so a legal review changes data only, and the next
 * release delivers it. tools/check-legal.mjs checks its shape and that every
 * entry was reviewed as it is; a release zip isn't built otherwise. Here,
 * each file is read once per request.
 */
final class LegalContent {

	/** The files. */
	public const FILES = array( 'fields', 'authorities', 'wizard', 'phrases' );

	/**
	 * The statement folder.
	 *
	 * @var string
	 */
	private $dir;

	/**
	 * Files read so far.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $files = array();

	/**
	 * Constructor.
	 *
	 * @param string|null $dir The statement folder; defaults to the plugin's.
	 */
	public function __construct( ?string $dir = null ) {
		$this->dir = trailingslashit( $dir ?? ACCESSUS_PLUGIN_DIR . 'statement' );
	}

	/**
	 * A file's content.
	 *
	 * @param string $name One of FILES.
	 * @throws \RuntimeException When it's missing or isn't valid JSON.
	 * @return array<string, mixed>
	 */
	public function file( string $name ): array {
		if ( ! isset( $this->files[ $name ] ) ) {
			if ( ! in_array( $name, self::FILES, true ) ) {
				throw new \RuntimeException( 'Unknown legal content file: ' . esc_html( $name ) );
			}
			$path = $this->dir . $name . '.json';
			$json = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file of the plugin's.
			$data = false === $json ? null : json_decode( $json, true );
			if ( ! is_array( $data ) || ! isset( $data['entries'] ) || ! is_array( $data['entries'] ) ) {
				throw new \RuntimeException( 'The legal content file ' . esc_html( $name ) . '.json is missing or broken.' );
			}
			$this->files[ $name ] = $data;
		}
		return $this->files[ $name ];
	}

	/**
	 * A file's entries, by ID.
	 *
	 * @param string $name One of FILES.
	 * @return array<string, array<string, mixed>>
	 */
	public function entries( string $name ): array {
		$entries = array();
		foreach ( $this->file( $name )['entries'] as $entry ) {
			if ( is_array( $entry ) && isset( $entry['id'] ) ) {
				$entries[ (string) $entry['id'] ] = $entry;
			}
		}
		return $entries;
	}

	/**
	 * The statement's sections, in order.
	 *
	 * @return array<int, array{id: string, label: string}>
	 */
	public function sections(): array {
		$sections = array();
		foreach ( (array) ( $this->file( 'fields' )['sections'] ?? array() ) as $section ) {
			$sections[] = array(
				'id'    => (string) ( $section['id'] ?? '' ),
				'label' => (string) ( $section['label'] ?? '' ),
			);
		}
		return $sections;
	}

	/**
	 * The statement's fields, in order.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields(): array {
		return $this->entries( 'fields' );
	}

	/**
	 * The authorities of one member state.
	 *
	 * @param string $country ISO 3166 code, e.g. "DE".
	 * @return array<string, mixed>|null
	 */
	public function authority( string $country ): ?array {
		return $this->entries( 'authorities' )[ strtolower( $country ) ] ?? null;
	}

	/**
	 * The statement's phrases, by ID.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function phrases(): array {
		return $this->entries( 'phrases' );
	}

	/**
	 * The wizard's entries of one kind: question, result, reason or text.
	 *
	 * @param string $kind Kind.
	 * @return array<string, array<string, mixed>>
	 */
	public function wizard( string $kind ): array {
		return array_filter(
			$this->entries( 'wizard' ),
			static function ( array $entry ) use ( $kind ): bool {
				return ( $entry['kind'] ?? '' ) === $kind;
			}
		);
	}

	/**
	 * Whether an entry has a review recorded. Whether it changed since is
	 * checked by tools/check-legal.mjs, before a release.
	 *
	 * @param array<string, mixed> $entry Entry.
	 * @return bool
	 */
	public static function is_reviewed( array $entry ): bool {
		foreach ( array( 'reviewed_by', 'reviewed_at', 'reviewed_hash' ) as $key ) {
			if ( ! isset( $entry[ $key ] ) || ! is_string( $entry[ $key ] ) || '' === $entry[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Entries with no review recorded, as file:id. The EAA Center shows that
	 * the content is a draft while there are any (in development builds).
	 *
	 * @return string[]
	 */
	public function unreviewed(): array {
		$ids = array();
		foreach ( self::FILES as $name ) {
			foreach ( $this->entries( $name ) as $id => $entry ) {
				if ( ! self::is_reviewed( $entry ) ) {
					$ids[] = $name . ':' . $id;
				}
			}
		}
		return $ids;
	}
}
