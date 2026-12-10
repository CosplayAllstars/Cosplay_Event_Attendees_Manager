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
		add_shortcode( 'ceam_events_public', array( $this, 'render_events_public' ) );
		add_shortcode( 'ceam_events_by_month', array( $this, 'render_events_by_month' ) );
		add_action( 'init', array( $this, 'handle_registration' ) );
		add_action( 'init', array( $this, 'handle_event_vote' ) );
		add_action( 'wp_ajax_ceam_submit_registration', array( $this, 'handle_registration_ajax' ) );
	}

	/**
	 * Whether a user may register for events (0.20.0, Stage 3).
	 *
	 * Event registration is for CA Members - holders of the
	 * um_ca-member role. Administrators can always register, so
	 * they can test the form and register on a member's behalf.
	 * The role slug lives in CEAM_Onboarding::MEMBER_ROLE so it
	 * is defined in one place. 0.21.0 (Stage 4): an inactive
	 * member still holds the role, so the check cannot be
	 * role-only - inactive members are refused too.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool
	 */
	public static function user_can_register( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		if ( CEAM_Members::is_member_inactive( $user_id ) ) {
			return false;
		}
		return in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true );
	}

	/**
	 * Whether members can add costume photos when registering
	 * (0.24.0, Stage 7, Q5).
	 *
	 * A Settings toggle (ceam_catalogue_costume_photos), default
	 * 'yes' - Simon's Stage 7 answer. Turning it off hides the
	 * upload fields on the registration form and ignores any
	 * costume upload posted anyway; photos already stored keep
	 * showing in My Registrations and the admin screens.
	 *
	 * @return bool
	 */
	public static function costume_photos_enabled() {
		return 'yes' === get_option( 'ceam_catalogue_costume_photos', 'yes' );
	}

	/**
	 * The dates-and-venue line for one event row (0.28.0,
	 * Layout A): "29 August 2027 to 30 August 2027 · Steyne
	 * Gardens, Worthing", with either part omitted when the
	 * event does not carry it.
	 *
	 * @param object $event Event row.
	 * @return string Plain text (escaped by the caller).
	 */
	private function event_row_meta( $event ) {
		$parts = array();
		if ( ! empty( $event->start_date ) ) {
			$dates = date_i18n( get_option( 'date_format' ), strtotime( $event->start_date . ' 12:00:00' ) );
			if ( ! empty( $event->end_date ) && $event->end_date !== $event->start_date ) {
				$dates .= ' ' . __( 'to', 'cosplay-event-attendees-manager' ) . ' ' . date_i18n( get_option( 'date_format' ), strtotime( $event->end_date . ' 12:00:00' ) );
			}
			$parts[] = $dates;
		}
		if ( ! empty( $event->location ) ) {
			$parts[] = $event->location;
		}
		return implode( ' · ', $parts );
	}

	/**
	 * The head of one event's Layout A row (0.28.0): the event
	 * name, its dates and venue, the member's status chip, and
	 * - when the event has a form to show - the Register now /
	 * Amend button that expands it. The button is progressive
	 * enhancement: without JavaScript every form starts
	 * visible, and ceam-public.js collapses the rows on load.
	 *
	 * @param object $event                 Event row.
	 * @param object $existing_registration The member's live
	 *                                      registration row, or
	 *                                      null.
	 * @param bool   $expandable            Whether the row has
	 *                                      a form to expand.
	 * @param bool   $is_open_row           Whether this row
	 *                                      starts expanded
	 *                                      (deep link / just
	 *                                      saved).
	 * @return string HTML.
	 */
	private function event_row_head( $event, $existing_registration, $expandable, $is_open_row ) {
		$html  = '<div class="ceam-event-row-head">';
		// 0.46.0: the event's cover image, where one is
		// set (an event without one renders exactly as
		// before).
		$html .= CEAM_Event_Gallery::render_cover_image( $event );
		$html .= '<h3 class="ceam-event-row-title">' . esc_html( $event->title ) . '</h3>';
		$meta  = $this->event_row_meta( $event );
		if ( '' !== $meta ) {
			$html .= '<p class="ceam-event-row-meta">' . esc_html( $meta ) . '</p>';
		}
		if ( $existing_registration && 'confirmed' === $existing_registration->status ) {
			$chip_class = 'confirmed';
			$chip_label = sprintf( __( 'Registered - %s', 'cosplay-event-attendees-manager' ), CEAM_Registration_Views::status_label( 'confirmed' ) );
		} elseif ( $existing_registration && 'pending_approval' === $existing_registration->status ) {
			$chip_class = 'pending_approval';
			$chip_label = sprintf( __( 'Registered - %s', 'cosplay-event-attendees-manager' ), CEAM_Registration_Views::status_label( 'pending_approval' ) );
		} else {
			$chip_class = 'none';
			$chip_label = __( 'Not registered', 'cosplay-event-attendees-manager' );
		}
		$html .= '<p class="ceam-event-row-status"><span class="ceam-status ceam-status--' . esc_attr( $chip_class ) . '">' . esc_html( $chip_label ) . '</span></p>';
		if ( $expandable ) {
			$html .= '<button type="button" class="ceam-event-toggle" data-ceam-event-toggle aria-expanded="' . ( $is_open_row ? 'true' : 'false' ) . '">' . esc_html( $existing_registration ? __( 'Amend', 'cosplay-event-attendees-manager' ) : __( 'Register now', 'cosplay-event-attendees-manager' ) ) . '</button>';
		}
		$html .= '</div>';
		return $html;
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

		// 0.20.0: event registration is for CA Members only. A
		// member whose registration already exists can still see it
		// on My Registrations, but they cannot amend it here until
		// they hold the role. $output already carries the result
		// markup above, so a refused save still shows its message.
		// 0.21.0: an inactive member holds the role but still
		// cannot register, so they get their own message.
		if ( ! self::user_can_register( get_current_user_id() ) ) {
			if ( CEAM_Members::is_member_inactive( get_current_user_id() ) ) {
				return $output . '<p>' . esc_html__( 'Your membership is currently inactive, so you cannot register for events. Please contact an administrator if this is wrong.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			}
			return $output . '<p>' . esc_html__( 'Event registration is for Cosplay Allstars members. Your account does not hold the CA Member role yet - once an administrator has approved your membership you will be able to register for events here.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );
		// 0.42.0: an unplanned event (both dates empty)
		// is never listed here - there is nothing to
		// register for until it has dates. Members see it
		// in the month view's "Dates to be confirmed" box
		// instead.
		$events = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$tables['events']}
				WHERE status = 'open'
				AND (start_date IS NOT NULL OR end_date IS NOT NULL)
				AND (registration_open IS NULL OR registration_open <= %s)
				AND (registration_close IS NULL OR registration_close >= %s)
				ORDER BY start_date ASC, id ASC",
				$now,
				$now
			)
		);

		// 0.28.0 (Layout A): the page is a compact list of event
		// rows; each row's form expands in place under its head.
		// The result of a save belongs to one event's row, so
		// the stored result is taken here and placed inside that
		// row below; a result with no event (an early refusal)
		// still prints at the top, as before. A row also starts
		// expanded when it is deep-linked (?event=<id>, or the
		// #ceam-event-<id> anchor the Amend links use).
		$result          = $this->take_result();
		$result_event_id = $result && ! empty( $result['event_id'] ) ? (int) $result['event_id'] : 0;
		$result_html     = $result ? $this->result_markup( $result ) : '';
		$focus_event_id  = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only deep link that only chooses which row starts expanded.
		if ( $result_event_id ) {
			$focus_event_id = $result_event_id;
		}

		$output  = '<div class="ceam-registration">';
		// 0.47.1: a gallery submission result (0.46.0) is
		// rendered at the top of the page as well as in
		// the event's own block - the list shows its
		// events collapsed, so the in-block notice alone
		// was effectively invisible after submitting.
		// The helper consumes the transient, so the
		// notice still shows exactly once.
		$output .= CEAM_Event_Gallery::render_result_notice_for_current_user();
		// 0.39.0: the "Need help?" line at the top of the
		// list; renders nothing while the Member Help page
		// URL setting is empty.
		$output .= CEAM_Help::render_help_link();
		if ( $result_html && ! $result_event_id ) {
			$output .= $result_html;
		}

		$any_open = $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['events']} WHERE status = 'open' AND (start_date IS NOT NULL OR end_date IS NOT NULL)" );
		if ( empty( $events ) && ! $any_open ) {
			return $output . '<p>' . esc_html__( 'There are no events currently open for registration.', 'cosplay-event-attendees-manager' ) . '</div>';
		}
		$output .= '<p class="ceam-registration-guidance">' . esc_html__( 'Each event is saved separately, and existing selections are pre-filled so you can amend them. Choose one character for each date you attend - it applies to every activity selected on that date.', 'cosplay-event-attendees-manager' ) . '</p>';

		foreach ( $events as $event ) {
			$slots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$tables['slots']}
					WHERE event_id = %d AND status = 'active'
					ORDER BY slot_date ASC, sort_order ASC, id ASC",
					$event->id
				)
			);

			// 0.28.0: the member's live registration is read
			// before the row head, which shows its status chip.
			// (The pre-fill comment stays with the reads below.)
			$existing_registration = $wpdb->get_row( $wpdb->prepare(
				"SELECT id, status, member_notes, attendee_role FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d AND status IN ('confirmed','pending_approval')",
				$event->id,
				get_current_user_id()
			) );

			// 0.44.0: the event's files that this member may
			// open (all of them when registered, the
			// all-members ones when not), rendered by the
			// one shared helper and placed inside the row
			// below, whichever shape the row takes.
			$event_files_html = CEAM_Event_Files::render_event_files_for_member( (int) $event->id, get_current_user_id() );

			// 0.46.0: the gallery area for this event -
			// the member's submission result and, when
			// they are registered for the event, the photo
			// upload form - placed beside the files list
			// in the same row shapes.
			$event_gallery_html = CEAM_Event_Gallery::render_member_gallery_area( (int) $event->id, get_current_user_id() );

			$is_open_row = ( $focus_event_id === (int) $event->id );
			$output .= '<div class="ceam-event-row' . ( $is_open_row ? ' is-open' : '' ) . '" id="ceam-event-' . absint( $event->id ) . '">';
			$output .= $this->event_row_head( $event, $existing_registration, ! empty( $slots ), $is_open_row );

			if ( empty( $slots ) ) {
				// Item 3 (live inspection): an event with no activities
				// used to vanish from this page without a word, while
				// the dashboard still called its registration open.
				// Show the event with the reason instead - in
				// Layout A, the explanatory row with no button.
				$output .= '<div class="ceam-event-row-body"><p>' . esc_html__( 'No activities have been published for this event yet, so registration is not available.', 'cosplay-event-attendees-manager' ) . '</p>' . $event_files_html . $event_gallery_html . '</div></div>';
				continue;
			}

			$output .= '<div class="ceam-event-row-body">';
			if ( $result_html && $result_event_id === (int) $event->id ) {
				$output .= $result_html;
			}
			$output .= '<form method="post" class="ceam-registration-form" enctype="multipart/form-data">';
			$output .= wp_nonce_field( 'ceam_member_registration', 'ceam_registration_nonce', true, false );
			$output .= '<input type="hidden" name="ceam_events[]" value="' . absint( $event->id ) . '">';

			// 0.41.0: the role question sits at the top of the
			// form. A member attends as a character (the
			// default, and the only way before this release)
			// or as staff - spotter, photographer or event
			// team. The saved role is preselected when
			// amending; the script hides the form's character
			// fields while "As staff" is chosen, and the save
			// stores no character allocations for a staff
			// registration whatever is submitted (see
			// handle_registration()).
			$existing_attendee_role = $existing_registration && isset( $existing_registration->attendee_role ) && 'staff' === $existing_registration->attendee_role ? 'staff' : 'character';
			$output .= '<fieldset class="ceam-attendee-role"><legend>' . esc_html__( 'How are you attending?', 'cosplay-event-attendees-manager' ) . '</legend>';
			$output .= '<label class="ceam-role-option"><input type="radio" name="ceam_attendee_role[' . absint( $event->id ) . ']" value="character" ' . checked( $existing_attendee_role, 'character', false ) . '> ' . esc_html__( 'As a character', 'cosplay-event-attendees-manager' ) . '</label>';
			$output .= '<label class="ceam-role-option"><input type="radio" name="ceam_attendee_role[' . absint( $event->id ) . ']" value="staff" ' . checked( $existing_attendee_role, 'staff', false ) . '> ' . esc_html__( 'As staff - spotter, photographer or event team', 'cosplay-event-attendees-manager' ) . '</label>';
			$output .= '</fieldset>';

			// 0.20.0: pre-fill covers confirmed and pending_approval
			// registrations, so a member can see and amend what they
			// asked for while it awaits approval. A withdrawn
			// registration is not pre-filled - re-registering starts
			// fresh. (0.28.0: the query itself moved above the
			// Layout A row head; these reads build on it.)
			$existing_registration_id = $existing_registration ? (int) $existing_registration->id : 0;
			$existing_member_notes    = $existing_registration ? (string) $existing_registration->member_notes : '';
			$existing_slot_ids = array();
			$existing_characters = array();
			$existing_costume_images = array();
			if ( $existing_registration_id ) {
				$existing_slot_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
					"SELECT slot_id FROM {$tables['registration_slots']} WHERE registration_id = %d AND status = 'attending'",
					$existing_registration_id
				) ) );
				// 0.20.0: a pending registration records its requested
				// character as an inactive allocation (see
				// handle_registration()), so read allocations of any
				// status here - one row per date, so this is exact.
				$allocations = $wpdb->get_results( $wpdb->prepare(
					"SELECT allocation_date, character_id FROM {$tables['daily_allocations']} WHERE registration_id = %d",
					$existing_registration_id
				) );
				foreach ( $allocations as $allocation ) {
					$existing_characters[ $allocation->allocation_date ] = (int) $allocation->character_id;
				}
				// 0.24.0 (Stage 7, Q5): the costume photo already
				// saved for each attended activity, so the form can
				// show it and offer replace/remove.
				$costume_rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT slot_id, costume_image_id FROM {$tables['registration_slots']} WHERE registration_id = %d AND status = 'attending'",
					$existing_registration_id
				) );
				foreach ( $costume_rows as $costume_row ) {
					if ( (int) $costume_row->costume_image_id > 0 ) {
						$existing_costume_images[ (int) $costume_row->slot_id ] = (int) $costume_row->costume_image_id;
					}
				}
			}

			$by_date = array();
			foreach ( $slots as $slot ) {
				$by_date[ $slot->slot_date ][] = $slot;
			}

			// 0.20.0: an anchor per event, so the "Amend" link on
			// My Registrations can jump straight to this event's
			// form. 0.28.0 (Layout A): the anchor - the
			// ceam-event-<id> id - now sits on the row wrapper
			// above, and the event's name is the row head's
			// title, so the form no longer repeats it in a
			// fieldset legend.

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
					$output .= '<div class="ceam-slot-entry">';
					$output .= '<label class="ceam-slot-option"><input type="checkbox" name="ceam_slots[' . absint( $event->id ) . '][]" value="' . absint( $slot->id ) . '" ' . checked( in_array( (int) $slot->id, $existing_slot_ids, true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
					// 0.24.0 (Stage 7, Q5): an optional photo of the
					// member's own costume for this activity, stored
					// on the registration slot (costume_image_id) -
					// deliberately separate from the catalogue
					// character image. An existing photo is shown
					// with replace/remove controls; the upload is
					// only saved when the activity stays ticked.
					if ( self::costume_photos_enabled() ) {
						$costume_image_id = isset( $existing_costume_images[ (int) $slot->id ] ) ? $existing_costume_images[ (int) $slot->id ] : 0;
						$output .= '<div class="ceam-costume-photo">';
						if ( $costume_image_id ) {
							$output .= wp_get_attachment_image( $costume_image_id, 'thumbnail', false, array( 'class' => 'ceam-costume-thumb', 'alt' => '' ) );
							$output .= '<label class="ceam-costume-remove"><input type="checkbox" name="ceam_costume_remove[' . absint( $event->id ) . '][' . absint( $slot->id ) . ']" value="1"> ' . esc_html__( 'Remove costume photo', 'cosplay-event-attendees-manager' ) . '</label>';
						}
						$output .= '<label class="ceam-costume-upload">' . esc_html( $costume_image_id ? __( 'Replace costume photo (JPG, PNG or WebP)', 'cosplay-event-attendees-manager' ) : __( 'Costume photo (optional, JPG, PNG or WebP)', 'cosplay-event-attendees-manager' ) ) . '<br><input type="file" name="ceam_costume_image[' . absint( $event->id ) . '][' . absint( $slot->id ) . ']" accept="image/jpeg,image/png,image/webp"></label>';
						$output .= '</div>';
					}
					$output .= '</div>';
				}
				$output .= '</div>';

				$characters = $this->get_visible_characters_for_date( $date_slots );
				$output .= '<p class="ceam-character-choice"><label>' . esc_html__( 'Character for this date', 'cosplay-event-attendees-manager' );
				// 0.24.0 (Stage 7, Q2): the dropdown is grouped by
				// franchise (the list already arrives ordered by
				// franchise, then name) and a search box filters its
				// options client-side. The server-side list is
				// unchanged - capacity filtering in
				// get_visible_characters_for_date() still decides
				// which characters are offered at all.
				// 0.27.0 fix round (§6 accessibility): both picker
				// controls get date-specific accessible names - the
				// select previously had none at all (its wrapping
				// label binds to the search box), and every search
				// box on the page announced identically.
				$ceam_date_label = date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) );
				$output .= '<input type="search" class="ceam-character-search-select" placeholder="' . esc_attr__( 'Search characters…', 'cosplay-event-attendees-manager' ) . '" aria-label="' . esc_attr( sprintf( __( 'Search characters for %s', 'cosplay-event-attendees-manager' ), $ceam_date_label ) ) . '">';
				$output .= '<select name="ceam_characters[' . absint( $event->id ) . '][' . esc_attr( $date ) . ']" aria-label="' . esc_attr( sprintf( __( 'Character for %s', 'cosplay-event-attendees-manager' ), $ceam_date_label ) ) . '">';
				$output .= '<option value="">' . esc_html__( 'Choose a character', 'cosplay-event-attendees-manager' ) . '</option>';
				$current_franchise = null;
				foreach ( $characters as $character ) {
					$franchise_label = '' !== trim( (string) $character->franchise ) ? $character->franchise : __( 'Other', 'cosplay-event-attendees-manager' );
					if ( $franchise_label !== $current_franchise ) {
						if ( null !== $current_franchise ) {
							$output .= '</optgroup>';
						}
						$current_franchise = $franchise_label;
						$output .= '<optgroup label="' . esc_attr( $franchise_label ) . '">';
					}
					// 0.28.0: a character Reserved for another
					// member is listed, labelled Reserved, but
					// cannot be selected. The one exception is
					// the character this registration already
					// holds for this date - an existing claim
					// stays (Simon's Q2), so its option stays
					// enabled and selected.
					$reserved_other     = CEAM_Character_Admin::reserved_blocked_for( $character, get_current_user_id() );
					$is_existing_choice = isset( $existing_characters[ $date ] ) && $existing_characters[ $date ] === (int) $character->id;
					$output .= '<option value="' . absint( $character->id ) . '" ' . selected( isset( $existing_characters[ $date ] ) ? $existing_characters[ $date ] : 0, (int) $character->id, false ) . ( $reserved_other && ! $is_existing_choice ? ' disabled' : '' ) . '>' . esc_html( $character->character_name . ( $reserved_other ? ' (' . __( 'Reserved', 'cosplay-event-attendees-manager' ) . ')' : '' ) ) . '</option>';
				}
				if ( null !== $current_franchise ) {
					$output .= '</optgroup>';
				}
				$output .= '</select></label></p>';
				$output .= '</fieldset>';
			}
			// 0.20.0: notes for the organiser, stored in the
			// registrations.member_notes column and shown to admins
			// on the registration edit screen.
			$output .= '<p class="ceam-event-notes"><label>' . esc_html__( 'Notes for the organiser', 'cosplay-event-attendees-manager' ) . '<br><small>' . esc_html__( 'Optional - anything the event organisers should know about this registration. Only administrators see this.', 'cosplay-event-attendees-manager' ) . '</small><br><textarea name="ceam_member_notes[' . absint( $event->id ) . ']" rows="3">' . esc_textarea( $existing_member_notes ) . '</textarea></label></p>';
			$output .= '<p><button type="submit" name="ceam_submit_registration" value="1">' . esc_html( sprintf( __( 'Save registration for %s', 'cosplay-event-attendees-manager' ), $event->title ) ) . '</button></p>';
			$output .= '</form>' . $event_files_html . $event_gallery_html . '</div></div>';
		}

		// Item 3 (live inspection): an event whose registration window has not opened yet (or has already closed) used to vanish from this page without a word. Show it with the reason, so members can see when registration opens instead of wondering why the event is missing.
		$rendered_ids = array_map( 'intval', wp_list_pluck( $events, 'id' ) );
		$open_events  = $wpdb->get_results( "SELECT * FROM {$tables['events']} WHERE status = 'open' AND (start_date IS NOT NULL OR end_date IS NOT NULL) ORDER BY start_date ASC, id ASC" );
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
			// 0.28.0 (Layout A): the same row shape as the
			// registrable events - head with the name and the
			// dates/venue line, then the reason - with no
			// button and no status chip (registration is not
			// open, so a chip would mislead).
			$open_meta = $this->event_row_meta( $open_event );
			$output .= '<div class="ceam-event-row" id="ceam-event-' . absint( $open_event->id ) . '"><div class="ceam-event-row-head">' . CEAM_Event_Gallery::render_cover_image( $open_event ) . '<h3 class="ceam-event-row-title">' . esc_html( $open_event->title ) . '</h3>' . ( '' !== $open_meta ? '<p class="ceam-event-row-meta">' . esc_html( $open_meta ) . '</p>' : '' ) . '</div><div class="ceam-event-row-body"><p>' . esc_html( $reason ) . '</p>' . CEAM_Event_Files::render_event_files_for_member( (int) $open_event->id, get_current_user_id() ) . CEAM_Event_Gallery::render_member_gallery_area( (int) $open_event->id, get_current_user_id() ) . '</div></div>';
		}

		$output .= '</div>';

		return $output;
	}

	/**
	 * Render the public events list (0.34.0; archived events
	 * join the Past section in 0.34.2): [ceam_events_public].
	 *
	 * The public counterpart of the member registration list
	 * above, for a public events page any visitor can read -
	 * the site has none today (/events/ is a 404). There is
	 * deliberately no login gate and no member-only data: no
	 * registration buttons, no status chips, and the event
	 * names are plain text, so nothing here points a visitor
	 * at the members-only registration page to dead-end.
	 *
	 * Published events are listed, and the archived ones
	 * too, in the Past section. Every row needs a start
	 * date to be listed - an undated event has nothing to
	 * list it by - and 'draft' events are unpublished,
	 * never shown. An 'archived' event (the frozen
	 * historical-archive records, 0.26.0) is always past
	 * here, whatever its dates say. 0.42.0: undated
	 * (unplanned) events are never public, so they are
	 * excluded here entirely, archived ones included -
	 * before this release an archived row without a
	 * start date could sink into the Past section.
	 * Members see unplanned events instead, in the month
	 * view's "Dates to be confirmed" box.
	 *
	 * Upcoming events come first, soonest first. A published
	 * event is past once its end date - or its start date,
	 * when it has no end date - is before today; past events
	 * sit under their own "Past events" heading, most recent
	 * first across the published and archived rows together,
	 * each clearly marked as past. An archived row with no
	 * usable start date sorts to the end of the Past section
	 * rather than disturbing the dated order. Past events
	 * stay listed and searchable rather than being hidden
	 * (the owner's decision, 2026-12-09). The search box
	 * mirrors the member directory's: a GET parameter
	 * (ceam_event_search) filtered server-side on the event
	 * name and location, across both sections and the
	 * archived rows.
	 *
	 * @return string HTML.
	 */
	public function render_events_public() {
		wp_enqueue_style( 'ceam-public' );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-events-public"><p>' . esc_html__( 'The events list is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$search = isset( $_GET['ceam_event_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_event_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search filter, the same pattern as the member directory's ceam_member_search.

		$sql    = "SELECT * FROM {$tables['events']} WHERE (status IN ('open','closed','archived') AND start_date IS NOT NULL)";
		$args   = array();
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$sql   .= ' AND (title LIKE %s OR location LIKE %s)';
			$args   = array( $like, $like );
		}
		$sql   .= ' ORDER BY start_date ASC, id ASC';
		$events = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the no-search query has no placeholders; the search query is prepared above.

		$today    = current_time( 'Y-m-d' );
		$upcoming = array();
		$past     = array();
		foreach ( (array) $events as $event ) {
			// An archived event is always past on this
			// public list, whatever its dates say (0.34.2):
			// it never joins the upcoming list.
			if ( 'archived' === $event->status ) {
				$past[] = $event;
				continue;
			}
			$last_date = ! empty( $event->end_date ) ? $event->end_date : $event->start_date;
			if ( $last_date < $today ) {
				$past[] = $event;
			} else {
				$upcoming[] = $event;
			}
		}
		// The query arrives soonest-first, which is the
		// upcoming order. The past list reads most recent
		// first across the published and archived rows
		// together, ordered by start date with the newest
		// row first on a tie (the order 0.34.0 got by
		// reversing the query order); a row with no usable
		// start date (a stored zero date) sinks to the end.
		usort(
			$past,
			function ( $a, $b ) {
				$date_a = ( ! empty( $a->start_date ) && '0000-00-00' !== $a->start_date ) ? $a->start_date : '';
				$date_b = ( ! empty( $b->start_date ) && '0000-00-00' !== $b->start_date ) ? $b->start_date : '';
				if ( $date_a === $date_b ) {
					if ( (int) $a->id === (int) $b->id ) {
						return 0;
					}
					return ( (int) $a->id < (int) $b->id ) ? 1 : -1;
				}
				return strcmp( $date_b, $date_a );
			}
		);

		$output  = '<div class="ceam-events-public">';
		$output .= '<form method="get" class="ceam-view-filters"><label>' . esc_html__( 'Search events', 'cosplay-event-attendees-manager' ) . ' <input type="search" name="ceam_event_search" value="' . esc_attr( $search ) . '"></label><button type="submit">' . esc_html__( 'Search', 'cosplay-event-attendees-manager' ) . '</button></form>';

		if ( empty( $upcoming ) && empty( $past ) ) {
			$output .= '<p>' . esc_html__( '' !== $search ? 'No events match your search.' : 'There are no events to show at the moment.', 'cosplay-event-attendees-manager' ) . '</p>';
			return $output . '</div>';
		}

		if ( ! empty( $upcoming ) ) {
			$output .= '<h2 class="ceam-title">' . esc_html__( 'Upcoming events', 'cosplay-event-attendees-manager' ) . '</h2>';
			foreach ( $upcoming as $event ) {
				$output .= $this->public_event_row( $event, false );
			}
		}

		if ( ! empty( $past ) ) {
			$output .= '<h2 class="ceam-title">' . esc_html__( 'Past events', 'cosplay-event-attendees-manager' ) . '</h2>';
			foreach ( $past as $event ) {
				$output .= $this->public_event_row( $event, true );
			}
		}

		$output .= '</div>';
		return $output;
	}

	/**
	 * One event's row in the public list (0.34.0): the Layout
	 * A row head the member registration list uses - the name
	 * as a plain-text heading, then the dates-and-venue line
	 * from event_row_meta() - plus the description where the
	 * event carries one, rendered exactly as the member list
	 * renders it. No status chip and no button: those are
	 * member-only. A past event's row carries a modifier
	 * class (the stylesheet mutes it) and a "Past event"
	 * label, so it reads as finished at a glance.
	 *
	 * 0.46.0: the row also carries the event's cover
	 * image (where one is set) at its top, and its
	 * gallery strip - the approved photos, each
	 * credited - under the description.
	 *
	 * @param object $event   Event row.
	 * @param bool   $is_past Whether the event is past.
	 * @return string HTML.
	 */
	private function public_event_row( $event, $is_past ) {
		$html  = '<div class="ceam-event-row' . ( $is_past ? ' ceam-event-row--past' : '' ) . '">';
		// 0.46.0: the event's cover image, where one is
		// set, at the top of the card.
		$html .= CEAM_Event_Gallery::render_cover_image( $event );
		$html .= '<div class="ceam-event-row-head">';
		$html .= '<h3 class="ceam-event-row-title">' . esc_html( $event->title ) . '</h3>';
		if ( $is_past ) {
			$html .= '<p class="ceam-event-row-status"><span class="ceam-event-past-label">' . esc_html__( 'Past event', 'cosplay-event-attendees-manager' ) . '</span></p>';
		}
		$meta = $this->event_row_meta( $event );
		if ( '' !== $meta ) {
			$html .= '<p class="ceam-event-row-meta">' . esc_html( $meta ) . '</p>';
		}
		$html .= '</div>';
		if ( $event->description ) {
			$html .= '<div class="ceam-event-description">' . wp_kses_post( wpautop( $event->description ) ) . '</div>';
		}
		// 0.46.0: the event's gallery strip - its
		// approved photos, each credited to the member
		// who submitted it. Nothing renders when the
		// event has no approved photos.
		$html .= CEAM_Event_Gallery::render_public_gallery( (int) $event->id );
		$html .= '</div>';
		return $html;
	}

	/**
	 * Whether an event can be voted on (0.43.0).
	 *
	 * Voting attaches to unplanned events only (the
	 * owner's decision, 2026-12-09): the event has no
	 * dates at all and is published - the events table's
	 * 'open' or 'closed' states. A dated, draft or
	 * archived event is never votable, so giving an
	 * event its dates closes its voting by itself.
	 *
	 * @param object $event Event row.
	 * @return bool
	 */
	public static function event_is_votable( $event ) {
		if ( ! $event ) {
			return false;
		}
		return self::event_date_is_empty( isset( $event->start_date ) ? $event->start_date : null )
			&& self::event_date_is_empty( isset( $event->end_date ) ? $event->end_date : null )
			&& in_array( isset( $event->status ) ? $event->status : '', array( 'open', 'closed' ), true );
	}

	/**
	 * Whether an event date value counts as "no date"
	 * (0.43.0): dates are only ever written through the
	 * event save's sanitiser, which stores null for an
	 * empty field; the empty string and the zero date
	 * are treated the same way, defensively.
	 *
	 * @param string|null $value Date value from an event row.
	 * @return bool
	 */
	private static function event_date_is_empty( $value ) {
		return null === $value || '' === $value || '0000-00-00' === $value;
	}

	/**
	 * A stored planned month as its YYYY-MM box key (0.49.0),
	 * or '' when there is none. The event save only ever writes
	 * the first of a real month; anything else in the column is
	 * treated as no month rather than trusted.
	 *
	 * @param string|null $value Stored planned_month.
	 * @return string YYYY-MM, or ''.
	 */
	private static function planned_month_key( $value ) {
		if ( ! $value ) {
			return '';
		}
		$month = DateTime::createFromFormat( '!Y-m-d', (string) $value );
		return $month && $month->format( 'Y-m-d' ) === (string) $value ? $month->format( 'Y-m' ) : '';
	}

	/**
	 * How many members would come to an event (0.43.0).
	 *
	 * @param int $event_id Event ID.
	 * @return int
	 */
	public static function event_vote_count( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['event_votes']} WHERE event_id = %d", $event_id ) );
	}

	/**
	 * Whether a member has said they would come to an
	 * event (0.43.0).
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  WordPress user ID.
	 * @return bool
	 */
	public static function user_has_event_vote( $event_id, $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['event_votes']} WHERE event_id = %d AND user_id = %d LIMIT 1", $event_id, $user_id ) );
	}

	/**
	 * Handle a member's vote on an unplanned event
	 * (0.43.0).
	 *
	 * The group suggestion handler's pattern: the
	 * handler runs on init, checks the nonce, and leaves
	 * its result in a per-user transient the month view
	 * renders on the next page load - the handler then
	 * redirects back to the page the form was sent
	 * from, using the URL the form itself carries
	 * (0.45.1). One vote per member per event: casting
	 * inserts the member's row (the table's unique key
	 * makes a duplicate impossible), withdrawing
	 * deletes only their own row. A vote is accepted
	 * only for a votable event - unplanned and
	 * published; anything else is refused with a plain
	 * notice, and the stored votes of an event that has
	 * since been given dates are kept, just unreachable
	 * from the form.
	 *
	 * @return void
	 */
	public function handle_event_vote() {
		if ( ! isset( $_POST['ceam_event_vote'] ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['ceam_event_vote_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_event_vote_nonce'] ) ), 'ceam_event_vote' ) ) {
			return;
		}
		$user_id  = get_current_user_id();
		$event_id = isset( $_POST['ceam_event_id'] ) ? absint( $_POST['ceam_event_id'] ) : 0;
		$action   = sanitize_text_field( wp_unslash( $_POST['ceam_event_vote'] ) );

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			$this->leave_vote_result( $user_id, 'error', __( 'Voting is unavailable at the moment. Please try again later.', 'cosplay-event-attendees-manager' ) );
			$this->redirect_back_from_vote();
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$event  = $event_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) ) : null;

		if ( ! self::event_is_votable( $event ) ) {
			$this->leave_vote_result( $user_id, 'error', __( 'That event cannot be voted on - voting is only open while an event has no dates.', 'cosplay-event-attendees-manager' ) );
			$this->redirect_back_from_vote();
		}

		if ( 'withdraw' === $action ) {
			$wpdb->delete( $tables['event_votes'], array( 'event_id' => $event_id, 'user_id' => $user_id ), array( '%d', '%d' ) );
			$this->leave_vote_result( $user_id, 'success', __( 'Your vote has been withdrawn.', 'cosplay-event-attendees-manager' ) );
		} elseif ( 'cast' === $action ) {
			if ( self::user_has_event_vote( $event_id, $user_id ) ) {
				$this->leave_vote_result( $user_id, 'success', __( 'You have already said you would come to this event.', 'cosplay-event-attendees-manager' ) );
			} else {
				$ok = $wpdb->insert(
					$tables['event_votes'],
					array(
						'event_id'   => $event_id,
						'user_id'    => $user_id,
						'created_at' => current_time( 'mysql' ),
					),
					array( '%d', '%d', '%s' )
				);
				$this->leave_vote_result( $user_id, $ok ? 'success' : 'error', $ok ? __( 'Thank you - your interest has been noted.', 'cosplay-event-attendees-manager' ) : __( 'Your vote could not be saved. Please try again.', 'cosplay-event-attendees-manager' ) );
			}
		} else {
			$this->leave_vote_result( $user_id, 'error', __( 'That vote did not look right. Please try again.', 'cosplay-event-attendees-manager' ) );
		}
		$this->redirect_back_from_vote();
	}

	/**
	 * Leave a vote result in the member's transient for
	 * the month view to render (0.43.0), as the group
	 * suggestion handler leaves its result for the
	 * suggestion form.
	 *
	 * @param int    $user_id Member's user ID.
	 * @param string $type    'success' or 'error'.
	 * @param string $message Plain-text message.
	 * @return void
	 */
	private function leave_vote_result( $user_id, $type, $message ) {
		set_transient( 'ceam_event_vote_result_' . $user_id, array( 'type' => $type, 'message' => $message ), 60 );
	}

	/**
	 * Redirect back to the page the vote form was sent
	 * from (0.43.0). The form carries that page's URL
	 * in a hidden field, and the redirect uses it once
	 * validated as a same-site URL (0.45.1) - relying
	 * on the Referer header alone proved unreliable
	 * and sent members to the home page instead. The
	 * referer, then the home page, remain the fallbacks
	 * when the field is missing or fails validation.
	 *
	 * @return void
	 */
	private function redirect_back_from_vote() {
		$target = '';
		if ( isset( $_POST['ceam_vote_return'] ) ) {
			$target = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['ceam_vote_return'] ) ), '' );
		}
		if ( ! $target ) {
			$target = wp_get_referer();
		}
		wp_safe_redirect( $target ? $target : home_url( '/' ) );
		exit;
	}

	/**
	 * The vote line under one unplanned event in the
	 * month view (0.43.0): how many members would come,
	 * and the member's own state - an "I would come to
	 * this" button, or "You said you would come" with a
	 * Withdraw button. A small POST form per event, no
	 * JavaScript, in the suggestion form's shape. The
	 * form also carries the current page's URL in a
	 * hidden field, so the handler can redirect back
	 * to this page (0.45.1).
	 *
	 * @param object $event     Event row.
	 * @param int    $count     The event's current vote count.
	 * @param bool   $has_voted Whether the viewing member has voted.
	 * @return string HTML.
	 */
	private function event_vote_line( $event, $count, $has_voted ) {
		if ( $count > 0 ) {
			$count_text = sprintf(
				/* translators: %d: number of members who would come. */
				_n( '%d member would come', '%d members would come', $count, 'cosplay-event-attendees-manager' ),
				$count
			);
		} else {
			$count_text = __( 'No members yet', 'cosplay-event-attendees-manager' );
		}

		// The URL of the page being rendered, carried in
		// a hidden field so the handler can send the
		// member back here without relying on the
		// Referer header (0.45.1) - the login box's
		// pattern for the current page's URL.
		$return_url = home_url( '/' );
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$current = esc_url_raw( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
			if ( $current ) {
				$return_url = $current;
			}
		}

		$html  = '<div class="ceam-month-event-vote">';
		$html .= '<span class="ceam-month-event-vote-count">' . esc_html( $count_text ) . '</span> ';
		$html .= '<form class="ceam-event-vote-form" method="post">'
			. wp_nonce_field( 'ceam_event_vote', 'ceam_event_vote_nonce', true, false )
			. '<input type="hidden" name="ceam_event_id" value="' . absint( $event->id ) . '">'
			. '<input type="hidden" name="ceam_vote_return" value="' . esc_url( $return_url ) . '">';
		if ( $has_voted ) {
			$html .= '<span class="ceam-month-event-vote-state">' . esc_html__( 'You said you would come', 'cosplay-event-attendees-manager' ) . '</span> ';
			$html .= '<button type="submit" name="ceam_event_vote" value="withdraw">' . esc_html__( 'Withdraw', 'cosplay-event-attendees-manager' ) . '</button>';
		} else {
			$html .= '<button type="submit" name="ceam_event_vote" value="cast">' . esc_html__( 'I would come to this', 'cosplay-event-attendees-manager' ) . '</button>';
		}
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * Render the members' month-by-month events view
	 * (0.42.0): [ceam_events_by_month].
	 *
	 * The companion to the public list above: where that
	 * list is for visitors, this one is members-only and
	 * looks ahead, in the Event Registration view's
	 * spirit - one box per month-year that has an event,
	 * stating the event's name and linking to its page.
	 * Dated future events (published - the events table's
	 * 'open' and 'closed' states - with a start date
	 * today or later) fill the month boxes, soonest
	 * first. Each event is one line: its name, the
	 * dates-and-venue line the other lists use, and a
	 * "View event" link to the event's row on the member
	 * registration page (the row carries the
	 * ceam-event-<id> anchor the Amend links use, and the
	 * page is found by its shortcode, as the dashboard
	 * and My Registrations links already do; if the site
	 * has no such page, the lines carry no link).
	 *
	 * Unplanned events (no exact dates) are never
	 * public, but members can see them here. 0.49.0: one
	 * with a current or future planned month sits in that
	 * month's box after the dated events, labelled "Exact
	 * dates to be confirmed"; one with no month, or a
	 * planned month that has passed, closes the view in a
	 * "Dates to be confirmed" box:
	 * name and location only, no dates and no
	 * registration link, because there is nothing to
	 * register for until dates are set. Under each one
	 * sits its vote line (0.43.0): how many members
	 * would come, and the member's own "I would come to
	 * this" button - or their voted state with a
	 * Withdraw button. Draft and archived events never
	 * appear in this view.
	 *
	 * @return string HTML.
	 */
	public function render_events_by_month() {
		wp_enqueue_style( 'ceam-public' );
		if ( ! is_user_logged_in() ) {
			return '<div class="ceam-events-by-month">' . CEAM_Login_Box::render( __( 'Please log in to see upcoming events.', 'cosplay-event-attendees-manager' ) ) . '</div>';
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-events-by-month"><p>' . esc_html__( 'The events list is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$today  = current_time( 'Y-m-d' );

		$dated = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$tables['events']}
				WHERE status IN ('open','closed') AND start_date IS NOT NULL AND start_date >= %s
				ORDER BY start_date ASC, id ASC",
				$today
			)
		);

		$unplanned = $wpdb->get_results(
			"SELECT * FROM {$tables['events']}
			WHERE status IN ('open','closed') AND start_date IS NULL AND end_date IS NULL
			ORDER BY title ASC, id ASC"
		);

		$registration_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_event_registration' );

		$output = '<div class="ceam-events-by-month">';

		// The result of the member's last vote, left in a
		// transient by handle_event_vote() (0.43.0), as the
		// group suggestion form renders its result.
		$vote_msg = get_transient( 'ceam_event_vote_result_' . get_current_user_id() );
		if ( $vote_msg ) {
			delete_transient( 'ceam_event_vote_result_' . get_current_user_id() );
			$type  = is_array( $vote_msg ) && isset( $vote_msg['type'] ) ? $vote_msg['type'] : 'info';
			$text  = is_array( $vote_msg ) && isset( $vote_msg['message'] ) ? $vote_msg['message'] : $vote_msg;
			$class = 'error' === $type ? 'ceam-notice-error' : 'ceam-notice-success';
			$role  = 'error' === $type ? 'alert' : 'status';
			$output .= '<div class="ceam-notice ' . $class . '" role="' . $role . '"><p>' . esc_html( $text ) . '</p></div>';
		}

		if ( empty( $dated ) && empty( $unplanned ) ) {
			$output .= '<p>' . esc_html__( 'No upcoming events are listed yet.', 'cosplay-event-attendees-manager' ) . '</p>';
			return $output . '</div>';
		}

		// 0.49.0: vote counts and the viewing member's own
		// votes for every unplanned event, wherever it sits,
		// in one query each (0.43.0).
		$vote_counts = array();
		$my_votes    = array();
		if ( ! empty( $unplanned ) ) {
			$unplanned_ids = array_map( 'absint', wp_list_pluck( $unplanned, 'id' ) );
			$id_list       = implode( ',', $unplanned_ids );
			foreach ( (array) $wpdb->get_results( "SELECT event_id, COUNT(*) AS votes FROM {$tables['event_votes']} WHERE event_id IN ({$id_list}) GROUP BY event_id" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
				$vote_counts[ (int) $row->event_id ] = (int) $row->votes;
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT event_id FROM {$tables['event_votes']} WHERE user_id = %d AND event_id IN ({$id_list})", get_current_user_id() ) ) as $voted_id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded; the user ID is prepared.
				$my_votes[ (int) $voted_id ] = true;
			}
		}

		// 0.49.0: dated events and planned-month events share
		// a month box. The current month is the site timezone's
		// month (current_time), so an event planned for this
		// month stays in this month's box all month. A planned
		// month that has passed, and an event with no month at
		// all, close the view in Dates to be confirmed, so
		// neither ever disappears.
		$this_month = current_time( 'Y-m' );
		$boxes      = array();
		foreach ( (array) $dated as $event ) {
			$month_key = substr( (string) $event->start_date, 0, 7 );
			if ( ! isset( $boxes[ $month_key ] ) ) {
				$boxes[ $month_key ] = array( 'dated' => array(), 'planned' => array() );
			}
			$boxes[ $month_key ]['dated'][] = $event;
		}
		$unconfirmed = array();
		foreach ( (array) $unplanned as $event ) {
			$month_key = self::planned_month_key( isset( $event->planned_month ) ? $event->planned_month : null );
			if ( '' !== $month_key && $month_key >= $this_month ) {
				if ( ! isset( $boxes[ $month_key ] ) ) {
					$boxes[ $month_key ] = array( 'dated' => array(), 'planned' => array() );
				}
				$boxes[ $month_key ]['planned'][] = $event;
			} else {
				$unconfirmed[] = $event;
			}
		}
		ksort( $boxes );

		foreach ( $boxes as $month_key => $box ) {
			$output .= '<div class="ceam-month-box"><h2 class="ceam-title">' . esc_html( date_i18n( 'F Y', strtotime( $month_key . '-01 12:00:00' ) ) ) . '</h2><ul class="ceam-month-events">';
			// Dated events first, in date order from the query.
			foreach ( $box['dated'] as $event ) {
				$output .= '<li class="ceam-month-event">';
				$output .= '<span class="ceam-month-event-name">' . esc_html( $event->title ) . '</span>';
				$meta = $this->event_row_meta( $event );
				if ( '' !== $meta ) {
					$output .= ' <span class="ceam-month-event-meta">' . esc_html( $meta ) . '</span>';
				}
				if ( $registration_url ) {
					$output .= ' <a class="ceam-month-event-link" href="' . esc_url( $registration_url . '#ceam-event-' . absint( $event->id ) ) . '">' . esc_html__( 'View event', 'cosplay-event-attendees-manager' ) . '</a>';
				}
				$output .= '</li>';
			}
			// Then planned events, alphabetical from the query,
			// labelled and carrying the existing vote control.
			// No registration link: there is nothing to register
			// for until exact dates are set.
			foreach ( $box['planned'] as $event ) {
				$output .= '<li class="ceam-month-event"><span class="ceam-month-event-name">' . esc_html( $event->title ) . '</span>';
				$output .= ' <span class="ceam-month-event-meta">' . esc_html__( 'Exact dates to be confirmed', 'cosplay-event-attendees-manager' ) . ( ! empty( $event->location ) ? ' - ' . esc_html( $event->location ) : '' ) . '</span>';
				$output .= $this->event_vote_line( $event, isset( $vote_counts[ (int) $event->id ] ) ? $vote_counts[ (int) $event->id ] : 0, ! empty( $my_votes[ (int) $event->id ] ) );
				$output .= '</li>';
			}
			$output .= '</ul></div>';
		}

		if ( ! empty( $unconfirmed ) ) {
			$output .= '<div class="ceam-month-box ceam-month-box--unplanned"><h2 class="ceam-title">' . esc_html__( 'Dates to be confirmed', 'cosplay-event-attendees-manager' ) . '</h2>';
			$output .= '<p class="ceam-month-note">' . esc_html__( 'Registration opens once dates are set.', 'cosplay-event-attendees-manager' ) . '</p>';
			$output .= '<ul class="ceam-month-events">';
			foreach ( $unconfirmed as $event ) {
				$output .= '<li class="ceam-month-event"><span class="ceam-month-event-name">' . esc_html( $event->title ) . '</span>';
				$month_key = self::planned_month_key( isset( $event->planned_month ) ? $event->planned_month : null );
				if ( '' !== $month_key ) {
					// A planned month that has passed still names
					// its month here, rather than disappearing.
					$output .= ' <span class="ceam-month-event-meta">' . esc_html( sprintf(
						/* translators: %s: planned month and year, for example December 2027. */
						__( 'Planned: %s', 'cosplay-event-attendees-manager' ),
						date_i18n( 'F Y', strtotime( $month_key . '-01 12:00:00' ) )
					) ) . ( ! empty( $event->location ) ? ' - ' . esc_html( $event->location ) : '' ) . '</span>';
				} elseif ( ! empty( $event->location ) ) {
					$output .= ' <span class="ceam-month-event-meta">' . esc_html( $event->location ) . '</span>';
				}
				$output .= $this->event_vote_line( $event, isset( $vote_counts[ (int) $event->id ] ) ? $vote_counts[ (int) $event->id ] : 0, ! empty( $my_votes[ (int) $event->id ] ) );
				$output .= '</li>';
			}
			$output .= '</ul></div>';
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
		// for this event does not count against them. 0.20.0: the
		// lookup covers pending registrations too, so a member
		// amending a pending request is not blocked by their own
		// inactive allocation.
		$event_id = $slots ? (int) $slots[0]->event_id : 0;
		$own_registration_id = $event_id ? (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d AND status IN ('confirmed','pending_approval')",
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
	 * Handle one costume photo upload (0.24.0, Stage 7, Q5).
	 *
	 * Modelled on the profile image upload
	 * (CEAM_Member_Portal::handle_profile_image_upload()): the
	 * same 5 MB limit and the same JPG/PNG/WebP types. The file
	 * input is nested (ceam_costume_image[event][slot]), so the
	 * per-slot entry is rebuilt into the flat shape
	 * media_handle_upload() expects.
	 *
	 * @param int $event_id Event ID.
	 * @param int $slot_id Slot (activity) ID.
	 * @return int|WP_Error Attachment ID, 0 when no file was
	 *                      chosen for this slot, WP_Error when a
	 *                      chosen file could not be accepted.
	 */
	private function handle_costume_upload( $event_id, $slot_id ) {
		if ( empty( $_FILES['ceam_costume_image']['name'][ $event_id ][ $slot_id ] ) ) {
			return 0;
		}
		$files      = $_FILES['ceam_costume_image']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file array is passed to media_handle_upload(), which validates it.
		$error_code = isset( $files['error'][ $event_id ][ $slot_id ] ) ? (int) $files['error'][ $event_id ][ $slot_id ] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_NO_FILE === $error_code ) {
			return 0;
		}
		if ( UPLOAD_ERR_OK !== $error_code ) {
			return new WP_Error( 'ceam_costume_upload', __( 'The costume photo upload failed.', 'cosplay-event-attendees-manager' ) );
		}
		$max_image_size = 5 * MB_IN_BYTES;
		if ( ! empty( $files['size'][ $event_id ][ $slot_id ] ) && (int) $files['size'][ $event_id ][ $slot_id ] > $max_image_size ) {
			return new WP_Error( 'ceam_costume_upload', __( 'The costume photo is too large.', 'cosplay-event-attendees-manager' ) );
		}
		$_FILES['ceam_costume_file'] = array(
			'name'     => $files['name'][ $event_id ][ $slot_id ],
			'type'     => isset( $files['type'][ $event_id ][ $slot_id ] ) ? $files['type'][ $event_id ][ $slot_id ] : '',
			'tmp_name' => isset( $files['tmp_name'][ $event_id ][ $slot_id ] ) ? $files['tmp_name'][ $event_id ][ $slot_id ] : '',
			'error'    => $error_code,
			'size'     => isset( $files['size'][ $event_id ][ $slot_id ] ) ? (int) $files['size'][ $event_id ][ $slot_id ] : 0,
		);
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$upload = media_handle_upload( 'ceam_costume_file', 0 );
		unset( $_FILES['ceam_costume_file'] );
		if ( is_wp_error( $upload ) ) {
			return $upload;
		}
		$mime = get_post_mime_type( $upload );
		if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return (int) $upload;
		}
		wp_delete_attachment( $upload, true );
		return new WP_Error( 'ceam_costume_upload', __( 'The costume photo must be a JPG, PNG or WebP image.', 'cosplay-event-attendees-manager' ) );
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

		// 0.20.0: only CA Members may register. This is checked
		// here as well as in render_registration(), so a save posted
		// directly (without the form) is refused too. 0.21.0: an
		// inactive member gets their own message, not the role one.
		if ( ! self::user_can_register( $user_id ) ) {
			if ( CEAM_Members::is_member_inactive( $user_id ) ) {
				$this->set_result( 'error', __( 'Your membership is currently inactive, so this registration was not saved.', 'cosplay-event-attendees-manager' ) );
				return;
			}
			$this->set_result( 'error', __( 'Event registration is for Cosplay Allstars members. Your account does not hold the CA Member role, so this registration was not saved.', 'cosplay-event-attendees-manager' ) );
			return;
		}

		$event_ids = isset( $_POST['ceam_events'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ceam_events'] ) ) ) ) ) : array();
		sort( $event_ids, SORT_NUMERIC );

		if ( empty( $event_ids ) ) {
			$this->set_result( 'error', __( 'Select at least one event before saving.', 'cosplay-event-attendees-manager' ) );
			return;
		}

		$slots_input = isset( $_POST['ceam_slots'] ) ? (array) wp_unslash( $_POST['ceam_slots'] ) : array();
		$chars_input = isset( $_POST['ceam_characters'] ) ? (array) wp_unslash( $_POST['ceam_characters'] ) : array();
		$roles_input = isset( $_POST['ceam_attendee_role'] ) ? (array) wp_unslash( $_POST['ceam_attendee_role'] ) : array();
		$notes_input = isset( $_POST['ceam_member_notes'] ) ? (array) wp_unslash( $_POST['ceam_member_notes'] ) : array();
		$costume_remove_input = isset( $_POST['ceam_costume_remove'] ) ? (array) wp_unslash( $_POST['ceam_costume_remove'] ) : array();

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );

		// 0.24.0 (Stage 7, Q5): costume photo uploads are handled
		// before the transaction starts. media_handle_upload()
		// writes its own attachment rows, which a rollback of the
		// registration save could not undo anyway; uploading first
		// also means a bad file fails the whole save with a clear
		// message before anything is written. Only files for
		// activities actually ticked in this submission are read.
		$costume_uploads = array();
		if ( self::costume_photos_enabled() && ! empty( $_FILES['ceam_costume_image'] ) ) {
			foreach ( $event_ids as $upload_event_id ) {
				// 0.41.0: a staff registration holds no costume
				// photos either (they are part of attending as
				// a character), so its uploads are not even
				// processed - nothing is written to the Media
				// Library for a form saved as staff.
				if ( isset( $roles_input[ $upload_event_id ] ) && 'staff' === $roles_input[ $upload_event_id ] ) {
					continue;
				}
				$upload_slots = isset( $slots_input[ $upload_event_id ] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $slots_input[ $upload_event_id ] ) ) ) ) : array();
				foreach ( $upload_slots as $upload_slot_id ) {
					$uploaded_id = $this->handle_costume_upload( $upload_event_id, $upload_slot_id );
					if ( is_wp_error( $uploaded_id ) ) {
						$this->set_result( 'error', __( 'A costume photo could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB. No changes have been saved.', 'cosplay-event-attendees-manager' ) );
						return;
					}
					if ( $uploaded_id > 0 ) {
						$costume_uploads[ $upload_event_id ][ $upload_slot_id ] = $uploaded_id;
					}
				}
			}
		}

		$wpdb->query( 'START TRANSACTION' );
		$error = '';
		// 0.20.0: the status each saved registration ended up
		// with, for the confirmation message. The summary itself
		// is built after the commit by build_combined_summary(),
		// so it covers every current registration, not just the
		// ones in this submission.
		$saved_statuses = array();
		// 0.23.0 (Stage 6, Q3): what each saved event's admin
		// alert should say - a new registration (including a
		// re-registration of a withdrawn one) or an amendment of
		// a live one. The alerts themselves are sent after the
		// commit below, never inside the transaction.
		$mail_events = array();
		// 0.28.0 (Layout A): the event a save was attempted for,
		// so the result message can be delivered back at that
		// event's row (see set_result()).
		$attempted_event_id = 0;

		foreach ( $event_ids as $event_id ) {
			$attempted_event_id = $event_id;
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

			// 0.42.0: an unplanned event (both dates empty)
			// is not registrable. It never appears in the
			// registration list, and a directly posted save
			// against it is refused here too.
			if ( empty( $event->start_date ) && empty( $event->end_date ) ) {
				$error = __( 'One of the selected events has no dates yet, so registration is not open for it. No changes have been saved.', 'cosplay-event-attendees-manager' );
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
			// 0.20.0: the status is read too, because it decides what
			// the registration ends up as - a member re-save must
			// never confirm a registration on its own. Only a
			// registration that is already confirmed stays confirmed;
			// a new registration, a pending one being amended, and a
			// withdrawn one being re-registered all end up as
			// pending_approval, so an administrator approves them.
			$existing_registration = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, status FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d FOR UPDATE",
					$event_id,
					$user_id
				)
			);
			$registration_id = $existing_registration ? (int) $existing_registration->id : 0;
			$existing_status = $existing_registration ? $existing_registration->status : '';
			$new_status      = ( 'confirmed' === $existing_status ) ? 'confirmed' : 'pending_approval';
			$member_notes    = isset( $notes_input[ $event_id ] ) ? sanitize_textarea_field( $notes_input[ $event_id ] ) : '';
			// 0.41.0: the member's role for this event. A staff
			// registration carries no characters: the validation
			// loop below and the allocation writes at the end
			// both run over $character_dates, which is empty
			// for staff, so character picks submitted with a
			// staff save are ignored - and the rebuild's
			// delete further down has already cleared any
			// allocations the registration previously held.
			// Anything other than the exact 'staff' value is a
			// character registration, as before this release.
			$attendee_role   = isset( $roles_input[ $event_id ] ) && 'staff' === $roles_input[ $event_id ] ? 'staff' : 'character';
			$is_staff        = 'staff' === $attendee_role;
			$date_characters = array();
			$character_dates = $is_staff ? array() : $slots_by_date;

			foreach ( $character_dates as $date => $date_slots ) {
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
				// 0.28.0: a Reserved character can only be newly
				// claimed by its assigned member. An allocation
				// this registration already holds for this date
				// may stay (Simon's Q2) - that exact case is
				// looked for before refusing.
				if ( CEAM_Character_Admin::reserved_blocked_for( $character, $user_id ) ) {
					$already_held = $registration_id ? (int) $wpdb->get_var( $wpdb->prepare(
						"SELECT id FROM {$tables['daily_allocations']} WHERE registration_id = %d AND allocation_date = %s AND character_id = %d LIMIT 1",
						$registration_id,
						$date,
						$character_id
					) ) : 0;
					if ( ! $already_held ) {
						$error = __( 'One of the selected characters is reserved for another member. Choose another character. No changes have been saved.', 'cosplay-event-attendees-manager' );
						break 2;
					}
				}
				// Kept from the validation loop; the confirmation
				// summary now reads the saved rows back (see
				// build_combined_summary()), so it always covers
				// every current registration.
				$date_characters[ $date ] = $character;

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

			// 0.24.0 (Stage 7, Q5): costume photos live on the
			// registration slot rows this save deletes and rebuilds
			// just below, so read them first; the rebuild carries
			// each photo over unless it was replaced by a new
			// upload or the member ticked Remove.
			$previous_costume_images = array();
			if ( $registration_id ) {
				$previous_costume_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT slot_id, costume_image_id FROM {$tables['registration_slots']} WHERE registration_id = %d",
						$registration_id
					)
				);
				foreach ( $previous_costume_rows as $previous_costume_row ) {
					$previous_costume_images[ (int) $previous_costume_row->slot_id ] = (int) $previous_costume_row->costume_image_id;
				}
			}

			if ( $registration_id ) {
				$wpdb->update(
					$tables['registrations'],
					array( 'status' => $new_status, 'member_notes' => $member_notes, 'attendee_role' => $attendee_role, 'updated_at' => $now ),
					array( 'id' => $registration_id ),
					array( '%s', '%s', '%s', '%s' ),
					array( '%d' )
				);
				$wpdb->delete( $tables['registration_slots'], array( 'registration_id' => $registration_id ), array( '%d' ) );
				$wpdb->delete( $tables['daily_allocations'], array( 'registration_id' => $registration_id ), array( '%d' ) );
			} else {
				$inserted = $wpdb->insert(
					$tables['registrations'],
					array(
						'event_id'      => $event_id,
						'user_id'       => $user_id,
						'status'        => $new_status,
						'member_notes'  => $member_notes,
						'attendee_role' => $attendee_role,
						'created_at'    => $now,
						'updated_at'    => $now,
					),
					array( '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
				);
				if ( false === $inserted ) {
					$error = __( 'The registration could not be created. No changes have been saved.', 'cosplay-event-attendees-manager' );
					break;
				}
				$registration_id = (int) $wpdb->insert_id;
			}

			foreach($field_values as $field_id=>$field_value){$saved=$wpdb->query($wpdb->prepare("INSERT INTO {$tables['field_responses']} (registration_id,event_field_id,response_value,created_at,updated_at) VALUES (%d,%d,%s,%s,%s) ON DUPLICATE KEY UPDATE response_value=VALUES(response_value),updated_at=VALUES(updated_at)",$registration_id,$field_id,$field_value,$now,$now));if(false===$saved){$error=__('Event question responses could not be saved.','cosplay-event-attendees-manager');break 2;}}
			foreach ( $locked_slots as $slot ) {
				// 0.24.0 (Stage 7, Q5): the costume photo for this
				// activity - a new upload wins, then an explicit
				// Remove, then the photo carried over from the
				// previous save. Removing only clears the reference;
				// the file stays in the Media Library, exactly as
				// removing a profile image behaves.
				$costume_image_id = isset( $previous_costume_images[ (int) $slot->id ] ) ? $previous_costume_images[ (int) $slot->id ] : 0;
				if ( ! empty( $costume_remove_input[ $event_id ][ (int) $slot->id ] ) ) {
					$costume_image_id = 0;
				}
				if ( isset( $costume_uploads[ $event_id ][ (int) $slot->id ] ) ) {
					$costume_image_id = $costume_uploads[ $event_id ][ (int) $slot->id ];
				}
				// 0.41.0: a staff registration stores no costume
				// photo links either - the photos are part of
				// attending as a character. The files stay in
				// the Media Library, exactly as a Remove
				// behaves; only the link is dropped.
				if ( $is_staff ) {
					$costume_image_id = 0;
				}
				$inserted = $wpdb->insert(
					$tables['registration_slots'],
					array(
						'registration_id' => $registration_id,
						'slot_id'         => (int) $slot->id,
						'status'          => 'attending',
						'costume_image_id' => $costume_image_id,
						'created_at'      => $now,
						'updated_at'      => $now,
					),
					array( '%d', '%d', '%s', '%d', '%s', '%s' )
				);
				if ( false === $inserted ) {
					$error = __( 'Attendance activities could not be saved. No changes have been saved.', 'cosplay-event-attendees-manager' );
					break 2;
				}
			}

			// 0.41.0: for a staff registration $character_dates
			// is empty, so this loop writes no allocations -
			// the staff member attends without a character.
			foreach ( $character_dates as $date => $date_slots ) {
				$character_id = absint( $chars_input[ $event_id ][ $date ] );
				// 0.20.0: only a confirmed registration holds an active
				// allocation. A pending registration records the
				// requested character as an inactive allocation, so it
				// does not count against the allocation limit and does
				// not show in the event character list until an
				// administrator approves it - but the member can still
				// see what they asked for.
				$inserted = $wpdb->insert(
					$tables['daily_allocations'],
					array(
						'registration_id' => $registration_id,
						'event_id'        => $event_id,
						'allocation_date' => $date,
						'character_id'    => $character_id,
						'user_id'         => $user_id,
						'status'          => ( 'confirmed' === $new_status ) ? 'active' : 'inactive',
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

			$saved_statuses[] = $new_status;
			$mail_events[]    = array(
				'event_id' => $event_id,
				'action'   => ( $existing_registration && 'withdrawn' !== $existing_status ) ? 'amended' : 'registered',
			);
		}

		if ( $error ) {
			$wpdb->query( 'ROLLBACK' );
			$this->set_result( 'error', $error, '', $attempted_event_id );
			return;
		}

		$wpdb->query( 'COMMIT' );

		// 0.23.0 (Stage 6, Q3): tell the admin recipient about
		// each registration saved here. This runs after the
		// commit and before set_result() (which exits), so a
		// failed save sends nothing and a mail problem cannot
		// affect the save. There is deliberately no receipt
		// email to the member (Q1: No).
		foreach ( $mail_events as $mail_event ) {
			CEAM_Mail::notify_admin_registration( $user_id, $mail_event['event_id'], $mail_event['action'] );
		}

		// 0.20.0: the message says whether anything is still
		// awaiting approval; the summary lists what was saved.
		$has_pending   = in_array( 'pending_approval', $saved_statuses, true );
		$has_confirmed = in_array( 'confirmed', $saved_statuses, true );
		if ( $has_pending && ! $has_confirmed ) {
			$message = __( 'Your event registration has been saved and is awaiting approval.', 'cosplay-event-attendees-manager' );
		} elseif ( $has_confirmed && ! $has_pending ) {
			$message = __( 'Your event registration has been saved.', 'cosplay-event-attendees-manager' );
		} else {
			$message = __( 'Your event registrations have been saved. Some are awaiting approval.', 'cosplay-event-attendees-manager' );
		}
		// 0.20.0 fix: the summary covers ALL of the member's
		// current registrations (Simon's decision, 2026-12-06),
		// not only the event(s) in this submission - saving a
		// second event no longer replaces the first event's
		// summary with one that mentions only the second. The
		// just-saved event(s) come first. The same HTML goes to
		// the AJAX modal and the non-AJAX fallback notice, which
		// both read it from set_result().
		$this->set_result( 'success', $message, $this->build_combined_summary( $user_id, $event_ids ), $event_ids[0] );
	}

	/**
	 * Summary of one saved registration (0.20.0, Stage 3).
	 *
	 * Event, status, and per date the character and the activities.
	 * Every value is escaped here, so the result is safe to output
	 * as HTML in the confirmation modal and the fallback notice.
	 *
	 * @param object $event Event row.
	 * @param string $status Resulting registration status.
	 * @param array  $slots_by_date Slots grouped by date.
	 * @param array  $date_characters Character row per date.
	 * @param string $attendee_role Attendee role (0.41.0): a
	 *                              'staff' registration's dates
	 *                              read "Attending as staff".
	 * @return string
	 */
	private function build_registration_summary( $event, $status, $slots_by_date, $date_characters, $attendee_role = 'character' ) {
		$html  = '<div class="ceam-registration-summary"><h3>' . esc_html( $event->title ) . '</h3>';
		$html .= '<p><strong>' . esc_html( CEAM_Registration_Views::status_label( $status ) ) . '</strong></p>';
		foreach ( $slots_by_date as $date => $date_slots ) {
			$character = isset( $date_characters[ $date ] ) ? $date_characters[ $date ] : null;
			// 0.41.0: a staff registration has no character on
			// any date by design, so its summary line says so
			// instead of reading "Character not selected".
			$character_label = 'staff' === $attendee_role ? __( 'Attending as staff', 'cosplay-event-attendees-manager' ) : ( $character ? $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) : __( 'Character not selected', 'cosplay-event-attendees-manager' ) );
			$html .= '<p><strong>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) ) ) . ':</strong> ' . esc_html( $character_label ) . '</p><ul>';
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
				$html .= '<li>' . esc_html( $label ) . '</li>';
			}
			$html .= '</ul>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Combined confirmation summary (0.20.0 fix, Simon's decision
	 * 2026-12-06).
	 *
	 * One build_registration_summary() block for every current
	 * registration the member holds - every event, excluding
	 * withdrawn registrations - with the just-saved event(s)
	 * first and the rest in event-date order. Called after the
	 * save transaction commits, so the blocks are read back from
	 * what was actually written and always match My
	 * Registrations.
	 *
	 * @param int   $user_id            Member's WordPress user ID.
	 * @param array $priority_event_ids Event IDs saved in this
	 *                                  submission, shown first.
	 * @return string Summary HTML ('' when the member somehow
	 *                has no current registrations).
	 */
	private function build_combined_summary( $user_id, $priority_event_ids = array() ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$registrations = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id AS registration_id, r.status AS registration_status, r.attendee_role AS attendee_role, e.*
				FROM {$tables['registrations']} r
				JOIN {$tables['events']} e ON e.id = r.event_id
				WHERE r.user_id = %d AND r.status <> 'withdrawn'
				ORDER BY e.start_date, e.title",
				$user_id
			)
		);
		if ( ! $registrations ) {
			return '';
		}
		// Just-saved events first, in submission order; the rest
		// keep the query's event-date order.
		$priority = array_map( 'absint', (array) $priority_event_ids );
		$ordered  = array();
		foreach ( $priority as $priority_event_id ) {
			foreach ( $registrations as $key => $registration ) {
				if ( (int) $registration->id === $priority_event_id ) {
					$ordered[] = $registration;
					unset( $registrations[ $key ] );
				}
			}
		}
		$ordered = array_merge( $ordered, array_values( $registrations ) );

		$html = '';
		foreach ( $ordered as $registration ) {
			$registration_id = (int) $registration->registration_id;
			$slots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT s.* FROM {$tables['registration_slots']} rs
					JOIN {$tables['slots']} s ON s.id = rs.slot_id
					WHERE rs.registration_id = %d AND rs.status = 'attending'
					ORDER BY s.slot_date, s.sort_order, s.id",
					$registration_id
				)
			);
			$slots_by_date = array();
			foreach ( $slots as $slot ) {
				$slots_by_date[ $slot->slot_date ][] = $slot;
			}
			// The allocation join has no status filter, matching
			// My Registrations: a pending registration shows the
			// character it asked for (its allocation is inactive
			// until approved). A date whose character was deleted
			// is left unset, so the block reads "Character not
			// selected" for it.
			$allocations = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT da.allocation_date, c.character_name, c.franchise
					FROM {$tables['daily_allocations']} da
					LEFT JOIN {$tables['characters']} c ON c.id = da.character_id
					WHERE da.registration_id = %d",
					$registration_id
				)
			);
			$date_characters = array();
			foreach ( $allocations as $allocation ) {
				if ( '' !== (string) $allocation->character_name ) {
					$date_characters[ $allocation->allocation_date ] = $allocation;
				}
			}
			$html .= $this->build_registration_summary( $registration, $registration->registration_status, $slots_by_date, $date_characters, isset( $registration->attendee_role ) ? $registration->attendee_role : 'character' );
		}
		return $html;
	}

	/**
	 * Store a one-request result message.
	 *
	 * 0.20.0: a successful save also carries the registration
	 * summary HTML (built by build_registration_summary() from
	 * escaped values), so the confirmation shows what was saved
	 * instead of a single generic sentence.
	 *
	 * @param string $type Message type.
	 * @param string $message Message.
	 * @param string $summary Registration summary HTML, success only.
	 * @return void
	 */
	private function set_result( $type, $message, $summary = '', $event_id = 0 ) {
		if ( wp_doing_ajax() ) {
			if ( 'success' === $type ) {
				// 0.28.3: also store the result transient on the
				// AJAX success path. The JavaScript redirects to
				// the saved event's row after the confirmation
				// modal, and the landing page renders the in-row
				// notice from this transient (take_result());
				// without it, JavaScript users never saw the
				// notice inside the row as designed.
				set_transient( 'ceam_registration_result_' . get_current_user_id(), array( 'type' => $type, 'message' => $message, 'summary' => $summary, 'event_id' => (int) $event_id ), 60 );
				wp_send_json_success( array( 'message' => $message, 'summary' => $summary, 'event_id' => (int) $event_id ) );
			}
			wp_send_json_error( array( 'message' => $message, 'event_id' => (int) $event_id ) );
		}
		set_transient( 'ceam_registration_result_' . get_current_user_id(), array( 'type' => $type, 'message' => $message, 'summary' => $summary, 'event_id' => (int) $event_id ), 60 );
		// 0.28.0 (Layout A): the non-JavaScript return lands on
		// the saved event's row, not just the top of the page.
		$redirect = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		if ( $event_id ) {
			$redirect = strtok( $redirect, '#' ) . '#ceam-event-' . (int) $event_id;
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Take the stored one-request result, if any (0.28.0).
	 *
	 * Split out of get_result_markup() so render_registration()
	 * can place the notice inside the saved event's row
	 * (Layout A) instead of always at the top of the page.
	 *
	 * @return array|null Result array (type, message, summary,
	 *                    event_id), or null when there is none.
	 */
	private function take_result() {
		$result = get_transient( 'ceam_registration_result_' . get_current_user_id() );
		if ( empty( $result ) || ! is_array( $result ) ) {
			return null;
		}
		delete_transient( 'ceam_registration_result_' . get_current_user_id() );
		return $result;
	}

	/**
	 * The notice HTML for a stored result (0.28.0).
	 *
	 * @param array $result Result from take_result().
	 * @return string
	 */
	private function result_markup( $result ) {
		$class = 'success' === $result['type'] ? 'ceam-notice-success' : 'ceam-notice-error';
		$html  = '<div class="ceam-notice ' . esc_attr( $class ) . '" role="alert"><p>' . esc_html( $result['message'] ) . '</p>';
		if ( ! empty( $result['summary'] ) ) {
			$html .= wp_kses_post( $result['summary'] );
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Get a registration result message.
	 *
	 * @return string
	 */
	private function get_result_markup() {
		$result = $this->take_result();
		return $result ? $this->result_markup( $result ) : '';
	}
}
