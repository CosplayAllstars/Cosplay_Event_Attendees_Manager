<?php
/**
 * Real-value counters for page stat panels (0.28.7).
 *
 * Simon's My Dashboard page carries three Spectra counter blocks
 * whose target numbers are typed in (they animate to 100) while the
 * lists on the same page show the real figures, and the home page
 * shows "0+" placeholders the same way (site audit, 2026-12-08).
 * His request: "a shortcode or some way to display the real values
 * for the user". This class is that shortcode: [ceam_stat] prints
 * one live count as a plain number the theme can style.
 *
 * The shortcode is registered from CEAM_Plugin::run(), like every
 * other CEAM shortcode, so it works on any page - the member
 * dashboard, the home page, an About page - not just on pages
 * carrying a CEAM portal shortcode. Every count is a single COUNT
 * query, except "members", which reuses the plugin's own batched
 * member counts so the figure matches the admin screens by
 * construction (see count_members()).
 *
 * 0.28.10: the "characters" type was redefined at Simon's
 * request - it counts the different characters members have
 * registered (distinct claimed characters, each once), not
 * active catalogue rows. See count_characters().
 *
 * 0.28.11: the shortcode gained optional tag and class
 * attributes, so the number itself can carry real block
 * styling - Spectra heading and counter blocks never run
 * shortcodes, so a styled heading has to come out of the
 * shortcode. See render().
 *
 * 0.28.12: the shortcode gained an optional align
 * attribute, so the figure can be centred (or right-
 * aligned) in its panel - the output element is
 * generated at render time, so the block editor cannot
 * align it. See render().
 *
 * 0.93.0: the class also carries the Overview "Allstars
 * in numbers" panel and the Stats settings tab. The
 * panel is counted live from the plugin's own data at
 * render, reusing the definitions the admin screens and
 * the dashboard feed already use (see figures()), and
 * its profile views section reads CEAM_Profile_Views.
 * The panel's switches live in the ceam_settings_stats
 * group, registered by CEAM_Admin; the fallbacks are
 * applied here where the values are read, so no
 * defaults are registered, as with the Stage 6 to 10
 * settings.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CEAM_Stats {

	/**
	 * Register the [ceam_stat] shortcode (0.28.7).
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'ceam_stat', array( __CLASS__, 'render' ) );
	}

	/**
	 * Render one real-value count:
	 * [ceam_stat type="..." tag="..." class="..." align="..."].
	 *
	 * Types:
	 * - upcoming_events: events in the member dashboard's
	 *   Upcoming events list (see count_upcoming_events()).
	 * - characters: the different characters members have
	 *   registered - distinct characters in members' claims,
	 *   each counted once however many members have it
	 *   (see count_characters()).
	 * - registrations: site-wide registrations in an active
	 *   status (confirmed or pending approval).
	 * - my_registrations: the viewing member's own active
	 *   registrations; 0 when logged out.
	 * - my_characters: the viewing member's own claimed
	 *   characters (their "My Registered Characters" list);
	 *   0 when logged out.
	 * - members: CA Members with a CEAM profile.
	 *
	 * A known type prints its integer inside an element
	 * carrying class "ceam-stat" and a data-type attribute,
	 * so the theme can style it like the counters it
	 * replaces. An unknown or missing type prints only an
	 * HTML comment naming the type - never an error, never
	 * a guessed number, and never an element, whatever the
	 * tag attribute says.
	 *
	 * Attributes (0.28.11):
	 * - tag: the element wrapping the number - span (the
	 *   default, and exactly the pre-0.28.11 output), div,
	 *   p, h1, h2, h3, h4, h5 or h6; any other value falls
	 *   back to span. A heading tag (h1-h6) also carries
	 *   the class "ceam-title", the convention the plugin's
	 *   own front-end headings follow, so the theme styles
	 *   it like them.
	 * - class: extra class name(s) appended to the
	 *   element's class attribute, each sanitised with
	 *   sanitize_html_class(); anything that sanitises to
	 *   nothing adds nothing.
	 * - align (0.28.12): the element's text alignment -
	 *   left, center or right (case-insensitive); a valid
	 *   value adds style="text-align:<value>" to the
	 *   element, so the figure can sit centred in its
	 *   panel. Any other value, or no align attribute,
	 *   adds no style attribute at all, and the output
	 *   is byte-for-byte what 0.28.11 produced.
	 *
	 * Example: [ceam_stat type="characters" tag="h2"]
	 * prints the characters count as
	 * <h2 class="ceam-stat ceam-title"
	 * data-type="characters">N</h2>.
	 *
	 * With align: [ceam_stat type="characters" tag="h2"
	 * align="center"] prints it as
	 * <h2 class="ceam-stat ceam-title"
	 * data-type="characters"
	 * style="text-align:center">N</h2>.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'type'  => '',
				'tag'   => 'span',
				'class' => '',
				'align' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'ceam_stat'
		);
		$type = sanitize_key( $atts['type'] );
		switch ( $type ) {
			case 'upcoming_events':
				$count = self::count_upcoming_events();
				break;
			case 'characters':
				$count = self::count_characters();
				break;
			case 'registrations':
				$count = self::count_registrations( 0 );
				break;
			case 'my_registrations':
				$count = is_user_logged_in() ? self::count_registrations( get_current_user_id() ) : 0;
				break;
			case 'my_characters':
				$count = is_user_logged_in() ? self::count_my_characters( get_current_user_id() ) : 0;
				break;
			case 'members':
				$count = self::count_members();
				break;
			default:
				return '<!-- ceam_stat: unknown type "' . $type . '" -->';
		}
		$tag = sanitize_key( $atts['tag'] );
		if ( ! in_array( $tag, array( 'span', 'div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
			$tag = 'span';
		}
		$classes = array( 'ceam-stat' );
		if ( in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
			$classes[] = 'ceam-title';
		}
		foreach ( preg_split( '/\s+/', trim( (string) $atts['class'] ) ) as $extra_class ) {
			$extra_class = sanitize_html_class( $extra_class );
			if ( '' !== $extra_class ) {
				$classes[] = $extra_class;
			}
		}
		$style = '';
		$align = sanitize_key( $atts['align'] );
		if ( in_array( $align, array( 'left', 'center', 'right' ), true ) ) {
			$style = ' style="text-align:' . esc_attr( $align ) . '"';
		}
		return '<' . $tag . ' class="' . esc_attr( implode( ' ', $classes ) ) . '" data-type="' . esc_attr( $type ) . '"' . $style . '>' . (int) $count . '</' . $tag . '>';
	}

	/**
	 * Events in the member dashboard's Upcoming events list.
	 *
	 * The WHERE clause is CEAM_Member_Portal::render_portal()'s
	 * own selection, unchanged, so this number always matches the
	 * list printed beside it on the dashboard: not archived, and
	 * either open or the viewing member has a registration for it
	 * (any status - the list shows withdrawn registrations too),
	 * and not ended (end date today or later; a dateless event
	 * counts while its start date is today or later, or it has
	 * no dates at all). The registrations join is on the unique
	 * (event_id, user_id) key, so it can never duplicate an
	 * event; DISTINCT is belt and braces. For a logged-out
	 * visitor the join matches nothing (user 0), so the count is
	 * the open, not-yet-ended events - the same list the portal
	 * query would select for them.
	 *
	 * @return int
	 */
	private static function count_upcoming_events() {
		global $wpdb;
		$t   = CEAM_Database::get_table_names();
		$now = current_time( 'Y-m-d' );
		// 0.54.0: the dashboard list hides planned (undated)
		// events from anyone who is not an active CA Member or
		// administrator, so the count beside it does too. The
		// extra condition is one of two fixed strings.
		$planned = CEAM_Public::user_can_register( get_current_user_id() ) ? '' : ' AND NOT (e.start_date IS NULL AND e.end_date IS NULL)';
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT e.id) FROM {$t['events']} e
			LEFT JOIN {$t['registrations']} r ON r.event_id = e.id AND r.user_id = %d
			WHERE e.status <> 'archived' AND (e.status = 'open' OR r.id IS NOT NULL) AND (e.end_date >= %s OR (e.end_date IS NULL AND (e.start_date IS NULL OR e.start_date >= %s)))" . $planned, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the appended part is a fixed condition or nothing.
			get_current_user_id(),
			$now,
			$now
		) );
	}

	/**
	 * The different characters members have registered: the
	 * distinct characters in the member_characters claims
	 * table (the profile "My Registered Characters" ticks),
	 * each counted once however many members have it -
	 * Simon's definition (2026-12-08), replacing the 0.28.7
	 * count of active catalogue rows. The join to the
	 * characters table only excludes claims pointing at a
	 * character that has since been deleted; there is
	 * deliberately no status filter, so a registered
	 * character still counts if its catalogue entry was
	 * later archived - the criterion is "members have it".
	 * This is the site-wide counterpart of
	 * count_my_characters(), without that method's per-user
	 * and active-status conditions.
	 *
	 * @return int
	 */
	private static function count_characters() {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT mc.character_id) FROM {$t['member_characters']} mc
			INNER JOIN {$t['characters']} c ON c.id = mc.character_id"
		);
	}

	/**
	 * Registrations in an active status.
	 *
	 * ceam_registrations has exactly three statuses - confirmed,
	 * pending_approval and withdrawn (schema default confirmed;
	 * there is no cancelled status). "Active" everywhere in the
	 * plugin (the registration form's existing-registration
	 * check, My Registrations, the member report) is the pair
	 * confirmed + pending_approval, so both the site-wide count
	 * and the member's own count use that pair.
	 *
	 * @param int $user_id Member to count for, or 0 for all.
	 * @return int
	 */
	private static function count_registrations( $user_id ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		if ( $user_id ) {
			return (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$t['registrations']} WHERE status IN ('confirmed','pending_approval') AND user_id = %d",
				$user_id
			) );
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['registrations']} WHERE status IN ('confirmed','pending_approval')" );
	}

	/**
	 * The member's claimed characters: their member_characters
	 * rows for characters still active - exactly the dashboard's
	 * "My Registered Characters" list in
	 * CEAM_Member_Portal::render_portal(), counted.
	 *
	 * @param int $user_id Member to count for.
	 * @return int
	 */
	private static function count_my_characters( $user_id ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$t['member_characters']} mc
			INNER JOIN {$t['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND c.status = 'active'",
			$user_id
		) );
	}

	/**
	 * CA Members with a CEAM profile.
	 *
	 * Deliberately not a hand-rolled query: "has a CEAM profile"
	 * is CEAM_Members' own definition (any profile meta set, or
	 * any member_characters row, among holders of the member
	 * role), the class comment warns the definition must stay in
	 * sync, and get_member_counts() is the figure the CEAM
	 * dashboard and the Reports screen ("Members with a CEAM
	 * profile") already show. Reusing it - a batched ID list
	 * plus two get_col queries - means this number can never
	 * drift from the admin screens it will be checked against.
	 *
	 * @return int
	 */
	private static function count_members() {
		$counts = CEAM_Members::get_member_counts();
		return (int) $counts['with_profile'];
	}

	// ---------------------------------------------------------------
	// The Overview Stats panel and the Stats settings (0.93.0)
	// ---------------------------------------------------------------

	/** Option: the Overview panel itself. Default on. */
	const PANEL_OPTION = 'ceam_stats_panel_enabled';

	/**
	 * The panel's figure groups, in display order: key,
	 * heading and the option that switches the group.
	 * The profile views group is the panel's second half
	 * (CEAM_Profile_Views owns the counters); it is a
	 * group here so it takes its place in the same
	 * switch list and the same settings tab.
	 *
	 * @return array Group key to heading and option name.
	 */
	public static function figure_groups() {
		return array(
			'members'       => array( 'label' => __( 'Members', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_members' ),
			'profiles'      => array( 'label' => __( 'Profiles', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_profiles' ),
			'events'        => array( 'label' => __( 'Events', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_events' ),
			'registrations' => array( 'label' => __( 'Registrations', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_registrations' ),
			'characters'    => array( 'label' => __( 'Characters', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_characters' ),
			'groups'        => array( 'label' => __( 'Groups', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_groups' ),
			'history'       => array( 'label' => __( 'History', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_history' ),
			'gallery'       => array( 'label' => __( 'Gallery', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_gallery' ),
			'mail'          => array( 'label' => __( 'Mail', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_mail' ),
			'profile_views' => array( 'label' => __( 'Profile views', 'cosplay-event-attendees-manager' ), 'option' => 'ceam_stats_show_profile_views' ),
		);
	}

	/**
	 * Every option name in the Stats settings group that
	 * this class owns, for CEAM_Admin::register_settings().
	 *
	 * @return array Option names.
	 */
	public static function setting_options() {
		$options = array( self::PANEL_OPTION );
		foreach ( self::figure_groups() as $group ) {
			$options[] = $group['option'];
		}
		return $options;
	}

	/** Whether the Overview panel shows at all. On by default. */
	public static function panel_enabled() {
		return 'no' !== get_option( self::PANEL_OPTION, 'yes' );
	}

	/** Whether one figure group shows on the panel. On by default. */
	public static function group_enabled( $key ) {
		$groups = self::figure_groups();
		if ( ! isset( $groups[ $key ] ) ) {
			return false;
		}
		return 'no' !== get_option( $groups[ $key ]['option'], 'yes' );
	}

	/**
	 * New accounts in a window, the dashboard feed's own
	 * definition (CEAM_Dashboard_API): user_registered is
	 * stored in UTC, so the site timezone's calendar
	 * window is converted before it is compared. The
	 * window includes today.
	 *
	 * @param int $days_back Days before today the window starts.
	 * @return int
	 */
	private static function count_new_signups( $days_back ) {
		global $wpdb;
		$now  = new DateTimeImmutable( 'now', wp_timezone() );
		$from = $now->setTime( 0, 0, 0 )->modify( '-' . (int) $days_back . ' days' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered >= %s AND user_registered <= %s", $from, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the users table name is core's, the values are prepared.
	}

	/**
	 * The panel's figures, counted live, group by group,
	 * only the switched on groups. Every definition is
	 * one the plugin already uses somewhere an
	 * administrator can check it against:
	 *
	 * - Members and profiles: CEAM_Members::get_member_counts(),
	 *   the Overview At a glance and Reports definition.
	 *   Profiles still to be created is the difference.
	 * - New sign ups: new WordPress accounts in the
	 *   window, the dashboard feed's definition, because
	 *   an account is where joining starts (it then waits
	 *   for approval as a pending member).
	 * - Events: the events table's own statuses, open,
	 *   archived and every row.
	 * - Registrations: status confirmed, split by
	 *   attendee_role the dashboard feed's way (staff is
	 *   staff; anything else is a character registration).
	 * - Characters: the catalogue table's rows, split by
	 *   its active and archived statuses, and the
	 *   characters members portray counted as the
	 *   Overview At a glance counts them (the distinct
	 *   claimed characters whose catalogue entry is still
	 *   active). The [ceam_stat] shortcode's characters
	 *   type deliberately counts claimed characters
	 *   whatever their catalogue status, so the two can
	 *   differ by the claimed characters since archived.
	 * - Groups: the groups table's rows, listed and
	 *   approved.
	 * - Gallery photos: approved rows of the gallery
	 *   table, the photos the public gallery shows.
	 * - Mail: every row of the mail log, and the members
	 *   an announcement would reach, counted by
	 *   CEAM_Mail::broadcast_recipients() itself so the
	 *   figure can never drift from the audience.
	 * - Character proposals pending rides in the
	 *   Characters group, as the catalogue's own queue.
	 *
	 * @return array Group key to a list of label and count pairs.
	 */
	public static function figures() {
		global $wpdb;
		$t       = CEAM_Database::get_table_names();
		$figures = array();
		if ( self::group_enabled( 'members' ) || self::group_enabled( 'profiles' ) ) {
			$member_counts = CEAM_Members::get_member_counts();
		}
		if ( self::group_enabled( 'members' ) ) {
			$figures['members'] = array(
				array( __( 'Members', 'cosplay-event-attendees-manager' ), (int) $member_counts['total'] ),
				array( __( 'New sign ups, last 7 days', 'cosplay-event-attendees-manager' ), self::count_new_signups( 6 ) ),
				array( __( 'New sign ups, last 30 days', 'cosplay-event-attendees-manager' ), self::count_new_signups( 29 ) ),
			);
		}
		if ( self::group_enabled( 'profiles' ) ) {
			$figures['profiles'] = array(
				array( __( 'Profiles live', 'cosplay-event-attendees-manager' ), (int) $member_counts['with_profile'] ),
				array( __( 'Profiles still to be created', 'cosplay-event-attendees-manager' ), max( 0, (int) $member_counts['total'] - (int) $member_counts['with_profile'] ) ),
			);
		}
		if ( self::group_enabled( 'events' ) ) {
			$figures['events'] = array(
				array( __( 'Events open', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['events']} WHERE status = 'open'" ) ),
				array( __( 'Events archived', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['events']} WHERE status = 'archived'" ) ),
				array( __( 'Events total', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['events']}" ) ),
			);
		}
		if ( self::group_enabled( 'registrations' ) ) {
			$confirmed = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['registrations']} WHERE status = 'confirmed'" );
			$staff     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['registrations']} WHERE status = 'confirmed' AND attendee_role = 'staff'" );
			$figures['registrations'] = array(
				array( __( 'Confirmed registrations', 'cosplay-event-attendees-manager' ), $confirmed ),
				array( __( 'Confirmed as characters', 'cosplay-event-attendees-manager' ), $confirmed - $staff ),
				array( __( 'Confirmed as staff', 'cosplay-event-attendees-manager' ), $staff ),
			);
		}
		if ( self::group_enabled( 'characters' ) ) {
			$figures['characters'] = array(
				array( __( 'Catalogue characters', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['characters']}" ) ),
				array( __( 'Catalogue characters active', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['characters']} WHERE status = 'active'" ) ),
				array( __( 'Catalogue characters archived', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['characters']} WHERE status = 'archived'" ) ),
				array( __( 'Characters members portray', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(DISTINCT mc.character_id) FROM {$t['member_characters']} mc INNER JOIN {$t['characters']} c ON c.id = mc.character_id WHERE c.status = 'active'" ) ),
				array( __( 'Character proposals pending', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['proposals']} WHERE status = 'pending'" ) ),
			);
		}
		if ( self::group_enabled( 'groups' ) ) {
			$figures['groups'] = array(
				array( __( 'Groups listed', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['groups']}" ) ),
				array( __( 'Groups approved', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['groups']} WHERE status = 'approved'" ) ),
			);
		}
		if ( self::group_enabled( 'history' ) ) {
			$figures['history'] = array(
				array( __( 'History entries', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['history']}" ) ),
			);
		}
		if ( self::group_enabled( 'gallery' ) ) {
			$figures['gallery'] = array(
				array( __( 'Gallery photos', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['event_gallery']} WHERE status = 'approved'" ) ),
			);
		}
		if ( self::group_enabled( 'mail' ) ) {
			$figures['mail'] = array(
				array( __( 'Emails in the mail log', 'cosplay-event-attendees-manager' ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t['mail_log']}" ) ),
				array( __( 'Members reachable by announcements', 'cosplay-event-attendees-manager' ), count( CEAM_Mail::broadcast_recipients() ) ),
			);
		}
		return $figures;
	}

	/**
	 * The panel as plain text, for the Copy stats button:
	 * the same figures the panel shows, one "Label: N"
	 * line each under its group heading, then the
	 * profile view leaders and group totals where that
	 * group is on. Built from the same reads as the
	 * panel, in the same request, so the copied text can
	 * never disagree with the screen it was copied from.
	 *
	 * @param array      $figures     From figures().
	 * @param array|null $top         From CEAM_Profile_Views::top_profiles(), or null.
	 * @param array|null $group_views From CEAM_Profile_Views::group_view_totals(), or null.
	 * @return string
	 */
	public static function plain_text( $figures, $top, $group_views ) {
		$groups = self::figure_groups();
		$lines  = array( __( 'Cosplay Allstars in numbers', 'cosplay-event-attendees-manager' ) );
		foreach ( $figures as $key => $rows ) {
			$lines[] = '';
			$lines[] = $groups[ $key ]['label'];
			foreach ( $rows as $row ) {
				$lines[] = $row[0] . ': ' . number_format_i18n( (int) $row[1] );
			}
		}
		if ( self::group_enabled( 'profile_views' ) ) {
			$lines[] = '';
			$lines[] = $groups['profile_views']['label'];
			if ( null === $top ) {
				$lines[] = __( 'Profile view figures are not available yet.', 'cosplay-event-attendees-manager' );
			} elseif ( ! $top ) {
				$lines[] = __( 'No profile views counted yet.', 'cosplay-event-attendees-manager' );
			} else {
				$lines[] = __( 'Most viewed profiles (all time):', 'cosplay-event-attendees-manager' );
				foreach ( $top as $row ) {
					$lines[] = $row['name'] . ': ' . number_format_i18n( (int) $row['all_time'] );
				}
			}
			if ( is_array( $group_views ) && $top ) {
				$named = array();
				foreach ( CEAM_Groups::get_groups( 'approved' ) as $group ) {
					$named[] = (string) $group->group_name . ': ' . number_format_i18n( isset( $group_views[ (int) $group->id ] ) ? (int) $group_views[ (int) $group->id ] : 0 );
				}
				if ( $named ) {
					$lines[] = '';
					$lines[] = __( 'Profile views by group (all time):', 'cosplay-event-attendees-manager' );
					$lines   = array_merge( $lines, $named );
				}
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Render the "Allstars in numbers" panel on the
	 * Overview screen. The Overview screen has already
	 * checked manage_options; this renders nothing while
	 * the panel is switched off, while the database is
	 * not ready (the screen's own notice says why), or
	 * while every group is switched off.
	 *
	 * @return void
	 */
	public static function render_overview_panel() {
		if ( ! self::panel_enabled() || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return;
		}
		$figures     = self::figures();
		$show_views  = self::group_enabled( 'profile_views' );
		$top         = $show_views ? CEAM_Profile_Views::top_profiles( 10 ) : null;
		$group_views = $show_views && null !== $top ? CEAM_Profile_Views::group_view_totals( false ) : null;
		if ( ! $figures && ! $show_views ) {
			return;
		}
		$groups = self::figure_groups();
		?>
		<section class="ceam-overview-panel ceam-overview-stats">
			<h2><?php esc_html_e( 'Allstars in numbers', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Counted live from the plugin\'s own records, the figures for posts and promotion. Which groups show is chosen on the Stats tab of Settings.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php foreach ( $figures as $key => $rows ) : ?>
				<h3><?php echo esc_html( $groups[ $key ]['label'] ); ?></h3>
				<table class="ceam-overview-counts">
					<tbody>
						<?php foreach ( $rows as $row ) : ?>
							<tr><th scope="row"><?php echo esc_html( $row[0] ); ?></th><td><?php echo esc_html( number_format_i18n( (int) $row[1] ) ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endforeach; ?>
			<?php if ( $show_views ) : ?>
				<h3><?php echo esc_html( $groups['profile_views']['label'] ); ?></h3>
				<?php if ( null === $top ) : ?>
					<p><?php esc_html_e( 'Profile view figures are not available yet: the counter table could not be read. Reload the page, and check the database if this persists.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php elseif ( ! $top ) : ?>
					<p><?php esc_html_e( 'No profile views have been counted yet. Counting runs from this release onwards, and the figures here are visible to administrators from day one.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'All time', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Last 30 days', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Last 7 days', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $top as $row ) : ?>
								<tr><td><?php echo esc_html( $row['name'] ); ?></td><td><?php echo esc_html( number_format_i18n( (int) $row['all_time'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( (int) $row['last_30'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( (int) $row['last_7'] ) ); ?></td></tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<h4><?php esc_html_e( 'Profile views by group', 'cosplay-event-attendees-manager' ); ?></h4>
					<table class="ceam-overview-counts">
						<tbody>
							<?php foreach ( CEAM_Groups::get_groups( 'approved' ) as $group ) : ?>
								<tr><th scope="row"><?php echo esc_html( $group->group_name ); ?></th><td><?php echo esc_html( number_format_i18n( isset( $group_views[ (int) $group->id ] ) ? (int) $group_views[ (int) $group->id ] : 0 ) ); ?></td></tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>
			<p><button type="button" class="button" id="ceam-stats-copy"><?php esc_html_e( 'Copy stats', 'cosplay-event-attendees-manager' ); ?></button> <span id="ceam-stats-copied" aria-live="polite"></span></p>
			<script>
			document.getElementById( "ceam-stats-copy" ).addEventListener( "click", function () {
				var text = <?php echo wp_json_encode( self::plain_text( $figures, $top, $group_views ) ); ?>;
				function done() { document.getElementById( "ceam-stats-copied" ).textContent = <?php echo wp_json_encode( __( 'Copied', 'cosplay-event-attendees-manager' ) ); ?>; }
				function fallback() {
					var area = document.createElement( "textarea" );
					area.value = text;
					area.setAttribute( "readonly", "" );
					area.style.position = "absolute";
					area.style.left = "-9999px";
					document.body.appendChild( area );
					area.select();
					try { document.execCommand( "copy" ); done(); } catch ( e ) {}
					document.body.removeChild( area );
				}
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( text ).then( done, fallback );
				} else {
					fallback();
				}
			} );
			</script>
		</section>
		<?php
	}

	/**
	 * The Stats tab's fields, printed inside the tab's
	 * one form by CEAM_Admin. Every option named here is
	 * registered in the ceam_settings_stats group by
	 * CEAM_Admin, and no option from any other group
	 * appears. The profile views panel of the tab is
	 * CEAM_Profile_Views' own, printed inside the same
	 * grid.
	 *
	 * @return void
	 */
	public static function render_settings_fields() {
		?>
		<div class="ceam-settings-grid">
			<section class="ceam-settings-panel">
				<h2><?php esc_html_e( 'Allstars in numbers', 'cosplay-event-attendees-manager' ); ?></h2>
				<p><?php esc_html_e( 'The panel on the Overview screen, counted live from the plugin\'s own records: the headline numbers for posts and promotion, with a Copy stats button that puts them on the clipboard as plain text. The hidden field before each checkbox makes sure an unticked box is saved as "no" rather than left at its old value.', 'cosplay-event-attendees-manager' ); ?></p>
				<input type="hidden" name="ceam_stats_panel_enabled" value="no">
				<p><label><input type="checkbox" id="ceam_stats_panel_enabled" name="ceam_stats_panel_enabled" value="yes"<?php checked( self::panel_enabled() ); ?>> <?php esc_html_e( 'Show the Allstars in numbers panel on Overview', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to hide the whole panel; the figures are still counted and can be shown again at any time.', 'cosplay-event-attendees-manager' ); ?></span></p>
				<?php foreach ( self::figure_groups() as $group_key => $group ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $group['option'] ); ?>" value="no">
					<p><label><input type="checkbox" id="<?php echo esc_attr( $group['option'] ); ?>" name="<?php echo esc_attr( $group['option'] ); ?>" value="yes"<?php checked( self::group_enabled( $group_key ) ); ?>> <?php echo esc_html( sprintf( /* translators: %s: figure group name. */ __( 'Show %s figures', 'cosplay-event-attendees-manager' ), $group['label'] ) ); ?></label></p>
				<?php endforeach; ?>
			</section>
			<?php CEAM_Profile_Views::render_settings_fields(); ?>
		</div>
		<?php
	}
}
