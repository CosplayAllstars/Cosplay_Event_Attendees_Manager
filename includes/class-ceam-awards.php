<?php
/**
 * Member awards (0.33.0).
 *
 * The awards scheme Simon settled on 2026-12-08: award types an
 * administrator defines (a label and an optional icon), given to
 * members as tick boxes, plus a per-member "Worthing Carnivals
 * Attended" count. Awards are public: they show on the member's
 * public profile page, on their own My Profile view, and through
 * the [ceam_my_awards] shortcode (built for the bottom of the
 * members sidebar pattern, where a member sees their own awards).
 *
 * Storage follows the option-held pattern of the 0.31.0 template
 * change log and the 0.32.0 mailshot records - no new table, so
 * the schema stays 0.9.0:
 *
 * - Award type definitions are one option (key => label + icon
 *   attachment ID). The owner's starter set of twelve types is
 *   seeded when the definitions are first created: Founding
 *   Member, Long Service, Event Team, Spotter, the 10 / 25 / 50
 *   Events milestones, Fundraiser, Maker, Photographer, Helping
 *   Hand and Dino Approved. Seeding happens once, at first use - a
 *   type an administrator later deletes is not seeded back. The
 *   keys are stable: renaming a type changes only its label, and
 *   the CSV import matches the two types it covers (founding and
 *   long service) by key, never by label. The milestone and
 *   other starter types are awarded by tick box only; nothing
 *   awards them automatically.
 * - The awards a member holds are a user-meta array of type keys;
 *   the carnival count is a separate integer user meta.
 *
 * The types are data, not settings: they are managed on this
 * class's own Awards screen, not on the Settings screen.
 *
 * 0.83.0 makes the award matrix the first Awards tab, with
 * award types and the CSV import on their own tabs. Every CA
 * Member is on one page. A manual type can be not currently
 * awarding: it keeps its holders and its place, but has no
 * tick box in the matrix or on a member record. Profile
 * Warrior is separate and automatic. It is never stored in a
 * member's awards meta, has a fixed name, cannot be ticked
 * or deleted, and is shown only while a CA Member profile
 * is exactly 100 percent complete by the member portal's
 * own completeness helper. Its icon and on or off state are
 * one small option, so no table or schema change is needed.
 *
 * Since 0.48.0 the Awards screen can reorder the types with the
 * shared CEAM_Reorder controls. The order is the definition
 * order in the same option, so no new storage is needed and the
 * database version is unchanged: a reorder rebuilds the
 * definitions in the final key order, leaving every key, label,
 * icon and member's stored award keys untouched. A new type is
 * still appended at the end.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Awards {

	/** Option holding the award type definitions: key => array( label, icon_id ). */
	const TYPES_OPTION = 'ceam_award_types';

	/** User-meta key holding the award type keys a member holds (an array). */
	const AWARDS_META = 'ceam_awards';

	/** User-meta key holding a member's Worthing Carnivals Attended count. */
	const CARNIVALS_META = 'ceam_carnivals_attended';

	/** Option holding the latest awards CSV import report (plain text). */
	const REPORT_OPTION = 'ceam_awards_import_report';

	/** How many report lines the import keeps before summarising the rest. */
	const REPORT_LINE_LIMIT = 50;

	/** Stable key of the seeded Founding Member award type. */
	const FOUNDING_KEY = 'founding_member';

	/** Stable key of the seeded Long Service award type. */
	const LONG_SERVICE_KEY = 'long_service';

	/** Stable key of the seeded Fundraiser award type. */
	const FUNDRAISER_KEY = 'fundraiser';

	/** Reserved key of the automatic Profile Warrior award. Never a manual type or stored member award. */
	const PROFILE_WARRIOR_KEY = 'profile_warrior';

	/** Option holding the Profile Warrior icon and on or off state. */
	const PROFILE_WARRIOR_OPTION = 'ceam_profile_warrior';

	/**
	 * Register the Awards screen, its handlers and the
	 * [ceam_my_awards] shortcode.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_action( 'admin_post_ceam_awards_save_matrix', array( $this, 'handle_save_matrix' ) );
		add_action( 'admin_post_ceam_awards_save_profile_warrior', array( $this, 'handle_save_profile_warrior' ) );
		add_action( 'admin_post_ceam_awards_save_type', array( $this, 'handle_save_type' ) );
		add_action( 'admin_post_ceam_awards_delete_type', array( $this, 'handle_delete_type' ) );
		add_action( 'admin_post_ceam_awards_import_csv', array( $this, 'handle_import_csv' ) );
		add_action( 'wp_ajax_ceam_awards_reorder_types', array( $this, 'handle_reorder_types_ajax' ) );
		add_action( 'admin_post_ceam_awards_move_type', array( $this, 'handle_move_type' ) );
		add_shortcode( 'ceam_my_awards', array( $this, 'render_my_awards' ) );
	}

	/**
	 * Add the Awards screen under Event Attendees.
	 *
	 * @return void
	 */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Awards', 'cosplay-event-attendees-manager' ), __( 'Awards', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-awards', array( $this, 'render' ) );
	}

	/**
	 * Plain admin style and the matrix script, Awards only.
	 *
	 * The script does nothing where there is no matrix form,
	 * so the types and CSV tabs keep their existing forms and
	 * have no unsaved warning. It is versioned by file time,
	 * like the other CEAM assets.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which screen is showing.
		if ( 'ceam-awards' !== $page || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_style( 'ceam-admin' );
		$path  = CEAM_PATH . 'assets/js/ceam-awards.js';
		$mtime = file_exists( $path ) ? filemtime( $path ) : false;
		wp_enqueue_script( 'ceam-awards', CEAM_URL . 'assets/js/ceam-awards.js', array(), false !== $mtime ? (string) $mtime : CEAM_VERSION, true );
	}

	// ---------------------------------------------------------------
	// Award types
	// ---------------------------------------------------------------

	/**
	 * The seeded award types, written when the definitions are
	 * first created: the owner's full starter set (2026-12-09).
	 * Every seeded type starts with no icon.
	 *
	 * @return array Key => array( label, icon_id ).
	 */
	private static function default_types() {
		$labels = array(
			self::FOUNDING_KEY     => __( 'Founding Member', 'cosplay-event-attendees-manager' ),
			self::LONG_SERVICE_KEY => __( 'Long Service', 'cosplay-event-attendees-manager' ),
			'event_team'           => __( 'Event Team', 'cosplay-event-attendees-manager' ),
			'spotter'              => __( 'Spotter', 'cosplay-event-attendees-manager' ),
			'events_10'            => __( '10 Events', 'cosplay-event-attendees-manager' ),
			'events_25'            => __( '25 Events', 'cosplay-event-attendees-manager' ),
			'events_50'            => __( '50 Events', 'cosplay-event-attendees-manager' ),
			self::FUNDRAISER_KEY   => __( 'Fundraiser', 'cosplay-event-attendees-manager' ),
			'maker'                => __( 'Maker', 'cosplay-event-attendees-manager' ),
			'photographer'         => __( 'Photographer', 'cosplay-event-attendees-manager' ),
			'helping_hand'         => __( 'Helping Hand', 'cosplay-event-attendees-manager' ),
			'dino_approved'        => __( 'Dino Approved', 'cosplay-event-attendees-manager' ),
		);
		$types = array();
		foreach ( $labels as $key => $label ) {
			$types[ $key ] = array(
				'label'              => $label,
				'icon_id'            => 0,
				'currently_awarding' => self::FUNDRAISER_KEY === $key ? 'no' : 'yes',
			);
		}
		return $types;
	}

	/**
	 * All award type definitions, in display order.
	 *
	 * The first read seeds the twelve starter types. Seeding keys
	 * off the option being absent entirely: if an administrator
	 * later deletes a type (or every type), the stored definitions
	 * are respected and nothing is seeded again.
	 *
	 * @return array Key => array( label, icon_id ).
	 */
	public static function get_types() {
		$stored = get_option( self::TYPES_OPTION, null );
		if ( null === $stored ) {
			$types = self::default_types();
			update_option( self::TYPES_OPTION, $types );
			return $types;
		}
		$types = array();
		if ( is_array( $stored ) ) {
			foreach ( $stored as $key => $type ) {
				$key = sanitize_key( $key );
				if ( '' === $key || self::PROFILE_WARRIOR_KEY === $key || ! is_array( $type ) ) {
					continue;
				}
				$label = isset( $type['label'] ) ? (string) $type['label'] : '';
				if ( '' === $label ) {
					continue;
				}
				// Types stored before 0.83.0 have no currently
				// awarding value. Fundraiser alone starts off,
				// because Simon is not awarding it at the moment.
				// An explicit saved value always wins, so switching
				// Fundraiser back on persists.
				$currently = isset( $type['currently_awarding'] ) ? $type['currently_awarding'] : ( self::FUNDRAISER_KEY === $key ? 'no' : 'yes' );
				$types[ $key ] = array(
					'label'              => $label,
					'icon_id'            => isset( $type['icon_id'] ) ? absint( $type['icon_id'] ) : 0,
					'currently_awarding' => in_array( $currently, array( 'no', false, 0, '0' ), true ) ? 'no' : 'yes',
				);
			}
		}
		return $types;
	}


	/**
	 * Manual types that can be ticked at the moment, in order.
	 *
	 * A type that is not currently awarding is still a type:
	 * its holders, icon and place are untouched and it still
	 * shows wherever a holder's awards show.
	 *
	 * @param array|null $types Definitions, or null to read them.
	 * @return array
	 */
	public static function get_currently_awarding_types( $types = null ) {
		if ( null === $types ) {
			$types = self::get_types();
		}
		$current = array();
		foreach ( $types as $key => $type ) {
			if ( ! isset( $type['currently_awarding'] ) || 'no' !== $type['currently_awarding'] ) {
				$current[ $key ] = $type;
			}
		}
		return $current;
	}

	/**
	 * The automatic Profile Warrior definition.
	 *
	 * The name is fixed in code. Only the Media Library icon
	 * and whether the automatic award is on are stored, in
	 * one option and never in the manual types or a member's
	 * awards. Absent storage means on with no icon. Off hides
	 * the derived award everywhere, because there are no
	 * stored holders to preserve; switching it back on shows
	 * it again at once for every profile then at 100 percent.
	 *
	 * @return array label, icon_id and currently_awarding.
	 */
	public static function get_profile_warrior() {
		$stored    = get_option( self::PROFILE_WARRIOR_OPTION, array() );
		$stored    = is_array( $stored ) ? $stored : array();
		$currently = isset( $stored['currently_awarding'] ) ? $stored['currently_awarding'] : 'yes';
		return array(
			'label'              => __( 'Profile Warrior', 'cosplay-event-attendees-manager' ),
			'icon_id'            => isset( $stored['icon_id'] ) ? absint( $stored['icon_id'] ) : 0,
			'currently_awarding' => in_array( $currently, array( 'no', false, 0, '0' ), true ) ? 'no' : 'yes',
		);
	}

	/**
	 * Whether a user has Profile Warrior right now.
	 *
	 * CA Members only, and exactly the member portal's current
	 * 100 percent. Nothing is read from or written to the
	 * member's awards meta, so dropping below 100 percent
	 * removes the badge on the next page load and completing
	 * the profile again brings it back. Visibility stays with
	 * the calling surface: a private profile, Our Allstars
	 * opt out or inactive rule is never widened here.
	 *
	 * @param int        $user_id      WordPress user ID.
	 * @param array|null $completeness Completeness already read
	 *                                 for this member, if any.
	 * @return bool
	 */
	public static function has_profile_warrior( $user_id, $completeness = null ) {
		$user_id = (int) $user_id;
		if ( ! $user_id || 'yes' !== self::get_profile_warrior()['currently_awarding'] ) {
			return false;
		}
		$user = get_userdata( $user_id );
		if ( ! $user || ! in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true ) ) {
			return false;
		}
		if ( null === $completeness ) {
			$completeness = CEAM_Member_Portal::get_profile_completeness( $user_id );
		}
		return isset( $completeness['percent'] ) && 100 === (int) $completeness['percent'];
	}

	/**
	 * Every award a member shows, manual first in type order,
	 * then Profile Warrior where it currently applies.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array List of key, label and icon_id.
	 */
	public static function get_member_award_items( $user_id ) {
		$types = self::get_types();
		$items = array();
		foreach ( self::get_member_award_keys( $user_id ) as $key ) {
			$items[] = array( 'key' => $key, 'label' => $types[ $key ]['label'], 'icon_id' => $types[ $key ]['icon_id'] );
		}
		if ( self::has_profile_warrior( $user_id ) ) {
			$warrior = self::get_profile_warrior();
			$items[] = array( 'key' => self::PROFILE_WARRIOR_KEY, 'label' => $warrior['label'], 'icon_id' => $warrior['icon_id'] );
		}
		return $items;
	}

	/**
	 * How many awards a member shows, Profile Warrior included.
	 * The carnival count is a separate fact and is not an award.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return int
	 */
	public static function get_member_award_count( $user_id ) {
		return count( self::get_member_award_items( $user_id ) );
	}

	/**
	 * How many members currently hold an award type.
	 *
	 * @param string $key Award type key.
	 * @return int
	 */
	public static function count_holders( $key ) {
		global $wpdb;
		$values = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", self::AWARDS_META ) );
		$count  = 0;
		foreach ( (array) $values as $value ) {
			$held = maybe_unserialize( $value );
			if ( is_array( $held ) && in_array( $key, $held, true ) ) {
				++$count;
			}
		}
		return $count;
	}

	// ---------------------------------------------------------------
	// Per-member awards
	// ---------------------------------------------------------------

	/**
	 * The award type keys a member holds, in definition order.
	 *
	 * Keys whose type has been deleted drop out here, so a stale
	 * stored key can never render.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array List of award type keys.
	 */
	public static function get_member_award_keys( $user_id ) {
		$stored = get_user_meta( $user_id, self::AWARDS_META, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$held = array();
		foreach ( array_keys( self::get_types() ) as $key ) {
			if ( in_array( $key, $stored, true ) ) {
				$held[] = $key;
			}
		}
		return $held;
	}

	/**
	 * Set the award types a member holds.
	 *
	 * Only keys of currently defined manual types are stored,
	 * in definition order, so the stored array is always
	 * renderable exactly as get_member_award_keys() returns it.
	 * The reserved Profile Warrior key can never be stored,
	 * and a deleted or unknown key is dropped when this
	 * member's manual awards are next saved.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $keys    Award type keys to hold.
	 * @return void
	 */
	public static function set_member_awards( $user_id, $keys ) {
		$held = array();
		foreach ( array_keys( self::get_types() ) as $key ) {
			if ( in_array( $key, (array) $keys, true ) ) {
				$held[] = $key;
			}
		}
		update_user_meta( $user_id, self::AWARDS_META, $held );
	}


	/**
	 * Save the tick boxes one member form actually showed.
	 *
	 * Only shown types that are still currently awarding can
	 * change. A held type that was not shown, because it is
	 * not currently awarding or was switched on after the form
	 * was loaded, is preserved. This is the per-member record
	 * rule; the matrix has its own signed baseline and stale
	 * check because it can change many members at once.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $shown   Manual keys the form showed.
	 * @param array $ticked  Manual keys ticked in the form.
	 * @return void
	 */
	public static function save_member_award_ticks( $user_id, $shown, $ticked ) {
		$current = self::get_currently_awarding_types();
		$shown   = array_values( array_intersect( array_map( 'sanitize_key', array_filter( (array) $shown, 'is_scalar' ) ), array_keys( $current ) ) );
		$ticked  = array_map( 'sanitize_key', array_filter( (array) $ticked, 'is_scalar' ) );
		$held    = array_values( array_diff( self::get_member_award_keys( $user_id ), $shown ) );
		foreach ( $shown as $key ) {
			if ( in_array( $key, $ticked, true ) ) {
				$held[] = $key;
			}
		}
		self::set_member_awards( $user_id, $held );
	}

	/**
	 * A member's Worthing Carnivals Attended count (0 when unset).
	 *
	 * @param int $user_id WordPress user ID.
	 * @return int
	 */
	public static function get_carnivals_attended( $user_id ) {
		return absint( get_user_meta( $user_id, self::CARNIVALS_META, true ) );
	}

	// ---------------------------------------------------------------
	// Display
	// ---------------------------------------------------------------

	/**
	 * One member's awards as an HTML section.
	 *
	 * The single renderer behind every display surface - the
	 * public member detail page, the member's own My Profile view
	 * and the [ceam_my_awards] shortcode - so the format cannot
	 * drift between them. Since 0.33.1 an award with an icon
	 * renders as the icon alone (the owner's request): the name
	 * rides in a tooltip span the stylesheet reveals on hover and
	 * on focus, and the badge itself is keyboard-focusable with
	 * the name as its aria-label, so touch and screen-reader users
	 * get the name too. An award whose type has no icon keeps its
	 * label as plain text - icon-only rendering would make it
	 * invisible. Then "Worthing Carnivals Attended: N" as text
	 * when the count is above zero. A member with no awards and
	 * no count renders nothing at all.
	 *
	 * The caller passes a context. The default, 'profile', is
	 * the member detail page and My Profile behaviour shipped
	 * in 0.33.1: the badges in a wrapping row at 40px. The
	 * 'sidebar' context (passed by the [ceam_my_awards]
	 * shortcode since 0.33.2) adds the ceam-awards-compact
	 * modifier class to the section, whose stylesheet rules
	 * lay the same badges out as a compact grid - four to five
	 * per row at sidebar widths, slightly smaller - so a
	 * member with many awards gets a short block at the bottom
	 * of the sidebar rather than a long column. The markup is
	 * identical in both contexts; only the section class
	 * differs, so the tooltips and the text fallback behave
	 * the same way in the grid as in the row.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $context 'profile' (default) or 'sidebar'.
	 * @return string HTML, or '' when there is nothing to show.
	 */
	public static function render_awards_section( $user_id, $context = 'profile' ) {
		$user_id = (int) $user_id;
		if ( ! $user_id ) {
			return '';
		}
		$held  = self::get_member_award_items( $user_id );
		$count = self::get_carnivals_attended( $user_id );
		if ( ! $held && ! $count ) {
			return '';
		}
		$section_class = 'sidebar' === $context ? 'ceam-awards ceam-awards-compact' : 'ceam-awards';
		$out = '<section class="' . $section_class . '"><h3 class="ceam-title">' . esc_html__( 'Awards', 'cosplay-event-attendees-manager' ) . '</h3>';
		if ( $held ) {
			$out .= '<ul class="ceam-awards-list">';
			foreach ( $held as $item ) {
				$label = $item['label'];
				// An icon ID whose attachment has gone renders no
				// image in WordPress. Fall back to the name rather
				// than an invisible focusable badge.
				$image = ! empty( $item['icon_id'] ) ? wp_get_attachment_image( $item['icon_id'], array( 40, 40 ), false, array( 'class' => 'ceam-award-icon', 'alt' => '' ) ) : '';
				if ( '' !== $image ) {
					$out .= '<li class="ceam-award ceam-award-badge" tabindex="0" aria-label="' . esc_attr( $label ) . '">';
					$out .= $image;
					$out .= '<span class="ceam-award-tip" aria-hidden="true">' . esc_html( $label ) . '</span></li>';
				} else {
					$out .= '<li class="ceam-award"><span class="ceam-award-label">' . esc_html( $label ) . '</span></li>';
				}
			}
			$out .= '</ul>';
		}
		if ( $count ) {
			// translators: %s: number of Worthing Carnivals the member has attended.
			$out .= '<p class="ceam-awards-carnivals">' . esc_html( sprintf( __( 'Worthing Carnivals Attended: %s', 'cosplay-event-attendees-manager' ), number_format_i18n( $count ) ) ) . '</p>';
		}
		$out .= '</section>';
		return $out;
	}

	/**
	 * The [ceam_my_awards] shortcode: the logged-in member's own
	 * awards, in the shared format.
	 *
	 * Built for the bottom of the members sidebar pattern. Logged
	 * out it renders nothing (the sidebar is member furniture; a
	 * login prompt there would be noise), and a member with no
	 * awards renders nothing either. It passes the 'sidebar'
	 * context, so the badges render in the compact grid
	 * (0.33.2) rather than the profile row.
	 *
	 * @return string
	 */
	public function render_my_awards() {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		wp_enqueue_style( 'ceam-public' );
		return self::render_awards_section( get_current_user_id(), 'sidebar' );
	}

	// ---------------------------------------------------------------
	// Awards screen
	// ---------------------------------------------------------------

	/**
	 * Notice text for a message key.
	 *
	 * @param string $key Message key from the URL.
	 * @return string
	 */
	private function message( $key ) {
		$messages = array(
			'type_saved'     => __( 'Award type saved.', 'cosplay-event-attendees-manager' ),
			'type_added'     => __( 'Award type added. You can now tick it in the award matrix or on a member record.', 'cosplay-event-attendees-manager' ),
			'type_deleted'   => __( 'Award type deleted, and removed from every member who held it.', 'cosplay-event-attendees-manager' ),
			'type_invalid'   => CEAM_Faults::tag( 'CEAM-AWARD-001', __( 'That award type could not be saved. An award type needs a name.', 'cosplay-event-attendees-manager' ) ),
			'type_not_found' => CEAM_Faults::tag( 'CEAM-AWARD-002', __( 'That award type no longer exists.', 'cosplay-event-attendees-manager' ) ),
			'imported'       => __( 'Awards import completed. Review the import report below.', 'cosplay-event-attendees-manager' ),
			'bad_file'       => CEAM_Faults::tag( 'CEAM-AWARD-003', __( 'The CSV file could not be read or its headers were invalid. Nothing was imported.', 'cosplay-event-attendees-manager' ) ),
			'file_too_large' => CEAM_Faults::tag( 'CEAM-AWARD-004', __( 'The CSV file is larger than the 5 MB import limit. Nothing was imported.', 'cosplay-event-attendees-manager' ) ),
			'order_saved'    => __( 'Award type order saved.', 'cosplay-event-attendees-manager' ),
			'order_stale'    => CEAM_Faults::tag( 'CEAM-AWARD-005', __( 'The award types have changed since this page was loaded, so the order was not changed. Please try again.', 'cosplay-event-attendees-manager' ) ),
			'warrior_saved'  => __( 'Profile Warrior saved.', 'cosplay-event-attendees-manager' ),
			'matrix_stale'   => CEAM_Faults::tag( 'CEAM-AWARD-015', __( 'The award types, or a member you changed, have changed since this page was loaded, so nothing was saved. Reload the award matrix, check the current awards and try again.', 'cosplay-event-attendees-manager' ) ),
			'matrix_invalid' => CEAM_Faults::tag( 'CEAM-AWARD-016', __( 'The award matrix could not be saved because the submitted rows were incomplete or not valid, so nothing was saved. Reload the award matrix and try again.', 'cosplay-event-attendees-manager' ) ),
		);
		if ( 'matrix_saved' === $key ) {
			$changed = isset( $_GET['ceam_awards_changed'] ) ? absint( $_GET['ceam_awards_changed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only notice count.
			// translators: %s: number of members whose awards or count changed.
			return sprintf( _n( 'Awards saved. %s member changed.', 'Awards saved. %s members changed.', $changed, 'cosplay-event-attendees-manager' ), number_format_i18n( $changed ) );
		}
		return isset( $messages[ $key ] ) ? $messages[ $key ] : '';
	}

	/**
	 * Redirect back to one Awards tab with a message.
	 *
	 * @param string $key   Message key.
	 * @param string $tab   Tab key.
	 * @param array  $extra Extra query arguments.
	 * @return void
	 */
	private function redirect( $key, $tab = 'matrix', $extra = array() ) {
		$args = array_merge( array( 'page' => 'ceam-awards', 'ceam_awards_tab' => $tab, 'ceam_awards_message' => $key ), $extra );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Capability + nonce + database gate for the handlers,
	 * following the catalogue tools' shape.
	 *
	 * @param string $nonce_action Nonce action to verify.
	 * @return void
	 */
	private function access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( $nonce_action );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	/**
	 * Render the Awards screen. The matrix is primary, with
	 * award types and the CSV import reachable as plain
	 * WordPress tabs on the same slug. A delete request swaps
	 * the type manager for that type's confirmation, in the
	 * Members screen's pattern.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		wp_enqueue_style( 'ceam-admin' );
		$tab   = $this->current_tab();
		$msg   = isset( $_GET['ceam_awards_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_awards_message'] ) ) : '';
		$types = self::get_types();
		if ( 'types' === $tab ) {
			CEAM_Reorder::enqueue();
			wp_enqueue_media();
		}
		$tabs = array(
			'matrix' => __( 'Award matrix', 'cosplay-event-attendees-manager' ),
			'types'  => __( 'Award types', 'cosplay-event-attendees-manager' ),
			'csv'    => __( 'CSV import', 'cosplay-event-attendees-manager' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Awards', 'cosplay-event-attendees-manager' ); ?></h1>
			<h2 class="nav-tab-wrapper">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<a class="nav-tab<?php echo $tab === $tab_key ? ' nav-tab-active' : ''; ?>"<?php echo $tab === $tab_key ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( $this->tab_url( $tab_key ) ); ?>"><?php echo esc_html( $tab_label ); ?></a>
				<?php endforeach; ?>
			</h2>
			<?php if ( $msg && $this->message( $msg ) ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $this->message( $msg ) ); ?></p></div>
			<?php endif; ?>
			<?php
			if ( 'csv' === $tab ) {
				$this->render_csv();
			} elseif ( 'types' === $tab ) {
				$delete_key = isset( $_GET['ceam_award_delete'] ) ? sanitize_key( wp_unslash( $_GET['ceam_award_delete'] ) ) : '';
				if ( '' !== $delete_key && isset( $types[ $delete_key ] ) ) {
					$this->render_delete_confirm( $delete_key, $types[ $delete_key ] );
				} else {
					$this->render_type_manager( $types );
				}
			} else {
				$this->render_matrix( $types );
			}
			?>
		</div>
		<?php
		if ( 'types' === $tab ) {
			$this->media_script();
		}
	}

	/**
	 * Current Awards tab. No tab, and any unknown tab, is the
	 * matrix, so the old Awards address opens the work Simon
	 * asked for first. A delete request belongs to types.
	 *
	 * @return string
	 */
	private function current_tab() {
		$tab = isset( $_GET['ceam_awards_tab'] ) ? sanitize_key( wp_unslash( $_GET['ceam_awards_tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which tab is showing.
		if ( isset( $_GET['ceam_award_delete'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which tab is showing.
			return 'types';
		}
		return in_array( $tab, array( 'matrix', 'types', 'csv' ), true ) ? $tab : 'matrix';
	}

	/**
	 * Awards address for one tab.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	private function tab_url( $tab ) {
		return add_query_arg( array( 'page' => 'ceam-awards', 'ceam_awards_tab' => $tab ), admin_url( 'admin.php' ) );
	}

	/**
	 * Fingerprint of everything that decides the matrix
	 * columns: manual definitions in order and Profile
	 * Warrior. Any type added, deleted, renamed, reordered,
	 * re-iconed or switched on or off since the page loaded
	 * makes a matrix save stale.
	 *
	 * @param array $types   Manual definitions.
	 * @param array $warrior Profile Warrior definition.
	 * @return string
	 */
	private static function matrix_types_fingerprint( $types, $warrior ) {
		return CEAM_Reorder::fingerprint( array( 'types' => $types, 'profile_warrior' => $warrior ) );
	}

	/**
	 * One Save all bar. The same form prints it at the top and
	 * bottom, with the unsaved field count the script updates.
	 *
	 * @return void
	 */
	private function matrix_save_bar() {
		?>
		<p class="ceam-awards-matrix-save"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save all', 'cosplay-event-attendees-manager' ); ?></button> <span><?php esc_html_e( 'Unsaved changes:', 'cosplay-event-attendees-manager' ); ?> <span data-ceam-matrix-unsaved>0</span></span></p>
		<?php
	}

	/**
	 * The award matrix (0.83.0).
	 *
	 * Every user holding the CA Member role, the same role as
	 * the Members list, in display name order on one page.
	 * Unlike that list there is no 200 member cut off and no
	 * pagination, because a page change could lose ticks.
	 * Inactive members are included and labelled. Search and
	 * the awards filter only hide rows already on the page,
	 * so filtering can never lose an unsaved change.
	 *
	 * Columns are the manual types currently awarding, Profile
	 * Warrior read only where it is on, then Worthing
	 * Carnivals Attended. Every tick box has an explicit
	 * unchecked field before it. One signed baseline field
	 * carries the stored manual awards and count each row was
	 * loaded with, and one expected row count says how many
	 * complete rows the submit must contain. With script, only
	 * changed rows are submitted, which also keeps a large
	 * matrix well inside PHP input limits. Without script
	 * every row is submitted and an incomplete submit is
	 * refused whole rather than wiping absent fields.
	 *
	 * Types are read once. WordPress primes user and meta
	 * caches for the member query, and profile completeness
	 * is read in one character count query for all members
	 * through the portal helper, with the exact same parts.
	 *
	 * @param array $types Manual definitions.
	 * @return void
	 */
	private function render_matrix( $types ) {
		$current = self::get_currently_awarding_types( $types );
		$warrior = self::get_profile_warrior();
		$members = get_users(
			array(
				'role'    => CEAM_Onboarding::MEMBER_ROLE,
				'orderby' => 'display_name',
				'order'   => 'ASC',
				'number'  => -1,
			)
		);
		?>
		<h2><?php esc_html_e( 'Award matrix', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Tick the manual awards each member holds, set Worthing Carnivals Attended, then choose Save all. Only members you changed are saved. An award type that is not currently awarding has no column here and its holders keep it. Profile Warrior is automatic and read only: it shows only while a member profile is 100% complete.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><?php esc_html_e( 'With awards means a manual award, including one that is not currently awarding, or Profile Warrior, when this page was loaded. No awards means none of those. A Worthing Carnivals Attended count on its own is not an award, so that member is under No awards. Search and filtering only hide rows on this page, so unsaved changes are kept.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php if ( ! $members ) : ?>
			<p><?php esc_html_e( 'No CA Members were found.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<?php
		$ids          = array();
		foreach ( $members as $member ) {
			$ids[] = (int) $member->ID;
		}
		$completeness = 'yes' === $warrior['currently_awarding'] ? CEAM_Member_Portal::get_profile_completeness_for_users( $ids ) : array();
		$rows         = array();
		$baseline     = array( 'members' => array() );
		foreach ( $members as $member ) {
			$user_id    = (int) $member->ID;
			$held       = self::get_member_award_keys( $user_id );
			$carnivals  = self::get_carnivals_attended( $user_id );
			$has_warrior = isset( $completeness[ $user_id ] ) && self::has_profile_warrior( $user_id, $completeness[ $user_id ] );
			$rows[]     = array(
				'user'        => $member,
				'held'        => $held,
				'carnivals'   => $carnivals,
				'warrior'     => $has_warrior,
				'has_awards'  => ! empty( $held ) || $has_warrior,
				'is_inactive' => CEAM_Members::is_member_inactive( $user_id ),
			);
			$baseline['members'][ $user_id ] = array( 'awards' => $held, 'carnivals' => $carnivals );
		}
		$baseline_json = (string) wp_json_encode( $baseline );
		$types_fingerprint = self::matrix_types_fingerprint( $types, $warrior );
		?>
		<div class="ceam-awards-matrix-controls">
			<p><label for="ceam-awards-matrix-search"><?php esc_html_e( 'Search name or username', 'cosplay-event-attendees-manager' ); ?></label> <input id="ceam-awards-matrix-search" type="search" autocomplete="off"></p>
			<p><label for="ceam-awards-matrix-filter"><?php esc_html_e( 'Show', 'cosplay-event-attendees-manager' ); ?></label> <select id="ceam-awards-matrix-filter"><option value="all"><?php esc_html_e( 'All members', 'cosplay-event-attendees-manager' ); ?></option><option value="with"><?php esc_html_e( 'With awards', 'cosplay-event-attendees-manager' ); ?></option><option value="no"><?php esc_html_e( 'No awards', 'cosplay-event-attendees-manager' ); ?></option></select></p>
			<p aria-live="polite"><?php esc_html_e( 'Showing', 'cosplay-event-attendees-manager' ); ?> <span id="ceam-awards-matrix-showing"><?php echo esc_html( number_format_i18n( count( $rows ) ) ); ?></span> <?php
				// translators: %s: number of CA Members in the matrix.
				echo esc_html( sprintf( __( 'of %s members.', 'cosplay-event-attendees-manager' ), number_format_i18n( count( $rows ) ) ) );
			?></p>
		</div>
		<noscript><p><?php esc_html_e( 'Search, filtering, changed highlighting, the unsaved count and the unsaved warning need JavaScript. Every member is shown below and Save all still works.', 'cosplay-event-attendees-manager' ); ?></p></noscript>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-ceam-awards-matrix="1">
			<input type="hidden" name="action" value="ceam_awards_save_matrix">
			<?php wp_nonce_field( 'ceam_awards_save_matrix' ); ?>
			<input type="hidden" name="ceam_matrix_types_fingerprint" value="<?php echo esc_attr( $types_fingerprint ); ?>">
			<input type="hidden" name="ceam_matrix_baseline" value="<?php echo esc_attr( $baseline_json ); ?>">
			<input type="hidden" name="ceam_matrix_baseline_token" value="<?php echo esc_attr( wp_hash( $types_fingerprint . '|' . $baseline_json ) ); ?>">
			<input type="hidden" id="ceam-matrix-expected-rows" name="ceam_matrix_expected_rows" value="<?php echo esc_attr( count( $rows ) ); ?>">
			<?php $this->matrix_save_bar(); ?>
			<div class="ceam-awards-matrix-scroll" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Award matrix table', 'cosplay-event-attendees-manager' ); ?>">
			<table class="widefat striped ceam-awards-matrix">
				<thead><tr>
					<th scope="col" class="ceam-awards-matrix-member"><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th>
					<?php foreach ( $current as $key => $type ) : ?>
						<th scope="col"><?php $icon = ! empty( $type['icon_id'] ) ? wp_get_attachment_image( $type['icon_id'], array( 32, 32 ), false, array( 'class' => 'ceam-awards-matrix-icon', 'alt' => '' ) ) : ''; echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attachment image HTML from WordPress. ?><span><?php echo esc_html( $type['label'] ); ?></span></th>
					<?php endforeach; ?>
					<?php if ( 'yes' === $warrior['currently_awarding'] ) : ?>
						<th scope="col"><?php $icon = ! empty( $warrior['icon_id'] ) ? wp_get_attachment_image( $warrior['icon_id'], array( 32, 32 ), false, array( 'class' => 'ceam-awards-matrix-icon', 'alt' => '' ) ) : ''; echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attachment image HTML from WordPress. ?><span><?php echo esc_html( $warrior['label'] ); ?></span><br><small><?php esc_html_e( 'Automatic', 'cosplay-event-attendees-manager' ); ?></small></th>
					<?php endif; ?>
					<th scope="col"><?php esc_html_e( 'Worthing Carnivals Attended', 'cosplay-event-attendees-manager' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php $user_id = (int) $row['user']->ID; ?>
					<tr data-ceam-matrix-row="1" data-ceam-search="<?php echo esc_attr( $row['user']->display_name . ' ' . $row['user']->user_login ); ?>" data-ceam-has-awards="<?php echo $row['has_awards'] ? '1' : '0'; ?>">
						<th scope="row" class="ceam-awards-matrix-member"><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members&member_id=' . $user_id ) ); ?>"><strong><?php echo esc_html( $row['user']->display_name ); ?></strong></a><br><small><?php echo esc_html( $row['user']->user_login ); ?><?php if ( $row['is_inactive'] ) : ?>, <?php esc_html_e( 'Inactive', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></small></th>
						<?php foreach ( $current as $key => $type ) : ?>
							<td class="ceam-awards-matrix-tick"><input type="hidden" name="ceam_matrix_rows[<?php echo esc_attr( $user_id ); ?>][awards][<?php echo esc_attr( $key ); ?>]" value="0"><input id="ceam-matrix-<?php echo esc_attr( $user_id . '-' . $key ); ?>" data-ceam-matrix-field="1" type="checkbox" name="ceam_matrix_rows[<?php echo esc_attr( $user_id ); ?>][awards][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( in_array( $key, $row['held'], true ) ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: 1: award name, 2: member name. */ __( '%1$s for %2$s', 'cosplay-event-attendees-manager' ), $type['label'], $row['user']->display_name ) ); ?>"></td>
						<?php endforeach; ?>
						<?php if ( 'yes' === $warrior['currently_awarding'] ) : ?>
							<td class="ceam-awards-matrix-warrior"><?php echo esc_html( $row['warrior'] ? __( 'Yes', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ) ); ?><span class="screen-reader-text"> <?php echo esc_html( sprintf( /* translators: 1: award name, 2: member name. */ __( '%1$s for %2$s', 'cosplay-event-attendees-manager' ), $warrior['label'], $row['user']->display_name ) ); ?></span></td>
						<?php endif; ?>
						<td><input id="ceam-matrix-<?php echo esc_attr( $user_id ); ?>-carnivals" data-ceam-matrix-field="1" type="number" min="0" step="1" required name="ceam_matrix_rows[<?php echo esc_attr( $user_id ); ?>][carnivals]" value="<?php echo esc_attr( $row['carnivals'] ); ?>" class="small-text" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: Worthing Carnivals Attended, 2: member name. */ __( '%1$s for %2$s', 'cosplay-event-attendees-manager' ), __( 'Worthing Carnivals Attended', 'cosplay-event-attendees-manager' ), $row['user']->display_name ) ); ?>"><input type="hidden" name="ceam_matrix_rows[<?php echo esc_attr( $user_id ); ?>][complete]" value="1"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<?php $this->matrix_save_bar(); ?>
		</form>
		<?php
	}

	/**
	 * The CSV import tab, unchanged in what it sets.
	 *
	 * Currently awarding removes tick boxes, not this
	 * deliberate import. Where Founding Member or Long
	 * Service is not currently awarding, a matched CSV row
	 * still sets it exactly as before, and the copy says so
	 * before a file is chosen.
	 *
	 * @return void
	 */
	private function render_csv() {
		?>
		<h2><?php esc_html_e( 'Import awards from a CSV', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'CSV headers: Name, Email, Founding, Long Service, Carnivals. Each row is matched to a member account first by email address, then by name. A matched row sets that member\'s Founding Member and Long Service awards from the row (Y or 1 means they hold it; anything else, including blank, means they do not), and sets their Worthing Carnivals Attended count when the Carnivals cell holds a number - a blank Carnivals cell leaves the count unchanged. The import covers those two award types only; awards of any other type a member holds are untouched.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><?php esc_html_e( 'Currently awarding does not stop this import. If Founding Member or Long Service is not currently awarding, it has no tick box in the matrix or on a member record, but a matched CSV row still sets it as above. Profile Warrior is automatic and is never imported.', 'cosplay-event-attendees-manager' ); ?></p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_awards_import_csv">
			<?php wp_nonce_field( 'ceam_awards_import_csv' ); ?>
			<p><label for="ceam-awards-csv"><?php esc_html_e( 'Awards CSV file', 'cosplay-event-attendees-manager' ); ?></label> <input id="ceam-awards-csv" type="file" name="ceam_awards_csv" accept=".csv,text/csv" required></p>
			<?php submit_button( __( 'Import CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php $report = get_option( self::REPORT_OPTION ); if ( $report ) : ?>
			<div class="notice notice-info inline"><p><?php echo nl2br( esc_html( $report ) ); ?></p></div>
		<?php endif; ?>
		<?php
	}

	/**
	 * The fixed Profile Warrior block on Award types.
	 *
	 * It is not in the reorder list and has no name box or
	 * delete button. Simon can select, change or remove its
	 * Media Library icon with the same picker as a manual
	 * type, and switch the automatic award on or off. It
	 * always shows after the manual awards.
	 *
	 * @return void
	 */
	private function render_profile_warrior_type() {
		$warrior = self::get_profile_warrior();
		?>
		<h2><?php esc_html_e( 'Automatic award', 'cosplay-event-attendees-manager' ); ?></h2>
		<div class="ceam-award-type-block">
			<h3><?php echo esc_html( $warrior['label'] ); ?></h3>
			<p><?php esc_html_e( 'Profile Warrior is automatic. It shows only while a CA Member profile is 100% complete, disappears below 100%, and cannot be ticked, renamed or deleted. It shows after the manual awards. Switching it off hides it everywhere; switching it back on shows it again for every profile then at 100%.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_awards_save_profile_warrior">
				<?php wp_nonce_field( 'ceam_awards_save_profile_warrior' ); ?>
				<table class="form-table">
					<tr><th scope="row"><?php esc_html_e( 'Name', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( $warrior['label'] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Icon', 'cosplay-event-attendees-manager' ); ?></th><td><?php $this->icon_field( $warrior['icon_id'] ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Currently awarding', 'cosplay-event-attendees-manager' ); ?></th><td><input type="hidden" name="ceam_award_currently_awarding" value="no"><label for="ceam_profile_warrior_currently"><input id="ceam_profile_warrior_currently" name="ceam_award_currently_awarding" type="checkbox" value="yes" <?php checked( 'yes' === $warrior['currently_awarding'] ); ?>> <?php esc_html_e( 'Currently awarding', 'cosplay-event-attendees-manager' ); ?></label></td></tr>
				</table>
				<p><?php submit_button( __( 'Save Profile Warrior', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?></p>
			</form>
		</div>
		<?php
	}

	/**
	 * The award type manager: one edit block per type, then the
	 * add form.
	 *
	 * The existing types are the direct items of one shared
	 * reorder list, identified by their stable award keys. Each
	 * block carries the shared reorder controls (whose position
	 * form is its own form) above that type's edit form, so the
	 * two forms are siblings and never nested. The context
	 * fingerprint is of the current ordered keys, so a page left
	 * open while the types change is refused rather than
	 * overwriting the newer list.
	 *
	 * @param array $types Award type definitions.
	 * @return void
	 */
	private function render_type_manager( $types ) {
		$context = array( 'fingerprint' => CEAM_Reorder::fingerprint( array_keys( $types ) ) );
		?>
		<p><?php esc_html_e( 'Manual award types are shown on a member\'s profile with their icon, and are given to members in the award matrix or on their record on the Members screen. Renaming a type changes only its label - members keep the award. Untick Currently awarding to keep a type, its icon, its order and its holders, but remove its tick box from the matrix and member records. Existing holders still show it.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php $this->render_profile_warrior_type(); ?>
		<h2><?php esc_html_e( 'Award types', 'cosplay-event-attendees-manager' ); ?></h2>
		<?php if ( ! $types ) : ?>
			<p><?php esc_html_e( 'No award types are defined. Add the first one below.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Drag a type by its handle, or enter its position and choose Move, to change the order awards are shown in.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php echo CEAM_Reorder::status( 'ceam-awards-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status line HTML built with escaped values in CEAM_Reorder. ?>
			<div class="ceam-reorder-list"<?php echo CEAM_Reorder::list_attributes( 'ceam_awards_reorder_types', 'ceam_awards_reorder_types', $context, 'ceam-awards-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped in CEAM_Reorder. ?>>
			<?php $position = 0; ?>
			<?php foreach ( $types as $key => $type ) : ?>
				<?php ++$position; ?>
				<div class="ceam-reorder-item ceam-award-type-block" data-ceam-reorder-id="<?php echo esc_attr( $key ); ?>">
				<h3><?php echo esc_html( $type['label'] ); ?></h3>
				<?php
				echo CEAM_Reorder::controls( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls HTML built with escaped values in CEAM_Reorder.
					array(
						'post_action'  => 'ceam_awards_move_type',
						'nonce_action' => 'ceam_awards_reorder_types',
						'item'         => $key,
						'position'     => $position,
						'count'        => count( $types ),
						'label'        => $type['label'],
						'context'      => $context,
					)
				);
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ceam_awards_save_type">
					<input type="hidden" name="ceam_award_key" value="<?php echo esc_attr( $key ); ?>">
					<?php wp_nonce_field( 'ceam_awards_save_type' ); ?>
					<table class="form-table">
						<tr><th scope="row"><label for="ceam_award_label_<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Name', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_award_label_<?php echo esc_attr( $key ); ?>" name="ceam_award_label" type="text" value="<?php echo esc_attr( $type['label'] ); ?>" maxlength="100" class="regular-text"></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Icon', 'cosplay-event-attendees-manager' ); ?></th><td><?php $this->icon_field( $type['icon_id'] ); ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Currently awarding', 'cosplay-event-attendees-manager' ); ?></th><td><input type="hidden" name="ceam_award_currently_awarding" value="no"><label for="ceam_award_currently_<?php echo esc_attr( $key ); ?>"><input id="ceam_award_currently_<?php echo esc_attr( $key ); ?>" name="ceam_award_currently_awarding" type="checkbox" value="yes" <?php checked( 'yes' === $type['currently_awarding'] ); ?>> <?php esc_html_e( 'Currently awarding', 'cosplay-event-attendees-manager' ); ?></label><p><small><?php esc_html_e( 'Unticked keeps this type and everyone who holds it, but it cannot be ticked in the matrix or on a member record.', 'cosplay-event-attendees-manager' ); ?></small></p></td></tr>
					</table>
					<p><?php submit_button( __( 'Save award type', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?> <a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-awards', 'ceam_awards_tab' => 'types', 'ceam_award_delete' => $key ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Delete award type', 'cosplay-event-attendees-manager' ); ?></a></p>
				</form>
				</div>
			<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Add an award type', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'A new award type starts currently awarding.', 'cosplay-event-attendees-manager' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_awards_save_type">
			<?php wp_nonce_field( 'ceam_awards_save_type' ); ?>
			<table class="form-table">
				<tr><th scope="row"><label for="ceam_award_new_label"><?php esc_html_e( 'Name', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_award_new_label" name="ceam_award_label" type="text" value="" maxlength="100" class="regular-text"></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Icon', 'cosplay-event-attendees-manager' ); ?></th><td><?php $this->icon_field( 0 ); ?></td></tr>
			</table>
			<p><?php submit_button( __( 'Add award type', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?></p>
		</form>
		<?php
	}

	/**
	 * The delete confirmation for one award type.
	 *
	 * Deleting a type removes it from every member who holds it,
	 * and the copy says so before the administrator commits -
	 * the Members screen's confirmation pattern, one screen
	 * state rather than a JavaScript confirm.
	 *
	 * @param string $key  Award type key.
	 * @param array  $type Award type definition.
	 * @return void
	 */
	private function render_delete_confirm( $key, $type ) {
		$holders = self::count_holders( $key );
		?>
		<h2><?php esc_html_e( 'Delete this award type', 'cosplay-event-attendees-manager' ); ?></h2>
		<div class="notice notice-error inline"><p><?php
			// translators: %s: award type label.
			echo esc_html( CEAM_Faults::tag( 'CEAM-AWARD-012', sprintf( __( 'Deleting the %s award type cannot be undone.', 'cosplay-event-attendees-manager' ), $type['label'] ) ) );
		?></p></div>
		<ul>
			<li><?php
				// translators: %s: number of members holding the award.
				echo esc_html( sprintf( _n( 'It will be removed from the %s member who holds it.', 'It will be removed from the %s members who hold it.', $holders, 'cosplay-event-attendees-manager' ), number_format_i18n( $holders ) ) );
			?></li>
			<li><?php esc_html_e( 'Members\' Worthing Carnivals Attended counts are not affected.', 'cosplay-event-attendees-manager' ); ?></li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_awards_delete_type">
			<input type="hidden" name="ceam_award_key" value="<?php echo esc_attr( $key ); ?>">
			<?php wp_nonce_field( 'ceam_awards_delete_type_' . $key ); ?>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Yes, delete this award type', 'cosplay-event-attendees-manager' ); ?></button> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-awards&ceam_awards_tab=types' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a></p>
		</form>
		<?php
	}

	/**
	 * One icon picker field: preview, hidden attachment ID, and
	 * Select / Remove buttons driven by the media script below.
	 * The field shape mirrors the character proposals' image
	 * field, with awards class names.
	 *
	 * @param int $icon_id Current icon attachment ID, or 0.
	 * @return void
	 */
	private function icon_field( $icon_id ) {
		?>
		<div class="ceam-award-icon-field">
			<span class="ceam-award-icon-preview"><?php if ( $icon_id ) : ?><?php echo wp_get_attachment_image( $icon_id, array( 60, 60 ) ); ?><?php endif; ?></span>
			<input type="hidden" class="ceam-award-icon-id" name="ceam_award_icon_id" value="<?php echo esc_attr( $icon_id ); ?>">
			<button type="button" class="button ceam-award-icon-select"><?php esc_html_e( 'Select image', 'cosplay-event-attendees-manager' ); ?></button>
			<button type="button" class="button ceam-award-icon-remove"><?php esc_html_e( 'Remove', 'cosplay-event-attendees-manager' ); ?></button>
			<p><small><?php esc_html_e( 'Optional. On member profiles the icon is shown on its own, with the award name as its tooltip; a type with no icon shows its name as text.', 'cosplay-event-attendees-manager' ); ?></small></p>
		</div>
		<?php
	}

	/**
	 * The media-library picker script for the icon fields: one
	 * wp.media frame per click, aimed at the field the button
	 * belongs to - the character proposals' pattern.
	 *
	 * @return void
	 */
	private function media_script() {
		echo '<script>document.addEventListener("click",function(e){var btn=e.target.closest(".ceam-award-icon-select");if(btn){e.preventDefault();if(typeof wp==="undefined"||!wp.media)return;var field=btn.closest(".ceam-award-icon-field");var frame=wp.media({title:' . wp_json_encode( __( 'Select an award icon', 'cosplay-event-attendees-manager' ) ) . ',button:{text:' . wp_json_encode( __( 'Use this image', 'cosplay-event-attendees-manager' ) ) . '},library:{type:"image"},multiple:false});frame.on("select",function(){var att=frame.state().get("selection").first().toJSON();field.querySelector(".ceam-award-icon-id").value=att.id;var url=(att.sizes&&att.sizes.thumbnail)?att.sizes.thumbnail.url:att.url;var preview=field.querySelector(".ceam-award-icon-preview");preview.innerHTML="";var img=document.createElement("img");img.src=url;img.alt="";img.style.maxWidth="60px";img.style.height="auto";preview.appendChild(img);});frame.open();return;}var removeBtn=e.target.closest(".ceam-award-icon-remove");if(removeBtn){e.preventDefault();var rField=removeBtn.closest(".ceam-award-icon-field");rField.querySelector(".ceam-award-icon-id").value="0";rField.querySelector(".ceam-award-icon-preview").innerHTML="";}});</script>';
	}

	// ---------------------------------------------------------------
	// Matrix and type handlers
	// ---------------------------------------------------------------

	/**
	 * Check and apply one matrix submit, all or nothing.
	 *
	 * The handler has already checked manage_options, the
	 * nonce and the database. This method checks the data:
	 *
	 * - The types fingerprint must be current, and the
	 *   baseline must carry its WordPress hash token.
	 * - The expected number of complete rows must arrive.
	 *   Every row must be a member from the baseline, carry
	 *   exactly the currently awarding keys with an explicit
	 *   0 or 1 each, a whole carnival count and its complete
	 *   marker. An absent field is invalid, never an untick.
	 * - A row is changed only where it differs from its own
	 *   baseline. An unchanged member is not written and does
	 *   not make the save stale, whatever changed elsewhere.
	 * - Before any write, every changed member must still be
	 *   a CA Member with exactly the stored manual awards and
	 *   count they were loaded with. One stale member refuses
	 *   the whole save.
	 *
	 * Awards not currently awarding are preserved from the
	 * baseline, which the stale check has just proved is the
	 * stored state. Deleted or unknown keys were never in the
	 * baseline and are dropped only where that member's
	 * manual awards really change. Profile Warrior is not a
	 * submitted field and cannot be stored here.
	 *
	 * @param array $post Unslashed submitted fields.
	 * @return array status (saved, stale or invalid) and changed.
	 */
	private function process_matrix_submission( $post ) {
		$invalid = array( 'status' => 'invalid', 'changed' => 0 );
		$stale   = array( 'status' => 'stale', 'changed' => 0 );
		$types   = self::get_types();
		$warrior = self::get_profile_warrior();
		$current = array_keys( self::get_currently_awarding_types( $types ) );

		$fingerprint = isset( $post['ceam_matrix_types_fingerprint'] ) ? $post['ceam_matrix_types_fingerprint'] : null;
		if ( ! is_string( $fingerprint ) || '' === $fingerprint ) {
			return $invalid;
		}
		if ( ! hash_equals( self::matrix_types_fingerprint( $types, $warrior ), $fingerprint ) ) {
			return $stale;
		}
		$baseline_json = isset( $post['ceam_matrix_baseline'] ) ? $post['ceam_matrix_baseline'] : null;
		$token         = isset( $post['ceam_matrix_baseline_token'] ) ? $post['ceam_matrix_baseline_token'] : null;
		if ( ! is_string( $baseline_json ) || ! is_string( $token ) || ! hash_equals( wp_hash( $fingerprint . '|' . $baseline_json ), $token ) ) {
			return $invalid;
		}
		$baseline = json_decode( $baseline_json, true );
		if ( ! is_array( $baseline ) || array( 'members' ) !== array_keys( $baseline ) || ! is_array( $baseline['members'] ) ) {
			return $invalid;
		}
		foreach ( $baseline['members'] as $user_id => $member ) {
			if ( ! is_int( $user_id ) || $user_id < 1 || ! is_array( $member ) || ! isset( $member['awards'], $member['carnivals'] ) || 2 !== count( $member ) || ! is_array( $member['awards'] ) || ! is_int( $member['carnivals'] ) || $member['carnivals'] < 0 ) {
				return $invalid;
			}
			foreach ( $member['awards'] as $key ) {
				if ( ! is_string( $key ) || ! isset( $types[ $key ] ) ) {
					return $invalid;
				}
			}
			if ( count( $member['awards'] ) !== count( array_unique( $member['awards'] ) ) ) {
				return $invalid;
			}
		}

		$expected = isset( $post['ceam_matrix_expected_rows'] ) ? $post['ceam_matrix_expected_rows'] : null;
		if ( ! is_string( $expected ) || ! preg_match( '/^(0|[1-9][0-9]*)$/', $expected ) ) {
			return $invalid;
		}
		$expected = (int) $expected;
		$rows     = isset( $post['ceam_matrix_rows'] ) ? $post['ceam_matrix_rows'] : array();
		if ( ! is_array( $rows ) || count( $rows ) !== $expected || $expected > count( $baseline['members'] ) ) {
			return $invalid;
		}

		$changes = array();
		foreach ( $rows as $user_id => $row ) {
			if ( ! is_int( $user_id ) || ! isset( $baseline['members'][ $user_id ] ) || ! is_array( $row ) ) {
				return $invalid;
			}
			$row_keys = array_keys( $row );
			sort( $row_keys );
			$wanted = $current ? array( 'awards', 'carnivals', 'complete' ) : array( 'carnivals', 'complete' );
			if ( $wanted !== $row_keys || '1' !== $row['complete'] || ! is_string( $row['carnivals'] ) || ! preg_match( '/^[0-9]{1,6}$/', $row['carnivals'] ) ) {
				return $invalid;
			}
			$submitted = array();
			if ( $current ) {
				if ( ! is_array( $row['awards'] ) ) {
					return $invalid;
				}
				$award_keys = array_keys( $row['awards'] );
				$wanted_keys = $current;
				sort( $award_keys );
				sort( $wanted_keys );
				if ( $wanted_keys !== $award_keys ) {
					return $invalid;
				}
				foreach ( $current as $key ) {
					if ( '0' !== $row['awards'][ $key ] && '1' !== $row['awards'][ $key ] ) {
						return $invalid;
					}
					if ( '1' === $row['awards'][ $key ] ) {
						$submitted[] = $key;
					}
				}
			}
			$loaded      = $baseline['members'][ $user_id ];
			$loaded_on   = array_values( array_intersect( $loaded['awards'], $current ) );
			$carnivals   = (int) $row['carnivals'];
			if ( $submitted === $loaded_on && $carnivals === $loaded['carnivals'] ) {
				continue;
			}
			$changes[ $user_id ] = array(
				'loaded'          => $loaded,
				'loaded_on'       => $loaded_on,
				'submitted'       => $submitted,
				'carnivals'       => $carnivals,
				'awards_changed'  => $submitted !== $loaded_on,
				'count_changed'   => $carnivals !== $loaded['carnivals'],
			);
		}

		foreach ( $changes as $user_id => $change ) {
			$user = get_userdata( $user_id );
			if ( ! $user || ! in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true ) ) {
				return $stale;
			}
			if ( self::get_member_award_keys( $user_id ) !== $change['loaded']['awards'] || self::get_carnivals_attended( $user_id ) !== $change['loaded']['carnivals'] ) {
				return $stale;
			}
		}

		foreach ( $changes as $user_id => $change ) {
			if ( $change['awards_changed'] ) {
				$preserved = array_values( array_diff( $change['loaded']['awards'], $current ) );
				self::set_member_awards( $user_id, array_merge( $preserved, $change['submitted'] ) );
			}
			if ( $change['count_changed'] ) {
				update_user_meta( $user_id, self::CARNIVALS_META, $change['carnivals'] );
			}
		}
		return array( 'status' => 'saved', 'changed' => count( $changes ) );
	}

	/**
	 * Save the award matrix.
	 *
	 * @return void
	 */
	public function handle_save_matrix() {
		$this->access( 'ceam_awards_save_matrix' );
		$result = $this->process_matrix_submission( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is strictly checked in process_matrix_submission().
		if ( 'saved' === $result['status'] ) {
			$this->redirect( 'matrix_saved', 'matrix', array( 'ceam_awards_changed' => $result['changed'] ) );
		}
		$this->redirect( 'stale' === $result['status'] ? 'matrix_stale' : 'matrix_invalid', 'matrix' );
	}

	/**
	 * Save Profile Warrior's icon and on or off state.
	 *
	 * There is no name or delete route. An absent or invalid
	 * currently awarding field preserves the stored state, so
	 * a form left open over an update cannot switch it off.
	 *
	 * @param int         $icon_id   Media Library image ID, or 0.
	 * @param string|null $currently yes, no, or null to preserve.
	 * @return void
	 */
	private function apply_profile_warrior_save( $icon_id, $currently ) {
		$warrior = self::get_profile_warrior();
		update_option(
			self::PROFILE_WARRIOR_OPTION,
			array(
				'icon_id'            => absint( $icon_id ),
				'currently_awarding' => in_array( $currently, array( 'yes', 'no' ), true ) ? $currently : $warrior['currently_awarding'],
			)
		);
	}

	/**
	 * Profile Warrior form handler.
	 *
	 * @return void
	 */
	public function handle_save_profile_warrior() {
		$this->access( 'ceam_awards_save_profile_warrior' );
		$icon_id = isset( $_POST['ceam_award_icon_id'] ) ? absint( $_POST['ceam_award_icon_id'] ) : 0;
		if ( $icon_id && ! wp_attachment_is_image( $icon_id ) ) {
			$icon_id = 0;
		}
		$currently = isset( $_POST['ceam_award_currently_awarding'] ) && is_scalar( $_POST['ceam_award_currently_awarding'] ) ? sanitize_key( wp_unslash( $_POST['ceam_award_currently_awarding'] ) ) : null;
		$this->apply_profile_warrior_save( $icon_id, in_array( $currently, array( 'yes', 'no' ), true ) ? $currently : null );
		$this->redirect( 'warrior_saved', 'types' );
	}

	/**
	 * Add an award type, or save an existing type's label,
	 * icon and currently awarding state.
	 *
	 * A new type's key is generated from its label (sanitised,
	 * underscores, made unique with a numeric suffix) and it
	 * always starts currently awarding. The reserved Profile
	 * Warrior key can never be taken. Renaming never changes
	 * a key, so members' stored awards and the CSV import's
	 * seeded-type matching are unaffected by renames. An
	 * absent or invalid currently awarding field preserves
	 * an existing type's state.
	 *
	 * @param string      $key       Existing key, or '' to add.
	 * @param string      $label     Award name.
	 * @param int         $icon_id   Media Library image ID, or 0.
	 * @param string|null $currently yes, no, or null to preserve.
	 * @return string Message key.
	 */
	private function apply_type_save( $key, $label, $icon_id, $currently ) {
		if ( '' === $label ) {
			return 'type_invalid';
		}
		$types = self::get_types();
		if ( '' === $key ) {
			$base = str_replace( '-', '_', sanitize_key( $label ) );
			if ( '' === $base ) {
				$base = 'award';
			}
			$key    = $base;
			$suffix = 2;
			while ( isset( $types[ $key ] ) || self::PROFILE_WARRIOR_KEY === $key ) {
				$key = $base . '_' . $suffix;
				++$suffix;
			}
			$types[ $key ] = array( 'label' => $label, 'icon_id' => $icon_id, 'currently_awarding' => 'yes' );
			update_option( self::TYPES_OPTION, $types );
			return 'type_added';
		}
		if ( ! isset( $types[ $key ] ) ) {
			return 'type_not_found';
		}
		$types[ $key ] = array(
			'label'              => $label,
			'icon_id'            => $icon_id,
			'currently_awarding' => in_array( $currently, array( 'yes', 'no' ), true ) ? $currently : $types[ $key ]['currently_awarding'],
		);
		update_option( self::TYPES_OPTION, $types );
		return 'type_saved';
	}

	/**
	 * Award type form handler. No key in the post means add.
	 *
	 * @return void
	 */
	public function handle_save_type() {
		$this->access( 'ceam_awards_save_type' );
		$key     = isset( $_POST['ceam_award_key'] ) ? sanitize_key( wp_unslash( $_POST['ceam_award_key'] ) ) : '';
		$label   = isset( $_POST['ceam_award_label'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_award_label'] ) ) : '';
		$icon_id = isset( $_POST['ceam_award_icon_id'] ) ? absint( $_POST['ceam_award_icon_id'] ) : 0;
		if ( $icon_id && ! wp_attachment_is_image( $icon_id ) ) {
			$icon_id = 0;
		}
		$currently = isset( $_POST['ceam_award_currently_awarding'] ) && is_scalar( $_POST['ceam_award_currently_awarding'] ) ? sanitize_key( wp_unslash( $_POST['ceam_award_currently_awarding'] ) ) : null;
		$this->redirect( $this->apply_type_save( $key, $label, $icon_id, in_array( $currently, array( 'yes', 'no' ), true ) ? $currently : null ), 'types' );
	}

	/**
	 * Delete an award type and remove it from every member who
	 * holds it. Carnival counts and other award types are
	 * untouched.
	 *
	 * @return void
	 */
	public function handle_delete_type() {
		$key = isset( $_POST['ceam_award_key'] ) ? sanitize_key( wp_unslash( $_POST['ceam_award_key'] ) ) : '';
		$this->access( 'ceam_awards_delete_type_' . $key );
		$this->redirect( $this->apply_delete_type( $key ), 'types' );
	}

	/**
	 * Delete one manual type. Profile Warrior is not a manual
	 * type, so its reserved key is simply not found here.
	 *
	 * @param string $key Manual type key.
	 * @return string Message key.
	 */
	private function apply_delete_type( $key ) {
		$types = self::get_types();
		if ( ! isset( $types[ $key ] ) ) {
			return 'type_not_found';
		}
		unset( $types[ $key ] );
		update_option( self::TYPES_OPTION, $types );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", self::AWARDS_META ) );
		foreach ( (array) $rows as $row ) {
			$held = maybe_unserialize( $row->meta_value );
			if ( is_array( $held ) && in_array( $key, $held, true ) ) {
				update_user_meta( (int) $row->user_id, self::AWARDS_META, array_values( array_diff( $held, array( $key ) ) ) );
			}
		}
		return 'type_deleted';
	}

	/**
	 * Whether a reorder request was made from a stale page: its
	 * context fingerprint no longer matches the current ordered
	 * award keys (a type added, deleted or reordered since the
	 * page was loaded).
	 *
	 * @param array $types Current award type definitions.
	 * @return bool
	 */
	private function reorder_is_stale( $types ) {
		$context = CEAM_Reorder::context();
		$posted  = isset( $context['fingerprint'] ) ? $context['fingerprint'] : '';
		return ! hash_equals( CEAM_Reorder::fingerprint( array_keys( $types ) ), $posted );
	}

	/**
	 * Store the definitions rebuilt in a final key order.
	 *
	 * The caller has already checked that the keys are exactly
	 * the current set. Only the definition order in the option
	 * changes: keys, labels, icons and members' stored award
	 * keys are untouched.
	 *
	 * @param array $types        Current award type definitions.
	 * @param array $ordered_keys Award keys in final order.
	 * @return void
	 */
	private function save_type_order( $types, $ordered_keys ) {
		$reordered = array();
		foreach ( $ordered_keys as $key ) {
			$reordered[ $key ] = $types[ $key ];
		}
		update_option( self::TYPES_OPTION, $reordered );
	}

	/**
	 * Save a drag reorder of the award types (AJAX).
	 *
	 * The shared gate checks manage_options, the nonce and the
	 * database version. A stale fingerprint is refused, and the
	 * posted order must be exactly the current award keys: same
	 * count, no duplicates, nothing missing and nothing extra.
	 * Success returns the new fingerprint, which the shared
	 * script stores before renumbering the position boxes, so a
	 * second drag from the same page is not stale.
	 *
	 * @return void
	 */
	public function handle_reorder_types_ajax() {
		CEAM_Reorder::ajax_access( 'ceam_awards_reorder_types' );
		$types = self::get_types();
		if ( $this->reorder_is_stale( $types ) ) {
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-AWARD-005', __( 'The award types have changed since this page was loaded, so the order was not changed. Reload the page and try again.', 'cosplay-event-attendees-manager' ) ), 409 );
		}
		$ordered_keys = CEAM_Reorder::valid_order( CEAM_Reorder::posted_order(), array_keys( $types ) );
		if ( null === $ordered_keys ) {
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-AWARD-006', __( 'The award type order does not match the current award types, so the order was not changed. Reload the page and try again.', 'cosplay-event-attendees-manager' ) ), 400 );
		}
		$this->save_type_order( $types, $ordered_keys );
		CEAM_Reorder::ajax_success( CEAM_Reorder::fingerprint( $ordered_keys ) );
	}

	/**
	 * Move one award type to an actual position (the
	 * no-JavaScript, keyboard and phone route).
	 *
	 * Same gate and stale check as the drag save. The shared
	 * move removes and inserts the type, clamping the position
	 * to the list, so everything between shifts; a key that is
	 * not in the current types is refused as stale.
	 *
	 * @return void
	 */
	public function handle_move_type() {
		$this->access( 'ceam_awards_reorder_types' );
		$types = self::get_types();
		if ( $this->reorder_is_stale( $types ) ) {
			$this->redirect( 'order_stale', 'types' );
		}
		$ordered_keys = CEAM_Reorder::move( array_keys( $types ), CEAM_Reorder::posted_item(), CEAM_Reorder::posted_position() );
		if ( null === $ordered_keys ) {
			$this->redirect( 'order_stale', 'types' );
		}
		$this->save_type_order( $types, $ordered_keys );
		$this->redirect( 'order_saved', 'types' );
	}

	// ---------------------------------------------------------------
	// CSV import
	// ---------------------------------------------------------------

	/**
	 * Normalise a person's name for matching: lowercase, every
	 * run of non-letter/non-number characters to one space,
	 * trimmed. The same normalisation the historical import
	 * matches names with (CEAM_Archive::normalise_name()).
	 *
	 * @param string $name Name as written.
	 * @return string
	 */
	private static function normalise_name( $name ) {
		$name = strtolower( (string) $name );
		$name = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name );
		$name = preg_replace( '/\s+/', ' ', (string) $name );
		return trim( (string) $name );
	}

	/**
	 * Whether a CSV flag cell marks the award as held: Y or 1
	 * (the owner's scheme), with yes / true accepted too. Anything
	 * else, including blank, means not held.
	 *
	 * @param string $cell Cell text.
	 * @return bool
	 */
	private static function flag_marked( $cell ) {
		return in_array( strtolower( trim( (string) $cell ) ), array( 'y', 'yes', '1', 'true' ), true );
	}

	/**
	 * Import one awards CSV.
	 *
	 * Follows the historical import's shape: capability + nonce +
	 * database check, header validation, the 5 MB and 10,000-row
	 * ceilings, and a stored plain-text report. Matching is by
	 * account email first, then by normalised display name; a
	 * name shared by more than one account matches nobody and is
	 * reported, never guessed. Matched rows SET the member's two
	 * seeded-type awards from the row's flags (matched by type
	 * key, so admin renames do not matter, and a seeded type the
	 * admin has deleted is simply not set) and set the carnival
	 * count when the Carnivals cell holds a number; a blank
	 * Carnivals cell leaves the count unchanged, so a sheet that
	 * leaves unknown counts blank cannot wipe counts recorded by
	 * hand. Awards of any other type are untouched. Currently
	 * awarding does not stop this deliberate import: Founding
	 * Member or Long Service is still set where it is off.
	 * Profile Warrior is automatic and never imported.
	 *
	 * @return void
	 */
	public function handle_import_csv() {
		$this->access( 'ceam_awards_import_csv' );
		if ( empty( $_FILES['ceam_awards_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['ceam_awards_csv']['tmp_name'] ) ) {
			$this->redirect( 'bad_file', 'csv' );
		}
		if ( isset( $_FILES['ceam_awards_csv']['size'] ) && (int) $_FILES['ceam_awards_csv']['size'] > 5 * MB_IN_BYTES ) {
			$this->redirect( 'file_too_large', 'csv' );
		}
		$this->redirect( $this->import_csv_path( $_FILES['ceam_awards_csv']['tmp_name'] ), 'csv' );
	}

	/**
	 * Import one already checked CSV file path.
	 *
	 * @param string $path Uploaded file path.
	 * @return string Message key.
	 */
	private function import_csv_path( $path ) {
		$file = fopen( $path, 'r' );
		if ( ! $file ) {
			return 'bad_file';
		}
		$headers = fgetcsv( $file );
		if ( ! is_array( $headers ) ) {
			fclose( $file );
			return 'bad_file';
		}
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] );
		$headers    = array_map( function( $header ) { return strtolower( trim( (string) $header ) ); }, $headers );
		$expected   = array( 'name', 'email', 'founding', 'long service', 'carnivals' );
		if ( array_diff( $expected, $headers ) ) {
			fclose( $file );
			return 'bad_file';
		}

		// The account maps are built once: email address to user
		// ID (first account wins), and normalised display name to
		// the list of user IDs carrying it.
		$email_map = array();
		$name_map  = array();
		foreach ( get_users( array( 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $account ) {
			$account_email = strtolower( trim( $account->user_email ) );
			if ( '' !== $account_email && ! isset( $email_map[ $account_email ] ) ) {
				$email_map[ $account_email ] = (int) $account->ID;
			}
			$account_name = self::normalise_name( $account->display_name );
			if ( '' !== $account_name ) {
				$name_map[ $account_name ][] = (int) $account->ID;
			}
		}

		$types        = self::get_types();
		$processed    = 0;
		$updated_ids  = array();
		$unmatched    = 0;
		$reasons      = array();
		$suppressed   = 0;
		$add_reason   = function( $line ) use ( &$reasons, &$suppressed ) {
			if ( count( $reasons ) < self::REPORT_LINE_LIMIT ) {
				$reasons[] = $line;
			} else {
				++$suppressed;
			}
		};
		$row_number   = 1;
		$cap_noted    = false;
		while ( ( $data = fgetcsv( $file ) ) !== false ) {
			++$row_number;
			$trimmed = array_map( function( $cell ) { return trim( (string) $cell ); }, $data );
			if ( '' === implode( '', $trimmed ) ) {
				continue;
			}
			++$processed;
			if ( $row_number > 10001 ) {
				if ( ! $cap_noted ) {
					$cap_noted = true;
					$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-007', 'Import limit: only the first 10,000 rows were read; the rest of the file was not imported.' ) );
				}
				continue;
			}
			if ( count( $data ) !== count( $headers ) ) {
				$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-013', sprintf( 'Row %d: skipped - wrong number of columns.', $row_number ) ) );
				continue;
			}
			$row   = array_combine( $headers, $data );
			$name  = sanitize_text_field( $row['name'] );
			$email = strtolower( trim( sanitize_email( (string) $row['email'] ) ) );
			if ( '' === $name && '' === $email ) {
				$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-008', sprintf( 'Row %d: skipped - no name or email recorded.', $row_number ) ) );
				continue;
			}
			$who = '' !== $name ? $name : $email;

			$user_id = 0;
			if ( '' !== $email && isset( $email_map[ $email ] ) ) {
				$user_id = $email_map[ $email ];
			} elseif ( '' !== $name ) {
				$candidates = isset( $name_map[ self::normalise_name( $name ) ] ) ? $name_map[ self::normalise_name( $name ) ] : array();
				if ( 1 === count( $candidates ) ) {
					$user_id = $candidates[0];
				} elseif ( count( $candidates ) > 1 ) {
					++$unmatched;
					$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-009', sprintf( 'No single account matched: %s (%s) - the name matches more than one account.', $who, '' !== $email ? $email : 'no email given' ) ) );
					continue;
				}
			}
			if ( ! $user_id ) {
				++$unmatched;
				$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-010', sprintf( 'No account matched: %s (%s).', $who, '' !== $email ? $email : 'no email given' ) ) );
				continue;
			}

			// SET the two seeded-type awards from the row's flags.
			// Other types the member holds are carried through
			// untouched by set_member_awards().
			$held = self::get_member_award_keys( $user_id );
			foreach ( array( self::FOUNDING_KEY => $row['founding'], self::LONG_SERVICE_KEY => $row['long service'] ) as $type_key => $cell ) {
				if ( ! isset( $types[ $type_key ] ) ) {
					continue;
				}
				$has = in_array( $type_key, $held, true );
				if ( self::flag_marked( $cell ) && ! $has ) {
					$held[] = $type_key;
				} elseif ( ! self::flag_marked( $cell ) && $has ) {
					$held = array_values( array_diff( $held, array( $type_key ) ) );
				}
			}
			self::set_member_awards( $user_id, $held );

			// The count is set only when the cell holds a number;
			// blank leaves the recorded count unchanged.
			$carnivals_raw = trim( (string) $row['carnivals'] );
			if ( '' !== $carnivals_raw ) {
				if ( is_numeric( $carnivals_raw ) && (int) $carnivals_raw >= 0 ) {
					update_user_meta( $user_id, self::CARNIVALS_META, (int) $carnivals_raw );
				} else {
					$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-011', sprintf( 'Row %d (%s): Carnivals value "%s" is not a number - the count was left unchanged.', $row_number, $who, $carnivals_raw ) ) );
				}
			}
			$updated_ids[ $user_id ] = true;
		}
		fclose( $file );

		$report = CEAM_Faults::tag( 'CEAM-AWARD-014', sprintf( 'Awards import results: %d rows processed, %d members updated, %d rows matched nobody.', $processed, count( $updated_ids ), $unmatched ) );
		if ( $reasons ) {
			$report .= "\n" . implode( "\n", $reasons );
		}
		if ( $suppressed ) {
			$report .= "\n" . CEAM_Faults::tag( 'CEAM-AWARD-014', sprintf( '...and %d more row(s) not listed.', $suppressed ) );
		}
		update_option( self::REPORT_OPTION, $report, false );
		return 'imported';
	}
}
