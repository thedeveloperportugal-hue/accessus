/**
 * Build config: the default `@wordpress/scripts` config with our named entry points.
 *
 * Each entry builds to build/<name>.js plus build/<name>.asset.php (dependencies
 * and version for wp_register_script) and build/<name>.css when it imports styles.
 * The entry list lives in tools/entries.json; src/Assets.php must list the same names.
 * An entry's source is src/js/<name>/index.ts, or index.js.
 */

/**
 * External dependencies
 */
const fs = require( 'fs' );
const path = require( 'path' );

/**
 * WordPress dependencies
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

/**
 * Internal dependencies
 */
const entries = require( './tools/entries.json' );

const entryFile = ( name ) => {
	const ts = path.resolve( __dirname, 'src/js', name, 'index.ts' );
	return fs.existsSync( ts )
		? ts
		: path.resolve( __dirname, 'src/js', name, 'index.js' );
};

module.exports = {
	...defaultConfig,
	entry: Object.fromEntries(
		entries.map( ( name ) => [ name, entryFile( name ) ] )
	),
};
