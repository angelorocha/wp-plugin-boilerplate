<?php
/**
 * Plugin initialization class.
 *
 * @package plugin-boilerplate
 */

namespace BoilerplatePluginName\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Initialize the plugin and its shared WordPress infrastructure.
 *
 * @since 1.0.0
 */
final class PluginInit {
	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	protected static ?self $instance = null;

	/**
	 * Plugin slug and text domain.
	 *
	 * @var string
	 */
	private static string $prefix = 'plugin-name';

	/**
	 * Plugin-specific JavaScript object name.
	 *
	 * @var string
	 */
	private static string $global_params_object_name = 'plugin_name_global_params';

	/**
	 * Cached plugin header version.
	 *
	 * @var string|null
	 */
	private static ?string $file_version = null;

	/**
	 * Administrative stylesheet handle suffix.
	 *
	 * @var string
	 */
	private static string $admin_css_file = '-admin-main-css';

	/**
	 * Public stylesheet handle suffix.
	 *
	 * @var string
	 */
	private static string $public_css_file = '-main-css';

	/**
	 * Administrative script handle suffix.
	 *
	 * @var string
	 */
	private static string $admin_js_file = '-admin-main-js';

	/**
	 * Public script handle suffix.
	 *
	 * @var string
	 */
	private static string $public_js_file = '-main-js';

	/**
	 * Plugin absolute path.
	 *
	 * @var string|null
	 */
	public static ?string $plugin_path = '';

	/**
	 * Plugin URL.
	 *
	 * @var string|null
	 */
	public static ?string $plugin_url = '';

	/**
	 * Nonce action for AJAX calls.
	 *
	 * @var string
	 */
	private static string $nonce = 'boilerplate-nonce';

	/**
	 * Register the lifecycle and asset hooks.
	 *
	 * @since 1.0.0
	 */
	protected function __construct() {
		if ( empty( self::$plugin_path ) ) {
			self::$plugin_path = BOILERPLATE_DIR_PATH;
		}
		if ( empty( self::$plugin_url ) ) {
			self::$plugin_url = BOILERPLATE_DIR_URL;
		}

		add_action( 'init', [ $this, 'load_plugin_text_domain' ], 0 );
		add_action( 'admin_enqueue_scripts', [ $this, 'load_admin_style_and_scripts' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'load_public_style_and_scripts' ] );
		add_action( 'init', [ $this, 'plugin_update_action' ] );
		add_action( 'init', [ $this, 'flush_rewrite_rules' ], 99 );
	}

	/**
	 * Return the singleton instance.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Validate the capability and nonce for AJAX calls.
	 *
	 * @param bool $is_admin_request Whether administrator capability is required.
	 * @return void
	 * @since 1.0.0
	 */
	public static function ajax_check_referer( bool $is_admin_request = true ): void {
		if ( $is_admin_request && ! current_user_can( 'manage_options' ) ) {
			wp_die( '', '', [ 'response' => 403 ] );
		} else {
			check_ajax_referer( self::$nonce, 'nonce' );
		}
	}

	/**
	 * Register the local translation directory at init.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function load_plugin_text_domain(): void {
		$directory = dirname( plugin_basename( BOILERPLATE_MAIN_FILE ) );
		$path      = '.' === $directory ? 'lang' : $directory . '/lang';

		// Keep bundled translations available for plugins distributed outside WordPress.org.
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
		load_plugin_textdomain( self::$prefix, false, $path );
	}

	/**
	 * Load administrative assets unless a plugin-specific filter disables them.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 * @since 1.0.0
	 */
	public function load_admin_style_and_scripts( string $hook_suffix = '' ): void {
		if ( ! apply_filters( 'boilerplate_enqueue_admin_assets', true, $hook_suffix ) ) {
			return;
		}
		$this->enqueue_assets( true );
	}

	/**
	 * Load public assets unless a plugin-specific filter disables them.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function load_public_style_and_scripts(): void {
		if ( ! apply_filters( 'boilerplate_enqueue_public_assets', true ) ) {
			return;
		}
		$this->enqueue_assets( false );
	}

	/**
	 * Enqueue the existing CSS/JS bundles and provide request-specific script data.
	 *
	 * @param bool $is_admin Whether to use the administrative assets.
	 * @return void
	 */
	private function enqueue_assets( bool $is_admin ): void {
		$scope      = $is_admin ? 'admin' : 'public';
		$css_file   = $scope . '.min.css';
		$js_file    = $scope . '.min.js';
		$css_handle = self::$prefix . ( $is_admin ? self::$admin_css_file : self::$public_css_file );
		$js_handle  = self::$prefix . ( $is_admin ? self::$admin_js_file : self::$public_js_file );
		$assets_url = self::get_plugin_url() . $scope . '/assets/';

		if ( $this->assets_exists( $css_file, false, $is_admin ) ) {
			wp_enqueue_style( $css_handle, $assets_url . 'css/' . $css_file, [], $this->asset_version( $css_file, false, $is_admin ) );
		}
		if ( $this->assets_exists( $js_file, true, $is_admin ) ) {
			wp_enqueue_script( $js_handle, $assets_url . 'js/' . $js_file, [ 'jquery' ], $this->asset_version( $js_file, true, $is_admin ), true );
			$params = [
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::$nonce ),
				'home_url' => home_url(),
			];
			wp_localize_script( $js_handle, self::$global_params_object_name, $params );
		}
	}

	/**
	 * Resolve a relative file within the existing CSS or JavaScript asset directory.
	 *
	 * @param string $file Relative asset file name.
	 * @param bool   $is_js Whether this is JavaScript.
	 * @param bool   $is_admin Whether this is an administrative asset.
	 * @return string
	 */
	private function asset_path( string $file, bool $is_js, bool $is_admin ): string {
		if ( '' === $file || str_contains( $file, "\0" ) || str_contains( $file, ':' ) ) {
			return '';
		}
		$file = str_replace( '\\', '/', $file );
		foreach ( explode( '/', $file ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return '';
			}
		}
		$base = realpath( self::get_plugin_path() . ( $is_admin ? 'admin/assets/' : 'public/assets/' ) . ( $is_js ? 'js/' : 'css/' ) );
		if ( false === $base || ! is_dir( $base ) ) {
			return '';
		}
		$path = realpath( $base . DIRECTORY_SEPARATOR . $file );
		if ( false === $path || ! is_file( $path ) ) {
			return '';
		}
		$normalize = static function ( string $value ): string {
			return '\\' === DIRECTORY_SEPARATOR ? strtolower( str_replace( '\\', '/', $value ) ) : $value;
		};
		$prefix    = rtrim( $normalize( $base ), '/' ) . '/';
		return str_starts_with( $normalize( $path ), $prefix ) ? $path : '';
	}

	/**
	 * Check whether a compiled asset exists and is readable.
	 *
	 * @param string $file Relative asset file name.
	 * @param bool   $is_js Whether this is JavaScript.
	 * @param bool   $is_admin Whether this is an administrative asset.
	 * @return bool
	 * @since 1.0.0
	 */
	public function assets_exists( string $file, bool $is_js, bool $is_admin ): bool {
		$path = $this->asset_path( $file, $is_js, $is_admin );
		return '' !== $path && is_file( $path ) && is_readable( $path );
	}

	/**
	 * Use the plugin release version, or the file modification time in script debug mode.
	 *
	 * @param string $file Relative asset file name.
	 * @param bool   $is_js Whether this is JavaScript.
	 * @param bool   $is_admin Whether this is an administrative asset.
	 * @return string|null
	 */
	private function asset_version( string $file, bool $is_js, bool $is_admin ): ?string {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) {
			$path = $this->asset_path( $file, $is_js, $is_admin );
			if ( '' !== $path && is_file( $path ) ) {
				$modified = filemtime( $path );
				if ( false !== $modified ) {
					return (string) $modified;
				}
			}
		}
		$version = self::get_plugin_version();
		return '' !== $version ? $version : null;
	}

	/**
	 * Return the absolute plugin directory, including the trailing slash.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_plugin_path(): string {
		return trailingslashit( self::$plugin_path ? self::$plugin_path : BOILERPLATE_DIR_PATH );
	}

	/**
	 * Return the plugin URL, including the trailing slash.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_plugin_url(): string {
		return trailingslashit( self::$plugin_url ? self::$plugin_url : BOILERPLATE_DIR_URL );
	}

	/**
	 * Return the plugin slug and text domain.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_plugin_prefix(): string {
		return self::$prefix;
	}

	/**
	 * Flush rewrite rules after other init callbacks have registered them.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function flush_rewrite_rules(): void {
		if ( is_admin() && get_option( 'boilerplate_flush_rewrite' ) ) {
			flush_rewrite_rules();
			delete_option( 'boilerplate_flush_rewrite' );
		}
	}

	/**
	 * Schedule a rewrite flush and record the initially installed plugin version.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function plugin_activate_action(): void {
		update_option( 'boilerplate_flush_rewrite', true );
		if ( false === get_option( 'boilerplate_plugin_version' ) ) {
			add_option( 'boilerplate_plugin_version', self::get_plugin_version() );
		}
	}

	/**
	 * Execute plugin-specific deactivation actions.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function plugin_deactivate_action(): void {
		// TODO: Implement plugin-specific deactivation actions here.
	}

	/**
	 * Execute plugin-specific updates.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function plugin_update_action(): void {
		// TODO: Implement migrations and record the version only after they succeed.
	}

	/**
	 * Read and cache the version directly from the main plugin header.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_plugin_version(): string {
		if ( null === self::$file_version ) {
			$data               = get_file_data( BOILERPLATE_MAIN_FILE, [ 'Version' => 'Version' ], 'plugin' );
			self::$file_version = (string) ( $data['Version'] ?? '' );
		}
		return self::$file_version;
	}
}
