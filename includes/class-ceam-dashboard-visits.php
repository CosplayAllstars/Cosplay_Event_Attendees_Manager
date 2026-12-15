<?php
/**
 * Privacy light display dashboard visit counter (0.69.0).
 *
 * The dashboards are served clean by CEAM without wp_head,
 * so the site analytics probably never see them. Simon
 * chose a small CEAM counter instead of putting a tracker
 * on the consoles: visits per dashboard per day, no
 * cookies, no IP addresses, no member tracking, and a
 * simple administrator view showing which dashboard wins.
 *
 * The table is the whole design. One row holds a dashboard
 * key, a date in the site timezone and a count, and
 * nothing else: no cookie, no IP address, no user agent,
 * no referrer, no user ID, no session and no fingerprint.
 * There is no row per visit to join back to anybody, and
 * no JavaScript beacon, because the server already knows
 * it served the page. The figures are therefore called
 * visits or page loads, never unique visitors: without
 * tracking CEAM cannot know how many people they were,
 * and a sponsor figure has to be an honest one.
 *
 * 0.70.0 counts the For Fun hub as its own page in the
 * same table and under the same rules, no database
 * change: the key fits the column that is already there.
 *
 * Counting is never allowed to matter more than the page.
 * A missing table or a failed write is swallowed here,
 * with no error shown to the visitor, and the table is
 * not one of the tables the database upgrade refuses to
 * finish without. The Reports screen is where a missing
 * table is noticed, retried once and reported plainly.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CEAM_Dashboard_Visits {

	/** Option: the visit counter on or off. Default on. */
	const ENABLED_OPTION = 'ceam_display_visit_counter_enabled';

	/** Option: count logged in administrators too. Default off. */
	const COUNT_ADMINS_OPTION = 'ceam_display_visit_count_admins';

	/**
	 * Every counted page, key to plain label (0.69.0).
	 *
	 * The keys are the route names the display gate has
	 * already proved, so nothing a visitor types can reach
	 * the table. The order is the For Fun hub first, then
	 * the dashboards index, then the consoles in release
	 * order, as everywhere
	 * else in CEAM.
	 *
	 * @return array Dashboard key to label.
	 */
	public static function labels() {
		return array(
			'for-fun'            => __( 'For Fun hub', 'cosplay-event-attendees-manager' ),
			'index'              => __( 'Dashboards index', 'cosplay-event-attendees-manager' ),
			'jarvis'             => __( 'Jarvis', 'cosplay-event-attendees-manager' ),
			'star-wars'          => __( 'Star Wars inspired', 'cosplay-event-attendees-manager' ),
			'toy-story'          => __( 'Toy Story inspired', 'cosplay-event-attendees-manager' ),
			'ghostbusters'       => __( 'Ghostbusters inspired', 'cosplay-event-attendees-manager' ),
			'back-to-the-future' => __( 'Back to the Future inspired', 'cosplay-event-attendees-manager' ),
			'doctor-who'         => __( 'Doctor Who inspired', 'cosplay-event-attendees-manager' ),
			'random-cosplay-challenge' => __( 'Random Cosplay Challenge', 'cosplay-event-attendees-manager' ),
			'which-allstar-are-you' => __( 'Which Allstar Are You?', 'cosplay-event-attendees-manager' ),
			'carnival-bingo'     => __( 'Carnival Bingo', 'cosplay-event-attendees-manager' ),
			'character-memory-game' => __( 'Character Memory Game', 'cosplay-event-attendees-manager' ),
			'reggie-says'        => __( 'Reggie Says', 'cosplay-event-attendees-manager' ),
			'cosplay-name-generator' => __( 'Cosplay Name Generator', 'cosplay-event-attendees-manager' ),
			'countdown-share-cards' => __( 'Countdown Share Cards', 'cosplay-event-attendees-manager' ),
			'our-allstars'       => __( 'Our Allstars', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Whether the visit counter is switched on (0.69.0).
	 *
	 * On by default. Only a stored no turns it off, the
	 * same fallback shape as the other display settings.
	 * Switching it off stops new counts and deletes
	 * nothing, so the history is still there if it is
	 * switched back on.
	 *
	 * @return bool
	 */
	public static function counter_enabled() {
		return 'no' !== get_option( self::ENABLED_OPTION, 'yes' );
	}

	/**
	 * Whether logged in administrators are counted (0.69.0).
	 *
	 * Off by default, so testing a console does not inflate
	 * the figures it is meant to prove. Only a stored yes
	 * counts them. The capability is checked for this one
	 * decision and never stored: the row still holds only
	 * a dashboard, a date and a count, whoever loaded it.
	 *
	 * @return bool
	 */
	public static function count_admins() {
		return 'yes' === get_option( self::COUNT_ADMINS_OPTION, 'no' );
	}

	/**
	 * Whether a user agent is an obvious bot (0.69.0).
	 *
	 * The user agent is looked at for this one decision, in
	 * memory, and never stored, logged or sent anywhere.
	 * Named search, social preview, monitoring and script
	 * agents are skipped, and so is an empty user agent,
	 * which no real browser sends. A plain bot substring is
	 * deliberately not used: it would throw away real
	 * phones whose model name carries those letters. The
	 * limit is plain and is said on the Reports screen too:
	 * some bots will still count, and some real loads may
	 * be answered by a cache before CEAM sees them.
	 *
	 * @param string $user_agent Request user agent, transient only.
	 * @return bool
	 */
	private static function is_obvious_bot( $user_agent ) {
		$user_agent = strtolower( trim( (string) $user_agent ) );
		if ( '' === $user_agent ) {
			return true;
		}
		$agents = array( 'googlebot', 'bingbot', 'duckduckbot', 'baiduspider', 'yandexbot', 'ahrefsbot', 'semrushbot', 'mj12bot', 'dotbot', 'petalbot', 'bytespider', 'gptbot', 'claudebot', 'ccbot', 'amazonbot', 'applebot', 'facebookexternalhit', 'meta-external', 'twitterbot', 'slackbot', 'discordbot', 'telegrambot', 'linkedinbot', 'pinterestbot', 'whatsapp/', 'crawler', 'spider', 'slurp', 'headlesschrome', 'lighthouse', 'pingdom', 'uptimerobot', 'statuscake', 'gtmetrix', 'curl/', 'wget/', 'python-requests', 'python-urllib', 'go-http-client', 'libwww-perl', 'httpclient', 'okhttp', 'java/', 'scrapy', 'phantomjs', 'selenium', 'healthcheck', 'health-check', 'wordpress/' );
		foreach ( $agents as $agent ) {
			if ( false !== strpos( $user_agent, $agent ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count one served dashboard page, or quietly not (0.69.0).
	 *
	 * Called once, from the display gate, after the page is
	 * known, switched on and the database is ready, so a
	 * 404, a switched off console and a database not ready
	 * answer are never counted. Only a GET counts: a HEAD
	 * request is a check that a page exists, not a page
	 * anybody saw, and no other method is a page load
	 * either. The counter switch, the administrator rule
	 * and the obvious bot skip are applied here, and then
	 * one atomic insert either starts the day at one or
	 * adds one to it, so two visitors at the same moment
	 * cannot lose each other's visit.
	 *
	 * Failure is silent by design. Errors are suppressed
	 * for the one query and put back as they were, and
	 * anything thrown is caught, because a counter that
	 * can break a wall screen is worse than no counter.
	 *
	 * @param string $key Dashboard key the gate proved.
	 * @return void
	 */
	public static function record( $key ) {
		$labels = self::labels();
		if ( ! isset( $labels[ $key ] ) || ! self::counter_enabled() ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_scalar( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'GET' !== $method ) {
			return;
		}
		if ( ! self::count_admins() && current_user_can( 'manage_options' ) ) {
			return;
		}
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) && is_scalar( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( self::is_obvious_bot( $user_agent ) ) {
			return;
		}
		global $wpdb;
		$tables     = CEAM_Database::get_table_names();
		$suppressed = $wpdb->suppress_errors( true );
		try {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$tables['dashboard_visits']} (dashboard_key, visit_date, visit_count) VALUES (%s, %s, 1) ON DUPLICATE KEY UPDATE visit_count = visit_count + 1", $key, current_time( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself, the values are prepared.
		} catch ( Throwable $error ) {
			// The page matters, the count does not. The
			// Reports screen is where a missing table is
			// noticed and said plainly.
			unset( $error );
		}
		$wpdb->suppress_errors( $suppressed );
	}

	/**
	 * Whether the visits table is there (0.69.0).
	 *
	 * @param string $table Visits table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * The whole administrator report, or null (0.69.0).
	 *
	 * Administrators only is the caller's check, made
	 * before this is reached, which is also why a missing
	 * table may be retried here once through the normal
	 * install: an administrator opening Reports is the
	 * safe moment, never a visitor loading a console. If
	 * it is still missing, or the read fails, null says so
	 * and the screen reports it rather than showing zeros
	 * that look like facts.
	 *
	 * Every row is read, because the table can hold at most
	 * one row per dashboard per day, and the windows are
	 * worked out here where they can be read: today, the
	 * last 7 calendar days including today, the last 30
	 * including today, and all time, all in the site
	 * timezone the dates were stored in. A row dated after
	 * today, which only a clock or timezone change could
	 * leave, counts in all time and in no window. A key
	 * CEAM does not know is left out rather than guessed at.
	 *
	 * @return array|null Report, or null where unavailable.
	 */
	public static function report() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$table  = $tables['dashboard_visits'];
		if ( ! self::table_exists( $table ) ) {
			CEAM_Database::install();
			if ( ! self::table_exists( $table ) ) {
				return null;
			}
		}
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( "SELECT dashboard_key, visit_date, visit_count FROM {$table} ORDER BY visit_date ASC, dashboard_key ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself and there is no input.
		$failed     = '' !== (string) $wpdb->last_error;
		$wpdb->suppress_errors( $suppressed );
		if ( $failed || ! is_array( $rows ) ) {
			return null;
		}

		$labels = self::labels();
		$today  = current_time( 'Y-m-d' );
		// Plain calendar arithmetic on the stored date, in
		// UTC so no timezone can shift a day boundary: the
		// site timezone already decided what today is.
		$day   = new DateTimeImmutable( $today, new DateTimeZone( 'UTC' ) );
		$dates = array();
		for ( $ago = 29; $ago >= 0; $ago-- ) {
			$dates[] = $day->modify( '-' . $ago . ' days' )->format( 'Y-m-d' );
		}
		$totals = array();
		$daily  = array();
		foreach ( $labels as $key => $label ) {
			unset( $label );
			$totals[ $key ] = array( 'today' => 0, 'last_7' => 0, 'last_30' => 0, 'all_time' => 0 );
		}
		foreach ( $dates as $date ) {
			$daily[ $date ] = array_fill_keys( array_keys( $labels ), 0 );
		}
		$kept = array();
		foreach ( $rows as $row ) {
			$key  = (string) $row->dashboard_key;
			$date = (string) $row->visit_date;
			if ( ! isset( $labels[ $key ] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || '0000-00-00' === $date ) {
				continue;
			}
			$count  = max( 0, (int) $row->visit_count );
			$kept[] = array( 'dashboard_key' => $key, 'visit_date' => $date, 'visit_count' => $count );
			$totals[ $key ]['all_time'] += $count;
			if ( $date > $today ) {
				continue;
			}
			if ( $date === $today ) {
				$totals[ $key ]['today'] += $count;
			}
			if ( $date >= $dates[23] ) {
				$totals[ $key ]['last_7'] += $count;
			}
			if ( isset( $daily[ $date ] ) ) {
				$totals[ $key ]['last_30'] += $count;
				$daily[ $date ][ $key ]     += $count;
			}
		}
		return array(
			'today'  => $today,
			'dates'  => $dates,
			'totals' => $totals,
			'daily'  => $daily,
			'rows'   => $kept,
		);
	}

	/**
	 * The leading consoles for one window (0.69.0).
	 *
	 * Consoles only, named outright: the For Fun hub, the
	 * index and every For Fun game or homage page are not
	 * consoles, so any of them winning would
	 * answer a question nobody
	 * asked. Every console tied at the top is returned, so
	 * the screen can say tied rather than picking a winner
	 * by array order, and none at all where nothing has
	 * been counted yet.
	 *
	 * @param array  $totals Totals from report().
	 * @param string $window today, last_7, last_30 or all_time.
	 * @return array Dashboard keys, in release order.
	 */
	public static function leaders( $totals, $window ) {
		$best = 0;
		foreach ( $totals as $key => $total ) {
			if ( in_array( $key, array( 'jarvis', 'star-wars', 'toy-story', 'ghostbusters', 'back-to-the-future', 'doctor-who' ), true ) && isset( $total[ $window ] ) ) {
				$best = max( $best, (int) $total[ $window ] );
			}
		}
		$leaders = array();
		if ( $best > 0 ) {
			foreach ( $totals as $key => $total ) {
				if ( in_array( $key, array( 'jarvis', 'star-wars', 'toy-story', 'ghostbusters', 'back-to-the-future', 'doctor-who' ), true ) && isset( $total[ $window ] ) && (int) $total[ $window ] === $best ) {
					$leaders[] = $key;
				}
			}
		}
		return $leaders;
	}
}
