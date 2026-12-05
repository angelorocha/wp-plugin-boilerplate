<?php
/**
 * Dispatch the existing distribution build or disposable WordPress tests.
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$action = $argv[1] ?? 'build';
if ( in_array( $action, [ 'startplugin', 'test:wordpress', 'test:plugin-check' ], true ) ) {
	require __DIR__ . '/test-environment.php';
	exit( wpbb_test_environment( $action ) );
}
if ( 'build' !== $action ) {
	fwrite( STDERR, "Unknown build action.\n" );
	exit( 1 );
}

// The distribution scripts remain unchanged until the distribution delivery.
$command = PHP_OS_FAMILY === 'Windows'
	? 'powershell -ExecutionPolicy Bypass -File ' . escapeshellarg( __DIR__ . '/build.ps1' )
	: 'bash ' . escapeshellarg( __DIR__ . '/build.sh' );
system( $command, $status );
exit( $status );
