<?php
/**
 * A statement's fields: cleaning, checks and differences.
 *
 * @package Accessus
 */

namespace Accessus\Statement;

/**
 * A statement's data is an object of field ID => value, for the fields in
 * fields.json (M3-01). M3-03:
 *
 * - **clean():** what a draft keeps. Unknown fields go; each value gets its
 *   field's shape (text, an option ID, a member state's code, a list of
 *   items); text is kept as typed, within limits. Nothing is required yet.
 * - **errors():** what must be right before publishing: every required
 *   field filled in, options from the list, dates and addresses that are
 *   ones, and each item complete.
 * - **diff():** the fields that differ between two versions. Items are
 *   matched by their key: added, changed, or removed, and "fixed" for an
 *   item made from the scans whose issues are gone (M3-04).
 */
final class StatementData {

	/** Longest text in a field, in characters. */
	public const MAX_TEXT = 20000;

	/** Most items in a list. */
	public const MAX_ITEMS = 500;

	/** Field types whose value is text. */
	private const TEXT_TYPES = array( 'text', 'textarea', 'url', 'date' );

	/**
	 * Legal content.
	 *
	 * @var LegalContent
	 */
	private $content;

	/**
	 * Constructor.
	 *
	 * @param LegalContent $content Legal content.
	 */
	public function __construct( LegalContent $content ) {
		$this->content = $content;
	}

	/**
	 * What a draft keeps of some data.
	 *
	 * @param array<string, mixed> $data Field ID => value.
	 * @return array<string, mixed>
	 */
	public function clean( array $data ): array {
		$clean = array();
		foreach ( $this->content->fields() as $id => $field ) {
			if ( ! array_key_exists( $id, $data ) ) {
				continue;
			}
			$value = $data[ $id ];
			if ( 'items' === $field['type'] ) {
				$clean[ $id ] = $this->clean_items( $field, is_array( $value ) ? $value : array() );
			} elseif ( in_array( $field['type'], self::TEXT_TYPES, true ) ) {
				$clean[ $id ] = self::text( $value, 'textarea' === $field['type'] );
			} else {
				// A choice or a member state: an ID.
				$clean[ $id ] = is_string( $value ) ? strtolower( trim( self::text( $value, false ) ) ) : '';
			}
		}
		return $clean;
	}

	/**
	 * A list's items, each with a key and its fields.
	 *
	 * @param array<string, mixed>     $field The list's field.
	 * @param array<int|string, mixed> $items Items.
	 * @return array<int, array<string, string>>
	 */
	private function clean_items( array $field, array $items ): array {
		$clean = array();
		$keys  = array();
		foreach ( array_slice( array_values( $items ), 0, self::MAX_ITEMS ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$key = isset( $item['key'] ) && is_string( $item['key'] ) ? substr( (string) preg_replace( '/[^A-Za-z0-9:_\-]/', '', $item['key'] ), 0, 100 ) : '';
			if ( '' === $key || isset( $keys[ $key ] ) ) {
				$key = 'item-' . wp_generate_uuid4();
			}
			$keys[ $key ] = true;
			$row          = array( 'key' => $key );
			foreach ( (array) $field['item_fields'] as $item_field ) {
				$value                    = $item[ $item_field['id'] ] ?? '';
				$row[ $item_field['id'] ] = 'choice' === $item_field['type']
					? strtolower( trim( self::text( $value, false ) ) )
					: self::text( $value, 'textarea' === $item_field['type'] );
			}
			$clean[] = $row;
		}
		return $clean;
	}

	/**
	 * What must be put right before publishing.
	 *
	 * @param array<string, mixed> $data Cleaned data.
	 * @return array<string, string> Field ID => what's wrong.
	 */
	public function errors( array $data ): array {
		$errors = array();
		foreach ( $this->content->fields() as $id => $field ) {
			$value = $data[ $id ] ?? null;
			$empty = null === $value || '' === $value || array() === $value;
			if ( $empty ) {
				if ( ! empty( $field['required'] ) ) {
					/* translators: %s: a field's name. */
					$errors[ $id ] = sprintf( __( 'Fill in “%s”.', 'accessus' ), (string) $field['label'] );
				}
				continue;
			}
			$error = $this->value_error( $field, $value );
			if ( '' !== $error ) {
				$errors[ $id ] = $error;
			}
		}
		return $errors;
	}

	/**
	 * What's wrong with a filled-in value, or ''.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return string
	 */
	private function value_error( array $field, $value ): string {
		switch ( $field['type'] ) {
			case 'choice':
				return in_array( $value, array_column( (array) $field['options'], 'id' ), true ) ? '' : __( 'Choose from the list.', 'accessus' );
			case 'date':
				return self::is_date( (string) $value ) ? '' : __( 'Enter a date, like 2026-12-31.', 'accessus' );
			case 'url':
				return preg_match( '#^https?://[^\s/?\#]+#i', (string) $value ) ? '' : __( 'Enter the page’s full web address.', 'accessus' );
			case 'authority':
				return null === $this->content->authority( (string) $value ) ? __( 'Choose a member state from the list.', 'accessus' ) : '';
			case 'items':
				return $this->items_error( $field, (array) $value );
		}
		return '';
	}

	/**
	 * What's wrong with a list's items, or ''.
	 *
	 * @param array<string, mixed>             $field Field.
	 * @param array<int, array<string, mixed>> $items Items.
	 * @return string
	 */
	private function items_error( array $field, array $items ): string {
		foreach ( $items as $index => $item ) {
			foreach ( (array) $field['item_fields'] as $item_field ) {
				$value = (string) ( $item[ $item_field['id'] ] ?? '' );
				$wrong = ( '' === $value && ! empty( $item_field['required'] ) )
					|| ( '' !== $value && 'choice' === $item_field['type'] && ! in_array( $value, array_column( (array) $item_field['options'], 'id' ), true ) )
					|| ( '' !== $value && 'date' === $item_field['type'] && ! self::is_date( $value ) );
				if ( $wrong ) {
					return sprintf(
						/* translators: 1: item number, 2: a field's name. */
						__( 'Item %1$d: check “%2$s”.', 'accessus' ),
						$index + 1,
						(string) $item_field['label']
					);
				}
			}
		}
		return '';
	}

	/**
	 * The fields that differ between two versions' data, in the fields' order.
	 *
	 * @param array<string, mixed> $before The older data.
	 * @param array<string, mixed> $after  The newer data.
	 * @return array<int, array<string, mixed>> Each: field, label, and before and after, or for a list its items' changes (key, change: added, changed, removed or fixed, before, after).
	 */
	public function diff( array $before, array $after ): array {
		$changes = array();
		foreach ( $this->content->fields() as $id => $field ) {
			$old = $before[ $id ] ?? ( 'items' === $field['type'] ? array() : '' );
			$new = $after[ $id ] ?? ( 'items' === $field['type'] ? array() : '' );
			if ( 'items' === $field['type'] ) {
				$items = self::item_changes( (array) $old, (array) $new );
				if ( $items ) {
					$changes[] = array(
						'field' => $id,
						'label' => (string) $field['label'],
						'items' => $items,
					);
				}
				continue;
			}
			if ( $old !== $new ) {
				$changes[] = array(
					'field'  => $id,
					'label'  => (string) $field['label'],
					'before' => $this->display( $field, $old ),
					'after'  => $this->display( $field, $new ),
				);
			}
		}
		return $changes;
	}

	/**
	 * Items added, removed or changed, matched by key.
	 *
	 * @param array<int, array<string, mixed>> $before Older items.
	 * @param array<int, array<string, mixed>> $after  Newer items.
	 * @return array<int, array<string, mixed>>
	 */
	private static function item_changes( array $before, array $after ): array {
		$old     = array_column( $before, null, 'key' );
		$new     = array_column( $after, null, 'key' );
		$changes = array();
		foreach ( $new as $key => $item ) {
			if ( ! isset( $old[ $key ] ) ) {
				$changes[] = array(
					'key'    => (string) $key,
					'change' => 'added',
					'after'  => $item,
				);
			} elseif ( $old[ $key ] != $item ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- The same fields in any order are the same item.
				$changes[] = array(
					'key'    => (string) $key,
					'change' => 'changed',
					'before' => $old[ $key ],
					'after'  => $item,
				);
			}
		}
		foreach ( $old as $key => $item ) {
			if ( ! isset( $new[ $key ] ) ) {
				// An item from the scans goes when its issues are fixed (M3-04).
				$changes[] = array(
					'key'    => (string) $key,
					'change' => 0 === strpos( (string) $key, NonAccessible::KEY_PREFIX ) ? 'fixed' : 'removed',
					'before' => $item,
				);
			}
		}
		return $changes;
	}

	/**
	 * A value as the editor shows it: an option's label, a member state's name.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Value.
	 * @return string
	 */
	private function display( array $field, $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( 'choice' === $field['type'] ) {
			$labels = array_column( (array) $field['options'], 'label', 'id' );
			return (string) ( $labels[ $value ] ?? $value );
		}
		if ( 'authority' === $field['type'] && '' !== $value ) {
			return (string) ( $this->content->authority( $value )['name'] ?? $value );
		}
		return $value;
	}

	/**
	 * Text as typed: valid UTF-8, Unix line ends, no control characters,
	 * within MAX_TEXT. One line unless it's a text area.
	 *
	 * @param mixed $value     Value.
	 * @param bool  $multiline Keep line breaks.
	 * @return string
	 */
	private static function text( $value, bool $multiline ): string {
		if ( ! is_string( $value ) ) {
			return is_int( $value ) || is_float( $value ) ? (string) $value : '';
		}
		$value = str_replace( array( "\r\n", "\r" ), "\n", wp_check_invalid_utf8( $value, true ) );
		$value = (string) preg_replace( $multiline ? '/[^\P{Cc}\n\t]/u' : '/\p{Cc}+/u', $multiline ? '' : ' ', $value );
		$value = $multiline ? $value : trim( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_TEXT, 'UTF-8' ) : substr( $value, 0, self::MAX_TEXT );
	}

	/**
	 * Whether text is a date, Y-m-d.
	 *
	 * @param string $value Text.
	 * @return bool
	 */
	private static function is_date( string $value ): bool {
		return (bool) preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}
}
