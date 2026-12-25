<?php
/**
 * What a problem report sends.
 *
 * @package Accessus
 */

namespace Accessus\Support;

use Accessus\Fixes\Settings as FixSettings;
use Accessus\Jobs\Scheduler;
use Accessus\Options;
use Accessus\Rules\RuleRegistry;
use Accessus\Settings\GeneralSettings;

/**
 * A problem report from the site's owner to the plugin's makers
 * (Admin\SupportScreen): their message, and the parts they choose to add.
 *
 * - **What the site runs** (site): WordPress, the theme, the server and the
 *   sender's browser. Collected here, field by field, rather than from core's
 *   Site Health info, which contacts wordpress.org while it's built: nothing
 *   is fetched from anywhere.
 * - **Plugins** (plugins): every plugin with its version and whether it's
 *   active, must-use plugins and drop-ins.
 * - **Accessus** (accessus): the plugin's version, its settings, the last scan,
 *   the background jobs and any database error. No email address is included.
 * - **Issues** (issues): the issue types found, with their counts, and the
 *   types people marked as false positives. Never page content.
 *
 * Every part is shown in full before sending, exactly as it will be sent.
 */
final class ProblemReport {

	/** The parts a report can include, in order. */
	public const PARTS = array( 'site', 'plugins', 'accessus', 'issues' );

	/** Kinds of report. */
	public const TYPES = array( 'bug', 'false_positive', 'missed', 'fix', 'suggestion', 'other' );

	/** Longest message field, in characters. */
	public const MAX_TEXT = 5000;

	/** Issue types listed. */
	public const TOP = 20;

	/**
	 * The dashboard summary (Dashboard\Summary::get()).
	 *
	 * @var callable(): array<string, mixed>
	 */
	private $summary;

	/**
	 * False-positive rates per rule (Dogfood\Reports::rates()).
	 *
	 * @var callable(): array<int, array<string, mixed>>
	 */
	private $rates;

	/**
	 * The site's setup, by section.
	 *
	 * @var callable(): array<string, array<string, string>>
	 */
	private $environment;

	/**
	 * Plugins, must-use plugins and drop-ins.
	 *
	 * @var callable(): array<string, array<int, string>>
	 */
	private $plugins;

	/**
	 * The plugin's own state, by section.
	 *
	 * @var callable(): array<string, array<string, string>>
	 */
	private $state;

	/**
	 * Constructor.
	 *
	 * @param callable      $summary     The dashboard summary.
	 * @param callable      $rates       False-positive rates per rule.
	 * @param callable|null $environment The site's setup; defaults to this site's.
	 * @param callable|null $plugins     The plugin lists; defaults to this site's.
	 * @param callable|null $state       The plugin's settings and jobs; defaults to this site's.
	 */
	public function __construct( callable $summary, callable $rates, ?callable $environment = null, ?callable $plugins = null, ?callable $state = null ) {
		$this->summary     = $summary;
		$this->rates       = $rates;
		$this->environment = $environment ?? array( self::class, 'site_environment' );
		$this->plugins     = $plugins ?? array( self::class, 'site_plugins' );
		$this->state       = $state ?? array( self::class, 'plugin_state' );
	}

	/**
	 * Each part's title, for the form.
	 *
	 * @return array<string, string>
	 */
	public static function titles(): array {
		return array(
			'site'     => __( 'WordPress, theme, server and browser', 'accessus' ),
			'plugins'  => __( 'Plugins, with their versions', 'accessus' ),
			'accessus' => __( 'Accessus: settings, last scan and background jobs', 'accessus' ),
			'issues'   => __( 'Issue types found, with their counts', 'accessus' ),
		);
	}

	/**
	 * Each kind of report's label.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		return array(
			'bug'            => __( 'Something doesn’t work', 'accessus' ),
			'false_positive' => __( 'An issue that isn’t a problem (false positive)', 'accessus' ),
			'missed'         => __( 'A problem it didn’t find', 'accessus' ),
			'fix'            => __( 'A fix changed something it shouldn’t', 'accessus' ),
			'suggestion'     => __( 'A suggestion', 'accessus' ),
			'other'          => __( 'Something else', 'accessus' ),
		);
	}

	/**
	 * A part as text, exactly as it's sent.
	 *
	 * @param string $id Part.
	 * @return string Text, or '' for an unknown part.
	 */
	public function part( string $id ): string {
		switch ( $id ) {
			case 'site':
				return self::sections( (array) call_user_func( $this->environment ) );
			case 'plugins':
				return self::lists( (array) call_user_func( $this->plugins ) );
			case 'accessus':
				return $this->accessus();
			case 'issues':
				return $this->issues();
		}
		return '';
	}

	/**
	 * The message's fields, cleaned: the kind, a summary line, the details,
	 * the steps, the page and the address to reply to.
	 *
	 * @param array<string, mixed> $input Submitted fields.
	 * @return array{type: string, summary: string, details: string, steps: string, page: string, contact: string}
	 */
	public static function message( array $input ): array {
		$type    = (string) ( $input['type'] ?? '' );
		$text    = static function ( string $key ) use ( $input ): string {
			return mb_substr( trim( sanitize_textarea_field( (string) ( $input[ $key ] ?? '' ) ) ), 0, self::MAX_TEXT );
		};
		$contact = sanitize_email( (string) ( $input['contact'] ?? '' ) );
		return array(
			'type'    => in_array( $type, self::TYPES, true ) ? $type : 'other',
			'summary' => mb_substr( trim( sanitize_text_field( (string) ( $input['summary'] ?? '' ) ) ), 0, 200 ),
			'details' => $text( 'details' ),
			'steps'   => $text( 'steps' ),
			'page'    => esc_url_raw( trim( (string) ( $input['page'] ?? '' ) ), array( 'http', 'https' ) ),
			'contact' => is_email( $contact ) ? $contact : '',
		);
	}

	/**
	 * The whole report as text: the message, then each part chosen.
	 *
	 * @param array{type: string, summary: string, details: string, steps: string, page: string, contact: string} $message Message.
	 * @param string[]                                                                                            $parts   Parts to include.
	 * @return string
	 */
	public function text( array $message, array $parts ): string {
		$types = self::types();
		$lines = array(
			'Accessus problem report',
			'',
			'Type: ' . ( $types[ $message['type'] ] ?? $message['type'] ),
			'Summary: ' . $message['summary'],
			'Page: ' . ( '' !== $message['page'] ? $message['page'] : '-' ),
			'Reply to: ' . ( '' !== $message['contact'] ? $message['contact'] : '- (no reply wanted)' ),
			'Site: ' . home_url( '/' ),
			'Sent: ' . gmdate( 'Y-m-d H:i' ) . ' UTC',
			'',
			self::heading( 'What happened' ),
			'' !== $message['details'] ? $message['details'] : '-',
		);
		if ( '' !== $message['steps'] ) {
			$lines[] = '';
			$lines[] = self::heading( 'How to see it' );
			$lines[] = $message['steps'];
		}
		$titles = self::titles();
		foreach ( self::PARTS as $id ) {
			if ( in_array( $id, $parts, true ) ) {
				$lines[] = '';
				$lines[] = '== ' . $titles[ $id ] . ' ==';
				$lines[] = $this->part( $id );
			}
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * The email's subject.
	 *
	 * @param array{type: string, summary: string} $message Message.
	 * @return string
	 */
	public static function subject( array $message ): string {
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return sprintf( '[Accessus problem report] %1$s (%2$s, %3$s)', $message['summary'], $message['type'], $host );
	}

	/**
	 * The plugin's own part: its state, the summary and the jobs.
	 *
	 * @return string
	 */
	private function accessus(): string {
		$sections = (array) call_user_func( $this->state );
		$summary  = (array) call_user_func( $this->summary );
		foreach ( array(
			'Counts'    => $summary['totals'] ?? array(),
			'Last scan' => $summary['last_scan'] ?? array(),
		) as $title => $values ) {
			$sections[ $title ] = self::flatten( is_array( $values ) ? $values : array() );
		}
		/**
		 * Filters the Accessus part of a problem report: sections of
		 * name => value lines, by title. Add-ons add their own (Accessus Pro:
		 * the background checks), with nothing personal in them.
		 *
		 * @param array<string, array<string, string>> $sections Sections.
		 */
		$sections = (array) apply_filters( 'accessus_problem_report', $sections );
		return self::sections( $sections );
	}

	/**
	 * The issues part: the types found and the ones marked as false positives.
	 *
	 * @return string
	 */
	private function issues(): string {
		$summary = (array) call_user_func( $this->summary );
		$top     = array();
		foreach ( array_slice( (array) ( $summary['top'] ?? array() ), 0, self::TOP ) as $row ) {
			$id    = (string) ( $row['rule_id'] ?? '' );
			$top[] = sprintf( '%1$s (%2$s): %3$d issues on %4$d pages, severity %5$d', self::rule_title( $id ), $id, (int) ( $row['issues'] ?? 0 ), (int) ( $row['pages'] ?? 0 ), (int) ( $row['severity'] ?? 0 ) );
		}
		$flagged = array();
		foreach ( (array) call_user_func( $this->rates ) as $row ) {
			if ( (int) ( $row['flagged'] ?? 0 ) > 0 ) {
				$id        = (string) ( $row['rule_id'] ?? '' );
				$flagged[] = sprintf( '%1$s (%2$s): %3$d of %4$d marked as false positives', self::rule_title( $id ), $id, (int) $row['flagged'], (int) ( $row['issues'] ?? 0 ) );
			}
		}
		return self::lists(
			array(
				'Most common issue types'   => $top,
				'Marked as false positives' => $flagged,
			)
		);
	}

	/**
	 * A rule's title, or its id.
	 *
	 * @param string $id Rule.
	 * @return string
	 */
	private static function rule_title( string $id ): string {
		$rule = RuleRegistry::get( $id );
		return is_array( $rule ) && isset( $rule['copy']['title'] ) ? (string) $rule['copy']['title'] : $id;
	}

	/**
	 * This site's setup: WordPress, the theme, the server and the browser.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function site_environment(): array {
		global $wp_version, $wpdb;
		$theme  = wp_get_theme();
		$parent = $theme->parent();
		// Core's checks can return null (wp_is_block_theme() before themes load).
		$yes        = static function ( $value ): string {
			return $value ? 'yes' : 'no';
		};
		$ini        = static function ( string $key ): string {
			$value = ini_get( $key );
			return false === $value || '' === $value ? '-' : (string) $value;
		};
		$extensions = array();
		foreach ( array( 'curl', 'dom', 'mbstring', 'intl', 'zlib', 'openssl', 'xml', 'gd', 'imagick', 'zip' ) as $extension ) {
			$extensions[] = $extension . ( extension_loaded( $extension ) ? '' : ' (missing)' );
		}
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['SERVER_SOFTWARE'] ) ) : '-';
		$agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '-';
		return array(
			'WordPress' => array(
				'Version'                 => (string) $wp_version,
				'Multisite'               => $yes( is_multisite() ),
				'Language'                => get_locale(),
				'Time zone'               => wp_timezone_string(),
				'Permalinks'              => (string) get_option( 'permalink_structure' ) !== '' ? (string) get_option( 'permalink_structure' ) : 'plain',
				'HTTPS'                   => $yes( wp_is_using_https() ),
				'Environment type'        => wp_get_environment_type(),
				'WP_DEBUG'                => $yes( defined( 'WP_DEBUG' ) && WP_DEBUG ),
				'SCRIPT_DEBUG'            => $yes( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ),
				'WP-Cron'                 => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'disabled (server cron)' : 'on page requests',
				'Memory limit'            => defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : '-',
				'Persistent object cache' => $yes( wp_using_ext_object_cache() ),
			),
			'Theme'     => array(
				'Name'        => (string) $theme->get( 'Name' ),
				'Version'     => (string) $theme->get( 'Version' ),
				'Parent'      => $parent ? $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) : '-',
				'Block theme' => $yes( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ),
			),
			'Server'    => array(
				'PHP'                 => PHP_VERSION . ' (' . PHP_SAPI . ')',
				'Web server'          => '' !== $server ? $server : '-',
				'Operating system'    => PHP_OS_FAMILY,
				'Database'            => is_object( $wpdb ) && method_exists( $wpdb, 'db_server_info' ) ? (string) $wpdb->db_server_info() : '-',
				'Database charset'    => is_object( $wpdb ) ? (string) $wpdb->charset : '-',
				'memory_limit'        => $ini( 'memory_limit' ),
				'max_execution_time'  => $ini( 'max_execution_time' ),
				'upload_max_filesize' => $ini( 'upload_max_filesize' ),
				'post_max_size'       => $ini( 'post_max_size' ),
				'max_input_vars'      => $ini( 'max_input_vars' ),
				'OPcache'             => $yes( function_exists( 'opcache_get_status' ) && (bool) ini_get( 'opcache.enable' ) ),
				'Extensions'          => implode( ', ', $extensions ),
			),
			'Browser'   => array(
				'User agent' => '' !== $agent ? $agent : '-',
			),
		);
	}

	/**
	 * This site's plugins: each with its version and state.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function site_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active  = (array) get_option( 'active_plugins', array() );
		$network = is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array();
		$on      = array();
		$off     = array();
		foreach ( get_plugins() as $file => $data ) {
			$line = trim( $data['Name'] . ' ' . $data['Version'] );
			if ( in_array( $file, $network, true ) ) {
				$on[] = $line . ' (network active)';
			} elseif ( in_array( $file, $active, true ) ) {
				$on[] = $line;
			} else {
				$off[] = $line;
			}
		}
		$mu = array();
		foreach ( get_mu_plugins() as $data ) {
			$mu[] = trim( $data['Name'] . ' ' . $data['Version'] );
		}
		$dropins = array_keys( get_dropins() );
		return array(
			'Active'           => $on,
			'Inactive'         => $off,
			'Must-use plugins' => $mu,
			'Drop-ins'         => array_map( 'strval', $dropins ),
		);
	}

	/**
	 * The plugin's own settings and state, without any email address.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function plugin_state(): array {
		$error   = get_option( Options::MIGRATION_ERROR );
		$failed  = function_exists( 'as_get_scheduled_actions' ) ? count(
			as_get_scheduled_actions(
				array(
					'group'    => Scheduler::GROUP,
					'status'   => 'failed',
					'per_page' => 100,
				),
				'ids'
			)
		) : 0;
		$blocked = get_option( Options::BLOCKED_SCRIPT_HOSTS, array() );
		$fixes   = implode( ', ', ( new FixSettings() )->enabled_ids() );
		$state   = array(
			'Plugin'   => array(
				'Version'          => defined( 'ACCESSUS_VERSION' ) ? (string) ACCESSUS_VERSION : '-',
				'Database version' => (string) get_option( Options::DB_VERSION, '-' ),
				'Installed'        => (int) get_option( Options::INSTALLED_AT, 0 ) > 0 ? gmdate( 'Y-m-d', (int) get_option( Options::INSTALLED_AT, 0 ) ) : '-',
				'Developer tools'  => DevTools::enabled() ? 'on' : 'off',
				'Database error'   => is_array( $error ) ? (string) ( $error['message'] ?? 'yes' ) : 'none',
				'Failed jobs'      => (string) $failed . ( 100 === $failed ? '+' : '' ),
				'Blocked scripts'  => is_array( $blocked ) && $blocked ? implode( ', ', array_map( 'strval', array_keys( $blocked ) ) ) : 'none',
			),
			'Settings' => self::flatten( ( new GeneralSettings() )->get() ),
			'Fixes on' => array(
				'Fixes' => '' !== $fixes ? $fixes : 'none',
			),
		);
		return $state;
	}

	/**
	 * Nested values as "key: value" rows, with dotted keys.
	 *
	 * @param array<mixed> $values Values.
	 * @param string       $prefix Key prefix.
	 * @return array<string, string>
	 */
	public static function flatten( array $values, string $prefix = '' ): array {
		$rows = array();
		foreach ( $values as $key => $value ) {
			$name = '' === $prefix ? (string) $key : $prefix . '.' . $key;
			if ( is_array( $value ) ) {
				$rows += $value ? self::flatten( $value, $name ) : array( $name => '-' );
			} elseif ( is_bool( $value ) ) {
				$rows[ $name ] = $value ? 'yes' : 'no';
			} elseif ( null === $value || '' === $value ) {
				$rows[ $name ] = '-';
			} else {
				$rows[ $name ] = is_scalar( $value ) ? (string) $value : '-';
			}
		}
		return $rows;
	}

	/**
	 * Sections of "label: value" rows as text.
	 *
	 * @param array<string, array<string, string>> $sections Sections.
	 * @return string
	 */
	private static function sections( array $sections ): string {
		$lines = array();
		foreach ( $sections as $title => $rows ) {
			$lines[] = self::heading( (string) $title );
			foreach ( (array) $rows as $label => $value ) {
				$lines[] = $label . ': ' . $value;
			}
			$lines[] = '';
		}
		return rtrim( implode( "\n", $lines ) );
	}

	/**
	 * Lists of lines as text.
	 *
	 * @param array<string, array<int, string>> $lists Lists.
	 * @return string
	 */
	private static function lists( array $lists ): string {
		$lines = array();
		foreach ( $lists as $title => $items ) {
			$lines[] = self::heading( $title . ' (' . count( (array) $items ) . ')' );
			foreach ( (array) $items as $item ) {
				$lines[] = '- ' . $item;
			}
			if ( ! $items ) {
				$lines[] = '- none';
			}
			$lines[] = '';
		}
		return rtrim( implode( "\n", $lines ) );
	}

	/**
	 * A heading line.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function heading( string $text ): string {
		return $text . "\n" . str_repeat( '-', max( 3, mb_strlen( $text ) ) );
	}
}
