<?php
/**
 * Custom event information fields and values (0.50.0).
 *
 * The administrator defines the fields once, shared by every
 * event - Access From, Parking, Changing Area and the like,
 * whatever the site actually needs; nothing is seeded - and
 * then fills in the values event by event. Each value carries
 * its own access level, starting from its field's default, so
 * the same field can be public on one event and visible only
 * to members registered for another. A blank value is no row
 * at all and never shows anywhere.
 *
 * The display side is render_for_event(), used by the
 * automatic public event page. The access test happens on the
 * server, row by row, before anything is printed: a value the
 * viewer may not see is never in the page at all, hidden or
 * otherwise.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Event_Info {

	/**
	 * Nonce action shared by the drag and position controls.
	 */
	const REORDER_NONCE = 'ceam_reorder_event_info_fields';

	/**
	 * Register the admin screen and its handlers.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_ceam_save_event_info_field', array( $this, 'save_field' ) );
		add_action( 'admin_post_ceam_delete_event_info_field', array( $this, 'delete_field' ) );
		add_action( 'admin_post_ceam_save_event_info_values', array( $this, 'save_values' ) );
		add_action( 'wp_ajax_ceam_reorder_event_info_fields', array( $this, 'reorder_ajax' ) );
		add_action( 'admin_post_ceam_move_event_info_field', array( $this, 'move_field' ) );
	}

	/**
	 * Register the Event information submenu.
	 *
	 * @return void
	 */
	public function menu() {
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Event information', 'cosplay-event-attendees-manager' ),
			__( 'Event information', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-event-info',
			array( $this, 'page' )
		);
	}

	/**
	 * Administrator and database gate for the screen and its
	 * handlers.
	 *
	 * @return void
	 */
	private function access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to manage event information.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The CEAM database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	/**
	 * The field types, key to plain label.
	 *
	 * @return array
	 */
	private function types() {
		return array(
			'text'     => __( 'Short text', 'cosplay-event-attendees-manager' ),
			'textarea' => __( 'Long text', 'cosplay-event-attendees-manager' ),
			'time'     => __( 'Time', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * The access levels, key to plain label.
	 *
	 * @return array
	 */
	private function access_levels() {
		return array(
			'public'     => __( 'Public (anyone)', 'cosplay-event-attendees-manager' ),
			'members'    => __( 'Members only', 'cosplay-event-attendees-manager' ),
			'registered' => __( 'Members registered for this event', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Field IDs in their actual current order.
	 *
	 * Inactive fields are included: they keep a position in
	 * the same list, so reactivating one never reshuffles the
	 * rest. ORDER BY sort_order, id makes gaps, duplicates and
	 * zeroes in the stored values resolve deterministically.
	 *
	 * @param bool $for_update Lock the rows inside a transaction.
	 * @return array Field IDs as integers.
	 */
	private function ordered_field_ids( $for_update = false ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$sql = "SELECT id FROM {$t['event_info_fields']} ORDER BY sort_order, id" . ( $for_update ? ' FOR UPDATE' : '' );
		return array_map( 'intval', (array) $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no user data; the only variable part is the fixed FOR UPDATE suffix above.
	}

	/**
	 * Whether a posted fingerprint still matches the current
	 * ordered field IDs.
	 *
	 * @param array $context Posted reorder context.
	 * @param array $ids     Current ordered field IDs.
	 * @return bool
	 */
	private function fingerprint_matches( $context, $ids ) {
		return isset( $context['fingerprint'] ) && hash_equals( CEAM_Reorder::fingerprint( array_map( 'intval', $ids ) ), (string) $context['fingerprint'] );
	}

	/**
	 * The plain refusal for a stale page or a mismatched list.
	 *
	 * @return string
	 */
	private function stale_message() {
		return CEAM_Faults::tag( 'CEAM-EVENT-044', __( 'The information fields have changed since this page was loaded, so the order was not saved. Reload the page and try again.', 'cosplay-event-attendees-manager' ) );
	}

	/**
	 * Redirect back to this screen and stop.
	 *
	 * @param array $args Query arguments, such as the event
	 *                    being worked on and a notice flag.
	 * @return void
	 */
	private function redirect_to_page( $args = array() ) {
		if ( isset( $args['event_id'] ) && ! $args['event_id'] ) {
			unset( $args['event_id'] );
		}
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'ceam-event-info' ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * The notice for a message key in the address, if any.
	 *
	 * One whitelist, so nothing from the address is ever
	 * printed as it arrived.
	 *
	 * @return string HTML, or empty.
	 */
	private function notice_html() {
		$key = isset( $_GET['ceam_info_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_info_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only notice flag after a nonce-checked handler.
		$success = array(
			'field_saved'   => __( 'Information field saved.', 'cosplay-event-attendees-manager' ),
			'field_deleted' => __( 'Inactive information field and its event values deleted. The remaining fields were renumbered.', 'cosplay-event-attendees-manager' ),
			'reordered'     => __( 'Order saved.', 'cosplay-event-attendees-manager' ),
			'values_saved'  => __( 'Event information saved.', 'cosplay-event-attendees-manager' ),
		);
		$errors = array(
			'invalid_field'  => CEAM_Faults::tag( 'CEAM-EVENT-039', __( 'Enter a label and choose a valid type and default access. Nothing was changed.', 'cosplay-event-attendees-manager' ) ),
			'field_missing'  => CEAM_Faults::tag( 'CEAM-EVENT-040', __( 'That information field no longer exists. Nothing was changed.', 'cosplay-event-attendees-manager' ) ),
			'type_locked'    => CEAM_Faults::tag( 'CEAM-EVENT-041', __( 'The field type cannot be changed while events already have values for it. Nothing was changed - clear those values first, or add a new field.', 'cosplay-event-attendees-manager' ) ),
			'delete_blocked' => CEAM_Faults::tag( 'CEAM-EVENT-042', __( 'The field was not deleted and nothing was changed. Only an inactive field can be deleted.', 'cosplay-event-attendees-manager' ) ),
			'reorder_stale'  => $this->stale_message(),
			'invalid_time'   => CEAM_Faults::tag( 'CEAM-EVENT-043', __( 'A time was not a real time. Nothing was changed - enter times as HH:MM, or leave them empty.', 'cosplay-event-attendees-manager' ) ),
			'frozen'         => CEAM_Archive::frozen_message(),
			'error'          => CEAM_Faults::tag( 'CEAM-EVENT-045', __( 'The change could not be saved. Nothing was changed - please check the error log and try again.', 'cosplay-event-attendees-manager' ) ),
		);
		if ( isset( $success[ $key ] ) ) {
			return '<div class="notice notice-success is-dismissible"><p>' . esc_html( $success[ $key ] ) . '</p></div>';
		}
		if ( isset( $errors[ $key ] ) ) {
			return '<div class="notice notice-error is-dismissible"><p>' . esc_html( $errors[ $key ] ) . '</p></div>';
		}
		return '';
	}

	/**
	 * An access level dropdown.
	 *
	 * @param string $name     Field name.
	 * @param string $id       Element ID.
	 * @param string $selected Selected access key.
	 * @return string HTML.
	 */
	private function access_select( $name, $id, $selected ) {
		// An unknown stored level starts at members, never at
		// the first option in the list, which is public.
		$selected = isset( $this->access_levels()[ $selected ] ) ? $selected : 'members';
		$html = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
		foreach ( $this->access_levels() as $level => $label ) {
			$html .= '<option value="' . esc_attr( $level ) . '" ' . selected( $selected, $level, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * The Event information screen: the shared field
	 * definitions first, then one event's values.
	 *
	 * Plain WordPress admin throughout. The definition form,
	 * the reorder controls, each delete and the values form
	 * are all separate forms, never nested.
	 *
	 * @return void
	 */
	public function page() {
		$this->access();
		CEAM_Reorder::enqueue();
		global $wpdb;
		$t = CEAM_Database::get_table_names();

		$events = $wpdb->get_results( "SELECT id, title FROM {$t['events']} ORDER BY start_date DESC, id DESC" );
		// The event being worked on, normalised: an unknown or
		// missing event in the address falls back to the first
		// event in the picker rather than showing values for an
		// event that is not there.
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing which event to display.
		$known = array();
		foreach ( (array) $events as $listed ) {
			$known[] = (int) $listed->id;
		}
		if ( ! in_array( $event_id, $known, true ) ) {
			$event_id = $known ? $known[0] : 0;
		}

		$fields = $wpdb->get_results( "SELECT f.*, (SELECT COUNT(*) FROM {$t['event_info_values']} v WHERE v.field_id = f.id) AS value_count FROM {$t['event_info_fields']} f ORDER BY f.sort_order, f.id" );
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing which field to display.
		$edit = null;
		$field_ids = array();
		$positions = array();
		foreach ( (array) $fields as $index => $existing ) {
			$field_ids[] = (int) $existing->id;
			$positions[ (int) $existing->id ] = $index + 1;
			if ( $edit_id && (int) $existing->id === $edit_id ) {
				$edit = $existing;
			}
		}
		$form_position = $edit ? $positions[ (int) $edit->id ] : count( $fields ) + 1;
		$form_max = $edit ? max( 1, count( $fields ) ) : count( $fields ) + 1;
		$context = array(
			'event_id'    => $event_id,
			'fingerprint' => CEAM_Reorder::fingerprint( $field_ids ),
		);
		$types = $this->types();
		$levels = $this->access_levels();

		echo '<div class="wrap"><h1>' . esc_html__( 'Event information', 'cosplay-event-attendees-manager' ) . '</h1>';
		echo $this->notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped, whitelisted parts.
		echo '<p>' . esc_html__( 'Define the information fields once - for example Access From, Parade Start, Parking or Changing Area - then fill them in for each event below. No fields are created for you, and an event with nothing filled in shows no Event information section. Each value can be public, members only, or only for members registered for that event.', 'cosplay-event-attendees-manager' ) . '</p>';

		// -----------------------------------------------------
		// The shared field definitions.
		// -----------------------------------------------------
		echo '<h2>' . esc_html__( 'Information fields', 'cosplay-event-attendees-manager' ) . '</h2>';
		echo '<h3>' . ( $edit ? esc_html__( 'Edit field', 'cosplay-event-attendees-manager' ) : esc_html__( 'Add a field', 'cosplay-event-attendees-manager' ) ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="ceam_save_event_info_field">';
		echo '<input type="hidden" name="field_id" value="' . absint( $edit ? $edit->id : 0 ) . '">';
		echo '<input type="hidden" name="event_id" value="' . absint( $event_id ) . '">';
		wp_nonce_field( 'ceam_save_event_info_field', 'ceam_info_field_nonce' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="ceam-info-label">' . esc_html__( 'Label', 'cosplay-event-attendees-manager' ) . '</label></th>';
		echo '<td><input class="regular-text" required maxlength="200" id="ceam-info-label" name="label" value="' . esc_attr( $edit ? $edit->label : '' ) . '">';
		echo '<p class="description">' . esc_html__( 'Shown exactly as typed, for example Access From.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="ceam-info-type">' . esc_html__( 'Type', 'cosplay-event-attendees-manager' ) . '</label></th><td>';
		echo '<select id="ceam-info-type" name="field_type">';
		foreach ( $types as $type => $label ) {
			echo '<option value="' . esc_attr( $type ) . '" ' . selected( $edit ? $edit->field_type : 'text', $type, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		if ( $edit && ! empty( $edit->value_count ) ) {
			echo '<p class="description">' . esc_html( CEAM_Faults::tag( 'CEAM-EVENT-041', sprintf( __( 'Events already have %d value(s) for this field, so its type cannot be changed.', 'cosplay-event-attendees-manager' ), (int) $edit->value_count ) ) ) . '</p>';
		}
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="ceam-info-default-access">' . esc_html__( 'Default access', 'cosplay-event-attendees-manager' ) . '</label></th><td>';
		echo $this->access_select( 'default_access', 'ceam-info-default-access', $edit ? $edit->default_access : 'members' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts.
		echo '<p class="description">' . esc_html__( 'What a new value starts as. The access can still be changed event by event below.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Active', 'cosplay-event-attendees-manager' ) . '</th>';
		echo '<td><label><input type="checkbox" name="is_active" value="1" ' . checked( $edit ? $edit->is_active : 1, 1, false ) . '> ' . esc_html__( 'Use this field on events', 'cosplay-event-attendees-manager' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Unticked, the field and its values are kept but shown nowhere, and the field can then be deleted.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="ceam-info-position">' . esc_html__( 'Position', 'cosplay-event-attendees-manager' ) . '</label></th>';
		echo '<td><input type="number" id="ceam-info-position" name="position" min="1" max="' . esc_attr( $form_max ) . '" step="1" value="' . esc_attr( $form_position ) . '">';
		echo '<p class="description">' . esc_html__( 'The actual place of this field in the list, including inactive fields. Fields between the old and new places shift to make room.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
		echo '</table>';
		submit_button( $edit ? __( 'Update field', 'cosplay-event-attendees-manager' ) : __( 'Add field', 'cosplay-event-attendees-manager' ) );
		if ( $edit ) {
			echo ' <a class="button" href="' . esc_url( add_query_arg( array( 'page' => 'ceam-event-info', 'event_id' => $event_id ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Cancel', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		echo '</form>';

		echo '<h3>' . esc_html__( 'Existing fields', 'cosplay-event-attendees-manager' ) . '</h3>';
		if ( $fields ) {
			echo CEAM_Reorder::status( 'ceam-event-info-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared helper escapes its own output.
		}
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Label', 'cosplay-event-attendees-manager' ), __( 'Type', 'cosplay-event-attendees-manager' ), __( 'Default access', 'cosplay-event-attendees-manager' ), __( 'Position', 'cosplay-event-attendees-manager' ), __( 'Status', 'cosplay-event-attendees-manager' ), __( 'Values', 'cosplay-event-attendees-manager' ), __( 'Actions', 'cosplay-event-attendees-manager' ) ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead>';
		if ( $fields ) {
			echo '<tbody class="ceam-reorder-list"' . CEAM_Reorder::list_attributes( 'ceam_reorder_event_info_fields', self::REORDER_NONCE, $context, 'ceam-event-info-reorder-status' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared helper returns escaped attributes.
		} else {
			echo '<tbody>';
		}
		foreach ( (array) $fields as $field ) {
			$controls = CEAM_Reorder::controls(
				array(
					'post_action'  => 'ceam_move_event_info_field',
					'nonce_action' => self::REORDER_NONCE,
					'item'         => (int) $field->id,
					'position'     => $positions[ (int) $field->id ],
					'count'        => count( $fields ),
					'label'        => $field->label,
					'context'      => $context,
					'enabled'      => true,
				)
			);
			// Delete exists only for an inactive field: making
			// it inactive first is the deliberate first step, and
			// the server rechecks it under lock either way.
			$delete_form = '';
			if ( ! $field->is_active ) {
				$delete_form  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:6px">';
				$delete_form .= '<input type="hidden" name="action" value="ceam_delete_event_info_field">';
				$delete_form .= '<input type="hidden" name="field_id" value="' . absint( $field->id ) . '">';
				$delete_form .= '<input type="hidden" name="event_id" value="' . absint( $event_id ) . '">';
				$delete_form .= wp_nonce_field( 'ceam_delete_event_info_field_' . absint( $field->id ), '_wpnonce', true, false );
				$delete_form .= '<button type="submit" class="button button-small ceam-confirm-submit" data-ceam-confirm-label="' . esc_attr__( 'Click again to delete field and its values', 'cosplay-event-attendees-manager' ) . '">' . esc_html__( 'Delete field', 'cosplay-event-attendees-manager' ) . '</button>';
				$delete_form .= '<p class="description">' . esc_html( sprintf( __( 'Permanently removes this inactive field and its %d event value(s).', 'cosplay-event-attendees-manager' ), (int) $field->value_count ) ) . '</p></form>';
			}
			echo '<tr class="ceam-reorder-item" data-ceam-reorder-id="' . esc_attr( (int) $field->id ) . '">';
			echo '<td><strong>' . esc_html( $field->label ) . '</strong></td>';
			echo '<td>' . esc_html( isset( $types[ $field->field_type ] ) ? $types[ $field->field_type ] : $field->field_type ) . '</td>';
			echo '<td>' . esc_html( isset( $levels[ $field->default_access ] ) ? $levels[ $field->default_access ] : $field->default_access ) . '</td>';
			echo '<td>' . $controls . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $controls comes from the shared helper.
			echo '<td>' . ( $field->is_active ? esc_html__( 'Active', 'cosplay-event-attendees-manager' ) : esc_html__( 'Inactive', 'cosplay-event-attendees-manager' ) ) . '</td>';
			echo '<td>' . absint( $field->value_count ) . '</td>';
			echo '<td><a href="' . esc_url( add_query_arg( array( 'page' => 'ceam-event-info', 'event_id' => $event_id, 'edit' => (int) $field->id ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Edit', 'cosplay-event-attendees-manager' ) . '</a>' . $delete_form . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $delete_form is built above from escaped parts.
		}
		if ( ! $fields ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No information fields have been created yet.', 'cosplay-event-attendees-manager' ) . '</td></tr>';
		}
		echo '</tbody></table>';

		// -----------------------------------------------------
		// One event's values.
		// -----------------------------------------------------
		echo '<hr><h2>' . esc_html__( 'Information for an event', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( ! $events ) {
			echo '<p>' . esc_html__( 'Create an event before filling in its information.', 'cosplay-event-attendees-manager' ) . '</p>';
		} else {
			echo '<form method="get"><input type="hidden" name="page" value="ceam-event-info"><label>' . esc_html__( 'Event', 'cosplay-event-attendees-manager' ) . ' <select name="event_id" onchange="this.form.submit()">';
			foreach ( $events as $listed ) {
				echo '<option value="' . absint( $listed->id ) . '" ' . selected( $event_id, (int) $listed->id, false ) . '>' . esc_html( $listed->title ) . '</option>';
			}
			echo '</select></label></form>';

			$active = array();
			foreach ( (array) $fields as $field ) {
				if ( $field->is_active ) {
					$active[] = $field;
				}
			}
			if ( ! $active ) {
				echo '<p>' . esc_html__( 'There are no active information fields yet. Add one above, then fill it in here.', 'cosplay-event-attendees-manager' ) . '</p>';
			} else {
				if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
					echo '<div class="notice notice-warning inline"><p>' . esc_html( CEAM_Archive::frozen_message() ) . '</p></div>';
				}
				$values = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['event_info_values']} WHERE event_id = %d", $event_id ) ) as $row ) {
					$values[ (int) $row->field_id ] = $row;
				}
				echo '<p>' . esc_html__( 'Leave a field empty and it is hidden for this event. Who can see each value is chosen here, for this event only.', 'cosplay-event-attendees-manager' ) . '</p>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="ceam_save_event_info_values">';
				echo '<input type="hidden" name="event_id" value="' . absint( $event_id ) . '">';
				wp_nonce_field( 'ceam_save_event_info_values_' . $event_id, 'ceam_info_values_nonce' );
				echo '<table class="form-table" role="presentation">';
				foreach ( $active as $field ) {
					$field_id = (int) $field->id;
					$row = isset( $values[ $field_id ] ) ? $values[ $field_id ] : null;
					$value = $row ? (string) $row->field_value : '';
					$level = $row && isset( $levels[ $row->access_level ] ) ? $row->access_level : $field->default_access;
					$input_id = 'ceam-info-value-' . $field_id;
					echo '<tr><th scope="row"><label for="' . esc_attr( $input_id ) . '">' . esc_html( $field->label ) . '</label></th><td>';
					if ( 'textarea' === $field->field_type ) {
						echo '<textarea class="large-text" rows="4" id="' . esc_attr( $input_id ) . '" name="ceam_info_value[' . $field_id . ']">' . esc_textarea( $value ) . '</textarea>';
					} elseif ( 'time' === $field->field_type ) {
						echo '<input type="time" id="' . esc_attr( $input_id ) . '" name="ceam_info_value[' . $field_id . ']" value="' . esc_attr( $value ) . '">';
					} else {
						echo '<input type="text" class="regular-text" id="' . esc_attr( $input_id ) . '" name="ceam_info_value[' . $field_id . ']" value="' . esc_attr( $value ) . '">';
					}
					echo '<p><label for="ceam-info-access-' . $field_id . '">' . esc_html__( 'Who can see this', 'cosplay-event-attendees-manager' ) . '</label> ';
					echo $this->access_select( 'ceam_info_access[' . $field_id . ']', 'ceam-info-access-' . $field_id, $level ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts.
					echo '</p></td></tr>';
				}
				echo '</table>';
				submit_button( __( 'Save event information', 'cosplay-event-attendees-manager' ) );
				echo '</form>';
			}
		}
		echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data.
		echo '</div>';
	}

	/**
	 * Save one field definition.
	 *
	 * The form posts an actual Position, not a raw stored
	 * order, following the registration questions: inside one
	 * transaction the fields are locked, the field is inserted
	 * or moved in the ORDER BY sort_order, id list, and the
	 * whole list is renumbered 1..N. A field events already
	 * have values for keeps its type - retyping it would leave
	 * times that are not times and paragraphs in a time box -
	 * and that refusal changes nothing at all, not even the
	 * label posted with it.
	 *
	 * @return void
	 */
	public function save_field() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_save_event_info_field', 'ceam_info_field_nonce' );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$id = isset( $_POST['field_id'] ) ? absint( $_POST['field_id'] ) : 0;
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$label = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		$type = isset( $_POST['field_type'] ) ? sanitize_key( wp_unslash( $_POST['field_type'] ) ) : '';
		$default_access = isset( $_POST['default_access'] ) ? sanitize_key( wp_unslash( $_POST['default_access'] ) ) : '';
		if ( '' === $label || ! isset( $this->types()[ $type ] ) || ! isset( $this->access_levels()[ $default_access ] ) ) {
			$args = array( 'event_id' => $event_id, 'ceam_info_message' => 'invalid_field' );
			if ( $id ) {
				$args['edit'] = $id;
			}
			$this->redirect_to_page( $args );
		}
		$position = isset( $_POST['position'] ) ? sanitize_text_field( wp_unslash( $_POST['position'] ) ) : null;
		$data = array(
			'label'          => $label,
			'field_type'     => $type,
			'default_access' => $default_access,
			'is_active'      => isset( $_POST['is_active'] ) ? 1 : 0,
			'updated_at'     => current_time( 'mysql' ),
		);
		$wpdb->query( 'START TRANSACTION' );
		$current = $this->ordered_field_ids( true );
		if ( $id ) {
			if ( ! in_array( $id, $current, true ) ) {
				$wpdb->query( 'ROLLBACK' );
				$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'field_missing' ) );
			}
			$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, field_type FROM {$t['event_info_fields']} WHERE id = %d FOR UPDATE", $id ) );
			$held = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['event_info_values']} WHERE field_id = %d FOR UPDATE", $id ) );
			if ( $existing && $existing->field_type !== $type && $held ) {
				$wpdb->query( 'ROLLBACK' );
				$this->redirect_to_page( array( 'event_id' => $event_id, 'edit' => $id, 'ceam_info_message' => 'type_locked' ) );
			}
			$saved = false !== $wpdb->update( $t['event_info_fields'], $data, array( 'id' => $id ), array( '%s', '%s', '%s', '%d', '%s' ), array( '%d' ) );
			$ordered = CEAM_Reorder::move( $current, $id, $position );
		} else {
			// Temporary only: the renumbering below gives every
			// field its final value before the commit.
			$data['sort_order'] = count( $current ) + 1;
			$data['created_at'] = current_time( 'mysql' );
			$saved = false !== $wpdb->insert( $t['event_info_fields'], $data ) && $wpdb->insert_id;
			$ordered = $saved ? CEAM_Reorder::insert( $current, (int) $wpdb->insert_id, $position ) : null;
		}
		if ( ! $saved || null === $ordered || ! CEAM_Reorder::renumber_database( $t['event_info_fields'], $ordered ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'error' ) );
		}
		$wpdb->query( 'COMMIT' );
		$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'field_saved' ) );
	}

	/**
	 * Delete one inactive field and every event's value for it.
	 *
	 * Administrator-only, nonce-checked and confirmed in two
	 * steps on the page, where the confirmation says how many
	 * event values go with it. One transaction: the fields are
	 * locked and the field rechecked, so a stale page cannot
	 * delete a field that has since been made active again,
	 * then the values go first, the field second, and the
	 * remaining fields are renumbered 1..N in their existing
	 * order before the commit.
	 *
	 * @return void
	 */
	public function delete_field() {
		$this->access();
		$field_id = isset( $_POST['field_id'] ) ? absint( $_POST['field_id'] ) : 0;
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_delete_event_info_field_' . $field_id );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$wpdb->query( 'START TRANSACTION' );
		$current = $this->ordered_field_ids( true );
		$field = $field_id ? $wpdb->get_row( $wpdb->prepare( "SELECT id, is_active FROM {$t['event_info_fields']} WHERE id = %d FOR UPDATE", $field_id ) ) : null;
		if ( ! $field || $field->is_active || ! in_array( $field_id, $current, true ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'delete_blocked' ) );
		}
		$wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['event_info_values']} WHERE field_id = %d FOR UPDATE", $field_id ) );
		$ok = false !== $wpdb->delete( $t['event_info_values'], array( 'field_id' => $field_id ), array( '%d' ) );
		$deleted = $ok ? $wpdb->delete( $t['event_info_fields'], array( 'id' => $field_id, 'is_active' => 0 ), array( '%d', '%d' ) ) : false;
		$remaining = array_values( array_diff( $current, array( $field_id ) ) );
		if ( ! $ok || 1 !== $deleted || ! CEAM_Reorder::renumber_database( $t['event_info_fields'], $remaining ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'error' ) );
		}
		$wpdb->query( 'COMMIT' );
		$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'field_deleted' ) );
	}

	/**
	 * Save a dragged field order.
	 *
	 * The posted order must be exactly the current fields,
	 * inactive included, and the fingerprint must still match
	 * the list the page was loaded with. Anything else is
	 * refused plainly rather than guessed at.
	 *
	 * @return void
	 */
	public function reorder_ajax() {
		CEAM_Reorder::ajax_access( self::REORDER_NONCE );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$context = CEAM_Reorder::context();
		$wpdb->query( 'START TRANSACTION' );
		$current = $this->ordered_field_ids( true );
		$ordered = $this->fingerprint_matches( $context, $current ) ? CEAM_Reorder::valid_order( CEAM_Reorder::posted_order(), $current ) : null;
		if ( null === $ordered ) {
			$wpdb->query( 'ROLLBACK' );
			CEAM_Reorder::ajax_error( $this->stale_message(), 409 );
		}
		if ( ! CEAM_Reorder::renumber_database( $t['event_info_fields'], $ordered ) ) {
			$wpdb->query( 'ROLLBACK' );
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-GEN-007', __( 'The order could not be saved.', 'cosplay-event-attendees-manager' ) ), 500 );
		}
		$wpdb->query( 'COMMIT' );
		CEAM_Reorder::ajax_success( CEAM_Reorder::fingerprint( array_map( 'intval', $ordered ) ) );
	}

	/**
	 * Move one field to a posted actual position.
	 *
	 * The no-JavaScript, keyboard and phone route, with the
	 * same gates as the drag save.
	 *
	 * @return void
	 */
	public function move_field() {
		$this->access();
		CEAM_Faults::check_admin_referer( self::REORDER_NONCE );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$context = CEAM_Reorder::context();
		$event_id = isset( $context['event_id'] ) ? absint( $context['event_id'] ) : 0;
		$wpdb->query( 'START TRANSACTION' );
		$current = $this->ordered_field_ids( true );
		$ordered = $this->fingerprint_matches( $context, $current ) ? CEAM_Reorder::move( $current, CEAM_Reorder::posted_item(), CEAM_Reorder::posted_position() ) : null;
		if ( null === $ordered ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'reorder_stale' ) );
		}
		if ( ! CEAM_Reorder::renumber_database( $t['event_info_fields'], $ordered ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'error' ) );
		}
		$wpdb->query( 'COMMIT' );
		$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'reordered' ) );
	}

	/**
	 * Save one event's information values.
	 *
	 * The active definitions are read from the database and
	 * worked through in their order - never the posted keys -
	 * so a field that is not active, or not a field at all,
	 * cannot be written by posting it. An inactive field's
	 * stored value is therefore left exactly as it is. A field
	 * the form did not carry at all (one added since the page
	 * was loaded, say) is also left alone, rather than read as
	 * blank and cleared. Everything is validated before
	 * anything is written, and the whole save is one
	 * transaction with the event row locked first: a frozen
	 * archived event refuses it, a blank value deletes its
	 * row, and a filled one is inserted or updated in place.
	 *
	 * @return void
	 */
	public function save_values() {
		$this->access();
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_save_event_info_values_' . $event_id, 'ceam_info_values_nonce' );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$posted_values = isset( $_POST['ceam_info_value'] ) && is_array( $_POST['ceam_info_value'] ) ? wp_unslash( $_POST['ceam_info_value'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised by its field type below.
		$posted_access = isset( $_POST['ceam_info_access'] ) && is_array( $_POST['ceam_info_access'] ) ? wp_unslash( $_POST['ceam_info_access'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each level is whitelist-checked below.
		$levels = $this->access_levels();

		$wpdb->query( 'START TRANSACTION' );
		$event = $event_id ? $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$t['events']} WHERE id = %d FOR UPDATE", $event_id ) ) : null;
		if ( ! $event ) {
			$wpdb->query( 'ROLLBACK' );
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'frozen' ) );
		}
		$fields = $wpdb->get_results( "SELECT * FROM {$t['event_info_fields']} WHERE is_active = 1 ORDER BY sort_order, id FOR UPDATE" );
		$existing = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['event_info_values']} WHERE event_id = %d FOR UPDATE", $event_id ) ) as $row ) {
			$existing[ (int) $row->field_id ] = $row;
		}

		// Validate the whole form first, so one bad time never
		// leaves the other fields half saved.
		$writes = array();
		foreach ( (array) $fields as $field ) {
			$field_id = (int) $field->id;
			if ( ! isset( $posted_values[ $field_id ] ) || ! is_scalar( $posted_values[ $field_id ] ) ) {
				continue;
			}
			$raw = (string) $posted_values[ $field_id ];
			if ( 'textarea' === $field->field_type ) {
				$value = trim( sanitize_textarea_field( $raw ) );
			} else {
				$value = trim( sanitize_text_field( $raw ) );
			}
			if ( 'time' === $field->field_type && '' !== $value && ! preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $value ) ) {
				$wpdb->query( 'ROLLBACK' );
				$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'invalid_time' ) );
			}
			$level = isset( $posted_access[ $field_id ] ) && is_scalar( $posted_access[ $field_id ] ) ? sanitize_key( (string) $posted_access[ $field_id ] ) : '';
			if ( ! isset( $levels[ $level ] ) ) {
				$level = isset( $levels[ $field->default_access ] ) ? $field->default_access : 'members';
			}
			$writes[] = array( $field_id, $value, $level );
		}

		$now = current_time( 'mysql' );
		$ok = true;
		foreach ( $writes as $write ) {
			list( $field_id, $value, $level ) = $write;
			if ( '' === $value ) {
				$ok = false !== $wpdb->delete( $t['event_info_values'], array( 'event_id' => $event_id, 'field_id' => $field_id ), array( '%d', '%d' ) ) && $ok;
			} elseif ( isset( $existing[ $field_id ] ) ) {
				$ok = false !== $wpdb->update(
					$t['event_info_values'],
					array( 'field_value' => $value, 'access_level' => $level, 'updated_at' => $now ),
					array( 'id' => (int) $existing[ $field_id ]->id, 'event_id' => $event_id, 'field_id' => $field_id )
				) && $ok;
			} else {
				$ok = false !== $wpdb->insert(
					$t['event_info_values'],
					array(
						'event_id'     => $event_id,
						'field_id'     => $field_id,
						'field_value'  => $value,
						'access_level' => $level,
						'created_at'   => $now,
						'updated_at'   => $now,
					)
				) && $ok;
			}
		}
		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'error' ) );
		}
		$wpdb->query( 'COMMIT' );
		$this->redirect_to_page( array( 'event_id' => $event_id, 'ceam_info_message' => 'values_saved' ) );
	}

	/**
	 * The Event information section for one event, for whoever
	 * is looking at the page.
	 *
	 * Server-side, row by row: an administrator sees every
	 * filled active field; a public value is for anyone; a
	 * members value needs a member (CEAM_Public::user_can_register(),
	 * the same test as the rest of the members area); a
	 * registered value needs that member to be registered for
	 * this event as well. Anything else - blank, inactive, or
	 * an access level this version does not know - is not
	 * printed at all, so a restricted value never reaches a
	 * viewer who may not see it, in the page source or
	 * anywhere else.
	 *
	 * @param object $event Event row (its ID is what is used).
	 * @return string HTML, or empty when there is nothing this
	 *                viewer may see.
	 */
	public static function render_for_event( $event ) {
		$event_id = $event && isset( $event->id ) ? (int) $event->id : 0;
		if ( ! $event_id || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '';
		}
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT f.label, f.field_type, v.field_value, v.access_level
				FROM {$t['event_info_fields']} f
				INNER JOIN {$t['event_info_values']} v ON v.field_id = f.id AND v.event_id = %d
				WHERE f.is_active = 1 AND v.field_value IS NOT NULL AND TRIM(v.field_value) != ''
				ORDER BY f.sort_order, f.id",
				$event_id
			)
		);
		if ( ! $rows ) {
			return '';
		}
		$is_admin = current_user_can( 'manage_options' );
		$user_id = get_current_user_id();
		$is_member = $user_id && CEAM_Public::user_can_register( $user_id );
		$is_registered = null;
		$items = '';
		foreach ( $rows as $row ) {
			$value = trim( (string) $row->field_value );
			if ( '' === $value ) {
				continue;
			}
			if ( ! $is_admin ) {
				if ( 'public' === $row->access_level ) {
					$allowed = true;
				} elseif ( 'members' === $row->access_level ) {
					$allowed = $is_member;
				} elseif ( 'registered' === $row->access_level ) {
					if ( null === $is_registered ) {
						$is_registered = $is_member && CEAM_Event_Files::user_is_registered( $event_id, $user_id );
					}
					$allowed = $is_registered;
				} else {
					$allowed = false;
				}
				if ( ! $allowed ) {
					continue;
				}
			}
			if ( 'textarea' === $row->field_type ) {
				$shown = wpautop( esc_html( $value ) );
			} else {
				// A time is stored, and shown, as HH:MM.
				$shown = esc_html( $value );
			}
			$type = in_array( $row->field_type, array( 'text', 'textarea', 'time' ), true ) ? $row->field_type : 'text';
			$items .= '<dt class="ceam-event-info-label">' . esc_html( $row->label ) . '</dt>';
			$items .= '<dd class="ceam-event-info-value ceam-event-info-value-' . esc_attr( $type ) . '">' . $shown . '</dd>';
		}
		if ( '' === $items ) {
			return '';
		}
		return '<section class="ceam-event-info"><h3 class="ceam-event-info-title">'
			. esc_html__( 'Event information', 'cosplay-event-attendees-manager' )
			. '</h3><dl class="ceam-event-info-list">' . $items . '</dl></section>';
	}

	/**
	 * Whether an event has any filled active value that is not
	 * public.
	 *
	 * For the public event page's "there is more for members"
	 * prompt: it says only that such a value exists, never
	 * what it is.
	 *
	 * @param int $event_id Event ID.
	 * @return bool
	 */
	public static function has_restricted_values( $event_id ) {
		$event_id = (int) $event_id;
		if ( ! $event_id || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return false;
		}
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT v.id FROM {$t['event_info_values']} v
				INNER JOIN {$t['event_info_fields']} f ON f.id = v.field_id
				WHERE v.event_id = %d AND f.is_active = 1 AND v.access_level != 'public'
				AND v.field_value IS NOT NULL AND TRIM(v.field_value) != ''
				LIMIT 1",
				$event_id
			)
		);
		return ! empty( $found );
	}
}
