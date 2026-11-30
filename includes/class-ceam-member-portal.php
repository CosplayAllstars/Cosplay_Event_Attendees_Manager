<?php
/**
 * Member profile and character capability portal.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Member_Portal {
	public function init() {
		add_shortcode( 'ceam_member_profile', array( $this, 'render_profile' ) );
		add_action( 'init', array( $this, 'handle_profile_save' ) );
		add_action( 'admin_menu', array( $this, 'add_admin_pages' ) );
	}

	public function handle_profile_save() {
		if ( ! is_user_logged_in() || empty( $_POST['ceam_profile_save'] ) ) {
			return;
		}
		if ( ! isset( $_POST['ceam_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_profile_nonce'] ) ), 'ceam_save_member_profile' ) ) {
			return;
		}
		$user_id = get_current_user_id();
		update_user_meta( $user_id, 'ceam_town_city', isset( $_POST['ceam_town_city'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_town_city'] ) ) : '' );
		update_user_meta( $user_id, 'ceam_postcode_area', isset( $_POST['ceam_postcode_area'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['ceam_postcode_area'] ) ) ) : '' );
		update_user_meta( $user_id, 'ceam_biography', isset( $_POST['ceam_biography'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ceam_biography'] ) ) : '' );
		$visibility = isset( $_POST['ceam_profile_visibility'] ) ? sanitize_key( wp_unslash( $_POST['ceam_profile_visibility'] ) ) : 'private';
		if ( ! in_array( $visibility, array( 'private', 'members', 'public' ), true ) ) {
			$visibility = 'private';
		}
		update_user_meta( $user_id, 'ceam_profile_visibility', $visibility );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$character_ids = isset( $_POST['ceam_character_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ceam_character_ids'] ) ) : array();
		$character_ids = array_unique( array_filter( $character_ids ) );
		$wpdb->delete( $tables['member_characters'], array( 'user_id' => $user_id ), array( '%d' ) );
		foreach ( $character_ids as $character_id ) {
			$active = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['characters']} WHERE id = %d AND status = 'active'", $character_id ) );
			if ( $active ) {
				$wpdb->insert( $tables['member_characters'], array( 'user_id' => $user_id, 'character_id' => $character_id, 'created_at' => current_time( 'mysql' ) ), array( '%d', '%d', '%s' ) );
			}
		}
		$redirect = add_query_arg( 'ceam_profile_saved', '1', wp_get_referer() ? wp_get_referer() : get_permalink() );
		wp_safe_redirect( $redirect );
		exit;
	}

	public function render_profile() {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Please log in to view your member profile.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		global $wpdb;
		$user_id = get_current_user_id();
		$tables = CEAM_Database::get_table_names();
		$selected = $wpdb->get_col( $wpdb->prepare( "SELECT character_id FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) );
		$characters = $wpdb->get_results( "SELECT id, character_name, franchise FROM {$tables['characters']} WHERE status = 'active' ORDER BY character_name ASC" );
		$visibility = get_user_meta( $user_id, 'ceam_profile_visibility', true );
		if ( ! $visibility ) { $visibility = 'private'; }
		ob_start();
		?>
		<div class="ceam-member-profile">
			<?php if ( isset( $_GET['ceam_profile_saved'] ) ) : ?><p class="ceam-notice"><?php esc_html_e( 'Your profile has been saved.', 'cosplay-event-attendees-manager' ); ?></p><?php endif; ?>
			<h2><?php esc_html_e( 'My member profile', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="post">
				<?php wp_nonce_field( 'ceam_save_member_profile', 'ceam_profile_nonce' ); ?>
				<p><label for="ceam_town_city"><?php esc_html_e( 'Town or city', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_town_city" name="ceam_town_city" type="text" value="<?php echo esc_attr( get_user_meta( $user_id, 'ceam_town_city', true ) ); ?>" maxlength="100"></p>
				<p><label for="ceam_postcode_area"><?php esc_html_e( 'Postcode area (outward code only)', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_postcode_area" name="ceam_postcode_area" type="text" value="<?php echo esc_attr( get_user_meta( $user_id, 'ceam_postcode_area', true ) ); ?>" maxlength="10"></p>
				<p><label for="ceam_biography"><?php esc_html_e( 'Biography', 'cosplay-event-attendees-manager' ); ?></label><br><textarea id="ceam_biography" name="ceam_biography" rows="4"><?php echo esc_textarea( get_user_meta( $user_id, 'ceam_biography', true ) ); ?></textarea></p>
				<p><label for="ceam_profile_visibility"><?php esc_html_e( 'Profile visibility', 'cosplay-event-attendees-manager' ); ?></label><br><select id="ceam_profile_visibility" name="ceam_profile_visibility"><option value="private" <?php selected( $visibility, 'private' ); ?>><?php esc_html_e( 'Private', 'cosplay-event-attendees-manager' ); ?></option><option value="members" <?php selected( $visibility, 'members' ); ?>><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></option><option value="public" <?php selected( $visibility, 'public' ); ?>><?php esc_html_e( 'Public', 'cosplay-event-attendees-manager' ); ?></option></select></p>
				<fieldset><legend><?php esc_html_e( 'Characters I can portray', 'cosplay-event-attendees-manager' ); ?></legend>
					<?php foreach ( $characters as $character ) : ?><label style="display:block"><input type="checkbox" name="ceam_character_ids[]" value="<?php echo esc_attr( $character->id ); ?>" <?php checked( in_array( $character->id, $selected, false ) ); ?>> <?php echo esc_html( $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) ); ?></label><?php endforeach; ?>
				</fieldset>
				<p><small><?php esc_html_e( 'Email address, telephone number and residential address are not published through this profile.', 'cosplay-event-attendees-manager' ); ?></small></p>
				<p><button type="submit" class="button button-primary" name="ceam_profile_save" value="1"><?php esc_html_e( 'Save profile', 'cosplay-event-attendees-manager' ); ?></button></p>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	public function add_admin_pages() {
		add_submenu_page( 'ceam-dashboard', __( 'Member character finder', 'cosplay-event-attendees-manager' ), __( 'Member character finder', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-member-finder', array( $this, 'render_finder' ) );
	}

	public function render_finder() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ); }
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$character_id = isset( $_GET['character_id'] ) ? absint( $_GET['character_id'] ) : 0;
		$franchise = isset( $_GET['franchise'] ) ? sanitize_text_field( wp_unslash( $_GET['franchise'] ) ) : '';
		$characters = $wpdb->get_results( "SELECT id, character_name, franchise FROM {$tables['characters']} WHERE status = 'active' ORDER BY character_name ASC" );
		$where = '1=1'; $args = array();
		if ( $character_id ) { $where .= ' AND mc.character_id = %d'; $args[] = $character_id; }
		if ( '' !== $franchise ) { $where .= ' AND c.franchise = %s'; $args[] = $franchise; }
		$sql = "SELECT u.ID, u.display_name, c.character_name, c.franchise, um1.meta_value AS town, um2.meta_value AS postcode FROM {$tables['member_characters']} mc INNER JOIN {$tables['characters']} c ON c.id = mc.character_id INNER JOIN {$wpdb->users} u ON u.ID = mc.user_id LEFT JOIN {$wpdb->usermeta} um1 ON um1.user_id = u.ID AND um1.meta_key = 'ceam_town_city' LEFT JOIN {$wpdb->usermeta} um2 ON um2.user_id = u.ID AND um2.meta_key = 'ceam_postcode_area' WHERE {$where} ORDER BY c.character_name, u.display_name";
		$results = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql );
		$franchises = $wpdb->get_col( "SELECT DISTINCT franchise FROM {$tables['characters']} WHERE status = 'active' AND franchise <> '' ORDER BY franchise" );
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Member character finder', 'cosplay-event-attendees-manager' ); ?></h1>
		<form method="get"><input type="hidden" name="page" value="ceam-member-finder">
		<label><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?> <select name="character_id"><option value="0"><?php esc_html_e( 'All characters', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( $characters as $c ) : ?><option value="<?php echo esc_attr( $c->id ); ?>" <?php selected( $character_id, $c->id ); ?>><?php echo esc_html( $c->character_name ); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'Franchise / Theme', 'cosplay-event-attendees-manager' ); ?> <select name="franchise"><option value=""><?php esc_html_e( 'All franchises / themes', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( $franchises as $f ) : ?><option value="<?php echo esc_attr( $f ); ?>" <?php selected( $franchise, $f ); ?>><?php echo esc_html( $f ); ?></option><?php endforeach; ?></select></label>
		<button class="button"><?php esc_html_e( 'Filter', 'cosplay-event-attendees-manager' ); ?></button></form>
		<table class="widefat striped" style="margin-top:15px"><thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Character', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Franchise / Theme', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Town / postcode area', 'cosplay-event-attendees-manager' ); ?></th></tr></thead><tbody>
		<?php if ( $results ) : foreach ( $results as $row ) : ?><tr><td><?php echo esc_html( $row->display_name ); ?></td><td><?php echo esc_html( $row->character_name ); ?></td><td><?php echo esc_html( $row->franchise ); ?></td><td><?php echo esc_html( trim( $row->town . ' ' . $row->postcode ) ); ?></td></tr><?php endforeach; else : ?><tr><td colspan="4"><?php esc_html_e( 'No matching member character associations found.', 'cosplay-event-attendees-manager' ); ?></td></tr><?php endif; ?>
		</tbody></table><p><?php esc_html_e( 'This finder is administrator-only. It currently provides a filtered member list; map plotting will be added after location geocoding and privacy handling are settled.', 'cosplay-event-attendees-manager' ); ?></p></div>
		<?php
	}
}
