<?php
/**
 * Dependency-free smoke tests for the PHP foundation using WordPress API doubles.
 * Run only from the CLI: php tests/foundation-check.php.
 *
 * @package plugin-boilerplate
 */

if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
	exit( 1 );
}

use BoilerplatePluginName\Admin\PluginInit;
use BoilerplatePluginName\Admin\Template;

$root = dirname( __DIR__ );
define( 'ABSPATH', $root . '/wordpress-test-double/' );
$GLOBALS['foundation_state'] = [ 'actions' => [], 'filters' => [], 'options' => [], 'styles' => [], 'scripts' => [], 'data' => [], 'translations' => [], 'activation' => [], 'deactivation' => [], 'nonce_checks' => [], 'nonces' => 0, 'version_reads' => 0, 'flushes' => 0, 'admin' => true, 'capability' => true ];

set_error_handler( static function ( int $severity, string $message, string $file, int $line ): bool {
	if ( error_reporting() & $severity ) {
		throw new ErrorException( $message, 0, $severity, $file, $line );
	}
	return false;
} );

// Minimal API doubles. These verify calls and contracts, not WordPress internals.
function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) { $GLOBALS['foundation_state']['actions'][ $tag ][ $priority ][] = $callback; }
function register_activation_hook( $file, $callback ) { $GLOBALS['foundation_state']['activation'] = [ $file, $callback ]; }
function register_deactivation_hook( $file, $callback ) { $GLOBALS['foundation_state']['deactivation'] = [ $file, $callback ]; }
function apply_filters( $tag, $value, ...$args ) { return isset( $GLOBALS['foundation_state']['filters'][ $tag ] ) ? ( $GLOBALS['foundation_state']['filters'][ $tag ] )( $value, ...$args ) : $value; }
function trailingslashit( $path ) { return rtrim( $path, '/\\' ) . '/'; }
function plugin_dir_path( $file ) { return trailingslashit( dirname( $file ) ); }
function plugin_dir_url( $file ) { return 'https://example.test/wp-content/plugins/plugin-name/'; }
function plugin_basename( $file ) { return 'plugin-name/' . basename( $file ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function home_url() { return 'https://example.test'; }
function wp_create_nonce( $action ) { return $action . '-' . ++$GLOBALS['foundation_state']['nonces']; }
function load_plugin_textdomain( ...$args ) { $GLOBALS['foundation_state']['translations'][] = $args; return true; }
function wp_enqueue_style( ...$args ) { $GLOBALS['foundation_state']['styles'][] = $args; }
function wp_enqueue_script( ...$args ) { $GLOBALS['foundation_state']['scripts'][] = $args; }
function wp_localize_script( ...$args ) { $GLOBALS['foundation_state']['data'][] = $args; return true; }
function current_user_can( $capability ) { return 'manage_options' === $capability && $GLOBALS['foundation_state']['capability']; }
function wp_die( $message, $title, $args ) { throw new RuntimeException( 'WordPress die: ' . $args['response'], $args['response'] ); }
function check_ajax_referer( ...$args ) { $GLOBALS['foundation_state']['nonce_checks'][] = $args; return 1; }
function get_file_data( $file, $headers, $context = '' ) {
	++$GLOBALS['foundation_state']['version_reads'];
	preg_match( '/^\s*\*\s*Version:\s*(.+)$/m', file_get_contents( $file ), $matches );
	return [ 'Version' => trim( $matches[1] ?? '' ) ];
}
function get_option( $name, $default = false ) { return $GLOBALS['foundation_state']['options'][ $name ] ?? $default; }
function add_option( $name, $value ) { if ( array_key_exists( $name, $GLOBALS['foundation_state']['options'] ) ) { return false; } $GLOBALS['foundation_state']['options'][ $name ] = $value; return true; }
function update_option( $name, $value ) { $GLOBALS['foundation_state']['options'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['foundation_state']['options'][ $name ] ); }
function is_admin() { return $GLOBALS['foundation_state']['admin']; }
function flush_rewrite_rules() { ++$GLOBALS['foundation_state']['flushes']; }
function esc_html__( $text, $domain ) { $GLOBALS['foundation_state']['fallback_domain'] = $domain; return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function wp_kses( $output, $allowed ) { $GLOBALS['foundation_state']['allowlist'] = $allowed; return $output; }

function foundation_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}
function foundation_run( string $name, callable $test ): void {
	$test();
	++$GLOBALS['foundation_passed'];
	echo 'PASS: ' . $name . PHP_EOL;
}
function foundation_render( array $template, bool $admin = false ): string {
	ob_start();
	try {
		Template::render( $template, $admin );
		return (string) ob_get_contents();
	} finally {
		ob_end_clean();
	}
}
function foundation_remove( string $path ): void {
	if ( is_link( $path ) || is_file( $path ) ) {
		unlink( $path );
	} elseif ( is_dir( $path ) ) {
		foreach ( scandir( $path ) as $entry ) {
			if ( '.' !== $entry && '..' !== $entry ) {
				foundation_remove( $path . '/' . $entry );
			}
		}
		rmdir( $path );
	}
}

$fixture = sys_get_temp_dir() . '/boilerplate-foundation-' . bin2hex( random_bytes( 8 ) );
mkdir( $fixture );
$GLOBALS['foundation_passed'] = 0;
$exit_code = 0;
try {
	require $root . '/plugin-name.php';
	$state =& $GLOBALS['foundation_state'];

	foundation_run( 'Canonical Composer namespaces and bootstrap hooks', static function () use ( $root, &$state ) {
		$composer = json_decode( file_get_contents( $root . '/composer.json' ), true, 512, JSON_THROW_ON_ERROR );
		foundation_assert( $composer['autoload']['psr-4'] === [ 'BoilerplatePluginName\\Admin\\' => 'admin/classes/', 'BoilerplatePluginName\\Front\\' => 'public/classes/' ], 'PSR-4 mapping changed.' );
		foundation_assert( $state['actions']['plugins_loaded'][10][0] === [ PluginInit::class, 'get_instance' ], 'Bootstrap hook missing.' );
		foundation_assert( $state['activation'][1] === [ PluginInit::class, 'plugin_activate_action' ], 'Activation callback changed.' );
		foundation_assert( $state['deactivation'][1] === [ PluginInit::class, 'plugin_deactivate_action' ], 'Deactivation callback changed.' );
		foundation_assert( class_exists( Template::class ), 'Admin class did not autoload.' );
		foundation_assert( PluginInit::get_plugin_path() === BOILERPLATE_DIR_PATH, 'Path must be available before initialization.' );
	} );

	foundation_run( 'Custom manifest, longest prefix, multiple paths and idempotent registration', static function () use ( $fixture ) {
		$path = $fixture . '/loader';
		foreach ( [ 'base/Deep', 'first', 'second', 'front' ] as $dir ) { mkdir( $path . '/' . $dir, 0777, true ); }
		file_put_contents( $path . '/composer.json', json_encode( [ 'autoload' => [ 'psr-4' => [ 'FoundationFixture\\' => 'base/', 'FoundationFixture\\Deep\\' => [ 'first/', 'second/' ], 'FoundationFront\\' => 'front/' ] ] ] ) );
		file_put_contents( $path . '/base/Deep/Example.php', '<?php namespace FoundationFixture\Deep; class Example { const VALUE = "wrong"; }' );
		file_put_contents( $path . '/second/Example.php', '<?php namespace FoundationFixture\Deep; class Example { const VALUE = "specific"; }' );
		file_put_contents( $path . '/front/Example.php', '<?php namespace FoundationFront; class Example {}' );
		$before = count( spl_autoload_functions() );
		boilerplate_autoload( $path );
		boilerplate_autoload( $path );
		foundation_assert( count( spl_autoload_functions() ) === $before + 1, 'Duplicate registration.' );
		foundation_assert( \FoundationFixture\Deep\Example::VALUE === 'specific', 'Most specific namespace did not win.' );
		foundation_assert( class_exists( 'FoundationFront\\Example' ), 'Custom manifest not used.' );
		foundation_assert( ! class_exists( 'FoundationFrontOther\\Example' ), 'Prefix boundary was ignored.' );
	} );

	foundation_run( 'Missing and malformed manifests do not register loaders', static function () use ( $fixture ) {
		$path = $fixture . '/invalid';
		mkdir( $path );
		$count = count( spl_autoload_functions() );
		boilerplate_autoload( $path );
		foreach ( [ '{broken', '{"autoload":{"psr-4":"invalid"}}', '{"autoload":{"psr-4":{"Invalid\\\\":"../"}}}' ] as $manifest ) {
			file_put_contents( $path . '/composer.json', $manifest );
			boilerplate_autoload( $path );
		}
		foundation_assert( count( spl_autoload_functions() ) === $count, 'Invalid mapping registered a loader.' );
	} );

	foundation_run( 'Class lookup rejects symlink escape where supported', static function () use ( $fixture ) {
		$path = $fixture . '/escape';
		mkdir( $path . '/classes', 0777, true );
		file_put_contents( $path . '/composer.json', json_encode( [ 'autoload' => [ 'psr-4' => [ 'FoundationEscape\\' => 'classes/' ] ] ] ) );
		file_put_contents( $fixture . '/OutsideClass.php', '<?php namespace FoundationEscape; class Example {}' );
		if ( @symlink( $fixture . '/OutsideClass.php', $path . '/classes/Example.php' ) ) {
			boilerplate_autoload( $path );
			foundation_assert( ! class_exists( 'FoundationEscape\\Example' ), 'External class file was included.' );
		} else {
			echo '  SKIP symlink-specific assertion: host does not permit symlinks.' . PHP_EOL;
		}
	} );

	$instance = PluginInit::get_instance();
	foundation_run( 'Singleton, init translation hook and correct language directory', static function () use ( $instance, &$state ) {
		foundation_assert( PluginInit::get_instance() === $instance, 'Singleton changed.' );
		foundation_assert( in_array( [ $instance, 'load_plugin_text_domain' ], $state['actions']['init'][0], true ), 'Translation hook is not at init.' );
		foundation_assert( in_array( [ $instance, 'flush_rewrite_rules' ], $state['actions']['init'][99], true ), 'Flush should occur after default init callbacks.' );
		$instance->load_plugin_text_domain();
		foundation_assert( $state['translations'][0] === [ 'plugin-name', false, 'plugin-name/lang' ], 'Incorrect language directory or domain.' );
		foundation_assert( 0 === $state['nonces'], 'Nonce created too early.' );
	} );

	// Exercise actual enqueue methods against temporary bundle files, independently of Node.
	foreach ( [ 'admin', 'public' ] as $scope ) {
		foreach ( [ 'css', 'js' ] as $extension ) {
			mkdir( $fixture . '/plugin/' . $scope . '/assets/' . $extension, 0777, true );
			file_put_contents( $fixture . '/plugin/' . $scope . '/assets/' . $extension . '/' . $scope . '.min.' . $extension, 'fixture' );
		}
		mkdir( $fixture . '/plugin/' . $scope . '/templates/nested', 0777, true );
	}
	PluginInit::$plugin_path = $fixture . '/plugin/';

	foundation_run( 'Default asset handles, URLs, dependency, release version and request nonce', static function () use ( $instance, &$state ) {
		$instance->load_admin_style_and_scripts( 'settings_page_plugin-name' );
		$instance->load_public_style_and_scripts();
		foundation_assert( count( $state['styles'] ) === 2 && count( $state['scripts'] ) === 2, 'Default enqueues were not preserved.' );
		foundation_assert( $state['styles'][0][0] === 'plugin-name-admin-main-css', 'Admin CSS handle changed.' );
		foundation_assert( $state['styles'][1][0] === 'plugin-name-main-css', 'Public CSS handle changed.' );
		foundation_assert( $state['scripts'][0][0] === 'plugin-name-admin-main-js' && $state['scripts'][1][0] === 'plugin-name-main-js', 'Script handles changed.' );
		foundation_assert( str_ends_with( $state['scripts'][1][1], '/public/assets/js/public.min.js' ), 'Incorrect public asset URL.' );
		foundation_assert( $state['scripts'][0][2] === [ 'jquery' ] && true === $state['scripts'][0][4], 'Script dependencies or footer setting changed.' );
		foundation_assert( $state['scripts'][0][3] === '1.0.0' && $state['styles'][1][3] === '1.0.0', 'Asset version does not follow plugin header.' );
		foundation_assert( 1 === $state['version_reads'], 'Plugin metadata should be cached.' );
		foundation_assert( $state['data'][0][1] === 'plugin_name_global_params', 'Script object must be plugin-specific.' );
		foundation_assert( $state['data'][0][2]['nonce'] !== $state['data'][1][2]['nonce'], 'Nonce must be generated on enqueue.' );
	} );

	foundation_run( 'Optional admin and public asset filters', static function () use ( $instance, &$state ) {
		$state['filters']['boilerplate_enqueue_admin_assets'] = static fn( $enabled, $screen ) => 'allowed_screen' === $screen;
		$state['filters']['boilerplate_enqueue_public_assets'] = static fn( $enabled ) => false;
		$instance->load_admin_style_and_scripts( 'other_screen' );
		$instance->load_public_style_and_scripts();
		foundation_assert( 2 === count( $state['scripts'] ), 'Disabled scope enqueued scripts.' );
		$instance->load_admin_style_and_scripts( 'allowed_screen' );
		foundation_assert( 3 === count( $state['scripts'] ), 'Allowed screen did not enqueue scripts.' );
		$state['filters'] = [];
	} );

	foundation_run( 'Debug asset versions and safe missing-file behavior', static function () use ( $instance, $fixture, &$state ) {
		define( 'SCRIPT_DEBUG', true );
		$file = $fixture . '/plugin/admin/assets/js/admin.min.js';
		$instance->load_admin_style_and_scripts();
		foundation_assert( end( $state['scripts'] )[3] === (string) filemtime( $file ), 'Debug asset did not use modification time.' );
		foundation_assert( ! $instance->assets_exists( '../css/admin.min.css', true, true ), 'Traversal accepted.' );
		mkdir( $fixture . '/plugin/admin/assets/js/nested' );
		file_put_contents( $fixture . '/plugin/admin/assets/js/nested/helper.js', 'fixture' );
		foundation_assert( $instance->assets_exists( 'nested/helper.js', true, true ), 'Existing nested relative asset contract changed.' );
		foundation_assert( ! $instance->assets_exists( 'nonexistent.js', true, true ), 'Missing file reported as present.' );
		$count = count( $state['scripts'] );
		unlink( $file );
		$instance->load_admin_style_and_scripts();
		foundation_assert( $count === count( $state['scripts'] ), 'Missing script enqueued.' );
	} );

	foundation_run( 'Activation, rewrite flag, and installed version preservation', static function () use ( $instance, &$state ) {
		PluginInit::plugin_activate_action();
		foundation_assert( true === get_option( 'boilerplate_flush_rewrite' ) && '1.0.0' === get_option( 'boilerplate_plugin_version' ), 'Activation data incorrect.' );
		$state['admin'] = false;
		$instance->flush_rewrite_rules();
		foundation_assert( 0 === $state['flushes'], 'Public request flushed rules.' );
		$state['admin'] = true;
		$instance->flush_rewrite_rules();
		$instance->flush_rewrite_rules();
		foundation_assert( 1 === $state['flushes'] && false === get_option( 'boilerplate_flush_rewrite' ), 'Flush was not one-shot.' );
		update_option( 'boilerplate_plugin_version', '0.9.0' );
		PluginInit::plugin_activate_action();
		foundation_assert( '0.9.0' === get_option( 'boilerplate_plugin_version' ), 'Activation overwrote migration state.' );
	} );

	foundation_run( 'AJAX capability and existing nonce contract', static function () use ( &$state ) {
		PluginInit::ajax_check_referer();
		foundation_assert( $state['nonce_checks'][0] === [ 'boilerplate-nonce', 'nonce' ], 'Nonce action or field changed.' );
		$state['capability'] = false;
		try {
			PluginInit::ajax_check_referer();
			throw new LogicException( 'Unauthorized admin AJAX request was accepted.' );
		} catch ( RuntimeException $error ) {
			foundation_assert( 403 === $error->getCode(), 'Wrong authorization response.' );
		}
		foundation_assert( 1 === count( $state['nonce_checks'] ), 'Unauthorized request reached nonce validation.' );
		PluginInit::ajax_check_referer( false );
		foundation_assert( 2 === count( $state['nonce_checks'] ), 'Public request did not validate nonce.' );
		$state['capability'] = true;
	} );

	file_put_contents( $fixture . '/plugin/public/templates/nested/example.php', '<?php echo "<p>" . $template["args"]["value"] . "</p>";' );
	file_put_contents( $fixture . '/plugin/admin/templates/nested/example.php', '<?php echo "<p>admin</p>";' );
	file_put_contents( $fixture . '/plugin/private.php', '<?php echo "PRIVATE";' );
	file_put_contents( $fixture . '/plugin/public/templates/example.txt', 'not PHP' );

	foundation_run( 'Public and administrative templates retain the original args contract', static function () {
		foundation_assert( foundation_render( [ 'template' => 'nested/example.php', 'args' => [ 'value' => 'public' ] ] ) === '<p>public</p>', 'Public template args not available.' );
		foundation_assert( foundation_render( [ 'template' => 'nested/example.php' ], true ) === '<p>admin</p>', 'Admin template scope changed.' );
	} );

	foundation_run( 'Traversal, wrappers, absolute paths and invalid names rejected', static function () use ( $fixture, &$state ) {
		foreach ( [ null, [], '', '../private.php', '../../private.php', '..\\..\\private.php', '/nested/example.php', $fixture . '/plugin/private.php', 'php://filter/resource=private.php', 'nested//example.php', 'example.txt', "bad\0.php", 'missing.php' ] as $name ) {
			foundation_assert( foundation_render( [ 'template' => $name ] ) === 'Template not found', 'Invalid template was not rejected.' );
		}
		foundation_assert( 'plugin-name' === $state['fallback_domain'], 'Wrong fallback text domain.' );
		foundation_assert( foundation_render( [] ) === 'Template not found', 'Missing template key caused a failure.' );
	} );

	foundation_run( 'Template symlink escape rejected where supported', static function () use ( $fixture ) {
		$link = $fixture . '/plugin/public/templates/escape.php';
		if ( @symlink( $fixture . '/plugin/private.php', $link ) ) {
			foundation_assert( foundation_render( [ 'template' => 'escape.php' ] ) === 'Template not found', 'Escaping symlink was included.' );
		} else {
			echo '  SKIP symlink-specific assertion: host does not permit symlinks.' . PHP_EOL;
		}
	} );

	foundation_run( 'Template failures restore the original output buffer', static function () use ( $fixture ) {
		file_put_contents( $fixture . '/plugin/public/templates/failure.php', '<?php echo "partial"; ob_start(); echo "nested"; throw new RuntimeException("template failure");' );
		ob_start();
		$level = ob_get_level();
		try {
			Template::render( [ 'template' => 'failure.php' ] );
			throw new LogicException( 'Template exception disappeared.' );
		} catch ( RuntimeException $error ) {
			foundation_assert( 'template failure' === $error->getMessage(), 'Template error not propagated.' );
			foundation_assert( $level === ob_get_level() && '' === ob_get_contents(), 'Output buffer leaked.' );
		} finally {
			while ( ob_get_level() >= $level ) { ob_end_clean(); }
		}
	} );

	foundation_run( 'KSES allowlist, accessible forms and existing extension filter', static function () use ( &$state ) {
		$state['filters']['boilerplate_sanitize_output'] = static function ( $tags ) { $tags['mark'] = []; return $tags; };
		foundation_render( [ 'template' => 'nested/example.php', 'args' => [ 'value' => 'test' ] ] );
		$tags = $state['allowlist'];
		foundation_assert( isset( $tags['input']['disabled'], $tags['input']['accept'], $tags['form']['enctype'], $tags['button']['aria-controls'], $tags['div']['data-*'], $tags['fieldset'], $tags['mark'] ), 'Expected HTML attributes or extension filter missing.' );
		foundation_assert( ! isset( $tags['select']['onchange'], $tags['script'], $tags['iframe'] ), 'Unsafe HTML permitted by default.' );
	} );

	echo PHP_EOL . $GLOBALS['foundation_passed'] . ' foundation checks passed (WordPress API doubles).' . PHP_EOL;
} catch ( Throwable $error ) {
	fwrite( STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL . $error->getTraceAsString() . PHP_EOL );
	$exit_code = 1;
} finally {
	foundation_remove( $fixture );
}
exit( $exit_code );
