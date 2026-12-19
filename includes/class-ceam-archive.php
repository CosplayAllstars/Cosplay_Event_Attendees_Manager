<?php
/**
 * Historical archive (0.26.0, Stage 8).
 *
 * Everything in this stage that is not a small hook into an
 * existing screen lives here:
 *
 * - The historical import: an administrator uploads a CSV in
 *   the MERGED format of the CA - MASTER REGISTRATIONS workbook
 *   and each row becomes one history entry per in-scope year
 *   (2024–2026) in ceam_history_entries, linked to that year's
 *   archived historical event. People are matched to WordPress
 *   users by email; anyone unmatched is a text-only archive
 *   entry (Simon's Q4). Characters are matched against the
 *   catalogue and auto-created as archived entries when absent
 *   (Q5). The import NEVER sends any email - it writes rows and
 *   an import report, nothing else (Stage 6 rule).
 * - The Previous events admin screen: every archived event -
 *   imported historical events and live events that have rolled
 *   into the archive - with its type, location, dates, notes
 *   and participation counts.
 * - Auto-archive: a daily cron job, plus a lazy check when the
 *   admin loads, moves an event to Archived the day after it
 *   ends (Simon's decision, 2026-12-07 - no grace period).
 * - The freeze (Q10): while an event is archived and the
 *   "Freeze archived events" setting is on, the event, its
 *   activities and its registrations cannot be edited; the
 *   event admin's status change away from Archived is the one
 *   save allowed, because that is what un-archives it. The
 *   checks themselves live in the screens' own save handlers -
 *   they call event_is_frozen() below.
 * - The all-history CSV (0.55.0): every history record
 *   exported, and an edited file uploaded back with a dry
 *   run first - a row with an id updates that entry, a blank
 *   id adds one, and a missing entry is never touched.
 * - The simple historical attendance CSV (0.56.0): four
 *   columns, user_id, person_name, event_id and
 *   character_name, for adding who was at a past event
 *   without the whole archive. It only ever adds entries
 *   that are not already recorded.
 * - History Edit (0.87.0): one existing entry corrected by
 *   an administrator, from History entries or a history
 *   query, without closing a query or sending mail. The
 *   0.87.1 combined action for a linked entry on an open
 *   query shares this edit inside the query transaction,
 *   then closes that query as sorted before its outcome
 *   email is sent.
 * - The member history block appended to My Registrations
 *   (Q6): the member's own imported entries and their confirmed
 *   registrations on past or archived events, grouped by year,
 *   showing year, event and character only.
 *
 * The contact columns on a history entry (email, phone, social
 * handles) are administrator-only record data. Nothing in this
 * class - and nothing member-facing or public anywhere in the
 * plugin - renders them. The 0.55.0 all-history export is the
 * one administrator-only download that carries them, because
 * it is the record itself.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Archive {

	/** Option holding the Q10 freeze setting: 'yes' or 'no', default 'yes'. */
	const FREEZE_OPTION = 'ceam_archive_freeze';

	/** Option holding the last historical import report text. */
	const REPORT_OPTION = 'ceam_history_import_report';

	/** Option holding the last all-history CSV dry-run or apply report text. */
	const CSV_REPORT_OPTION = 'ceam_history_csv_report';

	/** Option holding the last attendance CSV dry-run or apply report text. */
	const ATTENDANCE_REPORT_OPTION = 'ceam_attendance_csv_report';

	/** Cron hook for the daily auto-archive job. */
	const CRON_HOOK = 'ceam_archive_daily';

	/** Years the historical import accepts (Simon's Q2: 2024–2026). */
	const IMPORT_YEARS = array( 2024, 2025, 2026 );

	/** How many per-row report lines are kept in the import report. */
	const REPORT_LINE_LIMIT = 50;

	/**
	 * Per-request cache of event frozen states, by event ID.
	 *
	 * @var array
	 */
	private static $frozen_cache = array();

	/**
	 * Register the archive hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_ceam_history_import', array( $this, 'import_csv' ) );
		add_action( 'admin_post_ceam_history_assign', array( $this, 'handle_history_assign' ) );
		add_action( 'admin_post_ceam_history_create_account', array( $this, 'handle_history_create_account' ) );
		add_action( 'admin_post_ceam_history_delete', array( $this, 'handle_history_delete' ) );
		add_action( 'admin_post_ceam_history_clear_email', array( $this, 'handle_history_clear_email' ) );
		add_action( 'admin_post_ceam_history_set_email', array( $this, 'handle_history_set_email' ) );
		add_action( 'admin_post_ceam_history_edit', array( $this, 'handle_history_edit' ) );
		add_action( 'admin_post_ceam_history_sample', array( $this, 'download_sample' ) );
		add_action( 'admin_post_ceam_history_export_all', array( $this, 'export_all_history' ) );
		add_action( 'admin_post_ceam_history_update_csv', array( $this, 'update_history_csv' ) );
		add_action( 'admin_post_ceam_history_attendance_sample', array( $this, 'download_attendance_sample' ) );
		add_action( 'admin_post_ceam_history_attendance_csv', array( $this, 'import_attendance_csv' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_auto_archive' ) );
		add_action( 'admin_init', array( $this, 'lazy_auto_archive' ) );
		// The plugin is normally updated by replacing its files,
		// which does not re-run the activation hook, so the daily
		// job is (re)scheduled here whenever it is missing, not
		// only on activation.
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Add the Previous events and Historical import screens
	 * under Event Attendees.
	 *
	 * @return void
	 */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Previous events', 'cosplay-event-attendees-manager' ), __( 'Previous events', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-previous-events', array( $this, 'render_previous_events' ) );
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Historical import', 'cosplay-event-attendees-manager' ), __( 'Historical import', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-history-import', array( $this, 'render_import' ) );
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'History entries', 'cosplay-event-attendees-manager' ), __( 'History entries', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-history', array( $this, 'render_history' ) );
	}

	/**
	 * The catalogue tools' access pattern, unchanged: only
	 * administrators, a valid nonce, and a ready database.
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

	// ---------------------------------------------------------------
	// Freeze (Q10)
	// ---------------------------------------------------------------

	/**
	 * Whether archived events are frozen (Q10).
	 *
	 * Simon's answer was Yes, so the fallback when the option
	 * has never been saved is 'yes'. No registered 'default' -
	 * as with the Stage 6, 7 and 9 settings, the fallback lives
	 * here, where the value is read.
	 *
	 * @return bool
	 */
	public static function freeze_enabled() {
		return 'yes' === get_option( self::FREEZE_OPTION, 'yes' );
	}

	/**
	 * Whether one event is currently frozen: it is archived and
	 * the freeze setting is on. Called by the event, activity,
	 * registration, question and activity-rule save handlers.
	 *
	 * @param int $event_id Event ID.
	 * @return bool
	 */
	public static function event_is_frozen( $event_id ) {
		$event_id = (int) $event_id;
		if ( ! $event_id || ! self::freeze_enabled() ) {
			return false;
		}
		if ( ! isset( self::$frozen_cache[ $event_id ] ) ) {
			global $wpdb;
			$tables = CEAM_Database::get_table_names();
			$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$tables['events']} WHERE id = %d", $event_id ) );
			self::$frozen_cache[ $event_id ] = ( 'archived' === $status );
		}
		return self::$frozen_cache[ $event_id ];
	}

	/**
	 * The explanation every frozen block shows.
	 *
	 * @return string
	 */
	public static function frozen_message() {
		return CEAM_Faults::tag( 'CEAM-EVENT-001', __( 'This event is archived and frozen, so it cannot be changed. Un-archive it first (Events screen - saving it with a different status), or turn off "Freeze archived events" in Settings.', 'cosplay-event-attendees-manager' ) );
	}

	// ---------------------------------------------------------------
	// Auto-archive
	// ---------------------------------------------------------------

	/**
	 * Archive every event that has ended.
	 *
	 * An event moves to Archived the day after its end date -
	 * the first day on which end_date is before today - with no
	 * grace period (Simon's decision, 2026-12-07). Events with
	 * no end date cannot be judged and are left alone, as are
	 * events already archived.
	 *
	 * @return int How many events were archived.
	 */
	public static function run_auto_archive() {
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return 0;
		}
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$updated = $wpdb->query( $wpdb->prepare(
			"UPDATE {$tables['events']} SET status = 'archived', updated_at = %s
			WHERE status <> 'archived' AND end_date IS NOT NULL AND end_date <> '0000-00-00' AND end_date < %s",
			current_time( 'mysql' ),
			current_time( 'Y-m-d' )
		) );
		return false === $updated ? 0 : (int) $updated;
	}

	/**
	 * The lazy half of auto-archive: run the same check when the
	 * admin loads, at most once every five minutes, so events
	 * still roll into the archive promptly on sites whose cron
	 * is unreliable. (Was hourly until the 0.26.0 live test -
	 * the hour's throttle swallowed a newly-ended event for the
	 * whole test window and made the feature look broken.)
	 *
	 * @return void
	 */
	public function lazy_auto_archive() {
		if ( get_transient( 'ceam_auto_archive_lazy' ) ) {
			return;
		}
		set_transient( 'ceam_auto_archive_lazy', 1, 5 * MINUTE_IN_SECONDS );
		self::run_auto_archive();
	}

	// ---------------------------------------------------------------
	// Historical events
	// ---------------------------------------------------------------

	/**
	 * The historical event for each import year.
	 *
	 * The 2026 dates are the confirmed Worthing Rotary Carnival
	 * 2026 dates (30–31 Aug 2026). The 2024 and 2025 dates are
	 * derived from the August bank-holiday pattern - the
	 * carnival runs on the Sunday and Monday of that weekend -
	 * and are flagged in the build notes for Simon to verify.
	 *
	 * @return array Year => title, start_date, end_date.
	 */
	private static function historical_event_definitions() {
		return array(
			2024 => array( 'title' => 'Worthing Rotary Carnival 2024', 'start_date' => '2024-08-25', 'end_date' => '2024-08-26' ),
			2025 => array( 'title' => 'Worthing Rotary Carnival 2025', 'start_date' => '2025-08-24', 'end_date' => '2025-08-25' ),
			2026 => array( 'title' => 'Worthing Rotary Carnival 2026', 'start_date' => '2026-08-30', 'end_date' => '2026-08-31' ),
		);
	}

	/**
	 * Find one year's historical event, or create it archived.
	 *
	 * Matched by slug, so a second import - or an administrator
	 * who created the event by hand under the same title -
	 * reuses the existing event rather than duplicating it.
	 *
	 * @param int $year Import year.
	 * @return int Event ID, or 0 when the year has no definition.
	 */
	private function find_or_create_event_for_year( $year ) {
		$definitions = self::historical_event_definitions();
		if ( ! isset( $definitions[ $year ] ) ) {
			return 0;
		}
		$definition = $definitions[ $year ];
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$slug   = sanitize_title( $definition['title'] );
		$found  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE slug = %s LIMIT 1", $slug ) );
		if ( $found ) {
			return $found;
		}
		$now = current_time( 'mysql' );
		$inserted = $wpdb->insert( $tables['events'], array(
			'title'              => $definition['title'],
			'slug'               => $slug,
			'description'        => '',
			'event_type'         => 'Carnival',
			'location'           => 'Steyne Gardens, Worthing',
			'start_date'         => $definition['start_date'],
			'end_date'           => $definition['end_date'],
			'registration_open'  => null,
			'registration_close' => null,
			'status'             => 'archived',
			'created_by'         => get_current_user_id(),
			'created_at'         => $now,
			'updated_at'         => $now,
		) );
		return false === $inserted ? 0 : (int) $wpdb->insert_id;
	}

	// ---------------------------------------------------------------
	// Previous events screen
	// ---------------------------------------------------------------

	/**
	 * A stored date for display as DD-MM-YYYY, as the Events and
	 * Activities screens show it, or a dash for none.
	 *
	 * @param string $date Y-m-d date, or empty.
	 * @return string
	 */
	private function format_display_date( $date ) {
		if ( ! $date || '0000-00-00' === $date ) {
			return '-';
		}
		$parsed = DateTime::createFromFormat( '!Y-m-d', $date );
		return $parsed ? $parsed->format( 'd-m-Y' ) : $date;
	}

	// ---------------------------------------------------------------
	// History entries admin view (0.28.0)
	// ---------------------------------------------------------------

	/**
	 * Render the History entries screen (0.28.0).
	 *
	 * Stage 8 stored the imported entries' admin-only details
	 * (bio, picture link, phone, socials, notes) but no screen
	 * ever listed an individual entry - admins saw counts
	 * only. This screen lists them, with the details, and is
	 * where an entry is assigned, reassigned or unassigned
	 * between accounts: needed because an entry is matched to
	 * an account by email alone, and a shared email can match
	 * the wrong person (the hellothere@ case, 2026-12-08).
	 * Simon's policy stands: families sharing one email are
	 * expected - the primary account holder carries the
	 * children's entries unless they register individually -
	 * so nothing here bulk-cleans shared emails; each fix is
	 * one deliberate entry at a time.
	 *
	 * Two further actions live here by Simon's decisions:
	 * "Create account" for a text-only entry that supplied an
	 * email (Q3), and deleting one individual entry (Q4) -
	 * the deliberate exception to the rule that the event
	 * delete tools never touch imported history.
	 *
	 * @return void
	 */
	public function render_history() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$editing = array_key_exists( 'ceam_history_edit', $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only administrator screen.
		echo '<div class="wrap"><h1>' . esc_html( $editing ? __( 'Edit history entry', 'cosplay-event-attendees-manager' ) : __( 'History entries', 'cosplay-event-attendees-manager' ) ) . '</h1>';
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		if ( $editing ) {
			$this->render_history_edit();
			echo '</div>';
			return;
		}

		$messages = array(
			'assigned'      => array( 'success', __( 'History entry assigned.', 'cosplay-event-attendees-manager' ) ),
			'unassigned'    => array( 'success', __( 'History entry unassigned. It is now a text-only archive entry.', 'cosplay-event-attendees-manager' ) ),
			'created'       => array( 'success', __( 'Account created and assigned to every text-only entry with that email address. No email was sent - the member sets their password with the Forgot password link on the login page.', 'cosplay-event-attendees-manager' ) ),
			'exists'        => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-001', __( 'An account with that email address already exists. Use the assign control on the entry instead.', 'cosplay-event-attendees-manager' ) ) ),
			'no_email'      => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-002', __( 'That entry has no usable email address, so no account can be created from it.', 'cosplay-event-attendees-manager' ) ) ),
			'create_failed' => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-003', __( 'The account could not be created. The entry is unchanged - please check the error log and try again.', 'cosplay-event-attendees-manager' ) ) ),
			'deleted'       => array( 'success', __( 'History entry deleted.', 'cosplay-event-attendees-manager' ) ),
			'email_cleared' => array( 'success', __( 'History entry email cleared.', 'cosplay-event-attendees-manager' ) ),
			'email_set'     => array( 'success', __( 'History entry email updated.', 'cosplay-event-attendees-manager' ) ),
			'email_invalid' => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-004', __( 'That is not a valid email address, so the entry is unchanged.', 'cosplay-event-attendees-manager' ) ) ),
			'edit_updated'  => array( 'success', __( 'History entry updated.', 'cosplay-event-attendees-manager' ) ),
			'edit_unchanged' => array( 'success', __( 'The history entry already had those details, so nothing was changed.', 'cosplay-event-attendees-manager' ) ),
			'edit_missing'  => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-039', __( 'That history entry could not be edited. It may be gone, or the event, year or text may not fit the history limits. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ),
		);
		$message_key = isset( $_GET['ceam_history_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_history_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only.
		if ( isset( $messages[ $message_key ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $message_key ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $message_key ][1] ) . '</p></div>';
		}

		echo '<p>' . esc_html__( 'Every imported participation entry, one row each. An entry is matched to a member account by its email address; entries with no matching account are text-only archive entries. Use Edit on a row to correct its event, year, person, character or franchise. Use the other controls to assign it to a different account, unassign it, create an account for it, set or clear its stored email, or delete just that entry. Clearing an entry\'s stored email keeps the entry in the archive, but it will no longer appear in any member\'s history through email matching.', 'cosplay-event-attendees-manager' ) . '</p>';

		$filter_year = isset( $_GET['ceam_history_year'] ) ? absint( $_GET['ceam_history_year'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$filter_link = isset( $_GET['ceam_history_link'] ) ? sanitize_key( wp_unslash( $_GET['ceam_history_link'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		if ( ! in_array( $filter_link, array( 'matched', 'text' ), true ) ) {
			$filter_link = '';
		}
		$search = isset( $_GET['ceam_history_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_history_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$paged    = max( 1, isset( $_GET['ceam_history_page'] ) ? absint( $_GET['ceam_history_page'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$per_page = 20;

		$where  = array( '1=1' );
		$params = array();
		if ( $filter_year ) {
			$where[]  = 'h.entry_year = %d';
			$params[] = $filter_year;
		}
		if ( 'matched' === $filter_link ) {
			$where[] = 'h.user_id > 0';
		}
		if ( 'text' === $filter_link ) {
			$where[] = 'h.user_id = 0';
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(h.person_name LIKE %s OR h.character_name LIKE %s OR h.email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$where_sql = implode( ' AND ', $where );
		$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['history']} h WHERE {$where_sql}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where_sql is built from fixed fragments with placeholders.
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT h.*, e.title AS event_title, u.display_name AS account_name FROM {$tables['history']} h LEFT JOIN {$tables['events']} e ON e.id = h.event_id LEFT JOIN {$wpdb->users} u ON u.ID = h.user_id WHERE {$where_sql} ORDER BY h.entry_year DESC, h.person_name ASC, h.id ASC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, ( $paged - 1 ) * $per_page ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where_sql is built from fixed fragments with placeholders.
		$years     = $wpdb->get_col( "SELECT DISTINCT entry_year FROM {$tables['history']} ORDER BY entry_year DESC" );
		$users     = get_users( array( 'fields' => array( 'ID', 'display_name', 'user_email' ), 'orderby' => 'display_name' ) );
		$pages     = max( 1, (int) ceil( $total / $per_page ) );
		$base      = admin_url( 'admin.php?page=ceam-history' );

		echo '<form method="get"><input type="hidden" name="page" value="ceam-history">';
		echo '<label>' . esc_html__( 'Year', 'cosplay-event-attendees-manager' ) . ' <select name="ceam_history_year"><option value="0">' . esc_html__( 'All years', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( (array) $years as $year ) {
			echo '<option value="' . absint( $year ) . '"' . selected( $filter_year, (int) $year, false ) . '>' . absint( $year ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label>' . esc_html__( 'Account', 'cosplay-event-attendees-manager' ) . ' <select name="ceam_history_link"><option value="">' . esc_html__( 'All entries', 'cosplay-event-attendees-manager' ) . '</option><option value="matched"' . selected( $filter_link, 'matched', false ) . '>' . esc_html__( 'Matched to an account', 'cosplay-event-attendees-manager' ) . '</option><option value="text"' . selected( $filter_link, 'text', false ) . '>' . esc_html__( 'Text-only', 'cosplay-event-attendees-manager' ) . '</option></select></label> ';
		echo '<label>' . esc_html__( 'Search', 'cosplay-event-attendees-manager' ) . ' <input type="search" name="ceam_history_search" value="' . esc_attr( $search ) . '"></label> ';
		echo '<button class="button">' . esc_html__( 'Filter', 'cosplay-event-attendees-manager' ) . '</button></form>';

		echo '<p>' . esc_html( sprintf( __( '%d entries', 'cosplay-event-attendees-manager' ), $total ) ) . '</p>';

		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No history entries match.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Year', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Event', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Person', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Character', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Account', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Stored details', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Actions', 'cosplay-event-attendees-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $entry ) {
			$details = array();
			if ( '' !== trim( (string) $entry->email ) ) {
				$details[] = __( 'Email', 'cosplay-event-attendees-manager' ) . ': ' . $entry->email;
			}
			if ( '' !== trim( (string) $entry->phone ) ) {
				$details[] = __( 'Phone', 'cosplay-event-attendees-manager' ) . ': ' . $entry->phone;
			}
			if ( '' !== trim( (string) $entry->character_picture ) ) {
				$details[] = __( 'Picture', 'cosplay-event-attendees-manager' ) . ': <a href="' . esc_url( $entry->character_picture ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $entry->character_picture ) . '</a>';
			}
			if ( '' !== trim( (string) $entry->facebook ) ) {
				$details[] = __( 'Facebook', 'cosplay-event-attendees-manager' ) . ': ' . $entry->facebook;
			}
			if ( '' !== trim( (string) $entry->instagram ) ) {
				$details[] = __( 'Instagram', 'cosplay-event-attendees-manager' ) . ': ' . $entry->instagram;
			}
			if ( '' !== trim( (string) $entry->tiktok ) ) {
				$details[] = __( 'TikTok', 'cosplay-event-attendees-manager' ) . ': ' . $entry->tiktok;
			}
			if ( '' !== trim( (string) $entry->character_bio ) ) {
				$details[] = __( 'Bio', 'cosplay-event-attendees-manager' ) . ': ' . $entry->character_bio;
			}
			if ( '' !== trim( (string) $entry->registration_notes ) ) {
				$details[] = __( 'Notes', 'cosplay-event-attendees-manager' ) . ': ' . $entry->registration_notes;
			}
			$details_html = array();
			foreach ( $details as $detail ) {
				// The picture detail carries its own link markup;
				// everything else is plain stored text.
				$details_html[] = ( 0 === strpos( $detail, __( 'Picture', 'cosplay-event-attendees-manager' ) . ': <a ' ) ) ? $detail : esc_html( $detail );
			}

			echo '<tr>';
			echo '<td>' . absint( $entry->entry_year ) . '</td>';
			echo '<td>' . esc_html( $entry->event_title ? $entry->event_title : '-' ) . '</td>';
			echo '<td><strong>' . esc_html( $entry->person_name ) . '</strong></td>';
			echo '<td>' . esc_html( $entry->character_name ) . ( '' !== trim( (string) $entry->character_franchise ) ? '<br><span class="description">' . esc_html( $entry->character_franchise ) . '</span>' : '' ) . '</td>';
			echo '<td>' . ( (int) $entry->user_id > 0 ? esc_html( $entry->account_name ? $entry->account_name : sprintf( __( 'User %d', 'cosplay-event-attendees-manager' ), (int) $entry->user_id ) ) : '<em>' . esc_html__( 'Text only', 'cosplay-event-attendees-manager' ) . '</em>' ) . '</td>';
			echo '<td>' . ( $details_html ? implode( '<br>', $details_html ) : '-' ) . '</td>';
			echo '<td>';
			echo '<p style="margin:0 0 6px"><a class="button" href="' . esc_url( self::history_entry_edit_url( (int) $entry->id, array( 'ceam_history_year' => $filter_year, 'ceam_history_link' => $filter_link, 'ceam_history_page' => $paged ) ) ) . '">' . esc_html__( 'Edit', 'cosplay-event-attendees-manager' ) . '</a></p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ceam_history_assign"><input type="hidden" name="entry_id" value="' . absint( $entry->id ) . '">';
			wp_nonce_field( 'ceam_history_assign_' . (int) $entry->id );
			echo '<label class="screen-reader-text" for="ceam-history-user-' . absint( $entry->id ) . '">' . esc_html__( 'Assign to account', 'cosplay-event-attendees-manager' ) . '</label><select id="ceam-history-user-' . absint( $entry->id ) . '" name="user_id"><option value="0">' . esc_html__( '- Text only (no account) -', 'cosplay-event-attendees-manager' ) . '</option>';
			foreach ( (array) $users as $user ) {
				echo '<option value="' . absint( $user->ID ) . '"' . selected( (int) $entry->user_id, (int) $user->ID, false ) . '>' . esc_html( $user->display_name . ' (' . $user->user_email . ')' ) . '</option>';
			}
			echo '</select> <button class="button">' . esc_html__( 'Assign', 'cosplay-event-attendees-manager' ) . '</button></form>';
			if ( 0 === (int) $entry->user_id && '' !== trim( (string) $entry->email ) && is_email( trim( (string) $entry->email ) ) && ! email_exists( trim( (string) $entry->email ) ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:6px"><input type="hidden" name="action" value="ceam_history_create_account"><input type="hidden" name="entry_id" value="' . absint( $entry->id ) . '">';
				wp_nonce_field( 'ceam_history_create_account_' . (int) $entry->id );
				echo '<button class="button">' . esc_html__( 'Create account from email', 'cosplay-event-attendees-manager' ) . '</button></form>';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:6px"><input type="hidden" name="action" value="ceam_history_set_email"><input type="hidden" name="entry_id" value="' . absint( $entry->id ) . '">';
			wp_nonce_field( 'ceam_history_set_email_' . (int) $entry->id );
			echo '<label class="screen-reader-text" for="ceam-history-email-' . absint( $entry->id ) . '">' . esc_html__( 'Set email', 'cosplay-event-attendees-manager' ) . '</label><input id="ceam-history-email-' . absint( $entry->id ) . '" type="email" name="email" value="' . esc_attr( (string) $entry->email ) . '" placeholder="' . esc_attr__( 'Email address', 'cosplay-event-attendees-manager' ) . '" size="24"> <button class="button">' . esc_html__( 'Set email', 'cosplay-event-attendees-manager' ) . '</button></form>';
			if ( '' !== trim( (string) $entry->email ) ) {
				$clear_email_url = wp_nonce_url( admin_url( 'admin-post.php?action=ceam_history_clear_email&entry_id=' . absint( $entry->id ) ), 'ceam_history_clear_email_' . (int) $entry->id );
				echo '<p style="margin:6px 0 0"><a class="ceam-confirm-link" data-ceam-confirm-label="' . esc_attr__( 'Confirm clear email? The entry stays as a text-only archive entry.', 'cosplay-event-attendees-manager' ) . '" href="' . esc_url( $clear_email_url ) . '">' . esc_html__( 'Clear email', 'cosplay-event-attendees-manager' ) . '</a></p>';
			}
			$delete_url = wp_nonce_url( admin_url( 'admin-post.php?action=ceam_history_delete&entry_id=' . absint( $entry->id ) ), 'ceam_history_delete_' . (int) $entry->id );
			echo '<p style="margin:6px 0 0"><a class="ceam-confirm-link" data-ceam-confirm-label="' . esc_attr__( 'Confirm delete entry?', 'cosplay-event-attendees-manager' ) . '" href="' . esc_url( $delete_url ) . '">' . esc_html__( 'Delete entry', 'cosplay-event-attendees-manager' ) . '</a></p>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		if ( $pages > 1 ) {
			$filter_args = array();
			if ( $filter_year ) {
				$filter_args['ceam_history_year'] = $filter_year;
			}
			if ( '' !== $filter_link ) {
				$filter_args['ceam_history_link'] = $filter_link;
			}
			if ( '' !== $search ) {
				$filter_args['ceam_history_search'] = $search;
			}
			echo '<p class="ceam-history-pagination">';
			if ( $paged > 1 ) {
				echo '<a class="button" href="' . esc_url( add_query_arg( array_merge( $filter_args, array( 'ceam_history_page' => $paged - 1 ) ), $base ) ) . '">' . esc_html__( 'Previous page', 'cosplay-event-attendees-manager' ) . '</a> ';
			}
			echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'cosplay-event-attendees-manager' ), $paged, $pages ) );
			if ( $paged < $pages ) {
				echo ' <a class="button" href="' . esc_url( add_query_arg( array_merge( $filter_args, array( 'ceam_history_page' => $paged + 1 ) ), $base ) ) . '">' . esc_html__( 'Next page', 'cosplay-event-attendees-manager' ) . '</a>';
			}
			echo '</p>';
		}
		echo '<script>document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>';
		echo '</div>';
	}

	// ---------------------------------------------------------------
	// History Edit (0.87.0)
	// ---------------------------------------------------------------

	/**
	 * The only return context History Edit carries. A valid
	 * query ID stands alone. Otherwise the History entries
	 * year, account filter and page may travel. Search text
	 * deliberately does not, because it can be a name or an
	 * email address and no personal detail belongs in these
	 * addresses. No return address is ever accepted.
	 *
	 * @param array $source GET, POST or a caller-built array.
	 * @return array Whitelisted query arguments.
	 */
	private static function history_edit_context( $source ) {
		$value = function ( $key ) use ( $source ) {
			return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? trim( (string) $source[ $key ] ) : '';
		};
		$query = $value( 'ceam_history_query' );
		if ( self::history_csv_digits( $query ) && (int) $query > 0 ) {
			return array( 'ceam_history_query' => (int) $query );
		}
		$context = array();
		$year    = $value( 'ceam_history_year' );
		if ( self::history_csv_digits( $year ) && (int) $year > 0 && (int) $year <= 9999 ) {
			$context['ceam_history_year'] = (int) $year;
		}
		$link = $value( 'ceam_history_link' );
		if ( in_array( $link, array( 'matched', 'text' ), true ) ) {
			$context['ceam_history_link'] = $link;
		}
		$page = $value( 'ceam_history_page' );
		if ( self::history_csv_digits( $page ) && (int) $page > 1 && (int) $page <= 100000 ) {
			$context['ceam_history_page'] = (int) $page;
		}
		return $context;
	}

	/** Drop a query return where that query no longer exists. */
	private static function history_edit_checked_context( $context ) {
		if ( empty( $context['ceam_history_query'] ) ) {
			return $context;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$found  = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['history_queries']} WHERE id = %d", (int) $context['ceam_history_query'] ) );
		return $found ? $context : array();
	}

	/**
	 * Edit address for one entry, shared with history queries.
	 *
	 * @param int   $entry_id History entry ID.
	 * @param array $context  Return context, whitelisted here.
	 * @param string $message Fixed notice key, where one is needed.
	 * @return string Administrator address.
	 */
	public static function history_entry_edit_url( $entry_id, $context = array(), $message = '' ) {
		$args = array_merge( array( 'page' => 'ceam-history', 'ceam_history_edit' => (int) $entry_id ), self::history_edit_context( (array) $context ) );
		if ( in_array( $message, array( 'edit_invalid', 'edit_stale', 'edit_failed' ), true ) ) {
			$args['ceam_history_message'] = $message;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/** The whitelisted place Save or Cancel returns to. */
	private static function history_edit_return_url( $context, $message = '' ) {
		$context = self::history_edit_checked_context( self::history_edit_context( (array) $context ) );
		if ( ! empty( $context['ceam_history_query'] ) ) {
			$args = array( 'page' => 'ceam-history-queries', 'query_id' => (int) $context['ceam_history_query'] );
			if ( in_array( $message, array( 'history_updated', 'history_unchanged', 'history_missing', 'edit_sorted_sent', 'edit_sorted_off', 'edit_sorted_no_account', 'edit_sorted_mail_failed', 'edit_sorted_refused' ), true ) ) {
				$args['ceam_history_query_message'] = $message;
			}
			return add_query_arg( $args, admin_url( 'admin.php' ) );
		}
		$args = array_merge( array( 'page' => 'ceam-history' ), $context );
		if ( in_array( $message, array( 'edit_updated', 'edit_unchanged', 'edit_missing' ), true ) ) {
			$args['ceam_history_message'] = $message;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * A signed fingerprint of the entry an edit form showed:
	 * the editable fields, catalogue link and account. Contact
	 * details are not in it, because this form neither shows
	 * nor changes them. The site salt keeps the values from
	 * being guessed from the fingerprint.
	 *
	 * @param object $entry History entry row.
	 * @return string HMAC fingerprint.
	 */
	private static function history_edit_fingerprint( $entry ) {
		return hash_hmac( 'sha256', wp_json_encode( array(
			(int) $entry->id,
			(int) $entry->event_id,
			(int) $entry->entry_year,
			(int) $entry->user_id,
			(string) $entry->person_name,
			(int) $entry->character_id,
			(string) $entry->character_name,
			(string) $entry->character_franchise,
		) ), wp_salt() );
	}

	/**
	 * Whether an event may be chosen as a different history
	 * event. This is the history query finished-event rule:
	 * open, closed or archived, a real start date from 1900 to
	 * 2100, no unusable or backwards end date, and ended
	 * before today. Draft, planned, undated, current and
	 * future events are not offered.
	 *
	 * @param object|null $event Event row.
	 * @return bool
	 */
	private static function history_edit_event_is_ended( $event ) {
		if ( ! $event || ! in_array( (string) $event->status, array( 'open', 'closed', 'archived' ), true ) ) {
			return false;
		}
		$start = self::attendance_csv_date( $event->start_date );
		$end   = self::attendance_csv_date( $event->end_date );
		if ( '' === $start || false === $start || false === $end || ( '' !== $end && $end < $start ) ) {
			return false;
		}
		$year = (int) substr( $start, 0, 4 );
		return $year >= 1900 && $year <= 2100 && ( '' !== $end ? $end : $start ) < current_time( 'Y-m-d' );
	}

	/** Finished events for the picker, newest first. */
	private static function history_edit_ended_events() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( "SELECT id, title, status, start_date, end_date FROM {$tables['events']} WHERE status IN ('open','closed','archived') AND start_date IS NOT NULL AND start_date <> '0000-00-00' ORDER BY start_date DESC, title ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from CEAM_Database, no input.
		return array_values( array_filter( (array) $rows, array( __CLASS__, 'history_edit_event_is_ended' ) ) );
	}

	/** One event in words for the picker. */
	private static function history_edit_event_label( $event ) {
		$start = self::attendance_csv_date( $event->start_date );
		return ( is_string( $start ) && '' !== $start ? substr( $start, 0, 4 ) . ' - ' : '' ) . (string) $event->title;
	}

	/** The short per-administrator store for a refused form. */
	private static function history_edit_transient_key() {
		return 'ceam_history_edit_' . get_current_user_id();
	}

	/**
	 * Render History Edit for one existing entry. Only event,
	 * year, person, character and franchise are editable. The
	 * account is named as read-only context, as History
	 * entries names it, and no stored contact detail is shown.
	 *
	 * @return void
	 */
	private function render_history_edit() {
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$raw_id   = isset( $_GET['ceam_history_edit'] ) && is_scalar( $_GET['ceam_history_edit'] ) ? trim( (string) wp_unslash( $_GET['ceam_history_edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only administrator screen.
		$entry_id = self::history_csv_digits( $raw_id ) ? (int) $raw_id : 0;
		$context  = self::history_edit_checked_context( self::history_edit_context( wp_unslash( $_GET ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- whitelisted return context only.
		$entry    = $entry_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['history']} WHERE id = %d", $entry_id ) ) : null;
		echo '<p><a href="' . esc_url( self::history_edit_return_url( $context ) ) . '">' . esc_html( ! empty( $context['ceam_history_query'] ) ? __( 'Back to the history query', 'cosplay-event-attendees-manager' ) : __( 'Back to history entries', 'cosplay-event-attendees-manager' ) ) . '</a></p>';
		if ( ! $entry ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-HIST-039', __( 'That history entry could not be edited. It may be gone, or the event, year or text may not fit the history limits. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			return;
		}

		$message = isset( $_GET['ceam_history_message'] ) && is_scalar( $_GET['ceam_history_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_history_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- fixed notice key only.
		$values  = array(
			'event_id'            => (string) (int) $entry->event_id,
			'entry_year'          => (string) (int) $entry->entry_year,
			'person_name'         => (string) $entry->person_name,
			'character_name'      => (string) $entry->character_name,
			'character_franchise' => (string) $entry->character_franchise,
		);
		$errors      = array();
		$fingerprint = self::history_edit_fingerprint( $entry );
		$member_note = '';
		if ( in_array( $message, array( 'edit_invalid', 'edit_failed' ), true ) ) {
			$kept = get_transient( self::history_edit_transient_key() );
			if ( is_array( $kept ) && isset( $kept['entry_id'] ) && (int) $kept['entry_id'] === $entry_id ) {
				delete_transient( self::history_edit_transient_key() );
				foreach ( array_keys( $values ) as $key ) {
					if ( isset( $kept['values'][ $key ] ) && is_scalar( $kept['values'][ $key ] ) ) {
						$values[ $key ] = (string) $kept['values'][ $key ];
					}
				}
				$errors = isset( $kept['errors'] ) && is_array( $kept['errors'] ) ? array_filter( array_map( 'strval', $kept['errors'] ) ) : array();
				if ( isset( $kept['member_note'] ) && is_scalar( $kept['member_note'] ) ) {
					$member_note = (string) $kept['member_note'];
				}
				if ( ! empty( $kept['fingerprint'] ) && is_scalar( $kept['fingerprint'] ) ) {
					$fingerprint = (string) $kept['fingerprint'];
				}
			}
		}
		if ( 'edit_invalid' === $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-HIST-039', __( 'That history entry could not be edited. It may be gone, or the event, year or text may not fit the history limits. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
			if ( $errors ) {
				echo '<ul>';
				foreach ( $errors as $error ) {
					echo '<li>' . esc_html( $error ) . '</li>';
				}
				echo '</ul>';
			}
			echo '</div>';
		} elseif ( 'edit_stale' === $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-HIST-040', __( 'That history entry changed since the edit form was loaded, so nothing was changed. Check the current entry below and make the correction again if it is still needed.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		} elseif ( 'edit_failed' === $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-HIST-041', __( 'The history entry could not be saved and nothing was changed. Please try again, and check the error log if it happens again.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}

		$account  = (int) $entry->user_id > 0 ? get_userdata( (int) $entry->user_id ) : false;
		$combined = ! empty( $context['ceam_history_query'] ) ? CEAM_History_Queries::history_edit_combined_context( (int) $context['ceam_history_query'], $entry ) : false;
		echo '<p>' . esc_html__( 'Correct this one existing history entry. The account, stored email and other stored contact details are not changed here; use the controls on History entries for the account and email. This form adds no entry.', 'cosplay-event-attendees-manager' ) . '</p>';
		if ( $combined ) {
			echo '<p>' . esc_html__( 'Save history entry does not close the history query, log a decision or send email. Where this entry is still the right correction, Save, mark sorted and email saves the entry, closes the query as Sorted, logs that combined decision and then sends the member the history query outcome email. The optional note below is included in that email and the log.', 'cosplay-event-attendees-manager' ) . '</p>';
		} elseif ( ! empty( $context['ceam_history_query'] ) ) {
			echo '<p>' . esc_html__( 'Saving here does not close the history query, log a decision or send email. A combined Save, mark sorted and email button is offered only for an entry currently linked to the member on an open query. A possible text-only match is not linked yet, so link it first with the query decision, or use another existing decision. Return to the query afterwards and use its decision controls, such as Mark sorted, where it is still open.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		echo '<table class="form-table"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'History entry', 'cosplay-event-attendees-manager' ) . '</th><td>' . esc_html( (string) $entry_id ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Account', 'cosplay-event-attendees-manager' ) . '</th><td>' . esc_html( (int) $entry->user_id > 0 ? ( $account ? $account->display_name : sprintf( /* translators: %d: WordPress user ID. */ __( 'User %d', 'cosplay-event-attendees-manager' ), (int) $entry->user_id ) ) : __( 'Text only', 'cosplay-event-attendees-manager' ) ) . '</td></tr>';
		echo '</tbody></table>';

		$events = array();
		foreach ( self::history_edit_ended_events() as $event ) {
			$events[ (int) $event->id ] = self::history_edit_event_label( $event );
		}
		$current_id = (int) $entry->event_id;
		if ( ! isset( $events[ $current_id ] ) ) {
			$current = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, status, start_date, end_date FROM {$tables['events']} WHERE id = %d", $current_id ) );
			$events  = array( $current_id => ( $current ? self::history_edit_event_label( $current ) : __( 'Event gone', 'cosplay-event-attendees-manager' ) ) . ' ' . __( '(current entry event)', 'cosplay-event-attendees-manager' ) ) + $events;
		}
		$chosen_id = self::history_csv_digits( trim( $values['event_id'] ) ) ? (int) $values['event_id'] : 0;
		if ( $chosen_id && ! isset( $events[ $chosen_id ] ) ) {
			$chosen = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, status, start_date, end_date FROM {$tables['events']} WHERE id = %d", $chosen_id ) );
			$events = array( $chosen_id => ( $chosen ? self::history_edit_event_label( $chosen ) : __( 'Event gone', 'cosplay-event-attendees-manager' ) ) . ' ' . __( '(not available for a different history event)', 'cosplay-event-attendees-manager' ) ) + $events;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ceam_history_edit"><input type="hidden" name="entry_id" value="' . esc_attr( $entry_id ) . '"><input type="hidden" name="ceam_history_fingerprint" value="' . esc_attr( $fingerprint ) . '">';
		foreach ( $context as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		wp_nonce_field( 'ceam_history_edit_' . $entry_id );
		if ( $combined ) {
			echo '<input type="hidden" name="ceam_history_query_fingerprint" value="' . esc_attr( $combined['fingerprint'] ) . '">';
		}
		echo '<table class="form-table"><tbody>';
		echo '<tr><th scope="row"><label for="ceam-history-edit-event">' . esc_html__( 'Event', 'cosplay-event-attendees-manager' ) . '</label></th><td><select id="ceam-history-edit-event" name="ceam_history_event_id" required>';
		foreach ( $events as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $chosen_id, (int) $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Finished events only, plus the event already stored on this entry where it has gone or no longer fits that rule. Keeping the stored event is allowed.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="ceam-history-edit-year">' . esc_html__( 'Entry year', 'cosplay-event-attendees-manager' ) . '</label></th><td><input id="ceam-history-edit-year" name="ceam_history_entry_year" type="number" min="1900" max="2100" step="1" required value="' . esc_attr( $values['entry_year'] ) . '"><p class="description">' . esc_html__( '1900 to 2100. This is the year stored on the entry and is not changed for you when the event changes, so check both.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="ceam-history-edit-person">' . esc_html__( 'Person name', 'cosplay-event-attendees-manager' ) . '</label></th><td><input id="ceam-history-edit-person" name="ceam_history_person_name" type="text" class="regular-text" maxlength="200" required value="' . esc_attr( $values['person_name'] ) . '"><p class="description">' . esc_html__( 'Required, at most 200 characters.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="ceam-history-edit-character">' . esc_html__( 'Character name', 'cosplay-event-attendees-manager' ) . '</label></th><td><input id="ceam-history-edit-character" name="ceam_history_character_name" type="text" class="regular-text" maxlength="200" value="' . esc_attr( $values['character_name'] ) . '"><p class="description">' . esc_html__( 'May be blank where no character was recorded. At most 200 characters. A changed name is linked to the catalogue only where exactly one catalogue character has that name.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="ceam-history-edit-franchise">' . esc_html__( 'Character franchise', 'cosplay-event-attendees-manager' ) . '</label></th><td><input id="ceam-history-edit-franchise" name="ceam_history_character_franchise" type="text" class="regular-text" maxlength="200" value="' . esc_attr( $values['character_franchise'] ) . '"><p class="description">' . esc_html__( 'May be blank. At most 200 characters. What is typed here is kept, and blank stays blank even where a catalogue character has a franchise.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		if ( $combined ) {
			echo '<tr><th scope="row"><label for="ceam-history-edit-member-note">' . esc_html__( 'Note to the member (optional)', 'cosplay-event-attendees-manager' ) . '</label></th><td><textarea id="ceam-history-edit-member-note" name="ceam_history_member_note" rows="3" class="large-text" maxlength="1000">' . esc_textarea( $member_note ) . '</textarea><p class="description">' . esc_html__( 'Included in the outcome email and the query log only where Save, mark sorted and email is used. Up to 1000 characters. There is no internal note here.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><button type="submit" class="button button-primary" name="ceam_history_edit_action" value="save">' . esc_html__( 'Save history entry', 'cosplay-event-attendees-manager' ) . '</button>';
		if ( $combined ) {
			echo ' <button type="submit" class="button" name="ceam_history_edit_action" value="save_sorted">' . esc_html__( 'Save, mark sorted and email', 'cosplay-event-attendees-manager' ) . '</button>';
		}
		echo ' <a class="button" href="' . esc_url( self::history_edit_return_url( $context ) ) . '">' . esc_html__( 'Cancel', 'cosplay-event-attendees-manager' ) . '</a></p></form>';
	}

	/**
	 * Apply one History Edit. The caller has already checked
	 * POST, manage_options, the per-entry nonce and database
	 * readiness. The exact entry is re-read under lock and its
	 * signed fingerprint must still match, so a correction
	 * made from a stale form changes nothing.
	 *
	 * Limits are the all-history CSV limits and overlong text
	 * is refused, never cut down. The stored event may always
	 * be kept, even where it has gone. A different event must
	 * exist and pass the finished-event rule. No duplicate
	 * check is made: an administrator may be correcting one of
	 * a genuine pair of characters at one event.
	 *
	 * A blank character always clears the catalogue link, so
	 * member history cannot fall back to a catalogue name. An
	 * unchanged character keeps its link. A changed character
	 * relinks only where exactly one catalogue character,
	 * active or archived, has the same normalised name, and
	 * otherwise has no link. The typed franchise always wins.
	 * Only the editable fields, that link and updated_at can
	 * change, and updated_at only where something really did.
	 *
	 * @param int    $entry_id           History entry ID.
	 * @param array  $input              Raw scalar field values.
	 * @param string $fingerprint        Signed form fingerprint.
	 * @param bool   $manage_transaction Start, commit and roll
	 *                                   back here. The combined
	 *                                   history query action
	 *                                   passes false because it
	 *                                   owns one transaction for
	 *                                   the entry and the query.
	 * @return array Status and validation errors.
	 */
	public static function apply_history_entry_edit( $entry_id, $input, $fingerprint, $manage_transaction = true ) {
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$entry_id = (int) $entry_id;
		if ( $entry_id <= 0 || ( $manage_transaction && false === $wpdb->query( 'START TRANSACTION' ) ) ) {
			return array( 'status' => $entry_id > 0 ? 'failed' : 'missing', 'errors' => array() );
		}
		$finish = function ( $status, $errors = array(), $commit = false ) use ( $wpdb, $manage_transaction ) {
			if ( ! $manage_transaction ) {
				return array( 'status' => $status, 'errors' => $errors );
			}
			if ( $commit ) {
				if ( false === $wpdb->query( 'COMMIT' ) ) {
					$wpdb->query( 'ROLLBACK' );
					return array( 'status' => 'failed', 'errors' => array() );
				}
			} else {
				$wpdb->query( 'ROLLBACK' );
			}
			return array( 'status' => $status, 'errors' => $errors );
		};
		$entry = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['history']} WHERE id = %d FOR UPDATE", $entry_id ) );
		if ( ! $entry ) {
			return $finish( 'missing' );
		}
		if ( ! is_string( $fingerprint ) || ! hash_equals( self::history_edit_fingerprint( $entry ), $fingerprint ) ) {
			return $finish( 'stale' );
		}

		$raw = array();
		foreach ( array( 'event_id', 'entry_year', 'person_name', 'character_name', 'character_franchise' ) as $key ) {
			$raw[ $key ] = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
		}
		$errors = array();
		$event_id = self::history_csv_digits( $raw['event_id'] ) ? (int) $raw['event_id'] : 0;
		if ( $event_id <= 0 ) {
			$errors[] = __( 'Choose the event for this history entry.', 'cosplay-event-attendees-manager' );
		} elseif ( $event_id !== (int) $entry->event_id ) {
			$event = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, status, start_date, end_date FROM {$tables['events']} WHERE id = %d FOR UPDATE", $event_id ) );
			if ( ! self::history_edit_event_is_ended( $event ) ) {
				$errors[] = __( 'A different event must be a finished event that still exists. The event already stored on this entry may be kept.', 'cosplay-event-attendees-manager' );
			}
		}
		$year = self::history_csv_digits( $raw['entry_year'] ) ? (int) $raw['entry_year'] : 0;
		if ( $year < 1900 || $year > 2100 ) {
			$errors[] = __( 'The entry year must be a whole number from 1900 to 2100.', 'cosplay-event-attendees-manager' );
		}
		$text = array();
		$labels = array(
			'person_name'         => __( 'Person name', 'cosplay-event-attendees-manager' ),
			'character_name'      => __( 'Character name', 'cosplay-event-attendees-manager' ),
			'character_franchise' => __( 'Character franchise', 'cosplay-event-attendees-manager' ),
		);
		foreach ( $labels as $key => $label ) {
			if ( self::history_csv_length( $raw[ $key ] ) > 200 ) {
				$errors[] = sprintf( /* translators: %s: history field label. */ __( '%s must be at most 200 characters. It has not been cut down.', 'cosplay-event-attendees-manager' ), $label );
			}
			$text[ $key ] = sanitize_text_field( $raw[ $key ] );
		}
		if ( '' === $text['person_name'] ) {
			$errors[] = __( 'The person name is required.', 'cosplay-event-attendees-manager' );
		}
		if ( $errors ) {
			return $finish( 'invalid', $errors );
		}

		if ( '' === $text['character_name'] ) {
			$character_id = 0;
		} elseif ( $text['character_name'] === (string) $entry->character_name ) {
			$character_id = (int) $entry->character_id;
		} else {
			$character_id = 0;
			$wanted       = self::normalise_name( $text['character_name'] );
			if ( '' !== $wanted ) {
				$matches = array();
				foreach ( (array) $wpdb->get_results( "SELECT id, character_name FROM {$tables['characters']}" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from CEAM_Database, no input.
					if ( self::normalise_name( $row->character_name ) === $wanted ) {
						$matches[] = (int) $row->id;
					}
				}
				$character_id = 1 === count( $matches ) ? $matches[0] : 0;
			}
		}
		$data = array(
			'event_id'            => $event_id,
			'entry_year'          => $year,
			'person_name'         => $text['person_name'],
			'character_id'        => $character_id,
			'character_name'      => $text['character_name'],
			'character_franchise' => $text['character_franchise'],
		);
		$changed = false;
		foreach ( $data as $key => $value ) {
			if ( ( is_int( $value ) ? (int) $entry->$key : (string) $entry->$key ) !== $value ) {
				$changed = true;
				break;
			}
		}
		if ( ! $changed ) {
			return $finish( 'unchanged' );
		}
		$data['updated_at'] = current_time( 'mysql' );
		$updated = $wpdb->update( $tables['history'], $data, array( 'id' => $entry_id ), array( '%d', '%d', '%s', '%d', '%s', '%s', '%s' ), array( '%d' ) );
		if ( 1 !== $updated ) {
			return $finish( 'failed' );
		}
		return $finish( 'updated', array(), true );
	}

	/**
	 * Save History Edit (0.87.0). POST only, administrator,
	 * per-entry nonce and ready database. Ordinary Save closes
	 * no query, logs no decision and sends no email. The
	 * combined button delegates to CEAM_History_Queries, which
	 * owns the query transaction, decision log and outcome
	 * email, while this class owns the entry edit rules.
	 *
	 * @return void
	 */
	public function handle_history_edit() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-HIST-039', __( 'That history entry could not be edited. It may be gone, or the event, year or text may not fit the history limits. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$raw_id   = isset( $_POST['entry_id'] ) && is_scalar( $_POST['entry_id'] ) ? trim( (string) wp_unslash( $_POST['entry_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only to name the per-entry nonce checked next.
		$entry_id = self::history_csv_digits( $raw_id ) ? (int) $raw_id : 0;
		$this->access( 'ceam_history_edit_' . $entry_id );
		$context = self::history_edit_checked_context( self::history_edit_context( wp_unslash( $_POST ) ) );
		$fields  = array(
			'event_id'            => 'ceam_history_event_id',
			'entry_year'          => 'ceam_history_entry_year',
			'person_name'         => 'ceam_history_person_name',
			'character_name'      => 'ceam_history_character_name',
			'character_franchise' => 'ceam_history_character_franchise',
		);
		$input = array();
		foreach ( $fields as $key => $field ) {
			$input[ $key ] = isset( $_POST[ $field ] ) && is_scalar( $_POST[ $field ] ) ? (string) wp_unslash( $_POST[ $field ] ) : '';
		}
		$fingerprint = isset( $_POST['ceam_history_fingerprint'] ) && is_scalar( $_POST['ceam_history_fingerprint'] ) ? (string) wp_unslash( $_POST['ceam_history_fingerprint'] ) : '';
		$edit_action = isset( $_POST['ceam_history_edit_action'] ) && is_scalar( $_POST['ceam_history_edit_action'] ) ? sanitize_key( wp_unslash( $_POST['ceam_history_edit_action'] ) ) : 'save'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- permission and nonce were checked by access() above.
		if ( ! in_array( $edit_action, array( 'save', 'save_sorted' ), true ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-HIST-039', __( 'That history entry could not be edited. It may be gone, or the event, year or text may not fit the history limits. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( 'save_sorted' === $edit_action ) {
			$member_note = isset( $_POST['ceam_history_member_note'] ) && is_scalar( $_POST['ceam_history_member_note'] ) ? (string) wp_unslash( $_POST['ceam_history_member_note'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- permission and nonce were checked by access() above.
			if ( empty( $context['ceam_history_query'] ) ) {
				set_transient( self::history_edit_transient_key(), array(
					'entry_id'    => $entry_id,
					'values'      => $input,
					'errors'      => array( __( 'Save, mark sorted and email is only available from an open history query for a linked entry.', 'cosplay-event-attendees-manager' ) ),
					'fingerprint' => $fingerprint,
					'member_note' => $member_note,
				), 5 * MINUTE_IN_SECONDS );
				wp_safe_redirect( self::history_entry_edit_url( $entry_id, $context, 'edit_invalid' ) );
				exit;
			}
			$query_fingerprint = isset( $_POST['ceam_history_query_fingerprint'] ) && is_scalar( $_POST['ceam_history_query_fingerprint'] ) ? (string) wp_unslash( $_POST['ceam_history_query_fingerprint'] ) : '';
			$combined          = CEAM_History_Queries::save_history_edit_and_mark_sorted( $entry_id, (int) $context['ceam_history_query'], $input, $fingerprint, $query_fingerprint, $member_note );
			if ( 'saved' === $combined['status'] ) {
				$mail_messages = array(
					'sent'       => 'edit_sorted_sent',
					'off'        => 'edit_sorted_off',
					'no_account' => 'edit_sorted_no_account',
					'failed'     => 'edit_sorted_mail_failed',
				);
				$mail          = isset( $combined['mail'] ) && isset( $mail_messages[ $combined['mail'] ] ) ? $combined['mail'] : 'failed';
				wp_safe_redirect( self::history_edit_return_url( $context, $mail_messages[ $mail ] ) );
				exit;
			}
			if ( 'stale_entry' === $combined['status'] ) {
				wp_safe_redirect( self::history_entry_edit_url( $entry_id, $context, 'edit_stale' ) );
				exit;
			}
			if ( in_array( $combined['status'], array( 'stale_query', 'not_linked', 'invalid_query' ), true ) ) {
				wp_safe_redirect( self::history_edit_return_url( $context, 'edit_sorted_refused' ) );
				exit;
			}
			if ( 'missing' === $combined['status'] ) {
				wp_safe_redirect( self::history_edit_return_url( $context, 'history_missing' ) );
				exit;
			}
			set_transient( self::history_edit_transient_key(), array(
				'entry_id'    => $entry_id,
				'values'      => $input,
				'errors'      => isset( $combined['errors'] ) ? $combined['errors'] : array(),
				'fingerprint' => $fingerprint,
				'member_note' => $member_note,
			), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( self::history_entry_edit_url( $entry_id, $context, 'failed' === $combined['status'] ? 'edit_failed' : 'edit_invalid' ) );
			exit;
		}
		$result = self::apply_history_entry_edit( $entry_id, $input, $fingerprint );
		$query       = ! empty( $context['ceam_history_query'] );
		if ( 'updated' === $result['status'] || 'unchanged' === $result['status'] || 'missing' === $result['status'] ) {
			$messages = $query
				? array( 'updated' => 'history_updated', 'unchanged' => 'history_unchanged', 'missing' => 'history_missing' )
				: array( 'updated' => 'edit_updated', 'unchanged' => 'edit_unchanged', 'missing' => 'edit_missing' );
			wp_safe_redirect( self::history_edit_return_url( $context, $messages[ $result['status'] ] ) );
			exit;
		}
		if ( 'stale' === $result['status'] ) {
			wp_safe_redirect( self::history_entry_edit_url( $entry_id, $context, 'edit_stale' ) );
			exit;
		}
		set_transient( self::history_edit_transient_key(), array(
			'entry_id'    => $entry_id,
			'values'      => $input,
			'errors'      => $result['errors'],
			'fingerprint' => $fingerprint,
		), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::history_entry_edit_url( $entry_id, $context, 'failed' === $result['status'] ? 'edit_failed' : 'edit_invalid' ) );
		exit;
	}

	/**
	 * Assign, reassign or unassign one history entry (0.28.0).
	 *
	 * @return void
	 */
	public function handle_history_assign() {
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$this->access( 'ceam_history_assign_' . $entry_id );
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		if ( $user_id > 0 && ! get_userdata( $user_id ) ) {
			// Assigning to an account that no longer exists
			// unassigns instead of pointing at a ghost.
			$user_id = 0;
		}
		$wpdb->update( $tables['history'], array( 'user_id' => $user_id, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $entry_id ), array( '%d', '%s' ), array( '%d' ) );
		wp_safe_redirect( add_query_arg( 'ceam_history_message', $user_id ? 'assigned' : 'unassigned', admin_url( 'admin.php?page=ceam-history' ) ) );
		exit;
	}

	/**
	 * Create a member account for a text-only history entry
	 * (0.28.0, Simon's Q3).
	 *
	 * The account is created silently: wp_insert_user() sends
	 * no mail itself and no notification is sent from here -
	 * the member sets their own password with the Forgot
	 * password link, exactly as the plan describes. The role
	 * is the site's default role for a new user. Every
	 * text-only entry carrying the same email is assigned to
	 * the new account, mirroring the import's email identity
	 * rule - a returning person picks up all their past
	 * entries at once.
	 *
	 * @return void
	 */
	public function handle_history_create_account() {
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$this->access( 'ceam_history_create_account_' . $entry_id );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$base   = admin_url( 'admin.php?page=ceam-history' );
		$entry  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['history']} WHERE id = %d", $entry_id ) );
		$email  = $entry ? sanitize_email( (string) $entry->email ) : '';
		if ( ! $entry || '' === $email || ! is_email( $email ) ) {
			wp_safe_redirect( add_query_arg( 'ceam_history_message', 'no_email', $base ) );
			exit;
		}
		if ( email_exists( $email ) ) {
			wp_safe_redirect( add_query_arg( 'ceam_history_message', 'exists', $base ) );
			exit;
		}
		$username_base = sanitize_user( strstr( $email, '@', true ), true );
		if ( '' === $username_base ) {
			$username_base = 'member';
		}
		$username = $username_base;
		$suffix   = 2;
		while ( username_exists( $username ) ) {
			$username = $username_base . $suffix;
			$suffix++;
		}
		$user_id = wp_insert_user( array(
			'user_login'   => $username,
			'user_email'   => $email,
			'user_pass'    => wp_generate_password( 24, true, true ),
			'display_name' => '' !== trim( (string) $entry->person_name ) ? $entry->person_name : $username,
			'role'         => get_option( 'default_role' ),
		) );
		if ( is_wp_error( $user_id ) ) {
			wp_safe_redirect( add_query_arg( 'ceam_history_message', 'create_failed', $base ) );
			exit;
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$tables['history']} SET user_id = %d, updated_at = %s WHERE user_id = 0 AND LOWER(TRIM(email)) = LOWER(TRIM(%s))", (int) $user_id, current_time( 'mysql' ), $email ) );
		wp_safe_redirect( add_query_arg( 'ceam_history_message', 'created', $base ) );
		exit;
	}

	/**
	 * Delete one individual history entry (0.28.0, Simon's
	 * Q4) - the deliberate exception to the rule that the
	 * event delete and reset tools never touch imported
	 * history: here the admin deletes one named entry, on
	 * purpose, from this screen only.
	 *
	 * @return void
	 */
	public function handle_history_delete() {
		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;
		$this->access( 'ceam_history_delete_' . $entry_id );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$wpdb->delete( $tables['history'], array( 'id' => $entry_id ), array( '%d' ) );
		wp_safe_redirect( add_query_arg( 'ceam_history_message', 'deleted', admin_url( 'admin.php?page=ceam-history' ) ) );
		exit;
	}

	/**
	 * Clear one history entry's stored email address (0.29.2).
	 *
	 * member_history() also matches text-only entries to a
	 * member by the stored email, so an imported entry that
	 * carries a shared or wrong email (for example the site's
	 * own contact address) shows up in that member's history
	 * even after it is unassigned. Clearing the email is the
	 * only change: the entry stays in the archive with its
	 * name, year, character and assignment state untouched,
	 * and no member's history picks it up by email any more.
	 *
	 * @return void
	 */
	public function handle_history_clear_email() {
		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;
		$this->access( 'ceam_history_clear_email_' . $entry_id );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$wpdb->update( $tables['history'], array( 'email' => '', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $entry_id ), array( '%s', '%s' ), array( '%d' ) );
		wp_safe_redirect( add_query_arg( 'ceam_history_message', 'email_cleared', admin_url( 'admin.php?page=ceam-history' ) ) );
		exit;
	}

	/**
	 * Set one history entry's stored email address (0.31.0).
	 *
	 * The counterpart to Clear email: the import leaves some
	 * entries text-only with no email at all, and until now no
	 * screen could add one. An address is needed before such a
	 * person can be matched to an account, given an account, or
	 * sent the past-participant invitation. Only the email
	 * column changes - name, year, character and assignment
	 * state are untouched - and an invalid address changes
	 * nothing. To remove an address, use Clear email instead.
	 *
	 * @return void
	 */
	public function handle_history_set_email() {
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$this->access( 'ceam_history_set_email_' . $entry_id );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$email  = isset( $_POST['email'] ) ? sanitize_email( trim( (string) wp_unslash( $_POST['email'] ) ) ) : '';
		if ( '' === $email || ! is_email( $email ) ) {
			wp_safe_redirect( add_query_arg( 'ceam_history_message', 'email_invalid', admin_url( 'admin.php?page=ceam-history' ) ) );
			exit;
		}
		$wpdb->update( $tables['history'], array( 'email' => $email, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $entry_id ), array( '%s', '%s' ), array( '%d' ) );
		wp_safe_redirect( add_query_arg( 'ceam_history_message', 'email_set', admin_url( 'admin.php?page=ceam-history' ) ) );
		exit;
	}

	/**
	 * Render the Previous events screen: every archived event,
	 * imported and auto-archived alike, with the record Simon
	 * asked for - name, type, location, date and notes (the
	 * event description) - plus how much participation each one
	 * holds.
	 *
	 * @return void
	 */
	public function render_previous_events() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready, so previous events are unavailable.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php else : ?>
				<p><?php esc_html_e( 'Every archived event: the historical events created by the import, and events that have rolled into the archive automatically the day after they ended. An archived event is frozen while "Freeze archived events" is on in Settings - un-archive an event on the Events screen to change it.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php
				global $wpdb;
				$tables = CEAM_Database::get_table_names();
				$events = $wpdb->get_results( "SELECT * FROM {$tables['events']} WHERE status = 'archived' ORDER BY start_date DESC, id DESC" );
				$registration_counts = array();
				foreach ( $wpdb->get_results( "SELECT event_id, COUNT(*) AS total FROM {$tables['registrations']} WHERE status = 'confirmed' GROUP BY event_id" ) as $count_row ) {
					$registration_counts[ (int) $count_row->event_id ] = (int) $count_row->total;
				}
				$history_counts = array();
				foreach ( $wpdb->get_results( "SELECT event_id, COUNT(*) AS total FROM {$tables['history']} GROUP BY event_id" ) as $count_row ) {
					$history_counts[ (int) $count_row->event_id ] = (int) $count_row->total;
				}
				?>
				<?php if ( empty( $events ) ) : ?>
					<p><?php esc_html_e( 'No events have been archived yet. Events appear here once they are archived - by the historical import, by the automatic archive the day after an event ends, or by setting an event\'s status to Archived on the Events screen.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Type', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Location', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Dates', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Notes', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Participation', 'cosplay-event-attendees-manager' ); ?></th><th></th></tr></thead>
						<tbody>
							<?php foreach ( $events as $event ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $event->title ); ?></strong></td>
									<td><?php echo esc_html( '' !== trim( (string) $event->event_type ) ? $event->event_type : '-' ); ?></td>
									<td><?php echo esc_html( '' !== trim( (string) $event->location ) ? $event->location : '-' ); ?></td>
									<td><?php echo esc_html( $this->format_display_date( $event->start_date ) ); ?><?php if ( $event->end_date && $event->end_date !== $event->start_date ) : ?> – <?php echo esc_html( $this->format_display_date( $event->end_date ) ); ?><?php endif; ?></td>
									<td><?php echo esc_html( '' !== trim( (string) $event->description ) ? wp_trim_words( wp_strip_all_tags( $event->description ), 30, '…' ) : '-' ); ?></td>
									<td>
										<?php
										$parts = array();
										if ( ! empty( $registration_counts[ (int) $event->id ] ) ) {
											// translators: %d: number of confirmed registrations.
											$parts[] = sprintf( _n( '%d confirmed registration', '%d confirmed registrations', $registration_counts[ (int) $event->id ], 'cosplay-event-attendees-manager' ), $registration_counts[ (int) $event->id ] );
										}
										if ( ! empty( $history_counts[ (int) $event->id ] ) ) {
											// translators: %d: number of imported historical entries.
											$parts[] = sprintf( _n( '%d imported entry', '%d imported entries', $history_counts[ (int) $event->id ], 'cosplay-event-attendees-manager' ), $history_counts[ (int) $event->id ] );
										}
										echo esc_html( $parts ? implode( ' · ', $parts ) : '-' );
										?>
									</td>
									<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-reports&ceam_event=' . absint( $event->id ) ) ); ?>"><?php esc_html_e( 'View report', 'cosplay-event-attendees-manager' ); ?></a></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// ---------------------------------------------------------------
	// Historical import
	// ---------------------------------------------------------------

	/**
	 * The MERGED-format column titles, exactly as the workbook
	 * has them (the live header, checked 2026-12-07).
	 *
	 * @return array
	 */
	private static function import_headers() {
		return array( 'Your Name', 'Character Name', 'Franchise / Universe', 'Years', 'Character Picture', 'Character Bio', 'Email Address', 'Phone Number', 'Facebook Account', 'Instagram Account', 'Tik Tok Account', 'Registration Notes' );
	}

	/**
	 * Render the Historical import screen.
	 *
	 * @return void
	 */
	public function render_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$message = isset( $_GET['ceam_history_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_history_message'] ) ) : '';
		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Historical import', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( 'imported' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Historical import completed. Review the import report below.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'bad_file' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-005', __( 'The CSV file could not be read, or its headers do not match the expected format. No records were imported.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'file_too_large' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-006', __( 'The CSV file is larger than the 5 MB import limit. No records were imported.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'csv_dry_run' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'History CSV dry run complete. Nothing was changed - review the report under Update history from an edited CSV below.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'csv_applied' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'History CSV applied. Review the report under Update history from an edited CSV below.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'csv_blocked' === $message ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The history CSV was not applied, because it has error rows. Nothing was changed - the report below lists them.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'csv_failed' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-021', __( 'The history CSV could not be applied and nothing was changed. Please check the error log and try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'csv_bad_file' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-016', __( 'The history CSV could not be read, or its headers are not the exported history columns. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'csv_too_many_rows' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-017', __( 'The history CSV has more than 10,000 rows, so it was refused whole rather than read in part. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'csv_confirm_missing' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-020', __( 'The history CSV was not applied, because the confirmation box was not ticked. Run the dry run, review its report, then tick the box and apply.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'attendance_dry_run' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Attendance CSV dry run complete. Nothing was changed - review the report under Simple historical attendance CSV below.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'attendance_applied' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Attendance CSV applied. Review the report under Simple historical attendance CSV below.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'attendance_blocked' === $message ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The attendance CSV was not applied, because it has error rows. Nothing was changed - the report below lists them.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'attendance_failed' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-030', __( 'The attendance CSV could not be applied and nothing was changed. Please check the error log and try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'attendance_bad_file' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-024', __( 'The attendance CSV could not be read, or its headers are not user_id, person_name, event_id and character_name. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'attendance_too_many_rows' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-025', __( 'The attendance CSV has more than 10,000 rows, so it was refused whole rather than read in part. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'attendance_confirm_missing' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-HIST-029', __( 'The attendance CSV was not applied, because the confirmation box was not ticked. Run the dry run, review its report, then tick the box and apply.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>
			<?php $report = get_option( self::REPORT_OPTION ); if ( $report ) : ?>
				<div class="notice notice-info"><p><?php echo nl2br( esc_html( $report ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Import past participation from a CSV in the MERGED format of the CA - MASTER REGISTRATIONS workbook - one row per person and character, with the years they took part in the Years column. Each row becomes one archive entry per year for 2024, 2025 and 2026, attached to that year\'s historical event (created as an archived event the first time it is needed).', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'People are matched to member accounts by email address; anyone without an account becomes a text-only archive entry. Characters are matched to the catalogue, and a character that is not there yet is created as an archived catalogue entry. Contact details (email, phone, social handles) are stored on the archive entry for administrators only - they are never shown to members or the public. Importing never sends any email.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'A row with no Years value, or with no year in 2024–2026, is skipped and listed in the import report - nothing is imported for it. A year that cannot be used (a typo, or a year outside 2024–2026) on a row that also has usable years is flagged in the report, and the usable years are imported. Running the import again with the same file updates the existing entries instead of duplicating them.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php if ( CEAM_DB_VERSION === get_option( 'ceam_db_version' ) ) : ?>
				<?php
				global $wpdb;
				$tables = CEAM_Database::get_table_names();
				$entry_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['history']}" );
				?>
				<p><?php
				// translators: %d: number of imported historical entries currently stored.
				echo esc_html( sprintf( _n( 'The archive currently holds %d imported entry.', 'The archive currently holds %d imported entries.', $entry_count, 'cosplay-event-attendees-manager' ), $entry_count ) );
				?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-previous-events' ) ); ?>"><?php esc_html_e( 'View previous events', 'cosplay-event-attendees-manager' ); ?></a></p>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Sample file', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Download a sample CSV with the expected headers and one example row, so a file can be prepared to match. Social handles can be plain names or links.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_history_sample"><?php wp_nonce_field( 'ceam_history_sample' ); ?>
				<?php submit_button( __( 'Download sample CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>
			<hr>
			<h2><?php esc_html_e( 'Import a MERGED-format CSV', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'CSV headers:', 'cosplay-event-attendees-manager' ); ?> <code><?php echo esc_html( implode( ', ', self::import_headers() ) ); ?></code></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_history_import"><?php wp_nonce_field( 'ceam_history_import' ); ?>
				<input type="file" name="ceam_history_csv" accept=".csv,text/csv" required>
				<?php submit_button( __( 'Import CSV', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
			</form>
			<hr>
			<h2><?php esc_html_e( 'Simple historical attendance CSV', 'cosplay-event-attendees-manager' ); ?></h2>
			<?php $attendance_report = get_option( self::ATTENDANCE_REPORT_OPTION ); if ( $attendance_report ) : ?>
				<div class="notice notice-info"><p><?php echo nl2br( esc_html( $attendance_report ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'The lean way to add who was at a past event: one row per person and event, four columns only, and it only ever adds entries that are not already recorded. Nothing is overwritten or deleted, and no event, account or catalogue character is created and no email is sent. The year comes from the event itself, so there is no year column to get wrong.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'CSV headers:', 'cosplay-event-attendees-manager' ); ?> <code>user_id, person_name, event_id, character_name</code> <?php esc_html_e( '(their order may change, but nothing may be missing, renamed, duplicated or extra). user_id is optional: blank or 0 for a text-only entry, or the ID of a WordPress account that already exists, any role, copied from an exported history row for the same person. With an account, a blank person_name is filled from the account display name, and a person_name you type is kept as typed, so a name as it was at the time survives. The account email and contact details are never copied onto the entry: the link is enough. Without an account, person_name is required.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'event_id is required, from the ID column on the Events screen, and the event must already exist, have a start date and have ended: undated and planned-month events, and events still running or in the future, are refused. An archived event is the normal case; a past event that is not archived is accepted with a warning and its status is left alone. character_name is optional text. It is linked to the catalogue, with its franchise, only when exactly one catalogue character, active or archived, has that name ignoring letter case and punctuation; no match, or more than one, stays text only.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'Duplicates are skipped, in the archive and inside the file, and listed in the report: the same account at the same event, even with a different character, or the same person_name at the same event where either side is text-only. Two different accounts that happen to share a name can both be recorded. So applying the same file again adds nothing. If a row is skipped because a text-only entry is already there, assign that entry to the account on the History entries screen instead.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'Always run the dry run first. It changes nothing and reports the new rows, duplicates skipped, warnings and every error by spreadsheet row number, without naming anybody. Then choose the same file again, tick the confirmation and apply: the file is checked again against the archive as it stands, any error row blocks the whole file, and the new entries are added together or not at all. Files over 5 MB, or over 10,000 rows, are refused whole.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_history_attendance_sample"><?php wp_nonce_field( 'ceam_history_attendance_sample' ); ?>
				<?php submit_button( __( 'Download attendance sample CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>
			<p><?php esc_html_e( 'The sample carries the four headers and two example rows. Replace the example IDs with real ones, or delete those rows, before uploading.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_history_attendance_csv"><?php wp_nonce_field( 'ceam_history_attendance_csv' ); ?>
				<input type="file" name="ceam_history_attendance_csv" accept=".csv,text/csv" required>
				<p><label><input type="checkbox" name="ceam_attendance_csv_confirm" value="1"> <?php esc_html_e( 'I have run the dry run and reviewed its report. Apply this attendance file to the history archive.', 'cosplay-event-attendees-manager' ); ?></label></p>
				<button type="submit" class="button" name="ceam_attendance_csv_mode" value="dry_run"><?php esc_html_e( 'Dry run attendance CSV (change nothing)', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="submit" class="button button-primary" name="ceam_attendance_csv_mode" value="apply"><?php esc_html_e( 'Apply attendance CSV', 'cosplay-event-attendees-manager' ); ?></button>
			</form>
			<hr>
			<h2><?php esc_html_e( 'All history records', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Download every history record in the archive - every year and event, every stored field, with no limit - edit it in a spreadsheet, and upload it below to correct entries and add historical ones the MERGED import cannot reach, such as years before 2024. The last three columns (event_title, user_display_name and character_catalogue_name) are there only so you can see what the IDs mean: the upload ignores them completely.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><strong><?php esc_html_e( 'This file is personal data.', 'cosplay-event-attendees-manager' ); ?></strong> <?php esc_html_e( 'It holds every entry\'s email address, phone number, social handles and notes, whatever the "Include email addresses in CSV exports" setting says, because it is the record itself. Keep it somewhere private, never share it, and delete working copies you no longer need. Back up the database before applying an edited file.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_history_export_all"><?php wp_nonce_field( 'ceam_history_export_all' ); ?>
				<?php submit_button( __( 'Download all history records CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>
			<h2><?php esc_html_e( 'Update history from an edited CSV', 'cosplay-event-attendees-manager' ); ?></h2>
			<?php $csv_report = get_option( self::CSV_REPORT_OPTION ); if ( $csv_report ) : ?>
				<div class="notice notice-info"><p><?php echo nl2br( esc_html( $csv_report ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'A row with an id updates that exact entry. A row with a blank id is a new entry. An entry missing from the file is never deleted or changed, and there is no delete column: to remove one entry, use Delete entry on the History entries screen. A blank cell clears that field, except source, where blank keeps the stored value (a new entry with no source becomes manual_csv). user_id and character_id blank or 0 mean none. dedupe_key, created_at and updated_at are exported for the record and ignored on upload: an entry keeps its stored key and creation date, and a changed entry\'s updated date is set for you.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'Every row needs a person_name, an entry_year from 1900 to 2100, and the event_id of an event that already exists. For a year or event the archive does not hold yet, create the event first, set it to Archived, and take its ID from the ID column on the Events screen. user_id and character_id must exist too: copy them from an exported row for the same person or character, or leave them blank and assign the entry afterwards. Nothing is created for you here - no event, account or catalogue character - and no email is ever sent. Keep the exported headers; their order may change and the three reference columns may be deleted, but a missing, renamed, duplicated or extra column refuses the file.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'Always run Dry run first. It changes nothing and reports the updates with the fields that differ, the new rows, the unchanged rows, warnings (a new entry that looks like one already recorded, or an event that is not archived) and every error by spreadsheet row number. Then choose the same file again, tick the confirmation and Apply: the file is checked again against the archive as it stands, any error row blocks the whole file, and the changes are made together or not at all. After applying, download a fresh export before editing further - applying the same file again would add its blank-id rows a second time.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_history_update_csv"><?php wp_nonce_field( 'ceam_history_update_csv' ); ?>
				<input type="file" name="ceam_history_update_csv" accept=".csv,text/csv" required>
				<p><label><input type="checkbox" name="ceam_history_csv_confirm" value="1"> <?php esc_html_e( 'I have run the dry run and reviewed its report. Apply this file to the history archive.', 'cosplay-event-attendees-manager' ); ?></label></p>
				<button type="submit" class="button" name="ceam_history_csv_mode" value="dry_run"><?php esc_html_e( 'Dry run (change nothing)', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="submit" class="button button-primary" name="ceam_history_csv_mode" value="apply"><?php esc_html_e( 'Apply history CSV', 'cosplay-event-attendees-manager' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Download the sample CSV: the exact headers and one
	 * example row.
	 *
	 * @return void
	 */
	public function download_sample() {
		$this->access( 'ceam_history_sample' );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ceam-history-import-sample.csv' );
		header( 'Pragma: no-cache' );
		$out = fopen( 'php://output', 'w' );
		fputs( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, self::import_headers() );
		fputcsv( $out, array(
			'Example Person',
			'Example Character',
			'Example Franchise',
			'2024, 2026',
			'https://example.com/character-picture.jpg',
			'Example character biography.',
			'person@example.com',
			'07123 456789',
			'example',
			'example',
			'example',
			'Example registration notes.',
		) );
		fclose( $out );
		exit;
	}

	/**
	 * Normalise a name for comparison - the same rules as the
	 * catalogue matching in CEAM_Character_Proposals (0.24.0,
	 * R7): lowercase, punctuation removed, whitespace collapsed,
	 * so "Spider-Man", "Spider Man" and "SPIDER-MAN" compare
	 * equal. Duplicated here because the proposals helpers are
	 * private to that class; the two must agree, or the import
	 * would match differently from proposal moderation.
	 *
	 * @param string $name Raw name.
	 * @return string Normalised name.
	 */
	private static function normalise_name( $name ) {
		$name = strtolower( (string) $name );
		$name = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name );
		$name = preg_replace( '/\s+/', ' ', (string) $name );
		return trim( (string) $name );
	}

	/**
	 * A name with a trailing parenthetical removed when the
	 * parenthetical just repeats the franchise - the companion
	 * to normalise_name(), mirroring CEAM_Character_Proposals.
	 *
	 * @param string $name Raw character name.
	 * @param string $franchise Franchise the name belongs with.
	 * @return string Name without the redundant parenthetical.
	 */
	private static function strip_franchise_parenthetical( $name, $franchise ) {
		if ( preg_match( '/^(.*?)\s*\(([^()]*)\)\s*$/', (string) $name, $matches ) ) {
			if ( '' !== self::normalise_name( $franchise ) && self::normalise_name( $matches[2] ) === self::normalise_name( $franchise ) ) {
				return $matches[1];
			}
		}
		return (string) $name;
	}

	/**
	 * Split a Years cell into usable years and flagged tokens.
	 *
	 * @param string $years_raw The raw Years cell.
	 * @return array valid: int years in scope; flagged: tokens
	 *               that were present but unusable (typos and
	 *               out-of-scope years).
	 */
	private static function parse_years( $years_raw ) {
		$valid   = array();
		$flagged = array();
		foreach ( explode( ',', (string) $years_raw ) as $token ) {
			$token = trim( $token );
			if ( '' === $token ) {
				continue;
			}
			if ( in_array( $token, array( '2024', '2025', '2026' ), true ) ) {
				$valid[] = (int) $token;
			} else {
				$flagged[] = $token;
			}
		}
		return array( 'valid' => array_values( array_unique( $valid ) ), 'flagged' => $flagged );
	}

	/**
	 * Resolve one imported character to a catalogue ID.
	 *
	 * Matches the whole catalogue (active and archived) on the
	 * normalised name with a compatible franchise - equal after
	 * normalising, either side empty, or one side carrying the
	 * other's franchise as the name parenthetical - preferring
	 * an active entry, then the lowest ID. When nothing matches,
	 * the character is created with status 'archived' (Q5) and
	 * added to the in-memory catalogue so later rows in the
	 * same import reuse it.
	 *
	 * @param string $name      Character name from the CSV.
	 * @param string $franchise Franchise from the CSV.
	 * @param array  $catalogue In-memory catalogue rows (id,
	 *                          character_name, franchise, status),
	 *                          extended when a character is created.
	 * @param string $now       Current timestamp for the insert.
	 * @return int Catalogue character ID, or 0 when unresolvable.
	 */
	private function resolve_character_id( $name, $franchise, &$catalogue, $now ) {
		$target = self::normalise_name( self::strip_franchise_parenthetical( $name, $franchise ) );
		if ( '' === $target ) {
			return 0;
		}
		$target_franchise = self::normalise_name( $franchise );
		$best_id     = 0;
		$best_active = false;
		foreach ( $catalogue as $row ) {
			$candidate = self::normalise_name( self::strip_franchise_parenthetical( $row->character_name, $row->franchise ) );
			if ( $candidate !== $target ) {
				continue;
			}
			$candidate_franchise = self::normalise_name( $row->franchise );
			$compatible = '' === $target_franchise || '' === $candidate_franchise || $candidate_franchise === $target_franchise;
			if ( ! $compatible ) {
				if ( preg_match( '/\(([^()]*)\)\s*$/', (string) $name, $matches ) && self::normalise_name( $matches[1] ) === $candidate_franchise ) {
					$compatible = true;
				}
				if ( preg_match( '/\(([^()]*)\)\s*$/', (string) $row->character_name, $matches ) && self::normalise_name( $matches[1] ) === $target_franchise ) {
					$compatible = true;
				}
			}
			if ( ! $compatible ) {
				continue;
			}
			$is_active = 'active' === $row->status;
			if ( ! $best_id || ( $is_active && ! $best_active ) ) {
				$best_id     = (int) $row->id;
				$best_active = $is_active;
			}
		}
		if ( $best_id ) {
			return $best_id;
		}
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$inserted = $wpdb->insert( $tables['characters'], array(
			'character_name'      => $name,
			'franchise'           => $franchise,
			'description'         => '',
			'image_attachment_id' => 0,
			'allocation_type'     => 'single',
			'allocation_limit'    => 1,
			'is_wanted'           => 0,
			'status'              => 'archived',
			'admin_notes'         => __( 'Created by the historical import (0.26.0).', 'cosplay-event-attendees-manager' ),
			'created_at'          => $now,
			'updated_at'          => $now,
		) );
		if ( false === $inserted ) {
			return 0;
		}
		$new_id     = (int) $wpdb->insert_id;
		$catalogue[] = (object) array( 'id' => $new_id, 'character_name' => $name, 'franchise' => $franchise, 'status' => 'archived' );
		return $new_id;
	}

	/**
	 * The dedupe identity for one imported row: the email when
	 * there is one, otherwise the normalised name.
	 *
	 * @param string $email Lowercased email, or ''.
	 * @param string $name  Person name.
	 * @return string
	 */
	private function identity_key( $email, $name ) {
		if ( '' !== $email ) {
			return 'e:' . $email;
		}
		return 'n:' . self::normalise_name( $name );
	}

	/**
	 * Import one MERGED-format CSV.
	 *
	 * Follows the catalogue import's shape: capability + nonce +
	 * database check, header validation, a stored report. Two
	 * deliberate differences: the headers are the workbook's
	 * titles, and this handler can never send email - there is
	 * no mail call anywhere in the import path.
	 *
	 * @return void
	 */
	public function import_csv() {
		$this->access( 'ceam_history_import' );
		if ( empty( $_FILES['ceam_history_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['ceam_history_csv']['tmp_name'] ) ) {
			$this->redirect_import( 'bad_file' );
		}
		// 0.27.0 (Stage 10): import ceilings, matching the
		// catalogue import - a file over 5 MB is refused up
		// front, and at most 10,000 data rows are read (the
		// MERGED sheet is under 1,000). Rows past the cap are
		// counted as skipped and the report says so.
		if ( isset( $_FILES['ceam_history_csv']['size'] ) && (int) $_FILES['ceam_history_csv']['size'] > 5 * MB_IN_BYTES ) {
			$this->redirect_import( 'file_too_large' );
		}
		$file = fopen( $_FILES['ceam_history_csv']['tmp_name'], 'r' );
		if ( ! $file ) {
			$this->redirect_import( 'bad_file' );
		}
		$headers = fgetcsv( $file );
		if ( ! is_array( $headers ) ) {
			fclose( $file );
			$this->redirect_import( 'bad_file' );
		}
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] );
		$headers    = array_map( function( $header ) { return strtolower( trim( (string) $header ) ); }, $headers );
		$expected   = array_map( 'strtolower', self::import_headers() );
		if ( array_diff( $expected, $headers ) ) {
			fclose( $file );
			$this->redirect_import( 'bad_file' );
		}

		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$now      = current_time( 'mysql' );
		$catalogue = $wpdb->get_results( "SELECT id, character_name, franchise, status FROM {$tables['characters']} ORDER BY id ASC" );
		if ( ! is_array( $catalogue ) ) {
			$catalogue = array();
		}
		$event_ids    = array();
		$user_cache   = array();
		$added        = 0;
		$updated      = 0;
		$skipped      = 0;
		$flagged_rows = 0;
		$reasons      = array();
		$suppressed   = 0;
		$add_reason   = function( $line ) use ( &$reasons, &$suppressed ) {
			if ( count( $reasons ) < self::REPORT_LINE_LIMIT ) {
				$reasons[] = $line;
			} else {
				++$suppressed;
			}
		};

		$row_number = 1;
		$cap_noted  = false;
		while ( ( $data = fgetcsv( $file ) ) !== false ) {
			++$row_number;
			$trimmed = array_map( function( $cell ) { return trim( (string) $cell ); }, $data );
			if ( '' === implode( '', $trimmed ) ) {
				continue;
			}
			if ( $row_number > 10001 ) {
				++$skipped;
				if ( ! $cap_noted ) {
					$cap_noted = true;
					$add_reason( CEAM_Faults::tag( 'CEAM-HIST-007', 'Import limit: only the first 10,000 rows were read; the rest of the file was counted as skipped.' ) );
				}
				continue;
			}
			if ( count( $data ) !== count( $headers ) ) {
				++$skipped;
				$add_reason( CEAM_Faults::tag( 'CEAM-HIST-015', sprintf( 'Row %d: skipped - wrong number of columns.', $row_number ) ) );
				continue;
			}
			$row = array_combine( $headers, $data );
			$name      = sanitize_text_field( $row['your name'] );
			$character = sanitize_text_field( $row['character name'] );
			$franchise = sanitize_text_field( $row['franchise / universe'] );
			$years_raw = (string) $row['years'];
			$email     = strtolower( trim( sanitize_email( (string) $row['email address'] ) ) );
			if ( '' === $name ) {
				++$skipped;
				$add_reason( CEAM_Faults::tag( 'CEAM-HIST-008', sprintf( 'Row %d: skipped - no name recorded.', $row_number ) ) );
				continue;
			}
			$years = self::parse_years( $years_raw );
			if ( ! $years['valid'] ) {
				++$skipped;
				if ( '' === trim( $years_raw ) ) {
					$add_reason( CEAM_Faults::tag( 'CEAM-HIST-009', sprintf( 'Row %d (%s): skipped - no Years value.', $row_number, $name ) ) );
				} else {
					$add_reason( CEAM_Faults::tag( 'CEAM-HIST-010', sprintf( 'Row %d (%s): skipped - no year in 2024–2026 (Years: "%s").', $row_number, $name, trim( $years_raw ) ) ) );
				}
				continue;
			}
			if ( $years['flagged'] ) {
				++$flagged_rows;
				$add_reason( CEAM_Faults::tag( 'CEAM-HIST-011', sprintf( 'Row %d (%s): imported %s; ignored year token(s): %s.', $row_number, $name, implode( ', ', $years['valid'] ), implode( ', ', $years['flagged'] ) ) ) );
			}

			if ( ! isset( $user_cache[ $email ] ) ) {
				$user = '' !== $email ? get_user_by( 'email', $email ) : false;
				$user_cache[ $email ] = $user ? (int) $user->ID : 0;
			}
			$user_id      = $user_cache[ $email ];
			$character_id = $this->resolve_character_id( $character, $franchise, $catalogue, $now );
			$identity     = $this->identity_key( $email, $name );
			$entry_data   = array(
				'user_id'            => $user_id,
				'person_name'        => $name,
				'email'              => $email,
				'phone'              => sanitize_text_field( $row['phone number'] ),
				'facebook'           => sanitize_text_field( $row['facebook account'] ),
				'instagram'          => sanitize_text_field( $row['instagram account'] ),
				'tiktok'             => sanitize_text_field( $row['tik tok account'] ),
				'character_id'       => $character_id,
				'character_name'     => $character,
				'character_franchise' => $franchise,
				'character_picture'  => sanitize_textarea_field( $row['character picture'] ),
				'character_bio'      => sanitize_textarea_field( $row['character bio'] ),
				'registration_notes' => sanitize_textarea_field( $row['registration notes'] ),
				'source'             => 'merged_csv',
				'updated_at'         => $now,
			);
			foreach ( $years['valid'] as $year ) {
				if ( ! isset( $event_ids[ $year ] ) ) {
					$event_ids[ $year ] = $this->find_or_create_event_for_year( $year );
				}
				if ( ! $event_ids[ $year ] ) {
					++$skipped;
					$add_reason( CEAM_Faults::tag( 'CEAM-HIST-012', sprintf( 'Row %d (%s): skipped for %d - the historical event could not be created.', $row_number, $name, $year ) ) );
					continue;
				}
				$dedupe = md5( $year . '|' . $identity . '|' . self::normalise_name( $character ) . '|' . self::normalise_name( $franchise ) );
				$existing_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['history']} WHERE dedupe_key = %s", $dedupe ) );
				$entry_data['event_id']   = $event_ids[ $year ];
				$entry_data['entry_year'] = $year;
				if ( $existing_id ) {
					$wpdb->update( $tables['history'], $entry_data, array( 'id' => $existing_id ) );
					++$updated;
				} else {
					$entry_data['dedupe_key'] = $dedupe;
					$entry_data['created_at'] = $now;
					if ( false !== $wpdb->insert( $tables['history'], $entry_data ) ) {
						++$added;
					} else {
						++$skipped;
						$add_reason( CEAM_Faults::tag( 'CEAM-HIST-013', sprintf( 'Row %d (%s): skipped for %d - the entry could not be saved.', $row_number, $name, $year ) ) );
					}
				}
			}
		}
		fclose( $file );

		$report = CEAM_Faults::tag( 'CEAM-HIST-014', sprintf( 'Historical import results: %d added, %d updated, %d skipped, %d row(s) with flagged year tokens.', $added, $updated, $skipped, $flagged_rows ) );
		if ( $reasons ) {
			$report .= "\n" . implode( "\n", $reasons );
		}
		if ( $suppressed ) {
			$report .= "\n" . CEAM_Faults::tag( 'CEAM-HIST-014', sprintf( '…and %d more row(s) not listed.', $suppressed ) );
		}
		update_option( self::REPORT_OPTION, $report, false );
		$this->redirect_import( 'imported' );
	}

	/**
	 * Redirect back to the Historical import screen.
	 *
	 * @param string $message Message key.
	 * @return void
	 */
	private function redirect_import( $message ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-history-import', 'ceam_history_message' => $message ), admin_url( 'admin.php' ) ) );
		exit;
	}

	// ---------------------------------------------------------------
	// All history records CSV (0.55.0)
	// ---------------------------------------------------------------

	/**
	 * Every column of ceam_history_entries, in schema order.
	 *
	 * @return array
	 */
	private static function history_csv_columns() {
		return array( 'id', 'event_id', 'entry_year', 'user_id', 'person_name', 'email', 'phone', 'facebook', 'instagram', 'tiktok', 'character_id', 'character_name', 'character_franchise', 'character_picture', 'character_bio', 'registration_notes', 'dedupe_key', 'source', 'created_at', 'updated_at' );
	}

	/**
	 * The read-only reference columns the export adds after the
	 * stored columns, so an administrator can see which event,
	 * account and catalogue character the IDs mean. The update
	 * accepts them and ignores them completely, so they may be
	 * edited or deleted in the spreadsheet without effect.
	 *
	 * @return array
	 */
	private static function history_csv_reference_columns() {
		return array( 'event_title', 'user_display_name', 'character_catalogue_name' );
	}

	/**
	 * Guard one exported cell, reversibly.
	 *
	 * The shared CEAM_Reports::csv_cell() guard prefixes a cell
	 * starting with =, +, -, @, a tab or a carriage return with
	 * a single quote, which matters here because a phone number
	 * can start with +44. This file is also the update file, so
	 * the guard has to come off again exactly: a stored value
	 * that already starts with quote(s) and then one of those
	 * characters gains one more quote here, and
	 * history_csv_unguard() removes exactly one quote from any
	 * such cell. A value a spreadsheet has already unmarked
	 * (opening the file can eat the quote) arrives unguarded
	 * and is stored as typed.
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	private static function history_csv_guard( $value ) {
		$value = (string) $value;
		if ( preg_match( "/^'+[=+\\-@\\t\\r]/", $value ) ) {
			return "'" . $value;
		}
		return (string) CEAM_Reports::csv_cell( $value );
	}

	/**
	 * Remove the one guard quote history_csv_guard() added.
	 *
	 * @param string $value Cell value from the uploaded file.
	 * @return string
	 */
	private static function history_csv_unguard( $value ) {
		$value = (string) $value;
		return preg_match( "/^'+[=+\\-@\\t\\r]/", $value ) ? substr( $value, 1 ) : $value;
	}

	/**
	 * Whether a cell is a plain unsigned whole number that fits
	 * a PHP integer. Signs, decimals, spaces inside the number
	 * and spreadsheet scientific notation are all refused rather
	 * than guessed at.
	 *
	 * @param string $value Trimmed cell value.
	 * @return bool
	 */
	private static function history_csv_digits( $value ) {
		return 1 === preg_match( '/^[0-9]{1,18}$/', (string) $value );
	}

	/**
	 * A value's length in characters, as a varchar limit counts.
	 *
	 * @param string $value Value.
	 * @return int
	 */
	private static function history_csv_length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $value, 'UTF-8' ) : strlen( (string) $value );
	}

	/**
	 * Export every history record (0.55.0).
	 *
	 * All of ceam_history_entries, every stored column, with no
	 * year, event or pagination limit: rows are read in batches
	 * of 500 by rising ID and streamed, so the file is complete
	 * however large the archive grows. This deliberately includes
	 * the administrator-only contact columns (email, phone, social
	 * handles) whatever the "Include email addresses in CSV
	 * exports" setting says, because the file is the record itself
	 * and the update file for it; the screen says so and warns
	 * about the personal data. Administrators only, nonce, ready
	 * database, UTF-8 with a BOM and the shared formula-injection
	 * guard, as every other CEAM export.
	 *
	 * @return void
	 */
	public function export_all_history() {
		$this->access( 'ceam_history_export_all' );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( null === $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['history']}" ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-HIST-023', __( 'The history records could not be read, so no export file was produced.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ceam-history-all-' . current_time( 'Y-m-d' ) . '.csv' );
		header( 'Pragma: no-cache' );
		$out = fopen( 'php://output', 'w' );
		fputs( $out, "\xEF\xBB\xBF" );
		$columns = array_merge( self::history_csv_columns(), self::history_csv_reference_columns() );
		fputcsv( $out, $columns );
		$last_id = 0;
		while ( true ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT h.*, e.title AS event_title, u.display_name AS user_display_name, c.character_name AS character_catalogue_name FROM {$tables['history']} h LEFT JOIN {$tables['events']} e ON e.id = h.event_id LEFT JOIN {$wpdb->users} u ON u.ID = h.user_id LEFT JOIN {$tables['characters']} c ON c.id = h.character_id WHERE h.id > %d ORDER BY h.id ASC LIMIT 500", $last_id ), ARRAY_A );
			if ( ! $rows ) {
				break;
			}
			foreach ( $rows as $row ) {
				$values = array();
				foreach ( $columns as $column ) {
					$values[] = self::history_csv_guard( isset( $row[ $column ] ) ? (string) $row[ $column ] : '' );
				}
				fputcsv( $out, $values );
				$last_id = (int) $row['id'];
			}
			if ( count( $rows ) < 500 ) {
				break;
			}
		}
		fclose( $out );
		exit;
	}

	/**
	 * Update the history from an edited export (0.55.0).
	 *
	 * The same file export_all_history() produces, edited in a
	 * spreadsheet: a row with an id updates that exact entry, a
	 * row with a blank id is a new entry, and an entry missing
	 * from the file is never touched. There is no delete column
	 * on purpose; deleting one named entry stays on the History
	 * entries screen. Two buttons on one form rather than a
	 * stored upload: Dry run changes nothing and reports the
	 * updates (with the fields that differ), new rows, unchanged
	 * rows, warnings and every error row by its spreadsheet row
	 * number, and Apply re-reads and re-checks the file chosen
	 * again, so what is applied is always checked against the
	 * database as it stands at that moment, and no copy of a file
	 * full of personal data is kept on the server between the two.
	 * Apply needs its confirmation tick, any error row blocks the
	 * whole file, and the writes run in one transaction, so a
	 * file is applied completely or not at all. Nothing here
	 * sends email, creates an account or a catalogue character,
	 * or touches the MERGED import above.
	 *
	 * @return void
	 */
	public function update_history_csv() {
		$this->access( 'ceam_history_update_csv' );
		$apply = isset( $_POST['ceam_history_csv_mode'] ) && 'apply' === sanitize_key( wp_unslash( $_POST['ceam_history_csv_mode'] ) );
		if ( $apply && empty( $_POST['ceam_history_csv_confirm'] ) ) {
			$this->redirect_import( 'csv_confirm_missing' );
		}
		if ( empty( $_FILES['ceam_history_update_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['ceam_history_update_csv']['tmp_name'] ) ) {
			$this->redirect_import( 'csv_bad_file' );
		}
		// The other importers' ceilings, with one difference:
		// rows past the cap are an error, never a silent
		// truncation, because this file is meant to hold the
		// whole archive and a partial apply would look complete.
		if ( isset( $_FILES['ceam_history_update_csv']['size'] ) && (int) $_FILES['ceam_history_update_csv']['size'] > 5 * MB_IN_BYTES ) {
			$this->redirect_import( 'file_too_large' );
		}
		$file = fopen( $_FILES['ceam_history_update_csv']['tmp_name'], 'r' );
		if ( ! $file ) {
			$this->redirect_import( 'csv_bad_file' );
		}
		$headers = fgetcsv( $file );
		if ( ! is_array( $headers ) || ! $headers ) {
			fclose( $file );
			$this->redirect_import( 'csv_bad_file' );
		}
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] );
		$headers    = array_map( function( $header ) { return strtolower( trim( (string) $header ) ); }, $headers );
		$required   = self::history_csv_columns();
		$allowed    = array_merge( $required, self::history_csv_reference_columns() );
		if ( count( $headers ) !== count( array_unique( $headers ) ) || array_diff( $required, $headers ) || array_diff( $headers, $allowed ) ) {
			fclose( $file );
			$this->redirect_import( 'csv_bad_file' );
		}
		// Read the whole file first, keeping each record's
		// spreadsheet row number (the header is row 1). Wholly
		// blank rows, which spreadsheets leave behind, are not
		// records and are not counted.
		$records    = array();
		$row_number = 1;
		while ( ( $data = fgetcsv( $file ) ) !== false ) {
			++$row_number;
			if ( '' === implode( '', array_map( function( $cell ) { return trim( (string) $cell ); }, $data ) ) ) {
				continue;
			}
			$records[] = array( 'row' => $row_number, 'data' => $data );
			if ( count( $records ) > 10000 ) {
				fclose( $file );
				$this->redirect_import( 'csv_too_many_rows' );
			}
		}
		fclose( $file );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );
		if ( $apply && false === $wpdb->query( 'START TRANSACTION' ) ) {
			update_option( self::CSV_REPORT_OPTION, CEAM_Faults::tag( 'CEAM-HIST-021', 'The history CSV could not be applied and nothing was changed. Please check the error log and try again.' ), false );
			$this->redirect_import( 'csv_failed' );
		}
		// Everything the checks need, read once. On Apply this is
		// inside the transaction, so the checks and the writes
		// see one state of the archive.
		$event_statuses = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, status FROM {$tables['events']}" ) as $event_row ) {
			$event_statuses[ (int) $event_row->id ] = (string) $event_row->status;
		}
		$user_ids      = array_fill_keys( array_map( 'intval', (array) $wpdb->get_col( "SELECT ID FROM {$wpdb->users}" ) ), true );
		$character_ids = array_fill_keys( array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$tables['characters']}" ) ), true );
		$existing      = array();
		$dedupe_keys   = array();
		$fingerprints  = array();
		foreach ( (array) $wpdb->get_results( "SELECT * FROM {$tables['history']}", ARRAY_A ) as $entry ) {
			$existing[ (int) $entry['id'] ] = $entry;
			$dedupe_keys[ (string) $entry['dedupe_key'] ] = true;
			$fingerprints[ self::history_csv_fingerprint( (int) $entry['event_id'], (int) $entry['entry_year'], (string) $entry['person_name'], (string) $entry['character_name'], (string) $entry['character_franchise'] ) ] = true;
		}

		$varchar_limits = array( 'person_name' => 200, 'email' => 100, 'phone' => 50, 'facebook' => 200, 'instagram' => 200, 'tiktok' => 200, 'character_name' => 200, 'character_franchise' => 200, 'source' => 50 );
		$text_fields    = array( 'character_picture', 'character_bio', 'registration_notes' );
		$updates        = array();
		$inserts        = array();
		$unchanged      = 0;
		$error_lines    = array();
		$warning_lines  = array();
		$detail_lines   = array();
		$seen_ids       = array();

		foreach ( $records as $record ) {
			$row_number = $record['row'];
			$problems   = array();
			if ( count( $record['data'] ) !== count( $headers ) ) {
				$error_lines[] = CEAM_Faults::tag( 'CEAM-HIST-018', sprintf( 'Row %d: wrong number of columns.', $row_number ) );
				continue;
			}
			$cells = array_combine( $headers, $record['data'] );
			$raw   = array();
			foreach ( $required as $column ) {
				$raw[ $column ] = trim( self::history_csv_unguard( (string) $cells[ $column ] ) );
			}
			// The reference columns, dedupe_key, created_at and
			// updated_at are read no further than this: the
			// references are display only, an entry keeps its
			// stored dedupe key and creation date, and a changed
			// entry's updated date is set here, never from a file.
			$entry_id = 0;
			$stored   = null;
			if ( '' !== $raw['id'] ) {
				if ( ! self::history_csv_digits( $raw['id'] ) || 0 === (int) $raw['id'] ) {
					$problems[] = 'id must be blank for a new entry, or the exported entry id';
				} else {
					$entry_id = (int) $raw['id'];
					if ( isset( $seen_ids[ $entry_id ] ) ) {
						$problems[] = sprintf( 'id %d appears more than once (first on row %d)', $entry_id, $seen_ids[ $entry_id ] );
					} else {
						$seen_ids[ $entry_id ] = $row_number;
					}
					if ( isset( $existing[ $entry_id ] ) ) {
						$stored = $existing[ $entry_id ];
					} else {
						$problems[] = sprintf( 'id %d does not exist (leave id blank for a new entry)', $entry_id );
					}
				}
			}
			$event_id = 0;
			if ( ! self::history_csv_digits( $raw['event_id'] ) || 0 === (int) $raw['event_id'] ) {
				$problems[] = 'event_id is required (the ID column on the Events screen)';
			} elseif ( ! isset( $event_statuses[ (int) $raw['event_id'] ] ) && ! ( $stored && (int) $stored['event_id'] === (int) $raw['event_id'] ) ) {
				// An ID the entry already carries is kept even
				// when what it pointed at has gone (a deleted
				// account leaves its history behind), so an
				// untouched export always dry-runs clean; only a
				// new or changed link has to exist.
				$problems[] = sprintf( 'event_id %d does not exist - create the archived event first, then use its ID from the Events screen', (int) $raw['event_id'] );
			} else {
				$event_id = (int) $raw['event_id'];
			}
			$entry_year = 0;
			if ( ! self::history_csv_digits( $raw['entry_year'] ) || (int) $raw['entry_year'] < 1900 || (int) $raw['entry_year'] > 2100 ) {
				$problems[] = 'entry_year must be a year from 1900 to 2100';
			} else {
				$entry_year = (int) $raw['entry_year'];
			}
			$linked = array();
			foreach ( array( 'user_id' => $user_ids, 'character_id' => $character_ids ) as $column => $known ) {
				$linked[ $column ] = 0;
				if ( '' === $raw[ $column ] ) {
					continue;
				}
				if ( ! self::history_csv_digits( $raw[ $column ] ) ) {
					$problems[] = $column . ' must be blank, 0, or a whole number';
				} elseif ( 0 !== (int) $raw[ $column ] && ! isset( $known[ (int) $raw[ $column ] ] ) && ! ( $stored && (int) $stored[ $column ] === (int) $raw[ $column ] ) ) {
					$problems[] = sprintf( '%s %d does not exist (blank or 0 for none)', $column, (int) $raw[ $column ] );
				} else {
					$linked[ $column ] = (int) $raw[ $column ];
				}
			}
			foreach ( $varchar_limits as $column => $limit ) {
				if ( self::history_csv_length( $raw[ $column ] ) > $limit ) {
					$problems[] = sprintf( '%s is longer than %d characters', $column, $limit );
				}
			}
			foreach ( $text_fields as $column ) {
				if ( strlen( $raw[ $column ] ) > 65535 ) {
					$problems[] = $column . ' is too long to store';
				}
			}
			// The MERGED import's own sanitising, field for field,
			// so a value means the same thing whichever route it
			// arrived by. The email keeps its typed letter case:
			// matching ignores case, and lowercasing here would
			// report untouched entries as changed.
			$data = array(
				'event_id'            => $event_id,
				'entry_year'          => $entry_year,
				'user_id'             => $linked['user_id'],
				'person_name'         => sanitize_text_field( $raw['person_name'] ),
				'email'               => $raw['email'],
				'phone'               => sanitize_text_field( $raw['phone'] ),
				'facebook'            => sanitize_text_field( $raw['facebook'] ),
				'instagram'           => sanitize_text_field( $raw['instagram'] ),
				'tiktok'              => sanitize_text_field( $raw['tiktok'] ),
				'character_id'        => $linked['character_id'],
				'character_name'      => sanitize_text_field( $raw['character_name'] ),
				'character_franchise' => sanitize_text_field( $raw['character_franchise'] ),
				'character_picture'   => sanitize_textarea_field( $raw['character_picture'] ),
				'character_bio'       => sanitize_textarea_field( $raw['character_bio'] ),
				'registration_notes'  => sanitize_textarea_field( $raw['registration_notes'] ),
			);
			if ( '' === $data['person_name'] ) {
				$problems[] = 'person_name is required';
			}
			if ( '' !== $data['email'] && ! is_email( $data['email'] ) ) {
				$problems[] = 'email is not a valid email address (blank for none)';
			}
			if ( '' !== $raw['source'] && 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $raw['source'] ) ) {
				$problems[] = 'source must be blank, or lower-case letters, numbers, hyphens and underscores';
			}
			if ( $problems ) {
				$error_lines[] = CEAM_Faults::tag( 'CEAM-HIST-018', sprintf( 'Row %d: %s.', $row_number, implode( '; ', $problems ) ) );
				continue;
			}
			// A blank cell clears its field, with this one
			// exception: provenance is never cleared by accident,
			// so a blank source keeps the stored one, and a new
			// entry with no source is manual_csv.
			$data['source'] = '' !== $raw['source'] ? $raw['source'] : ( $stored ? (string) $stored['source'] : 'manual_csv' );

			if ( $stored ) {
				$changed = array();
				foreach ( $data as $column => $value ) {
					$was = isset( $stored[ $column ] ) ? $stored[ $column ] : '';
					if ( is_int( $value ) ? (int) $was !== $value : (string) $was !== $value ) {
						$changed[] = $column;
					}
				}
				if ( ! $changed ) {
					++$unchanged;
					continue;
				}
				if ( in_array( 'event_id', $changed, true ) && isset( $event_statuses[ $event_id ] ) && 'archived' !== $event_statuses[ $event_id ] ) {
					$warning_lines[] = CEAM_Faults::tag( 'CEAM-HIST-019', sprintf( 'Row %d: warning - event_id %d is not an archived event.', $row_number, $event_id ) );
				}
				$data['updated_at'] = $now;
				$updates[]          = array( 'id' => $entry_id, 'data' => $data );
				$detail_lines[]     = sprintf( 'Row %d: update id %d (%s).', $row_number, $entry_id, implode( ', ', $changed ) );
				continue;
			}
			$fingerprint = self::history_csv_fingerprint( $event_id, $entry_year, $data['person_name'], $data['character_name'], $data['character_franchise'] );
			if ( isset( $fingerprints[ $fingerprint ] ) ) {
				$warning_lines[] = CEAM_Faults::tag( 'CEAM-HIST-019', sprintf( 'Row %d: warning - a new entry that looks like one already recorded (same event, year, person, character and franchise), or like an earlier new row in this file. It will still be added.', $row_number ) );
			}
			$fingerprints[ $fingerprint ] = true;
			if ( 'archived' !== $event_statuses[ $event_id ] ) {
				$warning_lines[] = CEAM_Faults::tag( 'CEAM-HIST-019', sprintf( 'Row %d: warning - event_id %d is not an archived event.', $row_number, $event_id ) );
			}
			// A new entry's dedupe key, in the MERGED import's
			// shape (year, identity, character, franchise) but
			// scoped to this tool and the event, so a later MERGED
			// re-import can never claim a hand-added entry, and
			// the same person at two events in one year cannot
			// collide. A key already taken, in the archive or
			// earlier in this file, is rehashed with a counter
			// rather than refused: the administrator added the
			// row on purpose, and the warning above said it looks
			// like a duplicate. An edited entry keeps its stored
			// key whatever its fields become, so no edit can break
			// the unique key either.
			$base    = 'manual_csv|' . $event_id . '|' . $entry_year . '|' . $this->identity_key( strtolower( $data['email'] ), $data['person_name'] ) . '|' . self::normalise_name( $data['character_name'] ) . '|' . self::normalise_name( $data['character_franchise'] );
			$attempt = 1;
			do {
				$dedupe = md5( 1 === $attempt ? $base : $base . '|' . $attempt );
				++$attempt;
			} while ( isset( $dedupe_keys[ $dedupe ] ) );
			$dedupe_keys[ $dedupe ] = true;
			$data['dedupe_key']     = $dedupe;
			$data['created_at']     = $now;
			$data['updated_at']     = $now;
			$inserts[]              = $data;
			$detail_lines[]         = sprintf( 'Row %d: new entry for event_id %d, %d.', $row_number, $event_id, $entry_year );
		}

		$summary = function( $opening ) use ( $updates, $inserts, $unchanged, $error_lines, $warning_lines ) {
			return CEAM_Faults::tag( 'CEAM-HIST-022', sprintf( '%s %d update(s), %d new, %d unchanged, %d error row(s), %d warning(s).', $opening, count( $updates ), count( $inserts ), $unchanged, count( $error_lines ), count( $warning_lines ) ) );
		};
		$store_report = function( $report ) use ( $error_lines, $warning_lines, $detail_lines ) {
			$lines = array_merge( $error_lines, $warning_lines, $detail_lines );
			if ( $lines ) {
				$report .= "\n" . implode( "\n", array_slice( $lines, 0, self::REPORT_LINE_LIMIT ) );
			}
			if ( count( $lines ) > self::REPORT_LINE_LIMIT ) {
				$report .= "\n" . CEAM_Faults::tag( 'CEAM-HIST-022', sprintf( '…and %d more line(s) not listed.', count( $lines ) - self::REPORT_LINE_LIMIT ) );
			}
			update_option( self::CSV_REPORT_OPTION, $report, false );
		};

		if ( ! $apply ) {
			$store_report( $summary( sprintf( 'History CSV dry run on %s (nothing was changed):', current_time( 'd-m-Y H:i' ) ) ) );
			$this->redirect_import( 'csv_dry_run' );
		}
		if ( $error_lines ) {
			$wpdb->query( 'ROLLBACK' );
			$store_report( $summary( sprintf( 'History CSV not applied on %s (nothing was changed - fix every error row and try again):', current_time( 'd-m-Y H:i' ) ) ) );
			$this->redirect_import( 'csv_blocked' );
		}
		$ok = true;
		foreach ( $updates as $update ) {
			// Exactly one row: a changed entry that has gone, or
			// a write the database refused, fails the whole file.
			$ok = 1 === $wpdb->update( $tables['history'], $update['data'], array( 'id' => $update['id'] ) ) && $ok;
		}
		foreach ( $inserts as $insert ) {
			$ok = false !== $wpdb->insert( $tables['history'], $insert ) && $ok;
		}
		if ( ! $ok || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			$store_report( CEAM_Faults::tag( 'CEAM-HIST-021', 'The history CSV could not be applied and nothing was changed. Please check the error log and try again.' ) );
			$this->redirect_import( 'csv_failed' );
		}
		$store_report( $summary( sprintf( 'History CSV applied on %s:', current_time( 'd-m-Y H:i' ) ) ) );
		$this->redirect_import( 'csv_applied' );
	}

	/**
	 * What makes two entries look like the same participation,
	 * for the new-row warning only: event, year and the
	 * normalised person, character and franchise. The person is
	 * the name, never the email, because a family sharing one
	 * address is expected and must not warn on every child.
	 *
	 * @param int    $event_id  Event ID.
	 * @param int    $year      Entry year.
	 * @param string $person    Person name.
	 * @param string $character Character name.
	 * @param string $franchise Character franchise.
	 * @return string
	 */
	private static function history_csv_fingerprint( $event_id, $year, $person, $character, $franchise ) {
		return $event_id . '|' . $year . '|' . self::normalise_name( $person ) . '|' . self::normalise_name( $character ) . '|' . self::normalise_name( $franchise );
	}

	// ---------------------------------------------------------------
	// Simple historical attendance CSV (0.56.0)
	// ---------------------------------------------------------------

	/**
	 * The attendance CSV's four columns, in sample order.
	 *
	 * @return array
	 */
	private static function attendance_csv_columns() {
		return array( 'user_id', 'person_name', 'event_id', 'character_name' );
	}

	/**
	 * Download the attendance sample: the four headers and two
	 * example rows, one linked to an account with the name left
	 * to the account, one text-only.
	 *
	 * @return void
	 */
	public function download_attendance_sample() {
		$this->access( 'ceam_history_attendance_sample' );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ceam-history-attendance-sample.csv' );
		header( 'Pragma: no-cache' );
		$out = fopen( 'php://output', 'w' );
		fputs( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, self::attendance_csv_columns() );
		fputcsv( $out, array( '42', '', '123', 'Example Character' ) );
		fputcsv( $out, array( '', 'Example Person', '123', '' ) );
		fclose( $out );
		exit;
	}

	/**
	 * One stored event date, judged rather than trusted.
	 *
	 * @param string|null $value Stored date.
	 * @return string|false The Y-m-d date, '' when there is none
	 *                      (empty or the zero date), or false
	 *                      when what is stored is not a real date.
	 */
	private static function attendance_csv_date( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || '0000-00-00' === $value ) {
			return '';
		}
		if ( 1 !== preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $matches ) || ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
			return false;
		}
		return $value;
	}

	/**
	 * Add historical attendance from the four-column CSV
	 * (0.56.0).
	 *
	 * The lean route Simon asked for beside the all-history
	 * file: user_id, person_name, event_id, character_name, one
	 * row per person and past event, for a one-off list that
	 * should not mean handling the whole archive and its
	 * contact columns. It only ever adds. The year is the
	 * event's own, an entry already recorded is skipped rather
	 * than overwritten, and nothing else is made: no event,
	 * account or catalogue character, and no email. The shape
	 * is the all-history CSV's, for the same reasons: two
	 * buttons on one form rather than a stored upload, so no
	 * copy of the file sits on the server and Apply re-checks
	 * the file chosen again against the archive as it stands;
	 * a confirmation tick; any error row blocks the whole file;
	 * the checks and the writes in one transaction; and a
	 * stored report carrying row numbers, IDs and counts only,
	 * never a name.
	 *
	 * @return void
	 */
	public function import_attendance_csv() {
		$this->access( 'ceam_history_attendance_csv' );
		$apply = isset( $_POST['ceam_attendance_csv_mode'] ) && 'apply' === sanitize_key( wp_unslash( $_POST['ceam_attendance_csv_mode'] ) );
		if ( $apply && empty( $_POST['ceam_attendance_csv_confirm'] ) ) {
			$this->redirect_import( 'attendance_confirm_missing' );
		}
		if ( empty( $_FILES['ceam_history_attendance_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['ceam_history_attendance_csv']['tmp_name'] ) ) {
			$this->redirect_import( 'attendance_bad_file' );
		}
		// The all-history ceilings, unchanged: 5 MB, and rows
		// past the cap refuse the file whole rather than being
		// read in part, because a partial attendance list would
		// look complete.
		if ( isset( $_FILES['ceam_history_attendance_csv']['size'] ) && (int) $_FILES['ceam_history_attendance_csv']['size'] > 5 * MB_IN_BYTES ) {
			$this->redirect_import( 'file_too_large' );
		}
		$file = fopen( $_FILES['ceam_history_attendance_csv']['tmp_name'], 'r' );
		if ( ! $file ) {
			$this->redirect_import( 'attendance_bad_file' );
		}
		$headers = fgetcsv( $file );
		if ( ! is_array( $headers ) || ! $headers ) {
			fclose( $file );
			$this->redirect_import( 'attendance_bad_file' );
		}
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] );
		$headers    = array_map( function( $header ) { return strtolower( trim( (string) $header ) ); }, $headers );
		$required   = self::attendance_csv_columns();
		// Exactly the four, in any order, as the all-history
		// file allows its order to change: nothing missing,
		// renamed, duplicated or extra, so a MERGED or
		// all-history file chosen here is refused, not misread.
		if ( count( $headers ) !== count( array_unique( $headers ) ) || array_diff( $required, $headers ) || array_diff( $headers, $required ) ) {
			fclose( $file );
			$this->redirect_import( 'attendance_bad_file' );
		}
		$records    = array();
		$row_number = 1;
		while ( ( $data = fgetcsv( $file ) ) !== false ) {
			++$row_number;
			if ( '' === implode( '', array_map( function( $cell ) { return trim( (string) $cell ); }, $data ) ) ) {
				continue;
			}
			$records[] = array( 'row' => $row_number, 'data' => $data );
			if ( count( $records ) > 10000 ) {
				fclose( $file );
				$this->redirect_import( 'attendance_too_many_rows' );
			}
		}
		fclose( $file );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );
		$today  = current_time( 'Y-m-d' );
		if ( $apply && false === $wpdb->query( 'START TRANSACTION' ) ) {
			update_option( self::ATTENDANCE_REPORT_OPTION, CEAM_Faults::tag( 'CEAM-HIST-030', 'The attendance CSV could not be applied and nothing was changed. Please check the error log and try again.' ), false );
			$this->redirect_import( 'attendance_failed' );
		}
		// Everything the checks need, read once and no more of
		// it than they need: accounts by ID and display name
		// only, never an email address, and history by event,
		// account, name and key only. On Apply this is inside
		// the transaction, so the checks and the writes see one
		// state of the archive.
		$events = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, status, start_date, end_date FROM {$tables['events']}" ) as $event_row ) {
			$events[ (int) $event_row->id ] = $event_row;
		}
		// Any existing WordPress account, whatever its role, as
		// the all-history CSV and the History entries assign
		// control already allow: history can predate onboarding,
		// and an account made from a history entry is a
		// Subscriber until then, so a role test here would
		// refuse the people this tool is for. The administrator
		// typed the ID and the dry run is the check.
		$display_names = array();
		foreach ( (array) $wpdb->get_results( "SELECT ID, display_name FROM {$wpdb->users}" ) as $user_row ) {
			$display_names[ (int) $user_row->ID ] = (string) $user_row->display_name;
		}
		// The whole catalogue, active and archived, by
		// normalised name: an archived character is exactly
		// what a historical entry is likely to name.
		$catalogue = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, character_name, franchise FROM {$tables['characters']}" ) as $character_row ) {
			$normalised = self::normalise_name( $character_row->character_name );
			if ( '' !== $normalised ) {
				$catalogue[ $normalised ][] = $character_row;
			}
		}
		// Who is already recorded at each event, three ways, so
		// a duplicate is judged the same whichever side carries
		// the account: by account, by normalised name on a
		// text-only entry, and by normalised name on any entry.
		$recorded_users    = array();
		$recorded_text     = array();
		$recorded_names    = array();
		$dedupe_keys       = array();
		foreach ( (array) $wpdb->get_results( "SELECT event_id, user_id, person_name, dedupe_key FROM {$tables['history']}" ) as $entry ) {
			$dedupe_keys[ (string) $entry->dedupe_key ] = true;
			if ( (int) $entry->user_id ) {
				$recorded_users[ (int) $entry->event_id . '|' . (int) $entry->user_id ] = true;
			}
			$normalised = self::normalise_name( $entry->person_name );
			if ( '' !== $normalised ) {
				$recorded_names[ (int) $entry->event_id . '|' . $normalised ] = true;
				if ( ! (int) $entry->user_id ) {
					$recorded_text[ (int) $entry->event_id . '|' . $normalised ] = true;
				}
			}
		}

		$inserts       = array();
		$error_lines   = array();
		$warning_lines = array();
		$skip_lines    = array();
		$detail_lines  = array();

		foreach ( $records as $record ) {
			$row_number = $record['row'];
			$problems   = array();
			if ( count( $record['data'] ) !== count( $headers ) ) {
				$error_lines[] = CEAM_Faults::tag( 'CEAM-HIST-026', sprintf( 'Row %d: wrong number of columns.', $row_number ) );
				continue;
			}
			$cells = array_combine( $headers, $record['data'] );
			$raw   = array();
			foreach ( $required as $column ) {
				$raw[ $column ] = trim( (string) $cells[ $column ] );
			}
			$user_id      = 0;
			$user_unknown = false;
			if ( '' !== $raw['user_id'] ) {
				if ( ! self::history_csv_digits( $raw['user_id'] ) ) {
					$problems[]   = 'user_id must be blank, 0, or a whole number';
					$user_unknown = true;
				} elseif ( 0 !== (int) $raw['user_id'] && ! isset( $display_names[ (int) $raw['user_id'] ] ) ) {
					$problems[]   = sprintf( 'user_id %d does not exist (blank or 0 for a text-only entry)', (int) $raw['user_id'] );
					$user_unknown = true;
				} else {
					$user_id = (int) $raw['user_id'];
				}
			}
			// A name typed in the file is kept as typed, because
			// it may be the name as it was at the time and the
			// account may read differently now; only a blank one
			// is filled from the account. Nothing else is taken
			// from the account, above all not its email address:
			// the user_id link already says who it is, and a
			// copied address would be a second copy of personal
			// data to go stale and to match a family by email.
			$person = sanitize_text_field( $raw['person_name'] );
			if ( '' === $raw['person_name'] && $user_id ) {
				$person = sanitize_text_field( $display_names[ $user_id ] );
			}
			if ( '' === $person && ! $user_unknown ) {
				$problems[] = $user_id ? 'person_name is blank and the account has no usable display name' : 'person_name is required when there is no user_id';
			} elseif ( '' !== $person && '' === self::normalise_name( $person ) ) {
				$problems[] = 'person_name must contain a letter or a number';
			}
			if ( self::history_csv_length( '' !== $raw['person_name'] ? $raw['person_name'] : $person ) > 200 ) {
				$problems[] = 'person_name is longer than 200 characters';
			}
			$character = sanitize_text_field( $raw['character_name'] );
			if ( '' !== $raw['character_name'] && '' === $character ) {
				$problems[] = 'character_name could not be used (blank for none)';
			}
			if ( self::history_csv_length( $raw['character_name'] ) > 200 ) {
				$problems[] = 'character_name is longer than 200 characters';
			}
			// Historical means it happened. The event must exist
			// and carry a real start date, whose year is the
			// entry year, so an undated or planned-month event
			// cannot take attendance and a year can never
			// disagree with its event. It must also have ended,
			// judged as auto-archive and the member history
			// judge it, the end date before today, with the
			// start date standing in where no end date is
			// stored: attendance at an event still running or
			// still to come is a registration, not history,
			// whatever status the event was left in. Archived
			// is the normal case; a past event that is not
			// archived warns below rather than refusing, because
			// an event with no end date is never auto-archived
			// and an administrator may have un-archived one, and
			// this tool does not change an event's status.
			$event_id   = 0;
			$entry_year = 0;
			$event      = null;
			if ( ! self::history_csv_digits( $raw['event_id'] ) || 0 === (int) $raw['event_id'] ) {
				$problems[] = 'event_id is required (the ID column on the Events screen)';
			} elseif ( ! isset( $events[ (int) $raw['event_id'] ] ) ) {
				$problems[] = sprintf( 'event_id %d does not exist - create the archived event first, then use its ID from the Events screen', (int) $raw['event_id'] );
			} else {
				$event_id = (int) $raw['event_id'];
				$event    = $events[ $event_id ];
				$start    = self::attendance_csv_date( $event->start_date );
				$end      = self::attendance_csv_date( $event->end_date );
				if ( '' === $start ) {
					$problems[] = sprintf( 'event_id %d has no start date, so it cannot take historical attendance (undated and planned-month events have no year to record)', $event_id );
				} elseif ( false === $start || (int) substr( $start, 0, 4 ) < 1900 || (int) substr( $start, 0, 4 ) > 2100 ) {
					$problems[] = sprintf( 'event_id %d has a start date that cannot be used (the entry year must be 1900 to 2100)', $event_id );
				} elseif ( false === $end || ( '' !== $end && $end < $start ) ) {
					$problems[] = sprintf( 'event_id %d has an end date that cannot be used - correct the event first', $event_id );
				} elseif ( ( '' !== $end ? $end : $start ) >= $today ) {
					$problems[] = sprintf( 'event_id %d has not ended yet, so attendance at it is not history', $event_id );
				} else {
					$entry_year = (int) substr( $start, 0, 4 );
				}
			}
			if ( $problems ) {
				$error_lines[] = CEAM_Faults::tag( 'CEAM-HIST-026', sprintf( 'Row %d: %s.', $row_number, implode( '; ', $problems ) ) );
				continue;
			}

			// One attendance per person per event, and the entry
			// already there wins: a rich record from the MERGED
			// import or the all-history file is never thinned
			// down to four columns, even where this row names a
			// different character, and correcting it stays on
			// History entries or in the all-history file. An
			// account is judged by its ID, so two accounts that
			// share a name can both be recorded; a name decides
			// only where either side is text-only, which is what
			// makes the answer the same whichever order the rows
			// arrive in. Every usable row is remembered, added
			// or skipped, so a later row for the same person and
			// event in this file is a duplicate too and the
			// first usable row is the one that counts.
			$normalised = self::normalise_name( $person );
			$name_key   = $event_id . '|' . $normalised;
			$duplicate  = '';
			if ( $user_id && isset( $recorded_users[ $event_id . '|' . $user_id ] ) ) {
				$duplicate = sprintf( 'Row %d: duplicate skipped - the same user_id at event_id %d as an entry already recorded or an earlier row in this file; nothing was overwritten.', $row_number, $event_id );
			} elseif ( $user_id ? isset( $recorded_text[ $name_key ] ) : isset( $recorded_names[ $name_key ] ) ) {
				$duplicate = sprintf( 'Row %d: duplicate skipped - the same person_name at event_id %d as an entry already recorded or an earlier row in this file; nothing was overwritten.', $row_number, $event_id );
			}
			if ( $user_id ) {
				$recorded_users[ $event_id . '|' . $user_id ] = true;
			} else {
				$recorded_text[ $name_key ] = true;
			}
			$recorded_names[ $name_key ] = true;
			if ( '' !== $duplicate ) {
				$skip_lines[] = CEAM_Faults::tag( 'CEAM-HIST-027', $duplicate );
				continue;
			}

			if ( 'archived' !== (string) $event->status ) {
				$warning_lines[] = CEAM_Faults::tag( 'CEAM-HIST-028', sprintf( 'Row %d: warning - event_id %d has ended but is not an archived event; the entry is still added and the event is left as it is.', $row_number, $event_id ) );
			}
			// Linked only on an exact normalised name with
			// exactly one catalogue character behind it, active
			// or archived, and the franchise comes with the
			// link. This file has no franchise column to tell
			// two same-named characters apart, so an ambiguous
			// name warns and stays text only rather than
			// guessing, and a name the catalogue does not hold
			// is ordinary history and stays text only too. The
			// name as typed is stored either way, as the other
			// imports store it. No character is ever created.
			$character_id = 0;
			$franchise    = '';
			$state        = 'no character recorded';
			if ( '' !== $character ) {
				$matches = isset( $catalogue[ self::normalise_name( $character ) ] ) ? $catalogue[ self::normalise_name( $character ) ] : array();
				if ( 1 === count( $matches ) ) {
					$character_id = (int) $matches[0]->id;
					$franchise    = (string) $matches[0]->franchise;
					$state        = 'character linked to the catalogue';
				} else {
					$state = 'character text only';
					if ( count( $matches ) > 1 ) {
						$warning_lines[] = CEAM_Faults::tag( 'CEAM-HIST-028', sprintf( 'Row %d: warning - character_name matches more than one catalogue character, so it stays text only.', $row_number ) );
					}
				}
			}
			// Scoped to this tool, the event and the person, in
			// the all-history key's shape: a later MERGED
			// re-import can never claim the entry, and the
			// character is deliberately not in it, because the
			// participation is the person at the event. A key
			// already taken, an entry edited away from this
			// event keeping its key above all, is rehashed with
			// a counter rather than refused.
			$base    = 'attendance_csv|' . $event_id . '|' . ( $user_id ? 'u:' . $user_id : 'n:' . $normalised );
			$attempt = 1;
			do {
				$dedupe = md5( 1 === $attempt ? $base : $base . '|' . $attempt );
				++$attempt;
			} while ( isset( $dedupe_keys[ $dedupe ] ) );
			$dedupe_keys[ $dedupe ] = true;
			$inserts[] = array(
				'event_id'            => $event_id,
				'entry_year'          => $entry_year,
				'user_id'             => $user_id,
				'person_name'         => $person,
				'email'               => '',
				'phone'               => '',
				'facebook'            => '',
				'instagram'           => '',
				'tiktok'              => '',
				'character_id'        => $character_id,
				'character_name'      => $character,
				'character_franchise' => $franchise,
				'character_picture'   => '',
				'character_bio'       => '',
				'registration_notes'  => '',
				'dedupe_key'          => $dedupe,
				'source'              => 'attendance_csv',
				'created_at'          => $now,
				'updated_at'          => $now,
			);
			$detail_lines[] = sprintf( 'Row %d: new entry for event_id %d, %d (%s; %s).', $row_number, $event_id, $entry_year, $user_id ? 'linked to an account' : 'text-only', $state );
		}

		$summary = function( $opening ) use ( $inserts, $skip_lines, $error_lines, $warning_lines ) {
			return CEAM_Faults::tag( 'CEAM-HIST-031', sprintf( '%s %d new, %d duplicate(s) skipped, %d error row(s), %d warning(s).', $opening, count( $inserts ), count( $skip_lines ), count( $error_lines ), count( $warning_lines ) ) );
		};
		$store_report = function( $report ) use ( $error_lines, $warning_lines, $skip_lines, $detail_lines ) {
			$lines = array_merge( $error_lines, $warning_lines, $skip_lines, $detail_lines );
			if ( $lines ) {
				$report .= "\n" . implode( "\n", array_slice( $lines, 0, self::REPORT_LINE_LIMIT ) );
			}
			if ( count( $lines ) > self::REPORT_LINE_LIMIT ) {
				$report .= "\n" . CEAM_Faults::tag( 'CEAM-HIST-031', sprintf( '…and %d more line(s) not listed.', count( $lines ) - self::REPORT_LINE_LIMIT ) );
			}
			update_option( self::ATTENDANCE_REPORT_OPTION, $report, false );
		};

		if ( ! $apply ) {
			$store_report( $summary( sprintf( 'Attendance CSV dry run on %s (nothing was changed):', current_time( 'd-m-Y H:i' ) ) ) );
			$this->redirect_import( 'attendance_dry_run' );
		}
		if ( $error_lines ) {
			$wpdb->query( 'ROLLBACK' );
			$store_report( $summary( sprintf( 'Attendance CSV not applied on %s (nothing was changed - fix every error row and try again):', current_time( 'd-m-Y H:i' ) ) ) );
			$this->redirect_import( 'attendance_blocked' );
		}
		$ok = true;
		foreach ( $inserts as $insert ) {
			$ok = false !== $wpdb->insert( $tables['history'], $insert ) && $ok;
		}
		if ( ! $ok || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			$store_report( CEAM_Faults::tag( 'CEAM-HIST-030', 'The attendance CSV could not be applied and nothing was changed. Please check the error log and try again.' ) );
			$this->redirect_import( 'attendance_failed' );
		}
		$store_report( $summary( sprintf( 'Attendance CSV applied on %s:', current_time( 'd-m-Y H:i' ) ) ) );
		$this->redirect_import( 'attendance_applied' );
	}

	// ---------------------------------------------------------------
	// Member history (Q6)
	// ---------------------------------------------------------------

	/**
	 * One member's past participation, grouped by year.
	 *
	 * Two sources, both the member's own records only:
	 *
	 * - Imported history entries matched to them - by user_id
	 *   where the import matched their account, or by their
	 *   account's email address where the entry is still
	 *   text-only (so a member who joins later still sees the
	 *   history the import recorded under their email).
	 * - Their confirmed registrations on past or archived
	 *   events. Withdrawn and pending registrations are not
	 *   participation and are left out - they still show as
	 *   cards in My Registrations itself.
	 *
	 * Each item carries year, event title and character label
	 * only - never any contact data, never anyone else's record.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array Year (int, descending) => list of items with
	 *               'event' and 'character' keys.
	 */
	public static function member_history( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return array();
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$user   = get_userdata( $user_id );
		$email  = $user ? strtolower( trim( $user->user_email ) ) : '';
		$by_year = array();

		$history_rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT h.entry_year, h.character_name, h.character_franchise, c.character_name AS catalogue_name, c.franchise AS catalogue_franchise, e.title
			FROM {$tables['history']} h
			JOIN {$tables['events']} e ON e.id = h.event_id
			LEFT JOIN {$tables['characters']} c ON c.id = h.character_id
			WHERE h.user_id = %d OR ( h.user_id = 0 AND h.email <> '' AND LOWER( h.email ) = %s )
			ORDER BY h.entry_year DESC, e.title ASC, h.character_name ASC",
			$user_id,
			$email
		) );
		foreach ( (array) $history_rows as $history_row ) {
			$character = trim( (string) $history_row->character_name );
			$franchise = trim( (string) $history_row->character_franchise );
			if ( '' === $character && $history_row->catalogue_name ) {
				$character = $history_row->catalogue_name;
				$franchise = (string) $history_row->catalogue_franchise;
			}
			$label = '' !== $character ? $character . ( '' !== $franchise ? ' (' . $franchise . ')' : '' ) : __( 'Character not recorded', 'cosplay-event-attendees-manager' );
			$by_year[ (int) $history_row->entry_year ][] = array( 'event' => $history_row->title, 'character' => $label );
		}

		$today = current_time( 'Y-m-d' );
		$registrations = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.id, e.title, e.start_date, e.end_date
			FROM {$tables['registrations']} r
			JOIN {$tables['events']} e ON e.id = r.event_id
			WHERE r.user_id = %d AND r.status = 'confirmed'
			AND ( e.status = 'archived' OR ( e.end_date IS NOT NULL AND e.end_date <> '0000-00-00' AND e.end_date < %s ) )
			ORDER BY e.start_date DESC, e.title ASC",
			$user_id,
			$today
		) );
		foreach ( (array) $registrations as $registration ) {
			$date = $registration->start_date ? $registration->start_date : $registration->end_date;
			if ( ! $date || '0000-00-00' === $date ) {
				continue;
			}
			$characters = $wpdb->get_results( $wpdb->prepare(
				"SELECT DISTINCT c.character_name, c.franchise FROM {$tables['daily_allocations']} da JOIN {$tables['characters']} c ON c.id = da.character_id WHERE da.registration_id = %d ORDER BY c.character_name ASC",
				$registration->id
			) );
			$labels = array();
			foreach ( (array) $characters as $character_row ) {
				$labels[] = $character_row->character_name . ( '' !== trim( (string) $character_row->franchise ) ? ' (' . $character_row->franchise . ')' : '' );
			}
			$by_year[ (int) substr( $date, 0, 4 ) ][] = array(
				'event'     => $registration->title,
				'character' => $labels ? implode( ', ', $labels ) : __( 'Character not recorded', 'cosplay-event-attendees-manager' ),
			);
		}

		krsort( $by_year );
		return $by_year;
	}

	/**
	 * The member history block (Q6), rendered on My Profile since the 0.27.0 fix round (moved from My Registrations at Simon's request):
	 * a clearly labelled section under the member's own
	 * registration cards, or nothing when they have no past
	 * participation recorded.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string HTML.
	 */
	public static function render_member_history( $user_id ) {
		$by_year = self::member_history( $user_id );
		if ( ! $by_year ) {
			return '';
		}
		$out = '<section class="ceam-my-history">';
		$out .= '<h2 class="ceam-title">' . esc_html__( 'Your history', 'cosplay-event-attendees-manager' ) . '</h2>';
		$out .= '<p>' . esc_html__( 'Your past participation, grouped by year - your registrations for events that have finished, and imported records from before this website kept registrations, shown as they were recorded at the time.', 'cosplay-event-attendees-manager' ) . '</p>';
		foreach ( $by_year as $year => $items ) {
			$out .= '<h3 class="ceam-title">' . esc_html( (string) $year ) . '</h3><ul>';
			foreach ( $items as $item ) {
				$out .= '<li><strong>' . esc_html( $item['event'] ) . '</strong> - ' . esc_html( $item['character'] ) . '</li>';
			}
			$out .= '</ul>';
		}
		$out .= '</section>';
		return $out;
	}
}
