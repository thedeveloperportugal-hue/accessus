/**
 * Which URL the editor scans for the post being edited.
 */

/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import type { ScanTarget } from './controller';

/** Saved post attributes (core/editor getCurrentPostAttribute()). */
export interface SavedPost {
	status: string;
	link: string;
	password: string;
}

/** Statuses scanned through their preview URL (Scan\PreviewAccess::STATUSES). */
export const PREVIEW_STATUSES = [ 'draft', 'pending' ];

/**
 * A draft's preview URL, as get_preview_post_link() builds it: its link
 * ("?p=12", "?page_id=7") with preview=true.
 *
 * @param link Draft link.
 * @return Preview URL, or "" when the link isn't a draft link.
 */
export function previewUrl( link: string ): string {
	let url: URL;
	try {
		url = new URL( link );
	} catch {
		return '';
	}
	if (
		! url.searchParams.has( 'p' ) &&
		! url.searchParams.has( 'page_id' )
	) {
		return '';
	}
	url.searchParams.set( 'preview', 'true' );
	return url.toString();
}

/**
 * The URL to scan, as a logged-out visitor sees it: the permalink of a
 * published post, or the preview of a draft or pending post (M1-10), which only
 * the scan's token can open.
 *
 * @param post Saved post.
 * @return Target.
 */
export function targetFor( post: SavedPost ): ScanTarget {
	if ( post.password ) {
		return {
			reason: __(
				'Password-protected posts can’t be scanned: visitors see only the password form.',
				'accessus'
			),
		};
	}
	if ( post.status === 'publish' && post.link ) {
		return { url: post.link, preview: false };
	}
	if ( PREVIEW_STATUSES.includes( post.status ) ) {
		const url = previewUrl( post.link );
		if ( url ) {
			return { url, preview: true };
		}
	}
	switch ( post.status ) {
		case 'future':
			return {
				reason: __(
					'Scheduled posts are scanned when they’re published.',
					'accessus'
				),
			};
		case 'private':
			return {
				reason: __(
					'Private posts can’t be scanned: only logged-in users can see them.',
					'accessus'
				),
			};
		default:
			return {
				reason: __( 'Save the draft to scan it.', 'accessus' ),
			};
	}
}
