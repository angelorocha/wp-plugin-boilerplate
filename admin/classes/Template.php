<?php
/**
 * Class to render templates.
 *
 * @package plugin-boilerplate
 */

namespace BoilerplatePluginName\Admin;

/** Prevent direct access */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Template
 *
 * @since 1.0.0
 */
final class Template {

	/**
	 * Render a PHP template from the selected plugin template directory.
	 *
	 * @param array $template Template name and optional arguments, available as $template['args'].
	 * @param bool  $is_admin Whether to use administrative templates.
	 * @return void
	 * @throws \Throwable If the template raises an error during rendering.
	 * @since 1.0.0
	 */
	public static function render( array $template, bool $is_admin = false ): void {
		$path      = $is_admin ? 'admin' : 'public';
		$file_path = self::resolve_template( $template['template'] ?? null, $path );
		if ( null === $file_path ) {
			echo esc_html__( 'Template not found', 'plugin-name' );
			return;
		}

		$level = ob_get_level();
		ob_start();
		try {
			require $file_path;
			while ( ob_get_level() > $level + 1 ) {
				ob_end_flush();
			}
			$output = (string) ob_get_clean();
		} catch ( \Throwable $error ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			throw $error;
		}

		echo wp_kses( $output, self::sanitize_output() );
	}

	/**
	 * Accept only readable PHP files contained in the chosen template directory.
	 *
	 * @param mixed  $name Relative template name.
	 * @param string $scope Admin or public scope.
	 * @return string|null
	 */
	private static function resolve_template( mixed $name, string $scope ): ?string {
		if ( ! is_string( $name ) || '' === $name || str_contains( $name, "\0" ) ) {
			return null;
		}
		$name = str_replace( '\\', '/', $name );
		if ( str_contains( $name, ':' ) || ! str_ends_with( $name, '.php' ) ) {
			return null;
		}
		foreach ( explode( '/', $name ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return null;
			}
		}

		$root = realpath( PluginInit::get_plugin_path() );
		if ( false === $root ) {
			return null;
		}
		$expected_base = $root . DIRECTORY_SEPARATOR . $scope . DIRECTORY_SEPARATOR . 'templates';
		$base          = realpath( $expected_base );
		if ( false === $base || ! is_dir( $base ) || self::normalize_path( $base ) !== self::normalize_path( $expected_base ) ) {
			return null;
		}
		$file = realpath( $base . '/' . $name );
		if ( false === $file || ! self::is_within( $base, $file ) || ! str_ends_with( $file, '.php' ) || ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}
		return $file;
	}

	/**
	 * Compare canonical local paths with a directory boundary.
	 *
	 * @param string $base Canonical directory.
	 * @param string $path Canonical candidate path.
	 * @return bool
	 */
	private static function is_within( string $base, string $path ): bool {
		$base = rtrim( self::normalize_path( $base ), '/' ) . '/';
		return str_starts_with( self::normalize_path( $path ), $base );
	}

	/**
	 * Normalize canonical paths according to the host filesystem.
	 *
	 * @param string $path Canonical path.
	 * @return string
	 */
	private static function normalize_path( string $path ): string {
		return '\\' === DIRECTORY_SEPARATOR ? strtolower( str_replace( '\\', '/', $path ) ) : $path;
	}

	/**
	 * Sanitize html output
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public static function sanitize_output(): array {
		$allowed_tags = [
			'div'      => [
				'class'        => [],
				'id'           => [],
				'role'         => [],
				'aria-label'   => [],
				'aria-pressed' => [],
			],
			'table'    => [
				'class' => [],
				'id'    => [],
			],
			'thead'    => [
				'class' => [],
				'id'    => [],
			],
			'tr'       => [
				'class' => [],
				'id'    => [],
			],
			'td'       => [
				'class'   => [],
				'id'      => [],
				'colspan' => [],
			],
			'th'       => [ 'scope' => [] ],
			'caption'  => [ 'class' => [] ],
			'tbody'    => [
				'class' => [],
				'id'    => [],
			],
			'tfoot'    => [
				'class' => [],
				'id'    => [],
			],
			'a'        => [
				'href'         => [],
				'title'        => [],
				'class'        => [],
				'id'           => [],
				'target'       => [],
				'data-user-id' => [],
				'aria-label'   => [],
			],
			'p'        => [
				'class' => [],
				'id'    => [],
			],
			'hr'       => [],
			'ul'       => [
				'class' => [],
				'id'    => [],
			],
			'li'       => [
				'label' => [],
				'class' => [],
			],
			'h1'       => [
				'class' => [],
				'id'    => [],
			],
			'h2'       => [
				'class' => [],
				'id'    => [],
			],
			'h3'       => [
				'class' => [],
				'id'    => [],
			],
			'h4'       => [
				'class' => [],
				'id'    => [],
			],
			'u'        => [],
			'i'        => [
				'class' => [],
				'id'    => [],
			],
			'link'     => [
				'rel'  => [],
				'href' => [],
				'id'   => [],
			],
			'small'    => [],
			'pre'      => [],
			'br'       => [],
			'img'      => [
				'alt'   => [],
				'src'   => [],
				'class' => [],
				'id'    => [],
			],
			'strong'   => [
				'class' => [],
				'id'    => [],
			],
			'span'     => [
				'class'          => [],
				'id'             => [],
				'data-role-id'   => [],
				'data-role-name' => [],
				'data-user-id'   => [],
				'title'          => [],
			],
			'form'     => [
				'method' => [],
				'action' => [],
				'class'  => [],
				'id'     => [],
			],
			'label'    => [
				'for'   => [],
				'class' => [],
				'id'    => [],
			],
			'input'    => [
				'type'          => [],
				'name'          => [],
				'value'         => [],
				'id'            => [],
				'class'         => [],
				'required'      => [],
				'checked'       => [],
				'placeholder'   => [],
				'title'         => [],
				'autocomplete'  => [],
				'aria-expanded' => [],
				'aria-owns'     => [],
				'style'         => [],
			],
			'select'   => [
				'name'     => [],
				'class'    => [],
				'id'       => [],
				'required' => [],
			],
			'textarea' => [
				'name'  => [],
				'class' => [],
				'id'    => [],
				'rows'  => [],
				'cols'  => [],
			],
			'option'   => [
				'value'    => [],
				'selected' => [],
			],
			'button'   => [
				'type'      => [],
				'class'     => [],
				'id'        => [],
				'role'      => [],
				'hidefocus' => [],
			],
		];

		// Preserve the original allowlist and add common semantic and form elements.
		$allowed_tags += [
			'article'  => [],
			'aside'    => [],
			'section'  => [],
			'nav'      => [],
			'header'   => [],
			'footer'   => [],
			'main'     => [],
			'h5'       => [],
			'h6'       => [],
			'em'       => [],
			'b'        => [],
			'code'     => [],
			'ol'       => [
				'start'    => [],
				'reversed' => [],
			],
			'fieldset' => [
				'disabled' => [],
				'name'     => [],
			],
			'legend'   => [],
			'optgroup' => [
				'label'    => [],
				'disabled' => [],
			],
			'details'  => [ 'open' => [] ],
			'summary'  => [],
		];

		$common_attributes = array_fill_keys(
			[
				'class',
				'id',
				'title',
				'role',
				'hidden',
				'tabindex',
				'lang',
				'dir',
				'data-*',
				'aria-label',
				'aria-labelledby',
				'aria-describedby',
				'aria-hidden',
				'aria-expanded',
				'aria-controls',
				'aria-live',
				'aria-current',
				'aria-pressed',
				'aria-selected',
				'aria-disabled',
				'aria-required',
				'aria-invalid',
				'aria-checked',
				'aria-modal',
				'aria-haspopup',
				'aria-owns',
				'aria-busy',
				'aria-atomic',
			],
			[]
		);
		foreach ( $allowed_tags as $tag => $attributes ) {
			$allowed_tags[ $tag ] = $attributes + $common_attributes;
		}
		$form_attributes = [
			'form'     => [ 'enctype', 'autocomplete', 'novalidate' ],
			'input'    => [ 'disabled', 'readonly', 'multiple', 'min', 'max', 'step', 'minlength', 'maxlength', 'pattern', 'accept', 'size', 'inputmode', 'form' ],
			'select'   => [ 'disabled', 'multiple', 'size', 'autocomplete', 'form' ],
			'textarea' => [ 'disabled', 'readonly', 'required', 'placeholder', 'minlength', 'maxlength', 'autocomplete', 'form' ],
			'option'   => [ 'disabled', 'label' ],
			'button'   => [ 'disabled', 'name', 'value', 'form' ],
			'a'        => [ 'rel', 'download' ],
			'img'      => [ 'width', 'height', 'loading', 'decoding', 'srcset', 'sizes' ],
			'td'       => [ 'rowspan', 'headers' ],
			'th'       => [ 'rowspan', 'colspan', 'headers' ],
		];
		foreach ( $form_attributes as $tag => $attributes ) {
			$allowed_tags[ $tag ] += array_fill_keys( $attributes, [] );
		}

		return apply_filters( 'boilerplate_sanitize_output', $allowed_tags );
	}
}
