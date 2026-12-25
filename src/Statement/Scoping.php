<?php
/**
 * "Does the EAA apply to me?"
 *
 * @package Accessus
 */

namespace Accessus\Statement;

use Accessus\Options;

/**
 * The scoping wizard's decision table and its stored answers (M3-02). The
 * questions, answers and wording are legal content (wizard.json, M3-01);
 * this class only refers to their IDs.
 *
 * - **Services** (EAA Article 2(2)) are covered when one of the sectors is
 *   chosen, for consumers, and the business isn't a micro-enterprise, which
 *   Article 4(5) exempts for services.
 * - **Products** (Article 2(1)) are covered when the business makes,
 *   imports or distributes them, micro-enterprise or not.
 * - **Outside the EU,** neither is.
 * - **"I'm not sure"** gives "Not sure" when it could change the result.
 *
 * The result is a guide, never legal advice: the disclaimer goes with it.
 */
final class Scoping {

	public const APPLIES  = 'likely_applies';
	public const DOESNT   = 'likely_not';
	public const NOT_SURE = 'not_sure';

	/** The sectors the EAA covers, as answer IDs of the sector question. */
	public const SECTORS = array( 'ecommerce', 'banking', 'transport', 'ebooks', 'communications' );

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
	 * The questions to ask for these answers, in order. The turnover question
	 * is left out when the staff answer already rules out a micro-enterprise.
	 *
	 * @param array<string, mixed> $answers Answers so far.
	 * @return string[] Question IDs.
	 */
	public function questions( array $answers ): array {
		$ids = array_keys( $this->content->wizard( 'question' ) );
		if ( '10_or_more' === ( $answers['staff'] ?? '' ) ) {
			$ids = array_values( array_diff( $ids, array( 'finances' ) ) );
		}
		return $ids;
	}

	/**
	 * What's wrong with a set of answers: a question unanswered, or an
	 * answer that isn't one of its own.
	 *
	 * @param array<string, mixed> $answers Question ID => answer ID, or a list of them for a question with several.
	 * @return array<string, string> Question ID => what's wrong.
	 */
	public function errors( array $answers ): array {
		$questions = $this->content->wizard( 'question' );
		$errors    = array();
		// An answer to a question left out (turnover, with 10 or more people) is dropped when saved.
		foreach ( array_keys( $answers ) as $id ) {
			if ( ! isset( $questions[ $id ] ) ) {
				$errors[ (string) $id ] = __( 'That isn’t one of the questions.', 'accessus' );
			}
		}
		foreach ( $this->questions( $answers ) as $id ) {
			$allowed = array_column( (array) ( $questions[ $id ]['answers'] ?? array() ), 'id' );
			$given   = $answers[ $id ] ?? null;
			if ( ! empty( $questions[ $id ]['multiple'] ) ) {
				$given = is_array( $given ) ? array_values( array_unique( array_map( 'strval', $given ) ) ) : array();
				if ( ! $given ) {
					$errors[ $id ] = __( 'Choose at least one answer.', 'accessus' );
				} elseif ( array_diff( $given, $allowed ) ) {
					$errors[ $id ] = __( 'Choose from the answers given.', 'accessus' );
				}
				continue;
			}
			if ( ! is_string( $given ) || '' === $given ) {
				$errors[ $id ] = __( 'Choose an answer.', 'accessus' );
			} elseif ( ! in_array( $given, $allowed, true ) ) {
				$errors[ $id ] = __( 'Choose from the answers given.', 'accessus' );
			}
		}
		return $errors;
	}

	/**
	 * The decision table.
	 *
	 * @param array<string, mixed> $answers Valid answers (errors() is empty).
	 * @return array{result: string, reasons: string[], sectors: string[], services: string, products: string}
	 */
	public static function decide( array $answers ): array {
		$sectors  = array_values( array_intersect( self::SECTORS, (array) ( $answers['sector'] ?? array() ) ) );
		$micro    = self::micro( (string) ( $answers['staff'] ?? '' ), (string) ( $answers['finances'] ?? '' ) );
		$eu       = (string) ( $answers['eu'] ?? '' );
		$reasons  = array();
		$services = self::services( $sectors, (string) ( $answers['customers'] ?? '' ), $micro, $reasons );

		$products = array(
			'yes'    => 'yes',
			'no'     => 'no',
			'unsure' => 'unsure',
		)[ (string) ( $answers['products'] ?? '' ) ] ?? 'unsure';
		if ( 'yes' === $products ) {
			$reasons[] = 'reason_products';
			if ( 'yes' === $micro ) {
				$reasons[] = 'reason_micro_products';
			}
		}

		if ( 'no' === $eu ) {
			$result  = self::DOESNT;
			$reasons = array( 'reason_outside_eu' );
		} elseif ( 'yes' === $services || 'yes' === $products ) {
			$result = 'yes' === $eu ? self::APPLIES : self::NOT_SURE;
		} elseif ( 'unsure' === $services || 'unsure' === $products ) {
			$result = self::NOT_SURE;
		} else {
			$result = self::DOESNT;
		}
		if ( self::NOT_SURE === $result ) {
			$reasons[] = 'reason_unsure';
		}

		return array(
			'result'   => $result,
			'reasons'  => array_values( array_unique( $reasons ) ),
			'sectors'  => $sectors,
			'services' => 'no' === $eu ? 'no' : $services,
			'products' => 'no' === $eu ? 'no' : $products,
		);
	}

	/**
	 * Whether the business is a micro-enterprise: fewer than 10 people, and
	 * €2 million or less in turnover or balance sheet total (Article 3(23)).
	 *
	 * @param string $staff    The staff answer.
	 * @param string $finances The turnover answer.
	 * @return string yes, no or unsure.
	 */
	private static function micro( string $staff, string $finances ): string {
		if ( '10_or_more' === $staff || 'no' === $finances ) {
			return 'no';
		}
		return 'under_10' === $staff && 'yes' === $finances ? 'yes' : 'unsure';
	}

	/**
	 * Whether the EAA covers the services, and why.
	 *
	 * @param string[] $sectors   Covered sectors chosen.
	 * @param string   $customers The customers answer.
	 * @param string   $micro     yes, no or unsure.
	 * @param string[] $reasons   Reasons, added to.
	 * @return string yes, no or unsure.
	 */
	private static function services( array $sectors, string $customers, string $micro, array &$reasons ): string {
		if ( ! $sectors ) {
			$reasons[] = 'reason_no_sector';
			return 'no';
		}
		$reasons[] = 'reason_sector';
		if ( 'businesses' === $customers ) {
			$reasons[] = 'reason_businesses';
			return 'no';
		}
		if ( 'yes' === $micro ) {
			$reasons[] = 'reason_micro_services';
			return 'no';
		}
		return 'unsure' === $customers || 'unsure' === $micro ? 'unsure' : 'yes';
	}

	/**
	 * The stored answers and their result, or null before the wizard is done.
	 *
	 * @return array{answers: array<string, mixed>, result: string, reasons: string[], sectors: string[], services: string, products: string, updated_at: string, updated_by: int}|null
	 */
	public static function stored(): ?array {
		$stored = get_option( Options::SCOPING );
		if ( ! is_array( $stored ) || ! isset( $stored['answers'], $stored['result'] ) || ! is_array( $stored['answers'] ) ) {
			return null;
		}
		return array(
			'answers'    => $stored['answers'],
			'result'     => (string) $stored['result'],
			'reasons'    => array_map( 'strval', (array) ( $stored['reasons'] ?? array() ) ),
			'sectors'    => array_map( 'strval', (array) ( $stored['sectors'] ?? array() ) ),
			'services'   => (string) ( $stored['services'] ?? '' ),
			'products'   => (string) ( $stored['products'] ?? '' ),
			'updated_at' => (string) ( $stored['updated_at'] ?? '' ),
			'updated_by' => (int) ( $stored['updated_by'] ?? 0 ),
		);
	}

	/**
	 * Store a complete set of answers and their result, replacing any before.
	 * Answers to questions that weren't asked are dropped.
	 *
	 * @param array<string, mixed> $answers Valid answers (errors() is empty).
	 * @param int                  $user    Who answered.
	 * @param int                  $now     Unix time.
	 * @return array<string, mixed> What's stored, as stored().
	 */
	public function save( array $answers, int $user, int $now ): array {
		$kept = array();
		foreach ( $this->questions( $answers ) as $id ) {
			$kept[ $id ] = is_array( $answers[ $id ] ) ? array_values( array_unique( array_map( 'strval', $answers[ $id ] ) ) ) : (string) $answers[ $id ];
		}
		update_option(
			Options::SCOPING,
			array( 'answers' => $kept ) + self::decide( $kept ) + array(
				'updated_at' => gmdate( 'Y-m-d H:i:s', $now ),
				'updated_by' => $user,
			),
			false
		);
		return (array) self::stored();
	}
}
