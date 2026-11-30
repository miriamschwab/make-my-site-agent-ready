<?php
/**
 * Messages run through MMSAR_MCP::dispatch(), the way a client's request is.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'mmsar_feature_enabled' ) ) {
	/**
	 * Feature switch: only the log is on, as the other suites assume.
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	function mmsar_feature_enabled( $feature ) {
		return 'agent_log' === $feature;
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	/**
	 * Site info: a site name with the characters a YAML or JSON writer has to handle.
	 *
	 * @param string $show Field.
	 * @return string
	 */
	function get_bloginfo( $show = '' ) {
		$values = isset( $GLOBALS['mmsar_test_bloginfo'] ) ? $GLOBALS['mmsar_test_bloginfo'] : array();
		if ( isset( $values[ $show ] ) ) {
			return $values[ $show ];
		}
		return 'name' === $show ? 'Test Site' : '';
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	/**
	 * Core's slug rule, near enough for an ASCII title.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	function sanitize_title( $title ) {
		return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $title ) ), '-' );
	}
}

if ( ! defined( 'MMSAR_VERSION' ) ) {
	define( 'MMSAR_VERSION', '0.0.0-test' );
}

/**
 * A database that takes every write and answers every read with nothing.
 */
final class Mmsar_Dispatch_Test_Db {
	/**
	 * Table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Rows written.
	 *
	 * @var array
	 */
	public $rows = array();

	/**
	 * Last insert id.
	 *
	 * @var int
	 */
	public $insert_id = 1;

	/**
	 * Escape a LIKE fragment.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}

	/**
	 * Prepare: returns the query unchanged.
	 *
	 * @param string $query Query.
	 * @param mixed  ...$args Args.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		return $query;
	}

	/**
	 * Insert.
	 *
	 * @param string $table Table.
	 * @param array  $data Data.
	 * @return int
	 */
	public function insert( $table, $data ) {
		$this->rows[] = $data;
		return 1;
	}

	/**
	 * Any other call.
	 *
	 * @param string $name Method.
	 * @param array  $args Args.
	 * @return mixed
	 */
	public function __call( $name, $args ) {
		return in_array( $name, array( 'get_results', 'get_col' ), true ) ? array() : null;
	}
}

/**
 * Just the request headers dispatch() reads.
 */
final class Mmsar_Dispatch_Test_Request {
	/**
	 * Headers, keyed the way WP_REST_Request normalises them.
	 *
	 * @var array
	 */
	private $headers;

	/**
	 * Constructor.
	 *
	 * @param array $headers Headers.
	 */
	public function __construct( array $headers ) {
		$this->headers = $headers;
	}

	/**
	 * One header.
	 *
	 * @param string $name Normalised name.
	 * @return string|null
	 */
	public function get_header( $name ) {
		return isset( $this->headers[ $name ] ) ? $this->headers[ $name ] : null;
	}
}

/**
 * Dispatch-level behaviour of the MCP server.
 */
final class McpDispatchTest extends TestCase {

	protected function setUp(): void {
		wp_stub_reset();
		$GLOBALS['wpdb'] = new Mmsar_Dispatch_Test_Db();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		wp_stub_reset();
	}

	/**
	 * Run one message through the private dispatch().
	 *
	 * @param array $message JSON-RPC message.
	 * @return array|null Response.
	 */
	public static function dispatch( array $message, $request = null ) {
		$method = new ReflectionMethod( 'MMSAR_MCP', 'dispatch' );
		$method->setAccessible( true );
		return $method->invoke(
			null,
			$message,
			array(
				'surface'   => 'MCP JSON-RPC',
				'anonymize' => false,
			),
			$request
		);
	}

	/**
	 * A message in the 2026-07-28 era (its version declared in params._meta).
	 *
	 * @param string $method Method.
	 * @param array  $params Params.
	 * @return array
	 */
	public static function modern( $method, array $params = array() ) {
		$params['_meta'] = array( 'io.modelcontextprotocol/protocolVersion' => MMSAR_MCP_Era::MODERN[0] );
		return array(
			'jsonrpc' => '2.0',
			'id'      => 1,
			'method'  => $method,
			'params'  => $params,
		);
	}

	/**
	 * The headers a 2026-07-28 client sends.
	 *
	 * @param string $method Method.
	 * @param string $name   Mcp-Name value, when the method carries one.
	 * @return Mmsar_Dispatch_Test_Request
	 */
	public static function modern_request( $method, $name = '' ) {
		return new Mmsar_Dispatch_Test_Request(
			array(
				'mcp_protocol_version' => MMSAR_MCP_Era::MODERN[0],
				'mcp_method'           => $method,
				'mcp_name'             => $name,
			)
		);
	}

	public function test_templates_list_is_empty_in_the_legacy_era(): void {
		$response = self::dispatch(
			array(
				'jsonrpc' => '2.0',
				'id'      => 7,
				'method'  => 'resources/templates/list',
			)
		);
		$this->assertSame( array( 'resourceTemplates' => array() ), $response['result'] );
		$this->assertSame( 7, $response['id'] );
	}

	public function test_templates_list_carries_cache_hints_in_the_modern_era(): void {
		$response = self::dispatch( self::modern( 'resources/templates/list' ), self::modern_request( 'resources/templates/list' ) );
		$this->assertArrayNotHasKey( 'error', $response, wp_json_encode( $response ) );
		$this->assertSame( array(), $response['result']['resourceTemplates'] );
		$this->assertArrayHasKey( 'ttlMs', $response['result'] );
		$this->assertArrayHasKey( 'cacheScope', $response['result'] );
	}
}
