<?php
/**
 * The Comic Con Calendar (0.95.0).
 *
 * Simon's idea, scoped by him in the CA CEAM chat on
 * 2026-12-25 and settled the same evening (plan:
 * comic-con-calendar-plan-2026-12-25.md in the CEAM
 * roadmap goal files; build spec:
 * comic-con-calendar-build-spec-0.95.0.md). Cosplay
 * Allstars keeps its own dataset of UK conventions,
 * maintained by us and vastly improved on the public
 * lists: every entry is verified against the
 * organiser's own website, which is public information,
 * so no credit is owed to the list that provided the
 * leads. The calendar does three jobs: it shows what
 * clashes with our own events when we plan, it sends
 * booking traffic to promoters from a public page,
 * which is how the group gets noticed by them, and it
 * lets logged in members tick that they are attending,
 * shown on the calendar listing and on their member
 * profile.
 *
 * Storage is three tables of our own (schema 1.19.0):
 * ceam_con_organisers, one record per organiser reused
 * across years; ceam_con_events, one record per event
 * per year, pointing at its organiser, so next year's
 * edition is a new row against the same organiser and
 * the archive builds itself; and ceam_con_attendance,
 * one row per member per event with the pair unique,
 * so a tick can never double up. Nothing is a page or
 * a post: the calendar data lives in these tables and
 * one ordinary WordPress page carries the display
 * through the [ceam_con_calendar] shortcode, the same
 * way the events list already works.
 *
 * Statuses, Simon's list: Pending, Coming Soon (within
 * 1 month), This Weekend, Archived. Only Pending is
 * stored (the draft state: an entry that has not been
 * verified and published is never public). The other
 * three are derived from the dates every time they are
 * shown, in derived_status(), so they can never go
 * stale and the monthly review only has to check
 * facts. An entry with no dates yet reads "Dates to be
 * confirmed" and derives no status beyond its stored
 * one.
 *
 * Attending follows the member's existing profile
 * visibility setting (the ceam_profile_visibility user
 * meta: public, members, private, with the site default
 * where a member never chose), which is Simon's settled
 * answer: no new privacy control is created. The rule
 * is applied per attendee against the current viewer in
 * attendance_visible(), and the counts shown on the
 * public surfaces count only the attendees that viewer
 * may see, so a Private member cannot be detected
 * through a headcount either (the CEAM_Profile_Views
 * group totals rule, applied here). Administrators see
 * true counts in admin. The member profile list itself
 * is rendered inside CEAM_Member_Portal's member detail
 * render, which has already enforced that same
 * visibility before the section is reached.
 *
 * Scraping is assisted, not automatic, as the plan
 * records: names, dates and venues lift cleanly from
 * the lead list, but ticket prices, booking links and
 * exhibitor pages live on a hundred differently built
 * organiser sites. Entries are drafted from the
 * organiser's own site, imported by CSV as Pending or
 * typed into the admin screens, and published only
 * once checked. last_checked carries the day each
 * entry was last verified, and the Review filter on
 * the admin list is the monthly review's worklist.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class CEAM_Con_Calendar {

	/** Option: show the map view on the public calendar. Default on. */
	const MAP_OPTION = 'ceam_con_map_enabled';

	/** Option: days ahead that count as Coming Soon. Default 30. */
	const COMING_SOON_OPTION = 'ceam_con_coming_soon_days';

	/** Option: days after which an entry is due its monthly review. Default 30. */
	const REVIEW_OPTION = 'ceam_con_review_days';

	/** Option: pin and chip colour per event type, an array keyed by type. */
	const COLOURS_OPTION = 'ceam_con_type_colours';

	/** Option: whether the public event submission form is open (0.97.0). */
	const SUBMIT_OPTION = 'ceam_con_submissions_enabled';

	/** Transient prefix for the submission rate limit, one per visitor hash (0.97.0). */
	const SUBMIT_TRANSIENT = 'ceam_con_submit_';

	/** Transient holding one administrator's import dry run. */
	const IMPORT_TRANSIENT = 'ceam_con_import_';

	/** Transient prefix for the last import's counted result, read once by the notice. */
	const IMPORT_RESULT_TRANSIENT = 'ceam_con_import_result_';

	/**
	 * The event types, Simon's full spread, with their
	 * default colours. Festival covers our own outdoor
	 * events and carnivals; Other is the honest bucket.
	 *
	 * @return array Type key to label and default colour.
	 */
	public static function types() {
		return array(
			'comic-con' => array( 'label' => __( 'Comic Con', 'cosplay-event-attendees-manager' ), 'colour' => '#EA4FB1' ),
			'sci-fi'    => array( 'label' => __( 'Sci-Fi', 'cosplay-event-attendees-manager' ), 'colour' => '#0685E3' ),
			'anime'     => array( 'label' => __( 'Anime', 'cosplay-event-attendees-manager' ), 'colour' => '#9B30D9' ),
			'gaming'    => array( 'label' => __( 'Gaming', 'cosplay-event-attendees-manager' ), 'colour' => '#00A651' ),
			'steampunk' => array( 'label' => __( 'Steampunk', 'cosplay-event-attendees-manager' ), 'colour' => '#B07D2B' ),
			'horror'    => array( 'label' => __( 'Horror', 'cosplay-event-attendees-manager' ), 'colour' => '#C1272D' ),
			'festival'  => array( 'label' => __( 'Festival', 'cosplay-event-attendees-manager' ), 'colour' => '#E8A33D' ),
			'other'     => array( 'label' => __( 'Other', 'cosplay-event-attendees-manager' ), 'colour' => '#666666' ),
		);
	}

	/** The region list the filters offer, fixed so the filter stays honest. */
	public static function regions() {
		return array( 'London', 'South East', 'South West', 'East of England', 'Midlands', 'North West', 'North East', 'Yorkshire', 'Wales', 'Scotland', 'Northern Ireland' );
	}

	/** Wire the module: admin screens, form handlers and the shortcode. */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_ceam_con_save_event', array( $this, 'handle_save_event' ) );
		add_action( 'admin_post_ceam_con_delete_event', array( $this, 'handle_delete_event' ) );
		add_action( 'admin_post_ceam_con_duplicate_event', array( $this, 'handle_duplicate_event' ) );
		add_action( 'admin_post_ceam_con_save_organiser', array( $this, 'handle_save_organiser' ) );
		add_action( 'admin_post_ceam_con_delete_organiser', array( $this, 'handle_delete_organiser' ) );
		add_action( 'admin_post_ceam_con_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_ceam_con_import_apply', array( $this, 'handle_import_apply' ) );
		add_action( 'admin_post_ceam_con_attend', array( $this, 'handle_attend' ) );
		add_action( 'admin_post_ceam_con_submit_event', array( $this, 'handle_submit' ) );
		add_action( 'admin_post_nopriv_ceam_con_submit_event', array( $this, 'handle_submit' ) );
		add_action( 'admin_post_ceam_con_submission_approve', array( $this, 'handle_submission_approve' ) );
		add_action( 'admin_post_ceam_con_submission_reject', array( $this, 'handle_submission_reject' ) );
		add_action( 'admin_post_ceam_con_submission_delete', array( $this, 'handle_submission_delete' ) );
		add_action( 'init', array( $this, 'register_pretty_url' ) );
		add_filter( 'query_vars', array( $this, 'pretty_query_vars' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush_pretty_urls' ), 99 );
		add_action( 'save_post_page', array( __CLASS__, 'maybe_flush_for_child_page' ), 20, 1 );
		add_shortcode( 'ceam_con_calendar', array( $this, 'render_shortcode' ) );
		add_shortcode( 'ceam_con_submit', array( $this, 'render_submit_shortcode' ) );
	}

	/** Register the two admin screens, in the Events section. */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Comic Con Calendar', 'cosplay-event-attendees-manager' ), __( 'Con Calendar', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-con-calendar', array( $this, 'render_events_screen' ) );
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Con Calendar organisers', 'cosplay-event-attendees-manager' ), __( 'Con Organisers', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-con-organisers', array( $this, 'render_organisers_screen' ) );
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Con Calendar submissions', 'cosplay-event-attendees-manager' ), __( 'Con Submissions', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-con-submissions', array( $this, 'render_submissions_screen' ) );
	}

	// ---------------------------------------------------------------
	// Settings, read where they are used
	// ---------------------------------------------------------------

	/** Whether the map view is offered. On by default. */
	public static function map_enabled() {
		return 'no' !== get_option( self::MAP_OPTION, 'yes' );
	}

	/** Whether public event submissions are open. On by default (0.97.0). */
	public static function submissions_enabled() {
		return 'no' !== get_option( self::SUBMIT_OPTION, 'yes' );
	}

	/** The Coming Soon window in days, 30 until an administrator chooses another. */
	public static function coming_soon_days() {
		$days = (int) get_option( self::COMING_SOON_OPTION, 30 );
		return $days >= 1 && $days <= 365 ? $days : 30;
	}

	/** The review window in days, 30 until an administrator chooses another. */
	public static function review_days() {
		$days = (int) get_option( self::REVIEW_OPTION, 30 );
		return $days >= 1 && $days <= 365 ? $days : 30;
	}

	/** Settings sanitiser for a day count: a whole number of days, else the default. */
	public static function sanitize_days( $value ) {
		$days = is_scalar( $value ) ? absint( $value ) : 0;
		return $days >= 1 && $days <= 365 ? $days : 30;
	}

	/**
	 * The colour for one type: the stored colour where
	 * it is a real hex colour, else the type's default,
	 * and the Other colour for an unknown type.
	 *
	 * @param string $type Type key.
	 * @return string Hex colour.
	 */
	public static function type_colour( $type ) {
		$types  = self::types();
		$stored = get_option( self::COLOURS_OPTION, array() );
		if ( is_array( $stored ) && isset( $stored[ $type ] ) ) {
			$colour = sanitize_hex_color( (string) $stored[ $type ] );
			if ( $colour ) {
				return $colour;
			}
		}
		return isset( $types[ $type ] ) ? $types[ $type ]['colour'] : $types['other']['colour'];
	}

	/** Settings sanitiser for the type colours: known types, real hex colours only. */
	public static function sanitize_colours( $value ) {
		$clean = array();
		if ( ! is_array( $value ) ) {
			return $clean;
		}
		foreach ( self::types() as $type => $definition ) {
			if ( isset( $value[ $type ] ) && is_scalar( $value[ $type ] ) ) {
				$colour = sanitize_hex_color( (string) $value[ $type ] );
				if ( $colour ) {
					$clean[ $type ] = $colour;
				}
			}
		}
		return $clean;
	}

	/** The type label for a key, Other for an unknown key. */
	public static function type_label( $type ) {
		$types = self::types();
		return isset( $types[ $type ] ) ? $types[ $type ]['label'] : $types['other']['label'];
	}

	// ---------------------------------------------------------------
	// Pure logic, apart from the store so it can be proved in a harness
	// ---------------------------------------------------------------

	/** Whether a value is a real date in YYYY-MM-DD shape. */
	private static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return false;
		}
		$parts = array_map( 'intval', explode( '-', $value ) );
		return checkdate( $parts[1], $parts[2], $parts[0] );
	}

	/**
	 * Normalise a date from an import file or a form to
	 * YYYY-MM-DD. The spellings accepted are the ISO
	 * date itself, day first numeric dates ("1/8/2027",
	 * this is a UK list) and written dates ("1 August
	 * 2027", "August 1, 2027"). Every candidate is
	 * checked with checkdate, so an impossible date (31
	 * February) is refused rather than rolled into the
	 * next month the way strtotime would roll it, and
	 * anything unrecognisable becomes an empty string:
	 * a date is converted exactly or not at all, never
	 * guessed.
	 *
	 * @param mixed $value Submitted value.
	 * @return string YYYY-MM-DD or empty.
	 */
	public static function normalise_date( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return '';
		}
		if ( self::valid_date( $value ) ) {
			return $value;
		}
		$day   = 0;
		$month = 0;
		$year  = 0;
		if ( preg_match( '/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/', $value, $m ) ) {
			$day   = (int) $m[1];
			$month = (int) $m[2];
			$year  = (int) $m[3];
		} elseif ( preg_match( '/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/', $value, $m ) || preg_match( '/^([A-Za-z]+)\s+(\d{1,2}),?\s+(\d{4})$/', $value, $m ) ) {
			$months = array( 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12 );
			if ( isset( $m[2] ) && isset( $months[ strtolower( substr( $m[2], 0, 3 ) ) ] ) && isset( $m[1] ) && is_numeric( $m[1] ) ) {
				$day   = (int) $m[1];
				$month = $months[ strtolower( substr( $m[2], 0, 3 ) ) ];
				$year  = (int) $m[3];
			} elseif ( isset( $m[1] ) && isset( $months[ strtolower( substr( $m[1], 0, 3 ) ) ] ) ) {
				$day   = (int) $m[2];
				$month = $months[ strtolower( substr( $m[1], 0, 3 ) ) ];
				$year  = (int) $m[3];
			}
		}
		if ( $year && $month && $day && checkdate( $month, $day, $year ) ) {
			return sprintf( '%04d-%02d-%02d', $year, $month, $day );
		}
		return '';
	}

	/**
	 * The derived status of one event on a given day,
	 * Simon's list: This Weekend, Coming Soon or
	 * Archived, with Upcoming for everything else live
	 * and Dates to be confirmed for an event with no
	 * start date. Dates are compared as YYYY-MM-DD
	 * strings, for which string order is date order. A
	 * missing end date reads as the start date.
	 *
	 * This Weekend is the Friday to Sunday of the
	 * current week: an event overlaps it when it starts
	 * on or before that Sunday and ends on or after that
	 * Friday, so a long event running through the
	 * weekend counts, and so does one that starts on the
	 * Sunday. Archived is judged first, so last
	 * weekend's event is Archived, never This Weekend.
	 *
	 * @param string $start_date     Start, YYYY-MM-DD or empty.
	 * @param string $end_date       End, YYYY-MM-DD or empty.
	 * @param string $today          Day to judge, YYYY-MM-DD.
	 * @param int    $coming_soon_days Coming Soon window in days.
	 * @return string Status key.
	 */
	public static function derived_status( $start_date, $end_date, $today, $coming_soon_days ) {
		$start = self::valid_date( (string) $start_date ) ? (string) $start_date : '';
		$end   = self::valid_date( (string) $end_date ) ? (string) $end_date : $start;
		if ( '' === $start ) {
			return 'tbc';
		}
		if ( $end < $today ) {
			return 'archived';
		}
		$day    = new DateTimeImmutable( $today, new DateTimeZone( 'UTC' ) );
		$friday = $day->modify( '-' . ( ( (int) $day->format( 'N' ) + 2 ) % 7 ) . ' days' );
		$sunday = $friday->modify( '+2 days' )->format( 'Y-m-d' );
		if ( $start <= $sunday && $end >= $friday->format( 'Y-m-d' ) ) {
			return 'this-weekend';
		}
		$window_end = $day->modify( '+' . max( 1, (int) $coming_soon_days ) . ' days' )->format( 'Y-m-d' );
		if ( $start <= $window_end ) {
			return 'coming-soon';
		}
		return 'upcoming';
	}

	/** The member facing label for a derived status key. */
	public static function derived_status_label( $status ) {
		$labels = array(
			'this-weekend' => __( 'This Weekend', 'cosplay-event-attendees-manager' ),
			'coming-soon'  => __( 'Coming Soon', 'cosplay-event-attendees-manager' ),
			'archived'     => __( 'Archived', 'cosplay-event-attendees-manager' ),
			'upcoming'     => __( 'Upcoming', 'cosplay-event-attendees-manager' ),
			'tbc'          => __( 'Dates to be confirmed', 'cosplay-event-attendees-manager' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $labels['upcoming'];
	}

	/**
	 * Whether one member's attendance may be shown to
	 * one viewer, under the member's profile visibility:
	 * the member themselves and administrators always;
	 * a Public profile's attendance to anybody; a
	 * Members only profile's to a logged in viewer; a
	 * Private profile's, and any unrecognised value's,
	 * to nobody else. Fail closed, as the profile pages
	 * themselves do.
	 *
	 * @param string $visibility       The member's effective visibility.
	 * @param bool   $viewer_logged_in Whether the viewer is logged in.
	 * @param bool   $is_self          Whether the viewer is the member.
	 * @param bool   $is_admin         Whether the viewer can manage_options.
	 * @return bool
	 */
	public static function attendance_visible( $visibility, $viewer_logged_in, $is_self, $is_admin ) {
		if ( $is_admin || $is_self ) {
			return true;
		}
		if ( 'public' === $visibility ) {
			return true;
		}
		if ( 'members' === $visibility ) {
			return (bool) $viewer_logged_in;
		}
		return false;
	}

	/**
	 * Whether two date ranges overlap, the clash test.
	 * A range with no start date never clashes; a
	 * missing end date reads as the start date.
	 *
	 * @return bool
	 */
	public static function dates_overlap( $a_start, $a_end, $b_start, $b_end ) {
		$a_start = self::valid_date( (string) $a_start ) ? (string) $a_start : '';
		$b_start = self::valid_date( (string) $b_start ) ? (string) $b_start : '';
		if ( '' === $a_start || '' === $b_start ) {
			return false;
		}
		$a_end = self::valid_date( (string) $a_end ) ? (string) $a_end : $a_start;
		$b_end = self::valid_date( (string) $b_end ) ? (string) $b_end : $b_start;
		return $a_start <= $b_end && $b_start <= $a_end;
	}

	// ---------------------------------------------------------------
	// Data access
	// ---------------------------------------------------------------

	/** Whether the calendar tables are in place (the database version is stamped). */
	private static function db_ready() {
		return CEAM_DB_VERSION === get_option( 'ceam_db_version' );
	}

	/**
	 * A member's effective profile visibility: their own
	 * setting where they made one, else the site
	 * default, exactly as the profile screens read it.
	 *
	 * @param int $user_id Member.
	 * @return string public, members or private.
	 */
	private static function effective_visibility( $user_id ) {
		$visibility = get_user_meta( (int) $user_id, 'ceam_profile_visibility', true );
		if ( ! is_string( $visibility ) || '' === $visibility ) {
			$visibility = CEAM_Member_Portal::get_default_profile_visibility();
		}
		return in_array( $visibility, array( 'public', 'members', 'private' ), true ) ? $visibility : 'private';
	}

	/** One organiser row, or null. */
	public static function get_organiser( $organiser_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['con_organisers']} WHERE id = %d", (int) $organiser_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, the value is prepared.
		return $row ? $row : null;
	}

	/** Every organiser, name order, for selects and the organisers screen. */
	public static function get_organisers() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( "SELECT * FROM {$tables['con_organisers']} ORDER BY name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed query over the plugin's own table, no input.
		return is_array( $rows ) ? $rows : array();
	}

	/** One event row with its organiser's name and logo joined in, or null. */
	public static function get_event( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT e.*, o.name AS organiser_name, o.logo_id AS organiser_logo_id, o.website_url AS organiser_website_url FROM {$tables['con_events']} e LEFT JOIN {$tables['con_organisers']} o ON o.id = e.organiser_id WHERE e.id = %d", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		return $row ? $row : null;
	}

	/**
	 * Event rows with their organiser fields joined in,
	 * filtered in SQL by the stored facts (status, type,
	 * organiser, region, month, search) and ordered by
	 * start date, undated entries last, then name. The
	 * derived filters (status by date, clashes, review)
	 * are applied by the callers in PHP, because they
	 * depend on today; the dataset is a few hundred rows
	 * at most, so reading the filtered set whole is the
	 * honest way to keep one implementation of the
	 * derivation.
	 *
	 * @param array $filters status, type, organiser_id, region, month (YYYY-MM), search.
	 * @return array Rows.
	 */
	public static function query_events( $filters = array() ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$where  = array( '1 = 1' );
		$args   = array();
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], array( 'pending', 'live' ), true ) ) {
			$where[] = 'e.status = %s';
			$args[]  = $filters['status'];
		}
		if ( ! empty( $filters['type'] ) && isset( self::types()[ $filters['type'] ] ) ) {
			$where[] = 'e.type = %s';
			$args[]  = $filters['type'];
		}
		if ( ! empty( $filters['organiser_id'] ) ) {
			$where[] = 'e.organiser_id = %d';
			$args[]  = (int) $filters['organiser_id'];
		}
		if ( ! empty( $filters['region'] ) && in_array( $filters['region'], self::regions(), true ) ) {
			$where[] = 'e.region = %s';
			$args[]  = $filters['region'];
		}
		if ( ! empty( $filters['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $filters['month'] ) ) {
			$where[] = 'DATE_FORMAT(e.start_date, %s) = %s';
			$args[]  = '%Y-%m';
			$args[]  = $filters['month'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
			$where[] = '(e.name LIKE %s OR e.venue LIKE %s OR e.town LIKE %s OR o.name LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like, $like ) );
		}
		$sql = "SELECT e.*, o.name AS organiser_name, o.logo_id AS organiser_logo_id, o.website_url AS organiser_website_url FROM {$tables['con_events']} e LEFT JOIN {$tables['con_organisers']} o ON o.id = e.organiser_id WHERE " . implode( ' AND ', $where ) . ' ORDER BY (e.start_date IS NULL) ASC, e.start_date ASC, e.name ASC';
		if ( $args ) {
			$sql = $wpdb->prepare( $sql, $args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- assembled from fixed fragments, every value prepared.
		}
		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- as above.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The existing event an import row matches, if any:
	 * the same organiser, the same name and the same
	 * start date, with two undated rows matching each
	 * other. Returns 0 where there is no match.
	 *
	 * @param int         $organiser_id Organiser.
	 * @param string      $name         Event name.
	 * @param string|null $start_date   Start date or null.
	 * @return int Event ID or 0.
	 */
	private static function find_matching_event( $organiser_id, $name, $start_date ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( null === $start_date ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['con_events']} WHERE organiser_id = %d AND name = %s AND start_date IS NULL LIMIT 1", (int) $organiser_id, (string) $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, the values are prepared.
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['con_events']} WHERE organiser_id = %d AND name = %s AND start_date = %s LIMIT 1", (int) $organiser_id, (string) $name, (string) $start_date ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
	}

	/** The derived status of one stored row, judged today. */
	private static function row_status( $row ) {
		return self::derived_status( isset( $row->start_date ) ? (string) $row->start_date : '', isset( $row->end_date ) ? (string) $row->end_date : '', current_time( 'Y-m-d' ), self::coming_soon_days() );
	}

	/**
	 * Whether an entry is due its monthly review: it is
	 * live and was last checked longer ago than the
	 * review window, or has never been checked at all.
	 *
	 * @param object $row Event row.
	 * @return bool
	 */
	private static function review_due( $row ) {
		if ( 'live' !== $row->status ) {
			return false;
		}
		if ( empty( $row->last_checked ) || ! self::valid_date( (string) $row->last_checked ) ) {
			return true;
		}
		$due = ( new DateTimeImmutable( (string) $row->last_checked, new DateTimeZone( 'UTC' ) ) )->modify( '+' . self::review_days() . ' days' )->format( 'Y-m-d' );
		return $due <= current_time( 'Y-m-d' );
	}

	/**
	 * The IDs of live conventions that clash with one of
	 * our own events: any live, dated convention whose
	 * dates overlap a live is_ours entry (an entry never
	 * clashes with itself, and our own events are not
	 * listed as clashing with each other unless two of
	 * ours genuinely overlap, which is also worth
	 * flagging, so only self overlap is excluded).
	 *
	 * @param array $rows Candidate rows (live events).
	 * @return array Event ID to true.
	 */
	private static function clash_ids( $rows ) {
		$ours = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row->is_ours ) ) {
				$ours[] = $row;
			}
		}
		$clashes = array();
		if ( ! $ours ) {
			return $clashes;
		}
		foreach ( $rows as $row ) {
			foreach ( $ours as $our ) {
				if ( (int) $our->id === (int) $row->id ) {
					continue;
				}
				if ( self::dates_overlap( $row->start_date, $row->end_date, $our->start_date, $our->end_date ) ) {
					$clashes[ (int) $row->id ] = true;
					break;
				}
			}
		}
		return $clashes;
	}

	/** How many members are recorded as attending one event, the true count, admin use. */
	public static function attendance_count( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['con_attendance']} WHERE event_id = %d", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, the value is prepared.
	}

	/** Whether one member is recorded as attending one event. */
	public static function is_attending( $event_id, $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['con_attendance']} WHERE event_id = %d AND user_id = %d", (int) $event_id, (int) $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
	}

	/**
	 * The attendees of one event that the current viewer
	 * may be shown, in the order they ticked. The count
	 * the public surfaces print is the count of this
	 * list, never the true total, so a member whose
	 * visibility hides them cannot be detected through
	 * a headcount (see the header note).
	 *
	 * @param int $event_id Event.
	 * @return array Rows of user_id and display_name.
	 */
	public static function visible_attendees( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT a.user_id, u.display_name, u.user_nicename FROM {$tables['con_attendance']} a INNER JOIN {$wpdb->users} u ON u.ID = a.user_id WHERE a.event_id = %d ORDER BY a.created_at ASC, a.id ASC", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		$viewer_id       = get_current_user_id();
		$viewer_logged   = is_user_logged_in();
		$viewer_is_admin = current_user_can( 'manage_options' );
		$visible         = array();
		foreach ( (array) $rows as $row ) {
			if ( self::attendance_visible( self::effective_visibility( (int) $row->user_id ), $viewer_logged, (int) $row->user_id === (int) $viewer_id, $viewer_is_admin ) ) {
				$visible[] = $row;
			}
		}
		return $visible;
	}

	/**
	 * One member's upcoming attended events, soonest
	 * first: live entries whose dates have not passed
	 * (an undated entry the member ticked still shows,
	 * last), for the member profile list.
	 *
	 * @param int $user_id Member.
	 * @return array Event rows with organiser fields.
	 */
	public static function member_attending_events( $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$today  = current_time( 'Y-m-d' );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT e.*, o.name AS organiser_name, o.logo_id AS organiser_logo_id, o.website_url AS organiser_website_url FROM {$tables['con_attendance']} a INNER JOIN {$tables['con_events']} e ON e.id = a.event_id LEFT JOIN {$tables['con_organisers']} o ON o.id = e.organiser_id WHERE a.user_id = %d AND e.status = 'live' AND (e.end_date IS NULL OR e.end_date >= %s) ORDER BY (e.start_date IS NULL) ASC, e.start_date ASC, e.name ASC", (int) $user_id, $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
		return is_array( $rows ) ? $rows : array();
	}

	// ---------------------------------------------------------------
	// Settings tab fields (the Calendar tab's one panel set)
	// ---------------------------------------------------------------

	/**
	 * The Calendar settings fields, printed inside the
	 * Calendar tab's one form by CEAM_Admin. Every option
	 * named here is registered in the
	 * ceam_settings_calendar group by CEAM_Admin, and no
	 * option from any other group appears.
	 *
	 * @return void
	 */
	public static function render_settings_fields() {
		$stored_colours = get_option( self::COLOURS_OPTION, array() );
		$stored_colours = is_array( $stored_colours ) ? $stored_colours : array();
		?>
		<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Comic Con Calendar', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'The calendar is Cosplay Allstars own list of UK conventions, kept in the Con Calendar screens in the Events section and shown by the [ceam_con_calendar] shortcode. These settings shape the public page and the monthly review; the entries themselves, their organisers and their attendance live on those screens, not here.', 'cosplay-event-attendees-manager' ); ?></p>
			<input type="hidden" name="<?php echo esc_attr( self::MAP_OPTION ); ?>" value="no">
			<p><label><input type="checkbox" id="<?php echo esc_attr( self::MAP_OPTION ); ?>" name="<?php echo esc_attr( self::MAP_OPTION ); ?>" value="yes"<?php checked( self::map_enabled() ); ?>> <?php esc_html_e( 'Show the map view', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. The public calendar offers a map of the listed events, one pin per event in its type colour, for events that have map coordinates. Untick and the map view is not offered; the list is unchanged.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="<?php echo esc_attr( self::SUBMIT_OPTION ); ?>" value="no">
			<p><label><input type="checkbox" id="<?php echo esc_attr( self::SUBMIT_OPTION ); ?>" name="<?php echo esc_attr( self::SUBMIT_OPTION ); ?>" value="yes"<?php checked( self::submissions_enabled() ); ?>> <?php esc_html_e( 'Allow public event submissions', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. The [ceam_con_submit] form lets any visitor suggest a convention. Nothing is published from a submission: each one waits in the Con Submissions queue in the Events section until an administrator approves it, which creates a Pending calendar entry for the usual checks. Untick and the form closes.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<p><label for="<?php echo esc_attr( self::COMING_SOON_OPTION ); ?>"><?php esc_html_e( 'Coming Soon window (days)', 'cosplay-event-attendees-manager' ); ?></label><br><input type="number" min="1" max="365" id="<?php echo esc_attr( self::COMING_SOON_OPTION ); ?>" name="<?php echo esc_attr( self::COMING_SOON_OPTION ); ?>" value="<?php echo esc_attr( self::coming_soon_days() ); ?>"><br><span><?php esc_html_e( 'An event starting within this many days carries the Coming Soon label and appears under the Coming Soon filter. 30 by default, Simon\'s "within 1 month". The label is worked out from the dates whenever the calendar shows, so it can never go stale.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<p><label for="<?php echo esc_attr( self::REVIEW_OPTION ); ?>"><?php esc_html_e( 'Review window (days)', 'cosplay-event-attendees-manager' ); ?></label><br><input type="number" min="1" max="365" id="<?php echo esc_attr( self::REVIEW_OPTION ); ?>" name="<?php echo esc_attr( self::REVIEW_OPTION ); ?>" value="<?php echo esc_attr( self::review_days() ); ?>"><br><span><?php esc_html_e( 'A published entry that has not been checked against its organiser\'s website for this many days is listed by the Review filter on the Con Calendar screen, the monthly review\'s worklist. 30 by default.', 'cosplay-event-attendees-manager' ); ?></span></p>
		</section>
		<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Type colours', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'One colour per event type, used for the type chip on each card and the pin on the map. Clear a colour and save to return that type to its default.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php foreach ( self::types() as $type => $definition ) : ?>
			<p><label for="ceam_con_colour_<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $definition['label'] ); ?></label><br><input type="color" id="ceam_con_colour_<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( self::COLOURS_OPTION ); ?>[<?php echo esc_attr( $type ); ?>]" value="<?php echo esc_attr( self::type_colour( $type ) ); ?>"> <span><?php echo esc_html( self::type_colour( $type ) ); ?></span><br><span><?php echo esc_html( sprintf( /* translators: %s: the type's default hex colour. */ __( 'Default %s.', 'cosplay-event-attendees-manager' ), $definition['colour'] ) ); ?></span></p>
			<?php endforeach; ?>
		</section>
		<?php
	}

	// ---------------------------------------------------------------
	// Admin form handlers (admin-post, capability and nonce first)
	// ---------------------------------------------------------------

	/** Refuse anyone who is not an administrator, before anything is read. */
	private function admin_access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		check_admin_referer( $nonce_action );
	}

	/** Send the administrator back to a calendar screen with a message key. */
	private function admin_redirect( $page, $message, $extra = array() ) {
		$args = array_merge( array( 'page' => $page, 'ceam_con_message' => $message ), $extra );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/** The notice text for one message key, or an empty string. */
	private function message( $key ) {
		$messages = array(
			'event_saved'       => __( 'Calendar event saved.', 'cosplay-event-attendees-manager' ),
			'event_deleted'     => __( 'Calendar event deleted, with its attendance ticks.', 'cosplay-event-attendees-manager' ),
			'event_duplicated'  => __( 'Calendar event duplicated as a Pending entry, its dates moved on one year where they were set. Check it against the organiser\'s website before publishing.', 'cosplay-event-attendees-manager' ),
			'event_bad'         => CEAM_Faults::tag( 'CEAM-CON-001', __( 'The event could not be saved: it needs a name, and where both dates are given the end date cannot be before the start date.', 'cosplay-event-attendees-manager' ) ),
			'organiser_saved'   => __( 'Organiser saved.', 'cosplay-event-attendees-manager' ),
			'organiser_deleted' => __( 'Organiser deleted. Its events were kept and now show no organiser.', 'cosplay-event-attendees-manager' ),
			'organiser_bad'     => CEAM_Faults::tag( 'CEAM-CON-002', __( 'The organiser could not be saved: it needs a name.', 'cosplay-event-attendees-manager' ) ),
			'import_ready'      => __( 'Dry run complete. Nothing was imported: check the report below, then apply it if it reads right.', 'cosplay-event-attendees-manager' ),
			'import_bad'        => CEAM_Faults::tag( 'CEAM-CON-003', __( 'The import file could not be read, or its headers are not the calendar import headers.', 'cosplay-event-attendees-manager' ) ),
			'import_applied'    => __( 'Import applied. Every imported entry is Pending until it is checked and published.', 'cosplay-event-attendees-manager' ),
			'import_partial'    => __( 'The import finished, but some rows could not be saved and were not imported.', 'cosplay-event-attendees-manager' ),
			'import_none'       => CEAM_Faults::tag( 'CEAM-CON-004', __( 'There is no dry run waiting to apply. Upload the file again.', 'cosplay-event-attendees-manager' ) ),
			'submission_rejected' => __( 'Submission marked as rejected. It stays on record so duplicates and repeat submissions are easy to spot.', 'cosplay-event-attendees-manager' ),
			'submission_deleted'  => __( 'Submission deleted.', 'cosplay-event-attendees-manager' ),
			'submission_bad'      => CEAM_Faults::tag( 'CEAM-CON-005', __( 'That submission could not be actioned. It may already have been dealt with, or its details no longer pass the calendar checks.', 'cosplay-event-attendees-manager' ) ),
		);
		return isset( $messages[ $key ] ) ? $messages[ $key ] : '';
	}

	/**
	 * One event's fields from the edit form or an import
	 * row, cleaned: the shared cleaning is why the form
	 * and the importer can never disagree about what a
	 * field may hold. Dates are normalised, never
	 * guessed; an end date before the start date is a
	 * refusal (null), not a silent swap.
	 *
	 * @param array $input Raw fields keyed as the form names them.
	 * @return array|null Clean row for the table, or null when invalid.
	 */
	private static function clean_event_fields( $input ) {
		$name = isset( $input['name'] ) && is_scalar( $input['name'] ) ? sanitize_text_field( (string) $input['name'] ) : '';
		if ( '' === $name ) {
			return null;
		}
		$start = isset( $input['start_date'] ) ? self::normalise_date( $input['start_date'] ) : '';
		$end   = isset( $input['end_date'] ) ? self::normalise_date( $input['end_date'] ) : '';
		if ( '' !== $start && '' !== $end && $end < $start ) {
			return null;
		}
		$type = isset( $input['type'] ) && is_scalar( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : '';
		if ( ! isset( self::types()[ $type ] ) ) {
			$type = 'comic-con';
		}
		$region = isset( $input['region'] ) && is_scalar( $input['region'] ) ? sanitize_text_field( (string) $input['region'] ) : '';
		if ( ! in_array( $region, self::regions(), true ) ) {
			$region = '';
		}
		$ticket = null;
		if ( isset( $input['ticket_from'] ) && is_scalar( $input['ticket_from'] ) && '' !== trim( (string) $input['ticket_from'] ) ) {
			$ticket = round( (float) $input['ticket_from'], 2 );
			if ( $ticket < 0 ) {
				$ticket = null;
			}
		}
		$lat = null;
		$lng = null;
		if ( isset( $input['lat'] ) && is_scalar( $input['lat'] ) && '' !== trim( (string) $input['lat'] ) ) {
			$lat = (float) $input['lat'];
			if ( $lat < -90 || $lat > 90 ) {
				$lat = null;
			}
		}
		if ( isset( $input['lng'] ) && is_scalar( $input['lng'] ) && '' !== trim( (string) $input['lng'] ) ) {
			$lng = (float) $input['lng'];
			if ( $lng < -180 || $lng > 180 ) {
				$lng = null;
			}
		}
		return array(
			'organiser_id'  => isset( $input['organiser_id'] ) ? absint( $input['organiser_id'] ) : 0,
			'name'          => $name,
			'type'          => $type,
			'start_date'    => '' !== $start ? $start : null,
			'end_date'      => '' !== $end ? $end : null,
			'venue'         => isset( $input['venue'] ) && is_scalar( $input['venue'] ) ? sanitize_text_field( (string) $input['venue'] ) : '',
			'town'          => isset( $input['town'] ) && is_scalar( $input['town'] ) ? sanitize_text_field( (string) $input['town'] ) : '',
			'region'        => $region,
			'postcode'      => isset( $input['postcode'] ) && is_scalar( $input['postcode'] ) ? sanitize_text_field( (string) $input['postcode'] ) : '',
			'lat'           => $lat,
			'lng'           => $lng,
			'website_url'   => isset( $input['website_url'] ) && is_scalar( $input['website_url'] ) ? esc_url_raw( (string) $input['website_url'] ) : '',
			'booking_url'   => isset( $input['booking_url'] ) && is_scalar( $input['booking_url'] ) ? esc_url_raw( (string) $input['booking_url'] ) : '',
			'ticket_from'   => $ticket,
			'ticket_note'   => isset( $input['ticket_note'] ) && is_scalar( $input['ticket_note'] ) ? sanitize_text_field( (string) $input['ticket_note'] ) : '',
			'image_id'      => isset( $input['image_id'] ) ? absint( $input['image_id'] ) : 0,
			'description'   => isset( $input['description'] ) && is_scalar( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '',
			'exhibitor_url' => isset( $input['exhibitor_url'] ) && is_scalar( $input['exhibitor_url'] ) ? esc_url_raw( (string) $input['exhibitor_url'] ) : '',
			'is_ours'       => ! empty( $input['is_ours'] ) ? 1 : 0,
			'status'        => isset( $input['status'] ) && 'live' === $input['status'] ? 'live' : 'pending',
			'source_url'    => isset( $input['source_url'] ) && is_scalar( $input['source_url'] ) ? esc_url_raw( (string) $input['source_url'] ) : '',
			'last_checked'  => isset( $input['last_checked'] ) ? ( '' !== self::normalise_date( $input['last_checked'] ) ? self::normalise_date( $input['last_checked'] ) : null ) : null,
		);
	}

	/**
	 * Storage limits for the event text fields, field
	 * name to character limit. Checked before any write
	 * (0.95.1): an over length value is an error the
	 * administrator sees, never a silent failed insert
	 * of the kind that lost three January 2027 rows
	 * whose ticket notes ran past the old 200 character
	 * column.
	 *
	 * @return array<string,int>
	 */
	private static function field_limits() {
		return array(
			'name'          => 200,
			'venue'         => 200,
			'town'          => 120,
			'ticket_note'   => 500,
			'website_url'   => 255,
			'booking_url'   => 255,
			'exhibitor_url' => 255,
			'source_url'    => 255,
		);
	}

	/**
	 * Which of a cleaned event's fields run past their
	 * storage limit, as field name to limit.
	 *
	 * @param array $clean Cleaned event fields.
	 * @return array<string,int>
	 */
	private static function over_length_fields( $clean ) {
		$over = array();
		foreach ( self::field_limits() as $field => $limit ) {
			if ( isset( $clean[ $field ] ) && is_string( $clean[ $field ] ) && strlen( $clean[ $field ] ) > $limit ) {
				$over[ $field ] = $limit;
			}
		}
		return $over;
	}

	/** Save one event from the edit form (insert or update). */
	public function handle_save_event() {
		$this->admin_access( 'ceam_con_save_event' );
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$input    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is cleaned in clean_event_fields().
		if ( ! empty( $_POST['checked_now'] ) ) {
			$input['last_checked'] = current_time( 'Y-m-d' );
		}
		$clean = self::clean_event_fields( $input );
		if ( null === $clean || self::over_length_fields( $clean ) ) {
			$this->admin_redirect( 'ceam-con-calendar', 'event_bad', $event_id ? array( 'ceam_con_edit' => $event_id ) : array( 'ceam_con_edit' => 'new' ) );
		}
		$now = current_time( 'mysql' );
		if ( $event_id ) {
			$clean['updated_at'] = $now;
			$result = $wpdb->update( $tables['con_events'], $clean, array( 'id' => $event_id ) );
		} else {
			$clean['created_at'] = $now;
			$clean['updated_at'] = $now;
			$result   = $wpdb->insert( $tables['con_events'], $clean );
			$event_id = (int) $wpdb->insert_id;
		}
		if ( false === $result ) {
			$this->admin_redirect( 'ceam-con-calendar', 'event_bad', array( 'ceam_con_edit' => $event_id ? $event_id : 'new' ) );
		}
		$this->admin_redirect( 'ceam-con-calendar', 'event_saved', array( 'ceam_con_edit' => $event_id ) );
	}

	/** Delete one event and its attendance ticks. */
	public function handle_delete_event() {
		$this->admin_access( 'ceam_con_delete_event' );
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		if ( $event_id ) {
			$wpdb->delete( $tables['con_attendance'], array( 'event_id' => $event_id ) );
			$wpdb->delete( $tables['con_events'], array( 'id' => $event_id ) );
		}
		$this->admin_redirect( 'ceam-con-calendar', 'event_deleted' );
	}

	/** Duplicate one event as next year's edition: Pending, unchecked, dates moved on a year. */
	public function handle_duplicate_event() {
		$this->admin_access( 'ceam_con_duplicate_event' );
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$source   = $event_id ? self::get_event( $event_id ) : null;
		if ( ! $source ) {
			$this->admin_redirect( 'ceam-con-calendar', 'event_bad' );
		}
		$now  = current_time( 'mysql' );
		$data = array(
			'organiser_id'  => (int) $source->organiser_id,
			'name'          => (string) $source->name,
			'type'          => (string) $source->type,
			'start_date'    => $source->start_date ? ( new DateTimeImmutable( (string) $source->start_date, new DateTimeZone( 'UTC' ) ) )->modify( '+1 year' )->format( 'Y-m-d' ) : null,
			'end_date'      => $source->end_date ? ( new DateTimeImmutable( (string) $source->end_date, new DateTimeZone( 'UTC' ) ) )->modify( '+1 year' )->format( 'Y-m-d' ) : null,
			'venue'         => (string) $source->venue,
			'town'          => (string) $source->town,
			'region'        => (string) $source->region,
			'postcode'      => (string) $source->postcode,
			'lat'           => $source->lat,
			'lng'           => $source->lng,
			'website_url'   => (string) $source->website_url,
			'booking_url'   => (string) $source->booking_url,
			'ticket_from'   => $source->ticket_from,
			'ticket_note'   => (string) $source->ticket_note,
			'image_id'      => (int) $source->image_id,
			'description'   => (string) $source->description,
			'exhibitor_url' => (string) $source->exhibitor_url,
			'is_ours'       => (int) $source->is_ours,
			'status'        => 'pending',
			'source_url'    => (string) $source->source_url,
			'last_checked'  => null,
			'created_at'    => $now,
			'updated_at'    => $now,
		);
		$wpdb->insert( $tables['con_events'], $data );
		$this->admin_redirect( 'ceam-con-calendar', 'event_duplicated', array( 'ceam_con_edit' => (int) $wpdb->insert_id ) );
	}

	/** Save one organiser from its form (insert or update). */
	public function handle_save_organiser() {
		$this->admin_access( 'ceam_con_save_organiser' );
		global $wpdb;
		$tables       = CEAM_Database::get_table_names();
		$organiser_id = isset( $_POST['organiser_id'] ) ? absint( $_POST['organiser_id'] ) : 0;
		$name         = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' === $name ) {
			$this->admin_redirect( 'ceam-con-organisers', 'organiser_bad', $organiser_id ? array( 'ceam_con_edit' => $organiser_id ) : array( 'ceam_con_edit' => 'new' ) );
		}
		$now  = current_time( 'mysql' );
		$data = array(
			'name'        => $name,
			'website_url' => isset( $_POST['website_url'] ) ? esc_url_raw( wp_unslash( $_POST['website_url'] ) ) : '',
			'logo_id'     => isset( $_POST['logo_id'] ) ? absint( $_POST['logo_id'] ) : 0,
			'notes'       => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
			'updated_at'  => $now,
		);
		if ( $organiser_id ) {
			$wpdb->update( $tables['con_organisers'], $data, array( 'id' => $organiser_id ) );
		} else {
			$data['created_at'] = $now;
			$wpdb->insert( $tables['con_organisers'], $data );
			$organiser_id = (int) $wpdb->insert_id;
		}
		$this->admin_redirect( 'ceam-con-organisers', 'organiser_saved', array( 'ceam_con_edit' => $organiser_id ) );
	}

	/** Delete one organiser; its events are kept and simply lose the link. */
	public function handle_delete_organiser() {
		$this->admin_access( 'ceam_con_delete_organiser' );
		global $wpdb;
		$tables       = CEAM_Database::get_table_names();
		$organiser_id = isset( $_POST['organiser_id'] ) ? absint( $_POST['organiser_id'] ) : 0;
		if ( $organiser_id ) {
			$wpdb->update( $tables['con_events'], array( 'organiser_id' => 0 ), array( 'organiser_id' => $organiser_id ) );
			$wpdb->delete( $tables['con_organisers'], array( 'id' => $organiser_id ) );
		}
		$this->admin_redirect( 'ceam-con-organisers', 'organiser_deleted' );
	}

	/**
	 * The member's attending tick: a logged in member
	 * toggles their own row for one live event, and is
	 * sent back to the calendar page they came from.
	 * Nobody can tick for anybody else: the user is the
	 * signed in account, never a posted value.
	 */
	public function handle_attend() {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'Please log in to mark that you are attending.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		check_admin_referer( 'ceam_con_attend' );
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$event    = $event_id ? self::get_event( $event_id ) : null;
		if ( $event && 'live' === $event->status ) {
			$user_id = get_current_user_id();
			if ( self::is_attending( $event_id, $user_id ) ) {
				$wpdb->delete( $tables['con_attendance'], array( 'event_id' => $event_id, 'user_id' => $user_id ) );
			} else {
				$wpdb->insert( $tables['con_attendance'], array( 'event_id' => $event_id, 'user_id' => $user_id, 'created_at' => current_time( 'mysql' ) ) );
			}
		}
		$return = isset( $_POST['ceam_con_return'] ) ? esc_url_raw( wp_unslash( $_POST['ceam_con_return'] ) ) : '';
		$return = wp_validate_redirect( $return, home_url( '/' ) );
		wp_safe_redirect( $return . '#ceam-con-' . $event_id );
		exit;
	}

	// ---------------------------------------------------------------
	// CSV import: dry run first, then apply (the history import pattern)
	// ---------------------------------------------------------------

	/** The import file's headers, in the order the import screen documents them. */
	public static function import_headers() {
		return array( 'name', 'type', 'start_date', 'end_date', 'venue', 'town', 'region', 'postcode', 'lat', 'lng', 'organiser', 'website_url', 'booking_url', 'ticket_from', 'ticket_note', 'exhibitor_url', 'description', 'source_url', 'is_ours', 'last_checked' );
	}

	/**
	 * Parse an import file into cleaned rows and a
	 * report, changing nothing. A row is an error when
	 * it has no name, when a date cell holds something
	 * that is not a date, or when its end date is before
	 * its start date; errors are reported with their
	 * file row numbers and never reach the apply step.
	 * Organisers are matched by name, case insensitively,
	 * and the report names the ones an apply would
	 * create. An event matches an existing one on
	 * organiser, name and start date together.
	 *
	 * @param string $path Uploaded file path.
	 * @return array|null rows and report, or null when the file cannot be read.
	 */
	private function parse_import( $path ) {
		$file = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading the administrator's own upload.
		if ( ! $file ) {
			return null;
		}
		$headers = fgetcsv( $file );
		if ( ! is_array( $headers ) ) {
			fclose( $file );
			return null;
		}
		$headers = array_map( function ( $header ) {
			return strtolower( trim( (string) $header ) );
		}, $headers );
		if ( ! in_array( 'name', $headers, true ) || ! in_array( 'start_date', $headers, true ) ) {
			fclose( $file );
			return null;
		}
		$existing_organisers = array();
		foreach ( self::get_organisers() as $organiser ) {
			$existing_organisers[ strtolower( (string) $organiser->name ) ] = (int) $organiser->id;
		}
		global $wpdb;
		$tables       = CEAM_Database::get_table_names();
		$rows         = array();
		$errors       = array();
		$new_orgs     = array();
		$updates      = 0;
		$creates      = 0;
		$line         = 1;
		while ( ( $data = fgetcsv( $file ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.Found -- the standard CSV read loop.
			$line++;
			if ( ! is_array( $data ) || ( 1 === count( $data ) && null === $data[0] ) ) {
				continue;
			}
			$raw = array();
			foreach ( $headers as $index => $header ) {
				$raw[ $header ] = isset( $data[ $index ] ) ? trim( (string) $data[ $index ] ) : '';
			}
			if ( '' === $raw['name'] ) {
				$errors[] = sprintf( /* translators: %d: the import file row number. */ __( 'Row %d: no event name.', 'cosplay-event-attendees-manager' ), $line );
				continue;
			}
			$bad_date = false;
			foreach ( array( 'start_date', 'end_date', 'last_checked' ) as $date_field ) {
				if ( isset( $raw[ $date_field ] ) && '' !== $raw[ $date_field ] && '' === self::normalise_date( $raw[ $date_field ] ) ) {
					$errors[] = sprintf( /* translators: 1: the import file row number, 2: the field name, 3: the value that is not a date. */ __( 'Row %d: %s holds "%s", which is not a date.', 'cosplay-event-attendees-manager' ), $line, $date_field, $raw[ $date_field ] );
					$bad_date = true;
				}
			}
			if ( $bad_date ) {
				continue;
			}
			$input                 = $raw;
			$input['is_ours']      = isset( $raw['is_ours'] ) && in_array( strtolower( $raw['is_ours'] ), array( '1', 'yes', 'true' ), true ) ? 1 : 0;
			$input['organiser_id'] = 0;
			$input['status']       = 'pending';
			$clean                 = self::clean_event_fields( $input );
			if ( null === $clean ) {
				$errors[] = sprintf( /* translators: %d: the import file row number. */ __( 'Row %d: the end date is before the start date.', 'cosplay-event-attendees-manager' ), $line );
				continue;
			}
			$over = self::over_length_fields( $clean );
			if ( $over ) {
				foreach ( $over as $field => $limit ) {
					$errors[] = sprintf( /* translators: 1: the import file row number, 2: the field name, 3: the character limit. */ __( 'Row %d: %s runs past the %d character limit. Shorten it and import again.', 'cosplay-event-attendees-manager' ), $line, $field, $limit );
				}
				continue;
			}
			$organiser_name = isset( $raw['organiser'] ) ? $raw['organiser'] : '';
			$clean['organiser_name'] = $organiser_name;
			$organiser_key = strtolower( $organiser_name );
			if ( '' !== $organiser_name && ! isset( $existing_organisers[ $organiser_key ] ) && ! isset( $new_orgs[ $organiser_key ] ) ) {
				$new_orgs[ $organiser_key ] = $organiser_name;
			}
			$organiser_id = '' !== $organiser_name && isset( $existing_organisers[ $organiser_key ] ) ? $existing_organisers[ $organiser_key ] : 0;
			$match = 0;
			if ( '' === $organiser_name ) {
				// 0.95.1: a row with no organiser matches an
				// organiser-less event, so re-importing a
				// file updates it instead of duplicating it.
				$match = self::find_matching_event( 0, $clean['name'], $clean['start_date'] );
			} elseif ( $organiser_id ) {
				$match = self::find_matching_event( $organiser_id, $clean['name'], $clean['start_date'] );
			}
			if ( $match ) {
				$updates++;
			} else {
				$creates++;
			}
			$rows[] = $clean;
		}
		fclose( $file );
		return array(
			'rows'   => $rows,
			'report' => array(
				'creates'   => $creates,
				'updates'   => $updates,
				'new_orgs'  => array_values( $new_orgs ),
				'errors'    => $errors,
			),
		);
	}

	/** Upload and dry run an import file; nothing is written. */
	public function handle_import() {
		$this->admin_access( 'ceam_con_import' );
		if ( ! isset( $_FILES['ceam_con_csv'] ) || ! isset( $_FILES['ceam_con_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['ceam_con_csv']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the upload is checked as a file, never read as text here.
			$this->admin_redirect( 'ceam-con-calendar', 'import_bad', array( 'ceam_con_view' => 'import' ) );
		}
		if ( isset( $_FILES['ceam_con_csv']['size'] ) && (int) $_FILES['ceam_con_csv']['size'] > 5 * MB_IN_BYTES ) {
			$this->admin_redirect( 'ceam-con-calendar', 'import_bad', array( 'ceam_con_view' => 'import' ) );
		}
		$parsed = $this->parse_import( $_FILES['ceam_con_csv']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a filesystem path for the administrator's own upload, opened read only.
		if ( null === $parsed ) {
			$this->admin_redirect( 'ceam-con-calendar', 'import_bad', array( 'ceam_con_view' => 'import' ) );
		}
		set_transient( self::IMPORT_TRANSIENT . get_current_user_id(), $parsed, HOUR_IN_SECONDS );
		$this->admin_redirect( 'ceam-con-calendar', 'import_ready', array( 'ceam_con_view' => 'import' ) );
	}

	/** Apply a waiting dry run: organisers first, then events, everything Pending. */
	public function handle_import_apply() {
		$this->admin_access( 'ceam_con_import_apply' );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$parsed = get_transient( self::IMPORT_TRANSIENT . get_current_user_id() );
		if ( ! is_array( $parsed ) || ! isset( $parsed['rows'] ) ) {
			$this->admin_redirect( 'ceam-con-calendar', 'import_none', array( 'ceam_con_view' => 'import' ) );
		}
		$organiser_ids = array();
		foreach ( self::get_organisers() as $organiser ) {
			$organiser_ids[ strtolower( (string) $organiser->name ) ] = (int) $organiser->id;
		}
		$now     = current_time( 'mysql' );
		$created = 0;
		$updated = 0;
		$failed  = array();
		foreach ( $parsed['rows'] as $row ) {
			$organiser_name = isset( $row['organiser_name'] ) ? (string) $row['organiser_name'] : '';
			unset( $row['organiser_name'] );
			if ( '' !== $organiser_name ) {
				$key = strtolower( $organiser_name );
				if ( ! isset( $organiser_ids[ $key ] ) ) {
					$org_result = $wpdb->insert( $tables['con_organisers'], array( 'name' => $organiser_name, 'website_url' => '', 'logo_id' => 0, 'notes' => '', 'created_at' => $now, 'updated_at' => $now ) );
					if ( false === $org_result || ! $wpdb->insert_id ) {
						$failed[] = (string) $row['name'] . ' (its organiser could not be saved)';
						continue;
					}
					$organiser_ids[ $key ] = (int) $wpdb->insert_id;
				}
				$row['organiser_id'] = $organiser_ids[ $key ];
			}
			// 0.95.1: matching runs for every row, organiser-less
			// rows against organiser-less events, so a re-import
			// updates instead of duplicating.
			$existing_id = self::find_matching_event( (int) $row['organiser_id'], (string) $row['name'], $row['start_date'] );
			if ( $existing_id ) {
				$existing = self::get_event( $existing_id );
				if ( $existing && ! $row['image_id'] ) {
					$row['image_id'] = (int) $existing->image_id;
				}
				$row['status']     = $existing ? (string) $existing->status : 'pending';
				$row['updated_at'] = $now;
				$result = $wpdb->update( $tables['con_events'], $row, array( 'id' => $existing_id ) );
				if ( false === $result ) {
					$failed[] = (string) $row['name'];
				} else {
					$updated++;
				}
			} else {
				$row['status']     = 'pending';
				$row['created_at'] = $now;
				$row['updated_at'] = $now;
				$result = $wpdb->insert( $tables['con_events'], $row );
				if ( false === $result || ! $wpdb->insert_id ) {
					$failed[] = (string) $row['name'];
				} else {
					$created++;
				}
			}
		}
		// 0.95.1: every write is checked and counted, and the
		// notice reports the real outcome. The first version
		// counted rows it had merely attempted, which is how
		// three January 2027 rows were reported imported
		// while the database had refused them.
		set_transient( self::IMPORT_RESULT_TRANSIENT . get_current_user_id(), array( 'created' => $created, 'updated' => $updated, 'failed' => $failed ), 5 * MINUTE_IN_SECONDS );
		delete_transient( self::IMPORT_TRANSIENT . get_current_user_id() );
		$this->admin_redirect( 'ceam-con-calendar', $failed ? 'import_partial' : 'import_applied', array( 'ceam_con_view' => 'import' ) );
	}

	// ---------------------------------------------------------------
	// Admin screens (plain WordPress style, as everywhere in CEAM admin)
	// ---------------------------------------------------------------

	/** The screen's notice, from the message key a handler left in the address. */
	private function render_admin_notice() {
		$key = isset( $_GET['ceam_con_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which notice to show.
		$text = $key ? $this->message( $key ) : '';
		if ( in_array( $key, array( 'import_applied', 'import_partial' ), true ) ) {
			// The apply handler leaves the counted outcome behind;
			// the notice reports what actually landed (0.95.1).
			$result = get_transient( self::IMPORT_RESULT_TRANSIENT . get_current_user_id() );
			if ( is_array( $result ) && isset( $result['created'], $result['updated'], $result['failed'] ) ) {
				delete_transient( self::IMPORT_RESULT_TRANSIENT . get_current_user_id() );
				if ( $result['failed'] ) {
					$text = sprintf( /* translators: 1: events created, 2: events updated, 3: rows that failed, 4: their names. */ __( 'Import finished with failures: %1$d new events created, %2$d existing events updated, and %3$d rows NOT imported: %4$s. Nothing else was held back; fix those rows and import them again.', 'cosplay-event-attendees-manager' ), (int) $result['created'], (int) $result['updated'], count( $result['failed'] ), implode( ', ', $result['failed'] ) );
				} else {
					$text = sprintf( /* translators: 1: events created, 2: events updated. */ __( 'Import applied: %1$d new events created, %2$d existing events updated. Every imported entry is Pending until it is checked and published.', 'cosplay-event-attendees-manager' ), (int) $result['created'], (int) $result['updated'] );
				}
			}
		}
		if ( '' !== $text ) {
			$class = false !== strpos( $key, 'bad' ) || false !== strpos( $key, 'none' ) || false !== strpos( $key, 'partial' ) ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( $text ) . '</p></div>';
		}
	}

	/** An image picker field: hidden ID, preview, and Select and Clear buttons the media script wires. */
	private function media_picker_html( $input_name, $attachment_id, $label ) {
		$attachment_id = (int) $attachment_id;
		$url           = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) : '';
		?>
		<p><label><?php echo esc_html( $label ); ?></label><br>
		<input type="hidden" class="ceam-con-media-id" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( $attachment_id ); ?>">
		<span class="ceam-con-media-preview"><?php if ( $url ) : ?><img src="<?php echo esc_url( $url ); ?>" alt="" style="max-width:120px;max-height:120px;"><?php endif; ?></span><br>
		<button type="button" class="button ceam-con-media-select"><?php esc_html_e( 'Select image', 'cosplay-event-attendees-manager' ); ?></button>
		<button type="button" class="button ceam-con-media-clear"><?php esc_html_e( 'Clear', 'cosplay-event-attendees-manager' ); ?></button></p>
		<?php
	}

	/** The media picker script, printed once on a screen that shows a picker. */
	private function print_media_script() {
		wp_enqueue_media();
		?>
		<script>
		jQuery(function ($) {
			$(document).on('click', '.ceam-con-media-select', function () {
				var field = $(this).closest('p'), frame = wp.media({ title: 'Select image', multiple: false, library: { type: 'image' } });
				frame.on('select', function () {
					var att = frame.state().get('selection').first().toJSON();
					field.find('.ceam-con-media-id').val(att.id);
					field.find('.ceam-con-media-preview').html(att.sizes && att.sizes.thumbnail ? '<img src="' + att.sizes.thumbnail.url + '" alt="" style="max-width:120px;max-height:120px;">' : '');
				});
				frame.open();
			});
			$(document).on('click', '.ceam-con-media-clear', function () {
				var field = $(this).closest('p');
				field.find('.ceam-con-media-id').val('0');
				field.find('.ceam-con-media-preview').html('');
			});
		});
		</script>
		<?php
	}

	/** The Con Calendar screen: the events list, the edit form, the delete check and the import. */
	public function render_events_screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		echo '<div class="wrap">';
		CEAM_Admin_Navigation::render_tabs( 'ceam-con-calendar' );
		echo '<h1>' . esc_html__( 'Comic Con Calendar', 'cosplay-event-attendees-manager' ) . '</h1>';
		$this->render_admin_notice();
		if ( ! self::db_ready() ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The calendar database is not ready yet.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		$edit = isset( $_GET['ceam_con_edit'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_con_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which form to show.
		$delete = isset( $_GET['ceam_con_delete'] ) ? absint( $_GET['ceam_con_delete'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the delete check asks before anything is deleted, and the deletion itself is a nonce protected post.
		$view = isset( $_GET['ceam_con_view'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which view to show.
		if ( '' !== $edit ) {
			$this->render_event_form( 'new' === $edit ? 0 : absint( $edit ) );
		} elseif ( $delete ) {
			$this->render_event_delete( $delete );
		} elseif ( 'import' === $view ) {
			$this->render_import_view();
		} else {
			$this->render_events_list();
		}
		echo '</div>';
	}

	/** The events list with its filters, the monthly review's home. */
	private function render_events_list() {
		$search    = isset( $_GET['ceam_con_q'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_con_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filters.
		$type      = isset( $_GET['ceam_con_type'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_type'] ) ) : '';
		$organiser = isset( $_GET['ceam_con_organiser'] ) ? absint( $_GET['ceam_con_organiser'] ) : 0;
		$stored    = isset( $_GET['ceam_con_stored'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_stored'] ) ) : '';
		$derived   = isset( $_GET['ceam_con_derived'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_derived'] ) ) : '';
		$page_no   = isset( $_GET['ceam_con_page'] ) ? max( 1, absint( $_GET['ceam_con_page'] ) ) : 1;
		$rows      = self::query_events( array( 'search' => $search, 'type' => $type, 'organiser_id' => $organiser, 'status' => $stored ) );
		$live_rows = self::query_events( array( 'status' => 'live' ) );
		$clashes   = self::clash_ids( $live_rows );
		$filtered  = array();
		foreach ( $rows as $row ) {
			$row->_derived = self::row_status( $row );
			$row->_clash   = isset( $clashes[ (int) $row->id ] );
			$row->_review  = self::review_due( $row );
			$row->_going   = self::attendance_count( (int) $row->id );
			if ( 'clashes' === $derived && ! $row->_clash ) {
				continue;
			}
			if ( 'review' === $derived && ! $row->_review ) {
				continue;
			}
			if ( in_array( $derived, array( 'upcoming', 'coming-soon', 'this-weekend', 'archived', 'tbc' ), true ) && $row->_derived !== $derived ) {
				continue;
			}
			if ( 'upcoming' === $derived && 'live' !== $row->status ) {
				continue;
			}
			$filtered[] = $row;
		}
		$per_page = 50;
		$total    = count( $filtered );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$page_no  = min( $page_no, $pages );
		$visible  = array_slice( $filtered, ( $page_no - 1 ) * $per_page, $per_page );
		$base     = admin_url( 'admin.php?page=ceam-con-calendar' );
		?>
		<p><?php esc_html_e( 'Cosplay Allstars own list of UK conventions, verified against each organiser\'s website. Pending entries are drafts and never show in public. Coming Soon, This Weekend and Archived are worked out from the dates, so they are always current; the Review filter lists published entries that have not been checked inside the review window.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'ceam_con_edit', 'new', $base ) ); ?>"><?php esc_html_e( 'Add event', 'cosplay-event-attendees-manager' ); ?></a>
		<a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_con_view', 'import', $base ) ); ?>"><?php esc_html_e( 'Import CSV', 'cosplay-event-attendees-manager' ); ?></a>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-con-organisers' ) ); ?>"><?php esc_html_e( 'Organisers', 'cosplay-event-attendees-manager' ); ?></a></p>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="ceam-con-calendar">
			<p>
			<input type="search" name="ceam_con_q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, venue, town, organiser', 'cosplay-event-attendees-manager' ); ?>">
			<select name="ceam_con_type"><option value=""><?php esc_html_e( 'All types', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::types() as $key => $definition ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $type, $key ); ?>><?php echo esc_html( $definition['label'] ); ?></option><?php endforeach; ?>
			</select>
			<select name="ceam_con_organiser"><option value="0"><?php esc_html_e( 'All organisers', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::get_organisers() as $org ) : ?><option value="<?php echo esc_attr( $org->id ); ?>"<?php selected( $organiser, (int) $org->id ); ?>><?php echo esc_html( $org->name ); ?></option><?php endforeach; ?>
			</select>
			<select name="ceam_con_stored"><option value=""><?php esc_html_e( 'Pending and published', 'cosplay-event-attendees-manager' ); ?></option><option value="pending"<?php selected( $stored, 'pending' ); ?>><?php esc_html_e( 'Pending only', 'cosplay-event-attendees-manager' ); ?></option><option value="live"<?php selected( $stored, 'live' ); ?>><?php esc_html_e( 'Published only', 'cosplay-event-attendees-manager' ); ?></option></select>
			<select name="ceam_con_derived"><option value=""><?php esc_html_e( 'Any date status', 'cosplay-event-attendees-manager' ); ?></option>
			<option value="this-weekend"<?php selected( $derived, 'this-weekend' ); ?>><?php esc_html_e( 'This Weekend', 'cosplay-event-attendees-manager' ); ?></option>
			<option value="coming-soon"<?php selected( $derived, 'coming-soon' ); ?>><?php esc_html_e( 'Coming Soon', 'cosplay-event-attendees-manager' ); ?></option>
			<option value="archived"<?php selected( $derived, 'archived' ); ?>><?php esc_html_e( 'Archived', 'cosplay-event-attendees-manager' ); ?></option>
			<option value="clashes"<?php selected( $derived, 'clashes' ); ?>><?php esc_html_e( 'Clashes with our events', 'cosplay-event-attendees-manager' ); ?></option>
			<option value="review"<?php selected( $derived, 'review' ); ?>><?php esc_html_e( 'Review due', 'cosplay-event-attendees-manager' ); ?></option>
			</select>
			<?php submit_button( __( 'Filter', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</p>
		</form>
		<p><?php echo esc_html( sprintf( /* translators: %d: the number of events matching the filters. */ _n( '%d event', '%d events', $total, 'cosplay-event-attendees-manager' ), $total ) ); ?></p>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Type', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Dates', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Venue', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Organiser', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Going', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Checked', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $visible ) : ?>
				<tr><td colspan="9"><?php esc_html_e( 'No events match those filters.', 'cosplay-event-attendees-manager' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $visible as $row ) : ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( add_query_arg( 'ceam_con_edit', (int) $row->id, $base ) ); ?>"><?php echo esc_html( $row->name ); ?></a></strong><?php if ( $row->is_ours ) : ?> <span class="ceam-con-ours"><?php esc_html_e( '(ours)', 'cosplay-event-attendees-manager' ); ?></span><?php endif; ?></td>
					<td><?php echo esc_html( self::type_label( (string) $row->type ) ); ?></td>
					<td><?php echo esc_html( $row->start_date ? CEAM_Public::event_dates_text( $row ) : __( 'Dates to be confirmed', 'cosplay-event-attendees-manager' ) ); ?></td>
					<td><?php echo esc_html( trim( $row->venue . ( $row->town ? ', ' . $row->town : '' ), ', ' ) ); ?></td>
					<td><?php echo esc_html( $row->organiser_name ? $row->organiser_name : '' ); ?></td>
					<td><?php echo esc_html( 'live' === $row->status ? self::derived_status_label( $row->_derived ) : __( 'Pending', 'cosplay-event-attendees-manager' ) ); ?><?php if ( $row->_clash ) : ?> <strong><?php esc_html_e( 'Clash', 'cosplay-event-attendees-manager' ); ?></strong><?php endif; ?><?php if ( $row->_review ) : ?> <em><?php esc_html_e( 'Review due', 'cosplay-event-attendees-manager' ); ?></em><?php endif; ?></td>
					<td><?php echo esc_html( (string) $row->_going ); ?></td>
					<td><?php echo esc_html( $row->last_checked ? $row->last_checked : '' ); ?></td>
					<td><a href="<?php echo esc_url( add_query_arg( 'ceam_con_edit', (int) $row->id, $base ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $pages > 1 ) : ?>
		<p><?php for ( $p = 1; $p <= $pages; $p++ ) : ?><?php if ( $p === $page_no ) : ?><strong><?php echo esc_html( (string) $p ); ?></strong> <?php else : ?><a href="<?php echo esc_url( add_query_arg( array_merge( $_GET, array( 'ceam_con_page' => $p ) ), $base ) ); ?>"><?php echo esc_html( (string) $p ); ?></a> <?php endif; ?><?php endfor; ?></p>
		<?php endif; ?>
		<?php
	}

	/** The event edit form, for a new event (ID 0) or an existing one. */
	private function render_event_form( $event_id ) {
		$event      = $event_id ? self::get_event( $event_id ) : null;
		$base       = admin_url( 'admin.php?page=ceam-con-calendar' );
		$field      = function ( $name ) use ( $event ) {
			return $event && isset( $event->$name ) ? $event->$name : '';
		};
		?>
		<p><a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Back to the calendar list', 'cosplay-event-attendees-manager' ); ?></a></p>
		<h2><?php echo esc_html( $event ? sprintf( /* translators: %s: the event name. */ __( 'Edit %s', 'cosplay-event-attendees-manager' ), $event->name ) : __( 'Add a calendar event', 'cosplay-event-attendees-manager' ) ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_con_save_event">
			<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
			<?php wp_nonce_field( 'ceam_con_save_event' ); ?>
			<table class="form-table"><tbody>
			<tr><th scope="row"><label for="ceam_con_name"><?php esc_html_e( 'Event name', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_con_name" name="name" value="<?php echo esc_attr( $field( 'name' ) ); ?>" required></td></tr>
			<tr><th scope="row"><label for="ceam_con_organiser_id"><?php esc_html_e( 'Organiser', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_con_organiser_id" name="organiser_id"><option value="0"><?php esc_html_e( 'No organiser', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::get_organisers() as $org ) : ?><option value="<?php echo esc_attr( $org->id ); ?>"<?php selected( (int) $field( 'organiser_id' ), (int) $org->id ); ?>><?php echo esc_html( $org->name ); ?></option><?php endforeach; ?>
			</select> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-con-organisers' ) ); ?>"><?php esc_html_e( 'Manage organisers', 'cosplay-event-attendees-manager' ); ?></a></td></tr>
			<tr><th scope="row"><label for="ceam_con_type"><?php esc_html_e( 'Type', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_con_type" name="type">
			<?php foreach ( self::types() as $key => $definition ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $field( 'type' ) ? (string) $field( 'type' ) : 'comic-con', $key ); ?>><?php echo esc_html( $definition['label'] ); ?></option><?php endforeach; ?>
			</select></td></tr>
			<tr><th scope="row"><label for="ceam_con_start"><?php esc_html_e( 'Start date', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="date" id="ceam_con_start" name="start_date" value="<?php echo esc_attr( $field( 'start_date' ) ); ?>"> <label for="ceam_con_end"><?php esc_html_e( 'End date', 'cosplay-event-attendees-manager' ); ?></label> <input type="date" id="ceam_con_end" name="end_date" value="<?php echo esc_attr( $field( 'end_date' ) ); ?>"><br><span class="description"><?php esc_html_e( 'Leave both empty for an event whose dates are not announced yet; it lists as Dates to be confirmed.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
			<tr><th scope="row"><label for="ceam_con_venue"><?php esc_html_e( 'Venue', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_con_venue" name="venue" value="<?php echo esc_attr( $field( 'venue' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_con_town"><?php esc_html_e( 'Town or city', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_con_town" name="town" value="<?php echo esc_attr( $field( 'town' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_con_region"><?php esc_html_e( 'Region', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_con_region" name="region"><option value=""><?php esc_html_e( 'Not set', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( self::regions() as $region ) : ?><option value="<?php echo esc_attr( $region ); ?>"<?php selected( (string) $field( 'region' ), $region ); ?>><?php echo esc_html( $region ); ?></option><?php endforeach; ?>
			</select></td></tr>
			<tr><th scope="row"><label for="ceam_con_postcode"><?php esc_html_e( 'Postcode', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" id="ceam_con_postcode" name="postcode" value="<?php echo esc_attr( $field( 'postcode' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_con_lat"><?php esc_html_e( 'Map position', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" id="ceam_con_lat" name="lat" value="<?php echo esc_attr( $field( 'lat' ) ); ?>" placeholder="Latitude"> <input type="text" id="ceam_con_lng" name="lng" value="<?php echo esc_attr( $field( 'lng' ) ); ?>" placeholder="Longitude"><br><span class="description"><?php esc_html_e( 'The venue\'s latitude and longitude, for its pin on the map. Leave both empty and the event simply has no pin.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
			<tr><th scope="row"><label for="ceam_con_website"><?php esc_html_e( 'Event website', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" id="ceam_con_website" name="website_url" value="<?php echo esc_attr( $field( 'website_url' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_con_booking"><?php esc_html_e( 'Bookings link', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" id="ceam_con_booking" name="booking_url" value="<?php echo esc_attr( $field( 'booking_url' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_con_exhibitor"><?php esc_html_e( 'Exhibitors page', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" id="ceam_con_exhibitor" name="exhibitor_url" value="<?php echo esc_attr( $field( 'exhibitor_url' ) ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_con_ticket"><?php esc_html_e( 'Tickets from (£)', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="number" step="0.01" min="0" id="ceam_con_ticket" name="ticket_from" value="<?php echo esc_attr( $field( 'ticket_from' ) ); ?>"> <input type="text" class="regular-text" name="ticket_note" value="<?php echo esc_attr( $field( 'ticket_note' ) ); ?>" placeholder="<?php esc_attr_e( 'For example: day and weekend tickets', 'cosplay-event-attendees-manager' ); ?>"></td></tr>
			<tr><th scope="row"><label for="ceam_con_description"><?php esc_html_e( 'Description', 'cosplay-event-attendees-manager' ); ?></label></th><td><textarea class="large-text" rows="4" id="ceam_con_description" name="description"><?php echo esc_textarea( $field( 'description' ) ); ?></textarea><br><span class="description"><?php esc_html_e( 'Our own short words about the event, shown in full in the details view and cut on the card.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Cover image', 'cosplay-event-attendees-manager' ); ?></th><td><?php $this->media_picker_html( 'image_id', (int) $field( 'image_id' ), __( 'Cover image', 'cosplay-event-attendees-manager' ) ); ?></td></tr>
			<tr><th scope="row"><label for="ceam_con_source"><?php esc_html_e( 'Source page', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" id="ceam_con_source" name="source_url" value="<?php echo esc_attr( $field( 'source_url' ) ); ?>"><br><span class="description"><?php esc_html_e( 'The organiser page this entry was taken from. Admin only, never shown in public; it is where the monthly review goes back to.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
			<tr><th scope="row"><label for="ceam_con_checked"><?php esc_html_e( 'Last checked', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="date" id="ceam_con_checked" name="last_checked" value="<?php echo esc_attr( $field( 'last_checked' ) ); ?>"> <label><input type="checkbox" name="checked_now" value="1"> <?php esc_html_e( 'I have checked this entry against the organiser\'s website today', 'cosplay-event-attendees-manager' ); ?></label></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Our event', 'cosplay-event-attendees-manager' ); ?></th><td><label><input type="checkbox" name="is_ours" value="1"<?php checked( (int) $field( 'is_ours' ), 1 ); ?>> <?php esc_html_e( 'This is one of Cosplay Allstars own events (highlighted, and the clash check measures other events against it)', 'cosplay-event-attendees-manager' ); ?></label></td></tr>
			<tr><th scope="row"><label for="ceam_con_status"><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_con_status" name="status"><option value="pending"<?php selected( (string) $field( 'status' ), 'pending' ); ?>><?php esc_html_e( 'Pending (draft, never public)', 'cosplay-event-attendees-manager' ); ?></option><option value="live"<?php selected( (string) $field( 'status' ), 'live' ); ?>><?php esc_html_e( 'Published', 'cosplay-event-attendees-manager' ); ?></option></select></td></tr>
			</tbody></table>
			<?php submit_button( __( 'Save event', 'cosplay-event-attendees-manager' ) ); ?>
		</form>
		<?php if ( $event ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px;">
			<input type="hidden" name="action" value="ceam_con_duplicate_event">
			<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
			<?php wp_nonce_field( 'ceam_con_duplicate_event' ); ?>
			<?php submit_button( __( 'Duplicate as next year', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<p><a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_con_delete', $event_id, $base ) ); ?>"><?php esc_html_e( 'Delete this event', 'cosplay-event-attendees-manager' ); ?></a></p>
		<?php endif; ?>
		<?php $this->print_media_script();
	}

	/** The delete check for one event: nothing is deleted from a link alone. */
	private function render_event_delete( $event_id ) {
		$event = self::get_event( $event_id );
		$base  = admin_url( 'admin.php?page=ceam-con-calendar' );
		if ( ! $event ) {
			echo '<p>' . esc_html__( 'That event no longer exists.', 'cosplay-event-attendees-manager' ) . '</p><p><a href="' . esc_url( $base ) . '">' . esc_html__( 'Back to the calendar list', 'cosplay-event-attendees-manager' ) . '</a></p>';
			return;
		}
		?>
		<h2><?php echo esc_html( sprintf( /* translators: %s: the event name. */ __( 'Delete %s?', 'cosplay-event-attendees-manager' ), $event->name ) ); ?></h2>
		<p><?php echo esc_html( sprintf( /* translators: %d: the number of attendance ticks that go with the event. */ __( 'This deletes the event and its %d attendance ticks. It cannot be undone.', 'cosplay-event-attendees-manager' ), self::attendance_count( $event_id ) ) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_con_delete_event">
			<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
			<?php wp_nonce_field( 'ceam_con_delete_event' ); ?>
			<?php submit_button( __( 'Delete the event', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_con_edit', $event_id, $base ) ); ?>"><?php esc_html_e( 'Keep it', 'cosplay-event-attendees-manager' ); ?></a>
		</form>
		<?php
	}

	/** The import view: the upload, the documented headers, and a waiting dry run's report. */
	private function render_import_view() {
		$base   = admin_url( 'admin.php?page=ceam-con-calendar' );
		$parsed = get_transient( self::IMPORT_TRANSIENT . get_current_user_id() );
		?>
		<p><a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Back to the calendar list', 'cosplay-event-attendees-manager' ); ?></a></p>
		<h2><?php esc_html_e( 'Import calendar events from CSV', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Headers:', 'cosplay-event-attendees-manager' ); ?> <code><?php echo esc_html( implode( ',', self::import_headers() ) ); ?></code></p>
		<p><?php esc_html_e( 'Dates as YYYY-MM-DD where you can (other recognisable spellings are converted, and anything that is not a date is reported, never guessed). Organisers are matched by name and created where missing. An event matching an existing one on organiser, name and start date updates it, keeping its published state and cover image; every other row arrives as a new Pending entry. Cover images and logos are set on the edit screens after import, because attachment numbers do not travel between sites. The first pass is a dry run: nothing is written until you apply it.', 'cosplay-event-attendees-manager' ); ?></p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_con_import">
			<?php wp_nonce_field( 'ceam_con_import' ); ?>
			<input type="file" name="ceam_con_csv" accept=".csv,text/csv" required>
			<?php submit_button( __( 'Run the dry run', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( is_array( $parsed ) && isset( $parsed['report'] ) ) : $report = $parsed['report']; ?>
		<hr>
		<h3><?php esc_html_e( 'Dry run report', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php echo esc_html( sprintf( /* translators: 1: rows that would be created, 2: rows that would update existing events. */ __( '%1$d new events, %2$d updates to existing events.', 'cosplay-event-attendees-manager' ), (int) $report['creates'], (int) $report['updates'] ) ); ?></p>
		<?php if ( ! empty( $report['new_orgs'] ) ) : ?><p><?php esc_html_e( 'Organisers that would be created:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( implode( ', ', $report['new_orgs'] ) ); ?></p><?php endif; ?>
		<?php if ( ! empty( $report['errors'] ) ) : ?>
		<p><strong><?php esc_html_e( 'Rows that cannot be imported:', 'cosplay-event-attendees-manager' ); ?></strong></p>
		<ul><?php foreach ( $report['errors'] as $error ) : ?><li><?php echo esc_html( $error ); ?></li><?php endforeach; ?></ul>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_con_import_apply">
			<?php wp_nonce_field( 'ceam_con_import_apply' ); ?>
			<?php submit_button( __( 'Apply this import', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
		</form>
		<?php endif; ?>
		<?php
	}

	/** The Con Organisers screen: the list and the edit form. */
	public function render_organisers_screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		echo '<div class="wrap">';
		CEAM_Admin_Navigation::render_tabs( 'ceam-con-organisers' );
		echo '<h1>' . esc_html__( 'Con Calendar organisers', 'cosplay-event-attendees-manager' ) . '</h1>';
		$this->render_admin_notice();
		if ( ! self::db_ready() ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The calendar database is not ready yet.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		$base   = admin_url( 'admin.php?page=ceam-con-organisers' );
		$edit   = isset( $_GET['ceam_con_edit'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_con_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which form to show.
		$delete = isset( $_GET['ceam_con_delete'] ) ? absint( $_GET['ceam_con_delete'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the delete check asks first.
		if ( $delete ) {
			$organiser = self::get_organiser( $delete );
			?>
			<h2><?php echo esc_html( $organiser ? sprintf( /* translators: %s: the organiser name. */ __( 'Delete %s?', 'cosplay-event-attendees-manager' ), $organiser->name ) : __( 'That organiser no longer exists.', 'cosplay-event-attendees-manager' ) ); ?></h2>
			<?php if ( $organiser ) : ?>
			<p><?php esc_html_e( 'The organiser is deleted. Its events are kept and simply show no organiser until they are given one.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_con_delete_organiser">
				<input type="hidden" name="organiser_id" value="<?php echo esc_attr( $delete ); ?>">
				<?php wp_nonce_field( 'ceam_con_delete_organiser' ); ?>
				<?php submit_button( __( 'Delete the organiser', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
				<a class="button" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Keep it', 'cosplay-event-attendees-manager' ); ?></a>
			</form>
			<?php endif; ?>
			<?php
		} elseif ( '' !== $edit ) {
			$organiser = 'new' === $edit ? null : self::get_organiser( absint( $edit ) );
			?>
			<p><a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Back to the organisers list', 'cosplay-event-attendees-manager' ); ?></a></p>
			<h2><?php echo esc_html( $organiser ? sprintf( /* translators: %s: the organiser name. */ __( 'Edit %s', 'cosplay-event-attendees-manager' ), $organiser->name ) : __( 'Add an organiser', 'cosplay-event-attendees-manager' ) ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_con_save_organiser">
				<input type="hidden" name="organiser_id" value="<?php echo esc_attr( $organiser ? (int) $organiser->id : 0 ); ?>">
				<?php wp_nonce_field( 'ceam_con_save_organiser' ); ?>
				<table class="form-table"><tbody>
				<tr><th scope="row"><label for="ceam_con_org_name"><?php esc_html_e( 'Organiser name', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="text" class="regular-text" id="ceam_con_org_name" name="name" value="<?php echo esc_attr( $organiser ? $organiser->name : '' ); ?>" required></td></tr>
				<tr><th scope="row"><label for="ceam_con_org_website"><?php esc_html_e( 'Website', 'cosplay-event-attendees-manager' ); ?></label></th><td><input type="url" class="large-text" id="ceam_con_org_website" name="website_url" value="<?php echo esc_attr( $organiser ? $organiser->website_url : '' ); ?>"></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Logo', 'cosplay-event-attendees-manager' ); ?></th><td><?php $this->media_picker_html( 'logo_id', $organiser ? (int) $organiser->logo_id : 0, __( 'Logo', 'cosplay-event-attendees-manager' ) ); ?></td></tr>
				<tr><th scope="row"><label for="ceam_con_org_notes"><?php esc_html_e( 'Notes', 'cosplay-event-attendees-manager' ); ?></label></th><td><textarea class="large-text" rows="3" id="ceam_con_org_notes" name="notes"><?php echo esc_textarea( $organiser ? $organiser->notes : '' ); ?></textarea><br><span class="description"><?php esc_html_e( 'Admin only, never shown in public.', 'cosplay-event-attendees-manager' ); ?></span></td></tr>
				</tbody></table>
				<?php submit_button( __( 'Save organiser', 'cosplay-event-attendees-manager' ) ); ?>
			</form>
			<?php if ( $organiser ) : ?>
			<p><a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_con_delete', (int) $organiser->id, $base ) ); ?>"><?php esc_html_e( 'Delete this organiser', 'cosplay-event-attendees-manager' ); ?></a></p>
			<?php endif; ?>
			<?php $this->print_media_script(); ?>
			<?php
		} else {
			global $wpdb;
			$tables = CEAM_Database::get_table_names();
			$counts = array();
			foreach ( (array) $wpdb->get_results( "SELECT organiser_id, COUNT(*) AS total FROM {$tables['con_events']} GROUP BY organiser_id" ) as $count_row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself and there is no input.
				$counts[ (int) $count_row->organiser_id ] = (int) $count_row->total;
			}
			?>
			<p><?php esc_html_e( 'One record per organiser, reused across every year: their logo and website are set once here and show on every event they run.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'ceam_con_edit', 'new', $base ) ); ?>"><?php esc_html_e( 'Add organiser', 'cosplay-event-attendees-manager' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-con-calendar' ) ); ?>"><?php esc_html_e( 'Calendar events', 'cosplay-event-attendees-manager' ); ?></a></p>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Logo', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Organiser', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Website', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Events', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
				<?php $organisers = self::get_organisers(); ?>
				<?php if ( ! $organisers ) : ?><tr><td colspan="5"><?php esc_html_e( 'No organisers yet.', 'cosplay-event-attendees-manager' ); ?></td></tr><?php endif; ?>
				<?php foreach ( $organisers as $organiser ) : $logo = (int) $organiser->logo_id ? wp_get_attachment_image_url( (int) $organiser->logo_id, 'thumbnail' ) : ''; ?>
					<tr>
						<td><?php if ( $logo ) : ?><img src="<?php echo esc_url( $logo ); ?>" alt="" style="max-width:60px;max-height:60px;"><?php endif; ?></td>
						<td><strong><a href="<?php echo esc_url( add_query_arg( 'ceam_con_edit', (int) $organiser->id, $base ) ); ?>"><?php echo esc_html( $organiser->name ); ?></a></strong></td>
						<td><?php if ( $organiser->website_url ) : ?><a href="<?php echo esc_url( $organiser->website_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $organiser->website_url ); ?></a><?php endif; ?></td>
						<td><?php echo esc_html( (string) ( isset( $counts[ (int) $organiser->id ] ) ? $counts[ (int) $organiser->id ] : 0 ) ); ?></td>
						<td><a href="<?php echo esc_url( add_query_arg( 'ceam_con_edit', (int) $organiser->id, $base ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
		}
		echo '</div>';
	}

	// ---------------------------------------------------------------
	// Public calendar: the [ceam_con_calendar] shortcode
	// ---------------------------------------------------------------

	/** The current page address with the calendar's filter values, for the controls and the tick's return. */
	/** The query var carrying the pretty filter path (0.101.0). */
	public function pretty_query_vars( $vars ) {
		$vars[] = 'ceam_con_path';
		return $vars;
	}

	/**
	 * The rewrite rule handing pretty filter paths to the calendar
	 * page (0.101.0). The page's own child pages are excluded, so
	 * they keep their own addresses.
	 */
	public function register_pretty_url() {
		$page = get_page_by_path( 'events/calendar' );
		if ( ! $page ) {
			return;
		}
		$exclude  = '';
		$children = get_pages( array( 'parent' => (int) $page->ID, 'post_status' => 'publish' ) );
		if ( $children ) {
			$slugs = array();
			foreach ( $children as $child ) {
				$slugs[] = preg_quote( $child->post_name, '/' );
			}
			$exclude = '(?!' . implode( '|', $slugs ) . '(?:/|$))';
		}
		add_rewrite_rule( '^events/calendar/' . $exclude . '(.+)/?$', 'index.php?pagename=events/calendar&ceam_con_path=$matches[1]', 'top' );
	}

	/**
	 * Flush the stored rewrite rules once per plugin version
	 * (0.101.0), after both pretty rules have registered, so the
	 * new rules take effect without a manual permalinks visit.
	 * Hooked from the calendar module; the directory module's rule
	 * is registered on the same init pass, before priority 99.
	 */
	/** When a page is saved directly under the Maker Resources or
	 * Calendar pages, flush the rewrite rules (0.102.1): the two
	 * pretty path rules bake their child page exclusions in at
	 * flush time, so a new child page's address only resolves
	 * once the rules are regenerated. Saving such a page now
	 * does that regeneration itself.
	 */
	public static function maybe_flush_for_child_page( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status || ! $post->post_parent ) {
			return;
		}
		$parent = get_post( $post->post_parent );
		if ( $parent && in_array( $parent->post_name, array( 'maker-resources', 'calendar' ), true ) ) {
			flush_rewrite_rules( false );
		}
	}

	public static function maybe_flush_pretty_urls() {
		if ( get_option( 'ceam_pretty_urls_for' ) !== CEAM_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'ceam_pretty_urls_for', CEAM_VERSION );
		}
	}

	/**
	 * Split a pretty filter path into its raw values (0.101.0):
	 * type/<slug>, month/<YYYY-MM>, when/<status> and
	 * region/<slug> in any order, plus a bare map or archive
	 * segment for the view. Unknown segments are ignored, and a
	 * when value that is not a real status is dropped. Pure.
	 */
	public static function parse_path( $path ) {
		$found    = array( 'type' => '', 'month' => '', 'status' => '', 'region' => '', 'view' => 'list' );
		$segments = array_values( array_filter( explode( '/', trim( (string) $path, '/' ) ), 'strlen' ) );
		$count    = count( $segments );
		for ( $i = 0; $i < $count; $i++ ) {
			$segment = $segments[ $i ];
			if ( 'map' === $segment || 'archive' === $segment ) {
				$found['view'] = $segment;
				continue;
			}
			if ( in_array( $segment, array( 'type', 'month', 'when', 'region' ), true ) && isset( $segments[ $i + 1 ] ) ) {
				$value = $segments[ $i + 1 ];
				if ( 'when' === $segment ) {
					$found['status'] = in_array( $value, array( 'this-weekend', 'coming-soon' ), true ) ? $value : '';
				} else {
					$found[ $segment ] = $value;
				}
				$i++;
			}
		}
		return $found;
	}

	/** The region name a pretty path slug stands for, or '' (0.101.0). */
	public static function resolve_region_slug( $slug ) {
		foreach ( self::regions() as $name ) {
			if ( sanitize_title( $name ) === $slug ) {
				return $name;
			}
		}
		return '';
	}

	/** The effective filter state of the render in progress, for calendar_url() (0.101.0). */
	private static $current = null;

	private static function calendar_url( $overrides = array() ) {
		$values = self::$current;
		if ( null === $values ) {
			$values = array( 'ceam_con_q' => '', 'ceam_con_type' => '', 'ceam_con_month' => '', 'ceam_con_status' => '', 'ceam_con_region' => '', 'ceam_con_view' => 'list' );
			foreach ( array_keys( $values ) as $key ) {
				if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filters, echoed back into links.
					$values[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
				}
			}
		}
		foreach ( $overrides as $key => $value ) {
			$values[ $key ] = null === $value ? ( 'ceam_con_view' === $key ? 'list' : '' ) : $value;
		}
		$segments = array();
		if ( '' !== (string) $values['ceam_con_type'] ) {
			$segments[] = 'type/' . $values['ceam_con_type'];
		}
		if ( '' !== (string) $values['ceam_con_month'] ) {
			$segments[] = 'month/' . $values['ceam_con_month'];
		}
		if ( '' !== (string) $values['ceam_con_status'] ) {
			$segments[] = 'when/' . $values['ceam_con_status'];
		}
		if ( '' !== (string) $values['ceam_con_region'] ) {
			$segments[] = 'region/' . sanitize_title( (string) $values['ceam_con_region'] );
		}
		if ( in_array( $values['ceam_con_view'], array( 'map', 'archive' ), true ) ) {
			$segments[] = $values['ceam_con_view'];
		}
		$url = get_permalink();
		if ( $segments ) {
			$url = trailingslashit( $url ) . implode( '/', $segments ) . '/';
		}
		if ( '' !== (string) $values['ceam_con_q'] ) {
			$url = add_query_arg( 'ceam_con_q', $values['ceam_con_q'], $url );
		}
		return $url;
	}

	/** The 50 character cut the Gallery cards and Our Members bios use (0.94.2's rule, shared shape). */
	private static function cut_text( $text, $length = 50 ) {
		$text = trim( (string) $text );
		if ( strlen( $text ) <= $length ) {
			return array( $text, false );
		}
		$cut  = substr( $text, 0, $length );
		$last = strrpos( $cut, ' ' );
		if ( false !== $last && $last >= 30 ) {
			$cut = substr( $cut, 0, $last );
		}
		return array( rtrim( $cut ), true );
	}

	/**
	 * Render the public calendar. Only published
	 * entries ever appear; the stored Pending state and
	 * the admin fields (source page, notes) never reach
	 * this render. Filters arrive as query arguments so
	 * a filtered view can be linked to, and the archive
	 * view is the same page with ceam_con_view=archive.
	 *
	 * @param array $atts Shortcode attributes (none defined).
	 * @return string HTML.
	 */
	public function render_shortcode( $atts ) {
		wp_enqueue_style( 'ceam-con-calendar' );
		if ( ! self::db_ready() ) {
			return '<div class="ceam-con-calendar"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The calendar is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		$view   = isset( $_GET['ceam_con_view'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_view'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filters.
		$search = isset( $_GET['ceam_con_q'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_con_q'] ) ) : '';
		$type   = isset( $_GET['ceam_con_type'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_type'] ) ) : '';
		$month  = isset( $_GET['ceam_con_month'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_con_month'] ) ) : '';
		$status = isset( $_GET['ceam_con_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_status'] ) ) : '';
		$region = isset( $_GET['ceam_con_region'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_con_region'] ) ) : '';
		$con_path = (string) get_query_var( 'ceam_con_path' );
		if ( '' !== $con_path ) {
			$parsed = self::parse_path( $con_path );
			$types  = self::types();
			if ( '' !== $parsed['type'] && isset( $types[ $parsed['type'] ] ) ) {
				$type = $parsed['type'];
			}
			if ( '' !== $parsed['month'] ) {
				$month = $parsed['month'];
			}
			if ( '' !== $parsed['status'] ) {
				$status = $parsed['status'];
			}
			if ( '' !== $parsed['region'] ) {
				$region = self::resolve_region_slug( $parsed['region'] );
			}
			if ( 'list' !== $parsed['view'] ) {
				$view = $parsed['view'];
			}
		}
		self::$current = array( 'ceam_con_q' => $search, 'ceam_con_type' => $type, 'ceam_con_month' => $month, 'ceam_con_status' => $status, 'ceam_con_region' => $region, 'ceam_con_view' => $view );
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$month = '';
		}
		$rows = self::query_events( array( 'status' => 'live', 'search' => $search, 'type' => $type, 'region' => $region, 'month' => $month ) );
		$archive = 'archive' === $view;
		$shown   = array();
		foreach ( $rows as $row ) {
			$row->_derived = self::row_status( $row );
			$is_archived   = 'archived' === $row->_derived;
			if ( $archive !== $is_archived ) {
				continue;
			}
			if ( ! $archive && in_array( $status, array( 'this-weekend', 'coming-soon' ), true ) && $row->_derived !== $status ) {
				continue;
			}
			$shown[] = $row;
		}
		if ( $archive ) {
			$shown = array_reverse( $shown );
		}
		$out = '<div class="ceam-con-calendar" id="ceam-con-calendar">';
		$out .= $this->render_controls( $view, $search, $type, $month, $status, $region );
		if ( ! $rows && ! $archive ) {
			$out .= '<p class="ceam-con-empty">' . esc_html__( 'No conventions are listed yet. Please check back soon.', 'cosplay-event-attendees-manager' ) . '</p>';
		} elseif ( ! $shown ) {
			$out .= '<p class="ceam-con-empty">' . esc_html__( 'No conventions match those filters.', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( self::calendar_url( array( 'ceam_con_q' => null, 'ceam_con_type' => null, 'ceam_con_month' => null, 'ceam_con_status' => null, 'ceam_con_region' => null ) ) ) . '">' . esc_html__( 'Clear the filters', 'cosplay-event-attendees-manager' ) . '</a></p>';
		} else {
			if ( 'map' === $view && self::map_enabled() ) {
				$out .= $this->render_map( $shown );
			}
			$out .= '<div class="ceam-con-grid">';
			foreach ( $shown as $row ) {
				$out .= $this->render_card( $row );
			}
			$out .= '</div>';
			foreach ( $shown as $row ) {
				$out .= $this->render_modal( $row );
			}
			wp_enqueue_script( 'ceam-con-calendar' );
		}
		if ( self::submissions_enabled() ) {
			$submit_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_con_submit' );
			if ( '' !== $submit_url && get_permalink() !== $submit_url ) {
				$out .= '<p class="ceam-con-submit-link">' . esc_html__( 'Know a convention we have missed?', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( $submit_url ) . '">' . esc_html__( 'Submit an event for review', 'cosplay-event-attendees-manager' ) . '</a></p>';
			}
		}
		$out .= '</div>';
		return $out;
	}

	/** The search, filter and view controls at the head of the calendar. */
	private function render_controls( $view, $search, $type, $month, $status, $region ) {
		$months = array();
		$cursor = new DateTimeImmutable( current_time( 'Y-m-01' ), new DateTimeZone( 'UTC' ) );
		for ( $i = 0; $i < 14; $i++ ) {
			$months[ $cursor->format( 'Y-m' ) ] = $cursor->format( 'F Y' );
			$cursor = $cursor->modify( '+1 month' );
		}
		$out  = '<form class="ceam-con-controls" method="get" action="' . esc_url( get_permalink() ) . '">';
		$out .= '<p class="ceam-con-search"><label class="screen-reader-text" for="ceam-con-q">' . esc_html__( 'Search conventions', 'cosplay-event-attendees-manager' ) . '</label><input type="search" id="ceam-con-q" name="ceam_con_q" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search name, venue, town or organiser', 'cosplay-event-attendees-manager' ) . '"></p>';
		$out .= '<p class="ceam-con-filters">';
		$out .= '<select name="ceam_con_type" aria-label="' . esc_attr__( 'Type', 'cosplay-event-attendees-manager' ) . '"><option value="">' . esc_html__( 'All types', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::types() as $key => $definition ) {
			$out .= '<option value="' . esc_attr( $key ) . '"' . selected( $type, $key, false ) . '>' . esc_html( $definition['label'] ) . '</option>';
		}
		$out .= '</select>';
		$out .= '<select name="ceam_con_month" aria-label="' . esc_attr__( 'Month', 'cosplay-event-attendees-manager' ) . '"><option value="">' . esc_html__( 'All months', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( $months as $value => $label ) {
			$out .= '<option value="' . esc_attr( $value ) . '"' . selected( $month, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$out .= '</select>';
		$out .= '<select name="ceam_con_status" aria-label="' . esc_attr__( 'When', 'cosplay-event-attendees-manager' ) . '"><option value="">' . esc_html__( 'All upcoming', 'cosplay-event-attendees-manager' ) . '</option>';
		$out .= '<option value="this-weekend"' . selected( $status, 'this-weekend', false ) . '>' . esc_html__( 'This Weekend', 'cosplay-event-attendees-manager' ) . '</option>';
		$out .= '<option value="coming-soon"' . selected( $status, 'coming-soon', false ) . '>' . esc_html__( 'Coming Soon', 'cosplay-event-attendees-manager' ) . '</option>';
		$out .= '</select>';
		$out .= '<select name="ceam_con_region" aria-label="' . esc_attr__( 'Region', 'cosplay-event-attendees-manager' ) . '"><option value="">' . esc_html__( 'All regions', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::regions() as $name ) {
			$out .= '<option value="' . esc_attr( $name ) . '" data-slug="' . esc_attr( sanitize_title( $name ) ) . '"' . selected( $region, $name, false ) . '>' . esc_html( $name ) . '</option>';
		}
		$out .= '</select>';
		if ( 'archive' === $view ) {
			$out .= '<input type="hidden" name="ceam_con_view" value="archive">';
		}
		$out .= '<button type="submit" class="ceam-button ceam-button--secondary">' . esc_html__( 'Filter', 'cosplay-event-attendees-manager' ) . '</button>';
		$out .= '</p></form>';
		$out .= '<p class="ceam-con-views">';
		if ( 'archive' !== $view ) {
			$out .= '<a class="ceam-con-view-link" href="' . esc_url( self::calendar_url( array( 'ceam_con_view' => 'list' ) ) ) . '">' . esc_html__( 'List', 'cosplay-event-attendees-manager' ) . '</a> ';
			if ( self::map_enabled() ) {
				$out .= '<a class="ceam-con-view-link" href="' . esc_url( self::calendar_url( array( 'ceam_con_view' => 'map' ) ) ) . '">' . esc_html__( 'Map', 'cosplay-event-attendees-manager' ) . '</a> ';
			}
			$out .= '<a class="ceam-con-view-link" href="' . esc_url( self::calendar_url( array( 'ceam_con_view' => 'archive', 'ceam_con_status' => null ) ) ) . '">' . esc_html__( 'Archive', 'cosplay-event-attendees-manager' ) . '</a>';
		} else {
			$out .= '<a class="ceam-con-view-link" href="' . esc_url( self::calendar_url( array( 'ceam_con_view' => 'list' ) ) ) . '">' . esc_html__( 'Back to upcoming conventions', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		$out .= '</p>';
		return $out;
	}

	/** The map block: a container and its pins as JSON, built by the calendar script. */
	private function render_map( $rows ) {
		$pins = array();
		foreach ( $rows as $row ) {
			if ( null === $row->lat || null === $row->lng ) {
				continue;
			}
			$pins[] = array(
				'id'     => (int) $row->id,
				'name'   => (string) $row->name,
				'dates'  => $row->start_date ? CEAM_Public::event_dates_text( $row ) : '',
				'town'   => (string) $row->town,
				'lat'    => (float) $row->lat,
				'lng'    => (float) $row->lng,
				'colour' => self::type_colour( (string) $row->type ),
			);
		}
		if ( ! $pins ) {
			return '<p class="ceam-con-map-empty">' . esc_html__( 'None of the events in this view has a map location yet, so there is nothing to pin. The list below shows them all.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		wp_enqueue_style( 'ceam-leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4' );
		wp_enqueue_script( 'ceam-leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true );
		return '<div class="ceam-con-map" id="ceam-con-map" role="application" aria-label="' . esc_attr__( 'Map of conventions', 'cosplay-event-attendees-manager' ) . '"></div><script type="application/json" id="ceam-con-map-data">' . wp_json_encode( $pins ) . '</script>';
	}

	/** One event's card in the public grid. */
	private function render_card( $row ) {
		$colour = self::type_colour( (string) $row->type );
		$out    = '<article class="ceam-con-card' . ( $row->is_ours ? ' ceam-con-card--ours' : '' ) . '" id="ceam-con-' . (int) $row->id . '" style="--ceam-con-type:' . esc_attr( $colour ) . '">';
		if ( (int) $row->image_id ) {
			$out .= wp_get_attachment_image( (int) $row->image_id, 'medium_large', false, array( 'class' => 'ceam-con-card-cover', 'alt' => '' ) );
		} else {
			$out .= '<div class="ceam-con-card-cover ceam-con-card-cover--empty" aria-hidden="true"><span>' . esc_html( self::type_label( (string) $row->type ) ) . '</span></div>';
		}
		$out .= '<div class="ceam-con-card-body">';
		if ( $row->is_ours ) {
			$out .= '<p class="ceam-con-ours-badge">' . esc_html__( 'Cosplay Allstars event', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		$out .= '<h2 class="ceam-con-card-title ceam-title">' . esc_html( $row->name ) . '</h2>';
		$dates = $row->start_date ? CEAM_Public::event_dates_text( $row ) : '';
		$out .= '<p class="ceam-con-card-dates">' . esc_html( '' !== $dates ? $dates : __( 'Dates to be confirmed', 'cosplay-event-attendees-manager' ) ) . '</p>';
		$place = trim( (string) $row->venue . ( $row->town ? ', ' . $row->town : '' ), ', ' );
		if ( '' !== $place ) {
			$out .= '<p class="ceam-con-card-place">' . esc_html( $place ) . '</p>';
		}
		if ( $row->organiser_name ) {
			$out .= '<p class="ceam-con-card-organiser">';
			if ( (int) $row->organiser_logo_id ) {
				$logo = wp_get_attachment_image_url( (int) $row->organiser_logo_id, 'thumbnail' );
				if ( $logo ) {
					$out .= '<img class="ceam-con-organiser-logo" src="' . esc_url( $logo ) . '" alt=""> ';
				}
			}
			$out .= esc_html( sprintf( /* translators: %s: the organiser's name. */ __( 'By %s', 'cosplay-event-attendees-manager' ), $row->organiser_name ) ) . '</p>';
		}
		$out .= '<p class="ceam-con-card-chips"><span class="ceam-con-chip ceam-con-chip--type">' . esc_html( self::type_label( (string) $row->type ) ) . '</span>';
		if ( in_array( $row->_derived, array( 'this-weekend', 'coming-soon' ), true ) ) {
			$out .= ' <span class="ceam-con-chip ceam-con-chip--status">' . esc_html( self::derived_status_label( $row->_derived ) ) . '</span>';
		}
		$out .= '</p>';
		if ( null !== $row->ticket_from ) {
			$out .= '<p class="ceam-con-card-tickets">' . esc_html( sprintf( /* translators: %s: the lowest ticket price, formatted. */ __( 'Tickets from £%s', 'cosplay-event-attendees-manager' ), number_format_i18n( (float) $row->ticket_from, 2 ) ) ) . '</p>';
		}
		if ( '' !== trim( (string) $row->description ) ) {
			list( $cut, $was_cut ) = self::cut_text( wp_strip_all_tags( (string) $row->description ) );
			$out .= '<p class="ceam-con-card-text">' . esc_html( $cut ) . ( $was_cut ? ' …' : '' ) . '</p>';
		}
		$attendees = self::visible_attendees( (int) $row->id );
		if ( $attendees ) {
			$out .= '<p class="ceam-con-card-going">' . esc_html( sprintf( /* translators: %d: the number of members going that this viewer may see. */ _n( '%d member going', '%d members going', count( $attendees ), 'cosplay-event-attendees-manager' ), count( $attendees ) ) ) . '</p>';
		}
		$out .= '<p class="ceam-con-card-actions"><button type="button" class="ceam-button ceam-button--primary" data-ceam-con-open="ceam-con-modal-' . (int) $row->id . '" aria-haspopup="dialog">' . esc_html__( 'Details', 'cosplay-event-attendees-manager' ) . '</button>';
		if ( '' !== (string) $row->booking_url ) {
			$out .= ' <a class="ceam-button ceam-button--secondary" href="' . esc_url( $row->booking_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Book tickets', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		$out .= '</p>';
		$out .= '</div></article>';
		return $out;
	}

	/** One event's detail modal, with the attending block. */
	private function render_modal( $row ) {
		$out  = '<dialog class="ceam-con-modal" id="ceam-con-modal-' . (int) $row->id . '" aria-labelledby="ceam-con-modal-title-' . (int) $row->id . '">';
		$out .= '<div class="ceam-con-modal-head"><h2 class="ceam-title" id="ceam-con-modal-title-' . (int) $row->id . '">' . esc_html( $row->name ) . '</h2><button type="button" class="ceam-button ceam-button--secondary" data-ceam-con-close>' . esc_html__( 'Close', 'cosplay-event-attendees-manager' ) . '</button></div>';
		if ( (int) $row->image_id ) {
			$out .= wp_get_attachment_image( (int) $row->image_id, 'large', false, array( 'class' => 'ceam-con-modal-cover', 'alt' => '' ) );
		}
		$dates = $row->start_date ? CEAM_Public::event_dates_text( $row ) : '';
		$out .= '<p class="ceam-con-modal-dates">' . esc_html( '' !== $dates ? $dates : __( 'Dates to be confirmed', 'cosplay-event-attendees-manager' ) ) . '</p>';
		$place = trim( (string) $row->venue . ( $row->town ? ', ' . $row->town : '' ) . ( $row->postcode ? ', ' . $row->postcode : '' ), ', ' );
		if ( '' !== $place ) {
			$out .= '<p class="ceam-con-modal-place">' . esc_html( $place ) . '</p>';
		}
		if ( $row->organiser_name ) {
			$out .= '<p class="ceam-con-modal-organiser">' . esc_html( sprintf( /* translators: %s: the organiser's name. */ __( 'Organised by %s', 'cosplay-event-attendees-manager' ), $row->organiser_name ) ) . '</p>';
		}
		if ( '' !== trim( (string) $row->description ) ) {
			$out .= '<p class="ceam-con-modal-text">' . esc_html( (string) $row->description ) . '</p>';
		}
		if ( null !== $row->ticket_from || '' !== trim( (string) $row->ticket_note ) ) {
			$ticket = '';
			if ( null !== $row->ticket_from ) {
				$ticket = sprintf( /* translators: %s: the lowest ticket price, formatted. */ __( 'Tickets from £%s', 'cosplay-event-attendees-manager' ), number_format_i18n( (float) $row->ticket_from, 2 ) );
			}
			if ( '' !== trim( (string) $row->ticket_note ) ) {
				$ticket .= ( '' !== $ticket ? ' - ' : '' ) . (string) $row->ticket_note;
			}
			$out .= '<p class="ceam-con-modal-tickets">' . esc_html( $ticket ) . '</p>';
		}
		$out .= '<p class="ceam-con-modal-actions">';
		$website = '' !== (string) $row->website_url ? (string) $row->website_url : (string) $row->organiser_website_url;
		if ( '' !== $website ) {
			$out .= '<a class="ceam-button ceam-button--secondary" href="' . esc_url( $website ) . '" target="_blank" rel="noopener">' . esc_html__( 'Event website', 'cosplay-event-attendees-manager' ) . '</a> ';
		}
		if ( '' !== (string) $row->booking_url ) {
			$out .= '<a class="ceam-button ceam-button--primary" href="' . esc_url( $row->booking_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Book tickets', 'cosplay-event-attendees-manager' ) . '</a> ';
		}
		if ( '' !== (string) $row->exhibitor_url ) {
			$out .= '<a class="ceam-button ceam-button--secondary" href="' . esc_url( $row->exhibitor_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Exhibitors and traders', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		$out .= '</p>';
		$out .= $this->render_attending_block( $row );
		$out .= '</dialog>';
		return $out;
	}

	/**
	 * The attending block inside one event's modal: who
	 * is going, as far as this viewer may see, and the
	 * viewer's own tick. A logged out visitor is invited
	 * to log in rather than shown a dead button.
	 *
	 * @param object $row Event row.
	 * @return string HTML.
	 */
	private function render_attending_block( $row ) {
		$attendees = self::visible_attendees( (int) $row->id );
		$out       = '<div class="ceam-con-attending">';
		$out .= '<h3>' . esc_html__( 'Members going', 'cosplay-event-attendees-manager' ) . '</h3>';
		if ( $attendees ) {
			$names = array();
			foreach ( $attendees as $attendee ) {
				$names[] = '<a href="' . esc_url( CEAM_Member_Portal::get_member_detail_url( (int) $attendee->user_id, (string) $attendee->user_nicename ) ) . '">' . esc_html( $attendee->display_name ) . '</a>';
			}
			$out .= '<p class="ceam-con-attending-names">' . implode( ', ', $names ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every name is escaped and every address URL escaped above.
		} else {
			$out .= '<p class="ceam-con-attending-none">' . esc_html__( 'No members have said they are going yet.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		if ( is_user_logged_in() ) {
			$going = self::is_attending( (int) $row->id, get_current_user_id() );
			$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ceam-con-attend-form">';
			$out .= '<input type="hidden" name="action" value="ceam_con_attend">';
			$out .= '<input type="hidden" name="event_id" value="' . (int) $row->id . '">';
			$out .= '<input type="hidden" name="ceam_con_return" value="' . esc_attr( self::calendar_url() ) . '">';
			$out .= wp_nonce_field( 'ceam_con_attend', '_wpnonce', true, false );
			$out .= '<button type="submit" class="ceam-button ' . ( $going ? 'ceam-button--secondary' : 'ceam-button--primary' ) . '">' . esc_html( $going ? __( 'You are going - tap to undo', 'cosplay-event-attendees-manager' ) : __( 'I am going', 'cosplay-event-attendees-manager' ) ) . '</button>';
			$out .= '</form>';
		} else {
			$out .= '<p class="ceam-con-attending-login"><a href="' . esc_url( wp_login_url( self::calendar_url() ) ) . '">' . esc_html__( 'Log in to say you are going', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
		$out .= '</div>';
		return $out;
	}

	/**
	 * The "Attending these conventions" list on a
	 * member's profile, called from
	 * CEAM_Member_Portal's member detail render after
	 * that render has enforced the profile's own
	 * visibility, so the list follows exactly the same
	 * Public, Members, Private setting. Renders nothing
	 * when the member is attending nothing upcoming.
	 *
	 * @param int $member_id Member.
	 * @return string HTML, or empty.
	 */
	public static function render_member_attending_section( $member_id ) {
		if ( ! self::db_ready() ) {
			return '';
		}
		$rows = self::member_attending_events( (int) $member_id );
		if ( ! $rows ) {
			return '';
		}
		$out  = '<section class="ceam-member-conventions">';
		$out .= '<h2>' . esc_html__( 'Attending these conventions', 'cosplay-event-attendees-manager' ) . '</h2>';
		$out .= '<ul class="ceam-member-conventions-list">';
		foreach ( $rows as $row ) {
			$dates = $row->start_date ? CEAM_Public::event_dates_text( $row ) : __( 'Dates to be confirmed', 'cosplay-event-attendees-manager' );
			$line  = $row->name . ' - ' . $dates . ( $row->town ? ' - ' . $row->town : '' );
			if ( '' !== (string) $row->website_url ) {
				$line = '<a href="' . esc_url( $row->website_url ) . '" target="_blank" rel="noopener">' . esc_html( $row->name ) . '</a> - ' . esc_html( $dates . ( $row->town ? ' - ' . $row->town : '' ) );
				$out .= '<li>' . $line . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the link address is URL escaped and every text part is escaped.
			} else {
				$out .= '<li>' . esc_html( $line ) . '</li>';
			}
		}
		$out .= '</ul></section>';
		return $out;
	}
	// ---------------------------------------------------------------
	// Public event submissions (0.97.0)
	//
	// Simon's ask, 2026-12-26: a simple but secure way for
	// people to submit events, verified and approved before
	// anything is added. A submission is only ever a
	// suggestion in its own table. Approving one creates a
	// Pending calendar event, which still gets the usual
	// check against the organiser's own website before it
	// can be published. The submitter's name and email are
	// stored on the submission row only, are never
	// published, and are deleted with the row.
	// ---------------------------------------------------------------

	/**
	 * One submission's fields, cleaned (0.97.0).
	 *
	 * The required core is what a listing cannot be
	 * checked without: the event name, its start date,
	 * its town, the organiser's name, the event website,
	 * and the submitter's name and a valid email to
	 * follow up with. Everything else is optional and
	 * cleaned exactly as the calendar itself cleans it,
	 * so a submission can never hold a value an event
	 * could not. Over length text refuses the whole
	 * submission (null), on the 0.95.1 principle: an
	 * error the sender sees, never a silent lost row.
	 *
	 * @param array $input Raw fields keyed as the form names them.
	 * @return array|null Clean row for the submissions table, or null when invalid.
	 */
	public static function clean_submission_fields( $input ) {
		$name = isset( $input['name'] ) && is_scalar( $input['name'] ) ? sanitize_text_field( (string) $input['name'] ) : '';
		if ( '' === $name ) {
			return null;
		}
		$start = isset( $input['start_date'] ) ? self::normalise_date( $input['start_date'] ) : '';
		if ( '' === $start ) {
			return null;
		}
		$end = isset( $input['end_date'] ) ? self::normalise_date( $input['end_date'] ) : '';
		if ( '' !== $end && $end < $start ) {
			return null;
		}
		$town = isset( $input['town'] ) && is_scalar( $input['town'] ) ? sanitize_text_field( (string) $input['town'] ) : '';
		if ( '' === $town ) {
			return null;
		}
		$organiser = isset( $input['organiser_name'] ) && is_scalar( $input['organiser_name'] ) ? sanitize_text_field( (string) $input['organiser_name'] ) : '';
		if ( '' === $organiser ) {
			return null;
		}
		$website = isset( $input['website_url'] ) && is_scalar( $input['website_url'] ) ? esc_url_raw( (string) $input['website_url'] ) : '';
		if ( '' === $website ) {
			return null;
		}
		$submitter = isset( $input['submitter_name'] ) && is_scalar( $input['submitter_name'] ) ? sanitize_text_field( (string) $input['submitter_name'] ) : '';
		$email     = isset( $input['submitter_email'] ) && is_scalar( $input['submitter_email'] ) ? sanitize_email( (string) $input['submitter_email'] ) : '';
		if ( '' === $submitter || '' === $email || ! is_email( $email ) ) {
			return null;
		}
		$type = isset( $input['type'] ) && is_scalar( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : '';
		if ( ! isset( self::types()[ $type ] ) ) {
			$type = 'comic-con';
		}
		$region = isset( $input['region'] ) && is_scalar( $input['region'] ) ? sanitize_text_field( (string) $input['region'] ) : '';
		if ( ! in_array( $region, self::regions(), true ) ) {
			$region = '';
		}
		$ticket = null;
		if ( isset( $input['ticket_from'] ) && is_scalar( $input['ticket_from'] ) && '' !== trim( (string) $input['ticket_from'] ) ) {
			$ticket = round( (float) $input['ticket_from'], 2 );
			if ( $ticket < 0 ) {
				$ticket = null;
			}
		}
		$clean = array(
			'name'            => $name,
			'type'            => $type,
			'start_date'      => $start,
			'end_date'        => '' !== $end ? $end : null,
			'venue'           => isset( $input['venue'] ) && is_scalar( $input['venue'] ) ? sanitize_text_field( (string) $input['venue'] ) : '',
			'town'            => $town,
			'region'          => $region,
			'postcode'        => isset( $input['postcode'] ) && is_scalar( $input['postcode'] ) ? sanitize_text_field( (string) $input['postcode'] ) : '',
			'organiser_name'  => $organiser,
			'website_url'     => $website,
			'booking_url'     => isset( $input['booking_url'] ) && is_scalar( $input['booking_url'] ) ? esc_url_raw( (string) $input['booking_url'] ) : '',
			'ticket_from'     => $ticket,
			'ticket_note'     => isset( $input['ticket_note'] ) && is_scalar( $input['ticket_note'] ) ? sanitize_text_field( (string) $input['ticket_note'] ) : '',
			'description'     => isset( $input['description'] ) && is_scalar( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '',
			'submitter_name'  => $submitter,
			'submitter_email' => $email,
		);
		$limits = self::field_limits();
		$limits['organiser_name']  = 200;
		$limits['submitter_name']  = 120;
		$limits['submitter_email'] = 190;
		$limits['description']     = 2000;
		foreach ( $limits as $field => $limit ) {
			if ( isset( $clean[ $field ] ) && is_string( $clean[ $field ] ) && strlen( $clean[ $field ] ) > $limit ) {
				return null;
			}
		}
		return $clean;
	}

	/**
	 * Whether a submission attempt looks automated
	 * (0.97.0): the hidden honeypot field filled in, or
	 * the form sent back faster than a person could
	 * complete it, or a missing or future render stamp.
	 * Pure, so the harness can prove it.
	 *
	 * @param string $honeypot    The honeypot field's submitted value.
	 * @param int    $rendered_at When the form was rendered, unix time.
	 * @param int    $now         The submission time, unix time.
	 * @return bool
	 */
	public static function submission_is_bot( $honeypot, $rendered_at, $now ) {
		if ( '' !== trim( (string) $honeypot ) ) {
			return true;
		}
		$rendered_at = (int) $rendered_at;
		$now         = (int) $now;
		if ( $rendered_at <= 0 || $rendered_at > $now ) {
			return true;
		}
		return ( $now - $rendered_at ) < 3;
	}

	/** Send the browser back to the form page with an outcome flag. */
	private function submit_redirect( $args ) {
		$back = wp_get_referer();
		if ( ! $back ) {
			$back = home_url( '/' );
		}
		wp_safe_redirect( add_query_arg( $args, $back ) );
		exit;
	}

	/**
	 * Receive one public submission (0.97.0). Open to
	 * signed out visitors, so the defences layer: the
	 * submissions switch, a nonce, the honeypot and
	 * time trap (a trapped attempt is dropped silently
	 * and still sees the thank you, so it learns
	 * nothing), a per visitor rate limit, and the
	 * strict field cleaning above. Nothing submitted
	 * here touches the calendar itself.
	 */
	public function handle_submit() {
		$nonce = isset( $_POST['ceam_con_submit_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_con_submit_nonce'] ) ) : '';
		if ( ! self::submissions_enabled() || ! wp_verify_nonce( $nonce, 'ceam_con_submit' ) ) {
			$this->submit_redirect( array( 'ceam_con_submit_error' => 'closed' ) );
		}
		$honeypot = isset( $_POST['ceam_con_hp'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_con_hp'] ) ) : '';
		$rendered = isset( $_POST['ceam_con_rendered'] ) ? absint( $_POST['ceam_con_rendered'] ) : 0;
		if ( self::submission_is_bot( $honeypot, $rendered, time() ) ) {
			$this->submit_redirect( array( 'ceam_con_submitted' => '1' ) );
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ipkey = self::SUBMIT_TRANSIENT . md5( $ip );
		$count = (int) get_transient( $ipkey );
		if ( $count >= 5 ) {
			$this->submit_redirect( array( 'ceam_con_submit_error' => 'rate' ) );
		}
		set_transient( $ipkey, $count + 1, HOUR_IN_SECONDS );
		$clean = self::clean_submission_fields( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is cleaned in clean_submission_fields().
		if ( null === $clean ) {
			$this->submit_redirect( array( 'ceam_con_submit_error' => 'fields' ) );
		}
		global $wpdb;
		$tables             = CEAM_Database::get_table_names();
		$clean['status']    = 'new';
		$clean['ip_hash']   = '' !== $ip ? hash( 'sha256', $ip . wp_salt() ) : '';
		$clean['created_at'] = current_time( 'mysql' );
		$result = $wpdb->insert( $tables['con_submissions'], $clean );
		if ( false === $result ) {
			$this->submit_redirect( array( 'ceam_con_submit_error' => 'fields' ) );
		}
		// Tell the site admin a suggestion is waiting, on
		// the plugin's own mail path with its own From
		// settings. A failed notification never loses the
		// submission, which is already saved.
		if ( class_exists( 'CEAM_Mail' ) ) {
			$body = sprintf( /* translators: 1: event name, 2: start date, 3: town, 4: organiser name, 5: submitter name, 6: submitter email. */ __( 'A new convention has been submitted to the Cosplay Allstars Comic Con Calendar and is waiting in the Con Submissions queue.' . "\n\n" . 'Event: %1$s' . "\n" . 'Starts: %2$s' . "\n" . 'Town: %3$s' . "\n" . 'Organiser: %4$s' . "\n" . 'Submitted by: %5$s (%6$s)' . "\n\n" . 'Nothing has been published. Approve it in the Con Submissions screen to create a Pending calendar entry for the usual checks.', 'cosplay-event-attendees-manager' ), $clean['name'], $clean['start_date'], $clean['town'], $clean['organiser_name'], $clean['submitter_name'], $clean['submitter_email'] );
			CEAM_Mail::send( 'con_submission', get_option( 'admin_email' ), 0, sprintf( /* translators: %s: the submitted event name. */ __( 'New convention submission: %s', 'cosplay-event-attendees-manager' ), $clean['name'] ), $body );
		}
		$this->submit_redirect( array( 'ceam_con_submitted' => '1' ) );
	}

	/** The [ceam_con_submit] public form (0.97.0). */
	public function render_submit_shortcode( $atts ) {
		wp_enqueue_style( 'ceam-con-calendar' );
		if ( ! self::db_ready() ) {
			return '<div class="ceam-con-submit"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Event submissions are temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		if ( ! self::submissions_enabled() ) {
			return '<div class="ceam-con-submit" id="ceam-con-submit"><p>' . esc_html__( 'Event submissions are closed at the moment.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}
		$out = '<div class="ceam-con-submit" id="ceam-con-submit">';
		if ( isset( $_GET['ceam_con_submitted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which message to show.
			$out .= '<p class="ceam-con-submit-thanks">' . esc_html__( 'Thank you. Your event has been sent for review. Every suggestion is checked against the organiser website before it is added, so it will not appear on the calendar straight away.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		if ( isset( $_GET['ceam_con_submit_error'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: which message to show.
			$error = sanitize_key( wp_unslash( $_GET['ceam_con_submit_error'] ) );
			if ( 'rate' === $error ) {
				$out .= '<p class="ceam-con-submit-error">' . esc_html__( 'Several events have been submitted from this connection in the last hour, so this one has not been taken. Please try again later.', 'cosplay-event-attendees-manager' ) . '</p>';
			} elseif ( 'closed' === $error ) {
				$out .= '<p class="ceam-con-submit-error">' . esc_html__( 'Event submissions are closed at the moment.', 'cosplay-event-attendees-manager' ) . '</p>';
			} else {
				$out .= '<p class="ceam-con-submit-error">' . esc_html__( 'That submission could not be taken. Please check the event name, its start date, its town, the organiser name, the event website and your name and email, and try again.', 'cosplay-event-attendees-manager' ) . '</p>';
			}
		}
		$out .= '<form class="ceam-con-submit-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out .= '<input type="hidden" name="action" value="ceam_con_submit_event">';
		$out .= wp_nonce_field( 'ceam_con_submit', 'ceam_con_submit_nonce', true, false );
		$out .= '<input type="hidden" name="ceam_con_rendered" value="' . esc_attr( time() ) . '">';
		$out .= '<p class="ceam-con-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'cosplay-event-attendees-manager' ) . '<input type="text" name="ceam_con_hp" tabindex="-1" autocomplete="off"></label></p>';
		$out .= '<p><label for="ceam-sub-name">' . esc_html__( 'Event name *', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-sub-name" name="name" required maxlength="200"></p>';
		$out .= '<p><label for="ceam-sub-type">' . esc_html__( 'Event type', 'cosplay-event-attendees-manager' ) . '</label><select id="ceam-sub-type" name="type">';
		foreach ( self::types() as $key => $definition ) {
			$out .= '<option value="' . esc_attr( $key ) . '">' . esc_html( $definition['label'] ) . '</option>';
		}
		$out .= '</select></p>';
		$out .= '<p><label for="ceam-sub-start">' . esc_html__( 'Start date *', 'cosplay-event-attendees-manager' ) . '</label><input type="date" id="ceam-sub-start" name="start_date" required></p>';
		$out .= '<p><label for="ceam-sub-end">' . esc_html__( 'End date', 'cosplay-event-attendees-manager' ) . '</label><input type="date" id="ceam-sub-end" name="end_date"></p>';
		$out .= '<p><label for="ceam-sub-venue">' . esc_html__( 'Venue', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-sub-venue" name="venue" maxlength="200"></p>';
		$out .= '<p><label for="ceam-sub-town">' . esc_html__( 'Town *', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-sub-town" name="town" required maxlength="120"></p>';
		$out .= '<p><label for="ceam-sub-region">' . esc_html__( 'Region', 'cosplay-event-attendees-manager' ) . '</label><select id="ceam-sub-region" name="region"><option value="">' . esc_html__( 'Choose a region', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::regions() as $region ) {
			$out .= '<option value="' . esc_attr( $region ) . '">' . esc_html( $region ) . '</option>';
		}
		$out .= '</select></p>';
		$out .= '<p><label for="ceam-sub-postcode">' . esc_html__( 'Venue postcode', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-sub-postcode" name="postcode" maxlength="20"></p>';
		$out .= '<p><label for="ceam-sub-organiser">' . esc_html__( 'Organiser name *', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-sub-organiser" name="organiser_name" required maxlength="200"></p>';
		$out .= '<p><label for="ceam-sub-website">' . esc_html__( 'Event website *', 'cosplay-event-attendees-manager' ) . '</label><input type="url" id="ceam-sub-website" name="website_url" required maxlength="255" placeholder="https://"></p>';
		$out .= '<p><label for="ceam-sub-booking">' . esc_html__( 'Ticket booking link', 'cosplay-event-attendees-manager' ) . '</label><input type="url" id="ceam-sub-booking" name="booking_url" maxlength="255" placeholder="https://"></p>';
		$out .= '<p><label for="ceam-sub-ticket">' . esc_html__( 'Tickets from (£)', 'cosplay-event-attendees-manager' ) . '</label><input type="number" id="ceam-sub-ticket" name="ticket_from" min="0" step="0.01"></p>';
		$out .= '<p><label for="ceam-sub-note">' . esc_html__( 'Ticket details', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-sub-note" name="ticket_note" maxlength="500"></p>';
		$out .= '<p><label for="ceam-sub-desc">' . esc_html__( 'About the event', 'cosplay-event-attendees-manager' ) . '</label><textarea id="ceam-sub-desc" name="description" rows="4" maxlength="2000"></textarea></p>';
		$out .= '<p><label for="ceam-sub-yourname">' . esc_html__( 'Your name *', 'cosplay-event-attendees-manager' ) . '</label><input type="text" id="ceam-sub-yourname" name="submitter_name" required maxlength="120"></p>';
		$out .= '<p><label for="ceam-sub-email">' . esc_html__( 'Your email *', 'cosplay-event-attendees-manager' ) . '</label><input type="email" id="ceam-sub-email" name="submitter_email" required maxlength="190"></p>';
		$out .= '<p class="ceam-con-submit-privacy">' . esc_html__( 'Your name and email are only used to follow up about this submission. They are never published, and every event is checked and approved before it is added to the calendar.', 'cosplay-event-attendees-manager' ) . '</p>';
		$out .= '<p><button type="submit" class="ceam-button ceam-button--primary">' . esc_html__( 'Submit event for review', 'cosplay-event-attendees-manager' ) . '</button></p>';
		$out .= '</form></div>';
		return $out;
	}

	/** One submission row by ID, or null. */
	private static function get_submission( $submission_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['con_submissions']} WHERE id = %d", $submission_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
		return $row ? $row : null;
	}

	/** Submission rows for one status (or every status), newest first. */
	private static function query_submissions( $status ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( 'all' === $status ) {
			return $wpdb->get_results( "SELECT * FROM {$tables['con_submissions']} ORDER BY created_at DESC, id DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input reaches this query.
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['con_submissions']} WHERE status = %s ORDER BY created_at DESC, id DESC LIMIT 200", $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself.
	}

	/** How many submissions wait in each state, for the queue's filter line. */
	private static function submission_counts() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$counts = array( 'new' => 0, 'approved' => 0, 'rejected' => 0 );
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$tables['con_submissions']} GROUP BY status" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input reaches this query.
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->total;
			}
		}
		return $counts;
	}

	/**
	 * Approve one submission (0.97.0): resolve or create
	 * its organiser by name, create the calendar event
	 * as a Pending entry carrying the submission's
	 * details, and mark the submission approved with
	 * the new event's ID. The event then goes through
	 * the ordinary check and publish steps, exactly as
	 * an imported one does.
	 */
	public function handle_submission_approve() {
		$this->admin_access( 'ceam_con_submission_approve' );
		global $wpdb;
		$tables       = CEAM_Database::get_table_names();
		$submission_id = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
		$submission    = $submission_id ? self::get_submission( $submission_id ) : null;
		if ( ! $submission || 'new' !== $submission->status ) {
			$this->admin_redirect( 'ceam-con-submissions', 'submission_bad' );
		}
		$organiser_id = 0;
		foreach ( self::get_organisers() as $organiser ) {
			if ( strtolower( trim( $organiser->name ) ) === strtolower( trim( $submission->organiser_name ) ) ) {
				$organiser_id = (int) $organiser->id;
				break;
			}
		}
		$now = current_time( 'mysql' );
		if ( ! $organiser_id ) {
			$result = $wpdb->insert( $tables['con_organisers'], array( 'name' => $submission->organiser_name, 'website_url' => '', 'logo_id' => 0, 'notes' => '', 'created_at' => $now, 'updated_at' => $now ) );
			if ( false === $result ) {
				$this->admin_redirect( 'ceam-con-submissions', 'submission_bad' );
			}
			$organiser_id = (int) $wpdb->insert_id;
		}
		$clean = self::clean_event_fields( array(
			'organiser_id' => $organiser_id,
			'name'         => $submission->name,
			'type'         => $submission->type,
			'start_date'   => $submission->start_date,
			'end_date'     => $submission->end_date,
			'venue'        => $submission->venue,
			'town'         => $submission->town,
			'region'       => $submission->region,
			'postcode'     => $submission->postcode,
			'website_url'  => $submission->website_url,
			'booking_url'  => $submission->booking_url,
			'ticket_from'  => $submission->ticket_from,
			'ticket_note'  => $submission->ticket_note,
			'description'  => $submission->description,
			'status'       => 'pending',
			'source_url'   => $submission->website_url,
		) );
		if ( null === $clean || self::over_length_fields( $clean ) ) {
			$this->admin_redirect( 'ceam-con-submissions', 'submission_bad' );
		}
		$clean['created_at'] = $now;
		$clean['updated_at'] = $now;
		$result = $wpdb->insert( $tables['con_events'], $clean );
		if ( false === $result ) {
			$this->admin_redirect( 'ceam-con-submissions', 'submission_bad' );
		}
		$event_id = (int) $wpdb->insert_id;
		$wpdb->update( $tables['con_submissions'], array( 'status' => 'approved', 'created_event_id' => $event_id, 'reviewed_at' => $now ), array( 'id' => $submission_id ) );
		$this->admin_redirect( 'ceam-con-calendar', 'event_saved', array( 'ceam_con_edit' => $event_id ) );
	}

	/** Reject one submission (0.97.0): kept on record, never published. */
	public function handle_submission_reject() {
		$this->admin_access( 'ceam_con_submission_reject' );
		global $wpdb;
		$tables        = CEAM_Database::get_table_names();
		$submission_id = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
		$submission    = $submission_id ? self::get_submission( $submission_id ) : null;
		if ( ! $submission || 'new' !== $submission->status ) {
			$this->admin_redirect( 'ceam-con-submissions', 'submission_bad' );
		}
		$wpdb->update( $tables['con_submissions'], array( 'status' => 'rejected', 'reviewed_at' => current_time( 'mysql' ) ), array( 'id' => $submission_id ) );
		$this->admin_redirect( 'ceam-con-submissions', 'submission_rejected' );
	}

	/** Delete one submission outright (0.97.0), submitter details and all. */
	public function handle_submission_delete() {
		$this->admin_access( 'ceam_con_submission_delete' );
		global $wpdb;
		$tables        = CEAM_Database::get_table_names();
		$submission_id = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
		if ( ! $submission_id ) {
			$this->admin_redirect( 'ceam-con-submissions', 'submission_bad' );
		}
		$wpdb->delete( $tables['con_submissions'], array( 'id' => $submission_id ) );
		$this->admin_redirect( 'ceam-con-submissions', 'submission_deleted' );
	}

	/** The Con Submissions queue screen (0.97.0). */
	public function render_submissions_screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		echo '<div class="wrap">';
		CEAM_Admin_Navigation::render_tabs( 'ceam-con-submissions' );
		echo '<h1>' . esc_html__( 'Con Calendar submissions', 'cosplay-event-attendees-manager' ) . '</h1>';
		$this->render_admin_notice();
		if ( ! self::db_ready() ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The calendar database is not ready yet.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		$delete = isset( $_GET['ceam_con_sub_delete'] ) ? absint( $_GET['ceam_con_sub_delete'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: the delete check asks before anything is deleted, and the deletion itself is a nonce protected post.
		if ( $delete ) {
			$this->render_submission_delete( $delete );
			echo '</div>';
			return;
		}
		$status = isset( $_GET['ceam_con_sub_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_con_sub_status'] ) ) : 'new'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only filter.
		if ( ! in_array( $status, array( 'new', 'approved', 'rejected', 'all' ), true ) ) {
			$status = 'new';
		}
		$counts = self::submission_counts();
		$base   = admin_url( 'admin.php?page=ceam-con-submissions' );
		echo '<p>' . esc_html__( 'Events suggested from the public submission form. Nothing here is published. Approve creates a Pending calendar entry from the submission, ready for the usual check against the organiser website; Reject keeps the submission on record; Delete removes it and the submitter details with it.', 'cosplay-event-attendees-manager' ) . '</p>';
		echo '<p>';
		foreach ( array( 'new' => __( 'New', 'cosplay-event-attendees-manager' ), 'approved' => __( 'Approved', 'cosplay-event-attendees-manager' ), 'rejected' => __( 'Rejected', 'cosplay-event-attendees-manager' ), 'all' => __( 'All', 'cosplay-event-attendees-manager' ) ) as $key => $label ) {
			$n    = 'all' === $key ? array_sum( $counts ) : $counts[ $key ];
			$text = sprintf( /* translators: 1: filter label, 2: submission count. */ __( '%1$s (%2$d)', 'cosplay-event-attendees-manager' ), $label, $n );
			if ( $key === $status ) {
				echo '<strong>' . esc_html( $text ) . '</strong> ';
			} else {
				echo '<a href="' . esc_url( add_query_arg( 'ceam_con_sub_status', $key, $base ) ) . '">' . esc_html( $text ) . '</a> ';
			}
		}
		echo '</p>';
		$rows = self::query_submissions( $status );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No submissions match that filter.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			return;
		}
		foreach ( $rows as $row ) {
			$dates = $row->start_date ? CEAM_Public::event_dates_text( $row ) : '';
			echo '<div class="postbox" style="padding: 0.5em 1em 1em; margin-bottom: 1em;">';
			echo '<h2 style="margin-bottom: 0.25em;">' . esc_html( $row->name ) . ' <span style="font-weight: normal;">(' . esc_html( ucfirst( $row->status ) ) . ')</span></h2>';
			echo '<p style="margin-top: 0;">' . esc_html( trim( $dates . ' · ' . $row->town . ' · ' . $row->organiser_name ) ) . '<br>';
			echo esc_html( sprintf( /* translators: 1: submitter name, 2: submitter email, 3: submission date. */ __( 'Submitted by %1$s (%2$s) on %3$s', 'cosplay-event-attendees-manager' ), $row->submitter_name, $row->submitter_email, $row->created_at ) ) . '</p>';
			echo '<details><summary>' . esc_html__( 'Full details', 'cosplay-event-attendees-manager' ) . '</summary>';
			echo '<table class="form-table" role="presentation">';
			$fields = array(
				__( 'Type', 'cosplay-event-attendees-manager' ) => self::type_label( $row->type ),
				__( 'Venue', 'cosplay-event-attendees-manager' ) => $row->venue,
				__( 'Region', 'cosplay-event-attendees-manager' ) => $row->region,
				__( 'Postcode', 'cosplay-event-attendees-manager' ) => $row->postcode,
				__( 'Event website', 'cosplay-event-attendees-manager' ) => $row->website_url,
				__( 'Booking link', 'cosplay-event-attendees-manager' ) => $row->booking_url,
				__( 'Tickets from', 'cosplay-event-attendees-manager' ) => null !== $row->ticket_from ? '£' . number_format( (float) $row->ticket_from, 2 ) : '',
				__( 'Ticket details', 'cosplay-event-attendees-manager' ) => $row->ticket_note,
				__( 'About the event', 'cosplay-event-attendees-manager' ) => $row->description,
			);
			if ( $row->created_event_id ) {
				$fields[ __( 'Calendar entry created', 'cosplay-event-attendees-manager' ) ] = '#' . (int) $row->created_event_id;
			}
			foreach ( $fields as $label => $value ) {
				if ( '' === (string) $value ) {
					continue;
				}
				echo '<tr><th scope="row" style="padding: 4px 10px 4px 0;">' . esc_html( $label ) . '</th><td style="padding: 4px 0;">' . esc_html( $value ) . '</td></tr>';
			}
			echo '</table></details>';
			echo '<p style="margin-bottom: 0;">';
			if ( 'new' === $row->status ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display: inline;">';
				echo '<input type="hidden" name="action" value="ceam_con_submission_approve">';
				echo '<input type="hidden" name="submission_id" value="' . esc_attr( $row->id ) . '">';
				wp_nonce_field( 'ceam_con_submission_approve' );
				echo '<button type="submit" class="button button-primary">' . esc_html__( 'Approve: create Pending entry', 'cosplay-event-attendees-manager' ) . '</button></form> ';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display: inline;">';
				echo '<input type="hidden" name="action" value="ceam_con_submission_reject">';
				echo '<input type="hidden" name="submission_id" value="' . esc_attr( $row->id ) . '">';
				wp_nonce_field( 'ceam_con_submission_reject' );
				echo '<button type="submit" class="button">' . esc_html__( 'Reject', 'cosplay-event-attendees-manager' ) . '</button></form> ';
			}
			echo '<a class="button" href="' . esc_url( add_query_arg( 'ceam_con_sub_delete', (int) $row->id, $base ) ) . '">' . esc_html__( 'Delete', 'cosplay-event-attendees-manager' ) . '</a>';
			echo '</p></div>';
		}
		echo '</div>';
	}

	/** The delete check for one submission (0.97.0), on the events screen pattern. */
	private function render_submission_delete( $submission_id ) {
		$submission = self::get_submission( $submission_id );
		if ( ! $submission ) {
			echo '<p>' . esc_html__( 'That submission no longer exists.', 'cosplay-event-attendees-manager' ) . '</p>';
			return;
		}
		echo '<h2>' . esc_html__( 'Delete this submission?', 'cosplay-event-attendees-manager' ) . '</h2>';
		echo '<p>' . esc_html( sprintf( /* translators: %s: the submitted event name. */ __( 'Delete the submission for %s? The submitter name and email held on it are deleted with it. This cannot be undone.', 'cosplay-event-attendees-manager' ), $submission->name ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="ceam_con_submission_delete">';
		echo '<input type="hidden" name="submission_id" value="' . esc_attr( $submission_id ) . '">';
		wp_nonce_field( 'ceam_con_submission_delete' );
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Delete submission', 'cosplay-event-attendees-manager' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=ceam-con-submissions' ) ) . '">' . esc_html__( 'Keep it', 'cosplay-event-attendees-manager' ) . '</a></form>';
	}

}
