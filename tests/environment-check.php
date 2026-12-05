<?php
/** Dependency-free launcher checks. Fake Compose calls are not WordPress integration. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
require_once dirname( __DIR__ ) . '/.build/test-environment.php';

function environment_assert( bool $condition, string $message ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
function environment_test( string $name, callable $test ): void {
	$test();
	++$GLOBALS['environment_passed'];
	echo 'PASS: ' . $name . PHP_EOL;
}
$GLOBALS['environment_passed'] = 0;
$root = dirname( __DIR__ );
$temporary = sys_get_temp_dir() . '/wpbb-environment-check-' . bin2hex( random_bytes( 8 ) );
mkdir( $temporary, 0755 );

/** Capture command order and the session identity; never invoke Docker. */
function environment_simulate( string $mode, ?string $failure = null, bool $cleanup_failure = false ): array {
	$commands = [];
	$session = '';
	$executor = static function ( array $command, int $timeout, callable $cancelled ) use ( &$commands, &$session, $failure, $cleanup_failure ): int {
		$commands[] = $command;
		$index = array_search( '--project-directory', $command, true );
		if ( false !== $index ) {
			$session = $command[ $index + 1 ];
			environment_assert( str_starts_with( basename( $session ), 'wpbb-' ), 'Session name is not isolated.' );
			$project = array_search( '--project-name', $command, true );
			environment_assert( basename( $session ) === $command[ $project + 1 ], 'Compose project identity changed.' );
		}
		if ( in_array( 'down', $command, true ) && $cleanup_failure ) { return 9; }
		if ( in_array( 'check', $command, true ) && in_array( 'plugin', $command, true ) ) {
			environment_assert( ! file_exists( $session . '/plugin/admin/templates/wpbb-test-fixture.php' ), 'Plugin Check sees test fixtures.' );
			environment_assert( ! file_exists( $session . '/plugin/lang/plugin-name-en_US.mo' ), 'Plugin Check sees translation fixture.' );
		}
		if ( null !== $failure && in_array( $failure, $command, true ) ) { return 7; }
		return 0;
	};
	$status = wpbb_test_environment( $mode, $executor );
	return [ $status, $commands, $session ];
}

try {
	environment_test( 'Command arguments and failure status are preserved', static function (): void {
		$status = wpbb_run( [ PHP_BINARY, '-r', 'exit($argv[1] === "space & value" ? 7 : 8);', 'space & value' ], 10, static fn(): bool => false );
		environment_assert( 7 === $status, 'Command status or argument changed.' );
	} );
	environment_test( 'Process timeout returns an error', static function (): void {
		environment_assert( 124 === wpbb_run( [ PHP_BINARY, '-r', 'sleep(10);' ], 1, static fn(): bool => false ), 'Timeout not enforced.' );
	} );
	environment_test( 'Plugin identity comes from the plugin header, not directory name', static function () use ( $temporary ): void {
		file_put_contents( $temporary . '/actual-slug.php', "<?php\n/** Plugin Name: Example */\n" );
		environment_assert( 'actual-slug.php' === wpbb_plugin_entry( $temporary ), 'Wrong entry filename.' );
		file_put_contents( $temporary . '/other.php', "<?php\n/** Plugin Name: Other */\n" );
		try { wpbb_plugin_entry( $temporary ); } catch ( RuntimeException $error ) { return; }
		throw new RuntimeException( 'Ambiguous plugin identity accepted.' );
	} );
	environment_test( 'Snapshot retains runtime manifest and excludes tooling and source assets', static function () use ( $root, $temporary ): void {
		$target = $temporary . '/snapshot';
		wpbb_copy_snapshot( $root, $target );
		foreach ( [ 'composer.json', 'autoload.php', 'plugin-name.php', 'admin/assets/js/admin.min.js', 'public/assets/css/public.min.css' ] as $file ) {
			environment_assert( hash_file( 'sha256', $root . '/' . $file ) === hash_file( 'sha256', $target . '/' . $file ), 'Runtime file missing or changed: ' . $file );
		}
		foreach ( [ '.build', 'tests', 'tasks', 'node_modules', 'vendor', 'admin/assets/src', 'public/assets/src', 'package-lock.json' ] as $path ) {
			environment_assert( ! file_exists( $target . '/' . $path ), 'Development path copied: ' . $path );
		}
	} );
	environment_test( 'Translation fixture is a valid GNU MO binary catalog', static function () use ( $temporary ): void {
		$path = $temporary . '/probe.mo';
		environment_assert( wpbb_write_translation_fixture( $path ), 'Catalog write failed.' );
		$data = file_get_contents( $path );
		$header = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation', substr( $data, 0, 20 ) );
		environment_assert( 0x950412de === $header['magic'] && 2 === $header['count'], 'Invalid header.' );
		$entry = unpack( 'Vlength/Voffset', substr( $data, $header['translation'] + 8, 8 ) );
		environment_assert( 'Translated integration probe' === substr( $data, $entry['offset'], $entry['length'] ), 'Invalid catalog translation.' );
	} );
	environment_test( 'Success, health wait, activation, smoke and project cleanup order', static function (): void {
		[ $status, $commands, $session ] = environment_simulate( 'test:wordpress' );
		$lines = array_map( static fn( $command ) => implode( ' ', $command ), $commands );
		$joined = implode( "\n", $lines );
		foreach ( [ 'up -d --wait --wait-timeout 180', 'core install', 'plugin activate plugin-name', 'plugin install plugin-check --activate', 'eval-file /tmp/wordpress-smoke.php', 'down --volumes --remove-orphans' ] as $text ) {
			environment_assert( str_contains( $joined, $text ), 'Missing command: ' . $text );
		}
		environment_assert( 0 === $status && ! is_dir( $session ), 'Successful session was not cleaned.' );
	} );
	environment_test( 'Plugin Check is explicitly invoked after fixtures are removed', static function (): void {
		[ $status, $commands, $session ] = environment_simulate( 'test:plugin-check' );
		environment_assert( 0 === $status && ! is_dir( $session ), 'Plugin Check session failed.' );
		environment_assert( count( array_filter( $commands, static fn( $command ) => in_array( '--require=/var/www/html/wp-content/plugins/plugin-check/cli.php', $command, true ) ) ) === 1, 'Runtime check bootstrap missing.' );
	} );
	environment_test( 'Startup failure stops later commands and cleans only its own project', static function (): void {
		[ $status, $commands, $session ] = environment_simulate( 'test:wordpress', 'up' );
		environment_assert( 7 === $status && ! is_dir( $session ), 'Startup failure was hidden.' );
		environment_assert( ! count( array_filter( $commands, static fn( $command ) => in_array( 'install', $command, true ) ) ), 'Install ran after failure.' );
		environment_assert( in_array( 'down', end( $commands ), true ), 'Cleanup was skipped.' );
	} );
	environment_test( 'Plugin Check failure propagates and cleans up', static function (): void {
		[ $status, $commands, $session ] = environment_simulate( 'test:plugin-check', 'check' );
		environment_assert( 7 === $status && ! is_dir( $session ), 'Plugin Check failure was hidden.' );
	} );
	environment_test( 'Failed cleanup retains only the session needed for recovery', static function (): void {
		[ $status, $commands, $session ] = environment_simulate( 'test:wordpress', null, true );
		try {
			environment_assert( 0 !== $status && is_file( $session . '/compose.yml' ) && is_file( $session . '/.env' ), 'Cleanup failure lost recovery files.' );
		} finally {
			wpbb_remove_session( $session );
		}
	} );
	environment_test( 'Invalid port stops before Docker is invoked', static function (): void {
		$old = getenv( 'WPBB_TEST_PORT' );
		putenv( 'WPBB_TEST_PORT=bad;port' );
		try {
			[ $status, $commands ] = environment_simulate( 'test:wordpress' );
			environment_assert( 0 !== $status && [] === $commands, 'Invalid port reached Docker.' );
		} finally { putenv( false === $old ? 'WPBB_TEST_PORT' : 'WPBB_TEST_PORT=' . $old ); }
	} );
	echo $GLOBALS['environment_passed'] . " launcher checks passed (simulated Compose, no Docker).\n";
} catch ( Throwable $error ) {
	fwrite( STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL );
	exit( 1 );
} finally {
	wpbb_remove_session( $temporary );
}
