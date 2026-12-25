<?php
/**
 * Dismissal failure with an HTTP status.
 *
 * @package Accessus
 */

namespace Accessus\Dismissals;

/**
 * A dismissal or reopen was refused. Carries a REST error code and HTTP status.
 */
final class DismissalException extends \RuntimeException {

	/**
	 * REST error code, e.g. accessus_rest_already_dismissed.
	 *
	 * @var string
	 */
	private $error_code;

	/**
	 * HTTP status.
	 *
	 * @var int
	 */
	private $status;

	/**
	 * Constructor.
	 *
	 * @param string $error_code REST error code.
	 * @param string $message    Human-readable message.
	 * @param int    $status     HTTP status.
	 */
	public function __construct( string $error_code, string $message, int $status ) {
		parent::__construct( $message );
		$this->error_code = $error_code;
		$this->status     = $status;
	}

	/**
	 * REST error code.
	 *
	 * @return string
	 */
	public function error_code(): string {
		return $this->error_code;
	}

	/**
	 * HTTP status.
	 *
	 * @return int
	 */
	public function status(): int {
		return $this->status;
	}
}
