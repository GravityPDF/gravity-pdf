const jest = require('eslint-plugin-jest');
const wordpress = require('@wordpress/eslint-plugin');

module.exports = [
	{
		ignores: [
			'**/.cache/**',
			'**/build/**',
			'**/node_modules/**',
			'**/vendor/**',
		],
	},

	// ESLint only looks for .js, .mjs and .cjs by itself
	{ files: ['**/*.ts'] },

	...wordpress.configs.recommended,
	jest.configs['flat/recommended'],

	{
		languageOptions: {
			globals: {
				GFPDF: 'readonly',
				Backbone: 'readonly',
				jQuery: 'readonly',
				gfpdf_migration_multisite_ids: 'readonly',
				gf_vars: 'readonly',
				tinyMCE: 'readonly',
				gform: 'readonly',
				ConditionalLogic: 'readonly',
				GetFirstRuleField: 'readonly',
				ToggleConditionalLogic: 'readonly',
				GetRuleValuesDropDown: 'readonly',
				QTags: 'readonly',
				switchEditors: 'readonly',
				getUserSetting: 'readonly',
				wp: 'readonly',
				gfMergeTagsObj: 'readonly',
				form: 'readonly',
				gform_initialize_tooltips: 'readonly',
				_: 'readonly',
				ClipboardJS: 'readonly',
				JSX: 'readonly', // Only used in JSDoc types
			},
		},
		rules: {
			'no-alert': 'off',
			'jest/no-done-callback': 'off',
			camelcase: 'off',
			'jsdoc/empty-tags': ['off', { tags: ['package'] }],
			'jsdoc/reject-any-type': 'off',
			'jsdoc/reject-function-type': 'off',
		},
		settings: {
			jsdoc: {
				mode: 'closure',
			},
			'import/resolver': {
				node: {
					extensions: ['.js', '.jsx', '.ts', '.tsx'],
				},
				typescript: {},
			},
		},
	},

	{
		// The @typescript-eslint plugin is only registered for TypeScript files
		files: ['**/*.ts'],
		rules: {
			'@typescript-eslint/no-unused-vars': 'off',
		},
	},
];
