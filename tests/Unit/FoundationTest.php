<?php
/** Isolated unit checks using Brain Monkey and the actual PHP foundation. */
use BoilerplatePluginName\Admin\PluginInit;
use BoilerplatePluginName\Admin\Template;
use Brain\Monkey;
use Brain\Monkey\Functions;

beforeEach( function (): void {
	Monkey\setUp();
} );
afterEach( function (): void {
	Monkey\tearDown();
} );

test( 'plugin classes resolve and retain the expected namespace', function (): void {
	expect( class_exists( PluginInit::class ) )->toBeTrue();
	expect( class_exists( Template::class ) )->toBeTrue();
	expect( PluginInit::get_plugin_prefix() )->toBe( 'plugin-name' );
} );

test( 'public nonce validation does not require an administrator', function (): void {
	Functions\expect( 'current_user_can' )->never();
	Functions\expect( 'check_ajax_referer' )->once()->with( 'boilerplate-nonce', 'nonce' )->andReturn( 1 );
	PluginInit::ajax_check_referer( false );
	expect( true )->toBeTrue();
} );

test( 'administrative requests reject users without capability before nonce validation', function (): void {
	Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );
	Functions\expect( 'wp_die' )->once()->with( '', '', [ 'response' => 403 ] );
	Functions\expect( 'check_ajax_referer' )->never();
	PluginInit::ajax_check_referer();
	expect( true )->toBeTrue();
} );

test( 'administrative requests validate a nonce after authorization', function (): void {
	Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );
	Functions\expect( 'check_ajax_referer' )->once()->with( 'boilerplate-nonce', 'nonce' )->andReturn( 1 );
	PluginInit::ajax_check_referer();
	expect( true )->toBeTrue();
} );

test( 'unsafe template names use the translated fallback', function ( string $name ): void {
	Functions\when( 'trailingslashit' )->alias( static fn( $value ) => rtrim( $value, '/\\' ) . '/' );
	Functions\expect( 'esc_html__' )->once()->with( 'Template not found', 'plugin-name' )->andReturn( 'Template not found' );
	ob_start();
	try {
		Template::render( [ 'template' => $name ] );
		$output = ob_get_contents();
	} finally {
		ob_end_clean();
	}
	expect( $output )->toBe( 'Template not found' );
} )->with( [ '../plugin-name.php', 'php://filter', '/etc/passwd.php', 'missing.php', 'index.txt' ] );

test( 'template allowlist excludes inline event handlers', function (): void {
	Functions\when( 'apply_filters' )->alias( static fn( $name, $value ) => $value );
	$allowed = Template::sanitize_output();
	expect( $allowed )->toHaveKey( 'div' );
	foreach ( $allowed as $attributes ) {
		foreach ( array_keys( $attributes ) as $attribute ) {
			expect( str_starts_with( $attribute, 'on' ) )->toBeFalse();
		}
	}
} );
