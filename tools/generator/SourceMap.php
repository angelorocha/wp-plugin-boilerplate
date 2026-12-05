<?php
/** Preserve valid source-map positions when renaming the single localized JS identifier. */

declare(strict_types=1);

namespace BoilerplateGenerator;

final class SourceMap {
	private const DIGITS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

	private static function decodeSegment( string $segment ): array {
		$values = [];
		$value = 0;
		$shift = 0;
		foreach ( str_split( $segment ) as $character ) {
			$digit = strpos( self::DIGITS, $character );
			if ( false === $digit || $shift > 25 ) { throw new \RuntimeException( 'Invalid source-map VLQ.' ); }
			$value |= ( $digit & 31 ) << $shift;
			if ( $digit & 32 ) { $shift += 5; continue; }
			$values[] = ( $value & 1 ? -1 : 1 ) * ( $value >> 1 );
			$value = $shift = 0;
		}
		if ( 0 !== $shift || ! in_array( count( $values ), [ 1, 4, 5 ], true ) ) { throw new \RuntimeException( 'Invalid source-map segment.' ); }
		return $values;
	}

	private static function encodeSegment( array $values ): string {
		$output = '';
		foreach ( $values as $value ) {
			$value = ( abs( $value ) << 1 ) | ( $value < 0 ? 1 : 0 );
			do {
				$digit = $value & 31;
				$value >>= 5;
				$output .= self::DIGITS[ $digit | ( $value ? 32 : 0 ) ];
			} while ( $value );
		}
		return $output;
	}

	private static function column( string $line, int $column, string $old, string $new ): int {
		// The reviewed starter scripts are ASCII, so bytes and UTF-16 columns coincide.
		if ( preg_match( '/[^\x00-\x7f]/', $line ) || $column < 0 || $column > strlen( $line ) ) {
			throw new \RuntimeException( 'Unexpected source-map column or non-ASCII starter script; rebuild the canonical assets.' );
		}
		$delta = 0;
		$offset = 0;
		while ( false !== ( $start = strpos( $line, $old, $offset ) ) ) {
			$end = $start + strlen( $old );
			if ( $column <= $start ) { break; }
			if ( $column < $end ) { return $start + $delta + min( $column - $start, strlen( $new ) ); }
			$delta += strlen( $new ) - strlen( $old );
			$offset = $end;
		}
		return $column + $delta;
	}

	public static function rename( string $data, string $compiled, string $old, string $new ): string {
		$map = FileTransformer::decode( $data );
		if ( 3 !== ( $map['version'] ?? null ) || ! is_string( $map['mappings'] ?? null ) || ! is_array( $map['sourcesContent'] ?? null ) || ! is_array( $map['names'] ?? null ) ) {
			throw new \RuntimeException( 'Unsupported starter JavaScript source map.' );
		}
		$generated = explode( "\n", $compiled );
		$sources = array_map( static fn( string $content ): array => explode( "\n", $content ), $map['sourcesContent'] );
		$source = $line = $old_original = $new_original = 0;
		$lines = explode( ';', $map['mappings'] );
		foreach ( $lines as $index => &$mapping ) {
			if ( '' === $mapping ) { continue; }
			$old_generated = $new_generated = 0;
			$segments = explode( ',', $mapping );
			foreach ( $segments as &$segment ) {
				$values = self::decodeSegment( $segment );
				$old_generated += $values[0];
				$column = self::column( $generated[$index] ?? '', $old_generated, $old, $new );
				$values[0] = $column - $new_generated;
				$new_generated = $column;
				if ( count( $values ) >= 4 ) {
					$source += $values[1];
					$line += $values[2];
					$old_original += $values[3];
					$column = self::column( $sources[$source][$line] ?? '', $old_original, $old, $new );
					$values[3] = $column - $new_original;
					$new_original = $column;
				}
				$segment = self::encodeSegment( $values );
			}
			unset( $segment );
			$mapping = implode( ',', $segments );
		}
		unset( $mapping );
		$map['mappings'] = implode( ';', $lines );
		$map['sourcesContent'] = array_map( static fn( string $content ): string => str_replace( $old, $new, $content ), $map['sourcesContent'] );
		$map['names'] = array_map( static fn( string $name ): string => $name === $old ? $new : $name, $map['names'] );
		return json_encode( $map, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
	}
}
