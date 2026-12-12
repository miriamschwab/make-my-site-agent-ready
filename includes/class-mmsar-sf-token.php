<?php
/**
 * A Structured Fields Token (RFC 8941), for MMSAR_Structured_Fields.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A Structured Fields Token, kept apart from a String because the two serialize differently.
 */
final class MMSAR_SF_Token {

	/**
	 * The token.
	 *
	 * @var string
	 */
	public $token;

	/**
	 * Constructor.
	 *
	 * @param string $token Token.
	 */
	public function __construct( $token ) {
		$this->token = (string) $token;
	}
}
