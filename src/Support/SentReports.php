<?php
/**
 * The problem reports sent from this site.
 *
 * @package Accessus
 */

namespace Accessus\Support;

/**
 * Help > Sent reports: the last 30 problem reports, kept on the site so the
 * owner can read what was sent, send one again (when the site couldn't send
 * it), copy it, or delete it. One option, not autoloaded; the uninstaller
 * removes it with the plugin's other options.
 *
 * Each report keeps exactly what was emailed: the subject, the text and the
 * reply address, and whether the site's email accepted it. Nothing else.
 */
final class SentReports {

	/** The option. */
	public const OPTION = 'accessus_sent_reports';

	/** How many reports are kept. */
	public const KEEP = 30;

	/**
	 * The reports, newest first.
	 *
	 * @return list<array{id: string, time: string, user: int, subject: string, to: string, reply_to: string, text: string, sent: bool}>
	 */
	public function all(): array {
		$stored  = get_option( self::OPTION, array() );
		$reports = array();
		foreach ( is_array( $stored ) ? $stored : array() as $report ) {
			if ( is_array( $report ) && isset( $report['id'], $report['text'] ) && is_string( $report['id'] ) && is_string( $report['text'] ) ) {
				$reports[] = array(
					'id'       => $report['id'],
					'time'     => (string) ( $report['time'] ?? '' ),
					'user'     => (int) ( $report['user'] ?? 0 ),
					'subject'  => (string) ( $report['subject'] ?? '' ),
					'to'       => (string) ( $report['to'] ?? '' ),
					'reply_to' => (string) ( $report['reply_to'] ?? '' ),
					'text'     => $report['text'],
					'sent'     => ! empty( $report['sent'] ),
				);
			}
		}
		return $reports;
	}

	/**
	 * One report.
	 *
	 * @param string $id Report id.
	 * @return array{id: string, time: string, user: int, subject: string, to: string, reply_to: string, text: string, sent: bool}|null
	 */
	public function get( string $id ): ?array {
		foreach ( $this->all() as $report ) {
			if ( $id === $report['id'] ) {
				return $report;
			}
		}
		return null;
	}

	/**
	 * Keep a report, dropping the oldest past self::KEEP.
	 *
	 * @param string $subject  The email's subject.
	 * @param string $to       Where it went.
	 * @param string $reply_to The reply address, or ''.
	 * @param string $text     The email's text.
	 * @param bool   $sent     Whether the site's email accepted it.
	 * @param int    $user     Who sent it.
	 * @return string The report's id.
	 */
	public function add( string $subject, string $to, string $reply_to, string $text, bool $sent, int $user ): string {
		$id      = strtolower( wp_generate_password( 12, false, false ) );
		$reports = $this->all();
		array_unshift(
			$reports,
			array(
				'id'       => $id,
				'time'     => gmdate( 'Y-m-d H:i:s' ),
				'user'     => $user,
				'subject'  => $subject,
				'to'       => $to,
				'reply_to' => $reply_to,
				'text'     => $text,
				'sent'     => $sent,
			)
		);
		$this->save( array_slice( $reports, 0, self::KEEP ) );
		return $id;
	}

	/**
	 * Record that a report was sent again, and whether the email went.
	 *
	 * @param string $id   Report id.
	 * @param bool   $sent Whether it went this time.
	 * @return void
	 */
	public function mark( string $id, bool $sent ): void {
		$reports = $this->all();
		foreach ( $reports as $i => $report ) {
			if ( $id === $report['id'] ) {
				$reports[ $i ]['sent'] = $report['sent'] || $sent;
				$reports[ $i ]['time'] = $sent ? gmdate( 'Y-m-d H:i:s' ) : $report['time'];
			}
		}
		$this->save( $reports );
	}

	/**
	 * Delete a report from the site (not from the inbox it went to).
	 *
	 * @param string $id Report id.
	 * @return bool Whether there was one.
	 */
	public function delete( string $id ): bool {
		$reports = $this->all();
		$kept    = array_values(
			array_filter(
				$reports,
				static function ( array $report ) use ( $id ): bool {
					return $id !== $report['id'];
				}
			)
		);
		if ( count( $kept ) === count( $reports ) ) {
			return false;
		}
		$this->save( $kept );
		return true;
	}

	/**
	 * Store the reports.
	 *
	 * @param list<array<string, mixed>> $reports Reports.
	 * @return void
	 */
	private function save( array $reports ): void {
		update_option( self::OPTION, $reports, false );
	}
}
