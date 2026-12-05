<?php
/** Apply explicit, context-specific identity changes to the reviewed template. */

declare(strict_types=1);

namespace BoilerplateGenerator;

final class FileTransformer {
	private array $tokens;

	public function __construct( private PluginIdentity $identity ) {
		$i = $identity;
		$this->tokens = [
			'BoilerplatePluginName' => $i->namespace,
			'BOILERPLATE_' => $i->constant . '_',
			'boilerplate_' => $i->prefix . '_',
			'boilerplate-nonce' => $i->slug . '-nonce',
			'plugin_name_global_params' => $i->prefix . '_global_params',
			'plugin-name' => $i->slug,
			'plugin-boilerplate' => $i->slug,
			'WPBB_' => $i->constant . '_',
			'wpbb_' => $i->prefix . '_',
			'wpbb-' => $i->slug . '-',
			'wpbb distribution ' => $i->slug . ' distribution ',
			'Boilerplate integration translation probe' => $i->name . ' integration translation probe',
			'boilerplate-' => $i->slug . '-',
			'Boilerplate Code Standards' => $i->name . ' Code Standards',
			'value="boilerplate"' => 'value="' . $i->prefix . '"',
		];
	}

	public static function decode( string $data ): array {
		$value = json_decode( $data, true, 512, JSON_THROW_ON_ERROR );
		if ( ! is_array( $value ) ) { throw new \RuntimeException( 'Expected a JSON object.' ); }
		return $value;
	}

	private static function encode( array $value ): string {
		return json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
	}

	private function text( string $data, array $tokens ): string {
		$map = [];
		foreach ( $tokens as $token ) {
			if ( ! array_key_exists( $token, $this->tokens ) || ! str_contains( $data, $token ) ) {
				throw new \RuntimeException( 'Template identity marker missing or unknown: ' . $token );
			}
			$map[ $token ] = $this->tokens[ $token ];
		}
		return strtr( $data, $map ); // Longest marker wins; replacements are never reprocessed.
	}

	public function transform( string $data, array $rule, string $path, string $source ): string {
		$i = $this->identity;
		switch ( $rule['type'] ) {
			case 'copy': return $data;
			case 'text': return $this->text( $data, $rule['tokens'] );
			case 'phpcs':
				$data = $this->text( $data, $rule['tokens'] );
				// WPCS compares namespace prefixes case-insensitively, but does not remove underscores.
				if ( 0 === strcasecmp( $i->prefix, $i->namespace ) ) { return $data; }
				$pattern = '/^([ \t]*)<element value="' . preg_quote( $i->prefix, '/' ) . '"\/>(\r?\n)/m';
				$data = preg_replace_callback( $pattern, static fn( array $match ): string => $match[0] . $match[1] . '<element value="' . $i->namespace . '"/>' . $match[2], $data, -1, $count );
				if ( 1 !== $count || null === $data ) { throw new \RuntimeException( 'PHPCS global prefix marker missing or ambiguous.' ); }
				return $data;
			case 'composer':
				$json = self::decode( $data );
				$json['name'] = 'local/' . $i->slug;
				$json['description'] = $i->name . ' WordPress plugin.';
				$json['autoload']['psr-4'] = [ $i->namespace . '\\Admin\\' => 'admin/classes/', $i->namespace . '\\Front\\' => 'public/classes/' ];
				unset( $json['scripts']['generate'], $json['scripts']['test:generator'], $json['authors'], $json['support'], $json['funding'] );
				return self::encode( $json );
			case 'npm':
				$json = self::decode( $data );
				$json['name'] = $i->slug;
				$json['description'] = $i->name . ' WordPress plugin.';
				return self::encode( $json );
			case 'npm-lock':
				$json = self::decode( $data );
				$json['name'] = $i->slug;
				$json['packages']['']['name'] = $i->slug;
				return self::encode( $json );
			case 'bootstrap':
				$data = $this->text( $data, [ 'BoilerplatePluginName', 'BOILERPLATE_', 'boilerplate_', 'plugin-name', 'plugin-boilerplate' ] );
				$data = str_replace( [ 'Plugin boilerplate to generate initial plugin structure.', 'Plugin Name: @TODO', 'Description: @TODO' ], [ $i->name . ' plugin bootstrap.', 'Plugin Name: ' . $i->name, 'Description: ' . $i->name . ' WordPress plugin.' ], $data );
				return preg_replace( '/^ \* (?:@copyright|@author|Plugin URI:|Author:|Author URI:|GitHub Plugin URI:)\s*@TODO\r?\n/m', '', $data );
			case 'ci':
				$data = preg_replace( '/^      # BEGIN GENERATOR CHECKS\r?\n.*?^      # END GENERATOR CHECKS\r?\n/ms', '', $data, -1, $count );
				if ( 3 !== $count ) { throw new \RuntimeException( 'Generator CI blocks missing.' ); }
				return $this->text( $data, [ 'WPBB_' ] );
			case 'deploy':
				// Replacing the old inequality with the new slug would block all future authorized deploys.
				$data = str_replace( 'test "$SLUG" != plugin-name', 'test "$SLUG" = ' . $i->slug, $data, $count );
				if ( 1 !== $count ) { throw new \RuntimeException( 'Publication guard missing.' ); }
				return $data;
			case 'funding': return "# Configure funding links for this plugin if appropriate.\n";
			case 'distignore': return $data; // Keep the development-tools exclusion for future local tooling.
			case 'wp-readme': return $this->wpReadme( $data );
			case 'readme': return $this->readme( $data );
			case 'js-map':
				$js = substr( $path, 0, -4 );
				$compiled = file_get_contents( $source . '/' . $js );
				if ( false === $compiled ) { throw new \RuntimeException( 'Missing compiled source: ' . $js ); }
				return SourceMap::rename( $data, $compiled, 'plugin_name_global_params', $i->prefix . '_global_params' );
			default: throw new \RuntimeException( 'Unknown template file rule: ' . $path );
		}
	}

	private function wpReadme( string $data ): string {
		$i = $this->identity;
		// Preserve runtime requirements, GPL terms and the inherited compatibility placeholder.
		$headers = explode( "\n\n", str_replace( "\r\n", "\n", $data ), 2 )[0];
		$headers = preg_replace( '/^=== .* ===$/m', '=== ' . $i->name . ' ===', $headers );
		$headers = preg_replace( '/^Tags: .*$/m', 'Tags: plugin', $headers );
		return $headers . "\n\n{$i->name} WordPress plugin.\n\n== Description ==\n\n{$i->name} is at the initial development stage. Implement and document its actual functionality before publication.\n\n== Installation ==\n\n1. Build the installable ZIP as described in README.md.\n2. Upload it to an isolated WordPress site and activate {$i->name}.\n\n== Development ==\n\nSee README.md for development, testing and build instructions. Before publication, provide the actual public source repository URL, review contributors (the inherited contributor credits the template), and verify the inherited Tested up to value against real WordPress integration results.\n\n== Changelog ==\n\n= 1.0.0 =\n* Initial development structure.\n";
	}

	private function readme( string $data ): string {
		$i = $this->identity;
		$data = str_replace( "\r\n", "\n", $data );
		$data = preg_replace( '/\A# .*?\n## Contents\n/s', '# ' . $i->name . "\n\nDevelopment repository for {$i->name}. The Admin/Public structure, build tools and automated tests are ready for implementing plugin functionality. This is not yet a finished plugin or a publication-ready release.\n\n## Contents\n", $data, -1, $count );
		if ( 1 !== $count ) { throw new \RuntimeException( 'README introduction missing.' ); }
		$data = preg_replace( '/^.*\]\(#create-a-plugin-from-this-boilerplate\).*\n/m', "- [Plugin identity and metadata](#plugin-identity-and-metadata)\n", $data );
		$data = preg_replace( '/^## Create a plugin from this boilerplate\n.*?(?=^## Asset Pipeline)/ms', "## Plugin identity and metadata\n\n- Display name: `{$i->name}`\n- Main file and text domain: `{$i->slug}.php` and `{$i->slug}`\n- PHP namespace: `{$i->namespace}`\n- Composer package: `local/{$i->slug}` (replace the local vendor with your own before publishing)\n- Initial version: `1.0.0`\n\nComplete the actual author, repository URLs, description, contributors, listing artwork and verified compatibility before publication. Implement business logic and the plugin-specific uninstall policy. The inherited contributor credit and GPL license must be reviewed and preserved where applicable.\n\n", $data, -1, $count );
		if ( 1 !== $count ) { throw new \RuntimeException( 'README customization section missing.' ); }
		$data = preg_replace( '/^.*# Generator-only tools.*\n/m', '', $data );
		$data = preg_replace( '/^.*(?:composer test:generator|composer generate|tools\/generator\/|tools\/generate-plugin\.php).*\n/m', '', $data );
		$data = str_replace( [ 'The template uses `plugin-name` as the text domain and slug placeholder consistently; replace these when deriving a plugin.', 'The integration checks use the generic boilerplate identity and contracts; adapt them alongside the identity when deriving a plugin.', 'The boilerplate\'s', 'the boilerplate\'s', 'Do not enable it for the generic boilerplate. For a derived plugin with', 'The template rejects a generic or mismatched slug', 'This generic boilerplate has placeholder metadata and is not a ready-to-publish plugin', 'The generic boilerplate has no runtime Composer libraries', 'this generic boilerplate has none', 'Repository maintainer: [angelorocha](https://github.com/angelorocha), as identified by the repository funding configuration. The WordPress.org contributor identifier in the generic readme is `angelorocha`; derived plugins should credit their actual contributors.' ], [ 'The plugin uses `' . $i->slug . '` as its text domain and slug.', 'The integration checks use the generated plugin identity and initial contracts; extend them as functionality is added.', 'The plugin\'s', 'the plugin\'s', 'Keep this workflow disabled until the plugin has', 'The template rejects a mismatched slug', 'This initial plugin has unfinished publication metadata and is not ready to publish', 'The initial plugin has no runtime Composer libraries', 'this initial plugin has none', 'Original template credit: [angelorocha](https://github.com/angelorocha). Add the actual maintainers and contributors of this plugin before publication.' ], $data );
		// The validation table describes the inherited infrastructure, not test results for this plugin.
		$data = str_replace( '### Compatibility evidence', "### Compatibility evidence\n\nThe following matrix describes inherited tooling and coverage targets. Run and record checks for this plugin; it has not inherited a release approval.", $data );
		return strtr( $data, $this->tokens );
	}
}
