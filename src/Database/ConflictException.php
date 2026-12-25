<?php
/**
 * A query another request's work conflicted with.
 *
 * @package Accessus
 */

namespace Accessus\Database;

/**
 * The database gave up on a transaction: a deadlock, or a row changed under
 * snapshot isolation. It has rolled the transaction back, so Transaction runs
 * the work again.
 */
final class ConflictException extends \RuntimeException {
}
