<?php
/**
 * Event attendance-slot administration.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Slot_Admin {

	/**
	 * Register slot administration.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_save_slot', array( $this, 'save_slot' ) );
		add_action( 'admin_post_ceam_delete_slot', array( $this, 'delete_slot' ) );
	}

	/**
	 * Register the attendance-slots submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_submenu_page(
			'ceam-dashboard',
			__( 'Activities', 'cosplay-event-attendees-manager' ),
			__( 'Activities', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-slots',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render slot management for a selected event.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) );
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html__( 'The plugin database is not ready. Check the Event Attendees dashboard for installation details.', 'cosplay-event-attendees-manager' ) . '</p></div></div>';
			return;
		}

		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$event    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) );

		if ( ! $event ) {
			// Item 15 (live inspection): this used to be a dead end.
			// Offer the event list so an administrator can pick one.
			$all_events = $wpdb->get_results( "SELECT id, title, start_date FROM {$tables['events']} ORDER BY start_date DESC, id DESC" );
			echo '<div class="wrap"><h1>' . esc_html__( 'Activities', 'cosplay-event-attendees-manager' ) . '</h1><p>' . esc_html__( 'Select an event to manage its activities.', 'cosplay-event-attendees-manager' ) . '</p>';
			if ( $all_events ) {
				echo '<ul>';
				foreach ( $all_events as $listed_event ) {
					echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=ceam-slots&event_id=' . absint( $listed_event->id ) ) ) . '">' . esc_html( $listed_event->title ) . '</a>' . ( $listed_event->start_date ? ' &mdash; ' . esc_html( $this->format_display_date( $listed_event->start_date ) ) : '' ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo '<p>' . esc_html__( 'No events have been created yet. Create an event first.', 'cosplay-event-attendees-manager' ) . '</p>';
			}
			echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=ceam-events' ) ) . '">' . esc_html__( 'Back to events', 'cosplay-event-attendees-manager' ) . '</a></p></div>';
			return;
		}

		$slot_id = isset( $_GET['slot_id'] ) ? absint( $_GET['slot_id'] ) : 0;
		$slot    = null;

		// 0.42.0: an event with no dates at all is
		// unplanned. Activities need a date inside the
		// event's dates, so this screen explains that
		// dates come first and does not offer the add/edit
		// form; save_slot() refuses server-side too. Any
		// activities the event already has (its dates were
		// cleared after they were added) stay listed
		// below, so they are not hidden from the admin.
		$event_is_undated = empty( $event->start_date ) && empty( $event->end_date );

		if ( $slot_id ) {
			$slot = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$tables['slots']} WHERE id = %d AND event_id = %d",
					$slot_id,
					$event_id
				)
			);
		}

		$slots = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.*,
				(SELECT COUNT(*) FROM {$tables['registration_slots']} rs WHERE rs.slot_id = s.id) AS attendee_count,
				((SELECT COUNT(*) FROM {$tables['allocations']} a WHERE a.slot_id = s.id) + (SELECT COUNT(DISTINCT da.id) FROM {$tables['daily_allocations']} da INNER JOIN {$tables['registration_slots']} rs ON rs.registration_id = da.registration_id WHERE rs.slot_id = s.id AND rs.status = 'attending' AND da.status = 'active')) AS allocation_count,
				(SELECT COUNT(*) FROM {$tables['slot_character_rules']} cr WHERE cr.slot_id = s.id) AS rule_count
				FROM {$tables['slots']} s
				WHERE s.event_id = %d
				ORDER BY s.slot_date ASC, s.sort_order ASC, s.id ASC",
				$event_id
			)
		);

		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Activities', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><strong><?php esc_html_e( 'Event:', 'cosplay-event-attendees-manager' ); ?></strong> <?php echo esc_html( $event->title ); ?></p>

			<?php if ( $event_is_undated ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'This event has no dates yet. Activities need a date, so set the event dates before adding activities.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['ceam_message'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Activity saved.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'deleted' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Activity deleted, together with its attendance records, character rules and legacy allocations.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'date_conflict' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The date was not changed. At least one member already has a different character allocated on the new date. Resolve those registrations first, then retry.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'outside_event_dates' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The activity date must fall within the event start and end dates.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'invalid_time' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The activity end time must be later than its start time.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'invalid_name' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Enter an activity name.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'invalid_date' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Enter a valid activity date. Use the date picker, or type the date as day-month-year, for example 29-08-2027.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'invalid_time_format' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Check the activity start and end times. Use the 24-hour clock, for example 09:00, or leave both blank.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'invalid_status' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Choose a valid activity status.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'no_event_dates' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The activity was not saved: this event has no dates yet. Set the event dates first, then add activities.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'frozen' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Archive::frozen_message() ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'error' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The activity could not be saved or deleted because of a database or record error.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $event_is_undated ) : ?>
			<h2><?php echo $slot ? esc_html__( 'Edit activity', 'cosplay-event-attendees-manager' ) : esc_html__( 'Add an activity', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_save_slot">
				<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
				<input type="hidden" name="slot_id" value="<?php echo esc_attr( $slot ? $slot->id : 0 ); ?>">
				<?php wp_nonce_field( 'ceam_save_slot_' . $event_id, 'ceam_slot_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ceam-slot-name"><?php esc_html_e( 'Activity name', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="text" class="regular-text" id="ceam-slot-name" name="slot_name" maxlength="200" required value="<?php echo esc_attr( $slot ? $slot->slot_name : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-slot-date"><?php esc_html_e( 'Date', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="date" id="ceam-slot-date" name="slot_date" required min="<?php echo esc_attr( $event->start_date ? $event->start_date : '' ); ?>" max="<?php echo esc_attr( $event->end_date ? $event->end_date : '' ); ?>" value="<?php echo esc_attr( $slot ? $slot->slot_date : '' ); ?>">
						<p class="description"><?php esc_html_e( 'The activity date must fall within the parent event dates.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-slot-activity"><?php esc_html_e( 'Activity', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="text" class="regular-text" id="ceam-slot-activity" name="activity" maxlength="200" value="<?php echo esc_attr( $slot ? $slot->activity : '' ); ?>"><p class="description"><?php esc_html_e( 'Optional, for example: Parade, Steyne Gardens or Meet and greet.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Start and end time', 'cosplay-event-attendees-manager' ); ?></th>
						<td>
							<label for="ceam-start-time"><?php esc_html_e( 'Start', 'cosplay-event-attendees-manager' ); ?></label>
							<input type="time" id="ceam-start-time" name="start_time" value="<?php echo esc_attr( $slot ? $slot->start_time : '' ); ?>">
							<label for="ceam-end-time"><?php esc_html_e( 'End', 'cosplay-event-attendees-manager' ); ?></label>
							<input type="time" id="ceam-end-time" name="end_time" value="<?php echo esc_attr( $slot ? $slot->end_time : '' ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-slot-status"><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<select id="ceam-slot-status" name="status">
								<option value="active" <?php selected( $slot ? $slot->status : 'active', 'active' ); ?>><?php esc_html_e( 'Active', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="cancelled" <?php selected( $slot ? $slot->status : 'active', 'cancelled' ); ?>><?php esc_html_e( 'Cancelled', 'cosplay-event-attendees-manager' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-slot-order"><?php esc_html_e( 'Display order', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="number" id="ceam-slot-order" name="sort_order" min="0" step="1" value="<?php echo esc_attr( $slot ? $slot->sort_order : 0 ); ?>"></td>
					</tr>
				</table>
				<?php submit_button( $slot ? __( 'Update activity', 'cosplay-event-attendees-manager' ) : __( 'Add activity', 'cosplay-event-attendees-manager' ) ); ?>
				<?php if ( $slot ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slots', 'event_id' => $event_id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a>
				<?php endif; ?>
			</form>
			<?php endif; ?>

			<hr>
			<h2><?php esc_html_e( 'Activities for this event', 'cosplay-event-attendees-manager' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Activity name', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Activity', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Time', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Registrations', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Character allocations', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Character rules', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $slots ) ) : ?>
						<tr><td colspan="9"><?php esc_html_e( 'No activities have been created.', 'cosplay-event-attendees-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $slots as $listed_slot ) : ?>
							<tr>
								<td><?php echo esc_html( $this->format_display_date( $listed_slot->slot_date ) ); ?></td>
								<td><strong><?php echo esc_html( $listed_slot->slot_name ); ?></strong></td>
								<td><?php echo esc_html( $listed_slot->activity ); ?></td>
								<td><?php echo esc_html( $this->format_time_range( $listed_slot->start_time, $listed_slot->end_time ) ); ?></td>
								<td><?php echo esc_html( 'active' === $listed_slot->status ? __( 'Active', 'cosplay-event-attendees-manager' ) : __( 'Cancelled', 'cosplay-event-attendees-manager' ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $listed_slot->attendee_count ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $listed_slot->allocation_count ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $listed_slot->rule_count ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slots', 'event_id' => $event_id, 'slot_id' => $listed_slot->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a>
									| <a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slot-character-rules', 'event_id' => $event_id, 'slot_id' => $listed_slot->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Character rules', 'cosplay-event-attendees-manager' ); ?></a>
									| <a class="ceam-confirm-link" data-ceam-confirm-label="<?php esc_attr_e( 'Confirm delete?', 'cosplay-event-attendees-manager' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_delete_slot&event_id=' . $event_id . '&slot_id=' . absint( $listed_slot->id ) ), 'ceam_delete_slot_' . absint( $listed_slot->id ) ) ) ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<script>document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events' ) ); ?>"><?php esc_html_e( 'Back to events', 'cosplay-event-attendees-manager' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Save an activity.
	 *
	 * @return void
	 */
	public function save_slot() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) );
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		check_admin_referer( 'ceam_save_slot_' . $event_id, 'ceam_slot_nonce' );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$event = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) );
		if ( ! $event ) $this->redirect( $event_id, 'error' );

		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// activities cannot be changed.
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) $this->redirect( $event_id, 'frozen' );

		// 0.42.0: an unplanned event (no dates at all)
		// cannot take activities yet - an activity needs a
		// date inside the event's dates. The screen says
		// the same; this refuses a directly posted save.
		if ( empty( $event->start_date ) && empty( $event->end_date ) ) $this->redirect( $event_id, 'no_event_dates' );

		$name = isset( $_POST['slot_name'] ) ? sanitize_text_field( wp_unslash( $_POST['slot_name'] ) ) : '';
		$date = $this->sanitize_date( $_POST['slot_date'] ?? '' );
		$activity = isset( $_POST['activity'] ) ? sanitize_text_field( wp_unslash( $_POST['activity'] ) ) : '';
		$start_time = $this->sanitize_time( $_POST['start_time'] ?? '' );
		$end_time = $this->sanitize_time( $_POST['end_time'] ?? '' );
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';
		$order = isset( $_POST['sort_order'] ) ? absint( $_POST['sort_order'] ) : 0;
		$slot_id = isset( $_POST['slot_id'] ) ? absint( $_POST['slot_id'] ) : 0;

		// 0.25.0 fix round: one redirect per field, so the notice can
		// say exactly what is wrong instead of the old catch-all.
		if ( '' === $name ) $this->redirect( $event_id, 'invalid_name' );
		if ( ! $date ) $this->redirect( $event_id, 'invalid_date' );
		if ( false === $start_time || false === $end_time ) $this->redirect( $event_id, 'invalid_time_format' );
		if ( ! in_array( $status, array( 'active', 'cancelled' ), true ) ) $this->redirect( $event_id, 'invalid_status' );
		if ( ( $event->start_date && $date < $event->start_date ) || ( $event->end_date && $date > $event->end_date ) ) $this->redirect( $event_id, 'outside_event_dates' );
		if ( $start_time && $end_time && $end_time < $start_time ) $this->redirect( $event_id, 'invalid_time' );

		$now = current_time( 'mysql' );
		$data = array( 'event_id' => $event_id, 'slot_name' => $name, 'slot_date' => $date, 'activity' => $activity, 'start_time' => $start_time, 'end_time' => $end_time, 'sort_order' => $order, 'status' => $status, 'updated_at' => $now );

		if ( $slot_id ) {
			$wpdb->query( 'START TRANSACTION' );
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['slots']} WHERE id = %d AND event_id = %d FOR UPDATE", $slot_id, $event_id ) );
			if ( ! $existing ) {
				$wpdb->query( 'ROLLBACK' );
				$this->redirect( $event_id, 'error' );
			}
			if ( $existing->slot_date !== $date && ! $this->migrate_daily_allocations_for_date_change( $slot_id, $existing->slot_date, $date, $now ) ) {
				$wpdb->query( 'ROLLBACK' );
				$this->redirect( $event_id, 'date_conflict' );
			}
			$result = $wpdb->update( $tables['slots'], $data, array( 'id' => $slot_id, 'event_id' => $event_id ) );
			if ( false === $result ) {
				$wpdb->query( 'ROLLBACK' );
				$this->redirect( $event_id, 'error' );
			}
			$wpdb->query( 'COMMIT' );
		} else {
			$data['created_at'] = $now;
			$result = $wpdb->insert( $tables['slots'], $data );
			if ( false === $result ) $this->redirect( $event_id, 'error' );
		}
		$this->redirect( $event_id, 'saved' );
	}

	/**
	 * Move a member's daily character allocation when an activity date changes.
	 * Retain it on the old date if the member has another selected activity
	 * there. Reject conflicting destination-day characters to preserve the
	 * one-character-per-day rule.
	 *
	 * @param int $slot_id Activity ID.
	 * @param string $old_date Previous date.
	 * @param string $new_date New date.
	 * @param string $now Current timestamp.
	 * @return bool
	 */
	private function migrate_daily_allocations_for_date_change( $slot_id, $old_date, $new_date, $now ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$registration_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT registration_id FROM {$tables['registration_slots']} WHERE slot_id = %d AND status = 'attending'", $slot_id ) );

		foreach ( $registration_ids as $registration_id ) {
			$other_old_date = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$tables['registration_slots']} rs
				INNER JOIN {$tables['slots']} s ON s.id = rs.slot_id
				WHERE rs.registration_id = %d AND rs.status = 'attending'
				AND rs.slot_id != %d AND s.slot_date = %s",
				$registration_id, $slot_id, $old_date
			) );

			$old_allocation = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM {$tables['daily_allocations']}
				WHERE registration_id = %d AND allocation_date = %s FOR UPDATE",
				$registration_id, $old_date
			) );
			if ( ! $old_allocation ) {
				continue;
			}

			$new_allocation = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM {$tables['daily_allocations']}
				WHERE registration_id = %d AND allocation_date = %s FOR UPDATE",
				$registration_id, $new_date
			) );

			if ( $new_allocation ) {
				if ( (int) $new_allocation->character_id !== (int) $old_allocation->character_id ) {
					return false;
				}
				if ( ! $other_old_date ) {
					$deleted = $wpdb->delete( $tables['daily_allocations'], array( 'id' => (int) $old_allocation->id ), array( '%d' ) );
					if ( false === $deleted ) {
						return false;
					}
				}
				continue;
			}

			if ( $other_old_date ) {
				$inserted = $wpdb->insert(
					$tables['daily_allocations'],
					array(
						'registration_id' => (int) $old_allocation->registration_id,
						'event_id'        => (int) $old_allocation->event_id,
						'allocation_date' => $new_date,
						'character_id'    => (int) $old_allocation->character_id,
						'user_id'         => (int) $old_allocation->user_id,
						'status'          => $old_allocation->status,
						'created_at'      => $now,
						'updated_at'      => $now,
					),
					array( '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s' )
				);
				if ( false === $inserted ) {
					return false;
				}
			} else {
				$updated = $wpdb->update(
					$tables['daily_allocations'],
					array( 'allocation_date' => $new_date, 'updated_at' => $now ),
					array( 'id' => (int) $old_allocation->id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
				if ( false === $updated ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Delete an activity with no member attendance or legacy allocations.
	 * Unused activity-specific character rules are removed automatically.
	 *
	 * @return void
	 */
	public function delete_slot() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) );
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$slot_id = isset( $_GET['slot_id'] ) ? absint( $_GET['slot_id'] ) : 0;
		check_admin_referer( 'ceam_delete_slot_' . $slot_id );
		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// activities cannot be deleted either.
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) $this->redirect( $event_id, 'frozen' );
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$wpdb->query( 'START TRANSACTION' );
		$slot = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$tables['slots']} WHERE id = %d AND event_id = %d FOR UPDATE", $slot_id, $event_id ) );
		if ( ! $slot ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( $event_id, 'error' );
		}
		// 0.28.0: deleting an activity now deletes the
		// activity itself - before this release the delete
		// was refused whenever attendance or legacy
		// allocations existed, which is why the demo
		// activities could never be cleared. The activity's
		// own rows go with it: its attendance rows
		// (registration_slots), its character rules and its
		// legacy allocations (which reference the activity
		// by slot_id as well as through attendance rows).
		// Daily allocations belong to a registration and a
		// date, not to an activity, so they are NOT touched
		// here - deleting one activity of a day must not
		// strip the member's character for the day's other
		// activities.
		$ok = true;
		$registration_slot_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['registration_slots']} WHERE slot_id = %d", $slot_id ) ) );
		if ( $registration_slot_ids ) {
			$in = implode( ',', $registration_slot_ids );
			$ok = false !== $wpdb->query( "DELETE FROM {$tables['allocations']} WHERE registration_slot_id IN ({$in})" ) && $ok; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
		}
		$ok = false !== $wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['allocations']} WHERE slot_id = %d", $slot_id ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['registration_slots'], array( 'slot_id' => $slot_id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['slot_character_rules'], array( 'slot_id' => $slot_id ), array( '%d' ) ) && $ok;
		$slot_deleted = $wpdb->delete( $tables['slots'], array( 'id' => $slot_id, 'event_id' => $event_id ), array( '%d', '%d' ) );
		$ok = false !== $slot_deleted && 1 === (int) $slot_deleted && $ok;
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( $event_id, 'error' );
		}
		$wpdb->query( 'COMMIT' );
		$this->redirect( $event_id, 'deleted' );
	}

	/**
	 * Validate a date.
	 *
	 * Accepts the storage format (Y-m-d, which is what the date
	 * picker submits) and a typed DD-MM-YYYY or DD/MM/YYYY date,
	 * which is converted to Y-m-d. The parsed date must round-trip
	 * in the format it was submitted in, so impossible dates such
	 * as 31-02-2027 are rejected rather than rolled over.
	 * (0.25.0 fix round.)
	 *
	 * @param string $value Submitted date.
	 * @return string|null Y-m-d date, or null when empty/invalid.
	 */
	private function sanitize_date( $value ) {
		$value = sanitize_text_field( wp_unslash( $value ) );
		if ( '' === $value ) {
			return null;
		}
		$formats = array(
			'!Y-m-d' => 'Y-m-d',
			'!d-m-Y' => 'd-m-Y',
			'!d/m/Y' => 'd/m/Y',
		);
		foreach ( $formats as $parse_format => $check_format ) {
			$date = DateTime::createFromFormat( $parse_format, $value );
			if ( $date && $date->format( $check_format ) === $value ) {
				return $date->format( 'Y-m-d' );
			}
		}
		return null;
	}

	/**
	 * Validate an optional time.
	 *
	 * Accepts H:i, H:i:s and the single-digit-hour forms (G:i,
	 * G:i:s), normalised to H:i:s for storage. The H:i:s form must
	 * be accepted: it is the plugin's own storage format, and a
	 * browser can submit the stored value back with its seconds -
	 * the old strict '!H:i' check rejected exactly that, which
	 * made any activity with times impossible to edit (0.25.0 fix
	 * round). The parsed time must round-trip in the format it was
	 * submitted in, so impossible times are still rejected.
	 *
	 * @param string $value Submitted time.
	 * @return string|null|false H:i:s time, null when empty, false when invalid.
	 */
	private function sanitize_time( $value ) {
		$value = sanitize_text_field( wp_unslash( $value ) );
		if ( '' === $value ) {
			return null;
		}
		$formats = array(
			'!H:i:s' => 'H:i:s',
			'!H:i'   => 'H:i',
			'!G:i:s' => 'G:i:s',
			'!G:i'   => 'G:i',
		);
		foreach ( $formats as $parse_format => $check_format ) {
			$date = DateTime::createFromFormat( $parse_format, $value );
			if ( $date && $date->format( $check_format ) === $value ) {
				return $date->format( 'H:i:s' );
			}
		}
		return false;
	}

	/**
	 * Format a stored date for display as DD-MM-YYYY.
	 *
	 * Storage stays Y-m-d; only the admin display changes
	 * (0.25.0 fix round). An unparseable value is returned as-is.
	 *
	 * @param string|null $value Stored date (Y-m-d).
	 * @return string
	 */
	private function format_display_date( $value ) {
		if ( ! $value ) {
			return '';
		}
		$date = DateTime::createFromFormat( '!Y-m-d', $value );
		return $date ? $date->format( 'd-m-Y' ) : $value;
	}

	/**
	 * Format a time range.
	 *
	 * @param string|null $start Start time.
	 * @param string|null $end End time.
	 * @return string
	 */
	private function format_time_range( $start, $end ) {
		$start = $start ? substr( $start, 0, 5 ) : '';
		$end   = $end ? substr( $end, 0, 5 ) : '';
		return $start && $end ? $start . ' to ' . $end : ( $start ? $start : $end );
	}

	/**
	 * Redirect to the selected event's slots.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $message Message key.
	 * @return void
	 */
	private function redirect( $event_id, $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'ceam-slots',
					'event_id'     => absint( $event_id ),
					'ceam_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
