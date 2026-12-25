<?php
/**
 * Contract for services that hook into WordPress.
 *
 * @package Accessus
 */

namespace Accessus\Contracts;

/**
 * A service that adds its WordPress hooks in register().
 */
interface Registrable {

	/**
	 * Add the service's actions and filters.
	 *
	 * @return void
	 */
	public function register(): void;
}
