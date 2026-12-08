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
 *   (Q5). The import NEVER sends any email — it writes rows and
 *   an import report, nothing else (Stage 6 rule).
 * - The Previous events admin screen: every archived event —
 *   imported historical events and live events that have rolled
 *   into the archive — with its type, location, dates, notes
 *   and participation counts.
 * - Auto-archive: a daily cron job, plus a lazy check when the
 *   admin loads, moves an event to Archived the day after it
 *   ends (Simon's decision, 2026-12-07 — no grace period).
 * - The freeze (Q10): while an event is archived and the
 *   "Freeze archived events" setting is on, the event, its
 *   activities and its registrations cannot be edited; the
 *   event admin's status change away from Archived is the one
 *   save allowed, because that is what un-archives it. The
 *   checks themselves live in the screens' own save handlers —
 *   they call event_is_frozen() below.
 * - The member history block appended to My Registrations
 *   (Q6): the member's own imported entries and their confirmed
 *   registrations on past or archived events, grouped by year,
 *   showing year, event and character only.
 *
 * The contact columns on a history entry (email, phone, social
 * handles) are administrator-only record data. Nothing in this
 * class — and nothing member-facing or public anywhere in the
 * plugin — renders them.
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
		add_action( 'admin_post_ceam_history_sample', array( $this, 'download_sample' ) );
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
		add_submenu_page( 'ceam-dashboard', __( 'Previous events', 'cosplay-event-attendees-manager' ), __( 'Previous events', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-previous-events', array( $this, 'render_previous_events' ) );
		add_submenu_page( 'ceam-dashboard', __( 'Historical import', 'cosplay-event-attendees-manager' ), __( 'Historical import', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-history-import', array( $this, 'render_import' ) );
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
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) );
		}
		check_admin_referer( $nonce_action );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html__( 'The database is not ready.', 'cosplay-event-attendees-manager' ) );
		}
	}

	// ---------------------------------------------------------------
	// Freeze (Q10)
	// ---------------------------------------------------------------

	/**
	 * Whether archived events are frozen (Q10).
	 *
	 * Simon's answer was Yes, so the fallback when the option
	 * has never been saved is 'yes'. No registered 'default' —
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
		return __( 'This event is archived and frozen, so it cannot be changed. Un-archive it first (Events screen — saving it with a different status), or turn off "Freeze archived events" in Settings.', 'cosplay-event-attendees-manager' );
	}

	// ---------------------------------------------------------------
	// Auto-archive
	// ---------------------------------------------------------------

	/**
	 * Archive every event that has ended.
	 *
	 * An event moves to Archived the day after its end date —
	 * the first day on which end_date is before today — with no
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
	 * is unreliable. (Was hourly until the 0.26.0 live test —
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
	 * derived from the August bank-holiday pattern — the
	 * carnival runs on the Sunday and Monday of that weekend —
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
	 * Matched by slug, so a second import — or an administrator
	 * who created the event by hand under the same title —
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
			return '—';
		}
		$parsed = DateTime::createFromFormat( '!Y-m-d', $date );
		return $parsed ? $parsed->format( 'd-m-Y' ) : $date;
	}

	/**
	 * Render the Previous events screen: every archived event,
	 * imported and auto-archived alike, with the record Simon
	 * asked for — name, type, location, date and notes (the
	 * event description) — plus how much participation each one
	 * holds.
	 *
	 * @return void
	 */
	public function render_previous_events() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) );
		}
		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'The database is not ready, so previous events are unavailable.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php else : ?>
				<p><?php esc_html_e( 'Every archived event: the historical events created by the import, and events that have rolled into the archive automatically the day after they ended. An archived event is frozen while "Freeze archived events" is on in Settings — un-archive an event on the Events screen to change it.', 'cosplay-event-attendees-manager' ); ?></p>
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
					<p><?php esc_html_e( 'No events have been archived yet. Events appear here once they are archived — by the historical import, by the automatic archive the day after an event ends, or by setting an event\'s status to Archived on the Events screen.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Type', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Location', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Dates', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Notes', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Participation', 'cosplay-event-attendees-manager' ); ?></th><th></th></tr></thead>
						<tbody>
							<?php foreach ( $events as $event ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $event->title ); ?></strong></td>
									<td><?php echo esc_html( '' !== trim( (string) $event->event_type ) ? $event->event_type : '—' ); ?></td>
									<td><?php echo esc_html( '' !== trim( (string) $event->location ) ? $event->location : '—' ); ?></td>
									<td><?php echo esc_html( $this->format_display_date( $event->start_date ) ); ?><?php if ( $event->end_date && $event->end_date !== $event->start_date ) : ?> – <?php echo esc_html( $this->format_display_date( $event->end_date ) ); ?><?php endif; ?></td>
									<td><?php echo esc_html( '' !== trim( (string) $event->description ) ? wp_trim_words( wp_strip_all_tags( $event->description ), 30, '…' ) : '—' ); ?></td>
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
										echo esc_html( $parts ? implode( ' · ', $parts ) : '—' );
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
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) );
		}
		$message = isset( $_GET['ceam_history_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_history_message'] ) ) : '';
		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Historical import', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( 'imported' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Historical import completed. Review the import report below.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'bad_file' === $message ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The CSV file could not be read, or its headers do not match the expected format. No records were imported.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'file_too_large' === $message ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The CSV file is larger than the 5 MB import limit. No records were imported.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php endif; ?>
			<?php $report = get_option( self::REPORT_OPTION ); if ( $report ) : ?>
				<div class="notice notice-info"><p><?php echo nl2br( esc_html( $report ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Import past participation from a CSV in the MERGED format of the CA - MASTER REGISTRATIONS workbook — one row per person and character, with the years they took part in the Years column. Each row becomes one archive entry per year for 2024, 2025 and 2026, attached to that year\'s historical event (created as an archived event the first time it is needed).', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'People are matched to member accounts by email address; anyone without an account becomes a text-only archive entry. Characters are matched to the catalogue, and a character that is not there yet is created as an archived catalogue entry. Contact details (email, phone, social handles) are stored on the archive entry for administrators only — they are never shown to members or the public. Importing never sends any email.', 'cosplay-event-attendees-manager' ); ?></p>
			<p><?php esc_html_e( 'A row with no Years value, or with no year in 2024–2026, is skipped and listed in the import report — nothing is imported for it. A year that cannot be used (a typo, or a year outside 2024–2026) on a row that also has usable years is flagged in the report, and the usable years are imported. Running the import again with the same file updates the existing entries instead of duplicating them.', 'cosplay-event-attendees-manager' ); ?></p>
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
	 * Normalise a name for comparison — the same rules as the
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
	 * parenthetical just repeats the franchise — the companion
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
	 * normalised name with a compatible franchise — equal after
	 * normalising, either side empty, or one side carrying the
	 * other's franchise as the name parenthetical — preferring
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
	 * titles, and this handler can never send email — there is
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
		// catalogue import — a file over 5 MB is refused up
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
					$add_reason( 'Import limit: only the first 10,000 rows were read; the rest of the file was counted as skipped.' );
				}
				continue;
			}
			if ( count( $data ) !== count( $headers ) ) {
				++$skipped;
				$add_reason( sprintf( 'Row %d: skipped — wrong number of columns.', $row_number ) );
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
				$add_reason( sprintf( 'Row %d: skipped — no name recorded.', $row_number ) );
				continue;
			}
			$years = self::parse_years( $years_raw );
			if ( ! $years['valid'] ) {
				++$skipped;
				if ( '' === trim( $years_raw ) ) {
					$add_reason( sprintf( 'Row %d (%s): skipped — no Years value.', $row_number, $name ) );
				} else {
					$add_reason( sprintf( 'Row %d (%s): skipped — no year in 2024–2026 (Years: "%s").', $row_number, $name, trim( $years_raw ) ) );
				}
				continue;
			}
			if ( $years['flagged'] ) {
				++$flagged_rows;
				$add_reason( sprintf( 'Row %d (%s): imported %s; ignored year token(s): %s.', $row_number, $name, implode( ', ', $years['valid'] ), implode( ', ', $years['flagged'] ) ) );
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
					$add_reason( sprintf( 'Row %d (%s): skipped for %d — the historical event could not be created.', $row_number, $name, $year ) );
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
						$add_reason( sprintf( 'Row %d (%s): skipped for %d — the entry could not be saved.', $row_number, $name, $year ) );
					}
				}
			}
		}
		fclose( $file );

		$report = sprintf( 'Historical import results: %d added, %d updated, %d skipped, %d row(s) with flagged year tokens.', $added, $updated, $skipped, $flagged_rows );
		if ( $reasons ) {
			$report .= "\n" . implode( "\n", $reasons );
		}
		if ( $suppressed ) {
			$report .= "\n" . sprintf( '…and %d more row(s) not listed.', $suppressed );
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
	// Member history (Q6)
	// ---------------------------------------------------------------

	/**
	 * One member's past participation, grouped by year.
	 *
	 * Two sources, both the member's own records only:
	 *
	 * - Imported history entries matched to them — by user_id
	 *   where the import matched their account, or by their
	 *   account's email address where the entry is still
	 *   text-only (so a member who joins later still sees the
	 *   history the import recorded under their email).
	 * - Their confirmed registrations on past or archived
	 *   events. Withdrawn and pending registrations are not
	 *   participation and are left out — they still show as
	 *   cards in My Registrations itself.
	 *
	 * Each item carries year, event title and character label
	 * only — never any contact data, never anyone else's record.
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
		$out .= '<p>' . esc_html__( 'Your past participation, grouped by year — your registrations for events that have finished, and imported records from before this website kept registrations, shown as they were recorded at the time.', 'cosplay-event-attendees-manager' ) . '</p>';
		foreach ( $by_year as $year => $items ) {
			$out .= '<h3>' . esc_html( (string) $year ) . '</h3><ul>';
			foreach ( $items as $item ) {
				$out .= '<li><strong>' . esc_html( $item['event'] ) . '</strong> — ' . esc_html( $item['character'] ) . '</li>';
			}
			$out .= '</ul>';
		}
		$out .= '</section>';
		return $out;
	}
}
