<?php
/**
 * Plugin capabilities.
 *
 * @package Accessus
 */

namespace Accessus;

/**
 * Defines the plugin's capabilities and grants them to roles.
 *
 * Grants are versioned: each capability records the version it was added in,
 * and a site only receives capabilities added after its stored
 * Options::CAPS_VERSION. A capability an owner removed from a role is therefore
 * never re-granted by a plugin update.
 *
 * Accessus is for administrators: a plugin capability counts only for users
 * with one of the roles of `accessus_capability_roles` (administrators by
 * default; null for every role). Giving them to other roles, with a matrix
 * of roles and capabilities, is Accessus Pro's (spec 06, PRO-30); without
 * it, what other roles were given stays stored and isn't used.
 */
final class Capabilities {

	public const VIEW_REPORTS     = 'accessus_view_reports';
	public const RUN_SCANS        = 'accessus_run_scans';
	public const DISMISS_OWN      = 'accessus_dismiss_own';
	public const DISMISS_ANY      = 'accessus_dismiss_any';
	public const DISMISS_SITEWIDE = 'accessus_dismiss_sitewide';
	public const MANAGE_FIXES     = 'accessus_manage_fixes';
	public const MANAGE_STATEMENT = 'accessus_manage_statement';
	public const MANAGE_FEEDBACK  = 'accessus_manage_feedback';
	public const MANAGE_SETTINGS  = 'accessus_manage_settings';

	/** Highest grant version in ADDED_IN. */
	public const VERSION = 1;

	/** Roles that receive every capability by default. */
	public const DEFAULT_ROLES = array( 'administrator' );

	/** What a role can't lose, so no one can lock themselves out. */
	private const LOCKED = array(
		'administrator' => array( self::MANAGE_SETTINGS ),
	);

	/**
	 * Capabilities by the grant version that introduced them. Add new
	 * capabilities under a new version number and bump VERSION.
	 */
	private const ADDED_IN = array(
		1 => array(
			self::VIEW_REPORTS,
			self::RUN_SCANS,
			self::DISMISS_OWN,
			self::DISMISS_ANY,
			self::DISMISS_SITEWIDE,
			self::MANAGE_FIXES,
			self::MANAGE_STATEMENT,
			self::MANAGE_FEEDBACK,
			self::MANAGE_SETTINGS,
		),
	);

	/**
	 * Every plugin capability: the plugin's own, then those add-ons register.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_merge( self::core(), array_keys( self::extra() ) );
	}

	/**
	 * The plugin's own capabilities.
	 *
	 * @return string[]
	 */
	public static function core(): array {
		return array_merge( ...array_values( self::ADDED_IN ) );
	}

	/**
	 * Capabilities add-ons register, with their labels for the roles matrix.
	 * A name is lowercase letters, digits and underscores, 3 to 64 of them;
	 * one that's the plugin's own, or not a name, is left out.
	 *
	 * @return array<string, string> Capability => label.
	 */
	public static function extra(): array {
		/**
		 * Capabilities of an add-on (docs/dev/extending.md). They join
		 * Accessus Pro's roles matrix and Capabilities::can(). The add-on grants
		 * them itself, once, with Capabilities::grant().
		 *
		 * @param mixed $capabilities Capability => label, as an array.
		 */
		$registered = apply_filters( 'accessus_register_capabilities', array() );
		$extra      = array();
		$core       = self::core();
		foreach ( is_array( $registered ) ? $registered : array() as $cap => $label ) {
			if ( is_string( $cap ) && preg_match( '/^[a-z][a-z0-9_]{2,63}$/', $cap ) && ! in_array( $cap, $core, true ) && is_string( $label ) ) {
				$extra[ $cap ] = $label;
			}
		}
		return $extra;
	}

	/**
	 * Give capabilities to roles: an add-on's own, when it's activated. Only
	 * known capabilities, and roles that exist.
	 *
	 * @param string[] $caps  Capabilities.
	 * @param string[] $roles Roles; the administrator by default.
	 * @return string[] The capabilities given.
	 */
	public static function grant( array $caps, array $roles = self::DEFAULT_ROLES ): array {
		$known = array_values( array_intersect( array_map( 'strval', $caps ), self::all() ) );
		foreach ( $roles as $name ) {
			$role = get_role( (string) $name );
			if ( null === $role ) {
				continue;
			}
			foreach ( $known as $cap ) {
				$role->add_cap( $cap );
			}
		}
		return $known;
	}

	/**
	 * Grant capabilities added since this site's stored grant version to the default roles.
	 *
	 * Cheap when up to date: one autoloaded option read.
	 *
	 * @return void
	 */
	public static function maybe_grant_defaults(): void {
		$granted = (int) get_option( Options::CAPS_VERSION, 0 );
		if ( $granted >= self::VERSION ) {
			return;
		}

		$new_caps = self::added_after( $granted );

		foreach ( self::DEFAULT_ROLES as $role_name ) {
			$role = get_role( $role_name );
			if ( null === $role ) {
				continue;
			}
			foreach ( $new_caps as $cap ) {
				$role->add_cap( $cap );
			}
		}

		update_option( Options::CAPS_VERSION, self::VERSION, true );
	}

	/**
	 * Capabilities introduced after a grant version.
	 *
	 * @param int $version Grant version a site already has (0 for none).
	 * @return string[]
	 */
	public static function added_after( int $version ): array {
		$caps = array();
		foreach ( self::ADDED_IN as $added_in => $added_caps ) {
			if ( $added_in > $version ) {
				$caps = array_merge( $caps, $added_caps );
			}
		}
		return $caps;
	}

	/**
	 * Remove every plugin capability from every role on the current site.
	 *
	 * @return void
	 */
	public static function remove_from_all_roles(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::all() as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * Each role's plugin capabilities, and those it can't lose.
	 *
	 * @return array<int, array{name: string, label: string, capabilities: string[], locked: string[]}>
	 */
	public static function matrix(): array {
		$matrix = array();
		foreach ( wp_roles()->role_objects as $name => $role ) {
			$matrix[] = array(
				'name'         => (string) $name,
				'label'        => translate_user_role( (string) ( wp_roles()->role_names[ $name ] ?? $name ) ),
				'capabilities' => array_values(
					array_filter(
						self::all(),
						static function ( string $cap ) use ( $role ): bool {
							return $role->has_cap( $cap );
						}
					)
				),
				'locked'       => self::LOCKED[ $name ] ?? array(),
			);
		}
		return $matrix;
	}

	/**
	 * Give roles exactly these plugin capabilities. Nothing changes unless
	 * all of it is valid.
	 *
	 * @param array<string, mixed> $roles Role names to lists of capabilities.
	 * @return true|\WP_Error
	 */
	public static function set_matrix( array $roles ) {
		$wanted = array();
		foreach ( $roles as $name => $capabilities ) {
			$role = get_role( (string) $name );
			if ( null === $role || ! is_array( $capabilities ) ) {
				return new \WP_Error(
					'accessus_rest_invalid_role',
					/* translators: %s: role name. */
					sprintf( __( 'Unknown role: %s', 'accessus' ), (string) $name ),
					array( 'status' => 400 )
				);
			}
			$unknown = array_diff( $capabilities, self::all() );
			if ( $unknown ) {
				return new \WP_Error(
					'accessus_rest_invalid_capability',
					/* translators: %s: capability names. */
					sprintf( __( 'Unknown capability: %s', 'accessus' ), implode( ', ', array_map( 'strval', $unknown ) ) ),
					array( 'status' => 400 )
				);
			}
			if ( array_diff( self::LOCKED[ $name ] ?? array(), $capabilities ) ) {
				return new \WP_Error(
					'accessus_rest_locked_capability',
					__( 'Administrators always keep the capability to manage settings, so no one is locked out.', 'accessus' ),
					array( 'status' => 400 )
				);
			}
			$wanted[ (string) $name ] = array( $role, $capabilities );
		}

		foreach ( $wanted as list( $role, $capabilities ) ) {
			foreach ( self::all() as $cap ) {
				if ( in_array( $cap, $capabilities, true ) ) {
					$role->add_cap( $cap );
				} else {
					$role->remove_cap( $cap );
				}
			}
		}
		return true;
	}

	/**
	 * Whether the current user may choose whose scripts run during scans.
	 *
	 * Those scripts run with the login of whoever scans, so this is the right
	 * to run code as an administrator. accessus_manage_settings can go to any role,
	 * so it takes the WordPress rights it would otherwise work around: to change
	 * the site's options, and to add scripts to it. On a multisite network, site
	 * administrators don't have the second, so they can't reach a super admin.
	 *
	 * @return bool
	 */
	public static function can_trust_script_hosts(): bool {
		return self::can( self::MANAGE_SETTINGS ) && current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	/**
	 * Hook the role scope. Called once, at start.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'user_has_cap', array( self::class, 'scope' ), 10, 4 );
	}

	/**
	 * The roles whose plugin capabilities count.
	 *
	 * @return string[]|null Role names, or null for every role.
	 */
	public static function roles_in_use(): ?array {
		/**
		 * Filters the roles whose plugin capabilities count: administrators
		 * by default; null for every role (Accessus Pro's roles).
		 *
		 * @param string[]|null $roles Role names, or null.
		 */
		$roles = apply_filters( 'accessus_capability_roles', self::DEFAULT_ROLES );
		return null === $roles ? null : array_map( 'strval', (array) $roles );
	}

	/**
	 * On user_has_cap: a user without one of the roles in use doesn't have
	 * the plugin's capabilities, whatever their role was given.
	 *
	 * @param mixed $allcaps The user's capabilities.
	 * @param mixed $caps    Capabilities asked for.
	 * @param mixed $args    Arguments.
	 * @param mixed $user    The user.
	 * @return mixed
	 */
	public static function scope( $allcaps, $caps = array(), $args = array(), $user = null ) {
		if ( ! is_array( $allcaps ) || ! $user instanceof \WP_User ) {
			return $allcaps;
		}
		$roles = self::roles_in_use();
		if ( null === $roles || array_intersect( $roles, (array) $user->roles ) ) {
			return $allcaps;
		}
		foreach ( self::all() as $cap ) {
			unset( $allcaps[ $cap ] );
		}
		return $allcaps;
	}

	/**
	 * Whether a user has a plugin capability.
	 *
	 * @param string   $cap     One of the class constants.
	 * @param int|null $user_id User ID, or null for the current user.
	 * @return bool False for unknown capabilities, so a typo never grants access.
	 */
	public static function can( string $cap, ?int $user_id = null ): bool {
		if ( ! in_array( $cap, self::all(), true ) ) {
			_doing_it_wrong(
				__METHOD__,
				/* translators: %s: capability name. */
				esc_html( sprintf( __( 'Unknown capability "%s".', 'accessus' ), $cap ) ),
				'1.0.0'
			);
			return false;
		}

		if ( null === $user_id ) {
			return current_user_can( $cap );
		}

		return user_can( $user_id, $cap );
	}
}
