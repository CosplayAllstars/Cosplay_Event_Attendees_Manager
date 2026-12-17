<?php
/**
 * Overview Needs doing queues and quick actions (0.85.0).
 *
 * This core class owns the fixed queue and action list, the
 * expandable Overview panel, the per item and per action
 * forms, the one POST handler and the fixed notices. The
 * items and the narrow work for each queue live in two
 * traits: CEAM_Needs_Doing_A for registrations, members,
 * enquiries and character proposals, and
 * CEAM_Needs_Doing_B for groups, history queries, gallery
 * photos and stuck mail.
 *
 * Contract with those traits:
 *
 * - private static render_queue_<key>( $row ) prints the
 *   items and the remainder line only. The row has count,
 *   label, url, action, key and event_id, with event_id 0
 *   except for gallery. This class prints the details and
 *   summary, and the full screen link inside the body.
 * - private static do_<key>_<action>( $id, $post ) does
 *   one narrow action and returns self::result().
 * - A trait re-reads its item and requires the expected
 *   queue state. Missing, changed and already dealt with
 *   items are stale, never success for zero rows.
 *
 * No free return address is accepted. A quick action always
 * returns to Overview with a queue key from the fixed list,
 * a fixed notice key, the gallery event ID where there is
 * one, and the queue anchor. Unknown queues fall back to
 * Overview itself. The WordPress Dashboard widget is not
 * touched here and stays aggregate counts only.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Needs_Doing {

	use CEAM_Needs_Doing_A;
	use CEAM_Needs_Doing_B;

	/** Items shown in one queue, or one gallery event group. */
	const ITEM_LIMIT = 10;

	/**
	 * Register the one quick action handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_ceam_needs_doing_action', array( __CLASS__, 'handle_action' ) );
	}

	/**
	 * The eight queues, their exact quick actions and their
	 * Settings toggle wording.
	 *
	 * This is the whitelist for rendering, forms, nonces,
	 * dispatch, return addresses and options. A queue or
	 * action that is not here cannot be posted, however the
	 * request is written. The setting description names
	 * exactly the buttons that toggle controls.
	 *
	 * @return array Queue key to actions, label and description.
	 */
	public static function queues() {
		return array(
			'registrations'   => array(
				'actions'     => array( 'approve', 'withdraw' ),
				'label'       => __( 'Registration quick actions', 'cosplay-event-attendees-manager' ),
				'description' => __( 'On by default. Approve and Withdraw buttons in the registrations queue.', 'cosplay-event-attendees-manager' ),
			),
			'members'         => array(
				'actions'     => array( 'approve', 'decline' ),
				'label'       => __( 'Member approval quick actions', 'cosplay-event-attendees-manager' ),
				'description' => __( 'On by default. Approve and Decline buttons in the members queue.', 'cosplay-event-attendees-manager' ),
			),
			'enquiries'       => array(
				'actions'     => array( 'reviewing', 'assign' ),
				'label'       => __( 'Enquiry quick actions', 'cosplay-event-attendees-manager' ),
				'description' => __( 'On by default. Mark reviewing and Assign to me buttons in the enquiries queue.', 'cosplay-event-attendees-manager' ),
			),
			'proposals'       => array(
				'actions'     => array( 'reject' ),
				'label'       => __( 'Character proposal quick actions', 'cosplay-event-attendees-manager' ),
				'description' => __( 'On by default. Reject with optional notes in the proposals queue.', 'cosplay-event-attendees-manager' ),
			),
			'groups'          => array(
				'actions'     => array( 'approve', 'reject' ),
				'label'       => __( 'Group quick actions', 'cosplay-event-attendees-manager' ),
				'description' => __( 'On by default. Approve and Reject buttons in the groups queue.', 'cosplay-event-attendees-manager' ),
			),
			'history_queries' => array(
				'actions'     => array( 'needs_info', 'sorted', 'declined' ),
				'label'       => __( 'History query quick actions', 'cosplay-event-attendees-manager' ),
				'description' => __( 'On by default. Ask for more information, Mark sorted and Do not change in the history queue.', 'cosplay-event-attendees-manager' ),
			),
			'gallery'         => array(
				'actions'     => array( 'approve', 'remove' ),
				'label'       => __( 'Gallery quick actions', 'cosplay-event-attendees-manager' ),
				'description' => __( 'On by default. Approve photo and Remove photo in the gallery groups.', 'cosplay-event-attendees-manager' ),
			),
			'mail'            => array(
				'actions'     => array( 'failed', 'requeue' ),
				'label'       => __( 'Mail queue quick actions', 'cosplay-event-attendees-manager' ),
				'description' => __( 'On by default. Mark failed and Requeue for stuck mail.', 'cosplay-event-attendees-manager' ),
			),
		);
	}

	/**
	 * Fixed notices. The address carries a key only, never
	 * wording, a name or anything from the request.
	 *
	 * Stale, which includes missing, and switched off use
	 * the new CEAM-GEN-016. The registration and frozen
	 * refusals keep the codes their full screens already
	 * use for the same condition.
	 *
	 * @return array Notice key to type and message.
	 */
	public static function notices() {
		return array(
			'done'             => array(
				'type'    => 'success',
				'message' => __( 'Done. The Needs doing list below has been updated.', 'cosplay-event-attendees-manager' ),
			),
			'done_mail_failed' => array(
				'type'    => 'warning',
				'message' => __( 'The decision was saved, but the email could not be sent. Check the Mail log and the site mail setup.', 'cosplay-event-attendees-manager' ),
			),
			'stale'            => array(
				'type'    => 'error',
				'message' => CEAM_Faults::tag( 'CEAM-GEN-016', __( 'This has already been dealt with, or it has changed or gone since Overview was loaded. Nothing was changed. Reload Overview and check the item as it is now.', 'cosplay-event-attendees-manager' ) ),
			),
			'error'            => array(
				'type'    => 'error',
				'message' => __( 'That quick action could not be completed. Check the item on its full screen before trying again, and check the error log if it happens again.', 'cosplay-event-attendees-manager' ),
			),
			'off'              => array(
				'type'    => 'error',
				'message' => CEAM_Faults::tag( 'CEAM-GEN-016', __( 'That quick action is switched off in Settings, Advanced, so nothing was changed. The full screen still works.', 'cosplay-event-attendees-manager' ) ),
			),
			'invalid'          => array(
				'type'    => 'error',
				'message' => __( 'That quick action was not recognised, so nothing was changed. Reload Overview and try again from the item there.', 'cosplay-event-attendees-manager' ),
			),
			'frozen'           => array(
				'type'    => 'error',
				'message' => CEAM_Faults::tag( 'CEAM-EVENT-001', __( 'This event is archived and frozen, so it cannot be changed. Un-archive it first (Events screen - saving it with a different status), or turn off "Freeze archived events" in Settings.', 'cosplay-event-attendees-manager' ) ),
			),
			'capacity'         => array(
				'type'    => 'error',
				'message' => CEAM_Faults::tag( 'CEAM-REG-034', __( 'That registration could not be approved because a character has reached its allocation limit for an activity. Open it and change the character or activities first.', 'cosplay-event-attendees-manager' ) ),
			),
			'no_character'     => array(
				'type'    => 'error',
				'message' => CEAM_Faults::tag( 'CEAM-REG-033', __( 'That registration has no character selected for every date. Open it and choose characters before approving.', 'cosplay-event-attendees-manager' ) ),
			),
			'no_activities'    => array(
				'type'    => 'error',
				'message' => CEAM_Faults::tag( 'CEAM-REG-032', __( 'That registration has no attendance activities to approve. Open it and add some first.', 'cosplay-event-attendees-manager' ) ),
			),
			'note_required'    => array(
				'type'    => 'error',
				'message' => CEAM_Faults::tag( 'CEAM-HIST-034', __( 'A note is required for that history query decision, so nothing was changed. Open the query again, write the note, and try again.', 'cosplay-event-attendees-manager' ) ),
			),
		);
	}

	/**
	 * One quick action result, in the one shape.
	 *
	 * An unknown notice key becomes error, so a trait can
	 * never put free wording or a new key into the return
	 * address. A saved decision whose email failed is a
	 * success for the decision and for clearing the counts;
	 * its notice says plainly that the email failed.
	 *
	 * @param string $notice   Fixed notice key.
	 * @param int    $event_id Gallery event ID, or 0.
	 * @return array Notice, event_id and success.
	 */
	public static function result( $notice = 'done', $event_id = 0 ) {
		$notice = is_scalar( $notice ) ? sanitize_key( (string) $notice ) : '';
		if ( ! isset( self::notices()[ $notice ] ) ) {
			$notice = 'error';
		}
		return array(
			'notice'   => $notice,
			'event_id' => absint( $event_id ),
			'success'  => in_array( $notice, array( 'done', 'done_mail_failed' ), true ),
		);
	}

	/**
	 * Settings option for one queue, or empty where the
	 * queue is not in the fixed list.
	 *
	 * @param string $queue Queue key.
	 * @return string Option name, or ''.
	 */
	public static function quick_actions_option( $queue ) {
		$queue = is_scalar( $queue ) ? sanitize_key( (string) $queue ) : '';
		return isset( self::queues()[ $queue ] ) ? 'ceam_overview_' . $queue . '_quick_actions_enabled' : '';
	}

	/**
	 * Whether one queue may show and accept quick actions.
	 *
	 * On by default. No default is registered with the
	 * setting; the fallback lives here, where the value is
	 * read, as with the settings before it. Off never hides
	 * the count, the items or the full screen, and an
	 * unknown queue is never on.
	 *
	 * @param string $queue Queue key.
	 * @return bool
	 */
	public static function quick_actions_enabled( $queue ) {
		$option = self::quick_actions_option( $queue );
		return '' !== $option && 'no' !== get_option( $option, 'yes' );
	}

	/**
	 * Whether a queue and action pair is in the fixed list.
	 *
	 * @param string $queue  Queue key.
	 * @param string $action Action key.
	 * @return bool
	 */
	private static function is_known_action( $queue, $action ) {
		$queues = self::queues();
		return isset( $queues[ $queue ] ) && in_array( $action, $queues[ $queue ]['actions'], true );
	}

	/**
	 * Print one quick action form.
	 *
	 * POST only, one form per item and action, with a nonce
	 * for that queue, action and item. State changing GET
	 * links from the full screens are never reused here.
	 * Extra hidden fields cannot replace the routing fields
	 * or the nonce. A confirm label arms the house two step
	 * button; the server guards do not depend on it.
	 *
	 * @param string $queue         Queue key.
	 * @param string $action        Action key.
	 * @param int    $id            Item ID.
	 * @param string $label         Button wording.
	 * @param string $confirm_label Second click wording, or ''.
	 * @param array  $hidden        Extra hidden name to scalar value.
	 * @param string $fields_html   Fields already escaped by the caller.
	 * @return void
	 */
	public static function action_form( $queue, $action, $id, $label, $confirm_label = '', $hidden = array(), $fields_html = '' ) {
		$queue  = is_scalar( $queue ) ? sanitize_key( (string) $queue ) : '';
		$action = is_scalar( $action ) ? sanitize_key( (string) $action ) : '';
		$id     = absint( $id );
		if ( ! self::is_known_action( $queue, $action ) || ! $id ) {
			return;
		}
		echo '<form class="ceam-needs-action-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="ceam_needs_doing_action">';
		echo '<input type="hidden" name="ceam_queue" value="' . esc_attr( $queue ) . '">';
		echo '<input type="hidden" name="ceam_quick_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="ceam_item_id" value="' . esc_attr( $id ) . '">';
		$reserved = array( 'action', 'ceam_queue', 'ceam_quick_action', 'ceam_item_id', '_wpnonce', '_wp_http_referer' );
		foreach ( (array) $hidden as $name => $value ) {
			$name = sanitize_key( (string) $name );
			if ( '' === $name || in_array( $name, $reserved, true ) || ! is_scalar( $value ) ) {
				continue;
			}
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		wp_nonce_field( 'ceam_needs_doing_' . $queue . '_' . $action . '_' . $id );
		if ( is_scalar( $fields_html ) && '' !== (string) $fields_html ) {
			echo (string) $fields_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the calling queue escapes its own fields, as the contract above says.
		}
		$confirm_label = is_scalar( $confirm_label ) ? (string) $confirm_label : '';
		echo '<button type="submit" class="button' . ( '' !== $confirm_label ? ' ceam-confirm-submit' : '' ) . '"' . ( '' !== $confirm_label ? ' data-ceam-confirm-label="' . esc_attr( $confirm_label ) . '"' : '' ) . '>' . esc_html( (string) $label ) . '</button>';
		echo '</form>';
	}

	/**
	 * Plain date, or date and time, from a stored value.
	 *
	 * A date on its own is read at noon, so a timezone
	 * offset can never move it to the day before. Empty,
	 * zero and unreadable values print nothing.
	 *
	 * @param string|null $mysql_or_date Stored date or date time.
	 * @return string
	 */
	public static function date_text( $mysql_or_date ) {
		if ( ! is_scalar( $mysql_or_date ) ) {
			return '';
		}
		$value = trim( (string) $mysql_or_date );
		if ( '' === $value || 0 === strpos( $value, '0000-00-00' ) ) {
			return '';
		}
		$date_format = get_option( 'date_format' );
		$date_format = is_scalar( $date_format ) && '' !== (string) $date_format ? (string) $date_format : 'j F Y';
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$time = strtotime( $value . ' 12:00:00' );
			return false === $time ? '' : date_i18n( $date_format, $time );
		}
		$time = strtotime( $value );
		if ( false === $time ) {
			return '';
		}
		$time_format = get_option( 'time_format' );
		$time_format = is_scalar( $time_format ) && '' !== (string) $time_format ? (string) $time_format : 'H:i';
		return date_i18n( $date_format . ' ' . $time_format, $time );
	}

	/**
	 * The and N more line under a capped queue.
	 *
	 * @param int    $count Items in the queue.
	 * @param int    $shown Items actually printed.
	 * @param string $url   Full screen address.
	 * @return void
	 */
	public static function remainder( $count, $shown, $url ) {
		$more = (int) $count - (int) $shown;
		if ( $more <= 0 ) {
			return;
		}
		echo '<p class="ceam-needs-more"><a href="' . esc_url( $url ) . '">' . esc_html( sprintf(
			/* translators: %s: number of items not shown in Overview. */
			__( 'and %s more', 'cosplay-event-attendees-manager' ),
			number_format_i18n( $more )
		) ) . '</a></p>';
	}

	/**
	 * Do one whitelisted quick action, with no redirect.
	 *
	 * The handler has already checked POST, capability, the
	 * per item nonce and the database version. Keeping the
	 * work here, apart from the redirect and exit, is what
	 * makes every queue testable as it is. A switched off
	 * queue is refused here as well as hidden on screen, so
	 * a stale tab cannot post past the setting. The action
	 * counts are cleared after every success.
	 *
	 * @param string $queue  Queue key.
	 * @param string $action Action key.
	 * @param int    $id     Item ID.
	 * @param array  $post   Unslashed posted fields.
	 * @return array Notice, event_id and success.
	 */
	public static function process_action( $queue, $action, $id, $post ) {
		$queue  = is_scalar( $queue ) ? sanitize_key( (string) $queue ) : '';
		$action = is_scalar( $action ) ? sanitize_key( (string) $action ) : '';
		$id     = absint( $id );
		if ( ! self::is_known_action( $queue, $action ) || ! $id ) {
			return self::result( 'invalid' );
		}
		if ( ! self::quick_actions_enabled( $queue ) ) {
			return self::result( 'off' );
		}
		$method = 'do_' . $queue . '_' . $action;
		if ( ! method_exists( __CLASS__, $method ) ) {
			return self::result( 'error' );
		}
		$done   = self::{$method}( $id, is_array( $post ) ? $post : array() );
		$result = is_array( $done ) && isset( $done['notice'] )
			? self::result( $done['notice'], isset( $done['event_id'] ) ? $done['event_id'] : 0 )
			: self::result( 'error' );
		if ( $result['success'] ) {
			CEAM_Admin_Navigation::clear_action_counts();
		}
		return $result;
	}

	/**
	 * The one return address a quick action may use.
	 *
	 * Overview, the queue to reopen, a fixed notice key
	 * where there is one, and the event ID for gallery
	 * only, then the queue anchor. A gallery event has its
	 * own anchor, so the right group is the one in view.
	 * An unknown queue falls back to Overview itself, with
	 * nothing from the request carried into the address.
	 *
	 * @param string $queue    Queue key.
	 * @param string $notice   Fixed notice key.
	 * @param int    $event_id Gallery event ID, or 0.
	 * @return string Admin URL, unescaped.
	 */
	public static function return_url( $queue, $notice, $event_id = 0 ) {
		$queue = is_scalar( $queue ) ? sanitize_key( (string) $queue ) : '';
		if ( ! isset( self::queues()[ $queue ] ) ) {
			return admin_url( 'admin.php?page=ceam-dashboard' );
		}
		$args = array(
			'page'      => 'ceam-dashboard',
			'ceam_open' => $queue,
		);
		$notice = is_scalar( $notice ) ? sanitize_key( (string) $notice ) : '';
		if ( isset( self::notices()[ $notice ] ) ) {
			$args['ceam_notice'] = $notice;
		}
		$event_id = 'gallery' === $queue ? absint( $event_id ) : 0;
		if ( $event_id ) {
			$args['ceam_event_id'] = $event_id;
		}
		$anchor = 'ceam-needs-' . $queue . ( $event_id ? '-' . $event_id : '' );
		return add_query_arg( $args, admin_url( 'admin.php' ) ) . '#' . $anchor;
	}

	/**
	 * Handle one posted quick action.
	 *
	 * POST only, administrators only, the fixed list checked
	 * before a nonce name is built from it, a nonce for that
	 * queue, action and item, and the current database
	 * version. An unrecognised queue, action or item changes
	 * nothing and returns to Overview with the fixed invalid
	 * notice where the queue itself is known.
	 *
	 * @return void
	 */
	public static function handle_action() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_scalar( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die(
				esc_html( CEAM_Faults::tag( 'CEAM-GEN-016', __( 'That quick action must be sent from its button in Overview, so nothing was changed. Reload Overview and try again from the item there.', 'cosplay-event-attendees-manager' ) ) ),
				esc_html__( 'Cosplay Event Attendees Manager', 'cosplay-event-attendees-manager' ),
				array( 'response' => 405 )
			);
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		// Routing keys only, read to build the nonce name. No
		// item is read or changed before the nonce verifies.
		$queue  = isset( $_POST['ceam_queue'] ) && is_scalar( $_POST['ceam_queue'] ) ? sanitize_key( wp_unslash( $_POST['ceam_queue'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- fixed list routing key, checked before the nonce below.
		$action = isset( $_POST['ceam_quick_action'] ) && is_scalar( $_POST['ceam_quick_action'] ) ? sanitize_key( wp_unslash( $_POST['ceam_quick_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- fixed list routing key, checked before the nonce below.
		$id     = isset( $_POST['ceam_item_id'] ) && is_scalar( $_POST['ceam_item_id'] ) ? absint( wp_unslash( $_POST['ceam_item_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- item ID for the nonce name below.
		if ( ! self::is_known_action( $queue, $action ) || ! $id ) {
			wp_safe_redirect( self::return_url( $queue, 'invalid' ) );
			exit;
		}
		CEAM_Faults::check_admin_referer( 'ceam_needs_doing_' . $queue . '_' . $action . '_' . $id );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$post   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the per item nonce verified above; each queue sanitises its own fields.
		$result = self::process_action( $queue, $action, $id, is_array( $post ) ? $post : array() );
		$event_id = $result['event_id'];
		if ( 'gallery' === $queue && ! $event_id && is_array( $post ) ) {
			// A stale photo may no longer know its event. The
			// posted event only chooses which group reopens;
			// it was never trusted for the action itself.
			foreach ( array( 'ceam_event_id', 'event_id' ) as $field ) {
				if ( isset( $post[ $field ] ) && is_scalar( $post[ $field ] ) && absint( $post[ $field ] ) ) {
					$event_id = absint( $post[ $field ] );
					break;
				}
			}
		}
		wp_safe_redirect( self::return_url( $queue, $result['notice'], $event_id ) );
		exit;
	}

	/**
	 * Print the Needs doing panel body.
	 *
	 * The count rows and their order are the shared ones the
	 * badges use, fresh on Overview, and each queue reads
	 * its own items fresh, so a count and its items cannot
	 * disagree over the one minute transient. Native details
	 * and summary, so the panel works with a keyboard and
	 * without a script. The full screen link is inside the
	 * body, never in the summary, where a link inside the
	 * disclosure control would fight it.
	 *
	 * After a quick action the named queue reopens if it
	 * still has items, and the notice shows either way. A
	 * gallery event ID opens that event group only; gallery
	 * with no event ID opens every gallery group, because
	 * there is no one group to prefer.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return;
		}
		$notice_key = isset( $_GET['ceam_notice'] ) && is_scalar( $_GET['ceam_notice'] ) ? sanitize_key( wp_unslash( $_GET['ceam_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only fixed notice key.
		$notices    = self::notices();
		if ( isset( $notices[ $notice_key ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $notices[ $notice_key ]['type'] ) . ' inline"><p>' . esc_html( $notices[ $notice_key ]['message'] ) . '</p></div>';
		}
		$rows = CEAM_Admin_Navigation::action_rows();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing needs doing.', 'cosplay-event-attendees-manager' ) . '</p>';
		} else {
			$open       = isset( $_GET['ceam_open'] ) && is_scalar( $_GET['ceam_open'] ) ? sanitize_key( wp_unslash( $_GET['ceam_open'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only fixed queue key.
			$open       = isset( self::queues()[ $open ] ) ? $open : '';
			$open_event = isset( $_GET['ceam_event_id'] ) && is_scalar( $_GET['ceam_event_id'] ) ? absint( wp_unslash( $_GET['ceam_event_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only gallery group to reopen.
			$gallery_anchor_done = false;
			foreach ( $rows as $row ) {
				$key = isset( $row['key'] ) && is_scalar( $row['key'] ) ? sanitize_key( (string) $row['key'] ) : '';
				if ( ! isset( self::queues()[ $key ] ) ) {
					continue;
				}
				$row['key']      = $key;
				$row['event_id'] = 'gallery' === $key && isset( $row['event_id'] ) ? absint( $row['event_id'] ) : 0;
				$count           = isset( $row['count'] ) ? max( 0, (int) $row['count'] ) : 0;
				$is_open         = $open === $key && ( 'gallery' !== $key || ! $open_event || $open_event === $row['event_id'] );
				if ( 'gallery' === $key && ! $gallery_anchor_done ) {
					// The return address with no event lands here,
					// at the first gallery group. A group with no
					// event ID carries that anchor itself.
					if ( $row['event_id'] ) {
						echo '<span id="ceam-needs-gallery"></span>';
					}
					$gallery_anchor_done = true;
				}
				$anchor = 'ceam-needs-' . $key . ( $row['event_id'] ? '-' . $row['event_id'] : '' );
				echo '<details class="ceam-needs-queue ceam-needs-queue-' . esc_attr( $key ) . '" id="' . esc_attr( $anchor ) . '" data-ceam-queue="' . esc_attr( $key ) . '"' . ( $is_open ? ' open' : '' ) . '>';
				echo '<summary><span class="update-plugins count-' . esc_attr( $count ) . '"><span class="plugin-count" aria-hidden="true">' . esc_html( number_format_i18n( $count ) ) . '</span><span class="screen-reader-text">' . esc_html( number_format_i18n( $count ) ) . '</span></span> <span class="ceam-needs-doing-label">' . esc_html( isset( $row['label'] ) ? (string) $row['label'] : '' ) . '</span></summary>';
				echo '<div class="ceam-needs-queue-body">';
				if ( ! empty( $row['url'] ) && ! empty( $row['action'] ) ) {
					echo '<p class="ceam-needs-full-link"><a href="' . esc_url( $row['url'] ) . '">' . esc_html( (string) $row['action'] ) . '</a></p>';
				}
				$method = 'render_queue_' . $key;
				if ( method_exists( __CLASS__, $method ) ) {
					self::{$method}( $row );
				}
				echo '</div></details>';
			}
		}
		echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data.
	}
}
