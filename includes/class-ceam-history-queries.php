<?php
/**
 * Member history queries (0.76.0).
 *
 * A private route for an active CEAM member to say that the
 * history on My Profile is missing or wrong, and a plain
 * WordPress admin inbox in which an administrator decides
 * what, if anything, changes. The member never edits history,
 * never sees a text-only entry or another person's record and
 * cannot attach a file in this first version. A query changes
 * no profile by itself.
 *
 * Two additive tables hold the query and an append-only log.
 * Every member submission, member follow-up and administrator
 * decision is logged with its actor and time. Administrator
 * notes in this module are member-facing by design: there is
 * no internal note field to leak by mistake. The member sees
 * Cosplay Allstars, never which administrator acted.
 *
 * History-changing decisions run in one transaction and read
 * the query, account and history again under lock. Email alone
 * never links anybody: families share addresses. A text-only
 * entry is linked only when an administrator chooses that exact
 * entry, and adding attendance where a same-event text-only
 * entry shares only the account email needs a tick saying the
 * matches were checked and none is this member.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_History_Queries {

	/** Default-on switch for new member queries. */
	const ENABLED_OPTION = 'ceam_history_queries_enabled';

	/** Open queries one member may hold at once. */
	const MAX_OPEN_OPTION = 'ceam_history_queries_max_open';

	/** Queries one member may submit in a site-local day. */
	const PER_DAY_OPTION = 'ceam_history_queries_per_day';

	/** Months a closed query is kept before manual purge review. */
	const RETENTION_OPTION = 'ceam_history_queries_retention_months';

	/** Longest member message, follow-up or administrator note. */
	const MESSAGE_LIMIT = 1000;

	/**
	 * Register the member handlers, admin inbox and privacy routes.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_post_ceam_history_query_submit', array( __CLASS__, 'handle_submit' ) );
		add_action( 'admin_post_ceam_history_query_reply', array( __CLASS__, 'handle_reply' ) );
		add_action( 'admin_post_ceam_history_query_admin', array( __CLASS__, 'handle_admin' ) );
		add_action( 'admin_post_ceam_history_query_purge', array( __CLASS__, 'handle_purge' ) );
		// CEAM account closure and a WordPress user deletion both
		// end in wp_delete_user(), so this one hook covers both.
		add_action( 'deleted_user', array( __CLASS__, 'handle_deleted_user' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Add the inbox under Event Attendees.
	 *
	 * @return void
	 */
	public static function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'History queries', 'cosplay-event-attendees-manager' ), __( 'History queries', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-history-queries', array( __CLASS__, 'render_admin' ) );
	}

	// ---------------------------------------------------------------
	// Settings and labels
	// ---------------------------------------------------------------

	/** Whether new queries may be submitted. Existing ones stay visible. */
	public static function enabled() {
		return 'no' !== get_option( self::ENABLED_OPTION, 'yes' );
	}

	/**
	 * One clamped whole-number setting, default applied where read.
	 *
	 * @param string $option  Option name.
	 * @param int    $default Default.
	 * @param int    $min     Smallest usable value.
	 * @param int    $max     Largest usable value.
	 * @return int
	 */
	private static function int_setting( $option, $default, $min, $max ) {
		$value = get_option( $option, '' );
		if ( '' === $value || ! is_scalar( $value ) || ! preg_match( '/^[0-9]+$/', (string) $value ) ) {
			return $default;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	/** Open queries per member, 5 by default. */
	public static function max_open() {
		return self::int_setting( self::MAX_OPEN_OPTION, 5, 1, 50 );
	}

	/** Submissions per member per site-local day, 5 by default. */
	public static function per_day() {
		return self::int_setting( self::PER_DAY_OPTION, 5, 1, 50 );
	}

	/** Closed-query retention in months, 24 by default. */
	public static function retention_months() {
		return self::int_setting( self::RETENTION_OPTION, 24, 1, 240 );
	}

	/**
	 * The query types. Structural, not a setting: each one maps
	 * to a decision the inbox can actually make.
	 *
	 * @return array Key => label.
	 */
	private static function types() {
		return array(
			'missing_attendance' => __( 'Missing attendance', 'cosplay-event-attendees-manager' ),
			'wrong_character'    => __( 'Wrong character', 'cosplay-event-attendees-manager' ),
			'wrong_year'         => __( 'Wrong year or event', 'cosplay-event-attendees-manager' ),
			'not_linked'         => __( 'My history is not linked to me', 'cosplay-event-attendees-manager' ),
			'other'              => __( 'Something else', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Statuses. Declined is stored plainly and shown to the
	 * member as Not changed, with the administrator's note.
	 *
	 * @return array Key => label.
	 */
	private static function statuses() {
		return array(
			'received'   => __( 'Received', 'cosplay-event-attendees-manager' ),
			'needs_info' => __( 'Needs more information', 'cosplay-event-attendees-manager' ),
			'sorted'     => __( 'Sorted', 'cosplay-event-attendees-manager' ),
			'declined'   => __( 'Not changed', 'cosplay-event-attendees-manager' ),
		);
	}

	/** A type label, or the stored key where it is unknown. */
	private static function type_label( $type ) {
		$types = self::types();
		return isset( $types[ $type ] ) ? $types[ $type ] : (string) $type;
	}

	/** A status label, or the stored key where it is unknown. */
	private static function status_label( $status ) {
		$statuses = self::statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : (string) $status;
	}

	/** A log action in words both sides can read. */
	private static function action_label( $action ) {
		$labels = array(
			'submitted'         => __( 'Query sent', 'cosplay-event-attendees-manager' ),
			'member_reply'      => __( 'More information sent', 'cosplay-event-attendees-manager' ),
			'link_entry'        => __( 'History entry linked', 'cosplay-event-attendees-manager' ),
			'add_attendance'    => __( 'Attendance added', 'cosplay-event-attendees-manager' ),
			'correct_character' => __( 'Character corrected', 'cosplay-event-attendees-manager' ),
			'edit_sorted'       => __( 'History entry edited and marked sorted', 'cosplay-event-attendees-manager' ),
			'move_entry'        => __( 'History entry moved', 'cosplay-event-attendees-manager' ),
			'needs_info'        => __( 'More information asked for', 'cosplay-event-attendees-manager' ),
			'sorted'            => __( 'Marked sorted', 'cosplay-event-attendees-manager' ),
			'declined'          => __( 'Not changed', 'cosplay-event-attendees-manager' ),
		);
		return isset( $labels[ $action ] ) ? $labels[ $action ] : (string) $action;
	}

	// ---------------------------------------------------------------
	// Shared checks
	// ---------------------------------------------------------------

	/**
	 * Whether this account may use history queries: it holds
	 * the CEAM member role itself and is not inactive. A pure
	 * administrator account without the member role is refused,
	 * as agreed; administrators work the inbox instead. An
	 * administrator who is also a CEAM member passes as a member.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool
	 */
	private static function is_active_member( $user_id ) {
		$user = $user_id ? get_userdata( $user_id ) : false;
		return $user && ! CEAM_Members::is_member_inactive( $user_id ) && in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true );
	}

	/** Whether the database is at this release. */
	private static function db_ready() {
		return CEAM_DB_VERSION === get_option( 'ceam_db_version' );
	}

	/**
	 * One scalar POST value as a string, or ''.
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	private static function post_value( $key ) {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- handlers verify permission and nonce before acting; an ID may be read first only to name its nonce.
	}

	/** Character length, multibyte where available. */
	private static function text_length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $value, 'UTF-8' ) : strlen( (string) $value );
	}

	/**
	 * A name reduced for comparison, exactly as CEAM_Archive
	 * reduces one: lower case, letters and numbers only.
	 *
	 * @param string $name Raw name.
	 * @return string
	 */
	private static function normalise_name( $name ) {
		$name = strtolower( (string) $name );
		$name = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name );
		$name = preg_replace( '/\s+/', ' ', (string) $name );
		return trim( (string) $name );
	}

	/**
	 * The names an account is known by, normalised: display
	 * name and first plus last name where WordPress holds them.
	 *
	 * @param WP_User $user Account.
	 * @return string[]
	 */
	private static function member_names( $user ) {
		$names = array();
		foreach ( array( $user->display_name, trim( $user->first_name . ' ' . $user->last_name ) ) as $name ) {
			$normalised = self::normalise_name( $name );
			if ( '' !== $normalised ) {
				$names[ $normalised ] = true;
			}
		}
		return array_keys( $names );
	}

	/**
	 * One stored event date, judged rather than trusted, as the
	 * attendance CSV judges it.
	 *
	 * @param string|null $value Stored date.
	 * @return string|false Y-m-d, '' for none, false for unusable.
	 */
	private static function event_date( $value ) {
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
	 * Whether an event row may take history here: not a draft,
	 * a real start date in the history window, no unusable end
	 * date, and ended, judged as auto-archive judges it. The
	 * attendance CSV also accepts a draft because an
	 * administrator typed its ID; a member picker must not list
	 * drafts, and one rule both sides is clearer than two.
	 *
	 * @param object $event Event row.
	 * @return bool
	 */
	private static function event_is_ended( $event ) {
		if ( ! $event || ! in_array( (string) $event->status, array( 'open', 'closed', 'archived' ), true ) ) {
			return false;
		}
		$start = self::event_date( $event->start_date );
		$end   = self::event_date( $event->end_date );
		if ( '' === $start || false === $start || false === $end || ( '' !== $end && $end < $start ) ) {
			return false;
		}
		$year = (int) substr( $start, 0, 4 );
		return $year >= 1900 && $year <= 2100 && ( '' !== $end ? $end : $start ) < current_time( 'Y-m-d' );
	}

	/**
	 * Every ended dated event, newest first, minimal columns.
	 *
	 * @return object[]
	 */
	private static function ended_events() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( "SELECT id, title, status, start_date, end_date FROM {$tables['events']} WHERE status IN ('open','closed','archived') AND start_date IS NOT NULL AND start_date <> '0000-00-00' ORDER BY start_date DESC, title ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from CEAM_Database, no input.
		return array_values( array_filter( (array) $rows, array( __CLASS__, 'event_is_ended' ) ) );
	}

	/**
	 * One ended event by ID, or null. Inside a decision the row
	 * can be locked, so the dates judged are the dates written.
	 *
	 * @param int  $event_id Event ID.
	 * @param bool $lock     Lock the row for update.
	 * @return object|null
	 */
	private static function ended_event( $event_id, $lock = false ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$sql    = "SELECT id, title, status, start_date, end_date FROM {$tables['events']} WHERE id = %d" . ( $lock ? ' FOR UPDATE' : '' );
		$event  = $wpdb->get_row( $wpdb->prepare( $sql, (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above; only a fixed lock suffix varies.
		return self::event_is_ended( $event ) ? $event : null;
	}

	/** A stored datetime for display, or a dash. */
	private static function format_time( $value ) {
		$parsed = DateTime::createFromFormat( '!Y-m-d H:i:s', (string) $value );
		return $parsed ? $parsed->format( 'd-m-Y H:i' ) : '-';
	}

	/**
	 * The log rows for a set of queries, oldest first, keyed by
	 * query. No administrator identity is selected for the
	 * member; the admin screen asks for it separately.
	 *
	 * @param int[] $query_ids Query IDs.
	 * @param bool  $admin     Include the actor user ID.
	 * @return array
	 */
	private static function logs_for( $query_ids, $admin = false ) {
		$query_ids = array_values( array_filter( array_map( 'absint', (array) $query_ids ) ) );
		if ( ! $query_ids ) {
			return array();
		}
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$columns = 'id, query_id, action, actor_type, from_status, to_status, history_entry_id, event_id, note, created_at' . ( $admin ? ', actor_user_id' : '' );
		$rows    = $wpdb->get_results( "SELECT {$columns} FROM {$tables['history_query_log']} WHERE query_id IN (" . implode( ',', $query_ids ) . ') ORDER BY id ASC' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and columns fixed, IDs absint.
		$logs    = array();
		foreach ( (array) $rows as $row ) {
			$logs[ (int) $row->query_id ][] = $row;
		}
		return $logs;
	}

	/**
	 * Append one log row. The caller owns the transaction.
	 *
	 * @param int    $query_id Query ID.
	 * @param string $action   Action key.
	 * @param string $actor    member or admin.
	 * @param int    $actor_id Actor user ID.
	 * @param string $from     Status before, or ''.
	 * @param string $to       Status after.
	 * @param string $note     Member-facing note.
	 * @param int    $entry_id History entry touched, or 0.
	 * @param int    $event_id Event touched, or 0.
	 * @return bool
	 */
	private static function write_log( $query_id, $action, $actor, $actor_id, $from, $to, $note, $entry_id = 0, $event_id = 0 ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return false !== $wpdb->insert( $tables['history_query_log'], array(
			'query_id'         => (int) $query_id,
			'action'           => $action,
			'actor_type'       => $actor,
			'actor_user_id'    => (int) $actor_id,
			'from_status'      => $from,
			'to_status'        => $to,
			'history_entry_id' => (int) $entry_id,
			'event_id'         => (int) $event_id,
			'note'             => $note,
			'created_at'       => current_time( 'mysql' ),
		) );
	}

	// ---------------------------------------------------------------
	// My Profile
	// ---------------------------------------------------------------

	/**
	 * The member section under Your History (0.76.0).
	 *
	 * Rendered whether or not any history is linked yet, for
	 * the signed-in active member only, and only on their own
	 * profile: the caller is My Profile and the ID is checked
	 * again here. It selects the member's own queries and log
	 * notes, never a history contact column, a text-only entry
	 * or an administrator identity.
	 *
	 * @param int $user_id Profile owner.
	 * @return string HTML, or ''.
	 */
	public static function render_member_section( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! self::db_ready() || get_current_user_id() !== $user_id || ! self::is_active_member( $user_id ) ) {
			return '';
		}
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$queries = $wpdb->get_results( $wpdb->prepare(
			"SELECT q.id, q.query_type, q.query_year, q.event_id, q.character_name, q.message, q.status, q.created_at, e.title AS event_title
			FROM {$tables['history_queries']} q LEFT JOIN {$tables['events']} e ON e.id = q.event_id
			WHERE q.user_id = %d ORDER BY ( q.status IN ('received','needs_info') ) DESC, q.id DESC LIMIT 50",
			$user_id
		) );
		$logs = self::logs_for( wp_list_pluck( (array) $queries, 'id' ) );

		$out  = '<section class="ceam-history-queries" id="ceam-history-queries">';
		$out .= '<h2 class="ceam-title">' . esc_html__( 'Something missing or wrong?', 'cosplay-event-attendees-manager' ) . '</h2>';
		$out .= '<p>' . esc_html__( 'Tell us if your history is missing or wrong, including where nothing is linked to you yet. An administrator checks the records and makes any change, so sending this changes nothing by itself. Your queries are private to you and the administrators. Please do not include anybody else\'s contact details.', 'cosplay-event-attendees-manager' ) . '</p>';
		$out .= self::member_notice();

		if ( $queries ) {
			$out .= '<h3 class="ceam-title">' . esc_html__( 'Your history queries', 'cosplay-event-attendees-manager' ) . '</h3><ul class="ceam-history-query-list">';
			foreach ( $queries as $query ) {
				$event = $query->event_title ? $query->event_title : __( 'Event not listed or not known', 'cosplay-event-attendees-manager' );
				$out  .= '<li><p><strong>' . esc_html( self::type_label( $query->query_type ) ) . '</strong> - ' . esc_html( (string) $query->query_year ) . ' - ' . esc_html( $event );
				if ( '' !== trim( (string) $query->character_name ) ) {
					$out .= ' - ' . esc_html( $query->character_name );
				}
				$out .= '<br><strong>' . esc_html__( 'Status:', 'cosplay-event-attendees-manager' ) . '</strong> ' . esc_html( self::status_label( $query->status ) ) . ' <small>' . esc_html( sprintf( /* translators: %s: date and time sent. */ __( 'Sent %s', 'cosplay-event-attendees-manager' ), self::format_time( $query->created_at ) ) ) . '</small></p>';
				$out .= '<p>' . nl2br( esc_html( $query->message ) ) . '</p>';
				foreach ( isset( $logs[ (int) $query->id ] ) ? $logs[ (int) $query->id ] : array() as $log ) {
					if ( 'submitted' === $log->action ) {
						continue;
					}
					$who  = 'member' === $log->actor_type ? __( 'You', 'cosplay-event-attendees-manager' ) : __( 'Cosplay Allstars', 'cosplay-event-attendees-manager' );
					$out .= '<p><strong>' . esc_html( $who ) . ' - ' . esc_html( self::action_label( $log->action ) ) . '</strong> <small>' . esc_html( self::format_time( $log->created_at ) ) . '</small>';
					if ( '' !== trim( (string) $log->note ) ) {
						$out .= '<br>' . nl2br( esc_html( $log->note ) );
					}
					$out .= '</p>';
				}
				if ( 'needs_info' === $query->status ) {
					$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					$out .= '<input type="hidden" name="action" value="ceam_history_query_reply"><input type="hidden" name="query_id" value="' . esc_attr( $query->id ) . '">';
					$out .= wp_nonce_field( 'ceam_history_query_reply_' . (int) $query->id, '_wpnonce', true, false );
					$out .= '<p><label for="ceam-history-query-reply-' . esc_attr( $query->id ) . '">' . esc_html__( 'More information', 'cosplay-event-attendees-manager' ) . '</label><br><textarea id="ceam-history-query-reply-' . esc_attr( $query->id ) . '" name="message" rows="4" maxlength="' . esc_attr( self::MESSAGE_LIMIT ) . '" required></textarea><small>' . esc_html( sprintf( /* translators: %d: character limit. */ __( 'Up to %d characters. No attachments yet.', 'cosplay-event-attendees-manager' ), self::MESSAGE_LIMIT ) ) . '</small></p>';
					$out .= '<p><button type="submit" class="button button-primary ceam-button ceam-button--primary">' . esc_html__( 'Send more information', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
				}
				$out .= '</li>';
			}
			$out .= '</ul>';
		}

		if ( ! self::enabled() ) {
			$out .= '<p>' . esc_html__( 'New history queries are not open at the moment. Queries you already sent stay above.', 'cosplay-event-attendees-manager' ) . '</p></section>';
			return $out;
		}
		$out .= '<h3 class="ceam-title">' . esc_html__( 'Send a history query', 'cosplay-event-attendees-manager' ) . '</h3>';
		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out .= '<input type="hidden" name="action" value="ceam_history_query_submit">';
		$out .= wp_nonce_field( 'ceam_history_query_submit', '_wpnonce', true, false );
		$out .= '<p><label for="ceam-history-query-type">' . esc_html__( 'What is wrong?', 'cosplay-event-attendees-manager' ) . '</label><br><select id="ceam-history-query-type" name="query_type" required>';
		foreach ( self::types() as $key => $label ) {
			$out .= '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}
		$out .= '</select></p>';
		$out .= '<p><label for="ceam-history-query-year">' . esc_html__( 'Year it should be', 'cosplay-event-attendees-manager' ) . '</label><br><input id="ceam-history-query-year" name="query_year" type="number" min="1900" max="' . esc_attr( current_time( 'Y' ) ) . '" step="1" required></p>';
		$out .= '<p><label for="ceam-history-query-event">' . esc_html__( 'Event, if you know it', 'cosplay-event-attendees-manager' ) . '</label><br><select id="ceam-history-query-event" name="event_id"><option value="0">' . esc_html__( 'Not listed or not known', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::ended_events() as $event ) {
			$out .= '<option value="' . esc_attr( $event->id ) . '">' . esc_html( substr( $event->start_date, 0, 4 ) . ' - ' . $event->title ) . '</option>';
		}
		$out .= '</select><small>' . esc_html__( 'Finished events only. Choose the event it should be, so its year must match the year above, or leave it not listed and explain in your message.', 'cosplay-event-attendees-manager' ) . '</small></p>';
		$out .= '<p><label for="ceam-history-query-character">' . esc_html__( 'Character, if it applies', 'cosplay-event-attendees-manager' ) . '</label><br><input id="ceam-history-query-character" name="character_name" type="text" maxlength="200"><small>' . esc_html__( 'Plain text, as you remember it. This does not create a catalogue character.', 'cosplay-event-attendees-manager' ) . '</small></p>';
		$out .= '<p><label for="ceam-history-query-message">' . esc_html__( 'Short message', 'cosplay-event-attendees-manager' ) . '</label><br><textarea id="ceam-history-query-message" name="message" rows="5" maxlength="' . esc_attr( self::MESSAGE_LIMIT ) . '" required></textarea><small>' . esc_html( sprintf( /* translators: %d: character limit. */ __( 'What you remember and what should change, in up to %d characters. No attachments yet.', 'cosplay-event-attendees-manager' ), self::MESSAGE_LIMIT ) ) . '</small></p>';
		$out .= '<p><button type="submit" class="button button-primary ceam-button ceam-button--primary">' . esc_html__( 'Send history query', 'cosplay-event-attendees-manager' ) . '</button></p></form></section>';
		return $out;
	}

	/** The coded or success notice after a member post. */
	private static function member_notice() {
		$key = isset( $_GET['ceam_history_query'] ) && is_scalar( $_GET['ceam_history_query'] ) ? sanitize_key( wp_unslash( $_GET['ceam_history_query'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice key, mapped to fixed wording.
		$messages = array(
			'sent'    => array( 'ceam-notice--success', __( 'Thank you. Your history query has been received. Nothing has changed yet; an administrator will check the records.', 'cosplay-event-attendees-manager' ) ),
			'replied' => array( 'ceam-notice--success', __( 'Thank you. The extra information has been sent and the query is received again.', 'cosplay-event-attendees-manager' ) ),
			'invalid' => array( 'ceam-notice--error', CEAM_Faults::tag( 'CEAM-HIST-032', __( 'That history query could not be accepted. Check the type, year, finished event and message, keep the text within the limits shown, and try again. Nothing was saved.', 'cosplay-event-attendees-manager' ) ) ),
			'limited' => array( 'ceam-notice--error', CEAM_Faults::tag( 'CEAM-HIST-033', __( 'That history query was not accepted, because new queries are closed, the same query is already open, or a member limit has been reached. Nothing was saved.', 'cosplay-event-attendees-manager' ) ) ),
			'failed'  => array( 'ceam-notice--error', CEAM_Faults::tag( 'CEAM-HIST-036', __( 'The history query change could not be saved and nothing was changed. Please try again, and check the error log if it happens again.', 'cosplay-event-attendees-manager' ) ) ),
		);
		return isset( $messages[ $key ] ) ? '<p class="ceam-notice ' . esc_attr( $messages[ $key ][0] ) . '">' . esc_html( $messages[ $key ][1] ) . '</p>' : '';
	}

	/**
	 * Send a member safely back to the section they posted from.
	 *
	 * @param string $key Notice key.
	 * @return void
	 */
	private static function redirect_member( $key ) {
		$referer  = wp_get_referer();
		$redirect = wp_validate_redirect( $referer ? $referer : '', home_url( '/' ) );
		$redirect = remove_query_arg( array( 'ceam_history_query', 'action', '_wpnonce', '_wp_http_referer' ), $redirect );
		wp_safe_redirect( add_query_arg( 'ceam_history_query', $key, $redirect ) . '#ceam-history-queries' );
		exit;
	}

	/**
	 * Refuse a member handler outright, generic code only.
	 *
	 * @return void
	 */
	private static function member_access( $nonce_action ) {
		if ( ! self::is_active_member( get_current_user_id() ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ), '', array( 'response' => 403 ) );
		}
		CEAM_Faults::check_admin_referer( $nonce_action );
		if ( ! self::db_ready() ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	/**
	 * Accept one member query (0.76.0).
	 *
	 * The account row is locked inside the transaction, so two
	 * posts at once cannot pass the open, daily or duplicate
	 * checks together. The duplicate key is type, year and event
	 * where an event is known, whatever character spelling was
	 * typed, and type, year and normalised character where it is
	 * not. It is unique per member while open and cleared on
	 * closing, so the database is the backstop, not the count.
	 *
	 * @return void
	 */
	public static function handle_submit() {
		self::member_access( 'ceam_history_query_submit' );
		if ( ! self::enabled() ) {
			self::redirect_member( 'limited' );
		}
		$user_id   = get_current_user_id();
		$type      = sanitize_key( self::post_value( 'query_type' ) );
		$year_raw  = trim( self::post_value( 'query_year' ) );
		$event_raw = trim( self::post_value( 'event_id' ) );
		$character = sanitize_text_field( self::post_value( 'character_name' ) );
		$message   = sanitize_textarea_field( self::post_value( 'message' ) );
		$year      = preg_match( '/^[0-9]{4}$/', $year_raw ) ? (int) $year_raw : 0;
		$event_id  = preg_match( '/^[0-9]+$/', $event_raw ) ? (int) $event_raw : -1;
		if ( ! isset( self::types()[ $type ] ) || $year < 1900 || $year > (int) current_time( 'Y' ) || $event_id < 0 || '' === trim( $message ) || self::text_length( self::post_value( 'message' ) ) > self::MESSAGE_LIMIT || self::text_length( self::post_value( 'character_name' ) ) > 200 ) {
			self::redirect_member( 'invalid' );
		}
		if ( $event_id ) {
			$event = self::ended_event( $event_id );
			if ( ! $event || (int) substr( $event->start_date, 0, 4 ) !== $year ) {
				self::redirect_member( 'invalid' );
			}
		}
		$open_key = hash( 'sha256', $type . '|' . $year . '|' . ( $event_id ? 'e:' . $event_id : 'c:' . self::normalise_name( $character ) ) );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control, as the history CSV does.
			self::redirect_member( 'failed' );
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user_id ) ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_member( 'failed' );
		}
		// Judged again locked: the event may have been drafted,
		// moved or deleted since the check above.
		if ( $event_id ) {
			$event = self::ended_event( $event_id, true );
			if ( ! $event || (int) substr( $event->start_date, 0, 4 ) !== $year ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
				self::redirect_member( 'invalid' );
			}
		}
		$open  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['history_queries']} WHERE user_id = %d AND status IN ('received','needs_info')", $user_id ) );
		$today = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['history_queries']} WHERE user_id = %d AND created_at >= %s", $user_id, current_time( 'Y-m-d' ) . ' 00:00:00' ) );
		$same  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['history_queries']} WHERE user_id = %d AND open_key = %s", $user_id, $open_key ) );
		if ( $same || $open >= self::max_open() || $today >= self::per_day() ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_member( 'limited' );
		}
		$now      = current_time( 'mysql' );
		$inserted = $wpdb->insert( $tables['history_queries'], array(
			'user_id'        => $user_id,
			'query_type'     => $type,
			'query_year'     => $year,
			'event_id'       => $event_id,
			'character_name' => $character,
			'message'        => $message,
			'status'         => 'received',
			'open_key'       => $open_key,
			'created_at'     => $now,
			'updated_at'     => $now,
		) );
		$query_id = $inserted ? (int) $wpdb->insert_id : 0;
		if ( ! $query_id || ! self::write_log( $query_id, 'submitted', 'member', $user_id, '', 'received', '' ) || false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_member( 'failed' );
		}
		self::notify_admin( $query_id, __( 'a new history query', 'cosplay-event-attendees-manager' ) );
		self::redirect_member( 'sent' );
	}

	/**
	 * A member follow-up, only on their own needs-info query.
	 * It returns the query to Received, so it cannot be used as
	 * a general message thread or to spam the inbox.
	 *
	 * @return void
	 */
	public static function handle_reply() {
		$query_id = absint( self::post_value( 'query_id' ) );
		self::member_access( 'ceam_history_query_reply_' . $query_id );
		// The switch closes new queries only. A member asked for
		// more information can always answer the query they hold.
		$message = sanitize_textarea_field( self::post_value( 'message' ) );
		if ( '' === trim( $message ) || self::text_length( self::post_value( 'message' ) ) > self::MESSAGE_LIMIT ) {
			self::redirect_member( 'invalid' );
		}
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$user_id = get_current_user_id();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_member( 'failed' );
		}
		$query = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$tables['history_queries']} WHERE id = %d AND user_id = %d FOR UPDATE", $query_id, $user_id ) );
		if ( ! $query || 'needs_info' !== $query->status ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_member( 'invalid' );
		}
		$updated = $wpdb->update( $tables['history_queries'], array( 'status' => 'received', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $query_id ), array( '%s', '%s' ), array( '%d' ) );
		if ( false === $updated || ! self::write_log( $query_id, 'member_reply', 'member', $user_id, 'needs_info', 'received', $message ) || false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_member( 'failed' );
		}
		self::notify_admin( $query_id, __( 'more information on a history query', 'cosplay-event-attendees-manager' ) );
		self::redirect_member( 'replied' );
	}

	// ---------------------------------------------------------------
	// Email
	// ---------------------------------------------------------------

	/**
	 * Placeholders for one query, with no message text. The
	 * administrator note is added only for the member outcome.
	 *
	 * @param object $query Query row with an event title.
	 * @return array
	 */
	private static function mail_placeholders( $query ) {
		$user = get_userdata( (int) $query->user_id );
		return array(
			'{member_name}'  => $user ? $user->display_name : '',
			'{query_type}'   => self::type_label( $query->query_type ),
			'{query_year}'   => (string) $query->query_year,
			'{event_name}'   => ! empty( $query->event_title ) ? $query->event_title : __( 'Event not listed or not known', 'cosplay-event-attendees-manager' ),
			'{query_status}' => self::status_label( $query->status ),
			'{site_name}'    => (string) get_bloginfo( 'name' ),
			'{site_url}'     => home_url( '/' ),
		);
	}

	/** One query row for mail, or null. */
	private static function mail_query( $query_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return $wpdb->get_row( $wpdb->prepare( "SELECT q.id, q.user_id, q.query_type, q.query_year, q.status, e.title AS event_title FROM {$tables['history_queries']} q LEFT JOIN {$tables['events']} e ON e.id = q.event_id WHERE q.id = %d", (int) $query_id ) );
	}

	/**
	 * Alert the admin recipient, where switched on. No member
	 * message or contact detail travels; the inbox holds it.
	 *
	 * @param int    $query_id Query ID.
	 * @param string $update   What arrived, in words.
	 * @return void
	 */
	private static function notify_admin( $query_id, $update ) {
		if ( ! CEAM_Mail::type_enabled( 'history_query_admin' ) ) {
			return;
		}
		$query = self::mail_query( $query_id );
		if ( ! $query ) {
			return;
		}
		$placeholders = self::mail_placeholders( $query ) + array( '{update_type}' => $update, '{admin_link}' => admin_url( 'admin.php?page=ceam-history-queries&query_id=' . (int) $query->id ) );
		list( $subject, $body ) = CEAM_Mail::render_template( 'history_query_admin', $placeholders );
		CEAM_Mail::send( 'history_query_admin', CEAM_Mail::get_admin_recipient(), 0, $subject, $body );
	}

	/**
	 * Tell the member the outcome, where switched on.
	 *
	 * @param int    $query_id Query ID.
	 * @param string $note     Member-facing administrator note.
	 * @return bool|null Null where switched off or no account.
	 */
	private static function notify_member( $query_id, $note ) {
		if ( ! CEAM_Mail::type_enabled( 'history_query_outcome' ) ) {
			return null;
		}
		$query = self::mail_query( $query_id );
		if ( ! $query || ! get_userdata( (int) $query->user_id ) ) {
			return null;
		}
		$profile      = CEAM_Login_Box::page_url_for_shortcode( 'ceam_member_profile' );
		$placeholders = self::mail_placeholders( $query ) + array( '{profile_link}' => $profile ? $profile : home_url( '/' ), '{admin_note}' => '' !== trim( $note ) ? $note : __( 'No note was added.', 'cosplay-event-attendees-manager' ) );
		list( $subject, $body ) = CEAM_Mail::render_template( 'history_query_outcome', $placeholders );
		return CEAM_Mail::send_to_user( 'history_query_outcome', (int) $query->user_id, $subject, $body );
	}

	/** A signed fingerprint of the open query an edit form showed. */
	private static function history_edit_query_fingerprint( $query ) {
		return hash_hmac( 'sha256', wp_json_encode( array(
			(int) $query->id,
			(int) $query->user_id,
			(string) $query->status,
			isset( $query->open_key ) ? (string) $query->open_key : '',
			isset( $query->closed_at ) ? (string) $query->closed_at : '',
			(string) $query->updated_at,
		) ), wp_salt() );
	}

	/**
	 * Whether History Edit may offer its combined action for
	 * one entry: the query is open and the entry is currently
	 * linked to the query member, exactly as the query detail
	 * builds its current linked history, by stored account ID.
	 * Possible text-only matches have user_id 0, so they never
	 * qualify. A closed query never qualifies.
	 *
	 * @param int    $query_id Query ID.
	 * @param object $entry    History entry row.
	 * @return array|false Query ID and signed fingerprint, or false.
	 */
	public static function history_edit_combined_context( $query_id, $entry ) {
		if ( ! $query_id || ! $entry || (int) $entry->user_id <= 0 ) {
			return false;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$query  = $wpdb->get_row( $wpdb->prepare( "SELECT id, user_id, status, open_key, closed_at, updated_at FROM {$tables['history_queries']} WHERE id = %d", (int) $query_id ) );
		if ( ! $query || ! in_array( (string) $query->status, array( 'received', 'needs_info' ), true ) || (int) $entry->user_id !== (int) $query->user_id ) {
			return false;
		}
		return array(
			'query_id'    => (int) $query->id,
			'fingerprint' => self::history_edit_query_fingerprint( $query ),
		);
	}

	/**
	 * Save one linked History Edit, mark its open query sorted
	 * and send the outcome email (0.87.1).
	 *
	 * The caller has checked POST, manage_options, the
	 * per-entry nonce and database readiness. This method owns
	 * the transaction: the query and entry are locked and
	 * re-read, the query fingerprint and entry fingerprint
	 * must still match the form, and the entry must still be
	 * linked to the query member. CEAM_Archive applies the
	 * edit in this same transaction, so its rules cannot
	 * diverge. The query update is conditional on the status
	 * and update time first read, and the log uses the
	 * edit_sorted action with to_status sorted. Email is sent
	 * only after commit through notify_member(), so a mail
	 * failure never rolls the saved decision back.
	 *
	 * @param int    $entry_id          History entry ID.
	 * @param int    $query_id          History query ID.
	 * @param array  $input             Raw History Edit fields.
	 * @param string $entry_fingerprint Signed entry fingerprint.
	 * @param string $query_fingerprint Signed query fingerprint.
	 * @param string $raw_note          Optional member note.
	 * @return array Status, validation errors and mail state.
	 */
	public static function save_history_edit_and_mark_sorted( $entry_id, $query_id, $input, $entry_fingerprint, $query_fingerprint, $raw_note ) {
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$entry_id = (int) $entry_id;
		$query_id = (int) $query_id;
		if ( ! $entry_id || ! $query_id ) {
			return array( 'status' => 'invalid', 'errors' => array( __( 'Save, mark sorted and email is only available from an open history query for a linked entry.', 'cosplay-event-attendees-manager' ) ) );
		}
		if ( self::text_length( $raw_note ) > self::MESSAGE_LIMIT ) {
			return array( 'status' => 'invalid', 'errors' => array( sprintf( /* translators: %d: character limit. */ __( 'The note to the member must be at most %d characters. It has not been cut down.', 'cosplay-event-attendees-manager' ), self::MESSAGE_LIMIT ) ) );
		}
		$note = sanitize_textarea_field( $raw_note );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return array( 'status' => 'failed', 'errors' => array() );
		}
		$finish = function ( $status, $errors = array() ) use ( $wpdb ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return array( 'status' => $status, 'errors' => $errors );
		};
		$query = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['history_queries']} WHERE id = %d FOR UPDATE", $query_id ) );
		if ( ! $query ) {
			return $finish( 'invalid_query' );
		}
		if ( ! in_array( (string) $query->status, array( 'received', 'needs_info' ), true ) ) {
			return $finish( 'stale_query' );
		}
		if ( ! is_string( $query_fingerprint ) || ! hash_equals( self::history_edit_query_fingerprint( $query ), $query_fingerprint ) ) {
			return $finish( 'stale_query' );
		}
		$from_status = (string) $query->status;
		$user        = get_userdata( (int) $query->user_id );
		if ( $user && ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user->ID ) ) ) {
			// Cached account, row gone: as with an ordinary
			// sorted decision, the query can still be closed;
			// the email state below reports no account.
			$user = false;
		}
		$entry = $wpdb->get_row( $wpdb->prepare( "SELECT id, user_id FROM {$tables['history']} WHERE id = %d FOR UPDATE", $entry_id ) );
		if ( ! $entry ) {
			return $finish( 'missing' );
		}
		if ( (int) $entry->user_id !== (int) $query->user_id ) {
			return $finish( 'not_linked' );
		}

		$edit = CEAM_Archive::apply_history_entry_edit( $entry_id, $input, $entry_fingerprint, false );
		if ( 'stale' === $edit['status'] ) {
			return $finish( 'stale_entry' );
		}
		if ( 'invalid' === $edit['status'] ) {
			return $finish( 'invalid', $edit['errors'] );
		}
		if ( 'missing' === $edit['status'] ) {
			return $finish( 'missing' );
		}
		if ( ! in_array( $edit['status'], array( 'updated', 'unchanged' ), true ) ) {
			return $finish( 'failed' );
		}

		$query_now = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['history_queries']} WHERE id = %d FOR UPDATE", $query_id ) );
		if ( ! $query_now || ! hash_equals( self::history_edit_query_fingerprint( $query ), self::history_edit_query_fingerprint( $query_now ) ) ) {
			return $finish( 'stale_query' );
		}
		$entry_now = $wpdb->get_row( $wpdb->prepare( "SELECT id, event_id, user_id FROM {$tables['history']} WHERE id = %d FOR UPDATE", $entry_id ) );
		if ( ! $entry_now ) {
			return $finish( 'missing' );
		}
		if ( (int) $entry_now->user_id !== (int) $query->user_id ) {
			return $finish( 'not_linked' );
		}
		$now     = current_time( 'mysql' );
		$updated = $wpdb->update(
			$tables['history_queries'],
			array(
				'status'    => 'sorted',
				'open_key'  => null,
				'closed_at' => $now,
				'updated_at' => $now,
			),
			array(
				'id'         => $query_id,
				'status'     => $from_status,
				'updated_at' => (string) $query->updated_at,
			)
		);
		if ( false === $updated || 1 !== $updated ) {
			return $finish( false === $updated ? 'failed' : 'stale_query' );
		}
		if ( ! self::write_log( $query_id, 'edit_sorted', 'admin', get_current_user_id(), $from_status, 'sorted', $note, $entry_id, (int) $entry_now->event_id ) || false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return $finish( 'failed' );
		}

		if ( ! CEAM_Mail::type_enabled( 'history_query_outcome' ) ) {
			return array( 'status' => 'saved', 'mail' => 'off', 'entry_status' => $edit['status'] );
		}
		if ( ! get_userdata( (int) $query->user_id ) ) {
			return array( 'status' => 'saved', 'mail' => 'no_account', 'entry_status' => $edit['status'] );
		}
		$sent = self::notify_member( $query_id, $note );
		if ( false === $sent ) {
			return array( 'status' => 'saved', 'mail' => 'failed', 'entry_status' => $edit['status'] );
		}
		return array( 'status' => 'saved', 'mail' => null === $sent ? 'no_account' : 'sent', 'entry_status' => $edit['status'] );
	}

	// ---------------------------------------------------------------
	// Admin inbox
	// ---------------------------------------------------------------

	/** Administrator, nonce and ready database, as CEAM_Archive. */
	private static function admin_access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( $nonce_action );
		if ( ! self::db_ready() ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	/**
	 * Render the plain WordPress inbox or one query.
	 *
	 * @return void
	 */
	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		wp_enqueue_style( 'ceam-admin' );
		echo '<div class="wrap"><h1>' . esc_html__( 'History queries', 'cosplay-event-attendees-manager' ) . '</h1>';
		if ( ! self::db_ready() ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		self::admin_notices();
		$query_id = isset( $_GET['query_id'] ) && is_scalar( $_GET['query_id'] ) ? absint( wp_unslash( $_GET['query_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only administrator screen.
		if ( $query_id ) {
			self::render_admin_detail( $query_id );
		} else {
			self::render_admin_list();
		}
		echo '</div>';
	}

	/** Fixed admin notices, coded where something was refused. */
	private static function admin_notices() {
		$key      = isset( $_GET['ceam_history_query_message'] ) && is_scalar( $_GET['ceam_history_query_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_history_query_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice key.
		$messages = array(
			'saved'       => array( 'success', __( 'History query decision saved and logged.', 'cosplay-event-attendees-manager' ) ),
			'purged'      => array( 'success', __( 'Closed history queries past the retention period were deleted, with their logs.', 'cosplay-event-attendees-manager' ) ),
			'invalid'     => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-034', __( 'That history query decision was not made. The query may be closed or gone, the account, entry or finished event may no longer fit, or a required note or field may be missing. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ),
			'duplicate'   => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-035', __( 'History already covers this member and event, or a same-event text-only entry shares the account email and was not ticked as checked. Link or correct the entry that is there instead. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ),
			'failed'      => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-036', __( 'The history query change could not be saved and nothing was changed. Please try again, and check the error log if it happens again.', 'cosplay-event-attendees-manager' ) ) ),
			'purge_tick'  => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-037', __( 'Closed history queries are past the retention period. Nothing is deleted automatically; review the count and tick the box to delete those queries and their logs.', 'cosplay-event-attendees-manager' ) ) ),
			'mail_failed' => array( 'warning', CEAM_Faults::tag( 'CEAM-HIST-038', __( 'The history query decision was saved, but the member email could not be sent. Check the Mail log and the site mail setup.', 'cosplay-event-attendees-manager' ) ) ),
			'history_updated' => array( 'success', __( 'History entry updated. The query is still as it was; use its decision controls when you are ready.', 'cosplay-event-attendees-manager' ) ),
			'history_unchanged' => array( 'success', __( 'The history entry already had those details, so nothing was changed. The query is still as it was.', 'cosplay-event-attendees-manager' ) ),
			'edit_sorted_sent' => array( 'success', __( 'History entry saved, the query was marked sorted and logged, and the member outcome email was sent.', 'cosplay-event-attendees-manager' ) ),
			'edit_sorted_off' => array( 'success', __( 'History entry saved and the query was marked sorted and logged. The history query outcome email is switched off, so no email was sent.', 'cosplay-event-attendees-manager' ) ),
			'edit_sorted_no_account' => array( 'success', __( 'History entry saved and the query was marked sorted and logged. There is no member account to send the outcome email to.', 'cosplay-event-attendees-manager' ) ),
			'edit_sorted_mail_failed' => array( 'warning', CEAM_Faults::tag( 'CEAM-HIST-038', __( 'History entry saved and the query was marked sorted and logged, but the member outcome email could not be sent. Check the Mail log and the site mail setup.', 'cosplay-event-attendees-manager' ) ) ),
			'edit_sorted_refused' => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-034', __( 'That combined history edit was not made. The query may have closed or changed, or the entry may no longer be linked to its member. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ),
			'history_missing' => array( 'error', CEAM_Faults::tag( 'CEAM-HIST-039', __( 'That history entry could not be edited. It may be gone, or the event, year or text may not fit the history limits. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ),
		);
		if ( isset( $messages[ $key ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $key ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $key ][1] ) . '</p></div>';
		}
	}

	/** When a closed query falls due for retention review. */
	private static function retention_cutoff() {
		$now = new DateTimeImmutable( current_time( 'mysql' ) );
		return $now->modify( '-' . self::retention_months() . ' months' )->format( 'Y-m-d H:i:s' );
	}

	/** The inbox list, open first by default. */
	private static function render_admin_list() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$filter = isset( $_GET['ceam_history_query_status'] ) && is_scalar( $_GET['ceam_history_query_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_history_query_status'] ) ) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		if ( 'open' !== $filter && 'all' !== $filter && ! isset( self::statuses()[ $filter ] ) ) {
			$filter = 'open';
		}
		$page  = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page.
		$where = '1 = 1';
		if ( 'open' === $filter ) {
			$where = "q.status IN ('received','needs_info')";
		} elseif ( 'all' !== $filter ) {
			$where = $wpdb->prepare( 'q.status = %s', $filter );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['history_queries']} q WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed or prepared above.
		$rows  = $wpdb->get_results( $wpdb->prepare(
			"SELECT q.id, q.query_type, q.query_year, q.status, q.created_at, q.updated_at, u.display_name, e.title AS event_title
			FROM {$tables['history_queries']} q LEFT JOIN {$wpdb->users} u ON u.ID = q.user_id LEFT JOIN {$tables['events']} e ON e.id = q.event_id
			WHERE {$where} ORDER BY q.updated_at DESC, q.id DESC LIMIT 50 OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed or prepared above.
			( $page - 1 ) * 50
		) );
		echo '<p>' . esc_html__( 'Private queries from active members about their own history. A query changes nothing by itself. Email alone never links anybody, because families share addresses; every decision here is an administrator decision and is logged. Ordinary History Edit can correct an existing entry from a query without closing it. For an entry linked to the member on an open query, History Edit also offers Save, mark sorted and email as one logged decision.', 'cosplay-event-attendees-manager' ) . '</p>';
		$due = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['history_queries']} WHERE status IN ('sorted','declined') AND closed_at IS NOT NULL AND closed_at < %s", self::retention_cutoff() ) );
		if ( $due ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-HIST-037', sprintf( /* translators: %d: closed query count. */ __( '%d closed history queries are past the retention period. Nothing is deleted automatically; review the count and tick the box to delete those queries and their logs.', 'cosplay-event-attendees-manager' ), $due ) ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ceam_history_query_purge">';
			wp_nonce_field( 'ceam_history_query_purge' );
			echo '<p><label><input type="checkbox" name="confirm" value="1"> ' . esc_html__( 'I have reviewed the count. Delete the closed queries past retention and their logs.', 'cosplay-event-attendees-manager' ) . '</label> <button type="submit" class="button">' . esc_html__( 'Delete past-retention queries', 'cosplay-event-attendees-manager' ) . '</button></p></form></div>';
		}
		echo '<form method="get"><input type="hidden" name="page" value="ceam-history-queries"><p><label for="ceam-history-query-status">' . esc_html__( 'Status', 'cosplay-event-attendees-manager' ) . '</label> <select id="ceam-history-query-status" name="ceam_history_query_status">';
		$options = array( 'open' => __( 'Open', 'cosplay-event-attendees-manager' ) ) + self::statuses() + array( 'all' => __( 'All', 'cosplay-event-attendees-manager' ) );
		foreach ( $options as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $filter, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Filter', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No history queries here.', 'cosplay-event-attendees-manager' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Member', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Query', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Year and event', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Status', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Updated', 'cosplay-event-attendees-manager' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row->display_name ? $row->display_name : __( 'Account gone', 'cosplay-event-attendees-manager' ) ) . '</td><td>' . esc_html( self::type_label( $row->query_type ) ) . '</td><td>' . esc_html( $row->query_year . ' - ' . ( $row->event_title ? $row->event_title : __( 'Not listed or not known', 'cosplay-event-attendees-manager' ) ) ) . '</td><td>' . esc_html( self::status_label( $row->status ) ) . '</td><td>' . esc_html( self::format_time( $row->updated_at ) ) . '</td><td><a class="button" href="' . esc_url( admin_url( 'admin.php?page=ceam-history-queries&query_id=' . (int) $row->id ) ) . '">' . esc_html__( 'Review', 'cosplay-event-attendees-manager' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
		$base = admin_url( 'admin.php?page=ceam-history-queries&ceam_history_query_status=' . $filter );
		echo '<p>';
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1, $base ) ) . '">' . esc_html__( 'Previous', 'cosplay-event-attendees-manager' ) . '</a> ';
		}
		if ( $page * 50 < $total ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1, $base ) ) . '">' . esc_html__( 'Next', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		echo '</p>';
	}

	/**
	 * Text-only entries an administrator may want to look at:
	 * exact account email, or an exact account name ignoring
	 * letter case, then judged again normalised in PHP. Only
	 * the columns a decision needs, never phone, socials, bio
	 * or notes. A match is a suggestion, never a link.
	 *
	 * @param WP_User $user Account.
	 * @return object[] Rows with a match_reason.
	 */
	private static function text_only_matches( $user ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$email  = strtolower( trim( $user->user_email ) );
		$rows   = $wpdb->get_results( $wpdb->prepare(
			"SELECT h.id, h.event_id, h.entry_year, h.person_name, h.email, h.character_name, h.character_franchise, e.title AS event_title
			FROM {$tables['history']} h LEFT JOIN {$tables['events']} e ON e.id = h.event_id
			WHERE h.user_id = 0 AND ( ( h.email <> '' AND LOWER(TRIM(h.email)) = %s ) OR LOWER(TRIM(h.person_name)) IN (%s, %s) )
			ORDER BY h.entry_year DESC, h.id DESC LIMIT 100",
			$email,
			strtolower( trim( $user->display_name ) ),
			strtolower( trim( $user->first_name . ' ' . $user->last_name ) )
		) );
		$names = self::member_names( $user );
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$by_email = '' !== $email && strtolower( trim( (string) $row->email ) ) === $email;
			$by_name  = in_array( self::normalise_name( $row->person_name ), $names, true );
			if ( $by_email || $by_name ) {
				$row->match_reason = $by_email && $by_name ? __( 'Name and email', 'cosplay-event-attendees-manager' ) : ( $by_email ? __( 'Email only, check the person', 'cosplay-event-attendees-manager' ) : __( 'Name', 'cosplay-event-attendees-manager' ) );
				$out[] = $row;
			}
		}
		return $out;
	}

	/** One history row in words for a table or picker. */
	private static function entry_label( $row ) {
		$character = trim( (string) $row->character_name );
		return $row->entry_year . ' - ' . ( $row->event_title ? $row->event_title : __( 'Event gone', 'cosplay-event-attendees-manager' ) ) . ' - ' . $row->person_name . ( '' !== $character ? ' - ' . $character : '' );
	}

	/**
	 * One query, the account, current history, possible
	 * text-only matches, the log and the decisions.
	 *
	 * @param int $query_id Query ID.
	 * @return void
	 */
	private static function render_admin_detail( $query_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$query  = $wpdb->get_row( $wpdb->prepare( "SELECT q.*, e.title AS event_title FROM {$tables['history_queries']} q LEFT JOIN {$tables['events']} e ON e.id = q.event_id WHERE q.id = %d", $query_id ) );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ceam-history-queries' ) ) . '">' . esc_html__( 'Back to history queries', 'cosplay-event-attendees-manager' ) . '</a></p>';
		if ( ! $query ) {
			echo '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-HIST-034', __( 'That history query decision was not made. The query may be closed or gone, the account, entry or finished event may no longer fit, or a required note or field may be missing. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
			return;
		}
		$user   = get_userdata( (int) $query->user_id );
		$linked = $wpdb->get_results( $wpdb->prepare( "SELECT h.id, h.event_id, h.entry_year, h.person_name, h.character_name, h.character_franchise, e.title AS event_title FROM {$tables['history']} h LEFT JOIN {$tables['events']} e ON e.id = h.event_id WHERE h.user_id = %d ORDER BY h.entry_year DESC, h.id DESC", (int) $query->user_id ) );
		$past   = $wpdb->get_results( $wpdb->prepare( "SELECT e.id, e.title, e.start_date, e.end_date, e.status FROM {$tables['registrations']} r JOIN {$tables['events']} e ON e.id = r.event_id WHERE r.user_id = %d AND r.status = 'confirmed' ORDER BY e.start_date DESC", (int) $query->user_id ) );
		$past   = array_filter( (array) $past, array( __CLASS__, 'event_is_ended' ) );
		$matches = $user ? self::text_only_matches( $user ) : array();
		$logs    = self::logs_for( array( $query_id ), true );
		$logs    = isset( $logs[ $query_id ] ) ? $logs[ $query_id ] : array();

		echo '<h2>' . esc_html( self::type_label( $query->query_type ) ) . ' - ' . esc_html( self::status_label( $query->status ) ) . '</h2><table class="form-table"><tbody>';
		$fields = array(
			__( 'Account', 'cosplay-event-attendees-manager' ) => $user ? $user->display_name . ' (' . $user->user_login . ', ' . $user->user_email . ', user ' . (int) $user->ID . ( CEAM_Members::is_member_inactive( $user->ID ) ? ', ' . __( 'inactive now', 'cosplay-event-attendees-manager' ) : '' ) . ')' : __( 'Account gone', 'cosplay-event-attendees-manager' ),
			__( 'Year it should be', 'cosplay-event-attendees-manager' ) => (string) $query->query_year,
			__( 'Event', 'cosplay-event-attendees-manager' ) => $query->event_title ? $query->event_title : __( 'Not listed or not known', 'cosplay-event-attendees-manager' ),
			__( 'Character', 'cosplay-event-attendees-manager' ) => '' !== trim( (string) $query->character_name ) ? $query->character_name : __( 'Not given', 'cosplay-event-attendees-manager' ),
			__( 'Sent', 'cosplay-event-attendees-manager' ) => self::format_time( $query->created_at ),
		);
		foreach ( $fields as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Message', 'cosplay-event-attendees-manager' ) . '</th><td>' . nl2br( esc_html( $query->message ) ) . '</td></tr></tbody></table>';

		echo '<h2>' . esc_html__( 'Current linked history', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( $linked ) {
			echo '<ul>';
			foreach ( $linked as $row ) {
				echo '<li>' . esc_html( self::entry_label( $row ) ) . ' <a class="button" href="' . esc_url( CEAM_Archive::history_entry_edit_url( (int) $row->id, array( 'ceam_history_query' => (int) $query->id ) ) ) . '">' . esc_html__( 'Edit', 'cosplay-event-attendees-manager' ) . '</a></li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'No history entry is linked to this account.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		if ( $past ) {
			echo '<p><strong>' . esc_html__( 'Confirmed registrations for finished events:', 'cosplay-event-attendees-manager' ) . '</strong></p><ul>';
			foreach ( $past as $event ) {
				echo '<li>' . esc_html( substr( (string) $event->start_date, 0, 4 ) . ' - ' . $event->title ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<h2>' . esc_html__( 'Possible text-only matches', 'cosplay-event-attendees-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'By exact account name or stored email only, with no phone, socials, bio or notes. A shared family email can match somebody else, so check the person every time. Editing a possible match does not link it or close this query. An entry under another spelling is not guessed at here; assign it on History entries, then mark this query sorted.', 'cosplay-event-attendees-manager' ) . '</p>';
		if ( $matches ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Entry', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Stored email', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Why shown', 'cosplay-event-attendees-manager' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $matches as $row ) {
				echo '<tr><td>' . esc_html( self::entry_label( $row ) ) . '</td><td>' . esc_html( $row->email ) . '</td><td>' . esc_html( $row->match_reason ) . '</td><td><a class="button" href="' . esc_url( CEAM_Archive::history_entry_edit_url( (int) $row->id, array( 'ceam_history_query' => (int) $query->id ) ) ) . '">' . esc_html__( 'Edit', 'cosplay-event-attendees-manager' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'None by exact name or email.', 'cosplay-event-attendees-manager' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Log', 'cosplay-event-attendees-manager' ) . '</h2><ul>';
		foreach ( $logs as $log ) {
			$actor = get_userdata( (int) $log->actor_user_id );
			echo '<li><strong>' . esc_html( self::action_label( $log->action ) ) . '</strong> - ' . esc_html( $actor ? $actor->display_name : __( 'Account gone', 'cosplay-event-attendees-manager' ) ) . ' (' . esc_html( $log->actor_type ) . '), ' . esc_html( self::format_time( $log->created_at ) );
			if ( $log->history_entry_id ) {
				echo ', ' . esc_html( sprintf( /* translators: %d: history entry ID. */ __( 'history entry %d', 'cosplay-event-attendees-manager' ), (int) $log->history_entry_id ) );
			}
			if ( '' !== trim( (string) $log->note ) ) {
				echo '<br>' . nl2br( esc_html( $log->note ) );
			}
			echo '</li>';
		}
		echo '</ul>';

		if ( ! in_array( $query->status, array( 'received', 'needs_info' ), true ) ) {
			echo '<p>' . esc_html__( 'This query is closed. There is no reopen button; the member can send a new query where something is still wrong.', 'cosplay-event-attendees-manager' ) . '</p>';
			return;
		}
		self::render_admin_actions( $query, $user, $linked, $matches );
	}

	/** Open one decision form. */
	private static function action_form( $query_id, $decision ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ceam_history_query_admin"><input type="hidden" name="query_id" value="' . esc_attr( $query_id ) . '"><input type="hidden" name="decision" value="' . esc_attr( $decision ) . '">';
		wp_nonce_field( 'ceam_history_query_admin_' . (int) $query_id );
	}

	/** The member-facing note field every decision carries. */
	private static function note_field( $required ) {
		echo '<p><label>' . esc_html( $required ? __( 'Note to the member (required)', 'cosplay-event-attendees-manager' ) : __( 'Note to the member (optional)', 'cosplay-event-attendees-manager' ) ) . '<br><textarea name="note" rows="3" class="large-text" maxlength="' . esc_attr( self::MESSAGE_LIMIT ) . '"' . ( $required ? ' required' : '' ) . '></textarea></label><span class="description">' . esc_html__( 'Shown to the member and logged. There is no internal note here.', 'cosplay-event-attendees-manager' ) . '</span></p>';
	}

	/** An ended-event picker. */
	private static function event_picker( $selected ) {
		echo '<select name="event_id" required><option value="">' . esc_html__( 'Choose a finished event', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( self::ended_events() as $event ) {
			echo '<option value="' . esc_attr( $event->id ) . '"' . selected( (int) $selected, (int) $event->id, false ) . '>' . esc_html( substr( $event->start_date, 0, 4 ) . ' - ' . $event->title ) . '</option>';
		}
		echo '</select>';
	}

	/** A history-entry picker. */
	private static function entry_picker( $rows ) {
		echo '<select name="entry_id" required><option value="">' . esc_html__( 'Choose an entry', 'cosplay-event-attendees-manager' ) . '</option>';
		foreach ( $rows as $row ) {
			echo '<option value="' . esc_attr( $row->id ) . '">' . esc_html( self::entry_label( $row ) ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * The decisions, each its own plain form. History-changing
	 * ones close the query as Sorted where they succeed.
	 *
	 * @param object      $query   Query row.
	 * @param WP_User|bool $user   Account, or false.
	 * @param object[]    $linked  Linked entries.
	 * @param object[]    $matches Text-only matches.
	 * @return void
	 */
	private static function render_admin_actions( $query, $user, $linked, $matches ) {
		echo '<h2>' . esc_html__( 'Decision', 'cosplay-event-attendees-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'One decision at a time, checked again when it saves. A linked entry, a confirmed registration or a same-name text-only entry at the event refuses a duplicate. Ordinary Edit beside a linked entry or possible text-only match corrects that existing entry\'s event, year, person, character or franchise, including clearing the character; it does not close this query, log a decision or send email, so return here and mark this sorted where that is right. Edit for a linked entry on this open query also offers Save, mark sorted and email, which does all three in one checked action. A possible text-only match is not linked yet and has no combined button: link it first with the decision above, or use another existing decision. Edit adds no entry: a genuine second character at one event belongs in the all-history CSV, as do stored contact details and the other stored fields.', 'cosplay-event-attendees-manager' ) . '</p>';
		if ( $user && $matches ) {
			echo '<h3>' . esc_html__( 'Link a text-only entry', 'cosplay-event-attendees-manager' ) . '</h3>';
			self::action_form( $query->id, 'link_entry' );
			echo '<p>';
			self::entry_picker( $matches );
			echo '</p>';
			self::note_field( false );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Link entry and mark sorted', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
		}
		if ( $user ) {
			echo '<h3>' . esc_html__( 'Add attendance', 'cosplay-event-attendees-manager' ) . '</h3>';
			self::action_form( $query->id, 'add_attendance' );
			echo '<p>';
			self::event_picker( $query->event_id );
			echo '</p><p><label>' . esc_html__( 'Name as recorded', 'cosplay-event-attendees-manager' ) . '<br><input name="person_name" type="text" class="regular-text" maxlength="200" required value="' . esc_attr( $user->display_name ) . '"></label></p>';
			echo '<p><label>' . esc_html__( 'Character (optional text)', 'cosplay-event-attendees-manager' ) . '<br><input name="character_name" type="text" class="regular-text" maxlength="200" value="' . esc_attr( $query->character_name ) . '"></label><span class="description">' . esc_html__( 'Linked to the catalogue only where exactly one character has that name. Nothing is created and no account contact detail is copied.', 'cosplay-event-attendees-manager' ) . '</span></p>';
			echo '<p><label><input type="checkbox" name="checked_shared_email" value="1"> ' . esc_html__( 'I checked the text-only matches at this event and none sharing the account email is this member.', 'cosplay-event-attendees-manager' ) . '</label><span class="description">' . esc_html__( 'Needed only where such an entry is there. It never overrides a linked, registered or same-name entry.', 'cosplay-event-attendees-manager' ) . '</span></p>';
			self::note_field( false );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Add attendance and mark sorted', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
		}
		if ( $user && $linked ) {
			echo '<h3>' . esc_html__( 'Correct a character', 'cosplay-event-attendees-manager' ) . '</h3>';
			self::action_form( $query->id, 'correct_character' );
			echo '<p>';
			self::entry_picker( $linked );
			echo '</p><p><label>' . esc_html__( 'Character it should be', 'cosplay-event-attendees-manager' ) . '<br><input name="character_name" type="text" class="regular-text" maxlength="200" required value="' . esc_attr( $query->character_name ) . '"></label></p>';
			self::note_field( false );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Correct character and mark sorted', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
			echo '<h3>' . esc_html__( 'Move an entry to the right event', 'cosplay-event-attendees-manager' ) . '</h3>';
			self::action_form( $query->id, 'move_entry' );
			echo '<p>';
			self::entry_picker( $linked );
			echo ' ';
			self::event_picker( $query->event_id );
			echo '</p><p class="description">' . esc_html__( 'The year becomes the target event year and the entry keeps its stored key and every other field.', 'cosplay-event-attendees-manager' ) . '</p>';
			self::note_field( false );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Move entry and mark sorted', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
		}
		if ( $user ) {
			echo '<h3>' . esc_html__( 'Ask for more information', 'cosplay-event-attendees-manager' ) . '</h3>';
			self::action_form( $query->id, 'needs_info' );
			self::note_field( true );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Ask for more information', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
		}
		echo '<h3>' . esc_html__( 'Mark sorted', 'cosplay-event-attendees-manager' ) . '</h3>';
		self::action_form( $query->id, 'sorted' );
		self::note_field( false );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Mark sorted', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
		echo '<h3>' . esc_html__( 'Do not change the history', 'cosplay-event-attendees-manager' ) . '</h3>';
		self::action_form( $query->id, 'declined' );
		self::note_field( true );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Close as not changed', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
	}

	/**
	 * Whether history already covers a member at an event.
	 * Called inside the decision transaction, rows locked.
	 *
	 * Hard duplicate: a confirmed registration, a linked entry,
	 * or a text-only entry under a known name, the attendance
	 * CSV rule plus the registration a CSV row could not see.
	 * A text-only entry sharing only the account email is
	 * returned separately, because it may be family.
	 *
	 * @param WP_User  $user       Account.
	 * @param int      $event_id   Target event.
	 * @param string[] $names      Extra normalised names.
	 * @param int      $exclude_id Entry being linked or moved.
	 * @return string '', duplicate or email.
	 */
	private static function duplicate_state( $user, $event_id, $names, $exclude_id = 0 ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d AND status = 'confirmed' FOR UPDATE", $event_id, $user->ID ) ) ) {
			return 'duplicate';
		}
		$names = array_filter( array_unique( array_merge( self::member_names( $user ), $names ) ) );
		$email = strtolower( trim( $user->user_email ) );
		$found = '';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, user_id, person_name, email FROM {$tables['history']} WHERE event_id = %d AND ( user_id = %d OR user_id = 0 ) FOR UPDATE", $event_id, $user->ID ) );
		foreach ( (array) $rows as $row ) {
			if ( (int) $row->id === (int) $exclude_id ) {
				continue;
			}
			if ( (int) $row->user_id || in_array( self::normalise_name( $row->person_name ), $names, true ) ) {
				return 'duplicate';
			}
			if ( '' !== $email && strtolower( trim( (string) $row->email ) ) === $email ) {
				$found = 'email';
			}
		}
		return $found;
	}

	/**
	 * A character linked only on one exact normalised catalogue
	 * name, active or archived, as the attendance CSV links it.
	 *
	 * @param string $character Typed character.
	 * @return array Character ID and franchise.
	 */
	private static function catalogue_character( $character ) {
		if ( '' === self::normalise_name( $character ) ) {
			return array( 0, '' );
		}
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$matches = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, character_name, franchise FROM {$tables['characters']}" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from CEAM_Database, no input.
			if ( self::normalise_name( $row->character_name ) === self::normalise_name( $character ) ) {
				$matches[] = $row;
			}
		}
		return 1 === count( $matches ) ? array( (int) $matches[0]->id, (string) $matches[0]->franchise ) : array( 0, '' );
	}

	/**
	 * A fingerprint for one query log (0.85.0): the log row
	 * IDs in order. The log is append only, so a member reply
	 * or another decision since a page loaded always changes
	 * the set, even inside the same second as updated_at.
	 *
	 * @param int[] $log_ids Log row IDs, oldest first.
	 * @return string SHA-256 fingerprint.
	 */
	private static function log_fingerprint( $log_ids ) {
		return CEAM_Reorder::fingerprint( array_map( 'intval', (array) $log_ids ) );
	}

	/**
	 * Received queries for Overview Needs doing (0.85.0), with
	 * the context a decision needs and no more.
	 *
	 * Only received, the badge condition exactly, oldest
	 * update first so the longest waiting query leads. Each
	 * item carries the account name and login or that the
	 * account is inactive or gone, the type, year, event,
	 * character, full message and full log, and the linked
	 * history, finished confirmed registrations and possible
	 * text-only matches as labels the caller can count and
	 * shorten. The log is essential: a member reply returns a
	 * query to received and the reply lives only there. No
	 * email address is returned at all, not the account's and
	 * not a text-only entry's, although a match reason may say
	 * an entry was shown by email. The text-only matches are
	 * the full screen's own suggestions, with their existing
	 * cap, and are never a link.
	 *
	 * @param int $limit Most queries to return.
	 * @return array Items with query, account and context.
	 */
	public static function needs_doing_items( $limit = 10 ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT q.*, e.title AS event_title FROM {$tables['history_queries']} q LEFT JOIN {$tables['events']} e ON e.id = q.event_id WHERE q.status = 'received' ORDER BY q.updated_at ASC, q.id ASC LIMIT %d",
			max( 1, (int) $limit )
		) );
		if ( ! $rows ) {
			return array();
		}
		$logs  = self::logs_for( wp_list_pluck( $rows, 'id' ), true );
		$items = array();
		foreach ( $rows as $query ) {
			$user    = get_userdata( (int) $query->user_id );
			$linked  = $wpdb->get_results( $wpdb->prepare( "SELECT h.id, h.event_id, h.entry_year, h.person_name, h.character_name, h.character_franchise, e.title AS event_title FROM {$tables['history']} h LEFT JOIN {$tables['events']} e ON e.id = h.event_id WHERE h.user_id = %d ORDER BY h.entry_year DESC, h.id DESC", (int) $query->user_id ) );
			$past    = $wpdb->get_results( $wpdb->prepare( "SELECT e.id, e.title, e.start_date, e.end_date, e.status FROM {$tables['registrations']} r JOIN {$tables['events']} e ON e.id = r.event_id WHERE r.user_id = %d AND r.status = 'confirmed' ORDER BY e.start_date DESC", (int) $query->user_id ) );
			$past    = array_values( array_filter( (array) $past, array( __CLASS__, 'event_is_ended' ) ) );
			$matches = $user ? self::text_only_matches( $user ) : array();
			$log     = isset( $logs[ (int) $query->id ] ) ? $logs[ (int) $query->id ] : array();
			$lines   = array();
			foreach ( $log as $entry ) {
				$actor   = get_userdata( (int) $entry->actor_user_id );
				$lines[] = array(
					'action'           => self::action_label( $entry->action ),
					'actor'            => $actor ? $actor->display_name : __( 'Account gone', 'cosplay-event-attendees-manager' ),
					'actor_type'       => (string) $entry->actor_type,
					'time'             => self::format_time( $entry->created_at ),
					'note'             => (string) $entry->note,
					'history_entry_id' => (int) $entry->history_entry_id,
					'event_id'         => (int) $entry->event_id,
				);
			}
			$items[] = array(
				'query'           => $query,
				'account'         => $user ? array(
					'id'           => (int) $user->ID,
					'display_name' => (string) $user->display_name,
					'login'        => (string) $user->user_login,
					'inactive'     => CEAM_Members::is_member_inactive( $user->ID ),
				) : null,
				'type_label'      => self::type_label( $query->query_type ),
				'created'         => self::format_time( $query->created_at ),
				'updated'         => self::format_time( $query->updated_at ),
				'logs'            => $lines,
				'log_fingerprint' => self::log_fingerprint( wp_list_pluck( $log, 'id' ) ),
				'linked'          => array_map( array( __CLASS__, 'entry_label' ), (array) $linked ),
				'finished'        => array_map( function( $event ) {
					return substr( (string) $event->start_date, 0, 4 ) . ' - ' . $event->title;
				}, $past ),
				'matches'         => array_map( function( $match ) {
					return self::entry_label( $match ) . ' (' . $match->match_reason . ')';
				}, (array) $matches ),
			);
		}
		return $items;
	}

	/**
	 * Ask, mark sorted or close one received query from
	 * Overview (0.85.0), changing no history at all.
	 *
	 * The three decisions that need no picker, narrowed from
	 * handle_admin() and guarded further for a page that may
	 * have been open a while. The query is locked and must
	 * still be received, with the updated time and the log
	 * fingerprint the form was loaded with, so an old tab can
	 * never act after a member reply it never saw. The note
	 * rules are the full screen's: required to ask for more
	 * information or to close as not changed, optional to
	 * mark sorted, and the raw note may not pass the message
	 * limit before it is cleaned. Where the account is gone
	 * only closing remains, as on the full screen. The status
	 * and the log row commit together, the member email goes
	 * after the commit where it is switched on, and a failed
	 * email is reported without rolling the decision back.
	 * Link, add, correct and move stay on the full screen,
	 * where their pickers and duplicate rules live. The
	 * caller has checked the administrator, the nonce and the
	 * quick action setting.
	 *
	 * @param int    $query_id        Query ID.
	 * @param string $decision        needs_info, sorted or declined.
	 * @param string $raw_note        Note exactly as posted.
	 * @param string $updated_at      Updated time from the form.
	 * @param string $log_fingerprint Log fingerprint from the form.
	 * @return string done, done_mail_failed, stale, invalid,
	 *                note_required or error.
	 */
	public static function needs_doing_decision( $query_id, $decision, $raw_note, $updated_at, $log_fingerprint ) {
		$query_id = (int) $query_id;
		$raw_note = (string) $raw_note;
		if ( ! $query_id || ! in_array( $decision, array( 'needs_info', 'sorted', 'declined' ), true ) || self::text_length( $raw_note ) > self::MESSAGE_LIMIT ) {
			return 'invalid';
		}
		$note = sanitize_textarea_field( $raw_note );
		if ( in_array( $decision, array( 'needs_info', 'declined' ), true ) && '' === trim( $note ) ) {
			return 'note_required';
		}
		if ( ! is_string( $log_fingerprint ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $log_fingerprint ) || '' === (string) $updated_at ) {
			return 'stale';
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'error';
		}
		$query = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['history_queries']} WHERE id = %d FOR UPDATE", $query_id ) );
		if ( ! $query || 'received' !== $query->status || (string) $query->updated_at !== (string) $updated_at ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'stale';
		}
		$log_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['history_query_log']} WHERE query_id = %d ORDER BY id ASC FOR UPDATE", $query_id ) );
		if ( ! hash_equals( self::log_fingerprint( (array) $log_ids ), $log_fingerprint ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'stale';
		}
		$user = get_userdata( (int) $query->user_id );
		if ( $user && ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user->ID ) ) ) {
			// Cached account, row gone: only closing remains.
			$user = false;
		}
		if ( ! $user && 'needs_info' === $decision ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'invalid';
		}
		$now  = current_time( 'mysql' );
		$data = array( 'status' => $decision, 'updated_at' => $now );
		if ( 'needs_info' !== $decision ) {
			$data['open_key']  = null;
			$data['closed_at'] = $now;
		}
		$updated = $wpdb->update(
			$tables['history_queries'],
			$data,
			array(
				'id'         => $query_id,
				'status'     => 'received',
				'updated_at' => (string) $updated_at,
			)
		);
		if ( false === $updated ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'error';
		}
		if ( 1 !== $updated ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'stale';
		}
		if ( ! self::write_log( $query_id, $decision, 'admin', get_current_user_id(), 'received', $decision, $note ) || false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'error';
		}
		$sent = self::notify_member( $query_id, $note );
		return false === $sent ? 'done_mail_failed' : 'done';
	}

	/** Redirect an administrator decision. */
	private static function redirect_admin( $query_id, $message ) {
		$url = admin_url( 'admin.php?page=ceam-history-queries' . ( $query_id ? '&query_id=' . (int) $query_id : '' ) );
		wp_safe_redirect( add_query_arg( 'ceam_history_query_message', $message, $url ) );
		exit;
	}

	/**
	 * Make one administrator decision (0.76.0).
	 *
	 * The query is locked and must still be open, the account
	 * row is locked where it exists, and every entry, event and
	 * duplicate is read again inside the transaction, so a stale
	 * page cannot link an entry somebody else just assigned,
	 * correct another member's entry or add a second attendance.
	 * The frozen-event rule does not block this: like History
	 * entries and the history CSVs, it corrects the history
	 * record, not the event or a registration.
	 *
	 * @return void
	 */
	public static function handle_admin() {
		$query_id = absint( self::post_value( 'query_id' ) );
		self::admin_access( 'ceam_history_query_admin_' . $query_id );
		$decision = sanitize_key( self::post_value( 'decision' ) );
		$note     = sanitize_textarea_field( self::post_value( 'note' ) );
		if ( ! in_array( $decision, array( 'link_entry', 'add_attendance', 'correct_character', 'move_entry', 'needs_info', 'sorted', 'declined' ), true ) || self::text_length( self::post_value( 'note' ) ) > self::MESSAGE_LIMIT || ( in_array( $decision, array( 'needs_info', 'declined' ), true ) && '' === trim( $note ) ) ) {
			self::redirect_admin( $query_id, 'invalid' );
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_admin( $query_id, 'failed' );
		}
		$fail = function( $message ) use ( $wpdb, $query_id ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_admin( $query_id, $message );
		};
		$query = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['history_queries']} WHERE id = %d FOR UPDATE", $query_id ) );
		if ( ! $query || ! in_array( $query->status, array( 'received', 'needs_info' ), true ) ) {
			$fail( 'invalid' );
		}
		$user = get_userdata( (int) $query->user_id );
		if ( $user && ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user->ID ) ) ) {
			// Cached account, row gone: only closing remains.
			$user = false;
		}
		if ( ! $user && ! in_array( $decision, array( 'sorted', 'declined' ), true ) ) {
			$fail( 'invalid' );
		}
		$now      = current_time( 'mysql' );
		$entry_id = 0;
		$event_id = 0;
		$written  = true;

		if ( 'link_entry' === $decision || 'correct_character' === $decision || 'move_entry' === $decision ) {
			$entry_id = absint( self::post_value( 'entry_id' ) );
			$entry    = $entry_id ? $wpdb->get_row( $wpdb->prepare( "SELECT id, event_id, user_id, person_name FROM {$tables['history']} WHERE id = %d FOR UPDATE", $entry_id ) ) : null;
			if ( ! $entry || ( 'link_entry' === $decision ? 0 !== (int) $entry->user_id : (int) $entry->user_id !== (int) $user->ID ) ) {
				$fail( 'invalid' );
			}
			if ( 'link_entry' === $decision ) {
				// Only a suggested exact name or email match may be
				// linked here, judged again on the locked row.
				$stored = $wpdb->get_var( $wpdb->prepare( "SELECT email FROM {$tables['history']} WHERE id = %d", $entry_id ) );
				$by     = in_array( self::normalise_name( $entry->person_name ), self::member_names( $user ), true ) || ( '' !== trim( $user->user_email ) && strtolower( trim( (string) $stored ) ) === strtolower( trim( $user->user_email ) ) );
				if ( ! $by ) {
					$fail( 'invalid' );
				}
				if ( 'duplicate' === self::duplicate_state( $user, (int) $entry->event_id, array( self::normalise_name( $entry->person_name ) ), $entry_id ) ) {
					$fail( 'duplicate' );
				}
				$event_id = (int) $entry->event_id;
				$written  = false !== $wpdb->update( $tables['history'], array( 'user_id' => (int) $user->ID, 'updated_at' => $now ), array( 'id' => $entry_id, 'user_id' => 0 ), array( '%d', '%s' ), array( '%d', '%d' ) );
			} elseif ( 'correct_character' === $decision ) {
				$character = sanitize_text_field( self::post_value( 'character_name' ) );
				if ( '' === trim( $character ) || self::text_length( self::post_value( 'character_name' ) ) > 200 ) {
					$fail( 'invalid' );
				}
				list( $character_id, $franchise ) = self::catalogue_character( $character );
				$event_id = (int) $entry->event_id;
				$written  = false !== $wpdb->update( $tables['history'], array( 'character_id' => $character_id, 'character_name' => $character, 'character_franchise' => $franchise, 'updated_at' => $now ), array( 'id' => $entry_id, 'user_id' => (int) $user->ID ), array( '%d', '%s', '%s', '%s' ), array( '%d', '%d' ) );
			} else {
				$event = self::ended_event( absint( self::post_value( 'event_id' ) ), true );
				if ( ! $event || (int) $event->id === (int) $entry->event_id ) {
					$fail( 'invalid' );
				}
				if ( 'duplicate' === self::duplicate_state( $user, (int) $event->id, array( self::normalise_name( $entry->person_name ) ), $entry_id ) ) {
					$fail( 'duplicate' );
				}
				$event_id = (int) $event->id;
				$written  = false !== $wpdb->update( $tables['history'], array( 'event_id' => $event_id, 'entry_year' => (int) substr( $event->start_date, 0, 4 ), 'updated_at' => $now ), array( 'id' => $entry_id, 'user_id' => (int) $user->ID ), array( '%d', '%d', '%s' ), array( '%d', '%d' ) );
			}
		} elseif ( 'add_attendance' === $decision ) {
			$event     = self::ended_event( absint( self::post_value( 'event_id' ) ), true );
			$person    = sanitize_text_field( self::post_value( 'person_name' ) );
			$character = sanitize_text_field( self::post_value( 'character_name' ) );
			if ( ! $event || '' === self::normalise_name( $person ) || self::text_length( self::post_value( 'person_name' ) ) > 200 || self::text_length( self::post_value( 'character_name' ) ) > 200 ) {
				$fail( 'invalid' );
			}
			$state = self::duplicate_state( $user, (int) $event->id, array( self::normalise_name( $person ) ) );
			if ( 'duplicate' === $state || ( 'email' === $state && '1' !== self::post_value( 'checked_shared_email' ) ) ) {
				$fail( 'duplicate' );
			}
			list( $character_id, $franchise ) = self::catalogue_character( $character );
			$base    = 'history_query|' . (int) $event->id . '|u:' . (int) $user->ID;
			$attempt = 1;
			do {
				$dedupe = md5( 1 === $attempt ? $base : $base . '|' . $attempt );
				++$attempt;
			} while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['history']} WHERE dedupe_key = %s", $dedupe ) ) );
			$event_id = (int) $event->id;
			$written  = false !== $wpdb->insert( $tables['history'], array(
				'event_id'            => $event_id,
				'entry_year'          => (int) substr( $event->start_date, 0, 4 ),
				'user_id'             => (int) $user->ID,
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
				'source'              => 'history_query',
				'created_at'          => $now,
				'updated_at'          => $now,
			) );
			$entry_id = $written ? (int) $wpdb->insert_id : 0;
		}

		$status = 'needs_info' === $decision ? 'needs_info' : ( 'declined' === $decision ? 'declined' : 'sorted' );
		$data   = array( 'status' => $status, 'updated_at' => $now );
		if ( 'needs_info' !== $status ) {
			$data['open_key']  = null;
			$data['closed_at'] = $now;
		}
		$written = $written && false !== $wpdb->update( $tables['history_queries'], $data, array( 'id' => $query_id ) );
		$written = $written && self::write_log( $query_id, $decision, 'admin', get_current_user_id(), $query->status, $status, $note, $entry_id, $event_id );
		if ( ! $written || false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			$fail( 'failed' );
		}
		$sent = self::notify_member( $query_id, $note );
		self::redirect_admin( $query_id, false === $sent ? 'mail_failed' : 'saved' );
	}

	/**
	 * Delete closed queries past retention, by hand only.
	 *
	 * @return void
	 */
	public static function handle_purge() {
		self::admin_access( 'ceam_history_query_purge' );
		if ( '1' !== self::post_value( 'confirm' ) ) {
			self::redirect_admin( 0, 'purge_tick' );
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_admin( 0, 'failed' );
		}
		$ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['history_queries']} WHERE status IN ('sorted','declined') AND closed_at IS NOT NULL AND closed_at < %s FOR UPDATE", self::retention_cutoff() ) ) );
		$ok  = true;
		if ( $ids ) {
			$in = implode( ',', $ids );
			$ok = false !== $wpdb->query( "DELETE FROM {$tables['history_query_log']} WHERE query_id IN ({$in})" ) && false !== $wpdb->query( "DELETE FROM {$tables['history_queries']} WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables fixed, IDs absint from the locked select.
		}
		if ( ! $ok || false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			self::redirect_admin( 0, 'failed' );
		}
		self::redirect_admin( 0, 'purged' );
	}

	// ---------------------------------------------------------------
	// Privacy
	// ---------------------------------------------------------------

	/**
	 * Delete one account's queries and logs.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool Whether any query was there.
	 */
	private static function delete_for_user( $user_id ) {
		if ( ! $user_id || ! self::db_ready() ) {
			return false;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$ids    = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['history_queries']} WHERE user_id = %d", (int) $user_id ) ) );
		if ( ! $ids ) {
			return false;
		}
		$in = implode( ',', $ids );
		return false !== $wpdb->query( "DELETE FROM {$tables['history_query_log']} WHERE query_id IN ({$in})" ) && false !== $wpdb->delete( $tables['history_queries'], array( 'user_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table fixed, IDs absint.
	}

	/**
	 * Account closure or WordPress deletion: the queries go
	 * with the account. History itself keeps the rules it
	 * already had; this module deletes no history entry.
	 *
	 * @param int $user_id Deleted user ID.
	 * @return void
	 */
	public static function handle_deleted_user( $user_id ) {
		self::delete_for_user( (int) $user_id );
	}

	/** Register the WordPress personal data exporter. */
	public static function register_exporter( $exporters ) {
		$exporters['ceam-history-queries'] = array(
			'exporter_friendly_name' => __( 'Cosplay Allstars history queries', 'cosplay-event-attendees-manager' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	/** Register the WordPress personal data eraser. */
	public static function register_eraser( $erasers ) {
		$erasers['ceam-history-queries'] = array(
			'eraser_friendly_name' => __( 'Cosplay Allstars history queries', 'cosplay-event-attendees-manager' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * Export the account's own queries and member-facing log.
	 * No administrator identity and nobody else's record. This
	 * covers history queries only; CEAM had no privacy exporter
	 * for its older records and this release does not claim one.
	 *
	 * @param string $email_address Requested address.
	 * @param int    $page          Page, 50 queries at a time.
	 * @return array
	 */
	public static function export_personal_data( $email_address, $page = 1 ) {
		$user = get_user_by( 'email', $email_address );
		if ( ! $user || ! self::db_ready() ) {
			return array( 'data' => array(), 'done' => true );
		}
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$page    = max( 1, (int) $page );
		$queries = $wpdb->get_results( $wpdb->prepare( "SELECT q.*, e.title AS event_title FROM {$tables['history_queries']} q LEFT JOIN {$tables['events']} e ON e.id = q.event_id WHERE q.user_id = %d ORDER BY q.id ASC LIMIT 50 OFFSET %d", $user->ID, ( $page - 1 ) * 50 ) );
		$logs    = self::logs_for( wp_list_pluck( (array) $queries, 'id' ) );
		$data    = array();
		foreach ( (array) $queries as $query ) {
			$timeline = array();
			foreach ( isset( $logs[ (int) $query->id ] ) ? $logs[ (int) $query->id ] : array() as $log ) {
				$timeline[] = $log->created_at . ' ' . self::action_label( $log->action ) . ( '' !== trim( (string) $log->note ) ? ': ' . $log->note : '' );
			}
			$data[] = array(
				'group_id'    => 'ceam-history-queries',
				'group_label' => __( 'Cosplay Allstars history queries', 'cosplay-event-attendees-manager' ),
				'item_id'     => 'history-query-' . (int) $query->id,
				'data'        => array(
					array( 'name' => __( 'Type', 'cosplay-event-attendees-manager' ), 'value' => self::type_label( $query->query_type ) ),
					array( 'name' => __( 'Year', 'cosplay-event-attendees-manager' ), 'value' => (string) $query->query_year ),
					array( 'name' => __( 'Event', 'cosplay-event-attendees-manager' ), 'value' => $query->event_title ? $query->event_title : '' ),
					array( 'name' => __( 'Character', 'cosplay-event-attendees-manager' ), 'value' => (string) $query->character_name ),
					array( 'name' => __( 'Message', 'cosplay-event-attendees-manager' ), 'value' => (string) $query->message ),
					array( 'name' => __( 'Status', 'cosplay-event-attendees-manager' ), 'value' => self::status_label( $query->status ) ),
					array( 'name' => __( 'Sent', 'cosplay-event-attendees-manager' ), 'value' => (string) $query->created_at ),
					array( 'name' => __( 'Log', 'cosplay-event-attendees-manager' ), 'value' => implode( "\n", $timeline ) ),
				),
			);
		}
		return array( 'data' => $data, 'done' => count( (array) $queries ) < 50 );
	}

	/**
	 * Erase the account's history queries and logs.
	 *
	 * @param string $email_address Requested address.
	 * @param int    $page          Unused; one account is one pass.
	 * @return array
	 */
	public static function erase_personal_data( $email_address, $page = 1 ) {
		$user    = get_user_by( 'email', $email_address );
		$removed = $user ? self::delete_for_user( (int) $user->ID ) : false;
		return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}
