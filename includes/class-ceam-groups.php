<?php
/**
 * Cosplay groups directory (0.37.0).
 *
 * The owner's idea (2026-12-09): members belong to other
 * cosplay groups besides Cosplay Allstars, and the collection
 * of those groups forms a public directory the group can use
 * to promote them. The shape follows the plugin's existing
 * propose-and-approve model (the character proposals of
 * Stage 7):
 *
 * - A group record carries a name, a logo (a Media Library
 *   attachment), a short description, where it is based, and
 *   optional website, Facebook and Instagram addresses. Its
 *   status is 'approved', 'pending' or 'rejected', and
 *   submitted_by records the member who suggested it (or the
 *   administrator who created it).
 * - Administrators manage groups on the Groups screen under
 *   Event Attendees: add and edit, approve, reject and
 *   delete. REJECT ARCHIVES THE RECORD, exactly as a rejected
 *   character proposal is kept: the status becomes 'rejected',
 *   the group leaves the public directory and the member
 *   picker, member links to it are kept but never displayed,
 *   and an administrator can approve it again later. Only the
 *   separate Delete action removes a record (and its member
 *   links) permanently.
 * - Members tick the approved groups they belong to in a "My
 *   other groups" picker in Edit My Profile (the 0.36.1 card
 *   treatment), saved with the same diff pattern as their
 *   characters: only links to currently approved groups can
 *   be unticked, so a group later rejected does not silently
 *   strip its members. A member whose group is not listed
 *   suggests it from the same screen; the suggestion lands as
 *   a pending group and the member is NOT joined to it - once
 *   approved it appears in the picker and they can tick it.
 * - A member's approved groups show on their profile (the
 *   public detail page and My Profile) in an "Also a member
 *   of" section after their characters: logo thumbnail where
 *   set, and the group name as plain text. There are no
 *   per-group pages.
 * - The public directory is the [ceam_groups_public]
 *   shortcode, in the [ceam_events_public] style: any
 *   visitor, approved groups only, cards with the links that
 *   are set, and a simple search over name, base and
 *   description. No member data appears on it.
 *
 * Storage is two new tables (schema 1.1.0): ceam_groups and
 * ceam_member_groups, the link table mirroring
 * ceam_member_characters. No new settings: the model - what
 * a group is, who can suggest one, what approval means - is
 * the owner's agreed design, a fixed behaviour rather than
 * something an admin would plausibly toggle later.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Groups {

	/**
	 * Register the Groups admin screen and its handlers, the
	 * member group-suggestion handler and the public
	 * directory shortcode.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_ceam_save_group', array( $this, 'save_group' ) );
		add_action( 'admin_post_ceam_approve_group', array( $this, 'approve_group' ) );
		add_action( 'admin_post_ceam_reject_group', array( $this, 'reject_group' ) );
		add_action( 'admin_post_ceam_delete_group', array( $this, 'delete_group' ) );
		add_action( 'init', array( $this, 'handle_group_suggestion' ) );
		add_shortcode( 'ceam_groups_public', array( $this, 'render_groups_public' ) );
	}

	/**
	 * Add the Groups screen under Event Attendees.
	 *
	 * @return void
	 */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Groups', 'cosplay-event-attendees-manager' ), __( 'Groups', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-groups', array( $this, 'render_page' ) );
	}

	/**
	 * Load the WordPress media modal only on this screen, for
	 * the group logo picker (the catalogue screen's pattern).
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'admin_page_ceam-groups' !== $hook && 'event-attendees_page_ceam-groups' !== $hook ) {
			return;
		}
		wp_enqueue_media();
	}

	// ---------------------------------------------------------------
	// Group records
	// ---------------------------------------------------------------

	/**
	 * Group rows, ordered by name. With no status, every group
	 * is returned; pass 'approved', 'pending' or 'rejected' to
	 * narrow the list.
	 *
	 * 0.37.1: the ordering is case-insensitive - LOWER() in
	 * the ORDER BY, the same device the catalogue tools use
	 * for case-insensitive name matching - so the list is
	 * A-Z whatever the table collation makes of mixed-case
	 * names. Every group list in the plugin orders this way:
	 * this helper feeds the admin Groups list and the
	 * profile picker, get_member_groups() feeds the profile
	 * section, and the public directory orders its own query
	 * the same.
	 *
	 * @param string $status Status to filter by, or '' for all.
	 * @return array Group rows.
	 */
	public static function get_groups( $status = '' ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( in_array( $status, array( 'approved', 'pending', 'rejected' ), true ) ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['groups']} WHERE status = %s ORDER BY LOWER(group_name) ASC, id ASC", $status ) );
		}
		return $wpdb->get_results( "SELECT * FROM {$tables['groups']} ORDER BY LOWER(group_name) ASC, id ASC" );
	}

	/**
	 * One group row by ID.
	 *
	 * @param int $group_id Group ID.
	 * @return object|null Group row, or null when it does not exist.
	 */
	public static function get_group( $group_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['groups']} WHERE id = %d", $group_id ) );
		return $row ? $row : null;
	}

	/**
	 * How many members are linked to a group, whatever the
	 * group's status (the admin list's Members column).
	 *
	 * @param int $group_id Group ID.
	 * @return int
	 */
	public static function count_members( $group_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['member_groups']} WHERE group_id = %d", $group_id ) );
	}

	/**
	 * Pending groups for Overview Needs doing (0.85.0), oldest
	 * first, with the member link count the decision shows.
	 * The pending condition is the badge condition exactly.
	 *
	 * @param int $limit Most groups to return.
	 * @return array Group rows with a member_count.
	 */
	public static function needs_doing_pending( $limit = 10 ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT g.*, (SELECT COUNT(*) FROM {$tables['member_groups']} mg WHERE mg.group_id = g.id) AS member_count FROM {$tables['groups']} g WHERE g.status = 'pending' ORDER BY g.created_at ASC, g.id ASC LIMIT %d",
			max( 1, (int) $limit )
		) );
	}

	/**
	 * A fingerprint for every stored group field Overview
	 * shows (0.85.0): name, description, location, the three
	 * addresses, logo, status, submitter and created time.
	 * Approval publishes those fields, so a form loaded before
	 * another administrator changed any of them is stale. The
	 * member link count is not a stored group field and a
	 * pending group's links cannot be ticked or unticked.
	 *
	 * @param object $group Group row.
	 * @return string SHA-256 fingerprint.
	 */
	public static function needs_doing_fingerprint( $group ) {
		return CEAM_Reorder::fingerprint( array(
			'id'                 => (int) $group->id,
			'group_name'         => (string) $group->group_name,
			'description'        => (string) $group->description,
			'location'           => (string) $group->location,
			'website_url'        => (string) $group->website_url,
			'facebook_url'       => (string) $group->facebook_url,
			'instagram_url'      => (string) $group->instagram_url,
			'logo_attachment_id' => (int) $group->logo_attachment_id,
			'status'             => (string) $group->status,
			'submitted_by'       => (int) $group->submitted_by,
			'created_at'         => (string) $group->created_at,
		) );
	}

	/**
	 * Approve or reject one pending group from Overview
	 * (0.85.0), and nothing else.
	 *
	 * The narrow route the full save could never be: absent
	 * fields there default the status to approved and blank
	 * the rest. Here the row is locked, must still be pending
	 * and must still match the fingerprint of the fields the
	 * administrator saw, then one conditional update on the
	 * pending status must change exactly one row. A group
	 * decided, edited or deleted since Overview loaded is
	 * refused as stale, never decided unseen and never
	 * reported as a success for zero rows. No mail is sent,
	 * the suggester is not linked to the group and every
	 * member link is left exactly as it is, as on the Groups
	 * screen. The caller has checked the administrator, the
	 * nonce and the quick action setting.
	 *
	 * @param int    $group_id    Group ID.
	 * @param string $status      approved or rejected.
	 * @param string $fingerprint Fingerprint from the form.
	 * @return string done, stale, invalid or error.
	 */
	public static function needs_doing_decision( $group_id, $status, $fingerprint ) {
		$group_id = (int) $group_id;
		if ( ! $group_id || ! in_array( $status, array( 'approved', 'rejected' ), true ) ) {
			return 'invalid';
		}
		if ( ! is_string( $fingerprint ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $fingerprint ) ) {
			return 'stale';
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'error';
		}
		$group = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['groups']} WHERE id = %d FOR UPDATE", $group_id ) );
		if ( ! $group || 'pending' !== $group->status || ! hash_equals( self::needs_doing_fingerprint( $group ), $fingerprint ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'stale';
		}
		$updated = $wpdb->update(
			$tables['groups'],
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array(
				'id'     => $group_id,
				'status' => 'pending',
			),
			array( '%s', '%s' ),
			array( '%d', '%s' )
		);
		if ( false === $updated ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'error';
		}
		if ( 1 !== $updated ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'stale';
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return 'error';
		}
		return 'done';
	}

	/**
	 * The group IDs a member is linked to, whatever their
	 * status (the picker compares its ticked boxes against
	 * this list).
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array Group IDs.
	 */
	public static function get_member_group_ids( $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return array_map( 'absint', $wpdb->get_col( $wpdb->prepare( "SELECT group_id FROM {$tables['member_groups']} WHERE user_id = %d", $user_id ) ) );
	}

	/**
	 * The approved groups a member belongs to, ordered by
	 * name - the only groups any member-facing display shows.
	 * A link to a pending or rejected group stays stored (the
	 * member did not untick it) but never appears here.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array Group rows.
	 */
	public static function get_member_groups( $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT g.* FROM {$tables['member_groups']} mg JOIN {$tables['groups']} g ON g.id = mg.group_id WHERE mg.user_id = %d AND g.status = 'approved' ORDER BY LOWER(g.group_name) ASC, g.id ASC",
			$user_id
		) );
	}

	/**
	 * Save a member's group links, with the same diff pattern
	 * as save_member_characters(): only links to groups that
	 * are currently approved can be unticked, and only
	 * approved groups can be newly ticked. A link to a group
	 * that has since been rejected (or is otherwise no longer
	 * approved) is left alone - the picker never listed it,
	 * so the member cannot have unticked it, and deleting it
	 * would silently strip the member if the group is
	 * approved again.
	 *
	 * @param int   $user_id  WordPress user ID.
	 * @param array $group_ids Ticked group IDs.
	 * @return bool True when the save succeeded.
	 */
	public static function save_member_groups( $user_id, $group_ids ) {
		global $wpdb;
		$tables    = CEAM_Database::get_table_names();
		$group_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $group_ids ) ) ) );
		$ticked_approved = array();
		if ( $group_ids ) {
			$placeholders    = implode( ',', array_fill( 0, count( $group_ids ), '%d' ) );
			$ticked_approved = array_map( 'absint', $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM {$tables['groups']} WHERE status = 'approved' AND id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only, values prepared.
				$group_ids
			) ) );
		}
		$existing = $wpdb->get_results( $wpdb->prepare(
			"SELECT mg.group_id, g.status FROM {$tables['member_groups']} mg LEFT JOIN {$tables['groups']} g ON g.id = mg.group_id WHERE mg.user_id = %d",
			$user_id
		) );
		$existing_ids = array();
		$deletable    = array();
		foreach ( $existing as $row ) {
			$existing_ids[ (int) $row->group_id ] = true;
			if ( 'approved' === $row->status && ! in_array( (int) $row->group_id, $ticked_approved, true ) ) {
				$deletable[] = (int) $row->group_id;
			}
		}
		$wpdb->query( 'START TRANSACTION' );
		$save_ok = true;
		foreach ( $deletable as $group_id ) {
			$deleted = $wpdb->delete( $tables['member_groups'], array( 'user_id' => $user_id, 'group_id' => $group_id ), array( '%d', '%d' ) );
			if ( false === $deleted ) {
				$save_ok = false;
				break;
			}
		}
		if ( $save_ok ) {
			foreach ( $ticked_approved as $group_id ) {
				if ( isset( $existing_ids[ $group_id ] ) ) {
					continue;
				}
				$inserted = $wpdb->insert(
					$tables['member_groups'],
					array( 'user_id' => $user_id, 'group_id' => $group_id, 'created_at' => current_time( 'mysql' ) ),
					array( '%d', '%d', '%s' )
				);
				if ( false === $inserted ) {
					$save_ok = false;
					break;
				}
			}
		}
		if ( $save_ok ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		return $save_ok;
	}

	/**
	 * Whether one web address is genuine (the proposal form's
	 * test, 0.24.0 fix round): after giving a bare address a
	 * scheme, it must parse as http or https with a host shaped
	 * like a hostname. esc_url_raw() alone is not a test - it
	 * "rescues" text like "not a url" into http://not%20a%20url.
	 *
	 * @param string $value Submitted address.
	 * @return bool
	 */
	private static function is_valid_web_address( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return false;
		}
		if ( false === strpos( $value, '://' ) ) {
			$value = 'https://' . $value;
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || empty( $parts['host'] ) ) {
			return false;
		}
		return 1 === preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/i', $parts['host'] );
	}

	/**
	 * Clean one submitted web address: empty stays empty, a
	 * bare address gains a scheme, a genuine address is
	 * returned through esc_url_raw(), and anything else
	 * returns null so the caller can refuse the save with a
	 * clear message.
	 *
	 * @param string $value Submitted address.
	 * @return string|null Cleaned URL, '' for empty, null for invalid.
	 */
	private static function clean_web_address( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! self::is_valid_web_address( $value ) ) {
			return null;
		}
		if ( false === strpos( $value, '://' ) ) {
			$value = 'https://' . $value;
		}
		return esc_url_raw( $value );
	}

	// ---------------------------------------------------------------
	// Admin screen
	// ---------------------------------------------------------------

	/**
	 * Render the Groups screen: the add/edit form, then the
	 * list of groups with a status filter - the character
	 * catalogue screen's shape, in plain WordPress style.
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

		$group_id = isset( $_GET['group_id'] ) ? absint( $_GET['group_id'] ) : 0;
		$group    = $group_id ? self::get_group( $group_id ) : null;

		$status_filter = isset( $_GET['ceam_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_status'] ) ) : '';
		if ( ! in_array( $status_filter, array( 'approved', 'pending', 'rejected' ), true ) ) {
			$status_filter = '';
		}
		$groups = self::get_groups( $status_filter );

		$logo_url = '';
		if ( $group && $group->logo_attachment_id ) {
			$logo_url = wp_get_attachment_image_url( (int) $group->logo_attachment_id, 'thumbnail' );
		}
		$submitter = null;
		if ( $group && $group->submitted_by ) {
			$submitter = get_userdata( (int) $group->submitted_by );
		}

		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Cosplay groups', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><?php esc_html_e( 'The cosplay groups members belong to. Approved groups appear in the public groups directory and in the "My other groups" picker on Edit My Profile. Groups a member suggests arrive as Pending until they are approved here. Rejecting a group archives it - it leaves the directory and the picker but stays on this screen, and can be approved again; Delete removes it for good.', 'cosplay-event-attendees-manager' ); ?></p>

			<?php $this->render_notice(); ?>

			<h2><?php echo $group ? esc_html__( 'Edit group', 'cosplay-event-attendees-manager' ) : esc_html__( 'Add a group', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_save_group">
				<input type="hidden" name="group_id" value="<?php echo esc_attr( $group ? $group->id : 0 ); ?>">
				<?php wp_nonce_field( 'ceam_save_group', 'ceam_group_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ceam-group-name"><?php esc_html_e( 'Group name', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="text" class="regular-text" id="ceam-group-name" name="group_name" maxlength="200" required value="<?php echo esc_attr( $group ? $group->group_name : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-group-description"><?php esc_html_e( 'Description', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><textarea class="large-text" rows="4" id="ceam-group-description" name="description"><?php echo esc_textarea( $group ? $group->description : '' ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-group-location"><?php esc_html_e( 'Where based', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="text" class="regular-text" id="ceam-group-location" name="location" maxlength="200" value="<?php echo esc_attr( $group ? $group->location : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-group-website"><?php esc_html_e( 'Website', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="url" class="regular-text" id="ceam-group-website" name="website_url" maxlength="255" value="<?php echo esc_attr( $group ? $group->website_url : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-group-facebook"><?php esc_html_e( 'Facebook', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="url" class="regular-text" id="ceam-group-facebook" name="facebook_url" maxlength="255" value="<?php echo esc_attr( $group ? $group->facebook_url : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-group-instagram"><?php esc_html_e( 'Instagram', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input type="url" class="regular-text" id="ceam-group-instagram" name="instagram_url" maxlength="255" value="<?php echo esc_attr( $group ? $group->instagram_url : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Group logo', 'cosplay-event-attendees-manager' ); ?></th>
						<td class="ceam-group-logo-field">
							<input type="hidden" class="ceam-group-logo-id" name="logo_attachment_id" value="<?php echo esc_attr( $group ? $group->logo_attachment_id : 0 ); ?>">
							<div class="ceam-group-logo-preview">
								<?php if ( $logo_url ) : ?>
									<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="max-width:150px;height:auto;display:block;margin-bottom:8px;">
								<?php endif; ?>
							</div>
							<button type="button" class="button ceam-group-logo-select"><?php esc_html_e( 'Select logo', 'cosplay-event-attendees-manager' ); ?></button>
							<button type="button" class="button ceam-group-logo-remove" <?php disabled( ! $logo_url ); ?>><?php esc_html_e( 'Remove logo', 'cosplay-event-attendees-manager' ); ?></button>
							<p class="description"><?php esc_html_e( 'Choose an image from the WordPress Media Library. The image remains in the Media Library if removed from this group.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam-group-status"><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<select id="ceam-group-status" name="status">
								<option value="approved" <?php selected( $group ? $group->status : 'approved', 'approved' ); ?>><?php esc_html_e( 'Approved', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="pending" <?php selected( $group ? $group->status : 'approved', 'pending' ); ?>><?php esc_html_e( 'Pending', 'cosplay-event-attendees-manager' ); ?></option>
								<option value="rejected" <?php selected( $group ? $group->status : 'approved', 'rejected' ); ?>><?php esc_html_e( 'Rejected', 'cosplay-event-attendees-manager' ); ?></option>
							</select>
							<?php if ( $group && $group->submitted_by ) : ?>
								<p class="description"><?php echo esc_html( sprintf( __( 'Submitted by: %s', 'cosplay-event-attendees-manager' ), $submitter ? $submitter->display_name : __( 'a member whose account no longer exists', 'cosplay-event-attendees-manager' ) ) ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button( $group ? __( 'Update group', 'cosplay-event-attendees-manager' ) : __( 'Add group', 'cosplay-event-attendees-manager' ) ); ?>
				<?php if ( $group ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-groups' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a>
				<?php endif; ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Existing groups', 'cosplay-event-attendees-manager' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="ceam-groups">
				<?php if ( $group ) : ?>
					<input type="hidden" name="group_id" value="<?php echo esc_attr( $group->id ); ?>">
				<?php endif; ?>
				<p>
					<label><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?>
						<select name="ceam_status">
							<option value=""><?php esc_html_e( 'All statuses', 'cosplay-event-attendees-manager' ); ?></option>
							<option value="approved" <?php selected( $status_filter, 'approved' ); ?>><?php esc_html_e( 'Approved', 'cosplay-event-attendees-manager' ); ?></option>
							<option value="pending" <?php selected( $status_filter, 'pending' ); ?>><?php esc_html_e( 'Pending', 'cosplay-event-attendees-manager' ); ?></option>
							<option value="rejected" <?php selected( $status_filter, 'rejected' ); ?>><?php esc_html_e( 'Rejected', 'cosplay-event-attendees-manager' ); ?></option>
						</select>
					</label>
					<?php submit_button( __( 'Filter', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
					<?php if ( '' !== $status_filter ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-groups' ) ); ?>"><?php esc_html_e( 'Clear filter', 'cosplay-event-attendees-manager' ); ?></a>
					<?php endif; ?>
				</p>
			</form>
			<p><?php echo esc_html( sprintf( __( 'Showing %d group(s).', 'cosplay-event-attendees-manager' ), count( $groups ) ) ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Logo', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Group', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Where based', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Members', 'cosplay-event-attendees-manager' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $groups ) ) : ?>
						<tr><td colspan="6"><?php echo esc_html( '' !== $status_filter ? __( 'No groups match the current filter.', 'cosplay-event-attendees-manager' ) : __( 'No groups have been added yet.', 'cosplay-event-attendees-manager' ) ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $groups as $listed ) : ?>
							<?php
							$listed_submitter = $listed->submitted_by ? get_userdata( (int) $listed->submitted_by ) : null;
							$status_labels    = array(
								'approved' => __( 'Approved', 'cosplay-event-attendees-manager' ),
								'pending'  => __( 'Pending', 'cosplay-event-attendees-manager' ),
								'rejected' => __( 'Rejected', 'cosplay-event-attendees-manager' ),
							);
							?>
							<tr>
								<td>
									<?php if ( $listed->logo_attachment_id ) : ?>
										<?php echo wp_get_attachment_image( (int) $listed->logo_attachment_id, array( 60, 60 ), false, array( 'alt' => '' ) ); ?>
									<?php endif; ?>
								</td>
								<td>
									<strong><?php echo esc_html( $listed->group_name ); ?></strong>
									<?php if ( $listed->description ) : ?>
										<br><span class="description"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $listed->description ), 20 ) ); ?></span>
									<?php endif; ?>
									<?php if ( $listed->submitted_by ) : ?>
										<br><span class="description"><?php echo esc_html( sprintf( __( 'Submitted by: %s', 'cosplay-event-attendees-manager' ), $listed_submitter ? $listed_submitter->display_name : __( 'Unknown', 'cosplay-event-attendees-manager' ) ) ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $listed->location ? $listed->location : '-' ); ?></td>
								<td><?php echo esc_html( isset( $status_labels[ $listed->status ] ) ? $status_labels[ $listed->status ] : $listed->status ); ?></td>
								<td><?php echo esc_html( number_format_i18n( self::count_members( (int) $listed->id ) ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-groups', 'group_id' => absint( $listed->id ) ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a>
									<?php if ( 'approved' !== $listed->status ) : ?>
										| <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_approve_group&group_id=' . absint( $listed->id ) ), 'ceam_approve_group_' . absint( $listed->id ) ) ); ?>"><?php esc_html_e( 'Approve', 'cosplay-event-attendees-manager' ); ?></a>
									<?php endif; ?>
									<?php if ( 'rejected' !== $listed->status ) : ?>
										| <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_reject_group&group_id=' . absint( $listed->id ) ), 'ceam_reject_group_' . absint( $listed->id ) ) ); ?>"><?php esc_html_e( 'Reject', 'cosplay-event-attendees-manager' ); ?></a>
									<?php endif; ?>
									| <a class="ceam-confirm-link" data-ceam-confirm-label="<?php esc_attr_e( 'Confirm delete?', 'cosplay-event-attendees-manager' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_delete_group&group_id=' . absint( $listed->id ) ), 'ceam_delete_group_' . absint( $listed->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
		// The two-step in-page confirmation for the Delete links
		// (the proposals screen's script): the first click arms
		// the link, the second follows it. No window.confirm() -
		// automated browsers auto-dismiss it and cancel the
		// navigation, which made such links look dead.
		echo '<script>document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>';
		// The logo picker: one wp.media frame per click, aimed
		// at the field the button belongs to (the awards and
		// proposals screens' pattern).
		echo '<script>document.addEventListener("click",function(e){var btn=e.target.closest(".ceam-group-logo-select");if(btn){e.preventDefault();if(typeof wp==="undefined"||!wp.media)return;var field=btn.closest(".ceam-group-logo-field");var frame=wp.media({title:' . wp_json_encode( __( 'Select a group logo', 'cosplay-event-attendees-manager' ) ) . ',button:{text:' . wp_json_encode( __( 'Use this image', 'cosplay-event-attendees-manager' ) ) . '},library:{type:"image"},multiple:false});frame.on("select",function(){var att=frame.state().get("selection").first().toJSON();field.querySelector(".ceam-group-logo-id").value=att.id;var url=(att.sizes&&att.sizes.thumbnail)?att.sizes.thumbnail.url:att.url;var preview=field.querySelector(".ceam-group-logo-preview");preview.innerHTML="";var img=document.createElement("img");img.src=url;img.alt="";img.style.maxWidth="150px";img.style.height="auto";img.style.display="block";img.style.marginBottom="8px";preview.appendChild(img);});frame.open();return;}var removeBtn=e.target.closest(".ceam-group-logo-remove");if(removeBtn){e.preventDefault();var rField=removeBtn.closest(".ceam-group-logo-field");rField.querySelector(".ceam-group-logo-id").value="0";rField.querySelector(".ceam-group-logo-preview").innerHTML="";}});</script>';
	}

	/**
	 * Display action feedback (the catalogue screen's pattern).
	 *
	 * @return void
	 */
	private function render_notice() {
		$message  = isset( $_GET['ceam_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) : '';
		$messages = array(
			'saved'    => array( 'success', __( 'Group saved.', 'cosplay-event-attendees-manager' ) ),
			'deleted'  => array( 'success', __( 'Group deleted, together with its member links.', 'cosplay-event-attendees-manager' ) ),
			'approved' => array( 'success', __( 'Group approved. It now appears in the public directory and the member picker.', 'cosplay-event-attendees-manager' ) ),
			'rejected' => array( 'success', __( 'Group rejected. The record is kept here and can be approved again; it no longer appears in the directory or the picker.', 'cosplay-event-attendees-manager' ) ),
			'error'    => array( 'error', CEAM_Faults::tag( 'CEAM-GROUP-001', __( 'The group could not be saved or changed. Check the details - a group name is required, and any web addresses must be real addresses - and try again.', 'cosplay-event-attendees-manager' ) ) ),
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
	 * Save a group record (add or edit).
	 *
	 * An edit never changes submitted_by: the record keeps
	 * crediting whoever suggested or created it.
	 *
	 * @return void
	 */
	public function save_group() {
		$this->check_access();
		CEAM_Faults::check_admin_referer( 'ceam_save_group', 'ceam_group_nonce' );

		global $wpdb;
		$tables   = CEAM_Database::get_table_names();
		$group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
		$name     = isset( $_POST['group_name'] ) ? sanitize_text_field( wp_unslash( $_POST['group_name'] ) ) : '';
		// The description follows the catalogue's: an
		// administrator's text is kept through wp_kses_post.
		$description = isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';
		$location    = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '';
		$logo_id     = isset( $_POST['logo_attachment_id'] ) ? absint( $_POST['logo_attachment_id'] ) : 0;
		$status      = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'approved';

		$website   = self::clean_web_address( isset( $_POST['website_url'] ) ? sanitize_text_field( wp_unslash( $_POST['website_url'] ) ) : '' );
		$facebook  = self::clean_web_address( isset( $_POST['facebook_url'] ) ? sanitize_text_field( wp_unslash( $_POST['facebook_url'] ) ) : '' );
		$instagram = self::clean_web_address( isset( $_POST['instagram_url'] ) ? sanitize_text_field( wp_unslash( $_POST['instagram_url'] ) ) : '' );

		if ( '' === $name || ! in_array( $status, array( 'approved', 'pending', 'rejected' ), true ) || null === $website || null === $facebook || null === $instagram ) {
			$this->redirect( 'error' );
		}

		if ( $logo_id && ( 'attachment' !== get_post_type( $logo_id ) || ! wp_attachment_is_image( $logo_id ) ) ) {
			$this->redirect( 'error' );
		}

		if ( $group_id && ! self::get_group( $group_id ) ) {
			$this->redirect( 'error' );
		}

		$now  = current_time( 'mysql' );
		$data = array(
			'group_name'         => $name,
			'description'        => $description,
			'location'           => $location,
			'website_url'        => $website,
			'facebook_url'       => $facebook,
			'instagram_url'      => $instagram,
			'logo_attachment_id' => $logo_id,
			'status'             => $status,
			'updated_at'         => $now,
		);

		if ( $group_id ) {
			$result = $wpdb->update( $tables['groups'], $data, array( 'id' => $group_id ) );
		} else {
			$data['submitted_by'] = get_current_user_id();
			$data['created_at']   = $now;
			$result               = $wpdb->insert( $tables['groups'], $data );
		}

		if ( false === $result ) {
			$this->redirect( 'error' );
		}

		$this->redirect( 'saved' );
	}

	/**
	 * Approve a group: it joins the public directory and the
	 * member picker. Works from Pending and from Rejected
	 * (the proposals' revoke analogue - a rejected record can
	 * be brought back).
	 *
	 * @return void
	 */
	public function approve_group() {
		$this->set_group_status( 'approved' );
	}

	/**
	 * Reject a group: the record is archived with the
	 * 'rejected' status, as a rejected character proposal is
	 * kept - it leaves the public directory and the picker,
	 * member links to it are kept but never displayed, and it
	 * can be approved again. Only Delete removes it.
	 *
	 * @return void
	 */
	public function reject_group() {
		$this->set_group_status( 'rejected' );
	}

	/**
	 * Shared approve/reject handler.
	 *
	 * @param string $status New status ('approved' or 'rejected').
	 * @return void
	 */
	private function set_group_status( $status ) {
		$this->check_access();
		$group_id = isset( $_GET['group_id'] ) ? absint( $_GET['group_id'] ) : 0;
		$action   = 'approved' === $status ? 'ceam_approve_group_' : 'ceam_reject_group_';
		CEAM_Faults::check_admin_referer( $action . $group_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$result = $wpdb->update(
			$tables['groups'],
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $group_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		$this->redirect( false === $result ? 'error' : $status );
	}

	/**
	 * Delete a group permanently, together with every member
	 * link to it (the task's rule; the logo attachment itself
	 * stays in the Media Library, as catalogue images do).
	 *
	 * @return void
	 */
	public function delete_group() {
		$this->check_access();
		$group_id = isset( $_GET['group_id'] ) ? absint( $_GET['group_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_delete_group_' . $group_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$wpdb->delete( $tables['member_groups'], array( 'group_id' => $group_id ), array( '%d' ) );
		$result = $wpdb->delete( $tables['groups'], array( 'id' => $group_id ), array( '%d' ) );

		$this->redirect( false === $result ? 'error' : 'deleted' );
	}

	/**
	 * Check administrator capability and database readiness
	 * (the catalogue screen's pattern).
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
	 * Redirect back to the Groups screen with a feedback flag
	 * (the catalogue screen's pattern).
	 *
	 * @param string $message Feedback flag for render_notice().
	 * @return void
	 */
	private function redirect( $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'ceam-groups',
					'ceam_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	// ---------------------------------------------------------------
	// Member side: suggestions and profile display
	// ---------------------------------------------------------------

	/**
	 * Handle a member's group suggestion from Edit My Profile.
	 *
	 * The proposal form's pattern: the handler runs on init,
	 * checks the nonce and the required name, and leaves its
	 * result in a per-user transient the form renders on the
	 * next page load. A suggestion creates a PENDING group
	 * with submitted_by set to the member; the member is NOT
	 * joined to it - once an administrator approves it, it
	 * appears in the picker and the member can tick it like
	 * any other group.
	 *
	 * @return void
	 */
	public function handle_group_suggestion() {
		if ( empty( $_POST['ceam_group_suggest'] ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['ceam_group_suggest_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_group_suggest_nonce'] ) ), 'ceam_suggest_group' ) ) {
			// 0.53.0: a stale form gets the coded nonce message
			// through the same result transient as every other
			// refusal, instead of silence; nothing was saved.
			set_transient( 'ceam_group_suggestion_result_' . get_current_user_id(), array( 'type' => 'error', 'message' => CEAM_Faults::nonce_message() ), 60 );
			return;
		}
		$user_id = get_current_user_id();
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			set_transient( 'ceam_group_suggestion_result_' . $user_id, array( 'type' => 'error', 'message' => CEAM_Faults::tag( 'CEAM-GROUP-002', __( 'Group suggestions are unavailable at the moment. Please try again later.', 'cosplay-event-attendees-manager' ) ) ), 60 );
			return;
		}
		// A member's text is plain text: tags are stripped, as
		// the proposal form strips them. (An administrator
		// editing the group later can use the catalogue-style
		// rich text on the Groups screen.)
		$name        = isset( $_POST['ceam_group_suggest_name'] ) ? wp_strip_all_tags( sanitize_text_field( wp_unslash( $_POST['ceam_group_suggest_name'] ) ) ) : '';
		$description = isset( $_POST['ceam_group_suggest_description'] ) ? wp_strip_all_tags( sanitize_textarea_field( wp_unslash( $_POST['ceam_group_suggest_description'] ) ) ) : '';
		$location    = isset( $_POST['ceam_group_suggest_location'] ) ? wp_strip_all_tags( sanitize_text_field( wp_unslash( $_POST['ceam_group_suggest_location'] ) ) ) : '';
		if ( '' === $name ) {
			set_transient( 'ceam_group_suggestion_result_' . $user_id, array( 'type' => 'error', 'message' => CEAM_Faults::tag( 'CEAM-GROUP-003', __( 'Enter the group name.', 'cosplay-event-attendees-manager' ) ) ), 60 );
			return;
		}
		$website   = self::clean_web_address( isset( $_POST['ceam_group_suggest_website'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_group_suggest_website'] ) ) : '' );
		$facebook  = self::clean_web_address( isset( $_POST['ceam_group_suggest_facebook'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_group_suggest_facebook'] ) ) : '' );
		$instagram = self::clean_web_address( isset( $_POST['ceam_group_suggest_instagram'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_group_suggest_instagram'] ) ) : '' );
		if ( null === $website || null === $facebook || null === $instagram ) {
			set_transient( 'ceam_group_suggestion_result_' . $user_id, array( 'type' => 'error', 'message' => CEAM_Faults::tag( 'CEAM-GROUP-004', __( 'One of the web addresses does not look right. Check them and try again.', 'cosplay-event-attendees-manager' ) ) ), 60 );
			return;
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );
		$ok     = $wpdb->insert(
			$tables['groups'],
			array(
				'group_name'         => $name,
				'description'        => $description,
				'location'           => $location,
				'website_url'        => $website,
				'facebook_url'       => $facebook,
				'instagram_url'      => $instagram,
				'logo_attachment_id' => 0,
				'status'             => 'pending',
				'submitted_by'       => $user_id,
				'created_at'         => $now,
				'updated_at'         => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s' )
		);
		set_transient(
			'ceam_group_suggestion_result_' . $user_id,
			array(
				'type'    => $ok ? 'success' : 'error',
				'message' => $ok ? __( 'Thank you - your suggestion has been sent to the administrators. Once it is approved, the group will appear in the list above and you can tick it to add it to your profile.', 'cosplay-event-attendees-manager' ) : CEAM_Faults::tag( 'CEAM-GROUP-005', __( 'Your suggestion could not be saved. Please try again.', 'cosplay-event-attendees-manager' ) ),
			),
			60
		);
	}

	/**
	 * The "Suggest a group" form, rendered by the member
	 * portal under the profile edit form (its own form - it
	 * cannot nest inside the profile form). The result of the
	 * last suggestion attempt, left in a transient by
	 * handle_group_suggestion(), shows above the fields, as on
	 * the proposal form.
	 *
	 * @return string HTML.
	 */
	public static function render_suggestion_form() {
		$user_id = get_current_user_id();
		$msg     = get_transient( 'ceam_group_suggestion_result_' . $user_id );
		if ( $msg ) {
			delete_transient( 'ceam_group_suggestion_result_' . $user_id );
		}
		$out = '<div class="ceam-group-suggest">';
		$out .= '<h3 class="ceam-title">' . esc_html__( 'Suggest a group', 'cosplay-event-attendees-manager' ) . '</h3>';
		$out .= '<p>' . esc_html__( 'Is a group you belong to missing from the list above? Suggest it here. An administrator will review it, and once it is approved it will appear in the list so you can tick it.', 'cosplay-event-attendees-manager' ) . '</p>';
		if ( $msg ) {
			$type  = is_array( $msg ) && isset( $msg['type'] ) ? $msg['type'] : 'info';
			$text  = is_array( $msg ) && isset( $msg['message'] ) ? $msg['message'] : $msg;
			$class = 'error' === $type ? 'ceam-notice--error' : 'ceam-notice--success';
			$role  = 'error' === $type ? 'alert' : 'status';
			$out  .= '<div class="ceam-notice ' . $class . '" role="' . $role . '"><p>' . esc_html( $text ) . '</p></div>';
		}
		$out .= '<form method="post">'
			. wp_nonce_field( 'ceam_suggest_group', 'ceam_group_suggest_nonce', true, false )
			. '<p><label>' . esc_html__( 'Group name', 'cosplay-event-attendees-manager' ) . '<br><input type="text" name="ceam_group_suggest_name" maxlength="200" required></label></p>'
			. '<p><label>' . esc_html__( 'Description', 'cosplay-event-attendees-manager' ) . '<br><textarea name="ceam_group_suggest_description" rows="3"></textarea></label></p>'
			. '<p><label>' . esc_html__( 'Where based', 'cosplay-event-attendees-manager' ) . '<br><input type="text" name="ceam_group_suggest_location" maxlength="200"></label></p>'
			. '<p><label>' . esc_html__( 'Website', 'cosplay-event-attendees-manager' ) . '<br><input type="url" name="ceam_group_suggest_website" maxlength="255"></label></p>'
			. '<p><label>' . esc_html__( 'Facebook', 'cosplay-event-attendees-manager' ) . '<br><input type="url" name="ceam_group_suggest_facebook" maxlength="255"></label></p>'
			. '<p><label>' . esc_html__( 'Instagram', 'cosplay-event-attendees-manager' ) . '<br><input type="url" name="ceam_group_suggest_instagram" maxlength="255"></label></p>'
			. '<p><button type="submit" name="ceam_group_suggest" value="1" class="ceam-button ceam-button--primary">' . esc_html__( 'Suggest group', 'cosplay-event-attendees-manager' ) . '</button></p>'
			. '</form></div>';
		return $out;
	}

	/**
	 * The "Also a member of" section for a member's profile -
	 * the public detail page and My Profile's view mode share
	 * it (called by CEAM_Member_Portal, as the archive's
	 * history renderer is). Approved groups only: the logo
	 * thumbnail where one is set, and the group name as plain
	 * text - there are no per-group pages to link to. Renders
	 * nothing when the member belongs to no approved group.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string HTML, or '' when there is nothing to show.
	 */
	public static function render_member_groups_section( $user_id ) {
		$groups = self::get_member_groups( $user_id );
		if ( ! $groups ) {
			return '';
		}
		$out = '<section class="ceam-profile-groups"><h3 class="ceam-title">' . esc_html__( 'Also a member of', 'cosplay-event-attendees-manager' ) . '</h3><ul class="ceam-group-list">';
		foreach ( $groups as $group ) {
			$out .= '<li class="ceam-group-item">';
			if ( $group->logo_attachment_id ) {
				$out .= wp_get_attachment_image( (int) $group->logo_attachment_id, array( 48, 48 ), false, array( 'class' => 'ceam-group-logo', 'alt' => '' ) );
			}
			$out .= '<span class="ceam-group-name">' . esc_html( $group->group_name ) . '</span></li>';
		}
		$out .= '</ul></section>';
		return $out;
	}

	// ---------------------------------------------------------------
	// Public directory
	// ---------------------------------------------------------------

	/**
	 * The [ceam_groups_public] shortcode: the public cosplay
	 * groups directory, in the [ceam_events_public] style.
	 * Any visitor can read it; only approved groups appear,
	 * as cards carrying the logo, name, base, description and
	 * whichever links are set. The search box mirrors the
	 * events list's: a GET parameter (ceam_group_search)
	 * filtered server-side on the name, base and description.
	 * No member data appears here - not even how many members
	 * belong to a group.
	 *
	 * @return string HTML.
	 */
	public function render_groups_public() {
		wp_enqueue_style( 'ceam-public' );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-groups-public"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The groups directory is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$search = isset( $_GET['ceam_group_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_group_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search filter, the same pattern as the events list's ceam_event_search.

		$sql  = "SELECT * FROM {$tables['groups']} WHERE status = 'approved'";
		$args = array();
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$sql   .= ' AND (group_name LIKE %s OR location LIKE %s OR description LIKE %s)';
			$args   = array( $like, $like, $like );
		}
		$sql   .= ' ORDER BY LOWER(group_name) ASC, id ASC';
		$groups = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the no-search query has no placeholders; the search query is prepared above.

		$output  = '<div class="ceam-groups-public">';
		$output .= '<form method="get" class="ceam-view-filters"><label>' . esc_html__( 'Search groups', 'cosplay-event-attendees-manager' ) . ' <input type="search" name="ceam_group_search" value="' . esc_attr( $search ) . '"></label><button type="submit" class="ceam-button ceam-button--primary">' . esc_html__( 'Search', 'cosplay-event-attendees-manager' ) . '</button></form>';

		if ( empty( $groups ) ) {
			$output .= '<p>' . esc_html__( '' !== $search ? 'No groups match your search.' : 'No groups are listed yet.', 'cosplay-event-attendees-manager' ) . '</p>';
			return $output . '</div>';
		}

		$output .= '<div class="ceam-group-grid">';
		foreach ( $groups as $group ) {
			$output .= $this->public_group_card( $group );
		}
		$output .= '</div></div>';
		return $output;
	}

	/**
	 * One group's card in the public directory: logo where
	 * set, the name, the base where set, the description
	 * where set (rendered as the event descriptions are -
	 * the stored text passed wp_kses_post or tag-stripping
	 * on the way in), and a links row carrying only the
	 * addresses that are set.
	 *
	 * @param object $group Group row.
	 * @return string HTML.
	 */
	private function public_group_card( $group ) {
		$html = '<article class="ceam-group-card">';
		if ( $group->logo_attachment_id ) {
			$logo = wp_get_attachment_image( (int) $group->logo_attachment_id, 'thumbnail', false, array( 'class' => 'ceam-group-card-logo-image', 'alt' => '' ) );
			if ( $logo ) {
				$html .= '<div class="ceam-group-card-logo">' . $logo . '</div>';
			}
		}
		$html .= '<h3 class="ceam-group-card-name">' . esc_html( $group->group_name ) . '</h3>';
		if ( $group->location ) {
			$html .= '<p class="ceam-group-card-location">' . esc_html( $group->location ) . '</p>';
		}
		if ( $group->description ) {
			$html .= '<div class="ceam-group-card-description">' . wp_kses_post( wpautop( $group->description ) ) . '</div>';
		}
		$links = array();
		if ( $group->website_url ) {
			$links[] = '<a href="' . esc_url( $group->website_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Website', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		if ( $group->facebook_url ) {
			$links[] = '<a href="' . esc_url( $group->facebook_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Facebook', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		if ( $group->instagram_url ) {
			$links[] = '<a href="' . esc_url( $group->instagram_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Instagram', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		if ( $links ) {
			$html .= '<p class="ceam-group-card-links">' . implode( '', $links ) . '</p>';
		}
		// 0.93.0: the group's total member profile views.
		// CEAM_Profile_Views returns the line only for a
		// logged in viewer (group totals are members only,
		// never public) and only while tracking is on.
		$html .= CEAM_Profile_Views::group_views_line( (int) $group->id );
		$html .= '</article>';
		return $html;
	}
}
