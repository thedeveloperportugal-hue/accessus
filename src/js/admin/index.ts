/**
 * Admin screens. For now only the "Scan a URL" developer screen (M0-12); the
 * dashboard, issues list and settings follow in M1.
 */

/**
 * Internal dependencies
 */
import registerEntry from '../shared/register-entry';
import { bootHarness } from './scan-harness';

registerEntry( 'admin' );
bootHarness( window );
