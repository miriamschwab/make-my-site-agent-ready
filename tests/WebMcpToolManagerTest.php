<?php
/**
 * WebMCP registration through window.toolManager (1.80.0), beside the older document.modelContext.
 *
 * Runs the real assets/webmcp.js in Node through tests/webmcp-bridge-harness.mjs, and the real inline
 * loader on its own. See WebMcpErrorsTest for why a missing Node is a failure, not a skip.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'MMSAR_VERSION' ) ) {
	define( 'MMSAR_VERSION', '9.9.9-test' );
}

if ( ! function_exists( 'rest_url' ) ) {
	/**
	 * The REST address of a route.
	 *
	 * @param string $path Route.
	 * @return string
	 */
	function rest_url( $path = '' ) {
		return 'https://example.test/wp-json/' . ltrim( $path, '/' );
	}
}

/**
 * Which API is used, what it receives, and that output matches the schema given to it.
 */
final class WebMcpToolManagerTest extends TestCase {

	/**
	 * Runs Node with JSON on stdin and returns the decoded JSON it prints.
	 *
	 * @param string[] $args  Node arguments.
	 * @param array    $input Input.
	 * @return array
	 */
	private function node( array $args, array $input ): array {
		$node = '';
		foreach ( array( '/usr/local/bin/node', '/opt/homebrew/bin/node', '/usr/bin/node' ) as $candidate ) {
			if ( is_executable( $candidate ) ) {
				$node = $candidate;
				break;
			}
		}
		$this->assertNotSame( '', $node, 'Node is needed to run the WebMCP bridge tests.' );

		$pipes   = array();
		$process = proc_open( array_merge( array( $node ), $args ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) ), $pipes );
		$this->assertIsResource( $process );
		fwrite( $pipes[0], (string) json_encode( $input ) );
		fclose( $pipes[0] );
		$out = (string) stream_get_contents( $pipes[1] );
		$err = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		proc_close( $process );

		$decoded = json_decode( $out, true );
		$this->assertIsArray( $decoded, 'Node output: ' . $out . $err );
		return $decoded;
	}

	/**
	 * @param array $scenario Harness scenario.
	 * @return array
	 */
	private function bridge( array $scenario ): array {
		return $this->node( array( __DIR__ . '/webmcp-bridge-harness.mjs' ), $scenario );
	}

	/**
	 * One API is used, never both, and a page global that only shares the name is passed over.
	 *
	 * @param string $api      What the browser has.
	 * @param string $expected The API that receives the tools.
	 */
	#[DataProvider( 'apis' )]
	public function test_registers_through_one_api( string $api, string $expected ): void {
		$received = $this->bridge(
			array(
				'api'      => $api,
				'describe' => true,
			)
		);
		foreach ( array( 'toolManager', 'modelContext' ) as $name ) {
			$this->assertCount( $name === $expected ? 2 : 0, $received[ $name ], $name );
		}
	}

	/**
	 * @return array<string, array{0:string,1:string}>
	 */
	public static function apis(): array {
		return array(
			'only the new one'               => array( 'toolManager', 'toolManager' ),
			'only the old one'               => array( 'modelContext', 'modelContext' ),
			'both'                           => array( 'both', 'toolManager' ),
			'an unrelated toolManager global' => array( 'decoy', 'modelContext' ),
		);
	}

	/**
	 * The new shape has every member the draft requires and the enum hints; nothing is left behind at
	 * the top level under the old names.
	 */
	public function test_new_shape(): void {
		$tool = $this->bridge(
			array(
				'api'      => 'toolManager',
				'describe' => true,
			)
		)['toolManager'][1];

		$this->assertSame( array( 'name', 'naturalLanguageProperties' ), array_keys( $tool ) );
		$this->assertSame( 'get_content', $tool['name'] );
		$props = $tool['naturalLanguageProperties'];
		$this->assertSame( array( 'title', 'description', 'inputSchema', 'outputSchema', 'annotations' ), array_keys( $props ) );
		$this->assertSame( 'Read a page.' . MMSAR_WebMCP::GET_CONTENT_NOTE, $props['description'] );
		$this->assertSame( array(), $props['inputSchema']['required'] );
		$this->assertSame(
			array(
				'effectHint'      => 'none',
				'outputTrustHint' => 'untrusted',
			),
			$props['annotations']
		);
	}

	/**
	 * The old shape keeps the old boolean hints, and gains nothing.
	 */
	public function test_old_shape_is_unchanged(): void {
		$tool = $this->bridge(
			array(
				'api'      => 'modelContext',
				'describe' => true,
			)
		)['modelContext'][0];
		$this->assertSame( array( 'name', 'title', 'description', 'inputSchema', 'annotations' ), array_keys( $tool ) );
		$this->assertSame(
			array(
				'readOnlyHint'         => true,
				'untrustedContentHint' => true,
			),
			$tool['annotations']
		);
	}

	/**
	 * Through toolManager every kind of output fits the schema the tool was registered with.
	 *
	 * @param array    $endpoint What the MCP endpoint does.
	 * @param string[] $keys     Keys of the object the agent gets.
	 */
	#[DataProvider( 'outputs' )]
	public function test_output_matches_the_schema( array $endpoint, array $keys ): void {
		$schema = $this->bridge(
			array(
				'api'      => 'toolManager',
				'describe' => true,
			)
		)['toolManager'][0]['naturalLanguageProperties']['outputSchema'];
		$output = $this->bridge(
			array(
				'api'      => 'toolManager',
				'endpoint' => $endpoint,
			)
		)['result'];

		$this->assertIsArray( $output );
		$this->assertSame( $keys, array_keys( $output ) );

		$matched = false;
		foreach ( $schema['anyOf'] as $branch ) {
			$matched = $matched || array() === array_diff( $branch['required'], array_keys( $output ) );
		}
		$this->assertTrue( $matched, 'No branch of the schema is satisfied.' );

		$types = array(
			'string'  => 'is_string',
			'object'  => 'is_array',
			'array'   => 'is_array',
			'number'  => 'is_int',
			'boolean' => 'is_bool',
			'null'    => 'is_null',
		);
		foreach ( $output as $key => $value ) {
			$this->assertArrayHasKey( $key, $schema['properties'] );
			$ok = false;
			foreach ( (array) $schema['properties'][ $key ]['type'] as $type ) {
				$ok = $ok || $types[ $type ]( $value );
			}
			$this->assertTrue( $ok, $key . ' has a type the schema does not allow.' );
			if ( isset( $schema['properties'][ $key ]['enum'] ) ) {
				$this->assertContains( $value, $schema['properties'][ $key ]['enum'] );
			}
		}
	}

	/**
	 * @return array<string, array{0:array,1:string[]}>
	 */
	public static function outputs(): array {
		$text    = array(
			array(
				'type' => 'text',
				'text' => 'Hello.',
			),
		);
		$failure = array( 'error', 'code', 'retryable', 'kind' );
		$ok      = static fn( array $result ) => array(
			'status' => 200,
			'body'   => array( 'result' => $result ),
		);
		return array(
			'plain text'      => array( $ok( array( 'content' => $text ) ), array( 'text' ) ),
			'structured data' => array(
				$ok(
					array(
						'content'           => $text,
						'structuredContent' => array( 'results' => array() ),
					)
				),
				array( 'text', 'structuredContent' ),
			),
			'tool error'      => array(
				$ok(
					array(
						'content' => $text,
						'isError' => true,
					)
				),
				$failure,
			),
			'rpc error'       => array(
				array(
					'status' => 200,
					'body'   => array(
						'error' => array(
							'code'    => -32000,
							'message' => 'Slow down.',
						),
					),
				),
				$failure,
			),
			'html error page' => array(
				array(
					'status' => 502,
					'body'   => '<html>',
				),
				$failure,
			),
			'unreachable'     => array( array( 'reject' => true ), $failure ),
			'cancelled'       => array( array( 'abort' => true ), $failure ),
		);
	}

	/**
	 * The old API still gets a plain-text result as a bare string.
	 */
	public function test_old_api_keeps_the_bare_string(): void {
		$result = $this->bridge(
			array(
				'endpoint' => array(
					'status' => 200,
					'body'   => array(
						'result' => array(
							'content' => array(
								array(
									'type' => 'text',
									'text' => 'Hello.',
								),
							),
						),
					),
				),
			)
		);
		$this->assertSame( 'Hello.', $result['result'] );
	}

	/**
	 * Readiness works the same through the new API, with and without the loader's resolver.
	 */
	public function test_readiness_through_tool_manager(): void {
		foreach ( array( 'loader', 'browser' ) as $ready ) {
			$this->assertSame(
				array(
					'waits'  => array( $ready ),
					'events' => array( 'available:list_content', 'available:get_content', 'settled' ),
				),
				$this->bridge(
					array(
						'api'   => 'toolManager',
						'ready' => $ready,
						'card'  => 'ok',
					)
				)
			);
		}
	}

	/**
	 * The inline loader adds the bridge where either API exists, asks that API to wait, and does
	 * nothing where neither does.
	 *
	 * @param string $setup    JavaScript that defines window, document and navigator members.
	 * @param array  $expected Number of scripts added, and which API was asked to wait.
	 */
	#[DataProvider( 'loaders' )]
	public function test_loader( string $setup, array $expected ): void {
		$runner = 'const vm=require("vm");const i=JSON.parse(require("fs").readFileSync(0,"utf8"));'
			. 'const added=[],waits=[];const api=(n)=>({registerTool(){},waitForToolsUntil(){waits.push(n);}});'
			. 'const window={},navigator={},document={createElement:()=>({setAttribute(){}}),head:{appendChild:(s)=>added.push(s)}};'
			. 'const c={window,document,navigator,api,Promise};vm.runInNewContext(i.setup+";"+i.loader,c);'
			. 'process.stdout.write(JSON.stringify([added.length,waits]));';
		$this->assertSame(
			$expected,
			$this->node(
				array( '-e', $runner ),
				array(
					'setup'  => $setup,
					'loader' => MMSAR_WebMCP::loader_code(),
				)
			)
		);
	}

	/**
	 * @return array<string, array{0:string,1:array}>
	 */
	public static function loaders(): array {
		return array(
			'neither'          => array( '', array( 0, array() ) ),
			'toolManager only' => array( 'window.toolManager=api("new")', array( 1, array( 'new' ) ) ),
			'document only'    => array( 'document.modelContext=api("old")', array( 1, array( 'old' ) ) ),
			'navigator only'   => array( 'navigator.modelContext=api("nav")', array( 1, array( 'nav' ) ) ),
			'both'             => array( 'window.toolManager=api("new");document.modelContext=api("old")', array( 1, array( 'new' ) ) ),
			'decoy global'     => array( 'window.toolManager={};document.modelContext=api("old")', array( 1, array( 'old' ) ) ),
			'decoy alone'      => array( 'window.toolManager={}', array( 0, array() ) ),
		);
	}
}
