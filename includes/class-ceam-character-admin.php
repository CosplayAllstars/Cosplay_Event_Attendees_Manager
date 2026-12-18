<?php
/**
 * Character catalogue administration.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Character_Admin {

	/**
	 * Register character administration hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_ceam_save_character', array( $this, 'save_character' ) );
		add_action( 'admin_post_ceam_delete_character', array( $this, 'delete_character' ) );
		add_action( 'admin_post_ceam_archive_character', array( $this, 'archive_character' ) );
		add_action( 'admin_post_ceam_cleanup_delete_character', array( $this, 'cleanup_delete_character' ) );
	}

	/**
	 * Add the Characters submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Characters', 'cosplay-event-attendees-manager' ),
			__( 'Characters', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-characters',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Whether a character is Reserved (0.28.0).
	 *
	 * @param object|array $character Character row carrying the
	 *                                is_reserved column.
	 * @return bool
	 */
	public static function character_is_reserved( $character ) {
		if ( is_object( $character ) ) {
			return ! empty( $character->is_reserved );
		}
		if ( is_array( $character ) ) {
			return ! empty( $character['is_reserved'] );
		}
		return false;
	}

	/**
	 * Whether a character is reserved for someone other than the
	 * given user (0.28.0) - the test every member-facing claim
	 * path applies. A character reserved with nobody assigned
	 * (reserved_user_id 0) is blocked for everyone.
	 *
	 * @param object|array $character Character row carrying
	 *                                is_reserved and
	 *                                reserved_user_id.
	 * @param int          $user_id   WordPress user ID.
	 * @return bool
	 */
	public static function reserved_blocked_for( $character, $user_id ) {
		if ( ! self::character_is_reserved( $character ) ) {
			return false;
		}
		$assignee = is_object( $character ) ? (int) $character->reserved_user_id : (int) $character['reserved_user_id'];
		return $assignee !== (int) $user_id;
	}

	/**
	 * The same test by character ID, for callers that do not
	 * already hold the character row (0.28.0).
	 *
	 * @param int $character_id Catalogue character ID.
	 * @param int $user_id      WordPress user ID.
	 * @return bool
	 */
	public static function reserved_blocked_for_id( $character_id, $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT is_reserved, reserved_user_id FROM {$tables['characters']} WHERE id = %d", $character_id ) );
		if ( ! $row ) {
			return false;
		}
		return self::reserved_blocked_for( $row, $user_id );
	}

	/**
	 * Load the WordPress media modal only on this screen.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'event-attendees_page_ceam-characters' !== $hook ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_script(
			'ceam-character-admin',
			CEAM_URL . 'assets/js/ceam-character-admin.js',
			array( 'jquery', 'media-editor' ),
			CEAM_VERSION,
			true
		);
		wp_localize_script(
			'ceam-character-admin',
			'ceamCharacterMedia',
			array(
				'title'  => __( 'Select a character image', 'cosplay-event-attendees-manager' ),
				'button' => __( 'Use this image', 'cosplay-event-attendees-manager' ),
			)
		);
	}

	/**
	 * Render the character catalogue and editor.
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
		$tables       = CEAM_Database::get_table_names();
		$character_id = isset( $_GET['character_id'] ) ? absint( $_GET['character_id'] ) : 0;
		$character    = null;

		if ( $character_id ) {
			$character = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$tables['characters']} WHERE id = %d", $character_id )
			);
		}

		// 0.24.0 (Stage 7, Q7): the list can be searched and
		// filtered - by name or franchise text, by franchise and
		// by status - so one character can be found in a large
		// catalogue. The extra counts (legacy allocations, member
		// claims, approved proposals) feed the Delete gating
		// below and match delete_character()'s server-side checks.
		$search           = isset( $_GET['ceam_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_search'] ) ) : '';
		$franchise_filter = isset( $_GET['ceam_franchise'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_franchise'] ) ) : '';
		$status_filter    = isset( $_GET['ceam_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_status'] ) ) : '';
		if ( ! in_array( $status_filter, array( 'active', 'archived' ), true ) ) {
			$status_filter = '';
		}
		$franchises = $wpdb->get_col( "SELECT DISTINCT franchise FROM {$tables['characters']} ORDER BY franchise ASC" );
		$where      = array( '1=1' );
		$params     = array();
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			// 0.88.0: the catalogue search matches search
			// aliases too, like every picker search.
			$where[]  = '(c.character_name LIKE %s OR c.franchise LIKE %s OR c.search_aliases LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( '' !== $franchise_filter ) {
			$where[]  = 'c.franchise = %s';
			$params[] = $franchise_filter;
		}
		if ( '' !== $status_filter ) {
			$where[]  = 'c.status = %s';
			$params[] = $status_filter;
		}
		$characters_sql = "SELECT c.*,
				(SELECT COUNT(DISTINCT da.id) FROM {$tables['daily_allocations']} da WHERE da.character_id = c.id AND da.status = 'active') AS allocation_count,
				(SELECT COUNT(*) FROM {$tables['allocations']} a WHERE a.character_id = c.id) AS legacy_allocation_count,
				(SELECT COUNT(*) FROM {$tables['slot_character_rules']} r WHERE r.character_id = c.id) AS rule_count,
				(SELECT COUNT(*) FROM {$tables['member_characters']} mc WHERE mc.character_id = c.id) AS member_count,
				(SELECT COUNT(*) FROM {$tables['proposals']} p WHERE p.approved_character_id = c.id) AS proposal_count,
				(SELECT COUNT(*) FROM {$tables['daily_allocations']} da WHERE da.character_id = c.id AND da.status = 'inactive') AS inactive_allocation_count,
				(SELECT COUNT(*) FROM {$tables['daily_allocations']} da WHERE da.character_id = c.id AND da.status NOT IN ('active', 'inactive')) AS unknown_allocation_count,
				(SELECT COUNT(*) FROM {$tables['history']} h WHERE h.character_id = c.id) AS history_count
			FROM {$tables['characters']} c
			WHERE " . implode( ' AND ', $where ) . "
			ORDER BY c.status ASC, c.franchise ASC, c.character_name ASC";
		$characters = $params ? $wpdb->get_results( $wpdb->prepare( $characters_sql, $params ) ) : $wpdb->get_results( $characters_sql );

		$image_url = '';
		if ( $character && $character->image_attachment_id ) {
			$image_url = wp_get_attachment_image_url( (int) $character->image_attachment_id, 'thumbnail' );
		}

		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Character catalogue', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><?php esc_html_e( 'Manage approved characters, their catalogue images and their default allocation rules. Slot-specific overrides will be managed separately.', 'cosplay-event-attendees-manager' ); ?></p>

			<?php $this->render_notice(); ?>

			<h2><?php echo $character ? esc_html__( 'Edit character', 'cosplay-event-attendees-manager' ) : esc_html__( 'Add a character', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_save_character">
				<input type="hidden" name="character_id" value="<?php echo esc_attr( $character ? $character->id : 0 ); ?>">
				<?php wp_nonce_field( 'ceam_save_character', 'ceam_character_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ceam-character-name"><?php esc_html_e( 'Character name', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="text" class="regular-text" id="ceam-character-name" name="character_name" maxlength="200" required value="<?php echo esc_attr( $character ? $character->character_name : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-character-franchise"><?php esc_html_e( 'Franchise / Theme', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="text" class="regular-text" id="ceam-character-franchise" name="franchise" maxlength="200" value="<?php echo esc_attr( $character ? $character->franchise : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-character-aliases"><?php esc_html_e( 'Search aliases', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><textarea class="large-text" rows="3" id="ceam-character-aliases" name="search_aliases"><?php echo esc_textarea( $character && isset( $character->search_aliases ) ? (string) $character->search_aliases : '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Other names this character is searched by - civilian names, nicknames and old spellings - one per line, or separated by commas. Aliases are searched, never listed as characters of their own: Din Djarin and Mando here would find The Mandalorian. Added in 0.88.0.', 'cosplay-event-attendees-manager' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-character-description"><?php esc_html_e( 'Description', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><textarea class="large-text" rows="4" id="ceam-character-description" name="description"><?php echo esc_textarea( $character ? $character->description : '' ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Character image', 'cosplay-event-attendees-manager' ); ?></th>
						<td>
							<input type="hidden" id="ceam-character-image-id" name="image_attachment_id" value="<?php echo esc_attr( $character ? $character->image_attachment_id : 0 ); ?>">
							<div id="ceam-character-image-preview">
								<?php if ( $image_url ) : ?>
									<img src="<?php echo esc_url( $image_url ); ?>" alt="" style="max-width:150px;height:auto;display:block;margin-bottom:8px;">
								<?php endif; ?>
							</div>
							<button type="button" class="button" id="ceam-select-character-image"><?php esc_html_e( 'Select image', 'cosplay-event-attendees-manager' ); ?></button>
							<button type="button" class="button" id="ceam-remove-character-image" <?php disabled( ! $image_url ); ?>><?php esc_html_e( 'Remove image', 'cosplay-event-attendees-manager' ); ?></button>
							<p class="description"><?php esc_html_e( 'Choose an image from the WordPress Media Library. The image remains in the Media Library if removed from this character.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-allocation-type"><?php esc_html_e( 'Default allocation rule', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<select id="ceam-allocation-type" name="allocation_type">
								<option value="single" <?php selected( $character ? $character->allocation_type : 'single', 'single' ); ?>><?php esc_html_e( 'Single: one allocation per attendance slot', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="multiple" <?php selected( $character ? $character->allocation_type : 'single', 'multiple' ); ?>><?php esc_html_e( 'Multiple: no allocation cap', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="capped" <?php selected( $character ? $character->allocation_type : 'single', 'capped' ); ?>><?php esc_html_e( 'Capped: set a maximum per attendance slot', 'cosplay-event-attendees-manager' ); ?></option>
							</select>
							<p>
								<label for="ceam-allocation-limit"><?php esc_html_e( 'Maximum allocations', 'cosplay-event-attendees-manager' ); ?></label>
								<input type="number" id="ceam-allocation-limit" name="allocation_limit" min="1" step="1" value="<?php echo esc_attr( $character ? max( 1, (int) $character->allocation_limit ) : 1 ); ?>">
							</p>
							<p class="description"><?php esc_html_e( 'The limit is used only for the Capped rule. Single always means one; Multiple has no numeric cap. These catalogue defaults apply unless a slot-specific rule overrides them, and the registration form enforces the resulting limit for each activity.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Recruitment status', 'cosplay-event-attendees-manager' ); ?></th>
						<td>
							<label><input type="checkbox" name="is_wanted" value="1" <?php checked( $character ? (int) $character->is_wanted : 0, 1 ); ?>> <?php esc_html_e( 'Mark this character as wanted', 'cosplay-event-attendees-manager' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Reserved character', 'cosplay-event-attendees-manager' ); ?></th>
						<td>
							<label><input type="checkbox" name="is_reserved" value="1" <?php checked( $character ? (int) $character->is_reserved : 0, 1 ); ?>> <?php esc_html_e( 'Reserve this character for one member', 'cosplay-event-attendees-manager' ); ?></label>
							<p>
								<label for="ceam-reserved-user"><?php esc_html_e( 'Assigned member', 'cosplay-event-attendees-manager' ); ?></label>
								<select id="ceam-reserved-user" name="reserved_user_id">
									<option value="0"><?php esc_html_e( '- Nobody assigned -', 'cosplay-event-attendees-manager' ); ?></option>
									<?php foreach ( get_users( array( 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $reserved_user ) : ?>
										<option value="<?php echo esc_attr( $reserved_user->ID ); ?>" <?php selected( $character ? (int) $character->reserved_user_id : 0, (int) $reserved_user->ID ); ?>><?php echo esc_html( $reserved_user->display_name . ' (' . $reserved_user->user_email . ')' ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
							<p class="description"><?php esc_html_e( 'A reserved character can only be added as a character capability, or registered with, by its assigned member. Other members see it labelled "Reserved" and cannot select it. Claims and allocations members already hold are left in place - reserving a character only blocks new claims by anyone else. Administrators can still allocate the character manually.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-character-status"><?php esc_html_e( 'Catalogue status', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<select id="ceam-character-status" name="status">
								<option value="active" <?php selected( $character ? $character->status : 'active', 'active' ); ?>><?php esc_html_e( 'Active', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="archived" <?php selected( $character ? $character->status : 'active', 'archived' ); ?>><?php esc_html_e( 'Archived', 'cosplay-event-attendees-manager' ); ?></option>
							</select>
						</td>
					</tr>
				</table>
				<?php submit_button( $character ? __( 'Update character', 'cosplay-event-attendees-manager' ) : __( 'Add character', 'cosplay-event-attendees-manager' ) ); ?>
				<?php if ( $character ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-characters' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a>
				<?php endif; ?>
			</form>

			<?php if ( $character ) : ?>
				<?php
				// 0.28.0: who actually holds this character's
				// allocations - the list behind the counts in the
				// table below (Simon's live-use request, 2026-12-07).
				// Daily allocations are the live system; the legacy
				// allocations table is included so older records are
				// visible too. Read-only: changing an allocation
				// happens on the registration itself.
				$holders = $wpdb->get_results( $wpdb->prepare(
					"SELECT da.user_id, da.registration_id, da.allocation_date AS hold_date, da.status, e.title AS event_title, u.display_name
					FROM {$tables['daily_allocations']} da
					JOIN {$tables['registrations']} r ON r.id = da.registration_id
					JOIN {$tables['events']} e ON e.id = da.event_id
					LEFT JOIN {$wpdb->users} u ON u.ID = da.user_id
					WHERE da.character_id = %d
					ORDER BY da.allocation_date DESC, da.id DESC",
					$character->id
				) );
				$legacy_holders = $wpdb->get_results( $wpdb->prepare(
					"SELECT a.user_id, rs.registration_id, s.slot_date AS hold_date, s.slot_name, a.status, e.title AS event_title, u.display_name
					FROM {$tables['allocations']} a
					JOIN {$tables['slots']} s ON s.id = a.slot_id
					JOIN {$tables['events']} e ON e.id = s.event_id
					JOIN {$tables['registration_slots']} rs ON rs.id = a.registration_slot_id
					LEFT JOIN {$wpdb->users} u ON u.ID = a.user_id
					WHERE a.character_id = %d
					ORDER BY s.slot_date DESC, a.id DESC",
					$character->id
				) );
				?>
				<h2><?php esc_html_e( 'Who holds this character', 'cosplay-event-attendees-manager' ); ?></h2>
				<?php if ( empty( $holders ) && empty( $legacy_holders ) ) : ?>
					<p><?php esc_html_e( 'Nobody currently holds an allocation of this character.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php else : ?>
					<table class="widefat striped" style="max-width:1000px">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Date', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Activity', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Registration', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( (array) $holders as $holder ) : ?>
								<?php
								$holder_activities = $wpdb->get_col( $wpdb->prepare(
									"SELECT s.slot_name FROM {$tables['registration_slots']} rs JOIN {$tables['slots']} s ON s.id = rs.slot_id WHERE rs.registration_id = %d AND s.slot_date = %s ORDER BY s.sort_order, s.id",
									$holder->registration_id,
									$holder->hold_date
								) );
								?>
								<tr>
									<td><?php echo $holder->display_name ? '<a href="' . esc_url( admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $holder->user_id ) ) ) . '">' . esc_html( $holder->display_name ) . '</a>' : esc_html( 'User ' . (int) $holder->user_id ); ?></td>
									<td><?php echo esc_html( $holder->event_title ); ?></td>
									<td><?php echo esc_html( $this->format_display_date( $holder->hold_date ) ); ?></td>
									<td><?php echo esc_html( $holder_activities ? implode( ', ', $holder_activities ) : '-' ); ?></td>
									<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-registrations&registration_id=' . absint( $holder->registration_id ) ) ); ?>">#<?php echo absint( $holder->registration_id ); ?></a></td>
									<td><?php echo esc_html( $holder->status ); ?></td>
								</tr>
							<?php endforeach; ?>
							<?php foreach ( (array) $legacy_holders as $holder ) : ?>
								<tr>
									<td><?php echo $holder->display_name ? '<a href="' . esc_url( admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $holder->user_id ) ) ) . '">' . esc_html( $holder->display_name ) . '</a>' : esc_html( 'User ' . (int) $holder->user_id ); ?></td>
									<td><?php echo esc_html( $holder->event_title ); ?></td>
									<td><?php echo esc_html( $this->format_display_date( $holder->hold_date ) ); ?></td>
									<td><?php echo esc_html( $holder->slot_name ); ?></td>
									<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-registrations&registration_id=' . absint( $holder->registration_id ) ) ); ?>">#<?php echo absint( $holder->registration_id ); ?></a></td>
									<td><?php echo esc_html( $holder->status ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>

			<hr>
			<h2><?php esc_html_e( 'Existing characters', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="ceam-characters">
				<?php if ( $character ) : ?>
					<input type="hidden" name="character_id" value="<?php echo esc_attr( $character->id ); ?>">
				<?php endif; ?>
				<p>
					<label><?php esc_html_e( 'Search', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="ceam_search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Character or franchise…', 'cosplay-event-attendees-manager' ); ?>"></label>
					<label><?php esc_html_e( 'Franchise', 'cosplay-event-attendees-manager' ); ?>
						<select name="ceam_franchise">
							<option value=""><?php esc_html_e( 'All franchises', 'cosplay-event-attendees-manager' ); ?></option>
							<?php foreach ( $franchises as $franchise_option ) : ?>
								<option value="<?php echo esc_attr( $franchise_option ); ?>" <?php selected( $franchise_filter, $franchise_option ); ?>><?php echo esc_html( '' === $franchise_option ? __( '(none)', 'cosplay-event-attendees-manager' ) : $franchise_option ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?>
						<select name="ceam_status">
							<option value=""><?php esc_html_e( 'All statuses', 'cosplay-event-attendees-manager' ); ?></option>
							<option value="active" <?php selected( $status_filter, 'active' ); ?>><?php esc_html_e( 'Active', 'cosplay-event-attendees-manager' ); ?></option>
							<option value="archived" <?php selected( $status_filter, 'archived' ); ?>><?php esc_html_e( 'Archived', 'cosplay-event-attendees-manager' ); ?></option>
						</select>
					</label>
					<?php submit_button( __( 'Filter', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
					<?php if ( '' !== $search || '' !== $franchise_filter || '' !== $status_filter ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-characters' ) ); ?>"><?php esc_html_e( 'Clear filters', 'cosplay-event-attendees-manager' ); ?></a>
					<?php endif; ?>
				</p>
			</form>
			<p><?php echo esc_html( sprintf( __( 'Showing %d character(s).', 'cosplay-event-attendees-manager' ), count( $characters ) ) ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Image', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Franchise / Theme', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Default allocation', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Wanted', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Reserved', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Records', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $characters ) ) : ?>
						<tr><td colspan="9"><?php echo esc_html( ( '' !== $search || '' !== $franchise_filter || '' !== $status_filter ) ? __( 'No characters match the current filters.', 'cosplay-event-attendees-manager' ) : __( 'No characters have been added yet.', 'cosplay-event-attendees-manager' ) ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $characters as $listed ) : ?>
							<tr>
								<td><?php echo $listed->image_attachment_id ? wp_get_attachment_image( (int) $listed->image_attachment_id, array( 50, 50 ), false, array( 'alt' => '' ) ) : '-'; ?></td>
								<td><strong><?php echo esc_html( $listed->character_name ); ?></strong></td>
								<td><?php echo esc_html( $listed->franchise ); ?></td>
								<td><?php echo esc_html( $this->format_allocation( $listed->allocation_type, $listed->allocation_limit ) ); ?></td>
								<td><?php echo (int) $listed->is_wanted ? esc_html__( 'Wanted', 'cosplay-event-attendees-manager' ) : '-'; ?></td>
								<td><?php echo esc_html( 'active' === $listed->status ? __( 'Active', 'cosplay-event-attendees-manager' ) : __( 'Archived', 'cosplay-event-attendees-manager' ) ); ?></td>
								<td><?php
								if ( (int) $listed->is_reserved ) {
									$assignee = (int) $listed->reserved_user_id ? get_userdata( (int) $listed->reserved_user_id ) : null;
									echo esc_html( $assignee ? sprintf( __( 'Reserved - %s', 'cosplay-event-attendees-manager' ), $assignee->display_name ) : __( 'Reserved - nobody assigned', 'cosplay-event-attendees-manager' ) );
								} else {
									echo '-';
								}
								?></td>
								<td><?php echo esc_html( sprintf( __( '%1$d allocations, %2$d slot rules, %3$d member claims', 'cosplay-event-attendees-manager' ), (int) $listed->allocation_count, (int) $listed->rule_count, (int) $listed->member_count ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-characters', 'character_id' => $listed->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a>
									<?php if ( 'active' === $listed->status ) : ?>
										| <a class="ceam-confirm-link" data-ceam-confirm-label="<?php esc_attr_e( 'Confirm archive?', 'cosplay-event-attendees-manager' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_archive_character&character_id=' . absint( $listed->id ) ), 'ceam_archive_character_' . absint( $listed->id ) ) ); ?>"><?php esc_html_e( 'Archive', 'cosplay-event-attendees-manager' ); ?></a>
									<?php endif; ?>
									<?php
									// 0.48.1: the ordinary Delete stays for a
									// character nothing refers to. An archived
									// character with associations gets the
									// separate cleanup form below, and only
									// when nothing live or unclassifiable
									// blocks it. The server rechecks all of
									// this under lock; these counts are only
									// what the page was loaded with.
									$ceam_cleanup_associations = (int) $listed->inactive_allocation_count + (int) $listed->rule_count + (int) $listed->member_count + (int) $listed->proposal_count + (int) $listed->history_count;
									$ceam_cleanup_blockers     = (int) $listed->allocation_count + (int) $listed->legacy_allocation_count + (int) $listed->unknown_allocation_count;
									?>
									<?php if ( 0 === $ceam_cleanup_associations && 0 === $ceam_cleanup_blockers ) : ?>
										| <a class="ceam-confirm-link" data-ceam-confirm-label="<?php esc_attr_e( 'Confirm delete?', 'cosplay-event-attendees-manager' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_delete_character&character_id=' . absint( $listed->id ) ), 'ceam_delete_character_' . absint( $listed->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a>
									<?php elseif ( 'archived' === $listed->status && 0 === $ceam_cleanup_blockers ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:6px">
											<input type="hidden" name="action" value="ceam_cleanup_delete_character">
											<input type="hidden" name="character_id" value="<?php echo esc_attr( $listed->id ); ?>">
											<?php wp_nonce_field( 'ceam_cleanup_delete_character_' . absint( $listed->id ) ); ?>
											<button type="submit" class="button button-small ceam-confirm-submit" data-ceam-confirm-label="<?php esc_attr_e( 'Click again to delete character and associations', 'cosplay-event-attendees-manager' ); ?>"><?php esc_html_e( 'Cleanup delete', 'cosplay-event-attendees-manager' ); ?></button>
											<p class="description"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-CHAR-033', sprintf( __( 'Permanently removes this archived character, %1$d member claim(s) including personal character details, %2$d slot rule(s), %3$d inactive allocation(s) and %4$d linked proposal(s). %5$d imported history entr(ies) stay, unlinked from the character. Members and media are not deleted.', 'cosplay-event-attendees-manager' ), (int) $listed->member_count, (int) $listed->rule_count, (int) $listed->inactive_allocation_count, (int) $listed->proposal_count, (int) $listed->history_count ) ) ); ?></p>
										</form>
									<?php elseif ( 'archived' === $listed->status ) : ?>
										<p class="description"><?php echo esc_html( CEAM_Faults::tag( 'CEAM-CHAR-004', sprintf( __( 'Cleanup unavailable: %1$d live allocation(s), %2$d legacy allocation(s) and %3$d allocation(s) with an unrecognised status.', 'cosplay-event-attendees-manager' ), (int) $listed->allocation_count, (int) $listed->legacy_allocation_count, (int) $listed->unknown_allocation_count ) ) ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<?php echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data. ?>
		</div>
		<?php
	}

	/**
	 * Display action feedback.
	 *
	 * @return void
	 */
	private function render_notice() {
		$message = isset( $_GET['ceam_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) : '';
		$messages = array(
			'saved'           => array( 'success', __( 'Character saved.', 'cosplay-event-attendees-manager' ) ),
			'deleted'         => array( 'success', __( 'Character deleted.', 'cosplay-event-attendees-manager' ) ),
			'archived'        => array( 'success', __( 'Character archived. Existing allocation history has been retained.', 'cosplay-event-attendees-manager' ) ),
			'cap_reached'     => array( 'error', CEAM_Faults::tag( 'CEAM-CHAR-001', __( 'The active character-entry limit for this name and franchise has been reached. Increase the cap or archive an existing entry before adding another.', 'cosplay-event-attendees-manager' ) ) ),
			'delete_blocked'  => array( 'error', CEAM_Faults::tag( 'CEAM-CHAR-002', __( 'This character cannot be deleted because allocations, slot rules, member claims or approved proposals refer to it. Archive it instead.', 'cosplay-event-attendees-manager' ) ) ),
			'cleanup_deleted' => array( 'success', __( 'Archived character and its associations deleted. Imported history entries were kept and unlinked.', 'cosplay-event-attendees-manager' ) ),
			'cleanup_blocked' => array( 'error', CEAM_Faults::tag( 'CEAM-CHAR-003', __( 'Cleanup delete was refused and nothing was changed. It is available only for an archived character with no live, legacy or unrecognised-status allocations.', 'cosplay-event-attendees-manager' ) ) ),
			'error'           => array( 'error', CEAM_Faults::tag( 'CEAM-CHAR-005', __( 'The character could not be saved or deleted. Check the details and try again.', 'cosplay-event-attendees-manager' ) ) ),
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
	 * Save a character record.
	 *
	 * @return void
	 */
	public function save_character() {
		$this->check_access();
		CEAM_Faults::check_admin_referer( 'ceam_save_character', 'ceam_character_nonce' );

		global $wpdb;
		$tables       = CEAM_Database::get_table_names();
		$character_id = isset( $_POST['character_id'] ) ? absint( $_POST['character_id'] ) : 0;
		$name         = isset( $_POST['character_name'] ) ? sanitize_text_field( wp_unslash( $_POST['character_name'] ) ) : '';
		$franchise    = isset( $_POST['franchise'] ) ? sanitize_text_field( wp_unslash( $_POST['franchise'] ) ) : '';
		// 0.88.0: the search aliases, cleaned to one per
		// line by the picker's shared cleaner, so the edit
		// screen and the catalogue CSV store the same shape.
		$aliases      = isset( $_POST['search_aliases'] ) ? CEAM_Character_Picker::clean_aliases( sanitize_textarea_field( wp_unslash( $_POST['search_aliases'] ) ) ) : '';
		$description  = isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';
		$image_id     = isset( $_POST['image_attachment_id'] ) ? absint( $_POST['image_attachment_id'] ) : 0;
		$type         = isset( $_POST['allocation_type'] ) ? sanitize_key( wp_unslash( $_POST['allocation_type'] ) ) : 'single';
		$limit        = isset( $_POST['allocation_limit'] ) ? absint( $_POST['allocation_limit'] ) : 1;
		$wanted       = isset( $_POST['is_wanted'] ) ? 1 : 0;
		// 0.28.0: the Reserved flag and its assigned member. An
		// assignee ID that is not a real user is stored as 0
		// (reserved, nobody assigned) rather than failing the
		// whole save.
		$reserved       = isset( $_POST['is_reserved'] ) ? 1 : 0;
		$reserved_user  = isset( $_POST['reserved_user_id'] ) ? absint( $_POST['reserved_user_id'] ) : 0;
		if ( $reserved_user && ! get_userdata( $reserved_user ) ) {
			$reserved_user = 0;
		}
		$status       = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';

		if ( '' === $name || ! in_array( $type, array( 'single', 'multiple', 'capped' ), true ) || ! in_array( $status, array( 'active', 'archived' ), true ) || ( 'capped' === $type && $limit < 1 ) ) {
			$this->redirect( 'error' );
		}

		if ( $image_id && ( 'attachment' !== get_post_type( $image_id ) || ! wp_attachment_is_image( $image_id ) ) ) {
			$this->redirect( 'error' );
		}

		if ( ! $character_id ) {
			$character_id = 0;
		} else {
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['characters']} WHERE id = %d", $character_id ) );
			if ( ! $existing ) {
				$this->redirect( 'error' );
			}
		}

		/*
		 * The configured character cap also controls how many active catalogue
		 * entries may share the same normalised name and franchise. Archived
		 * entries do not consume this capacity.
		 */
		if ( 'active' === $status ) {
			$entry_limit = 'multiple' === $type ? 0 : ( 'single' === $type ? 1 : $limit );

			if ( $entry_limit > 0 ) {
				$active_entries = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$tables['characters']}
						WHERE LOWER(TRIM(character_name)) = LOWER(TRIM(%s))
						AND LOWER(TRIM(franchise)) = LOWER(TRIM(%s))
						AND status = 'active'
						AND id != %d",
						$name,
						$franchise,
						$character_id
					)
				);

				if ( $active_entries >= $entry_limit ) {
					$this->redirect( 'cap_reached' );
				}
			}
		}

		if ( ! $character_id ) {
			$character_id = 0;
		} else {
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['characters']} WHERE id = %d", $character_id ) );
			if ( ! $existing ) {
				$this->redirect( 'error' );
			}
		}

		$now  = current_time( 'mysql' );
		$data = array(
			'character_name'      => $name,
			'franchise'           => $franchise,
			'search_aliases'      => $aliases,
			'description'         => $description,
			'image_attachment_id' => $image_id,
			'allocation_type'     => $type,
			'allocation_limit'    => 'multiple' === $type ? 0 : ( 'single' === $type ? 1 : $limit ),
			'is_wanted'           => $wanted,
			'is_reserved'         => $reserved,
			'reserved_user_id'    => $reserved_user,
			'status'              => $status,
			'updated_at'          => $now,
		);

		if ( $character_id ) {
			$result = $wpdb->update( $tables['characters'], $data, array( 'id' => $character_id ) );
		} else {
			$data['created_at'] = $now;
			$result             = $wpdb->insert( $tables['characters'], $data );
		}

		if ( false === $result ) {
			$this->redirect( 'error' );
		}

		$this->redirect( 'saved' );
	}

	/**
	 * Archive a character without removing historical references.
	 *
	 * @return void
	 */
	public function archive_character() {
		$this->check_access();
		$character_id = isset( $_GET['character_id'] ) ? absint( $_GET['character_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_archive_character_' . $character_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$result = $wpdb->update(
			$tables['characters'],
			array(
				'status'     => 'archived',
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $character_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		$this->redirect( false === $result ? 'error' : 'archived' );
	}

	/**
	 * Delete a character only when no records refer to it.
	 *
	 * @return void
	 */
	public function delete_character() {
		$this->check_access();
		$character_id = isset( $_GET['character_id'] ) ? absint( $_GET['character_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_delete_character_' . $character_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		$has_allocation = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['allocations']} WHERE character_id = %d LIMIT 1", $character_id ) );
		// 0.24.0 (Stage 7, regardless-fix): the check used to cover
		// only the legacy allocations table, slot rules and approved
		// proposals - a direct admin-post URL could delete a
		// character with live daily allocations or member claims,
		// orphaning those rows (there are no foreign keys). It now
		// covers every table that references a character, matching
		// CEAM_Character_Proposals::remove_catalogue_character().
		$has_daily_allocation = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['daily_allocations']} WHERE character_id = %d LIMIT 1", $character_id ) );
		$has_rule       = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['slot_character_rules']} WHERE character_id = %d LIMIT 1", $character_id ) );
		$has_proposal   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['proposals']} WHERE approved_character_id = %d LIMIT 1", $character_id ) );
		$has_member     = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['member_characters']} WHERE character_id = %d LIMIT 1", $character_id ) );

		$has_history    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['history']} WHERE character_id = %d LIMIT 1", $character_id ) );

		if ( $has_allocation || $has_daily_allocation || $has_rule || $has_proposal || $has_member || $has_history ) {
			$this->redirect( 'delete_blocked' );
		}

		$result = $wpdb->delete( $tables['characters'], array( 'id' => $character_id ), array( '%d' ) );
		$this->redirect( false === $result ? 'error' : 'deleted' );
	}

	/**
	 * Permanently delete one archived character and its
	 * associations (0.48.1 cleanup tool).
	 *
	 * The ordinary Delete above stays the route for a character
	 * nothing refers to. This separate POST exists for archived
	 * test or duplicate records that still carry claims and the
	 * like, which the ordinary Delete can never clear. It is
	 * administrator-only, nonce-checked and confirmed in two
	 * steps on the page, and the server trusts none of the
	 * counts the page was loaded with: inside one transaction
	 * the character row and every referring row are locked and
	 * rechecked.
	 *
	 * Refused outright, with nothing changed: a missing or
	 * active character, any active daily allocation, any daily
	 * allocation whose status is neither of the two the plugin
	 * writes (active and inactive), and any row at all in the
	 * legacy allocations table. Nothing writes that table any
	 * more, so its statuses cannot be classified safely and a
	 * legacy row blocks cleanup rather than being guessed at.
	 *
	 * Every table that can refer to a character is handled:
	 * inactive daily allocations, slot character rules, member
	 * claims (the claim row also holds the member's personal
	 * name, image and bio for the character) and proposals
	 * approved into the character are deleted; imported history
	 * entries are kept exactly as they are except that their
	 * character link is set to 0, because the entry carries its
	 * own character name and franchise text. No option stores a
	 * character ID; the one related option, the hidden-proposal
	 * list, has any deleted proposal IDs taken out of it after
	 * the commit. WordPress users, member profiles and Media
	 * Library attachments are never deleted.
	 *
	 * @return void
	 */
	public function cleanup_delete_character() {
		$this->check_access();
		$character_id = isset( $_POST['character_id'] ) ? absint( $_POST['character_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_cleanup_delete_character_' . $character_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$wpdb->query( 'START TRANSACTION' );
		$character = $character_id ? $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$tables['characters']} WHERE id = %d FOR UPDATE", $character_id ) ) : null;
		if ( ! $character || 'archived' !== $character->status ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( 'cleanup_blocked' );
		}

		// Lock every referring row before judging any of them,
		// in one fixed table order, so a concurrent change queues
		// behind this transaction instead of slipping between a
		// check and a delete.
		$daily     = $wpdb->get_results( $wpdb->prepare( "SELECT id, status FROM {$tables['daily_allocations']} WHERE character_id = %d FOR UPDATE", $character_id ) );
		$legacy    = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['allocations']} WHERE character_id = %d FOR UPDATE", $character_id ) );
		$rules     = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['slot_character_rules']} WHERE character_id = %d FOR UPDATE", $character_id ) );
		$claims    = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['member_characters']} WHERE character_id = %d FOR UPDATE", $character_id ) );
		$proposals = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['proposals']} WHERE approved_character_id = %d FOR UPDATE", $character_id ) );
		$history   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tables['history']} WHERE character_id = %d FOR UPDATE", $character_id ) );
		foreach ( $daily as $allocation ) {
			if ( 'inactive' !== $allocation->status ) {
				$wpdb->query( 'ROLLBACK' );
				$this->redirect( 'cleanup_blocked' );
			}
		}
		if ( $legacy ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( 'cleanup_blocked' );
		}

		$ok = true;
		$ok = false !== $wpdb->delete( $tables['daily_allocations'], array( 'character_id' => $character_id, 'status' => 'inactive' ), array( '%d', '%s' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['slot_character_rules'], array( 'character_id' => $character_id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['member_characters'], array( 'character_id' => $character_id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $tables['proposals'], array( 'approved_character_id' => $character_id ), array( '%d' ) ) && $ok;
		// History is the imported record, not an association to
		// throw away: unlink it and change nothing else on it.
		$ok = false !== $wpdb->update( $tables['history'], array( 'character_id' => 0 ), array( 'character_id' => $character_id ), array( '%d' ), array( '%d' ) ) && $ok;
		$deleted = $ok ? $wpdb->delete( $tables['characters'], array( 'id' => $character_id, 'status' => 'archived' ), array( '%d', '%s' ) ) : false;
		if ( ! $ok || 1 !== $deleted ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( 'error' );
		}
		$wpdb->query( 'COMMIT' );

		// After the commit only, so a rollback can never leave
		// the option pointing at proposals that still exist.
		if ( $proposals ) {
			$hidden = get_option( 'ceam_proposals_hidden', array() );
			if ( is_array( $hidden ) ) {
				update_option( 'ceam_proposals_hidden', array_values( array_diff( array_map( 'absint', $hidden ), array_map( 'absint', $proposals ) ) ) );
			}
		}
		$this->redirect( 'cleanup_deleted' );
	}

	/**
	 * Check administrator capability and database readiness.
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
	 * Format a stored date for display as DD-MM-YYYY (0.28.0),
	 * matching the Events and Activities screens. Storage stays
	 * Y-m-d; an unparseable value is returned as-is.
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
	 * Format a global allocation rule.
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
	 * Redirect to the character catalogue.
	 *
	 * @param string $message Notice key.
	 * @return void
	 */
	private function redirect( $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'ceam-characters',
					'ceam_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
