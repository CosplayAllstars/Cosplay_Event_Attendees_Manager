<?php
/**
 * Attendance-activity character rule administration.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Slot_Character_Rule_Admin {

	/**
	 * Register activity character rule administration.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_save_slot_character_rule', array( $this, 'save_rule' ) );
		add_action( 'admin_post_ceam_delete_slot_character_rule', array( $this, 'delete_rule' ) );
	}

	/**
	 * Add the submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_submenu_page(
			'ceam-dashboard',
			__( 'Activity character rules', 'cosplay-event-attendees-manager' ),
			__( 'Activity character rules', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-slot-character-rules',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render event/slot selection and character rule controls.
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
		$slot_id  = isset( $_GET['slot_id'] ) ? absint( $_GET['slot_id'] ) : 0;
		$events   = $wpdb->get_results( "SELECT id, title FROM {$tables['events']} ORDER BY start_date DESC, id DESC" );
		$event    = null;
		$slot     = null;
		$slots    = array();

		if ( $event_id ) {
			$event = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) );
			if ( $event ) {
				$slots = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$tables['slots']} WHERE event_id = %d ORDER BY slot_date ASC, sort_order ASC, id ASC",
						$event_id
					)
				);
			} else {
				$event_id = 0;
			}
		}

		if ( $event && $slot_id ) {
			$slot = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$tables['slots']} WHERE id = %d AND event_id = %d",
					$slot_id,
					$event_id
				)
			);
			if ( ! $slot ) {
				$slot_id = 0;
			}
		}

		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Activity character rules', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><?php esc_html_e( 'Set character availability, allocation limits and wanted status for an individual activity. Any setting left as Inherit uses the character catalogue default.', 'cosplay-event-attendees-manager' ); ?></p>

			<?php $this->render_notice(); ?>

			<h2><?php esc_html_e( 'Select an event', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="ceam-slot-character-rules">
				<select name="event_id" required>
					<option value=""><?php esc_html_e( 'Choose an event', 'cosplay-event-attendees-manager' ); ?></option>
					<?php foreach ( $events as $listed_event ) : ?>
						<option value="<?php echo esc_attr( $listed_event->id ); ?>" <?php selected( $event_id, (int) $listed_event->id ); ?>><?php echo esc_html( $listed_event->title ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Load event', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>

			<?php if ( $event ) : ?>
				<hr>
				<h2><?php echo esc_html( $event->title ); ?></h2>
				<?php if ( empty( $slots ) ) : ?>
					<p><?php esc_html_e( 'This event has no activities. Create slots before configuring character rules.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php else : ?>
					<h3><?php esc_html_e( 'Select an activity', 'cosplay-event-attendees-manager' ); ?></h3>
					<ul>
						<?php foreach ( $slots as $listed_slot ) : ?>
							<li>
								<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slot-character-rules', 'event_id' => $event_id, 'slot_id' => $listed_slot->id ), admin_url( 'admin.php' ) ) ); ?>">
									<strong><?php echo esc_html( $listed_slot->slot_name ); ?></strong>
								</a>
								<?php
								echo ' | ' . esc_html( $listed_slot->slot_date );
								if ( $listed_slot->activity ) {
									echo ' | ' . esc_html( $listed_slot->activity );
								}
								echo ' | ' . esc_html( 'active' === $listed_slot->status ? __( 'Active', 'cosplay-event-attendees-manager' ) : __( 'Cancelled', 'cosplay-event-attendees-manager' ) );
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $event && $slot ) : ?>
				<hr>
				<h2><?php esc_html_e( 'Character settings for this slot', 'cosplay-event-attendees-manager' ); ?></h2>
				<p>
					<strong><?php echo esc_html( $slot->slot_name ); ?></strong>
					<?php echo ' | ' . esc_html( $slot->slot_date ); ?>
					<?php if ( $slot->activity ) : ?>
						<?php echo ' | ' . esc_html( $slot->activity ); ?>
					<?php endif; ?>
				</p>
				<p class="description"><?php esc_html_e( 'These controls configure this activity only. They override the character catalogue defaults for this activity, and the registration form enforces the resulting limit for each activity.', 'cosplay-event-attendees-manager' ); ?></p>

				<?php
				$characters = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT c.* FROM {$tables['characters']} c
						WHERE c.status = 'active'
						OR EXISTS (
							SELECT 1 FROM {$tables['slot_character_rules']} r
							WHERE r.slot_id = %d AND r.character_id = c.id
						)
						ORDER BY c.status ASC, c.franchise ASC, c.character_name ASC, c.id ASC",
						$slot_id
					)
				);
				$rules = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$tables['slot_character_rules']} WHERE slot_id = %d",
						$slot_id
					)
				);
				$rule_map = array();
				foreach ( $rules as $rule ) {
					$rule_map[ (int) $rule->character_id ] = $rule;
				}
				?>

				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Catalogue default', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Slot allocation', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Wanted status', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Slot visibility', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $characters ) ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'There are no active catalogue characters to configure.', 'cosplay-event-attendees-manager' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $characters as $character ) : ?>
								<?php
								$rule = isset( $rule_map[ (int) $character->id ] ) ? $rule_map[ (int) $character->id ] : null;
								$rule_type = $rule ? $rule->allocation_type : 'inherit';
								$rule_limit = $rule && null !== $rule->allocation_limit ? (int) $rule->allocation_limit : max( 1, (int) $character->allocation_limit );
								$wanted_value = ! $rule || null === $rule->is_wanted ? 'inherit' : ( (int) $rule->is_wanted ? 'yes' : 'no' );
								$rule_status = $rule ? $rule->status : 'active';
								$form_id = 'ceam-slot-rule-' . absint( $character->id );
								$is_archived = 'archived' === $character->status;
								?>
								<tr>
									<td>
										<form id="<?php echo esc_attr( $form_id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="ceam_save_slot_character_rule">
											<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
											<input type="hidden" name="slot_id" value="<?php echo esc_attr( $slot_id ); ?>">
											<input type="hidden" name="character_id" value="<?php echo esc_attr( $character->id ); ?>">
											<?php wp_nonce_field( 'ceam_save_slot_character_rule_' . $slot_id . '_' . $character->id, 'ceam_slot_rule_nonce' ); ?>
										</form>
										<strong><?php echo esc_html( $character->character_name ); ?></strong><br>
										<small><?php echo esc_html( $character->franchise ); ?> | <?php echo esc_html( sprintf( __( 'Catalogue ID #%d', 'cosplay-event-attendees-manager' ), (int) $character->id ) ); ?></small>
										<?php if ( $is_archived ) : ?>
											<br><small><?php esc_html_e( 'Archived', 'cosplay-event-attendees-manager' ); ?></small>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $this->format_allocation( $character->allocation_type, $character->allocation_limit ) ); ?><br><?php echo (int) $character->is_wanted ? esc_html__( 'Wanted by default', 'cosplay-event-attendees-manager' ) : esc_html__( 'Not wanted by default', 'cosplay-event-attendees-manager' ); ?></td>
									<td>
											<select form="<?php echo esc_attr( $form_id ); ?>" name="allocation_type" aria-label="<?php esc_attr_e( 'Slot allocation rule', 'cosplay-event-attendees-manager' ); ?>" <?php disabled( $is_archived ); ?>>
												<option value="inherit" <?php selected( $rule_type, 'inherit' ); ?>><?php esc_html_e( 'Inherit default', 'cosplay-event-attendees-manager' ); ?></option>
												<option value="single" <?php selected( $rule_type, 'single' ); ?>><?php esc_html_e( 'Single', 'cosplay-event-attendees-manager' ); ?></option>
												<option value="multiple" <?php selected( $rule_type, 'multiple' ); ?>><?php esc_html_e( 'Multiple / no cap', 'cosplay-event-attendees-manager' ); ?></option>
												<option value="capped" <?php selected( $rule_type, 'capped' ); ?>><?php esc_html_e( 'Capped', 'cosplay-event-attendees-manager' ); ?></option>
											</select>
											<p>
												<label>
													<?php esc_html_e( 'Maximum', 'cosplay-event-attendees-manager' ); ?>
													<input form="<?php echo esc_attr( $form_id ); ?>" type="number" name="allocation_limit" min="1" step="1" value="<?php echo esc_attr( $rule_limit ); ?>" style="width:80px;" <?php disabled( $is_archived ); ?>>
												</label>
											</p>
									</td>
									<td>
											<select form="<?php echo esc_attr( $form_id ); ?>" name="is_wanted" aria-label="<?php esc_attr_e( 'Wanted status for this slot', 'cosplay-event-attendees-manager' ); ?>" <?php disabled( $is_archived ); ?>>
												<option value="inherit" <?php selected( $wanted_value, 'inherit' ); ?>><?php esc_html_e( 'Inherit default', 'cosplay-event-attendees-manager' ); ?></option>
												<option value="yes" <?php selected( $wanted_value, 'yes' ); ?>><?php esc_html_e( 'Wanted', 'cosplay-event-attendees-manager' ); ?></option>
												<option value="no" <?php selected( $wanted_value, 'no' ); ?>><?php esc_html_e( 'Not wanted', 'cosplay-event-attendees-manager' ); ?></option>
											</select>
									</td>
									<td>
											<select form="<?php echo esc_attr( $form_id ); ?>" name="status" aria-label="<?php esc_attr_e( 'Character visibility for this slot', 'cosplay-event-attendees-manager' ); ?>" <?php disabled( $is_archived ); ?>>
												<option value="active" <?php selected( $rule_status, 'active' ); ?>><?php esc_html_e( 'Visible', 'cosplay-event-attendees-manager' ); ?></option>
												<option value="hidden" <?php selected( $rule_status, 'hidden' ); ?>><?php esc_html_e( 'Hidden', 'cosplay-event-attendees-manager' ); ?></option>
											</select>
									</td>
									<td>
											<?php if ( ! $is_archived ) : ?>
												<button type="submit" form="<?php echo esc_attr( $form_id ); ?>" class="button button-secondary"><?php esc_html_e( 'Save rule', 'cosplay-event-attendees-manager' ); ?></button>
											<?php elseif ( $rule ) : ?>
												<small><?php esc_html_e( 'Reset the existing rule to remove it from this slot.', 'cosplay-event-attendees-manager' ); ?></small>
											<?php endif; ?>
										<?php if ( $rule ) : ?>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:6px;">
												<input type="hidden" name="action" value="ceam_delete_slot_character_rule">
												<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
												<input type="hidden" name="slot_id" value="<?php echo esc_attr( $slot_id ); ?>">
												<input type="hidden" name="character_id" value="<?php echo esc_attr( $character->id ); ?>">
												<?php wp_nonce_field( 'ceam_delete_slot_character_rule_' . $slot_id . '_' . $character->id, 'ceam_slot_rule_nonce' ); ?>
												<?php submit_button( __( 'Reset to defaults', 'cosplay-event-attendees-manager' ), 'delete', 'submit', false ); ?>
											</form>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-slots' . ( $event_id ? '&event_id=' . absint( $event_id ) : '' ) ) ); ?>"><?php esc_html_e( 'Back to activities', 'cosplay-event-attendees-manager' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Save a activity-specific rule.
	 *
	 * @return void
	 */
	public function save_rule() {
		$this->check_access();

		$event_id     = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$slot_id      = isset( $_POST['slot_id'] ) ? absint( $_POST['slot_id'] ) : 0;
		$character_id = isset( $_POST['character_id'] ) ? absint( $_POST['character_id'] ) : 0;
		check_admin_referer( 'ceam_save_slot_character_rule_' . $slot_id . '_' . $character_id, 'ceam_slot_rule_nonce' );

		$allocation_type = isset( $_POST['allocation_type'] ) ? sanitize_key( wp_unslash( $_POST['allocation_type'] ) ) : 'inherit';
		$allocation_limit = isset( $_POST['allocation_limit'] ) ? absint( $_POST['allocation_limit'] ) : 0;
		$wanted = isset( $_POST['is_wanted'] ) ? sanitize_key( wp_unslash( $_POST['is_wanted'] ) ) : 'inherit';
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';

		if ( ! in_array( $allocation_type, array( 'inherit', 'single', 'multiple', 'capped' ), true ) ||
			! in_array( $wanted, array( 'inherit', 'yes', 'no' ), true ) ||
			! in_array( $status, array( 'active', 'hidden' ), true ) ||
			( 'capped' === $allocation_type && $allocation_limit < 1 )
		) {
			$this->redirect( $event_id, $slot_id, 'error' );
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$valid_slot = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$tables['slots']} WHERE id = %d AND event_id = %d",
				$slot_id,
				$event_id
			)
		);
		$valid_character = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$tables['characters']} WHERE id = %d AND status = 'active'",
				$character_id
			)
		);

		if ( ! $valid_slot || ! $valid_character ) {
			$this->redirect( $event_id, $slot_id, 'error' );
		}

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$tables['slot_character_rules']} WHERE slot_id = %d AND character_id = %d",
				$slot_id,
				$character_id
			)
		);

		$now = current_time( 'mysql' );
		$data = array(
			'allocation_type'  => $allocation_type,
			'allocation_limit' => 'capped' === $allocation_type ? $allocation_limit : null,
			'is_wanted'        => 'inherit' === $wanted ? null : ( 'yes' === $wanted ? 1 : 0 ),
			'status'           => $status,
			'updated_at'       => $now,
		);

		if ( $existing ) {
			$result = $wpdb->update(
				$tables['slot_character_rules'],
				$data,
				array( 'id' => (int) $existing ),
				array( '%s', '%d', '%d', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			$data['slot_id']      = $slot_id;
			$data['character_id'] = $character_id;
			$data['created_at']   = $now;
			$result = $wpdb->insert(
				$tables['slot_character_rules'],
				$data,
				array( '%s', '%d', '%d', '%s', '%s', '%d', '%s', '%s' )
			);
		}

		if ( false === $result ) {
			$this->redirect( $event_id, $slot_id, 'error' );
		}

		$this->redirect( $event_id, $slot_id, 'saved' );
	}

	/**
	 * Remove a activity-specific rule so catalogue defaults apply again.
	 *
	 * @return void
	 */
	public function delete_rule() {
		$this->check_access();

		$event_id     = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$slot_id      = isset( $_POST['slot_id'] ) ? absint( $_POST['slot_id'] ) : 0;
		$character_id = isset( $_POST['character_id'] ) ? absint( $_POST['character_id'] ) : 0;
		check_admin_referer( 'ceam_delete_slot_character_rule_' . $slot_id . '_' . $character_id, 'ceam_slot_rule_nonce' );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$result = $wpdb->delete(
			$tables['slot_character_rules'],
			array(
				'slot_id'      => $slot_id,
				'character_id' => $character_id,
			),
			array( '%d', '%d' )
		);

		$this->redirect( $event_id, $slot_id, false === $result ? 'error' : 'reset' );
	}

	/**
	 * Check administrator access and database readiness.
	 *
	 * @return void
	 */
	private function check_access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html__( 'The plugin database is not ready.', 'cosplay-event-attendees-manager' ) );
		}
	}

	/**
	 * Display action feedback.
	 *
	 * @return void
	 */
	private function render_notice() {
		$message = isset( $_GET['ceam_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) : '';
		$messages = array(
			'saved' => array( 'success', __( 'Activity character rule saved.', 'cosplay-event-attendees-manager' ) ),
			'reset' => array( 'success', __( 'Activity character rule removed. Catalogue defaults now apply.', 'cosplay-event-attendees-manager' ) ),
			'error' => array( 'error', __( 'The activity character rule could not be saved or reset. Check the selected event, slot and character.', 'cosplay-event-attendees-manager' ) ),
		);

		if ( isset( $messages[ $message ] ) ) {
			printf(
				'<div class="notice notice-%1$s%2$s"><p>%3$s</p></div>',
				esc_attr( $messages[ $message ][0] ),
				'success' === $messages[ $message ][0] ? ' is-dismissible' : '',
				esc_html( $messages[ $message ][1] )
			);
		}
	}

	/**
	 * Format an allocation policy.
	 *
	 * @param string $type Allocation type.
	 * @param int    $limit Allocation limit.
	 * @return string
	 */
	private function format_allocation( $type, $limit ) {
		if ( 'multiple' === $type ) {
			return __( 'Multiple / no cap', 'cosplay-event-attendees-manager' );
		}
		if ( 'capped' === $type ) {
			return sprintf( __( 'Capped at %d', 'cosplay-event-attendees-manager' ), (int) $limit );
		}
		return __( 'Single', 'cosplay-event-attendees-manager' );
	}

	/**
	 * Redirect to the selected event and slot.
	 *
	 * @param int    $event_id Event ID.
	 * @param int    $slot_id Slot ID.
	 * @param string $message Notice key.
	 * @return void
	 */
	private function redirect( $event_id, $slot_id, $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'ceam-slot-character-rules',
					'event_id'     => absint( $event_id ),
					'slot_id'      => absint( $slot_id ),
					'ceam_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
