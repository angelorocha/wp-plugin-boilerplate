import js from '@eslint/js';
import globals from 'globals';
import { readFileSync } from 'node:fs';
import { relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('.', import.meta.url));
const config = JSON.parse(readFileSync(resolve(root, 'config.json'), 'utf8'));
const glob = (directory) => `${relative(root, resolve(root, directory)).replace(/\\/g, '/')}/**`;
const sources = [config.adminJSOrigin, config.publicJSOrigin].map((directory) => `${glob(directory)}/*.js`);

export default [
	{
		ignores: ['**/node_modules/**', '**/vendor/**', '**/*.min.js', '.build/**', ...[config.adminJSDestination, config.publicJSDestination].map(glob)],
	},
	{
		files: sources,
		languageOptions: {
			ecmaVersion: 'latest',
			sourceType: 'script',
			globals: {
				...globals.browser,
				...globals.jquery,
				$: 'readonly',
				jQuery: 'readonly',
				global_params: 'readonly',
				plugin_name_global_params: 'readonly',
				wp: 'readonly',
				ajaxurl: 'readonly',
				wpApiSettings: 'readonly',
				pagenow: 'readonly',
				typenow: 'readonly',
				adminpage: 'readonly',
				isRtl: 'readonly',
				tinymce: 'readonly',
				tinyMCE: 'readonly',
				QTags: 'readonly',
			},
		},
		rules: {
			...js.configs.recommended.rules,
			'no-unused-vars': ['warn', { args: 'none' }],
			'prefer-const': 'warn',
		},
	},
	{
		files: ['gulpfile.js', 'eslint.config.js', 'stylelint.config.js', 'tasks/**/*.js'],
		languageOptions: { ecmaVersion: 'latest', sourceType: 'module', globals: globals.nodeBuiltin },
		rules: js.configs.recommended.rules,
	},
];
