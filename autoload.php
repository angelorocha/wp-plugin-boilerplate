<?php
/**
 * Register the plugin's PSR-4 namespaces from its Composer manifest.
 *
 * @package plugin-boilerplate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'boilerplate_autoload' ) ) {
	/**
	 * Register local PSR-4 mappings without requiring a production vendor directory.
	 *
	 * @param string|null $dir Absolute path to the plugin directory.
	 * @return void
	 */
	function boilerplate_autoload( ?string $dir = null ): void {
		static $registered = [];

		$root = realpath( $dir ?? __DIR__ );
		if ( false === $root || ! is_dir( $root ) || isset( $registered[ $root ] ) ) {
			return;
		}

		$manifest = $root . DIRECTORY_SEPARATOR . 'composer.json';
		if ( ! is_file( $manifest ) || ! is_readable( $manifest ) ) {
			return;
		}

		// Read only the local, packaged manifest during bootstrap; no filesystem credentials are needed.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = file_get_contents( $manifest );
		if ( false === $content ) {
			return;
		}

		$composer = json_decode( $content, true );
		$mapping  = is_array( $composer ) ? ( $composer['autoload']['psr-4'] ?? [] ) : [];
		if ( ! is_array( $mapping ) ) {
			return;
		}

		$normalize  = static function ( string $path ): string {
			return '\\' === DIRECTORY_SEPARATOR ? strtolower( str_replace( '\\', '/', $path ) ) : $path;
		};
		$contains   = static function ( string $base, string $path ) use ( $normalize ): bool {
			$base = rtrim( $normalize( $base ), '/' );
			$path = $normalize( $path );
			return $path === $base || str_starts_with( $path, $base . '/' );
		};
		$valid_name = static function ( string $name ): bool {
			foreach ( explode( '\\', $name ) as $part ) {
				if ( ! preg_match( '/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/D', $part ) ) {
					return false;
				}
			}
			return true;
		};

		$namespaces = [];
		foreach ( $mapping as $namespace => $classpaths ) {
			if ( ! is_string( $namespace ) || ! str_ends_with( $namespace, '\\' ) || ! $valid_name( substr( $namespace, 0, -1 ) ) ) {
				continue;
			}

			foreach ( (array) $classpaths as $classpath ) {
				if ( ! is_string( $classpath ) || '' === $classpath || str_contains( $classpath, "\0" ) ) {
					continue;
				}
				$relative = str_replace( '\\', '/', $classpath );
				if ( str_starts_with( $relative, '/' ) || str_contains( $relative, ':' ) ) {
					continue;
				}
				$directory = realpath( $root . DIRECTORY_SEPARATOR . $relative );
				if ( false !== $directory && is_dir( $directory ) && $contains( $root, $directory ) ) {
					$namespaces[ $namespace ][] = $directory;
				}
			}
		}
		if ( [] === $namespaces ) {
			return;
		}

		// More specific prefixes take precedence over their parent namespaces.
		uksort( $namespaces, static fn( string $left, string $right ): int => strlen( $right ) <=> strlen( $left ) );

		spl_autoload_register(
			static function ( string $classname ) use ( $namespaces, $valid_name, $contains ): void {
				if ( ! $valid_name( $classname ) ) {
					return;
				}
				foreach ( $namespaces as $namespace => $classpaths ) {
					if ( ! str_starts_with( $classname, $namespace ) ) {
						continue;
					}
					$relative = str_replace( '\\', DIRECTORY_SEPARATOR, substr( $classname, strlen( $namespace ) ) ) . '.php';
					foreach ( $classpaths as $classpath ) {
						$file = realpath( $classpath . DIRECTORY_SEPARATOR . $relative );
						if ( false !== $file && $contains( $classpath, $file ) && is_file( $file ) && is_readable( $file ) ) {
							require_once $file;
							return;
						}
					}
				}
			}
		);
		$registered[ $root ] = true;
	}
}
