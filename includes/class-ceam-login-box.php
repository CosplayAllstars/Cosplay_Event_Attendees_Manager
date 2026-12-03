<?php
/**
 * Shared logged-out login box for member shortcodes.
 *
 * Renders the "Please log in…" notice together with a native WordPress
 * login form that returns the user to the same page after login. Used by
 * every member-only shortcode so there is one login experience, and kept
 * separate here so the [ceam_login] shortcode (planned for 0.18.3) can
 * reuse it. No separate CEAM authentication system is introduced;
 * WordPress remains the account authority.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CEAM_Login_Box {
	public static function render( $message ) {
		$redirect = home_url( '/' );
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$current = esc_url_raw( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
			if ( $current ) { $redirect = $current; }
		}
		$out = '<div class="ceam-login-box"><div class="ceam-notice ceam-notice-info" role="status"><p>' . esc_html( $message ) . '</p></div>';
		$out .= wp_login_form( array( 'echo' => false, 'redirect' => $redirect ) );
		$out .= '</div>';
		return $out;
	}
}
