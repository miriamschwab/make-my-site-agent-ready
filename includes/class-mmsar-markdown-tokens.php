<?php
/**
 * The X-Markdown-Tokens header: a rough token count sent with Markdown and plain-text documents.
 *
 * From specification.website's "Per-page Markdown source endpoints" page, which recommends it so an
 * agent can decide from a HEAD request whether to put a document in its prompt whole, summarise it
 * first or skip it. Not a registered header; a growing number of agent-friendly sites send it.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Estimates and sends the token count.
 */
class MMSAR_Markdown_Tokens {

	/**
	 * A rough token count for a body: characters divided by four, rounded up.
	 *
	 * Four characters a token is OpenAI's published rule of thumb for English text. It is an
	 * estimate, not a tokenizer's count: PHP has none, and models tokenize differently anyway. Text
	 * in scripts other than Latin usually runs to more tokens than this says. Counted in
	 * characters, not bytes, so multibyte text is not inflated by its encoding.
	 *
	 * @param string $text The body as it will be sent.
	 * @return int Estimated tokens; 0 for an empty body. Negative when a filter switched it off.
	 */
	public static function estimate( $text ) {
		$text  = (string) $text;
		$chars = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
		$count = (int) ceil( $chars / 4 );

		/**
		 * Filters the token count sent in the X-Markdown-Tokens header.
		 *
		 * A site with a real tokenizer can return its own count here instead of the
		 * characters-divided-by-four estimate. Return a negative number to leave the header off.
		 *
		 * @param int    $count Estimated tokens.
		 * @param string $text  The body the count is for.
		 */
		return (int) apply_filters( 'mmsar_markdown_tokens', $count, $text );
	}

	/**
	 * Sends X-Markdown-Tokens for a body about to be served, unless the filter switched it off.
	 *
	 * @param string $text The body as it will be sent.
	 * @return void
	 */
	public static function send_header( $text ) {
		$count = self::estimate( $text );
		if ( $count >= 0 ) {
			header( 'X-Markdown-Tokens: ' . $count );
		}
	}
}
