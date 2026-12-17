<?php
/**
 * Overview Needs doing queues B (0.85.0): groups, history
 * queries, gallery photos and stuck mail.
 *
 * One trait of the Needs doing class. The core holds the
 * disclosure, summary, full screen link, settings toggles,
 * nonces, dispatch, notices and redirect; this file holds
 * the items for its four queues and the narrow action behind
 * each button, and nothing else. Queues A are a separate
 * trait. Every item shows the context its decision needs
 * before any button, buttons show only where that queue's
 * quick actions are switched on, and a switched off queue
 * still shows its items and full Edit links.
 *
 * The decisions, exactly as agreed:
 *
 * - Groups pending, oldest first. Name, logo, full
 *   description, location, the full website, Facebook and
 *   Instagram addresses as text, submitter, created time,
 *   member link count and Edit are shown, because everything
 *   approval would publish must be visible. Approve and
 *   publish as shown is two step, because the group becomes
 *   public; Reject is plain, because nothing is mailed,
 *   published, closed for good or removed, and the record
 *   and links are kept. The form carries a fingerprint of
 *   the displayed stored fields and CEAM_Groups locks,
 *   re-reads and conditionally updates a still pending row,
 *   exactly one. No mail, no link change.
 * - History queries received only, oldest update first.
 *   Account and login, inactive or gone, type, year, event,
 *   character, full message, full log, and counts and short
 *   lists of linked history, finished confirmed
 *   registrations and text-only matches are shown, with no
 *   email address. Ask for more information, Mark sorted
 *   and Do not change the history are all two step, because
 *   the member is usually emailed and two of them close the
 *   query for good. Each form has its own note textarea.
 *   CEAM_History_Queries locks the query and checks received,
 *   the updated time and the log fingerprint, the note rules
 *   and the account, changes no history, logs, then mails
 *   after the commit where that type is on.
 * - Gallery photos pending, one row per event. Event status,
 *   dates, pending, approved and total counts, frozen state
 *   and oldest pending time are shown, then up to ten pending
 *   photos in manual order, each with its position across
 *   every row, thumbnail linked to a larger size, filename,
 *   a missing attachment warning where there is one, credit
 *   in words, date and Edit. A frozen event shows no buttons.
 *   Approve photo is two step, because the photo becomes
 *   public and there is no unapprove; Remove photo is two
 *   step, because the gallery row is removed.
 *   CEAM_Event_Gallery locks the event then the photo and
 *   checks pending, the expected attachment and credit and,
 *   to approve, a usable image. A missing attachment can be
 *   removed and is never offered for approval. No mail.
 * - Mail queue items stuck, oldest claim first, by the one
 *   badge threshold and left joined so a missing campaign is
 *   labelled rather than lost. Claimed time and age, campaign
 *   and status, email type, recipient, subject, queued time
 *   and the warning that CEAM cannot know whether the
 *   original was handed to the mail system are shown; the
 *   body is never selected. Mark failed and Requeue, may
 *   duplicate are both two step. CEAM_Mail keeps its existing
 *   conditional updates and adds the exact claimed time:
 *   failed clears the body whatever the campaign, requeue
 *   takes an active or paused campaign only and sends
 *   nothing at once.
 *
 * Consequences are written beside every button, not left to
 * the confirmation label alone. Posted values arrive
 * unslashed from the core, are cleaned here or in the narrow
 * domain method, and no handler here reads the request.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait CEAM_Needs_Doing_B {

	// ---------------------------------------------------------------
	// Shared small pieces, prefixed so the traits cannot clash
	// ---------------------------------------------------------------

	/**
	 * One scalar posted value as a string, or ''.
	 *
	 * @param array  $post Posted values, unslashed by the core.
	 * @param string $key  Field name.
	 * @return string
	 */
	private static function b_post_string( $post, $key ) {
		return isset( $post[ $key ] ) && is_scalar( $post[ $key ] ) ? (string) $post[ $key ] : '';
	}

	/** A stored datetime for display, or a dash. */
	private static function b_datetime( $value ) {
		$parsed = DateTime::createFromFormat( '!Y-m-d H:i:s', (string) $value );
		return $parsed ? $parsed->format( 'd-m-Y H:i' ) : '-';
	}

	/**
	 * One labelled field, its value already escaped by the caller.
	 *
	 * @param string $label Label.
	 * @param string $html  Escaped value.
	 * @return void
	 */
	private static function b_field_html( $label, $html ) {
		echo '<dt><strong>' . esc_html( $label ) . '</strong></dt><dd>' . $html . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the caller escapes the value, as the contract above says.
	}

	/**
	 * One labelled plain text field, or Not given where it is empty.
	 *
	 * @param string $label Label.
	 * @param string $text  Plain text.
	 * @return void
	 */
	private static function b_field( $label, $text ) {
		$text = (string) $text;
		self::b_field_html( $label, '' !== trim( $text ) ? esc_html( $text ) : esc_html__( 'Not given', 'cosplay-event-attendees-manager' ) );
	}

	/**
	 * One full web address as its own text, so what approval
	 * would publish can be read and not just clicked.
	 *
	 * @param string $label Label.
	 * @param string $url   Stored address.
	 * @return void
	 */
	private static function b_url_field( $label, $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			self::b_field( $label, '' );
			return;
		}
		$clean = esc_url( $url );
		$html  = '' !== $clean ? '<a href="' . $clean . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>' : esc_html( $url );
		self::b_field_html( $label, $html );
	}

	/**
	 * A count and a short list, the rest left to the full screen.
	 *
	 * @param string   $label  Heading.
	 * @param string[] $labels Every label, in the domain order.
	 * @param string   $empty  Words where there are none.
	 * @return void
	 */
	private static function b_short_list( $label, $labels, $empty ) {
		$labels = (array) $labels;
		$html   = '<h4>' . esc_html( sprintf( /* translators: 1: list heading, 2: how many there are. */ __( '%1$s (%2$s)', 'cosplay-event-attendees-manager' ), $label, number_format_i18n( count( $labels ) ) ) ) . '</h4>';
		if ( ! $labels ) {
			echo $html . '<p>' . esc_html( $empty ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- heading escaped above.
			return;
		}
		$html .= '<ul>';
		foreach ( array_slice( $labels, 0, 5 ) as $item ) {
			$html .= '<li>' . esc_html( $item ) . '</li>';
		}
		$html .= '</ul>';
		if ( count( $labels ) > 5 ) {
			$html .= '<p class="description">' . esc_html( sprintf( /* translators: %s: how many more there are. */ __( 'And %s more on the full screen.', 'cosplay-event-attendees-manager' ), number_format_i18n( count( $labels ) - 5 ) ) ) . '</p>';
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped labels.
	}

	/** The consequences of one button, in plain words beside it. */
	private static function b_consequences( $text ) {
		echo '<p class="description">' . esc_html( $text ) . '</p>';
	}

	// ---------------------------------------------------------------
	// Groups pending
	// ---------------------------------------------------------------

	/**
	 * The pending groups, oldest first, everything approval
	 * would publish on show.
	 *
	 * @param array $row Queue row from the core.
	 * @return void
	 */
	private static function render_queue_groups( $row ) {
		$groups  = CEAM_Groups::needs_doing_pending( self::ITEM_LIMIT );
		$enabled = self::quick_actions_enabled( 'groups' );
		foreach ( $groups as $group ) {
			$submitter = $group->submitted_by ? get_userdata( (int) $group->submitted_by ) : false;
			if ( $submitter ) {
				$submitted_by = $submitter->display_name . ' (' . $submitter->user_login . ')';
			} elseif ( $group->submitted_by ) {
				$submitted_by = __( 'Account gone', 'cosplay-event-attendees-manager' );
			} else {
				$submitted_by = __( 'Not recorded', 'cosplay-event-attendees-manager' );
			}
			echo '<div class="ceam-needs-doing-item"><h3>' . esc_html( $group->group_name ) . '</h3>';
			if ( $group->logo_attachment_id ) {
				$logo = wp_get_attachment_image( (int) $group->logo_attachment_id, 'thumbnail', false, array( 'alt' => '' ) );
				echo $logo ? '<p>' . $logo . '</p>' : '<p class="description">' . esc_html__( 'Warning: the logo attachment is missing or is not a usable image.', 'cosplay-event-attendees-manager' ) . '</p>';
			}
			echo '<dl class="ceam-needs-doing-fields">';
			self::b_field_html( __( 'Description', 'cosplay-event-attendees-manager' ), '' !== trim( (string) $group->description ) ? nl2br( esc_html( $group->description ) ) : esc_html__( 'Not given', 'cosplay-event-attendees-manager' ) );
			self::b_field( __( 'Where based', 'cosplay-event-attendees-manager' ), $group->location );
			self::b_url_field( __( 'Website', 'cosplay-event-attendees-manager' ), $group->website_url );
			self::b_url_field( __( 'Facebook', 'cosplay-event-attendees-manager' ), $group->facebook_url );
			self::b_url_field( __( 'Instagram', 'cosplay-event-attendees-manager' ), $group->instagram_url );
			self::b_field( __( 'Logo', 'cosplay-event-attendees-manager' ), $group->logo_attachment_id ? sprintf( /* translators: %d: attachment ID. */ __( 'Attachment %d', 'cosplay-event-attendees-manager' ), (int) $group->logo_attachment_id ) : __( 'No logo', 'cosplay-event-attendees-manager' ) );
			self::b_field( __( 'Submitted by', 'cosplay-event-attendees-manager' ), $submitted_by );
			self::b_field( __( 'Created', 'cosplay-event-attendees-manager' ), self::b_datetime( $group->created_at ) );
			self::b_field( __( 'Member links', 'cosplay-event-attendees-manager' ), number_format_i18n( (int) $group->member_count ) );
			echo '</dl>';
			echo '<p><a href="' . esc_url( add_query_arg( array( 'page' => 'ceam-groups', 'group_id' => (int) $group->id ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Edit group', 'cosplay-event-attendees-manager' ) . '</a></p>';
			if ( $enabled ) {
				$hidden = array( 'ceam_nd_fingerprint' => CEAM_Groups::needs_doing_fingerprint( $group ) );
				self::b_consequences( __( 'Approve and publish as shown puts this group, with the description, addresses and logo above, in the public groups directory and the member picker. Nobody is emailed, the suggester is not linked to the group, and it can be rejected again later.', 'cosplay-event-attendees-manager' ) );
				self::action_form( 'groups', 'approve', (int) $group->id, __( 'Approve and publish as shown', 'cosplay-event-attendees-manager' ), __( 'Click again to approve and publish as shown', 'cosplay-event-attendees-manager' ), $hidden );
				self::b_consequences( __( 'Reject keeps the record and every member link, sends no email and can be approved again later. The group stays out of the public directory and the member picker.', 'cosplay-event-attendees-manager' ) );
				self::action_form( 'groups', 'reject', (int) $group->id, __( 'Reject', 'cosplay-event-attendees-manager' ), '', $hidden );
			}
			echo '</div>';
		}
		self::remainder( (int) $row['count'], count( $groups ), $row['url'] );
	}

	/** Approve one pending group exactly as it was shown. */
	private static function do_groups_approve( $id, $post ) {
		if ( ! self::quick_actions_enabled( 'groups' ) ) {
			return self::result( 'off' );
		}
		return self::result( CEAM_Groups::needs_doing_decision( (int) $id, 'approved', sanitize_text_field( self::b_post_string( $post, 'ceam_nd_fingerprint' ) ) ) );
	}

	/** Reject one pending group exactly as it was shown. */
	private static function do_groups_reject( $id, $post ) {
		if ( ! self::quick_actions_enabled( 'groups' ) ) {
			return self::result( 'off' );
		}
		return self::result( CEAM_Groups::needs_doing_decision( (int) $id, 'rejected', sanitize_text_field( self::b_post_string( $post, 'ceam_nd_fingerprint' ) ) ) );
	}

	// ---------------------------------------------------------------
	// History queries received
	// ---------------------------------------------------------------

	/**
	 * The member-facing note field for one history decision.
	 *
	 * @param int    $query_id Query ID.
	 * @param string $action   Action key.
	 * @param bool   $required Whether a note is required.
	 * @return string HTML.
	 */
	private static function b_note_field( $query_id, $action, $required ) {
		$field_id = 'ceam-nd-history-' . (int) $query_id . '-' . $action . '-note';
		return '<p><label for="' . esc_attr( $field_id ) . '">' . esc_html( $required ? __( 'Note to the member (required)', 'cosplay-event-attendees-manager' ) : __( 'Note to the member (optional)', 'cosplay-event-attendees-manager' ) ) . '</label><br>'
			. '<textarea id="' . esc_attr( $field_id ) . '" name="ceam_nd_note" rows="3" class="large-text" maxlength="' . esc_attr( CEAM_History_Queries::MESSAGE_LIMIT ) . '"' . ( $required ? ' required' : '' ) . '></textarea>'
			. '<span class="description">' . esc_html__( 'Shown to the member and logged. There is no internal note here.', 'cosplay-event-attendees-manager' ) . '</span></p>';
	}

	/**
	 * The received history queries, oldest update first, with
	 * the full message and log a decision needs.
	 *
	 * @param array $row Queue row from the core.
	 * @return void
	 */
	private static function render_queue_history_queries( $row ) {
		$items   = CEAM_History_Queries::needs_doing_items( self::ITEM_LIMIT );
		$enabled = self::quick_actions_enabled( 'history_queries' );
		foreach ( $items as $item ) {
			$query   = $item['query'];
			$account = $item['account'];
			$name    = $account ? $account['display_name'] : __( 'Account gone', 'cosplay-event-attendees-manager' );
			echo '<div class="ceam-needs-doing-item"><h3>' . esc_html( $item['type_label'] . ' - ' . $name ) . '</h3>';
			echo '<dl class="ceam-needs-doing-fields">';
			self::b_field( __( 'Account', 'cosplay-event-attendees-manager' ), $account ? $account['display_name'] . ' (' . $account['login'] . ', user ' . $account['id'] . ( $account['inactive'] ? ', ' . __( 'inactive now', 'cosplay-event-attendees-manager' ) : '' ) . ')' : __( 'Account gone', 'cosplay-event-attendees-manager' ) );
			self::b_field( __( 'Query type', 'cosplay-event-attendees-manager' ), $item['type_label'] );
			self::b_field( __( 'Year it should be', 'cosplay-event-attendees-manager' ), (string) $query->query_year );
			self::b_field( __( 'Event', 'cosplay-event-attendees-manager' ), $query->event_title ? $query->event_title : __( 'Not listed or not known', 'cosplay-event-attendees-manager' ) );
			self::b_field( __( 'Character', 'cosplay-event-attendees-manager' ), $query->character_name );
			self::b_field( __( 'Sent', 'cosplay-event-attendees-manager' ), $item['created'] );
			self::b_field( __( 'Updated', 'cosplay-event-attendees-manager' ), $item['updated'] );
			self::b_field_html( __( 'Message', 'cosplay-event-attendees-manager' ), nl2br( esc_html( (string) $query->message ) ) );
			echo '</dl>';
			self::b_short_list( __( 'Current linked history', 'cosplay-event-attendees-manager' ), $item['linked'], __( 'No history entry is linked to this account.', 'cosplay-event-attendees-manager' ) );
			self::b_short_list( __( 'Confirmed registrations for finished events', 'cosplay-event-attendees-manager' ), $item['finished'], __( 'None.', 'cosplay-event-attendees-manager' ) );
			self::b_short_list( __( 'Possible text-only matches', 'cosplay-event-attendees-manager' ), $item['matches'], __( 'None by exact name or email.', 'cosplay-event-attendees-manager' ) );
			echo '<p class="description">' . esc_html__( 'A text-only match is a suggestion, never a link, and a shared family email can match somebody else. Linking, adding, correcting or moving an entry stays on the full screen.', 'cosplay-event-attendees-manager' ) . '</p>';
			echo '<h4>' . esc_html__( 'Log', 'cosplay-event-attendees-manager' ) . '</h4>';
			if ( $item['logs'] ) {
				echo '<ul>';
				foreach ( $item['logs'] as $log ) {
					echo '<li><strong>' . esc_html( $log['action'] ) . '</strong> - ' . esc_html( $log['actor'] ) . ' (' . esc_html( $log['actor_type'] ) . '), ' . esc_html( $log['time'] );
					if ( $log['history_entry_id'] ) {
						echo ', ' . esc_html( sprintf( /* translators: %d: history entry ID. */ __( 'history entry %d', 'cosplay-event-attendees-manager' ), $log['history_entry_id'] ) );
					}
					if ( $log['event_id'] ) {
						echo ', ' . esc_html( sprintf( /* translators: %d: event ID. */ __( 'event %d', 'cosplay-event-attendees-manager' ), $log['event_id'] ) );
					}
					if ( '' !== trim( $log['note'] ) ) {
						echo '<br>' . nl2br( esc_html( $log['note'] ) );
					}
					echo '</li>';
				}
				echo '</ul>';
			} else {
				echo '<p>' . esc_html__( 'No log rows.', 'cosplay-event-attendees-manager' ) . '</p>';
			}
			echo '<p><a href="' . esc_url( add_query_arg( array( 'page' => 'ceam-history-queries', 'query_id' => (int) $query->id ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Edit history query', 'cosplay-event-attendees-manager' ) . '</a></p>';
			if ( $enabled ) {
				$hidden = array(
					'ceam_nd_updated_at'      => (string) $query->updated_at,
					'ceam_nd_log_fingerprint' => $item['log_fingerprint'],
				);
				$mailed = $account ? __( 'The member is usually emailed, where that email type is switched on.', 'cosplay-event-attendees-manager' ) : __( 'No email can be sent, because the account is gone.', 'cosplay-event-attendees-manager' );
				if ( $account ) {
					self::b_consequences( __( 'Ask for more information changes no history and leaves the query open.', 'cosplay-event-attendees-manager' ) . ' ' . $mailed );
					self::action_form( 'history_queries', 'needs_info', (int) $query->id, __( 'Ask for more information', 'cosplay-event-attendees-manager' ), __( 'Click again to ask for more information', 'cosplay-event-attendees-manager' ), $hidden, self::b_note_field( (int) $query->id, 'needs_info', true ) );
				}
				self::b_consequences( __( 'Mark sorted changes no history by itself. The query closes and cannot be reopened.', 'cosplay-event-attendees-manager' ) . ' ' . $mailed );
				self::action_form( 'history_queries', 'sorted', (int) $query->id, __( 'Mark sorted', 'cosplay-event-attendees-manager' ), __( 'Click again to mark sorted and close', 'cosplay-event-attendees-manager' ), $hidden, self::b_note_field( (int) $query->id, 'sorted', false ) );
				self::b_consequences( __( 'Do not change the history leaves the history exactly as it is. The query closes and cannot be reopened.', 'cosplay-event-attendees-manager' ) . ' ' . $mailed );
				self::action_form( 'history_queries', 'declined', (int) $query->id, __( 'Do not change the history', 'cosplay-event-attendees-manager' ), __( 'Click again to close as not changed', 'cosplay-event-attendees-manager' ), $hidden, self::b_note_field( (int) $query->id, 'declined', true ) );
			}
			echo '</div>';
		}
		self::remainder( (int) $row['count'], count( $items ), $row['url'] );
	}

	/**
	 * One history decision, the note still raw so its posted
	 * length is judged before anything is cleaned.
	 *
	 * @param int    $id       Query ID.
	 * @param array  $post     Posted values, unslashed by the core.
	 * @param string $decision needs_info, sorted or declined.
	 * @return array Core result.
	 */
	private static function b_history_decision( $id, $post, $decision ) {
		if ( ! self::quick_actions_enabled( 'history_queries' ) ) {
			return self::result( 'off' );
		}
		return self::result( CEAM_History_Queries::needs_doing_decision(
			(int) $id,
			$decision,
			self::b_post_string( $post, 'ceam_nd_note' ),
			sanitize_text_field( self::b_post_string( $post, 'ceam_nd_updated_at' ) ),
			sanitize_text_field( self::b_post_string( $post, 'ceam_nd_log_fingerprint' ) )
		) );
	}

	/** Ask the member for more information, query still open. */
	private static function do_history_queries_needs_info( $id, $post ) {
		return self::b_history_decision( $id, $post, 'needs_info' );
	}

	/** Mark one received query sorted, changing no history. */
	private static function do_history_queries_sorted( $id, $post ) {
		return self::b_history_decision( $id, $post, 'sorted' );
	}

	/** Close one received query as not changed. */
	private static function do_history_queries_declined( $id, $post ) {
		return self::b_history_decision( $id, $post, 'declined' );
	}

	// ---------------------------------------------------------------
	// Gallery photos pending, one row per event
	// ---------------------------------------------------------------

	/** An event status in words. */
	private static function b_event_status( $status ) {
		$labels = array(
			'draft'    => __( 'Draft', 'cosplay-event-attendees-manager' ),
			'open'     => __( 'Open', 'cosplay-event-attendees-manager' ),
			'closed'   => __( 'Closed', 'cosplay-event-attendees-manager' ),
			'archived' => __( 'Archived', 'cosplay-event-attendees-manager' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * One event's pending photos in manual order, with the
	 * event around them. A frozen event shows no buttons.
	 *
	 * @param array $row Queue row from the core, with its event ID.
	 * @return void
	 */
	private static function render_queue_gallery( $row ) {
		$event_id = isset( $row['event_id'] ) ? (int) $row['event_id'] : 0;
		$context  = CEAM_Event_Gallery::needs_doing_context( $event_id, self::ITEM_LIMIT );
		if ( ! $context ) {
			echo '<p>' . esc_html__( 'This event is no longer there. Reload Overview.', 'cosplay-event-attendees-manager' ) . '</p>';
			return;
		}
		$event   = $context['event'];
		$enabled = self::quick_actions_enabled( 'gallery' ) && ! $context['frozen'];
		$edit    = add_query_arg( array( 'page' => 'ceam-event-gallery', 'event_id' => $event_id ), admin_url( 'admin.php' ) );
		echo '<dl class="ceam-needs-doing-fields">';
		self::b_field( __( 'Event', 'cosplay-event-attendees-manager' ), $event->title );
		self::b_field( __( 'Status', 'cosplay-event-attendees-manager' ), self::b_event_status( $event->status ) );
		self::b_field( __( 'Dates', 'cosplay-event-attendees-manager' ), CEAM_Admin_Navigation::event_date_text( $event ) );
		self::b_field( __( 'Pending photos', 'cosplay-event-attendees-manager' ), number_format_i18n( $context['pending_count'] ) );
		self::b_field( __( 'Approved photos', 'cosplay-event-attendees-manager' ), number_format_i18n( $context['approved_count'] ) );
		self::b_field( __( 'Photos in all', 'cosplay-event-attendees-manager' ), number_format_i18n( $context['total_count'] ) );
		self::b_field( __( 'Frozen', 'cosplay-event-attendees-manager' ), $context['frozen'] ? __( 'Yes, frozen', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ) );
		self::b_field( __( 'Oldest pending photo', 'cosplay-event-attendees-manager' ), self::b_datetime( $context['oldest_pending'] ) );
		echo '</dl>';
		if ( $context['frozen'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( CEAM_Archive::frozen_message() ) . '</p></div>';
		}
		echo '<p><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit gallery', 'cosplay-event-attendees-manager' ) . '</a></p>';
		foreach ( $context['photos'] as $item ) {
			$photo = $item['photo'];
			echo '<div class="ceam-needs-doing-item"><h3>' . esc_html( $item['filename'] ) . '</h3>';
			if ( $item['usable'] ) {
				$thumbnail = wp_get_attachment_image( (int) $photo->attachment_id, 'thumbnail', false, array( 'alt' => '' ) );
				if ( ! $thumbnail ) {
					$thumbnail = '<img src="' . esc_url( $item['large_url'] ) . '" alt="">';
				}
				echo '<p><a href="' . esc_url( $item['large_url'] ) . '" target="_blank" rel="noopener noreferrer">' . $thumbnail . '</a></p>';
			} else {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Warning: this attachment is missing or is not a usable image, so the photo cannot be approved. The pending gallery row can still be removed.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			}
			echo '<dl class="ceam-needs-doing-fields">';
			self::b_field( __( 'Filename', 'cosplay-event-attendees-manager' ), $item['filename'] );
			self::b_field( __( 'Attachment', 'cosplay-event-attendees-manager' ), (string) (int) $photo->attachment_id );
			self::b_field( __( 'Position', 'cosplay-event-attendees-manager' ), sprintf( /* translators: 1: position, 2: photos in the gallery. */ __( '%1$s of %2$s', 'cosplay-event-attendees-manager' ), number_format_i18n( $item['position'] ), number_format_i18n( $context['total_count'] ) ) );
			self::b_field( __( 'Credit', 'cosplay-event-attendees-manager' ), $item['credit_text'] );
			self::b_field( __( 'Submitted', 'cosplay-event-attendees-manager' ), self::b_datetime( $photo->created_at ) );
			echo '</dl>';
			echo '<p><a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit gallery', 'cosplay-event-attendees-manager' ) . '</a></p>';
			if ( $enabled ) {
				$hidden = array(
					'ceam_event_id'         => $event_id,
					'ceam_nd_attachment_id' => (int) $photo->attachment_id,
					'ceam_nd_credit'        => $item['credit'],
				);
				if ( $item['usable'] ) {
					self::b_consequences( __( 'Approve photo publishes it in this event gallery in the place it already holds, with the credit above. Nobody is emailed and there is no unapprove button.', 'cosplay-event-attendees-manager' ) );
					self::action_form( 'gallery', 'approve', (int) $photo->id, __( 'Approve photo', 'cosplay-event-attendees-manager' ), __( 'Click again to approve and publish this photo', 'cosplay-event-attendees-manager' ), $hidden );
				}
				self::b_consequences( __( 'Remove photo deletes this pending gallery row and renumbers the remaining photos. The Media Library file stays and nobody is emailed.', 'cosplay-event-attendees-manager' ) );
				self::action_form( 'gallery', 'remove', (int) $photo->id, __( 'Remove photo', 'cosplay-event-attendees-manager' ), __( 'Click again to remove this photo from the gallery', 'cosplay-event-attendees-manager' ), $hidden );
			}
			echo '</div>';
		}
		self::remainder( (int) $row['count'], count( $context['photos'] ), $row['url'] );
	}

	/**
	 * One gallery decision, returning to its own event group.
	 *
	 * @param int    $id     Gallery row ID.
	 * @param array  $post   Posted values, unslashed by the core.
	 * @param string $action approve or remove.
	 * @return array Core result, with the event ID.
	 */
	private static function b_gallery_decision( $id, $post, $action ) {
		$event_id = absint( self::b_post_string( $post, 'ceam_event_id' ) );
		if ( ! self::quick_actions_enabled( 'gallery' ) ) {
			return self::result( 'off', $event_id );
		}
		$done = CEAM_Event_Gallery::needs_doing_photo_decision(
			(int) $id,
			$action,
			$event_id,
			absint( self::b_post_string( $post, 'ceam_nd_attachment_id' ) ),
			sanitize_text_field( self::b_post_string( $post, 'ceam_nd_credit' ) )
		);
		return self::result( $done['notice'], (int) $done['event_id'] );
	}

	/** Publish one pending photo exactly as it was shown. */
	private static function do_gallery_approve( $id, $post ) {
		return self::b_gallery_decision( $id, $post, 'approve' );
	}

	/** Remove one pending gallery row, the file kept. */
	private static function do_gallery_remove( $id, $post ) {
		return self::b_gallery_decision( $id, $post, 'remove' );
	}

	// ---------------------------------------------------------------
	// Mail queue items stuck
	// ---------------------------------------------------------------

	/**
	 * How long a row has been claimed, in words. Both times
	 * are stored site times, so they are compared as stored.
	 *
	 * @param string $claimed_at Stored claimed time.
	 * @return string
	 */
	private static function b_claim_age( $claimed_at ) {
		$claimed = strtotime( (string) $claimed_at . ' UTC' );
		$now     = strtotime( current_time( 'mysql' ) . ' UTC' );
		if ( false === $claimed || false === $now || $now <= $claimed ) {
			return '-';
		}
		return human_time_diff( $claimed, $now );
	}

	/** A campaign status in words. */
	private static function b_campaign_status( $status ) {
		$labels = array(
			'active'    => __( 'Active', 'cosplay-event-attendees-manager' ),
			'paused'    => __( 'Paused', 'cosplay-event-attendees-manager' ),
			'completed' => __( 'Completed', 'cosplay-event-attendees-manager' ),
			'cancelled' => __( 'Cancelled', 'cosplay-event-attendees-manager' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * The stuck mail rows, oldest claim first, no body ever.
	 *
	 * @param array $row Queue row from the core.
	 * @return void
	 */
	private static function render_queue_mail( $row ) {
		$items   = CEAM_Mail::needs_doing_stuck( self::ITEM_LIMIT );
		$enabled = self::quick_actions_enabled( 'mail' );
		$types   = CEAM_Mail::get_log_type_labels();
		foreach ( $items as $item ) {
			$missing = empty( $item->campaign_found );
			echo '<div class="ceam-needs-doing-item"><h3>' . esc_html( '' !== trim( (string) $item->subject ) ? $item->subject : __( 'Stuck mail', 'cosplay-event-attendees-manager' ) ) . '</h3>';
			echo '<dl class="ceam-needs-doing-fields">';
			self::b_field( __( 'Claimed', 'cosplay-event-attendees-manager' ), self::b_datetime( $item->claimed_at ) );
			self::b_field( __( 'Age', 'cosplay-event-attendees-manager' ), self::b_claim_age( $item->claimed_at ) );
			self::b_field( __( 'Campaign', 'cosplay-event-attendees-manager' ), $missing ? sprintf( /* translators: %d: campaign ID with no campaign row. */ __( 'Campaign missing (campaign %d)', 'cosplay-event-attendees-manager' ), (int) $item->campaign_id ) : $item->campaign_label );
			self::b_field( __( 'Campaign status', 'cosplay-event-attendees-manager' ), $missing ? __( 'Missing', 'cosplay-event-attendees-manager' ) : self::b_campaign_status( $item->campaign_status ) );
			self::b_field( __( 'Email type', 'cosplay-event-attendees-manager' ), $missing ? __( 'Not known', 'cosplay-event-attendees-manager' ) : ( isset( $types[ $item->email_type ] ) ? $types[ $item->email_type ] : $item->email_type ) );
			self::b_field( __( 'Recipient', 'cosplay-event-attendees-manager' ), $item->recipient_email );
			self::b_field( __( 'Subject', 'cosplay-event-attendees-manager' ), $item->subject );
			self::b_field( __( 'Queued', 'cosplay-event-attendees-manager' ), self::b_datetime( $item->created_at ) );
			echo '</dl>';
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'CEAM cannot know whether the original was handed to the mail system. The send was claimed and never finished, so it may or may not have gone.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ceam-mail-queue' ) ) . '">' . esc_html__( 'Open mail queue', 'cosplay-event-attendees-manager' ) . '</a></p>';
			if ( $enabled ) {
				$hidden = array( 'ceam_nd_claimed_at' => (string) $item->claimed_at );
				self::b_consequences( __( 'Mark failed leaves it unsent by CEAM, although the original may already have been handed over. The stored message text is cleared and CEAM cannot retry it.', 'cosplay-event-attendees-manager' ) );
				self::action_form( 'mail', 'failed', (int) $item->id, __( 'Mark failed', 'cosplay-event-attendees-manager' ), __( 'Click again to mark failed and clear the message text', 'cosplay-event-attendees-manager' ), $hidden );
				if ( ! $missing && in_array( $item->campaign_status, array( 'active', 'paused' ), true ) ) {
					$waits = 'paused' === $item->campaign_status ? __( 'The campaign is paused, so it waits until the campaign is resumed.', 'cosplay-event-attendees-manager' ) : __( 'A later batch sends it under the hourly ceiling.', 'cosplay-event-attendees-manager' );
					self::b_consequences( __( 'Requeue, may duplicate: the person may receive it twice, and nothing sends immediately.', 'cosplay-event-attendees-manager' ) . ' ' . $waits );
					self::action_form( 'mail', 'requeue', (int) $item->id, __( 'Requeue, may duplicate', 'cosplay-event-attendees-manager' ), __( 'Click again to requeue, knowing it may duplicate', 'cosplay-event-attendees-manager' ), $hidden );
				} else {
					self::b_consequences( $missing ? __( 'Requeue is not offered, because the campaign is missing.', 'cosplay-event-attendees-manager' ) : __( 'Requeue is not offered, because the campaign is no longer active or paused.', 'cosplay-event-attendees-manager' ) );
				}
			}
			echo '</div>';
		}
		self::remainder( (int) $row['count'], count( $items ), $row['url'] );
	}

	/** Mark one stuck row failed, its body cleared. */
	private static function do_mail_failed( $id, $post ) {
		if ( ! self::quick_actions_enabled( 'mail' ) ) {
			return self::result( 'off' );
		}
		return self::result( CEAM_Mail::needs_doing_stuck_decision( (int) $id, 'failed', sanitize_text_field( self::b_post_string( $post, 'ceam_nd_claimed_at' ) ) ) );
	}

	/** Requeue one stuck row, may duplicate, nothing sent now. */
	private static function do_mail_requeue( $id, $post ) {
		if ( ! self::quick_actions_enabled( 'mail' ) ) {
			return self::result( 'off' );
		}
		return self::result( CEAM_Mail::needs_doing_stuck_decision( (int) $id, 'requeue', sanitize_text_field( self::b_post_string( $post, 'ceam_nd_claimed_at' ) ) ) );
	}
}
