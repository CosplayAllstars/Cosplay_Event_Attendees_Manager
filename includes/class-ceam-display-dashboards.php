<?php
/**
 * Display dashboards and their shared data contract (0.62.0).
 *
 * Simon asked for the animated Jarvis console on the website
 * first, with Star Wars, Toy Story and later themes displaying
 * the same agreed data rather than separate copies that can
 * drift apart. This class therefore has two jobs and keeps
 * them apart:
 *
 * 1. public_data() is the one shared display contract. It
 *    contains only events and facts a public visitor may see.
 *    A future theme is a new skin over this array, not a new
 *    set of queries.
 * 2. The Jarvis renderer serves one full screen document at
 *    /dashboards/jarvis/, directly from the plugin. No theme
 *    template, child theme, Astra header or page container is
 *    involved.
 *
 * 0.63.0 adds the second skin, a Star Wars inspired targeting
 * computer and radar at /dashboards/star-wars/, over exactly
 * the same public_data() contract and the same server gated
 * members_panel_data(). It runs no events or counts query of
 * its own. Inspired means inspired: the emblems and the radar
 * fighter silhouettes are original code drawn for CEAM, with
 * no official logo, still, artwork or traced asset.
 *
 * 0.64.0 adds the third skin, a Toy Story inspired child's
 * room and claw machine at /dashboards/toy-story/, over
 * exactly the same public_data() contract and the same server
 * gated members_panel_data(). It runs no events or counts
 * query of its own. The wallpaper, claw machine, drawing
 * tablet, toy order menu, spelling toy, building blocks and
 * boot are original code drawn for CEAM, with no official
 * logo, still, character artwork or traced asset.
 *
 * 0.65.0 adds the fourth skin, a Ghostbusters inspired
 * firehouse containment console at /dashboards/ghostbusters/,
 * over exactly the same public_data() contract and the same
 * server gated members_panel_data(). It runs no events or
 * counts query of its own. The containment unit, spectral
 * meter, canisters, spectre and stream are original code drawn
 * for CEAM, with no official logo, still, character artwork,
 * traced asset, branded equipment name or film catchphrase.
 *
 * 0.66.0 adds the fifth skin, a Back to the Future inspired
 * time circuit console at /dashboards/back-to-the-future/,
 * over exactly the same public_data() contract and the same
 * server gated members_panel_data(). It runs no events or
 * counts query of its own. The circuits are held to the
 * contract: a planned destination is a month and year with
 * dashes for the day and UNCONFIRMED, never the first, no
 * event clock time is shown because none is carried, and
 * last time departed is the earliest parade growth year
 * only, because no past event date is carried either. The
 * dashboard, speedometer, time field, clock tower and town
 * square are original code drawn for CEAM, with no official
 * logo, still, car artwork, character artwork, traced
 * asset, branded name or film catchphrase.
 *
 * 0.67.0 adds the sixth skin, a Doctor Who inspired
 * console room at /dashboards/doctor-who/, over exactly
 * the same contract and members gate, no query of its own.
 * Original central column, roundels, scanner screens,
 * generic pocket scanner, plain blue panelled door and
 * vortex, with no official logo, still, broadcaster
 * artwork, traced ship, police box signage, character
 * artwork or catchphrase.
 *
 * Planned events are the one deliberate console exception to
 * the standing rule that planned events are never public.
 * Simon approved them here marked UNCONFIRMED, with a planned
 * month where one is set and never an invented exact date or
 * countdown. The exception is narrow: drafts never appear,
 * descriptions are never read, and an undated event converted
 * from a private appearance enquiry never appears at all,
 * because its title, member-safe summary and location were
 * written for members voting on it, not for a public wall
 * screen. Every other public CEAM surface is unchanged.
 *
 * The members panel is not part of public_data(). It is built
 * separately, only after the server has proved that the
 * viewer is an active CEAM member or an administrator, and
 * the whole document is sent with no-cache headers so a host
 * cache can never hand a member response to a visitor.
 *
 * No database change: settings live in options, and every
 * count is derived from existing rows or from a small display
 * fact an administrator can correct.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Display_Dashboards {

	/** Query var carrying the theme name. */
	const QUERY_VAR = 'ceam_display';

	/** Option: the Jarvis console on or off. Default on. */
	const JARVIS_ENABLED_OPTION = 'ceam_display_jarvis_enabled';

	/** Option: the logged in members panel on or off. Default on. */
	const MEMBERS_PANEL_OPTION = 'ceam_display_members_panel_enabled';

	/** Option: most events a console may carry. Default 12. */
	const MAX_EVENTS_OPTION = 'ceam_display_max_events';

	/** Option: auto cycle seconds, or 0 for no auto cycle. Default 8. */
	const AUTO_CYCLE_OPTION = 'ceam_display_auto_cycle_seconds';

	/** Option: whether a visitor may switch console sound on. Default on. */
	const SOUND_ALLOWED_OPTION = 'ceam_display_sound_allowed';

	/** Option: the season year in the event quantity label. Default 2027. */
	const SEASON_YEAR_OPTION = 'ceam_display_season_year';

	/** Option: Worthing Carnival event ID, or 0 to find it. */
	const WORTHING_EVENT_OPTION = 'ceam_display_worthing_event_id';

	/** Option: carnival quantity override, or 0 to derive it. */
	const CARNIVAL_QTY_OPTION = 'ceam_display_carnival_qty_override';

	/** Option: maximum character attendance display text. */
	const MAX_ATTENDANCE_OPTION = 'ceam_display_max_attendance';

	/** Option: year of the maximum character attendance. */
	const MAX_ATTENDANCE_YEAR_OPTION = 'ceam_display_max_attendance_year';

	/** Option: optional Sir Reginald image URL for Jarvis. */
	const JARVIS_IMAGE_OPTION = 'ceam_display_jarvis_character_image_url';

	/** Option: the Star Wars inspired console on or off. Default on. */
	const STAR_WARS_ENABLED_OPTION = 'ceam_display_star_wars_enabled';

	/** Option: optional Mr No Stripe hologram image URL. */
	const STAR_WARS_IMAGE_OPTION = 'ceam_display_star_wars_character_image_url';

	/** Option: the Toy Story inspired console on or off. Default on. */
	const TOY_STORY_ENABLED_OPTION = 'ceam_display_toy_story_enabled';

	/** Option: optional Sir Reginald wind-up toy image URL. */
	const TOY_STORY_IMAGE_OPTION = 'ceam_display_toy_story_character_image_url';

	/** Option: the Ghostbusters inspired console on or off. Default on. */
	const GHOSTBUSTERS_ENABLED_OPTION = 'ceam_display_ghostbusters_enabled';

	/** Option: optional Sir Reginald containment image URL. */
	const GHOSTBUSTERS_IMAGE_OPTION = 'ceam_display_ghostbusters_character_image_url';

	/** Option: the Back to the Future inspired console on or off. Default on. */
	const BACK_TO_THE_FUTURE_ENABLED_OPTION = 'ceam_display_back_to_the_future_enabled';

	/** Option: optional Sir Reginald time console image URL. */
	const BACK_TO_THE_FUTURE_IMAGE_OPTION = 'ceam_display_back_to_the_future_character_image_url';

	/** Option: the Doctor Who inspired console on or off. Default on. */
	const DOCTOR_WHO_ENABLED_OPTION = 'ceam_display_doctor_who_enabled';

	/** Option: optional Sir Reginald console room image URL. */
	const DOCTOR_WHO_IMAGE_OPTION = 'ceam_display_doctor_who_character_image_url';

	/** Events visible in the console window at one time. */
	const EVENTS_PER_PAGE = 3;

	/** Most random member profiles sent to an eligible viewer. */
	const MEMBER_PANEL_LIMIT = 12;

	/**
	 * Register the console route and renderer.
	 *
	 * The stored rule check follows the public event rule:
	 * it runs on wp_loaded, after every CEAM rule is
	 * registered for the request, so an update can heal a
	 * missing rule without an administrator saving the
	 * Permalinks screen by hand.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_flush_rewrite_rules' ), 20 );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_request' ), 5 );
	}

	/**
	 * Every console rewrite rule this site should store.
	 *
	 * Plain permalinks cannot apply a path rule, so the
	 * query form is used there. A genuine WordPress page at
	 * dashboards/jarvis, dashboards/star-wars,
	 * dashboards/toy-story, dashboards/ghostbusters or
	 * dashboards/back-to-the-future or
	 * dashboards/doctor-who also wins for its own console
	 * only: the plugin never hijacks a page Simon has made,
	 * and one such page never takes another console's pretty
	 * address away.
	 *
	 * @return array List of pattern and target pairs.
	 */
	private static function expected_rewrite_rules() {
		if ( '' === get_option( 'permalink_structure' ) ) {
			return array();
		}
		$rules = array();
		foreach ( array( 'jarvis', 'star-wars', 'toy-story', 'ghostbusters', 'back-to-the-future', 'doctor-who' ) as $theme ) {
			if ( ! get_page_by_path( 'dashboards/' . $theme ) ) {
				$rules[] = array(
					'pattern' => '^dashboards/' . $theme . '/?$',
					'target'  => 'index.php?' . self::QUERY_VAR . '=' . $theme,
				);
			}
		}
		return $rules;
	}

	/**
	 * Register the pretty console addresses.
	 *
	 * @return void
	 */
	public static function register_rewrite_rules() {
		foreach ( self::expected_rewrite_rules() as $rule ) {
			add_rewrite_rule( $rule['pattern'], $rule['target'], 'top' );
		}
	}

	/**
	 * Whether the stored rewrite rules carry a rule exactly.
	 *
	 * @param array $rule Expected pattern and target.
	 * @return bool
	 */
	private static function stored_rewrite_rules_carry( $rule ) {
		$stored = get_option( 'rewrite_rules' );
		return is_array( $stored ) && isset( $stored[ $rule['pattern'] ] ) && $rule['target'] === $stored[ $rule['pattern'] ];
	}

	/**
	 * Whether the stored rules already match all five consoles.
	 *
	 * Every expected rule must be stored exactly, and no
	 * known console pattern may linger where it is no longer
	 * expected, for example after a genuine page is made at
	 * that address or permalinks go plain. That second half
	 * is what stops a stale stored rule hijacking a page the
	 * registration above has already stood aside for.
	 *
	 * @param array $rules Expected rules.
	 * @return bool
	 */
	private static function stored_rewrite_rules_match( $rules ) {
		$expected = array();
		foreach ( $rules as $rule ) {
			if ( ! self::stored_rewrite_rules_carry( $rule ) ) {
				return false;
			}
			$expected[ $rule['pattern'] ] = true;
		}
		$stored = get_option( 'rewrite_rules' );
		if ( is_array( $stored ) ) {
			foreach ( array( '^dashboards/jarvis/?$', '^dashboards/star-wars/?$', '^dashboards/toy-story/?$', '^dashboards/ghostbusters/?$', '^dashboards/back-to-the-future/?$', '^dashboards/doctor-who/?$' ) as $known ) {
				if ( isset( $stored[ $known ] ) && ! isset( $expected[ $known ] ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Make sure all six console rules are actually stored.
	 *
	 * No success stamp is trusted. A mismatch gets one flush
	 * and a read back; a rule another plugin keeps filtering
	 * out is retried at most once an hour rather than
	 * flushing on every request. The failure record names
	 * the whole expected set, so the Jarvis only record from
	 * 0.62.0 can never suppress the first flush that adds
	 * Star Wars, nor the two console record the first flush
	 * that adds Toy Story, nor the three console record the
	 * first flush that adds Ghostbusters, nor the four console record the
	 * first flush that adds Back to the Future, and a later
	 * page or permalink change is a different set again.
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrite_rules() {
		$rules    = self::expected_rewrite_rules();
		$patterns = array();
		foreach ( $rules as $rule ) {
			$patterns[] = $rule['pattern'];
		}
		$signature = implode( '|', $patterns );
		if ( ! self::stored_rewrite_rules_match( $rules ) ) {
			$failure = get_option( 'ceam_display_rewrite_flush_failure' );
			if ( is_array( $failure ) && isset( $failure['pattern'], $failure['time'] ) && $signature === $failure['pattern'] && time() >= (int) $failure['time'] && time() - (int) $failure['time'] < HOUR_IN_SECONDS ) {
				return;
			}
			flush_rewrite_rules();
			if ( ! self::stored_rewrite_rules_match( $rules ) ) {
				update_option(
					'ceam_display_rewrite_flush_failure',
					array(
						'pattern' => $signature,
						'time'    => time(),
					)
				);
				return;
			}
		}
		if ( false !== get_option( 'ceam_display_rewrite_flush_failure' ) ) {
			delete_option( 'ceam_display_rewrite_flush_failure' );
		}
	}

	/**
	 * Expose the display query var to WordPress.
	 *
	 * @param array $vars Registered query vars.
	 * @return array
	 */
	public static function add_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * The Jarvis console address for links and Settings.
	 *
	 * @return string
	 */
	public static function jarvis_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/jarvis' ) ) {
			return home_url( '/dashboards/jarvis/' );
		}
		return add_query_arg( self::QUERY_VAR, 'jarvis', home_url( '/' ) );
	}

	/**
	 * The Star Wars inspired console address for links.
	 *
	 * @return string
	 */
	public static function star_wars_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/star-wars' ) ) {
			return home_url( '/dashboards/star-wars/' );
		}
		return add_query_arg( self::QUERY_VAR, 'star-wars', home_url( '/' ) );
	}

	/**
	 * The Toy Story inspired console address for links.
	 *
	 * @return string
	 */
	public static function toy_story_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/toy-story' ) ) {
			return home_url( '/dashboards/toy-story/' );
		}
		return add_query_arg( self::QUERY_VAR, 'toy-story', home_url( '/' ) );
	}

	/**
	 * The Ghostbusters inspired console address for links.
	 *
	 * @return string
	 */
	public static function ghostbusters_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/ghostbusters' ) ) {
			return home_url( '/dashboards/ghostbusters/' );
		}
		return add_query_arg( self::QUERY_VAR, 'ghostbusters', home_url( '/' ) );
	}

	/**
	 * The Back to the Future inspired console address for links.
	 *
	 * @return string
	 */
	public static function back_to_the_future_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/back-to-the-future' ) ) {
			return home_url( '/dashboards/back-to-the-future/' );
		}
		return add_query_arg( self::QUERY_VAR, 'back-to-the-future', home_url( '/' ) );
	}

	/**
	 * The Doctor Who inspired console address for links.
	 *
	 * @return string
	 */
	public static function doctor_who_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/doctor-who' ) ) {
			return home_url( '/dashboards/doctor-who/' );
		}
		return add_query_arg( self::QUERY_VAR, 'doctor-who', home_url( '/' ) );
	}

	/**
	 * A yes or no display setting, defaulting to on.
	 *
	 * Only a stored no turns one off, the same fallback
	 * shape as the other CEAM settings.
	 *
	 * @param string $option Option name.
	 * @return bool
	 */
	private static function enabled( $option ) {
		return 'no' !== get_option( $option, 'yes' );
	}

	/**
	 * Whether the Jarvis console may be served.
	 *
	 * @return bool
	 */
	public static function jarvis_enabled() {
		return self::enabled( self::JARVIS_ENABLED_OPTION );
	}

	/**
	 * Whether the Star Wars inspired console may be served.
	 *
	 * @return bool
	 */
	public static function star_wars_enabled() {
		return self::enabled( self::STAR_WARS_ENABLED_OPTION );
	}

	/**
	 * Whether the Toy Story inspired console may be served.
	 *
	 * @return bool
	 */
	public static function toy_story_enabled() {
		return self::enabled( self::TOY_STORY_ENABLED_OPTION );
	}

	/**
	 * Whether the Ghostbusters inspired console may be served.
	 *
	 * @return bool
	 */
	public static function ghostbusters_enabled() {
		return self::enabled( self::GHOSTBUSTERS_ENABLED_OPTION );
	}

	/**
	 * Whether the Back to the Future inspired console may be served.
	 *
	 * @return bool
	 */
	public static function back_to_the_future_enabled() {
		return self::enabled( self::BACK_TO_THE_FUTURE_ENABLED_OPTION );
	}

	/**
	 * Whether the Doctor Who inspired console may be served.
	 *
	 * @return bool
	 */
	public static function doctor_who_enabled() {
		return self::enabled( self::DOCTOR_WHO_ENABLED_OPTION );
	}

	/**
	 * Whether eligible viewers may receive the members panel.
	 *
	 * @return bool
	 */
	public static function members_panel_enabled() {
		return self::enabled( self::MEMBERS_PANEL_OPTION );
	}

	/**
	 * Whether a visitor may switch console sound on.
	 *
	 * Sound itself always starts off in the browser. This
	 * setting only decides whether the control exists.
	 *
	 * @return bool
	 */
	public static function sound_allowed() {
		return self::enabled( self::SOUND_ALLOWED_OPTION );
	}

	/**
	 * One whole number setting, clamped where it is read.
	 *
	 * A missing or blank option uses the default. Zero is
	 * kept where the caller allows it, for auto cycle off
	 * and for the two automatic count choices.
	 *
	 * @param string $option  Option name.
	 * @param int    $default Default value.
	 * @param int    $minimum Smallest allowed value.
	 * @param int    $maximum Largest allowed value.
	 * @return int
	 */
	public static function int_setting( $option, $default, $minimum, $maximum ) {
		$value = get_option( $option, false );
		if ( false === $value || '' === $value || ! is_scalar( $value ) || ! preg_match( '/^-?\d+$/', trim( (string) $value ) ) ) {
			$value = $default;
		}
		return max( $minimum, min( $maximum, (int) $value ) );
	}

	/**
	 * Every display setting in the shape themes consume.
	 *
	 * @return array
	 */
	public static function settings() {
		$max_attendance = trim( (string) get_option( self::MAX_ATTENDANCE_OPTION, '' ) );
		return array(
			'jarvis_enabled'       => self::jarvis_enabled(),
			'star_wars_enabled'    => self::star_wars_enabled(),
			'toy_story_enabled'    => self::toy_story_enabled(),
			'ghostbusters_enabled' => self::ghostbusters_enabled(),
			'back_to_the_future_enabled' => self::back_to_the_future_enabled(),
			'doctor_who_enabled'  => self::doctor_who_enabled(),
			'members_panel'        => self::members_panel_enabled(),
			'max_events'           => self::int_setting( self::MAX_EVENTS_OPTION, 12, 3, 12 ),
			'events_per_page'      => self::EVENTS_PER_PAGE,
			'auto_cycle_seconds'   => self::int_setting( self::AUTO_CYCLE_OPTION, 8, 0, 60 ),
			'sound_allowed'        => self::sound_allowed(),
			'season_year'          => self::int_setting( self::SEASON_YEAR_OPTION, 2027, 2000, 2100 ),
			'worthing_event_id'    => self::int_setting( self::WORTHING_EVENT_OPTION, 0, 0, 2147483647 ),
			'carnival_qty_override' => self::int_setting( self::CARNIVAL_QTY_OPTION, 0, 0, 500 ),
			'max_attendance'       => '' !== $max_attendance ? $max_attendance : __( 'Over 120', 'cosplay-event-attendees-manager' ),
			'max_attendance_year'  => self::int_setting( self::MAX_ATTENDANCE_YEAR_OPTION, 2025, 2000, 2100 ),
		);
	}

	/**
	 * Whether a stored date is a real calendar date.
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	private static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
			return false;
		}
		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * Whether a stored date counts as no date.
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	private static function empty_date( $value ) {
		return null === $value || '' === $value || '0000-00-00' === $value;
	}

	/**
	 * A stored planned month as YYYY-MM, or an empty string.
	 *
	 * The event save writes the first of a real month.
	 * Anything else is treated as no month rather than
	 * trusted, exactly as the members month view does.
	 *
	 * @param mixed $value Stored planned month.
	 * @return string
	 */
	private static function planned_month_key( $value ) {
		if ( ! self::valid_date( $value ) || '01' !== substr( $value, 8, 2 ) ) {
			return '';
		}
		return substr( $value, 0, 7 );
	}

	/**
	 * The event columns a console may read.
	 *
	 * Description is deliberately absent. A dated event
	 * description is public on its own page, but a planned
	 * description can be a member-safe summary, and no
	 * console needs either one.
	 *
	 * @return string SQL column list with the e alias.
	 */
	private static function event_columns() {
		return 'e.id, e.title, e.slug, e.event_type, e.location, e.postcode, e.cover_image_id, e.start_date, e.end_date, e.planned_month, e.status';
	}

	/**
	 * Dated console events: upcoming open or closed only.
	 *
	 * @return array Event rows.
	 */
	private static function dated_event_rows() {
		global $wpdb;
		$t     = CEAM_Database::get_table_names();
		$today = current_time( 'Y-m-d' );
		$rows  = (array) $wpdb->get_results(
			"SELECT " . self::event_columns() . " FROM {$t['events']} e
			WHERE e.status IN ('open','closed') AND e.start_date IS NOT NULL AND e.start_date <> '0000-00-00'
			ORDER BY e.start_date ASC, e.id ASC"
		);
		$events = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_date( $row->start_date ) ) {
				continue;
			}
			$end = self::empty_date( $row->end_date ) ? $row->start_date : $row->end_date;
			if ( ! self::valid_date( $end ) || $end < $row->start_date || $end < $today ) {
				continue;
			}
			$row->ceam_display_end = $end;
			$events[]              = $row;
		}
		return $events;
	}

	/**
	 * Planned console events under Simon's narrow exception.
	 *
	 * Open or closed, no exact dates, never a draft, and
	 * never an undated event converted from a private
	 * appearance enquiry. A planned month that has already
	 * passed is stale on a public screen and is omitted;
	 * the members month view still keeps it, unchanged.
	 *
	 * @return array Event rows.
	 */
	private static function planned_event_rows() {
		global $wpdb;
		$t    = CEAM_Database::get_table_names();
		$rows = (array) $wpdb->get_results(
			"SELECT " . self::event_columns() . " FROM {$t['events']} e
			WHERE e.status IN ('open','closed')
			AND (e.start_date IS NULL OR e.start_date = '0000-00-00')
			AND (e.end_date IS NULL OR e.end_date = '0000-00-00')
			AND NOT EXISTS (SELECT 1 FROM {$t['enquiries']} q WHERE q.converted_event_id = e.id)
			ORDER BY e.planned_month ASC, e.title ASC, e.id ASC"
		);
		$this_month = current_time( 'Y-m' );
		$events     = array();
		foreach ( $rows as $row ) {
			$month = self::planned_month_key( $row->planned_month );
			if ( '' !== $month && $month < $this_month ) {
				continue;
			}
			$row->ceam_display_month = $month;
			$events[]                = $row;
		}
		return $events;
	}

	/**
	 * Midnight at the start of an event date in site time.
	 *
	 * The offset travels with the contract, so a wall screen
	 * in another timezone still counts down to the site's
	 * event date rather than its own midnight.
	 *
	 * @param string $date Valid event start date.
	 * @return string ISO 8601 date and time.
	 */
	private static function countdown_target( $date ) {
		$target = date_create_immutable( $date . ' 00:00:00', wp_timezone() );
		return $target ? $target->format( 'c' ) : $date . 'T00:00:00';
	}

	/**
	 * One event in the shared display contract.
	 *
	 * A planned event carries null exact dates and a null
	 * countdown target by construction, so no theme can
	 * accidentally count down to the first of its month.
	 * It also carries no event page link, because planned
	 * events have no public event page.
	 *
	 * @param object $event   Event row.
	 * @param bool   $planned Whether this is a planned event.
	 * @return array
	 */
	private static function event_contract( $event, $planned ) {
		$cover = '';
		if ( ! empty( $event->cover_image_id ) ) {
			$cover = (string) wp_get_attachment_image_url( (int) $event->cover_image_id, 'medium_large' );
		}
		$month = $planned && isset( $event->ceam_display_month ) ? $event->ceam_display_month : '';
		if ( $planned ) {
			$date_label = '' !== $month
				? sprintf(
					/* translators: %s: planned month and year. */
					__( 'Planned %s', 'cosplay-event-attendees-manager' ),
					date_i18n( 'F Y', strtotime( $month . '-01 12:00:00' ) )
				)
				: __( 'Date to be confirmed', 'cosplay-event-attendees-manager' );
		} else {
			$start_label = date_i18n( get_option( 'date_format' ), strtotime( $event->start_date . ' 12:00:00' ) );
			$date_label  = $event->ceam_display_end === $event->start_date
				? $start_label
				: sprintf(
					/* translators: 1: first date, 2: last date. */
					__( '%1$s to %2$s', 'cosplay-event-attendees-manager' ),
					$start_label,
					date_i18n( get_option( 'date_format' ), strtotime( $event->ceam_display_end . ' 12:00:00' ) )
				);
		}
		return array(
			'title'            => (string) $event->title,
			'state'            => $planned ? 'unconfirmed' : 'confirmed',
			'state_label'      => $planned ? __( 'UNCONFIRMED', 'cosplay-event-attendees-manager' ) : __( 'CONFIRMED', 'cosplay-event-attendees-manager' ),
			'start_date'       => $planned ? null : $event->start_date,
			'end_date'         => $planned ? null : $event->ceam_display_end,
			'countdown_target' => $planned ? null : self::countdown_target( $event->start_date ),
			'planned_month'    => $planned && '' !== $month ? $month : null,
			'date_label'       => $date_label,
			'location'         => trim( (string) $event->location ),
			'postcode'         => trim( (string) $event->postcode ),
			'event_type'       => trim( (string) $event->event_type ),
			'cover_url'        => $cover,
			'url'              => $planned ? '' : CEAM_Public::get_public_event_url( $event ),
			'_sort'            => $planned ? ( '' !== $month ? $month . '-01' : '9999-12-31' ) : $event->start_date,
			'_planned'         => $planned ? 1 : 0,
			'_id'              => (int) $event->id,
		);
	}

	/**
	 * Compare two contract events before sort fields are removed.
	 *
	 * @param array $a First event.
	 * @param array $b Second event.
	 * @return int
	 */
	private static function compare_display_events( $a, $b ) {
		if ( $a['_sort'] !== $b['_sort'] ) {
			return $a['_sort'] < $b['_sort'] ? -1 : 1;
		}
		if ( $a['_planned'] !== $b['_planned'] ) {
			return $a['_planned'] < $b['_planned'] ? -1 : 1;
		}
		return $a['_id'] < $b['_id'] ? -1 : ( $a['_id'] > $b['_id'] ? 1 : 0 );
	}

	/**
	 * Console events in display order, capped by Settings.
	 *
	 * Dated and planned events share one order. A planned
	 * month sorts by that month without ever exposing the
	 * first as a date, a dated event wins a tie, and an
	 * event with no month closes the list.
	 *
	 * @param int $maximum Most events to carry.
	 * @return array Contract events.
	 */
	private static function display_events( $maximum ) {
		$events = array();
		foreach ( self::dated_event_rows() as $event ) {
			$events[] = self::event_contract( $event, false );
		}
		foreach ( self::planned_event_rows() as $event ) {
			$events[] = self::event_contract( $event, true );
		}
		usort( $events, array( __CLASS__, 'compare_display_events' ) );
		$events = array_slice( $events, 0, $maximum );
		foreach ( $events as $index => $event ) {
			unset( $events[ $index ]['_sort'], $events[ $index ]['_planned'], $events[ $index ]['_id'] );
		}
		return $events;
	}

	/**
	 * Events in one season year, without the display cap.
	 *
	 * A dated event counts in its start year whether it is
	 * open, closed or archived, so the season quantity does
	 * not shrink as the year passes. A planned event counts
	 * only where its planned month names the year and only
	 * under the same public console exception, so drafts,
	 * enquiry conversions and no-month events never count.
	 *
	 * @param int $year Season year.
	 * @return int
	 */
	private static function season_event_count( $year ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$t['events']} e WHERE
			(e.status IN ('open','closed','archived') AND e.start_date IS NOT NULL AND YEAR(e.start_date) = %d)
			OR (e.status IN ('open','closed')
				AND (e.start_date IS NULL OR e.start_date = '0000-00-00')
				AND (e.end_date IS NULL OR e.end_date = '0000-00-00')
				AND e.planned_month IS NOT NULL AND YEAR(e.planned_month) = %d
				AND NOT EXISTS (SELECT 1 FROM {$t['enquiries']} q WHERE q.converted_event_id = e.id))",
			$year,
			$year
		) );
	}

	/**
	 * Worthing Carnival rows by title, for the automatic counts.
	 *
	 * Both words must be in the title. The event ID setting
	 * exists for the next carnival if its title ever stops
	 * saying Worthing Carnival; the historical quantity has
	 * its own override for the same reason.
	 *
	 * @return array Event rows.
	 */
	private static function worthing_carnival_rows() {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT " . self::event_columns() . " FROM {$t['events']} e
			WHERE e.status IN ('open','closed','archived') AND e.title LIKE %s AND e.title LIKE %s
			AND e.start_date IS NOT NULL AND e.start_date <> '0000-00-00'
			ORDER BY e.start_date ASC, e.id ASC",
			'%' . $wpdb->esc_like( 'Worthing' ) . '%',
			'%' . $wpdb->esc_like( 'Carnival' ) . '%'
		) );
	}

	/**
	 * The next Worthing Carnival, or null.
	 *
	 * An administrator chosen event ID wins where it still
	 * names an upcoming open or closed dated event. Otherwise
	 * the soonest upcoming open or closed Worthing Carnival
	 * is used.
	 *
	 * @param array $settings Display settings.
	 * @return object|null
	 */
	private static function next_worthing_carnival( $settings ) {
		global $wpdb;
		$t     = CEAM_Database::get_table_names();
		$today = current_time( 'Y-m-d' );
		if ( $settings['worthing_event_id'] > 0 ) {
			$chosen = $wpdb->get_row( $wpdb->prepare(
				"SELECT " . self::event_columns() . " FROM {$t['events']} e WHERE e.id = %d AND e.status IN ('open','closed') LIMIT 1",
				$settings['worthing_event_id']
			) );
			if ( $chosen && self::valid_date( $chosen->start_date ) ) {
				$end = self::empty_date( $chosen->end_date ) ? $chosen->start_date : $chosen->end_date;
				if ( self::valid_date( $end ) && $end >= $today ) {
					return $chosen;
				}
			}
		}
		foreach ( self::worthing_carnival_rows() as $event ) {
			if ( ! in_array( $event->status, array( 'open', 'closed' ), true ) || ! self::valid_date( $event->start_date ) ) {
				continue;
			}
			$end = self::empty_date( $event->end_date ) ? $event->start_date : $event->end_date;
			if ( self::valid_date( $end ) && $end >= $today ) {
				return $event;
			}
		}
		return null;
	}

	/**
	 * Distinct confirmed characters for one event.
	 *
	 * The public event page definition, counted: active
	 * daily allocations on confirmed character
	 * registrations. Staff, pending and withdrawn
	 * registrations add nothing, and a character on two
	 * days or with two members counts once.
	 *
	 * @param int $event_id Event ID, or 0.
	 * @return int
	 */
	private static function confirmed_character_count( $event_id ) {
		if ( ! $event_id ) {
			return 0;
		}
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT da.character_id) FROM {$t['daily_allocations']} da
			INNER JOIN {$t['registrations']} r ON r.id = da.registration_id AND r.event_id = da.event_id AND r.user_id = da.user_id
			INNER JOIN {$t['characters']} c ON c.id = da.character_id
			WHERE da.event_id = %d AND da.status = 'active' AND r.status = 'confirmed' AND r.attendee_role = 'character'",
			$event_id
		) );
	}

	/**
	 * Worthing Carnivals already attended.
	 *
	 * Distinct years of finished Worthing Carnival events,
	 * so the quantity increments by itself after the next
	 * carnival and duplicate rows in one year cannot inflate
	 * it. The override setting is there if the archive and
	 * the real history ever disagree.
	 *
	 * @param array $settings Display settings.
	 * @return int
	 */
	private static function carnival_quantity( $settings ) {
		if ( $settings['carnival_qty_override'] > 0 ) {
			return $settings['carnival_qty_override'];
		}
		$today = current_time( 'Y-m-d' );
		$years = array();
		foreach ( self::worthing_carnival_rows() as $event ) {
			if ( ! self::valid_date( $event->start_date ) ) {
				continue;
			}
			$end = self::empty_date( $event->end_date ) ? $event->start_date : $event->end_date;
			if ( self::valid_date( $end ) && $end < $today ) {
				$years[ substr( $event->start_date, 0, 4 ) ] = true;
			}
		}
		return count( $years );
	}

	/**
	 * An English ordinal for a small positive number.
	 *
	 * @param int $number Number.
	 * @return string
	 */
	private static function ordinal( $number ) {
		$number = (int) $number;
		$last_two = $number % 100;
		if ( $last_two >= 11 && $last_two <= 13 ) {
			return $number . 'th';
		}
		$suffixes = array( 1 => 'st', 2 => 'nd', 3 => 'rd' );
		$last     = $number % 10;
		return $number . ( isset( $suffixes[ $last ] ) ? $suffixes[ $last ] : 'th' );
	}

	/**
	 * The one shared public display data contract.
	 *
	 * Jarvis consumes this now. Star Wars, Toy Story and
	 * later themes must consume the same array rather than
	 * querying events or counts for themselves. It carries
	 * no member data, no private dashboard aggregate, no
	 * enquiry data and no registration list.
	 *
	 * @return array
	 */
	public static function public_data() {
		$settings = self::settings();
		$next     = self::next_worthing_carnival( $settings );
		$quantity = self::carnival_quantity( $settings );
		$next_detail = __( 'Worthing Carnivals attended', 'cosplay-event-attendees-manager' );
		if ( $next ) {
			$next_detail = sprintf(
				/* translators: 1: next carnival year, 2: ordinal such as 9th. */
				__( '%1$s is the %2$s', 'cosplay-event-attendees-manager' ),
				substr( $next->start_date, 0, 4 ),
				self::ordinal( $quantity + 1 )
			);
		}
		return array(
			'schema_version' => 1,
			'generated_at'   => wp_date( 'c' ),
			'settings'       => array(
				'max_events'         => $settings['max_events'],
				'events_per_page'    => $settings['events_per_page'],
				'auto_cycle_seconds' => $settings['auto_cycle_seconds'],
				'sound_allowed'      => $settings['sound_allowed'],
			),
			'events'         => self::display_events( $settings['max_events'] ),
			'counts'         => array(
				array(
					'key'    => 'season_events',
					'label'  => sprintf(
						/* translators: %d: season year. */
						__( '%d Event Qty', 'cosplay-event-attendees-manager' ),
						$settings['season_year']
					),
					'value'  => (string) self::season_event_count( $settings['season_year'] ),
					'detail' => __( 'Confirmed and unconfirmed', 'cosplay-event-attendees-manager' ),
				),
				array(
					'key'    => 'worthing_characters',
					'label'  => __( 'Worthing Carnival Character Count', 'cosplay-event-attendees-manager' ),
					'value'  => (string) self::confirmed_character_count( $next ? (int) $next->id : 0 ),
					'detail' => $next ? (string) $next->title : __( 'No next carnival set', 'cosplay-event-attendees-manager' ),
				),
				array(
					'key'    => 'carnival_quantity',
					'label'  => __( 'Carnival Qty', 'cosplay-event-attendees-manager' ),
					'value'  => (string) $quantity,
					'detail' => $next_detail,
				),
				array(
					'key'    => 'max_attendance',
					'label'  => __( 'Max Character Attendance', 'cosplay-event-attendees-manager' ),
					'value'  => $settings['max_attendance'],
					'detail' => sprintf(
						/* translators: %d: parade year. */
						__( '%d parade', 'cosplay-event-attendees-manager' ),
						$settings['max_attendance_year']
					),
				),
			),
			'group'          => array(
				'name'    => 'Cosplay Allstars',
				'motto'   => __( 'Create. Inspire. Unite.', 'cosplay-event-attendees-manager' ),
				'history' => __( 'Mr No Stripe started in 2018, the first Worthing Carnival. Cosplay Allstars started in June 2024.', 'cosplay-event-attendees-manager' ),
				'growth'  => array(
					array( 'year' => 2018, 'value' => 3, 'label' => '3' ),
					array( 'year' => 2022, 'value' => 20, 'label' => '20' ),
					array( 'year' => 2023, 'value' => 39, 'label' => '39' ),
					array( 'year' => 2024, 'value' => 65, 'label' => '65' ),
					array( 'year' => 2025, 'value' => 120, 'label' => __( 'Over 120', 'cosplay-event-attendees-manager' ) ),
				),
			),
		);
	}

	/**
	 * Whether this viewer may receive the members panel.
	 *
	 * Active CEAM members and administrators only, through
	 * the registration gate, with inactive checked first.
	 * A logged in pending subscriber is a public visitor
	 * here.
	 *
	 * @return bool
	 */
	private static function viewer_may_see_members() {
		$user_id = get_current_user_id();
		return $user_id > 0 && ! CEAM_Members::is_member_inactive( $user_id ) && CEAM_Public::user_can_register( $user_id );
	}

	/**
	 * A member's genuine favourite cosplay name, or blank.
	 *
	 * The stored choice counts only while it is still an
	 * active claim. The personal name wins where set. No
	 * favourite is invented from card order.
	 *
	 * @param int $user_id Member user ID.
	 * @return string
	 */
	private static function favourite_cosplay( $user_id ) {
		$favourite_id = absint( get_user_meta( $user_id, CEAM_Member_Portal::FAVOURITE_CHARACTER_META, true ) );
		if ( ! $favourite_id ) {
			return '';
		}
		global $wpdb;
		$t   = CEAM_Database::get_table_names();
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT c.character_name, mc.personal_name FROM {$t['member_characters']} mc
			INNER JOIN {$t['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND mc.character_id = %d AND c.status = 'active' LIMIT 1",
			$user_id,
			$favourite_id
		) );
		if ( ! $row ) {
			return '';
		}
		$personal = isset( $row->personal_name ) ? trim( (string) $row->personal_name ) : '';
		return '' !== $personal ? $personal : (string) $row->character_name;
	}

	/**
	 * Random member profiles for an eligible viewer only.
	 *
	 * The audience is proved again inside this method, so a
	 * future theme cannot leak the panel by calling it for
	 * a visitor. Profiles must carry an explicit Public or
	 * Members only visibility: Private, missing and unknown
	 * values are all excluded, with no default visibility
	 * fallback. Inactive members and accounts without the
	 * CEAM member role are excluded. Only display name,
	 * local profile photo, genuine favourite cosplay, bio
	 * and profile link are returned. Email, town, postcode,
	 * history, registrations and approval state are never
	 * read for the panel. A missing photo stays missing
	 * rather than calling Gravatar or another service.
	 *
	 * @return array
	 */
	private static function members_panel_data() {
		if ( ! self::members_panel_enabled() || ! self::viewer_may_see_members() ) {
			return array();
		}
		$ids = array_map( 'intval', (array) get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) ) );
		shuffle( $ids );
		$members = array();
		foreach ( $ids as $user_id ) {
			$visibility = get_user_meta( $user_id, 'ceam_profile_visibility', true );
			if ( ! in_array( $visibility, array( 'public', 'members' ), true ) || CEAM_Members::is_member_inactive( $user_id ) ) {
				continue;
			}
			$user = get_userdata( $user_id );
			if ( ! $user || '' === trim( (string) $user->display_name ) ) {
				continue;
			}
			$photo    = '';
			$photo_id = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) );
			if ( $photo_id ) {
				$photo = (string) wp_get_attachment_image_url( $photo_id, 'medium' );
			}
			$members[] = array(
				'name'      => (string) $user->display_name,
				'photo_url' => $photo,
				'favourite' => self::favourite_cosplay( $user_id ),
				'bio'       => trim( wp_strip_all_tags( (string) get_user_meta( $user_id, 'ceam_biography', true ) ) ),
				'url'       => CEAM_Member_Portal::get_member_detail_url( $user_id, (string) $user->user_nicename ),
			);
			if ( count( $members ) >= self::MEMBER_PANEL_LIMIT ) {
				break;
			}
		}
		return $members;
	}

	/**
	 * An asset URL versioned by file modification time.
	 *
	 * @param string $relative_path Path inside the plugin.
	 * @return string
	 */
	private static function asset_url( $relative_path ) {
		$mtime = @filemtime( CEAM_PATH . $relative_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file falls back to the plugin version.
		return add_query_arg( 'ver', false !== $mtime ? (string) $mtime : CEAM_VERSION, CEAM_URL . $relative_path );
	}

	/**
	 * Send a small standalone refusal document and stop.
	 *
	 * A switched off or unknown console is a normal state
	 * and carries no fault code. A database that is not
	 * ready is a real problem and keeps CEAM-GEN-003.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Plain message.
	 * @return void
	 */
	private static function refuse( $status, $message ) {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html__( 'Cosplay Allstars display', 'cosplay-event-attendees-manager' ) . '</title></head><body><main><h1>' . esc_html__( 'Cosplay Allstars display', 'cosplay-event-attendees-manager' ) . '</h1><p>' . esc_html( $message ) . '</p><p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ) . '</a></p></main></body></html>';
		exit;
	}

	/**
	 * Serve a display console request.
	 *
	 * Jarvis, the Star Wars inspired console, the Toy Story
	 * inspired console, the Ghostbusters inspired console and
	 * the Back to the Future inspired console share this gate,
	 * then Star Wars, Toy Story, Ghostbusters and Back to the
	 * Future hand over to their own renderers below
	 * and Jarvis continues exactly as it did in 0.62.1. The document has bundled CSS
	 * and JavaScript, no theme and no wp_head. Its one external
	 * dependency is Google Fonts for the prototype Orbitron,
	 * Rajdhani and Share Tech Mono type. Member data is added
	 * only where the server
	 * gate allows it, and no-cache headers are sent either
	 * way.
	 *
	 * @return void
	 */
	public static function handle_request() {
		$theme = get_query_var( self::QUERY_VAR );
		if ( '' === $theme || null === $theme ) {
			return;
		}
		$theme = is_scalar( $theme ) ? sanitize_key( $theme ) : '';
		if ( ( 'jarvis' !== $theme && 'star-wars' !== $theme && 'toy-story' !== $theme && 'ghostbusters' !== $theme && 'back-to-the-future' !== $theme && 'doctor-who' !== $theme ) || ( 'jarvis' === $theme && ! self::jarvis_enabled() ) || ( 'star-wars' === $theme && ! self::star_wars_enabled() ) || ( 'toy-story' === $theme && ! self::toy_story_enabled() ) || ( 'ghostbusters' === $theme && ! self::ghostbusters_enabled() ) || ( 'back-to-the-future' === $theme && ! self::back_to_the_future_enabled() ) || ( 'doctor-who' === $theme && ! self::doctor_who_enabled() ) ) {
			self::refuse( 404, __( 'That display is not available.', 'cosplay-event-attendees-manager' ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			self::refuse( 503, CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The display is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) );
		}
		if ( 'star-wars' === $theme ) {
			self::render_star_wars();
		}
		if ( 'toy-story' === $theme ) {
			self::render_toy_story();
		}
		if ( 'ghostbusters' === $theme ) {
			self::render_ghostbusters();
		}
		if ( 'back-to-the-future' === $theme ) {
			self::render_back_to_the_future();
		}
		if ( 'doctor-who' === $theme ) {
			self::render_doctor_who();
		}

		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::JARVIS_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'A full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'R.E.G.G.I.E. Jarvis Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@500;700;900&amp;family=Rajdhani:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-jarvis.css' ) ); ?>">
</head>
<body>
<main class="ceam-jarvis" id="ceam-jarvis">
	<header class="ceam-jarvis-strip">
		<div class="ceam-jarvis-brand"><strong>R.E.G.G.I.E.</strong><span><?php esc_html_e( 'Cosplay Allstars display system', 'cosplay-event-attendees-manager' ); ?></span></div>
		<p class="ceam-jarvis-motto" id="ceam-jarvis-motto"></p>
		<p class="ceam-jarvis-online"><span aria-hidden="true"></span><?php esc_html_e( 'SYSTEM ONLINE', 'cosplay-event-attendees-manager' ); ?></p>
	</header>

	<div class="ceam-jarvis-grid">
		<section class="ceam-jarvis-panel ceam-jarvis-events" aria-labelledby="ceam-jarvis-events-title">
			<div class="ceam-jarvis-panel-head">
				<h2 class="ceam-title" id="ceam-jarvis-events-title"><?php esc_html_e( 'Event targets', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-jarvis-event-range"></span>
			</div>
			<div id="ceam-jarvis-event-list"></div>
			<div class="ceam-jarvis-pager">
				<button type="button" id="ceam-jarvis-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-jarvis-event-page"></span>
				<button type="button" id="ceam-jarvis-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-jarvis-intel" id="ceam-jarvis-intel"></div>
		</section>

		<section class="ceam-jarvis-centre" aria-label="<?php esc_attr_e( 'Jarvis core and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-jarvis-panel ceam-jarvis-core-panel">
				<div class="ceam-jarvis-stage">
					<canvas id="ceam-jarvis-core" aria-hidden="true"></canvas>
					<div class="ceam-jarvis-readout">
						<p id="ceam-jarvis-greeting"></p>
						<p class="ceam-jarvis-clock" id="ceam-jarvis-clock"></p>
						<p id="ceam-jarvis-date"></p>
						<p class="ceam-jarvis-core-motto"><?php esc_html_e( 'CREATE. INSPIRE. UNITE.', 'cosplay-event-attendees-manager' ); ?></p>
					</div>
				</div>
				<p class="ceam-jarvis-voice"><strong>R.E.G.G.I.E.</strong> <span id="ceam-jarvis-status"></span></p>
				<canvas id="ceam-jarvis-wave" aria-hidden="true"></canvas>
			</div>
			<div class="ceam-jarvis-panel ceam-jarvis-target">
				<p class="ceam-jarvis-lock" id="ceam-jarvis-lock"></p>
				<h1 id="ceam-jarvis-target-title"></h1>
				<p id="ceam-jarvis-target-meta"></p>
				<div class="ceam-jarvis-countdown" id="ceam-jarvis-countdown"></div>
			</div>
		</section>

		<aside class="ceam-jarvis-side">
			<section class="ceam-jarvis-panel" aria-labelledby="ceam-jarvis-counts-title">
				<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-counts-title"><?php esc_html_e( 'Allstar intel', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div class="ceam-jarvis-counts" id="ceam-jarvis-counts"></div>
				<p class="ceam-jarvis-history" id="ceam-jarvis-history"></p>
			</section>
			<section class="ceam-jarvis-panel" aria-labelledby="ceam-jarvis-growth-title">
				<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-jarvis-growth"></div>
			</section>
			<section class="ceam-jarvis-panel" aria-labelledby="ceam-jarvis-feed-title">
				<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-feed-title"><?php esc_html_e( 'System feed', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-jarvis-feed" id="ceam-jarvis-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-jarvis-bottom">
		<section class="ceam-jarvis-panel ceam-jarvis-character" aria-labelledby="ceam-jarvis-character-title">
			<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-character-title"><?php esc_html_e( 'Character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-jarvis-character"></div>
		</section>
		<section class="ceam-jarvis-panel ceam-jarvis-members" id="ceam-jarvis-members-panel" aria-labelledby="ceam-jarvis-members-title" hidden>
			<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-jarvis-member"></div>
			<button type="button" id="ceam-jarvis-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-jarvis-panel ceam-jarvis-controls" aria-labelledby="ceam-jarvis-controls-title">
			<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-controls-title"><?php esc_html_e( 'Display controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<button type="button" id="ceam-jarvis-wake"><?php esc_html_e( 'Wake the core', 'cosplay-event-attendees-manager' ); ?></button>
			<button type="button" id="ceam-jarvis-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-jarvis-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-jarvis-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-jarvis-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-jarvis-generated"></span></footer>
</main>
<script type="application/json" id="ceam-jarvis-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-jarvis.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Serve the Star Wars inspired console (0.63.0).
	 *
	 * The second skin over public_data(), and nothing more:
	 * the same events, four counts, corrected history and
	 * display settings Jarvis receives, plus the same
	 * members_panel_data() behind the same server gate, so a
	 * logged out response carries no member data here either.
	 * No events or counts query runs for this theme.
	 *
	 * Inspired, not copied. The two emblems below are
	 * original inline SVG drawn for CEAM, an orange chevron
	 * ring and a red hexagon ring, never an official Imperial
	 * or Resistance logo, and the radar fighters in the
	 * script are original twin panel and four wing outlines
	 * in canvas code, with no still, artwork or traced asset.
	 *
	 * Type: Rajdhani and Share Tech Mono from Google Fonts
	 * carry every event name, date and venue, so the facts
	 * stay readable. Star Jedi and Aurebesh Bold are embedded
	 * as base64 WOFF2 in the console stylesheet, because the
	 * snapshot workflow carries UTF-8 only. Star Jedi is used
	 * sparingly for headings, shown in its cleaner lowercase
	 * letterforms while the readable words stay in the
	 * document, and Aurebesh is decorative labelling only,
	 * hidden from screen readers beside plain text headings.
	 * Licences are recorded in the Admin Help. No direct font
	 * download is offered beyond normal webfont loading.
	 *
	 * The Mr No Stripe hologram is a binary image, so like
	 * Sir Reginald it belongs in the Media Library with its
	 * address in Settings. An empty setting shows the
	 * character file without an image, never a crude drawing.
	 *
	 * @return void
	 */
	private static function render_star_wars() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::STAR_WARS_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Mr No Stripe', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'The trooper who started it all', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'A Stormtrooper from A New Hope with no blue tube stripes, which is exactly where the name came from. Mr No Stripe started in 2018, the first Worthing Carnival, with 3 participants.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'No blue tube stripes', 'cosplay-event-attendees-manager' ),
				__( 'First Worthing Carnival, 2018', 'cosplay-event-attendees-manager' ),
				__( 'Cosplay Allstars started in June 2024', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Star Wars Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-star-wars.css' ) ); ?>">
</head>
<body>
<main class="ceam-sw" id="ceam-sw" data-faction="rebel">
	<header class="ceam-sw-strip">
		<div class="ceam-sw-brand">
			<span class="ceam-sw-emblem" aria-hidden="true">
				<svg class="ceam-sw-emblem-rebel" viewBox="0 0 64 64" focusable="false"><circle cx="32" cy="32" r="28" fill="none" stroke="currentColor" stroke-width="3"/><path d="M12 40 L32 20 L52 40 L44 40 L32 29 L20 40 Z" fill="currentColor"/><path d="M20 49 L32 38 L44 49 L38 49 L32 44 L26 49 Z" fill="currentColor"/><rect x="29" y="8" width="6" height="9" fill="currentColor"/></svg>
				<svg class="ceam-sw-emblem-imperial" viewBox="0 0 64 64" focusable="false"><path d="M32 4 L56 18 L56 46 L32 60 L8 46 L8 18 Z" fill="none" stroke="currentColor" stroke-width="3"/><circle cx="32" cy="32" r="9" fill="none" stroke="currentColor" stroke-width="3"/><path d="M32 12 L32 21 M32 43 L32 52 M13 22 L21 27 M43 37 L51 42 M51 22 L43 27 M21 37 L13 42" stroke="currentColor" stroke-width="4"/></svg>
			</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-sw-subtitle"><?php esc_html_e( 'Rebel mission computer', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-sw-motto"><span class="ceam-sw-aurebesh" aria-hidden="true">create inspire unite</span><span id="ceam-sw-motto"></span></p>
		<p class="ceam-sw-online"><span aria-hidden="true"></span><span id="ceam-sw-online-label"><?php esc_html_e( 'TARGETING COMPUTER ONLINE', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-sw-grid">
		<section class="ceam-sw-panel ceam-sw-events" aria-labelledby="ceam-sw-events-title">
			<div class="ceam-sw-panel-head">
				<h2 id="ceam-sw-events-title"><?php esc_html_e( 'Mission targets', 'cosplay-event-attendees-manager' ); ?></h2>
				<span class="ceam-sw-aurebesh" aria-hidden="true">missions</span>
				<span id="ceam-sw-event-range"></span>
			</div>
			<div id="ceam-sw-event-list"></div>
			<div class="ceam-sw-pager">
				<button type="button" id="ceam-sw-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-sw-event-page"></span>
				<button type="button" id="ceam-sw-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-sw-intel" id="ceam-sw-intel"></div>
		</section>

		<section class="ceam-sw-centre" aria-label="<?php esc_attr_e( 'Targeting radar and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-sw-panel ceam-sw-radar-panel">
				<div class="ceam-sw-stage">
					<canvas id="ceam-sw-radar" aria-hidden="true"></canvas>
					<div class="ceam-sw-readout">
						<p id="ceam-sw-clock-label"><?php esc_html_e( 'MISSION CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
						<p class="ceam-sw-clock" id="ceam-sw-clock"></p>
						<p id="ceam-sw-date"></p>
					</div>
				</div>
				<p class="ceam-sw-legend"><?php esc_html_e( 'Radar contacts: twin panel fighter and four wing fighter, original outlines drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-sw-voice"><strong id="ceam-sw-droid-name">R2-CEAM</strong> <span id="ceam-sw-status"></span></p>
			</div>
			<div class="ceam-sw-panel ceam-sw-target">
				<p class="ceam-sw-lock" id="ceam-sw-lock"></p>
				<h1 id="ceam-sw-target-title"></h1>
				<p id="ceam-sw-target-meta"></p>
				<div class="ceam-sw-countdown" id="ceam-sw-countdown"></div>
			</div>
		</section>

		<aside class="ceam-sw-side">
			<section class="ceam-sw-panel" aria-labelledby="ceam-sw-counts-title">
				<div class="ceam-sw-panel-head"><h2 id="ceam-sw-counts-title"><?php esc_html_e( 'Fleet intel', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">intel</span></div>
				<div class="ceam-sw-counts" id="ceam-sw-counts"></div>
				<p class="ceam-sw-history" id="ceam-sw-history"></p>
			</section>
			<section class="ceam-sw-panel" aria-labelledby="ceam-sw-growth-title">
				<div class="ceam-sw-panel-head"><h2 id="ceam-sw-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">parade</span></div>
				<div id="ceam-sw-growth"></div>
			</section>
			<section class="ceam-sw-panel" aria-labelledby="ceam-sw-feed-title">
				<div class="ceam-sw-panel-head"><h2 id="ceam-sw-feed-title"><?php esc_html_e( 'Droid feed', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">droid</span></div>
				<ul class="ceam-sw-feed" id="ceam-sw-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-sw-bottom">
		<section class="ceam-sw-panel ceam-sw-character" aria-labelledby="ceam-sw-character-title">
			<div class="ceam-sw-panel-head"><h2 id="ceam-sw-character-title"><?php esc_html_e( 'Hologram character file', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">hologram</span></div>
			<div id="ceam-sw-character"></div>
		</section>
		<section class="ceam-sw-panel ceam-sw-members" id="ceam-sw-members-panel" aria-labelledby="ceam-sw-members-title" hidden>
			<div class="ceam-sw-panel-head"><h2 id="ceam-sw-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-sw-member"></div>
			<button type="button" id="ceam-sw-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-sw-panel ceam-sw-controls" aria-labelledby="ceam-sw-controls-title">
			<div class="ceam-sw-panel-head"><h2 id="ceam-sw-controls-title"><?php esc_html_e( 'Cockpit controls', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">cockpit</span></div>
			<div class="ceam-sw-factions" role="group" aria-label="<?php esc_attr_e( 'Console faction', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-sw-faction-rebel" aria-pressed="true"><?php esc_html_e( 'Rebel orange', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-sw-faction-imperial" aria-pressed="false"><?php esc_html_e( 'Imperial red', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-sw-punch"><?php esc_html_e( 'Punch it', 'cosplay-event-attendees-manager' ); ?></button>
			<button type="button" id="ceam-sw-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-sw-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-sw-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-sw-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Star Wars product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-sw-generated"></span></footer>
</main>
<script type="application/json" id="ceam-sw-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-star-wars.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Serve the Toy Story inspired console (0.64.0).
	 *
	 * The third skin over public_data(), and nothing more:
	 * the same events, four counts, corrected history and
	 * display settings Jarvis and Star Wars receive, plus the
	 * same members_panel_data() behind the same server gate,
	 * so a logged out response carries no member data here
	 * either. No events or counts query runs for this theme,
	 * and no count is hard coded in the skin.
	 *
	 * Inspired, not copied. The cloud wallpaper and the boot
	 * below are original inline SVG drawn for CEAM, and the
	 * claw machine in the script is original canvas code,
	 * with no official logo, still, character artwork or
	 * traced asset. The drawing tablet and the spelling toy
	 * are generic toys and carry no brand name.
	 *
	 * Type: Fredoka, Nunito and Space Mono from Google Fonts,
	 * all open source under the SIL Open Font License.
	 * Fredoka carries the toy headings and numbers, Nunito
	 * every event name, date and venue, and Space Mono the
	 * spelling toy screen and small labels, so the facts stay
	 * readable. Google Fonts is the console's one external
	 * dependency, recorded in the Admin Help.
	 *
	 * The Sir Reginald wind-up toy is a binary image, so like
	 * the other character files it belongs in the Media
	 * Library with its address in Settings. An empty setting
	 * shows the character file without an image, never a
	 * crude drawing.
	 *
	 * 0.64.1: a double tap or double click on the machine
	 * drops the claw too, because on a phone the button is a
	 * long scroll from the machine and the grab was over by
	 * the time a visitor scrolled back. Simon ruled that with
	 * a double tap the button can stay where it is, so Drop
	 * the Claw is neither moved nor duplicated, and one small
	 * hint under the machine says so. The script owns the
	 * gesture; no fact, query or setting changes.
	 *
	 * @return void
	 */
	private static function render_toy_story() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::TOY_STORY_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor, wind-up edition', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'Sir Reginald as a wind-up toy for the display. The real Sir Reginald is a full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Brass wind-up key, for display only', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light">
<title><?php esc_html_e( 'Cosplay Allstars Toy Story Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&amp;family=Nunito:wght@400;600;700;800&amp;family=Space+Mono:wght@400;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-toy-story.css' ) ); ?>">
</head>
<body>
<svg class="ceam-toy-wallpaper" aria-hidden="true" focusable="false"><defs><g id="ceam-toy-cloud" fill="#ffffff"><ellipse cx="78" cy="72" rx="62" ry="20"/><circle cx="50" cy="60" r="24"/><circle cx="82" cy="48" r="31"/><circle cx="112" cy="61" r="22"/></g><pattern id="ceam-toy-clouds" width="330" height="220" patternUnits="userSpaceOnUse"><use href="#ceam-toy-cloud"/><use href="#ceam-toy-cloud" transform="translate(178 112) scale(.82)"/></pattern></defs><rect width="100%" height="100%" fill="url(#ceam-toy-clouds)"/></svg>
<main class="ceam-toy" id="ceam-toy" data-mode="cowboy">
	<header class="ceam-toy-strip">
		<div class="ceam-toy-brand">
			<span class="ceam-toy-badge" aria-hidden="true">CA</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-toy-subtitle"><?php esc_html_e( 'Cowboy toy box', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-toy-motto"><span id="ceam-toy-motto"></span></p>
		<p class="ceam-toy-online"><span aria-hidden="true"></span><span id="ceam-toy-online-label"><?php esc_html_e( 'TOY BOX OPEN', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-toy-grid">
		<section class="ceam-toy-panel ceam-toy-events" aria-labelledby="ceam-toy-events-title">
			<div class="ceam-toy-panel-head">
				<h2 id="ceam-toy-events-title"><?php esc_html_e( 'Round up the events', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-toy-event-range"></span>
			</div>
			<div id="ceam-toy-event-list"></div>
			<div class="ceam-toy-pager">
				<button type="button" id="ceam-toy-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-toy-event-page"></span>
				<button type="button" id="ceam-toy-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-toy-intel" id="ceam-toy-intel"></div>
		</section>

		<section class="ceam-toy-centre" aria-label="<?php esc_attr_e( 'Claw machine and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-toy-panel ceam-toy-machine-panel">
				<div class="ceam-toy-stage">
					<canvas id="ceam-toy-claw" aria-hidden="true"></canvas>
				</div>
				<p class="ceam-toy-claw-hint"><?php esc_html_e( 'Double tap or double click the machine to drop the claw.', 'cosplay-event-attendees-manager' ); ?></p>
				<div class="ceam-toy-readout">
					<p id="ceam-toy-clock-label"><?php esc_html_e( 'BEDROOM CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-toy-clock" id="ceam-toy-clock"></p>
					<p id="ceam-toy-date"></p>
				</div>
				<p class="ceam-toy-legend"><?php esc_html_e( 'The claw machine carries a numbered capsule for each event on this page, with the chosen capsule ringed in the lights. An unconfirmed capsule carries a question mark. Original artwork drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-toy-voice"><strong id="ceam-toy-host-name"><?php esc_html_e( 'SHERIFF SIR REGINALD', 'cosplay-event-attendees-manager' ); ?></strong> <span id="ceam-toy-status"></span></p>
			</div>
			<div class="ceam-toy-tablet">
				<div class="ceam-toy-tablet-screen">
					<p class="ceam-toy-lock" id="ceam-toy-lock"></p>
					<h1 id="ceam-toy-target-title"></h1>
					<p id="ceam-toy-target-meta"></p>
					<div class="ceam-toy-countdown" id="ceam-toy-countdown"></div>
				</div>
				<span class="ceam-toy-knob ceam-toy-knob-left" aria-hidden="true"></span>
				<p class="ceam-toy-tablet-word" aria-hidden="true"><?php esc_html_e( 'DRAW THE CARNIVAL', 'cosplay-event-attendees-manager' ); ?></p>
				<span class="ceam-toy-knob ceam-toy-knob-right" aria-hidden="true"></span>
			</div>
		</section>

		<aside class="ceam-toy-side">
			<section class="ceam-toy-panel ceam-toy-menu" aria-labelledby="ceam-toy-counts-title">
				<div class="ceam-toy-panel-head"><h2 id="ceam-toy-counts-title"><?php esc_html_e( 'Toy order menu', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-toy-counts"></div>
				<p class="ceam-toy-history" id="ceam-toy-history"></p>
				<svg class="ceam-toy-boot" viewBox="0 0 340 162" role="img" aria-label="<?php esc_attr_e( 'A toy cowboy boot marked Cosplay Allstars', 'cosplay-event-attendees-manager' ); ?>" focusable="false"><path d="M62 22 C48 8 44 4 50 2 C60 0 66 10 68 20 Z M128 20 C132 8 140 0 148 3 C154 6 146 12 136 24 Z" fill="#64401f"/><path d="M58 12 L138 12 L132 76 C130 92 144 100 172 105 L240 111 C280 115 306 118 310 126 L54 126 C56 88 56 48 58 12 Z" fill="#a9713d" stroke="#4a2c12" stroke-width="3"/><path d="M58 12 L138 12 L133 82 L59 82 C57 58 57 34 58 12 Z" fill="#1d7a72" stroke="#123f3b" stroke-width="3"/><path d="M58 12 L138 12 L137 26 L58 26 Z" fill="#c73e2e"/><g fill="none" stroke="#fff3d6" stroke-width="2.5" stroke-dasharray="5 4"><path d="M72 76 C70 52 84 44 98 34 C112 44 126 52 124 76"/><path d="M82 76 C82 60 90 54 98 48 C106 54 114 60 114 76"/><path d="M214 108 C226 100 244 104 252 114"/><path d="M66 88 L128 88"/></g><circle cx="98" cy="62" r="7" fill="#ffd94d" stroke="#8a5a00" stroke-width="2"/><path d="M54 126 L310 126 L306 146 L112 146 L106 136 L94 136 L90 158 L56 158 Z" fill="#4a2c12"/><text x="204" y="141" text-anchor="middle" font-family="Fredoka, Nunito, sans-serif" font-size="16" font-weight="600" letter-spacing="1" fill="#fff3d6">Cosplay Allstars</text></svg>
			</section>
			<section class="ceam-toy-panel" aria-labelledby="ceam-toy-growth-title">
				<div class="ceam-toy-panel-head"><h2 id="ceam-toy-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-toy-growth"></div>
			</section>
			<section class="ceam-toy-panel ceam-toy-spelling" aria-labelledby="ceam-toy-feed-title">
				<div class="ceam-toy-panel-head"><h2 id="ceam-toy-feed-title"><?php esc_html_e( 'Spelling toy', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-toy-feed" id="ceam-toy-feed"></ul>
				<div class="ceam-toy-tiles" aria-hidden="true"><span>C</span><span>R</span><span>E</span><span>A</span><span>T</span><span>E</span><span>!</span></div>
			</section>
		</aside>
	</div>

	<div class="ceam-toy-bottom">
		<section class="ceam-toy-panel ceam-toy-character" aria-labelledby="ceam-toy-character-title">
			<div class="ceam-toy-panel-head"><h2 id="ceam-toy-character-title"><?php esc_html_e( 'Wind-up character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-toy-character"></div>
		</section>
		<section class="ceam-toy-panel ceam-toy-members" id="ceam-toy-members-panel" aria-labelledby="ceam-toy-members-title" hidden>
			<div class="ceam-toy-panel-head"><h2 id="ceam-toy-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-toy-member"></div>
			<button type="button" id="ceam-toy-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-toy-panel ceam-toy-controls" aria-labelledby="ceam-toy-controls-title">
			<div class="ceam-toy-panel-head"><h2 id="ceam-toy-controls-title"><?php esc_html_e( 'Toy box controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div class="ceam-toy-modes" role="group" aria-label="<?php esc_attr_e( 'Console mode', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-toy-mode-cowboy" aria-pressed="true"><?php esc_html_e( 'Cowboy', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-toy-mode-ranger" aria-pressed="false"><?php esc_html_e( 'Space ranger', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-toy-drop"><?php esc_html_e( 'Drop the Claw', 'cosplay-event-attendees-manager' ); ?></button>
			<button type="button" id="ceam-toy-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-toy-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-toy-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-toy-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Toy Story product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-toy-generated"></span></footer>
</main>
<script type="application/json" id="ceam-toy-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-toy-story.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}
	/**
	 * Serve the Ghostbusters inspired console (0.65.0).
	 *
	 * The fourth skin over the same contract: public_data()
	 * and the server gated members_panel_data(), nothing else
	 * for facts, no events or counts query of its own and no
	 * count hard coded in the skin. The call log, containment
	 * unit, spectral meter, countdown timer, station
	 * inventory, glass parade growth tubes and dispatch log
	 * are presentation only. The meter is decorative: it
	 * reacts to which event is chosen and measures nothing
	 * real. Planned events stay UNCONFIRMED with a planned
	 * month only and no countdown.
	 *
	 * Inspired, not copied. The containment unit, meter,
	 * canisters, spectre and stream in the script are
	 * original canvas code drawn for CEAM, with no official
	 * logo, still, character artwork, traced asset, branded
	 * equipment name or film catchphrase.
	 *
	 * Type: Black Ops One, Barlow and Share Tech Mono from
	 * Google Fonts, all open source under the SIL Open Font
	 * License. Black Ops One carries the stencilled station
	 * headings, Barlow every event name, date and venue, and
	 * Share Tech Mono the dispatch log and small labels, so
	 * the facts stay readable. The display font Simon
	 * supplied was checked and found free for personal use
	 * only, so it is not used, embedded or copied. Google
	 * Fonts is the console's one external dependency,
	 * recorded in the Admin Help.
	 *
	 * Simon's claw lesson is built in from the start: the
	 * Start the Containment Stream button sits directly
	 * under the unit, so on a phone the button and the
	 * animation are on screen together, and a double tap or
	 * double click on the unit starts the same stream. The
	 * button remains the primary control.
	 *
	 * The Sir Reginald containment picture is a binary image,
	 * so like the other character files it belongs in the
	 * Media Library with its address in Settings. An empty
	 * setting shows the character file without an image,
	 * never a crude drawing.
	 *
	 * @return void
	 */
	private static function render_ghostbusters() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::GHOSTBUSTERS_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor, night duty', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'Sir Reginald on containment duty for the display. The real Sir Reginald is a full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Containment duty, for display only', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Ghostbusters Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Black+Ops+One&amp;family=Barlow:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-ghostbusters.css' ) ); ?>">
</head>
<body>
<main class="ceam-ghost" id="ceam-ghost" data-mode="containment">
	<header class="ceam-ghost-strip">
		<div class="ceam-ghost-brand">
			<span class="ceam-ghost-badge" aria-hidden="true">CA</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-ghost-subtitle"><?php esc_html_e( 'Firehouse containment console', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-ghost-motto"><span id="ceam-ghost-motto"></span></p>
		<p class="ceam-ghost-online"><span aria-hidden="true"></span><span id="ceam-ghost-online-label"><?php esc_html_e( 'CONTAINMENT STEADY', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-ghost-grid">
		<section class="ceam-ghost-panel ceam-ghost-events" aria-labelledby="ceam-ghost-events-title">
			<div class="ceam-ghost-panel-head">
				<h2 id="ceam-ghost-events-title"><?php esc_html_e( 'Call log', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-ghost-event-range"></span>
			</div>
			<div id="ceam-ghost-event-list"></div>
			<div class="ceam-ghost-pager">
				<button type="button" id="ceam-ghost-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-ghost-event-page"></span>
				<button type="button" id="ceam-ghost-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-ghost-intel" id="ceam-ghost-intel"></div>
		</section>

		<section class="ceam-ghost-centre" aria-label="<?php esc_attr_e( 'Containment unit and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-ghost-panel ceam-ghost-unit-panel">
				<div class="ceam-ghost-stage">
					<canvas id="ceam-ghost-unit" aria-hidden="true"></canvas>
				</div>
				<button type="button" id="ceam-ghost-stream"><?php esc_html_e( 'Start the Containment Stream', 'cosplay-event-attendees-manager' ); ?></button>
				<p class="ceam-ghost-unit-hint"><?php esc_html_e( 'Or double tap or double click the unit.', 'cosplay-event-attendees-manager' ); ?></p>
				<div class="ceam-ghost-readout">
					<p id="ceam-ghost-clock-label"><?php esc_html_e( 'STATION CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-ghost-clock" id="ceam-ghost-clock"></p>
					<p id="ceam-ghost-date"></p>
				</div>
				<p class="ceam-ghost-legend"><?php esc_html_e( 'The containment unit carries a numbered canister for each event on this page, with the spectre over the chosen canister and a question mark on an unconfirmed one. The spectral meter is decorative and reacts to the chosen call. Original artwork drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-ghost-voice"><strong id="ceam-ghost-host-name"><?php esc_html_e( 'SIR REGINALD, NIGHT DUTY', 'cosplay-event-attendees-manager' ); ?></strong> <span id="ceam-ghost-status"></span></p>
			</div>
			<div class="ceam-ghost-timer">
				<p class="ceam-ghost-lock" id="ceam-ghost-lock"></p>
				<h1 id="ceam-ghost-target-title"></h1>
				<p id="ceam-ghost-target-meta"></p>
				<div class="ceam-ghost-countdown" id="ceam-ghost-countdown"></div>
			</div>
		</section>

		<aside class="ceam-ghost-side">
			<section class="ceam-ghost-panel" aria-labelledby="ceam-ghost-counts-title">
				<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-counts-title"><?php esc_html_e( 'Station inventory', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-ghost-counts"></div>
				<p class="ceam-ghost-history" id="ceam-ghost-history"></p>
			</section>
			<section class="ceam-ghost-panel" aria-labelledby="ceam-ghost-growth-title">
				<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-ghost-growth"></div>
			</section>
			<section class="ceam-ghost-panel" aria-labelledby="ceam-ghost-feed-title">
				<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-feed-title"><?php esc_html_e( 'Dispatch log', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-ghost-feed" id="ceam-ghost-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-ghost-bottom">
		<section class="ceam-ghost-panel ceam-ghost-character" aria-labelledby="ceam-ghost-character-title">
			<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-character-title"><?php esc_html_e( 'Containment character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-ghost-character"></div>
		</section>
		<section class="ceam-ghost-panel ceam-ghost-members" id="ceam-ghost-members-panel" aria-labelledby="ceam-ghost-members-title" hidden>
			<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-ghost-member"></div>
			<button type="button" id="ceam-ghost-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-ghost-panel ceam-ghost-controls" aria-labelledby="ceam-ghost-controls-title">
			<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-controls-title"><?php esc_html_e( 'Station controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div class="ceam-ghost-modes" role="group" aria-label="<?php esc_attr_e( 'Console mode', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-ghost-mode-containment" aria-pressed="true"><?php esc_html_e( 'Containment', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-ghost-mode-alarm" aria-pressed="false"><?php esc_html_e( 'Alarm', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-ghost-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-ghost-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-ghost-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-ghost-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Ghostbusters product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-ghost-generated"></span></footer>
</main>
<script type="application/json" id="ceam-ghost-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-ghostbusters.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Serve the Back to the Future inspired console (0.66.0).
	 *
	 * The fifth skin over the same contract: public_data()
	 * and the server gated members_panel_data(), nothing else
	 * for facts, no events or counts query of its own and no
	 * count hard coded in the skin. The time circuits,
	 * destination list, town almanac entry, dashboard,
	 * countdown, dashboard record, lit road parade growth and
	 * console log are presentation only.
	 *
	 * Circuit honesty is the point of this skin. Destination
	 * is a confirmed contract start date exactly, or a planned
	 * month and year with dashes for the day and UNCONFIRMED,
	 * never the first of the month, and dashes throughout
	 * where no month is set. The contract carries no event
	 * clock time, so the destination row shows its state where
	 * a time would sit, not an invented hour. Present is the
	 * visitor browser live clock. The contract carries no past
	 * event date either, so last time departed shows only the
	 * earliest parade growth year, labelled as the first
	 * Worthing Carnival year, with dashes for month and day.
	 * The speed test is decorative and sets no date.
	 *
	 * Inspired, not copied. The circuits, dashboard,
	 * speedometer, time field, clock tower, town square and
	 * destination plates in the script are original canvas
	 * code drawn for CEAM, with no official logo, still, car
	 * artwork, character artwork, traced asset, branded name
	 * or film catchphrase. The almanac is a plain generic town
	 * almanac page, with no official cover.
	 *
	 * Type: Audiowide, Barlow and Share Tech Mono from Google
	 * Fonts, all open source under the SIL Open Font License.
	 * Audiowide carries the dashboard headings, Barlow every
	 * event name, date and venue, and Share Tech Mono the
	 * circuits, log and small labels, so the facts stay
	 * readable. No personal use font is used. Google Fonts is
	 * the console's one external dependency, recorded in the
	 * Admin Help.
	 *
	 * Simon's claw lesson is built in from the start: the Run
	 * the Speed Test to 88 button sits directly under the
	 * dashboard, so on a phone the button and the animation
	 * are on screen together, and a double tap or double click
	 * on the dashboard starts the same test. The button remains
	 * the primary control.
	 *
	 * The Sir Reginald time console picture is a binary image,
	 * so like the other character files it belongs in the
	 * Media Library with its address in Settings. An empty
	 * setting shows the character file without an image,
	 * never a crude drawing.
	 *
	 * @return void
	 */
	private static function render_back_to_the_future() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::BACK_TO_THE_FUTURE_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor, timekeeper', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'Sir Reginald keeping the time circuits for the display. The real Sir Reginald is a full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Timekeeping, for display only', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Back to the Future Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Audiowide&amp;family=Barlow:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-back-to-the-future.css' ) ); ?>">
</head>
<body>
<main class="ceam-time" id="ceam-time" data-mode="dashboard">
	<header class="ceam-time-strip">
		<div class="ceam-time-brand">
			<span class="ceam-time-badge" aria-hidden="true">CA</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-time-subtitle"><?php esc_html_e( 'Time circuit console, 1985 dashboard', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-time-motto"><span id="ceam-time-motto"></span></p>
		<p class="ceam-time-online"><span aria-hidden="true"></span><span id="ceam-time-online-label"><?php esc_html_e( 'CIRCUITS LIT', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-time-grid">
		<section class="ceam-time-panel ceam-time-events" aria-labelledby="ceam-time-events-title">
			<div class="ceam-time-panel-head">
				<h2 id="ceam-time-events-title"><?php esc_html_e( 'Destination list', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-time-event-range"></span>
			</div>
			<div id="ceam-time-event-list"></div>
			<div class="ceam-time-pager">
				<button type="button" id="ceam-time-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-time-event-page"></span>
				<button type="button" id="ceam-time-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-time-intel" id="ceam-time-intel"></div>
		</section>

		<section class="ceam-time-centre" aria-label="<?php esc_attr_e( 'Time circuits, dashboard and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-time-panel ceam-time-dashboard-panel">
				<div class="ceam-time-circuits">
					<div class="ceam-time-circuit is-destination">
						<p class="ceam-time-circuit-label"><span><?php esc_html_e( 'DESTINATION TIME', 'cosplay-event-attendees-manager' ); ?></span><span><?php esc_html_e( 'DATE ONLY, NO EVENT CLOCK TIME SET', 'cosplay-event-attendees-manager' ); ?></span></p>
						<div class="ceam-time-circuit-fields">
							<div><span class="ceam-time-led" id="ceam-time-dest-month">---</span><small><?php esc_html_e( 'MONTH', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-dest-day">--</span><small><?php esc_html_e( 'DAY', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-dest-year">----</span><small><?php esc_html_e( 'YEAR', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led ceam-time-led-state" id="ceam-time-dest-state"></span><small><?php esc_html_e( 'STATE', 'cosplay-event-attendees-manager' ); ?></small></div>
						</div>
					</div>
					<div class="ceam-time-circuit is-present">
						<p class="ceam-time-circuit-label"><span><?php esc_html_e( 'PRESENT TIME', 'cosplay-event-attendees-manager' ); ?></span><span><?php esc_html_e( 'YOUR LIVE CLOCK', 'cosplay-event-attendees-manager' ); ?></span></p>
						<div class="ceam-time-circuit-fields">
							<div><span class="ceam-time-led" id="ceam-time-present-month">---</span><small><?php esc_html_e( 'MONTH', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-present-day">--</span><small><?php esc_html_e( 'DAY', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-present-year">----</span><small><?php esc_html_e( 'YEAR', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-present-time"></span><small><?php esc_html_e( 'TIME', 'cosplay-event-attendees-manager' ); ?></small></div>
						</div>
					</div>
					<div class="ceam-time-circuit is-last">
						<p class="ceam-time-circuit-label"><span><?php esc_html_e( 'LAST TIME DEPARTED', 'cosplay-event-attendees-manager' ); ?></span><span><?php esc_html_e( 'YEAR ONLY', 'cosplay-event-attendees-manager' ); ?></span></p>
						<div class="ceam-time-circuit-fields">
							<div><span class="ceam-time-led" id="ceam-time-last-month">---</span><small><?php esc_html_e( 'MONTH', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-last-day">--</span><small><?php esc_html_e( 'DAY', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-last-year">----</span><small><?php esc_html_e( 'YEAR', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led ceam-time-led-state" id="ceam-time-last-state"><?php esc_html_e( 'YEAR ONLY', 'cosplay-event-attendees-manager' ); ?></span><small><?php esc_html_e( 'RECORD', 'cosplay-event-attendees-manager' ); ?></small></div>
						</div>
						<p class="ceam-time-circuit-note" id="ceam-time-last-note"></p>
					</div>
				</div>
				<div class="ceam-time-stage">
					<canvas id="ceam-time-dashboard" aria-hidden="true"></canvas>
				</div>
				<button type="button" id="ceam-time-run"><?php esc_html_e( 'Run the Speed Test to 88', 'cosplay-event-attendees-manager' ); ?></button>
				<p class="ceam-time-dashboard-hint"><?php esc_html_e( 'Or double tap or double click the dashboard. A display test only, it sets no date.', 'cosplay-event-attendees-manager' ); ?></p>
				<div class="ceam-time-readout">
					<p id="ceam-time-clock-label"><?php esc_html_e( 'TOWN CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-time-clock" id="ceam-time-clock"></p>
					<p id="ceam-time-date"></p>
				</div>
				<p class="ceam-time-legend"><?php esc_html_e( 'The dashboard carries a numbered destination plate for each event on this page, the chosen plate ringed in the lights and a question mark on an unconfirmed one. The clock tower shows your live time. The speedometer and time field are decorative. Original artwork drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-time-voice"><strong id="ceam-time-host-name"><?php esc_html_e( 'SIR REGINALD, TIMEKEEPER', 'cosplay-event-attendees-manager' ); ?></strong> <span id="ceam-time-status"></span></p>
			</div>
			<div class="ceam-time-timer">
				<p class="ceam-time-lock" id="ceam-time-lock"></p>
				<h1 id="ceam-time-target-title"></h1>
				<p id="ceam-time-target-meta"></p>
				<div class="ceam-time-countdown" id="ceam-time-countdown"></div>
			</div>
		</section>

		<aside class="ceam-time-side">
			<section class="ceam-time-panel" aria-labelledby="ceam-time-counts-title">
				<div class="ceam-time-panel-head"><h2 id="ceam-time-counts-title"><?php esc_html_e( 'Dashboard record', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-time-counts"></div>
				<p class="ceam-time-history" id="ceam-time-history"></p>
			</section>
			<section class="ceam-time-panel" aria-labelledby="ceam-time-growth-title">
				<div class="ceam-time-panel-head"><h2 id="ceam-time-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-time-growth"></div>
			</section>
			<section class="ceam-time-panel" aria-labelledby="ceam-time-feed-title">
				<div class="ceam-time-panel-head"><h2 id="ceam-time-feed-title"><?php esc_html_e( 'Console log', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-time-feed" id="ceam-time-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-time-bottom">
		<section class="ceam-time-panel ceam-time-character" aria-labelledby="ceam-time-character-title">
			<div class="ceam-time-panel-head"><h2 id="ceam-time-character-title"><?php esc_html_e( 'Timekeeper character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-time-character"></div>
		</section>
		<section class="ceam-time-panel ceam-time-members" id="ceam-time-members-panel" aria-labelledby="ceam-time-members-title" hidden>
			<div class="ceam-time-panel-head"><h2 id="ceam-time-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-time-member"></div>
			<button type="button" id="ceam-time-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-time-panel ceam-time-controls" aria-labelledby="ceam-time-controls-title">
			<div class="ceam-time-panel-head"><h2 id="ceam-time-controls-title"><?php esc_html_e( 'Console controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div class="ceam-time-modes" role="group" aria-label="<?php esc_attr_e( 'Console mode', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-time-mode-dashboard" aria-pressed="true"><?php esc_html_e( '1985 Dashboard', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-time-mode-lightning" aria-pressed="false"><?php esc_html_e( 'Lightning Night', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-time-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-time-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-time-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-time-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Back to the Future product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-time-generated"></span></footer>
</main>
<script type="application/json" id="ceam-time-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-back-to-the-future.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * The Doctor Who inspired console (0.67.0).
	 *
	 * Sixth skin over the same public_data() contract and
	 * server gated members_panel_data(), no query of its own.
	 * Original console room, central column, roundels, scanner
	 * screens, generic pocket scanner, plain blue panelled door
	 * and vortex. No official logo, still, broadcaster artwork,
	 * traced ship, police box signage, character artwork or
	 * catchphrase. Cinzel, Barlow and Share Tech Mono from
	 * Google Fonts, SIL Open Font License; external request
	 * recorded in Admin Help. Vortex button directly under the
	 * visual, guarded double tap too, button primary. Binary
	 * Sir Reginald picture belongs in Media Library; empty
	 * setting shows no image. No-cache either way.
	 *
	 * @return void
	 */
	private static function render_doctor_who() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::DOCTOR_WHO_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor, console keeper', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'Sir Reginald keeping the console room for the display. The real Sir Reginald is a full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Console keeping, for display only', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Doctor Who Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&amp;family=Barlow:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-doctor-who.css' ) ); ?>">
</head>
<body>
<main class="ceam-who" id="ceam-who" data-mode="console">
	<header class="ceam-who-strip">
		<div class="ceam-who-brand">
			<span class="ceam-who-badge" aria-hidden="true">CA</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-who-subtitle"><?php esc_html_e( 'Console room, Worthing coordinates', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-who-motto"><span id="ceam-who-motto"></span></p>
		<p class="ceam-who-online"><span aria-hidden="true"></span><span id="ceam-who-online-label"><?php esc_html_e( 'ROTOR TURNING', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-who-grid">
		<section class="ceam-who-panel ceam-who-events" aria-labelledby="ceam-who-events-title">
			<div class="ceam-who-panel-head">
				<h2 id="ceam-who-events-title"><?php esc_html_e( 'Scanner coordinates', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-who-event-range"></span>
			</div>
			<div id="ceam-who-event-list"></div>
			<div class="ceam-who-pager">
				<button type="button" id="ceam-who-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-who-event-page"></span>
				<button type="button" id="ceam-who-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-who-intel" id="ceam-who-intel"></div>
		</section>

		<section class="ceam-who-centre" aria-label="<?php esc_attr_e( 'Console room and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-who-panel ceam-who-room-panel">
				<div class="ceam-who-stage">
					<canvas id="ceam-who-console" aria-hidden="true"></canvas>
				</div>
				<button type="button" id="ceam-who-run"><?php esc_html_e( 'Take a Vortex Flight', 'cosplay-event-attendees-manager' ); ?></button>
				<p class="ceam-who-room-hint"><?php esc_html_e( 'Or double tap or double click the console room. A display flight only, it changes no date.', 'cosplay-event-attendees-manager' ); ?></p>
				<div class="ceam-who-readout">
					<p id="ceam-who-clock-label"><?php esc_html_e( 'CONSOLE ROOM CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-who-clock" id="ceam-who-clock"></p>
					<p id="ceam-who-date"></p>
				</div>
				<p class="ceam-who-legend"><?php esc_html_e( 'The console room carries a numbered coordinate orb for each event on this page, the chosen orb ringed in the lights and a question mark on an unconfirmed one. The central column, roundels, scanner screens and generic pocket scanner are decorative. Original artwork drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-who-voice"><strong id="ceam-who-host-name"><?php esc_html_e( 'SIR REGINALD, CONSOLE KEEPER', 'cosplay-event-attendees-manager' ); ?></strong> <span id="ceam-who-status"></span></p>
			</div>
			<div class="ceam-who-timer">
				<p class="ceam-who-lock" id="ceam-who-lock"></p>
				<h1 id="ceam-who-target-title"></h1>
				<p id="ceam-who-target-meta"></p>
				<div class="ceam-who-countdown" id="ceam-who-countdown"></div>
			</div>
		</section>

		<aside class="ceam-who-side">
			<section class="ceam-who-panel" aria-labelledby="ceam-who-counts-title">
				<div class="ceam-who-panel-head"><h2 id="ceam-who-counts-title"><?php esc_html_e( 'Console record', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-who-counts"></div>
				<p class="ceam-who-history" id="ceam-who-history"></p>
			</section>
			<section class="ceam-who-panel" aria-labelledby="ceam-who-growth-title">
				<div class="ceam-who-panel-head"><h2 id="ceam-who-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-who-growth"></div>
			</section>
			<section class="ceam-who-panel" aria-labelledby="ceam-who-feed-title">
				<div class="ceam-who-panel-head"><h2 id="ceam-who-feed-title"><?php esc_html_e( 'Pocket scanner feed', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-who-feed" id="ceam-who-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-who-bottom">
		<section class="ceam-who-panel ceam-who-character" aria-labelledby="ceam-who-character-title">
			<div class="ceam-who-panel-head"><h2 id="ceam-who-character-title"><?php esc_html_e( 'Console keeper character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-who-character"></div>
		</section>
		<section class="ceam-who-panel ceam-who-members" id="ceam-who-members-panel" aria-labelledby="ceam-who-members-title" hidden>
			<div class="ceam-who-panel-head"><h2 id="ceam-who-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-who-member"></div>
			<button type="button" id="ceam-who-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-who-panel ceam-who-controls" aria-labelledby="ceam-who-controls-title">
			<div class="ceam-who-panel-head"><h2 id="ceam-who-controls-title"><?php esc_html_e( 'Console controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div class="ceam-who-modes" role="group" aria-label="<?php esc_attr_e( 'Console mode', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-who-mode-console" aria-pressed="true"><?php esc_html_e( 'Console Room', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-who-mode-vortex" aria-pressed="false"><?php esc_html_e( 'Vortex Flight', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-who-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-who-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-who-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-who-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Doctor Who product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-who-generated"></span></footer>
</main>
<script type="application/json" id="ceam-who-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-doctor-who.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

}
