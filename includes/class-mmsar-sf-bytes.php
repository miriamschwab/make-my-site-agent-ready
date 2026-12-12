<?php
/**
 * A Structured Fields Byte Sequence (RFC 8941), for MMSAR_Structured_Fields.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A Structured Fields Byte Sequence.
 */
final class MMSAR_SF_Bytes {

	/**
	 * Raw bytes.
	 *
	 * @var string
	 */
	public $bytes;

	/**
	 * Constructor.
	 *
	 * @param string $bytes Raw bytes.
	 */
	public function __construct( $bytes ) {
		$this->bytes = (string) $bytes;
	}
}
