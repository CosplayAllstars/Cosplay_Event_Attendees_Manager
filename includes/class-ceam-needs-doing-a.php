<?php
/**
 * Needs Doing queues A: registrations, members, enquiries
 * and character proposals (0.85.0).
 *
 * A trait for the core Needs Doing class, which owns the
 * Overview disclosures, queue toggles, capability, database
 * readiness, POST, nonce, redirect and notice handling.
 * This file only prints the first ten actual items in these
 * four queues and turns a checked quick action into one
 * narrow domain call. It never calls a full save handler:
 * omitted full screen fields must never become defaults.
 *
 * Item predicates are the navigation badge predicates, read
 * fresh here. No birthdate, postcode, biography, internal
 * registration notes, enquiry contact detail, enquiry notes
 * or thread text is selected for Overview.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait CEAM_Needs_Doing_A {

	/**
	 * One stored date or datetime in the site format.
	 *
	 * @param string|null $value     Stored value.
	 * @param bool        $with_time Include the time.
	 * @return string
	 */
	private static function a_date( $value, $with_time = false ) {
		$value = trim( (string) $value );
		if ( '' === $value || '0000-00-00' === $value || '0000-00-00 00:00:00' === $value ) {
			return '';
		}
		$timestamp = strtotime( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value . ' 12:00:00' : $value );
		if ( false === $timestamp ) {
			return $value;
		}
		$format = get_option( 'date_format' ) ? get_option( 'date_format' ) : 'j F Y';
		if ( $with_time ) {
			$format .= ' ' . ( get_option( 'time_format' ) ? get_option( 'time_format' ) : 'H:i' );
		}
		return date_i18n( $format, $timestamp );
	}

	/**
	 * Plain event date text from the aliased queue fields.
	 *
	 * @param object $item Registration queue row.
	 * @return string
	 */
	private static function a_event_date( $item ) {
		if ( ! empty( $item->event_start_date ) ) {
			$text = self::a_date( $item->event_start_date );
			if ( ! empty( $item->event_end_date ) && $item->event_end_date !== $item->event_start_date ) {
				$text .= ' ' . __( 'to', 'cosplay-event-attendees-manager' ) . ' ' . self::a_date( $item->event_end_date );
			}
			return $text;
		}
		if ( ! empty( $item->event_planned_month ) ) {
			return sprintf(
				/* translators: %s: planned month and year. */
				__( '%s, date to confirm', 'cosplay-event-attendees-manager' ),
				date_i18n( 'F Y', strtotime( $item->event_planned_month . ' 12:00:00' ) )
			);
		}
		return __( 'Date to confirm', 'cosplay-event-attendees-manager' );
	}

	/** Open one plain queue item. */
	private static function a_open_item( $title ) {
		echo '<div class="ceam-needs-item"><h4>' . esc_html( $title ) . '</h4>';
	}

	/** Close one queue item. */
	private static function a_close_item() {
		echo '</div>';
	}

	/**
	 * One labelled fact. Both parts are plain text here.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return void
	 */
	private static function a_line( $label, $value ) {
		echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</p>';
	}

	/** Visible consequence text before a quick action. */
	private static function a_consequence( $text ) {
		echo '<p class="description">' . esc_html( $text ) . '</p>';
	}

	/** A warning that explains why buttons are absent. */
	private static function a_warning( $text ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html( $text ) . '</p></div>';
	}

	/** The full screen link for one item. */
	private static function a_edit_link( $url, $label ) {
		echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p>';
	}

	/** SQL placeholders for a fixed number of integer IDs. */
	private static function a_placeholders( $count ) {
		return implode( ',', array_fill( 0, max( 1, (int) $count ), '%d' ) );
	}

	/**
	 * Turn a narrow domain result into the core result.
	 * Mail false is the only mail failure: null means that
	 * mail type is off and true means handed to the mail
	 * system. The saved decision is never rolled back here.
	 *
	 * @param array $domain Narrow method result.
	 * @return mixed Core result.
	 */
	private static function a_domain_result( $domain ) {
		if ( ! empty( $domain['ok'] ) ) {
			return self::result( array_key_exists( 'mail', $domain ) && false === $domain['mail'] ? 'done_mail_failed' : 'done' );
		}
		$reason = isset( $domain['reason'] ) ? sanitize_key( $domain['reason'] ) : 'error';
		if ( ! in_array( $reason, array( 'stale', 'error', 'invalid', 'frozen', 'capacity', 'no_character', 'no_activities' ), true ) ) {
			$reason = 'error';
		}
		return self::result( $reason );
	}

	// ---------------------------------------------------------------
	// Registrations pending approval
	// ---------------------------------------------------------------

	/**
	 * First ten pending registrations, oldest first.
	 *
	 * The badge counts pending_approval with no join, so the
	 * event and user are left joins and a missing record is
	 * labelled rather than making the item disappear. Admin
	 * notes and the member email are not selected. Member
	 * notes and question answers are shown, because without
	 * them Approve would be blind.
	 *
	 * @param array $row Core queue row.
	 * @return void
	 */
	private static function render_queue_registrations( $row ) {
		global $wpdb;
		$t     = CEAM_Database::get_table_names();
		$items = (array) $wpdb->get_results( "SELECT r.id, r.event_id, r.user_id, r.attendee_role, r.member_notes, r.created_at, e.id AS event_record_id, e.title AS event_title, e.start_date AS event_start_date, e.end_date AS event_end_date, e.planned_month AS event_planned_month, e.status AS event_status, u.ID AS account_id, u.display_name FROM {$t['registrations']} r LEFT JOIN {$t['events']} e ON e.id = r.event_id LEFT JOIN {$wpdb->users} u ON u.ID = r.user_id WHERE r.status = 'pending_approval' ORDER BY r.created_at ASC, r.id ASC LIMIT 10" );
		$ids   = array();
		foreach ( $items as $item ) {
			$ids[] = (int) $item->id;
		}
		$slots = array();
		$alloc = array();
		$answers = array();
		if ( $ids ) {
			$marks = self::a_placeholders( count( $ids ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT rs.registration_id, rs.slot_id AS attended_slot_id, s.id AS slot_record_id, s.event_id AS slot_event_id, s.slot_name, s.slot_date, s.activity, s.start_time, s.end_time, s.sort_order, s.status AS slot_status FROM {$t['registration_slots']} rs LEFT JOIN {$t['slots']} s ON s.id = rs.slot_id WHERE rs.registration_id IN ({$marks}) AND rs.status = 'attending' ORDER BY rs.registration_id ASC, s.slot_date ASC, s.sort_order ASC, rs.slot_id ASC", $ids ) ) as $slot ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
				$slots[ (int) $slot->registration_id ][] = $slot;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT da.registration_id, da.event_id AS allocation_event_id, da.allocation_date, da.character_id, da.status AS allocation_status, c.character_name, c.franchise, c.status AS character_status FROM {$t['daily_allocations']} da LEFT JOIN {$t['characters']} c ON c.id = da.character_id WHERE da.registration_id IN ({$marks}) ORDER BY da.registration_id ASC, da.allocation_date ASC, da.id ASC", $ids ) ) as $allocation ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
				$alloc[ (int) $allocation->registration_id ][ $allocation->allocation_date ] = $allocation;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT fr.registration_id, f.field_label, f.field_type, fr.response_value FROM {$t['field_responses']} fr INNER JOIN {$t['event_fields']} f ON f.id = fr.event_field_id WHERE fr.registration_id IN ({$marks}) ORDER BY fr.registration_id ASC, f.sort_order ASC, f.id ASC", $ids ) ) as $answer ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
				if ( null !== $answer->response_value && '' !== (string) $answer->response_value ) {
					$answers[ (int) $answer->registration_id ][] = $answer;
				}
			}
		}
		$enabled = self::quick_actions_enabled( 'registrations' );
		foreach ( $items as $item ) {
			$id      = (int) $item->id;
			$is_staff = 'staff' === $item->attendee_role;
			$frozen  = ! empty( $item->event_record_id ) && 'archived' === $item->event_status && CEAM_Archive::freeze_enabled();
			$name    = ! empty( $item->account_id ) && '' !== trim( (string) $item->display_name )
				? (string) $item->display_name
				: sprintf(
					/* translators: %d: user ID. */
					__( 'User %d (account missing)', 'cosplay-event-attendees-manager' ),
					(int) $item->user_id
				);
			self::a_open_item( sprintf(
				/* translators: 1: registration ID, 2: member name. */
				__( 'Registration #%1$d, %2$s', 'cosplay-event-attendees-manager' ),
				$id,
				$name
			) );
			if ( empty( $item->event_record_id ) ) {
				self::a_line( __( 'Event', 'cosplay-event-attendees-manager' ), sprintf(
					/* translators: %d: event ID. */
					__( 'Event record missing (ID %d)', 'cosplay-event-attendees-manager' ),
					(int) $item->event_id
				) );
				self::a_warning( __( 'The event record is missing, so no quick action is offered. Open the full registration screen and check the record first.', 'cosplay-event-attendees-manager' ) );
			} else {
				self::a_line( __( 'Event', 'cosplay-event-attendees-manager' ), (string) $item->event_title . ', ' . self::a_event_date( $item ) );
			}
			self::a_line( __( 'Registered', 'cosplay-event-attendees-manager' ), self::a_date( $item->created_at ) );
			if ( $frozen ) {
				self::a_warning( __( 'This event is archived and frozen, so no quick action is offered. Un-archive the event before changing its registrations.', 'cosplay-event-attendees-manager' ) );
			}
			$item_slots = isset( $slots[ $id ] ) ? $slots[ $id ] : array();
			$item_alloc = isset( $alloc[ $id ] ) ? $alloc[ $id ] : array();
			if ( ! $item_slots ) {
				self::a_line( __( 'Activities', 'cosplay-event-attendees-manager' ), __( 'No attending activities. Approval will be refused until the full registration is fixed.', 'cosplay-event-attendees-manager' ) );
			} else {
				$bydate  = array();
				$missing = array();
				foreach ( $item_slots as $slot ) {
					if ( empty( $slot->slot_record_id ) || empty( $slot->slot_date ) ) {
						$missing[] = $slot;
					} else {
						$bydate[ $slot->slot_date ][] = $slot;
					}
				}
				echo '<p><strong>' . esc_html__( 'Activities and character by date', 'cosplay-event-attendees-manager' ) . ':</strong></p><ul>';
				foreach ( $bydate as $date => $day ) {
					if ( $is_staff ) {
						$who = __( 'Staff', 'cosplay-event-attendees-manager' );
					} elseif ( ! isset( $item_alloc[ $date ] ) ) {
						$who = __( 'No character selected', 'cosplay-event-attendees-manager' );
					} else {
						$a = $item_alloc[ $date ];
						if ( empty( $a->character_name ) ) {
							$who = sprintf(
								/* translators: %d: character ID. */
								__( 'Character record missing (ID %d)', 'cosplay-event-attendees-manager' ),
								(int) $a->character_id
							);
						} else {
							$who = (string) $a->character_name . ( ! empty( $a->franchise ) ? ' (' . $a->franchise . ')' : '' );
							if ( 'active' !== $a->character_status ) {
								$who .= ' [' . $a->character_status . ']';
							}
						}
						if ( (int) $a->allocation_event_id !== (int) $item->event_id ) {
							$who .= ' [' . __( 'allocation belongs to another event', 'cosplay-event-attendees-manager' ) . ']';
						}
					}
					echo '<li><strong>' . esc_html( self::a_date( $date ) ) . ':</strong> ' . esc_html( $who ) . '<ul>';
					foreach ( $day as $slot ) {
						$label = (string) $slot->slot_name;
						if ( ! empty( $slot->activity ) && $slot->activity !== $slot->slot_name ) {
							$label .= ' (' . $slot->activity . ')';
						}
						if ( ! empty( $slot->start_time ) ) {
							$label .= ', ' . substr( (string) $slot->start_time, 0, 5 ) . ( ! empty( $slot->end_time ) ? ' to ' . substr( (string) $slot->end_time, 0, 5 ) : '' );
						}
						if ( 'active' !== $slot->slot_status ) {
							$label .= ' [' . $slot->slot_status . ']';
						}
						if ( (int) $slot->slot_event_id !== (int) $item->event_id ) {
							$label .= ' [' . __( 'belongs to another event', 'cosplay-event-attendees-manager' ) . ']';
						}
						echo '<li>' . esc_html( $label ) . '</li>';
					}
					echo '</ul></li>';
				}
				foreach ( $missing as $slot ) {
					echo '<li>' . esc_html( sprintf(
						/* translators: %d: activity ID. */
						__( 'Activity record missing (ID %d). Approval will be refused until the full registration is fixed.', 'cosplay-event-attendees-manager' ),
						(int) $slot->attended_slot_id
					) ) . '</li>';
				}
				echo '</ul>';
			}
			if ( $is_staff && $item_alloc ) {
				self::a_warning( __( 'This Staff registration has stray character allocation rows. Quick approval will not activate them; they will be left in place and inactive.', 'cosplay-event-attendees-manager' ) );
			}
			if ( '' !== trim( (string) $item->member_notes ) ) {
				echo '<p><strong>' . esc_html__( 'Member notes for the organiser', 'cosplay-event-attendees-manager' ) . ':</strong><br>' . nl2br( esc_html( (string) $item->member_notes ) ) . '</p>';
			} else {
				self::a_line( __( 'Member notes for the organiser', 'cosplay-event-attendees-manager' ), __( 'None', 'cosplay-event-attendees-manager' ) );
			}
			if ( ! empty( $answers[ $id ] ) ) {
				echo '<p><strong>' . esc_html__( 'Event question answers', 'cosplay-event-attendees-manager' ) . ':</strong></p><ul>';
				foreach ( $answers[ $id ] as $answer ) {
					$value = (string) $answer->response_value;
					if ( 'checkbox' === $answer->field_type && '1' === $value ) {
						$value = __( 'Yes', 'cosplay-event-attendees-manager' );
					} elseif ( 'checkbox' === $answer->field_type && '0' === $value ) {
						$value = __( 'No', 'cosplay-event-attendees-manager' );
					}
					echo '<li><strong>' . esc_html( (string) $answer->field_label ) . ':</strong> ' . nl2br( esc_html( $value ) ) . '</li>';
				}
				echo '</ul>';
			} else {
				self::a_line( __( 'Event question answers', 'cosplay-event-attendees-manager' ), __( 'None', 'cosplay-event-attendees-manager' ) );
			}
			self::a_edit_link( admin_url( 'admin.php?page=ceam-registrations&registration_id=' . $id ), __( 'Edit registration', 'cosplay-event-attendees-manager' ) );
			if ( $enabled && ! $frozen && ! empty( $item->event_record_id ) ) {
				self::a_consequence( $is_staff
					? __( 'Approve confirms this Staff registration on its active activities alone, activates no character allocation, and the member is usually emailed. It is refused if the registration has changed or an activity is missing, inactive or from another event.', 'cosplay-event-attendees-manager' )
					: __( 'Approve confirms this registration, activates its character allocation for every attended date and removes allocations for dates no longer attended, and the member is usually emailed. It is refused if the registration has changed, an activity is missing, inactive or from another event, a character is missing, inactive or hidden, or capacity has been reached.', 'cosplay-event-attendees-manager' ) );
				self::action_form( 'registrations', 'approve', $id, __( 'Approve registration', 'cosplay-event-attendees-manager' ), __( 'Click again to approve this registration', 'cosplay-event-attendees-manager' ) );
				self::a_consequence( __( 'Withdraw withdraws this pending registration only. Its attendance is retained as withdrawn, its allocations are retained inactive, and the member is usually emailed. A registration already approved or otherwise dealt with is refused.', 'cosplay-event-attendees-manager' ) );
				self::action_form( 'registrations', 'withdraw', $id, __( 'Withdraw registration', 'cosplay-event-attendees-manager' ), __( 'Click again to withdraw this registration', 'cosplay-event-attendees-manager' ) );
			}
			self::a_close_item();
		}
		self::remainder( isset( $row['count'] ) ? (int) $row['count'] : count( $items ), count( $items ), isset( $row['url'] ) ? $row['url'] : '' );
	}

	// ---------------------------------------------------------------
	// Members awaiting approval
	// ---------------------------------------------------------------

	/**
	 * Current role names for one account.
	 *
	 * @param WP_User $user Account.
	 * @return string
	 */
	private static function a_role_names( $user ) {
		global $wp_roles;
		$names = array();
		foreach ( (array) $user->roles as $slug ) {
			$names[] = isset( $wp_roles->roles[ $slug ]['name'] ) ? translate_user_role( $wp_roles->roles[ $slug ]['name'] ) : (string) $slug;
		}
		return $names ? implode( ', ', $names ) : __( 'No roles', 'cosplay-event-attendees-manager' );
	}

	/**
	 * First ten pending members, oldest account first.
	 *
	 * Distinct pending meta left joined to users, exactly the
	 * badge population: duplicate meta rows are one item and
	 * an orphan meta row is labelled instead of disappearing.
	 * Only the decision facts are shown, with profile
	 * existence as a yes or no and no profile content.
	 *
	 * @param array $row Core queue row.
	 * @return void
	 */
	private static function render_queue_members( $row ) {
		global $wpdb;
		$count = isset( $row['count'] ) ? (int) $row['count'] : 0;
		$items = (array) $wpdb->get_results( "SELECT m.user_id, u.ID AS account_id, u.display_name, u.user_login, u.user_email, u.user_registered FROM (SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'ceam_approval_status' AND meta_value = 'pending') m LEFT JOIN {$wpdb->users} u ON u.ID = m.user_id ORDER BY u.user_registered ASC, m.user_id ASC LIMIT 10" );
		$enabled = self::quick_actions_enabled( 'members' );
		foreach ( $items as $item ) {
			$id = (int) $item->user_id;
			if ( empty( $item->account_id ) ) {
				self::a_open_item( sprintf(
					/* translators: %d: user ID. */
					__( 'User %d (account missing)', 'cosplay-event-attendees-manager' ),
					$id
				) );
				self::a_warning( __( 'Pending approval meta remains for an account that no longer exists. It is counted here, it will not appear in the Approvals list, and no quick action is offered.', 'cosplay-event-attendees-manager' ) );
				self::a_close_item();
				continue;
			}
			$user = get_userdata( $id );
			self::a_open_item( '' !== trim( (string) $item->display_name ) ? (string) $item->display_name : (string) $item->user_login );
			self::a_line( __( 'Username', 'cosplay-event-attendees-manager' ), (string) $item->user_login );
			self::a_line( __( 'Email', 'cosplay-event-attendees-manager' ), (string) $item->user_email );
			self::a_line( __( 'Registered', 'cosplay-event-attendees-manager' ), self::a_date( $item->user_registered ) );
			self::a_line( __( 'Current roles', 'cosplay-event-attendees-manager' ), $user ? self::a_role_names( $user ) : __( 'No roles', 'cosplay-event-attendees-manager' ) );
			self::a_line( __( 'Profile exists', 'cosplay-event-attendees-manager' ), CEAM_Members::has_ceam_profile( $id ) ? __( 'Yes', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ) );
			self::a_edit_link( admin_url( 'admin.php?page=ceam-members&member_id=' . $id ), __( 'Edit member', 'cosplay-event-attendees-manager' ) );
			if ( user_can( $id, 'manage_options' ) ) {
				self::a_warning( __( 'This account can now manage options, so no quick approval or decline is offered.', 'cosplay-event-attendees-manager' ) );
			} elseif ( $enabled ) {
				self::a_consequence( __( 'Approve adds the CA Member role, keeps every other role, records who approved them and when, creates no profile or character claims, and the member is usually emailed. There is no unapprove button.', 'cosplay-event-attendees-manager' ) );
				self::action_form( 'members', 'approve', $id, __( 'Approve member', 'cosplay-event-attendees-manager' ), __( 'Click again to approve this member', 'cosplay-event-attendees-manager' ) );
				self::a_consequence( __( 'Decline removes the CA Member role if they hold it, keeps the account, its data and every other role, and the member is usually emailed. Reopen on the full screen returns them to pending without restoring the role.', 'cosplay-event-attendees-manager' ) );
				self::action_form( 'members', 'decline', $id, __( 'Decline member', 'cosplay-event-attendees-manager' ), __( 'Click again to decline this member', 'cosplay-event-attendees-manager' ) );
			}
			self::a_close_item();
		}
		self::remainder( $count, count( $items ), isset( $row['url'] ) ? $row['url'] : '' );
		if ( $count > 200 ) {
			echo '<p class="description">' . esc_html( sprintf(
				/* translators: %d: total pending members. */
				__( 'The full Approvals screen lists at most 200 pending members, so it cannot show all %d at once. Deal with the oldest members first and reload it for the next ones.', 'cosplay-event-attendees-manager' ),
				$count
			) ) . '</p>';
		}
	}

	// ---------------------------------------------------------------
	// Event enquiries new or overdue
	// ---------------------------------------------------------------

	/**
	 * First ten new or overdue enquiries in inbox order.
	 *
	 * The exact badge predicate, then the current inbox order
	 * with ID as the stable last key. Only the agreed queue
	 * fields are selected: no contact email or phone, no
	 * notes and no thread text.
	 *
	 * @param array $row Core queue row.
	 * @return void
	 */
	private static function render_queue_enquiries( $row ) {
		global $wpdb;
		$t         = CEAM_Database::get_table_names();
		$today     = current_time( 'Y-m-d' );
		$predicate = CEAM_Enquiries::needs_doing_predicate();
		$items     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT e.id, e.reference, e.event_title, e.status, e.reply_by, e.next_action, e.next_action_date, e.venue_town, e.date_mode, e.start_date, e.end_date, e.planned_month, e.assigned_user_id, e.converted_event_id, e.is_possible_duplicate, u.display_name AS assignee_name FROM {$t['enquiries']} e LEFT JOIN {$wpdb->users} u ON u.ID = e.assigned_user_id WHERE {$predicate} ORDER BY (status = 'new') DESC, (reply_by IS NOT NULL AND reply_by < %s) DESC, reply_by IS NULL ASC, reply_by ASC, last_activity_at DESC, e.id ASC LIMIT 10", $today, $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed predicate, its dates are prepared.
		$enabled   = self::quick_actions_enabled( 'enquiries' );
		$statuses  = CEAM_Enquiries::statuses();
		foreach ( $items as $item ) {
			$id      = (int) $item->id;
			$overdue = ! empty( $item->reply_by ) && $item->reply_by < $today && ! in_array( $item->status, array( 'unverified', 'declined', 'withdrawn', 'spam', 'duplicate', 'archived', 'confirmed' ), true );
			self::a_open_item( '' !== trim( (string) $item->event_title ) ? (string) $item->event_title : (string) $item->reference );
			self::a_line( __( 'Reference', 'cosplay-event-attendees-manager' ), (string) $item->reference );
			self::a_line( __( 'Status', 'cosplay-event-attendees-manager' ), isset( $statuses[ $item->status ] ) ? $statuses[ $item->status ] : (string) $item->status );
			self::a_line( __( 'Why it needs doing', 'cosplay-event-attendees-manager' ), 'new' === $item->status && $overdue
				? __( 'New and overdue', 'cosplay-event-attendees-manager' )
				: ( 'new' === $item->status ? __( 'New', 'cosplay-event-attendees-manager' ) : __( 'Overdue', 'cosplay-event-attendees-manager' ) ) );
			self::a_line( __( 'Reply by', 'cosplay-event-attendees-manager' ), ! empty( $item->reply_by ) ? self::a_date( $item->reply_by ) : __( 'Not set', 'cosplay-event-attendees-manager' ) );
			$next = '' !== trim( (string) $item->next_action ) ? (string) $item->next_action : __( 'Not set', 'cosplay-event-attendees-manager' );
			if ( ! empty( $item->next_action_date ) ) {
				$next .= ', ' . self::a_date( $item->next_action_date );
			}
			self::a_line( __( 'Next action', 'cosplay-event-attendees-manager' ), $next );
			self::a_line( __( 'Town', 'cosplay-event-attendees-manager' ), '' !== trim( (string) $item->venue_town ) ? (string) $item->venue_town : __( 'Not set', 'cosplay-event-attendees-manager' ) );
			self::a_line( __( 'Event date', 'cosplay-event-attendees-manager' ), CEAM_Enquiries::enquiry_date_text( $item ) );
			if ( empty( $item->assigned_user_id ) ) {
				$assignee = __( 'Nobody', 'cosplay-event-attendees-manager' );
			} elseif ( '' !== trim( (string) $item->assignee_name ) ) {
				$assignee = (string) $item->assignee_name;
			} else {
				$assignee = sprintf(
					/* translators: %d: user ID. */
					__( 'User %d (account missing)', 'cosplay-event-attendees-manager' ),
					(int) $item->assigned_user_id
				);
			}
			self::a_line( __( 'Assigned to', 'cosplay-event-attendees-manager' ), $assignee );
			$flags = array();
			if ( ! empty( $item->converted_event_id ) ) {
				$flags[] = __( 'Converted to an event', 'cosplay-event-attendees-manager' );
			}
			if ( ! empty( $item->is_possible_duplicate ) ) {
				$flags[] = __( 'Possible duplicate', 'cosplay-event-attendees-manager' );
			}
			if ( $flags ) {
				self::a_line( __( 'Flags', 'cosplay-event-attendees-manager' ), implode( ', ', $flags ) );
			}
			self::a_edit_link( admin_url( 'admin.php?page=ceam-enquiries&enquiry_id=' . $id ), __( 'Edit enquiry', 'cosplay-event-attendees-manager' ) );
			if ( $enabled ) {
				$offered = false;
				if ( 'new' === $item->status ) {
					$offered = true;
					self::a_consequence( __( 'Mark reviewing changes this New enquiry to Reviewing and writes an activity row. No email is sent, no secure link changes, and reply by stays as it is, so an overdue enquiry remains overdue.', 'cosplay-event-attendees-manager' ) );
					self::action_form( 'enquiries', 'reviewing', $id, __( 'Mark reviewing', 'cosplay-event-attendees-manager' ) );
				}
				if ( empty( $item->assigned_user_id ) ) {
					$offered = true;
					self::a_consequence( __( 'Assign to me assigns this unassigned enquiry to you and writes an activity row. No email is sent and its status and dates do not change.', 'cosplay-event-attendees-manager' ) );
					self::action_form( 'enquiries', 'assign', $id, __( 'Assign to me', 'cosplay-event-attendees-manager' ) );
				}
				if ( ! $offered ) {
					self::a_consequence( __( 'No quick action fits this enquiry: it is not New and it already has an assignee. Use Edit enquiry for every other change.', 'cosplay-event-attendees-manager' ) );
				}
			}
			self::a_close_item();
		}
		self::remainder( isset( $row['count'] ) ? (int) $row['count'] : count( $items ), count( $items ), isset( $row['url'] ) ? $row['url'] : '' );
	}

	// ---------------------------------------------------------------
	// Character proposals pending
	// ---------------------------------------------------------------

	/**
	 * First ten pending proposals, oldest first.
	 *
	 * Hidden pending proposals stay excluded with exactly the
	 * badge sanitisation. Reject with optional prefilled
	 * notes is the only quick action. Approve and Merge stay
	 * on the full moderation card, where their choices are
	 * real choices rather than defaults.
	 *
	 * @param array $row Core queue row.
	 * @return void
	 */
	private static function render_queue_proposals( $row ) {
		global $wpdb;
		$t      = CEAM_Database::get_table_names();
		$hidden = CEAM_Character_Proposals::needs_doing_hidden_ids();
		$sql    = "SELECT p.id, p.proposed_by, p.character_name, p.franchise, p.description, p.image_attachment_id, p.reference_links, p.admin_notes, p.created_at, u.ID AS account_id, u.display_name FROM {$t['proposals']} p LEFT JOIN {$wpdb->users} u ON u.ID = p.proposed_by WHERE p.status = 'pending'";
		if ( $hidden ) {
			$sql   .= ' AND p.id NOT IN (' . self::a_placeholders( count( $hidden ) ) . ')';
			$items  = (array) $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY p.created_at ASC, p.id ASC LIMIT 10', $hidden ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders only, values prepared.
		} else {
			$items = (array) $wpdb->get_results( $sql . ' ORDER BY p.created_at ASC, p.id ASC LIMIT 10' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no values in this branch.
		}
		$enabled = self::quick_actions_enabled( 'proposals' );
		foreach ( $items as $item ) {
			$id      = (int) $item->id;
			$matches = CEAM_Character_Proposals::find_catalogue_matches( $item->character_name, $item->franchise );
			self::a_open_item( (string) $item->character_name . ( '' !== trim( (string) $item->franchise ) ? ' (' . $item->franchise . ')' : '' ) );
			self::a_line( __( 'Franchise / Theme', 'cosplay-event-attendees-manager' ), '' !== trim( (string) $item->franchise ) ? (string) $item->franchise : __( 'Not given', 'cosplay-event-attendees-manager' ) );
			if ( '' !== trim( (string) $item->description ) ) {
				echo '<p><strong>' . esc_html__( 'Description', 'cosplay-event-attendees-manager' ) . ':</strong><br>' . nl2br( esc_html( (string) $item->description ) ) . '</p>';
			} else {
				self::a_line( __( 'Description', 'cosplay-event-attendees-manager' ), __( 'No description given.', 'cosplay-event-attendees-manager' ) );
			}
			self::a_line( __( 'Proposed by', 'cosplay-event-attendees-manager' ), ! empty( $item->account_id ) && '' !== trim( (string) $item->display_name )
				? (string) $item->display_name
				: sprintf(
					/* translators: %d: user ID. */
					__( 'User %d (account missing)', 'cosplay-event-attendees-manager' ),
					(int) $item->proposed_by
				) );
			self::a_line( __( 'Submitted', 'cosplay-event-attendees-manager' ), self::a_date( $item->created_at ) );
			$attachments = CEAM_Character_Proposals::proposal_attachments_html( $item );
			if ( '' !== $attachments ) {
				echo '<div class="ceam-needs-attachments">' . $attachments . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped helper, validated links only.
			}
			if ( $matches ) {
				echo '<p><strong>' . esc_html__( 'Existing catalogue matches', 'cosplay-event-attendees-manager' ) . ':</strong></p><ul>';
				foreach ( $matches as $match ) {
					$label = '#' . (int) $match->id . ' ' . (string) $match->character_name . ( '' !== trim( (string) $match->franchise ) ? ' (' . $match->franchise . ')' : '' );
					if ( ! empty( $match->is_reserved ) ) {
						$label .= ' [' . __( 'Reserved', 'cosplay-event-attendees-manager' ) . ']';
					}
					echo '<li>' . esc_html( $label ) . '</li>';
				}
				echo '</ul>';
				$reserved = CEAM_Character_Proposals::proposal_reserved_flag_html( $matches );
				if ( '' !== $reserved ) {
					echo '<p>' . $reserved . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped helper.
				}
			} else {
				self::a_line( __( 'Existing catalogue matches', 'cosplay-event-attendees-manager' ), __( 'None found', 'cosplay-event-attendees-manager' ) );
			}
			self::a_edit_link( admin_url( 'admin.php?page=ceam-proposals&ceam_filter=pending#ceam-moderate-' . $id ), __( 'Full moderation card', 'cosplay-event-attendees-manager' ) );
			if ( $enabled ) {
				self::a_consequence( __( 'Reject rejects this pending proposal only, leaves its stored name and franchise unchanged, and the proposer is usually emailed with the moderation notes below included. Clearing the notes box clears the stored notes. Approve and Merge are on the full moderation card only.', 'cosplay-event-attendees-manager' ) );
				$field_id = 'ceam-needs-doing-proposal-notes-' . $id;
				$fields   = '<p><label for="' . esc_attr( $field_id ) . '">' . esc_html__( 'Moderation notes (optional, included in the email)', 'cosplay-event-attendees-manager' ) . '</label><br><textarea id="' . esc_attr( $field_id ) . '" name="admin_notes" rows="3" class="large-text">' . esc_textarea( (string) $item->admin_notes ) . '</textarea></p>';
				self::action_form( 'proposals', 'reject', $id, __( 'Reject proposal', 'cosplay-event-attendees-manager' ), __( 'Click again to reject this proposal', 'cosplay-event-attendees-manager' ), array(), $fields );
			} elseif ( '' !== trim( (string) $item->admin_notes ) ) {
				echo '<p><strong>' . esc_html__( 'Moderation notes', 'cosplay-event-attendees-manager' ) . ':</strong><br>' . nl2br( esc_html( (string) $item->admin_notes ) ) . '</p>';
			} else {
				self::a_line( __( 'Moderation notes', 'cosplay-event-attendees-manager' ), __( 'None', 'cosplay-event-attendees-manager' ) );
			}
			self::a_close_item();
		}
		self::remainder( isset( $row['count'] ) ? (int) $row['count'] : count( $items ), count( $items ), isset( $row['url'] ) ? $row['url'] : '' );
	}

	// ---------------------------------------------------------------
	// Quick actions. Core has checked capability, database
	// readiness, POST, toggle and the per item, per action
	// nonce before any of these run. Posted values arrive in
	// $post, unslashed, so every method stays testable and
	// none reads the request itself.
	// ---------------------------------------------------------------

	/** Approve one pending registration. */
	private static function do_registrations_approve( $id, $post ) {
		return self::a_domain_result( CEAM_Registration_Admin::quick_approve_pending_registration( $id ) );
	}

	/** Withdraw one pending registration. */
	private static function do_registrations_withdraw( $id, $post ) {
		return self::a_domain_result( CEAM_Registration_Admin::quick_withdraw_pending_registration( $id ) );
	}

	/** Approve one pending member. */
	private static function do_members_approve( $id, $post ) {
		return self::a_domain_result( CEAM_Onboarding::quick_decide_pending_member( $id, 'approve' ) );
	}

	/** Decline one pending member. */
	private static function do_members_decline( $id, $post ) {
		return self::a_domain_result( CEAM_Onboarding::quick_decide_pending_member( $id, 'decline' ) );
	}

	/** Mark one New enquiry Reviewing. No mail. */
	private static function do_enquiries_reviewing( $id, $post ) {
		return self::a_domain_result( CEAM_Enquiries::quick_needs_doing_action( $id, 'reviewing' ) );
	}

	/** Assign one unassigned queue enquiry to the current user. No mail. */
	private static function do_enquiries_assign( $id, $post ) {
		return self::a_domain_result( CEAM_Enquiries::quick_needs_doing_action( $id, 'assign' ) );
	}

	/**
	 * Reject one pending proposal.
	 *
	 * Absent admin_notes preserves the stored notes. Present
	 * admin_notes, including a blank box, is the deliberate
	 * new value. A non-scalar posted value is invalid rather
	 * than being flattened into a decision.
	 */
	private static function do_proposals_reject( $id, $post ) {
		$post    = is_array( $post ) ? $post : array();
		$present = array_key_exists( 'admin_notes', $post );
		if ( $present && ! is_scalar( $post['admin_notes'] ) && null !== $post['admin_notes'] ) {
			return self::result( 'invalid' );
		}
		$notes = $present ? wp_strip_all_tags( sanitize_textarea_field( (string) $post['admin_notes'] ) ) : '';
		return self::a_domain_result( CEAM_Character_Proposals::quick_reject_pending_proposal( $id, $present, $notes ) );
	}
}
