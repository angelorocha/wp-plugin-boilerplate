<?php
/** Derive portable plugin identifiers from a human-readable name. */

declare(strict_types=1);

namespace BoilerplateGenerator;

final class PluginIdentity {
	public readonly string $name;
	public readonly string $slug;
	public readonly string $namespace;
	public readonly string $prefix;
	public readonly string $constant;

	public function __construct( string $name ) {
		// Only names, never paths, shell syntax, control characters or header delimiters.
		if ( ! preg_match( '/\A[\p{L}\p{N}\p{M} _-]+\z/u', $name ) ) {
			throw new \InvalidArgumentException( 'Use letters, numbers, spaces, hyphens or underscores in the plugin name.' );
		}
		$name = trim( preg_replace( '/ +/', ' ', $name ) );
		if ( '' === $name || strlen( $name ) > 160 ) {
			throw new \InvalidArgumentException( 'Plugin name must contain 1 to 160 UTF-8 bytes.' );
		}
		// Deterministic Latin transliteration; no optional extensions or locale dependence.
		$groups = [
			'A' => 'ÀÁÂÃÄÅĀĂĄǍ', 'a' => 'àáâãäåāăąǎ', 'C' => 'ÇĆĈĊČ', 'c' => 'çćĉċč',
			'D' => 'ÐĎĐ', 'd' => 'ðďđ', 'E' => 'ÈÉÊËĒĔĖĘĚ', 'e' => 'èéêëēĕėęě',
			'G' => 'ĜĞĠĢ', 'g' => 'ĝğġģ', 'H' => 'ĤĦ', 'h' => 'ĥħ',
			'I' => 'ÌÍÎÏĨĪĬĮİǏ', 'i' => 'ìíîïĩīĭįıǐ', 'J' => 'Ĵ', 'j' => 'ĵ',
			'K' => 'Ķ', 'k' => 'ķ', 'L' => 'ĹĻĽŁ', 'l' => 'ĺļľł',
			'N' => 'ÑŃŅŇ', 'n' => 'ñńņň', 'O' => 'ÒÓÔÕÖØŌŎŐǑ', 'o' => 'òóôõöøōŏőǒ',
			'R' => 'ŔŖŘ', 'r' => 'ŕŗř', 'S' => 'ŚŜŞŠ', 's' => 'śŝşš',
			'T' => 'ŢŤŦ', 't' => 'ţťŧ', 'U' => 'ÙÚÛÜŨŪŬŮŰŲǓ', 'u' => 'ùúûüũūŭůűųǔ',
			'W' => 'Ŵ', 'w' => 'ŵ', 'Y' => 'ÝŸŶ', 'y' => 'ýÿŷ', 'Z' => 'ŹŻŽ', 'z' => 'źżž',
		];
		$map = [ 'Æ' => 'AE', 'æ' => 'ae', 'Œ' => 'OE', 'œ' => 'oe', 'ß' => 'ss', 'ẞ' => 'SS', 'Þ' => 'TH', 'þ' => 'th' ];
		foreach ( $groups as $ascii => $characters ) {
			foreach ( preg_split( '//u', $characters, -1, PREG_SPLIT_NO_EMPTY ) as $character ) {
				$map[ $character ] = $ascii;
			}
		}
		$ascii = preg_replace( '/\p{M}/u', '', strtr( $name, $map ) );
		if ( ! preg_match( '/\A[A-Za-z0-9 _-]+\z/D', $ascii ) ) {
			throw new \InvalidArgumentException( 'The name cannot be converted to portable Latin identifiers.' );
		}
		$words = preg_split( '/[ _-]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY );
		$slug = strtolower( implode( '-', $words ) );
		$namespace = implode( '', array_map( 'ucfirst', $words ) );
		if ( ! preg_match( '/\A[a-z][a-z0-9-]{0,49}\z/D', $slug ) || in_array( $slug, [ 'plugin-name', 'plugin-check', 'plugin-boilerplate', 'boilerplate', 'boilerplate-plugin-name', 'wp-plugin-boilerplate', 'wordpress-plugin-boilerplate' ], true ) || preg_match( '/\A(?:con|prn|aux|nul|com[0-9]|lpt[0-9])\z/i', $slug ) ) {
			throw new \InvalidArgumentException( 'Choose a unique portable slug starting with a letter (maximum 50 characters).' );
		}
		if ( 0 === strcasecmp( $namespace, 'BoilerplatePluginName' ) || 0 === strcasecmp( $namespace, 'BoilerplateGenerator' ) ) {
			throw new \InvalidArgumentException( 'The namespace is reserved for the template.' );
		}
		// PHP also reserves some names for classes, even when a namespace would parse.
		try {
			token_get_all( '<?php namespace ' . $namespace . ';', TOKEN_PARSE );
		} catch ( \ParseError $error ) {
			throw new \InvalidArgumentException( 'The generated PHP namespace is reserved.', 0, $error );
		}
		$this->name = $name;
		$this->slug = $slug;
		$this->namespace = $namespace;
		$this->prefix = str_replace( '-', '_', $slug );
		$this->constant = strtoupper( $this->prefix );
	}
}
