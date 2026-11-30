<?php
/**
 * "Your Markdown needs regenerating": one notice for every setting that changes stored Markdown.
 *
 * @package Make_My_Site_Agent_Ready
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remembers why the stored Markdown is out of date, and asks an administrator to regenerate.
 *
 * Stored Markdown is rebuilt on a post save or by Regenerate All, never per request (decision 7 of
 * *Search for Agents…*, 2026-11-26). Some settings change what goes into it without any post being
 * saved, so the files stay as they were until someone presses the button. This records each such
 * change as a reason in one option, shows one notice on every wp-admin screen to users who can
 * manage options until Regenerate All runs, and offers the button in the notice itself. It can't be
 * dismissed, because the files really are out of date until then. Replaces the one-shot notice the
 * summary settings used to print.
 *
 * Triggers (each passes its own reason code to flag()):
 * - `summary`: the excerpt or description front matter switched on or off.
 * - `selector`: the Content Root Selector changed.
 * - `post_types`: the post types that get Markdown changed.
 * - `markdown`: the Markdown feature switched on.
 * - `agent_search_on` / `agent_search_off`: Search for Agents switched on or off.
 * - `agent_skills`: Agent Skills switched on or off (it decides the search documentation link).
 * - `search_provider`: the owner changed who answers the search (this plugin or Cloudflare).
 * - `search_detected`: the self-check found the answering side had changed, with nobody touching a
 *   setting.
 */
class MMSAR_Regenerate_Notice {

	/**
	 * Option: reason code => Unix time first flagged.
	 */
	const OPTION = 'mmsar_markdown_stale';

	/**
	 * Init.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
		add_action( 'update_option_mmsar_features', array( __CLASS__, 'features_changed' ), 10, 2 );
		add_action( 'update_option_llmmd_settings', array( __CLASS__, 'settings_changed' ), 10, 2 );
	}

	/**
	 * Record a reason the stored Markdown is out of date.
	 *
	 * @param string $reason Reason code.
	 * @return void
	 */
	public static function flag( $reason ) {
		$reason = sanitize_key( $reason );
		if ( '' === $reason || ! isset( self::reason_texts()[ $reason ] ) ) {
			return;
		}
		$reasons = self::reasons();
		if ( ! isset( $reasons[ $reason ] ) ) {
			$reasons[ $reason ] = time();
			update_option( self::OPTION, $reasons, false );
		}
	}

	/**
	 * Forget every reason. Called once Regenerate All has rebuilt the files.
	 *
	 * @return void
	 */
	public static function clear() {
		delete_option( self::OPTION );
	}

	/**
	 * The recorded reasons, oldest first.
	 *
	 * @return array<string, int>
	 */
	public static function reasons() {
		$reasons = get_option( self::OPTION, array() );
		if ( ! is_array( $reasons ) ) {
			return array();
		}
		$known = self::reason_texts();
		$out   = array();
		foreach ( $reasons as $code => $time ) {
			if ( is_string( $code ) && isset( $known[ $code ] ) ) {
				$out[ $code ] = (int) $time;
			}
		}
		asort( $out );
		return $out;
	}

	/**
	 * What each reason says, finishing "Your Markdown files need regenerating because …".
	 *
	 * @return array<string, string>
	 */
	public static function reason_texts() {
		return array(
			'summary'          => __( 'the summary settings (excerpt, description) changed', 'make-my-site-agent-ready' ),
			'selector'         => __( 'the Content Root Selector changed', 'make-my-site-agent-ready' ),
			'post_types'       => __( 'the post types that get Markdown changed', 'make-my-site-agent-ready' ),
			'markdown'         => __( 'Markdown was switched on', 'make-my-site-agent-ready' ),
			'agent_search_on'  => __( 'you turned on Search for Agents', 'make-my-site-agent-ready' ),
			'agent_search_off' => __( 'you turned off Search for Agents', 'make-my-site-agent-ready' ),
			'agent_skills'     => __( 'Agent Skills was switched on or off, which changes the search documentation link', 'make-my-site-agent-ready' ),
			'search_provider'  => __( 'you changed who answers Search for Agents', 'make-my-site-agent-ready' ),
			'search_detected'  => __( 'the Search for Agents check found that a different side now answers the search (nobody changed a setting)', 'make-my-site-agent-ready' ),
		);
	}

	/**
	 * The notice text for a set of reasons.
	 *
	 * @param string[] $codes Reason codes, in order.
	 * @return string Plain text, or '' for none.
	 */
	public static function message( array $codes ) {
		$texts = self::reason_texts();
		$parts = array();
		foreach ( $codes as $code ) {
			if ( isset( $texts[ $code ] ) ) {
				$parts[] = $texts[ $code ];
			}
		}
		if ( ! $parts ) {
			return '';
		}
		if ( 1 === count( $parts ) ) {
			$list = $parts[0];
		} else {
			$last = array_pop( $parts );
			/* translators: 1: a comma-separated list of reasons, 2: the last reason */
			$list = sprintf( __( '%1$s, and %2$s', 'make-my-site-agent-ready' ), implode( ', ', $parts ), $last );
		}
		/* translators: %s: why the Markdown is out of date */
		return sprintf( __( 'Your Markdown files need regenerating because %s. Until you do, agents get the old files.', 'make-my-site-agent-ready' ), $list );
	}

	/**
	 * Prints the notice with a Regenerate now button. Every wp-admin screen, manage_options only.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$message = self::message( array_keys( self::reasons() ) );
		if ( '' === $message ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Make My Site Agent-Ready:', 'make-my-site-agent-ready' ) . '</strong> ' . esc_html( $message ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0 0 .6em;">';
		echo '<input type="hidden" name="action" value="mmsar_regenerate">';
		wp_nonce_field( 'mmsar_regenerate', 'mmsar_nonce' );
		submit_button( __( 'Regenerate now', 'make-my-site-agent-ready' ), 'primary small', 'mmsar_regenerate_now', false );
		echo '</form></div>';
	}

	/**
	 * Features that change stored Markdown.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $new_value New value.
	 * @return void
	 */
	public static function features_changed( $old_value, $new_value ) {
		foreach ( self::feature_reasons( is_array( $old_value ) ? $old_value : array(), is_array( $new_value ) ? $new_value : array() ) as $reason ) {
			self::flag( $reason );
		}
	}

	/**
	 * Which reasons a change to the feature switches raises. Pure.
	 *
	 * A missing key reads as the feature's default, as mmsar_feature_enabled() reads it.
	 *
	 * @param array $before Previous `mmsar_features`.
	 * @param array $after  New `mmsar_features`.
	 * @return string[] Reason codes.
	 */
	public static function feature_reasons( array $before, array $after ) {
		$fallbacks = function_exists( 'mmsar_get_feature_keys' ) ? mmsar_get_feature_keys() : array();
		$on        = static function ( $set, $key ) use ( $fallbacks ) {
			return array_key_exists( $key, $set ) ? ! empty( $set[ $key ] ) : ! empty( $fallbacks[ $key ] );
		};
		$reasons   = array();
		if ( ! $on( $before, 'markdown' ) && $on( $after, 'markdown' ) ) {
			$reasons[] = 'markdown';
		}
		if ( $on( $before, 'agent_search' ) !== $on( $after, 'agent_search' ) ) {
			$reasons[] = $on( $after, 'agent_search' ) ? 'agent_search_on' : 'agent_search_off';
		}
		// The skills toggle only changes the Markdown while the search writes its block.
		if ( $on( $after, 'agent_search' ) && $on( $before, 'agent_skills' ) !== $on( $after, 'agent_skills' ) ) {
			$reasons[] = 'agent_skills';
		}
		return $reasons;
	}

	/**
	 * Settings that change stored Markdown.
	 *
	 * @param mixed $old_value Previous value.
	 * @param mixed $new_value New value.
	 * @return void
	 */
	public static function settings_changed( $old_value, $new_value ) {
		foreach ( self::settings_reasons( is_array( $old_value ) ? $old_value : array(), is_array( $new_value ) ? $new_value : array() ) as $reason ) {
			self::flag( $reason );
		}
	}

	/**
	 * Which reasons a change to `llmmd_settings` raises. Pure.
	 *
	 * @param array $before Previous settings.
	 * @param array $after  New settings.
	 * @return string[] Reason codes.
	 */
	public static function settings_reasons( array $before, array $after ) {
		$get     = static function ( $set, $key, $fallback ) {
			return array_key_exists( $key, $set ) ? $set[ $key ] : $fallback;
		};
		$reasons = array();
		foreach ( array( 'frontmatter_excerpt', 'frontmatter_description' ) as $key ) {
			$was = '0' !== (string) $get( $before, $key, '1' );
			$now = '0' !== (string) $get( $after, $key, '1' );
			if ( $was !== $now ) {
				$reasons[] = 'summary';
				break;
			}
		}
		if ( trim( (string) $get( $before, 'root_selector', '' ) ) !== trim( (string) $get( $after, 'root_selector', '' ) ) ) {
			$reasons[] = 'selector';
		}
		$types_old = (array) $get( $before, 'post_types', array( 'post', 'page' ) );
		$types_new = (array) $get( $after, 'post_types', array( 'post', 'page' ) );
		sort( $types_old );
		sort( $types_new );
		if ( $types_old !== $types_new ) {
			$reasons[] = 'post_types';
		}
		return $reasons;
	}
}
