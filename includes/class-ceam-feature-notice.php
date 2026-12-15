<?php
/**
 * Automatic Member Feature Notice and sidebar version (0.61.0).
 *
 * Simon wanted a static notice at the very top of My Dashboard
 * when a new feature arrives, not a right-to-left scroller and
 * not another piece of routine admin. The current notice is
 * therefore bundled in code below: nobody types it, switches it
 * on for a release or remembers to switch it off afterwards.
 * Each member can dismiss it once they have read it.
 *
 * RELEASE RULE, for whoever builds the next release:
 * - A feature release that members should hear about replaces
 *   the whole current notice in current_notice(), with a new
 *   stable ID that has never been used before. That different
 *   ID is what makes the new notice appear, including to a
 *   member who dismissed the previous one.
 * - A point or bug-fix release must not change the notice ID
 *   or the notice. Bug fixes are never announced here, and a
 *   notice a member dismissed stays dismissed across them.
 * - There is only ever one current notice. This is not a news
 *   feed, a history or a manual announcements screen.
 *
 * The one setting is a default-on kill switch, following the
 * admin settings rule: whether automatic feature notices may
 * appear at all could plausibly change, but it needs no routine
 * attention and carries no notice text. [ceam_version] is
 * separate and is not switched off with the notice.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CEAM_Feature_Notice {

	/** Default-on kill switch for automatic feature notices. */
	const ENABLED_OPTION = 'ceam_feature_notices_enabled';

	/** User-meta key holding the last notice ID this member dismissed. */
	const DISMISSED_META = 'ceam_dismissed_feature_notice';

	/**
	 * Register the shortcodes and dismissal handler (0.61.0).
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'ceam_member_notice', array( __CLASS__, 'render_notice' ) );
		add_shortcode( 'ceam_version', array( __CLASS__, 'render_version' ) );
		add_action( 'admin_post_ceam_dismiss_feature_notice', array( __CLASS__, 'handle_dismissal' ) );
	}

	/**
	 * The one bundled current feature notice (0.71.0).
	 *
	 * See the release rule at the top of this file before
	 * touching anything here. This one notice announces
	 * the whole 0.71.0 For Fun release, games and Our
	 * Allstars together, so its version is the feature's
	 * own version and never the version of a later fix
	 * that happens to be installed. It names the member
	 * tick box, because the thank you page is the one
	 * part a member may want a say in. It stays hidden
	 * while the hub is switched off, and while every For
	 * Fun page is switched off too, because an empty hub
	 * is nothing worth announcing. {link} in the message is replaced by
	 * the link label. A notice may carry a direct plugin
	 * address, as this console does, or name a shortcode
	 * whose published page is found at render time.
	 *
	 * @return array id, feature_version, message, link_label
	 *               and link_shortcode.
	 */
	private static function current_notice() {
		return array(
			'id'              => 'for-fun-0.71.0',
			'feature_version' => '0.71.0',
			'message'         => __( 'New features added. For Fun now has games, Carnival Bingo, Reggie Says, countdown share cards and Our Allstars, our thank you page, see {link}. Show me on Our Allstars is on My Profile if you would rather stay off it. Version: 0.71.0', 'cosplay-event-attendees-manager' ),
			'link_label'      => __( 'the For Fun page', 'cosplay-event-attendees-manager' ),
			'link_shortcode'  => '',
			'link_url'        => CEAM_Display_Dashboards::for_fun_url(),
			'available'       => CEAM_Display_Dashboards::for_fun_enabled() && CEAM_For_Fun::any_feature_enabled(),
		);
	}

	/**
	 * Whether automatic feature notices may appear (0.61.0).
	 *
	 * On by default, so a feature announces itself with no
	 * admin at all. Only a stored 'no' turns the notices off;
	 * dismissals already recorded stay recorded either way.
	 *
	 * @return bool
	 */
	public static function notices_enabled() {
		return 'no' !== get_option( self::ENABLED_OPTION, 'yes' );
	}

	/**
	 * Whether this user is in the notice and version audience.
	 *
	 * Active CEAM members and administrators only, through the
	 * registration gate the rest of CEAM uses, with inactive
	 * checked first so an inactive account sees neither item
	 * whatever roles it holds. Logged-out visitors and pending
	 * subscribers, who hold no member role yet, see nothing.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool
	 */
	private static function in_audience( $user_id ) {
		$user_id = (int) $user_id;
		return $user_id > 0 && ! CEAM_Members::is_member_inactive( $user_id ) && CEAM_Public::user_can_register( $user_id );
	}

	/**
	 * The [ceam_member_notice] shortcode (0.61.0).
	 *
	 * Put it at the very top of the My Dashboard page content,
	 * above the stat cards and the portal. It renders the one
	 * current feature notice as static text with a Dismiss
	 * button, or nothing at all: notices switched off, anyone
	 * outside the audience, or a member who has already
	 * dismissed this exact notice ID. No scroller, no
	 * animation and no JavaScript.
	 *
	 * @return string HTML, or ''.
	 */
	public static function render_notice() {
		$user_id = get_current_user_id();
		if ( ! self::notices_enabled() || ! self::in_audience( $user_id ) ) {
			return '';
		}
		$notice = self::current_notice();
		if ( isset( $notice['available'] ) && ! $notice['available'] ) {
			return '';
		}
		if ( $notice['id'] === (string) get_user_meta( $user_id, self::DISMISSED_META, true ) ) {
			return '';
		}
		wp_enqueue_style( 'ceam-public' );
		// A direct plugin address wins where the notice has
		// one. Otherwise the page is found by its shortcode,
		// never a hard-coded slug. With neither, the label
		// stays plain text rather than a broken link.
		$url     = ! empty( $notice['link_url'] ) ? $notice['link_url'] : CEAM_Login_Box::page_url_for_shortcode( $notice['link_shortcode'] );
		$label   = esc_html( $notice['link_label'] );
		$link    = $url ? '<a href="' . esc_url( $url ) . '">' . $label . '</a>' : $label;
		$message = str_replace( '{link}', $link, esc_html( $notice['message'] ) );
		$out     = '<section class="ceam-feature-notice" aria-label="' . esc_attr__( 'Member notice', 'cosplay-event-attendees-manager' ) . '">';
		$out    .= '<p>' . $message . '</p>';
		$out    .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out    .= '<input type="hidden" name="action" value="ceam_dismiss_feature_notice">';
		$out    .= '<input type="hidden" name="ceam_feature_notice_id" value="' . esc_attr( $notice['id'] ) . '">';
		$out    .= wp_nonce_field( 'ceam_dismiss_feature_notice_' . $notice['id'], 'ceam_feature_notice_nonce', true, false );
		$out    .= '<button type="submit">' . esc_html__( 'Dismiss', 'cosplay-event-attendees-manager' ) . '</button>';
		$out    .= '</form></section>';
		return $out;
	}

	/**
	 * Dismiss the current feature notice for this member only.
	 *
	 * A plain nonce-protected form post, so it works without
	 * JavaScript. The dismissal is recorded only for a user in
	 * the audience, only when the submitted ID is the current
	 * notice ID exactly, and only with that notice's nonce; an
	 * absent, wrong or non-scalar ID or nonce changes nothing.
	 * Storing the ID rather than a yes is the whole mechanism:
	 * the same ID never reappears for this member, across any
	 * number of bug fixes, and a future feature's different ID
	 * does. Everybody is sent safely back where they came
	 * from, with no dismissal arguments left in the address.
	 *
	 * @return void
	 */
	public static function handle_dismissal() {
		$user_id = get_current_user_id();
		$notice  = self::current_notice();
		$id      = isset( $_POST['ceam_feature_notice_id'] ) && is_scalar( $_POST['ceam_feature_notice_id'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_feature_notice_id'] ) ) : '';
		$nonce   = isset( $_POST['ceam_feature_notice_nonce'] ) && is_scalar( $_POST['ceam_feature_notice_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_feature_notice_nonce'] ) ) : '';
		if ( self::in_audience( $user_id ) && $notice['id'] === $id && wp_verify_nonce( $nonce, 'ceam_dismiss_feature_notice_' . $notice['id'] ) ) {
			update_user_meta( $user_id, self::DISMISSED_META, $notice['id'] );
		}
		$referer  = wp_get_referer();
		$redirect = wp_validate_redirect( $referer ? $referer : '', home_url( '/' ) );
		$redirect = remove_query_arg( array( 'action', 'ceam_feature_notice_id', 'ceam_feature_notice_nonce', '_wp_http_referer' ), $redirect );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * The [ceam_version] shortcode (0.61.0).
	 *
	 * A small "CEAM 0.68.0" for below the awards in the members
	 * sidebar, read from CEAM_VERSION so every future release
	 * updates it by itself. The same audience as the notice:
	 * active CEAM members and administrators, nobody else.
	 *
	 * @return string HTML, or ''.
	 */
	public static function render_version() {
		if ( ! self::in_audience( get_current_user_id() ) ) {
			return '';
		}
		wp_enqueue_style( 'ceam-public' );
		return '<p class="ceam-version">' . esc_html( sprintf( __( 'CEAM %s', 'cosplay-event-attendees-manager' ), CEAM_VERSION ) ) . '</p>';
	}
}
