<?php
/**
 * The WebMCP bridge tells agents when its tools are registered, through waitForToolsUntil().
 *
 * Chrome 160 added document.modelContext.waitForToolsUntil(promise): agents wait for the promise
 * before reading a page's tools. The bridge registers late (after it loads and fetches the server
 * card), so the inline loader calls it early and the bridge settles the promise once every tool is
 * readable. Runs the real assets/webmcp.js in Node through tests/webmcp-bridge-harness.mjs; see
 * WebMcpErrorsTest for why a missing Node is a failure, not a skip.
 *
 * @package Make_My_Site_Agent_Ready
 */

use PHPUnit\Framework\TestCase;

/**
 * Who is told, and that the promise settles only after the tools are readable.
 */
final class WebMcpReadyTest extends TestCase {

	/**
	 * Runs the harness on one scenario.
	 *
	 * @param string $ready The ready mode: loader, browser or none.
	 * @param string $card  What fetching the server card does: ok, missing or unreachable.
	 * @return array{waits:string[],events:string[]}
	 */
	private function run_bridge( string $ready, string $card = 'ok' ): array {
		$node = '';
		foreach ( array( '/usr/local/bin/node', '/opt/homebrew/bin/node', '/usr/bin/node' ) as $candidate ) {
			if ( is_executable( $candidate ) ) {
				$node = $candidate;
				break;
			}
		}
		$this->assertNotSame( '', $node, 'Node is needed to run the WebMCP bridge tests.' );

		$pipes   = array();
		$process = proc_open( array( $node, __DIR__ . '/webmcp-bridge-harness.mjs' ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) ), $pipes );
		$this->assertIsResource( $process );

		fwrite(
			$pipes[0],
			(string) json_encode(
				array(
					'ready' => $ready,
					'card'  => $card,
				)
			)
		);
		fclose( $pipes[0] );
		$out = (string) stream_get_contents( $pipes[1] );
		$err = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		proc_close( $process );

		$decoded = json_decode( $out, true );
		$this->assertIsArray( $decoded, 'Harness output: ' . $out . $err );
		$this->assertArrayHasKey( 'events', $decoded, 'Harness output: ' . $out . $err );
		return $decoded;
	}

	/**
	 * With the loader's resolver, the bridge hands it the promise, and it settles after both tools.
	 */
	public function test_loader_resolver_settles_after_every_tool(): void {
		$this->assertSame(
			array(
				'waits'  => array( 'loader' ),
				'events' => array( 'available:list_content', 'available:get_content', 'settled' ),
			),
			$this->run_bridge( 'loader' )
		);
	}

	/**
	 * A page cached with an older loader: the bridge calls waitForToolsUntil() itself.
	 */
	public function test_without_resolver_the_bridge_asks_the_browser(): void {
		$this->assertSame(
			array(
				'waits'  => array( 'browser' ),
				'events' => array( 'available:list_content', 'available:get_content', 'settled' ),
			),
			$this->run_bridge( 'browser' )
		);
	}

	/**
	 * A browser without the method: nothing is waited on, and the tools still register.
	 */
	public function test_without_the_method_tools_still_register(): void {
		$result = $this->run_bridge( 'none' );
		$this->assertSame( array(), $result['waits'] );
		$this->assertSame( 'nothing', $result['events'][0] );
	}

	/**
	 * No server card, or no network: the promise still settles, with no tools, rather than leaving
	 * agents to wait out the browser's timeout.
	 */
	public function test_settles_when_the_card_cannot_be_read(): void {
		foreach ( array( 'missing', 'unreachable' ) as $card ) {
			$this->assertSame(
				array(
					'waits'  => array( 'loader' ),
					'events' => array( 'settled' ),
				),
				$this->run_bridge( 'loader', $card ),
				$card
			);
		}
	}
}
