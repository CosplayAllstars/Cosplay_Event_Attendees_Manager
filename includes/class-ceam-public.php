<?php
/**
 * Public-facing event registration component.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Public {

	/**
	 * Register public hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_shortcode( 'ceam_event_registration', array( $this, 'render_registration' ) );
		add_action( 'init', array( $this, 'handle_registration' ) );
		add_action( 'wp_ajax_ceam_submit_registration', array( $this, 'handle_registration_ajax' ) );
	}

	/**
	 * Render the member registration form.
	 *
	 * @return string
	 */
	public function render_registration() {
		wp_enqueue_style( 'ceam-public' );
		wp_enqueue_script( 'ceam-public' );
		wp_localize_script( 'ceam-public', 'ceamPublic', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ) );
		if ( ! is_user_logged_in() ) {
			return '<div class="ceam-registration">' . CEAM_Login_Box::render( __( 'Please log in to register for events.', 'cosplay-event-attendees-manager' ) ) . '</div>';
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-registration"><p>' . esc_html__( 'Event registration is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );
		$events = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$tables['events']}
				WHERE status = 'open'
				AND (registration_open IS NULL OR registration_open <= %s)
				AND (registration_close IS NULL OR registration_close >= %s)
				ORDER BY start_date ASC, id ASC",
				$now,
				$now
			)
		);

		$output  = '<div class="ceam-registration">' . $this->get_result_markup();

		$any_open = $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['events']} WHERE status = 'open'" );
		if ( empty( $events ) && ! $any_open ) {
			return $output . '<p>' . esc_html__( 'There are no events currently open for registration.', 'cosplay-event-attendees-manager' ) . '</div>';
		}
		$output .= '<p class="ceam-registration-guidance">' . esc_html__( 'Each event has its own form — save each event separately. Existing selections are pre-filled so you can amend them. Choose one character for each date; it applies to every activity selected on that date. You do not need to attend every event listed.', 'cosplay-event-attendees-manager' ) . '</p>';

		foreach ( $events as $event ) {
			$slots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$tables['slots']}
					WHERE event_id = %d AND status = 'active'
					ORDER BY slot_date ASC, sort_order ASC, id ASC",
					$event->id
				)
			);

			if ( empty( $slots ) ) {
				// Item 3 (live inspection): an event with no activities
				// used to vanish from this page without a word, while
				// the dashboard still called its registration open.
				// Show the event with the reason instead.
				$output .= '<fieldset class="ceam-event-section"><legend><strong>' . esc_html( $event->title ) . '</strong></legend><p>' . esc_html__( 'No activities have been published for this event yet, so registration is not available.', 'cosplay-event-attendees-manager' ) . '</p></fieldset>';
				continue;
			}

			$output .= '<form method="post" class="ceam-registration-form">';
			$output .= wp_nonce_field( 'ceam_member_registration', 'ceam_registration_nonce', true, false );
			$output .= '<input type="hidden" name="ceam_events[]" value="' . absint( $event->id ) . '">';

			$existing_registration_id = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d AND status = 'confirmed'",
				$event->id,
				get_current_user_id()
			) );
			$existing_slot_ids = array();
			$existing_characters = array();
			if ( $existing_registration_id ) {
				$existing_slot_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
					"SELECT slot_id FROM {$tables['registration_slots']} WHERE registration_id = %d AND status = 'attending'",
					$existing_registration_id
				) ) );
				$allocations = $wpdb->get_results( $wpdb->prepare(
					"SELECT allocation_date, character_id FROM {$tables['daily_allocations']} WHERE registration_id = %d AND status = 'active'",
					$existing_registration_id
				) );
				foreach ( $allocations as $allocation ) {
					$existing_characters[ $allocation->allocation_date ] = (int) $allocation->character_id;
				}
			}

			$by_date = array();
			foreach ( $slots as $slot ) {
				$by_date[ $slot->slot_date ][] = $slot;
			}

			$output .= '<fieldset class="ceam-event-section">';
			$output .= '<legend><strong>' . esc_html( $event->title ) . '</strong></legend>';

			$field_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_fields']} WHERE event_id = %d AND is_active = 1 ORDER BY sort_order,id", $event->id ) );
			$saved_responses = array();
			if ( $existing_registration_id ) { $saved = $wpdb->get_results( $wpdb->prepare( "SELECT event_field_id,response_value FROM {$tables['field_responses']} WHERE registration_id=%d", $existing_registration_id ) ); foreach ( $saved as $row ) { $saved_responses[(int)$row->event_field_id] = $row->response_value; } }
			if ( $event->description ) {
				$output .= '<div class="ceam-event-description">' . wp_kses_post( wpautop( $event->description ) ) . '</div>';
			}

			foreach ( $field_rows as $field ) {
				$fid=(int)$field->id; $name='ceam_field_responses['.absint($event->id).']['.$fid.']'; $value=$saved_responses[$fid]??'';
				$output .= '<p class="ceam-event-question"><label>'.esc_html($field->field_label).($field->is_required?' *':'');
				if ( in_array($field->field_type,array('textarea','long_text'),true) ) { $output .= '<textarea name="'.esc_attr($name).'"'.($field->is_required?' required':'').'>'.esc_textarea($value).'</textarea>'; }
				elseif ( in_array($field->field_type,array('yesno','yes_no'),true) ) { $output .= '<select name="'.esc_attr($name).'"'.($field->is_required?' required':'').'><option value="">'.esc_html__('Select an answer','cosplay-event-attendees-manager').'</option><option value="yes" '.selected($value,'yes',false).'>'.esc_html__('Yes','cosplay-event-attendees-manager').'</option><option value="no" '.selected($value,'no',false).'>'.esc_html__('No','cosplay-event-attendees-manager').'</option></select>'; }
				elseif ( 'checkbox' === $field->field_type ) { $output .= '<input type="checkbox" name="'.esc_attr($name).'" value="1" '.checked($value,'1',false).'>'; }
				elseif ( in_array($field->field_type,array('select','dropdown'),true) ) { $output .= '<select name="'.esc_attr($name).'"'.($field->is_required?' required':'').'><option value="">'.esc_html__('Select an option','cosplay-event-attendees-manager').'</option>'; foreach(preg_split('/\\r?\\n/',(string)$field->field_options) as $option){$option=trim($option);if($option!=='')$output.='<option value="'.esc_attr($option).'" '.selected($value,$option,false).'>'.esc_html($option).'</option>';} $output.='</select>'; }
				else { $output .= '<input type="text" name="'.esc_attr($name).'" value="'.esc_attr($value).'"'.($field->is_required?' required':'').'>'; }
				$output .= '</label></p>';
			}
			foreach ( $by_date as $date => $date_slots ) {
				$output .= '<fieldset class="ceam-day-section">';
				$output .= '<legend>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) ) ) . '</legend>';
				$output .= '<div class="ceam-slot-options">';
				foreach ( $date_slots as $slot ) {
					$label = $slot->slot_name;
					if ( $slot->activity ) {
						$label .= ' (' . $slot->activity . ')';
					}
					if ( $slot->start_time ) {
						$label .= ' ' . substr( $slot->start_time, 0, 5 );
						if ( $slot->end_time ) {
							$label .= ' to ' . substr( $slot->end_time, 0, 5 );
						}
					}
					$output .= '<label class="ceam-slot-option"><input type="checkbox" name="ceam_slots[' . absint( $event->id ) . '][]" value="' . absint( $slot->id ) . '" ' . checked( in_array( (int) $slot->id, $existing_slot_ids, true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
				}
				$output .= '</div>';

				$characters = $this->get_visible_characters_for_date( $date_slots );
				$output .= '<p class="ceam-character-choice"><label>' . esc_html__( 'Character for this date', 'cosplay-event-attendees-manager' );
				$output .= '<select name="ceam_characters[' . absint( $event->id ) . '][' . esc_attr( $date ) . ']">';
				$output .= '<option value="">' . esc_html__( 'Choose a character', 'cosplay-event-attendees-manager' ) . '</option>';
				foreach ( $characters as $character ) {
					$label = $character->character_name;
					if ( $character->franchise ) {
						$label .= ' (' . $character->franchise . ')';
					}
					$output .= '<option value="' . absint( $character->id ) . '" ' . selected( isset( $existing_characters[ $date ] ) ? $existing_characters[ $date ] : 0, (int) $character->id, false ) . '>' . esc_html( $label ) . '</option>';
				}
				$output .= '</select></label></p>';
				$output .= '</fieldset>';
			}
			$output .= '</fieldset>';
			$output .= '<p><button type="submit" name="ceam_submit_registration" value="1">' . esc_html( sprintf( __( 'Save registration for %s', 'cosplay-event-attendees-manager' ), $event->title ) ) . '</button></p>';
			$output .= '</form>';
		}

		// Item 3 (live inspection): an event whose registration window has not opened yet (or has already closed) used to vanish from this page without a word. Show it with the reason, so members can see when registration opens instead of wondering why the event is missing.
		$rendered_ids = array_map( 'intval', wp_list_pluck( $events, 'id' ) );
		$open_events  = $wpdb->get_results( "SELECT * FROM {$tables['events']} WHERE status = 'open' ORDER BY start_date ASC, id ASC" );
		foreach ( $open_events as $open_event ) {
			if ( in_array( (int) $open_event->id, $rendered_ids, true ) ) {
				continue;
			}
			if ( ! empty( $open_event->registration_open ) && $open_event->registration_open > $now ) {
				$reason = sprintf( __( 'Registration opens on %s.', 'cosplay-event-attendees-manager' ), date_i18n( get_option( 'date_format' ), strtotime( $open_event->registration_open ) ) );
			} elseif ( ! empty( $open_event->registration_close ) && $open_event->registration_close < $now ) {
				$reason = sprintf( __( 'Registration closed on %s.', 'cosplay-event-attendees-manager' ), date_i18n( get_option( 'date_format' ), strtotime( $open_event->registration_close ) ) );
			} else {
				$reason = __( 'Registration is not currently open for this event.', 'cosplay-event-attendees-manager' );
			}
			$output .= '<fieldset class="ceam-event-section"><legend><strong>' . esc_html( $open_event->title ) . '</strong></legend><p>' . esc_html( $reason ) . '</p></fieldset>';
		}

		$output .= '</div>';

		return $output;
	}

	/**
	 * Get active catalogue characters visible in at least one slot on a date.
	 *
	 * Final eligibility is checked against every selected slot on submission.
	 *
	 * @param array $slots Slots for the date.
	 * @return array
	 */
	private function get_visible_characters_for_date( $slots ) {
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$slot_ids = array_map( 'absint', wp_list_pluck( $slots, 'id' ) );
		$placeholders = implode( ',', array_fill( 0, count( $slot_ids ), '%d' ) );

		$sql = "SELECT DISTINCT c.* FROM {$tables['characters']} c
			WHERE c.status = 'active'
			AND EXISTS (
				SELECT 1 FROM {$tables['slots']} s
				WHERE s.id IN ({$placeholders})
				AND NOT EXISTS (
					SELECT 1 FROM {$tables['slot_character_rules']} r
					WHERE r.character_id = c.id AND r.slot_id = s.id AND r.status = 'hidden'
				)
			)
			ORDER BY c.franchise ASC, c.character_name ASC, c.id ASC";

		$characters = $wpdb->get_results( $wpdb->prepare( $sql, $slot_ids ) );

		// Item 11 (live inspection): characters already at their
		// allocation limit were still offered in the dropdown and only
		// failed on save. Leave out a character that is full on every
		// activity on this date (a character full on some activities
		// but not others stays, because the member may only pick an
		// activity where it is still available; the save-time check
		// still guards that case). A member's own existing allocation
		// for this event does not count against them.
		$event_id = $slots ? (int) $slots[0]->event_id : 0;
		$own_registration_id = $event_id ? (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d AND status = 'confirmed'",
			$event_id,
			get_current_user_id()
		) ) : 0;
		$visible = array();
		foreach ( $characters as $character ) {
			if ( ! $this->character_is_full_for_date( $character, $slots, $event_id, $own_registration_id ) ) {
				$visible[] = $character;
			}
		}
		return $visible;
	}

	/**
	 * Whether a character is at its allocation limit on every
	 * activity on a date (ignoring activities where it is hidden).
	 *
	 * @param object $character Catalogue character row.
	 * @param array  $slots Slots on the date.
	 * @param int    $event_id Event ID.
	 * @param int    $exclude_registration_id Registration to ignore (the member's own).
	 * @return bool
	 */
	private function character_is_full_for_date( $character, $slots, $event_id, $exclude_registration_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$considered = 0;
		foreach ( $slots as $slot ) {
			$rule = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM {$tables['slot_character_rules']} WHERE slot_id = %d AND character_id = %d",
				$slot->id,
				$character->id
			) );
			if ( $rule && 'hidden' === $rule->status ) {
				continue;
			}
			$type  = $rule && 'inherit' !== $rule->allocation_type ? $rule->allocation_type : $character->allocation_type;
			if ( 'multiple' === $type ) {
				return false;
			}
			$limit = 'single' === $type ? 1 : ( 'capped' === $type ? ( $rule && 'capped' === $rule->allocation_type ? (int) $rule->allocation_limit : (int) $character->allocation_limit ) : 0 );
			if ( 'capped' === $type && $limit < 1 ) {
				continue;
			}
			$considered++;
			$count = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT da.registration_id) FROM {$tables['daily_allocations']} da JOIN {$tables['registration_slots']} rs ON rs.registration_id = da.registration_id WHERE da.event_id = %d AND da.character_id = %d AND da.allocation_date = %s AND da.status = 'active' AND rs.slot_id = %d AND rs.status = 'attending' AND da.registration_id != %d",
				$event_id,
				$character->id,
				$slot->slot_date,
				$slot->id,
				$exclude_registration_id
			) );
			if ( $count < $limit ) {
				return false;
			}
		}
		return $considered > 0;
	}

	/**
	 * Handle an AJAX registration submission.
	 *
	 * @return void
	 */
	public function handle_registration_ajax() {
		$_POST['ceam_submit_registration'] = 1;
		$this->handle_registration();
		wp_send_json_error( array( 'message' => __( 'The registration could not be processed.', 'cosplay-event-attendees-manager' ) ) );
	}

	/**
	 * Process a member registration submission.
	 *
	 * Each event is stored separately. A single daily allocation is shared by
	 * all selected activities on that date.
	 *
	 * @return void
	 */
	public function handle_registration() {
		// Per-event forms (0.18.3): each form submits a single event id in
		// ceam_events[] (hidden field), so only that event's required
		// questions, slots and character allocations are validated.
		// A multi-event submission still works the same way, event by event.
		if ( empty( $_POST['ceam_submit_registration'] ) ) {
			return;
		}

		if ( ! is_user_logged_in() || ! isset( $_POST['ceam_registration_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_registration_nonce'] ) ), 'ceam_member_registration' )
		) {
			return;
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			$this->set_result( 'error', __( 'Registration is unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) );
			return;
		}

		$user_id = get_current_user_id();
		$event_ids = isset( $_POST['ceam_events'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ceam_events'] ) ) ) ) ) : array();
		sort( $event_ids, SORT_NUMERIC );

		if ( empty( $event_ids ) ) {
			$this->set_result( 'error', __( 'Select at least one event before saving.', 'cosplay-event-attendees-manager' ) );
			return;
		}

		$slots_input = isset( $_POST['ceam_slots'] ) ? (array) wp_unslash( $_POST['ceam_slots'] ) : array();
		$chars_input = isset( $_POST['ceam_characters'] ) ? (array) wp_unslash( $_POST['ceam_characters'] ) : array();

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );

		$wpdb->query( 'START TRANSACTION' );
		$error = '';

		foreach ( $event_ids as $event_id ) {
			$event = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id )
			);

			if ( ! $event || 'open' !== $event->status ||
				( $event->registration_open && $event->registration_open > $now ) ||
				( $event->registration_close && $event->registration_close < $now )
			) {
				$error = __( 'One of the selected events is no longer open for registration. No changes have been saved.', 'cosplay-event-attendees-manager' );
				break;
			}

			$selected_slots = isset( $slots_input[ $event_id ] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $slots_input[ $event_id ] ) ) ) ) : array();
			if ( empty( $selected_slots ) ) {
				$error = __( 'Select at least one attendance activity for each event you selected.', 'cosplay-event-attendees-manager' );
				break;
			}

			sort( $selected_slots, SORT_NUMERIC );
			$slot_placeholders = implode( ',', array_fill( 0, count( $selected_slots ), '%d' ) );

			$locked_slots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$tables['slots']}
					WHERE id IN ({$slot_placeholders}) AND event_id = %d AND status = 'active'
					ORDER BY id ASC FOR UPDATE",
					array_merge( $selected_slots, array( $event_id ) )
				)
			);

			if ( count( $locked_slots ) !== count( $selected_slots ) ) {
				$error = __( 'One or more selected attendance activities are no longer available. No changes have been saved.', 'cosplay-event-attendees-manager' );
				break;
			}

			$submitted_fields = isset($_POST['ceam_field_responses'][$event_id]) ? (array)wp_unslash($_POST['ceam_field_responses'][$event_id]) : array();
			$active_fields = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$tables['event_fields']} WHERE event_id=%d AND is_active=1",$event_id));
			$field_values=array();
			foreach($active_fields as $field){$fid=(int)$field->id;$value=isset($submitted_fields[$fid])?$submitted_fields[$fid]:'';if('checkbox'===$field->field_type){$value=isset($submitted_fields[$fid])?'1':'0';}elseif(in_array($field->field_type,array('textarea','long_text'),true)){$value=sanitize_textarea_field($value);}else{$value=sanitize_text_field($value);}
				if($field->is_required&&(''===trim($value)||('checkbox'===$field->field_type&&'1'!==$value))){$error=sprintf(__('Please answer the required question: %s','cosplay-event-attendees-manager'),$field->field_label);break;}
				if(in_array($field->field_type,array('select','dropdown'),true)&&''!==$value&&!in_array($value,array_map('trim',preg_split('/\\r?\\n/',(string)$field->field_options)),true)){$error=__('Invalid event question answer.','cosplay-event-attendees-manager');break;}
				if(in_array($field->field_type,array('yesno','yes_no'),true)&&''!==$value&&!in_array($value,array('yes','no'),true)){$error=__('Invalid event question answer.','cosplay-event-attendees-manager');break;}
				$field_values[$fid]=$value;
			}
			if($error){break;}
			$slots_by_date = array();
			foreach ( $locked_slots as $slot ) {
				$slots_by_date[ $slot->slot_date ][] = $slot;
			}

			// Item 12 (live inspection): rejected submissions used to
			// burn registration IDs. The registration row was inserted
			// first and the character/allocation checks ran afterwards,
			// so a failed save rolled the row back but MySQL had already
			// consumed the AUTO_INCREMENT value (IDs 3 and 5 went missing
			// this way). Validate characters and allocation limits
			// before any row is written, so a rejected submission writes
			// nothing at all.
			// Read-only lookup first: the member's own registration (0
			// for a new one) is excluded from the allocation counts
			// below, so re-saving with the same character still works.
			$registration_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d FOR UPDATE",
					$event_id,
					$user_id
				)
			);

			foreach ( $slots_by_date as $date => $date_slots ) {
				$character_id = isset( $chars_input[ $event_id ][ $date ] ) ? absint( $chars_input[ $event_id ][ $date ] ) : 0;
				if ( ! $character_id ) {
					$error = __( 'Choose one character for every date on which you are attending.', 'cosplay-event-attendees-manager' );
					break 2;
				}

				$character = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$tables['characters']} WHERE id = %d AND status = 'active'",
						$character_id
					)
				);
				if ( ! $character ) {
					$error = __( 'One of the selected characters is no longer available. No changes have been saved.', 'cosplay-event-attendees-manager' );
					break 2;
				}

				foreach ( $date_slots as $slot ) {
					$rule = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT * FROM {$tables['slot_character_rules']} WHERE slot_id = %d AND character_id = %d",
							$slot->id,
							$character_id
						)
					);

					if ( $rule && 'hidden' === $rule->status ) {
						$error = __( 'The selected character is not available for one of the activities you selected. Review your character and activities.', 'cosplay-event-attendees-manager' );
						break 3;
					}

					$type  = $rule && 'inherit' !== $rule->allocation_type ? $rule->allocation_type : $character->allocation_type;
					$limit = 'single' === $type ? 1 : ( 'capped' === $type ? ( $rule && 'capped' === $rule->allocation_type ? (int) $rule->allocation_limit : (int) $character->allocation_limit ) : 0 );

					if ( 'capped' === $type && $limit < 1 ) {
						$error = __( 'A character allocation rule is incorrectly configured. Please contact an administrator.', 'cosplay-event-attendees-manager' );
						break 3;
					}

					if ( 'multiple' !== $type ) {
						$count = (int) $wpdb->get_var(
							$wpdb->prepare(
								"SELECT COUNT(DISTINCT da.id)
								FROM {$tables['daily_allocations']} da
								INNER JOIN {$tables['registration_slots']} rs ON rs.registration_id = da.registration_id
								WHERE da.character_id = %d
								AND da.allocation_date = %s
								AND da.status = 'active'
								AND rs.slot_id = %d
								AND rs.status = 'attending'
								AND da.registration_id != %d",
								$character_id,
								$date,
								$slot->id,
								$registration_id
							)
						);

						if ( $count >= $limit ) {
							$error = __( 'That character has reached its allocation limit for one of the activities you selected. Choose another character or change your activities.', 'cosplay-event-attendees-manager' );
							break 3;
						}
					}
				}
			}

			if ( $registration_id ) {
				$wpdb->update(
					$tables['registrations'],
					array( 'status' => 'confirmed', 'updated_at' => $now ),
					array( 'id' => $registration_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
				$wpdb->delete( $tables['registration_slots'], array( 'registration_id' => $registration_id ), array( '%d' ) );
				$wpdb->delete( $tables['daily_allocations'], array( 'registration_id' => $registration_id ), array( '%d' ) );
			} else {
				$inserted = $wpdb->insert(
					$tables['registrations'],
					array(
						'event_id'   => $event_id,
						'user_id'    => $user_id,
						'status'     => 'confirmed',
						'created_at' => $now,
						'updated_at' => $now,
					),
					array( '%d', '%d', '%s', '%s', '%s' )
				);
				if ( false === $inserted ) {
					$error = __( 'The registration could not be created. No changes have been saved.', 'cosplay-event-attendees-manager' );
					break;
				}
				$registration_id = (int) $wpdb->insert_id;
			}

			foreach($field_values as $field_id=>$field_value){$saved=$wpdb->query($wpdb->prepare("INSERT INTO {$tables['field_responses']} (registration_id,event_field_id,response_value,created_at,updated_at) VALUES (%d,%d,%s,%s,%s) ON DUPLICATE KEY UPDATE response_value=VALUES(response_value),updated_at=VALUES(updated_at)",$registration_id,$field_id,$field_value,$now,$now));if(false===$saved){$error=__('Event question responses could not be saved.','cosplay-event-attendees-manager');break 2;}}
			foreach ( $locked_slots as $slot ) {
				$inserted = $wpdb->insert(
					$tables['registration_slots'],
					array(
						'registration_id' => $registration_id,
						'slot_id'         => (int) $slot->id,
						'status'          => 'attending',
						'created_at'      => $now,
						'updated_at'      => $now,
					),
					array( '%d', '%d', '%s', '%s', '%s' )
				);
				if ( false === $inserted ) {
					$error = __( 'Attendance activities could not be saved. No changes have been saved.', 'cosplay-event-attendees-manager' );
					break 2;
				}
			}

			foreach ( $slots_by_date as $date => $date_slots ) {
				$character_id = absint( $chars_input[ $event_id ][ $date ] );
				$inserted = $wpdb->insert(
					$tables['daily_allocations'],
					array(
						'registration_id' => $registration_id,
						'event_id'        => $event_id,
						'allocation_date' => $date,
						'character_id'    => $character_id,
						'user_id'         => $user_id,
						'status'          => 'active',
						'created_at'      => $now,
						'updated_at'      => $now,
					),
					array( '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s' )
				);
				if ( false === $inserted ) {
					$error = __( 'Daily character allocations could not be saved. No changes have been saved.', 'cosplay-event-attendees-manager' );
					break 2;
				}
			}
		}

		if ( $error ) {
			$wpdb->query( 'ROLLBACK' );
			$this->set_result( 'error', $error );
			return;
		}

		$wpdb->query( 'COMMIT' );
		$this->set_result( 'success', __( 'Your event registration has been saved.', 'cosplay-event-attendees-manager' ) );
	}

	/**
	 * Store a one-request result message.
	 *
	 * @param string $type Message type.
	 * @param string $message Message.
	 * @return void
	 */
	private function set_result( $type, $message ) {
		if ( wp_doing_ajax() ) {
			if ( 'success' === $type ) {
				wp_send_json_success( array( 'message' => $message ) );
			}
			wp_send_json_error( array( 'message' => $message ) );
		}
		set_transient( 'ceam_registration_result_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 60 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : home_url( '/' ) );
		exit;
	}

	/**
	 * Get a registration result message.
	 *
	 * @return string
	 */
	private function get_result_markup() {
		$result = get_transient( 'ceam_registration_result_' . get_current_user_id() );
		if ( empty( $result ) ) {
			return '';
		}
		delete_transient( 'ceam_registration_result_' . get_current_user_id() );
		$class = 'success' === $result['type'] ? 'ceam-notice-success' : 'ceam-notice-error';
		return '<div class="ceam-notice ' . esc_attr( $class ) . '" role="alert"><p>' . esc_html( $result['message'] ) . '</p></div>';
	}
}
