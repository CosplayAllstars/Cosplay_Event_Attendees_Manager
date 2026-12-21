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
		add_filter( 'login_redirect', array( __CLASS__, 'member_login_redirect' ), 10, 3 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'member_admin_bar' ), 20 );
		// 0.90.2: the floating member menu (see render_floating_menu()).
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_floating_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_floating_menu' ) );
	}

	/**
	 * Whether the floating member menu is on (0.90.2).
	 *
	 * On by default; a site can turn the whole presentation off
	 * with the ceam_floating_menu_enabled filter and go back to
	 * placing [ceam_login] in a header widget, which is unchanged.
	 * No admin setting: where the member menu lives is a
	 * structural choice of the site design (Simon's design,
	 * 2026-12-21), not a day to day option, the same reasoning
	 * member_login_redirect() records for its own rule.
	 *
	 * @return bool
	 */
	private static function floating_menu_enabled() {
		return (bool) apply_filters( 'ceam_floating_menu_enabled', true );
	}

	/**
	 * Load the public stylesheet and script for the floating
	 * menu (0.90.2). The menu prints on every front end page,
	 * so its assets load on every front end page while it is
	 * enabled: the same files the header widget already loaded
	 * site wide before 0.90.2, through the same handles.
	 *
	 * @return void
	 */
	public static function enqueue_floating_assets() {
		if ( ! self::floating_menu_enabled() ) {
			return;
		}
		wp_enqueue_style( 'ceam-public' );
		wp_enqueue_script( 'ceam-public' );
	}

	/**
	 * The floating member menu (0.90.2, Simon's design,
	 * 2026-12-21).
	 *
	 * Until now the member menu reached the header through the
	 * [ceam_login] shortcode placed in a theme header widget.
	 * On phones in portrait the theme's mobile header did not
	 * render that widget at all, so there was no icon to open
	 * the panel (Simon, 2026-12-21: landscape had to be used
	 * to reach it), and the plugin's own phone stylesheet,
	 * written for a widget inside the theme's slide in menu,
	 * stacked the open panel vertically in the page flow.
	 * Simon's replacement: the plugin prints its own small
	 * icon, fixed in the top right corner of the screen at
	 * every width, and the panel pops out to the left and
	 * below it, for the login form and the member links alike,
	 * styled entirely by the plugin and independent of the
	 * theme's header and widget areas.
	 *
	 * The markup is the existing renderers unchanged, wrapped
	 * in .ceam-float-menu: render_member_menu() when signed
	 * in, render_login_widget() when not, with the same
	 * post login destination render_login() computes. The
	 * existing ceam-public.js wiring drives it unchanged (it
	 * binds every .ceam-user-menu on the page). Presentation
	 * lives in the 0.90.2 block of ceam-public.css. One
	 * deliberate difference from the shortcode: without
	 * JavaScript the floating panel stays hidden rather than
	 * showing in place, because a fixed overlay must never
	 * sit open over the page; the login page and any in
	 * content [ceam_login] keep the no JavaScript fallback.
	 * The plugin's own display dashboards (the /dashboards/
	 * screens) are skipped: they are presentation displays,
	 * not browsing pages.
	 *
	 * @return void
	 */
	public static function render_floating_menu() {
		if ( is_admin() || ! self::floating_menu_enabled() ) {
			return;
		}
		$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		if ( is_string( $path ) && 0 === strpos( $path, '/dashboards/' ) ) {
			return;
		}
		$out = '<div class="ceam-float-menu"><div class="ceam-login-box">';
		if ( is_user_logged_in() ) {
			$out .= self::render_member_menu();
		} else {
			$redirect = self::dashboard_url();
			if ( isset( $_GET['redirect_to'] ) ) {
				$requested = esc_url_raw( wp_unslash( $_GET['redirect_to'] ) );
				$redirect  = wp_validate_redirect( $requested, $redirect );
			}
			$out .= self::render_login_widget( $redirect );
		}
		$out .= '</div></div>';
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by the escaped renderers above.
	}

	/**
	 * Keep non-admin CEAM members out of wp-admin after login (0.59.2).
	 *
	 * CEAM's own forms already ask for the member dashboard or the
	 * page the member was on, but WordPress's direct login screen
	 * with no destination chooses wp-admin, or the wp-admin profile
	 * for a read-only account. A volunteer tester met exactly that.
	 * So for a signed-in holder of the CEAM member role who cannot
	 * manage options, a requested destination is kept only when
	 * WordPress validates it for this site and its path is neither
	 * wp-admin nor wp-login.php; anything empty, external, invalid
	 * or administrative lands on the member dashboard (home where
	 * no dashboard page is published). Safe front-end pages, their
	 * query strings and validated relative front-end destinations
	 * are preserved. Administrators, people without the member
	 * role (pending subscribers included) and a failed or invalid
	 * sign-in are returned exactly as WordPress and any earlier
	 * filter left them. This changes only where login lands: no
	 * role, capability or admin bar is touched, and there is no
	 * setting, because a member landing outside wp-admin while a
	 * safe front-end choice is kept is a structural rule rather
	 * than a site choice.
	 *
	 * @param mixed $redirect_to           Destination WordPress chose.
	 * @param mixed $requested_redirect_to Destination the login asked for.
	 * @param mixed $user                  WP_User on success, WP_Error otherwise.
	 * @return mixed
	 */
	public static function member_login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		if ( ! ( $user instanceof WP_User ) || ! $user->ID || user_can( $user, 'manage_options' ) ) {
			return $redirect_to;
		}
		if ( ! in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true ) ) {
			return $redirect_to;
		}
		if ( ! is_string( $requested_redirect_to ) || '' === trim( $requested_redirect_to ) ) {
			return self::dashboard_url();
		}
		$validated = wp_validate_redirect( $requested_redirect_to, '' );
		if ( ! is_string( $validated ) || '' === $validated ) {
			return self::dashboard_url();
		}
		$parts = parse_url( $validated );
		if ( ! is_array( $parts ) ) {
			return self::dashboard_url();
		}
		// wp_validate_redirect() also accepts any host another
		// plugin added to allowed_redirect_hosts. A member login
		// stays on this site, so an absolute destination must be
		// on the home or site host; a validated relative
		// destination has no host and is already a local path.
		if ( ! empty( $parts['host'] ) ) {
			$hosts = array();
			foreach ( array( home_url( '/' ), site_url( '/' ) ) as $site_address ) {
				$host = parse_url( $site_address, PHP_URL_HOST );
				if ( is_string( $host ) && '' !== $host ) { $hosts[] = strtolower( $host ); }
			}
			if ( ! in_array( strtolower( $parts['host'] ), $hosts, true ) ) {
				return self::dashboard_url();
			}
		}
		$path = isset( $parts['path'] ) && is_string( $parts['path'] ) ? $parts['path'] : '/';
		if ( self::is_admin_or_login_path( $path ) ) {
			return self::dashboard_url();
		}
		return $validated;
	}

	/**
	 * Whether a URL path leads to wp-admin or wp-login.php.
	 *
	 * The site's own addresses come from admin_url() and site_url(),
	 * so a site installed in a subdirectory is judged by its real
	 * paths. A wp-admin or wp-login.php segment anywhere else in
	 * the path is refused too: a member login has no business
	 * landing on another installation's admin either, and the only
	 * price is that a front-end page literally slugged wp-admin or
	 * wp-login.php cannot be a login destination. Comparison is on
	 * the path alone, so a query string merely mentioning wp-admin
	 * is untouched, and on a decoded, dot-segment-free, lower-case
	 * copy, so encoded, backslash, doubled-slash or ../ spellings
	 * of the same place cannot slip past.
	 *
	 * @param string $path URL path.
	 * @return bool
	 */
	private static function is_admin_or_login_path( $path ) {
		$normalised = self::normalise_redirect_path( $path );
		$admin_path = self::normalise_redirect_path( (string) parse_url( admin_url( '/' ), PHP_URL_PATH ) );
		if ( '' !== $admin_path && ( $normalised === $admin_path || 0 === strpos( $normalised, $admin_path . '/' ) ) ) {
			return true;
		}
		$login_path = self::normalise_redirect_path( (string) parse_url( site_url( 'wp-login.php' ), PHP_URL_PATH ) );
		if ( '' !== $login_path && $normalised === $login_path ) {
			return true;
		}
		foreach ( explode( '/', trim( $normalised, '/' ) ) as $segment ) {
			if ( 'wp-admin' === $segment || 'wp-login.php' === $segment ) { return true; }
		}
		return false;
	}

	/**
	 * One comparable spelling of a URL path: decoded, forward
	 * slashes, no empty, . or .. segments, lower case, no
	 * trailing slash. The root becomes an empty string.
	 *
	 * @param string $path URL path.
	 * @return string
	 */
	private static function normalise_redirect_path( $path ) {
		$path     = str_replace( '\\', '/', rawurldecode( (string) $path ) );
		$segments = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) { continue; }
			if ( '..' === $segment ) { array_pop( $segments ); continue; }
			$segments[] = strtolower( $segment );
		}
		return $segments ? '/' . implode( '/', $segments ) : '';
	}

	/**
	 * Hide the front-end WordPress toolbar from CEAM members (0.59.3).
	 *
	 * The owner rule is that no ordinary member should have admin,
	 * post or page access under the CEAM profile. The legacy role
	 * permissions were removed separately and 0.59.2 guards where
	 * login lands, but a read-only member could still be offered
	 * the front-end toolbar, with Dashboard and Edit Profile links
	 * into wp-admin: a volunteer tester reached wp-admin that way,
	 * and her per-user toolbar preference did not explain it. So
	 * this is decided in code, not by editing user preferences,
	 * and future members are covered as soon as they hold the role.
	 * Returning false to show_admin_bar is WordPress's recommended
	 * way to hide the toolbar. It runs at priority 20, after the
	 * default priority, so an ordinary default or preference does
	 * not casually put the toolbar back; it is not an extreme
	 * priority, and a later deliberate filter could still override
	 * it. Only a logged-in holder of the CEAM member role who
	 * cannot manage options is changed. Administrators, logged-out
	 * visitors and people without the member role, pending
	 * subscribers included, get the incoming value exactly.
	 *
	 * Hiding the toolbar removes the easy link; it does not by
	 * itself block a typed wp-admin or wp-admin/profile.php
	 * address, and WordPress does not consult this filter inside
	 * wp-admin at all. No user preference, role or capability is
	 * touched, and admin-post.php and admin-ajax.php are
	 * untouched, so CEAM forms keep working. There is no setting,
	 * because no toolbar for ordinary members while administrators
	 * keep theirs is a structural member access rule rather than
	 * behaviour an administrator would plausibly change later.
	 *
	 * @param bool $show_admin_bar Whether WordPress would show it.
	 * @return bool
	 */
	public static function member_admin_bar( $show_admin_bar ) {
		if ( ! is_user_logged_in() ) {
			return $show_admin_bar;
		}
		$user = wp_get_current_user();
		if ( ! $user || ! $user->ID || user_can( $user, 'manage_options' ) ) {
			return $show_admin_bar;
		}
		if ( in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true ) ) {
			return false;
		}
		return $show_admin_bar;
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
		$out = '<div class="ceam-login-box"><div class="ceam-notice ceam-notice--info" role="status"><p>' . esc_html( $message ) . '</p></div>';
		$out .= wp_login_form( array( 'echo' => false, 'redirect' => $redirect ) );
		$out .= '</div>';
		return $out;
	}

	/**
	 * Render the [ceam_login] shortcode (0.18.4, Stage 1, part 2).
	 *
	 * Logged out: the compact login widget (0.29.3,
	 * render_login_widget() below) - an icon toggle with the
	 * login form in a dropdown panel, because the shortcode
	 * sits in the site header, where the full inline form
	 * filled a huge vertical block. Logging in from the login page itself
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
		$out  = '<div class="ceam-login-box">';
		$out .= self::render_login_widget( $redirect );
		$out .= '</div>';
		return $out;
	}

	/**
	 * Logged-out [ceam_login] widget (0.29.3): a compact round
	 * icon toggle with the login form in a dropdown panel.
	 *
	 * Simon's instruction (2026-12-09): the shortcode sits in
	 * the site header, where render()'s full inline form
	 * filled a huge vertical block - "that Login is still
	 * huge and needs to be an icon". The widget reuses the
	 * logged-in user menu's markup pattern and classes
	 * (.ceam-user-menu / -button / -panel), so the existing
	 * ceam-public.js wiring drives it unchanged: the script
	 * unhides the toggle, marks the wrapper .ceam-user-menu-js
	 * (the CSS then makes the panel a dropdown) and provides
	 * hover-to-open on hover-capable devices, click/tap
	 * toggling with the click-while-hovering rule, Esc and
	 * outside-click close, and the 300ms mouseleave grace.
	 * The no-JavaScript fallback is the user menu's own: the
	 * toggle starts hidden and the panel starts visible, so
	 * without JavaScript the form simply shows in place, as
	 * it did before 0.29.3. The toggle mirrors the avatar
	 * toggle: a 38px round disc (here a deep-pink circle with
	 * a white person glyph, inline SVG, no external asset)
	 * plus the same caret; its accessible name is "Log in",
	 * with a screen-reader text alternative inside the button.
	 *
	 * The form itself is the same wp_login_form() call
	 * render() makes - same field names, same wp-login.php
	 * action, same redirect - so authentication behaviour is
	 * identical; only the presentation changed. (The current
	 * form has no lost-password link, so there is none to
	 * carry over.) The "Please log in to access the member
	 * area." notice moves inside the panel as a small header
	 * line - the panel pattern's equivalent of the user
	 * menu's "Logged in as" line - rather than dropping: the
	 * header appears on public pages too, where a bare form
	 * behind an icon would have no context, and the wording
	 * members know is preserved. render() itself is
	 * unchanged: the member-only shortcodes still show the
	 * full inline box in page content, where the form IS the
	 * content rather than header furniture.
	 *
	 * @param string $redirect URL to return to after login.
	 * @return string
	 */
	private static function render_login_widget( $redirect ) {
		$out  = '<div class="ceam-user-menu ceam-login-menu">';
		$out .= '<button type="button" class="ceam-user-menu-button ceam-login-menu-button" aria-expanded="false" aria-haspopup="true" aria-label="' . esc_attr__( 'Log in', 'cosplay-event-attendees-manager' ) . '" hidden>';
		$out .= '<span class="ceam-login-menu-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" focusable="false"><path fill="currentColor" d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg></span>';
		$out .= ' <span class="ceam-user-menu-caret" aria-hidden="true">&#9662;</span>';
		$out .= '<span class="screen-reader-text">' . esc_html__( 'Log in', 'cosplay-event-attendees-manager' ) . '</span>';
		$out .= '</button>';
		$out .= '<div class="ceam-user-menu-panel ceam-login-menu-panel">';
		$out .= '<p class="ceam-login-menu-note">' . esc_html( __( 'Please log in to access the member area.', 'cosplay-event-attendees-manager' ) ) . '</p>';
		$out .= wp_login_form( array( 'echo' => false, 'redirect' => $redirect ) );
		$out .= '</div></div>';
		return $out;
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
	 * 0.88.1: the panel now lays out horizontally via
	 * ceam-public.css (presentation only, markup unchanged):
	 * the who line sits inline at the left of a wrapping row
	 * of links, in the dropdown and in the no-JavaScript
	 * panel alike.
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
