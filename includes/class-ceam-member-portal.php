<?php
/**
 * Member profile and character capability portal.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Member_Portal {
	public function init() {
		add_shortcode( 'ceam_member_profile', array( $this, 'render_profile' ) );
		add_shortcode( 'ceam_member_portal', array( $this, 'render_portal' ) );
		add_shortcode( 'ceam_member_directory', array( $this, 'render_directory' ) );
		add_action( 'init', array( $this, 'handle_profile_save' ) );
		add_action( 'init', array( $this, 'handle_prompt_dismissal' ) );
		// 0.19.0: pretty member URLs — /members-directory/<name>/.
		add_action( 'init', array( $this, 'register_member_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_member_query_var' ) );
		add_action( 'admin_post_ceam_close_account', array( $this, 'handle_account_closure' ) );
		add_action( 'admin_menu', array( $this, 'add_admin_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_finder_assets' ) );
	}

	/**
	 * Load Leaflet on the member character finder screen only.
	 *
	 * Item 7 (live inspection): the map rendered blank grey with a pin
	 * but no base map tiles. Leaflet was enqueued inside the page
	 * callback, after the admin head had already been printed, so the
	 * Leaflet stylesheet in particular could not load in time — the
	 * classic cause of a grey map with markers but no tiles. Loading
	 * it on admin_enqueue_scripts puts the stylesheet in the head and
	 * the script in the footer, as WordPress expects. The hook for a
	 * submenu page is {parent slug}_page_{menu slug}, so here it is
	 * ceam-dashboard_page_ceam-member-finder; the $_GET['page'] check
	 * is a fallback in case the hook name ever changes.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_finder_assets( $hook ) {
		if ( 'ceam-dashboard_page_ceam-member-finder' !== $hook && ( ! isset( $_GET['page'] ) || 'ceam-member-finder' !== $_GET['page'] ) ) {
			return;
		}
		wp_enqueue_style( 'ceam-leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4' );
		wp_enqueue_script( 'ceam-leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true );
	}

	/**
	 * Mandatory profile fields, as chosen on the Event Attendees Settings page.
	 *
	 * Item 14 (live inspection): the plugin had no Settings screen, so there
	 * was nowhere to configure this. Name and email are always required
	 * because they belong to the WordPress account, so they are not listed.
	 * Nothing is mandatory by default, which keeps the current behaviour.
	 *
	 * @return array Field keys: town, postcode, biography, characters.
	 */
	public static function get_mandatory_profile_fields() {
		$fields = get_option( 'ceam_mandatory_profile_fields', array() );
		if ( ! is_array( $fields ) ) {
			return array();
		}
		return array_values( array_intersect( $fields, array( 'town', 'postcode', 'biography', 'characters' ) ) );
	}

	/**
	 * Labels for the mandatory profile fields.
	 *
	 * @return array Field key => label.
	 */
	public static function get_mandatory_profile_field_labels() {
		return array(
			'town'       => __( 'Town / city', 'cosplay-event-attendees-manager' ),
			'postcode'   => __( 'Postcode area', 'cosplay-event-attendees-manager' ),
			'biography'  => __( 'Biography', 'cosplay-event-attendees-manager' ),
			'characters' => __( 'Characters', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Default profile visibility for new profiles (0.19.0).
	 *
	 * A behaviour that could change later, so it is a Settings-screen
	 * select (Event Attendees → Settings) instead of a hard-coded
	 * value: Public, Members only or Private, defaulting to Public.
	 * Used wherever a profile is created without an explicit choice:
	 * the profile-save fallback, the profile render fallback and the
	 * Peepso port import.
	 *
	 * @return string One of 'private', 'members', 'public'.
	 */
	public static function get_default_profile_visibility() {
		$visibility = get_option( 'ceam_default_profile_visibility', 'public' );
		if ( ! in_array( $visibility, array( 'private', 'members', 'public' ), true ) ) {
			return 'public';
		}
		return $visibility;
	}

	/**
	 * Labels for the three profile visibility states.
	 *
	 * @return array Visibility value => label.
	 */
	public static function get_profile_visibility_labels() {
		return array(
			'private' => __( 'Private', 'cosplay-event-attendees-manager' ),
			'members' => __( 'Members only', 'cosplay-event-attendees-manager' ),
			'public'  => __( 'Public', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Default member icon URL (0.19.0).
	 *
	 * Shown wherever a member has no profile image — directory cards
	 * and member detail pages. The URL is a Settings-screen field so
	 * the admin can change it; this is the fallback when the setting
	 * has never been saved.
	 */
	const DEFAULT_MEMBER_ICON_URL = 'https://cosplay-allstars.co.uk/wp-content/uploads/2026/12/logo-100x100.png';

	/**
	 * The configured default member icon URL, or '' when cleared.
	 *
	 * An empty value means "no default icon": callers fall back to
	 * the WordPress default avatar (get_avatar), which is what the
	 * member detail page used before 0.19.0.
	 *
	 * @return string URL or ''.
	 */
	public static function get_default_member_icon_url() {
		$url = get_option( 'ceam_default_member_icon_url', self::DEFAULT_MEMBER_ICON_URL );
		if ( ! is_string( $url ) ) {
			return self::DEFAULT_MEMBER_ICON_URL;
		}
		return trim( $url );
	}

	/**
	 * Image for a member: their profile image, else the default icon,
	 * else the WordPress default avatar.
	 *
	 * The profile image only counts when its attachment still exists:
	 * wp_get_attachment_image() returns '' for a deleted attachment,
	 * so a member whose image was removed from the Media Library gets
	 * the default icon rather than a broken image.
	 *
	 * @param int    $user_id     WordPress user ID.
	 * @param string $size        Image size for an uploaded profile image.
	 * @param int    $avatar_size Size in pixels for the default icon / avatar.
	 * @return string <img> HTML (never empty).
	 */
	public static function get_member_image( $user_id, $size = 'thumbnail', $avatar_size = 96 ) {
		$user = get_userdata( $user_id );
		$alt  = $user ? $user->display_name : '';
		$image_id = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) );
		if ( $image_id ) {
			$image = wp_get_attachment_image( $image_id, $size, false, array( 'alt' => esc_attr( $alt ) ) );
			if ( $image ) {
				return $image;
			}
		}
		$icon_url = self::get_default_member_icon_url();
		if ( '' !== $icon_url ) {
			return '<img src="' . esc_url( $icon_url ) . '" alt="' . esc_attr( $alt ) . '" width="' . esc_attr( $avatar_size ) . '" height="' . esc_attr( $avatar_size ) . '">';
		}
		return get_avatar( $user_id, $avatar_size );
	}

	/**
	 * Profile completeness as a percentage (0.19.0, Stage 2).
	 *
	 * Name 25% + email 25% = 50%; town, postcode, biography,
	 * characters (>= 1 member_characters row), profile image and
	 * birthdate share the remaining 50% equally (8.33% each).
	 * A component only counts when it has a real value: the profile
	 * image only when its attachment still exists, the birthdate
	 * only when it is a valid date in the past.
	 *
	 * @param int $user_id User ID.
	 * @return array array( percent, parts, missing ). parts maps each
	 *               component name to 0 or its weight; missing lists
	 *               the components still to fill in.
	 */
	public static function get_profile_completeness( $user_id ) {
		$parts   = array();
		$user    = get_userdata( $user_id );
		$display = $user ? $user->display_name : '';
		$email   = $user ? $user->user_email : '';
		$parts['name']  = ( '' !== trim( (string) $display ) && 'User ' . $user_id !== $display ) ? 25.0 : 0.0;
		$parts['email'] = is_email( $email ) ? 25.0 : 0.0;
		$weight          = 50.0 / 6;
		$parts['town']   = '' !== trim( (string) get_user_meta( $user_id, 'ceam_town_city', true ) ) ? $weight : 0.0;
		$parts['postcode'] = '' !== trim( (string) get_user_meta( $user_id, 'ceam_postcode_area', true ) ) ? $weight : 0.0;
		$parts['biography'] = '' !== trim( (string) get_user_meta( $user_id, 'ceam_biography', true ) ) ? $weight : 0.0;
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$parts['characters'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) ) > 0 ? $weight : 0.0;
		$image_id = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) );
		$parts['profile_image'] = ( $image_id > 0 && wp_get_attachment_url( $image_id ) ) ? $weight : 0.0;
		$birthdate = trim( (string) get_user_meta( $user_id, 'ceam_birthdate', true ) );
		$valid_birthdate = false;
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birthdate ) ) {
			$birthdate_parts = explode( '-', $birthdate );
			$valid_birthdate = checkdate( (int) $birthdate_parts[1], (int) $birthdate_parts[2], (int) $birthdate_parts[0] ) && $birthdate <= current_time( 'Y-m-d' );
		}
		$parts['birthdate'] = $valid_birthdate ? $weight : 0.0;
		$missing = array();
		foreach ( $parts as $component => $weight_value ) {
			if ( 0.0 === $weight_value ) {
				$missing[] = $component;
			}
		}
		return array(
			'percent' => (int) round( array_sum( $parts ) ),
			'parts'   => $parts,
			'missing' => $missing,
		);
	}

	/**
	 * Labels for the completeness components, in display order.
	 *
	 * @return array Component name => label.
	 */
	public static function get_completeness_labels() {
		return array(
			'name'          => __( 'Name', 'cosplay-event-attendees-manager' ),
			'email'         => __( 'Email', 'cosplay-event-attendees-manager' ),
			'town'          => __( 'Town / city', 'cosplay-event-attendees-manager' ),
			'postcode'      => __( 'Postcode area', 'cosplay-event-attendees-manager' ),
			'biography'     => __( 'Biography', 'cosplay-event-attendees-manager' ),
			'characters'    => __( 'Characters', 'cosplay-event-attendees-manager' ),
			'profile_image' => __( 'Profile image', 'cosplay-event-attendees-manager' ),
			'birthdate'     => __( 'Birthdate', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Dismiss the first-login profile prompt permanently.
	 *
	 * The link carries a nonce, so dismissing is a deliberate click,
	 * not a stray GET. After dismissal the prompt never shows again
	 * for that member, even while their profile is still incomplete.
	 *
	 * @return void
	 */
	public function handle_prompt_dismissal() {
		if ( ! is_user_logged_in() || ! isset( $_GET['ceam_dismiss_profile_prompt'] ) || '1' !== $_GET['ceam_dismiss_profile_prompt'] ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'ceam_dismiss_profile_prompt' ) ) {
			return;
		}
		update_user_meta( get_current_user_id(), 'ceam_profile_prompt_dismissed', '1' );
		wp_safe_redirect( remove_query_arg( array( 'ceam_dismiss_profile_prompt', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Handle a profile-image upload for a member (shared, 0.21.0).
	 *
	 * Extracted unchanged from handle_profile_save() so the admin
	 * edit form on the Members screen uses the same rule: JPG, PNG
	 * or WebP, no larger than 5 MB; anything else is deleted again.
	 * Returns true when an upload was attempted and failed, false
	 * when there was no file or the upload succeeded.
	 *
	 * @param int $user_id User ID.
	 * @return bool True when the upload failed.
	 */
	public static function handle_profile_image_upload( $user_id ) {
		if ( empty( $_FILES['ceam_profile_image']['name'] ) ) {
			return false;
		}
		$max_image_size = 5 * MB_IN_BYTES;
		if ( ! empty( $_FILES['ceam_profile_image']['size'] ) && (int) $_FILES['ceam_profile_image']['size'] > $max_image_size ) {
			return true;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$upload = media_handle_upload( 'ceam_profile_image', 0 );
		if ( is_wp_error( $upload ) ) {
			return true;
		}
		$mime = get_post_mime_type( $upload );
		if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			update_user_meta( $user_id, 'ceam_profile_image_id', absint( $upload ) );
			return false;
		}
		wp_delete_attachment( $upload, true );
		return true;
	}

	/**
	 * Save a member's character capabilities (0.21.0, Stage 4).
	 *
	 * Replaces the old delete-everything-and-re-insert: only rows
	 * for characters that are currently active and no longer ticked
	 * are deleted, and only newly ticked characters are inserted.
	 * A row that is re-saved unchanged keeps its original
	 * created_at, so the claim date is real instead of the last
	 * save date. Rows for archived characters are left alone —
	 * neither the member form nor the admin edit form lists them,
	 * so nobody unticked them; deleting them would silently drop
	 * a character from the profile on the next save.
	 *
	 * @param int   $user_id User ID.
	 * @param array $character_ids Character IDs the member can portray.
	 * @return bool True when the save succeeded.
	 */
	public static function save_member_characters( $user_id, $character_ids ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$character_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $character_ids ) ) ) );
		$ticked_active = array();
		if ( $character_ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $character_ids ), '%d' ) );
			$ticked_active = array_map( 'absint', $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM {$tables['characters']} WHERE status = 'active' AND id IN ({$placeholders})",
				$character_ids
			) ) );
		}
		$existing = $wpdb->get_results( $wpdb->prepare(
			"SELECT mc.character_id, c.status FROM {$tables['member_characters']} mc LEFT JOIN {$tables['characters']} c ON c.id = mc.character_id WHERE mc.user_id = %d",
			$user_id
		) );
		$existing_ids = array();
		$deletable    = array();
		foreach ( $existing as $row ) {
			$existing_ids[ (int) $row->character_id ] = true;
			// Only a row for a currently active character can be
			// unticked. An archived character (or an orphaned row
			// whose character is gone) is never deleted here.
			if ( 'active' === $row->status && ! in_array( (int) $row->character_id, $ticked_active, true ) ) {
				$deletable[] = (int) $row->character_id;
			}
		}
		$wpdb->query( 'START TRANSACTION' );
		$save_ok = true;
		foreach ( $deletable as $character_id ) {
			$deleted = $wpdb->delete( $tables['member_characters'], array( 'user_id' => $user_id, 'character_id' => $character_id ), array( '%d', '%d' ) );
			if ( false === $deleted ) {
				$save_ok = false;
				break;
			}
		}
		if ( $save_ok ) {
			foreach ( $ticked_active as $character_id ) {
				if ( isset( $existing_ids[ $character_id ] ) ) {
					continue;
				}
				$inserted = $wpdb->insert(
					$tables['member_characters'],
					array( 'user_id' => $user_id, 'character_id' => $character_id, 'created_at' => current_time( 'mysql' ) ),
					array( '%d', '%d', '%s' )
				);
				if ( false === $inserted ) {
					$save_ok = false;
					break;
				}
			}
		}
		if ( $save_ok ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		return $save_ok;
	}

	/**
	 * Carry out an account closure (0.19.0 rules, shared in 0.21.0).
	 *
	 * The data rules are exactly the 0.19.0 self-closure rules, and
	 * both the member's own closure and the admin-initiated closure
	 * on the Members screen run through here, so they cannot drift
	 * apart: the member_characters rows are deleted, then
	 * wp_delete_user() removes the user and all user meta. What
	 * survives: registrations and daily allocations keep their
	 * user_id (shown as "User N"), catalogue characters are
	 * untouched, and posts are reassigned to the first
	 * administrator. (The characters table has no creator column,
	 * so there is no creator association to remove in code — the
	 * characters themselves simply stay.)
	 *
	 * @param int $user_id User ID to close.
	 * @return bool True when the user existed and was deleted.
	 */
	public static function close_account( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$wpdb->delete( $tables['member_characters'], array( 'user_id' => $user_id ), array( '%d' ) );
		$admins = get_users( array( 'role__in' => array( 'administrator' ), 'orderby' => 'registered', 'order' => 'ASC', 'number' => 1 ) );
		$reassign = $admins ? (int) $admins[0]->ID : 0;
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		return (bool) wp_delete_user( $user_id, $reassign );
	}

	public function handle_profile_save() {
		if ( ! is_user_logged_in() || empty( $_POST['ceam_profile_save'] ) ) {
			return;
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html__( 'Member profile data is temporarily unavailable because the database upgrade has not completed.', 'cosplay-event-attendees-manager' ) );
		}
		if ( ! isset( $_POST['ceam_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_profile_nonce'] ) ), 'ceam_save_member_profile' ) ) {
			return;
		}
		$user_id      = get_current_user_id();
		$upload_error = false;
		// 0.19.0 fix: strip any stale profile-notice parameters from
		// the referer before adding a fresh one. A member re-saving
		// from an error page would otherwise keep the old error flag
		// alongside the new success flag, and the form would show
		// both notices at once (seen live with a birthdate error).
		$redirect_base = remove_query_arg( array( 'ceam_profile_saved', 'ceam_profile_error', 'ceam_profile_missing', 'ceam_profile_upload_error' ), wp_get_referer() ? wp_get_referer() : get_permalink() );
		// Item 14: mandatory profile fields (Settings page). Nothing is saved at all if a mandatory field is missing; the member is sent back to the form with the missing fields listed.
		$mandatory    = self::get_mandatory_profile_fields();
		$missing      = array();
		$field_values = array(
			'town'       => isset( $_POST['ceam_town_city'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_town_city'] ) ) : '',
			'postcode'   => isset( $_POST['ceam_postcode_area'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_postcode_area'] ) ) : '',
			'biography'  => isset( $_POST['ceam_biography'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ceam_biography'] ) ) : '',
			'characters' => isset( $_POST['ceam_character_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ceam_character_ids'] ) ) ) : array(),
		);
		foreach ( $mandatory as $field ) {
			if ( empty( $field_values[ $field ] ) ) {
				$missing[] = $field;
			}
		}
		if ( $missing ) {
			$redirect = add_query_arg( array( 'ceam_profile_error' => 'required', 'ceam_profile_missing' => implode( ',', $missing ) ), $redirect_base );
			wp_safe_redirect( $redirect );
			exit;
		}
		// Item 8 (retest fix): an invalid postcode is a validation failure,
		// checked before anything is written — nothing is saved at all.
		// Previously the stored postcode was wiped to blank and the form
		// still reported success alongside the error.
		$postcode_check_input = isset( $_POST['ceam_postcode_area'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['ceam_postcode_area'] ) ) ) : '';
		$postcode_check_parts = preg_split( '/\\s+/', trim( $postcode_check_input ) );
		$postcode_check_area  = isset( $postcode_check_parts[0] ) ? $postcode_check_parts[0] : '';
		if ( '' !== $postcode_check_area && ! preg_match( '/^[A-Z]{1,2}[0-9][0-9A-Z]?$/', $postcode_check_area ) ) {
			$redirect = add_query_arg( 'ceam_profile_error', 'postcode', $redirect_base );
			wp_safe_redirect( $redirect );
			exit;
		}
		// 0.19.0: a birthdate must be a real date in the past. Like the
		// postcode above, this is checked before anything is written,
		// so an invalid value never wipes the stored one. A date that
		// is not a real calendar date and a real date in the future get
		// different error codes, so the form can say which it was.
		$birthdate_check = isset( $_POST['ceam_birthdate'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_birthdate'] ) ) : '';
		if ( '' !== $birthdate_check ) {
			$birthdate_parts = explode( '-', $birthdate_check );
			$birthdate_real  = 3 === count( $birthdate_parts ) && checkdate( (int) $birthdate_parts[1], (int) $birthdate_parts[2], (int) $birthdate_parts[0] );
			if ( ! $birthdate_real ) {
				$redirect = add_query_arg( 'ceam_profile_error', 'birthdate', $redirect_base );
				wp_safe_redirect( $redirect );
				exit;
			}
			if ( $birthdate_check > current_time( 'Y-m-d' ) ) {
				$redirect = add_query_arg( 'ceam_profile_error', 'birthdate_future', $redirect_base );
				wp_safe_redirect( $redirect );
				exit;
			}
		}
		$upload_error = self::handle_profile_image_upload( $user_id );
		update_user_meta( $user_id, 'ceam_town_city', isset( $_POST['ceam_town_city'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_town_city'] ) ) : '' );
		// The postcode was already validated above, so by here it is either
		// blank or a valid outward code; a valid code saves normally and
		// the previously stored code is never overwritten with blank.
		$postcode_input = isset( $_POST['ceam_postcode_area'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['ceam_postcode_area'] ) ) ) : '';
		$postcode_parts = preg_split( '/\\s+/', trim( $postcode_input ) );
		$postcode_area  = isset( $postcode_parts[0] ) ? $postcode_parts[0] : '';
		update_user_meta( $user_id, 'ceam_postcode_area', $postcode_area );
		update_user_meta( $user_id, 'ceam_biography', isset( $_POST['ceam_biography'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ceam_biography'] ) ) : '' );
		// 0.19.0: birthdate. The value was validated above, so by here
		// it is either blank or a real past date. It is never shown in
		// the directory or on another member's detail page — it is
		// visible only to the member in their own profile editor.
		update_user_meta( $user_id, 'ceam_birthdate', $birthdate_check );
		// 0.19.0: a profile saved without a visibility choice (or with
		// an invalid one) takes the Settings default, not 'private'.
		$visibility = isset( $_POST['ceam_profile_visibility'] ) ? sanitize_key( wp_unslash( $_POST['ceam_profile_visibility'] ) ) : self::get_default_profile_visibility();
		if ( ! in_array( $visibility, array( 'private', 'members', 'public' ), true ) ) {
			$visibility = self::get_default_profile_visibility();
		}
		update_user_meta( $user_id, 'ceam_profile_visibility', $visibility );

		$character_ids = isset( $_POST['ceam_character_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ceam_character_ids'] ) ) : array();
		$save_ok = self::save_member_characters( $user_id, $character_ids );
		if ( $save_ok ) {
			// 0.21.0: record when the profile was last saved, so the
			// Members screen can show it as a status indicator.
			update_user_meta( $user_id, CEAM_Members::UPDATED_META, current_time( 'mysql' ) );
		}
		$redirect = add_query_arg( $save_ok ? 'ceam_profile_saved' : 'ceam_profile_error', '1', $redirect_base );
		if ( $upload_error ) {
			$redirect = add_query_arg( 'ceam_profile_upload_error', '1', $redirect );
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Account closure confirmation screen (0.19.0, Stage 2).
	 *
	 * Closing an account deletes the member's personal data: the
	 * WordPress user and all of their user meta (including every CEAM
	 * field) and their member_characters rows. What survives:
	 * - Registrations and daily allocations keep their user_id, so
	 *   the fact they attended an event is kept, but it is no longer
	 *   linked to a person and is shown as "User N".
	 * - Catalogue characters they created are NOT deleted — only the
	 *   creator association is removed, so someone else may be
	 *   associated with the character later.
	 * - Character proposals are left as they are (admin moderation
	 *   records, shown as "Unknown").
	 * Posts are reassigned to the first administrator rather than
	 * deleted with the account.
	 *
	 * @return string
	 */
	private function render_close_confirmation() {
		ob_start();
		?>
		<div class="ceam-member-profile">
			<h2><?php esc_html_e( 'Close my account', 'cosplay-event-attendees-manager' ); ?></h2>
			<p class="ceam-notice ceam-notice-error"><?php esc_html_e( 'Closing your account cannot be undone. Your profile, your personal information and your character choices will be deleted.', 'cosplay-event-attendees-manager' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'Your profile and personal information will be deleted.', 'cosplay-event-attendees-manager' ); ?></li>
				<li><?php esc_html_e( 'Your registrations are kept as a record that you attended an event, but they will no longer be linked to you.', 'cosplay-event-attendees-manager' ); ?></li>
				<li><?php esc_html_e( 'Any characters you created are kept, but you will no longer be associated with them, so someone else may be associated with them.', 'cosplay-event-attendees-manager' ); ?></li>
				<li><?php esc_html_e( 'Any posts you wrote are reassigned to an administrator.', 'cosplay-event-attendees-manager' ); ?></li>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_close_account">
				<?php wp_nonce_field( 'ceam_close_account', 'ceam_close_nonce' ); ?>
				<p><button type="submit" class="button button-primary" name="ceam_close_account" value="1"><?php esc_html_e( 'Yes, close my account', 'cosplay-event-attendees-manager' ); ?></button> <a href="<?php echo esc_url( remove_query_arg( 'ceam_close_confirm' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a></p>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Carry out the account closure and log the member out.
	 *
	 * Runs on admin_post_ceam_close_account, before any page output,
	 * so the redirect below can send headers. The member's
	 * member_characters rows are deleted first, then wp_delete_user()
	 * removes the user and all user meta. The catalogue characters
	 * themselves are untouched. Registrations and daily allocations
	 * are untouched. A short notice is shown on the login page
	 * afterwards.
	 *
	 * @return void
	 */
	public function handle_account_closure() {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}
		if ( ! isset( $_POST['ceam_close_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_close_nonce'] ) ), 'ceam_close_account' ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$user_id = get_current_user_id();
		if ( ! $user_id || user_can( $user_id, 'manage_options' ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		// 0.21.0: the deletion steps live in close_account(), shared
		// with the admin-initiated closure on the Members screen.
		self::close_account( $user_id );
		wp_logout();
		wp_safe_redirect( add_query_arg( 'ceam_account_closed', '1', wp_login_url() ) );
		exit;
	}

	public function render_profile() {
		wp_enqueue_style( 'ceam-public' );
		if ( ! is_user_logged_in() ) {
			return CEAM_Login_Box::render( __( 'Please log in to view your member profile.', 'cosplay-event-attendees-manager' ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<p>' . esc_html__( 'Member profile information is temporarily unavailable.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		// 0.19.0: account closure. The confirmation screen lives here,
		// on the member's own profile page. The confirm itself posts
		// to admin-post.php (handled by handle_account_closure()),
		// because a redirect cannot run from inside a shortcode — the
		// page headers are already sent by then. Administrators cannot
		// close their own account this way — the site would lose its
		// admin — they use Users in the admin.
		if ( ! current_user_can( 'manage_options' ) && isset( $_GET['ceam_close_confirm'] ) && '1' === $_GET['ceam_close_confirm'] ) {
			return $this->render_close_confirmation();
		}
		global $wpdb;
		$user_id = get_current_user_id();
		$tables = CEAM_Database::get_table_names();
		$selected = $wpdb->get_col( $wpdb->prepare( "SELECT character_id FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) );
		$characters = $wpdb->get_results( "SELECT id, character_name, franchise FROM {$tables['characters']} WHERE status = 'active' ORDER BY character_name ASC" );
		$visibility = get_user_meta( $user_id, 'ceam_profile_visibility', true );
		if ( ! $visibility ) { $visibility = self::get_default_profile_visibility(); }
		$missing_labels = array();
		if ( isset( $_GET['ceam_profile_error'] ) && 'required' === $_GET['ceam_profile_error'] && isset( $_GET['ceam_profile_missing'] ) ) {
			$labels = self::get_mandatory_profile_field_labels();
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_GET['ceam_profile_missing'] ) ) ) as $key ) {
				if ( isset( $labels[ $key ] ) ) {
					$missing_labels[] = $labels[ $key ];
				}
			}
		}
		// Item 14 follow-up: the help text below the postcode field must
		// not call a field optional when the Settings page makes it
		// mandatory. Only the fields that are not currently mandatory
		// are described as optional.
		$mandatory_fields = self::get_mandatory_profile_fields();
		$help_optional    = '';
		if ( ! in_array( 'town', $mandatory_fields, true ) && ! in_array( 'postcode', $mandatory_fields, true ) ) {
			$help_optional = __( 'Town/city and postcode area are optional. ', 'cosplay-event-attendees-manager' );
		} elseif ( ! in_array( 'town', $mandatory_fields, true ) ) {
			$help_optional = __( 'Town/city is optional. ', 'cosplay-event-attendees-manager' );
		} elseif ( ! in_array( 'postcode', $mandatory_fields, true ) ) {
			$help_optional = __( 'Postcode area is optional. ', 'cosplay-event-attendees-manager' );
		}
		// 0.19.0: profile completeness. A member with no CEAM profile
		// yet is at 50% (name + email only), which is exactly the
		// first-time flow — the form below creates the profile on save.
		$completeness        = self::get_profile_completeness( $user_id );
		$completeness_labels = self::get_completeness_labels();
		$missing_completeness = array();
		foreach ( $completeness['missing'] as $missing_component ) {
			if ( isset( $completeness_labels[ $missing_component ] ) ) {
				$missing_completeness[] = $completeness_labels[ $missing_component ];
			}
		}
		$birthdate_value = get_user_meta( $user_id, 'ceam_birthdate', true );
		ob_start();
		?>
		<div class="ceam-member-profile">
			<div class="ceam-completeness" role="group" aria-label="<?php esc_attr_e( 'Profile completeness', 'cosplay-event-attendees-manager' ); ?>">
				<p><strong><?php esc_html_e( 'Profile completeness:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( $completeness['percent'] ); ?>%</strong></p>
				<div class="ceam-completeness-bar" role="progressbar" aria-valuenow="<?php echo esc_attr( $completeness['percent'] ); ?>" aria-valuemin="0" aria-valuemax="100"><span class="ceam-completeness-fill" style="width: <?php echo esc_attr( $completeness['percent'] ); ?>%"></span></div>
				<?php if ( $missing_completeness ) : ?><p><small><?php esc_html_e( 'Still to add:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( implode( ', ', $missing_completeness ) ); ?></small></p><?php else : ?><p><small><?php esc_html_e( 'Your profile is complete.', 'cosplay-event-attendees-manager' ); ?></small></p><?php endif; ?>
			</div>
			<?php $visibility_labels = self::get_profile_visibility_labels(); ?>
			<p class="ceam-notice"><?php echo esc_html( sprintf( __( 'Your profile is set to %s.', 'cosplay-event-attendees-manager' ), isset( $visibility_labels[ $visibility ] ) ? $visibility_labels[ $visibility ] : $visibility_labels[ self::get_default_profile_visibility() ] ) ); ?></p>
			<?php if ( isset( $_GET['ceam_profile_saved'] ) ) : ?><p class="ceam-notice"><?php esc_html_e( 'Your profile has been saved.', 'cosplay-event-attendees-manager' ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'required' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice-error"><?php esc_html_e( 'Your profile was not saved. The following fields are required:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( implode( ', ', $missing_labels ) ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'postcode' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice-error"><?php esc_html_e( 'The postcode area you entered was not recognised, so your profile was not saved. Enter the outward code only, for example BN11.', 'cosplay-event-attendees-manager' ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'birthdate' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice-error"><?php esc_html_e( 'The birthdate you entered was not recognised, so your profile was not saved. Enter a real date in the past.', 'cosplay-event-attendees-manager' ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'birthdate_future' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice-error"><?php esc_html_e( 'The birthdate you entered is in the future, so your profile was not saved. Enter a real date in the past.', 'cosplay-event-attendees-manager' ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) ) : ?><p class="ceam-notice ceam-notice-error"><?php esc_html_e( 'Your profile details were saved, but the character list could not be updated. Please try again.', 'cosplay-event-attendees-manager' ); ?></p><?php endif; ?>
			<?php if ( isset( $_GET['ceam_profile_upload_error'] ) ) : ?><p class="ceam-notice ceam-notice-error"><?php esc_html_e( 'The profile image could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB.', 'cosplay-event-attendees-manager' ); ?></p><?php endif; ?>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'ceam_save_member_profile', 'ceam_profile_nonce' ); ?>
				<?php $profile_image_id = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) ); ?>
				<p><?php echo $profile_image_id ? wp_get_attachment_image( $profile_image_id, 'thumbnail' ) : get_avatar( $user_id, 96 ); ?></p>
				<p><label for="ceam_profile_image"><?php esc_html_e( 'Profile image (JPG, PNG or WebP)', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_profile_image" name="ceam_profile_image" type="file" accept="image/jpeg,image/png,image/webp"></p>
				<p><label for="ceam_town_city"><?php esc_html_e( 'Town or city', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_town_city" name="ceam_town_city" type="text" value="<?php echo esc_attr( get_user_meta( $user_id, 'ceam_town_city', true ) ); ?>" maxlength="100"></p>
				<p><label for="ceam_postcode_area"><?php esc_html_e( 'Postcode area (outward code only)', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_postcode_area" name="ceam_postcode_area" type="text" value="<?php echo esc_attr( get_user_meta( $user_id, 'ceam_postcode_area', true ) ); ?>" maxlength="4" placeholder="e.g. BN11"><br><small><?php echo esc_html( $help_optional ); ?><?php esc_html_e( 'Town/city and postcode area are used by administrators to identify members who may be suitable for local event enquiries. They are not displayed in the member directory. When an administrator uses the location map, the outward postcode code is sent to Postcodes.io to obtain an approximate area location.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_birthdate"><?php esc_html_e( 'Birthdate', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_birthdate" name="ceam_birthdate" type="date" value="<?php echo esc_attr( $birthdate_value ); ?>"><br><small><?php esc_html_e( 'Your birthdate is only visible to you here. It is never shown in the member directory or to other members.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_biography"><?php esc_html_e( 'Biography', 'cosplay-event-attendees-manager' ); ?></label><br><textarea id="ceam_biography" name="ceam_biography" rows="4"><?php echo esc_textarea( get_user_meta( $user_id, 'ceam_biography', true ) ); ?></textarea></p>
				<p><label for="ceam_profile_visibility"><?php esc_html_e( 'Profile visibility', 'cosplay-event-attendees-manager' ); ?></label><br><select id="ceam_profile_visibility" name="ceam_profile_visibility"><option value="private" <?php selected( $visibility, 'private' ); ?>><?php esc_html_e( 'Private', 'cosplay-event-attendees-manager' ); ?></option><option value="members" <?php selected( $visibility, 'members' ); ?>><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></option><option value="public" <?php selected( $visibility, 'public' ); ?>><?php esc_html_e( 'Public', 'cosplay-event-attendees-manager' ); ?></option></select></p>
				<fieldset><legend><?php esc_html_e( 'Characters I can portray', 'cosplay-event-attendees-manager' ); ?></legend>
					<?php foreach ( $characters as $character ) : ?><label style="display:block"><input type="checkbox" name="ceam_character_ids[]" value="<?php echo esc_attr( $character->id ); ?>" <?php checked( in_array( $character->id, $selected, false ) ); ?>> <?php echo esc_html( $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) ); ?></label><?php endforeach; ?>
				</fieldset>
				<p><small><?php esc_html_e( 'Email address, telephone number and residential address are not published through this profile.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><button type="submit" class="button button-primary" name="ceam_profile_save" value="1"><?php esc_html_e( 'Save profile', 'cosplay-event-attendees-manager' ); ?></button></p>
			</form>
			<?php if ( ! current_user_can( 'manage_options' ) ) : ?>
				<hr>
				<h3><?php esc_html_e( 'Close my account', 'cosplay-event-attendees-manager' ); ?></h3>
				<p><?php esc_html_e( 'Closing your account deletes your personal information. Your registrations are kept as a record that you attended an event, but no longer linked to you, and any characters you created are kept for someone else to be associated with.', 'cosplay-event-attendees-manager' ); ?></p>
				<p><a href="<?php echo esc_url( add_query_arg( 'ceam_close_confirm', '1', get_permalink() ) ); ?>"><?php esc_html_e( 'Close my account', 'cosplay-event-attendees-manager' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}


	/**
	 * Render the member dashboard.
	 *
	 * @return string
	 */
	public function render_portal() {
		wp_enqueue_style( 'ceam-public' );
		if ( isset( $_GET['ceam_edit_profile'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['ceam_edit_profile'] ) ) ) {
			return $this->render_profile() . '<p><a href="' . esc_url( remove_query_arg( 'ceam_edit_profile' ) ) . '">' . esc_html__( 'Return to member dashboard', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
		if ( ! is_user_logged_in() ) {
			return CEAM_Login_Box::render( __( 'Please log in to view the member portal.', 'cosplay-event-attendees-manager' ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<p>' . esc_html__( 'Member information is temporarily unavailable.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		global $wpdb;
		$user_id = get_current_user_id();
		$t       = CEAM_Database::get_table_names();
		$now     = current_time( 'Y-m-d' );
		$now_dt  = current_time( 'mysql' );
		$events  = $wpdb->get_results( $wpdb->prepare(
			"SELECT e.id, e.title, e.start_date, e.end_date, e.status, e.registration_open, e.registration_close,
				r.id AS registration_id, r.status AS registration_status
			FROM {$t['events']} e
			LEFT JOIN {$t['registrations']} r ON r.event_id = e.id AND r.user_id = %d
			WHERE e.status <> 'archived' AND (e.status = 'open' OR r.id IS NOT NULL) AND (e.end_date >= %s OR (e.end_date IS NULL AND (e.start_date IS NULL OR e.start_date >= %s)))
			ORDER BY e.start_date ASC, e.title ASC",
			$user_id,
			$now,
			$now
		) );
		$character_rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.character_name, c.franchise FROM {$t['member_characters']} mc
			INNER JOIN {$t['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND c.status = 'active'
			ORDER BY c.franchise, c.character_name",
			$user_id
		) );
		$user = get_userdata( $user_id );
		$out  = '<div class="ceam-member-portal">';
		$profile_image_id = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) );
		$profile_image = $profile_image_id ? wp_get_attachment_image( $profile_image_id, 'thumbnail', false, array( 'alt' => esc_attr( $user->display_name ) ) ) : get_avatar( $user_id, 96 );
		$out .= '<section class="ceam-portal-profile">' . $profile_image . '<div><h2>' . esc_html( $user->display_name ) . '</h2>';
		$town = get_user_meta( $user_id, 'ceam_town_city', true );
		if ( $town ) { $out .= '<p>' . esc_html( $town ) . '</p>'; }
		$out .= '<p><a href="' . esc_url( add_query_arg( 'ceam_edit_profile', '1', get_permalink() ) ) . '">' . esc_html__( 'Edit member profile', 'cosplay-event-attendees-manager' ) . '</a></p></div></section>';
		// 0.19.0: first-login prompt. "Incomplete" means the profile
		// completeness is below 100% — any of name, email, town,
		// postcode, biography, characters, profile image or birthdate
		// is missing. A brand-new member is at 50% (name + email),
		// so the prompt shows on their first login. It shows until
		// the member dismisses it, and the dismissal is permanent.
		$completeness = self::get_profile_completeness( $user_id );
		if ( $completeness['percent'] < 100 && ! get_user_meta( $user_id, 'ceam_profile_prompt_dismissed', true ) ) {
			$dismiss_url = wp_nonce_url( add_query_arg( 'ceam_dismiss_profile_prompt', '1', get_permalink() ), 'ceam_dismiss_profile_prompt' );
			$out .= '<p class="ceam-notice">' . esc_html__( 'Welcome! Your member profile is not complete yet — please take a moment to finish it so other members and event organisers can find you.', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( add_query_arg( 'ceam_edit_profile', '1', get_permalink() ) ) . '">' . esc_html__( 'Complete your profile', 'cosplay-event-attendees-manager' ) . '</a> <a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
		$out .= '<section class="ceam-portal-events">';
		if ( $events ) {
			$out .= '<ul>';
			foreach ( $events as $event ) {
				$out .= '<li><strong>' . esc_html( $event->title ) . '</strong>';
				if ( $event->start_date ) { $out .= ' <span>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $event->start_date . ' 12:00:00' ) ) ); if ( $event->end_date && $event->end_date !== $event->start_date ) { $out .= ' to ' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $event->end_date . ' 12:00:00' ) ) ); } $out .= '</span>'; }
				// 0.20.0: confirmed and pending registrations both show
				// their attendance. A pending registration shows what
				// the member asked for — its allocations are inactive
				// until approved, so the allocation join below has no
				// status filter. The character is shown once per day,
				// with the day's activities under it (Q5).
				if ( $event->registration_id && in_array( $event->registration_status, array( 'confirmed', 'pending_approval' ), true ) ) {
					$out .= ' <span class="ceam-registration-status">' . esc_html__( 'confirmed' === $event->registration_status ? 'Registered' : 'Pending approval', 'cosplay-event-attendees-manager' ) . '</span>';
					$attendance = $wpdb->get_results( $wpdb->prepare(
						"SELECT s.slot_date, s.slot_name, s.activity, s.start_time, s.end_time, c.character_name, c.franchise
						FROM {$t['registration_slots']} rs
						INNER JOIN {$t['slots']} s ON s.id = rs.slot_id
						LEFT JOIN {$t['daily_allocations']} da ON da.registration_id = rs.registration_id AND da.allocation_date = s.slot_date
						LEFT JOIN {$t['characters']} c ON c.id = da.character_id
						WHERE rs.registration_id = %d AND rs.status = 'attending'
						ORDER BY s.slot_date, s.sort_order, s.id",
						$event->registration_id
					) );
					if ( $attendance ) {
						$days = array();
						foreach ( $attendance as $attendee_slot ) {
							$slot_label = $attendee_slot->slot_name;
							if ( $attendee_slot->activity ) { $slot_label .= ' (' . $attendee_slot->activity . ')'; }
						if ( $attendee_slot->start_time ) { $slot_label .= ' ' . substr( $attendee_slot->start_time, 0, 5 ) . ( $attendee_slot->end_time ? ' to ' . substr( $attendee_slot->end_time, 0, 5 ) : '' ); }
						if ( ! isset( $days[ $attendee_slot->slot_date ] ) ) { $days[ $attendee_slot->slot_date ] = array( 'character' => '', 'activities' => array() ); }
						$days[ $attendee_slot->slot_date ]['activities'][] = $slot_label;
						if ( '' === $days[ $attendee_slot->slot_date ]['character'] && $attendee_slot->character_name ) { $days[ $attendee_slot->slot_date ]['character'] = $attendee_slot->character_name . ( $attendee_slot->franchise ? ' (' . $attendee_slot->franchise . ')' : '' ); }
						}
						$out .= '<ul class="ceam-portal-attendance">';
						foreach ( $days as $date => $day ) {
							$character_label = $day['character'] ? $day['character'] : __( 'Character not selected', 'cosplay-event-attendees-manager' );
							$out .= '<li><strong class="ceam-portal-slot-date">' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) ) ) . ':</strong> <span class="ceam-portal-character">' . esc_html( $character_label ) . '</span><ul>';
							foreach ( $day['activities'] as $activity ) { $out .= '<li>' . esc_html( $activity ) . '</li>'; }
							$out .= '</ul></li>';
						}
						$out .= '</ul>';
					}
				} elseif ( $event->registration_id && 'withdrawn' === $event->registration_status ) {
					$out .= ' <span class="ceam-registration-status">' . esc_html__( 'Withdrawn', 'cosplay-event-attendees-manager' ) . '</span>';
				} elseif ( 'open' === $event->status ) {
					// Item 3 (live inspection): "Registration open" used to
					// be shown for any event with status "open", even when
					// its registration window had not opened (or had
					// closed) or it had no activities, so the dashboard
					// disagreed with the registration form, which only
					// lists events that are actually registrable.
					$window_open  = ( ! $event->registration_open || $event->registration_open <= $now_dt ) && ( ! $event->registration_close || $event->registration_close >= $now_dt );
					$has_activities = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['slots']} WHERE event_id = %d AND status = 'active'", $event->id ) ) > 0;
					$out .= ' <span class="ceam-registration-status">' . esc_html__( $window_open && $has_activities ? 'Registration open' : 'Registration not open', 'cosplay-event-attendees-manager' ) . '</span>';
				}
				$out .= '</li>';
			}
			$out .= '</ul>';
		} else { $out .= '<p>' . esc_html__( 'There are no upcoming events currently listed.', 'cosplay-event-attendees-manager' ) . '</p>'; }
		$out .= '</section><section class="ceam-portal-characters">';
		if ( $character_rows ) {
			$out .= '<ul>';
			foreach ( $character_rows as $character ) { $out .= '<li>' . esc_html( $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) ) . '</li>'; }
			$out .= '</ul>';
		} else { $out .= '<p>' . esc_html__( 'You have not added any character capabilities yet.', 'cosplay-event-attendees-manager' ) . '</p>'; }
		$out .= '</section><nav class="ceam-portal-links"><ul>';
		// 0.20.0: dashboard links to the registration pages (roadmap
		// scope). The page is found by its shortcode, the same way
		// the login box finds the dashboard — no URL is hard-coded,
		// and a link is simply omitted if the page does not exist.
		$registration_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_event_registration' );
		if ( $registration_url ) { $out .= '<li><a href="' . esc_url( $registration_url ) . '">' . esc_html__( 'Register for events', 'cosplay-event-attendees-manager' ) . '</a></li>'; }
		$my_registrations_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_my_registrations' );
		if ( $my_registrations_url ) { $out .= '<li><a href="' . esc_url( $my_registrations_url ) . '">' . esc_html__( 'My registrations', 'cosplay-event-attendees-manager' ) . '</a></li>'; }
		$out .= '<li><a href="' . esc_url( add_query_arg( 'ceam_edit_profile', '1', get_permalink() ) ) . '">' . esc_html__( 'Edit profile and characters', 'cosplay-event-attendees-manager' ) . '</a></li>';
		$out .= '<li><a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Log out', 'cosplay-event-attendees-manager' ) . '</a></li>';
		$out .= '</ul></nav></div>';
		return $out;
	}


	/**
	 * Published page carrying the member directory shortcode.
	 *
	 * Pages are found by their content, so the directory keeps working
	 * if Simon renames the page — no page slug is hard-coded here.
	 * (Same lookup as CEAM_Login_Box::page_url_for_shortcode(), which
	 * is private in 0.19.0, so this class carries its own copy.)
	 *
	 * @return WP_Post|null
	 */
	private static function get_directory_page() {
		global $wpdb;
		$like    = '%' . $wpdb->esc_like( '[ceam_member_directory' ) . '%';
		$page_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
			$like
		) );
		return $page_id ? get_post( $page_id ) : null;
	}

	/**
	 * URL of the member directory page, or the fallback path.
	 *
	 * @return string
	 */
	private static function get_directory_url() {
		$page = self::get_directory_page();
		if ( $page ) {
			$url = get_permalink( $page->ID );
			if ( $url ) {
				return $url;
			}
		}
		return home_url( '/members-directory/' );
	}

	/**
	 * URL of one member's detail page.
	 *
	 * Pretty form /members-directory/<user-nicename>/ when the page is
	 * found, the site uses pretty permalinks and the member has a
	 * nicename; otherwise the older ?ceam_member_id= form, which keeps
	 * working.
	 *
	 * @param int    $user_id       WordPress user ID.
	 * @param string $user_nicename URL slug (user_nicename), or ''.
	 * @return string
	 */
	private static function get_member_detail_url( $user_id, $user_nicename = '' ) {
		$base = self::get_directory_url();
		if ( '' !== $user_nicename && '' !== get_option( 'permalink_structure' ) ) {
			return trailingslashit( $base ) . $user_nicename . '/';
		}
		return add_query_arg( 'ceam_member_id', absint( $user_id ), $base );
	}

	/**
	 * Register the pretty member-URL rewrite rule.
	 *
	 * /members-directory/<user-nicename>/ resolves to the directory
	 * page with the ceam_member_slug query var. The rule is registered
	 * on init; the activation hook registers it directly and flushes,
	 * because init has already fired on the activation request.
	 * Nothing is registered when the site uses plain permalinks, where
	 * path rules cannot apply.
	 *
	 * @return void
	 */
	public function register_member_rewrite_rules() {
		if ( '' === get_option( 'permalink_structure' ) ) {
			return;
		}
		$page = self::get_directory_page();
		$slug = $page ? $page->post_name : 'members-directory';
		add_rewrite_rule( '^' . $slug . '/([^/]+)/?$', 'index.php?pagename=' . $slug . '&ceam_member_slug=$matches[1]', 'top' );
	}

	/**
	 * Expose the member-slug query var to WordPress.
	 *
	 * @param array $vars Registered query vars.
	 * @return array
	 */
	public function add_member_query_var( $vars ) {
		$vars[] = 'ceam_member_slug';
		return $vars;
	}

	/**
	 * Render an individual member profile with visibility enforcement.
	 *
	 * @param int $member_id WordPress user ID.
	 * @return string
	 */
	private function render_member_detail( $member_id ) {
		$member = get_userdata( $member_id );
		if ( ! $member ) {
			return '<p>' . esc_html__( 'Member profile not found.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		$visibility = get_user_meta( $member_id, 'ceam_profile_visibility', true );
		$can_view   = 'public' === $visibility ||
			( 'members' === $visibility && is_user_logged_in() ) ||
			( is_user_logged_in() && get_current_user_id() === $member_id ) ||
			current_user_can( 'manage_options' );
		if ( ! $can_view ) {
			return '<p>' . esc_html__( 'This member profile is not available to you.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		// 0.21.0: an inactive member is hidden from the directory,
		// including this detail page, for everyone except an admin
		// or the member themselves.
		if ( CEAM_Members::is_member_inactive( $member_id ) && ! current_user_can( 'manage_options' ) && ( ! is_user_logged_in() || get_current_user_id() !== $member_id ) ) {
			return '<p>' . esc_html__( 'This member profile is not available to you.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$characters = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.character_name, c.franchise FROM {$tables['member_characters']} mc
			INNER JOIN {$tables['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND c.status = 'active'
			ORDER BY c.franchise, c.character_name",
			$member_id
		) );
		// 0.19.0: no profile image shows the default member icon
		// (Settings) instead of the WordPress default avatar, so the
		// detail page matches the directory cards.
		$image = self::get_member_image( $member_id, 'medium', 128 );
		$out  = '<article class="ceam-member-detail">';
		$out .= '<p><a href="' . esc_url( self::get_directory_url() ) . '">' . esc_html__( 'Back to member directory', 'cosplay-event-attendees-manager' ) . '</a></p>';
		$out .= '<div class="ceam-member-detail-header">' . $image . '<div><h2>' . esc_html( $member->display_name ) . '</h2></div></div>';
		$biography = get_user_meta( $member_id, 'ceam_biography', true );
		if ( $biography ) {
			$out .= '<section><h3>' . esc_html__( 'About', 'cosplay-event-attendees-manager' ) . '</h3><p>' . nl2br( esc_html( $biography ) ) . '</p></section>';
		}
		$out .= '<section><h3>' . esc_html__( 'Characters', 'cosplay-event-attendees-manager' ) . '</h3>';
		if ( $characters ) {
			$out .= '<ul>';
			foreach ( $characters as $character ) {
				$out .= '<li>' . esc_html( $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) ) . '</li>';
			}
			$out .= '</ul>';
		} else {
			$out .= '<p>' . esc_html__( 'No active character capabilities are listed.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		$out .= '</section></article>';
		return $out;
	}

	/**
	 * Render opt-in member directory entries without exposing contact details.
	 *
	 * @return string
	 */
	public function render_directory() {
		wp_enqueue_style( 'ceam-public' );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<p>' . esc_html__( 'The member directory is temporarily unavailable.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		if ( isset( $_GET['ceam_member_id'] ) ) {
			return $this->render_member_detail( absint( $_GET['ceam_member_id'] ) );
		}
		// 0.19.0: pretty member URLs — /members-directory/<name>/,
		// where <name> is the member's user_nicename slug. The
		// query-arg form above keeps working for old links.
		$member_slug = get_query_var( 'ceam_member_slug' );
		if ( '' !== $member_slug ) {
			$member_user = get_user_by( 'slug', sanitize_title( $member_slug ) );
			return $this->render_member_detail( $member_user ? (int) $member_user->ID : 0 );
		}
		if ( ! is_user_logged_in() ) {
			$visibility_sql = "um.meta_value = 'public'";
		} else {
			$visibility_sql = "um.meta_value IN ('public','members')";
		}
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$search = isset( $_GET['ceam_member_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_member_search'] ) ) : '';
		$sql = "SELECT u.ID, u.display_name, u.user_nicename, bio.meta_value AS biography, town.meta_value AS town
			FROM {$wpdb->users} u
			INNER JOIN {$wpdb->usermeta} um ON um.user_id = u.ID AND um.meta_key = 'ceam_profile_visibility' AND {$visibility_sql}
			LEFT JOIN {$wpdb->usermeta} bio ON bio.user_id = u.ID AND bio.meta_key = 'ceam_biography'
			LEFT JOIN {$wpdb->usermeta} town ON town.user_id = u.ID AND town.meta_key = 'ceam_town_city'
			LEFT JOIN {$wpdb->usermeta} um_status ON um_status.user_id = u.ID AND um_status.meta_key = 'ceam_member_status'
			WHERE 1 = 1 AND (um_status.meta_value IS NULL OR um_status.meta_value <> 'inactive')"; // 0.21.0: inactive members are hidden from the directory. Item 6 (live inspection): members used to be listed only if they had an active character, so 5 of 6 members never appeared. Listing is by profile visibility alone (the INNER JOIN on ceam_profile_visibility above); a member with no characters still shows, just without a character list.
		$args = array();
		if ( '' !== $search ) {
			$sql .= " AND (u.display_name LIKE %s OR EXISTS (
				SELECT 1 FROM {$t['member_characters']} mc2
				INNER JOIN {$t['characters']} c2 ON c2.id = mc2.character_id
				WHERE mc2.user_id = u.ID AND c2.status = 'active' AND (c2.character_name LIKE %s OR c2.franchise LIKE %s)
			))";
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$args = array( $like, $like, $like );
		}
		$sql .= ' ORDER BY u.display_name ASC LIMIT 200';
		$members = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql );
		$out = '<div class="ceam-member-directory"><form method="get" class="ceam-view-filters"><label>' . esc_html__( 'Search members or characters', 'cosplay-event-attendees-manager' ) . ' <input type="search" name="ceam_member_search" value="' . esc_attr( $search ) . '"></label><button type="submit">' . esc_html__( 'Search', 'cosplay-event-attendees-manager' ) . '</button></form>';
		if ( $members ) {
			foreach ( $members as $member ) {
				// 0.19.0: the old fallback was a <span> with the word
				// "Member" in it, which rendered as a mangled sliver on
				// some cards (the span has no fixed flex size). A member
				// with no profile image now gets the default member
				// icon, like the detail page.
				$member_image = self::get_member_image( (int) $member->ID, 'thumbnail', 96 );
				$detail_url = self::get_member_detail_url( (int) $member->ID, isset( $member->user_nicename ) ? (string) $member->user_nicename : '' );
				$out .= '<article class="ceam-member-directory-card">' . $member_image . '<div><h3><a href="' . esc_url( $detail_url ) . '">' . esc_html( $member->display_name ) . '</a></h3>';
				if ( $member->biography ) { $out .= '<p>' . esc_html( $member->biography ) . '</p>'; }
				$member_characters = $wpdb->get_results( $wpdb->prepare(
					"SELECT c.character_name, c.franchise FROM {$t['member_characters']} mc
					INNER JOIN {$t['characters']} c ON c.id = mc.character_id
					WHERE mc.user_id = %d AND c.status = 'active' ORDER BY c.franchise, c.character_name",
					$member->ID
				) );
				if ( $member_characters ) {
					$out .= '<p><strong>' . esc_html__( 'Characters', 'cosplay-event-attendees-manager' ) . ':</strong> ';
					$labels = array();
					foreach ( $member_characters as $character ) { $labels[] = $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ); }
					$out .= esc_html( implode( ', ', $labels ) ) . '</p>';
				}
				$out .= '</div></article>';
			}
		} else {
			// Item 6 (live inspection): the old message conflated "nobody
			// has opted in" with "your search matched nobody". Say which.
			$out .= '<p>' . esc_html__( '' !== $search ? 'No members match your search.' : 'No members have opted to appear in this directory.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		return $out . '</div>';
	}

	public function add_admin_pages() {
		add_submenu_page( 'ceam-dashboard', __( 'Member character finder', 'cosplay-event-attendees-manager' ), __( 'Member character finder', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-member-finder', array( $this, 'render_finder' ) );
	}

	/**
	 * Resolve an outward postcode to approximate coordinates and cache the result.
	 *
	 * Only the outward postcode is sent to the public Postcodes.io API. Member names
	 * and character information are never sent to the geocoding service.
	 *
	 * @param string $outcode UK postcode outward code.
	 * @return array|false
	 */
	private function get_outcode_coordinates( $outcode ) {
		$outcode = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $outcode ) );
		if ( ! preg_match( '/^[A-Z]{1,2}[0-9][0-9A-Z]?$/', $outcode ) ) {
			return false;
		}
		$cache_key = 'ceam_outcode_' . md5( $outcode );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}
		$response = wp_remote_get(
			'https://api.postcodes.io/outcodes/' . rawurlencode( $outcode ),
			array( 'timeout' => 5, 'redirection' => 2 )
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return false;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['result']['latitude'] ) || empty( $body['result']['longitude'] ) ) {
			set_transient( $cache_key, array(), DAY_IN_SECONDS );
			return false;
		}
		$coordinates = array(
			'lat' => (float) $body['result']['latitude'],
			'lon' => (float) $body['result']['longitude'],
		);
		set_transient( $cache_key, $coordinates, 30 * DAY_IN_SECONDS );
		return $coordinates;
	}

	public function render_finder() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ); }
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$character_id = isset( $_GET['character_id'] ) ? absint( $_GET['character_id'] ) : 0;
		$franchise = isset( $_GET['franchise'] ) ? sanitize_text_field( wp_unslash( $_GET['franchise'] ) ) : '';
		$location = isset( $_GET['location'] ) ? sanitize_text_field( wp_unslash( $_GET['location'] ) ) : '';
		// 0.21.0 (Q10): search by member name or email, so the
		// finder can find a person without knowing their character.
		$member_search = isset( $_GET['member_search'] ) ? sanitize_text_field( wp_unslash( $_GET['member_search'] ) ) : '';
		$characters = $wpdb->get_results( "SELECT id, character_name, franchise FROM {$tables['characters']} WHERE status = 'active' ORDER BY character_name ASC" );
		$where = '1=1'; $args = array();
		if ( $character_id ) { $where .= ' AND mc.character_id = %d'; $args[] = $character_id; }
		if ( '' !== $franchise ) { $where .= ' AND c.franchise = %s'; $args[] = $franchise; }
		if ( '' !== $location ) { $where .= " AND (um1.meta_value LIKE %s OR um2.meta_value LIKE %s)"; $args[] = '%' . $wpdb->esc_like( $location ) . '%'; $args[] = '%' . $wpdb->esc_like( $location ) . '%'; }
		if ( '' !== $member_search ) { $where .= ' AND (u.display_name LIKE %s OR u.user_email LIKE %s)'; $args[] = '%' . $wpdb->esc_like( $member_search ) . '%'; $args[] = '%' . $wpdb->esc_like( $member_search ) . '%'; }
		// Item 7 (live inspection): the finder used to INNER JOIN member_characters, so members with no active character never appeared in the table at all. Start from users and LEFT JOIN their characters, so a member without a character still shows (with an empty character cell) unless a character or franchise filter is applied. Limit the list to people who have a CEAM profile or at least one character, so ordinary WordPress accounts with no CEAM data do not clutter the finder.
		// 0.21.0 (Q8): inactive members are hidden from the finder,
		// table and map alike.
		$sql = "SELECT u.ID, u.display_name, c.character_name, c.franchise, um1.meta_value AS town, um2.meta_value AS postcode FROM {$wpdb->users} u LEFT JOIN {$tables['member_characters']} mc ON mc.user_id = u.ID LEFT JOIN {$tables['characters']} c ON c.id = mc.character_id AND c.status = 'active' LEFT JOIN {$wpdb->usermeta} um1 ON um1.user_id = u.ID AND um1.meta_key = 'ceam_town_city' LEFT JOIN {$wpdb->usermeta} um2 ON um2.user_id = u.ID AND um2.meta_key = 'ceam_postcode_area' LEFT JOIN {$wpdb->usermeta} um_status ON um_status.user_id = u.ID AND um_status.meta_key = 'ceam_member_status' WHERE (EXISTS (SELECT 1 FROM {$tables['member_characters']} mc2 WHERE mc2.user_id = u.ID) OR EXISTS (SELECT 1 FROM {$wpdb->usermeta} um3 WHERE um3.user_id = u.ID AND um3.meta_key = 'ceam_profile_visibility')) AND (um_status.meta_value IS NULL OR um_status.meta_value <> 'inactive') AND {$where} ORDER BY c.character_name, u.display_name";
		$results = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql );
		$franchises = $wpdb->get_col( "SELECT DISTINCT franchise FROM {$tables['characters']} WHERE status = 'active' AND franchise <> '' ORDER BY franchise" );

		$map_groups = array();
		foreach ( $results as $result ) {
			$outcode = strtoupper( trim( $result->postcode ) );
			if ( '' === $outcode ) {
				continue;
			}
			$coordinates = $this->get_outcode_coordinates( $outcode );
			if ( ! $coordinates ) {
				continue;
			}
			$key = $outcode;
			if ( ! isset( $map_groups[ $key ] ) ) {
				$map_groups[ $key ] = array(
					'lat'     => $coordinates['lat'],
					'lon'     => $coordinates['lon'],
					'outcode' => $outcode,
					'members' => array(),
				);
			}
			$member_key = absint( $result->ID );
			if ( ! isset( $map_groups[ $key ]['members'][ $member_key ] ) ) {
				$map_groups[ $key ]['members'][ $member_key ] = array(
					'name'       => $result->display_name,
					'characters' => array(),
				);
			}
			if ( ! empty( $result->character_name ) ) {
				$map_groups[ $key ]['members'][ $member_key ]['characters'][] = $result->character_name;
			}
		}
		$map_points = array_values( $map_groups );
		if ( $map_points ) {
			// Leaflet itself is enqueued on admin_enqueue_scripts (see
			// enqueue_finder_assets()); this only attaches the data.
			$map_script = 'document.addEventListener("DOMContentLoaded",function(){var el=document.getElementById("ceam-member-finder-map");if(!el){return;}if(typeof L==="undefined"){el.textContent="The map could not be loaded. Check that this site can reach unpkg.com and tile.openstreetmap.org.";return;}var points=' . wp_json_encode( $map_points, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';var map=L.map(el).setView([54.5,-3.2],6);L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",{maxZoom:18,attribution:"&copy; OpenStreetMap contributors"}).addTo(map);var bounds=[];points.forEach(function(point){var popup=document.createElement("div");var heading=document.createElement("strong");heading.textContent=point.outcode;popup.appendChild(heading);Object.keys(point.members).forEach(function(memberKey){var member=point.members[memberKey];var line=document.createElement("div");line.textContent=member.name+(member.characters.length?" ("+member.characters.join(", ")+")":"");popup.appendChild(line);});L.marker([point.lat,point.lon]).addTo(map).bindPopup(popup);bounds.push([point.lat,point.lon]);});if(bounds.length>1){map.fitBounds(bounds,{padding:[24,24]});}else if(bounds.length===1){map.setView(bounds[0],10);}});';
			wp_add_inline_script( 'ceam-leaflet', $map_script );
		}
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Member character finder', 'cosplay-event-attendees-manager' ); ?></h1>
		<form method="get"><input type="hidden" name="page" value="ceam-member-finder">
		<label><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?> <select name="character_id"><option value="0"><?php esc_html_e( 'All characters', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( $characters as $c ) : ?><option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( $character_id, $c->id ); ?>><?php echo esc_html( $c->character_name ); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'Franchise / Theme', 'cosplay-event-attendees-manager' ); ?> <select name="franchise"><option value=""><?php esc_html_e( 'All franchises / themes', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( $franchises as $f ) : ?><option value="<?php echo esc_attr( $f ); ?>" <?php selected( $franchise, $f ); ?>><?php echo esc_html( $f ); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'Town or postcode area', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="location" value="<?php echo esc_attr( $location ); ?>"></label>
		<label><?php esc_html_e( 'Member name or email', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="member_search" value="<?php echo esc_attr( $member_search ); ?>"></label>
		<button class="button"><?php esc_html_e( 'Filter', 'cosplay-event-attendees-manager' ); ?></button></form>
		<h2><?php esc_html_e( 'Approximate member locations', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Markers represent postcode outward-code areas, not home addresses. Members who have not supplied an outward code cannot be plotted. Only outward codes are sent to Postcodes.io to obtain approximate area coordinates.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php if ( $map_points ) : ?><div id="ceam-member-finder-map" style="height:480px;max-width:100%;margin:15px 0;border:1px solid #c3c4c7"></div><?php else : ?><p><?php esc_html_e( 'No mappable outward postcode areas were found for these results.', 'cosplay-event-attendees-manager' ); ?></p><?php endif; ?>
		<table class="widefat striped" style="margin-top:15px"><thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Franchise / Theme', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Town / postcode area', 'cosplay-event-attendees-manager' ); ?></th></tr></thead><tbody>
		<?php if ( $results ) : foreach ( $results as $row ) : ?><tr><td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $row->ID ) ) ); ?>"><?php echo esc_html( $row->display_name ); ?></a></td><td><?php echo $row->character_name ? esc_html( $row->character_name ) : '&mdash;'; ?></td><td><?php echo $row->franchise ? esc_html( $row->franchise ) : '&mdash;'; ?></td><td><?php echo esc_html( trim( $row->town . ' ' . $row->postcode ) ); ?></td></tr><?php endforeach; else : ?><tr><td colspan="4"><?php esc_html_e( 'No matching member character associations found.', 'cosplay-event-attendees-manager' ); ?></td></tr><?php endif; ?>
		</tbody></table><p><?php esc_html_e( 'This finder and its map are administrator-only. Locations are approximate postcode-area centroids; town-only profiles appear in the table but are not plotted.', 'cosplay-event-attendees-manager' ); ?></p></div>
		<?php
	}
}
