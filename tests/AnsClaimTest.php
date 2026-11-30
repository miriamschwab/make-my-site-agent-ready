<?php
/**
 * Agent Name Service claims in the Agent Log (1.76.0).
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\TestCase;

/**
 * ANS proofs are recorded as a claimed name, never verified.
 */
final class AnsClaimTest extends TestCase {

	/**
	 * A self-signed test certificate whose subjectAltName holds ans://v1.0.0.agent.example.com.
	 */
	const ANS_CERT = 'MIIBqjCCAVCgAwIBAgIUfxE5UkLsGGz0hXkdyQ3/LfdgEWEwCgYIKoZIzj0EAwIwHDEaMBgGA1UEAwwRYWdlbnQuZXhhbXBsZS5jb20wHhcNMjYxMTMwMTAyMTE0WhcNMzYxMTI3MTAyMTE0WjAcMRowGAYDVQQDDBFhZ2VudC5leGFtcGxlLmNvbTBZMBMGByqGSM49AgEGCCqGSM49AwEHA0IABGBSc82gr6Sl49oWdctEFfMA4xLt945gFpoc3KVtRwEAcoSRySWDEkdOmrrZ+alCgjoTH9kN5zVsej7fqBr5THejcDBuMB0GA1UdDgQWBBS7HfLVR0IOhZ/Fv6CJXHC0O91jHzAPBgNVHRMBAf8EBTADAQH/MDwGA1UdEQQ1MDOGHmFuczovL3YxLjAuMC5hZ2VudC5leGFtcGxlLmNvbYIRYWdlbnQuZXhhbXBsZS5jb20wCgYIKoZIzj0EAwIDSAAwRQIgbxrb/F3n4zwzl8Kcv+SaWQs7aBIvRk8rFo87YCyIAQoCIQC5nEGZVL6uhAzYJxrBvaocMyHqwx17W70xUjlZHONDpw==';

	/**
	 * A self-signed test certificate with only a DNS name.
	 */
	const PLAIN_CERT = 'MIIBizCCATCgAwIBAgIUOxvx6ITO8j1hIpT53DSZxnIoC6gwCgYIKoZIzj0EAwIwHDEaMBgGA1UEAwwRcGxhaW4uZXhhbXBsZS5jb20wHhcNMjYxMTMwMTAyMTE1WhcNMzYxMTI3MTAyMTE1WjAcMRowGAYDVQQDDBFwbGFpbi5leGFtcGxlLmNvbTBZMBMGByqGSM49AgEGCCqGSM49AwEHA0IABDTlgTJgdyvbhp1iZbN2Rf9x6gtQkNAalwwu0ZTkPk4z0n/SNpr+PiwSZD3byzkvYLhoouiJyOcspyHsw+by27qjUDBOMB0GA1UdDgQWBBSMMd3cNesMaOqOl/vrP8XkHj15iTAPBgNVHRMBAf8EBTADAQH/MBwGA1UdEQQVMBOCEXBsYWluLmV4YW1wbGUuY29tMAoGCCqGSM49BAMCA0kAMEYCIQDcub3op4Woe08pVM8CU/4GiS+YK0MTdXI78BkQDdoLDQIhAMpUKgB7tmy/J/vOMlcANVzFHwSVAb68S0vIy0fazXVi';

	/**
	 * A compact JWS with these header and payload objects (the signature is not checked).
	 *
	 * @param array $header  JOSE header.
	 * @param array $payload Claims.
	 * @return string
	 */
	private static function jws( array $header, array $payload ): string {
		$enc = static function ( $data ) {
			return rtrim( strtr( base64_encode( json_encode( $data ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Building a test fixture.
		};
		return $enc( $header ) . '.' . $enc( $payload ) . '.c2ln';
	}

	/**
	 * ANS-6's required claims.
	 *
	 * @return array
	 */
	private static function ans_claims(): array {
		return array(
			'htm'                => 'GET',
			'htu'                => 'https://example.com/',
			'iat'                => 1796033645,
			'jti'                => 'a1',
			'ans_content_digest' => 'sha-256=:47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=:',
		);
	}

	public function test_ans_proof_yields_the_certificate_name(): void {
		$dpop = self::jws(
			array(
				'typ' => 'dpop+jwt',
				'alg' => 'ES256',
				'x5c' => array( self::ANS_CERT ),
			),
			self::ans_claims()
		);
		$this->assertSame( 'ans://v1.0.0.agent.example.com', MMSAR_Agent_Log_Signals::ans_name_from_dpop( $dpop ) );
	}

	public function test_plain_oauth_dpop_is_not_an_ans_claim(): void {
		$claims = self::ans_claims();
		unset( $claims['ans_content_digest'] );
		$dpop = self::jws(
			array(
				'typ' => 'dpop+jwt',
				'alg' => 'ES256',
				'x5c' => array( self::ANS_CERT ),
			),
			$claims
		);
		$this->assertSame( '', MMSAR_Agent_Log_Signals::ans_name_from_dpop( $dpop ) );
	}

	public function test_ans_proof_without_a_readable_name_is_unnamed(): void {
		$no_cert   = self::jws( array( 'typ' => 'dpop+jwt' ), self::ans_claims() );
		$plain     = self::jws( array( 'x5c' => array( self::PLAIN_CERT ) ), self::ans_claims() );
		$garbage   = self::jws( array( 'x5c' => array( 'bm90IGEgY2VydA==' ) ), self::ans_claims() );
		$not_array = self::jws( array( 'x5c' => self::ANS_CERT ), self::ans_claims() );
		foreach ( array( $no_cert, $plain, $garbage, $not_array ) as $dpop ) {
			$this->assertSame( MMSAR_Agent_Log_Signals::ANS_UNNAMED, MMSAR_Agent_Log_Signals::ans_name_from_dpop( $dpop ) );
		}
	}

	public function test_malformed_or_oversized_headers_are_ignored(): void {
		foreach ( array( '', 'not a jwt', 'a.b', '<script>.x.y', str_repeat( 'a', 20000 ) . '.b.c' ) as $dpop ) {
			$this->assertSame( '', MMSAR_Agent_Log_Signals::ans_name_from_dpop( $dpop ) );
		}
	}

	public function test_ans_is_a_signal_and_reported_per_row(): void {
		$this->assertContains( MMSAR_Agent_Log_Signals::ANS, MMSAR_Agent_Log_Signals::signals() );
		$this->assertSame( 'ans://v1.0.0.agent.example.com', MMSAR_Agent_Log_Signals::for_row( array( 'ans_name' => 'ans://v1.0.0.agent.example.com' ) )['ans_name'] );
		$this->assertSame( '', MMSAR_Agent_Log_Signals::for_row( array() )['ans_name'] );
	}
}
