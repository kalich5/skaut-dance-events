/**
 * ESLint config: the @wordpress/scripts defaults; TypeScript already types every parameter.
 */
const defaults = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...defaults,
	{
		files: [ '**/*.ts', '**/*.tsx' ],
		rules: {
			'jsdoc/require-param': 'off',
		},
	},
];
