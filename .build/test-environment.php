<?php
/**
 * Isolated WordPress test runner. No production distribution or lint is invoked.
 */

/** Execute an argument-vector command and preserve its actual exit status. */
function wpbb_run( array $command, int $timeout, callable $interrupted ): int {
	$options = [ 'bypass_shell' => true ];
	if ( PHP_OS_FAMILY === 'Windows' ) {
		// Keep the console interrupt with the launcher, not Docker/Compose or cleanup children.
		$options['create_process_group'] = true;
	}
	$process = proc_open( $command, [ 0 => STDIN, 1 => STDOUT, 2 => STDERR ], $pipes, null, null, $options );
	if ( ! is_resource( $process ) ) {
		throw new RuntimeException( 'Unable to start process: ' . $command[0] );
	}
	$started = microtime( true );
	while ( true ) {
		$status = proc_get_status( $process );
		if ( ! $status['running'] ) {
			$closed = proc_close( $process );
			return $interrupted() ? 130 : ( $status['exitcode'] >= 0 ? $status['exitcode'] : ( $closed >= 0 ? $closed : 1 ) );
		}
		if ( $interrupted() || ( $timeout > 0 && microtime( true ) - $started >= $timeout ) ) {
			proc_terminate( $process );
			usleep( 300000 );
			if ( proc_get_status( $process )['running'] ) {
				proc_terminate( $process, 9 );
			}
			proc_close( $process );
			return $interrupted() ? 130 : 124;
		}
		usleep( 100000 );
	}
}

/** Discover the actual plugin entry file instead of assuming the repository name. */
function wpbb_plugin_entry( string $root ): string {
	$entries = [];
	foreach ( glob( $root . '/*.php' ) ?: [] as $file ) {
		if ( is_link( $file ) ) {
			continue;
		}
		$header = file_get_contents( $file, false, null, 0, 8192 );
		if ( is_string( $header ) && preg_match( '/^[ \t\/*#@]*Plugin Name:[ \t]*\S/im', $header ) ) {
			$entries[] = basename( $file );
		}
	}
	if ( count( $entries ) !== 1 || ! preg_match( '/^[a-z0-9][a-z0-9_-]*\.php$/D', $entries[0] ?? '' ) ) {
		throw new RuntimeException( 'Expected exactly one root plugin header with a lowercase slug filename.' );
	}
	return $entries[0];
}

/** Copy a test snapshot; keep real runtime files, not development tools or caches. */
function wpbb_copy_snapshot( string $source, string $target, string $relative = '' ): void {
	if ( ! mkdir( $target, 0755 ) ) {
		throw new RuntimeException( 'Cannot create test snapshot directory.' );
	}
	$excluded = [ '.git', '.build', '.github', '.wordpress-org', 'vendor', 'node_modules', 'tests', 'tasks', 'tools', '.distignore', '.gitignore', '.editorconfig', '.nvmrc', 'README.md', 'package.json', 'package-lock.json', 'composer.lock', 'config.json', 'gulpfile.js', 'phpunit.xml', 'phpstan.neon', 'phpcs.xml', 'phpcs.xml.dist', 'eslint.config.js', 'stylelint.config.js', '.phpunit.result.cache' ];
	foreach ( new DirectoryIterator( $source ) as $item ) {
		if ( $item->isDot() ) {
			continue;
		}
		$name = $item->getFilename();
		$path = ltrim( $relative . '/' . $name, '/' );
		if ( ( '' === $relative && in_array( $name, $excluded, true ) ) || in_array( $path, [ 'admin/assets/src', 'public/assets/src' ], true ) || str_starts_with( $name, '.' ) || preg_match( '/\.(zip|log)$/i', $name ) ) {
			continue;
		}
		$canonical = realpath( $item->getPathname() );
		$expected = realpath( $source ) . DIRECTORY_SEPARATOR . $name;
		$same_path = PHP_OS_FAMILY === 'Windows' ? 0 === strcasecmp( str_replace( '/', '\\', (string) $canonical ), str_replace( '/', '\\', $expected ) ) : $canonical === $expected;
		if ( $item->isLink() || ! $same_path ) {
			throw new RuntimeException( 'Symbolic links are not supported in test snapshots: ' . $path );
		}
		if ( $item->isDir() ) {
			wpbb_copy_snapshot( $item->getPathname(), $target . '/' . $name, $path );
		} elseif ( ! $item->isFile() || ! copy( $item->getPathname(), $target . '/' . $name ) ) {
			throw new RuntimeException( 'Cannot copy test snapshot file: ' . $path );
		}
	}
}

/** Remove only the newly created session tree, without following symlinks. */
function wpbb_remove_session( string $path ): void {
	if ( is_link( $path ) || is_file( $path ) ) {
		if ( ! unlink( $path ) ) { throw new RuntimeException( 'Unable to remove: ' . $path ); }
	} elseif ( is_dir( $path ) ) {
		foreach ( new DirectoryIterator( $path ) as $item ) {
			if ( ! $item->isDot() ) { wpbb_remove_session( $item->getPathname() ); }
		}
		if ( ! rmdir( $path ) ) { throw new RuntimeException( 'Unable to remove: ' . $path ); }
	}
}

/** Open the loopback admin URL without invoking a shell on Unix. */
function wpbb_open_browser( string $url ): void {
	$command = match ( PHP_OS_FAMILY ) {
		'Windows' => [ 'rundll32.exe', 'url.dll,FileProtocolHandler', $url ],
		'Darwin'  => [ 'open', $url ],
		default   => [ 'xdg-open', $url ],
	};
	try {
		if ( 0 !== wpbb_run( $command, 10, static fn(): bool => false ) ) {
			fwrite( STDERR, "Browser launch unavailable; open the printed URL manually.\n" );
		}
	} catch ( Throwable $error ) {
		fwrite( STDERR, "Browser launch unavailable; open the printed URL manually.\n" );
	}
}

/** Generate a minimal GNU MO catalog for the disposable translation probe. */
function wpbb_write_translation_fixture( string $path ): bool {
	$originals = [ '', 'Boilerplate integration translation probe' ];
	$translations = [ "Content-Type: text/plain; charset=UTF-8\nLanguage: en_US\n", 'Translated integration probe' ];
	$count = count( $originals );
	$offset = 28 + 16 * $count;
	$tables = '';
	$strings = '';
	foreach ( [ $originals, $translations ] as $group ) {
		foreach ( $group as $text ) {
			$tables .= pack( 'V2', strlen( $text ), $offset + strlen( $strings ) );
			$strings .= $text . "\0";
		}
	}
	$header = pack( 'V7', 0x950412de, 0, $count, 28, 28 + 8 * $count, 0, 0 );
	return false !== file_put_contents( $path, $header . $tables . $strings );
}

/** Launch, exercise and clean up a uniquely named Compose project. */
function wpbb_test_environment( string $mode, ?callable $executor = null ): int {
	$execute = $executor ?? 'wpbb_run';
	if ( null !== $executor ) { echo "Simulated Compose execution (no Docker).\n"; }
	$root = dirname( __DIR__ );
	$original_slug = getenv( 'WPBB_TEST_SLUG' );
	$original_port = getenv( 'WPBB_TEST_PORT' );
	$session = null;
	$compose = [];
	$started = false;
	$interrupted = false;
	$exit = 0;
	$cancel = static function () use ( &$interrupted ): void { $interrupted = true; };
	$is_cancelled = static function () use ( &$interrupted ): bool { return $interrupted; };
	if ( function_exists( 'pcntl_async_signals' ) && function_exists( 'pcntl_signal' ) ) {
		pcntl_async_signals( true );
		pcntl_signal( SIGINT, $cancel );
		pcntl_signal( SIGTERM, $cancel );
	} elseif ( function_exists( 'sapi_windows_set_ctrl_handler' ) ) {
		if ( ! sapi_windows_set_ctrl_handler( $cancel ) ) {
			fwrite( STDERR, "Windows console signal handling is unavailable; use the printed recovery command if interrupted.\n" );
		}
	} else {
		fwrite( STDERR, "Signal handling is unavailable; use the printed recovery command if interrupted.\n" );
	}
	try {
		$port = getenv( 'WPBB_TEST_PORT' );
		$port = false === $port || '' === $port ? '8181' : $port;
		if ( ! ctype_digit( $port ) || (int) $port < 1 || (int) $port > 65535 ) {
			throw new RuntimeException( 'WPBB_TEST_PORT must be an integer from 1 to 65535.' );
		}
		$port = (string) (int) $port;
		$entry = wpbb_plugin_entry( $root );
		$slug = substr( $entry, 0, -4 );
		if ( 'plugin-check' === $slug ) { throw new RuntimeException( 'The plugin slug conflicts with Plugin Check.' ); }
		if ( 0 !== $execute( [ 'docker', 'compose', 'version' ], 30, $is_cancelled ) ) {
			throw new RuntimeException( 'Docker Compose v2 is required.' );
		}
		$project = 'wpbb-' . bin2hex( random_bytes( 12 ) );
		$base = __DIR__ . '/test-runs';
		if ( is_link( $base ) || ( ! is_dir( $base ) && ! mkdir( $base, 0755 ) ) ) {
			throw new RuntimeException( 'Cannot create a safe test-runs directory.' );
		}
		$path = $base . '/' . $project;
		if ( ! mkdir( $path, 0755 ) ) { throw new RuntimeException( 'Cannot create test session.' ); }
		$session = $path;
		echo "Preparing isolated plugin snapshot...\n";
		wpbb_copy_snapshot( $root, $session . '/plugin' );
		if ( ! copy( $root . '/tests/wordpress-smoke.php', $session . '/wordpress-smoke.php' ) || ! copy( __DIR__ . '/docker-compose.yml', $session . '/compose.yml' ) ) {
			throw new RuntimeException( 'Cannot copy test environment configuration.' );
		}
		// Fixtures are staged in the disposable snapshot and removed before Plugin Check.
		foreach ( [ 'admin', 'public' ] as $scope ) {
			$fixture = $session . '/plugin/' . $scope . '/templates/wpbb-test-fixture.php';
			if ( file_exists( $fixture ) || ! copy( $root . '/tests/fixtures/template.php', $fixture ) ) {
				throw new RuntimeException( 'Cannot stage template fixture.' );
			}
		}
		$translation = $session . '/plugin/lang/plugin-name-en_US.mo';
		if ( file_exists( $translation ) || ! wpbb_write_translation_fixture( $translation ) ) {
			throw new RuntimeException( 'Cannot stage translation fixture.' );
		}
		$env = "WPBB_TEST_SLUG={$slug}\nWPBB_TEST_PORT={$port}\n";
		foreach ( [ 'WPBB_TEST_WORDPRESS_IMAGE', 'WPBB_TEST_CLI_IMAGE', 'WPBB_TEST_MYSQL_IMAGE' ] as $key ) {
			$value = getenv( $key );
			if ( false !== $value && '' !== $value ) {
				if ( ! preg_match( '/^[a-zA-Z0-9_.\/:@-]+$/D', $value ) ) { throw new RuntimeException( 'Invalid image reference: ' . $key ); }
				$env .= "{$key}={$value}\n";
			}
		}
		if ( false === file_put_contents( $session . '/.env', $env ) ) { throw new RuntimeException( 'Cannot write session configuration.' ); }
		putenv( 'WPBB_TEST_SLUG=' . $slug );
		putenv( 'WPBB_TEST_PORT=' . $port );
		$compose = [ 'docker', 'compose', '--project-name', $project, '--project-directory', $session, '--env-file', $session . '/.env', '-f', $session . '/compose.yml' ];
		$run = static function ( array $arguments, int $timeout = 300 ) use ( $compose, $is_cancelled, $execute ): void {
			if ( $is_cancelled() ) { throw new RuntimeException( 'Interrupted.', 130 ); }
			$status = $execute( array_merge( $compose, $arguments ), $timeout, $is_cancelled );
			if ( 0 !== $status ) { throw new RuntimeException( 'Compose command failed: ' . implode( ' ', array_slice( $arguments, 0, 3 ) ) . ' (exit ' . $status . ')', $status ); }
		};
		$wp = static function ( array $args ) use ( $run ): void {
			$run( array_merge( [ 'run', '--rm', '--no-deps', '-T', 'cli' ], $args ) );
		};
		echo "Compose project: {$project}\nRecovery (only this session):\n";
		echo 'docker compose -p ' . $project . ' --project-directory "' . $session . '" --env-file "' . $session . '/.env" -f "' . $session . '/compose.yml" down --volumes --remove-orphans' . PHP_EOL;
		$run( [ 'config', '--quiet' ] );
		$started = true;
		$run( [ 'up', '-d', '--wait', '--wait-timeout', '180', 'db', 'wordpress' ], 900 );
		// Copy into the named WordPress volume, never mount the plugin over its live path.
		// The read-only host snapshot remains protected, even if WordPress deletes the plugin.
		$run( [ 'exec', '-T', '--user', '0', 'wordpress', 'sh', '-ec',
			'plugins=/var/www/html/wp-content/plugins; target="$plugins/$1"; test ! -e "$target"; test ! -L "$target"; mkdir "$target"; cp -R /tmp/plugin-source/. "$target/"; chown 33:33 "$plugins"; chmod u+rwx "$plugins"; chown -R 33:33 "$target"; chmod -R u+rwX,go+rX,go-w "$target"',
			'plugin-stage', $slug ] );
		$url = 'http://localhost:' . $port;
		$wp( [ 'core', 'install', '--url=' . $url, '--title=Plugin Test Environment', '--admin_user=root', '--admin_password=root', '--admin_email=admin@example.test', '--skip-email' ] );
		$wp( [ 'plugin', 'activate', $slug ] );
		$wp( [ 'plugin', 'install', 'plugin-check', '--activate' ] );
		$wp( [ 'plugin', 'is-active', $slug ] );
		$wp( [ 'plugin', 'is-active', 'plugin-check' ] );
		$wp( [ 'eval-file', '/tmp/wordpress-smoke.php', $slug ] );
		// Remove fixtures from the installed copy as well as the host snapshot.
		$plugin_path = '/var/www/html/wp-content/plugins/' . $slug;
		$run( [ 'exec', '-T', '--user', '33:33', 'wordpress', 'rm', '--',
			$plugin_path . '/admin/templates/wpbb-test-fixture.php',
			$plugin_path . '/public/templates/wpbb-test-fixture.php',
			$plugin_path . '/lang/plugin-name-en_US.mo' ] );
		foreach ( [ 'admin', 'public' ] as $scope ) {
			if ( ! unlink( $session . '/plugin/' . $scope . '/templates/wpbb-test-fixture.php' ) ) { throw new RuntimeException( 'Unable to remove test fixture.' ); }
		}
		if ( ! unlink( $translation ) ) { throw new RuntimeException( 'Unable to remove translation fixture.' ); }
		if ( 'test:plugin-check' === $mode ) {
			$wp( [ 'plugin', 'check', $slug, '--require=/var/www/html/wp-content/plugins/plugin-check/cli.php' ] );
		}
		if ( 'startplugin' === $mode ) {
			echo "WordPress installed and smoke checks passed.\nAdmin: {$url}/wp-admin\nLocal credentials: root / root\nPress Ctrl+C to remove this session.\n";
			if ( '0' !== getenv( 'WPBB_TEST_OPEN_BROWSER' ) ) { wpbb_open_browser( $url . '/wp-admin' ); }
			$run( [ 'logs', '--follow' ], 0 );
			if ( $is_cancelled() ) { $exit = 130; }
		} else {
			echo null === $executor ? "Requested WordPress checks passed.\n" : "Simulated WordPress command sequence completed.\n";
		}
	} catch ( Throwable $error ) {
		$exit = $interrupted ? 130 : ( $error->getCode() > 0 && $error->getCode() < 256 ? $error->getCode() : 1 );
		fwrite( STDERR, $error->getMessage() . PHP_EOL );
	} finally {
		try {
			if ( $started ) {
				echo "Removing isolated Compose project...\n";
				if ( $exit !== 0 && $exit !== 130 ) {
					try { $execute( array_merge( $compose, [ 'logs', '--tail', '80' ] ), 30, static fn(): bool => false ); } catch ( Throwable $log_error ) { fwrite( STDERR, $log_error->getMessage() . PHP_EOL ); }
				}
				$status = $execute( array_merge( $compose, [ 'down', '--volumes', '--remove-orphans' ] ), 120, static fn(): bool => false );
				if ( 0 !== $status ) { throw new RuntimeException( 'Cleanup failed; session retained. Use the printed recovery command.' ); }
			}
			if ( null !== $session ) { wpbb_remove_session( $session ); }
			if ( $started ) { echo "Isolated environment removed.\n"; }
		} catch ( Throwable $error ) {
			fwrite( STDERR, $error->getMessage() . PHP_EOL );
			if ( 0 === $exit || 130 === $exit ) { $exit = 1; }
		}
	}
	putenv( false === $original_slug ? 'WPBB_TEST_SLUG' : 'WPBB_TEST_SLUG=' . $original_slug );
	putenv( false === $original_port ? 'WPBB_TEST_PORT' : 'WPBB_TEST_PORT=' . $original_port );
	return $exit;
}
