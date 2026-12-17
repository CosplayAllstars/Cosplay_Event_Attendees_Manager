<?php
/**
 * Administrator reporting and CSV exports (0.25.0, Stage 9).
 *
 * One Reports screen under Event Attendees holding every report in
 * this stage: a per-event planning summary, an event-versus-event
 * comparison, a member report, a character report and a proposals
 * report, plus the two CSV exports (registrations for one event,
 * and the member list). Everything here is a read-only query over
 * tables that already exist - this stage adds no tables, and the
 * database version stays 0.7.0.
 *
 * Two rules run through the whole screen, from the Stage 9 plan:
 *
 * - Reports count registrations, never attendance. There is no
 *   check-in data anywhere in the plugin, so a "confirmed"
 *   registration means the member registered and was approved -
 *   not that they turned up. The screen says so, and every figure
 *   is labelled a registration figure.
 * - Profile visibility does not filter admin reports. The public
 *   directory honours a member's visibility choice; administrators
 *   planning an event need complete counts, so - like the admin
 *   finder - these reports include private profiles. The screen
 *   says that too, so it is a decision, not an accident.
 *
 * The exports follow the catalogue export pattern exactly
 * (CEAM_Catalogue_Tools): an admin-post action, manage_options
 * plus a nonce, UTF-8 BOM, fputcsv(), download headers. Member
 * email addresses are not exported unless the "Reports & exports"
 * setting on the Settings screen is switched on (Simon's Q9
 * answer was No; the setting defaults to off). Every cell of
 * every export - the catalogue export included, via the shared
 * csv_cell() guard below - is protected against spreadsheet
 * formula injection.
 *
 * 0.26.0 (Stage 8, Q8): imported historical data counts here.
 * For an archived event, its imported history entries are
 * counted as confirmed participation in the status counts, the
 * confirmed-member count, the unique-character count and the
 * most-registered characters - in the event report and in the
 * comparison alike - and the screens say so where it happens.
 * Imported entries carry no day or activity split (the source
 * data has none), so the per-day and per-activity tables stay
 * live-registrations only, as do the cross-event character
 * report and both exports.
 *
 * 0.69.0: dashboard visits join this screen, because it is
 * already the administrators only home for figures and CSV
 * exports, and a settings screen is the wrong place for a
 * report. They are page loads, not registrations and not
 * unique visitors, and the screen says so where they are.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Reports {

	/** Option holding the Q9 setting: 'yes' or 'no', default 'no'. */
	const EMAILS_OPTION = 'ceam_reports_include_emails';

	/**
	 * Register the menu and the export handlers.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_ceam_export_event_registrations', array( $this, 'export_event_registrations' ) );
		add_action( 'admin_post_ceam_export_members', array( $this, 'export_members' ) );
		add_action( 'admin_post_ceam_export_dashboard_visits', array( $this, 'export_dashboard_visits' ) );
	}

	/**
	 * Add the Reports screen under Event Attendees.
	 *
	 * @return void
	 */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Reports', 'cosplay-event-attendees-manager' ), __( 'Reports', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-reports', array( $this, 'render' ) );
	}

	/**
	 * Whether CSV exports include member email addresses (Q9).
	 *
	 * Simon's answer was No, so the fallback when the option has
	 * never been saved is 'no'. No registered 'default' either -
	 * as with the Stage 6 and Stage 7 settings, the fallback
	 * lives here, where the value is read.
	 *
	 * @return bool
	 */
	public static function include_emails_in_exports() {
		return 'yes' === get_option( self::EMAILS_OPTION, 'no' );
	}

	/**
	 * Guard one CSV cell against spreadsheet formula injection.
	 *
	 * A cell whose first character is =, +, -, @, a tab or a
	 * carriage return can be read as a formula when the file is
	 * opened in a spreadsheet, so such cells are prefixed with a
	 * single quote, which every spreadsheet treats as "text
	 * follows". Shared by every export in the plugin, the
	 * catalogue export included (Stage 10's answer, applied here
	 * because this stage creates the other exports).
	 *
	 * @param mixed $value Cell value.
	 * @return mixed The value, prefixed when it needs to be.
	 */
	public static function csv_cell( $value ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Write one guarded CSV row.
	 *
	 * @param resource $out    Output stream.
	 * @param array    $values Cell values, in column order.
	 * @return void
	 */
	private static function csv_row( $out, array $values ) {
		fputcsv( $out, array_map( array( __CLASS__, 'csv_cell' ), $values ) );
	}

	/**
	 * The catalogue export's access pattern, unchanged: only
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

	/**
	 * Send the CSV download headers and open the output stream.
	 *
	 * @param string $filename Download filename.
	 * @return resource Output stream, with the UTF-8 BOM written.
	 */
	private function csv_start( $filename ) {
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		$out = fopen( 'php://output', 'w' );
		fputs( $out, "\xEF\xBB\xBF" );
		return $out;
	}

	// ---------------------------------------------------------------
	// Shared queries
	// ---------------------------------------------------------------

	/**
	 * All events, in date order, for the report selectors.
	 *
	 * @return array Event rows (id, title, start_date, end_date, status).
	 */
	private function get_events() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return $wpdb->get_results( "SELECT id, title, start_date, end_date, status FROM {$tables['events']} ORDER BY start_date ASC, id ASC" );
	}

	/**
	 * One event row, or null.
	 *
	 * @param int $event_id Event ID.
	 * @return object|null
	 */
	private function get_event( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, title, slug, start_date, end_date, status FROM {$tables['events']} WHERE id = %d", $event_id ) );
	}

	/**
	 * Registration counts for one event, split by status (Q5).
	 *
	 * Pending-approval and withdrawn registrations are always
	 * counted separately from confirmed ones, never lumped in.
	 *
	 * @param int $event_id Event ID.
	 * @return array confirmed, pending_approval, withdrawn counts.
	 */
	private function registration_status_counts( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$counts = array( 'confirmed' => 0, 'pending_approval' => 0, 'withdrawn' => 0 );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS total FROM {$tables['registrations']} WHERE event_id = %d GROUP BY status", $event_id ) );
		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->total;
			}
		}
		// 0.26.0 (Stage 8, Q8): an archived event's imported
		// history entries count as confirmed participation.
		if ( $this->event_is_archived( $event_id ) ) {
			$counts['confirmed'] += $this->history_entries_count( $event_id );
		}
		return $counts;
	}

	/**
	 * Whether one event is archived (0.26.0), cached per request.
	 *
	 * @param int $event_id Event ID.
	 * @return bool
	 */
	private function event_is_archived( $event_id ) {
		if ( ! isset( $this->archived_cache[ $event_id ] ) ) {
			global $wpdb;
			$tables = CEAM_Database::get_table_names();
			$this->archived_cache[ $event_id ] = 'archived' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$tables['events']} WHERE id = %d", $event_id ) );
		}
		return $this->archived_cache[ $event_id ];
	}

	/**
	 * How many imported history entries one event holds (0.26.0).
	 *
	 * @param int $event_id Event ID.
	 * @return int
	 */
	private function history_entries_count( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['history']} WHERE event_id = %d", $event_id ) );
	}

	/**
	 * The identity key a history entry counts under (0.26.0):
	 * the matched user where there is one, else the email, else
	 * the name - the same identity the import dedupes on.
	 *
	 * @param object $row History row with user_id, email, person_name.
	 * @return string
	 */
	private static function history_identity_key( $row ) {
		if ( (int) $row->user_id ) {
			return 'u' . (int) $row->user_id;
		}
		$email = strtolower( trim( (string) $row->email ) );
		if ( '' !== $email ) {
			return 'e' . $email;
		}
		return 'n' . strtolower( trim( (string) $row->person_name ) );
	}

	/**
	 * Per-event archived-status cache for event_is_archived().
	 *
	 * @var array
	 */
	private $archived_cache = array();

	/**
	 * Confirmed members for one event (distinct members with a
	 * confirmed registration - one registration per member per
	 * event, so this also equals the confirmed count; it is
	 * computed distinctly so the figure means what it says).
	 *
	 * @param int $event_id Event ID.
	 * @return int
	 */
	private function confirmed_member_count( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( ! $this->event_is_archived( $event_id ) ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$tables['registrations']} WHERE event_id = %d AND status = 'confirmed'", $event_id ) );
		}
		// 0.26.0 (Stage 8, Q8): for an archived event, count the
		// distinct participants across both sources - confirmed
		// registrations and imported history entries - keyed by
		// identity, so a person present in both counts once.
		$identities = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$tables['registrations']} WHERE event_id = %d AND status = 'confirmed'", $event_id ) ) as $user_id ) {
			$identities[ 'u' . (int) $user_id ] = true;
		}
		$history_rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, email, person_name FROM {$tables['history']} WHERE event_id = %d", $event_id ) );
		foreach ( (array) $history_rows as $history_row ) {
			$identities[ self::history_identity_key( $history_row ) ] = true;
		}
		return count( $identities );
	}

	/**
	 * Most-registered characters from one event's imported
	 * history entries (0.26.0): entries grouped by character -
	 * the catalogue name where the entry links to one - with
	 * entry counts and distinct-participant counts, in the same
	 * shape most_registered_characters() returns.
	 *
	 * @param int $event_id Event ID.
	 * @param int $limit    Maximum rows, or 0 for no limit.
	 * @return array Rows: character_name, franchise, registration_count, member_count.
	 */
	private function history_top_characters( $event_id, $limit = 0 ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( $wpdb->prepare(
			"SELECT h.character_name, h.character_franchise, h.user_id, h.email, h.person_name, c.character_name AS catalogue_name, c.franchise AS catalogue_franchise
			FROM {$tables['history']} h
			LEFT JOIN {$tables['characters']} c ON c.id = h.character_id
			WHERE h.event_id = %d",
			$event_id
		) );
		$groups = array();
		foreach ( (array) $rows as $row ) {
			$name      = trim( (string) $row->character_name );
			$franchise = trim( (string) $row->character_franchise );
			if ( '' === $name && $row->catalogue_name ) {
				$name      = $row->catalogue_name;
				$franchise = (string) $row->catalogue_franchise;
			}
			if ( '' === $name ) {
				continue;
			}
			$key = strtolower( $name ) . '|' . strtolower( $franchise );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array( 'character_name' => $name, 'franchise' => $franchise, 'registration_count' => 0, 'members' => array() );
			}
			++$groups[ $key ]['registration_count'];
			$groups[ $key ]['members'][ self::history_identity_key( $row ) ] = true;
		}
		$out = array();
		foreach ( $groups as $group ) {
			$out[] = (object) array(
				'character_name'     => $group['character_name'],
				'franchise'          => $group['franchise'],
				'registration_count' => $group['registration_count'],
				'member_count'       => count( $group['members'] ),
			);
		}
		usort( $out, array( __CLASS__, 'sort_top_characters' ) );
		return $limit > 0 ? array_slice( $out, 0, $limit ) : $out;
	}

	/**
	 * Order top-character rows: most registrations first, then
	 * name. Shared by the live and history top-character lists.
	 *
	 * @param object $a First row.
	 * @param object $b Second row.
	 * @return int
	 */
	private static function sort_top_characters( $a, $b ) {
		if ( (int) $a->registration_count === (int) $b->registration_count ) {
			return strcasecmp( $a->character_name, $b->character_name );
		}
		return (int) $a->registration_count < (int) $b->registration_count ? 1 : -1;
	}

	/**
	 * Characters per day for one event (Q1): for each date, how
	 * many distinct characters are registered, by how many
	 * distinct members, over how many daily allocations.
	 *
	 * "Registered" follows the member-facing Event Characters
	 * view exactly - confirmed registrations with active daily
	 * allocations - so the admin report and the member page agree.
	 *
	 * @param int $event_id Event ID.
	 * @return array Rows: allocation_date, character_count, member_count, allocation_count.
	 */
	private function characters_per_day( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT da.allocation_date, COUNT(DISTINCT da.character_id) AS character_count, COUNT(DISTINCT da.user_id) AS member_count, COUNT(*) AS allocation_count
			FROM {$tables['daily_allocations']} da
			JOIN {$tables['registrations']} r ON r.id = da.registration_id AND r.status = 'confirmed'
			WHERE da.event_id = %d AND da.status = 'active'
			GROUP BY da.allocation_date
			ORDER BY da.allocation_date ASC",
			$event_id
		) );
	}

	/**
	 * Characters per activity for one event (Q1), at the per-day
	 * level: every activity of the event, including ones nobody
	 * has registered for, with the distinct characters and
	 * members registered for it. This is deliberately not a fill
	 * report (Q6 was No): no capacities and no places remaining -
	 * that stays with the member-facing Event Characters page.
	 *
	 * @param int $event_id Event ID.
	 * @return array Slot rows with character_count and member_count.
	 */
	private function characters_per_activity( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT s.id AS slot_id, s.slot_date, s.slot_name, s.activity, s.start_time, s.end_time,
				COUNT(DISTINCT da.character_id) AS character_count, COUNT(DISTINCT r.user_id) AS member_count
			FROM {$tables['slots']} s
			LEFT JOIN {$tables['registration_slots']} rs ON rs.slot_id = s.id AND rs.status = 'attending'
			LEFT JOIN {$tables['registrations']} r ON r.id = rs.registration_id AND r.status = 'confirmed'
			LEFT JOIN {$tables['daily_allocations']} da ON da.registration_id = r.id AND da.allocation_date = s.slot_date AND da.status = 'active'
			WHERE s.event_id = %d
			GROUP BY s.id
			ORDER BY s.slot_date ASC, s.sort_order ASC, s.id ASC",
			$event_id
		) );
	}

	/**
	 * Most-registered characters (Q7), from active daily
	 * allocations on confirmed registrations.
	 *
	 * @param int $event_id Event ID, or 0 for all events.
	 * @param int $limit    Maximum rows, or 0 for no limit.
	 * @return array Rows: character_name, franchise, registration_count, member_count.
	 */
	private function most_registered_characters( $event_id = 0, $limit = 0 ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$sql    = "SELECT c.character_name, c.franchise, COUNT(DISTINCT da.registration_id) AS registration_count, COUNT(DISTINCT da.user_id) AS member_count
			FROM {$tables['daily_allocations']} da
			JOIN {$tables['registrations']} r ON r.id = da.registration_id AND r.status = 'confirmed'
			JOIN {$tables['characters']} c ON c.id = da.character_id
			WHERE da.status = 'active'";
		$params = array();
		if ( $event_id ) {
			$sql     .= ' AND da.event_id = %d';
			$params[] = $event_id;
		}
		$sql .= ' GROUP BY c.id ORDER BY registration_count DESC, c.character_name ASC';
		if ( $limit > 0 ) {
			$sql     .= ' LIMIT %d';
			$params[] = $limit;
		}
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params );
		}
		return $wpdb->get_results( $sql );
	}

	/**
	 * Every metric the comparison needs for one event (Q4).
	 *
	 * @param int $event_id Event ID.
	 * @return array status_counts, confirmed_members, unique_characters, per_day, top_characters.
	 */
	private function event_metrics( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$unique_characters = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT da.character_id) FROM {$tables['daily_allocations']} da JOIN {$tables['registrations']} r ON r.id = da.registration_id AND r.status = 'confirmed' WHERE da.event_id = %d AND da.status = 'active'",
			$event_id
		) );
		$top_characters = $this->most_registered_characters( $event_id, 5 );
		// 0.26.0 (Stage 8, Q8): for an archived event with
		// imported entries, merge the history into the unique
		// characters (by catalogue character) and the
		// most-registered characters (by character and
		// franchise, summing the two sources' counts).
		if ( $this->event_is_archived( $event_id ) && $this->history_entries_count( $event_id ) ) {
			$character_ids = array();
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT da.character_id FROM {$tables['daily_allocations']} da JOIN {$tables['registrations']} r ON r.id = da.registration_id AND r.status = 'confirmed' WHERE da.event_id = %d AND da.status = 'active'", $event_id ) ) as $character_id ) {
				$character_ids[ (int) $character_id ] = true;
			}
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT character_id FROM {$tables['history']} WHERE event_id = %d AND character_id > 0", $event_id ) ) as $character_id ) {
				$character_ids[ (int) $character_id ] = true;
			}
			$unique_characters = count( $character_ids );
			$merged = array();
			foreach ( array_merge( $top_characters, $this->history_top_characters( $event_id, 0 ) ) as $character ) {
				$key = strtolower( trim( $character->character_name ) ) . '|' . strtolower( trim( (string) $character->franchise ) );
				if ( ! isset( $merged[ $key ] ) ) {
					$merged[ $key ] = array( 'character_name' => $character->character_name, 'franchise' => $character->franchise, 'registration_count' => 0, 'member_count' => 0 );
				}
				$merged[ $key ]['registration_count'] += (int) $character->registration_count;
				$merged[ $key ]['member_count']       += (int) $character->member_count;
			}
			$top_characters = array();
			foreach ( $merged as $merged_row ) {
				$top_characters[] = (object) $merged_row;
			}
			usort( $top_characters, array( __CLASS__, 'sort_top_characters' ) );
			$top_characters = array_slice( $top_characters, 0, 5 );
		}
		return array(
			'status_counts'     => $this->registration_status_counts( $event_id ),
			'confirmed_members' => $this->confirmed_member_count( $event_id ),
			'unique_characters' => $unique_characters,
			'per_day'           => $this->characters_per_day( $event_id ),
			'top_characters'    => $top_characters,
		);
	}

	/**
	 * The member report rows (Q3): every CA Member, with the
	 * facts the report and the member export both show.
	 *
	 * Profile visibility is not consulted - see the class
	 * docblock. Character claims and event registrations are
	 * loaded in two batched queries, not one per member.
	 *
	 * @return array One array per member: user, name, town, postcode,
	 *               characters (names), completeness (percent),
	 *               events (titles), inactive (bool), has_profile (bool).
	 */
	private function member_rows() {
		$users = get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'orderby' => 'display_name', 'order' => 'ASC' ) );
		if ( ! $users ) {
			return array();
		}
		$ids          = array_map( function( $user ) { return (int) $user->ID; }, $users );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		$claims = array();
		$claim_rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT mc.user_id, c.character_name, c.franchise FROM {$tables['member_characters']} mc JOIN {$tables['characters']} c ON c.id = mc.character_id WHERE mc.user_id IN ({$placeholders}) ORDER BY c.character_name ASC",
			$ids
		) );
		foreach ( $claim_rows as $claim ) {
			$label = $claim->character_name;
			if ( '' !== trim( (string) $claim->franchise ) ) {
				$label .= ' (' . $claim->franchise . ')';
			}
			$claims[ (int) $claim->user_id ][] = $label;
		}

		$member_events = array();
		$event_rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.user_id, e.title FROM {$tables['registrations']} r JOIN {$tables['events']} e ON e.id = r.event_id WHERE r.user_id IN ({$placeholders}) AND r.status IN ('confirmed','pending_approval') ORDER BY e.start_date ASC, e.title ASC",
			$ids
		) );
		foreach ( $event_rows as $event_row ) {
			$member_events[ (int) $event_row->user_id ][] = $event_row->title;
		}

		$rows = array();
		foreach ( $users as $user ) {
			$completeness = CEAM_Member_Portal::get_profile_completeness( (int) $user->ID );
			$rows[] = array(
				'user'         => $user,
				'name'         => $user->display_name,
				'town'         => (string) get_user_meta( $user->ID, 'ceam_town_city', true ),
				'postcode'     => (string) get_user_meta( $user->ID, 'ceam_postcode_area', true ),
				'characters'   => isset( $claims[ (int) $user->ID ] ) ? $claims[ (int) $user->ID ] : array(),
				'completeness' => $completeness['percent'],
				'events'       => isset( $member_events[ (int) $user->ID ] ) ? $member_events[ (int) $user->ID ] : array(),
				'inactive'     => CEAM_Members::is_member_inactive( (int) $user->ID ),
				'has_profile'  => CEAM_Members::has_ceam_profile( (int) $user->ID ),
			);
		}
		return $rows;
	}

	/**
	 * Registration rows for one event, for the export (Q2): one
	 * row per registration, with the dates attended, the
	 * activities and the character chosen for each date.
	 *
	 * A registration whose member has since been deleted (an
	 * account closure keeps the registration) exports under
	 * "User N", as elsewhere in the plugin.
	 *
	 * @param int $event_id Event ID.
	 * @return array Rows: name, email, status, dates, activities, characters_by_date.
	 */
	private function event_registration_rows( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$registrations = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.id, r.user_id, r.status, u.display_name, u.user_email FROM {$tables['registrations']} r LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id WHERE r.event_id = %d ORDER BY u.display_name ASC, r.id ASC",
			$event_id
		) );
		$rows = array();
		foreach ( $registrations as $registration ) {
			$slot_status = 'withdrawn' === $registration->status ? 'withdrawn' : 'attending';
			$slots = $wpdb->get_results( $wpdb->prepare(
				"SELECT s.slot_date, s.slot_name, s.activity FROM {$tables['registration_slots']} rs JOIN {$tables['slots']} s ON s.id = rs.slot_id WHERE rs.registration_id = %d AND rs.status = %s ORDER BY s.slot_date ASC, s.sort_order ASC, s.id ASC",
				$registration->id,
				$slot_status
			) );
			$dates      = array();
			$activities = array();
			foreach ( $slots as $slot ) {
				$dates[ $slot->slot_date ] = true;
				$label = $slot->slot_name;
				if ( '' !== trim( (string) $slot->activity ) ) {
					$label .= ' (' . $slot->activity . ')';
				}
				$activities[ $label ] = true;
			}
			$allocations = $wpdb->get_results( $wpdb->prepare(
				"SELECT da.allocation_date, c.character_name, c.franchise FROM {$tables['daily_allocations']} da LEFT JOIN {$tables['characters']} c ON c.id = da.character_id WHERE da.registration_id = %d ORDER BY da.allocation_date ASC",
				$registration->id
			) );
			$characters_by_date = array();
			foreach ( $allocations as $allocation ) {
				if ( ! $allocation->character_name ) {
					continue;
				}
				$label = $allocation->allocation_date . ': ' . $allocation->character_name;
				if ( '' !== trim( (string) $allocation->franchise ) ) {
					$label .= ' (' . $allocation->franchise . ')';
				}
				$characters_by_date[] = $label;
			}
			$name = trim( (string) $registration->display_name );
			$rows[] = array(
				'name'              => '' !== $name ? $name : sprintf( 'User %d', (int) $registration->user_id ),
				'email'             => (string) $registration->user_email,
				'status'            => CEAM_Registration_Views::status_label( $registration->status ),
				'dates'             => implode( ', ', array_keys( $dates ) ),
				'activities'        => implode( '; ', array_keys( $activities ) ),
				'characters_by_date' => implode( '; ', $characters_by_date ),
			);
		}
		return $rows;
	}

	// ---------------------------------------------------------------
	// Exports
	// ---------------------------------------------------------------

	/**
	 * Export one event's registrations to CSV (Q2).
	 *
	 * @return void
	 */
	public function export_event_registrations() {
		$this->access( 'ceam_export_event_registrations' );
		$event_id = isset( $_POST['ceam_event_id'] ) ? absint( $_POST['ceam_event_id'] ) : 0;
		$event    = $event_id ? $this->get_event( $event_id ) : null;
		if ( ! $event ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Event not found.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$include_emails = self::include_emails_in_exports();
		$headers = array( 'member_name' );
		if ( $include_emails ) {
			$headers[] = 'email';
		}
		$headers = array_merge( $headers, array( 'registration_status', 'dates_attending', 'activities', 'characters_by_date' ) );
		$out = $this->csv_start( 'ceam-registrations-' . $event->slug . '.csv' );
		self::csv_row( $out, $headers );
		foreach ( $this->event_registration_rows( $event_id ) as $row ) {
			$values = array( $row['name'] );
			if ( $include_emails ) {
				$values[] = $row['email'];
			}
			$values[] = $row['status'];
			$values[] = $row['dates'];
			$values[] = $row['activities'];
			$values[] = $row['characters_by_date'];
			self::csv_row( $out, $values );
		}
		fclose( $out );
		exit;
	}

	/**
	 * Export the member list to CSV (Q3).
	 *
	 * @return void
	 */
	public function export_members() {
		$this->access( 'ceam_export_members' );
		$include_emails = self::include_emails_in_exports();
		$headers = array( 'member_name' );
		if ( $include_emails ) {
			$headers[] = 'email';
		}
		$headers = array_merge( $headers, array( 'town', 'postcode_area', 'characters_claimed', 'profile_completeness_percent', 'events_registered_for' ) );
		$out = $this->csv_start( 'ceam-members.csv' );
		self::csv_row( $out, $headers );
		foreach ( $this->member_rows() as $row ) {
			$values = array( $row['name'] );
			if ( $include_emails ) {
				$values[] = $row['user']->user_email;
			}
			$values[] = $row['town'];
			$values[] = $row['postcode'];
			$values[] = implode( '; ', $row['characters'] );
			$values[] = $row['completeness'];
			$values[] = implode( '; ', $row['events'] );
			self::csv_row( $out, $values );
		}
		fclose( $out );
		exit;
	}

	/**
	 * Export the dashboard visit counts to CSV (0.69.0).
	 *
	 * The same access pattern as every other export here:
	 * administrators only, a valid nonce and a ready
	 * database. One row per dashboard per day counted,
	 * date, dashboard key, dashboard and visits, which is
	 * everything the table holds. There is no personal data
	 * in this file to protect, because none was ever stored,
	 * but it stays an administrator download all the same.
	 * A missing table is the database not ready condition
	 * CEAM already codes, so it keeps CEAM-GEN-003 rather
	 * than inventing a code for one table.
	 *
	 * @return void
	 */
	public function export_dashboard_visits() {
		$this->access( 'ceam_export_dashboard_visits' );
		$report = CEAM_Dashboard_Visits::report();
		if ( null === $report ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The dashboard visits table is not available, so no visit figures can be exported. The dashboards themselves are unaffected.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$labels = CEAM_Dashboard_Visits::labels();
		$out    = $this->csv_start( 'ceam-dashboard-visits-' . $report['today'] . '.csv' );
		self::csv_row( $out, array( 'date', 'dashboard_key', 'dashboard', 'visits' ) );
		foreach ( $report['rows'] as $row ) {
			self::csv_row( $out, array( $row['visit_date'], $row['dashboard_key'], $labels[ $row['dashboard_key'] ], $row['visit_count'] ) );
		}
		fclose( $out );
		exit;
	}

	// ---------------------------------------------------------------
	// The Reports screen
	// ---------------------------------------------------------------

	/**
	 * A date as the site displays it, or a dash for none.
	 *
	 * @param string $date Y-m-d date, or empty.
	 * @return string
	 */
	private function format_date( $date ) {
		if ( ! $date || '0000-00-00' === $date ) {
			return '-';
		}
		return date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) );
	}

	/**
	 * An activity's label: slot name, its activity text, and its
	 * times when set - the same shape the member views use.
	 *
	 * @param object $slot Slot row with slot_name, activity, start_time, end_time.
	 * @return string
	 */
	private function slot_label( $slot ) {
		$label = $slot->slot_name;
		if ( '' !== trim( (string) $slot->activity ) ) {
			$label .= ' (' . $slot->activity . ')';
		}
		if ( $slot->start_time ) {
			$label .= ' ' . substr( $slot->start_time, 0, 5 ) . ( $slot->end_time ? ' to ' . substr( $slot->end_time, 0, 5 ) : '' );
		}
		return $label;
	}

	/**
	 * A signed difference for the comparison tables.
	 *
	 * @param int $a First event's figure.
	 * @param int $b Second event's figure.
	 * @return string e.g. "+3", "-2", "0".
	 */
	private function difference( $a, $b ) {
		$diff = (int) $b - (int) $a;
		return $diff > 0 ? '+' . $diff : (string) $diff;
	}

	/**
	 * Render the Reports screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		wp_enqueue_style( 'ceam-admin' );
		$events = array();
		if ( CEAM_DB_VERSION === get_option( 'ceam_db_version' ) ) {
			$events = $this->get_events();
		}
		$event_id   = isset( $_GET['ceam_event'] ) ? absint( $_GET['ceam_event'] ) : 0;
		$compare_a  = isset( $_GET['ceam_compare_a'] ) ? absint( $_GET['ceam_compare_a'] ) : 0;
		$compare_b  = isset( $_GET['ceam_compare_b'] ) ? absint( $_GET['ceam_compare_b'] ) : 0;
		$event      = $event_id ? $this->get_event( $event_id ) : null;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Reports', 'cosplay-event-attendees-manager' ); ?></h1>
			<div class="notice notice-info inline">
				<p><?php esc_html_e( 'Every event and member figure on this screen counts registrations, not attendance. Dashboard visits at the end of the screen are page loads, a different thing again, and say so there. A confirmed registration means a member registered and was approved - the plugin does not record who actually came, so no figure here says anything about turnout. Pending-approval and withdrawn registrations are always counted separately from confirmed ones.', 'cosplay-event-attendees-manager' ); ?></p>
				<p><?php esc_html_e( 'Profile visibility does not affect these reports: administrators see every CA Member, including members whose profile is private, because event planning needs complete counts. Per-member detail stays on the Members screen.', 'cosplay-event-attendees-manager' ); ?></p>
			</div>
			<?php if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready, so reports are unavailable.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php else : ?>
				<?php $this->render_event_report( $events, $event ); ?>
				<?php $this->render_comparison( $events, $compare_a, $compare_b ); ?>
				<?php $this->render_member_report(); ?>
				<?php $this->render_character_report(); ?>
				<?php $this->render_proposals_report(); ?>
				<?php $this->render_dashboard_visits(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The event selector used by the event report and, twice, by
	 * the comparison.
	 *
	 * @param string $field_name Select name.
	 * @param array  $events     All events.
	 * @param int    $selected   Selected event ID.
	 * @return void
	 */
	private function event_select( $field_name, $events, $selected ) {
		?>
		<select name="<?php echo esc_attr( $field_name ); ?>">
			<option value="0"><?php esc_html_e( 'Choose an event…', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( $events as $option ) : ?>
				<option value="<?php echo esc_attr( $option->id ); ?>" <?php selected( $selected, (int) $option->id ); ?>><?php echo esc_html( $option->title ); ?><?php if ( $option->start_date ) : ?> (<?php echo esc_html( $this->format_date( $option->start_date ) ); ?>)<?php endif; ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * The per-event planning summary (Q1, Q5) and its export (Q2).
	 *
	 * @param array       $events All events.
	 * @param object|null $event  The chosen event, or null.
	 * @return void
	 */
	private function render_event_report( $events, $event ) {
		?>
		<h2><?php esc_html_e( 'Event report', 'cosplay-event-attendees-manager' ); ?></h2>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="ceam-reports">
			<label><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?> <?php $this->event_select( 'ceam_event', $events, $event ? (int) $event->id : 0 ); ?></label>
			<?php submit_button( __( 'Show report', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php if ( ! $event ) : ?>
			<p><?php esc_html_e( 'Choose an event to see its planning summary: registration counts by status, the confirmed members, and which characters are registered on which day and for which activities.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<?php
		$counts   = $this->registration_status_counts( (int) $event->id );
		$per_day  = $this->characters_per_day( (int) $event->id );
		$per_activity = $this->characters_per_activity( (int) $event->id );
		?>
		<h3><?php echo esc_html( $event->title ); ?></h3>
		<p>
			<?php esc_html_e( 'Dates:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( $this->format_date( $event->start_date ) ); ?> – <?php echo esc_html( $this->format_date( $event->end_date ) ); ?>
			&middot; <?php esc_html_e( 'Status:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( ucfirst( $event->status ) ); ?>
		</p>
		<table class="widefat striped" style="max-width: 700px;">
			<thead><tr><th><?php esc_html_e( 'Registration status', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Registrations', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Confirmed', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $counts['confirmed'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Pending approval', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $counts['pending_approval'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Withdrawn', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $counts['withdrawn'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Confirmed members', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $this->confirmed_member_count( (int) $event->id ) ) ); ?></td></tr>
			</tbody>
		</table>
		<?php $history_count = $this->history_entries_count( (int) $event->id ); if ( 'archived' === $event->status && $history_count ) : ?>
			<p><?php
			// translators: %d: number of imported historical entries included in this event's confirmed figure.
			echo esc_html( sprintf( __( 'This event is archived. Its confirmed figures include %d imported historical entries (Stage 8), counted as confirmed participation. Imported entries carry no day or activity split, so the per-day and per-activity tables below cover live registrations only.', 'cosplay-event-attendees-manager' ), $history_count ) );
			?></p>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Characters per day', 'cosplay-event-attendees-manager' ); ?></h3>
		<?php if ( empty( $per_day ) ) : ?>
			<p><?php esc_html_e( 'No characters are registered for this event yet.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width: 700px;">
				<thead><tr><th><?php esc_html_e( 'Date', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Characters registered', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Members registered', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Character allocations', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $per_day as $day ) : ?>
						<tr><td><?php echo esc_html( $this->format_date( $day->allocation_date ) ); ?></td><td><?php echo esc_html( number_format_i18n( $day->character_count ) ); ?></td><td><?php echo esc_html( number_format_i18n( $day->member_count ) ); ?></td><td><?php echo esc_html( number_format_i18n( $day->allocation_count ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Characters per activity', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php esc_html_e( 'Every activity of the event, including activities nobody has registered for. This is a count of who is registered, not a fill report: capacities and places remaining are on the member-facing Event Characters page.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php if ( empty( $per_activity ) ) : ?>
			<p><?php esc_html_e( 'This event has no activities yet.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width: 900px;">
				<thead><tr><th><?php esc_html_e( 'Date', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Activity', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Characters registered', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Members registered', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $per_activity as $slot ) : ?>
						<tr><td><?php echo esc_html( $this->format_date( $slot->slot_date ) ); ?></td><td><?php echo esc_html( $this->slot_label( $slot ) ); ?></td><td><?php echo esc_html( number_format_i18n( $slot->character_count ) ); ?></td><td><?php echo esc_html( number_format_i18n( $slot->member_count ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Export registrations', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php esc_html_e( 'Download every registration for this event as a CSV: member name, registration status, dates attending, activities, and the character chosen for each date.', 'cosplay-event-attendees-manager' ); ?><?php if ( ! self::include_emails_in_exports() ) : ?> <?php esc_html_e( 'Email addresses are not included (Settings → Reports & exports).', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_export_event_registrations">
			<input type="hidden" name="ceam_event_id" value="<?php echo esc_attr( $event->id ); ?>">
			<?php wp_nonce_field( 'ceam_export_event_registrations' ); ?>
			<?php submit_button( __( 'Download registrations CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * The event-versus-event comparison (Q4).
	 *
	 * Only events already in CEAM can be compared - importing
	 * pre-CEAM history is Stage 8's job, not this stage's.
	 *
	 * @param array $events    All events.
	 * @param int   $compare_a First event ID.
	 * @param int   $compare_b Second event ID.
	 * @return void
	 */
	private function render_comparison( $events, $compare_a, $compare_b ) {
		?>
		<h2><?php esc_html_e( 'Compare events', 'cosplay-event-attendees-manager' ); ?></h2>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="ceam-reports">
			<label><?php esc_html_e( 'First event', 'cosplay-event-attendees-manager' ); ?> <?php $this->event_select( 'ceam_compare_a', $events, $compare_a ); ?></label>
			<label><?php esc_html_e( 'Second event', 'cosplay-event-attendees-manager' ); ?> <?php $this->event_select( 'ceam_compare_b', $events, $compare_b ); ?></label>
			<?php submit_button( __( 'Compare', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
		$event_a = $compare_a ? $this->get_event( $compare_a ) : null;
		$event_b = $compare_b ? $this->get_event( $compare_b ) : null;
		if ( ! $event_a || ! $event_b ) {
			?>
			<p><?php esc_html_e( 'Choose two events to compare their registration figures side by side. Only events recorded in this plugin can be compared.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php
			return;
		}
		if ( (int) $event_a->id === (int) $event_b->id ) {
			?>
			<p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-013', __( 'Choose two different events to compare.', 'cosplay-event-attendees-manager' ) ) ); ?></p>
			<?php
			return;
		}
		$metrics_a = $this->event_metrics( (int) $event_a->id );
		$metrics_b = $this->event_metrics( (int) $event_b->id );
		$measures = array(
			__( 'Confirmed registrations', 'cosplay-event-attendees-manager' )   => array( $metrics_a['status_counts']['confirmed'], $metrics_b['status_counts']['confirmed'] ),
			__( 'Pending approval registrations', 'cosplay-event-attendees-manager' ) => array( $metrics_a['status_counts']['pending_approval'], $metrics_b['status_counts']['pending_approval'] ),
			__( 'Withdrawn registrations', 'cosplay-event-attendees-manager' )  => array( $metrics_a['status_counts']['withdrawn'], $metrics_b['status_counts']['withdrawn'] ),
			__( 'Confirmed members', 'cosplay-event-attendees-manager' )        => array( $metrics_a['confirmed_members'], $metrics_b['confirmed_members'] ),
			__( 'Unique characters registered', 'cosplay-event-attendees-manager' ) => array( $metrics_a['unique_characters'], $metrics_b['unique_characters'] ),
		);
		?>
		<table class="widefat striped" style="max-width: 900px;">
			<thead><tr><th><?php esc_html_e( 'Measure', 'cosplay-event-attendees-manager' ); ?></th><th><?php echo esc_html( $event_a->title ); ?></th><th><?php echo esc_html( $event_b->title ); ?></th><th><?php esc_html_e( 'Difference', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $measures as $label => $pair ) : ?>
					<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( number_format_i18n( $pair[0] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $pair[1] ) ); ?></td><td><?php echo esc_html( $this->difference( $pair[0], $pair[1] ) ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( ( 'archived' === $event_a->status && $this->history_entries_count( (int) $event_a->id ) ) || ( 'archived' === $event_b->status && $this->history_entries_count( (int) $event_b->id ) ) ) : ?>
			<p><?php esc_html_e( 'Imported historical entries are included in the confirmed figures for the archived event above (Stage 8), counted as confirmed participation.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Characters per day', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php esc_html_e( 'Days are lined up by position - day 1 against day 1 - because the two events fall on different dates.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php $day_count = max( count( $metrics_a['per_day'] ), count( $metrics_b['per_day'] ) ); ?>
		<?php if ( ! $day_count ) : ?>
			<p><?php esc_html_e( 'Neither event has any characters registered yet.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width: 900px;">
				<thead><tr><th><?php esc_html_e( 'Day', 'cosplay-event-attendees-manager' ); ?></th><th><?php echo esc_html( $event_a->title ); ?></th><th><?php esc_html_e( 'Characters', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Members', 'cosplay-event-attendees-manager' ); ?></th><th><?php echo esc_html( $event_b->title ); ?></th><th><?php esc_html_e( 'Characters', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Members', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php for ( $i = 0; $i < $day_count; $i++ ) : $day_a = isset( $metrics_a['per_day'][ $i ] ) ? $metrics_a['per_day'][ $i ] : null; $day_b = isset( $metrics_b['per_day'][ $i ] ) ? $metrics_b['per_day'][ $i ] : null; ?>
						<tr>
							<th scope="row"><?php echo esc_html( sprintf( __( 'Day %d', 'cosplay-event-attendees-manager' ), $i + 1 ) ); ?></th>
							<td><?php echo esc_html( $day_a ? $this->format_date( $day_a->allocation_date ) : '-' ); ?></td>
							<td><?php echo esc_html( $day_a ? number_format_i18n( $day_a->character_count ) : '-' ); ?></td>
							<td><?php echo esc_html( $day_a ? number_format_i18n( $day_a->member_count ) : '-' ); ?></td>
							<td><?php echo esc_html( $day_b ? $this->format_date( $day_b->allocation_date ) : '-' ); ?></td>
							<td><?php echo esc_html( $day_b ? number_format_i18n( $day_b->character_count ) : '-' ); ?></td>
							<td><?php echo esc_html( $day_b ? number_format_i18n( $day_b->member_count ) : '-' ); ?></td>
						</tr>
					<?php endfor; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Most-registered characters', 'cosplay-event-attendees-manager' ); ?></h3>
		<?php
		$top = array();
		foreach ( $metrics_a['top_characters'] as $character ) {
			$key = $character->character_name . '|' . $character->franchise;
			$top[ $key ] = array( 'name' => $character->character_name, 'franchise' => $character->franchise, 'a' => (int) $character->registration_count, 'b' => 0 );
		}
		foreach ( $metrics_b['top_characters'] as $character ) {
			$key = $character->character_name . '|' . $character->franchise;
			if ( ! isset( $top[ $key ] ) ) {
				$top[ $key ] = array( 'name' => $character->character_name, 'franchise' => $character->franchise, 'a' => 0, 'b' => 0 );
			}
			$top[ $key ]['b'] = (int) $character->registration_count;
		}
		uasort( $top, function( $x, $y ) { $total_x = $x['a'] + $x['b']; $total_y = $y['a'] + $y['b']; return $total_x === $total_y ? 0 : ( $total_y > $total_x ? 1 : -1 ); } );
		?>
		<?php if ( empty( $top ) ) : ?>
			<p><?php esc_html_e( 'Neither event has any characters registered yet.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width: 900px;">
				<thead><tr><th><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?></th><th><?php echo esc_html( $event_a->title ); ?></th><th><?php echo esc_html( $event_b->title ); ?></th><th><?php esc_html_e( 'Difference', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $top as $row ) : ?>
						<tr><td><strong><?php echo esc_html( $row['name'] ); ?></strong><?php if ( '' !== $row['franchise'] ) : ?> (<?php echo esc_html( $row['franchise'] ); ?>)<?php endif; ?></td><td><?php echo esc_html( number_format_i18n( $row['a'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $row['b'] ) ); ?></td><td><?php echo esc_html( $this->difference( $row['a'], $row['b'] ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	/**
	 * The member report (Q3) and its export.
	 *
	 * The per-member management detail - editing, status changes,
	 * closure - stays on the Members screen (Stage 4); this is
	 * the reporting view over the same members, and the screen
	 * links across.
	 *
	 * @return void
	 */
	private function render_member_report() {
		$counts = CEAM_Members::get_member_counts();
		$rows   = $this->member_rows();
		?>
		<h2><?php esc_html_e( 'Members', 'cosplay-event-attendees-manager' ); ?></h2>
		<table class="widefat striped" style="max-width: 700px;">
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'CA Members', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $counts['total'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Members with a CEAM profile', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $counts['with_profile'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Members without a CEAM profile', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $counts['total'] - $counts['with_profile'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Inactive members', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $counts['inactive'] ) ); ?></td></tr>
			</tbody>
		</table>
		<p><?php esc_html_e( 'Every CA Member is listed, whatever their profile visibility. To edit a member, change their status or close an account, use the', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members' ) ); ?>"><?php esc_html_e( 'Members screen', 'cosplay-event-attendees-manager' ); ?></a>.</p>
		<?php if ( empty( $rows ) ) : ?>
			<p><?php esc_html_e( 'There are no CA Members yet.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Town', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Postcode area', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Characters claimed', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Profile completeness', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Events registered for', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><strong><?php echo esc_html( $row['name'] ); ?></strong><?php if ( $row['inactive'] ) : ?> <span class="description">(<?php esc_html_e( 'inactive', 'cosplay-event-attendees-manager' ); ?>)</span><?php endif; ?></td>
							<td><?php echo esc_html( '' !== $row['town'] ? $row['town'] : '-' ); ?></td>
							<td><?php echo esc_html( '' !== $row['postcode'] ? $row['postcode'] : '-' ); ?></td>
							<td><?php echo esc_html( $row['characters'] ? implode( ', ', $row['characters'] ) : '-' ); ?></td>
							<td><?php echo esc_html( sprintf( '%d%%', $row['completeness'] ) ); ?></td>
							<td><?php echo esc_html( $row['events'] ? implode( ', ', $row['events'] ) : '-' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Export members', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php esc_html_e( 'Download the member list as a CSV: name, town, postcode area, characters claimed, profile completeness and events registered for.', 'cosplay-event-attendees-manager' ); ?><?php if ( ! self::include_emails_in_exports() ) : ?> <?php esc_html_e( 'Email addresses are not included (Settings → Reports & exports).', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_export_members">
			<?php wp_nonce_field( 'ceam_export_members' ); ?>
			<?php submit_button( __( 'Download members CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * The character report (Q7): most-registered characters
	 * across all events, and wanted characters nobody has
	 * claimed or registered as.
	 *
	 * @return void
	 */
	private function render_character_report() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$most_registered = $this->most_registered_characters( 0, 0 );
		$wanted_unclaimed = $wpdb->get_results(
			"SELECT c.character_name, c.franchise, c.status FROM {$tables['characters']} c
			WHERE c.is_wanted = 1
			AND NOT EXISTS (SELECT 1 FROM {$tables['member_characters']} mc WHERE mc.character_id = c.id)
			AND NOT EXISTS (SELECT 1 FROM {$tables['daily_allocations']} da WHERE da.character_id = c.id AND da.status = 'active')
			ORDER BY c.franchise ASC, c.character_name ASC"
		);
		?>
		<h2><?php esc_html_e( 'Characters', 'cosplay-event-attendees-manager' ); ?></h2>
		<h3><?php esc_html_e( 'Most-registered characters', 'cosplay-event-attendees-manager' ); ?></h3>
		<?php if ( empty( $most_registered ) ) : ?>
			<p><?php esc_html_e( 'No characters have been registered for any event yet.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width: 900px;">
				<thead><tr><th><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Franchise', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Registrations', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Members', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $most_registered as $character ) : ?>
						<tr><td><strong><?php echo esc_html( $character->character_name ); ?></strong></td><td><?php echo esc_html( $character->franchise ); ?></td><td><?php echo esc_html( number_format_i18n( $character->registration_count ) ); ?></td><td><?php echo esc_html( number_format_i18n( $character->member_count ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Wanted characters nobody has claimed', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php esc_html_e( 'Characters marked as wanted in the catalogue that no member claims they can portray, and nobody has registered as. A gap here is a character the group would like at events but currently has nobody for.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php if ( empty( $wanted_unclaimed ) ) : ?>
			<p><?php esc_html_e( 'Every wanted character has been claimed by at least one member or registered for an event.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width: 900px;">
				<thead><tr><th><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Franchise', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Catalogue status', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $wanted_unclaimed as $character ) : ?>
						<tr><td><strong><?php echo esc_html( $character->character_name ); ?></strong></td><td><?php echo esc_html( $character->franchise ); ?></td><td><?php echo esc_html( ucfirst( $character->status ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	/**
	 * The proposals report (Q8): outcome counts overall, and
	 * received/approved/rejected by month.
	 *
	 * Outcomes are the proposals' current statuses, grouped by
	 * the month the proposal was received - a proposal's status
	 * can change later (a revoked proposal returns to pending),
	 * and there is no status-change history to report from.
	 *
	 * @return void
	 */
	private function render_proposals_report() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$totals = array( 'pending' => 0, 'approved' => 0, 'rejected' => 0 );
		foreach ( $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$tables['proposals']} GROUP BY status" ) as $row ) {
			if ( isset( $totals[ $row->status ] ) ) {
				$totals[ $row->status ] = (int) $row->total;
			}
		}
		$by_month = $wpdb->get_results(
			"SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS received,
				SUM(status = 'approved') AS approved, SUM(status = 'rejected') AS rejected, SUM(status = 'pending') AS pending
			FROM {$tables['proposals']}
			GROUP BY month
			ORDER BY month DESC"
		);
		?>
		<h2><?php esc_html_e( 'Character proposals', 'cosplay-event-attendees-manager' ); ?></h2>
		<table class="widefat striped" style="max-width: 700px;">
			<thead><tr><th><?php esc_html_e( 'Outcome', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Proposals', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Received', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( array_sum( $totals ) ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Approved', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $totals['approved'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Rejected', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $totals['rejected'] ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Still pending', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $totals['pending'] ) ); ?></td></tr>
			</tbody>
		</table>
		<h3><?php esc_html_e( 'Proposals by month', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php esc_html_e( 'Grouped by the month each proposal was received, showing its current outcome. Outcomes can change later - a revoked proposal returns to pending - and no earlier outcome is kept, so past months can change.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php if ( empty( $by_month ) ) : ?>
			<p><?php esc_html_e( 'No character proposals have been received yet.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped" style="max-width: 900px;">
				<thead><tr><th><?php esc_html_e( 'Month', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Received', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Approved', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Rejected', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Still pending', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $by_month as $month ) : ?>
						<tr><td><?php echo esc_html( date_i18n( 'F Y', strtotime( $month->month . '-01 12:00:00' ) ) ); ?></td><td><?php echo esc_html( number_format_i18n( $month->received ) ); ?></td><td><?php echo esc_html( number_format_i18n( $month->approved ) ); ?></td><td><?php echo esc_html( number_format_i18n( $month->rejected ) ); ?></td><td><?php echo esc_html( number_format_i18n( $month->pending ) ); ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	/**
	 * One leading console sentence for a window (0.69.0).
	 *
	 * Consoles only, never the For Fun hub, a For Fun page or the index. A
	 * tie is said as a tie, and an empty window says nothing
	 * has been counted, so the screen never names a winner
	 * the figures do not support.
	 *
	 * @param array  $report Report from CEAM_Dashboard_Visits.
	 * @param string $window last_30 or all_time.
	 * @param string $label  Plain window label.
	 * @return string
	 */
	private function visit_leader_text( $report, $window, $label ) {
		$labels  = CEAM_Dashboard_Visits::labels();
		$leaders = CEAM_Dashboard_Visits::leaders( $report['totals'], $window );
		if ( ! $leaders ) {
			return sprintf(
				/* translators: %s: window, such as the last 30 days. */
				__( 'No console visits counted %s yet.', 'cosplay-event-attendees-manager' ),
				$label
			);
		}
		$names = array();
		foreach ( $leaders as $key ) {
			$names[] = $labels[ $key ];
		}
		$count = number_format_i18n( $report['totals'][ $leaders[0] ][ $window ] );
		if ( 1 === count( $leaders ) ) {
			return sprintf(
				/* translators: 1: window, 2: dashboard name, 3: visits. */
				__( 'Leading console %1$s: %2$s, %3$s visits.', 'cosplay-event-attendees-manager' ),
				$label,
				$names[0],
				$count
			);
		}
		return sprintf(
			/* translators: 1: window, 2: dashboard names, 3: visits each. */
			__( 'Leading consoles %1$s, tied: %2$s, %3$s visits each.', 'cosplay-event-attendees-manager' ),
			$label,
			implode( ', ', $names ),
			$count
		);
	}

	/**
	 * The dashboard visits report (0.69.0).
	 *
	 * Plain WordPress, administrators only through the
	 * Reports screen gate above, and no chart library: a
	 * totals table with a simple bar beside the all time
	 * figure shows which dashboard wins at a glance, and
	 * the daily table under it is the evidence. The wording
	 * is the honest part and is not decoration. These are
	 * visits or page loads, never unique visitors, the
	 * windows include today, and the limits are stated
	 * rather than left for a sponsor to discover.
	 *
	 * @return void
	 */
	private function render_dashboard_visits() {
		$labels = CEAM_Dashboard_Visits::labels();
		$report = CEAM_Dashboard_Visits::report();
		?>
		<h2 id="ceam-dashboard-visits"><?php esc_html_e( 'Dashboard visits', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Page loads for the For Fun hub and its pages, the dashboards index and each console, counted by CEAM because those pages are served without the theme and site analytics probably never see them. One count per dashboard per day in the site timezone, and nothing else: no cookies, no IP addresses, no user agents, no referrers, no member tracking and no row per visit. These are visits or page loads, never unique visitors: without tracking CEAM cannot know how many people they were, so please do not quote them as people.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><?php esc_html_e( 'Only a served page counts, never a switched off console, a missing page, a database not ready answer or a HEAD check. Obvious bots and health checks are skipped without storing anything about them, and logged in administrators are not counted unless Settings says otherwise, so testing does not inflate the figures. The limits, plainly: some bots will still count, some real loads may be answered by a cache before CEAM sees them, and one person reloading a console counts every time. Last 7 days and last 30 days are calendar days including today.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php if ( null === $report ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The dashboard visits table is not available, so no visit figures can be shown. The dashboards themselves are unaffected. Check the database and reload this screen.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php return; ?>
		<?php endif; ?>
		<?php if ( ! CEAM_Dashboard_Visits::counter_enabled() ) : ?>
			<p><strong><?php esc_html_e( 'The visit counter is switched off in Settings, so no new visits are being counted. Figures already counted stay below.', 'cosplay-event-attendees-manager' ); ?></strong></p>
		<?php endif; ?>
		<p><strong><?php echo esc_html( $this->visit_leader_text( $report, 'last_30', __( 'in the last 30 days', 'cosplay-event-attendees-manager' ) ) ); ?></strong><br><strong><?php echo esc_html( $this->visit_leader_text( $report, 'all_time', __( 'since counting began', 'cosplay-event-attendees-manager' ) ) ); ?></strong></p>
		<?php
		$busiest = 0;
		$overall = array( 'today' => 0, 'last_7' => 0, 'last_30' => 0, 'all_time' => 0 );
		foreach ( $report['totals'] as $total ) {
			$busiest = max( $busiest, $total['all_time'] );
			foreach ( $overall as $window => $sum ) {
				$overall[ $window ] = $sum + $total[ $window ];
			}
		}
		?>
		<table class="widefat striped" style="max-width: 1000px;">
			<thead><tr><th><?php esc_html_e( 'Page', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Today', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Last 7 days', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Last 30 days', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'All time', 'cosplay-event-attendees-manager' ); ?></th><th style="width: 30%;"><?php esc_html_e( 'All time, compared with the busiest page', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $labels as $key => $label ) : ?>
					<?php $total = $report['totals'][ $key ]; ?>
					<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( number_format_i18n( $total['today'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $total['last_7'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $total['last_30'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $total['all_time'] ) ); ?></td><td><span aria-hidden="true" style="display: block; height: 1em; background: #2271b1; width: <?php echo esc_attr( $busiest ? (int) round( $total['all_time'] * 100 / $busiest ) : 0 ); ?>%;"></span></td></tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot><tr><th scope="row"><?php esc_html_e( 'All counted pages', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( number_format_i18n( $overall['today'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $overall['last_7'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $overall['last_30'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $overall['all_time'] ) ); ?></td><td></td></tr></tfoot>
		</table>
		<h3><?php esc_html_e( 'Visits by day, last 30 days', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php esc_html_e( 'Newest first, in the site timezone, with quiet days shown as zeros rather than left out. The CSV below carries every day counted, not only these 30.', 'cosplay-event-attendees-manager' ); ?></p>
		<div style="overflow-x: auto;">
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Date', 'cosplay-event-attendees-manager' ); ?></th><?php foreach ( $labels as $label ) : ?><th><?php echo esc_html( $label ); ?></th><?php endforeach; ?><th><?php esc_html_e( 'Total', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( array_reverse( $report['dates'] ) as $date ) : ?>
					<tr><th scope="row"><?php echo esc_html( $this->format_date( $date ) ); ?></th><?php foreach ( $labels as $key => $label ) : ?><?php unset( $label ); ?><td><?php echo esc_html( number_format_i18n( $report['daily'][ $date ][ $key ] ) ); ?></td><?php endforeach; ?><td><?php echo esc_html( number_format_i18n( array_sum( $report['daily'][ $date ] ) ) ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<h3><?php esc_html_e( 'Export dashboard visits', 'cosplay-event-attendees-manager' ); ?></h3>
		<p><?php esc_html_e( 'Download every day counted as a CSV: date, dashboard key, dashboard and visits. That is everything the counter holds, so the file carries no personal data.', 'cosplay-event-attendees-manager' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_export_dashboard_visits">
			<?php wp_nonce_field( 'ceam_export_dashboard_visits' ); ?>
			<?php submit_button( __( 'Download dashboard visits CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
	}
}
