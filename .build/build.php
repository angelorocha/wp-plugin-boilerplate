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

// One distribution implementation for every supported operating system.
$process = proc_open( [ 'node', __DIR__ . '/distribution.js' ], [ 0 => STDIN, 1 => STDOUT, 2 => STDERR ], $pipes, dirname( __DIR__ ), null, [ 'bypass_shell' => true ] );
if ( ! is_resource( $process ) ) {
	fwrite( STDERR, "Cannot start the Node.js distribution builder.\n" );
	exit( 1 );
}
exit( proc_close( $process ) );
