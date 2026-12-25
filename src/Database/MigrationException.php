<?php
/**
 * Exception thrown when a migration step fails.
 *
 * @package Accessus
 */

namespace Accessus\Database;

/**
 * A migration step failed; the runner records it and stops.
 */
final class MigrationException extends \RuntimeException {
}
