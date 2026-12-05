<?php
/** Dependency-free end-to-end generator checks; never install dependencies or use Docker. */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }

use BoilerplateGenerator\FileTransformer;
use BoilerplateGenerator\Generator;

$root = dirname( __DIR__ );
foreach ( [ 'PluginIdentity', 'FileTransformer', 'SourceMap', 'Validator', 'Generator' ] as $class ) {
	require $root . '/tools/generator/' . $class . '.php';
}

function generator_assert( bool $condition, string $message ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}

function generator_run( array $command, string $cwd ): array {
	// A file-backed log avoids deadlock on a full stdout/stderr pipe on Windows.
	$log = tempnam( sys_get_temp_dir(), 'generator-check-' );
	try {
		$process = proc_open( $command, [ 0 => [ 'pipe', 'r' ], 1 => [ 'file', $log, 'a' ], 2 => [ 'file', $log, 'a' ] ], $pipes, $cwd, null, [ 'bypass_shell' => true ] );
		if ( ! is_resource( $process ) ) { throw new RuntimeException( 'Cannot start: ' . $command[0] ); }
		fclose( $pipes[0] );
		$status = proc_close( $process );
		return [ $status, file_get_contents( $log ) ];
	} finally { unlink( $log ); }
}

/** Resolve the Composer PHP entry point without invoking Windows batch wrappers. */
function generator_composer_command(): array {
	$binary = getenv( 'COMPOSER_BINARY' );
	if ( is_string( $binary ) && '' !== $binary ) {
		$path = realpath( $binary );
		if ( false !== $path && is_file( $path ) && ! preg_match( '/\.(?:bat|cmd|exe|com)$/i', $path ) ) {
			return [ PHP_BINARY, $path ];
		}
	}
	if ( PHP_OS_FAMILY === 'Windows' ) {
		// Direct PHP invocation also works for the standard composer.bat installation.
		$directories = explode( PATH_SEPARATOR, (string) getenv( 'PATH' ) );
		if ( is_string( $binary ) && '' !== $binary ) { array_unshift( $directories, dirname( $binary ) ); }
		foreach ( $directories as $directory ) {
			$directory = trim( $directory, " \t\"" );
			if ( '' === $directory ) { continue; }
			$path = realpath( $directory . DIRECTORY_SEPARATOR . 'composer.phar' );
			if ( false !== $path && is_file( $path ) ) { return [ PHP_BINARY, $path ]; }
		}
		throw new RuntimeException( 'Cannot locate composer.phar. Run this test through composer test:generator or set COMPOSER_BINARY to the Composer PHP entry point.' );
	}
	return [ 'composer' ];
}

function generator_check( string $name, callable $test ): void {
	$test();
	++$GLOBALS['generator_passed'];
	echo 'PASS: ' . $name . PHP_EOL;
}

function generator_success( array $result ): void {
	generator_assert( 0 === $result[0], $result[1] );
}

function generator_hashes( string $root ): array {
	$hashes = [];
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $item ) {
		if ( $item->isFile() && ! $item->isLink() ) { $hashes[ substr( $item->getPathname(), strlen( $root ) + 1 ) ] = hash_file( 'sha256', $item->getPathname() ); }
	}
	ksort( $hashes );
	return $hashes;
}

$GLOBALS['generator_passed'] = 0;
$temporary = sys_get_temp_dir() . '/wp generator ' . bin2hex( random_bytes( 8 ) );
$source = $temporary . '/template';
$manifest = FileTransformer::decode( file_get_contents( $root . '/tools/generator/manifest.json' ) );
$exit = 0;
if ( ! mkdir( $temporary, 0700 ) ) { throw new RuntimeException( 'Cannot create temporary test directory.' ); }
try {
	// Copy only the reviewed template plus generator files to an isolated source checkout.
	$paths = array_merge( array_keys( $manifest ), [ 'tools/generate-plugin.php', 'tools/generator/manifest.json', 'tools/generator/PluginIdentity.php', 'tools/generator/FileTransformer.php', 'tools/generator/SourceMap.php', 'tools/generator/Validator.php', 'tools/generator/Generator.php', 'tests/generator-check.php' ] );
	foreach ( $paths as $path ) {
		$destination = $source . '/' . $path;
		if ( ! is_dir( dirname( $destination ) ) ) { mkdir( dirname( $destination ), 0755, true ); }
		generator_assert( copy( $root . '/' . $path, $destination ), 'Fixture copy failed: ' . $path );
	}
	foreach ( [ '.git/config', 'vendor/autoload.php', 'node_modules/local.js', '.build/local-secret.txt', '.build/asset-cache/local.json', 'admin/assets/src/js/private-local.js', '.env', 'composer.lock', 'local.zip' ] as $path ) {
		$destination = $source . '/' . $path;
		if ( ! is_dir( dirname( $destination ) ) ) { mkdir( dirname( $destination ), 0755, true ); }
		file_put_contents( $destination, 'not part of the canonical template' );
	}
	$hashes = generator_hashes( $source );
	$run = static fn( array $args ): array => generator_run( array_merge( [ PHP_BINARY, $source . '/tools/generate-plugin.php' ], $args ), $temporary );
	$cases = [
		[ [ 'FormCraft' ], 'formcraft', 'FormCraft', 'FormCraft' ],
		[ [ 'Super', 'Plugin' ], 'super-plugin', 'SuperPlugin', 'Super Plugin' ],
		[ [ 'MyUrls', 'Dashboard' ], 'myurls-dashboard', 'MyUrlsDashboard', 'MyUrls Dashboard' ],
		[ [ 'Gestão', 'Financeira' ], 'gestao-financeira', 'GestaoFinanceira', 'Gestão Financeira' ],
		[ [ 'SEO   Toolkit' ], 'seo-toolkit', 'SEOToolkit', 'SEO Toolkit' ],
	];
	foreach ( $cases as [ $arguments, $slug, $namespace, $name ] ) {
		generator_check( 'Generate ' . $name, static function () use ( $run, $arguments, $slug, $namespace, $name, $temporary, $manifest ): void {
			generator_success( $run( $arguments ) );
			$target = $temporary . '/' . $slug;
			generator_assert( is_dir( $target ) && ! file_exists( $target . '/plugin-name.php' ), 'Wrong sibling directory or main file.' );
			$main = file_get_contents( $target . '/' . $slug . '.php' );
			generator_assert( str_contains( $main, 'Plugin Name: ' . $name ) && str_contains( $main, 'namespace ' . $namespace . ';' ), 'Wrong display name or namespace.' );
			$phpcs = file_get_contents( $target . '/phpcs.xml.dist' );
			$prefix = str_replace( '-', '_', $slug );
			$expected = [ $prefix ];
			if ( 0 !== strcasecmp( $prefix, $namespace ) ) { $expected[] = $namespace; }
			generator_assert( 1 === preg_match( '/<property name="prefixes" type="array">(.*?)<\/property>/s', $phpcs, $rule ), 'Missing PHPCS prefix configuration.' );
			preg_match_all( '/<element value="([^"]+)"\/>/', $rule[1], $values );
			generator_assert( $expected === $values[1], 'Incorrect PHPCS prefixes for ' . $name );
			generator_assert( count( generator_hashes( $target ) ) === count( $manifest ), 'Unexpected files in generated project.' );
			foreach ( [ '.git', 'vendor', 'node_modules', '.build/local-secret.txt', '.build/asset-cache', 'admin/assets/src/js/private-local.js', '.env', 'composer.lock', 'local.zip', 'tools', 'tests/generator-check.php' ] as $path ) {
				generator_assert( ! file_exists( $target . '/' . $path ), 'Local or generator-only file copied: ' . $path );
			}
			generator_success( generator_run( [ PHP_BINARY, 'tests/foundation-check.php' ], $target ) );
		} );
	}
	generator_check( 'Quoted and unquoted names produce identical files', static function () use ( $run, $temporary ): void {
		$target = $temporary . '/super-plugin';
		$before = generator_hashes( $target );
		Generator::removeTree( $target );
		generator_success( $run( [ 'Super Plugin' ] ) );
		generator_assert( $before === generator_hashes( $target ), 'Quoting changes the generated files.' );
	} );
	generator_check( 'Generated environment launcher checks pass', static function () use ( $temporary ): void {
		generator_success( generator_run( [ PHP_BINARY, 'tests/environment-check.php' ], $temporary . '/super-plugin' ) );
		generator_success( generator_run( [ PHP_BINARY, 'tests/environment-check.php' ], $temporary . '/gestao-financeira' ) );
	} );
	generator_check( 'Existing directory and case-insensitive collisions are never overwritten', static function () use ( $run, $temporary ): void {
		$before = generator_hashes( $temporary . '/super-plugin' );
		generator_assert( 0 !== $run( [ 'Super Plugin' ] )[0], 'Existing destination was accepted.' );
		mkdir( $temporary . '/Existing-Name' );
		generator_assert( 0 !== $run( [ 'existing name' ] )[0], 'Case-insensitive directory collision was accepted.' );
		file_put_contents( $temporary . '/occupied', 'keep me' );
		generator_assert( 0 !== $run( [ 'Occupied' ] )[0] && 'keep me' === file_get_contents( $temporary . '/occupied' ), 'Existing file was overwritten.' );
		generator_assert( $before === generator_hashes( $temporary . '/super-plugin' ), 'Existing plugin was modified.' );
	} );
	generator_check( 'Missing, invalid and reserved names fail without creating files', static function () use ( $run, $temporary ): void {
		$before = scandir( $temporary );
		foreach ( [ [], [ ' ' ], [ '../escape' ], [ 'A/B' ], [ 'A\\B' ], [ 'A;B' ], [ "A\nB" ], [ 'A*/B' ], [ '123' ], [ 'CON' ], [ 'Plugin Name' ], [ 'Plugin Check' ], [ 'BoilerplatePluginName' ], [ '插件' ], [ str_repeat( 'a', 51 ) ] ] as $name ) {
			generator_assert( 0 !== $run( $name )[0], 'Invalid input accepted: ' . implode( ' ', $name ) );
		}
		generator_assert( $before === scandir( $temporary ), 'Invalid input created a destination.' );
	} );
	generator_check( 'Generation failure removes only its partial destination', static function () use ( $run, $source, $temporary ): void {
		$path = $source . '/public/classes/index.php';
		$original = file_get_contents( $path );
		try {
			// A required identity marker is absent; failure occurs after the destination is reserved.
			file_put_contents( $path, '<?php /* broken canonical marker */' );
			generator_assert( 0 !== $run( [ 'Rollback Check' ] )[0] && ! file_exists( $temporary . '/rollback-check' ), 'Partial destination survived.' );
			generator_assert( is_file( $temporary . '/super-plugin/super-plugin.php' ), 'Unrelated plugin was deleted.' );
		} finally { file_put_contents( $path, $original ); }
	} );
	generator_check( 'Missing canonical file is rejected before generation', static function () use ( $run, $source, $temporary ): void {
		$path = $source . '/autoload.php';
		rename( $path, $path . '.saved' );
		try { generator_assert( 0 !== $run( [ 'Missing File' ] )[0] && ! file_exists( $temporary . '/missing-file' ), 'Missing source was accepted.' ); }
		finally { rename( $path . '.saved', $path ); }
	} );
	generator_check( 'Linked canonical files are rejected where supported', static function () use ( $run, $source, $temporary ): void {
		$path = $source . '/autoload.php';
		rename( $path, $path . '.saved' );
		try {
			if ( ! @symlink( $path . '.saved', $path ) ) { echo "SKIP: Symlink creation unavailable on this host.\n"; return; }
			generator_assert( 0 !== $run( [ 'Linked File' ] )[0] && ! file_exists( $temporary . '/linked-file' ), 'Linked source was accepted.' );
		} finally { if ( is_link( $path ) ) { unlink( $path ); } rename( $path . '.saved', $path ); }
	} );
	generator_check( 'Canonical source and local files remain byte-for-byte unchanged', static function () use ( $source, $hashes ): void {
		generator_assert( $hashes === generator_hashes( $source ), 'Source checkout was changed.' );
	} );
	if ( in_array( '--composer', $argv, true ) ) {
		generator_check( 'Composer forwards multiple arguments with no installed dependencies', static function () use ( $source, $temporary ): void {
			// The fixture contains a deliberately invalid vendor/lock to exercise copy exclusions;
			// remove them for the actual Composer invocation, which is a separate test.
			Generator::removeTree( $source . '/vendor' );
			unlink( $source . '/composer.lock' );
			generator_success( generator_run( array_merge( generator_composer_command(), [ 'generate', 'Composer', 'Example' ] ), $source ) );
			generator_assert( is_file( $temporary . '/composer-example/composer-example.php' ), 'Composer arguments were not forwarded.' );
		} );
	}
	if ( in_array( '--phpcs', $argv, true ) ) {
		generator_check( 'Generated WordPress coding standards pass', static function () use ( $root, $temporary, $cases ): void {
			$phpcs = $root . '/vendor/bin/phpcs';
			generator_assert( is_file( $phpcs ), 'Run composer install in the boilerplate before the PHPCS integration check.' );
			foreach ( $cases as [ $arguments, $slug ] ) {
				generator_success( generator_run( [ PHP_BINARY, $phpcs, '--standard=phpcs.xml.dist' ], $temporary . '/' . $slug ) );
			}
		} );
	}
	if ( in_array( '--node', $argv, true ) ) {
		generator_check( 'Generated Node regression suites pass', static function () use ( $temporary ): void {
			foreach ( [ 'super-plugin', 'gestao-financeira' ] as $slug ) {
				generator_success( generator_run( [ 'node', '--test', 'tasks/tests/build.test.js', 'tasks/tests/lint-policy.test.js', '.build/tests/distribution.test.js' ], $temporary . '/' . $slug ) );
			}
		} );
	}
	echo $GLOBALS['generator_passed'] . " generator checks passed.\n";
} catch ( Throwable $error ) {
	fwrite( STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL );
	$exit = 1;
} finally { Generator::removeTree( $temporary ); }
exit( $exit );
