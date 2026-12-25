/**
 * The plugin's look on its own admin screens (Admin\Design), and its
 * navigation (Admin\Navigation): the top bar's Menu button, the folded
 * notices of WordPress and other plugins, and two helpers of the
 * server-rendered screens. Loaded from the footer, so the plugin's own
 * notices are marked before WordPress moves the others.
 */

/**
 * Internal dependencies
 */
import registerEntry from '../shared/register-entry';
import { initBar, initHelpers, initTheme } from './bar';
import { foldNotices, keepOwnNotices } from './notices';
import './ui.scss';
import './navigation.scss';

keepOwnNotices();
foldNotices();
initBar();
initTheme();
initHelpers();

registerEntry( 'ui' );
