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
		add_action( 'admin_post_ceam_bulk_slot_character_rules', array( $this, 'bulk_rules' ) );
	}

	/**
	 * Add the submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page(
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
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			echo '<div class="wrap"><div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready. Check the Event Attendees dashboard for installation details.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}

		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		$slot_id  = isset( $_GET['slot_id'] ) ? absint( $_GET['slot_id'] ) : 0;
		// 0.24.0 (Stage 7, Q8): filter text for the per-slot
		// character table below.
		$rule_search = isset( $_GET['ceam_rule_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_rule_search'] ) ) : '';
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
								echo ' | ' . esc_html( $this->format_display_date( $listed_slot->slot_date ) );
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

			<?php if ( $event && ! empty( $slots ) ) : ?>
				<?php
				// 0.24.0 (Stage 7, Q8): event-wide actions - set the
				// same rule for one character on every activity of
				// this event at once (hiding a character from the
				// whole event is the common case: Inherit allocation
				// and wanted, visibility Hidden), or reset a
				// character's rules across the whole event.
				$bulk_characters = $wpdb->get_results( "SELECT id, character_name, franchise FROM {$tables['characters']} WHERE status = 'active' ORDER BY franchise ASC, character_name ASC, id ASC" );
				?>
				<hr>
				<h3><?php esc_html_e( 'Apply to all activities in this event', 'cosplay-event-attendees-manager' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ceam_bulk_slot_character_rules">
					<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
					<input type="hidden" name="return_slot_id" value="<?php echo esc_attr( $slot_id ); ?>">
					<?php wp_nonce_field( 'ceam_bulk_slot_character_rules_' . $event_id, 'ceam_bulk_rule_nonce' ); ?>
					<p>
						<label><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?>
							<select name="character_id" required>
								<option value=""><?php esc_html_e( 'Choose a character', 'cosplay-event-attendees-manager' ); ?></option>
								<?php foreach ( $bulk_characters as $bulk_character ) : ?>
									<option value="<?php echo esc_attr( $bulk_character->id ); ?>"><?php echo esc_html( $bulk_character->character_name . ( $bulk_character->franchise ? ' (' . $bulk_character->franchise . ')' : '' ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'Action', 'cosplay-event-attendees-manager' ); ?>
							<select name="bulk_action">
								<option value="apply"><?php esc_html_e( 'Set this rule on every activity', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="reset"><?php esc_html_e( 'Reset to defaults on every activity', 'cosplay-event-attendees-manager' ); ?></option>
							</select>
						</label>
					</p>
					<p>
						<label><?php esc_html_e( 'Slot allocation', 'cosplay-event-attendees-manager' ); ?>
							<select name="allocation_type">
								<option value="inherit"><?php esc_html_e( 'Inherit default', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="single"><?php esc_html_e( 'Single', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="multiple"><?php esc_html_e( 'Multiple / no cap', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="capped"><?php esc_html_e( 'Capped', 'cosplay-event-attendees-manager' ); ?></option>
							</select>
						</label>
						<label><?php esc_html_e( 'Maximum', 'cosplay-event-attendees-manager' ); ?> <input type="number" name="allocation_limit" min="1" step="1" value="1" style="width:80px;"></label>
						<label><?php esc_html_e( 'Wanted status', 'cosplay-event-attendees-manager' ); ?>
							<select name="is_wanted">
								<option value="inherit"><?php esc_html_e( 'Inherit default', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="yes"><?php esc_html_e( 'Wanted', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="no"><?php esc_html_e( 'Not wanted', 'cosplay-event-attendees-manager' ); ?></option>
							</select>
						</label>
						<label><?php esc_html_e( 'Slot visibility', 'cosplay-event-attendees-manager' ); ?>
							<select name="status">
								<option value="active"><?php esc_html_e( 'Visible', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="hidden"><?php esc_html_e( 'Hidden', 'cosplay-event-attendees-manager' ); ?></option>
							</select>
						</label>
					</p>
					<p class="description"><?php esc_html_e( 'The rule fields are used only by "Set this rule on every activity"; "Reset" removes the character\'s rule from every activity in the event, whatever the fields say.', 'cosplay-event-attendees-manager' ); ?></p>
					<?php submit_button( __( 'Apply to all activities', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>

			<?php if ( $event && $slot ) : ?>
				<hr>
				<h2><?php esc_html_e( 'Character settings for this slot', 'cosplay-event-attendees-manager' ); ?></h2>
				<p>
					<strong><?php echo esc_html( $slot->slot_name ); ?></strong>
					<?php echo ' | ' . esc_html( $this->format_display_date( $slot->slot_date ) ); ?>
					<?php if ( $slot->activity ) : ?>
						<?php echo ' | ' . esc_html( $slot->activity ); ?>
					<?php endif; ?>
				</p>
				<p class="description"><?php esc_html_e( 'These controls configure this activity only. They override the character catalogue defaults for this activity, and the registration form enforces the resulting limit for each activity.', 'cosplay-event-attendees-manager' ); ?></p>

				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="ceam-slot-character-rules">
					<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
					<input type="hidden" name="slot_id" value="<?php echo esc_attr( $slot_id ); ?>">
					<p>
						<label><?php esc_html_e( 'Filter characters', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="ceam_rule_search" value="<?php echo esc_attr( $rule_search ); ?>" placeholder="<?php esc_attr_e( 'Character or franchise…', 'cosplay-event-attendees-manager' ); ?>"></label>
						<?php submit_button( __( 'Filter', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
						<?php if ( '' !== $rule_search ) : ?>
							<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-slot-character-rules', 'event_id' => $event_id, 'slot_id' => $slot_id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Clear filter', 'cosplay-event-attendees-manager' ); ?></a>
						<?php endif; ?>
					</p>
				</form>

				<?php
				// 0.24.0 (Stage 7, Q8): the filter narrows the table
				// by character name or franchise. The base condition
				// is parenthesised so the AND cannot bind to only
				// one side of the OR.
				$characters_total = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$tables['characters']} c
						WHERE (c.status = 'active'
						OR EXISTS (
							SELECT 1 FROM {$tables['slot_character_rules']} r
							WHERE r.slot_id = %d AND r.character_id = c.id
						))",
						$slot_id
					)
				);
				if ( '' !== $rule_search ) {
					$rule_like   = '%' . $wpdb->esc_like( $rule_search ) . '%';
					$characters  = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT c.* FROM {$tables['characters']} c
							WHERE (c.status = 'active'
							OR EXISTS (
								SELECT 1 FROM {$tables['slot_character_rules']} r
								WHERE r.slot_id = %d AND r.character_id = c.id
							))
							AND (c.character_name LIKE %s OR c.franchise LIKE %s)
							ORDER BY c.status ASC, c.franchise ASC, c.character_name ASC, c.id ASC",
							$slot_id,
							$rule_like,
							$rule_like
						)
					);
				} else {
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
				}
				?>
				<p><?php echo esc_html( sprintf( __( 'Showing %1$d of %2$d characters.', 'cosplay-event-attendees-manager' ), count( $characters ), $characters_total ) ); ?></p>
				<?php
				// 0.24.0 fix round (§11): this block previously sat
				// OUTSIDE the PHP tags, so the code printed as raw
				// text above the table and $rule_map was never
				// built - every row then fell back to the defaults
				// (Inherit / Visible) further down, even when a
				// rule hid the character for the slot.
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
							<tr><td colspan="6"><?php echo esc_html( '' !== $rule_search ? __( 'No characters match the current filter.', 'cosplay-event-attendees-manager' ) : __( 'There are no active catalogue characters to configure.', 'cosplay-event-attendees-manager' ) ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $characters as $character ) : ?>
								<?php
								$rule = isset( $rule_map[ (int) $character->id ] ) ? $rule_map[ (int) $character->id ] : null;
								$rule_type = $rule ? $rule->allocation_type : 'inherit';
								$rule_limit = $rule && null !== $rule->allocation_limit ? (int) $rule->allocation_limit : max( 1, (int) $character->allocation_limit );
								$wanted_value = ! $rule || null === $rule->is_wanted ? 'inherit' : ( (int) $rule->is_wanted ? 'yes' : 'no' );
								// 0.24.0 fix round (§11): this status is
								// the EFFECTIVE visibility for this
								// slot - the registration form offers
								// the character for a slot unless this
								// slot's rule row says 'hidden', and
								// an event-wide rule is stored as a
								// rule row on every slot of the event,
								// so a character hidden for the whole
								// event shows Hidden here too, and the
								// screen and the form agree.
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
		CEAM_Faults::check_admin_referer( 'ceam_save_slot_character_rule_' . $slot_id . '_' . $character_id, 'ceam_slot_rule_nonce' );

		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// activity rules cannot be changed.
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$this->redirect( $event_id, $slot_id, 'frozen' );
		}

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
		CEAM_Faults::check_admin_referer( 'ceam_delete_slot_character_rule_' . $slot_id . '_' . $character_id, 'ceam_slot_rule_nonce' );

		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// activity rules cannot be removed either.
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$this->redirect( $event_id, $slot_id, 'frozen' );
		}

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
	 * Apply or reset one character's rule across every activity
	 * of an event (0.24.0, Stage 7, Q8).
	 *
	 * "Apply" upserts the submitted rule for the character on
	 * every slot of the event - the quick way to hide a character
	 * from a whole event, or to give it the same cap everywhere.
	 * "Reset" deletes the character's rules from every slot of
	 * the event. Applying follows save_rule()'s rule: a rule can
	 * only be created for an active character.
	 *
	 * @return void
	 */
	public function bulk_rules() {
		$this->check_access();

		$event_id       = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		$return_slot_id = isset( $_POST['return_slot_id'] ) ? absint( $_POST['return_slot_id'] ) : 0;
		$character_id   = isset( $_POST['character_id'] ) ? absint( $_POST['character_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_bulk_slot_character_rules_' . $event_id, 'ceam_bulk_rule_nonce' );

		$bulk_action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( $_POST['bulk_action'] ) ) : 'apply';
		if ( ! in_array( $bulk_action, array( 'apply', 'reset' ), true ) ) {
			$this->redirect( $event_id, $return_slot_id, 'error' );
		}

		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// activity rules cannot be changed in bulk either.
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$this->redirect( $event_id, $return_slot_id, 'frozen' );
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		$slot_ids = array_map( 'absint', $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$tables['slots']} WHERE event_id = %d",
				$event_id
			)
		) );
		$character_exists = $character_id ? $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$tables['characters']} WHERE id = %d" . ( 'apply' === $bulk_action ? " AND status = 'active'" : '' ),
				$character_id
			)
		) : null;

		if ( ! $event_id || empty( $slot_ids ) || ! $character_exists ) {
			$this->redirect( $event_id, $return_slot_id, 'error' );
		}

		$changed = 0;
		$now     = current_time( 'mysql' );

		if ( 'reset' === $bulk_action ) {
			foreach ( $slot_ids as $bulk_slot_id ) {
				$deleted = $wpdb->delete(
					$tables['slot_character_rules'],
					array(
						'slot_id'      => $bulk_slot_id,
						'character_id' => $character_id,
					),
					array( '%d', '%d' )
				);
				if ( $deleted ) {
					$changed++;
				}
			}
		} else {
			$allocation_type  = isset( $_POST['allocation_type'] ) ? sanitize_key( wp_unslash( $_POST['allocation_type'] ) ) : 'inherit';
			$allocation_limit = isset( $_POST['allocation_limit'] ) ? absint( $_POST['allocation_limit'] ) : 0;
			$wanted           = isset( $_POST['is_wanted'] ) ? sanitize_key( wp_unslash( $_POST['is_wanted'] ) ) : 'inherit';
			$status           = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';

			if ( ! in_array( $allocation_type, array( 'inherit', 'single', 'multiple', 'capped' ), true ) ||
				! in_array( $wanted, array( 'inherit', 'yes', 'no' ), true ) ||
				! in_array( $status, array( 'active', 'hidden' ), true ) ||
				( 'capped' === $allocation_type && $allocation_limit < 1 )
			) {
				$this->redirect( $event_id, $return_slot_id, 'error' );
			}

			$data = array(
				'allocation_type'  => $allocation_type,
				'allocation_limit' => 'capped' === $allocation_type ? $allocation_limit : null,
				'is_wanted'        => 'inherit' === $wanted ? null : ( 'yes' === $wanted ? 1 : 0 ),
				'status'           => $status,
				'updated_at'       => $now,
			);

			foreach ( $slot_ids as $bulk_slot_id ) {
				$existing = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$tables['slot_character_rules']} WHERE slot_id = %d AND character_id = %d",
						$bulk_slot_id,
						$character_id
					)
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
					$row = array(
						'allocation_type'  => $data['allocation_type'],
						'allocation_limit' => $data['allocation_limit'],
						'is_wanted'        => $data['is_wanted'],
						'status'           => $data['status'],
						'updated_at'       => $now,
						'slot_id'          => $bulk_slot_id,
						'character_id'     => $character_id,
						'created_at'       => $now,
					);
					$result = $wpdb->insert(
						$tables['slot_character_rules'],
						$row,
						array( '%s', '%d', '%d', '%s', '%s', '%d', '%d', '%s' )
					);
				}
				if ( false !== $result ) {
					$changed++;
				}
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'ceam-slot-character-rules',
					'event_id'     => $event_id,
					'slot_id'      => $return_slot_id,
					'ceam_message' => 'bulk_saved',
					'ceam_count'   => $changed,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Check administrator access and database readiness.
	 *
	 * @return void
	 */
	private function check_access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	/**
	 * Display action feedback.
	 *
	 * @return void
	 */
	private function render_notice() {
		$message = isset( $_GET['ceam_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) : '';
		// 0.24.0 (Stage 7, Q8): the bulk-action message carries
		// the number of activities changed, so it is built here
		// rather than listed with the fixed messages below.
		if ( 'bulk_saved' === $message ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html( sprintf( __( 'Event-wide rule action applied to %d activity slot(s).', 'cosplay-event-attendees-manager' ), isset( $_GET['ceam_count'] ) ? absint( $_GET['ceam_count'] ) : 0 ) )
			);
			return;
		}
		$messages = array(
			'saved' => array( 'success', __( 'Activity character rule saved.', 'cosplay-event-attendees-manager' ) ),
			'reset' => array( 'success', __( 'Activity character rule removed. Catalogue defaults now apply.', 'cosplay-event-attendees-manager' ) ),
			'error' => array( 'error', CEAM_Faults::tag( 'CEAM-CHAR-006', __( 'The activity character rule could not be saved or reset. Check the selected event, slot and character.', 'cosplay-event-attendees-manager' ) ) ),
			'frozen' => array( 'error', CEAM_Faults::tag( 'CEAM-CHAR-007', __( 'This event is archived and frozen, so its activity rules cannot be changed. Un-archive it first (Events screen), or turn off "Freeze archived events" in Settings.', 'cosplay-event-attendees-manager' ) ) ),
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
	/**
	 * Format a stored Y-m-d date for display (0.28.0).
	 *
	 * The two activity pickers on this screen printed the
	 * raw stored slot_date (2027-08-29) while every other
	 * admin screen shows DD-MM-YYYY - the leftover from
	 * 0.25.0. Storage is unchanged; this is display only,
	 * in the same shape as the Events and Activities
	 * screens' own helpers.
	 *
	 * @param string $value Stored date.
	 * @return string Display date.
	 */
	private function format_display_date( $value ) {
		$value = (string) $value;
		if ( '' === $value || '0000-00-00' === $value ) {
			return '';
		}
		$timestamp = strtotime( $value . ' 12:00:00' );
		return false === $timestamp ? $value : date_i18n( 'd-m-Y', $timestamp );
	}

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
