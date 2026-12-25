<?php
/**
 * "About" screen.
 *
 * @package Accessus
 */

namespace Accessus\Admin;

use Accessus\Capabilities;
use Accessus\Contracts\Registrable;

/**
 * Help > About: what the plugin is, its version, who makes it and how to
 * reach them, and the parts it's built with. Server-rendered, no JavaScript,
 * nothing loaded from elsewhere. Add-ons add rows with `accessus_about_rows`
 * (Accessus Pro: its version and licence).
 */
final class AboutScreen implements Registrable {

	/** Menu slug. */
	public const PAGE = 'accessus-about';

	/**
	 * Hook the menu.
	 *
	 * @return void
	 */
	public function register(): void {
		// After Report a problem.
		add_action( 'admin_menu', array( $this, 'add_page' ), 31 );
	}

	/**
	 * Add the page under Accessibility (shown as a tab of Help).
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_submenu_page( DashboardScreen::PAGE, __( 'About Accessus', 'accessus' ), __( 'About', 'accessus' ), Capabilities::VIEW_REPORTS, self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * The rows of the "This site" list.
	 *
	 * @return array<string, string> Label => value (plain text).
	 */
	public static function rows(): array {
		$rows = array(
			__( 'Accessus version', 'accessus' ) => defined( 'ACCESSUS_VERSION' ) ? (string) ACCESSUS_VERSION : '',
			__( 'WordPress', 'accessus' )        => (string) get_bloginfo( 'version' ),
			__( 'PHP', 'accessus' )              => PHP_VERSION,
		);
		/**
		 * Rows of Help > About's "This site" list, for add-ons (Accessus Pro:
		 * its version and licence).
		 *
		 * @param mixed $rows Label => value (plain text), as an array.
		 */
		$added = apply_filters( 'accessus_about_rows', array() );
		foreach ( is_array( $added ) ? $added : array() as $label => $value ) {
			if ( is_string( $label ) && '' !== $label && is_scalar( $value ) && ! isset( $rows[ $label ] ) ) {
				$rows[ $label ] = (string) $value;
			}
		}
		return $rows;
	}

	/**
	 * Print the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! Capabilities::can( Capabilities::VIEW_REPORTS ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view accessibility reports.', 'accessus' ), 403 );
		}
		?>
		<div class="wrap" id="accessus-about-screen">
			<?php Navigation::title( __( 'About Accessus', 'accessus' ) ); ?>
			<div class="accessus-about">
				<section class="accessus-about__intro" aria-labelledby="accessus-about-name">
					<span class="accessus-about__logo"><?php echo Logo::svg( 'accessus-about__mark', 96 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup, its class escaped. ?></span>
					<div>
						<h2 id="accessus-about-name"><?php echo esc_html( 'Accessus' ); ?></h2>
						<p class="accessus-about__tagline"><?php esc_html_e( 'European Accessibility Act & WCAG Toolkit', 'accessus' ); ?></p>
						<p><?php esc_html_e( 'Accessus checks your site for accessibility problems, explains each one in plain words, helps you fix them, and gives you the accessibility statement the European Accessibility Act asks for. Everything runs on your own site: nothing is sent anywhere unless you send a problem report.', 'accessus' ); ?></p>
					</div>
				</section>

				<section class="accessus-about__card" aria-labelledby="accessus-about-start">
					<h2 id="accessus-about-start"><?php esc_html_e( 'Where to start', 'accessus' ); ?></h2>
					<ol class="accessus-about__steps">
						<li>
							<?php if ( Capabilities::can( Capabilities::RUN_SCANS ) ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . ScanScreen::PAGE ) ); ?>"><?php esc_html_e( 'Scan your site', 'accessus' ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'Scan your site', 'accessus' ); ?>
							<?php endif; ?>
							<span><?php esc_html_e( 'Accessus checks your posts and pages for problems.', 'accessus' ); ?></span>
						</li>
						<li>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . IssuesScreen::PAGE ) ); ?>"><?php esc_html_e( 'Work through the issues', 'accessus' ); ?></a>
							<span><?php esc_html_e( 'The most serious first, each with what it means and how to fix it.', 'accessus' ); ?></span>
						</li>
						<li>
							<?php if ( Capabilities::can( Capabilities::MANAGE_FIXES ) ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . FixesScreen::PAGE ) ); ?>"><?php esc_html_e( 'Turn on the fixes', 'accessus' ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'Turn on the fixes', 'accessus' ); ?>
							<?php endif; ?>
							<span><?php esc_html_e( 'Each fix is off until you turn it on, and says which problems it solves.', 'accessus' ); ?></span>
						</li>
						<li>
							<?php if ( Capabilities::can( Capabilities::MANAGE_STATEMENT ) ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . EaaScreen::PAGE ) ); ?>"><?php esc_html_e( 'Publish your statement', 'accessus' ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'Publish your statement', 'accessus' ); ?>
							<?php endif; ?>
							<span><?php esc_html_e( 'The EAA Center asks a few questions and writes it from your answers.', 'accessus' ); ?></span>
						</li>
					</ol>
				</section>

				<section class="accessus-about__card" aria-labelledby="accessus-about-site">
					<h2 id="accessus-about-site"><?php esc_html_e( 'This site', 'accessus' ); ?></h2>
					<dl class="accessus-about__rows">
						<?php foreach ( self::rows() as $label => $value ) : ?>
							<dt><?php echo esc_html( $label ); ?></dt>
							<dd><?php echo esc_html( '' !== $value ? $value : '–' ); ?></dd>
						<?php endforeach; ?>
					</dl>
				</section>

				<?php if ( Design::credit() ) : ?>
				<section class="accessus-about__card" aria-labelledby="accessus-about-contact">
					<h2 id="accessus-about-contact"><?php esc_html_e( 'Who makes it', 'accessus' ); ?></h2>
					<p><?php esc_html_e( 'Accessus is made by theDeveloper.pt.', 'accessus' ); ?></p>
					<dl class="accessus-about__rows">
						<dt><?php esc_html_e( 'Website', 'accessus' ); ?></dt>
						<dd><a href="<?php echo esc_url( Design::CREDIT_URL ); ?>"><?php esc_html_e( 'Visit theDeveloper.pt', 'accessus' ); ?></a></dd>
						<dt><?php esc_html_e( 'Email', 'accessus' ); ?></dt>
						<dd><a href="<?php echo esc_url( 'mailto:' . SupportScreen::recipient() ); ?>"><?php echo esc_html( SupportScreen::recipient() ); ?></a></dd>
					</dl>
					<?php if ( Capabilities::can( Capabilities::MANAGE_SETTINGS ) ) : ?>
						<p><a class="button" href="<?php echo esc_url( SupportScreen::url() ); ?>"><?php esc_html_e( 'Report a problem', 'accessus' ); ?></a></p>
					<?php endif; ?>
				</section>
				<?php endif; ?>

				<section class="accessus-about__card" aria-labelledby="accessus-about-credits">
					<h2 id="accessus-about-credits"><?php esc_html_e( 'Built with', 'accessus' ); ?></h2>
					<ul class="accessus-about__credits">
						<li>
							<?php
							printf(
								/* translators: 1: link to axe-core, 2: licence name. */
								esc_html__( '%1$s by Deque Systems (%2$s), which runs the checks in your browser.', 'accessus' ),
								'<a href="https://github.com/dequelabs/axe-core">axe-core</a>',
								esc_html( 'Mozilla Public License 2.0' )
							);
							?>
						</li>
						<li><?php esc_html_e( 'Accessus is free software, under the GNU General Public License, version 2 or later.', 'accessus' ); ?></li>
					</ul>
				</section>
			</div>
		</div>
		<?php
	}
}
