<?php
/** Copy the explicit canonical manifest into a newly reserved sibling directory. */

declare(strict_types=1);

namespace BoilerplateGenerator;

final class Generator {
	public function __construct( private string $source ) {
		$root = realpath( $source );
		if ( false === $root || ! is_dir( $root ) ) { throw new \RuntimeException( 'Invalid template directory.' ); }
		$this->source = $root;
	}

	private function sourceFile( string $path ): string {
		if ( ! preg_match( '~\A[.a-zA-Z0-9_-]+(?:/[.a-zA-Z0-9_-]+)*\z~D', $path ) || preg_match( '~(?:^|/)\.{1,2}(?:/|$)~', $path ) ) {
			throw new \RuntimeException( 'Unsafe template manifest path: ' . $path );
		}
		$absolute = $this->source . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $path );
		$actual = realpath( $absolute );
		$equal = PHP_OS_FAMILY === 'Windows' ? 0 === strcasecmp( (string) $actual, $absolute ) : $actual === $absolute;
		if ( ! $equal || ! is_file( $absolute ) || is_link( $absolute ) ) { throw new \RuntimeException( 'Missing or linked template file: ' . $path ); }
		return $absolute;
	}

	public function generate( PluginIdentity $identity ): string {
		$manifest_path = $this->sourceFile( 'tools/generator/manifest.json' );
		$manifest = FileTransformer::decode( file_get_contents( $manifest_path ) );
		$target = dirname( $this->source ) . DIRECTORY_SEPARATOR . $identity->slug;
		// Refuse case-insensitive collisions even on case-sensitive platforms.
		foreach ( new \DirectoryIterator( dirname( $this->source ) ) as $entry ) {
			if ( 0 === strcasecmp( $entry->getFilename(), $identity->slug ) ) { throw new \RuntimeException( 'Destination already exists: ' . $target ); }
		}
		$files = [];
		foreach ( $manifest as $path => $rule ) { $files[$path] = $this->sourceFile( $path ); }
		// mkdir is an exclusive reservation. Do not use rename(), which can replace an empty directory.
		if ( ! @mkdir( $target, 0755 ) ) { throw new \RuntimeException( 'Cannot reserve destination: ' . $target ); }
		try {
			$transformer = new FileTransformer( $identity );
			foreach ( $files as $path => $source ) {
				$data = file_get_contents( $source );
				if ( false === $data ) { throw new \RuntimeException( 'Cannot read: ' . $path ); }
				$name = 'plugin-name.php' === $path ? $identity->slug . '.php' : $path;
				$output = $target . '/' . $name;
				if ( ! is_dir( dirname( $output ) ) && ! @mkdir( dirname( $output ), 0755, true ) ) { throw new \RuntimeException( 'Cannot create directory: ' . dirname( $output ) ); }
				$result = $transformer->transform( $data, $manifest[$path], $path, $this->source );
				$stream = @fopen( $output, 'xb' );
				if ( false === $stream ) { throw new \RuntimeException( 'Cannot create file: ' . $name ); }
				try {
					if ( strlen( $result ) !== fwrite( $stream, $result ) ) { throw new \RuntimeException( 'Cannot write file: ' . $name ); }
				} finally { fclose( $stream ); }
				// Preserve the executable shell wrapper where POSIX permissions are supported.
				if ( PHP_OS_FAMILY !== 'Windows' && ! chmod( $output, fileperms( $source ) & 0777 ) ) { throw new \RuntimeException( 'Cannot preserve file mode: ' . $name ); }
			}
			Validator::validate( $target, $this->source, $identity, $manifest );
			return $target;
		} catch ( \Throwable $error ) {
			try { self::removeTree( $target ); }
			catch ( \Throwable $cleanup ) { throw new \RuntimeException( 'Generation failed; cleanup incomplete at ' . $target . ': ' . $cleanup->getMessage(), 0, $error ); }
			throw $error;
		}
	}

	/** Remove only a directory created by the current operation; never traverse links. */
	public static function removeTree( string $path ): void {
		if ( is_link( $path ) || ! is_dir( $path ) ) {
			if ( ! unlink( $path ) ) { throw new \RuntimeException( 'Cannot remove: ' . $path ); }
			return;
		}
		foreach ( new \FilesystemIterator( $path, \FilesystemIterator::SKIP_DOTS ) as $entry ) {
			self::removeTree( $entry->getPathname() );
		}
		if ( ! rmdir( $path ) ) { throw new \RuntimeException( 'Cannot remove: ' . $path ); }
	}
}
