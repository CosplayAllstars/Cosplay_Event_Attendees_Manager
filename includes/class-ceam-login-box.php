<?php
/**
 * Shared logged-out login box for member shortcodes.
 *
 * Renders the "Please log in…" notice together with a native WordPress
 * login form that returns the user to the same page after login. Used by
 * every member-only shortcode so there is one login experience, and kept
 * separate here so the [ceam_login] shortcode (0.18.4, Stage 1, part 2)
 * can reuse it. No separate CEAM authentication system is introduced;
 * WordPress remains the account authority.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CEAM_Login_Box {
	/**
	 * Register the [ceam_login] shortcode (0.18.4, Stage 1, part 2).
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'ceam_login', array( __CLASS__, 'render_login' ) );
	}

	/**
	 * Render the shared login box for a member-only shortcode.
	 *
	 * The form returns the member to the page they are on, which is the
	 * right behaviour for the seven member-only shortcodes. Callers that
	 * need a different destination (the [ceam_login] shortcode itself)
	 * pass it as $redirect instead.
	 *
	 * @param string      $message  Notice shown above the form.
	 * @param string|null $redirect URL to return to after login, or null
	 *                              for the current page.
	 * @return string
	 */
	public static function render( $message, $redirect = null ) {
		if ( null === $redirect ) {
			$redirect = home_url( '/' );
			if ( isset( $_SERVER['REQUEST_URI'] ) ) {
				$current = esc_url_raw( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
				if ( $current ) { $redirect = $current; }
			}
		}
		$out = '<div class="ceam-login-box"><div class="ceam-notice ceam-notice-info" role="status"><p>' . esc_html( $message ) . '</p></div>';
		$out .= wp_login_form( array( 'echo' => false, 'redirect' => $redirect ) );
		$out .= '</div>';
		return $out;
	}

	/**
	 * Render the [ceam_login] shortcode (0.18.4, Stage 1, part 2).
	 *
	 * Logged out: the login form. Logging in from the login page itself
	 * would return the member to the login page, so the redirect is
	 * special-cased here: an intended destination supplied as
	 * ?redirect_to=… is honoured (validated to this site), and otherwise
	 * the member lands on the dashboard (CA-My Dashboard,
	 * [ceam_member_portal]). Logging in from a member page still returns
	 * the member to that page - those pages use render() above, unchanged.
	 *
	 * Already logged in: the compact pop-out user menu (0.28.3,
	 * Simon's decision on 2026-12-08; the toggle became a small
	 * avatar with a hover dropdown in 0.28.6) over the same
	 * minimal member menu Simon chose on 2026-12-03 (dashboard /
	 * profile / registrations / log out, using only what CEAM
	 * already has). No Notifications, Blog, Followers, About or
	 * Preferences in 0.18.4 (Notifications is Stage 6).
	 *
	 * @return string
	 */
	public static function render_login() {
		wp_enqueue_style( 'ceam-public' );
		// 0.28.3: the pop-out toggle needs the public script
		// wherever [ceam_login] renders (e.g. the site header),
		// not just on the member pages that already load it.
		wp_enqueue_script( 'ceam-public' );
		if ( is_user_logged_in() ) {
			$out  = '<div class="ceam-login-box">';
			$out .= self::render_member_menu();
			$out .= '</div>';
			return $out;
		}
		$redirect = self::dashboard_url();
		if ( isset( $_GET['redirect_to'] ) ) {
			$requested = esc_url_raw( wp_unslash( $_GET['redirect_to'] ) );
			$redirect  = wp_validate_redirect( $requested, $redirect );
		}
		return self::render( __( 'Please log in to access the member area.', 'cosplay-event-attendees-manager' ), $redirect );
	}

	/**
	 * Logged-in member menu: dashboard, profile, registrations,
	 * log out - only what CEAM already has (0.18.4).
	 *
	 * 0.28.3: rendered as a compact pop-out menu (Simon's decision,
	 * 2026-12-08) instead of the .ceam-portal-links button list,
	 * which was far too big for the site header where [ceam_login]
	 * sits. Progressive enhancement: the toggle button starts
	 * hidden and the panel starts visible as a small plain list,
	 * so without JavaScript the menu is still usable;
	 * ceam-public.js unhides the button, marks the wrapper
	 * .ceam-user-menu-js and turns the panel into a dropdown
	 * (see the matching CSS in ceam-public.css).
	 *
	 * 0.28.6 (Simon's decision, 2026-12-08, after seeing 0.28.3
	 * live): the toggle is a small round avatar instead of the
	 * member's name in text - the name button rendered far too
	 * big in the header. The avatar image is
	 * CEAM_Member_Portal::get_member_image(), the same helper the
	 * portal and directory use: the member's CEAM profile image,
	 * else the configured default member icon, else the
	 * WordPress avatar. The button's accessible name is
	 * "Account menu for <display name>" and the panel gains a
	 * visible "Logged in as <display name>" header line, so the
	 * name is still available without taking header space.
	 * On hover-capable devices the dropdown opens on hover (with
	 * a short close delay); click/tap toggling, Esc-to-close and
	 * outside-click-to-close are unchanged.
	 *
	 * A link is left out when its page does not exist yet (the
	 * dashboard link falls back to the home page). Log out goes
	 * to the home page, matching the portal link.
	 *
	 * @return string
	 */
	public static function render_member_menu() {
		$items = array(
			array(
				'url'   => self::dashboard_url(),
				'label' => __( 'Dashboard', 'cosplay-event-attendees-manager' ),
			),
			array(
				'url'   => self::page_url_for_shortcode( 'ceam_member_profile' ),
				'label' => __( 'My profile', 'cosplay-event-attendees-manager' ),
			),
			array(
				'url'   => self::page_url_for_shortcode( 'ceam_my_registrations' ),
				'label' => __( 'My registrations', 'cosplay-event-attendees-manager' ),
			),
			array(
				'url'   => wp_logout_url( home_url( '/' ) ),
				'label' => __( 'Log out', 'cosplay-event-attendees-manager' ),
			),
		);
		$user = wp_get_current_user();
		$out  = '<div class="ceam-user-menu">';
		$out .= '<button type="button" class="ceam-user-menu-button" aria-expanded="false" aria-haspopup="true" aria-label="' . esc_attr( sprintf( __( 'Account menu for %s', 'cosplay-event-attendees-manager' ), $user->display_name ) ) . '" hidden>';
		$out .= '<span class="ceam-user-menu-avatar" aria-hidden="true">' . CEAM_Member_Portal::get_member_image( $user->ID, 'thumbnail', 40 ) . '</span>';
		$out .= ' <span class="ceam-user-menu-caret" aria-hidden="true">&#9662;</span>';
		$out .= '</button>';
		$out .= '<div class="ceam-user-menu-panel">';
		$out .= '<p class="ceam-user-menu-who">' . esc_html( sprintf( __( 'Logged in as %s', 'cosplay-event-attendees-manager' ), $user->display_name ) ) . '</p>';
		$out .= '<ul>';
		foreach ( $items as $item ) {
			if ( ! $item['url'] ) { continue; }
			$out .= '<li><a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a></li>';
		}
		$out .= '</ul></div></div>';
		return $out;
	}

	/**
	 * URL of the member dashboard page ([ceam_member_portal]).
	 *
	 * Falls back to the home page when no published page carries the
	 * shortcode yet, so a login from CA-Login always has somewhere
	 * safe to land.
	 *
	 * @return string
	 */
	private static function dashboard_url() {
		$url = self::page_url_for_shortcode( 'ceam_member_portal' );
		return $url ? $url : home_url( '/' );
	}

	/**
	 * URL of the published page carrying a given shortcode, or ''.
	 *
	 * Pages are found by their content, so the CA- pages keep working
	 * if Simon renames them - no page slug is hard-coded here.
	 *
	 * Public since 0.20.0: the member dashboard and the My
	 * Registrations view link to the registration pages through it.
	 *
	 * @param string $shortcode Shortcode tag without brackets.
	 * @return string
	 */
	public static function page_url_for_shortcode( $shortcode ) {
		global $wpdb;
		$like    = '%' . $wpdb->esc_like( '[' . $shortcode ) . '%';
		$page_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
			$like
		) );
		return $page_id ? get_permalink( $page_id ) : '';
	}
}
