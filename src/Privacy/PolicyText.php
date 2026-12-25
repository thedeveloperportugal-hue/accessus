<?php
/**
 * Suggested text for the site's privacy policy.
 *
 * @package Accessus
 */

namespace Accessus\Privacy;

use Accessus\Contracts\Registrable;

/**
 * Offers site owners text for their privacy policy under Settings > Privacy
 * (M2-24), saying what the plugin keeps, including feedback requests (M3-09),
 * and that nothing leaves the site.
 */
final class PolicyText implements Registrable {

	/**
	 * Offer the text in the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add' ) );
	}

	/**
	 * On admin_init: add the text.
	 *
	 * @return void
	 */
	public function add(): void {
		wp_add_privacy_policy_content( __( 'Accessus', 'accessus' ), wp_kses_post( wpautop( self::text() ) ) );
	}

	/**
	 * The suggested text.
	 *
	 * @return string
	 */
	public static function text(): string {
		return implode(
			"\n\n",
			array(
				__( 'This site uses Accessus to check its pages for accessibility problems and fix some of them. Visitors aren’t tracked: the plugin sets no cookies, loads nothing from other sites, and keeps nothing about visits, apart from the feedback form below.', 'accessus' ),
				__( 'When a page is scanned, the plugin stores its address and short pieces of its code, which can include what’s on the page, such as a name in a comment. People who manage the site can see these results. They’re kept until they’re replaced by a newer scan or the plugin’s data is deleted.', 'accessus' ),
				__( 'When someone who manages the site checks a page’s speed, the plugin stores the page’s address and how fast it loaded. Nothing about visitors is kept.', 'accessus' ),
				__( 'For people who manage the site, the plugin stores which user dismissed an issue or reported a false result, with any note they wrote.', 'accessus' ),
				__( 'If you send a request through the accessibility feedback form, the site stores what you send: your name if you give it, how to contact you, the page you were on, your message and the format you asked for. The people who handle these requests see them. If you gave an email address, you get an acknowledgement by email. Requests are deleted after the time set by the site, 24 months unless it was changed. You can ask for a copy of your requests, or for them to be erased, using that email address.', 'accessus' ),
				__( 'To stop the form from being misused, the site keeps a scrambled form of your IP address for one day, which can’t be turned back into the address. Nothing else about the visit is kept.', 'accessus' ),
				__( 'The plugin doesn’t send any of this to anyone else. The acknowledgements are sent by this site’s own email setup.', 'accessus' ),
				__( 'The one exception: someone who manages the site may send a problem report to the plugin’s makers, theDeveloper.pt. It holds what they write, their reply address, and only the details they choose to add (the site’s address, its software and plugins, the plugin’s settings, and counts of the issue types found). It never holds feedback requests or anything about visitors. A copy of the last 30 reports stays on this site, for the people who manage it, until they delete it.', 'accessus' ),
			)
		);
	}
}
