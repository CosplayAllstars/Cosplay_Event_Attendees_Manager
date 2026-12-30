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
		add_shortcode( 'ceam_member_directory_public', array( $this, 'render_directory_public' ) );
		add_action( 'init', array( $this, 'handle_profile_save' ) );
		add_action( 'init', array( $this, 'handle_prompt_dismissal' ) );
		// 0.19.0: pretty member URLs - /members-directory/<name>/.
		add_action( 'init', array( $this, 'register_member_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'add_member_query_var' ) );
		add_action( 'admin_post_ceam_close_account', array( $this, 'handle_account_closure' ) );
		add_action( 'admin_post_ceam_clear_geocode_cache', array( $this, 'handle_clear_geocode_cache' ) );
		add_action( 'admin_menu', array( $this, 'add_admin_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_finder_assets' ) );
	}

	/**
	 * Load Leaflet on the member character finder screen only.
	 *
	 * Item 7 (live inspection): the map rendered blank grey with a pin
	 * but no base map tiles. Leaflet was enqueued inside the page
	 * callback, after the admin head had already been printed, so the
	 * Leaflet stylesheet in particular could not load in time - the
	 * classic cause of a grey map with markers but no tiles. Loading
	 * it on admin_enqueue_scripts puts the stylesheet in the head and
	 * the script in the footer, as WordPress expects. The hook for a
	 * submenu page is {parent slug}_page_{menu slug}, so here it is
	 * ceam-dashboard_page_ceam-member-finder; the $_GET['page'] check
	 * is a fallback in case the hook name ever changes.
	 *
	 * 0.22.0 (Q9): Leaflet 1.9.4 is bundled in the plugin
	 * (assets/leaflet/) and loads from there by default, so the map
	 * library no longer depends on unpkg.com. Map tiles still come
	 * from OpenStreetMap. The "Load Leaflet from the plugin" setting
	 * on the Settings screen switches back to the unpkg.com copy.
	 * The marker images Leaflet ships with are NOT bundled: the
	 * GitHub snapshot push accepts text files only, so the Leaflet
	 * images directory is not in the plugin. Markers use
	 * inline SVG data URIs instead (see render_finder()).
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_finder_assets( $hook ) {
		if ( 'ceam-dashboard_page_ceam-member-finder' !== $hook && ( ! isset( $_GET['page'] ) || 'ceam-member-finder' !== $_GET['page'] ) ) {
			return;
		}
		if ( self::finder_setting_enabled( 'leaflet_bundled' ) ) {
			wp_enqueue_style( 'ceam-leaflet', CEAM_URL . 'assets/leaflet/leaflet.css', array(), '1.9.4' );
			wp_enqueue_script( 'ceam-leaflet', CEAM_URL . 'assets/leaflet/leaflet.js', array(), '1.9.4', true );
		} else {
			wp_enqueue_style( 'ceam-leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4' );
			wp_enqueue_script( 'ceam-leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true );
		}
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
	 * Finder and map settings (0.22.0, Stage 5).
	 *
	 * Every Stage 5 behaviour that could plausibly change later is
	 * behind an admin setting on the Settings screen, grouped under
	 * "Finder & map" (see CEAM_Admin::register_settings()). Each
	 * setting is stored as its own ceam_finder_* option with the
	 * value 'yes' or 'no' - except the nearby-search radius, which
	 * is a number of miles with its own option, sanitizer and
	 * Settings field (see get_nearby_radius_miles()). Each defaults
	 * to Simon's chosen answer, so a fresh install behaves exactly
	 * as decided. The Settings screen renders the labels and
	 * descriptions from this list, so there is one source of truth.
	 *
	 * @return array Setting key => array( 'label' => ..., 'description' => ... ).
	 */
	public static function get_finder_setting_definitions() {
		return array(
			'town_geocoding' => array(
				'label'       => __( 'Plot town-only members on the map', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Members with a town but no postcode are plotted by geocoding their town name (Postcodes.io place lookup). Town markers are less precise than postcode-area markers and are marked as town-based on the map.', 'cosplay-event-attendees-manager' ),
			),
			'nearby_search' => array(
				'label'       => __( 'Location search finds members within a radius', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Searching a town or postcode area also finds members within the radius below: members whose postcode area is within that distance, and town-only members whose town is within it (for example, "Worthing" finds BN11–BN14 members).', 'cosplay-event-attendees-manager' ),
			),
			'one_row_per_member' => array(
				'label'       => __( 'One row per member in the finder table', 'cosplay-event-attendees-manager' ),
				'description' => __( 'The finder table shows one row per member, with their characters grouped in one cell, instead of one row per member–character association.', 'cosplay-event-attendees-manager' ),
			),
			'show_geocoding_failures' => array(
				'label'       => __( 'Show geocoding failures on the finder', 'cosplay-event-attendees-manager' ),
				'description' => __( 'When a member cannot be plotted because Postcodes.io could not be reached, or could not locate their postcode area or town, say so on the finder instead of silently leaving them off the map.', 'cosplay-event-attendees-manager' ),
			),
			'cap_popups' => array(
				'label'       => __( 'Cap long map popups', 'cosplay-event-attendees-manager' ),
				'description' => __( 'When many members share one marker, the popup lists the first 5 and offers a link to show them all, instead of one long list.', 'cosplay-event-attendees-manager' ),
			),
			'leaflet_bundled' => array(
				'label'       => __( 'Load Leaflet from the plugin (bundled)', 'cosplay-event-attendees-manager' ),
				'description' => __( 'The Leaflet map library loads from the plugin files instead of unpkg.com. Map tiles still come from OpenStreetMap.', 'cosplay-event-attendees-manager' ),
			),
			'directory_search_town' => array(
				'label'       => __( 'Directory search matches town', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Searching the member directory also matches a member\'s town, as well as their name, character and franchise. The town itself is never shown on directory cards.', 'cosplay-event-attendees-manager' ),
			),
		);
	}

	/**
	 * Whether one finder/map setting is enabled.
	 *
	 * Unknown keys are off. Every known setting defaults to 'yes'
	 * (Simon's Stage 5 answer) when the option has never been saved.
	 *
	 * @param string $key Setting key, without the ceam_finder_ prefix.
	 * @return bool
	 */
	public static function finder_setting_enabled( $key ) {
		$definitions = self::get_finder_setting_definitions();
		if ( ! isset( $definitions[ $key ] ) ) {
			return false;
		}
		return 'yes' === get_option( 'ceam_finder_' . $key, 'yes' );
	}

	/**
	 * Nearby-search radius in miles (0.22.0, Stage 5).
	 *
	 * Simon's radius approval: location search finds members within
	 * this many miles of the searched place, default 20. It is a
	 * number setting, not a yes/no toggle, so it has its own option
	 * (ceam_finder_nearby_radius_miles), sanitizer and Settings
	 * field - it does not go through get_finder_setting_definitions()
	 * or finder_setting_enabled(). Clamped to 1–50 miles: distances
	 * are computed locally in PHP (see the radius search in
	 * render_finder()), so there is no service-side cap - the clamp
	 * is only a sane bound, not a limit imposed by Postcodes.io.
	 *
	 * @return int Miles, 1–50.
	 */
	public static function get_nearby_radius_miles() {
		$miles = absint( get_option( 'ceam_finder_nearby_radius_miles', 10 ) );
		if ( $miles < 1 ) {
			return 10;
		}
		return min( $miles, 50 );
	}

	/**
	 * Great-circle distance between two points, in miles (0.22.0).
	 *
	 * Haversine formula, Earth radius 3,958.8 miles. Used to check
	 * whether a member's coordinates are within the
	 * nearby-search radius of the search anchor.
	 *
	 * @param float $lat1 Latitude of the first point.
	 * @param float $lon1 Longitude of the first point.
	 * @param float $lat2 Latitude of the second point.
	 * @param float $lon2 Longitude of the second point.
	 * @return float Distance in miles.
	 */
	private static function haversine_miles( $lat1, $lon1, $lat2, $lon2 ) {
		$earth_radius_miles = 3958.8;
		$lat1_rad  = deg2rad( (float) $lat1 );
		$lat2_rad  = deg2rad( (float) $lat2 );
		$delta_lat = deg2rad( (float) $lat2 - (float) $lat1 );
		$delta_lon = deg2rad( (float) $lon2 - (float) $lon1 );
		$a = sin( $delta_lat / 2 ) * sin( $delta_lat / 2 ) + cos( $lat1_rad ) * cos( $lat2_rad ) * sin( $delta_lon / 2 ) * sin( $delta_lon / 2 );
		return 2 * $earth_radius_miles * asin( min( 1, sqrt( $a ) ) );
	}

	/**
	 * Geocoding cache version (0.22.0, Stage 5).
	 *
	 * Geocoding results are cached in transients. Bumping the version
	 * (from the finder's "Clear cached locations" button) invalidates
	 * every cached lookup at once, so a failed or stale lookup is
	 * re-fetched instead of waiting out its expiry. Old transients
	 * are left to expire naturally.
	 *
	 * @return int
	 */
	private static function get_geocode_cache_version() {
		return (int) get_option( 'ceam_geocode_cache_version', 0 );
	}

	/**
	 * Clear the cached geocoding lookups (0.22.0, Stage 5).
	 *
	 * Bumps the cache version (see get_geocode_cache_version()),
	 * which invalidates every cached postcode-area, town and
	 * nearby-area lookup. Used from the finder screen, next to the
	 * failure notice, so an admin who sees a geocoding failure can
	 * retry the lookups instead of waiting for the cached failure
	 * to expire.
	 *
	 * @return void
	 */
	public function handle_clear_geocode_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to do that.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( 'ceam_clear_geocode_cache' );
		update_option( 'ceam_geocode_cache_version', self::get_geocode_cache_version() + 1 );
		wp_safe_redirect( add_query_arg( 'ceam_cache_cleared', '1', admin_url( 'admin.php?page=ceam-member-finder' ) ) );
		exit;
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
	 * Shown wherever a member has no profile image - directory cards
	 * and member detail pages. The URL is a Settings-screen field so
	 * the admin can change it; this is the fallback when the setting
	 * has never been saved.
	 */
	const DEFAULT_MEMBER_ICON_URL = 'https://cosplay-allstars.co.uk/wp-content/uploads/2026/12/logo-100x100.png';

	/** Option (0.27.0, Stage 10 Q2): 'yes' or 'no' - delete a member's profile image attachment when their account is closed. Default 'yes' (Simon's answer). */
	const CLOSE_DELETE_IMAGE_OPTION = 'ceam_close_account_delete_image';

	/**
	 * Whether closing an account deletes the member's profile
	 * image (0.27.0, Stage 10 Q2). Simon's answer was Yes; the
	 * fallback when the option has never been saved is 'yes',
	 * applied here where the value is read, as with the other
	 * stages' settings.
	 *
	 * @return bool
	 */
	public static function delete_profile_image_on_closure() {
		return 'no' !== get_option( self::CLOSE_DELETE_IMAGE_OPTION, 'yes' );
	}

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

	/** Option (0.40.1): the character awaiting image URL. Empty is the off state - there is no built-in fallback image. */
	const CHARACTER_PLACEHOLDER_URL_OPTION = 'ceam_character_placeholder_url';

	/**
	 * The configured character awaiting image URL, or '' when
	 * the feature is off (0.40.1).
	 *
	 * The owner approved a branded placeholder (blue/pink
	 * split, yellow starburst, the group logo, "IMAGE COMING
	 * SOON") for characters that have no photo, and wanted to
	 * be able to swap it later without a code change - so the
	 * image itself lives in the Media Library like the award
	 * icons and group logos, and only its address is stored
	 * here, in a Settings-screen field beside the default
	 * member icon URL. Unlike the member icon there is no
	 * shipped fallback URL: an empty value means the feature
	 * is off and every character image renders exactly as it
	 * did before 0.40.1.
	 *
	 * @return string URL or ''.
	 */
	public static function get_character_placeholder_url() {
		$url = get_option( self::CHARACTER_PLACEHOLDER_URL_OPTION, '' );
		if ( ! is_string( $url ) ) {
			return '';
		}
		return trim( $url );
	}

	/**
	 * The awaiting image as an <img> tag, or '' when the
	 * feature is off (0.40.1).
	 *
	 * Built to drop into the places a catalogue character
	 * image renders - the picker thumbnails, the personal
	 * photo preview, the profile character cards and the
	 * character directory cards - between the real image and
	 * those places' existing fallbacks. The caller passes the
	 * same class the real image carries at that site, so the
	 * stylesheet's size and object-fit treatment crops the
	 * (square) placeholder exactly like a photo, and the same
	 * alt text the real image would carry there.
	 *
	 * @param string $class  CSS class for the tag.
	 * @param string $alt    Alt text (the character's name, as
	 *                       the real images carry at each site;
	 *                       '' at the decorative picker sites).
	 * @param int    $width  Width attribute, or 0 for none.
	 * @param int    $height Height attribute, or 0 for none.
	 * @return string <img> HTML, or '' when no URL is set.
	 */
	public static function get_character_placeholder_image( $class, $alt = '', $width = 0, $height = 0 ) {
		$url = self::get_character_placeholder_url();
		if ( '' === $url ) {
			return '';
		}
		$dimensions = '';
		if ( $width > 0 && $height > 0 ) {
			$dimensions = ' width="' . esc_attr( $width ) . '" height="' . esc_attr( $height ) . '"';
		}
		return '<img src="' . esc_url( $url ) . '" class="' . esc_attr( $class ) . '" alt="' . esc_attr( $alt ) . '"' . $dimensions . '>';
	}

	/** User meta (0.45.0): the member's social links - one array of URL strings keyed by network (see get_social_link_definitions()). Only networks with an address are stored. */
	const SOCIAL_LINKS_META = 'ceam_social_links';

	/** User meta (0.45.0): the member's profile gallery - an ordered list of attachment IDs. */
	const GALLERY_META = 'ceam_profile_gallery';

	/** User meta (0.60.0): the catalogue ID of the member's My Favourite Cosplay, when they have chosen one. Profile display only. */
	const FAVOURITE_CHARACTER_META = 'ceam_favourite_character_id';

	/** The most photos a member's profile gallery can hold (0.45.0). */
	const GALLERY_MAX = 12;

	/**
	 * The social networks a member can link from their
	 * profile (0.45.0), in display order: key => label.
	 *
	 * The owner's rule for display is "no link, no image":
	 * a network the member has not filled in shows nothing
	 * at all - no icon, no placeholder - and every network
	 * that does show uses the one generic icon
	 * (render_social_links()), never a network's own logo.
	 *
	 * @return array Network key => display label.
	 */
	public static function get_social_link_definitions() {
		return array(
			'facebook'  => __( 'Facebook', 'cosplay-event-attendees-manager' ),
			'instagram' => __( 'Instagram', 'cosplay-event-attendees-manager' ),
			'x'         => __( 'X (Twitter)', 'cosplay-event-attendees-manager' ),
			'tiktok'    => __( 'TikTok', 'cosplay-event-attendees-manager' ),
			'youtube'   => __( 'YouTube', 'cosplay-event-attendees-manager' ),
			'website'   => __( 'Website', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * A member's social links (0.45.0): the networks they
	 * have filled in, in the definitions' order, as
	 * key => URL. Empty when they have none - the state
	 * the renderers test for, so no social row is shown.
	 *
	 * @param int $user_id User ID.
	 * @return array Network key => URL.
	 */
	public static function get_member_social_links( $user_id ) {
		$stored = get_user_meta( $user_id, self::SOCIAL_LINKS_META, true );
		$links  = array();
		if ( is_array( $stored ) ) {
			foreach ( self::get_social_link_definitions() as $key => $label ) {
				$url = isset( $stored[ $key ] ) ? trim( (string) $stored[ $key ] ) : '';
				if ( '' !== $url ) {
					$links[ $key ] = $url;
				}
			}
		}
		return $links;
	}

	/**
	 * Whether one web address is genuine - the cosplay
	 * groups' test (CEAM_Groups::is_valid_web_address(),
	 * 0.24.0 fix round), carried here as this class's own
	 * copy, as with the directory helpers below: after
	 * giving a bare address a scheme, it must parse as
	 * http or https with a host shaped like a hostname.
	 * esc_url_raw() alone is not a test - it "rescues"
	 * text like "not a url" into http://not%20a%20url.
	 *
	 * @param string $value Submitted address.
	 * @return bool
	 */
	private static function is_valid_web_address( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return false;
		}
		if ( false === strpos( $value, '://' ) ) {
			$value = 'https://' . $value;
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || empty( $parts['host'] ) ) {
			return false;
		}
		return 1 === preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/i', $parts['host'] );
	}

	/**
	 * Clean one submitted web address, exactly as the
	 * cosplay groups' addresses are cleaned
	 * (CEAM_Groups::clean_web_address()): empty stays
	 * empty, a bare address gains a scheme, a genuine
	 * address is returned through esc_url_raw(), and
	 * anything else returns null so the caller can
	 * refuse the save with a clear message.
	 *
	 * @param string $value Submitted address.
	 * @return string|null Cleaned URL, '' for empty, null for invalid.
	 */
	private static function clean_web_address( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! self::is_valid_web_address( $value ) ) {
			return null;
		}
		if ( false === strpos( $value, '://' ) ) {
			$value = 'https://' . $value;
		}
		return esc_url_raw( $value );
	}

	/**
	 * A member's gallery photo IDs (0.45.0), in the
	 * order they show on the profile.
	 *
	 * Only attachments that still exist are returned:
	 * a photo removed from the Media Library drops out
	 * of the gallery rather than leaving a broken
	 * frame, and the next save stores the shortened
	 * list. Duplicates are dropped.
	 *
	 * @param int $user_id User ID.
	 * @return array Attachment IDs.
	 */
	public static function get_member_gallery_ids( $user_id ) {
		$stored = get_user_meta( $user_id, self::GALLERY_META, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$ids = array();
		foreach ( $stored as $id ) {
			$id = absint( $id );
			if ( $id > 0 && 'attachment' === get_post_type( $id ) && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * The member's social links as a row (0.45.0), for
	 * the profile hero: one link per network the member
	 * has filled in, and nothing at all - no row, no
	 * placeholders - when they have filled in none (the
	 * owner's "no link, no image" rule).
	 *
	 * Every link carries the same generic icon: an
	 * inline SVG share mark in currentColor, the login
	 * menu glyph's pattern - never a network's own
	 * logo. The network's name is the link's text and
	 * its title, so the row reads the same with images
	 * or CSS unavailable.
	 *
	 * @param int $user_id User ID.
	 * @return string HTML, or '' when there is nothing to show.
	 */
	private static function render_social_links( $user_id ) {
		$links = self::get_member_social_links( $user_id );
		if ( ! $links ) {
			return '';
		}
		$labels = self::get_social_link_definitions();
		$icon   = '<svg viewBox="0 0 24 24" width="18" height="18" focusable="false"><path fill="currentColor" d="M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7c.05-.23.09-.46.09-.7s-.04-.47-.09-.7l7.05-4.11c.54.5 1.25.81 2.04.81 1.66 0 3-1.34 3-3s-1.34-3-3-3-3 1.34-3 3c0 .24.04.47.09.7L8.04 9.81C7.5 9.31 6.79 9 6 9c-1.66 0-3 1.34-3 3s1.34 3 3 3c.79 0 1.5-.31 2.04-.81l7.12 4.16c-.05.21-.08.43-.08.65 0 1.61 1.31 2.92 2.92 2.92 1.61 0 2.92-1.31 2.92-2.92s-1.31-2.92-2.92-2.92z"/></svg>';
		$out    = '<ul class="ceam-profile-social">';
		foreach ( $links as $key => $url ) {
			$label = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
			$out  .= '<li><a class="ceam-social-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $label ) . '"><span class="ceam-social-icon" aria-hidden="true">' . $icon . '</span><span class="ceam-social-name">' . esc_html( $label ) . '</span></a></li>';
		}
		$out .= '</ul>';
		return $out;
	}

	/**
	 * The member's photo gallery as a section (0.45.0),
	 * shared by the public detail page and My Profile's
	 * view mode: a grid of thumbnails (the medium size,
	 * never the uploaded original), each linking to the
	 * larger (large size) version. Renders nothing when
	 * the member has no gallery photos.
	 *
	 * @param int $user_id User ID.
	 * @return string HTML, or '' when there is nothing to show.
	 */
	private static function render_gallery_section( $user_id ) {
		$ids = self::get_member_gallery_ids( $user_id );
		if ( ! $ids ) {
			return '';
		}
		$items = '';
		foreach ( $ids as $id ) {
			$image = wp_get_attachment_image( $id, 'medium', false, array( 'class' => 'ceam-gallery-image' ) );
			if ( ! $image ) {
				continue;
			}
			$large = wp_get_attachment_image_url( $id, 'large' );
			if ( ! $large ) {
				$large = wp_get_attachment_image_url( $id, 'medium' );
			}
			$items .= $large
				? '<a class="ceam-gallery-item" href="' . esc_url( $large ) . '">' . $image . '</a>'
				: '<span class="ceam-gallery-item">' . $image . '</span>';
		}
		if ( '' === $items ) {
			return '';
		}
		return '<section class="ceam-profile-gallery"><h3 class="ceam-title">' . esc_html__( 'Gallery', 'cosplay-event-attendees-manager' ) . '</h3><div class="ceam-gallery-grid">' . $items . '</div></section>';
	}

	/**
	 * Apply a profile save's gallery changes (0.45.0):
	 * the removals the member ticked, then their new
	 * uploads, in the order they were chosen.
	 *
	 * The uploads follow the profile image's rules
	 * (handle_profile_image_upload()): JPG, PNG or WebP,
	 * no larger than 5 MB each, and an upload WordPress
	 * accepts but that is not one of those types is
	 * deleted again. The gallery holds at most
	 * GALLERY_MAX photos: uploads past the cap are
	 * refused and the photos already there are kept.
	 * Removing a photo takes it out of the gallery list
	 * only - the attachment itself stays in the Media
	 * Library, exactly as a replaced profile image does.
	 * The list is written here, beside the profile image
	 * handling, whether or not the rest of the save
	 * succeeds. Returns true when any chosen file could
	 * not be accepted, so the save can report it
	 * alongside its success.
	 *
	 * @param int $user_id User ID.
	 * @return bool True when an upload failed or was refused.
	 */
	private static function handle_gallery_update( $user_id ) {
		$remove      = isset( $_POST['ceam_gallery_remove'] ) && is_array( $_POST['ceam_gallery_remove'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ceam_gallery_remove'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is passed through absint above.
		$has_uploads = ! empty( $_FILES['ceam_gallery_images']['name'] ) && is_array( $_FILES['ceam_gallery_images']['name'] ) && (bool) array_filter( $_FILES['ceam_gallery_images']['name'] );
		if ( ! $remove && ! $has_uploads ) {
			return false;
		}
		$ids = self::get_member_gallery_ids( $user_id );
		if ( $remove ) {
			$ids = array_values( array_diff( $ids, $remove ) );
		}
		$error = false;
		if ( $has_uploads ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$files = $_FILES['ceam_gallery_images']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file array entries are rebuilt below and passed to media_handle_upload(), which validates them.
			foreach ( array_keys( $files['name'] ) as $index ) {
				if ( '' === (string) $files['name'][ $index ] ) {
					continue;
				}
				$error_code = isset( $files['error'][ $index ] ) ? (int) $files['error'][ $index ] : UPLOAD_ERR_NO_FILE;
				if ( UPLOAD_ERR_NO_FILE === $error_code ) {
					continue;
				}
				if ( count( $ids ) >= self::GALLERY_MAX || UPLOAD_ERR_OK !== $error_code || ( ! empty( $files['size'][ $index ] ) && (int) $files['size'][ $index ] > 5 * MB_IN_BYTES ) ) {
					// Past the cap, a failed transfer, or
					// over the size limit: the file is
					// refused and the gallery keeps what
					// it already holds.
					$error = true;
					continue;
				}
				// The nested file entry is rebuilt into
				// the flat shape media_handle_upload()
				// expects, as the character photo upload
				// (handle_character_image_upload()) does.
				$_FILES['ceam_gallery_file'] = array(
					'name'     => $files['name'][ $index ],
					'type'     => isset( $files['type'][ $index ] ) ? $files['type'][ $index ] : '',
					'tmp_name' => isset( $files['tmp_name'][ $index ] ) ? $files['tmp_name'][ $index ] : '',
					'error'    => $error_code,
					'size'     => isset( $files['size'][ $index ] ) ? (int) $files['size'][ $index ] : 0,
				);
				$upload = media_handle_upload( 'ceam_gallery_file', 0 );
				unset( $_FILES['ceam_gallery_file'] );
				if ( is_wp_error( $upload ) ) {
					$error = true;
					continue;
				}
				$mime = get_post_mime_type( $upload );
				if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
					$ids[] = (int) $upload;
				} else {
					wp_delete_attachment( $upload, true );
					$error = true;
				}
			}
		}
		if ( $ids ) {
			update_user_meta( $user_id, self::GALLERY_META, $ids );
		} else {
			delete_user_meta( $user_id, self::GALLERY_META );
		}
		return $error;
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
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$count  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) );
		return self::profile_completeness_from_character_count( $user_id, $count );
	}

	/**
	 * Profile completeness for many members (0.83.0).
	 *
	 * The award matrix needs every member at once. Character
	 * counts come from one grouped query, then each member
	 * goes through exactly the same parts as
	 * get_profile_completeness(), so the matrix, Profile
	 * Warrior and My Profile can never disagree. User and
	 * meta caches are left to WordPress, which primes them
	 * for a member query.
	 *
	 * @param array $user_ids User IDs.
	 * @return array User ID to completeness.
	 */
	public static function get_profile_completeness_for_users( $user_ids ) {
		$user_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $user_ids ) ) ) );
		if ( ! $user_ids ) {
			return array();
		}
		global $wpdb;
		$tables       = CEAM_Database::get_table_names();
		$placeholders = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, COUNT(*) AS character_count FROM {$tables['member_characters']} WHERE user_id IN ({$placeholders}) GROUP BY user_id", $user_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only, values prepared.
		$counts       = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row->user_id ] = (int) $row->character_count;
		}
		$completeness = array();
		foreach ( $user_ids as $user_id ) {
			$completeness[ $user_id ] = self::profile_completeness_from_character_count( $user_id, isset( $counts[ $user_id ] ) ? $counts[ $user_id ] : 0 );
		}
		return $completeness;
	}

	/**
	 * The one completeness calculation, given a character count.
	 *
	 * @param int $user_id         User ID.
	 * @param int $character_count Member character rows.
	 * @return array
	 */
	private static function profile_completeness_from_character_count( $user_id, $character_count ) {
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
		$parts['characters'] = $character_count > 0 ? $weight : 0.0;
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
	 * save date. Rows for archived characters are left alone -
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
				// 0.28.0: a Reserved character can only be newly
				// claimed by its assigned member. A claim the
				// member already holds is in $existing_ids and
				// never reaches this loop, so existing claims
				// survive a character becoming Reserved (Simon's
				// Q2) - only the new insert is refused.
				if ( CEAM_Character_Admin::reserved_blocked_for_id( $character_id, $user_id ) ) {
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
	 * Save My Favourite Cosplay (0.60.0).
	 *
	 * Called only after save_member_characters() has
	 * succeeded, and judged against the member's actual
	 * active claims in the database, never the submitted
	 * form alone. That matters because unticking a
	 * character only hides its personal block, so a checked
	 * favourite radio can still submit; a new Reserved
	 * claim can also have been skipped, while an import
	 * selection has by then been resolved to a real claim.
	 * A submitted character that is not a current active
	 * claim clears the choice, as does the administrator
	 * form's No favourite option (0.60.1). Callers do not
	 * call this when the field is absent, so an old form
	 * leaves the stored choice alone; rendering ignores a
	 * stored choice while it is not an active claim. Public
	 * so the admin member edit form uses exactly the same
	 * database validation as the member's own save.
	 *
	 * @param int $user_id      Member's user ID.
	 * @param int $character_id Submitted catalogue character ID.
	 * @return void
	 */
	public static function save_favourite_character( $user_id, $character_id ) {
		global $wpdb;
		$tables          = CEAM_Database::get_table_names();
		$character_id    = absint( $character_id );
		$is_active_claim = $character_id && $wpdb->get_var( $wpdb->prepare(
			"SELECT mc.character_id FROM {$tables['member_characters']} mc
			INNER JOIN {$tables['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND mc.character_id = %d AND c.status = 'active'
			LIMIT 1",
			$user_id,
			$character_id
		) );
		if ( $is_active_claim ) {
			update_user_meta( $user_id, self::FAVOURITE_CHARACTER_META, $character_id );
		} else {
			delete_user_meta( $user_id, self::FAVOURITE_CHARACTER_META );
		}
	}

	/**
	 * Build the franchise-first groups for the character
	 * picker (0.40.0).
	 *
	 * The active catalogue is grouped by franchise: one group
	 * per franchise (alphabetical by label, the first-seen
	 * casing as the label), characters alphabetical inside
	 * their group, and characters with no franchise under
	 * "Other characters". The list is then extended with the
	 * distinct character names that appear in the imported
	 * history (ceam_history_entries) but match no active
	 * catalogue character - the owner decided on 2026-12-10
	 * that those characters are claimable too. A name that
	 * matches an archived catalogue record is offered as that
	 * record, in the record's own franchise group, carrying
	 * the record's ID as an 'archived:<id>' value; a name
	 * with no catalogue record at all is offered by name only
	 * ('new:<name>'), in a final "More characters from past
	 * events" group. Names are matched with the proposals'
	 * duplicate-check normalisation
	 * (CEAM_Character_Proposals::normalise_name() - case- and
	 * punctuation-insensitive), so a history spelling can
	 * never shadow a catalogue character. An archived record
	 * that is Reserved for someone else is not offered:
	 * import entries are never Reserved, and offering one
	 * would promise a claim the save must refuse.
	 *
	 * Nothing is created or reactivated here - records are
	 * only made real by a save that ticks the entry (see
	 * resolve_import_character_ids()).
	 *
	 * Every entry is a catalogue-shaped row carrying two
	 * extra properties: picker_kind ('active', 'archived' or
	 * 'new') and picker_value (the checkbox value).
	 *
	 * @param array $characters Active catalogue rows.
	 * @param int   $user_id    Member the picker is for.
	 * @return array Ordered groups: each an array with key,
	 *               label and entries.
	 */
	private static function build_character_picker_groups( $characters, $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		$named_groups = array();
		$other_group  = null;
		$past_group   = null;

		foreach ( (array) $characters as $character ) {
			$character->picker_kind  = 'active';
			$character->picker_value = (string) (int) $character->id;
			$franchise = trim( (string) $character->franchise );
			if ( '' === $franchise ) {
				if ( null === $other_group ) {
					$other_group = array( 'key' => '__other__', 'label' => __( 'Other characters', 'cosplay-event-attendees-manager' ), 'entries' => array() );
				}
				$other_group['entries'][] = $character;
				continue;
			}
			$franchise_key = strtolower( $franchise );
			if ( ! isset( $named_groups[ $franchise_key ] ) ) {
				$named_groups[ $franchise_key ] = array( 'key' => $franchise_key, 'label' => $franchise, 'entries' => array() );
			}
			$named_groups[ $franchise_key ]['entries'][] = $character;
		}

		// The import extension: distinct history names that
		// match no active catalogue character.
		$active_names = array();
		foreach ( (array) $characters as $character ) {
			$active_names[ CEAM_Character_Proposals::normalise_name( $character->character_name ) ] = true;
		}
		$archived_by_name = array();
		$archived_rows = $wpdb->get_results( "SELECT id, character_name, franchise, description, image_attachment_id, is_reserved, reserved_user_id, status FROM {$tables['characters']} WHERE status = 'archived' ORDER BY id ASC" );
		foreach ( (array) $archived_rows as $archived_row ) {
			$archived_key = CEAM_Character_Proposals::normalise_name( $archived_row->character_name );
			if ( '' !== $archived_key && ! isset( $archived_by_name[ $archived_key ] ) ) {
				$archived_by_name[ $archived_key ] = $archived_row;
			}
		}
		$history_names = $wpdb->get_col( "SELECT DISTINCT character_name FROM {$tables['history']} WHERE TRIM(character_name) <> '' ORDER BY character_name ASC" );
		$seen_history = array();
		foreach ( (array) $history_names as $history_name ) {
			$display_name = trim( (string) $history_name );
			$history_key  = CEAM_Character_Proposals::normalise_name( $display_name );
			if ( '' === $history_key || isset( $seen_history[ $history_key ] ) ) {
				continue;
			}
			$seen_history[ $history_key ] = true;
			if ( isset( $active_names[ $history_key ] ) ) {
				continue;
			}
			if ( isset( $archived_by_name[ $history_key ] ) ) {
				$entry = $archived_by_name[ $history_key ];
				if ( CEAM_Character_Admin::reserved_blocked_for( $entry, $user_id ) ) {
					continue;
				}
				$entry->picker_kind  = 'archived';
				$entry->picker_value = 'archived:' . (int) $entry->id;
				$franchise = trim( (string) $entry->franchise );
				if ( '' === $franchise ) {
					if ( null === $other_group ) {
						$other_group = array( 'key' => '__other__', 'label' => __( 'Other characters', 'cosplay-event-attendees-manager' ), 'entries' => array() );
					}
					$other_group['entries'][] = $entry;
				} else {
					$franchise_key = strtolower( $franchise );
					if ( ! isset( $named_groups[ $franchise_key ] ) ) {
						$named_groups[ $franchise_key ] = array( 'key' => $franchise_key, 'label' => $franchise, 'entries' => array() );
					}
					$named_groups[ $franchise_key ]['entries'][] = $entry;
				}
				continue;
			}
			$entry = new stdClass();
			$entry->id                  = 0;
			$entry->character_name      = $display_name;
			$entry->franchise           = '';
			$entry->description         = '';
			$entry->image_attachment_id = 0;
			$entry->is_reserved         = 0;
			$entry->reserved_user_id    = 0;
			$entry->picker_kind         = 'new';
			$entry->picker_value        = 'new:' . $display_name;
			if ( null === $past_group ) {
				$past_group = array( 'key' => '__past__', 'label' => __( 'More characters from past events', 'cosplay-event-attendees-manager' ), 'entries' => array() );
			}
			$past_group['entries'][] = $entry;
		}

		$groups = array_values( $named_groups );
		usort( $groups, function ( $a, $b ) { return strcasecmp( $a['label'], $b['label'] ); } );
		if ( null !== $other_group ) {
			$groups[] = $other_group;
		}
		if ( null !== $past_group ) {
			$groups[] = $past_group;
		}
		foreach ( $groups as $group_index => $group ) {
			$entries = $group['entries'];
			usort( $entries, function ( $a, $b ) {
				$by_name = strcasecmp( (string) $a->character_name, (string) $b->character_name );
				if ( 0 !== $by_name ) {
					return $by_name;
				}
				return (int) $a->id - (int) $b->id;
			} );
			$groups[ $group_index ]['entries'] = $entries;
		}
		return $groups;
	}

	/**
	 * The import-list selections submitted with the profile
	 * form (0.40.0): the ceam_import_character_ids values,
	 * sanitised, empties dropped. Import entries sit on their
	 * own field so a value can never be mistaken for an
	 * active catalogue ID by the absint handling the plain
	 * ceam_character_ids field goes through.
	 *
	 * @return array Submitted import values ('archived:<id>'
	 *               and 'new:<name>' strings).
	 */
	private static function submitted_import_character_values() {
		if ( ! isset( $_POST['ceam_import_character_ids'] ) ) {
			return array();
		}
		$values = array();
		foreach ( (array) wp_unslash( $_POST['ceam_import_character_ids'] ) as $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised in the loop.
			$value = sanitize_text_field( $value );
			if ( '' !== $value ) {
				$values[] = $value;
			}
		}
		return $values;
	}

	/**
	 * Turn the picker's import-list selections into catalogue
	 * character IDs (0.40.0).
	 *
	 * Runs before save_member_characters(), which then treats
	 * the returned IDs exactly like any other ticked active
	 * character - including its Reserved refusal, which is
	 * why a selection that turns out to be Reserved for
	 * someone else is dropped here rather than reactivated.
	 * An 'archived:<id>' selection reactivates that record
	 * (its other fields are kept); a 'new:<name>' selection
	 * goes through claim_import_character_by_name(), which
	 * finds the record a previous claim may already have
	 * made before creating anything, so two members claiming
	 * the same import character share the one record.
	 *
	 * @param array $values  Submitted import values.
	 * @param int   $user_id Member claiming the characters.
	 * @return array Catalogue character IDs, all active.
	 */
	public static function resolve_import_character_ids( $values, $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$ids    = array();
		foreach ( (array) $values as $value ) {
			$value = trim( (string) $value );
			if ( 0 === strpos( $value, 'archived:' ) ) {
				$character_id = absint( substr( $value, 9 ) );
				if ( ! $character_id ) {
					continue;
				}
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, is_reserved, reserved_user_id FROM {$tables['characters']} WHERE id = %d", $character_id ) );
				if ( ! $row ) {
					continue;
				}
				if ( 'active' === $row->status ) {
					$ids[] = $character_id;
					continue;
				}
				if ( 'archived' !== $row->status || CEAM_Character_Admin::reserved_blocked_for( $row, $user_id ) ) {
					continue;
				}
				$wpdb->update( $tables['characters'], array( 'status' => 'active', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $character_id ) );
				$ids[] = $character_id;
			} elseif ( 0 === strpos( $value, 'new:' ) ) {
				$name = trim( sanitize_text_field( substr( $value, 4 ) ) );
				if ( '' === $name ) {
					continue;
				}
				$character_id = self::claim_import_character_by_name( $name, $user_id );
				if ( $character_id ) {
					$ids[] = $character_id;
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Find or create the catalogue record for an import-list
	 * name (0.40.0).
	 *
	 * The lookup runs over the whole catalogue under the
	 * proposals' duplicate-check normalisation: an active
	 * match is returned as it stands (a previous claim - this
	 * member's or another's - already made the character
	 * real, and no second record may be created), an archived
	 * match is reactivated and returned, and only a name with
	 * no record at all is inserted, as a new active character
	 * with an empty franchise for an administrator to flesh
	 * out in the catalogue later. A match that is Reserved
	 * for someone else returns 0: the claim is refused, and
	 * an archived record stays archived.
	 *
	 * @param string $name    Character name from the import list.
	 * @param int    $user_id Member claiming the character.
	 * @return int Catalogue character ID, or 0 when refused.
	 */
	private static function claim_import_character_by_name( $name, $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$target = CEAM_Character_Proposals::normalise_name( $name );
		if ( '' === $target ) {
			return 0;
		}
		$archived_match = null;
		$blocked_active = false;
		foreach ( (array) $wpdb->get_results( "SELECT id, character_name, status, is_reserved, reserved_user_id FROM {$tables['characters']} ORDER BY id ASC" ) as $row ) {
			if ( CEAM_Character_Proposals::normalise_name( $row->character_name ) !== $target ) {
				continue;
			}
			if ( 'active' === $row->status ) {
				if ( CEAM_Character_Admin::reserved_blocked_for( $row, $user_id ) ) {
					// A Reserved namesake blocks the name
					// itself for this member: the claim is
					// refused outright below, never routed
					// around the Reserved record by
					// reactivating or creating another.
					$blocked_active = true;
					continue;
				}
				return (int) $row->id;
			}
			if ( 'archived' === $row->status && null === $archived_match ) {
				$archived_match = $row;
			}
		}
		if ( $blocked_active ) {
			return 0;
		}
		if ( null !== $archived_match ) {
			if ( CEAM_Character_Admin::reserved_blocked_for( $archived_match, $user_id ) ) {
				return 0;
			}
			$wpdb->update( $tables['characters'], array( 'status' => 'active', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $archived_match->id ) );
			return (int) $archived_match->id;
		}
		$now      = current_time( 'mysql' );
		$inserted = $wpdb->insert(
			$tables['characters'],
			array(
				'character_name'      => $name,
				'franchise'           => '',
				'description'         => '',
				'image_attachment_id' => 0,
				'allocation_type'     => 'single',
				'allocation_limit'    => 1,
				'is_wanted'           => 0,
				'is_reserved'         => 0,
				'reserved_user_id'    => 0,
				'status'              => 'active',
				'created_at'          => $now,
				'updated_at'          => $now,
			),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Save a member's personal versions of their characters
	 * (0.36.0): their own name, photo and short bio against
	 * each character they hold.
	 *
	 * Runs after save_member_characters(), against the rows
	 * that save has just settled, so a newly ticked character's
	 * row exists before its personal fields are written. Only
	 * characters the member actually holds can be written, and
	 * only inputs actually submitted for a character are
	 * touched: a save with no personal inputs for a character
	 * (the admin edit form has none; a newly ticked character
	 * whose fields were never opened has none) leaves its
	 * stored values exactly as they were. An emptied name or
	 * bio is stored as NULL and the "Use the catalogue photo
	 * instead" control zeroes the image id - either way the
	 * field goes back to following the master catalogue row.
	 * Nothing here copies a master value into a personal
	 * column; the fallback happens at render time.
	 *
	 * @param int   $user_id       User ID.
	 * @param array $character_ids Character IDs from the claim save (unused for
	 *                             membership - the held rows are re-read).
	 * @return bool True when a character photo upload was attempted and failed.
	 */
	public static function save_member_character_personal( $user_id, $character_ids ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$held   = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT character_id, personal_name, personal_image_id, personal_bio FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) ) as $row ) {
			$held[ (int) $row->character_id ] = $row;
		}
		if ( ! $held ) {
			return false;
		}
		$names  = isset( $_POST['ceam_personal_name'] ) && is_array( $_POST['ceam_personal_name'] ) ? (array) wp_unslash( $_POST['ceam_personal_name'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised below before use.
		$bios   = isset( $_POST['ceam_personal_bio'] ) && is_array( $_POST['ceam_personal_bio'] ) ? (array) wp_unslash( $_POST['ceam_personal_bio'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised below before use.
		$clears = isset( $_POST['ceam_character_image_clear'] ) && is_array( $_POST['ceam_character_image_clear'] ) ? (array) wp_unslash( $_POST['ceam_character_image_clear'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the presence of each key is read.
		$submitted = array();
		foreach ( array_keys( $names ) as $character_id ) {
			$submitted[ absint( $character_id ) ] = true;
		}
		foreach ( array_keys( $bios ) as $character_id ) {
			$submitted[ absint( $character_id ) ] = true;
		}
		foreach ( array_keys( $clears ) as $character_id ) {
			$submitted[ absint( $character_id ) ] = true;
		}
		if ( ! empty( $_FILES['ceam_character_image']['name'] ) && is_array( $_FILES['ceam_character_image']['name'] ) ) {
			foreach ( array_keys( $_FILES['ceam_character_image']['name'] ) as $character_id ) {
				$submitted[ absint( $character_id ) ] = true;
			}
		}
		$upload_error = false;
		foreach ( array_keys( $submitted ) as $character_id ) {
			if ( ! isset( $held[ $character_id ] ) ) {
				continue;
			}
			$row  = $held[ $character_id ];
			$data = array();
			if ( array_key_exists( $character_id, $names ) ) {
				$name = trim( sanitize_text_field( $names[ $character_id ] ) );
				$data['personal_name'] = '' === $name ? null : $name;
			}
			if ( array_key_exists( $character_id, $bios ) ) {
				$bio = trim( sanitize_textarea_field( $bios[ $character_id ] ) );
				$data['personal_bio'] = '' === $bio ? null : $bio;
			}
			if ( ! empty( $clears[ $character_id ] ) ) {
				// The clear control wins over a file chosen in
				// the same submit: the member asked for the
				// catalogue photo back.
				$data['personal_image_id'] = 0;
			} else {
				$uploaded = self::handle_character_image_upload( $character_id );
				if ( is_wp_error( $uploaded ) ) {
					// The rest of the row still saves; only the
					// photo keeps its previous value, and the
					// form reports the failure.
					$upload_error = true;
				} elseif ( $uploaded > 0 ) {
					$data['personal_image_id'] = $uploaded;
				}
			}
			if ( ! $data ) {
				continue;
			}
			$changed = false;
			foreach ( $data as $column => $value ) {
				$stored = 'personal_image_id' === $column ? (int) $row->$column : $row->$column;
				if ( $stored !== $value ) {
					$changed = true;
					break;
				}
			}
			if ( $changed ) {
				$wpdb->update( $tables['member_characters'], $data, array( 'user_id' => $user_id, 'character_id' => $character_id ) );
			}
		}
		return $upload_error;
	}

	/**
	 * Handle one character photo upload (0.36.0).
	 *
	 * Modelled on the costume photo upload
	 * (CEAM_Public::handle_costume_upload()): the same 5 MB
	 * limit and the same JPG/PNG/WebP types. The file input is
	 * nested (ceam_character_image[character]), so the
	 * per-character entry is rebuilt into the flat shape
	 * media_handle_upload() expects.
	 *
	 * @param int $character_id Character ID the upload belongs to.
	 * @return int|WP_Error Attachment ID, 0 when no file was
	 *                      chosen for this character, WP_Error
	 *                      when a chosen file could not be
	 *                      accepted.
	 */
	private static function handle_character_image_upload( $character_id ) {
		if ( empty( $_FILES['ceam_character_image']['name'][ $character_id ] ) ) {
			return 0;
		}
		$files      = $_FILES['ceam_character_image']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file array is passed to media_handle_upload(), which validates it.
		$error_code = isset( $files['error'][ $character_id ] ) ? (int) $files['error'][ $character_id ] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_NO_FILE === $error_code ) {
			return 0;
		}
		if ( UPLOAD_ERR_OK !== $error_code ) {
			return new WP_Error( 'ceam_character_upload', CEAM_Faults::tag( 'CEAM-MEMBER-016', __( 'The character photo upload failed.', 'cosplay-event-attendees-manager' ) ) );
		}
		$max_image_size = 5 * MB_IN_BYTES;
		if ( ! empty( $files['size'][ $character_id ] ) && (int) $files['size'][ $character_id ] > $max_image_size ) {
			return new WP_Error( 'ceam_character_upload', CEAM_Faults::tag( 'CEAM-MEMBER-016', __( 'The character photo is too large.', 'cosplay-event-attendees-manager' ) ) );
		}
		$_FILES['ceam_character_file'] = array(
			'name'     => $files['name'][ $character_id ],
			'type'     => isset( $files['type'][ $character_id ] ) ? $files['type'][ $character_id ] : '',
			'tmp_name' => isset( $files['tmp_name'][ $character_id ] ) ? $files['tmp_name'][ $character_id ] : '',
			'error'    => $error_code,
			'size'     => isset( $files['size'][ $character_id ] ) ? (int) $files['size'][ $character_id ] : 0,
		);
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$upload = media_handle_upload( 'ceam_character_file', 0 );
		unset( $_FILES['ceam_character_file'] );
		if ( is_wp_error( $upload ) ) {
			return $upload;
		}
		$mime = get_post_mime_type( $upload );
		if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return (int) $upload;
		}
		wp_delete_attachment( $upload, true );
		return new WP_Error( 'ceam_character_upload', CEAM_Faults::tag( 'CEAM-MEMBER-016', __( 'The character photo must be a JPG, PNG or WebP image.', 'cosplay-event-attendees-manager' ) ) );
	}

	/**
	 * Carry out an account closure (0.19.0 rules, shared in 0.21.0).
	 *
	 * The data rules are exactly the 0.19.0 self-closure rules, and
	 * both the member's own closure and the admin-initiated closure
	 * on the Members screen run through here, so they cannot drift
	 * apart: the member_characters rows are deleted, the profile
	 * image attachment is deleted too when the Stage 10 setting
	 * says so (0.27.0, Q2 - otherwise the file would stay in the
	 * Media Library, publicly reachable by its URL, after the
	 * member's data was meant to be gone), and since 0.45.0 the
	 * member's gallery photos - their own uploads in the same
	 * way - are deleted under the same setting; then
	 * wp_delete_user() removes the user and all user meta. What
	 * survives: registrations and daily allocations keep their
	 * user_id (shown as "User N"), catalogue characters are
	 * untouched, and posts are reassigned to the first
	 * administrator. (The characters table has no creator column,
	 * so there is no creator association to remove in code - the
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
		// 0.37.0: the member's group links are personal data
		// in the same way, and go with the account. The group
		// records themselves stay - only the link is removed.
		$wpdb->delete( $tables['member_groups'], array( 'user_id' => $user_id ), array( '%d' ) );
		if ( self::delete_profile_image_on_closure() ) {
			$image_id = (int) get_user_meta( $user_id, 'ceam_profile_image_id', true );
			if ( $image_id > 0 ) {
				wp_delete_attachment( $image_id, true );
			}
			// 0.45.0: the member's gallery photos are
			// their own uploads in the same way, so the
			// same setting deletes them too. (The social
			// links and the gallery list itself are user
			// meta, removed by wp_delete_user() below.)
			foreach ( self::get_member_gallery_ids( $user_id ) as $gallery_id ) {
				wp_delete_attachment( $gallery_id, true );
			}
		}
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
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Member profile data is temporarily unavailable because the database upgrade has not completed.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( ! isset( $_POST['ceam_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_profile_nonce'] ) ), 'ceam_save_member_profile' ) ) {
			// 0.53.0: a stale form used to fail silently. Nothing
			// is saved, exactly as before, but the member is sent
			// back through the same ceam_profile_error notice the
			// other validation failures below use, so the form
			// shows CEAM_Faults::nonce_message() (CEAM-GEN-002).
			$redirect_base = remove_query_arg( array( 'ceam_profile_saved', 'ceam_profile_error', 'ceam_profile_missing', 'ceam_profile_upload_error', 'ceam_character_upload_error', 'ceam_gallery_error', 'ceam_social_network' ), wp_get_referer() ? wp_get_referer() : get_permalink() );
			wp_safe_redirect( add_query_arg( 'ceam_profile_error', 'nonce', $redirect_base ) );
			exit;
		}
		$user_id      = get_current_user_id();
		$upload_error = false;
		// 0.19.0 fix: strip any stale profile-notice parameters from
		// the referer before adding a fresh one. A member re-saving
		// from an error page would otherwise keep the old error flag
		// alongside the new success flag, and the form would show
		// both notices at once (seen live with a birthdate error).
		$redirect_base = remove_query_arg( array( 'ceam_profile_saved', 'ceam_profile_error', 'ceam_profile_missing', 'ceam_profile_upload_error', 'ceam_character_upload_error', 'ceam_gallery_error', 'ceam_social_network' ), wp_get_referer() ? wp_get_referer() : get_permalink() );
		// Item 14: mandatory profile fields (Settings page). Nothing is saved at all if a mandatory field is missing; the member is sent back to the form with the missing fields listed.
		$mandatory    = self::get_mandatory_profile_fields();
		$missing      = array();
		$field_values = array(
			'town'       => isset( $_POST['ceam_town_city'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_town_city'] ) ) : '',
			'postcode'   => isset( $_POST['ceam_postcode_area'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_postcode_area'] ) ) : '',
			'biography'  => isset( $_POST['ceam_biography'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ceam_biography'] ) ) : '',
			'characters' => array_merge( isset( $_POST['ceam_character_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ceam_character_ids'] ) ) ) : array(), self::submitted_import_character_values() ),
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
		// checked before anything is written - nothing is saved at all.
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
		// 0.45.0: the social links are validated the same
		// way, before anything is written - an address that
		// is not a genuine web address refuses the whole
		// save, naming the network in the notice. The
		// cleaning mirrors the cosplay groups' addresses
		// (clean_web_address()): a bare address gains
		// https, an empty field simply clears that
		// network's link.
		$social_links = array();
		$social_input = isset( $_POST['ceam_social_links'] ) && is_array( $_POST['ceam_social_links'] ) ? (array) wp_unslash( $_POST['ceam_social_links'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised below before use.
		foreach ( self::get_social_link_definitions() as $social_key => $social_label ) {
			$cleaned_social = self::clean_web_address( isset( $social_input[ $social_key ] ) ? sanitize_text_field( $social_input[ $social_key ] ) : '' );
			if ( null === $cleaned_social ) {
				$redirect = add_query_arg( array( 'ceam_profile_error' => 'social', 'ceam_social_network' => $social_key ), $redirect_base );
				wp_safe_redirect( $redirect );
				exit;
			}
			if ( '' !== $cleaned_social ) {
				$social_links[ $social_key ] = $cleaned_social;
			}
		}
		$upload_error = self::handle_profile_image_upload( $user_id );
		// 0.45.0: the gallery's removals and new uploads are
		// applied beside the profile image, in the same
		// spirit - the gallery list is the member's own
		// media list, written whether or not the character
		// save below succeeds, and a refused photo is
		// reported alongside the save like the other
		// uploads.
		$gallery_error = self::handle_gallery_update( $user_id );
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
		// the directory or on another member's detail page.
		// Administrators can see it on the member record, and since
		// 0.77.0 the day alone may be celebrated where the member
		// ticked the birthday shout out box below, never the year.
		update_user_meta( $user_id, 'ceam_birthdate', $birthdate_check );
		// 0.19.0: a profile saved without a visibility choice (or with
		// an invalid one) takes the Settings default, not 'private'.
		$visibility = isset( $_POST['ceam_profile_visibility'] ) ? sanitize_key( wp_unslash( $_POST['ceam_profile_visibility'] ) ) : self::get_default_profile_visibility();
		if ( ! in_array( $visibility, array( 'private', 'members', 'public' ), true ) ) {
			$visibility = self::get_default_profile_visibility();
		}
		update_user_meta( $user_id, 'ceam_profile_visibility', $visibility );
		// 0.23.0 (Stage 6, Q10): the announcement opt-out. The
		// checkbox on the form is ticked when the member wants
		// announcement and new-event emails; unticking it stores
		// the opt-out flag CEAM_Mail checks before any broadcast.
		// Transactional emails are not covered by the opt-out.
		// 0.71.0: Our Allstars. The tick box starts ticked,
		// because the page only reuses profile material for
		// an audience the member has already allowed, and
		// unticking it removes the member from the homage
		// without hiding their profile. Visibility always
		// wins either way, so a Private profile never
		// appears whatever this says.
		if ( isset( $_POST['ceam_show_on_our_allstars'] ) ) {
			delete_user_meta( $user_id, CEAM_For_Fun::HOMAGE_OPT_OUT_META );
		} else {
			update_user_meta( $user_id, CEAM_For_Fun::HOMAGE_OPT_OUT_META, '1' );
		}
		// 0.73.0: this member's own Our Allstars photo
		// choice. The submitted marker means a form left
		// open over the update preserves the stored choice
		// rather than clearing it by absence. It starts
		// off, writes one flag, and cannot override profile
		// visibility or the tick box above.
		if ( isset( $_POST['ceam_homage_profile_photo_submitted'] ) ) {
			CEAM_For_Fun::set_homage_profile_photo_choice( $user_id, isset( $_POST['ceam_homage_use_profile_photo'] ) && is_scalar( $_POST['ceam_homage_use_profile_photo'] ) && '1' === (string) wp_unslash( $_POST['ceam_homage_use_profile_photo'] ) );
		}
		// 0.77.0: the member's own birthday shout out
		// tick. The submitted marker means a form left
		// open over the update, or one rendered while the
		// feature was switched off, preserves the stored
		// choice rather than clearing it by absence. It
		// starts off for everybody, writes one flag, and
		// cannot override profile visibility: a Private
		// profile never appears whatever this says. No
		// administrator screen writes it.
		if ( CEAM_Birthdays::enabled() && isset( $_POST['ceam_birthday_shout_out_submitted'] ) ) {
			CEAM_Birthdays::set_opt_in( $user_id, isset( $_POST['ceam_birthday_shout_out'] ) && is_scalar( $_POST['ceam_birthday_shout_out'] ) && '1' === (string) wp_unslash( $_POST['ceam_birthday_shout_out'] ) );
		}
		if ( isset( $_POST['ceam_announcement_emails'] ) ) {
			delete_user_meta( $user_id, CEAM_Mail::OPT_OUT_META );
		} else {
			update_user_meta( $user_id, CEAM_Mail::OPT_OUT_META, '1' );
		}
		// 0.45.0: the social links, validated and cleaned
		// above. Only the networks with an address are
		// stored; when none are left the meta is deleted
		// altogether, so "no links" is one clean state
		// the renderers test for.
		if ( $social_links ) {
			update_user_meta( $user_id, self::SOCIAL_LINKS_META, $social_links );
		} else {
			delete_user_meta( $user_id, self::SOCIAL_LINKS_META );
		}

		$character_ids = isset( $_POST['ceam_character_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ceam_character_ids'] ) ) : array();
		// 0.40.0: characters picked from the import list are
		// resolved to catalogue IDs before the claim save -
		// reactivating an archived record or creating a new
		// one - so the diff in save_member_characters() then
		// treats them exactly like any other ticked active
		// character.
		$import_character_values = self::submitted_import_character_values();
		if ( $import_character_values ) {
			$character_ids = array_merge( $character_ids, self::resolve_import_character_ids( $import_character_values, $user_id ) );
		}
		$group_ids     = isset( $_POST['ceam_group_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ceam_group_ids'] ) ) : array();
		$save_ok = self::save_member_characters( $user_id, $character_ids );
		$character_upload_error = false;
		if ( $save_ok ) {
			// 0.60.0: My Favourite Cosplay, only when the
			// radio field was submitted. Absence preserves
			// the stored choice; save_favourite_character()
			// validates a submitted one against the claims
			// the save above has just settled.
			if ( isset( $_POST['ceam_favourite_character_id'] ) ) {
				$favourite_input = wp_unslash( $_POST['ceam_favourite_character_id'] );
				self::save_favourite_character( $user_id, is_scalar( $favourite_input ) ? absint( $favourite_input ) : 0 );
			}
			// 0.36.0: the member's personal versions of their
			// characters save against the rows the claim save
			// has just settled (see save_member_character_personal()).
			// A failed character photo does not fail the save -
			// it is reported alongside it, like the profile
			// image upload below.
			$character_upload_error = self::save_member_character_personal( $user_id, $character_ids );
			// 0.37.0: the member's other groups save with the
			// character save, under the same success flag - a
			// failed group save reports the same "could not be
			// updated" error as a failed character save.
			if ( ! CEAM_Groups::save_member_groups( $user_id, $group_ids ) ) {
				$save_ok = false;
			}
			// 0.21.0: record when the profile was last saved, so the
			// Members screen can show it as a status indicator.
			update_user_meta( $user_id, CEAM_Members::UPDATED_META, current_time( 'mysql' ) );
		}
		$redirect = add_query_arg( $save_ok ? 'ceam_profile_saved' : 'ceam_profile_error', '1', $redirect_base );
		if ( $upload_error ) {
			$redirect = add_query_arg( 'ceam_profile_upload_error', '1', $redirect );
		}
		if ( $character_upload_error ) {
			$redirect = add_query_arg( 'ceam_character_upload_error', '1', $redirect );
		}
		if ( $gallery_error ) {
			$redirect = add_query_arg( 'ceam_gallery_error', '1', $redirect );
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
	 * - Catalogue characters they created are NOT deleted - only the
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
			<h2 class="ceam-title"><?php esc_html_e( 'Close my account', 'cosplay-event-attendees-manager' ); ?></h2>
			<p class="ceam-notice ceam-notice--error"><?php echo esc_html( __( 'Closing your account cannot be undone. Your profile, your personal information and your character choices will be deleted.', 'cosplay-event-attendees-manager' ) ); ?></p>
			<ul>
				<li><?php esc_html_e( 'Your profile and personal information will be deleted.', 'cosplay-event-attendees-manager' ); ?></li>
				<li><?php esc_html_e( 'Your registrations are kept as a record that you attended an event, but they will no longer be linked to you.', 'cosplay-event-attendees-manager' ); ?></li>
				<li><?php esc_html_e( 'Any characters you created are kept, but you will no longer be associated with them, so someone else may be associated with them.', 'cosplay-event-attendees-manager' ); ?></li>
				<li><?php esc_html_e( 'Any posts you wrote are reassigned to an administrator.', 'cosplay-event-attendees-manager' ); ?></li>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_close_account">
				<?php wp_nonce_field( 'ceam_close_account', 'ceam_close_nonce' ); ?>
				<p><button type="submit" class="button button-primary ceam-button ceam-button--danger" name="ceam_close_account" value="1"><?php esc_html_e( 'Yes, close my account', 'cosplay-event-attendees-manager' ); ?></button> <a href="<?php echo esc_url( remove_query_arg( 'ceam_close_confirm' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a></p>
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
		// 0.24.0 (Stage 7, Q1): the character picker filter is
		// client-side, so the public script is needed here too.
		wp_enqueue_script( 'ceam-public' );
		if ( ! is_user_logged_in() ) {
			return CEAM_Login_Box::render( __( 'Please log in to view your member profile.', 'cosplay-event-attendees-manager' ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Member profile information is temporarily unavailable.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
		}
		// 0.19.0: account closure. The confirmation screen lives here,
		// on the member's own profile page. The confirm itself posts
		// to admin-post.php (handled by handle_account_closure()),
		// because a redirect cannot run from inside a shortcode - the
		// page headers are already sent by then. Administrators cannot
		// close their own account this way - the site would lose its
		// admin - they use Users in the admin.
		if ( ! current_user_can( 'manage_options' ) && isset( $_GET['ceam_close_confirm'] ) && '1' === $_GET['ceam_close_confirm'] ) {
			return $this->render_close_confirmation();
		}
		global $wpdb;
		$user_id = get_current_user_id();
		$tables = CEAM_Database::get_table_names();
		$selected = $wpdb->get_col( $wpdb->prepare( "SELECT character_id FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) );
		$characters = $wpdb->get_results( "SELECT id, character_name, franchise, search_aliases, description, image_attachment_id, allocation_type, is_reserved, reserved_user_id FROM {$tables['characters']} WHERE status = 'active' ORDER BY character_name ASC" );
		// 0.88.0: the search first picker. The member's held
		// characters are read as their own rows, any catalogue
		// status, because the Your characters list is built
		// from what the member actually holds - never from
		// the catalogue at large - and every held row is
		// rendered and submitted (see the picker below).
		$held_rows = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.character_name, c.franchise, c.search_aliases, c.description, c.image_attachment_id, c.allocation_type, c.is_reserved, c.reserved_user_id, c.status FROM {$tables['characters']} c INNER JOIN {$tables['member_characters']} mc ON mc.character_id = c.id WHERE mc.user_id = %d ORDER BY c.character_name ASC, c.id ASC", $user_id ) ) as $held_row ) {
			$held_rows[ (int) $held_row->id ] = $held_row;
		}
		// 0.36.0: the member's personal versions of the
		// characters they already hold, keyed by character ID.
		// The edit form renders the personal fields only for
		// these rows (see the picker below), never for the
		// whole catalogue.
		$personal = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT character_id, personal_name, personal_image_id, personal_bio FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) ) as $personal_row ) {
			$personal[ (int) $personal_row->character_id ] = $personal_row;
		}
		// 0.40.0: the picker was franchise-first and extended
		// with the claimable import-list characters - see
		// build_character_picker_groups(). 0.88.0 replaces
		// the rendered list with the search first picker
		// (CEAM_Character_Picker), so the groups builder no
		// longer runs on this page at all: the member's own
		// form below renders Your characters, a search, and
		// this member's own past event names as their own
		// short list. The builder stays for its other
		// callers and its import matching is reused below.
		// 0.88.0: this member's own past event names that
		// match no active catalogue character - the From
		// past events list. Only the member's own linked
		// history rows count (user_id on the history entry),
		// matched with the proposals' normalisation, exactly
		// as the import list always matched them: an archived
		// catalogue record is offered as that record, a name
		// with no record is offered by name, and a name the
		// member already holds is not offered again.
		$past_entries = array();
		{
			$active_names = array();
			foreach ( (array) $characters as $active_character ) {
				$active_names[ CEAM_Character_Proposals::normalise_name( $active_character->character_name ) ] = true;
			}
			$archived_by_name = array();
			foreach ( (array) $wpdb->get_results( "SELECT id, character_name, franchise, is_reserved, reserved_user_id FROM {$tables['characters']} WHERE status = 'archived' ORDER BY id ASC" ) as $archived_row ) {
				$archived_key = CEAM_Character_Proposals::normalise_name( $archived_row->character_name );
				if ( '' !== $archived_key && ! isset( $archived_by_name[ $archived_key ] ) ) {
					$archived_by_name[ $archived_key ] = $archived_row;
				}
			}
			$held_names = array();
			foreach ( $held_rows as $held_row ) {
				$held_names[ CEAM_Character_Proposals::normalise_name( $held_row->character_name ) ] = true;
			}
			$seen_past = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT character_name FROM {$tables['history']} WHERE user_id = %d AND TRIM(character_name) <> '' ORDER BY character_name ASC", $user_id ) ) as $history_row ) {
				$past_name = trim( (string) $history_row->character_name );
				$past_key  = CEAM_Character_Proposals::normalise_name( $past_name );
				if ( '' === $past_key || isset( $seen_past[ $past_key ] ) || isset( $active_names[ $past_key ] ) || isset( $held_names[ $past_key ] ) ) {
					continue;
				}
				$seen_past[ $past_key ] = true;
				if ( isset( $archived_by_name[ $past_key ] ) ) {
					$archived_match = $archived_by_name[ $past_key ];
					if ( CEAM_Character_Admin::reserved_blocked_for( $archived_match, $user_id ) ) {
						continue;
					}
					$past_entries[] = array( 'value' => 'archived:' . (int) $archived_match->id, 'name' => (string) $archived_match->character_name, 'franchise' => (string) $archived_match->franchise );
					continue;
				}
				$past_entries[] = array( 'value' => 'new:' . $past_name, 'name' => $past_name, 'franchise' => '' );
			}
		}
		// 0.88.0: the no-JavaScript search. With the script,
		// the same search runs in the browser against the
		// compact list printed below the picker; without it,
		// the member can submit this plain search (a GET, so
		// nothing is saved by searching) and tick matches
		// from the results the server renders. Either way
		// the submitted field names are the ones the save
		// has always read.
		$picker_search_term = isset( $_GET['ceam_picker_q'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_picker_q'] ) ) : '';
		$picker_search_franchise = isset( $_GET['ceam_picker_franchise'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_picker_franchise'] ) ) : '';
		$picker_search_show = isset( $_GET['ceam_picker_show'] ) ? absint( $_GET['ceam_picker_show'] ) : 0;
		$picker_search_results = null;
		if ( ( strlen( $picker_search_term ) >= 2 || '' !== $picker_search_franchise ) && ! isset( $_GET['ceam_profile_saved'] ) ) {
			$picker_limit = CEAM_Character_Picker::page_size() + $picker_search_show;
			$picker_search_results = CEAM_Character_Picker::search_characters( $characters, $picker_search_term, $picker_search_franchise, $picker_limit, 0 );
		}
		$picker_franchises = array();
		foreach ( (array) $characters as $franchise_character ) {
			$franchise_label = trim( (string) $franchise_character->franchise );
			if ( '' !== $franchise_label ) {
				$picker_franchises[ strtolower( $franchise_label ) ] = $franchise_label;
			}
		}
		ksort( $picker_franchises );
		$picker_data = array(
			'characters' => CEAM_Character_Picker::compact_list( $characters, $user_id, $selected ),
			'pageSize'   => CEAM_Character_Picker::page_size(),
			'pictures'   => CEAM_Character_Picker::pictures_enabled(),
		);
		// 0.60.0: the member's stored My Favourite Cosplay,
		// so its radio starts chosen when that character is
		// still a ticked active entry.
		$favourite_character_id = absint( get_user_meta( $user_id, self::FAVOURITE_CHARACTER_META, true ) );
		// 0.37.0: the "My other groups" picker lists the
		// approved cosplay groups (CEAM_Groups owns the
		// records); the member's current links decide the
		// ticked boxes.
		$groups          = CEAM_Groups::get_groups( 'approved' );
		$selected_groups = CEAM_Groups::get_member_group_ids( $user_id );
		$visibility = get_user_meta( $user_id, 'ceam_profile_visibility', true );
		if ( ! $visibility ) { $visibility = self::get_default_profile_visibility(); }
		// 0.45.0: the network named by a refused social
		// link save, for its notice below.
		$social_error_label = '';
		if ( isset( $_GET['ceam_profile_error'] ) && 'social' === $_GET['ceam_profile_error'] && isset( $_GET['ceam_social_network'] ) ) {
			$social_definitions = self::get_social_link_definitions();
			$social_error_key   = sanitize_key( wp_unslash( $_GET['ceam_social_network'] ) );
			if ( isset( $social_definitions[ $social_error_key ] ) ) {
				$social_error_label = $social_definitions[ $social_error_key ];
			}
		}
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
		// first-time flow - the form below creates the profile on save.
		$completeness        = self::get_profile_completeness( $user_id );
		$completeness_labels = self::get_completeness_labels();
		$missing_completeness = array();
		foreach ( $completeness['missing'] as $missing_component ) {
			if ( isset( $completeness_labels[ $missing_component ] ) ) {
				$missing_completeness[] = $completeness_labels[ $missing_component ];
			}
		}
		$birthdate_value = get_user_meta( $user_id, 'ceam_birthdate', true );
		// 0.35.0: My Profile is split into a view mode (the default -
		// the redesigned profile layout the public detail page uses)
		// and an edit mode carrying the form, switched by the
		// ceam_edit_profile query parameter the member dashboard
		// already uses to reach this renderer. The save handler is
		// unchanged: it redirects to the referer - the edit-mode
		// address - with ceam_profile_saved added on success, so a
		// request carrying that flag is shown the view mode and a
		// successful save lands back on the view with its notice.
		// A failed save redirects with ceam_profile_error instead
		// (never with the saved flag), so the member stays in edit
		// mode with the form and the error notice in front of them.
		$edit_mode = isset( $_GET['ceam_edit_profile'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['ceam_edit_profile'] ) ) && ! isset( $_GET['ceam_profile_saved'] );
		$edit_url  = add_query_arg( 'ceam_edit_profile', '1', get_permalink() );
		$view_url  = remove_query_arg( array( 'ceam_edit_profile', 'ceam_profile_saved', 'ceam_profile_error', 'ceam_profile_missing', 'ceam_profile_upload_error', 'ceam_character_upload_error', 'ceam_gallery_error', 'ceam_social_network' ) );
		$member    = get_userdata( $user_id );
		$own_characters = self::get_member_character_rows( $user_id );
		ob_start();
		?>
		<div class="ceam-member-profile">
			<?php if ( isset( $_GET['ceam_profile_saved'] ) ) : ?><p class="ceam-notice"><?php esc_html_e( 'Your profile has been saved.', 'cosplay-event-attendees-manager' ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'required' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-012', __( 'Your profile was not saved. The following fields are required:', 'cosplay-event-attendees-manager' ) . ' ' . implode( ', ', $missing_labels ) ) ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'postcode' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-009', __( 'The postcode area you entered was not recognised, so your profile was not saved. Enter the outward code only, for example BN11.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'birthdate' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-010', __( 'The birthdate you entered was not recognised, so your profile was not saved. Enter a real date in the past.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'birthdate_future' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-011', __( 'The birthdate you entered is in the future, so your profile was not saved. Enter a real date in the past.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'social' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-013', sprintf( __( 'The %s address you entered was not recognised, so your profile was not saved. Enter the full web address of your page, for example https://www.facebook.com/yourpage.', 'cosplay-event-attendees-manager' ), '' !== $social_error_label ? $social_error_label : __( 'social link', 'cosplay-event-attendees-manager' ) ) ) ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) && 'nonce' === $_GET['ceam_profile_error'] ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::nonce_message() ); ?></p><?php elseif ( isset( $_GET['ceam_profile_error'] ) ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-014', __( 'Your profile details were saved, but the character list could not be updated. Please try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php endif; ?>
			<?php if ( isset( $_GET['ceam_profile_upload_error'] ) ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-015', __( 'The profile image could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php endif; ?>
			<?php if ( isset( $_GET['ceam_character_upload_error'] ) ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-016', __( 'A character photo could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB. Your other changes were saved.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php endif; ?>
			<?php if ( isset( $_GET['ceam_gallery_error'] ) ) : ?><p class="ceam-notice ceam-notice--error"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-017', __( 'A gallery photo could not be added. Gallery photos must be JPG, PNG or WebP images no larger than 5 MB each, and a gallery holds no more than 12 photos. Your other changes were saved.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php endif; ?>
			<?php if ( $edit_mode ) : ?>
			<p class="ceam-profile-back-link"><a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'Back to my profile', 'cosplay-event-attendees-manager' ); ?></a></p>
			<?php // 0.88.0: without JavaScript the picker search
			// is this small GET form of its own (a form cannot
			// nest inside the profile form below). It reloads
			// this page with the matches rendered as tick boxes
			// inside the profile form. With JavaScript the
			// noscript content never renders and the in-form
			// search box does the same job without a reload. ?>
			<noscript>
			<form method="get" class="ceam-picker-server-search">
				<input type="hidden" name="ceam_edit_profile" value="1">
				<p><label for="ceam_picker_q"><?php esc_html_e( 'Search characters', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_picker_q" type="search" name="ceam_picker_q" value="<?php echo esc_attr( $picker_search_term ); ?>"> <label for="ceam_picker_franchise"><?php esc_html_e( 'Franchise', 'cosplay-event-attendees-manager' ); ?></label> <select id="ceam_picker_franchise" name="ceam_picker_franchise"><option value=""><?php esc_html_e( 'All franchises', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( $picker_franchises as $picker_franchise_option ) : ?><option value="<?php echo esc_attr( $picker_franchise_option ); ?>" <?php selected( $picker_search_franchise, $picker_franchise_option ); ?>><?php echo esc_html( $picker_franchise_option ); ?></option><?php endforeach; ?></select> <button type="submit" class="ceam-button ceam-button--primary"><?php esc_html_e( 'Search', 'cosplay-event-attendees-manager' ); ?></button></p>
				<p><small><?php esc_html_e( 'Type at least two characters, or choose a franchise, then Search. Matches appear in the Add a character list in the form below, ready to tick. Searching does not save anything.', 'cosplay-event-attendees-manager' ); ?></small></p>
			</form>
			</noscript>
			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'ceam_save_member_profile', 'ceam_profile_nonce' ); ?>
				<?php $profile_image_id = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) ); ?>
				<p><?php echo $profile_image_id ? wp_get_attachment_image( $profile_image_id, 'thumbnail', false, array( 'alt' => esc_attr__( 'Your current profile photo', 'cosplay-event-attendees-manager' ) ) ) : get_avatar( $user_id, 96 ); ?></p>
				<p><label for="ceam_profile_image"><?php esc_html_e( 'Profile image (JPG, PNG or WebP)', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_profile_image" name="ceam_profile_image" type="file" accept="image/jpeg,image/png,image/webp"></p>
				<p><label for="ceam_town_city"><?php esc_html_e( 'Town or city', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_town_city" name="ceam_town_city" type="text" value="<?php echo esc_attr( get_user_meta( $user_id, 'ceam_town_city', true ) ); ?>" maxlength="100"></p>
				<p><label for="ceam_postcode_area"><?php esc_html_e( 'Postcode area (outward code only)', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_postcode_area" name="ceam_postcode_area" type="text" value="<?php echo esc_attr( get_user_meta( $user_id, 'ceam_postcode_area', true ) ); ?>" maxlength="4" placeholder="e.g. BN11"><br><small><?php echo esc_html( $help_optional ); ?><?php esc_html_e( 'Town/city and postcode area are used by administrators to identify members who may be suitable for local event enquiries. They are not displayed in the member directory. When an administrator uses the location map, the outward postcode code is sent to Postcodes.io to obtain an approximate area location.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label for="ceam_birthdate"><?php esc_html_e( 'Birthdate', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_birthdate" name="ceam_birthdate" type="date" value="<?php echo esc_attr( $birthdate_value ); ?>"><br><small><?php esc_html_e( 'Administrators can see your birthdate on your member record. Other members never see it, and it is never shown in the member directory.', 'cosplay-event-attendees-manager' ); ?><?php if ( CEAM_Birthdays::enabled() ) : ?> <?php esc_html_e( 'The one exception is the birthday shout out tick box below, which is off unless you tick it and never shows your year or age.', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></small></p>
				<?php if ( CEAM_Birthdays::enabled() ) : ?>
				<input type="hidden" name="ceam_birthday_shout_out_submitted" value="1">
				<p><label><input type="checkbox" name="ceam_birthday_shout_out" value="1" <?php checked( CEAM_Birthdays::opted_in( $user_id ) ); ?>> <?php esc_html_e( 'Show a birthday shout out for me', 'cosplay-event-attendees-manager' ); ?></label><br><small><?php esc_html_e( 'Off unless you tick it. Tick this and, on your birthday only, logged in Cosplay Allstars members will see a Happy Birthday card with your name, and your favourite cosplay and photo where you have them, on My Dashboard. Only the day is celebrated: your year, age and birthdate are never shown, and nothing is posted in public or emailed. Administrators can see opted in birthdays coming up, day and month only, so they can prepare a shout out. Your profile visibility below always wins, so a Private profile never appears, and the card shows only while you are an active member. Untick it at any time to stop it. A parent or guardian should make this choice for a young member.', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( CEAM_Birthdays::member_leap_sentence() ); ?></small></p>
				<?php endif; ?>
				<p><label for="ceam_biography"><?php esc_html_e( 'Biography', 'cosplay-event-attendees-manager' ); ?></label><br><textarea id="ceam_biography" name="ceam_biography" rows="4"><?php echo esc_textarea( get_user_meta( $user_id, 'ceam_biography', true ) ); ?></textarea></p>
				<p><label for="ceam_profile_visibility"><?php esc_html_e( 'Profile visibility', 'cosplay-event-attendees-manager' ); ?></label><br><select id="ceam_profile_visibility" name="ceam_profile_visibility"><option value="private" <?php selected( $visibility, 'private' ); ?>><?php esc_html_e( 'Private', 'cosplay-event-attendees-manager' ); ?></option><option value="members" <?php selected( $visibility, 'members' ); ?>><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></option><option value="public" <?php selected( $visibility, 'public' ); ?>><?php esc_html_e( 'Public', 'cosplay-event-attendees-manager' ); ?></option></select></p>
				<p><label><input type="checkbox" name="ceam_show_on_our_allstars" value="1" <?php checked( '1' !== (string) get_user_meta( $user_id, CEAM_For_Fun::HOMAGE_OPT_OUT_META, true ) ); ?>> <?php esc_html_e( 'Show me on Our Allstars', 'cosplay-event-attendees-manager' ); ?></label><br><small><?php esc_html_e( 'Our Allstars is the Cosplay Allstars thank you page. It only ever follows your profile visibility above: a Public profile may appear in public, a Members only profile only to logged in members, and a Private profile never appears. Untick this to stay off the thank you page without changing your profile. A parent or guardian should make this choice for a young member.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<input type="hidden" name="ceam_homage_profile_photo_submitted" value="1">
				<p><label><input type="checkbox" name="ceam_homage_use_profile_photo" value="1" <?php checked( CEAM_For_Fun::homage_profile_photo_chosen( $user_id ) ); ?>> <?php esc_html_e( 'Use my profile photo on Our Allstars', 'cosplay-event-attendees-manager' ); ?></label><br><small><?php esc_html_e( 'Off unless you tick it. Tick this to show your profile photo on your Our Allstars card instead of your personal cosplay photo. It changes your card only, not your favourite cosplay or anybody else. If you have no profile photo, the usual photo is used rather than leaving the card blank. Your profile visibility and Show me on Our Allstars always win.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><label><input type="checkbox" name="ceam_announcement_emails" value="1" <?php checked( ! CEAM_Mail::announcements_opted_out( $user_id ) ); ?>> <?php esc_html_e( 'Email me about new events and announcements', 'cosplay-event-attendees-manager' ); ?></label><br><small><?php esc_html_e( 'Untick this if you do not want announcement emails or the automatic email when a new event is added. Emails about your own registrations, membership and character proposals are always sent.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<fieldset class="ceam-social-links"><legend><?php esc_html_e( 'Social links', 'cosplay-event-attendees-manager' ); ?></legend>
					<?php // 0.45.0: one field per network, filled from the member's stored links. The display rule is the owner's: a network with no address shows nothing on the profile at all, so the fields are all optional and clearing one is how a link is removed.
					$member_social_links = self::get_member_social_links( $user_id ); ?>
					<?php foreach ( self::get_social_link_definitions() as $social_key => $social_label ) : ?>
					<p><label for="ceam_social_<?php echo esc_attr( $social_key ); ?>"><?php echo esc_html( $social_label ); ?></label><br><input id="ceam_social_<?php echo esc_attr( $social_key ); ?>" name="ceam_social_links[<?php echo esc_attr( $social_key ); ?>]" type="text" value="<?php echo esc_attr( isset( $member_social_links[ $social_key ] ) ? $member_social_links[ $social_key ] : '' ); ?>" placeholder="https://"></p>
					<?php endforeach; ?>
					<p><small><?php esc_html_e( 'The full web address of your page on each network. The ones you fill in appear on your profile; leave a field empty to show nothing for that network.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</fieldset>
				<fieldset class="ceam-character-picker"><legend><?php esc_html_e( 'Characters I can portray', 'cosplay-event-attendees-manager' ); ?></legend>
					<p><small><?php esc_html_e( 'Your characters are listed first and are always saved with your profile. Add any characters you can portray, not only ones you have appeared as at a carnival. Choose one as My Favourite Cosplay to show it under your name, with its card first on your profile. With several characters and no favourite, none is shown under your name.', 'cosplay-event-attendees-manager' ); ?></small></p>
					<h4 class="ceam-picker-heading"><?php esc_html_e( 'Your characters', 'cosplay-event-attendees-manager' ); ?></h4>
					<div class="ceam-picker-yours">
					<?php if ( $held_rows ) : ?>
					<?php foreach ( $held_rows as $held_character ) : ?><?php
					// 0.88.0: every held character is rendered here
					// and submitted with the form, which is what
					// keeps the full state claim save safe: an
					// active claim the member keeps stays ticked,
					// unticking is how a character is removed, and
					// a Reserved character the member already holds
					// keeps the 0.28.0 disabled tick plus hidden
					// input pairing. An archived character the
					// member holds is submitted on the import field
					// exactly as the old picker submitted it, so
					// its claim is reaffirmed, never dropped.
					$held_id = (int) $held_character->id;
					$held_reserved_blocked = 'active' === $held_character->status ? CEAM_Character_Admin::reserved_blocked_for( $held_character, $user_id ) : false;
					$held_personal_row = isset( $personal[ $held_id ] ) ? $personal[ $held_id ] : null;
					?>
					<?php if ( 'active' === $held_character->status ) : ?>
					<div class="ceam-character-entry ceam-picker-yours-entry" data-character-id="<?php echo esc_attr( $held_id ); ?>" data-master-name="<?php echo esc_attr( $held_character->character_name ); ?>"><label class="ceam-character-option"><?php if ( $held_reserved_blocked ) : ?><input type="checkbox" checked disabled><input type="hidden" name="ceam_character_ids[]" value="<?php echo esc_attr( $held_id ); ?>"> <?php else : ?><input type="checkbox" name="ceam_character_ids[]" value="<?php echo esc_attr( $held_id ); ?>" checked> <?php endif; ?><?php if ( CEAM_Character_Picker::pictures_enabled() && $held_character->image_attachment_id ) : ?><?php echo wp_get_attachment_image( (int) $held_character->image_attachment_id, array( 40, 40 ), false, array( 'class' => 'ceam-character-thumb', 'alt' => '' ) ); ?> <?php endif; ?><?php echo esc_html( $held_character->character_name . ( $held_character->franchise ? ' (' . $held_character->franchise . ')' : '' ) ); ?><?php if ( $held_reserved_blocked ) : ?> <span class="ceam-reserved-tag"><?php esc_html_e( 'Reserved', 'cosplay-event-attendees-manager' ); ?></span><?php endif; ?><?php if ( 'multiple' === $held_character->allocation_type ) : ?> <span class="ceam-picker-note"><?php esc_html_e( 'Several members can portray this', 'cosplay-event-attendees-manager' ); ?></span><?php endif; ?></label> <button type="button" class="ceam-picker-details-toggle ceam-button ceam-button--neutral ceam-button--compact" aria-expanded="true"><?php esc_html_e( 'Edit details', 'cosplay-event-attendees-manager' ); ?></button><?php if ( ! $held_reserved_blocked ) : ?> <button type="button" class="ceam-picker-remove ceam-button ceam-button--neutral ceam-button--compact"><?php esc_html_e( 'Remove', 'cosplay-event-attendees-manager' ); ?></button><?php endif; ?>
					<?php if ( $held_personal_row ) : ?>
					<div class="ceam-character-personal" data-personal-for="<?php echo esc_attr( $held_id ); ?>">
						<p><label><input type="radio" name="ceam_favourite_character_id" value="<?php echo esc_attr( $held_id ); ?>" <?php checked( $favourite_character_id, $held_id ); ?>> <?php esc_html_e( 'My Favourite Cosplay', 'cosplay-event-attendees-manager' ); ?></label><br><small><?php esc_html_e( 'The character shown under your name, with its card first on your profile. You can choose only one.', 'cosplay-event-attendees-manager' ); ?></small></p>
						<p><label><?php esc_html_e( 'Your name for this character', 'cosplay-event-attendees-manager' ); ?><br><input type="text" name="ceam_personal_name[<?php echo esc_attr( $held_id ); ?>]" value="<?php echo esc_attr( (string) $held_personal_row->personal_name ); ?>" maxlength="200" placeholder="<?php echo esc_attr( $held_character->character_name ); ?>"></label><br><small><?php esc_html_e( 'Your own name for this character - a TK number, for example. Leave blank to use the catalogue name.', 'cosplay-event-attendees-manager' ); ?></small></p>
						<?php $held_effective_image_id = (int) $held_personal_row->personal_image_id ? (int) $held_personal_row->personal_image_id : (int) $held_character->image_attachment_id; ?>
						<?php if ( $held_effective_image_id ) : ?><p class="ceam-personal-photo-preview"><?php echo wp_get_attachment_image( $held_effective_image_id, array( 80, 80 ), false, array( 'class' => 'ceam-personal-thumb', 'alt' => '' ) ); ?> <small><?php echo esc_html( (int) $held_personal_row->personal_image_id ? __( 'Your photo - this is the one your profile shows.', 'cosplay-event-attendees-manager' ) : __( 'The catalogue photo - your profile shows this one until you add your own.', 'cosplay-event-attendees-manager' ) ); ?></small></p><?php elseif ( $held_placeholder = self::get_character_placeholder_image( 'ceam-personal-thumb', '', 80, 80 ) ) : ?><p class="ceam-personal-photo-preview"><?php echo $held_placeholder; ?> <small><?php esc_html_e( 'No photo yet - your profile shows the awaiting image until you add your own.', 'cosplay-event-attendees-manager' ); ?></small></p><?php endif; ?>
						<p><label><?php esc_html_e( 'Your photo for this character', 'cosplay-event-attendees-manager' ); ?><br><input type="file" name="ceam_character_image[<?php echo esc_attr( $held_id ); ?>]" accept="image/jpeg,image/png,image/webp"></label><br><small><?php esc_html_e( 'JPG, PNG or WebP, no larger than 5 MB. Adding a photo replaces the one your profile shows; leave empty to keep it.', 'cosplay-event-attendees-manager' ); ?></small></p>
						<?php if ( (int) $held_personal_row->personal_image_id ) : ?><p><label><input type="checkbox" name="ceam_character_image_clear[<?php echo esc_attr( $held_id ); ?>]" value="1"> <?php esc_html_e( 'Use the catalogue photo instead of mine', 'cosplay-event-attendees-manager' ); ?></label></p><?php endif; ?>
						<p><label><?php esc_html_e( 'Your bio for this character', 'cosplay-event-attendees-manager' ); ?><br><textarea name="ceam_personal_bio[<?php echo esc_attr( $held_id ); ?>]" rows="3" placeholder="<?php echo esc_attr( wp_strip_all_tags( (string) $held_character->description ) ); ?>"><?php echo esc_textarea( (string) $held_personal_row->personal_bio ); ?></textarea></label><br><small><?php esc_html_e( 'A short bio in your own words. Leave blank to use the catalogue description.', 'cosplay-event-attendees-manager' ); ?></small></p>
					</div>
					<?php endif; ?>
					</div>
					<?php else : ?>
					<div class="ceam-character-entry ceam-picker-yours-entry" data-character-id="<?php echo esc_attr( $held_id ); ?>" data-master-name="<?php echo esc_attr( $held_character->character_name ); ?>"><label class="ceam-character-option"><input type="checkbox" name="ceam_import_character_ids[]" value="archived:<?php echo esc_attr( $held_id ); ?>" checked> <?php echo esc_html( $held_character->character_name . ( $held_character->franchise ? ' (' . $held_character->franchise . ')' : '' ) ); ?> <span class="ceam-picker-note"><?php esc_html_e( 'Archived in the catalogue - saving your profile brings it back', 'cosplay-event-attendees-manager' ); ?></span></label></div>
					<?php endif; ?>
					<?php endforeach; ?>
					<?php else : ?>
					<p class="ceam-picker-yours-empty"><?php esc_html_e( 'You have not added any characters yet. Search below to add your first.', 'cosplay-event-attendees-manager' ); ?></p>
					<?php endif; ?>
					</div>
					<h4 class="ceam-picker-heading"><?php esc_html_e( 'Add a character', 'cosplay-event-attendees-manager' ); ?></h4>
					<?php // 0.88.0: the search first picker. With the
					// script, matches appear below as you type, from
					// the compact list printed after the form, and
					// Add puts the character in Your characters at
					// once. Without the script, the separate search
					// form above this form reloads the page with
					// server-rendered matches to tick. Nothing is
					// listed until at least two characters are typed
					// or a franchise is chosen, either way. ?>
					<p><label for="ceam_character_search"><?php esc_html_e( 'Search characters', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_character_search" class="ceam-picker-search" type="search" placeholder="<?php esc_attr_e( 'Type a character, franchise or other name…', 'cosplay-event-attendees-manager' ); ?>" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ceam-picker-results" aria-describedby="ceam-picker-status"></p>
					<p><label for="ceam_character_franchise"><?php esc_html_e( 'Franchise', 'cosplay-event-attendees-manager' ); ?></label><br><select id="ceam_character_franchise" class="ceam-picker-franchise"><option value=""><?php esc_html_e( 'All franchises', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( $picker_franchises as $picker_franchise_option ) : ?><option value="<?php echo esc_attr( $picker_franchise_option ); ?>"><?php echo esc_html( $picker_franchise_option ); ?></option><?php endforeach; ?></select></p>
					<p id="ceam-picker-status" class="ceam-picker-status" role="status" aria-live="polite"></p>
					<div id="ceam-picker-results" class="ceam-picker-results">
					<?php if ( null !== $picker_search_results ) : ?>
						<?php if ( $picker_search_results['rows'] ) : ?>
						<?php foreach ( $picker_search_results['rows'] as $picker_result ) : ?><?php $picker_result_held = in_array( (int) $picker_result->id, $selected, false ); $picker_result_blocked = CEAM_Character_Admin::reserved_blocked_for( $picker_result, $user_id ); ?>
						<div class="ceam-character-entry ceam-picker-result" data-character-id="<?php echo esc_attr( $picker_result->id ); ?>" data-master-name="<?php echo esc_attr( $picker_result->character_name ); ?>"><label class="ceam-character-option"><?php if ( $picker_result_held ) : ?><?php echo esc_html( $picker_result->character_name . ( $picker_result->franchise ? ' (' . $picker_result->franchise . ')' : '' ) ); ?> <span class="ceam-picker-note"><?php esc_html_e( 'Already in your characters', 'cosplay-event-attendees-manager' ); ?></span><?php elseif ( $picker_result_blocked ) : ?><?php echo esc_html( $picker_result->character_name . ( $picker_result->franchise ? ' (' . $picker_result->franchise . ')' : '' ) ); ?> <span class="ceam-reserved-tag"><?php esc_html_e( 'Reserved', 'cosplay-event-attendees-manager' ); ?></span><?php else : ?><input type="checkbox" name="ceam_character_ids[]" value="<?php echo esc_attr( $picker_result->id ); ?>"> <?php echo esc_html( $picker_result->character_name . ( $picker_result->franchise ? ' (' . $picker_result->franchise . ')' : '' ) ); ?><?php if ( 'multiple' === $picker_result->allocation_type ) : ?> <span class="ceam-picker-note"><?php esc_html_e( 'Several members can portray this', 'cosplay-event-attendees-manager' ); ?></span><?php endif; ?><?php endif; ?></label></div>
						<?php endforeach; ?>
						<?php if ( $picker_search_results['total'] > count( $picker_search_results['rows'] ) ) : ?>
						<p><a class="ceam-button ceam-button--neutral ceam-button--compact" href="<?php echo esc_url( add_query_arg( array( 'ceam_edit_profile' => '1', 'ceam_picker_q' => $picker_search_term, 'ceam_picker_franchise' => $picker_search_franchise, 'ceam_picker_show' => $picker_search_show + CEAM_Character_Picker::page_size() ), get_permalink() ) ); ?>"><?php esc_html_e( 'Show more matches', 'cosplay-event-attendees-manager' ); ?></a></p>
						<?php endif; ?>
						<?php else : ?>
						<p><?php esc_html_e( 'No characters match your search.', 'cosplay-event-attendees-manager' ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
					</div>
					<button type="button" class="ceam-picker-more ceam-button ceam-button--neutral ceam-button--compact" hidden><?php esc_html_e( 'Show more', 'cosplay-event-attendees-manager' ); ?></button>
					<?php $picker_propose_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_character_proposal' ); if ( $picker_propose_url && '' !== $picker_search_term ) { $picker_propose_url = add_query_arg( 'ceam_proposal_name', $picker_search_term, $picker_propose_url ); } ?>
					<p class="ceam-picker-propose"><?php esc_html_e( 'Cannot find your character?', 'cosplay-event-attendees-manager' ); ?> <?php if ( $picker_propose_url ) : ?><a class="ceam-picker-propose-link" href="<?php echo esc_url( $picker_propose_url ); ?>"><?php esc_html_e( 'Propose a character', 'cosplay-event-attendees-manager' ); ?></a><?php else : ?><?php esc_html_e( 'Propose a character and an administrator will review it.', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></p>
					<?php if ( $past_entries ) : ?>
					<h4 class="ceam-picker-heading"><?php esc_html_e( 'From past events', 'cosplay-event-attendees-manager' ); ?></h4>
					<p><small><?php esc_html_e( 'Characters from your own past carnival history that are not in the catalogue list above. Tick one to add it to your characters.', 'cosplay-event-attendees-manager' ); ?></small></p>
					<div class="ceam-picker-past">
					<?php foreach ( $past_entries as $past_entry ) : ?>
					<div class="ceam-character-entry"><label class="ceam-character-option"><input type="checkbox" name="ceam_import_character_ids[]" value="<?php echo esc_attr( $past_entry['value'] ); ?>"> <?php echo esc_html( $past_entry['name'] . ( $past_entry['franchise'] ? ' (' . $past_entry['franchise'] . ')' : '' ) ); ?></label></div>
					<?php endforeach; ?>
					</div>
					<?php endif; ?>
					<?php // 0.36.0: the personal-fields block for a character added during this visit, cloned by ceam-public.js (the __ID__ tokens and the name placeholder are filled in from the row). Without JavaScript there is no block for a new character: the member saves, and the reloaded form carries the block for the now-held character. ?>
					<template id="ceam-character-personal-template">
						<div class="ceam-character-personal" data-personal-for="__ID__">
							<p><label><input type="radio" name="ceam_favourite_character_id" value="__ID__"> <?php esc_html_e( 'My Favourite Cosplay', 'cosplay-event-attendees-manager' ); ?></label><br><small><?php esc_html_e( 'The character shown under your name, with its card first on your profile. You can choose only one.', 'cosplay-event-attendees-manager' ); ?></small></p>
							<p><label><?php esc_html_e( 'Your name for this character', 'cosplay-event-attendees-manager' ); ?><br><input type="text" name="ceam_personal_name[__ID__]" maxlength="200"></label><br><small><?php esc_html_e( 'Your own name for this character - a TK number, for example. Leave blank to use the catalogue name.', 'cosplay-event-attendees-manager' ); ?></small></p>
							<p><label><?php esc_html_e( 'Your photo for this character', 'cosplay-event-attendees-manager' ); ?><br><input type="file" name="ceam_character_image[__ID__]" accept="image/jpeg,image/png,image/webp"></label><br><small><?php esc_html_e( 'JPG, PNG or WebP, no larger than 5 MB. Adding a photo replaces the one your profile shows; leave empty to keep it.', 'cosplay-event-attendees-manager' ); ?></small></p>
							<p><label><?php esc_html_e( 'Your bio for this character', 'cosplay-event-attendees-manager' ); ?><br><textarea name="ceam_personal_bio[__ID__]" rows="3" placeholder="<?php esc_attr_e( 'Your own short bio for this character', 'cosplay-event-attendees-manager' ); ?>"></textarea></label><br><small><?php esc_html_e( 'A short bio in your own words. Leave blank to use the catalogue description.', 'cosplay-event-attendees-manager' ); ?></small></p>
						</div>
					</template>
				</fieldset>
								<fieldset class="ceam-group-picker"><legend><?php esc_html_e( 'My other groups', 'cosplay-event-attendees-manager' ); ?></legend>
					<?php // 0.37.0: the member's other cosplay groups, in the character picker's 0.36.1 card treatment (its own classes, the same layout) - approved groups only, ticked from the member's stored links. The save follows the character save's diff pattern (CEAM_Groups::save_member_groups()), so a group that stops being approved is never silently unticked. A group that is not listed can be suggested under the form (CEAM_Groups::render_suggestion_form()). ?>
					<?php if ( $groups ) : ?>
					<div class="ceam-group-picker-list">
					<?php foreach ( $groups as $group ) : ?>
						<div class="ceam-group-entry"><label class="ceam-group-option"><input type="checkbox" name="ceam_group_ids[]" value="<?php echo esc_attr( $group->id ); ?>" <?php checked( in_array( (int) $group->id, $selected_groups, true ) ); ?>> <?php if ( $group->logo_attachment_id ) : ?><?php echo wp_get_attachment_image( (int) $group->logo_attachment_id, array( 40, 40 ), false, array( 'class' => 'ceam-group-thumb', 'alt' => '' ) ); ?> <?php endif; ?><span class="ceam-group-entry-text"><span class="ceam-group-entry-name"><?php echo esc_html( $group->group_name ); ?></span><?php if ( $group->location ) : ?><span class="ceam-group-entry-location"><?php echo esc_html( $group->location ); ?></span><?php endif; ?></span></label></div>
					<?php endforeach; ?>
					</div>
					<?php else : ?>
					<p><?php esc_html_e( 'No groups are listed yet. If you belong to a cosplay group, suggest it below and it will appear here once an administrator has approved it.', 'cosplay-event-attendees-manager' ); ?></p>
					<?php endif; ?>
				</fieldset>
				<fieldset class="ceam-gallery-picker"><legend><?php esc_html_e( 'My gallery', 'cosplay-event-attendees-manager' ); ?></legend>
					<?php // 0.45.0: the member's gallery photos as thumbnails, each with a Remove tick box (the removal is applied by handle_gallery_update() on save), then the upload field. At the cap the upload field is replaced by the note - the save refuses further uploads in any case, and the photos already there are kept.
					$gallery_ids = self::get_member_gallery_ids( $user_id ); ?>
					<?php if ( $gallery_ids ) : ?>
					<div class="ceam-gallery-edit-list">
					<?php foreach ( $gallery_ids as $gallery_id ) : ?>
						<div class="ceam-gallery-edit-item"><?php echo wp_get_attachment_image( $gallery_id, 'thumbnail', false, array( 'class' => 'ceam-gallery-edit-thumb', 'alt' => '' ) ); ?><label><input type="checkbox" name="ceam_gallery_remove[]" value="<?php echo esc_attr( $gallery_id ); ?>"> <?php esc_html_e( 'Remove', 'cosplay-event-attendees-manager' ); ?></label></div>
					<?php endforeach; ?>
					</div>
					<?php endif; ?>
					<?php if ( count( $gallery_ids ) >= self::GALLERY_MAX ) : ?>
					<p><?php echo esc_html( __( 'Your gallery is full - it holds 12 photos. Tick Remove on a photo and save to make room for another.', 'cosplay-event-attendees-manager' ) ); ?></p>
					<?php else : ?>
					<p><label for="ceam_gallery_images"><?php esc_html_e( 'Add photos', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_gallery_images" name="ceam_gallery_images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple></p>
					<p><small><?php esc_html_e( 'JPG, PNG or WebP, each no larger than 5 MB. You can choose more than one photo at a time. Your gallery holds up to 12 photos, shown on your profile in the order they were added.', 'cosplay-event-attendees-manager' ); ?></small></p>
					<?php endif; ?>
				</fieldset>
				<p><small><?php esc_html_e( 'Email address, telephone number and residential address are not published through this profile.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><button type="submit" class="button button-primary ceam-button ceam-button--primary" name="ceam_profile_save" value="1"><?php esc_html_e( 'Save profile', 'cosplay-event-attendees-manager' ); ?></button></p>
			</form>
			<?php // 0.88.0: the picker's one compact name list for
			// this page (id, name, franchise, aliases and flags
			// per character), read once by ceam-public.js. It
			// carries no personal data: names and flags only,
			// and Reserved is already judged for this member. ?>
			<script type="application/json" id="ceam-picker-data"><?php echo wp_json_encode( $picker_data ); ?></script>
			<?php // 0.37.0: suggesting a group is its own small form (a form cannot nest inside the profile form above), handled by CEAM_Groups on init, in the proposal form's pattern.
			echo CEAM_Groups::render_suggestion_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- form HTML built with escaped values in CEAM_Groups. ?>
			<?php else : ?>
			<?php // 0.39.0: the "Need help?" line at the top of the view mode (never in edit mode); renders nothing while the Member Help page URL setting is empty.
			echo CEAM_Help::render_help_link(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- help link HTML built with escaped values in CEAM_Help. ?>
			<?php if ( $missing_completeness ) : ?>
			<div class="ceam-completeness ceam-completeness--slim" role="group" aria-label="<?php esc_attr_e( 'Profile completeness', 'cosplay-event-attendees-manager' ); ?>">
				<p><strong><?php esc_html_e( 'Profile completeness:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( $completeness['percent'] ); ?>%</strong> <span><?php esc_html_e( 'Still to add:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( implode( ', ', $missing_completeness ) ); ?></span> <a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Complete your profile', 'cosplay-event-attendees-manager' ); ?></a></p>
				<div class="ceam-completeness-bar" role="progressbar" aria-valuenow="<?php echo esc_attr( $completeness['percent'] ); ?>" aria-valuemin="0" aria-valuemax="100"><span class="ceam-completeness-fill" style="width: <?php echo esc_attr( $completeness['percent'] ); ?>%"></span></div>
			</div>
			<?php endif; ?>
			<?php $visibility_labels = self::get_profile_visibility_labels(); ?>
			<p class="ceam-notice"><?php echo esc_html( sprintf( __( 'Your profile is set to %s.', 'cosplay-event-attendees-manager' ), isset( $visibility_labels[ $visibility ] ) ? $visibility_labels[ $visibility ] : $visibility_labels[ self::get_default_profile_visibility() ] ) ); ?></p>
			<?php // 0.93.0: the member's own profile view count. CEAM_Profile_Views applies every gate (tracking on, the member visibility setting, the release date) and returns nothing until all of them allow the line, so counting can run quietly from install.
			echo CEAM_Profile_Views::own_views_line( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the line is built with escaped values in CEAM_Profile_Views. ?>
			<?php if ( $member ) : ?>
			<?php echo self::render_profile_hero( $member, $own_characters, $edit_url ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hero HTML built with escaped values in render_profile_hero(). ?>
			<?php endif; ?>
			<?php // 0.103.1: the member's card collection on their own My Profile too, directly under the hero, matching the public profile and the approved layout proof. It was missing here in 0.103.0, which is why the gated member could not see his cards on this page (Simon's check, 2026-12-30). The gate in CEAM_Profile_Cards still applies in full: this page only ever shows the signed in member their own profile, and the collection renders nothing unless the member is the gated one.
			echo CEAM_Profile_Cards::render_collection( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- section HTML built with escaped values in CEAM_Profile_Cards. ?>
			<?php // 0.34.1: "Share my profile" - the member's own public
			// profile address with a Copy button (the copy behaviour
			// lives in ceam-public.js, already enqueued above), shown
			// only while the profile is public. The address comes from
			// get_member_detail_url(), the same helper the member
			// directory links with, so it is always the address that
			// works. A profile that is not public gets a plain note
			// instead of the field: a shared link would not work for
			// other people. This renderer only ever shows the signed-in
			// member their own profile, so the section cannot appear
			// on anyone else's profile or on a public view.
			$share_user        = get_userdata( $user_id );
			$share_profile_url = ( 'public' === $visibility && $share_user ) ? self::get_member_detail_url( $user_id, (string) $share_user->user_nicename ) : '';
			?>
			<div class="ceam-share-profile">
				<h2 class="ceam-title"><?php esc_html_e( 'Share my profile', 'cosplay-event-attendees-manager' ); ?></h2>
				<?php if ( '' !== $share_profile_url ) : ?>
					<p><?php esc_html_e( 'This is the address of your public profile page. Copy it to share your profile with anyone.', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-share-profile-row"><input type="text" class="ceam-share-profile-url" value="<?php echo esc_url( $share_profile_url ); ?>" readonly aria-label="<?php esc_attr_e( 'Your public profile address', 'cosplay-event-attendees-manager' ); ?>"> <button type="button" class="ceam-share-profile-copy ceam-button ceam-button--neutral"><?php esc_html_e( 'Copy', 'cosplay-event-attendees-manager' ); ?></button></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Your profile is not public at the moment, so a link to it would not work for other people. To share your profile, set Profile visibility to Public and save.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php endif; ?>
			</div>
			<?php echo self::render_character_cards_section( $own_characters ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- section HTML built with escaped values in render_character_cards_section(). ?>
			<?php // 0.37.0: the member's other cosplay groups, after their characters; renders nothing when they belong to no approved group.
			echo CEAM_Groups::render_member_groups_section( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- section HTML built with escaped values in CEAM_Groups. ?>
			<?php if ( $member ) : ?>
			<?php echo self::render_about_and_facts( $member, count( $own_characters ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- section HTML built with escaped values in render_about_and_facts(). ?>
			<?php endif; ?>
			<?php // 0.45.0: the member's photo gallery, after the About columns; renders nothing when they have added no photos.
			echo self::render_gallery_section( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- section HTML built with escaped values in render_gallery_section(). ?>
			<?php // 0.27.0 fix round: the member's past participation (Stage 8, Q6) lives on My Profile now, moved from My Event Registrations at Simon's request (2026-12-08); renders nothing when there is no history.
			echo CEAM_Archive::render_member_history( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- section HTML built with escaped values in CEAM_Archive. ?>
			<?php // 0.76.0: private history queries under Your History, rendered whether or not any history is linked yet; active CEAM members only, checked again in the class.
			echo CEAM_History_Queries::render_member_section( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- section HTML built with escaped values in CEAM_History_Queries. ?>
			<?php if ( ! current_user_can( 'manage_options' ) ) : ?>
				<hr>
				<h3 class="ceam-title"><?php esc_html_e( 'Close my account', 'cosplay-event-attendees-manager' ); ?></h3>
				<p><?php esc_html_e( 'Closing your account deletes your personal information. Your registrations are kept as a record that you attended an event, but no longer linked to you, and any characters you created are kept for someone else to be associated with.', 'cosplay-event-attendees-manager' ); ?></p>
				<p><a href="<?php echo esc_url( add_query_arg( 'ceam_close_confirm', '1', get_permalink() ) ); ?>"><?php esc_html_e( 'Close my account', 'cosplay-event-attendees-manager' ); ?></a></p>
			<?php endif; ?>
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
			return '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Member information is temporarily unavailable.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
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
		// 0.54.0: planned (undated) events are active CA
		// Member and administrator only, here as in Coming Up,
		// because they can come from a private appearance
		// enquiry. Dated events are unchanged.
		if ( ! CEAM_Public::user_can_register( $user_id ) ) {
			$events = array_values( array_filter( (array) $events, function ( $event ) {
				return ! empty( $event->start_date ) || ! empty( $event->end_date );
			} ) );
		}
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
		$out .= '<section class="ceam-portal-profile">' . $profile_image . '<div><h2 class="ceam-title">' . esc_html( $user->display_name ) . '</h2>';
		$town = get_user_meta( $user_id, 'ceam_town_city', true );
		if ( $town ) { $out .= '<p>' . esc_html( $town ) . '</p>'; }
		$out .= '<p><a class="ceam-button ceam-button--accent" href="' . esc_url( add_query_arg( 'ceam_edit_profile', '1', get_permalink() ) ) . '">' . esc_html__( 'Edit member profile', 'cosplay-event-attendees-manager' ) . '</a></p></div></section>';
		// 0.77.0: today's Happy Birthday cards, inside the
		// portal My Dashboard already carries, so no page
		// needs rebuilding. The class proves the active
		// member and administrator audience again and
		// returns nothing at all on an ordinary day.
		$out .= CEAM_Birthdays::render_today();
		// 0.19.0: first-login prompt. "Incomplete" means the profile
		// completeness is below 100% - any of name, email, town,
		// postcode, biography, characters, profile image or birthdate
		// is missing. A brand-new member is at 50% (name + email),
		// so the prompt shows on their first login. It shows until
		// the member dismisses it, and the dismissal is permanent.
		$completeness = self::get_profile_completeness( $user_id );
		if ( $completeness['percent'] < 100 && ! get_user_meta( $user_id, 'ceam_profile_prompt_dismissed', true ) ) {
			$dismiss_url = wp_nonce_url( add_query_arg( 'ceam_dismiss_profile_prompt', '1', get_permalink() ), 'ceam_dismiss_profile_prompt' );
			$out .= '<p class="ceam-notice">' . esc_html__( 'Welcome! Your member profile is not complete yet - please take a moment to finish it so other members and event organisers can find you.', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( add_query_arg( 'ceam_edit_profile', '1', get_permalink() ) ) . '">' . esc_html__( 'Complete your profile', 'cosplay-event-attendees-manager' ) . '</a> <a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
		$out .= '<section class="ceam-portal-events">';
		// 0.28.0: the events section gains its "Upcoming events"
		// heading (Simon's Yes, 2026-12-08), matching the
		// "My Registered Characters" heading below.
		$out .= '<h2 class="ceam-title">' . esc_html__( 'Upcoming events', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( $events ) {
			$out .= '<ul>';
			foreach ( $events as $event ) {
				$out .= '<li><strong>' . esc_html( $event->title ) . '</strong>';
				if ( $event->start_date ) { $out .= ' <span>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $event->start_date . ' 12:00:00' ) ) ); if ( $event->end_date && $event->end_date !== $event->start_date ) { $out .= ' to ' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $event->end_date . ' 12:00:00' ) ) ); } $out .= '</span>'; }
				// 0.20.0: confirmed and pending registrations both show
				// their attendance. A pending registration shows what
				// the member asked for - its allocations are inactive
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
		$out .= '</section><section class="ceam-portal-characters"><h2 class="ceam-title">' . esc_html__( 'My Registered Characters', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( $character_rows ) {
			$out .= '<ul>';
			foreach ( $character_rows as $character ) { $out .= '<li>' . esc_html( $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) ) . '</li>'; }
			$out .= '</ul>';
		} else { $out .= '<p>' . esc_html__( 'You have not added any character capabilities yet.', 'cosplay-event-attendees-manager' ) . '</p>'; }
		$out .= '</section><nav class="ceam-portal-links"><ul>';
		// 0.20.0: dashboard links to the registration pages (roadmap
		// scope). The page is found by its shortcode, the same way
		// the login box finds the dashboard - no URL is hard-coded,
		// and a link is simply omitted if the page does not exist.
		$registration_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_event_registration' );
		if ( $registration_url ) { $out .= '<li><a class="ceam-button ceam-button--primary" href="' . esc_url( $registration_url ) . '">' . esc_html__( 'Register for events', 'cosplay-event-attendees-manager' ) . '</a></li>'; }
		$my_registrations_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_my_registrations' );
		if ( $my_registrations_url ) { $out .= '<li><a class="ceam-button ceam-button--neutral" href="' . esc_url( $my_registrations_url ) . '">' . esc_html__( 'My registrations', 'cosplay-event-attendees-manager' ) . '</a></li>'; }
		$out .= '<li><a class="ceam-button ceam-button--accent" href="' . esc_url( add_query_arg( 'ceam_edit_profile', '1', get_permalink() ) ) . '">' . esc_html__( 'Edit profile and characters', 'cosplay-event-attendees-manager' ) . '</a></li>';
		$out .= '<li><a class="ceam-button ceam-button--secondary" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Log out', 'cosplay-event-attendees-manager' ) . '</a></li>';
		$out .= '</ul></nav></div>';
		return $out;
	}


	/**
	 * Published page carrying the member directory shortcode.
	 *
	 * Pages are found by their content, so the directory keeps working
	 * if Simon renames the page - no page slug is hard-coded here.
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
	 * Public since 0.50.0: an event's public page links its
	 * confirmed characters' public members through it.
	 *
	 * @param int    $user_id       WordPress user ID.
	 * @param string $user_nicename URL slug (user_nicename), or ''.
	 * @return string
	 */
	public static function get_member_detail_url( $user_id, $user_nicename = '' ) {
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
	/**
	 * A member's claimed characters with the catalogue data the
	 * profile layout shows (0.35.0).
	 *
	 * Active catalogue characters only. The query keeps the order
	 * the profile has always used - franchise, then character
	 * name - and 0.60.0 then moves the member's My Favourite
	 * Cosplay, when it is among those active claims, to the
	 * front without disturbing the rest, and marks that row
	 * is_favourite so the hero never has to guess from order
	 * whether the first card was genuinely chosen (0.60.1).
	 * No choice, or a choice that has been unticked, archived
	 * or deleted, marks no row and leaves the established
	 * card order exactly as it was. This
	 * shared profile helper feeds My Profile and the public
	 * member detail only, so directory order is untouched. Before
	 * 0.35.0 the detail query selected only the name and franchise
	 * for a text list; the card grid also needs the catalogue
	 * image and description, which the character directory already
	 * shows from the same columns.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array Rows with character_name, franchise,
	 *               image_attachment_id and description, plus
	 *               the member's personal version of the
	 *               character (0.36.0): personal_name,
	 *               personal_image_id and personal_bio from
	 *               the member_characters row itself. A personal
	 *               column that is NULL or 0 means the member
	 *               has not personalised that field, and the
	 *               renderers fall back to the master value on
	 *               the same row.
	 */
	private static function get_member_character_rows( $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id, c.character_name, c.franchise, c.image_attachment_id, c.description, mc.personal_name, mc.personal_image_id, mc.personal_bio FROM {$tables['member_characters']} mc
			INNER JOIN {$tables['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND c.status = 'active'
			ORDER BY c.franchise, c.character_name",
			$user_id
		) );
		$favourite_id = absint( get_user_meta( $user_id, self::FAVOURITE_CHARACTER_META, true ) );
		foreach ( $rows as $row ) {
			$row->is_favourite = $favourite_id && (int) $row->id === $favourite_id ? 1 : 0;
		}
		if ( ! $favourite_id || ! $rows ) {
			return $rows;
		}
		// A partition, not another sort: the query order is
		// already the fallback and the order of every card
		// after the favourite, so nothing here depends on
		// sorting being stable.
		$first = array();
		$rest  = array();
		foreach ( $rows as $row ) {
			if ( (int) $row->id === $favourite_id ) {
				$first[] = $row;
			} else {
				$rest[] = $row;
			}
		}
		return $first ? array_merge( $first, $rest ) : $rows;
	}

	/**
	 * The character the profile headline may name (0.60.1).
	 *
	 * Simon's rule, after the 0.60.0 live test: a valid My
	 * Favourite Cosplay is shown; with no valid favourite the
	 * only active character is shown, because there is nothing
	 * to choose between; with several and no favourite, none
	 * is shown rather than whichever franchise sorts first.
	 * The favourite is found by the is_favourite flag set in
	 * get_member_character_rows(), never inferred from card
	 * order, so an unticked, archived or missing stored choice
	 * cannot promote the first card by accident.
	 *
	 * @param array $characters Rows from get_member_character_rows().
	 * @return object|null Headline row, or null for no headline.
	 */
	private static function profile_headline_character( $characters ) {
		foreach ( $characters as $character ) {
			if ( ! empty( $character->is_favourite ) ) {
				return $character;
			}
		}
		return 1 === count( $characters ) ? $characters[0] : null;
	}

	/**
	 * The member's own name for a character row (0.36.0), or
	 * '' when they have not set one. Centralised so the hero,
	 * the cards and any future surface agree on what "set"
	 * means: a non-empty value after trimming.
	 *
	 * @param object $character Row from get_member_character_rows().
	 * @return string
	 */
	private static function personal_character_name( $character ) {
		return isset( $character->personal_name ) ? trim( (string) $character->personal_name ) : '';
	}

	/**
	 * The name a character row is displayed under (0.36.0):
	 * the member's personal name when they have set one, the
	 * master catalogue name otherwise.
	 *
	 * @param object $character Row from get_member_character_rows().
	 * @return string
	 */
	private static function effective_character_name( $character ) {
		$personal = self::personal_character_name( $character );
		return '' !== $personal ? $personal : (string) $character->character_name;
	}

	/**
	 * How admin surfaces name a member's character (0.36.0):
	 * the member's personal name with the master name in
	 * brackets - "TK-421 (Stormtrooper)" - so a member stays
	 * identifiable by the character an admin would search
	 * for. Just the master name when no different personal
	 * name is set. Used by the Member Finder; the Members
	 * screen builds the same shape inline.
	 *
	 * @param object $row Row carrying character_name and personal_name.
	 * @return string
	 */
	private static function admin_character_label( $row ) {
		$name     = (string) $row->character_name;
		$personal = isset( $row->personal_name ) ? trim( (string) $row->personal_name ) : '';
		if ( '' !== $personal && $personal !== $name ) {
			return $personal . ' (' . $name . ')';
		}
		return $name;
	}

	/**
	 * The year a profile calls "Member since" (0.55.1).
	 *
	 * The earliest of the years there is evidence for: the
	 * earliest history entry linked directly to the member's
	 * account (user_id on the history entry) and the year the
	 * WordPress account was created. So a long-serving member
	 * whose account is new reads from their first recorded
	 * year, a member with no linked history reads from their
	 * account, and history later than the account never moves
	 * the year forwards. '' when neither gives a usable year,
	 * and the profile then shows no Member since at all.
	 *
	 * Only entries linked by user_id count. A text-only entry
	 * that matches the account email (the second route in
	 * CEAM_Archive::member_history()) does not: that match is
	 * for showing a member their own history, families share
	 * an address, and it must not date a public profile.
	 * Assigning the entry to the account is what links it.
	 * Only the one year is ever read here, never an event,
	 * character or any contact column, so a public profile
	 * reveals the earliest linked history year and nothing
	 * else about the history.
	 *
	 * A usable year is 1900 to 2100, the window the history
	 * CSV accepts, so a stored 0 or a typo such as 20180 can
	 * never become the year, and an account date that does
	 * not start with a year in that window is ignored rather
	 * than printed. The history is read only while the
	 * database is at the current version, as
	 * CEAM_Archive::member_history() does, so a missing or
	 * half-upgraded table is never queried and the account
	 * year stands on its own; both profile callers refuse to
	 * render at all in that state, so this is a second guard,
	 * not the only one.
	 *
	 * One MIN() query per member per request, on the history
	 * table's user_id key, remembered in a static cache for
	 * the rest of the request, a miss included, so the hero
	 * chip and the At a glance fact on the same profile share
	 * the one query and can never disagree. The directory
	 * cards do not show Member since, so no listing queries
	 * this per member.
	 *
	 * @param WP_User $member The member.
	 * @return string Four-digit year, or '' when there is none.
	 */
	public static function get_member_since_year( $member ) {
		static $cache = array();
		$member_id = (int) $member->ID;
		if ( $member_id && array_key_exists( $member_id, $cache ) ) {
			return $cache[ $member_id ];
		}
		$years      = array();
		$registered = substr( (string) $member->user_registered, 0, 4 );
		if ( preg_match( '/^\d{4}$/', $registered ) && (int) $registered >= 1900 && (int) $registered <= 2100 ) {
			$years[] = (int) $registered;
		}
		if ( $member_id && CEAM_DB_VERSION === get_option( 'ceam_db_version' ) ) {
			global $wpdb;
			$tables       = CEAM_Database::get_table_names();
			$history_year = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(entry_year) FROM {$tables['history']} WHERE user_id = %d AND entry_year BETWEEN 1900 AND 2100", $member_id ) );
			if ( null !== $history_year && (int) $history_year >= 1900 && (int) $history_year <= 2100 ) {
				$years[] = (int) $history_year;
			}
		}
		$since_year = $years ? (string) min( $years ) : '';
		if ( $member_id ) {
			$cache[ $member_id ] = $since_year;
		}
		return $since_year;
	}

	/**
	 * The profile hero band (0.35.0), shared by the public member
	 * detail page and My Profile's view mode so the two cannot
	 * drift: the member's image large, their name as the heading,
	 * a headline naming My Favourite Cosplay when a valid one
	 * is chosen, or their only active character, and no
	 * character headline at all with several and no favourite
	 * (0.60.1), stat chips, and the awards
	 * section - the shared CEAM_Awards renderer, unchanged - under
	 * the chips, with the member's social links (0.45.0) under the
	 * awards. The image keeps the established fallbacks
	 * (uploaded image, default member icon, WordPress avatar) via
	 * get_member_image().
	 *
	 * @param WP_User $member     The member.
	 * @param array   $characters Rows from get_member_character_rows().
	 * @param string  $edit_url   When non-empty (My Profile view
	 *                            mode), an Edit profile button
	 *                            linking here is added; the public
	 *                            page passes ''.
	 * @return string HTML.
	 */
	private static function render_profile_hero( $member, $characters, $edit_url = '' ) {
		$member_id = (int) $member->ID;
		$out  = '<div class="ceam-profile-hero">';
		$out .= '<div class="ceam-profile-hero-image">' . self::get_member_image( $member_id, 'medium', 192 ) . '</div>';
		$out .= '<div class="ceam-profile-hero-main">';
		$out .= '<h2 class="ceam-title">' . esc_html( $member->display_name ) . '</h2>';
		$headline_character = self::profile_headline_character( $characters );
		if ( $headline_character ) {
			// 0.36.0 personal name, 0.60.1 choice of row: the
			// genuine favourite, or the only character, never
			// merely the first card.
			$headline = self::effective_character_name( $headline_character ) . ( $headline_character->franchise ? ' · ' . $headline_character->franchise : '' );
			$out     .= '<p class="ceam-profile-headline">' . esc_html( $headline ) . '</p>';
		}
		$chips = array();
		$since_year = self::get_member_since_year( $member );
		if ( '' !== $since_year ) {
			// translators: %s: the year the member has been a member since.
			$chips[] = sprintf( __( 'Member since %s', 'cosplay-event-attendees-manager' ), $since_year );
		}
		$character_count = count( $characters );
		if ( $character_count > 0 ) {
			// translators: %s: number of characters the member can portray.
			$chips[] = sprintf( _n( '%s character', '%s characters', $character_count, 'cosplay-event-attendees-manager' ), number_format_i18n( $character_count ) );
		}
		if ( $chips ) {
			$out .= '<ul class="ceam-profile-chips">';
			foreach ( $chips as $chip ) {
				$out .= '<li>' . esc_html( $chip ) . '</li>';
			}
			$out .= '</ul>';
		}
		// The member's awards (admin-awarded). The shared renderer
		// returns nothing for a member with no awards and no
		// carnival count.
		$out .= CEAM_Awards::render_awards_section( $member_id );
		// 0.45.0: the member's social links, under the awards -
		// only the networks they have filled in, each with the
		// one generic icon; nothing at all when they have none.
		$out .= self::render_social_links( $member_id );
		if ( '' !== $edit_url ) {
			$out .= '<p class="ceam-profile-edit-link"><a class="ceam-button ceam-button--accent" href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit profile', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
		$out .= '</div></div>';
		return $out;
	}

	/**
	 * The Characters section as a card grid (0.35.0), shared by
	 * the public detail page and My Profile's view mode.
	 *
	 * One card per character, mirroring the character directory's
	 * cards: the catalogue image (the ceam-character-square size),
	 * the name, the franchise and the catalogue description where
	 * one is set. A character with no catalogue image - or whose
	 * image was deleted from the Media Library, which makes
	 * wp_get_attachment_image() return '' - gets a placeholder
	 * block carrying the character's initial instead.
	 *
	 * 0.36.0: a card shows the member's own version of the
	 * character wherever they have set one - their personal
	 * name as the title (with the master name and franchise on
	 * a sub-line under it), their personal photo ahead of the
	 * catalogue photo, and their personal bio ahead of the
	 * catalogue description. Every field they have left unset
	 * falls back to the master row's current value, and the
	 * placeholder initial comes from the name the card is
	 * displayed under.
	 *
	 * 0.40.1: between the real photo and the initial block
	 * sits the awaiting image, when the admin has set one
	 * (get_character_placeholder_image()) - it fills the same
	 * image frame, so the initial block only appears on sites
	 * that have not set an awaiting image.
	 *
	 * @param array $characters Rows from get_member_character_rows().
	 * @return string HTML.
	 */
	private static function render_character_cards_section( $characters ) {
		$out = '<section class="ceam-profile-characters"><h3 class="ceam-title">' . esc_html__( 'Characters', 'cosplay-event-attendees-manager' ) . '</h3>';
		if ( $characters ) {
			$out .= '<div class="ceam-character-grid">';
			foreach ( $characters as $character ) {
				$personal_name  = self::personal_character_name( $character );
				$effective_name = self::effective_character_name( $character );
				$image_id       = ! empty( $character->personal_image_id ) ? (int) $character->personal_image_id : (int) $character->image_attachment_id;
				$image          = $image_id ? wp_get_attachment_image( $image_id, 'ceam-character-square', false, array( 'class' => 'ceam-character-image', 'alt' => esc_attr( $effective_name ) ) ) : '';
				if ( ! $image ) {
					// 0.40.1: the awaiting image, when the
					// admin has set one, sits between the
					// real photo and the initial block.
					$image = self::get_character_placeholder_image( 'ceam-character-image', $effective_name );
				}
				$out           .= '<article class="ceam-character-card">';
				if ( $image ) {
					$out .= '<div class="ceam-character-card-image">' . $image . '</div>';
				} else {
					$initial = preg_match( '/./us', $effective_name, $initial_match ) ? strtoupper( $initial_match[0] ) : '';
					$out    .= '<div class="ceam-character-card-image ceam-character-card-image--empty"><span class="ceam-character-card-initial" aria-hidden="true">' . esc_html( $initial ) . '</span></div>';
				}
				$out .= '<div class="ceam-character-card-content">';
				$out .= '<p class="ceam-character-card-name">' . esc_html( $effective_name ) . '</p>';
				if ( '' !== $personal_name ) {
					// The master identity stays visible under a
					// personal name, with the franchise (always
					// the master's) beside it.
					$out .= '<p class="ceam-character-card-master">' . esc_html( $character->character_name . ( $character->franchise ? ' · ' . $character->franchise : '' ) ) . '</p>';
				} elseif ( $character->franchise ) {
					$out .= '<p class="ceam-character-franchise">' . esc_html( $character->franchise ) . '</p>';
				}
				$personal_bio = isset( $character->personal_bio ) ? trim( (string) $character->personal_bio ) : '';
				if ( '' !== $personal_bio ) {
					// The member's own words: plain text, escaped
					// like the profile biography.
					$out .= '<div class="ceam-character-card-description"><p>' . nl2br( esc_html( $personal_bio ) ) . '</p></div>';
				} elseif ( $character->description ) {
					$out .= '<div class="ceam-character-card-description">' . wp_kses_post( wpautop( $character->description ) ) . '</div>';
				}
				$out .= '</div></article>';
			}
			$out .= '</div>';
		} else {
			$out .= '<p>' . esc_html__( 'No active character capabilities are listed.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		$out .= '</section>';
		return $out;
	}

	/**
	 * The About / At a glance columns (0.35.0), shared by the
	 * public detail page and My Profile's view mode.
	 *
	 * About is the biography, exactly as it has always rendered,
	 * and only when the member has written one. At a glance lists
	 * only the facts the member actually has: the member-since
	 * year (0.55.1: get_member_since_year(), the same year the
	 * hero chip shows, and left out when there is none), the
	 * Worthing Carnivals Attended count and the awards count
	 * (each only when above zero), and the character count (only
	 * when above zero). With no biography the facts card is the
	 * only column and spans the full width (the --solo modifier)
	 * rather than leaving an empty column beside it.
	 *
	 * @param WP_User $member          The member.
	 * @param int     $character_count Number of listed characters.
	 * @return string HTML.
	 */
	private static function render_about_and_facts( $member, $character_count ) {
		$member_id = (int) $member->ID;
		$biography = get_user_meta( $member_id, 'ceam_biography', true );
		$facts     = array();
		$since_year = self::get_member_since_year( $member );
		if ( '' !== $since_year ) {
			$facts[] = array( __( 'Member since', 'cosplay-event-attendees-manager' ), $since_year );
		}
		$carnivals = CEAM_Awards::get_carnivals_attended( $member_id );
		if ( $carnivals > 0 ) {
			$facts[] = array( __( 'Worthing Carnivals Attended', 'cosplay-event-attendees-manager' ), number_format_i18n( $carnivals ) );
		}
		if ( $character_count > 0 ) {
			$facts[] = array( __( 'Characters', 'cosplay-event-attendees-manager' ), number_format_i18n( $character_count ) );
		}
		$award_count = CEAM_Awards::get_member_award_count( $member_id );
		if ( $award_count > 0 ) {
			$facts[] = array( __( 'Awards', 'cosplay-event-attendees-manager' ), number_format_i18n( $award_count ) );
		}
		if ( ! $biography && ! $facts ) {
			return '';
		}
		$out = '<div class="ceam-profile-columns' . ( $biography ? '' : ' ceam-profile-columns--solo' ) . '">';
		if ( $biography ) {
			$out .= '<section class="ceam-profile-about"><h3 class="ceam-title">' . esc_html__( 'About', 'cosplay-event-attendees-manager' ) . '</h3><p>' . nl2br( esc_html( $biography ) ) . '</p></section>';
		}
		if ( $facts ) {
			$out .= '<section class="ceam-glance"><h3 class="ceam-title">' . esc_html__( 'At a glance', 'cosplay-event-attendees-manager' ) . '</h3><ul class="ceam-glance-list">';
			foreach ( $facts as $fact ) {
				$out .= '<li><span class="ceam-glance-label">' . esc_html( $fact[0] ) . '</span> <span class="ceam-glance-value">' . esc_html( $fact[1] ) . '</span></li>';
			}
			$out .= '</ul></section>';
		}
		$out .= '</div>';
		return $out;
	}

	private function render_member_detail( $member_id ) {
		$member = get_userdata( $member_id );
		if ( ! $member ) {
			return '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-007', __( 'Member profile not found.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
		}
		$visibility = get_user_meta( $member_id, 'ceam_profile_visibility', true );
		$can_view   = 'public' === $visibility ||
			( 'members' === $visibility && is_user_logged_in() ) ||
			( is_user_logged_in() && get_current_user_id() === $member_id ) ||
			current_user_can( 'manage_options' );
		if ( ! $can_view ) {
			return '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-007', __( 'This member profile is not available to you.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
		}
		// 0.21.0: an inactive member is hidden from the directory,
		// including this detail page, for everyone except an admin
		// or the member themselves.
		if ( CEAM_Members::is_member_inactive( $member_id ) && ! current_user_can( 'manage_options' ) && ( ! is_user_logged_in() || get_current_user_id() !== $member_id ) ) {
			return '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-007', __( 'This member profile is not available to you.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
		}
		// 0.35.0: the redesigned layout - hero band, character card
		// grid, then the About / At a glance columns. The access
		// rules above and the directory back link are unchanged,
		// and the page still shows no town or email. 0.55.1: the
		// one thing it now takes from the history is the earliest
		// linked entry year, inside Member since - never an
		// event, a character or any contact detail.
		$characters = self::get_member_character_rows( $member_id );
		// 0.93.0: count the view, now that every access
		// check above has passed and the profile is really
		// being shown. CEAM_Profile_Views applies the
		// counting rules itself (never an administrator,
		// never the member themselves) and fails silently,
		// so counting can never break this page.
		CEAM_Profile_Views::record( $member_id );
		$out  = '<article class="ceam-member-detail">';
		$out .= '<p><a href="' . esc_url( self::get_directory_url() ) . '">' . esc_html__( 'Back to member directory', 'cosplay-event-attendees-manager' ) . '</a></p>';
		$out .= self::render_profile_hero( $member, $characters );
		// 0.103.0: the member's card collection (golden
		// 100% profile card first). 0.103.1: moved to
		// directly under the hero, the position the
		// approved layout proof gives it; mid-page it was
		// easy to miss on the live profile (Simon's check,
		// 2026-12-30). In layout test, gated to one member
		// and visible only to that member and
		// administrators; CEAM_Profile_Cards applies the
		// gate and renders nothing for anyone else.
		$out .= CEAM_Profile_Cards::render_collection( $member_id );
		$out .= self::render_character_cards_section( $characters );
		// 0.37.0: the member's other cosplay groups, after
		// their characters; renders nothing when they belong
		// to no approved group.
		$out .= CEAM_Groups::render_member_groups_section( $member_id );
		$out .= self::render_about_and_facts( $member, count( $characters ) );
		// 0.95.0: the conventions this member is attending,
		// from the Comic Con Calendar. This render has
		// already enforced the profile's own visibility
		// above, so the list inherits exactly that rule,
		// which is what Simon settled: attending follows
		// the existing Public, Members, Private setting.
		// It renders nothing when the member is attending
		// nothing.
		$out .= CEAM_Con_Calendar::render_member_attending_section( $member_id );
		// 0.45.0: the member's photo gallery, last in the
		// layout's flow; renders nothing when they have
		// added no photos. (Their social links ride in the
		// hero, via render_profile_hero().)
		$out .= self::render_gallery_section( $member_id );
		$out .= '</article>';
		return $out;
	}

	/**
	 * Render opt-in member directory entries without exposing contact details.
	 *
	 * @return string
	 */
	public function render_directory() {
		return $this->render_directory_variant( false );
	}

	/**
	 * Render the public variant of the member directory, for the
	 * public Our Members page Simon created (2026-12-09): a
	 * faithful public view for every viewer - public profiles
	 * only, and search never matches a member's town. See
	 * render_directory_variant().
	 *
	 * @return string
	 */
	public function render_directory_public() {
		return $this->render_directory_variant( true );
	}

	/**
	 * Shared render path for both directory shortcodes.
	 *
	 * 0.30.0: [ceam_member_directory_public] added alongside
	 * [ceam_member_directory]. With $public_only set, two things
	 * change and nothing else does: the listing shows 'public'
	 * profiles to every viewer (a logged-in member included),
	 * and the search never matches town, whatever the
	 * directory_search_town setting says - the public must not
	 * be able to search members by location. The member detail
	 * delegation, the member set rules (inactive members
	 * hidden, ordering, LIMIT), the cards, the character lists,
	 * the detail URLs and the messages are the members
	 * directory's own, shared unchanged.
	 *
	 * @param bool $public_only True for the public variant.
	 * @return string
	 */
	private function render_directory_variant( $public_only ) {
		wp_enqueue_style( 'ceam-public' );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The member directory is temporarily unavailable.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
		}
		if ( isset( $_GET['ceam_member_id'] ) ) {
			return $this->render_member_detail( absint( $_GET['ceam_member_id'] ) );
		}
		// 0.19.0: pretty member URLs - /members-directory/<name>/,
		// where <name> is the member's user_nicename slug. The
		// query-arg form above keeps working for old links.
		$member_slug = get_query_var( 'ceam_member_slug' );
		if ( '' !== $member_slug ) {
			$member_user = get_user_by( 'slug', sanitize_title( $member_slug ) );
			return $this->render_member_detail( $member_user ? (int) $member_user->ID : 0 );
		}
		if ( $public_only || ! is_user_logged_in() ) {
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
		// 0.30.0: the public variant never matches town, whatever
		// the setting says; the members directory follows the
		// setting, as before. Computed once here because the
		// search label below follows the same switch.
		$search_town = ! $public_only && self::finder_setting_enabled( 'directory_search_town' );
		if ( '' !== $search ) {
			// 0.22.0 (Q10): directory search also matches town when the
			// setting is on. The town itself is never shown on the
			// directory cards - it only decides whether a member
			// matches the search.
			$town_match  = $search_town ? ' OR town.meta_value LIKE %s' : '';
			// 0.36.0: the character match also covers the
			// member's personal name for a character (their
			// TK number, their Mandalorian's own name), so a
			// member is findable by the name they actually
			// use, not only by the master catalogue name.
			$sql .= " AND (u.display_name LIKE %s{$town_match} OR EXISTS (
				SELECT 1 FROM {$t['member_characters']} mc2
				INNER JOIN {$t['characters']} c2 ON c2.id = mc2.character_id
				WHERE mc2.user_id = u.ID AND c2.status = 'active' AND (c2.character_name LIKE %s OR c2.franchise LIKE %s OR mc2.personal_name LIKE %s)
			))";
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$args = $search_town ? array( $like, $like, $like, $like, $like ) : array( $like, $like, $like, $like );
		}
		$sql .= ' ORDER BY u.display_name ASC LIMIT 200';
		$members = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql );
		// 0.30.0: the label now names franchise, which the search
		// has matched all along. In the public variant $search_town
		// is always false, so its label is always the franchise
		// wording with no towns.
		$search_label = $search_town ? __( 'Search members, characters, franchises or towns', 'cosplay-event-attendees-manager' ) : __( 'Search members, characters or franchises', 'cosplay-event-attendees-manager' );
		$out = '<div class="ceam-member-directory"><form method="get" class="ceam-view-filters"><label>' . esc_html( $search_label ) . ' <input type="search" name="ceam_member_search" value="' . esc_attr( $search ) . '"></label><button type="submit" class="ceam-button ceam-button--primary">' . esc_html__( 'Search', 'cosplay-event-attendees-manager' ) . '</button></form>';
		if ( $members ) {
			// 0.38.0: the cards sit in a grid container so the
			// stylesheet can lay them out three across with the
			// avatar centred; the "no members" message below
			// stays outside the grid, as before.
			$out .= '<div class="ceam-member-directory-grid">';
			foreach ( $members as $member ) {
				// 0.19.0: the old fallback was a <span> with the word
				// "Member" in it, which rendered as a mangled sliver on
				// some cards (the span has no fixed flex size). A member
				// with no profile image now gets the default member
				// icon, like the detail page.
				$member_image = self::get_member_image( (int) $member->ID, 'thumbnail', 96 );
				$detail_url = self::get_member_detail_url( (int) $member->ID, isset( $member->user_nicename ) ? (string) $member->user_nicename : '' );
				$out .= '<article class="ceam-member-directory-card">' . $member_image . '<div><h3 class="ceam-title"><a href="' . esc_url( $detail_url ) . '">' . esc_html( $member->display_name ) . '</a></h3>';
				// 0.94.2 (Simon's ask, 2026-12-25): the directory
				// bio is cut to 50 characters, back to the last
				// whole word where one is in reach, with a Read
				// more button in the secondary style linking to
				// the member's profile when anything was cut.
				// A bio that fits is shown whole, with no button.
				if ( $member->biography ) {
					$bio_full = trim( (string) $member->biography );
					if ( mb_strlen( $bio_full ) > 50 ) {
						$bio_cut = mb_substr( $bio_full, 0, 50 );
						$bio_sp  = mb_strrpos( $bio_cut, ' ' );
						if ( false !== $bio_sp && $bio_sp >= 30 ) { $bio_cut = mb_substr( $bio_cut, 0, $bio_sp ); }
						$out .= '<p class="ceam-member-directory-bio">' . esc_html( rtrim( $bio_cut ) ) . ' &hellip;</p>';
						$out .= '<p class="ceam-member-directory-more"><a class="ceam-button ceam-button--secondary" href="' . esc_url( $detail_url ) . '">' . esc_html__( 'Read more', 'cosplay-event-attendees-manager' ) . '</a></p>';
					} else {
						$out .= '<p class="ceam-member-directory-bio">' . esc_html( $bio_full ) . '</p>';
					}
				}
				$member_characters = $wpdb->get_results( $wpdb->prepare(
					"SELECT c.character_name, c.franchise FROM {$t['member_characters']} mc
					INNER JOIN {$t['characters']} c ON c.id = mc.character_id
					WHERE mc.user_id = %d AND c.status = 'active' ORDER BY c.franchise, c.character_name",
					$member->ID
				) );
				if ( $member_characters ) {
					$out .= '<p class="ceam-member-directory-characters"><strong>' . esc_html__( 'Characters', 'cosplay-event-attendees-manager' ) . ':</strong> ';
					$labels = array();
					foreach ( $member_characters as $character ) { $labels[] = $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ); }
					$out .= esc_html( implode( ', ', $labels ) ) . '</p>';
				}
				$out .= '</div></article>';
			}
			$out .= '</div>';
		} else {
			// Item 6 (live inspection): the old message conflated "nobody
			// has opted in" with "your search matched nobody". Say which.
			$out .= '<p>' . esc_html__( '' !== $search ? 'No members match your search.' : 'No members have opted to appear in this directory.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		return $out . '</div>';
	}

	public function add_admin_pages() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Member character finder', 'cosplay-event-attendees-manager' ), __( 'Member character finder', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-member-finder', array( $this, 'render_finder' ) );
	}

	/**
	 * Resolve an outward postcode to approximate coordinates and cache the result.
	 *
	 * Only the outward postcode is sent to the public Postcodes.io API. Member names
	 * and character information are never sent to the geocoding service.
	 *
	 * 0.22.0 (Q6): the failure reason is reported back through $failure
	 * ('api' when Postcodes.io could not be reached, 'no_result' when
	 * the outward code has no coordinates), so the finder can tell the
	 * admin why a member is not plotted instead of silently skipping
	 * them. Failed lookups are cached with their reason, so a cached
	 * failure still reports the right reason. The cache key carries
	 * the geocoding cache version (see get_geocode_cache_version()).
	 *
	 * @param string      $outcode UK postcode outward code.
	 * @param string|null $failure Set to 'api' or 'no_result' on failure, null on success.
	 * @return array|false array( 'lat' => ..., 'lon' => ... ) or false.
	 */
	private function get_outcode_coordinates( $outcode, &$failure = null ) {
		$failure = null;
		$outcode = strtoupper( preg_replace( '/[^A-Z0-9]/', '', $outcode ) );
		if ( ! preg_match( '/^[A-Z]{1,2}[0-9][0-9A-Z]?$/', $outcode ) ) {
			$failure = 'no_result';
			return false;
		}
		$cache_key = 'ceam_outcode_v' . self::get_geocode_cache_version() . '_' . md5( $outcode );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			if ( isset( $cached['failure'] ) ) {
				$failure = $cached['failure'];
				return false;
			}
			return $cached;
		}
		$response = wp_remote_get(
			'https://api.postcodes.io/outcodes/' . rawurlencode( $outcode ),
			array( 'timeout' => 5, 'redirection' => 2 )
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_transient( $cache_key, array( 'failure' => 'api' ), HOUR_IN_SECONDS );
			$failure = 'api';
			return false;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		// 0.22.0: isset() + is_numeric(), not empty() - a coordinate on
		// the prime meridian is legitimately 0.0, and empty( 0.0 ) is true.
		if ( ! isset( $body['result']['latitude'], $body['result']['longitude'] ) || ! is_numeric( $body['result']['latitude'] ) || ! is_numeric( $body['result']['longitude'] ) ) {
			set_transient( $cache_key, array( 'failure' => 'no_result' ), DAY_IN_SECONDS );
			$failure = 'no_result';
			return false;
		}
		$coordinates = array(
			'lat' => (float) $body['result']['latitude'],
			'lon' => (float) $body['result']['longitude'],
		);
		set_transient( $cache_key, $coordinates, 30 * DAY_IN_SECONDS );
		return $coordinates;
	}

	/**
	 * Resolve a town name to approximate coordinates via Postcodes.io places (0.22.0, Q2).
	 *
	 * The place lookup is the same provider as the outward-code
	 * lookups, so no new external service is introduced: only the
	 * town name is sent, and the best-matching place record (OS
	 * Open Names data) supplies the coordinates and its outward
	 * code. The coordinates are the town's approximate centre and
	 * are less precise than a postcode-area centroid - the map
	 * says so, and town-based markers are labelled as such. Place
	 * data is not available for Northern Ireland (a limitation of
	 * the OS Open Names dataset), so a Northern Ireland town
	 * simply does not resolve.
	 *
	 * Choosing the record (0.22.1): the places service returns
	 * every place that matches the query, and its first record is
	 * not always the place meant - "Worthing" returned the
	 * Norfolk hamlet ahead of the West Sussex town, so the finder
	 * plotted Worthing members in Norfolk and centred searches
	 * there. The lookup now asks for the full result set,
	 * prefers records whose name matches the town exactly, and
	 * ranks those by place type - City, then Town, Village,
	 * Hamlet, Suburban Area, Other - keeping the service's order
	 * within a type. A name shared by two places of the same type
	 * still resolves to the first-ranked of that type; places of
	 * the same name and type cannot be told apart from the name
	 * alone. The place cache key changed with this fix, so
	 * records cached by the old first-match rule are ignored.
	 * Caching and failure reasons match get_outcode_coordinates().
	 *
	 * Refinement (0.26.0, Simon's live find): OS Open Names calls
	 * the Sussex Brighton an "Other Settlement", a type the
	 * ranking did not know, so it scored worst of all and the
	 * Cornish hamlet of Brighton (TR2) won on its Hamlet rank -
	 * the finder plotted a Brighton member in Cornwall. "Other
	 * Settlement" now ranks with Town: in the OS data it labels
	 * substantial settlements that are not classified as a city
	 * or town. Checked against every member town on the live
	 * site when the rank was added: the change moves Brighton
	 * only, and leaves all other resolutions - Worthing
	 * included - exactly as they were. The cache key changed
	 * again (ceam_place3_) so the wrongly cached Cornish
	 * coordinates are ignored at once.
	 *
	 * @param string      $town Town name as the member entered it.
	 * @param string|null $failure Set to 'api' or 'no_result' on failure, null on success.
	 * @return array|false array( 'lat' => ..., 'lon' => ..., 'outcode' => ... ) or false.
	 */
	private function get_place( $town, &$failure = null ) {
		$failure = null;
		$town    = trim( $town );
		if ( '' === $town ) {
			return false;
		}
		$cache_key = 'ceam_place3_v' . self::get_geocode_cache_version() . '_' . md5( strtolower( $town ) );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			if ( isset( $cached['failure'] ) ) {
				$failure = $cached['failure'];
				return false;
			}
			return $cached;
		}
		$response = wp_remote_get(
			'https://api.postcodes.io/places?query=' . rawurlencode( $town ) . '&limit=100',
			array( 'timeout' => 5, 'redirection' => 2 )
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_transient( $cache_key, array( 'failure' => 'api' ), HOUR_IN_SECONDS );
			$failure = 'api';
			return false;
		}
		$body    = json_decode( wp_remote_retrieve_body( $response ), true );
		$results = isset( $body['result'] ) && is_array( $body['result'] ) ? $body['result'] : array();
		// 0.22.1: prefer records whose name matches the town
		// exactly; only when none do, consider every record.
		$exact = array();
		foreach ( $results as $result ) {
			if ( is_array( $result ) && isset( $result['name_1'] ) && strtolower( trim( $result['name_1'] ) ) === strtolower( $town ) ) {
				$exact[] = $result;
			}
		}
		$pool = ! empty( $exact ) ? $exact : $results;
		// 0.22.1: rank the pool by place type, best first, so a
		// town beats the hamlet that shares its name. Records
		// without usable coordinates are skipped, and the
		// service's order is kept within a type.
		$type_ranks = array(
			'city'             => 0,
			'town'             => 1,
			// 0.26.0: the Sussex Brighton is an "Other Settlement"
			// in OS Open Names; unranked, it lost to the Cornish
			// hamlet of the same name. See the docblock above.
			'other settlement' => 1,
			'village'          => 2,
			'hamlet'           => 3,
			'suburban area'    => 4,
			'other'            => 5,
		);
		$best      = null;
		$best_rank = null;
		foreach ( $pool as $result ) {
			if ( ! is_array( $result ) || ! isset( $result['latitude'], $result['longitude'] ) || ! is_numeric( $result['latitude'] ) || ! is_numeric( $result['longitude'] ) ) {
				continue;
			}
			$type = isset( $result['local_type'] ) ? strtolower( trim( $result['local_type'] ) ) : '';
			$rank = isset( $type_ranks[ $type ] ) ? $type_ranks[ $type ] : 6;
			if ( null === $best || $rank < $best_rank ) {
				$best      = $result;
				$best_rank = $rank;
			}
		}
		if ( ! $best ) {
			set_transient( $cache_key, array( 'failure' => 'no_result' ), DAY_IN_SECONDS );
			$failure = 'no_result';
			return false;
		}
		$place = array(
			'lat'     => (float) $best['latitude'],
			'lon'     => (float) $best['longitude'],
			'outcode' => isset( $best['outcode'] ) ? strtoupper( preg_replace( '/[^A-Z0-9]/', '', $best['outcode'] ) ) : '',
		);
		set_transient( $cache_key, $place, 30 * DAY_IN_SECONDS );
		return $place;
	}

	/**
	 * Pull the outward code out of a search term (0.22.0, Q3).
	 *
	 * Matches "BN11", "BN11 3DZ" and "bn11"; a town name returns ''.
	 *
	 * @param string $text Search term.
	 * @return string Outward code, or '' when the term is not a postcode.
	 */
	private static function extract_outcode( $text ) {
		$text = strtoupper( trim( $text ) );
		if ( preg_match( '/^([A-Z]{1,2}[0-9][0-9A-Z]?)(?:\s|$)/', $text, $matches ) ) {
			return $matches[1];
		}
		return '';
	}

	public function render_finder() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) ); }
		// 0.22.0: the "not plotted" note in the table uses a class from
		// ceam-admin.css. Enqueued here, in the page callback, like the
		// dashboard does - the stylesheet is registered on
		// admin_enqueue_scripts and prints late-enqueued styles in
		// the footer.
		wp_enqueue_style( 'ceam-admin' );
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
		// 0.22.0 (Q3): a location search also finds members within
		// the nearby-search radius (default 10 miles, set on the
		// Settings screen) of the searched place. The search term is
		// resolved to an anchor - coordinates only. A postcode term
		// gives the anchor directly (coordinates from the outcode
		// lookup); a place name goes through the town lookup, which
		// supplies the coordinates. Every member is then checked in
		// PHP (see below): text matches are always kept, and any
		// other member matches when their coordinates - postcode
		// area centroid, or town centroid for town-only members -
		// are within the radius. Distances are computed locally with
		// haversine_miles(), so there is no service-side radius cap
		// (the Postcodes.io nearest-outcodes endpoint used before
		// capped at 25,000 metres, about 15.5 miles, and could not
		// do a 20-mile radius). When the term cannot be resolved,
		// the search falls back to the text match alone.
		$anchor_coords = false;
		$radius_miles  = 0;
		if ( '' !== $location && self::finder_setting_enabled( 'nearby_search' ) ) {
			$radius_miles = self::get_nearby_radius_miles();
			$anchor       = self::extract_outcode( $location );
			if ( '' !== $anchor ) {
				$anchor_coords = $this->get_outcode_coordinates( $anchor );
			} else {
				$place = $this->get_place( $location );
				if ( $place ) {
					$anchor_coords = array( 'lat' => $place['lat'], 'lon' => $place['lon'] );
				}
			}
		}
		if ( '' !== $location ) {
			$like = '%' . $wpdb->esc_like( $location ) . '%';
			$where .= ' AND (um1.meta_value LIKE %s OR um2.meta_value LIKE %s';
			$args[] = $like;
			$args[] = $like;
			if ( $anchor_coords ) {
				// Candidates for the per-member distance check below:
				// a member whose town or postcode does not contain
				// the search text can still match by distance, so
				// every member with a postcode or a town must reach
				// the PHP check. The check keeps text matches and
				// members within the radius, and drops the rest.
				$where .= " OR (um2.meta_value <> '' OR um1.meta_value <> '')";
			}
			$where .= ')';
		}
		if ( '' !== $member_search ) { $where .= ' AND (u.display_name LIKE %s OR u.user_email LIKE %s)'; $args[] = '%' . $wpdb->esc_like( $member_search ) . '%'; $args[] = '%' . $wpdb->esc_like( $member_search ) . '%'; }
		// Item 7 (live inspection): the finder used to INNER JOIN member_characters, so members with no active character never appeared in the table at all. Start from users and LEFT JOIN their characters, so a member without a character still shows (with an empty character cell) unless a character or franchise filter is applied. Limit the list to people who have a CEAM profile or at least one character, so ordinary WordPress accounts with no CEAM data do not clutter the finder.
		// 0.21.0 (Q8): inactive members are hidden from the finder,
		// table and map alike.
		$sql = "SELECT u.ID, u.display_name, c.character_name, c.franchise, mc.personal_name, um1.meta_value AS town, um2.meta_value AS postcode FROM {$wpdb->users} u LEFT JOIN {$tables['member_characters']} mc ON mc.user_id = u.ID LEFT JOIN {$tables['characters']} c ON c.id = mc.character_id AND c.status = 'active' LEFT JOIN {$wpdb->usermeta} um1 ON um1.user_id = u.ID AND um1.meta_key = 'ceam_town_city' LEFT JOIN {$wpdb->usermeta} um2 ON um2.user_id = u.ID AND um2.meta_key = 'ceam_postcode_area' LEFT JOIN {$wpdb->usermeta} um_status ON um_status.user_id = u.ID AND um_status.meta_key = 'ceam_member_status' WHERE (EXISTS (SELECT 1 FROM {$tables['member_characters']} mc2 WHERE mc2.user_id = u.ID) OR EXISTS (SELECT 1 FROM {$wpdb->usermeta} um3 WHERE um3.user_id = u.ID AND um3.meta_key = 'ceam_profile_visibility')) AND (um_status.meta_value IS NULL OR um_status.meta_value <> 'inactive') AND {$where} ORDER BY c.character_name, u.display_name";
		$results = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql );
		// 0.22.0 (Q3): the per-member distance check for the radius
		// search. A row that matched the search text is always kept
		// - the radius only adds members, never removes them. Any
		// other row is kept only when the member's coordinates are
		// within the radius of the anchor: postcode-area centroid
		// for members with a postcode (falling back to the town
		// centroid when the postcode area cannot be located, as the
		// plotting code below does), town centroid for town-only
		// members. A member whose coordinates cannot be located at
		// all falls back to the text match alone, so such a row is
		// dropped here. The lookups are cached (see
		// get_outcode_coordinates() and get_place()), so members
		// sharing an outcode or town cost one lookup between them.
		if ( $anchor_coords ) {
			$filtered_results = array();
			foreach ( $results as $result ) {
				$row_postcode = strtoupper( trim( (string) $result->postcode ) );
				$row_town     = trim( (string) $result->town );
				if ( false !== stripos( $row_town, $location ) || false !== stripos( $row_postcode, $location ) ) {
					$filtered_results[] = $result;
					continue;
				}
				$member_coords = false;
				if ( '' !== $row_postcode ) {
					$lookup_failure = null;
					$member_coords  = $this->get_outcode_coordinates( $row_postcode, $lookup_failure );
					if ( ! $member_coords && 'api' !== $lookup_failure && '' !== $row_town ) {
						$town_place = $this->get_place( $row_town );
						if ( $town_place ) {
							$member_coords = array( 'lat' => $town_place['lat'], 'lon' => $town_place['lon'] );
						}
					}
				} elseif ( '' !== $row_town ) {
					$town_place = $this->get_place( $row_town );
					if ( $town_place ) {
						$member_coords = array( 'lat' => $town_place['lat'], 'lon' => $town_place['lon'] );
					}
				}
				if ( $member_coords && self::haversine_miles( $anchor_coords['lat'], $anchor_coords['lon'], $member_coords['lat'], $member_coords['lon'] ) <= $radius_miles ) {
					$filtered_results[] = $result;
				}
			}
			$results = $filtered_results;
		}
		$franchises = $wpdb->get_col( "SELECT DISTINCT franchise FROM {$tables['characters']} WHERE status = 'active' AND franchise <> '' ORDER BY franchise" );

		// 0.22.0 (Q2, Q6): a member is plotted from their postcode
		// area when they have one; otherwise, when town plotting is
		// on, from their town name. When neither lookup works the
		// member is counted by failure reason (api = Postcodes.io
		// could not be reached, outcode = the postcode area could not
		// be located, town = the town could not be located) so the
		// finder can say so instead of silently skipping them. A
		// member with a postcode area that cannot be located falls
		// back to their town when one is set. Members with neither a
		// town nor a postcode are counted separately - that is missing
		// data, not a lookup failure.
		$map_groups     = array();
		$failures       = array( 'api' => 0, 'outcode' => 0, 'town' => 0 );
		$failed_members = array();
		// 0.84.0: the members behind the two notices, keyed by
		// member so a member with several characters is named and
		// counted once. Result rows are per character, so counting
		// rows could never match a list of members.
		$failure_details   = array();
		$unlocated_members = array();
		$unlocated         = 0;
		$town_plotting  = self::finder_setting_enabled( 'town_geocoding' );
		foreach ( $results as $result ) {
			$member_id = absint( $result->ID );
			$outcode   = strtoupper( trim( (string) $result->postcode ) );
			$town      = trim( (string) $result->town );
			$coordinates = false;
			$source      = '';
			$label       = '';
			$failure     = null;
			if ( '' !== $outcode ) {
				$coordinates = $this->get_outcode_coordinates( $outcode, $failure );
				if ( $coordinates ) {
					$source = 'outcode';
					$label  = $outcode;
				} elseif ( 'api' !== $failure && '' !== $town && $town_plotting ) {
					// The postcode area could not be located; try the
					// town. An 'api' failure is not retried - the
					// same service is down for the town lookup too.
					$place = $this->get_place( $town, $failure );
					if ( $place ) {
						$coordinates = array( 'lat' => $place['lat'], 'lon' => $place['lon'] );
						$source      = 'town';
						$label       = $town;
					} elseif ( 'api' !== $failure ) {
						$failure = 'town';
					}
				} elseif ( 'api' !== $failure ) {
					$failure = 'outcode';
				}
			} elseif ( '' !== $town && $town_plotting ) {
				$place = $this->get_place( $town, $failure );
				if ( $place ) {
					$coordinates = array( 'lat' => $place['lat'], 'lon' => $place['lon'] );
					$source      = 'town';
					$label       = $town;
				} elseif ( 'api' !== $failure ) {
					$failure = 'town';
				}
			}
			if ( ! $coordinates ) {
				$detail = array(
					'id'       => $member_id,
					'name'     => (string) $result->display_name,
					'town'     => trim( (string) $result->town ),
					'postcode' => trim( (string) $result->postcode ),
				);
				if ( null !== $failure && isset( $failures[ $failure ] ) && ! isset( $failure_details[ $member_id ] ) ) {
					$failures[ $failure ]++;
					$failed_members[ $member_id ] = $failure;
					$detail['reason']              = $failure;
					$failure_details[ $member_id ] = $detail;
				} elseif ( null === $failure && '' === $outcode && '' === $town && ! isset( $unlocated_members[ $member_id ] ) ) {
					$unlocated++;
					$unlocated_members[ $member_id ] = $detail;
				}
				continue;
			}
			$key = $source . ':' . $label;
			if ( ! isset( $map_groups[ $key ] ) ) {
				$map_groups[ $key ] = array(
					'lat'     => $coordinates['lat'],
					'lon'     => $coordinates['lon'],
					'label'   => $label,
					'source'  => $source,
					'members' => array(),
				);
			}
			if ( ! isset( $map_groups[ $key ]['members'][ $member_id ] ) ) {
				$map_groups[ $key ]['members'][ $member_id ] = array(
					'name'       => $result->display_name,
					'characters' => array(),
				);
			}
			if ( ! empty( $result->character_name ) ) {
				$map_groups[ $key ]['members'][ $member_id ]['characters'][] = self::admin_character_label( $result );
			}
		}
		$map_points = array_values( $map_groups );
		if ( $map_points ) {
			// Leaflet itself is enqueued on admin_enqueue_scripts (see
			// enqueue_finder_assets()); this only attaches the data.
			// 0.22.0 (Q8): popups are capped at 5 members with a
			// "Show all" link when the setting is on. 0.22.0 (Q9): the
			// load-failure message names the library source in use.
			// Markers use the inline SVG data URIs below, not
			// Leaflet's PNGs - those are not in the plugin.
			$leaflet_error = self::finder_setting_enabled( 'leaflet_bundled' )
				? CEAM_Faults::tag( 'CEAM-GEN-010', __( 'The map could not be loaded. Check the plugin files are complete and that this site can reach tile.openstreetmap.org.', 'cosplay-event-attendees-manager' ) )
				: CEAM_Faults::tag( 'CEAM-GEN-010', __( 'The map could not be loaded. Check that this site can reach unpkg.com and tile.openstreetmap.org.', 'cosplay-event-attendees-manager' ) );
			$popup_cap = self::finder_setting_enabled( 'cap_popups' ) ? 5 : 0;
			// 0.22.0: marker icons as inline SVG data URIs. The PNG
			// files Leaflet ships with (its images/ directory) are
			// not in the plugin, because the GitHub snapshot push
			// accepts text files only and rejects binary content.
			// The SVGs replicate Leaflet 1.9.4's default blue marker
			// (25x41, retina 50x82) and its shadow (41x41): the
			// classic teardrop pin, #2a93ee with a white centre dot,
			// and a soft dark ellipse under it. The shape, size and
			// colour match; the PNG's subtle edge shading is not
			// reproduced. An explicit L.icon is used below, not an
			// L.Icon.Default override: Icon.Default prepends its
			// detected imagePath to every URL, which would corrupt a
			// data: URI, and the detection itself would request the
			// deleted marker-icon.png. A plain L.icon uses the URLs
			// verbatim, so no image file is ever requested.
			$marker_icon    = 'data:image/svg+xml,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" width="25" height="41" viewBox="0 0 25 41"><path d="M12.5 0C5.6 0 0 5.6 0 12.5 0 21.9 12.5 41 12.5 41S25 21.9 25 12.5C25 5.6 19.4 0 12.5 0z" fill="#2a93ee"/><circle cx="12.5" cy="12.5" r="4.6" fill="#ffffff"/></svg>' );
			$marker_icon_2x = 'data:image/svg+xml,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" width="50" height="82" viewBox="0 0 25 41"><path d="M12.5 0C5.6 0 0 5.6 0 12.5 0 21.9 12.5 41 12.5 41S25 21.9 25 12.5C25 5.6 19.4 0 12.5 0z" fill="#2a93ee"/><circle cx="12.5" cy="12.5" r="4.6" fill="#ffffff"/></svg>' );
			$marker_shadow  = 'data:image/svg+xml,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" width="41" height="41" viewBox="0 0 41 41"><ellipse cx="20" cy="35" rx="14" ry="5" fill="#000000" fill-opacity="0.3"/></svg>' );
			$map_script = 'document.addEventListener("DOMContentLoaded",function(){var el=document.getElementById("ceam-member-finder-map");if(!el){return;}if(typeof L==="undefined"){el.textContent=' . wp_json_encode( $leaflet_error ) . ';return;}var points=' . wp_json_encode( $map_points, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';var cap=' . $popup_cap . ';var map=L.map(el).setView([54.5,-3.2],6);L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",{maxZoom:18,attribution:"&copy; OpenStreetMap contributors"}).addTo(map);var ceamIcon=L.icon({iconUrl:' . wp_json_encode( $marker_icon ) . ',iconRetinaUrl:' . wp_json_encode( $marker_icon_2x ) . ',shadowUrl:' . wp_json_encode( $marker_shadow ) . ',iconSize:[25,41],iconAnchor:[12,41],popupAnchor:[1,-34],shadowSize:[41,41]});var bounds=[];function addMemberLine(container,member){var line=document.createElement("div");line.textContent=member.name+(member.characters.length?" ("+member.characters.join(", ")+")":"");container.appendChild(line);}points.forEach(function(point){var popup=document.createElement("div");var heading=document.createElement("strong");heading.textContent=point.label+(point.source==="town"?" (town)":"");popup.appendChild(heading);var keys=Object.keys(point.members);var shown=keys;var extra=null;if(cap>0&&keys.length>cap){shown=keys.slice(0,cap);extra=keys.slice(cap);}shown.forEach(function(memberKey){addMemberLine(popup,point.members[memberKey]);});if(extra){var extraDiv=document.createElement("div");extraDiv.style.display="none";extra.forEach(function(memberKey){addMemberLine(extraDiv,point.members[memberKey]);});popup.appendChild(extraDiv);var toggle=document.createElement("a");toggle.href="#";toggle.textContent="Show all "+keys.length+" members";toggle.addEventListener("click",function(e){e.preventDefault();if(extraDiv.style.display==="none"){extraDiv.style.display="";toggle.textContent="Show fewer";}else{extraDiv.style.display="none";toggle.textContent="Show all "+keys.length+" members";}});popup.appendChild(toggle);}L.marker([point.lat,point.lon],{icon:ceamIcon}).addTo(map).bindPopup(popup);bounds.push([point.lat,point.lon]);});if(bounds.length>1){map.fitBounds(bounds,{padding:[24,24]});}else if(bounds.length===1){map.setView(bounds[0],10);}});';
			wp_add_inline_script( 'ceam-leaflet', $map_script );
		}
		// 0.22.0 (Q6): say why members are not plotted. 0.84.0: the
		// notice is shown when any lookup failed or any member has
		// no town or postcode, so its counts always sit with the
		// lists naming those members below. Members with a
		// town but no postcode are not failures when town plotting is
		// switched off - that is the admin's own choice.
		$failure_notice = '';
		if ( self::finder_setting_enabled( 'show_geocoding_failures' ) ) {
			$failure_total = $failures['api'] + $failures['outcode'] + $failures['town'];
			if ( $failure_total > 0 || $unlocated > 0 ) {
				$reasons = array();
				if ( $failures['api'] ) {
					$reasons[] = sprintf( _n( 'Postcodes.io could not be reached for %d member', 'Postcodes.io could not be reached for %d members', $failures['api'], 'cosplay-event-attendees-manager' ), $failures['api'] );
				}
				if ( $failures['outcode'] ) {
					$reasons[] = sprintf( _n( '%d postcode area could not be located', '%d postcode areas could not be located', $failures['outcode'], 'cosplay-event-attendees-manager' ), $failures['outcode'] );
				}
				if ( $failures['town'] ) {
					$reasons[] = sprintf( _n( '%d town could not be located', '%d towns could not be located', $failures['town'], 'cosplay-event-attendees-manager' ), $failures['town'] );
				}
				if ( $failure_total > 0 ) {
					$failure_notice = CEAM_Faults::tag( 'CEAM-GEN-011', sprintf( _n( '%d member could not be plotted (%s).', '%d members could not be plotted (%s).', $failure_total, 'cosplay-event-attendees-manager' ), $failure_total, implode( '; ', $reasons ) ) );
				}
				if ( $unlocated > 0 ) {
					$failure_notice .= ( '' !== $failure_notice ? ' ' : '' ) . CEAM_Faults::tag( 'CEAM-GEN-012', sprintf( _n( '%d member has no town or postcode and cannot be plotted.', '%d members have no town or postcode and cannot be plotted.', $unlocated, 'cosplay-event-attendees-manager' ), $unlocated ) );
				}
			}
		}
		foreach ( array( 'failure_details', 'unlocated_members' ) as $ceam_list ) {
			uasort( $$ceam_list, function( $a, $b ) {
				$by_name = strcasecmp( $a['name'], $b['name'] );
				return 0 !== $by_name ? $by_name : ( $a['id'] < $b['id'] ? -1 : 1 );
			} );
		}
		$failure_reasons = array(
			'api'     => __( 'Postcodes.io could not be reached', 'cosplay-event-attendees-manager' ),
			'outcode' => __( 'Postcode area could not be located', 'cosplay-event-attendees-manager' ),
			'town'    => __( 'Town could not be located', 'cosplay-event-attendees-manager' ),
		);
		// 0.22.0 (Q5): group the result rows by member so the table
		// shows one row per member, with their characters grouped in
		// one cell. The character and franchise filters still narrow
		// the underlying rows, so only the matching characters are
		// listed. Rows are sorted by member name. When the setting is
		// off, the table renders exactly as before (one row per
		// member–character association).
		$grouped_members = array();
		foreach ( $results as $row ) {
			$member_id = absint( $row->ID );
			if ( ! isset( $grouped_members[ $member_id ] ) ) {
				$grouped_members[ $member_id ] = array(
					'id'         => $member_id,
					'name'       => $row->display_name,
					'town'       => $row->town,
					'postcode'   => $row->postcode,
					'characters' => array(),
				);
			}
			if ( ! empty( $row->character_name ) ) {
				$grouped_members[ $member_id ]['characters'][] = self::admin_character_label( $row ) . ( $row->franchise ? ' (' . $row->franchise . ')' : '' );
			}
		}
		uasort( $grouped_members, function( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		} );
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Member character finder', 'cosplay-event-attendees-manager' ); ?></h1>
		<form method="get"><input type="hidden" name="page" value="ceam-member-finder">
		<label><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?> <select name="character_id"><option value="0"><?php esc_html_e( 'All characters', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( $characters as $c ) : ?><option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( $character_id, $c->id ); ?>><?php echo esc_html( $c->character_name ); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'Franchise / Theme', 'cosplay-event-attendees-manager' ); ?> <select name="franchise"><option value=""><?php esc_html_e( 'All franchises / themes', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( $franchises as $f ) : ?><option value="<?php echo esc_attr( $f ); ?>" <?php selected( $franchise, $f ); ?>><?php echo esc_html( $f ); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'Town or postcode area', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="location" value="<?php echo esc_attr( $location ); ?>"></label>
		<label><?php esc_html_e( 'Member name or email', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="member_search" value="<?php echo esc_attr( $member_search ); ?>"></label>
		<button class="button"><?php esc_html_e( 'Filter', 'cosplay-event-attendees-manager' ); ?></button></form>
		<?php if ( self::finder_setting_enabled( 'nearby_search' ) ) : ?><p><?php printf( esc_html__( 'Searching a town or postcode area also finds members within %d miles of it.', 'cosplay-event-attendees-manager' ), self::get_nearby_radius_miles() ); ?></p><?php endif; ?>
		<h2 class="ceam-title"><?php esc_html_e( 'Approximate member locations', 'cosplay-event-attendees-manager' ); ?></h2>
		<?php if ( $town_plotting ) : ?>
		<p><?php esc_html_e( 'Markers represent postcode outward-code areas - or, for members with a town but no postcode, the town name - not home addresses. Town-based markers are labelled "(town)" and are less precise. Only outward codes and town names are sent to Postcodes.io to obtain approximate coordinates.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
		<p><?php esc_html_e( 'Markers represent postcode outward-code areas, not home addresses. Members who have not supplied an outward code cannot be plotted. Only outward codes are sent to Postcodes.io to obtain approximate area coordinates.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $failure_notice ) : ?><div class="notice notice-warning inline"><p><?php echo esc_html( $failure_notice ); ?></p></div><?php endif; ?>
		<?php if ( isset( $_GET['ceam_cache_cleared'] ) ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Cached locations cleared. Postcode areas, towns and nearby areas will be looked up again from Postcodes.io.', 'cosplay-event-attendees-manager' ); ?></p></div><?php endif; ?>
		<?php if ( $map_points ) : ?><div id="ceam-member-finder-map" style="height:480px;max-width:100%;margin:15px 0;border:1px solid #c3c4c7"></div><?php else : ?><p><?php esc_html_e( 'No members could be plotted for these results.', 'cosplay-event-attendees-manager' ); ?></p><?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:10px 0"><input type="hidden" name="action" value="ceam_clear_geocode_cache"><?php wp_nonce_field( 'ceam_clear_geocode_cache' ); ?><button class="button"><?php esc_html_e( 'Clear cached locations', 'cosplay-event-attendees-manager' ); ?></button> <?php esc_html_e( 'Clears the cached postcode-area, town and nearby-area lookups, so they are fetched again from Postcodes.io.', 'cosplay-event-attendees-manager' ); ?></form>
		<?php if ( self::finder_setting_enabled( 'show_geocoding_failures' ) && $failure_details ) : ?>
		<h2><?php echo esc_html( sprintf( __( 'Members who could not be plotted (%d)', 'cosplay-event-attendees-manager' ), count( $failure_details ) ) ); ?></h2>
		<table class="widefat striped ceam-finder-unplotted"><thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Town / postcode area', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Reason', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th></tr></thead><tbody>
		<?php foreach ( $failure_details as $member ) : ?><tr><td><?php echo esc_html( $member['name'] ); ?></td><td><?php echo esc_html( trim( $member['town'] . ' ' . $member['postcode'] ) ); ?></td><td><?php echo esc_html( isset( $failure_reasons[ $member['reason'] ] ) ? $failure_reasons[ $member['reason'] ] : '' ); ?></td><td><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-members', 'member_id' => $member['id'], 'ceam_edit' => '1' ), admin_url( 'admin.php' ) ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Edit %s', 'cosplay-event-attendees-manager' ), $member['name'] ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a></td></tr><?php endforeach; ?>
		</tbody></table>
		<?php endif; ?>
		<?php if ( self::finder_setting_enabled( 'show_geocoding_failures' ) && $unlocated_members ) : ?>
		<h2><?php echo esc_html( sprintf( __( 'Members with no town or postcode (%d)', 'cosplay-event-attendees-manager' ), count( $unlocated_members ) ) ); ?></h2>
		<table class="widefat striped ceam-finder-no-location"><thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Town / postcode area', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th></tr></thead><tbody>
		<?php foreach ( $unlocated_members as $member ) : ?><tr><td><?php echo esc_html( $member['name'] ); ?></td><td><?php esc_html_e( 'None stored', 'cosplay-event-attendees-manager' ); ?></td><td><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-members', 'member_id' => $member['id'], 'ceam_edit' => '1' ), admin_url( 'admin.php' ) ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Edit %s', 'cosplay-event-attendees-manager' ), $member['name'] ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a></td></tr><?php endforeach; ?>
		</tbody></table>
		<?php endif; ?>
		<?php if ( self::finder_setting_enabled( 'one_row_per_member' ) ) : ?>
		<table class="widefat striped" style="margin-top:15px"><thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Characters', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Town / postcode area', 'cosplay-event-attendees-manager' ); ?></th></tr></thead><tbody>
		<?php if ( $grouped_members ) : foreach ( $grouped_members as $member ) : ?><tr><td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $member['id'] ) ) ); ?>"><?php echo esc_html( $member['name'] ); ?></a></td><td><?php echo $member['characters'] ? esc_html( implode( ', ', $member['characters'] ) ) : '&mdash;'; ?></td><td><?php echo esc_html( trim( $member['town'] . ' ' . $member['postcode'] ) ); ?><?php if ( isset( $failed_members[ $member['id'] ] ) && self::finder_setting_enabled( 'show_geocoding_failures' ) ) : ?> <span class="ceam-finder-not-plotted"><?php esc_html_e( '(not plotted)', 'cosplay-event-attendees-manager' ); ?></span><?php endif; ?></td></tr><?php endforeach; else : ?><tr><td colspan="3"><?php esc_html_e( 'No matching members found.', 'cosplay-event-attendees-manager' ); ?></td></tr><?php endif; ?>
		</tbody></table>
		<?php else : ?>
		<table class="widefat striped" style="margin-top:15px"><thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Franchise / Theme', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Town / postcode area', 'cosplay-event-attendees-manager' ); ?></th></tr></thead><tbody>
		<?php if ( $results ) : foreach ( $results as $row ) : ?><tr><td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $row->ID ) ) ); ?>"><?php echo esc_html( $row->display_name ); ?></a></td><td><?php echo $row->character_name ? esc_html( self::admin_character_label( $row ) ) : '&mdash;'; ?></td><td><?php echo $row->franchise ? esc_html( $row->franchise ) : '&mdash;'; ?></td><td><?php echo esc_html( trim( $row->town . ' ' . $row->postcode ) ); ?><?php if ( isset( $failed_members[ absint( $row->ID ) ] ) && self::finder_setting_enabled( 'show_geocoding_failures' ) ) : ?> <span class="ceam-finder-not-plotted"><?php esc_html_e( '(not plotted)', 'cosplay-event-attendees-manager' ); ?></span><?php endif; ?></td></tr><?php endforeach; else : ?><tr><td colspan="4"><?php esc_html_e( 'No matching member character associations found.', 'cosplay-event-attendees-manager' ); ?></td></tr><?php endif; ?>
		</tbody></table>
		<?php endif; ?>
		<p><?php echo esc_html( $town_plotting ? __( 'This finder and its map are administrator-only. Locations are approximate: postcode-area centroids, or town centroids for members with no postcode. Town-based markers are labelled on the map.', 'cosplay-event-attendees-manager' ) : __( 'This finder and its map are administrator-only. Locations are approximate postcode-area centroids; town-only profiles appear in the table but are not plotted.', 'cosplay-event-attendees-manager' ) ); ?></p></div>
		<?php
	}
}
