<?php
/**
 * A page speed check as the browser reports it.
 *
 * @package Accessus
 */

namespace Accessus\Speed;

/**
 * The browser measures a page (src/js/speed) and reports its metrics and
 * audits; this keeps only known fields, in range. Tests check the lists
 * against src/js/speed/constants.ts.
 */
final class Result {

	/** Timings in milliseconds. */
	public const TIMINGS = array( 'ttfb', 'fcp', 'lcp', 'tbt', 'load' );

	/** Counts and sizes. */
	public const COUNTS = array( 'bytes', 'requests', 'dom', 'cached', 'unsized', 'blocked' );

	/** What the check looks at, in the order it shows them. */
	public const AUDITS = array(
		'server-response',
		'render-blocking',
		'text-compression',
		'cache-headers',
		'image-size',
		'image-format',
		'image-lazy',
		'image-dimensions',
		'lcp-lazy',
		'page-weight',
		'requests',
		'missing-files',
		'dom-size',
		'third-party',
	);

	/** An audit's outcomes. */
	public const STATUSES = array( 'pass', 'warn', 'fail', 'info' );

	/** Most items listed per audit. */
	public const MAX_ITEMS = 10;

	/** Longest text of an item. */
	private const MAX_TEXT = 200;

	/** Longest URL of an item. */
	private const MAX_URL = 2048;

	/**
	 * The metrics: score (0 to 100), the timings (ms), cls, and the counts;
	 * null where the browser couldn't measure.
	 *
	 * @param mixed $input As reported.
	 * @return array<string, int|float|null>
	 */
	public static function metrics( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$metrics = array( 'score' => self::int( $input['score'] ?? null, 100 ) ?? 0 );
		foreach ( self::TIMINGS as $key ) {
			$metrics[ $key ] = self::int( $input[ $key ] ?? null, 600000 );
		}
		$cls            = $input['cls'] ?? null;
		$metrics['cls'] = is_numeric( $cls ) && is_finite( (float) $cls ) ? round( min( 100.0, max( 0.0, (float) $cls ) ), 4 ) : null;
		foreach ( self::COUNTS as $key ) {
			$metrics[ $key ] = self::int( $input[ $key ] ?? null, 1000000000 );
		}
		return $metrics;
	}

	/**
	 * The audits, each known one once, in the order they came.
	 *
	 * @param mixed $input As reported.
	 * @return list<array{id: string, status: string, value: int|float|null, savings_bytes: int, savings_ms: int, items: list<array{url: string, label: string, detail: string, bytes: int}>}>
	 */
	public static function audits( $input ): array {
		$audits = array();
		$seen   = array();
		foreach ( is_array( $input ) ? $input : array() as $audit ) {
			if ( ! is_array( $audit ) ) {
				continue;
			}
			$id     = $audit['id'] ?? '';
			$status = $audit['status'] ?? '';
			if ( ! is_string( $id ) || ! in_array( $id, self::AUDITS, true ) || isset( $seen[ $id ] ) || ! is_string( $status ) || ! in_array( $status, self::STATUSES, true ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$value       = $audit['value'] ?? null;
			$audits[]    = array(
				'id'            => $id,
				'status'        => $status,
				'value'         => is_numeric( $value ) && is_finite( (float) $value ) ? round( (float) $value, 4 ) : null,
				'savings_bytes' => self::int( $audit['savings_bytes'] ?? null, 1000000000 ) ?? 0,
				'savings_ms'    => self::int( $audit['savings_ms'] ?? null, 600000 ) ?? 0,
				'items'         => self::items( $audit['items'] ?? null ),
			);
		}
		return $audits;
	}

	/**
	 * An audit's items: what it found, at most MAX_ITEMS.
	 *
	 * @param mixed $input As reported.
	 * @return list<array{url: string, label: string, detail: string, bytes: int}>
	 */
	private static function items( $input ): array {
		$items = array();
		foreach ( is_array( $input ) ? $input : array() as $item ) {
			if ( count( $items ) >= self::MAX_ITEMS ) {
				break;
			}
			if ( ! is_array( $item ) ) {
				continue;
			}
			$url     = is_string( $item['url'] ?? null ) ? trim( $item['url'] ) : '';
			$url     = strlen( $url ) <= self::MAX_URL && preg_match( '~^https?://~i', $url ) ? $url : '';
			$items[] = array(
				'url'    => $url,
				'label'  => self::text( $item['label'] ?? '' ),
				'detail' => self::text( $item['detail'] ?? '' ),
				'bytes'  => self::int( $item['bytes'] ?? null, 1000000000 ) ?? 0,
			);
		}
		return $items;
	}

	/**
	 * A whole number from 0 to a maximum, or null when it isn't a number.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Maximum.
	 * @return int|null
	 */
	private static function int( $value, int $max ): ?int {
		if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) ) {
			return null;
		}
		return (int) round( min( (float) $max, max( 0.0, (float) $value ) ) );
	}

	/**
	 * Plain text, on one line, at most MAX_TEXT characters.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $value ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_TEXT ) : substr( $text, 0, self::MAX_TEXT );
	}
}
