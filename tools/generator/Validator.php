<?php
/** Validate the generated project before reporting success. */

declare(strict_types=1);

namespace BoilerplateGenerator;

final class Validator {
	public static function validate( string $target, string $source, PluginIdentity $i, array $manifest ): void {
		$read = static function ( string $path ) use ( $target ): string {
			$data = file_get_contents( $target . '/' . $path );
			if ( false === $data ) { throw new \RuntimeException( 'Cannot validate: ' . $path ); }
			return $data;
		};
		$require = static function ( bool $condition, string $message ): void {
			if ( ! $condition ) { throw new \RuntimeException( 'Generated project validation failed: ' . $message ); }
		};
		$composer = FileTransformer::decode( $read( 'composer.json' ) );
		$npm = FileTransformer::decode( $read( 'package.json' ) );
		$lock = FileTransformer::decode( $read( 'package-lock.json' ) );
		$original = FileTransformer::decode( file_get_contents( $source . '/composer.json' ) );
		$original_npm = FileTransformer::decode( file_get_contents( $source . '/package.json' ) );
		$original_lock = FileTransformer::decode( file_get_contents( $source . '/package-lock.json' ) );
		$require( $composer['name'] === 'local/' . $i->slug && $composer['autoload']['psr-4'] === [ $i->namespace . '\\Admin\\' => 'admin/classes/', $i->namespace . '\\Front\\' => 'public/classes/' ], 'Composer identity.' );
		$require( $composer['require'] === $original['require'] && $composer['require-dev'] === $original['require-dev'], 'Composer dependency policy.' );
		unset( $original['scripts']['generate'], $original['scripts']['test:generator'] );
		$require( $composer['scripts'] === $original['scripts'], 'Development commands.' );
		$original_lock['name'] = $original_lock['packages']['']['name'] = $i->slug;
		$require( $lock === $original_lock && $npm['name'] === $i->slug && $npm['devDependencies'] === $original_npm['devDependencies'] && $npm['scripts'] === $original_npm['scripts'] && $npm['engines'] === $original_npm['engines'], 'NPM lockfile or toolchain changed.' );
		$main = $read( $i->slug . '.php' );
		$require( str_contains( $main, 'Plugin Name: ' . $i->name . "\n" ) || str_contains( $main, 'Plugin Name: ' . $i->name . "\r\n" ), 'Plugin header name.' );
		$require( str_contains( $main, 'Text Domain: ' . $i->slug ) && str_contains( $main, 'namespace ' . $i->namespace . ';' ) && str_contains( $main, $i->constant . '_MAIN_FILE' ), 'Plugin bootstrap.' );
		$require( '1.0.0' === $npm['version'] && '1.0.0' === $lock['version'] && str_contains( $main, 'Version: 1.0.0' ) && str_contains( $read( 'readme.txt' ), 'Stable tag: 1.0.0' ), 'Version mismatch.' );
		$phpcs = $read( 'phpcs.xml.dist' );
		$prefixes = [ $i->prefix ];
		if ( 0 !== strcasecmp( $i->prefix, $i->namespace ) ) { $prefixes[] = $i->namespace; }
		$require( 1 === preg_match( '/<rule ref="WordPress\.NamingConventions\.PrefixAllGlobals">\s*<properties>\s*<property name="prefixes" type="array">(.*?)<\/property>\s*<\/properties>\s*<\/rule>/s', $phpcs, $prefix_rule ), 'PHPCS global prefix rule.' );
		preg_match_all( '/<element value="([^"]+)"\/>/', $prefix_rule[1], $prefix_values );
		$require( $prefix_values[1] === $prefixes, 'PHPCS global and namespace prefixes.' );
		foreach ( $manifest as $path => $rule ) {
			$name = 'plugin-name.php' === $path ? $i->slug . '.php' : $path;
			$data = $read( $name );
			if ( str_ends_with( $name, '.php' ) ) { token_get_all( $data, TOKEN_PARSE ); }
			if ( 'copy' === $rule['type'] ) {
				$require( hash( 'sha256', $data ) === hash_file( 'sha256', $source . '/' . $path ), 'Unchanged file: ' . $path );
			}
			if ( 'copy' !== $rule['type'] ) {
				// The chosen display name may itself include words like "Boilerplate";
				// detect stale canonical identifiers, not arbitrary prose.
				foreach ( [ 'BoilerplatePluginName', 'BOILERPLATE_DIR_PATH', 'BOILERPLATE_MAIN_FILE', 'boilerplate_autoload', 'boilerplate-nonce', 'plugin_name_global_params', 'plugin-name.php', 'boilerplate/plugin-boilerplate' ] as $marker ) {
					$require( ! preg_match( '/(?<![A-Za-z0-9_-])' . preg_quote( $marker, '/' ) . '(?![A-Za-z0-9_-])/', $data ), 'Stale marker ' . $marker . ' in ' . $name );
				}
			}
		}
		foreach ( [ 'admin', 'public' ] as $scope ) {
			$map = FileTransformer::decode( $read( $scope . '/assets/js/' . $scope . '.min.js.map' ) );
			$js = $read( $scope . '/assets/src/js/' . $scope . '.js' );
			$require( in_array( $i->prefix . '_global_params', $map['names'], true ) && str_replace( "\r\n", "\n", $map['sourcesContent'][0] ) === str_replace( "\r\n", "\n", $js ), 'JavaScript source map: ' . $scope );
			$require( str_contains( $read( $scope . '/assets/js/' . $scope . '.min.js' ), $i->prefix . '_global_params' ), 'Compiled JavaScript identity.' );
		}
		$require( ! file_exists( $target . '/tools' ) && ! file_exists( $target . '/tests/generator-check.php' ) && ! file_exists( $target . '/.git' ) && ! file_exists( $target . '/vendor' ) && ! file_exists( $target . '/node_modules' ), 'Unexpected generator or local files.' );
		$require( ! str_contains( $read( '.github/workflows/code-quality.yml' ), 'GENERATOR CHECKS' ) && str_contains( $read( '.github/workflows/wporg-plugin-deploy.yml.disabled' ), 'test "$SLUG" = ' . $i->slug ), 'Workflow identity or publication guard.' );
	}
}
