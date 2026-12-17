<?php
/**
 * Event-specific registration question administration.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class CEAM_Event_Fields_Admin {

	/**
	 * Nonce action shared by the drag and position controls.
	 */
	const REORDER_NONCE = 'ceam_reorder_event_fields';

	public function init() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_ceam_save_event_field', array( $this, 'save' ) );
		add_action( 'admin_post_ceam_toggle_event_field', array( $this, 'toggle' ) );
		add_action( 'wp_ajax_ceam_reorder_event_fields', array( $this, 'reorder_ajax' ) );
		add_action( 'admin_post_ceam_move_event_field', array( $this, 'move_field' ) );
		add_action( 'admin_post_ceam_delete_event_field', array( $this, 'delete_field' ) );
	}
	public function menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Registration questions', 'cosplay-event-attendees-manager' ), __( 'Registration questions', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-event-fields', array( $this, 'page' ) );
	}
	private function access() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to manage event questions.', 'cosplay-event-attendees-manager' ) ) ) ); }
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) { wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The CEAM database is not ready.', 'cosplay-event-attendees-manager' ) ) ) ); }
	}

	/**
	 * Question IDs for one event in their actual current order.
	 *
	 * Inactive questions are included: they keep a position in
	 * the same list, so reactivating one never reshuffles the
	 * rest. ORDER BY sort_order, id makes gaps, duplicates and
	 * zeroes in the stored values resolve deterministically.
	 *
	 * @param int  $event_id   Event ID.
	 * @param bool $for_update Lock the rows inside a transaction.
	 * @return array Question IDs as integers.
	 */
	private function ordered_field_ids( $event_id, $for_update = false ) {
		global $wpdb;
		$t   = CEAM_Database::get_table_names();
		$sql = "SELECT id FROM {$t['event_fields']} WHERE event_id = %d ORDER BY sort_order, id" . ( $for_update ? ' FOR UPDATE' : '' );
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, $event_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the only variable part is the fixed FOR UPDATE suffix above.
	}

	/**
	 * Reorder context for one event: its scope plus a
	 * fingerprint of the current ordered question IDs.
	 *
	 * @param int   $event_id Event ID.
	 * @param array $ids      Current ordered question IDs.
	 * @return array
	 */
	private function reorder_context( $event_id, $ids ) {
		return array(
			'event_id'    => (int) $event_id,
			'fingerprint' => CEAM_Reorder::fingerprint( array_map( 'intval', $ids ) ),
		);
	}

	/**
	 * Whether a posted fingerprint still matches the current
	 * ordered question IDs.
	 *
	 * @param array $context Posted reorder context.
	 * @param array $ids     Current ordered question IDs.
	 * @return bool
	 */
	private function fingerprint_matches( $context, $ids ) {
		return isset( $context['fingerprint'] ) && hash_equals( CEAM_Reorder::fingerprint( array_map( 'intval', $ids ) ), (string) $context['fingerprint'] );
	}

	/**
	 * Lock one event row inside a transaction. The save and
	 * reorder writers lock the event first and its questions second, so
	 * two administrators saving at once queue up in the same
	 * order instead of interleaving.
	 *
	 * @param int $event_id Event ID.
	 * @return bool Whether the event exists.
	 */
	private function lock_event( $event_id ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['events']} WHERE id = %d FOR UPDATE", $event_id ) );
	}

	/**
	 * The plain refusal for a stale page or a mismatched list.
	 *
	 * @return string
	 */
	private function stale_message() {
		return CEAM_Faults::tag( 'CEAM-EVENT-038', __( 'The questions for this event have changed since this page was loaded, so the order was not saved. Reload the page and try again.', 'cosplay-event-attendees-manager' ) );
	}

	/**
	 * Redirect back to this screen for one event and stop.
	 *
	 * @param int   $event_id Event ID.
	 * @param array $args     Extra query arguments, such as a notice flag.
	 * @return void
	 */
	private function redirect_to_page( $event_id, $args = array() ) {
		$args = array_merge(
			array(
				'page'     => 'ceam-event-fields',
				'event_id' => (int) $event_id,
			),
			$args
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
	public function page() {
		$this->access(); CEAM_Reorder::enqueue(); global $wpdb; $t=CEAM_Database::get_table_names();
		$events=$wpdb->get_results("SELECT id,title FROM {$t['events']} ORDER BY start_date DESC,id DESC");
		$event_id=isset($_GET['event_id'])?absint($_GET['event_id']):(!empty($events)?(int)$events[0]->id:0);
		$edit_id=isset($_GET['edit'])?absint($_GET['edit']):0;
		$edit=$edit_id?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['event_fields']} WHERE id=%d AND event_id=%d",$edit_id,$event_id)):null;
		$fields=$event_id?$wpdb->get_results($wpdb->prepare("SELECT f.*, (SELECT COUNT(*) FROM {$t['field_responses']} r WHERE r.event_field_id = f.id) AS response_count FROM {$t['event_fields']} f WHERE f.event_id=%d ORDER BY f.sort_order,f.id",$event_id)):array();
		// 0.48.0: positions are the actual 1..N places in the
		// ORDER BY sort_order, id list above, never the raw stored
		// values, which may have gaps, duplicates or zeroes. A new
		// question defaults to the end, N+1. Saving renumbers the
		// stored values to match, so the old Item 18 default and
		// zero-renumbering workarounds are no longer needed.
		$field_ids = array();
		$positions = array();
		foreach ( $fields as $index => $existing_field ) {
			$field_ids[]                        = (int) $existing_field->id;
			$positions[ (int) $existing_field->id ] = $index + 1;
		}
		$form_position  = $edit && isset( $positions[ (int) $edit->id ] ) ? $positions[ (int) $edit->id ] : count( $fields ) + 1;
		$form_max       = $edit ? max( 1, count( $fields ) ) : count( $fields ) + 1;
		$frozen         = $event_id ? CEAM_Archive::event_is_frozen( $event_id ) : false;
		// 0.48.1: question deletion is refused for an archived
		// event whether or not the freeze setting is on, so the
		// page needs the status itself, not only the freeze test.
		$event_status   = $event_id ? $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$t['events']} WHERE id = %d", $event_id ) ) : '';
		$reorder_context = $this->reorder_context( $event_id, $field_ids );
		echo '<div class="wrap"><h1>'.esc_html__('Event registration questions','cosplay-event-attendees-manager').'</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only notice flag after a nonce-checked save.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Question saved.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['reordered'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only notice flag after a nonce-checked move.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Order saved.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['reorder_stale'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only notice flag after a refused move.
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $this->stale_message() ) . '</p></div>';
		}
		if ( isset( $_GET['reorder_frozen'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only notice flag after a refused move.
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( CEAM_Archive::frozen_message() ) . '</p></div>';
		}
		if ( isset( $_GET['question_deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only notice flag after a nonce-checked delete.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Inactive question and its responses deleted. The remaining questions were renumbered.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['question_delete_blocked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display-only notice flag after a refused delete.
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-EVENT-036', __( 'The question was not deleted and nothing was changed. Only an inactive question on an event that is not archived or frozen can be deleted.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		if(!$events){echo '<p>'.esc_html__('Create an event before adding registration questions.','cosplay-event-attendees-manager').'</p></div>';return;}
		echo '<form method="get"><input type="hidden" name="page" value="ceam-event-fields"><label>'.esc_html__('Event','cosplay-event-attendees-manager').' <select name="event_id" onchange="this.form.submit()">';
		foreach($events as $event){echo '<option value="'.absint($event->id).'" '.selected($event_id,$event->id,false).'>'.esc_html($event->title).'</option>';}
		echo '</select></label></form>';
		echo '<h2>'.($edit?esc_html__('Edit question','cosplay-event-attendees-manager'):esc_html__('Add question','cosplay-event-attendees-manager')).'</h2>';
		echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_save_event_field"><input type="hidden" name="event_id" value="'.absint($event_id).'"><input type="hidden" name="field_id" value="'.absint($edit?$edit->id:0).'">';
		wp_nonce_field('ceam_save_event_field_'.$event_id,'ceam_field_nonce');
		echo '<table class="form-table"><tr><th><label for="ceam-field-label">'.esc_html__('Question','cosplay-event-attendees-manager').'</label></th><td><input class="regular-text" required maxlength="200" id="ceam-field-label" name="field_label" value="'.esc_attr($edit?$edit->field_label:'').'"></td></tr>';
		echo '<tr><th><label for="ceam-field-type">'.esc_html__('Answer type','cosplay-event-attendees-manager').'</label></th><td><select id="ceam-field-type" name="field_type">';
		$types=array('text'=>__('Short text','cosplay-event-attendees-manager'),'textarea'=>__('Long text','cosplay-event-attendees-manager'),'yesno'=>__('Yes / no','cosplay-event-attendees-manager'),'checkbox'=>__('Checkbox','cosplay-event-attendees-manager'),'select'=>__('Dropdown','cosplay-event-attendees-manager'));
		foreach($types as $type=>$label){echo '<option value="'.esc_attr($type).'" '.selected($edit?$edit->field_type:'text',$type,false).'>'.esc_html($label).'</option>';}
		echo '</select></td></tr><tr><th><label for="ceam-field-options">'.esc_html__('Dropdown options','cosplay-event-attendees-manager').'</label></th><td><textarea class="large-text" rows="4" id="ceam-field-options" name="field_options">'.esc_textarea($edit?$edit->field_options:'').'</textarea><p class="description">'.esc_html__('Enter one option per line. Used only for dropdown questions.','cosplay-event-attendees-manager').'</p></td></tr>';
		echo '<tr><th>'.esc_html__('Required','cosplay-event-attendees-manager').'</th><td><label><input type="checkbox" name="is_required" value="1" '.checked($edit?$edit->is_required:0,1,false).'> '.esc_html__('Member must answer this question','cosplay-event-attendees-manager').'</label></td></tr><tr><th>'.esc_html__('Active','cosplay-event-attendees-manager').'</th><td><label><input type="checkbox" name="is_active" value="1" '.checked($edit?$edit->is_active:1,1,false).'> '.esc_html__('Show this question on the registration form','cosplay-event-attendees-manager').'</label></td></tr><tr><th><label for="ceam-field-position">'.esc_html__('Position','cosplay-event-attendees-manager').'</label></th><td><input type="number" id="ceam-field-position" name="position" min="1" max="'.esc_attr($form_max).'" step="1" value="'.esc_attr($form_position).'"><p class="description">'.esc_html__('The actual place of this question in the list for this event, including inactive questions. Questions between the old and new places shift to make room.','cosplay-event-attendees-manager').'</p></td></tr></table>';
		submit_button($edit?__('Update question','cosplay-event-attendees-manager'):__('Add question','cosplay-event-attendees-manager'));
		if($edit){echo ' <a class="button" href="'.esc_url(admin_url('admin.php?page=ceam-event-fields&event_id='.$event_id)).'">'.esc_html__('Cancel','cosplay-event-attendees-manager').'</a>';}
		echo '</form><hr><h2>' . esc_html__( 'Existing questions', 'cosplay-event-attendees-manager' ) . '</h2>';
		// 0.48.0: the shared reorder list, scoped to the selected
		// event and including inactive questions. A frozen archived
		// event gets no list and no active controls, only the actual
		// numbers, and the server refuses a move either way.
		$reorderable = $fields && ! $frozen;
		if ( $reorderable ) {
			echo CEAM_Reorder::status( 'ceam-event-fields-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared helper escapes its own output.
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Question', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Type', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Required', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Position', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Status', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Actions', 'cosplay-event-attendees-manager' ) . '</th></tr></thead>';
		if ( $reorderable ) {
			echo '<tbody class="ceam-reorder-list"' . CEAM_Reorder::list_attributes( 'ceam_reorder_event_fields', self::REORDER_NONCE, $reorder_context, 'ceam-event-fields-reorder-status' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared helper returns escaped attributes.
		} else {
			echo '<tbody>';
		}
		foreach ( $fields as $field ) {
			$toggle   = wp_nonce_url( admin_url( 'admin-post.php?action=ceam_toggle_event_field&field_id=' . $field->id . '&event_id=' . $event_id ), 'ceam_toggle_event_field_' . $field->id );
			$controls = CEAM_Reorder::controls(
				array(
					'post_action'  => 'ceam_move_event_field',
					'nonce_action' => self::REORDER_NONCE,
					'item'         => (int) $field->id,
					'position'     => $positions[ (int) $field->id ],
					'count'        => count( $fields ),
					'label'        => $field->field_label,
					'context'      => $reorder_context,
					'enabled'      => ! $frozen,
				)
			);
			// 0.48.1: Delete exists only for an inactive question
			// on an event that is neither archived nor frozen. An
			// active question must be deactivated first, which is
			// the deliberate first step, and the server rechecks
			// everything under lock either way.
			$delete_form = '';
			if ( ! $field->is_active && ! $frozen && 'archived' !== $event_status ) {
				$delete_form  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:6px">';
				$delete_form .= '<input type="hidden" name="action" value="ceam_delete_event_field">';
				$delete_form .= '<input type="hidden" name="event_id" value="' . absint( $event_id ) . '">';
				$delete_form .= '<input type="hidden" name="field_id" value="' . absint( $field->id ) . '">';
				$delete_form .= wp_nonce_field( 'ceam_delete_event_field_' . absint( $field->id ), '_wpnonce', true, false );
				$delete_form .= '<button type="submit" class="button button-small ceam-confirm-submit" data-ceam-confirm-label="' . esc_attr__( 'Click again to delete question and responses', 'cosplay-event-attendees-manager' ) . '">' . esc_html__( 'Delete question', 'cosplay-event-attendees-manager' ) . '</button>';
				$delete_form .= '<p class="description">' . esc_html( sprintf( __( 'Permanently removes this inactive question and its %d response(s).', 'cosplay-event-attendees-manager' ), (int) $field->response_count ) ) . '</p></form>';
			}
			echo '<tr' . ( $reorderable ? ' class="ceam-reorder-item" data-ceam-reorder-id="' . esc_attr( (int) $field->id ) . '"' : '' ) . '><td>' . esc_html( $field->field_label ) . '</td><td>' . esc_html( $types[ $field->field_type ] ?? $field->field_type ) . '</td><td>' . ( $field->is_required ? esc_html__( 'Yes', 'cosplay-event-attendees-manager' ) : esc_html__( 'No', 'cosplay-event-attendees-manager' ) ) . '</td><td>' . $controls . '</td><td>' . ( $field->is_active ? esc_html__( 'Active', 'cosplay-event-attendees-manager' ) : esc_html__( 'Inactive', 'cosplay-event-attendees-manager' ) ) . '</td><td><a href="' . esc_url( admin_url( 'admin.php?page=ceam-event-fields&event_id=' . $event_id . '&edit=' . $field->id ) ) . '">' . esc_html__( 'Edit', 'cosplay-event-attendees-manager' ) . '</a> | <a href="' . esc_url( $toggle ) . '">' . ( $field->is_active ? esc_html__( 'Deactivate', 'cosplay-event-attendees-manager' ) : esc_html__( 'Activate', 'cosplay-event-attendees-manager' ) ) . '</a>' . $delete_form . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $controls comes from the shared helper and $delete_form is built above from escaped parts.
		}
		if ( ! $fields ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No questions have been created for this event.', 'cosplay-event-attendees-manager' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data.
		echo '</div>';
	}
	/**
	 * Save a dragged question order for one event (0.48.0).
	 *
	 * The posted order must be exactly the event's current
	 * questions, inactive included, and the fingerprint must
	 * still match the list the page was loaded with. Anything
	 * else is refused plainly rather than guessed at.
	 *
	 * @return void
	 */
	public function reorder_ajax() {
		CEAM_Reorder::ajax_access( self::REORDER_NONCE );
		global $wpdb;
		$t        = CEAM_Database::get_table_names();
		$context  = CEAM_Reorder::context();
		$event_id = isset( $context['event_id'] ) ? absint( $context['event_id'] ) : 0;
		$wpdb->query( 'START TRANSACTION' );
		if ( ! $event_id || ! $this->lock_event( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ), 404 );
		}
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			CEAM_Reorder::ajax_error( CEAM_Archive::frozen_message(), 403 );
		}
		$current = $this->ordered_field_ids( $event_id, true );
		$ordered = $this->fingerprint_matches( $context, $current ) ? CEAM_Reorder::valid_order( CEAM_Reorder::posted_order(), $current ) : null;
		if ( null === $ordered ) {
			$wpdb->query( 'ROLLBACK' );
			CEAM_Reorder::ajax_error( $this->stale_message(), 409 );
		}
		if ( ! CEAM_Reorder::renumber_database( $t['event_fields'], $ordered, array( 'event_id' => $event_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-GEN-007', __( 'The order could not be saved.', 'cosplay-event-attendees-manager' ) ), 500 );
		}
		$wpdb->query( 'COMMIT' );
		CEAM_Reorder::ajax_success( CEAM_Reorder::fingerprint( array_map( 'intval', $ordered ) ) );
	}

	/**
	 * Move one question to a posted actual position (0.48.0).
	 *
	 * The no-JavaScript, keyboard and phone route. Same gates
	 * as the drag save: the question must belong to the event
	 * in the context and the fingerprint must still match.
	 *
	 * @return void
	 */
	public function move_field() {
		$this->access();
		CEAM_Faults::check_admin_referer( self::REORDER_NONCE );
		global $wpdb;
		$t        = CEAM_Database::get_table_names();
		$context  = CEAM_Reorder::context();
		$event_id = isset( $context['event_id'] ) ? absint( $context['event_id'] ) : 0;
		$wpdb->query( 'START TRANSACTION' );
		if ( ! $event_id || ! $this->lock_event( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( $event_id, array( 'reorder_frozen' => 1 ) );
		}
		$current = $this->ordered_field_ids( $event_id, true );
		$ordered = $this->fingerprint_matches( $context, $current ) ? CEAM_Reorder::move( $current, CEAM_Reorder::posted_item(), CEAM_Reorder::posted_position() ) : null;
		if ( null === $ordered ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( $event_id, array( 'reorder_stale' => 1 ) );
		}
		if ( ! CEAM_Reorder::renumber_database( $t['event_fields'], $ordered, array( 'event_id' => $event_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-007', __( 'The order could not be saved.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$wpdb->query( 'COMMIT' );
		$this->redirect_to_page( $event_id, array( 'reordered' => 1 ) );
	}

	public function save() {
		$this->access(); $event_id=isset($_POST['event_id'])?absint($_POST['event_id']):0; CEAM_Faults::check_admin_referer('ceam_save_event_field_'.$event_id,'ceam_field_nonce');
		global $wpdb; $t=CEAM_Database::get_table_names();
		if(!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['events']} WHERE id=%d",$event_id))){wp_die(esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ) ));}
		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// registration questions cannot be changed.
		if(CEAM_Archive::event_is_frozen($event_id)){wp_die(esc_html(CEAM_Archive::frozen_message()));}
		$id=isset($_POST['field_id'])?absint($_POST['field_id']):0;
		$label=isset($_POST['field_label'])?sanitize_text_field(wp_unslash($_POST['field_label'])):'';
		$type=isset($_POST['field_type'])?sanitize_key(wp_unslash($_POST['field_type'])):'text';
		$valid=array('text','textarea','yesno','checkbox','select');
		if(''===$label||!in_array($type,$valid,true)){wp_die(esc_html( CEAM_Faults::tag( 'CEAM-EVENT-032', __( 'Enter a valid question and answer type.', 'cosplay-event-attendees-manager' ) ) ));}
		if($id&&!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['event_fields']} WHERE id=%d AND event_id=%d",$id,$event_id))){wp_die(esc_html( CEAM_Faults::tag( 'CEAM-EVENT-034', __( 'Question not found for this event.', 'cosplay-event-attendees-manager' ) ) ));}
		$options=isset($_POST['field_options'])?sanitize_textarea_field(wp_unslash($_POST['field_options'])):'';
		if('select'===$type&&!array_filter(array_map('trim',preg_split('/\\r?\\n/',$options)))){wp_die(esc_html( CEAM_Faults::tag( 'CEAM-EVENT-033', __( 'Add at least one dropdown option.', 'cosplay-event-attendees-manager' ) ) ));}
		// 0.48.0: the form posts an actual Position, not a raw
		// stored order. Inside one transaction the event and its
		// questions are locked, the question is inserted or moved
		// in the ORDER BY sort_order, id list, and the whole list
		// is renumbered 1..N. Gaps, duplicates and zeroes in the
		// old stored values therefore settle deterministically on
		// the first save, which replaces the Item 18 workarounds.
		// A missing or non-numeric position keeps an edited
		// question where it is and puts a new one at the end; a
		// number outside the list is clamped to it.
		$position = isset( $_POST['position'] ) ? sanitize_text_field( wp_unslash( $_POST['position'] ) ) : null;
		$data     = array( 'field_label' => $label, 'field_key' => 'question_' . $id, 'field_type' => $type, 'field_options' => $options, 'is_required' => isset( $_POST['is_required'] ) ? 1 : 0, 'is_active' => isset( $_POST['is_active'] ) ? 1 : 0, 'updated_at' => current_time( 'mysql' ) );
		$wpdb->query( 'START TRANSACTION' );
		if ( ! $this->lock_event( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$current = $this->ordered_field_ids( $event_id, true );
		if ( $id ) {
			if ( ! in_array( $id, $current, true ) ) {
				$wpdb->query( 'ROLLBACK' );
				wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-034', __( 'Question not found for this event.', 'cosplay-event-attendees-manager' ) ) ) );
			}
			$saved   = false !== $wpdb->update( $t['event_fields'], $data, array( 'id' => $id, 'event_id' => $event_id ) );
			$ordered = CEAM_Reorder::move( $current, $id, $position );
		} else {
			$data['event_id']   = $event_id;
			$data['field_key']  = 'question_' . wp_generate_uuid4();
			// Temporary only: the renumbering below gives every
			// question its final value before the commit.
			$data['sort_order'] = count( $current ) + 1;
			$data['created_at'] = current_time( 'mysql' );
			$saved              = false !== $wpdb->insert( $t['event_fields'], $data ) && $wpdb->insert_id;
			$ordered            = $saved ? CEAM_Reorder::insert( $current, (int) $wpdb->insert_id, $position ) : null;
		}
		if ( ! $saved || null === $ordered || ! CEAM_Reorder::renumber_database( $t['event_fields'], $ordered, array( 'event_id' => $event_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-035', __( 'The question could not be saved.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$wpdb->query( 'COMMIT' );
		$this->redirect_to_page( $event_id, array( 'saved' => 1 ) );
	}
	public function toggle() {
		$this->access();$id=isset($_GET['field_id'])?absint($_GET['field_id']):0;$event_id=isset($_GET['event_id'])?absint($_GET['event_id']):0;CEAM_Faults::check_admin_referer('ceam_toggle_event_field_'.$id);
		global $wpdb;$t=CEAM_Database::get_table_names();$row=$wpdb->get_row($wpdb->prepare("SELECT is_active FROM {$t['event_fields']} WHERE id=%d AND event_id=%d",$id,$event_id));
		// 0.26.0 (Stage 8, Q10): toggling a question is an edit,
		// so a frozen archived event refuses it too.
		if($row&&CEAM_Archive::event_is_frozen($event_id)){wp_die(esc_html(CEAM_Archive::frozen_message()));}
		if($row){$wpdb->update($t['event_fields'],array('is_active'=>$row->is_active?0:1,'updated_at'=>current_time('mysql')),array('id'=>$id));}
		wp_safe_redirect(admin_url('admin.php?page=ceam-event-fields&event_id='.$event_id));exit;
	}
	/**
	 * Delete one inactive registration question and its
	 * responses (0.48.1 cleanup tool).
	 *
	 * Deactivation stays the normal way to take a question off
	 * a form; this POST is only for clearing a question that is
	 * already inactive, such as a test question. It is
	 * administrator-only, nonce-checked and confirmed in two
	 * steps on the page. The locking follows the 0.48.0 reorder
	 * writers exactly: one transaction, the event row locked
	 * first and its questions second, so a delete can never
	 * interleave with a save or a reorder. The locked event
	 * status and question row are then rechecked, so a stale
	 * page cannot delete a question that has since been
	 * reactivated, or any question on an event that has since
	 * been archived. An archived event is refused whether or
	 * not the freeze setting is on, which covers the frozen
	 * case as well. Responses go first, then the question, and
	 * the remaining questions are renumbered 1..N in their
	 * existing order before the commit.
	 *
	 * @return void
	 */
	public function delete_field() {
		$this->access();
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$field_id = isset( $_POST['field_id'] ) ? absint( $_POST['field_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_delete_event_field_' . $field_id );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$wpdb->query( 'START TRANSACTION' );
		$event = $event_id ? $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$t['events']} WHERE id = %d FOR UPDATE", $event_id ) ) : null;
		if ( ! $event ) {
			$wpdb->query( 'ROLLBACK' );
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$current = $this->ordered_field_ids( $event_id, true );
		$field   = $field_id ? $wpdb->get_row( $wpdb->prepare( "SELECT id, is_active FROM {$t['event_fields']} WHERE id = %d AND event_id = %d FOR UPDATE", $field_id, $event_id ) ) : null;
		if ( 'archived' === $event->status || CEAM_Archive::event_is_frozen( $event_id ) || ! $field || $field->is_active || ! in_array( $field_id, $current, true ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect_to_page( $event_id, array( 'question_delete_blocked' => 1 ) );
		}
		$wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['field_responses']} WHERE event_field_id = %d FOR UPDATE", $field_id ) );
		$ok        = false !== $wpdb->delete( $t['field_responses'], array( 'event_field_id' => $field_id ), array( '%d' ) );
		$deleted   = $ok ? $wpdb->delete( $t['event_fields'], array( 'id' => $field_id, 'event_id' => $event_id, 'is_active' => 0 ), array( '%d', '%d', '%d' ) ) : false;
		$remaining = array_values( array_diff( $current, array( $field_id ) ) );
		if ( ! $ok || 1 !== $deleted || ! CEAM_Reorder::renumber_database( $t['event_fields'], $remaining, array( 'event_id' => $event_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-037', __( 'The question could not be deleted. Nothing was changed.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$wpdb->query( 'COMMIT' );
		$this->redirect_to_page( $event_id, array( 'question_deleted' => 1 ) );
	}

}
