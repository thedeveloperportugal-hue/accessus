<?php
/**
 * A statement as headings, paragraphs and lists.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

/**
 * Turns a statement's data into what's published (M3-05 preview, M3-06
 * page), from the headings and text in fields.json:
 *
 * - **The title** is the first field's heading; every other heading starts a
 *   section (h2).
 * - **Each field's text** is a paragraph, with `{field_id}` replaced by
 *   that field's value in words: an option's text, the authority to
 *   complain to, a date in the site's format, a link that reads the field's
 *   `link_text`. A field that's only
 *   text (`{own_id}`) becomes its paragraphs. A field marked `inline` is
 *   shown only where another field's text names it.
 * - **The list** of non-accessible content follows its text, one item each,
 *   with its criteria, reason, planned fix and alternative; with no items,
 *   its `empty_text`.
 * - **Empty fields:** an optional one is left out, with its heading. In a
 *   preview, a required one shows "[Not filled in yet: …]".
 *
 * Every value is escaped. blocks() is the content as core blocks
 * (heading, paragraph, list), for a page anyone can edit; html() the same
 * without the block comments.
 *
 * **Language** (M3-08): everything the statement says is in the language
 * it's written in (Wording), dates included, whatever the admin's or the
 * site's. What only the preview shows to the admin ("[Not filled in yet]")
 * stays in the admin's.
 */
final class Renderer {

	/**
	 * Legal content.
	 *
	 * @var LegalContent
	 */
	private $content;

	/**
	 * Each language's wording, once read.
	 *
	 * @var array<string, Wording>
	 */
	private $wordings = array();

	/**
	 * The wording of the statement being rendered.
	 *
	 * @var Wording|null
	 */
	private $words;

	/**
	 * Constructor.
	 *
	 * @param LegalContent           $content  Legal content.
	 * @param array<string, Wording> $wordings Wordings to use for some languages, instead of their translation files.
	 */
	public function __construct( LegalContent $content, array $wordings = array() ) {
		$this->content  = $content;
		$this->wordings = $wordings;
	}

	/**
	 * A language's wording.
	 *
	 * @param string $lang ISO 639-1 code.
	 * @return Wording
	 */
	public function wording( string $lang ): Wording {
		if ( ! isset( $this->wordings[ $lang ] ) ) {
			$this->wordings[ $lang ] = Wording::for( $lang, $this->content );
		}
		return $this->wordings[ $lang ];
	}

	/**
	 * The statement's title.
	 *
	 * @param string $lang Language.
	 * @return string
	 */
	public function title( string $lang = Languages::DEFAULT ): string {
		$first = array_values( $this->content->fields() )[0] ?? array();
		return $this->wording( $lang )->t( (string) ( $first['heading'] ?? '' ) );
	}

	/**
	 * The statement as a list of blocks.
	 *
	 * @param array<string, mixed> $data    Cleaned data.
	 * @param bool                 $preview Mark required fields that are empty.
	 * @param string               $lang    Language.
	 * @return array<int, array{type: string, html: string, items?: string[]}> Each block's inner HTML; a list's items.
	 */
	public function parts( array $data, bool $preview, string $lang = Languages::DEFAULT ): array {
		$this->words = $this->wording( $lang );
		$parts       = array();
		$fields      = $this->content->fields();
		$first       = true;
		foreach ( $fields as $id => $field ) {
			$heading = $first ? '' : $this->t( (string) $field['heading'] );
			$first   = false;
			if ( ! empty( $field['inline'] ) ) {
				continue;
			}
			if ( self::is_empty( $data[ $id ] ?? null ) && empty( $field['required'] ) && 'items' !== $field['type'] ) {
				continue;
			}
			if ( '' !== $heading ) {
				$parts[] = array(
					'type' => 'heading',
					'html' => esc_html( $heading ),
				);
			}
			$text = (string) $field['text'];
			$own  = trim( $text );
			if ( '{' . $id . '}' === $own && in_array( $field['type'], array( 'text', 'textarea' ), true ) ) {
				$value = (string) ( $data[ $id ] ?? '' );
				if ( '' === trim( $value ) ) {
					$parts[] = array(
						'type' => 'paragraph',
						'html' => self::missing( $field, $preview ),
					);
				}
				$paragraphs = preg_split( '/\n\s*\n/', trim( $value ) );
				foreach ( false === $paragraphs ? array() : $paragraphs as $paragraph ) {
					if ( '' !== trim( $paragraph ) ) {
						$parts[] = array(
							'type' => 'paragraph',
							'html' => str_replace( "\n", '<br>', esc_html( trim( $paragraph ) ) ),
						);
					}
				}
				continue;
			}
			$parts[] = array(
				'type' => 'paragraph',
				'html' => $this->fill( $text, $data, $preview ),
			);
			if ( 'items' === $field['type'] ) {
				$items = (array) ( $data[ $id ] ?? array() );
				if ( ! $items ) {
					$parts[ count( $parts ) - 1 ]['html'] = esc_html( $this->t( (string) ( $field['empty_text'] ?? '' ) ) );
					continue;
				}
				$parts[] = array(
					'type'  => 'list',
					'html'  => '',
					'items' => array_map(
						function ( $item ) use ( $field ): string {
							return $this->item( $field, is_array( $item ) ? $item : array() );
						},
						array_values( $items )
					),
				);
			}
		}
		return $parts;
	}

	/**
	 * The statement as serialized core blocks, for a page's content.
	 *
	 * @param array<string, mixed> $data Cleaned data.
	 * @param string               $lang Language.
	 * @return string
	 */
	public function blocks( array $data, string $lang = Languages::DEFAULT ): string {
		$out = array();
		foreach ( $this->parts( $data, false, $lang ) as $part ) {
			if ( 'heading' === $part['type'] ) {
				$out[] = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . $part['html'] . "</h2>\n<!-- /wp:heading -->";
			} elseif ( 'paragraph' === $part['type'] ) {
				$out[] = "<!-- wp:paragraph -->\n<p>" . $part['html'] . "</p>\n<!-- /wp:paragraph -->";
			} else {
				$items = '';
				foreach ( (array) ( $part['items'] ?? array() ) as $item ) {
					$items .= "<!-- wp:list-item -->\n<li>" . $item . "</li>\n<!-- /wp:list-item -->\n";
				}
				$out[] = "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . $items . "</ul>\n<!-- /wp:list -->";
			}
		}
		return implode( "\n\n", $out );
	}

	/**
	 * The statement as HTML, for the preview: the title as h1, then the
	 * content.
	 *
	 * @param array<string, mixed> $data Cleaned data.
	 * @param string               $lang Language.
	 * @return string
	 */
	public function html( array $data, string $lang = Languages::DEFAULT ): string {
		$html = '<h1>' . esc_html( $this->title( $lang ) ) . '</h1>';
		foreach ( $this->parts( $data, true, $lang ) as $part ) {
			if ( 'heading' === $part['type'] ) {
				$html .= '<h2>' . $part['html'] . '</h2>';
			} elseif ( 'paragraph' === $part['type'] ) {
				$html .= '<p>' . $part['html'] . '</p>';
			} else {
				$html .= '<ul>';
				foreach ( (array) ( $part['items'] ?? array() ) as $item ) {
					$html .= '<li>' . $item . '</li>';
				}
				$html .= '</ul>';
			}
		}
		return $html;
	}

	/**
	 * A field's text with each `{field_id}` replaced by that field's value.
	 *
	 * @param string               $text    Text.
	 * @param array<string, mixed> $data    Data.
	 * @param bool                 $preview Mark empty values.
	 * @return string HTML.
	 */
	private function fill( string $text, array $data, bool $preview ): string {
		$fields = $this->content->fields();
		$parts  = preg_split( '/(\{[a-z0-9_]+\})/', $this->t( $text ), -1, PREG_SPLIT_DELIM_CAPTURE );
		$html   = '';
		foreach ( false === $parts ? array() : $parts as $part ) {
			$id = preg_match( '/^\{([a-z0-9_]+)\}$/', $part, $match ) ? $match[1] : '';
			if ( '' === $id || ! isset( $fields[ $id ] ) ) {
				$html .= esc_html( $part );
				continue;
			}
			$html .= $this->value( $fields[ $id ], $data[ $id ] ?? null, $data, $preview );
		}
		return $html;
	}

	/**
	 * A field's value in words, as HTML.
	 *
	 * @param array<string, mixed> $field   Field.
	 * @param mixed                $value   Value.
	 * @param array<string, mixed> $data    All the data, for options whose text names other fields.
	 * @param bool                 $preview Mark it when it's empty.
	 * @return string
	 */
	private function value( array $field, $value, array $data, bool $preview ): string {
		if ( self::is_empty( $value ) ) {
			return self::missing( $field, $preview );
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		switch ( $field['type'] ) {
			case 'choice':
				$texts = array_column( (array) $field['options'], 'text', 'id' );
				return isset( $texts[ $value ] ) ? $this->fill( (string) $texts[ $value ], $data, $preview ) : esc_html( $value );
			case 'date':
				return esc_html( $this->words()->date( $value ) );
			case 'url':
				// Words that say where the link goes, not the address (WCAG 2.4.4).
				$label = $this->t( (string) ( $field['link_text'] ?? '' ) );
				return '<a href="' . esc_url( $value ) . '">' . esc_html( '' === $label ? $value : $label ) . '</a>';
			case 'authority':
				return $this->authority( $value, $data );
		}
		return str_replace( "\n", '<br>', esc_html( $value ) );
	}

	/**
	 * The authority customers can complain to: the one the site owner named
	 * (authority_name, a link with authority_url), else the member state's
	 * authorities in authorities.json, else "the authority that enforces the
	 * European Accessibility Act in" the member state.
	 *
	 * @param string               $country Member state.
	 * @param array<string, mixed> $data    All the data.
	 * @return string HTML.
	 */
	private function authority( string $country, array $data ): string {
		$name = is_string( $data['authority_name'] ?? null ) ? trim( $data['authority_name'] ) : '';
		if ( '' !== $name ) {
			$url = is_string( $data['authority_url'] ?? null ) ? trim( $data['authority_url'] ) : '';
			return '' === $url
				? esc_html( $name )
				: '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
		}
		$entry = $this->content->authority( $country );
		if ( null === $entry ) {
			return esc_html( $country );
		}
		$names = array();
		foreach ( (array) $entry['authorities'] as $authority ) {
			$names[] = '<a href="' . esc_url( (string) $authority['url'] ) . '">' . esc_html( (string) $authority['name'] ) . '</a>'
				. ( '' !== (string) ( $authority['contact'] ?? '' ) ? ' (' . esc_html( (string) $authority['contact'] ) . ')' : '' );
		}
		if ( $names ) {
			return implode( ', ', $names );
		}
		return esc_html( sprintf( $this->words()->phrase( 'enforcement_authority_of' ), $this->t( (string) ( $entry['in_text'] ?? $entry['name'] ) ) ) );
	}

	/**
	 * One item of the non-accessible content.
	 *
	 * @param array<string, mixed>  $field The list's field.
	 * @param array<string, string> $item  Item.
	 * @return string HTML.
	 */
	private function item( array $field, array $item ): string {
		$item_fields = array_column( (array) $field['item_fields'], null, 'id' );
		$html        = esc_html( (string) ( $item['description'] ?? '' ) );
		if ( '' !== (string) ( $item['criteria'] ?? '' ) ) {
			$html .= ' (' . esc_html( (string) $item['criteria'] ) . ')';
		}
		$reasons = array_column( (array) ( $item_fields['reason']['options'] ?? array() ), 'text', 'id' );
		$reason  = (string) ( $item['reason'] ?? '' );
		if ( isset( $reasons[ $reason ] ) ) {
			$html .= '<br>' . esc_html( $this->t( (string) $reasons[ $reason ] ) ) . '.';
		}
		if ( '' !== (string) ( $item['fix_by'] ?? '' ) ) {
			$html .= ' ' . esc_html( sprintf( $this->words()->phrase( 'fix_by' ), $this->words()->date( (string) $item['fix_by'] ) ) );
		}
		if ( '' !== (string) ( $item['alternative'] ?? '' ) ) {
			$html .= '<br>' . esc_html( sprintf( $this->words()->phrase( 'alternative' ), (string) $item['alternative'] ) );
		}
		return $html;
	}

	/**
	 * A required field not filled in, in a preview.
	 *
	 * @param array<string, mixed> $field   Field.
	 * @param bool                 $preview Whether this is a preview.
	 * @return string HTML.
	 */
	private static function missing( array $field, bool $preview ): string {
		/* translators: %s: a field's name. */
		return $preview ? '<mark>' . esc_html( sprintf( __( '[Not filled in yet: %s]', 'accessus' ), (string) $field['label'] ) ) . '</mark>' : '';
	}

	/**
	 * The wording of the statement being rendered.
	 *
	 * @return Wording
	 */
	private function words(): Wording {
		if ( null === $this->words ) {
			$this->words = $this->wording( Languages::DEFAULT );
		}
		return $this->words;
	}

	/**
	 * A text of the legal content, in the statement's language.
	 *
	 * @param string $text English.
	 * @return string
	 */
	private function t( string $text ): string {
		return '' === $text ? '' : $this->words()->t( $text );
	}

	/**
	 * Whether a value is empty.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_empty( $value ): bool {
		return null === $value || ( is_string( $value ) && '' === trim( $value ) ) || array() === $value;
	}
}
