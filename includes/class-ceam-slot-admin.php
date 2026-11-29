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
			__( 'Attendance slots', 'cosplay-event-attendees-manager' ),
			__( 'Attendance slots', 'cosplay-event-attendees-manager' ),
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
			echo '<div class="wrap"><h1>' . esc_html__( 'Attendance slots', 'cosplay-event-attendees-manager' ) . '</h1><p>' . esc_html__( 'Select an event from the Events screen to manage its attendance slots.', 'cosplay-event-attendees-manager' ) . '</p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=ceam-events' ) ) . '">' . esc_html__( 'Back to events', 'cosplay-event-attendees-manager' ) . '</a></div>';
			return;
		}

		$slot_id = isset( $_GET['slot_id'] ) ? absint( $_GET['slot_id'] ) : 0;
		$slot    = null;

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
				"SELECT s.*, (SELECT COUNT(*) FROM {$tables['registration_slots']} rs WHERE rs.slot_id = s.id) AS attendee_count
				FROM {$tables['slots']} s
				WHERE s.event_id = %d
				ORDER BY s.slot_date ASC, s.sort_order ASC, s.id ASC",
				$event_id
			)
		);

		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Attendance slots', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><strong><?php esc_html_e( 'Event:', 'cosplay-event-attendees-manager' ); ?></strong> <?php echo esc_html( $event->title ); ?></p>

			<?php if ( isset( $_GET['ceam_message'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Attendance slot saved.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'deleted' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Attendance slot deleted.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'delete_blocked' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'This attendance slot cannot be deleted because attendance, character allocations or slot-specific character rules refer to it. Remove those dependent records first.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'error' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The slot could not be saved or deleted. Check the dates and any existing attendance records.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php endif; ?>

			<h2><?php echo $slot ? esc_html__( 'Edit slot', 'cosplay-event-attendees-manager' ) : esc_html__( 'Add an attendance slot', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_save_slot">
				<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
				<input type="hidden" name="slot_id" value="<?php echo esc_attr( $slot ? $slot->id : 0 ); ?>">
				<?php wp_nonce_field( 'ceam_save_slot_' . $event_id, 'ceam_slot_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ceam-slot-name"><?php esc_html_e( 'Slot name', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="text" class="regular-text" id="ceam-slot-name" name="slot_name" maxlength="200" required value="<?php echo esc_attr( $slot ? $slot->slot_name : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-slot-date"><?php esc_html_e( 'Date', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="date" id="ceam-slot-date" name="slot_date" required value="<?php echo esc_attr( $slot ? $slot->slot_date : '' ); ?>"></td>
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
				<?php submit_button( $slot ? __( 'Update slot', 'cosplay-event-attendees-manager' ) : __( 'Add slot', 'cosplay-event-attendees-manager' ) ); ?>
				<?php if ( $slot ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slots', 'event_id' => $event_id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a>
				<?php endif; ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Slots for this event', 'cosplay-event-attendees-manager' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Slot', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Activity', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Time', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Attendees', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $slots ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No attendance slots have been created.', 'cosplay-event-attendees-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $slots as $listed_slot ) : ?>
							<tr>
								<td><?php echo esc_html( $listed_slot->slot_date ); ?></td>
								<td><strong><?php echo esc_html( $listed_slot->slot_name ); ?></strong></td>
								<td><?php echo esc_html( $listed_slot->activity ); ?></td>
								<td><?php echo esc_html( $this->format_time_range( $listed_slot->start_time, $listed_slot->end_time ) ); ?></td>
								<td><?php echo esc_html( 'active' === $listed_slot->status ? __( 'Active', 'cosplay-event-attendees-manager' ) : __( 'Cancelled', 'cosplay-event-attendees-manager' ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $listed_slot->attendee_count ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slots', 'event_id' => $event_id, 'slot_id' => $listed_slot->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a>
									| <a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slot-character-rules', 'event_id' => $event_id, 'slot_id' => $listed_slot->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Character rules', 'cosplay-event-attendees-manager' ); ?></a>
									<?php if ( 0 === (int) $listed_slot->attendee_count ) : ?>
										| <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_delete_slot&event_id=' . $event_id . '&slot_id=' . absint( $listed_slot->id ) ), 'ceam_delete_slot_' . absint( $listed_slot->id ) ) ) ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Delete this attendance slot?', 'cosplay-event-attendees-manager' ) ); ?>');"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events' ) ); ?>"><?php esc_html_e( 'Back to events', 'cosplay-event-attendees-manager' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Save an attendance slot.
	 *
	 * @return void
	 */
	public function save_slot() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) );
		}

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		check_admin_referer( 'ceam_save_slot_' . $event_id, 'ceam_slot_nonce' );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$event  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) );

		if ( ! $event ) {
			$this->redirect( $event_id, 'error' );
		}

		$name       = isset( $_POST['slot_name'] ) ? sanitize_text_field( wp_unslash( $_POST['slot_name'] ) ) : '';
		$date       = $this->sanitize_date( $_POST['slot_date'] ?? '' );
		$activity   = isset( $_POST['activity'] ) ? sanitize_text_field( wp_unslash( $_POST['activity'] ) ) : '';
		$start_time = $this->sanitize_time( $_POST['start_time'] ?? '' );
		$end_time   = $this->sanitize_time( $_POST['end_time'] ?? '' );
		$status     = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';
		$order      = isset( $_POST['sort_order'] ) ? absint( $_POST['sort_order'] ) : 0;
		$slot_id    = isset( $_POST['slot_id'] ) ? absint( $_POST['slot_id'] ) : 0;

		if ( '' === $name || ! $date || false === $start_time || false === $end_time || ! in_array( $status, array( 'active', 'cancelled' ), true ) ) {
			$this->redirect( $event_id, 'error' );
		}

		if ( ( $event->start_date && $date < $event->start_date ) || ( $event->end_date && $date > $event->end_date ) ) {
			$this->redirect( $event_id, 'error' );
		}

		if ( $start_time && $end_time && $end_time < $start_time ) {
			$this->redirect( $event_id, 'error' );
		}

		$now  = current_time( 'mysql' );
		$data = array(
			'event_id'   => $event_id,
			'slot_name'  => $name,
			'slot_date'  => $date,
			'activity'   => $activity,
			'start_time' => $start_time,
			'end_time'   => $end_time,
			'sort_order' => $order,
			'status'     => $status,
			'updated_at' => $now,
		);

		if ( $slot_id ) {
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['slots']} WHERE id = %d AND event_id = %d", $slot_id, $event_id ) );
			if ( ! $existing ) {
				$this->redirect( $event_id, 'error' );
			}
			$result = $wpdb->update( $tables['slots'], $data, array( 'id' => $slot_id, 'event_id' => $event_id ) );
		} else {
			$data['created_at'] = $now;
			$result             = $wpdb->insert( $tables['slots'], $data );
		}

		if ( false === $result ) {
			$this->redirect( $event_id, 'error' );
		}

		$this->redirect( $event_id, 'saved' );
	}

	/**
	 * Delete an unused attendance slot.
	 *
	 * @return void
	 */
	public function delete_slot() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) );
		}

		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$slot_id  = isset( $_GET['slot_id'] ) ? absint( $_GET['slot_id'] ) : 0;
		check_admin_referer( 'ceam_delete_slot_' . $slot_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		$attendees = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['registration_slots']} WHERE slot_id = %d LIMIT 1", $slot_id ) );
		$allocated = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['allocations']} WHERE slot_id = %d LIMIT 1", $slot_id ) );
		$rules     = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['slot_character_rules']} WHERE slot_id = %d LIMIT 1", $slot_id ) );

		if ( $attendees || $allocated || $rules ) {
			$this->redirect( $event_id, 'delete_blocked' );
		}

		$wpdb->delete( $tables['slots'], array( 'id' => $slot_id, 'event_id' => $event_id ), array( '%d', '%d' ) );
		$this->redirect( $event_id, 'deleted' );
	}

	/**
	 * Validate a date.
	 *
	 * @param string $value Submitted date.
	 * @return string|null
	 */
	private function sanitize_date( $value ) {
		$value = sanitize_text_field( wp_unslash( $value ) );
		if ( '' === $value ) {
			return null;
		}
		$date = DateTime::createFromFormat( '!Y-m-d', $value );
		return $date && $date->format( 'Y-m-d' ) === $value ? $value : null;
	}

	/**
	 * Validate an optional time.
	 *
	 * @param string $value Submitted time.
	 * @return string|null|false
	 */
	private function sanitize_time( $value ) {
		$value = sanitize_text_field( wp_unslash( $value ) );
		if ( '' === $value ) {
			return null;
		}
		$date = DateTime::createFromFormat( '!H:i', $value );
		return $date && $date->format( 'H:i' ) === $value ? $date->format( 'H:i:s' ) : false;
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
