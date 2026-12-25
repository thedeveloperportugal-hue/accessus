<?php
/**
 * Feedback request storage.
 *
 * @package Accessus
 */

namespace Accessus\Repository;

use Accessus\Database\Schema;

/**
 * The feedback table (M3-09): requests from the feedback form, and what the
 * people who manage them do with them.
 *
 * - **Status:** new, in progress or resolved. A request is overdue when it
 *   isn't resolved and its due date has passed.
 * - **Finding a person's requests:** by contact_email, the contact lowercased
 *   when it's an email address, for the privacy exporter and eraser.
 */
class FeedbackRepository extends Repository {

	public const NEW         = 'new';
	public const IN_PROGRESS = 'in_progress';
	public const RESOLVED    = 'resolved';

	/** Every status, in the order of the workflow. */
	public const STATUSES = array( self::NEW, self::IN_PROGRESS, self::RESOLVED );

	/**
	 * Base table name.
	 *
	 * @return string
	 */
	protected function base_table(): string {
		return Schema::FEEDBACK;
	}

	/**
	 * Writable columns.
	 *
	 * @return array<string, string>
	 */
	protected function columns(): array {
		return array(
			'page_url'         => '%s',
			'name'             => '%s',
			'contact'          => '%s',
			'contact_email'    => '%s',
			'message'          => '%s',
			'preferred_format' => '%s',
			'status'           => '%s',
			'assignee'         => '%d',
			'due_at'           => '%s',
			'notes'            => '%s',
			'resolved_at'      => '%s',
			'created_at'       => '%s',
			'updated_at'       => '%s',
		);
	}

	/**
	 * The lookup form of a contact: lowercased when it's an email address,
	 * otherwise empty.
	 *
	 * @param string $contact What the visitor gave.
	 * @return string
	 */
	public static function email_of( string $contact ): string {
		$contact = trim( $contact );
		return is_email( $contact ) ? strtolower( $contact ) : '';
	}

	/**
	 * One page of requests, newest first.
	 *
	 * @param array{status?: string, assignee?: int|null, overdue?: bool} $filters Status ('open' for not resolved), assignee (0 for nobody), overdue only.
	 * @param string                                                      $now     Current time, UTC.
	 * @param int                                                         $limit   Rows.
	 * @param int                                                         $offset  Rows to skip.
	 * @return array<int, array<string, mixed>>
	 */
	public function search( array $filters, string $now, int $limit, int $offset ): array {
		list( $where, $args ) = $this->conditions( $filters, $now );
		return $this->fetch(
			'SELECT * FROM %i' . $where . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d',
			array_merge( array( $this->table() ), $args, array( max( 1, $limit ), max( 0, $offset ) ) )
		);
	}

	/**
	 * How many requests match.
	 *
	 * @param array{status?: string, assignee?: int|null, overdue?: bool} $filters As search() takes them.
	 * @param string                                                      $now     Current time, UTC.
	 * @return int
	 */
	public function total( array $filters, string $now ): int {
		list( $where, $args ) = $this->conditions( $filters, $now );
		$rows                 = $this->fetch( 'SELECT COUNT(*) AS total FROM %i' . $where, array_merge( array( $this->table() ), $args ) );
		return (int) ( $rows[0]['total'] ?? 0 );
	}

	/**
	 * New, open (not resolved) and overdue requests, in one query.
	 *
	 * @param string $now Current time, UTC.
	 * @return array{new: int, open: int, overdue: int}
	 */
	public function counts( string $now ): array {
		$rows = $this->fetch(
			'SELECT SUM(CASE WHEN status = %s THEN 1 ELSE 0 END) AS new_count, SUM(CASE WHEN status <> %s THEN 1 ELSE 0 END) AS open_count, SUM(CASE WHEN status <> %s AND due_at IS NOT NULL AND due_at < %s THEN 1 ELSE 0 END) AS overdue_count FROM %i',
			array( self::NEW, self::RESOLVED, self::RESOLVED, $now, $this->table() )
		);
		return array(
			'new'     => (int) ( $rows[0]['new_count'] ?? 0 ),
			'open'    => (int) ( $rows[0]['open_count'] ?? 0 ),
			'overdue' => (int) ( $rows[0]['overdue_count'] ?? 0 ),
		);
	}

	/**
	 * The same message from the same contact since a time, if there is one:
	 * the form sent twice.
	 *
	 * @param string $contact Contact.
	 * @param string $message Message.
	 * @param string $since   Time, UTC.
	 * @return array<string, mixed>|null
	 */
	public function recent_duplicate( string $contact, string $message, string $since ): ?array {
		$rows = $this->fetch(
			'SELECT id, due_at FROM %i WHERE contact = %s AND created_at >= %s AND message = %s ORDER BY id DESC LIMIT 1',
			array( $this->table(), $contact, $since, $message )
		);
		return $rows[0] ?? null;
	}

	/**
	 * How many requests gave an email address since a time.
	 *
	 * @param string $email Email address, lowercased.
	 * @param string $since Time, UTC.
	 * @return int
	 */
	public function count_by_email_since( string $email, string $since ): int {
		$rows = $this->fetch(
			'SELECT COUNT(*) AS n FROM %i WHERE contact_email = %s AND created_at >= %s',
			array( $this->table(), $email, $since )
		);
		return (int) ( $rows[0]['n'] ?? 0 );
	}

	/**
	 * A person's requests, oldest first, for the privacy exporter.
	 *
	 * @param string $email  Email address.
	 * @param int    $limit  Rows.
	 * @param int    $offset Rows to skip.
	 * @return array<int, array<string, mixed>>
	 */
	public function by_email( string $email, int $limit, int $offset ): array {
		return $this->fetch(
			'SELECT * FROM %i WHERE contact_email = %s ORDER BY id ASC LIMIT %d OFFSET %d',
			array( $this->table(), self::email_of( $email ), max( 1, $limit ), max( 0, $offset ) )
		);
	}

	/**
	 * Delete up to $limit of a person's requests, for the privacy eraser.
	 *
	 * @param string $email Email address.
	 * @param int    $limit Most to delete.
	 * @return int Deleted.
	 */
	public function delete_by_email( string $email, int $limit ): int {
		$email = self::email_of( $email );
		if ( '' === $email ) {
			return 0;
		}
		return $this->delete_ids( $this->fetch( 'SELECT id FROM %i WHERE contact_email = %s ORDER BY id ASC LIMIT %d', array( $this->table(), $email, max( 1, $limit ) ) ) );
	}

	/**
	 * Delete up to $limit requests sent before a time, for the retention.
	 *
	 * @param string $before Time, UTC.
	 * @param int    $limit  Most to delete.
	 * @return int Deleted.
	 */
	public function delete_created_before( string $before, int $limit ): int {
		return $this->delete_ids( $this->fetch( 'SELECT id FROM %i WHERE created_at < %s ORDER BY id ASC LIMIT %d', array( $this->table(), $before, max( 1, $limit ) ) ) );
	}

	/**
	 * Delete rows by ID.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows with an id.
	 * @return int Deleted.
	 */
	private function delete_ids( array $rows ): int {
		$ids = array_map( 'intval', array_column( $rows, 'id' ) );
		if ( ! $ids ) {
			return 0;
		}
		return (int) $this->execute(
			'DELETE FROM %i WHERE id IN (' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')',
			array_merge( array( $this->table() ), $ids )
		);
	}

	/**
	 * WHERE clause for the filters.
	 *
	 * @param array{status?: string, assignee?: int|null, overdue?: bool} $filters Filters.
	 * @param string                                                      $now     Current time, UTC.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function conditions( array $filters, string $now ): array {
		$conditions = array();
		$args       = array();
		$status     = (string) ( $filters['status'] ?? '' );
		if ( in_array( $status, self::STATUSES, true ) ) {
			$conditions[] = 'status = %s';
			$args[]       = $status;
		} elseif ( 'open' === $status ) {
			$conditions[] = 'status <> %s';
			$args[]       = self::RESOLVED;
		}
		if ( isset( $filters['assignee'] ) ) {
			$conditions[] = 'assignee = %d';
			$args[]       = max( 0, (int) $filters['assignee'] );
		}
		if ( ! empty( $filters['overdue'] ) ) {
			$conditions[] = 'status <> %s AND due_at IS NOT NULL AND due_at < %s';
			$args[]       = self::RESOLVED;
			$args[]       = $now;
		}
		return array( $conditions ? ' WHERE ' . implode( ' AND ', $conditions ) : '', $args );
	}
}
