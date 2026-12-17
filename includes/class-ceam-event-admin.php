<?php
/**
 * Event administration.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Event_Admin {

	/**
	 * Register event administration hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_save_event', array( $this, 'save_event' ) );
		add_action( 'admin_post_ceam_delete_event', array( $this, 'delete_event' ) );
		add_action( 'admin_post_ceam_duplicate_event', array( $this, 'duplicate_event' ) );
		add_action( 'admin_post_ceam_event_mailshot', array( $this, 'mailshot_event' ) );
		add_action( 'admin_post_ceam_event_mailshot_test', array( $this, 'mailshot_test_event' ) );
		add_action( 'admin_post_ceam_reset_event_data', array( $this, 'reset_event_data' ) );
	}

	/**
	 * Register the Events submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Events', 'cosplay-event-attendees-manager' ),
			__( 'Events', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-events',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the event list and create/edit form.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready. Check the Event Attendees dashboard for installation details.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}

		// 0.51.0: Duplicate has its own setup screen on this
		// same Events page, so the admin hub, capability and
		// database checks above all apply exactly as they do
		// to the list.
		if ( isset( $_GET['duplicate_event_id'] ) ) {
			$this->render_duplicate_page( absint( $_GET['duplicate_event_id'] ) );
			return;
		}

		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$event    = null;

		if ( $event_id ) {
			$event = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id )
			);
		}

		$events = $wpdb->get_results( "SELECT * FROM {$tables['events']} ORDER BY start_date DESC, id DESC" );

		// 0.46.0: the cover image preview on the edit form.
		$cover_url = '';
		if ( $event && ! empty( $event->cover_image_id ) ) {
			$cover_url = wp_get_attachment_image_url( (int) $event->cover_image_id, 'medium' );
		}

		// 0.49.0: an existing event with no exact dates loads
		// with "Exact dates not known yet" ticked, whether or
		// not it has a planned month. A new event starts with
		// the ordinary exact-date fields.
		$exact_dates_unknown = $event && empty( $event->start_date ) && empty( $event->end_date );
		$planned_month_value = $event && ! empty( $event->planned_month ) ? substr( (string) $event->planned_month, 0, 7 ) : '';

		wp_enqueue_style( 'ceam-admin' );
		wp_enqueue_media();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Events', 'cosplay-event-attendees-manager' ); ?></h1>

			<?php if ( isset( $_GET['ceam_message'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Event saved.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'duplicated' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Event duplicated as a draft. Check the dates and details below, then open it when it is ready. No registrations, votes, history, files, gallery photos or mailshot record were copied, and nobody was emailed.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'deleted' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Event deleted, together with its activities, registrations and question responses.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'delete_blocked' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-003', __( 'The event could not be deleted because it has imported history entries attached. Imported history is never deleted by the event tools - individual entries can be removed on the History entries screen.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'delete_failed' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-004', __( 'The event could not be deleted. Nothing was changed - please check the error log and try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'date_range_conflict' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-005', __( 'The event dates were not changed because one or more activities would fall outside the new date range. Edit those activities first, then update the event dates.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'planned_activities' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-006', __( 'The event was not changed to planned dates because it still has activities. Remove those activities first, then save the event again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'planned_registrations' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-007', __( 'The event was not changed to planned dates because it still has registrations or character allocations. Remove those records first, then save the event again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'planned_history' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-008', __( 'The event was not changed to planned dates because it has imported history entries attached. Imported history keeps its dated event.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'planned_month_error' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-009', __( 'The planned month was not a real month. Nothing was changed - choose a month and year, or leave it empty.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'cards_shape' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-010', __( 'Character cards were not switched on: they only support an event starting on a Sunday and ending the following Monday, because the card IDs are defined for those days. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'character_lock_error' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-046', __( 'The character choices lock was not saved. It must be a real date and time, after registration opens and no later than registration closes where those times are set. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'error' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-011', __( 'The event could not be saved. Check the details and try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'frozen' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Archive::frozen_message() ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'mailshot_sent' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( __( 'Event mailshot queued for %d recipient(s). Nothing has been handed to the mail system yet; progress is on the Mail queue screen.', 'cosplay-event-attendees-manager' ), isset( $_GET['ceam_mailshot_count'] ) ? absint( $_GET['ceam_mailshot_count'] ) : 0 ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'mailshot_queue_error' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-012', __( 'The bulk email could not be queued, so nothing was sent. CEAM never falls back to sending a list all at once. Check the database and the error log, then try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'mailshot_empty' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-005', __( 'The mailshot was not sent: there are no CA Members to send it to (there are no CA Members yet, or every member has opted out of announcement emails). Nothing was sent.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'mailshot_failed' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-006', __( 'The mailshot could not be sent because the event could not be found. Nothing was sent.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'mailshot_test_sent' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Test mailshot sent to the admin recipient only. No members were emailed, and the event is not marked as mailshotted.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( isset( $_GET['ceam_message'] ) && 'mailshot_test_failed' === sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-007', __( 'The test mailshot could not be sent - wp_mail() reported failure. Check the Mail log for the entry, and the site\'s mail setup.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>

			<?php if ( $event && CEAM_Archive::event_is_frozen( (int) $event->id ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-002', __( 'This event is archived and frozen. The only change that can be saved is a different status, which un-archives it and unfreezes it.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>

			<h2><?php echo $event ? esc_html__( 'Edit event', 'cosplay-event-attendees-manager' ) : esc_html__( 'Add an event', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ceam-admin-event-form">
				<input type="hidden" name="action" value="ceam_save_event">
				<input type="hidden" name="event_id" value="<?php echo esc_attr( $event ? $event->id : 0 ); ?>">
				<?php wp_nonce_field( 'ceam_save_event', 'ceam_event_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ceam-title"><?php esc_html_e( 'Event name', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input name="title" id="ceam-title" type="text" class="regular-text" required maxlength="200" value="<?php echo esc_attr( $event ? $event->title : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-description"><?php esc_html_e( 'Description', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><textarea name="description" id="ceam-description" class="large-text" rows="4"><?php echo esc_textarea( $event ? $event->description : '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Shown as the notes on the Previous events list once the event is archived.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-event-type"><?php esc_html_e( 'Event type', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input name="event_type" id="ceam-event-type" type="text" class="regular-text" maxlength="100" value="<?php echo esc_attr( $event ? $event->event_type : '' ); ?>">
						<p class="description"><?php esc_html_e( 'Optional, for example Carnival, Parade or Fayre. Shown on the Previous events list.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-location"><?php esc_html_e( 'Location', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input name="location" id="ceam-location" type="text" class="regular-text" maxlength="200" value="<?php echo esc_attr( $event ? $event->location : '' ); ?>">
						<p class="description"><?php esc_html_e( 'Optional, for example Steyne Gardens, Worthing. Shown on the Previous events list.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-postcode"><?php esc_html_e( 'Postcode', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input name="postcode" id="ceam-postcode" type="text" class="regular-text" maxlength="20" value="<?php echo esc_attr( $event && isset( $event->postcode ) ? $event->postcode : '' ); ?>">
						<p class="description"><?php esc_html_e( 'Optional. The full postcode, for example BN11 3DZ, shown on the public event page with a directions link. Leave it empty if there is no postcode; a location on its own still gets a directions link.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Activities', 'cosplay-event-attendees-manager' ); ?></th>
						<td><label><input name="show_activities_publicly" id="ceam-show-activities-publicly" type="checkbox" value="1" <?php checked( $event && ! empty( $event->show_activities_publicly ) ); ?>> <?php esc_html_e( 'Show activities publicly', 'cosplay-event-attendees-manager' ); ?></label>
						<p class="description"><?php esc_html_e( 'Off unless ticked. Ticked, this event\'s activities are listed on its public event page; unticked, they stay a members-only part of registering.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Character cards', 'cosplay-event-attendees-manager' ); ?></th>
						<td><label><input name="character_cards_enabled" type="checkbox" value="1" <?php checked( $event && ! empty( $event->character_cards_enabled ) ); ?>> <?php esc_html_e( 'Generate character cards for this event', 'cosplay-event-attendees-manager' ); ?></label>
						<p class="description"><?php esc_html_e( 'Off unless ticked. Sunday to the following Monday only. Confirmed character registrations get template A cards; manage them under Character cards.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Cover image', 'cosplay-event-attendees-manager' ); ?></th>
						<td class="ceam-cover-image-field">
							<input type="hidden" class="ceam-cover-image-id" name="cover_image_id" value="<?php echo esc_attr( $event && ! empty( $event->cover_image_id ) ? (int) $event->cover_image_id : 0 ); ?>">
							<div class="ceam-cover-image-preview">
								<?php if ( $cover_url ) : ?>
									<img src="<?php echo esc_url( $cover_url ); ?>" alt="" style="max-width:300px;height:auto;display:block;margin-bottom:8px;">
								<?php endif; ?>
							</div>
							<button type="button" class="button ceam-cover-image-select"><?php esc_html_e( 'Select cover image', 'cosplay-event-attendees-manager' ); ?></button>
							<button type="button" class="button ceam-cover-image-remove" <?php disabled( ! $cover_url ); ?>><?php esc_html_e( 'Remove cover image', 'cosplay-event-attendees-manager' ); ?></button>
							<p class="description"><?php esc_html_e( 'Best size: 1200 x 675 px, JPG, under 300 KB. Any image is accepted, but the front end always displays it as a 16:9 centre crop, so text or detail near the edges of a differently shaped image may be cropped out. The original is not changed. Shown on event cards, the public event page and in the member registration list. The image remains in the Media Library if removed from this event.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Event dates', 'cosplay-event-attendees-manager' ); ?></th>
						<td><label><input name="exact_dates_unknown" id="ceam-exact-dates-unknown" type="checkbox" value="1" <?php checked( $exact_dates_unknown ); ?>> <?php esc_html_e( 'Exact dates not known yet', 'cosplay-event-attendees-manager' ); ?></label>
						<p class="description"><?php esc_html_e( 'Tick this for a planned event. The exact and registration dates are cleared, the event is never shown to the public, and members can vote on it until exact dates are set.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr id="ceam-planned-month-row"<?php echo $exact_dates_unknown ? '' : ' style="display:none;"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute or nothing. ?>>
						<th scope="row"><label for="ceam-planned-month"><?php esc_html_e( 'Planned month', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input name="planned_month" id="ceam-planned-month" type="month" value="<?php echo esc_attr( $planned_month_value ); ?>" <?php disabled( ! $exact_dates_unknown ); ?>>
						<p class="description"><?php esc_html_e( 'Optional. With a month, members see the event in that month on Coming Up, labelled Exact dates to be confirmed. Leave it empty if even the month is not known yet.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-start-date"><?php esc_html_e( 'Start date', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input name="start_date" id="ceam-start-date" type="date" value="<?php echo esc_attr( $event ? $event->start_date : '' ); ?>" <?php disabled( $exact_dates_unknown ); ?>></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-end-date"><?php esc_html_e( 'End date', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input name="end_date" id="ceam-end-date" type="date" value="<?php echo esc_attr( $event ? $event->end_date : '' ); ?>" <?php disabled( $exact_dates_unknown ); ?>></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-registration-open"><?php esc_html_e( 'Registration opens', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<input name="registration_open" id="ceam-registration-open" type="datetime-local" value="<?php echo esc_attr( $this->mysql_to_datetime_local( $event ? $event->registration_open : '' ) ); ?>" <?php disabled( $exact_dates_unknown ); ?>>
							<p class="description"><?php esc_html_e( 'Optional. Uses the WordPress site timezone.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-registration-close"><?php esc_html_e( 'Registration closes', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<input name="registration_close" id="ceam-registration-close" type="datetime-local" value="<?php echo esc_attr( $this->mysql_to_datetime_local( $event ? $event->registration_close : '' ) ); ?>" <?php disabled( $exact_dates_unknown ); ?>>
							<p class="description"><?php esc_html_e( 'Optional. Uses the WordPress site timezone.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-character-lock"><?php esc_html_e( 'Character choices lock', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<input name="character_lock" id="ceam-character-lock" type="datetime-local" value="<?php echo esc_attr( $this->mysql_to_datetime_local( $event && isset( $event->character_lock ) ? $event->character_lock : '' ) ); ?>" <?php disabled( $exact_dates_unknown ); ?>>
							<p class="description"><?php esc_html_e( 'Optional. Uses the WordPress site timezone. Leave it empty to lock member character choices when registration closes; with no closing time either, there is no character lock beyond the event status. Set it earlier to settle characters before registration closes. It must be after registration opens and no later than registration closes where those times are set. After the lock a member cannot change a live character registration or start a new one online, staff registration and other details follow the ordinary close, withdrawal is unchanged, and administrators can always override it.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-status"><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<select name="status" id="ceam-status">
								<?php foreach ( $this->get_statuses() as $status => $label ) : ?>
									<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $event ? $event->status : 'draft', $status ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>
				<?php submit_button( $event ? __( 'Update event', 'cosplay-event-attendees-manager' ) : __( 'Create event', 'cosplay-event-attendees-manager' ) ); ?>
				<?php if ( $event ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a>
				<?php endif; ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Existing events', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php echo esc_html( __( 'A Mailshot link below queues one event to the broadcast audience.', 'cosplay-event-attendees-manager' ) . ' ' . CEAM_Mail::bulk_warning_text( count( CEAM_Mail::broadcast_recipients() ) ) ); ?></p>
			<p><?php esc_html_e( 'Registration form shortcode (one form, all open events):', 'cosplay-event-attendees-manager' ); ?> <code>[ceam_event_registration]</code></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'ID', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Event characters shortcode', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Dates', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Mailshot', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $events ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No events have been created yet.', 'cosplay-event-attendees-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $events as $listed_event ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $listed_event->title ); ?></strong></td>
								<td><?php echo absint( $listed_event->id ); ?></td>
								<td><code>[ceam_event_characters event_id="<?php echo absint( $listed_event->id ); ?>"]</code></td>
								<td><?php echo esc_html( $this->format_event_dates( $listed_event->start_date, $listed_event->end_date, (int) $listed_event->id, isset( $listed_event->planned_month ) ? $listed_event->planned_month : null ) ); ?></td>
								<td><?php echo esc_html( $this->get_statuses()[ $listed_event->status ] ?? $listed_event->status ); ?></td>
								<td>
									<?php
									// 0.32.0: the mailshot indicator and the two
									// mailshot actions. The record is the latest
									// real send only - a test send never writes it.
									$mailshot_record = CEAM_Mail::get_event_mailshot_record( (int) $listed_event->id );
									if ( $mailshot_record ) {
										$mailshot_when = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( isset( $mailshot_record['sent_at'] ) ? (string) $mailshot_record['sent_at'] : '' ) );
										echo esc_html( sprintf(
											/* translators: 1: date and time of the last mailshot, 2: members it was sent to. */
											! empty( $mailshot_record['queued'] ) ? __( 'Queued %1$s for %2$d members', 'cosplay-event-attendees-manager' ) : __( 'Sent %1$s to %2$d members', 'cosplay-event-attendees-manager' ),
											$mailshot_when,
											isset( $mailshot_record['count'] ) ? (int) $mailshot_record['count'] : 0
										) );
										$mailshot_confirm = sprintf(
											/* translators: %s: date and time of the last mailshot. */
											__( 'Last mailshot %s - confirm queueing again for all CA Members?', 'cosplay-event-attendees-manager' ),
											$mailshot_when
										);
									} else {
										echo esc_html__( 'No mailshot yet', 'cosplay-event-attendees-manager' );
										$mailshot_confirm = __( 'Confirm queueing this mailshot for all CA Members?', 'cosplay-event-attendees-manager' );
									}
									?>
									<br>
									<a class="ceam-confirm-link" data-ceam-confirm-label="<?php echo esc_attr( $mailshot_confirm ); ?>" title="<?php esc_attr_e( 'Queue the new-event email for this event for all CA Members. This manual mailshot is the normal way to announce an event: it is queued when you press it and handed over in throttled batches, whether or not the automatic new-event email is switched on in Settings. See the Mail queue for progress.', 'cosplay-event-attendees-manager' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_event_mailshot&event_id=' . absint( $listed_event->id ) ), 'ceam_event_mailshot_' . absint( $listed_event->id ) ) ); ?>"><?php esc_html_e( 'Mailshot', 'cosplay-event-attendees-manager' ); ?></a>
									|
									<a class="ceam-confirm-link" data-ceam-confirm-label="<?php esc_attr_e( 'Confirm test mailshot (admin recipient only)?', 'cosplay-event-attendees-manager' ); ?>" title="<?php esc_attr_e( 'Send a preview of this event\'s mailshot to the admin recipient only. No members are emailed, and the event is not marked as sent.', 'cosplay-event-attendees-manager' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_event_mailshot_test&event_id=' . absint( $listed_event->id ) ), 'ceam_event_mailshot_test_' . absint( $listed_event->id ) ) ); ?>"><?php esc_html_e( 'Test mailshot', 'cosplay-event-attendees-manager' ); ?></a>
								</td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-events', 'event_id' => $listed_event->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a>
									|
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-events', 'duplicate_event_id' => $listed_event->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Duplicate', 'cosplay-event-attendees-manager' ); ?></a>
									|
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slots', 'event_id' => $listed_event->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Manage activities', 'cosplay-event-attendees-manager' ); ?></a>
									|
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-event-files', 'event_id' => $listed_event->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Files', 'cosplay-event-attendees-manager' ); ?></a>
									|
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-event-gallery', 'event_id' => $listed_event->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Gallery', 'cosplay-event-attendees-manager' ); ?></a>
									|
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-event-info', 'event_id' => $listed_event->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Event information', 'cosplay-event-attendees-manager' ); ?></a>
									|
									<?php
									// 0.34.3: deleting an archived event is
									// allowed from here (the owner's ruling,
									// 2026-12-09), so its armed confirmation
									// says the event is archived and that the
									// deletion is permanent - the two-step
									// confirm stays, as an informed one.
									$delete_confirm = ( 'archived' === $listed_event->status )
										? __( 'This event is archived. Confirm permanent delete of event & records?', 'cosplay-event-attendees-manager' )
										: __( 'Confirm delete event & records?', 'cosplay-event-attendees-manager' );
									?>
									<a class="ceam-confirm-link" data-ceam-confirm-label="<?php echo esc_attr( $delete_confirm ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_delete_event&event_id=' . absint( $listed_event->id ) ), 'ceam_delete_event_' . absint( $listed_event->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<script>document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>
			<script>document.addEventListener("click",function(e){var btn=e.target.closest(".ceam-cover-image-select");if(btn){e.preventDefault();if(typeof wp==="undefined"||!wp.media)return;var field=btn.closest(".ceam-cover-image-field");var frame=wp.media({title:<?php echo wp_json_encode( __( 'Select a cover image', 'cosplay-event-attendees-manager' ) ); ?>,button:{text:<?php echo wp_json_encode( __( 'Use this image', 'cosplay-event-attendees-manager' ) ); ?>},library:{type:"image"},multiple:false});frame.on("select",function(){var att=frame.state().get("selection").first().toJSON();field.querySelector(".ceam-cover-image-id").value=att.id;var url=(att.sizes&&att.sizes.medium)?att.sizes.medium.url:att.url;var preview=field.querySelector(".ceam-cover-image-preview");preview.innerHTML="";var img=document.createElement("img");img.src=url;img.alt="";img.style.maxWidth="300px";img.style.height="auto";img.style.display="block";img.style.marginBottom="8px";preview.appendChild(img);var remove=field.querySelector(".ceam-cover-image-remove");if(remove){remove.disabled=false;}});frame.open();return;}var removeBtn=e.target.closest(".ceam-cover-image-remove");if(removeBtn){e.preventDefault();var rField=removeBtn.closest(".ceam-cover-image-field");rField.querySelector(".ceam-cover-image-id").value="0";rField.querySelector(".ceam-cover-image-preview").innerHTML="";removeBtn.disabled=true;}});</script>
			<script>document.addEventListener("DOMContentLoaded",function(){var box=document.getElementById("ceam-exact-dates-unknown");if(!box){return;}var monthRow=document.getElementById("ceam-planned-month-row");var month=document.getElementById("ceam-planned-month");var exact=["ceam-start-date","ceam-end-date","ceam-registration-open","ceam-registration-close","ceam-character-lock"].map(function(id){return document.getElementById(id);});function sync(){exact.forEach(function(field){if(field){field.disabled=box.checked;}});if(month){month.disabled=!box.checked;}if(monthRow){monthRow.style.display=box.checked?"":"none";}}box.addEventListener("change",sync);sync();});</script>
		</div>
		<?php
	}

	/**
	 * Save an event.
	 *
	 * @return void
	 */
	public function save_event() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		CEAM_Faults::check_admin_referer( 'ceam_save_event', 'ceam_event_nonce' );

		$title              = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$description        = isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';
		$event_type         = isset( $_POST['event_type'] ) ? sanitize_text_field( wp_unslash( $_POST['event_type'] ) ) : '';
		$location           = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '';
		// 0.50.0: the optional postcode and the public
		// activities box. The postcode check is deliberately
		// loose - trimmed, upper case and cut to the column,
		// nothing more - because a venue postcode is whatever
		// the organiser says it is, and refusing an unusual
		// one would only stop the event saving. The box is
		// off unless it was ticked.
		$postcode           = isset( $_POST['postcode'] ) ? substr( strtoupper( trim( sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) ) ), 0, 20 ) : '';
		$show_activities_publicly = ! empty( $_POST['show_activities_publicly'] ) ? 1 : 0;
		$character_cards_enabled = ! empty( $_POST['character_cards_enabled'] ) ? 1 : 0;
		// 0.49.0: the checkbox is authoritative on the server,
		// not just a disabled-fields convenience in the form.
		// Ticked, exact and registration dates are forced empty
		// without even validating anything a stale or scriptless
		// form posted for them, and the optional planned month
		// is validated. Unticked, the planned month is cleared.
		$exact_dates_unknown = ! empty( $_POST['exact_dates_unknown'] );
		$planned_month       = null;
		if ( $exact_dates_unknown ) {
			$start_date         = null;
			$end_date           = null;
			$registration_open  = null;
			$registration_close = null;
			$character_lock     = null;
			$planned_month      = $this->sanitize_planned_month( isset( $_POST['planned_month'] ) ? wp_unslash( $_POST['planned_month'] ) : '' );
			if ( false === $planned_month ) {
				$this->redirect( 'planned_month_error' );
			}
		} else {
			$start_date         = $this->sanitize_date( $_POST['start_date'] ?? '' );
			$end_date           = $this->sanitize_date( $_POST['end_date'] ?? '' );
			$registration_open  = $this->sanitize_datetime_local( $_POST['registration_open'] ?? '' );
			$registration_close = $this->sanitize_datetime_local( $_POST['registration_close'] ?? '' );
			$character_lock     = $this->sanitize_datetime_local( $_POST['character_lock'] ?? '' );
		}
		$status             = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'draft';
		$event_id           = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		// 0.46.0: the cover image - a Media Library image
		// attachment, or 0 for none. Anything else the
		// picker could not have produced refuses the save,
		// as the group logo save refuses it.
		$cover_image_id     = isset( $_POST['cover_image_id'] ) ? absint( $_POST['cover_image_id'] ) : 0;
		if ( $cover_image_id && ( 'attachment' !== get_post_type( $cover_image_id ) || ! wp_attachment_is_image( $cover_image_id ) ) ) {
			$this->redirect( 'error' );
		}

		// 0.26.0 (Stage 8, Q10): a frozen archived event refuses
		// every save except the one that un-archives it - a save
		// whose submitted status is no longer 'archived'. That
		// save is the un-archive, so it is allowed through.
		if ( $event_id && 'archived' === $status && CEAM_Archive::event_is_frozen( $event_id ) ) {
			$this->redirect( 'frozen' );
		}

		// 0.42.0: both dates empty is a valid save - the
		// event is unplanned. sanitize_date() returns null
		// for an empty field and false only for a value
		// that is not a real date, so the check below
		// already lets an undated event through; exactly
		// one date given keeps the same behaviour as
		// before (it saves with that one date).
		if ( '' === $title || false === $start_date || false === $end_date || false === $registration_open || false === $registration_close || ! isset( $this->get_statuses()[ $status ] ) ) {
			$this->redirect( 'error' );
		}

		if ( $start_date && $end_date && $end_date < $start_date ) {
			$this->redirect( 'error' );
		}

		if ( $character_cards_enabled && ! CEAM_Character_Cards::supported_dates( $start_date, $end_date ) ) {
			$this->redirect( 'cards_shape' );
		}

		if ( $registration_open && $registration_close && $registration_close < $registration_open ) {
			$this->redirect( 'error' );
		}

		// 0.74.0: the character lock is a dated event's
		// setting. A planned event forces it empty above,
		// and an event saved with neither exact date clears
		// it here too, so an undated event never carries a
		// lock with nothing to lock. A past lock is allowed
		// on purpose: setting one is how an administrator
		// locks choices now. It must still leave a real
		// interval after registration opens, and a lock
		// after registration closes would never be reached
		// by the member form, so both are refused rather
		// than saved as a setting that lies. Empty means
		// the closing time; both empty means no lock.
		if ( false === $character_lock ) {
			$this->redirect( 'character_lock_error' );
		}
		if ( ! $start_date && ! $end_date ) {
			$character_lock = null;
		}
		if ( $character_lock && ( ( $registration_open && $character_lock <= $registration_open ) || ( $registration_close && $character_lock > $registration_close ) ) ) {
			$this->redirect( 'character_lock_error' );
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );

		// 0.49.0: converting a dated event back to planned is
		// refused while dated records still hang off it, rather
		// than leaving hidden activities, registrations,
		// allocations or imported history behind an undated
		// event. An event that is already undated can still have
		// its planned month edited. Votes, registration
		// questions, files and gallery photos carry no exact
		// date of their own, so they do not block the change and
		// are kept.
		if ( $event_id && $exact_dates_unknown ) {
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT start_date, end_date FROM {$tables['events']} WHERE id = %d", $event_id ) );
			if ( $existing && ( ! empty( $existing->start_date ) || ! empty( $existing->end_date ) ) ) {
				if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['slots']} WHERE event_id = %d LIMIT 1", $event_id ) ) ) {
					$this->redirect( 'planned_activities' );
				}
				if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['registrations']} WHERE event_id = %d LIMIT 1", $event_id ) ) || $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['daily_allocations']} WHERE event_id = %d LIMIT 1", $event_id ) ) ) {
					$this->redirect( 'planned_registrations' );
				}
				if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['history']} WHERE event_id = %d LIMIT 1", $event_id ) ) ) {
					$this->redirect( 'planned_history' );
				}
			}
		}

		// Reject event date changes that would leave existing activities out of range.
		if ( $event_id ) {
			$outside_activities = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$tables['slots']}
					WHERE event_id = %d
					AND ( (%s IS NOT NULL AND slot_date < %s) OR (%s IS NOT NULL AND slot_date > %s) )",
					$event_id, $start_date, $start_date, $end_date, $end_date
				)
			);
			if ( $outside_activities > 0 ) {
				$this->redirect( 'date_range_conflict' );
			}
		}

		// 0.50.0: an existing event keeps its slug. The
		// automatic public event page is addressed by it, so
		// renaming an event must not move its public address
		// out from under every link already shared. Only a new
		// event, or one whose slug is somehow still empty, is
		// given a fresh unique one.
		$existing_slug = $event_id ? $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$tables['events']} WHERE id = %d", $event_id ) ) : '';
		$slug          = $existing_slug ? (string) $existing_slug : $this->unique_slug( $title, $event_id );

		$data = array(
			'title'              => $title,
			'slug'               => $slug,
			'description'        => $description,
			'event_type'         => $event_type,
			'location'           => $location,
			'postcode'           => $postcode,
			'show_activities_publicly' => $show_activities_publicly,
			'character_cards_enabled' => $character_cards_enabled,
			'cover_image_id'     => $cover_image_id,
			'start_date'         => $start_date,
			'end_date'           => $end_date,
			'planned_month'      => $planned_month,
			'registration_open'  => $registration_open,
			'registration_close' => $registration_close,
			'character_lock'     => $character_lock,
			'status'             => $status,
			'updated_at'         => $now,
		);

		if ( $event_id ) {
			$result = $wpdb->update( $tables['events'], $data, array( 'id' => $event_id ) );
		} else {
			$data['created_by'] = get_current_user_id();
			$data['created_at'] = $now;
			$result             = $wpdb->insert( $tables['events'], $data );
		}

		if ( false === $result ) {
			$this->redirect( 'error' );
		}

		// 0.23.0 (Stage 6): a brand-new event - and only a new
		// one - can email the members that a new event is live.
		// This is the insert branch only ($event_id is 0), so
		// editing an existing event never sends it. The email
		// itself is behind its own Settings toggle, which
		// defaults OFF (Simon's decision, 2026-12-07), and
		// CEAM_Mail checks it before sending anything.
		if ( ! $event_id ) {
			CEAM_Mail::notify_new_event( (int) $wpdb->insert_id );
		}

		$this->redirect( 'saved' );
	}

	/**
	 * Delete an event together with its attached records
	 * (0.28.0).
	 *
	 * Simon's Q5: the whole-event level of the deletion
	 * tools. Before 0.28.0 any event with activities or
	 * registrations simply could not be deleted, which is
	 * why test events accumulated on the live site. The one
	 * hard limit stands: an event with imported history
	 * entries is refused - imported history is never deleted
	 * by the event tools (Simon's constraint). Since 0.34.3
	 * an archived event CAN be deleted here: the owner's
	 * ruling (2026-12-09) is that Delete plus its two-step
	 * confirmation is safeguard enough, and being refused
	 * only after that confirmation wasted the admin's time.
	 * The freeze still guards every other edit path, and
	 * the full event-data reset still skips frozen events.
	 *
	 * @return void
	 */
	public function delete_event() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_delete_event_' . $event_id );

		// 0.34.3: no frozen refusal here any more. The
		// owner's ruling (2026-12-09) is that Delete plus
		// its two-step confirmation can delete an archived
		// event, so this handler no longer turns an archived
		// event away after the confirmation. The history
		// check below is untouched and remains the hard
		// limit: an event carrying imported history entries
		// still cannot be deleted here at all, so imported
		// history can never be orphaned or lost this way.

		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		// Imported history entries are the one dependent
		// record that still blocks deletion outright: deleting
		// their event would silently orphan the archive.
		$has_history = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$tables['history']} WHERE event_id = %d LIMIT 1", $event_id )
		);
		if ( $has_history ) {
			$this->redirect( 'delete_blocked' );
		}

		if ( $this->delete_event_with_records( $event_id ) ) {
			$this->redirect( 'deleted' );
		}
		$this->redirect( 'delete_failed' );
	}

	/**
	 * Send one event's manual mailshot (0.32.0).
	 *
	 * The Events list's Mailshot action, behind the list's
	 * two-step confirm link and a per-event nonce. The send
	 * itself - audience, template, logging and the sent
	 * record - lives in CEAM_Mail::send_event_mailshot(); this
	 * handler only checks the event exists and that there is
	 * someone to send to, so the two failure notices can say
	 * which problem stopped the send. The manual button is
	 * the owner's chosen mechanism (Simon's decision,
	 * 2026-12-09): it sends whether or not the automatic
	 * new-event email is switched on in Settings.
	 *
	 * @return void
	 */
	public function mailshot_event() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_event_mailshot_' . $event_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$event  = $wpdb->get_row(
			$wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d", $event_id )
		);
		if ( ! $event ) {
			$this->redirect( 'mailshot_failed' );
		}

		if ( ! CEAM_Mail::broadcast_recipients() ) {
			$this->redirect( 'mailshot_empty' );
		}

		$sent = CEAM_Mail::send_event_mailshot( $event_id );
		if ( null === $sent ) {
			$this->redirect( 'mailshot_failed' );
		}
		if ( false === $sent ) {
			$this->redirect( 'mailshot_queue_error' );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                => 'ceam-events',
					'ceam_message'        => 'mailshot_sent',
					'ceam_mailshot_count' => (int) $sent,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Send one event's test mailshot (0.32.0).
	 *
	 * The Events list's Test mailshot action: the same
	 * rendering as the real mailshot, to the admin recipient
	 * only (CEAM_Mail::send_event_mailshot_test()). No member
	 * is emailed and the event's sent record is untouched, so
	 * the list keeps showing "Not sent" until a real mailshot
	 * goes out.
	 *
	 * @return void
	 */
	public function mailshot_test_event() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_event_mailshot_test_' . $event_id );

		$sent = CEAM_Mail::send_event_mailshot_test( $event_id );
		if ( null === $sent ) {
			$this->redirect( 'mailshot_failed' );
		}
		$this->redirect( $sent ? 'mailshot_test_sent' : 'mailshot_test_failed' );
	}

	/**
	 * Delete one event and every record that hangs off it,
	 * in a single transaction (0.28.0).
	 *
	 * The cascade: question responses and daily allocations
	 * of the event's registrations, legacy allocations
	 * (through their registration_slots rows), the attendance
	 * rows, the registrations, the activities' character
	 * rules, the activities, the event's questions, the
	 * event's interest votes (0.43.0), the event's files
	 * and their view logs (0.44.0 - the attachments
	 * themselves stay in the Media Library), the event's
	 * gallery photos (0.46.0 - the attachments stay too),
	 * the event's custom information values (0.50.0 - the
	 * shared field definitions are not event data and stay)
	 * and finally the event itself. Imported history entries are
	 * never touched - callers refuse events that have any.
	 * The character catalogue, proposals, members' claimed
	 * characters and the sent-mail log are not event data
	 * and are never touched (Simon's Q6).
	 *
	 * @param int $event_id Event ID.
	 * @return bool True when the cascade committed.
	 */
	private function delete_event_with_records( $event_id ) {
		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$event_id = (int) $event_id;

		$card_files = CEAM_Character_Cards::event_file_names( $event_id );
		$wpdb->query( 'START TRANSACTION' );
		$ok = true;

		$registration_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['registrations']} WHERE event_id = %d", $event_id ) ) );
		if ( $registration_ids ) {
			// The IDs are ints read back from the database.
			$in               = implode( ',', $registration_ids );
			$registration_slot_ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$tables['registration_slots']} WHERE registration_id IN ({$in})" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
			$ok = false !== $wpdb->query( "DELETE FROM {$tables['field_responses']} WHERE registration_id IN ({$in})" ) && $ok; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
			$ok = false !== $wpdb->query( "DELETE FROM {$tables['daily_allocations']} WHERE registration_id IN ({$in})" ) && $ok; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
			if ( $registration_slot_ids ) {
				$slot_in = implode( ',', $registration_slot_ids );
				$ok = false !== $wpdb->query( "DELETE FROM {$tables['allocations']} WHERE registration_slot_id IN ({$slot_in})" ) && $ok; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
			}
			$ok = false !== $wpdb->query( "DELETE FROM {$tables['registration_slots']} WHERE registration_id IN ({$in})" ) && $ok; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
		}
		$ok = false !== $wpdb->delete( $tables['registrations'], array( 'event_id' => $event_id ), array( '%d' ) ) && $ok;

		$slot_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['slots']} WHERE event_id = %d", $event_id ) ) );
		if ( $slot_ids ) {
			$in = implode( ',', $slot_ids );
			$ok = false !== $wpdb->query( "DELETE FROM {$tables['slot_character_rules']} WHERE slot_id IN ({$in})" ) && $ok; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
		}
		$ok = false !== $wpdb->delete( $tables['slots'], array( 'event_id' => $event_id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['event_fields'], array( 'event_id' => $event_id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['event_votes'], array( 'event_id' => $event_id ), array( '%d' ) ) && $ok;
		$file_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['event_files']} WHERE event_id = %d", $event_id ) ) );
		if ( $file_ids ) {
			$file_in = implode( ',', $file_ids );
			$ok = false !== $wpdb->query( "DELETE FROM {$tables['event_file_views']} WHERE file_id IN ({$file_in})" ) && $ok; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
		}
		$ok = false !== $wpdb->delete( $tables['event_files'], array( 'event_id' => $event_id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['event_gallery'], array( 'event_id' => $event_id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['character_cards'], array( 'event_id' => $event_id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['event_info_values'], array( 'event_id' => $event_id ), array( '%d' ) ) && $ok;
		// 0.54.0: an enquiry converted to this event survives
		// and is unlinked, inside the same transaction, so the
		// full reset inherits it. Enquiry personal data is not
		// event data and is never deleted here.
		$ok = CEAM_Enquiries::unlink_event( $event_id ) && $ok;
		$ok = false !== $wpdb->delete( $tables['events'], array( 'id' => $event_id ), array( '%d' ) ) && $ok;

		if ( $ok ) {
			$wpdb->query( 'COMMIT' );
			CEAM_Character_Cards::delete_files( $card_files );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		return $ok;
	}

	/**
	 * The full event-data reset (0.28.0).
	 *
	 * Simon's Q5/Q6: after testing, delete ALL event
	 * information and start from new - event data only. The
	 * character catalogue, proposals, members' claimed
	 * characters, settings and the sent-mail log all stay.
	 *
	 * Two kinds of event are protected and skipped, and the
	 * result message counts them: any event with imported
	 * history entries (the archived 2024/2025/2026 carnival
	 * events - Simon's hard constraint: the imported history
	 * is not touched), and any frozen archived event.
	 * Everything else goes through the same cascade as the
	 * whole-event delete.
	 *
	 * @return void
	 */
	public function reset_event_data() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( 'ceam_reset_event_data' );

		global $wpdb;
		$tables    = CEAM_Database::get_table_names();
		$event_ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$tables['events']} ORDER BY id ASC" ) );
		$deleted   = 0;
		$skipped   = 0;
		foreach ( $event_ids as $event_id ) {
			$has_history = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['history']} WHERE event_id = %d LIMIT 1", $event_id ) );
			if ( $has_history || CEAM_Archive::event_is_frozen( $event_id ) ) {
				$skipped++;
				continue;
			}
			if ( $this->delete_event_with_records( $event_id ) ) {
				$deleted++;
			} else {
				$skipped++;
			}
		}

		wp_safe_redirect( add_query_arg( array( 'ceam_tab' => 'advanced', 'ceam_reset' => 'done', 'ceam_reset_deleted' => $deleted, 'ceam_reset_skipped' => $skipped ), admin_url( 'admin.php?page=ceam-settings' ) ) );
		exit;
	}

	/**
	 * Return valid event statuses.
	 *
	 * @return array
	 */
	private function get_statuses() {
		return array(
			'draft'    => __( 'Draft', 'cosplay-event-attendees-manager' ),
			'open'     => __( 'Open', 'cosplay-event-attendees-manager' ),
			'closed'   => __( 'Closed', 'cosplay-event-attendees-manager' ),
			'archived' => __( 'Archived', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Validate a date input.
	 *
	 * Accepts the storage format (Y-m-d, which is what the date
	 * picker submits) and a typed DD-MM-YYYY or DD/MM/YYYY date,
	 * which is converted to Y-m-d - the same tolerance as the
	 * activity form (0.25.0 fix round). The parsed date must
	 * round-trip in the format it was submitted in, so impossible
	 * dates such as 31-02-2027 are rejected rather than rolled
	 * over.
	 *
	 * @param string $value Submitted value.
	 * @return string|null|false Y-m-d date, null when empty, false when invalid.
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
		return false;
	}

	/**
	 * Validate a planned-month input (0.49.0).
	 *
	 * The month picker submits YYYY-MM. It must be a real
	 * calendar month and round-trip exactly, so 2027-13 and
	 * similar are refused rather than rolled over. Storage is
	 * the first of the month, YYYY-MM-01.
	 *
	 * @param string $value Submitted value.
	 * @return string|null|false Y-m-01 date, null when empty, false when invalid.
	 */
	private function sanitize_planned_month( $value ) {
		$value = sanitize_text_field( $value );
		if ( '' === $value ) {
			return null;
		}
		if ( ! preg_match( '/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/', $value ) ) {
			return false;
		}
		$month = DateTime::createFromFormat( '!Y-m', $value );
		return $month && $month->format( 'Y-m' ) === $value ? $month->format( 'Y-m-01' ) : false;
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
	 * Convert a local datetime input to a database datetime.
	 *
	 * @param string $value Submitted value.
	 * @return string|null
	 */
	private function sanitize_datetime_local( $value ) {
		$value = sanitize_text_field( wp_unslash( $value ) );

		if ( '' === $value ) {
			return null;
		}

		$date = DateTime::createFromFormat( 'Y-m-d\TH:i', $value, wp_timezone() );
		return $date && $date->format( 'Y-m-d\TH:i' ) === $value ? $date->format( 'Y-m-d H:i:s' ) : false;
	}

	/**
	 * Convert a database datetime to datetime-local format.
	 *
	 * @param string $value Database value.
	 * @return string
	 */
	private function mysql_to_datetime_local( $value ) {
		if ( empty( $value ) || '0000-00-00 00:00:00' === $value ) {
			return '';
		}

		$date = DateTime::createFromFormat( 'Y-m-d H:i:s', $value, wp_timezone() );
		return $date ? $date->format( 'Y-m-d\TH:i' ) : '';
	}

	/**
	 * Create a unique event slug.
	 *
	 * 0.50.0: the slug is cut to fit the varchar(200) column
	 * with room left for the number that makes it unique, so
	 * a very long event name can never be silently shortened
	 * by the column into a slug another event already has.
	 *
	 * @param string $title Event title.
	 * @param int    $exclude_id Existing event ID.
	 * @return string
	 */
	/**
	 * The shared unique-slug helper for other components
	 * (0.54.0: enquiry conversion), so slug rules cannot
	 * drift between the event form, Duplicate and conversion.
	 *
	 * @param string $title      Event title.
	 * @param int    $exclude_id Existing event ID.
	 * @param bool   $for_update Locking read inside a transaction.
	 * @return string
	 */
	public static function make_unique_slug( $title, $exclude_id = 0, $for_update = false ) {
		$events = new self();
		return $events->unique_slug( $title, $exclude_id, $for_update );
	}

	private function unique_slug( $title, $exclude_id = 0, $for_update = false ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$base   = sanitize_title( $title );
		$base   = $base ? $base : 'event';
		$slug   = rtrim( substr( $base, 0, 200 ), '-' );
		$slug   = $slug ? $slug : 'event';
		$suffix = 2;

		// 0.51.0: Duplicate checks inside its transaction with
		// a locking read, which sees the latest committed rows
		// rather than the transaction snapshot. The unique slug
		// key remains the final guard, and the caller retries
		// with a fresh slug if another copy won the race.
		$lock = $for_update ? ' FOR UPDATE' : '';
		while ( $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$tables['events']} WHERE slug = %s AND id != %d LIMIT 1" . $lock, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the only appended part is a fixed FOR UPDATE or nothing.
			$slug,
			$exclude_id
		) ) ) {
			$tail = '-' . $suffix;
			$slug = rtrim( substr( $base, 0, 200 - strlen( $tail ) ), '-' ) . $tail;
			++$suffix;
		}

		return $slug;
	}

	/**
	 * Format event dates for the list.
	 *
	 * 0.42.0: an event with no dates at all is unplanned,
	 * and the list says so ("No date yet") instead of
	 * showing a dash.
	 *
	 * 0.43.0: an unplanned event's cell also carries its
	 * interest count - how many members have said they
	 * would come - so the admin can see the voting
	 * result where the event is managed.
	 *
	 * @param string|null $start    Start date.
	 * @param string|null $end      End date.
	 * @param int         $event_id Event ID (for the interest count).
	 * @param string|null $planned_month Planned month (Y-m-01), if any.
	 * @return string
	 */
	private function format_event_dates( $start, $end, $event_id = 0, $planned_month = null ) {
		if ( ! $start && ! $end ) {
			$text = __( 'No date yet', 'cosplay-event-attendees-manager' );
			// 0.49.0: a planned month names the month instead,
			// with the same interested count after it.
			$planned = $planned_month ? DateTime::createFromFormat( '!Y-m-d', (string) $planned_month ) : false;
			if ( $planned && $planned->format( 'Y-m-d' ) === (string) $planned_month ) {
				$text = sprintf(
					/* translators: %s: planned month and year, for example December 2027. */
					__( 'Planned: %s', 'cosplay-event-attendees-manager' ),
					date_i18n( 'F Y', strtotime( $planned_month . ' 12:00:00' ) )
				);
			}
			if ( $event_id && CEAM_DB_VERSION === get_option( 'ceam_db_version' ) ) {
				$text .= ' - ' . sprintf(
					/* translators: %d: number of interested members. */
					__( '%d interested', 'cosplay-event-attendees-manager' ),
					CEAM_Public::event_vote_count( $event_id )
				);
			}
			return $text;
		}

		if ( $start && $end && $start !== $end ) {
			return $this->format_display_date( $start ) . ' to ' . $this->format_display_date( $end );
		}

		return $this->format_display_date( $start ? $start : $end );
	}

	/**
	 * Render the Duplicate event setup screen (0.51.0).
	 *
	 * A plain WordPress form, never a one-click copy: the
	 * administrator sees what the source carries, gives the
	 * copy its name and, for a dated event, the new start
	 * date everything else shifts by. An archived or frozen
	 * event is a perfectly good source - last year's carnival
	 * is the main case - because duplicating only reads it.
	 * A planned or undated source asks for an optional new
	 * planned month instead and invents no exact dates.
	 *
	 * @param int $source_id Source event ID.
	 * @return void
	 */
	private function render_duplicate_page( $source_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$source = $source_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $source_id ) ) : null;
		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Duplicate event', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php
			if ( ! $source ) {
				?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-EVENT-013', __( 'That event could not be found, so there is nothing to duplicate.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
				<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events' ) ); ?>"><?php esc_html_e( 'Back to Events', 'cosplay-event-attendees-manager' ); ?></a></p>
				</div>
				<?php
				return;
			}

			$messages = array(
				'duplicate_title'   => CEAM_Faults::tag( 'CEAM-EVENT-014', __( 'Give the copy an event name of no more than 200 characters. Nothing was copied.', 'cosplay-event-attendees-manager' ) ),
				'duplicate_date'    => CEAM_Faults::tag( 'CEAM-EVENT-015', __( 'Choose a real new start date for the copy. Nothing was copied.', 'cosplay-event-attendees-manager' ) ),
				'duplicate_month'   => CEAM_Faults::tag( 'CEAM-EVENT-016', __( 'The planned month was not a real month. Nothing was copied - choose a month and year, or leave it empty.', 'cosplay-event-attendees-manager' ) ),
				'duplicate_invalid' => CEAM_Faults::tag( 'CEAM-EVENT-017', __( 'The source event carries a date or linked record the plugin cannot copy safely, for example an activity outside the event dates or a rule pointing at a character that no longer exists. Nothing was copied - check the source event and its activities, then try again.', 'cosplay-event-attendees-manager' ) ),
				'duplicate_failed'  => CEAM_Faults::tag( 'CEAM-EVENT-018', __( 'The event could not be duplicated. Nothing was copied - please check the error log and try again.', 'cosplay-event-attendees-manager' ) ),
			);
			$message  = isset( $_GET['ceam_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) : '';
			if ( isset( $messages[ $message ] ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $messages[ $message ] ) . '</p></div>';
			}

			$dated        = ! empty( $source->start_date ) || ! empty( $source->end_date );
			$statuses     = $this->get_statuses();
			$slot_ids     = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['slots']} WHERE event_id = %d", $source_id ) ) );
			$rule_count   = 0;
			if ( $slot_ids ) {
				$in         = implode( ',', $slot_ids );
				$rule_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['slot_character_rules']} WHERE slot_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
			}
			$question_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['event_fields']} WHERE event_id = %d", $source_id ) );
			$info_count     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['event_info_values']} WHERE event_id = %d", $source_id ) );

			// A refused POST comes back with what was typed, so
			// a correction never means starting again.
			$title = isset( $_GET['duplicate_title'] ) ? sanitize_text_field( wp_unslash( $_GET['duplicate_title'] ) ) : '';
			if ( '' === $title ) {
				$suffix = __( ' (copy)', 'cosplay-event-attendees-manager' );
				$title  = $this->cut_text( (string) $source->title, 200 - $this->text_length( $suffix ) ) . $suffix;
			}
			$new_date  = isset( $_GET['duplicate_start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['duplicate_start_date'] ) ) : '';
			$new_month = isset( $_GET['duplicate_planned_month'] ) ? sanitize_text_field( wp_unslash( $_GET['duplicate_planned_month'] ) ) : ( ! empty( $source->planned_month ) ? substr( (string) $source->planned_month, 0, 7 ) : '' );
			?>
			<p>
				<?php
				echo esc_html( sprintf(
					/* translators: 1: source event name, 2: its dates, 3: its status. */
					__( 'Copying %1$s (%2$s, %3$s). The source event is only read and is never changed, archived and frozen events included.', 'cosplay-event-attendees-manager' ),
					$source->title,
					$this->format_event_dates( $source->start_date, $source->end_date, 0, isset( $source->planned_month ) ? $source->planned_month : null ),
					isset( $statuses[ $source->status ] ) ? $statuses[ $source->status ] : $source->status
				) );
				?>
			</p>
			<p>
				<?php
				echo esc_html( sprintf(
					/* translators: 1: activities, 2: activity character rules, 3: registration questions, 4: event information values. */
					__( 'The draft copy keeps the event details, cover image and public activities setting, plus %1$d activities, %2$d activity character rules, %3$d registration questions and %4$d event information values with their access settings. It never copies registrations, responses, allocations, votes, imported history, files, gallery photos, logs or the mailshot record, and nobody is emailed.', 'cosplay-event-attendees-manager' ),
					count( $slot_ids ),
					$rule_count,
					$question_count,
					$info_count
				) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_duplicate_event">
				<input type="hidden" name="source_event_id" value="<?php echo absint( $source_id ); ?>">
				<?php wp_nonce_field( 'ceam_duplicate_event_' . $source_id, 'ceam_duplicate_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ceam-duplicate-title"><?php esc_html_e( 'New event name', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input name="title" id="ceam-duplicate-title" type="text" class="regular-text" required maxlength="200" value="<?php echo esc_attr( $title ); ?>">
						<p class="description"><?php esc_html_e( 'The copy gets its own web address from this name, numbered if that address is already taken.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<?php if ( $dated ) : ?>
						<tr>
							<th scope="row"><label for="ceam-duplicate-start-date"><?php esc_html_e( 'New start date', 'cosplay-event-attendees-manager' ); ?></label></th>
							<td><input name="start_date" id="ceam-duplicate-start-date" type="date" required value="<?php echo esc_attr( $new_date ); ?>">
							<p class="description"><?php esc_html_e( 'The end date, every activity date, the registration opening and closing dates and the character choices lock move by the same number of days, keeping their times. The copy is a draft, so check them before opening it. A copy dated in the past can be archived by the usual auto-archive check.', 'cosplay-event-attendees-manager' ); ?></p></td>
						</tr>
					<?php else : ?>
						<tr>
							<th scope="row"><label for="ceam-duplicate-planned-month"><?php esc_html_e( 'New planned month', 'cosplay-event-attendees-manager' ); ?></label></th>
							<td><input name="planned_month" id="ceam-duplicate-planned-month" type="month" value="<?php echo esc_attr( $new_month ); ?>">
							<p class="description"><?php esc_html_e( 'Optional, and filled in from the source for review. The copy stays planned with no exact dates until you set them.', 'cosplay-event-attendees-manager' ); ?></p></td>
						</tr>
					<?php endif; ?>
				</table>
				<?php submit_button( __( 'Duplicate as draft', 'cosplay-event-attendees-manager' ) ); ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a>
			</form>
		</div>
		<?php
	}

	/**
	 * Duplicate one event as a draft (0.51.0).
	 *
	 * Everything template-like is copied in one transaction:
	 * the event row's details (description, type, location,
	 * postcode, cover attachment and Show activities
	 * publicly), its activities, the activities' character
	 * rules through an old-to-new activity map, its
	 * registration questions in their stored order with
	 * options, required and active state, and its custom
	 * event information values with each value's own access
	 * level (the definitions are shared and are not copied).
	 * Nothing that happened is copied: no registrations,
	 * responses, allocations of either kind, votes, imported
	 * history, files or their view log, gallery photos, mail
	 * log rows or the mailshot sent record, which lives in
	 * its own option keyed by event ID and simply has no row
	 * for the new event. The automatic new-event email is
	 * deliberately not sent: the copy is a draft for review.
	 *
	 * The source event row and every row being copied are
	 * read FOR UPDATE, event first as the other event writers
	 * lock, so the copy is of one consistent state and a
	 * frozen source is still only read. Any invalid legacy
	 * record - an unusable date, an activity outside the
	 * event dates or hanging off an undated event, a rule or
	 * information value pointing at a record that no longer
	 * exists - rolls the whole thing back with a plain
	 * notice rather than leaving half a copy.
	 *
	 * @return void
	 */
	public function duplicate_event() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$source_id = isset( $_POST['source_event_id'] ) ? absint( $_POST['source_event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_duplicate_event_' . $source_id, 'ceam_duplicate_nonce' );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready. Check the Event Attendees dashboard for installation details.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		$title     = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$raw_date  = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
		$raw_month = isset( $_POST['planned_month'] ) ? sanitize_text_field( wp_unslash( $_POST['planned_month'] ) ) : '';
		if ( '' === $title || $this->text_length( $title ) > 200 ) {
			$this->duplicate_redirect( $source_id, 'duplicate_title', $title, $raw_date, $raw_month );
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			$this->duplicate_redirect( $source_id, 'duplicate_failed', $title, $raw_date, $raw_month );
		}
		$fail = function ( $code ) use ( $wpdb, $source_id, $title, $raw_date, $raw_month ) {
			$wpdb->query( 'ROLLBACK' );
			$this->duplicate_redirect( $source_id, $code, $title, $raw_date, $raw_month );
		};

		$source = $source_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d FOR UPDATE", $source_id ) ) : null;
		if ( ! $source ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( 'error' );
		}

		$start = $this->stored_date( $source->start_date );
		$end   = $this->stored_date( $source->end_date );
		if ( false === $start || false === $end || ( $start && $end && $end < $start ) ) {
			$fail( 'duplicate_invalid' );
		}

		$slots     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['slots']} WHERE event_id = %d ORDER BY sort_order ASC, slot_date ASC, id ASC FOR UPDATE", $source_id ) );
		$questions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_fields']} WHERE event_id = %d ORDER BY sort_order ASC, id ASC FOR UPDATE", $source_id ) );
		$info      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_info_values']} WHERE event_id = %d ORDER BY field_id ASC FOR UPDATE", $source_id ) );
		$rules     = array();
		$slot_ids  = array();
		foreach ( $slots as $slot ) {
			$slot_ids[] = (int) $slot->id;
		}
		if ( $slot_ids ) {
			$in    = implode( ',', $slot_ids );
			$rules = $wpdb->get_results( "SELECT * FROM {$tables['slot_character_rules']} WHERE slot_id IN ({$in}) ORDER BY slot_id ASC, character_id ASC FOR UPDATE" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
		}

		// A rule or value pointing at a record that has gone
		// is not copied silently and not dropped silently:
		// the administrator is told the source needs checking.
		if ( ! $this->records_exist( $tables['characters'], $rules, 'character_id' ) || ! $this->records_exist( $tables['event_info_fields'], $info, 'field_id' ) ) {
			$fail( 'duplicate_invalid' );
		}

		$source_start       = $start;
		$source_end         = $end;
		$planned_month      = null;
		$registration_open  = null;
		$registration_close = null;
		$character_lock     = null;
		$delta              = 0;
		if ( $start || $end ) {
			$new_start = $this->sanitize_date( $raw_date );
			if ( ! $new_start ) {
				$fail( 'duplicate_date' );
			}
			// The ordinary event has both dates. A legacy
			// one-date event keeps its shape: the one date it
			// has is the anchor the new date replaces.
			$delta              = $this->days_between( $start ? $start : $end, $new_start );
			$start              = $start ? $this->shift_date( $start, $delta ) : null;
			$end                = $end ? $this->shift_date( $end, $delta ) : null;
			$registration_open  = $this->shift_stored_datetime( $source->registration_open, $delta );
			$registration_close = $this->shift_stored_datetime( $source->registration_close, $delta );
			// 0.74.0: the character lock moves with the
			// event, keeping its time and its distance from
			// the event. A planned copy keeps it empty. A
			// stored lock outside its own registration
			// window is source data the edit screen would
			// refuse, so the copy is refused with the rest
			// of the unsafe source records rather than
			// quietly corrected.
			$character_lock     = $this->shift_stored_datetime( isset( $source->character_lock ) ? $source->character_lock : null, $delta );
			if ( false === $registration_open || false === $registration_close || false === $character_lock || ( $registration_open && $registration_close && $registration_close < $registration_open ) || ( $character_lock && $registration_open && $character_lock <= $registration_open ) || ( $character_lock && $registration_close && $character_lock > $registration_close ) ) {
				$fail( 'duplicate_invalid' );
			}
		} else {
			// Planned events have no activities by invariant
			// and no registration dates; an activity here is
			// legacy data with no date to shift from.
			if ( $slots ) {
				$fail( 'duplicate_invalid' );
			}
			$planned_month = $this->sanitize_planned_month( $raw_month );
			if ( false === $planned_month ) {
				$fail( 'duplicate_month' );
			}
		}

		// Validate and shift every activity before writing
		// anything, so an unusable one costs no partial copy
		// even on a table engine without transactions.
		$slot_dates = array();
		foreach ( $slots as $slot ) {
			$date = $this->stored_date( $slot->slot_date );
			if ( ! $date || ( $source_start && $date < $source_start ) || ( $source_end && $date > $source_end ) || ! $this->stored_time( $slot->start_time ) || ! $this->stored_time( $slot->end_time ) ) {
				$fail( 'duplicate_invalid' );
			}
			$slot_dates[ (int) $slot->id ] = $this->shift_date( $date, $delta );
		}

		$cover = (int) $source->cover_image_id;
		if ( $cover && ( 'attachment' !== get_post_type( $cover ) || ! wp_attachment_is_image( $cover ) ) ) {
			// The attachment has gone since the source was
			// saved. The copy starts with no cover rather than
			// a reference its own edit screen would refuse.
			$cover = 0;
		}
		$now  = current_time( 'mysql' );
		$data = array(
			'title'                    => $title,
			'description'              => $source->description,
			'event_type'               => (string) $source->event_type,
			'location'                 => (string) $source->location,
			'postcode'                 => (string) $source->postcode,
			'show_activities_publicly' => ! empty( $source->show_activities_publicly ) ? 1 : 0,
			'character_cards_enabled' => ! empty( $source->character_cards_enabled ) && CEAM_Character_Cards::supported_dates( $start, $end ) ? 1 : 0,
			'cover_image_id'           => $cover,
			'start_date'               => $start,
			'end_date'                 => $end,
			'planned_month'            => $planned_month,
			'registration_open'        => $registration_open,
			'registration_close'       => $registration_close,
			'character_lock'           => $character_lock,
			'status'                   => 'draft',
			'created_by'               => get_current_user_id(),
			'created_at'               => $now,
			'updated_at'               => $now,
		);

		// The unique slug key is the final guard. If another
		// administrator's copy took the slug between the
		// locking check and the insert, the failed statement
		// alone rolls back and a fresh slug is tried; any
		// other insert failure ends the duplicate.
		$new_id = 0;
		for ( $attempt = 0; $attempt < 5 && ! $new_id; $attempt++ ) {
			$data['slug'] = $this->unique_slug( $title, 0, true );
			if ( false !== $wpdb->insert( $tables['events'], $data ) ) {
				$new_id = (int) $wpdb->insert_id;
			} elseif ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE slug = %s LIMIT 1 FOR UPDATE", $data['slug'] ) ) ) {
				break;
			}
		}
		if ( ! $new_id ) {
			$fail( 'duplicate_failed' );
		}

		$slot_map = array();
		foreach ( $slots as $slot ) {
			$ok = $wpdb->insert( $tables['slots'], array(
				'event_id'   => $new_id,
				'slot_name'  => (string) $slot->slot_name,
				'slot_date'  => $slot_dates[ (int) $slot->id ],
				'activity'   => $slot->activity,
				'start_time' => $slot->start_time,
				'end_time'   => $slot->end_time,
				'sort_order' => (int) $slot->sort_order,
				'status'     => (string) $slot->status,
				'created_at' => $now,
				'updated_at' => $now,
			) );
			if ( false === $ok ) {
				$fail( 'duplicate_failed' );
			}
			$slot_map[ (int) $slot->id ] = (int) $wpdb->insert_id;
		}
		foreach ( $rules as $rule ) {
			$ok = $wpdb->insert( $tables['slot_character_rules'], array(
				'slot_id'          => $slot_map[ (int) $rule->slot_id ],
				'character_id'     => (int) $rule->character_id,
				'allocation_type'  => (string) $rule->allocation_type,
				'allocation_limit' => null === $rule->allocation_limit ? null : (int) $rule->allocation_limit,
				'is_wanted'        => null === $rule->is_wanted ? null : (int) $rule->is_wanted,
				'status'           => (string) $rule->status,
				'created_at'       => $now,
				'updated_at'       => $now,
			) );
			if ( false === $ok ) {
				$fail( 'duplicate_failed' );
			}
		}
		foreach ( $questions as $question ) {
			$ok = $wpdb->insert( $tables['event_fields'], array(
				'event_id'      => $new_id,
				'field_label'   => (string) $question->field_label,
				'field_key'     => (string) $question->field_key,
				'field_type'    => (string) $question->field_type,
				'field_options' => $question->field_options,
				'is_required'   => (int) $question->is_required,
				'sort_order'    => (int) $question->sort_order,
				'is_active'     => (int) $question->is_active,
				'created_at'    => $now,
				'updated_at'    => $now,
			) );
			if ( false === $ok ) {
				$fail( 'duplicate_failed' );
			}
		}
		foreach ( $info as $value ) {
			$ok = $wpdb->insert( $tables['event_info_values'], array(
				'event_id'     => $new_id,
				'field_id'     => (int) $value->field_id,
				'field_value'  => $value->field_value,
				'access_level' => (string) $value->access_level,
				'created_at'   => $now,
				'updated_at'   => $now,
			) );
			if ( false === $ok ) {
				$fail( 'duplicate_failed' );
			}
		}

		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$fail( 'duplicate_failed' );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-events', 'event_id' => $new_id, 'ceam_message' => 'duplicated' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Whether every record a set of rows points at exists
	 * (0.51.0), read FOR UPDATE inside the duplicate
	 * transaction so a pointed-at record cannot be deleted
	 * between the check and the copy.
	 *
	 * @param string $table  Table the rows point at.
	 * @param array  $rows   Rows carrying the reference.
	 * @param string $column Reference column on those rows.
	 * @return bool
	 */
	private function records_exist( $table, $rows, $column ) {
		global $wpdb;
		$ids = array();
		foreach ( $rows as $row ) {
			$ids[ (int) $row->$column ] = true;
		}
		if ( ! $ids ) {
			return true;
		}
		if ( isset( $ids[0] ) ) {
			return false;
		}
		$in    = implode( ',', array_keys( $ids ) );
		$found = $wpdb->get_col( "SELECT id FROM {$table} WHERE id IN ({$in}) FOR UPDATE" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- own table name and integer IDs from the database, imploded.
		return count( $found ) === count( $ids );
	}

	/**
	 * A stored date, checked (0.51.0): empty and the zero
	 * date are no date, a real Y-m-d date passes as itself,
	 * anything else is invalid legacy data.
	 *
	 * @param string|null $value Stored value.
	 * @return string|null|false
	 */
	private function stored_date( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || '0000-00-00' === $value ) {
			return null;
		}
		$date = DateTime::createFromFormat( '!Y-m-d', $value );
		return $date && $date->format( 'Y-m-d' ) === $value ? $value : false;
	}

	/**
	 * Whether a stored activity time is usable (0.51.0):
	 * empty, or a real time of day.
	 *
	 * @param string|null $value Stored value.
	 * @return bool
	 */
	private function stored_time( $value ) {
		$value = trim( (string) $value );
		return '' === $value || (bool) preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$/', $value );
	}

	/**
	 * Whole days from one Y-m-d date to another (0.51.0),
	 * signed, worked out in UTC so a clock change between
	 * the two dates can never make it a day out.
	 *
	 * @param string $from Y-m-d date.
	 * @param string $to   Y-m-d date.
	 * @return int
	 */
	private function days_between( $from, $to ) {
		$utc = new DateTimeZone( 'UTC' );
		$a   = DateTime::createFromFormat( '!Y-m-d', $from, $utc );
		$b   = DateTime::createFromFormat( '!Y-m-d', $to, $utc );
		return (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / DAY_IN_SECONDS );
	}

	/**
	 * One Y-m-d date moved by a signed number of days
	 * (0.51.0).
	 *
	 * @param string $date  Y-m-d date.
	 * @param int    $delta Days to move.
	 * @return string
	 */
	private function shift_date( $date, $delta ) {
		$moved = DateTime::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );
		$moved->modify( ( $delta >= 0 ? '+' : '' ) . $delta . ' days' );
		return $moved->format( 'Y-m-d' );
	}

	/**
	 * A stored registration datetime moved by whole days
	 * (0.51.0), keeping its wall-clock time exactly: only
	 * the date part moves, so a clock change never turns a
	 * 09:00 opening into 08:00 or 10:00.
	 *
	 * @param string|null $value Stored Y-m-d H:i:s value.
	 * @param int         $delta Days to move.
	 * @return string|null|false Moved datetime, null when empty, false when invalid.
	 */
	private function shift_stored_datetime( $value, $delta ) {
		$value = trim( (string) $value );
		if ( '' === $value || '0000-00-00 00:00:00' === $value ) {
			return null;
		}
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2}) (([01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9])$/', $value, $parts ) || ! $this->stored_date( $parts[1] ) ) {
			return false;
		}
		return $this->shift_date( $parts[1], $delta ) . ' ' . $parts[2];
	}

	/**
	 * Character length of text (0.51.0), multibyte aware
	 * where the host allows it.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private function text_length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	/**
	 * Text cut to a character length (0.51.0).
	 *
	 * @param string $text   Text.
	 * @param int    $length Characters to keep.
	 * @return string
	 */
	private function cut_text( $text, $length ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}

	/**
	 * Back to the Duplicate setup screen with a notice and
	 * what was typed (0.51.0).
	 *
	 * @param int    $source_id Source event ID.
	 * @param string $message   Message key.
	 * @param string $title     Typed name.
	 * @param string $date      Typed start date.
	 * @param string $month     Typed planned month.
	 * @return void
	 */
	private function duplicate_redirect( $source_id, $message, $title, $date, $month ) {
		wp_safe_redirect( add_query_arg( array(
			'page'                    => 'ceam-events',
			'duplicate_event_id'      => $source_id,
			'ceam_message'            => $message,
			'duplicate_title'         => $title,
			'duplicate_start_date'    => $date,
			'duplicate_planned_month' => $month,
		), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Redirect to the event administration page.
	 *
	 * @param string $message Message key.
	 * @return void
	 */
	private function redirect( $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'ceam-events',
					'ceam_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
