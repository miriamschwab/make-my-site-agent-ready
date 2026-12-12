<?php
/**
 * Structured Field Values for HTTP (RFC 8941), the subset HTTP Message Signatures needs.
 *
 * Parses Dictionaries (with Inner Lists and Parameters) and serializes Items and Inner Lists,
 * strictly per the RFC's algorithms. Serializing what was parsed is how a signature base is built
 * (RFC 9421 section 2.5), so the two halves have to agree byte for byte.
 *
 * Values come back as PHP types: String as string, Integer as int, Decimal as float, Boolean as
 * bool, Token as MMSAR_SF_Token, Byte Sequence as MMSAR_SF_Bytes. Every member and list item is
 * array{value: mixed, params: array}; an Inner List's value is a list of those.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RFC 8941 parser and serializer.
 */
final class MMSAR_Structured_Fields {

	/**
	 * Parses a Dictionary.
	 *
	 * @param string $input Field value.
	 * @return array<string, array{value: mixed, params: array}>|null Null when it does not parse.
	 */
	public static function parse_dictionary( $input ) {
		$input = trim( (string) $input, ' ' );
		$pos   = 0;
		$len   = strlen( $input );
		$dict  = array();
		if ( 0 === $len ) {
			return $dict;
		}
		while ( $pos < $len ) {
			$key = self::parse_key( $input, $pos );
			if ( null === $key ) {
				return null;
			}
			if ( $pos < $len && '=' === $input[ $pos ] ) {
				++$pos;
				$member = self::parse_item_or_inner_list( $input, $pos );
				if ( null === $member ) {
					return null;
				}
			} else {
				$params = self::parse_parameters( $input, $pos );
				if ( null === $params ) {
					return null;
				}
				$member = array(
					'value'  => true,
					'params' => $params,
				);
			}
			$dict[ $key ] = $member;
			self::skip_ows( $input, $pos );
			if ( $pos >= $len ) {
				return $dict;
			}
			if ( ',' !== $input[ $pos ] ) {
				return null;
			}
			++$pos;
			self::skip_ows( $input, $pos );
			if ( $pos >= $len ) {
				return null;
			}
		}
		return $dict;
	}

	/**
	 * Serializes a bare Item with its Parameters.
	 *
	 * @param mixed $value  Item value.
	 * @param array $params Parameters.
	 * @return string
	 */
	public static function serialize_item( $value, array $params ) {
		return self::serialize_bare( $value ) . self::serialize_params( $params );
	}

	/**
	 * Serializes an Inner List with its Parameters.
	 *
	 * @param array $items  Items, each array{value, params}.
	 * @param array $params The list's Parameters.
	 * @return string
	 */
	public static function serialize_inner_list( array $items, array $params ) {
		$out = array();
		foreach ( $items as $item ) {
			$out[] = self::serialize_item( $item['value'], $item['params'] );
		}
		return '(' . implode( ' ', $out ) . ')' . self::serialize_params( $params );
	}

	/**
	 * Serializes Parameters.
	 *
	 * @param array $params Parameters.
	 * @return string
	 */
	private static function serialize_params( array $params ) {
		$out = '';
		foreach ( $params as $key => $value ) {
			$out .= ';' . $key;
			if ( true !== $value ) {
				$out .= '=' . self::serialize_bare( $value );
			}
		}
		return $out;
	}

	/**
	 * Serializes a bare Item.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function serialize_bare( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? '?1' : '?0';
		}
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		if ( is_float( $value ) ) {
			$text = rtrim( rtrim( number_format( round( $value, 3 ), 3, '.', '' ), '0' ), '.' );
			return false === strpos( $text, '.' ) ? $text . '.0' : $text;
		}
		if ( $value instanceof MMSAR_SF_Token ) {
			return $value->token;
		}
		if ( $value instanceof MMSAR_SF_Bytes ) {
			return ':' . base64_encode( $value->bytes ) . ':'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 8941 Byte Sequence.
		}
		return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), (string) $value ) . '"';
	}

	/**
	 * Parses an Item or an Inner List, with Parameters.
	 *
	 * @param string $input Input.
	 * @param int    $pos   Position, advanced.
	 * @return array{value: mixed, params: array}|null
	 */
	private static function parse_item_or_inner_list( $input, &$pos ) {
		if ( $pos < strlen( $input ) && '(' === $input[ $pos ] ) {
			++$pos;
			$items = array();
			$len   = strlen( $input );
			while ( $pos < $len ) {
				self::skip_sp( $input, $pos );
				if ( $pos < $len && ')' === $input[ $pos ] ) {
					++$pos;
					$params = self::parse_parameters( $input, $pos );
					return null === $params ? null : array(
						'value'  => $items,
						'params' => $params,
					);
				}
				$item = self::parse_item( $input, $pos );
				if ( null === $item ) {
					return null;
				}
				$items[] = $item;
				if ( $pos < $len && ' ' !== $input[ $pos ] && ')' !== $input[ $pos ] ) {
					return null;
				}
			}
			return null;
		}
		return self::parse_item( $input, $pos );
	}

	/**
	 * Parses an Item with Parameters.
	 *
	 * @param string $input Input.
	 * @param int    $pos   Position, advanced.
	 * @return array{value: mixed, params: array}|null
	 */
	private static function parse_item( $input, &$pos ) {
		$found = false;
		$value = self::parse_bare( $input, $pos, $found );
		if ( ! $found ) {
			return null;
		}
		$params = self::parse_parameters( $input, $pos );
		return null === $params ? null : array(
			'value'  => $value,
			'params' => $params,
		);
	}

	/**
	 * Parses Parameters.
	 *
	 * @param string $input Input.
	 * @param int    $pos   Position, advanced.
	 * @return array|null
	 */
	private static function parse_parameters( $input, &$pos ) {
		$params = array();
		$len    = strlen( $input );
		while ( $pos < $len && ';' === $input[ $pos ] ) {
			++$pos;
			self::skip_sp( $input, $pos );
			$key = self::parse_key( $input, $pos );
			if ( null === $key ) {
				return null;
			}
			$value = true;
			if ( $pos < $len && '=' === $input[ $pos ] ) {
				++$pos;
				$found = false;
				$value = self::parse_bare( $input, $pos, $found );
				if ( ! $found ) {
					return null;
				}
			}
			$params[ $key ] = $value;
		}
		return $params;
	}

	/**
	 * Parses a Key.
	 *
	 * @param string $input Input.
	 * @param int    $pos   Position, advanced.
	 * @return string|null
	 */
	private static function parse_key( $input, &$pos ) {
		if ( ! preg_match( '/\G[a-z*][a-z0-9_\-.*]*/', $input, $m, 0, $pos ) ) {
			return null;
		}
		$pos += strlen( $m[0] );
		return $m[0];
	}

	/**
	 * Parses a bare Item.
	 *
	 * @param string $input Input.
	 * @param int    $pos   Position, advanced.
	 * @param bool   $found Set true when something parsed.
	 * @return mixed
	 */
	private static function parse_bare( $input, &$pos, &$found ) {
		$found = false;
		if ( $pos >= strlen( $input ) ) {
			return null;
		}
		$c = $input[ $pos ];
		if ( '"' === $c ) {
			$out = '';
			++$pos;
			$len = strlen( $input );
			while ( $pos < $len ) {
				$ch = $input[ $pos++ ];
				if ( '\\' === $ch ) {
					if ( $pos >= $len || ( '"' !== $input[ $pos ] && '\\' !== $input[ $pos ] ) ) {
						return null;
					}
					$out .= $input[ $pos++ ];
				} elseif ( '"' === $ch ) {
					$found = true;
					return $out;
				} elseif ( ord( $ch ) < 0x20 || ord( $ch ) > 0x7e ) {
					return null;
				} else {
					$out .= $ch;
				}
			}
			return null;
		}
		if ( ':' === $c ) {
			if ( ! preg_match( '/\G:([A-Za-z0-9+\/=]*):/', $input, $m, 0, $pos ) ) {
				return null;
			}
			$bytes = base64_decode( $m[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- RFC 8941 Byte Sequence.
			if ( false === $bytes ) {
				return null;
			}
			$pos  += strlen( $m[0] );
			$found = true;
			return new MMSAR_SF_Bytes( $bytes );
		}
		if ( '?' === $c ) {
			if ( ! preg_match( '/\G\?([01])/', $input, $m, 0, $pos ) ) {
				return null;
			}
			$pos  += 2;
			$found = true;
			return '1' === $m[1];
		}
		if ( preg_match( '/\G-?\d{1,15}(\.\d{1,3})?/', $input, $m, 0, $pos ) ) {
			if ( isset( $m[1] ) && strlen( $m[0] ) - strlen( $m[1] ) - ( '-' === $m[0][0] ? 1 : 0 ) > 12 ) {
				return null;
			}
			$pos  += strlen( $m[0] );
			$found = true;
			return isset( $m[1] ) ? (float) $m[0] : (int) $m[0];
		}
		if ( preg_match( '/\G[A-Za-z*][!#$%&\'*+\-.^_`|~0-9A-Za-z:\/]*/', $input, $m, 0, $pos ) ) {
			$pos  += strlen( $m[0] );
			$found = true;
			return new MMSAR_SF_Token( $m[0] );
		}
		return null;
	}

	/**
	 * Skips spaces.
	 *
	 * @param string $input Input.
	 * @param int    $pos   Position, advanced.
	 * @return void
	 */
	private static function skip_sp( $input, &$pos ) {
		$len = strlen( $input );
		while ( $pos < $len && ' ' === $input[ $pos ] ) {
			++$pos;
		}
	}

	/**
	 * Skips optional whitespace.
	 *
	 * @param string $input Input.
	 * @param int    $pos   Position, advanced.
	 * @return void
	 */
	private static function skip_ows( $input, &$pos ) {
		$len = strlen( $input );
		while ( $pos < $len && ( ' ' === $input[ $pos ] || "\t" === $input[ $pos ] ) ) {
			++$pos;
		}
	}
}
