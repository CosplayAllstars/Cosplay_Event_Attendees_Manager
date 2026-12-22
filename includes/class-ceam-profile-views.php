<?php
/**
 * Member profile view counting (0.93.0).
 *
 * Simon, 2026-12-19: member profile pages should be
 * counted the way pages and posts are counted elsewhere,
 * so the figures can be given back to members and groups
 * and help drive them to promote their pages. His first
 * wording said characters; he corrected it the same
 * evening: members, not characters. Character view
 * tracking is not part of this release and nothing here
 * counts a character page.
 *
 * The design follows the dashboard visit counter
 * (CEAM_Dashboard_Visits), the plugin's one existing view
 * counter: one row per member per day holding a count,
 * and nothing else. No cookies, no IP addresses, no
 * visitor identity, no user agent, no referrer and no
 * row per view, so there is nothing to join back to a
 * visitor. The figures are therefore profile page loads,
 * never unique visitors: without tracking, nobody can
 * know how many people they were, and a figure given
 * back to a member has to be an honest one.
 *
 * Counting happens in CEAM_Member_Portal's member detail
 * render, the one path that shows a member's profile to
 * somebody else, and only after that path's own access
 * checks have passed, so a profile nobody was allowed to
 * see is never counted as seen. Two viewers never count:
 * anybody who can manage_options (an administrator
 * previewing or checking a profile is not an audience),
 * and the profile's own member viewing their own profile
 * while logged in. Both checks are simple capability and
 * identity comparisons made at the moment of the render,
 * in record(), so both are reliable in this path. Unlike
 * the dashboard counter there is no bot filtering here:
 * the brief for this release names the two exclusions
 * above and no more, so a bot load that reaches the
 * detail render counts, exactly as a bot load that
 * reaches an ordinary page counts in the site's other
 * statistics. That limit is stated here rather than
 * hidden.
 *
 * Storage is one table, ceam_profile_views (schema
 * 1.18.0): a member ID, a period and a count, the member
 * and period together the primary key. A period is either
 * a day (YYYY-MM-DD) or a month (YYYY-MM). The all time
 * figure for a member is the sum of every row they hold,
 * day and month rows together, so no separate total
 * column can drift from the rows. A daily cron job folds
 * day rows older than 90 days into their month rows;
 * the fold only moves counts between rows of the same
 * member, so every total is identical before and after
 * it. The last 7 and last 30 day windows read day rows
 * only, which is exact because a month row's days are
 * all more than 90 days old and so outside both windows.
 *
 * Like the dashboard visits table, this table is
 * deliberately not one of the tables the database
 * upgrade refuses to finish without: it holds counts
 * only, counting quietly does nothing while it is
 * missing, and the administrator report retries the
 * install once and says so plainly if it is still not
 * there.
 *
 * Who sees the figures, Simon's decisions of 2026-12-22:
 *
 * - Administrators see everything from day one, on the
 *   Overview Stats panel: the most viewed profiles and
 *   a total per cosplay group. Admin figures are never
 *   date gated.
 * - Group totals are members only. On the public groups
 *   directory a group's total renders only for a logged
 *   in viewer, never for an anonymous visitor.
 * - A member's own figure stays hidden until the release
 *   date in the Stats settings (default 1 January 2027):
 *   tracking runs quietly from install so the first
 *   numbers members see are meaningful. The member's
 *   line is also behind its own setting, on by default.
 * - A Private profile is never surfaced by these
 *   figures to anybody but the member themselves and
 *   administrators. In practice a Private profile can
 *   hardly gain views at all (the detail render admits
 *   only the member, who never counts, and
 *   administrators, who never count), and the group
 *   totals shown to members exclude Private profiles'
 *   views from the sums, so a private member cannot be
 *   detected through a group's figure either.
 *
 * The Stats settings group (ceam_settings_stats) holds
 * the switches: tracking on or off (default on), members
 * can see their own view count (default on) and the
 * release date (default 2027-01-01). CEAM_Admin registers
 * the options; this class applies the fallbacks where
 * the values are read, so no defaults are registered,
 * as with the Stage 6 to 10 settings. Switching tracking
 * off stops new counts and hides every front end figure;
 * nothing already counted is deleted.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class CEAM_Profile_Views {

	/** Option: count profile views at all. Default on. */
	const TRACKING_OPTION = 'ceam_profile_views_tracking_enabled';

	/** Option: members can see their own view count. Default on. */
	const MEMBER_VISIBLE_OPTION = 'ceam_profile_views_member_visible';

	/** Option: the date members' figures are released, YYYY-MM-DD. */
	const RELEASE_DATE_OPTION = 'ceam_profile_views_release_date';

	/** The release date until an administrator chooses another. */
	const RELEASE_DATE_DEFAULT = '2027-01-01';

	/** Daily cron hook for the day to month rollup. */
	const CRON_HOOK = 'ceam_profile_views_rollup';

	/** Day rows older than this many days fold into month rows. */
	const ROLLUP_DAYS = 90;

	/**
	 * Group totals for this request, computed once: the
	 * groups directory prints one card per group and every
	 * card asks for its own total.
	 *
	 * @var array|null Group ID to all time views, or null until read.
	 */
	private static $group_totals_cache = array();

	/**
	 * Hook the rollup job. The panel, the member line and
	 * the group card line are rendered by their own
	 * surfaces calling in; counting is called from the
	 * member detail render itself.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_rollup' ) );
		// The plugin is normally updated by replacing its
		// files, which does not re-run the activation hook,
		// so the daily job is (re)scheduled here whenever it
		// is missing, not only on activation (the
		// CEAM_Archive pattern).
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	// ---------------------------------------------------------------
	// Settings, read where they are used
	// ---------------------------------------------------------------

	/** Whether profile view counting is switched on. On by default. */
	public static function tracking_enabled() {
		return 'no' !== get_option( self::TRACKING_OPTION, 'yes' );
	}

	/** Whether members may see their own view count. On by default. */
	public static function member_visible() {
		return 'no' !== get_option( self::MEMBER_VISIBLE_OPTION, 'yes' );
	}

	/**
	 * The release date members' figures wait for, as a
	 * YYYY-MM-DD string. A stored value that is not a
	 * real date falls back to the default, so a damaged
	 * setting can never release the figures early or
	 * hide them for ever.
	 *
	 * @return string
	 */
	public static function release_date() {
		$stored = get_option( self::RELEASE_DATE_OPTION, '' );
		return self::valid_date( $stored ) ? (string) $stored : self::RELEASE_DATE_DEFAULT;
	}

	/**
	 * Settings sanitiser for the release date: a real
	 * YYYY-MM-DD date is stored as typed; anything else
	 * stores the default, which the field's description
	 * on the Stats tab says plainly.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_release_date( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return self::valid_date( $value ) ? $value : self::RELEASE_DATE_DEFAULT;
	}

	/** Whether a value is a real date in YYYY-MM-DD shape. */
	private static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return false;
		}
		$parts = array_map( 'intval', explode( '-', $value ) );
		return checkdate( $parts[1], $parts[2], $parts[0] );
	}

	/**
	 * Whether members' figures are released on a given
	 * day: the day itself counts, so the figures appear
	 * on the release date, not the day after. Dates are
	 * compared as YYYY-MM-DD strings in the site
	 * timezone (Europe/London on this site, which is
	 * what current_time() reports), for which string
	 * order is date order.
	 *
	 * @param string $today Day to judge, YYYY-MM-DD; today when empty.
	 * @return bool
	 */
	public static function views_released( $today = '' ) {
		$today = '' !== $today ? $today : current_time( 'Y-m-d' );
		return $today >= self::release_date();
	}

	// ---------------------------------------------------------------
	// Counting
	// ---------------------------------------------------------------

	/**
	 * The counting decision, apart from the request
	 * itself so it can be proved in a harness: a view
	 * counts when the profile exists, the viewer is not
	 * an administrator, and the viewer is not the
	 * profile's own member. A logged out viewer has ID
	 * 0, which is never the member, so public views by
	 * visitors count.
	 *
	 * @param int  $member_id      Profile being viewed.
	 * @param int  $viewer_id      Viewing user ID, 0 when logged out.
	 * @param bool $viewer_is_admin Whether the viewer can manage_options.
	 * @return bool
	 */
	public static function should_count( $member_id, $viewer_id, $viewer_is_admin ) {
		if ( $member_id <= 0 || $viewer_is_admin ) {
			return false;
		}
		return (int) $viewer_id !== (int) $member_id;
	}

	/**
	 * Count one served member profile, or quietly not.
	 *
	 * Called once, from CEAM_Member_Portal's member
	 * detail render, after that render's access checks
	 * have passed and the profile is really being shown.
	 * Only a GET counts, as with the dashboard counter:
	 * a HEAD request is a check that a page exists, not
	 * a profile anybody saw. The tracking switch and the
	 * two exclusions are applied here, and then one
	 * atomic insert either starts the day at one or adds
	 * one to it, so two visitors at the same moment
	 * cannot lose each other's view.
	 *
	 * Failure is silent by design, as with the dashboard
	 * counter: errors are suppressed for the one query
	 * and anything thrown is caught, because a counter
	 * that can break a member's profile page is worse
	 * than no counter.
	 *
	 * @param int $member_id Profile being viewed.
	 * @return void
	 */
	public static function record( $member_id ) {
		$member_id = absint( $member_id );
		if ( ! $member_id || ! self::tracking_enabled() ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_scalar( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'GET' !== $method ) {
			return;
		}
		if ( ! self::should_count( $member_id, get_current_user_id(), current_user_can( 'manage_options' ) ) ) {
			return;
		}
		global $wpdb;
		$tables     = CEAM_Database::get_table_names();
		$suppressed = $wpdb->suppress_errors( true );
		try {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$tables['profile_views']} (user_id, period, view_count) VALUES (%d, %s, 1) ON DUPLICATE KEY UPDATE view_count = view_count + 1", $member_id, current_time( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, the values are prepared.
		} catch ( Throwable $error ) {
			// The page matters, the count does not.
			unset( $error );
		}
		$wpdb->suppress_errors( $suppressed );
	}

	// ---------------------------------------------------------------
	// Reading the counters
	// ---------------------------------------------------------------

	/** Whether the views table is there. */
	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Every counter row, or null where unavailable.
	 *
	 * The table holds at most one row per member per
	 * day, plus one per member per month once the rollup
	 * has folded, so reading it whole stays small by
	 * design. A missing table is retried once through
	 * the normal install, as the dashboard visits report
	 * does: an administrator opening the Overview is the
	 * safe moment, never a visitor loading a profile. If
	 * it is still missing, or the read fails, null says
	 * so and the caller reports it rather than showing
	 * zeros that look like facts.
	 *
	 * @return array|null Rows of user_id, period, view_count.
	 */
	private static function all_rows() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$table  = $tables['profile_views'];
		if ( ! self::table_exists( $table ) ) {
			CEAM_Database::install();
			if ( ! self::table_exists( $table ) ) {
				return null;
			}
		}
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( "SELECT user_id, period, view_count FROM {$table} ORDER BY user_id ASC, period ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself and there is no input.
		$failed     = '' !== (string) $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed || ! is_array( $rows ) ) {
			return null;
		}
		$clean = array();
		foreach ( $rows as $row ) {
			$period = (string) $row->period;
			if ( ! preg_match( '/^\d{4}-\d{2}(-\d{2})?$/', $period ) ) {
				continue;
			}
			$clean[] = array(
				'user_id'    => (int) $row->user_id,
				'period'     => $period,
				'view_count' => max( 0, (int) $row->view_count ),
			);
		}
		return $clean;
	}

	/**
	 * One member's figures from their counter rows: all
	 * time, the last 30 days and the last 7 days, the
	 * windows including today. Day rows only can fall in
	 * a window; a month row's days are all older than
	 * the rollup's 90 days, so month rows count towards
	 * all time and nothing else. A row dated after today,
	 * which only a clock or timezone change could leave,
	 * counts in all time and in no window.
	 *
	 * Apart from the store so the maths can be proved in
	 * a harness.
	 *
	 * @param array  $rows  Rows for one member: period and view_count.
	 * @param string $today Today, YYYY-MM-DD, site timezone.
	 * @return array all_time, last_30 and last_7.
	 */
	public static function summarise( $rows, $today ) {
		$day      = new DateTimeImmutable( $today, new DateTimeZone( 'UTC' ) );
		$from_7   = $day->modify( '-6 days' )->format( 'Y-m-d' );
		$from_30  = $day->modify( '-29 days' )->format( 'Y-m-d' );
		$totals   = array( 'all_time' => 0, 'last_30' => 0, 'last_7' => 0 );
		foreach ( (array) $rows as $row ) {
			$period = (string) $row['period'];
			$count  = max( 0, (int) $row['view_count'] );
			$totals['all_time'] += $count;
			if ( 10 !== strlen( $period ) || $period > $today ) {
				continue;
			}
			if ( $period >= $from_30 ) {
				$totals['last_30'] += $count;
			}
			if ( $period >= $from_7 ) {
				$totals['last_7'] += $count;
			}
		}
		return $totals;
	}

	/**
	 * One member's figures, or null where the counters
	 * are unavailable.
	 *
	 * @param int $user_id Member.
	 * @return array|null all_time, last_30 and last_7.
	 */
	public static function totals_for_user( $user_id ) {
		$rows = self::all_rows();
		if ( null === $rows ) {
			return null;
		}
		$own = array();
		foreach ( $rows as $row ) {
			if ( $row['user_id'] === (int) $user_id ) {
				$own[] = $row;
			}
		}
		return self::summarise( $own, current_time( 'Y-m-d' ) );
	}

	/**
	 * The most viewed member profiles for the admin
	 * panel: up to $limit members with at least one
	 * view, most viewed first, ties broken by member
	 * ID so the order is stable. Administrators only is
	 * the caller's check (the Overview screen itself):
	 * this list may include Private profiles, which an
	 * administrator may see and nobody else is ever
	 * shown this list. Members whose accounts no longer
	 * exist are left out rather than named as unknowns.
	 *
	 * @param int $limit How many to return.
	 * @return array|null Rows of user_id, name, all_time, last_30, last_7; null where unavailable.
	 */
	public static function top_profiles( $limit = 10 ) {
		$rows = self::all_rows();
		if ( null === $rows ) {
			return null;
		}
		$today   = current_time( 'Y-m-d' );
		$by_user = array();
		foreach ( $rows as $row ) {
			$by_user[ $row['user_id'] ][] = $row;
		}
		$top = array();
		foreach ( $by_user as $user_id => $own ) {
			$totals = self::summarise( $own, $today );
			if ( $totals['all_time'] <= 0 ) {
				continue;
			}
			$user = get_userdata( $user_id );
			if ( ! $user ) {
				continue;
			}
			$top[] = array(
				'user_id'  => $user_id,
				'name'     => (string) $user->display_name,
				'all_time' => $totals['all_time'],
				'last_30'  => $totals['last_30'],
				'last_7'   => $totals['last_7'],
			);
		}
		usort( $top, function ( $a, $b ) {
			if ( $a['all_time'] === $b['all_time'] ) {
				return $a['user_id'] - $b['user_id'];
			}
			return $b['all_time'] - $a['all_time'];
		} );
		return array_slice( $top, 0, max( 1, (int) $limit ) );
	}

	/**
	 * All time profile views per cosplay group, summed
	 * over the members linked to each group.
	 *
	 * With $exclude_private set (every member facing
	 * surface), the views of members whose profile
	 * visibility is Private are left out of the sums, so
	 * a private member cannot be detected through a
	 * group's figure. A member who never set a visibility
	 * holds no meta row and is not private: their
	 * profile follows the default visibility, exactly as
	 * the profile screens treat it. The admin panel calls
	 * this without the exclusion, because administrators
	 * may see private figures.
	 *
	 * @param bool $exclude_private Leave Private profiles' views out.
	 * @return array Group ID to all time views.
	 */
	public static function group_view_totals( $exclude_private ) {
		$cache_key = $exclude_private ? 'members' : 'admin';
		if ( isset( self::$group_totals_cache[ $cache_key ] ) ) {
			return self::$group_totals_cache[ $cache_key ];
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$sql    = "SELECT mg.group_id, SUM(pv.view_count) AS total FROM {$tables['member_groups']} mg INNER JOIN {$tables['profile_views']} pv ON pv.user_id = mg.user_id";
		if ( $exclude_private ) {
			$sql .= " LEFT JOIN {$wpdb->usermeta} um ON um.user_id = mg.user_id AND um.meta_key = 'ceam_profile_visibility' WHERE (um.meta_value IS NULL OR um.meta_value <> 'private')";
		}
		$sql .= ' GROUP BY mg.group_id';
		$totals = array();
		$suppressed = $wpdb->suppress_errors( true );
		foreach ( (array) $wpdb->get_results( $sql ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed query over the plugin's own tables, no input.
			$totals[ (int) $row->group_id ] = (int) $row->total;
		}
		$wpdb->suppress_errors( $suppressed );
		self::$group_totals_cache[ $cache_key ] = $totals;
		return $totals;
	}

	// ---------------------------------------------------------------
	// Member and group facing lines
	// ---------------------------------------------------------------

	/**
	 * The member's own view count line for My Profile, or
	 * an empty string. Every gate is here, so the surface
	 * just prints what comes back: tracking on, the
	 * member visibility setting on, the release date
	 * reached, and the counters available. Until the
	 * release date the line is simply absent, which is
	 * what running quietly means.
	 *
	 * @param int $user_id The member themselves.
	 * @return string HTML, or empty.
	 */
	public static function own_views_line( $user_id ) {
		if ( ! self::tracking_enabled() || ! self::member_visible() || ! self::views_released() ) {
			return '';
		}
		$totals = self::totals_for_user( (int) $user_id );
		if ( null === $totals ) {
			return '';
		}
		$count = (int) $totals['all_time'];
		return '<p class="ceam-notice">' . esc_html( sprintf(
			/* translators: %s: the member's all time profile view count, formatted. */
			_n( 'Your profile has been viewed %s time.', 'Your profile has been viewed %s times.', $count, 'cosplay-event-attendees-manager' ),
			number_format_i18n( $count )
		) ) . '</p>';
	}

	/**
	 * One group's total profile views line for its card
	 * on the groups directory, or an empty string.
	 *
	 * Members only, Simon's decision: the line exists
	 * only for a logged in viewer, never for an
	 * anonymous visitor, and administrators are logged
	 * in by definition. Tracking off hides it with every
	 * other front end figure. A group whose members'
	 * profiles have not been viewed yet shows nothing
	 * rather than a zero. The sum excludes Private
	 * profiles (see group_view_totals()).
	 *
	 * @param int $group_id Group.
	 * @return string HTML, or empty.
	 */
	public static function group_views_line( $group_id ) {
		if ( ! is_user_logged_in() || ! self::tracking_enabled() ) {
			return '';
		}
		$totals = self::group_view_totals( true );
		$count  = isset( $totals[ (int) $group_id ] ) ? (int) $totals[ (int) $group_id ] : 0;
		if ( $count <= 0 ) {
			return '';
		}
		return '<p class="ceam-group-card-views">' . esc_html( sprintf(
			/* translators: %s: the group's all time member profile view count, formatted. */
			__( 'Member profile views: %s', 'cosplay-event-attendees-manager' ),
			number_format_i18n( $count )
		) ) . '</p>';
	}

	// ---------------------------------------------------------------
	// The rollup
	// ---------------------------------------------------------------

	/**
	 * The rollup maths, apart from the store so it can
	 * be proved in a harness: one member's rows in, the
	 * same member's rows out, with every day row dated
	 * before the cutoff folded into its month row
	 * (created where the month has none, added where it
	 * has). Nothing else moves, so the sum of the rows
	 * is identical before and after, for every member.
	 *
	 * @param array  $rows   Rows for one member: period and view_count.
	 * @param string $cutoff First day that stays a day row, YYYY-MM-DD.
	 * @return array Rows in the same shape, day rows before the cutoff gone.
	 */
	public static function rollup_rows( $rows, $cutoff ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			$period = (string) $row['period'];
			$count  = max( 0, (int) $row['view_count'] );
			if ( 10 === strlen( $period ) && $period < $cutoff ) {
				$period = substr( $period, 0, 7 );
			}
			if ( isset( $out[ $period ] ) ) {
				$out[ $period ]['view_count'] += $count;
			} else {
				$out[ $period ] = array( 'period' => $period, 'view_count' => $count );
			}
		}
		return array_values( $out );
	}

	/**
	 * The daily rollup job: fold day rows older than 90
	 * days into month rows.
	 *
	 * Only members with an old day row are touched. For
	 * each, the member's old day rows and the month rows
	 * they would land in are read, folded by
	 * rollup_rows() (the one implementation of the
	 * maths), the folded day rows deleted and the month
	 * rows set to the folded totals. A failure part way
	 * leaves the member's rows as they were or folded,
	 * never double counted: the month rows are written
	 * from the folded set as absolute values, and a
	 * second run over already folded rows folds nothing.
	 *
	 * @return void
	 */
	public static function run_rollup() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$table  = $tables['profile_views'];
		if ( ! self::table_exists( $table ) ) {
			return;
		}
		$today  = current_time( 'Y-m-d' );
		$cutoff = ( new DateTimeImmutable( $today, new DateTimeZone( 'UTC' ) ) )->modify( '-' . self::ROLLUP_DAYS . ' days' )->format( 'Y-m-d' );
		$suppressed = $wpdb->suppress_errors( true );
		$user_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$table} WHERE CHAR_LENGTH(period) = 10 AND period < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, the value is prepared.
		foreach ( (array) $user_ids as $user_id ) {
			$user_id = (int) $user_id;
			$old_days = $wpdb->get_results( $wpdb->prepare( "SELECT period, view_count FROM {$table} WHERE user_id = %d AND CHAR_LENGTH(period) = 10 AND period < %s", $user_id, $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
			if ( ! $old_days ) {
				continue;
			}
			$months = array();
			foreach ( $old_days as $day_row ) {
				$months[ substr( (string) $day_row->period, 0, 7 ) ] = true;
			}
			$placeholders = implode( ',', array_fill( 0, count( $months ), '%s' ) );
			$month_rows   = $wpdb->get_results( $wpdb->prepare( "SELECT period, view_count FROM {$table} WHERE user_id = %d AND CHAR_LENGTH(period) = 7 AND period IN ({$placeholders})", array_merge( array( $user_id ), array_keys( $months ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
			$input = array();
			foreach ( array_merge( (array) $old_days, (array) $month_rows ) as $input_row ) {
				$input[] = array( 'period' => (string) $input_row->period, 'view_count' => (int) $input_row->view_count );
			}
			$folded = self::rollup_rows( $input, $cutoff );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE user_id = %d AND CHAR_LENGTH(period) = 10 AND period < %s", $user_id, $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
			foreach ( $folded as $folded_row ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (user_id, period, view_count) VALUES (%d, %s, %d) ON DUPLICATE KEY UPDATE view_count = VALUES(view_count)", $user_id, $folded_row['period'], $folded_row['view_count'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above.
			}
		}
		$wpdb->suppress_errors( $suppressed );
	}

	// ---------------------------------------------------------------
	// Settings tab fields (the Stats tab's second panel)
	// ---------------------------------------------------------------

	/**
	 * The profile view settings fields, printed inside
	 * the Stats tab's one form by CEAM_Stats::render_settings_fields().
	 * Every option named here is registered in the
	 * ceam_settings_stats group by CEAM_Admin, and no
	 * option from any other group appears.
	 *
	 * @return void
	 */
	public static function render_settings_fields() {
		?>
		<section class="ceam-settings-panel">
			<h2><?php esc_html_e( 'Profile views', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Each time a member profile page is shown to somebody else, one view is counted for that member: one count per member per day, and nothing about the visitor is stored, no cookies, no addresses and no identity. A view by an administrator never counts, and neither does a member viewing their own profile. The hidden field before each checkbox makes sure an unticked box is saved as "no" rather than left at its old value.', 'cosplay-event-attendees-manager' ); ?></p>
			<input type="hidden" name="ceam_profile_views_tracking_enabled" value="no">
			<p><label><input type="checkbox" id="ceam_profile_views_tracking_enabled" name="ceam_profile_views_tracking_enabled" value="yes"<?php checked( self::tracking_enabled() ); ?>> <?php esc_html_e( 'Count profile views', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. Untick to stop new counts and hide every profile view figure on the site; counts already recorded are kept, and the administrator figures on Overview stay available.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<input type="hidden" name="ceam_profile_views_member_visible" value="no">
			<p><label><input type="checkbox" id="ceam_profile_views_member_visible" name="ceam_profile_views_member_visible" value="yes"<?php checked( self::member_visible() ); ?>> <?php esc_html_e( 'Members can see their own view count', 'cosplay-event-attendees-manager' ); ?></label><br><span><?php esc_html_e( 'On by default. A member sees one line on My Profile, "Your profile has been viewed N times", with their all time figure. Untick and no member ever sees a figure, whatever the release date below says.', 'cosplay-event-attendees-manager' ); ?></span></p>
			<p><label for="ceam_profile_views_release_date"><?php esc_html_e( 'View count release date', 'cosplay-event-attendees-manager' ); ?></label><br><input type="date" id="ceam_profile_views_release_date" name="ceam_profile_views_release_date" value="<?php echo esc_attr( self::release_date() ); ?>"><br><span><?php esc_html_e( 'Members see their figures from this date onwards; counting runs quietly from the day the feature is installed, so the first numbers they see are meaningful. Administrators see the figures from day one either way. 1 January 2027 by default. Anything that is not a real date is saved as that default.', 'cosplay-event-attendees-manager' ); ?></span></p>
		</section>
		<?php
	}
}
