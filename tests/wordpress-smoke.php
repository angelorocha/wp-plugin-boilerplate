<?php
/** Integration checks, executed by WP-CLI in a disposable WordPress database. */
use BoilerplatePluginName\Admin\PluginInit;
use BoilerplatePluginName\Admin\Template;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() ) { exit( 1 ); }
require_once ABSPATH . 'wp-admin/includes/admin.php';
WP_CLI::log( 'WordPress ' . get_bloginfo( 'version' ) . '; PHP ' . PHP_VERSION );

function wpbb_assert( bool $condition, string $message ): void {
	if ( ! $condition ) { WP_CLI::error( $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}

$slug = $args[0] ?? '';
$entry = $slug . '/' . $slug . '.php';
wpbb_assert( is_plugin_active( $entry ), 'Plugin activation' );
wpbb_assert( is_plugin_active( 'plugin-check/plugin.php' ) || is_plugin_active( 'plugin-check/plugin-check.php' ) || count( array_filter( get_option( 'active_plugins', [] ), static fn( $file ) => str_starts_with( $file, 'plugin-check/' ) ) ) === 1, 'Plugin Check activation' );
wpbb_assert( class_exists( PluginInit::class ) && class_exists( Template::class ), 'Custom class autoloading' );
$plugin = PluginInit::get_instance();
wpbb_assert( get_option( 'boilerplate_plugin_version' ) === PluginInit::get_plugin_version(), 'Installed plugin version' );
wpbb_assert( 0 === has_action( 'init', [ $plugin, 'load_plugin_text_domain' ] ), 'Translation hook' );
$plugin->load_plugin_text_domain();
wpbb_assert( 'Translated integration probe' === __( 'Boilerplate integration translation probe', 'plugin-name' ), 'Bundled MO translation loaded by WordPress' );
wpbb_assert( 'Template not found' === __( 'Template not found', 'plugin-name' ), 'Translation fallback with real WordPress API' );

wp_set_current_user( 1 );

// The web server and WP-CLI share UID 33. A writable plugins directory alone is
// insufficient if the actual test plugin is still a read-only mount.
$installed = WP_PLUGIN_DIR . '/' . $slug;
wpbb_assert( is_dir( $installed ) && is_writable( WP_PLUGIN_DIR ) && is_writable( $installed ), 'Installed plugin and plugins directory are writable' );
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $installed, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $item ) {
	if ( $item->isDir() ) {
		wpbb_assert( is_writable( $item->getPathname() ), 'Writable installed directory: ' . $item->getFilename() );
	}
}
wpbb_assert( WP_Filesystem() && 'direct' === get_filesystem_method( [], WP_PLUGIN_DIR ), 'WordPress can use the direct filesystem in the plugins directory' );
// Exercise the real WordPress plugin deletion API on a separate disposable plugin.
$probe_name = 'wpbb-delete-probe-' . bin2hex( random_bytes( 8 ) );
$probe = WP_PLUGIN_DIR . '/' . $probe_name;
wpbb_assert( mkdir( $probe, 0755 ) && mkdir( $probe . '/nested', 0755 ), 'Create disposable deletion probe' );
wpbb_assert( false !== file_put_contents( $probe . '/probe.php', "<?php\n/** Plugin Name: Deletion Probe */\n" ) && false !== file_put_contents( $probe . '/nested/probe.txt', 'Disposable fixture' ), 'Write deletion probe files' );
$result = delete_plugins( [ $probe_name . '/probe.php' ] );
clearstatcache( true, $probe );
wpbb_assert( true === $result && ! file_exists( $probe ), 'WordPress plugin deletion removes nested files and directory' );

$plugin->load_admin_style_and_scripts( 'dashboard' );
$plugin->load_public_style_and_scripts();
foreach ( [ 'admin' => 'plugin-name-admin-main', 'public' => 'plugin-name-main' ] as $scope => $handle ) {
	wpbb_assert( wp_style_is( $handle . '-css', 'enqueued' ) && wp_script_is( $handle . '-js', 'enqueued' ), $scope . ' asset enqueue' );
	$script = wp_scripts()->registered[ $handle . '-js' ];
	wpbb_assert( in_array( 'jquery', $script->deps, true ) && str_contains( $script->extra['data'] ?? '', 'plugin_name_global_params' ), $scope . ' dependency and localized data' );
	wpbb_assert( (string) $script->ver === (string) filemtime( BOILERPLATE_DIR_PATH . $scope . '/assets/js/' . $scope . '.min.js' ), $scope . ' debug asset version' );
}
foreach ( [ false, true ] as $admin ) {
	ob_start();
	Template::render( [ 'template' => 'wpbb-test-fixture.php', 'args' => [ 'title' => '<test>' ] ], $admin );
	$html = ob_get_clean();
	wpbb_assert( str_contains( $html, '&lt;test&gt;' ) && ! str_contains( $html, 'onclick' ), 'Template rendering and KSES: ' . ( $admin ? 'admin' : 'public' ) );
}
ob_start();
Template::render( [ 'template' => '../plugin-name.php' ] );
wpbb_assert( 'Template not found' === ob_get_clean(), 'Template traversal rejected' );

// Exercise WordPress's AJAX termination path (non-AJAX invalid nonces call die()).
if ( ! defined( 'DOING_AJAX' ) ) { define( 'DOING_AJAX', true ); }
$die = static fn() => static function ( $message, $title = '', $args = [] ): void {
	throw new RuntimeException( 'WordPress rejected request', is_int( $title ) ? $title : ( is_int( $args ) ? $args : (int) ( $args['response'] ?? 500 ) ) );
};
add_filter( 'wp_die_handler', $die, PHP_INT_MAX );
add_filter( 'wp_die_ajax_handler', $die, PHP_INT_MAX );
$rejected = static function ( callable $call ): bool {
	try { $call(); } catch ( RuntimeException $error ) { return 403 === $error->getCode(); }
	return false;
};
$_REQUEST['nonce'] = wp_create_nonce( 'boilerplate-nonce' );
PluginInit::ajax_check_referer();
wpbb_assert( true, 'Administrator with valid nonce accepted' );
$_REQUEST['nonce'] = 'invalid';
wpbb_assert( $rejected( static fn() => PluginInit::ajax_check_referer( false ) ), 'Invalid nonce rejected' );
wp_set_current_user( 0 );
$_REQUEST['nonce'] = wp_create_nonce( 'boilerplate-nonce' );
wpbb_assert( $rejected( static fn() => PluginInit::ajax_check_referer() ), 'Unauthorized admin request rejected' );
PluginInit::ajax_check_referer( false );
wpbb_assert( true, 'Public request with valid nonce accepted' );
unset( $_REQUEST['nonce'] );
remove_filter( 'wp_die_handler', $die, PHP_INT_MAX );
remove_filter( 'wp_die_ajax_handler', $die, PHP_INT_MAX );
wp_set_current_user( 1 );

deactivate_plugins( $entry );
wpbb_assert( ! is_plugin_active( $entry ), 'Plugin deactivation' );
$result = activate_plugin( $entry );
wpbb_assert( ! is_wp_error( $result ) && is_plugin_active( $entry ), 'Plugin reactivation' );
wpbb_assert( (bool) get_option( 'boilerplate_flush_rewrite' ), 'Activation schedules rewrite flush' );
set_current_screen( 'dashboard' );
$plugin->flush_rewrite_rules();
wpbb_assert( false === get_option( 'boilerplate_flush_rewrite' ), 'Admin rewrite flush clears its flag' );
set_current_screen( 'front' );
WP_CLI::success( 'Real WordPress smoke checks completed.' );
