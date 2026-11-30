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
		if ( ! is_user_logged_in() ) {
			return '<div class="ceam-registration"><p>' . esc_html__( 'Please log in to register for events.', 'cosplay-event-attendees-manager' ) . '</p></div>';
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

		wp_enqueue_style( 'ceam-public' );
		wp_enqueue_script( 'ceam-public' );
		wp_localize_script( 'ceam-public', 'ceamPublic', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ) );

		$output  = '<div class="ceam-registration">' . $this->get_result_markup();

		if ( empty( $events ) ) {
			return $output . '<p>' . esc_html__( 'There are no events currently open for registration.', 'cosplay-event-attendees-manager' ) . '</div>';
		}
		$output .= '<h2>' . esc_html__( 'Event registration', 'cosplay-event-attendees-manager' ) . '</h2>';
		$output .= '<p class="ceam-registration-guidance">' . esc_html__( 'Select the events and activities you wish to attend. Existing selections are pre-filled so you can amend them. Choose one character for each date; it applies to every activity selected on that date. Saving updates checked events only.', 'cosplay-event-attendees-manager' ) . '</p>';
		$output .= '<form method="post" class="ceam-registration-form">';
		$output .= wp_nonce_field( 'ceam_member_registration', 'ceam_registration_nonce', true, false );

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
				continue;
			}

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
			$output .= '<legend><label><input type="checkbox" name="ceam_events[]" value="' . esc_attr( $event->id ) . '" ' . checked( $existing_registration_id > 0, true, false ) . '> <strong>' . esc_html( $event->title ) . '</strong></label></legend>';

			if ( $event->description ) {
				$output .= '<div class="ceam-event-description">' . wp_kses_post( wpautop( $event->description ) ) . '</div>';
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
		}

		$output .= '<p><button type="submit" name="ceam_submit_registration" value="1">' . esc_html__( 'Save event registration', 'cosplay-event-attendees-manager' ) . '</button></p>';
		$output .= '</form></div>';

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

		return $wpdb->get_results( $wpdb->prepare( $sql, $slot_ids ) );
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

			$slots_by_date = array();
			foreach ( $locked_slots as $slot ) {
				$slots_by_date[ $slot->slot_date ][] = $slot;
			}

			$registration_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d FOR UPDATE",
					$event_id,
					$user_id
				)
			);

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
		$class = 'success' === $result['type'] ? 'alert alert-info ceam-notice-success' : 'alert alert-danger ceam-notice-error';
		return '<div class="ceam-notice ' . esc_attr( $class ) . '" role="alert"><p>' . esc_html( $result['message'] ) . '</p></div>';
	}
}
