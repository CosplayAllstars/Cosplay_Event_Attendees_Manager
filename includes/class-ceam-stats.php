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
}
