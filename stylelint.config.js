export default {
	extends: ['stylelint-config-recommended-scss'],
	ignoreFiles: ['**/node_modules/**', '**/vendor/**', '**/.build/**', '**/*.min.css'],
	rules: {
		// Prefer diagnostics over formatting requirements. EditorConfig owns layout.
		'property-no-unknown': true,
		// Keep consecutive declarations with different values as browser fallbacks.
		'declaration-block-no-duplicate-properties': [true, { ignore: ['consecutive-duplicates-with-different-values'] }],
	},
};
