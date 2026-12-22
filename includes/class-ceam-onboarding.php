<?php
/**
 * Member onboarding: new-member approval and the Peepso port (0.19.0, Stage 2).
 *
 * Two jobs live here, both admin-run:
 *
 * 1. Pending approvals - new WordPress accounts are flagged on registration
 *    (user_register) and wait here until an administrator approves or
 *    declines them. Approving adds the CA Member role (um_ca-member);
 *    declining does not delete the user. This replaces the manual step in
 *    the MEMBERS plugin.
 * 2. Peepso port - a one-off migration of the existing Peepso members
 *    into CEAM profiles. Preview first (dry run, nothing written), then
 *    run. Re-running skips users already ported and users who already
 *    have a CEAM profile, so it is safe to run more than once.
 *
 * PeepSo storage, as verified against the PeepSo 1.8.2 open-source code
 * (classes/user.php, classes/fields/field.php) and the live admin
 * inspection of 2026-12-04 - NOT against the 7.0.6.1 source, so the
 * tool checks everything at run time and reports what it cannot find
 * instead of failing:
 * - PeepSo status lives in {prefix}peepso_users.usr_role. Roles seen on
 *   this site: member (Community Member), admin (Community
 *   Administrator), verified (email verified, awaiting admin approval),
 *   register (awaiting email verification), ban (Banned).
 * - Profile field values live in wp_usermeta as peepso_user_field_{key}:
 *   core fields by slug (birthdate), custom fields by their field-post
 *   ID (City 3678, Character Info 2030 on this site - resolved by field
 *   title first, with those IDs as fallback). About Me is the WordPress
 *   user meta 'description'.
 * - Avatars are files, not attachments: {peepso uploads}/users/{id}/
 *   {hash}-avatar-full.jpg (or {hash}-avatar.jpg), hash from user meta
 *   peepso_avatar_hash, custom flag in peepso_users.usr_avatar_custom.
 *   The tool copies a found avatar into the Media Library and sets it
 *   as ceam_profile_image_id; the PeepSo original is left untouched.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Onboarding {

	/**
	 * The WordPress role that marks a CA Member.
	 *
	 * This is a role, not a group: slug um_ca-member, originally created
	 * by Ultimate Member, now managed by the MEMBERS plugin. CEAM adds
	 * it on approval and never removes any other role.
	 */
	const MEMBER_ROLE = 'um_ca-member';

	/** Option holding the last Peepso port run log. */
	const PORT_LOG_OPTION = 'ceam_peepso_port_log';

	/** PeepSo statuses that count as approved members for the port. */
	private static $port_eligible_roles = array( 'member', 'admin' );

	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'user_register', array( $this, 'flag_new_registration' ) );
		add_action( 'admin_post_ceam_onboarding_approve', array( $this, 'handle_approve' ) );
		add_action( 'admin_post_ceam_onboarding_decline', array( $this, 'handle_decline' ) );
		add_action( 'admin_post_ceam_onboarding_reopen', array( $this, 'handle_reopen' ) );
		add_action( 'admin_post_ceam_peepso_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_ceam_email_ported_members', array( $this, 'handle_email_ported_members' ) );
	}

	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Member onboarding', 'cosplay-event-attendees-manager' ), __( 'Member onboarding', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-onboarding', array( $this, 'render' ) );
	}

	/**
	 * Flag a newly registered account as awaiting approval.
	 *
	 * Runs on user_register, which fires for self-registrations and for
	 * accounts created in the admin alike - there is no reliable way to
	 * tell them apart, so an administrator-created account is flagged
	 * too and can be approved here in one click. Accounts that can
	 * manage options (administrators) are never flagged.
	 *
	 * @param int $user_id New user ID.
	 * @return void
	 */
	public function flag_new_registration( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return;
		}
		update_user_meta( $user_id, 'ceam_approval_status', 'pending' );
	}

	/**
	 * Approve a member: add the CA Member role, keep every other role.
	 *
	 * Idempotent - approving someone who already holds the role only
	 * records the approval.
	 *
	 * @param int $user_id User ID.
	 * @return bool True when the user exists and was approved.
	 */
	public static function approve_member( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$wp_user = new WP_User( $user_id );
		if ( ! in_array( self::MEMBER_ROLE, $wp_user->roles, true ) ) {
			$wp_user->add_role( self::MEMBER_ROLE );
		}
		update_user_meta( $user_id, 'ceam_approval_status', 'approved' );
		update_user_meta( $user_id, 'ceam_approved_by', get_current_user_id() );
		update_user_meta( $user_id, 'ceam_approved_at', current_time( 'mysql' ) );
		return true;
	}

	/**
	 * Decline a member: record the decision, remove the CA Member role
	 * if they hold it, and leave every other role and the account itself
	 * untouched. Declining never deletes the user.
	 *
	 * @param int $user_id User ID.
	 * @return bool True when the user exists and was declined.
	 */
	public static function decline_member( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$wp_user = new WP_User( $user_id );
		if ( in_array( self::MEMBER_ROLE, $wp_user->roles, true ) ) {
			$wp_user->remove_role( self::MEMBER_ROLE );
		}
		update_user_meta( $user_id, 'ceam_approval_status', 'declined' );
		return true;
	}

	/**
	 * Narrow quick decision for a pending member (0.85.0).
	 *
	 * The pending approval meta itself is the claim: one
	 * conditional update moves every duplicate pending row
	 * for this user to the decision, zero rows means somebody
	 * has already dealt with them, and no role or mail work
	 * happens for a stale tab. A target who can now
	 * manage_options is refused before the claim, so somebody
	 * promoted since registering cannot be declined and
	 * emailed from an old queue. Only the CA Member role is
	 * added or removed. Every other role, the account, any
	 * profile and any character claims stay as they are, and
	 * approval creates no profile or claims. Mail follows the
	 * recorded decision.
	 *
	 * The caller is responsible for capability, database
	 * readiness, nonce and any queue toggle. This method is
	 * deliberately not hooked to a request by itself.
	 *
	 * @param int    $user_id  User ID.
	 * @param string $decision approve or decline.
	 * @return array ok, reason (done, stale, invalid or
	 *               error), mail (null where mail is off or
	 *               not attempted, true handed to the mail
	 *               system, false failed) and claimed_rows.
	 */
	public static function quick_decide_pending_member( $user_id, $decision ) {
		global $wpdb;
		$user_id  = absint( $user_id );
		$decision = sanitize_key( (string) $decision );
		$result   = function( $ok, $reason, $mail = null, $claimed = 0 ) {
			return array(
				'ok'           => (bool) $ok,
				'reason'       => $reason,
				'mail'         => $mail,
				'claimed_rows' => (int) $claimed,
			);
		};
		if ( ! in_array( $decision, array( 'approve', 'decline' ), true ) ) {
			return $result( false, 'invalid' );
		}
		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			return $result( false, 'stale' );
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			// Changed since the queue was loaded, in the core
			// notice wording, not an unrecognised action.
			return $result( false, 'stale' );
		}
		$status  = 'approve' === $decision ? 'approved' : 'declined';
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->usermeta} SET meta_value = %s WHERE user_id = %d AND meta_key = 'ceam_approval_status' AND meta_value = 'pending'", $status, $user_id ) );
		if ( false === $claimed ) {
			return $result( false, 'error' );
		}
		if ( (int) $claimed < 1 ) {
			return $result( false, 'stale' );
		}
		// The claim was a direct meta update, so drop the
		// cached user and meta before touching roles or
		// reading anything back. Duplicate pending rows were
		// all claimed together above.
		wp_cache_delete( $user_id, 'user_meta' );
		clean_user_cache( $user_id );
		$user = new WP_User( $user_id );
		if ( 'approve' === $decision ) {
			if ( ! in_array( self::MEMBER_ROLE, (array) $user->roles, true ) ) {
				$user->add_role( self::MEMBER_ROLE );
			}
			update_user_meta( $user_id, 'ceam_approved_by', get_current_user_id() );
			update_user_meta( $user_id, 'ceam_approved_at', current_time( 'mysql' ) );
		} elseif ( in_array( self::MEMBER_ROLE, (array) $user->roles, true ) ) {
			$user->remove_role( self::MEMBER_ROLE );
		}
		wp_cache_delete( $user_id, 'user_meta' );
		clean_user_cache( $user_id );
		$mail = CEAM_Mail::notify_membership_decision( $user_id, $status );
		return $result( true, 'done', $mail, $claimed );
	}

	/**
	 * Users waiting for a decision, oldest first.
	 *
	 * @param string $status Approval status: pending or declined.
	 * @return WP_User[]
	 */
	private function users_by_status( $status ) {
		return get_users( array(
			'meta_key'   => 'ceam_approval_status',
			'meta_value' => $status,
			'number'     => 200,
			'orderby'    => 'registered',
			'order'      => 'ASC',
		) );
	}

	private function access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( $nonce_action );
	}

	private function target_user_id() {
		return isset( $_POST['ceam_user_id'] ) ? absint( $_POST['ceam_user_id'] ) : 0;
	}

	private function redirect( $key ) {
		$args = array( 'page' => 'ceam-onboarding' );
		if ( $key ) {
			$args['ceam_tool_message'] = $key;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function handle_approve() {
		$this->access( 'ceam_onboarding_approve' );
		$user_id = $this->target_user_id();
		if ( ! $user_id || 'pending' !== get_user_meta( $user_id, 'ceam_approval_status', true ) || ! self::approve_member( $user_id ) ) {
			$this->redirect( 'approve_failed' );
		}
		// 0.23.0 (Stage 6, Q4): tell the new member they were
		// approved - after the role and meta updates above.
		CEAM_Mail::notify_membership_decision( $user_id, 'approved' );
		$this->redirect( 'approved' );
	}

	public function handle_decline() {
		$this->access( 'ceam_onboarding_decline' );
		$user_id = $this->target_user_id();
		if ( ! $user_id || 'pending' !== get_user_meta( $user_id, 'ceam_approval_status', true ) || ! self::decline_member( $user_id ) ) {
			$this->redirect( 'decline_failed' );
		}
		// 0.23.0 (Stage 6, Q4): tell the new member they were
		// declined - after the decision has been recorded.
		CEAM_Mail::notify_membership_decision( $user_id, 'declined' );
		$this->redirect( 'declined' );
	}

	/**
	 * Send the ported-members one-off email (0.23.0, Stage 6).
	 *
	 * Manual firing only: this handler is the one place the email
	 * can be sent from, behind the button on this screen, a nonce
	 * and manage_options. The send itself (recipients, template,
	 * logging, recording the send) lives in CEAM_Mail. Simon's
	 * standing intention (2026-12-07): once he has used the
	 * button, he may instruct an update that removes it.
	 *
	 * @return void
	 */
	public function handle_email_ported_members() {
		$this->access( 'ceam_email_ported_members' );
		if ( ! CEAM_Mail::ported_member_ids() ) {
			$this->redirect( 'ported_email_none' );
		}
		$this->redirect( false === CEAM_Mail::send_ported_members_email() ? 'ported_email_queue_error' : 'ported_email_sent' );
	}

	public function handle_reopen() {
		$this->access( 'ceam_onboarding_reopen' );
		$user_id = $this->target_user_id();
		if ( ! $user_id || 'declined' !== get_user_meta( $user_id, 'ceam_approval_status', true ) || ! get_userdata( $user_id ) ) {
			$this->redirect( 'reopen_failed' );
		}
		update_user_meta( $user_id, 'ceam_approval_status', 'pending' );
		$this->redirect( 'reopened' );
	}

	private function message( $key ) {
		$messages = array(
			'approved'       => __( 'Member approved and given the CA Member role.', 'cosplay-event-attendees-manager' ),
			'approve_failed' => CEAM_Faults::tag( 'CEAM-MEMBER-001', __( 'That member could not be approved. They may already have been decided.', 'cosplay-event-attendees-manager' ) ),
			'declined'       => __( 'Member declined. Their account was not deleted.', 'cosplay-event-attendees-manager' ),
			'decline_failed' => CEAM_Faults::tag( 'CEAM-MEMBER-002', __( 'That member could not be declined. They may already have been decided.', 'cosplay-event-attendees-manager' ) ),
			'reopened'       => __( 'Member moved back to pending approval.', 'cosplay-event-attendees-manager' ),
			'reopen_failed'  => CEAM_Faults::tag( 'CEAM-MEMBER-003', __( 'That member could not be moved back to pending.', 'cosplay-event-attendees-manager' ) ),
			'imported'       => __( 'Peepso port run finished. Review the results below.', 'cosplay-event-attendees-manager' ),
			'no_peepso'      => CEAM_Faults::tag( 'CEAM-MEMBER-023', __( 'The Peepso member table was not found, so there is nothing to import.', 'cosplay-event-attendees-manager' ) ),
			'ported_email_sent' => __( 'The email to ported members has been queued. Nothing has been handed to the mail system yet; progress is on the Mail queue screen.', 'cosplay-event-attendees-manager' ),
			'ported_email_queue_error' => CEAM_Faults::tag( 'CEAM-MAIL-012', __( 'The bulk email could not be queued, so nothing was sent. CEAM never falls back to sending a list all at once. Check the database and the error log, then try again.', 'cosplay-event-attendees-manager' ) ),
			'ported_email_none' => CEAM_Faults::tag( 'CEAM-MEMBER-027', __( 'There are no ported members to email.', 'cosplay-event-attendees-manager' ) ),
		);
		return isset( $messages[ $key ] ) ? $messages[ $key ] : '';
	}

	/**
	 * Does the Peepso member table exist?
	 *
	 * @return bool
	 */
	private function peepso_table_exists() {
		global $wpdb;
		return $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}peepso_users'" ) === $wpdb->prefix . 'peepso_users';
	}

	/**
	 * PeepSo statuses present in the database, with counts.
	 *
	 * Shown on the port screen so the role mapping can be checked
	 * against what is actually there before running anything.
	 *
	 * @return array Role value => count.
	 */
	private function peepso_role_counts() {
		global $wpdb;
		if ( ! $this->peepso_table_exists() ) {
			return array();
		}
		$rows = $wpdb->get_results( "SELECT usr_role, COUNT(*) AS n FROM {$wpdb->prefix}peepso_users GROUP BY usr_role ORDER BY usr_role", ARRAY_A );
		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ $row['usr_role'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * Human label for a PeepSo status value.
	 *
	 * @param string|null $role Raw usr_role value.
	 * @return string
	 */
	private function peepso_role_label( $role ) {
		$labels = array(
			'member'    => __( 'Community Member', 'cosplay-event-attendees-manager' ),
			'admin'     => __( 'Community Administrator', 'cosplay-event-attendees-manager' ),
			'verified'  => __( 'Pending admin approval', 'cosplay-event-attendees-manager' ),
			'register'  => __( 'Pending email verification', 'cosplay-event-attendees-manager' ),
			'ban'       => __( 'Banned', 'cosplay-event-attendees-manager' ),
			'moderator' => __( 'Moderator', 'cosplay-event-attendees-manager' ),
			'user'      => __( 'User', 'cosplay-event-attendees-manager' ),
		);
		if ( null === $role ) {
			return __( 'No PeepSo record', 'cosplay-event-attendees-manager' );
		}
		return isset( $labels[ $role ] ) ? $labels[ $role ] : $role;
	}

	/**
	 * Whether the user already has any CEAM profile data.
	 *
	 * A user with CEAM data is never overwritten by the port - they are
	 * listed as skipped instead, so the two existing CEAM profiles
	 * (Cosplay Allstars and Reginald Clawsworth) are safe even though
	 * both hold the CA Member role.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	private function has_ceam_profile( $user_id ) {
		foreach ( array( 'ceam_town_city', 'ceam_postcode_area', 'ceam_biography', 'ceam_profile_image_id', 'ceam_birthdate', 'ceam_profile_visibility' ) as $key ) {
			if ( '' !== trim( (string) get_user_meta( $user_id, $key, true ) ) ) {
				return true;
			}
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) ) > 0;
	}

	/**
	 * Resolve a PeepSo custom field's post ID by its title, with the ID
	 * seen on this site as fallback.
	 *
	 * Custom field values live in wp_usermeta as
	 * peepso_user_field_{field post ID}.
	 *
	 * @param string $title    Field title as shown in PeepSo admin.
	 * @param int    $fallback Field post ID seen on this site.
	 * @return int
	 */
	private function peepso_custom_field_id( $title, $fallback ) {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'peepso_user_field' AND post_title = %s AND post_status = 'publish' ORDER BY ID ASC LIMIT 1", $title ) );
		return $id ? $id : $fallback;
	}

	/**
	 * Read one PeepSo profile field value for a user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Field key after the peepso_user_field_ prefix.
	 * @return string
	 */
	private function peepso_field_value( $user_id, $key ) {
		return trim( (string) get_user_meta( $user_id, 'peepso_user_field_' . $key, true ) );
	}

	/**
	 * Parse a PeepSo birthdate into YYYY-MM-DD, or refuse it.
	 *
	 * PeepSo stores the birthdate as a date string; a numeric value is
	 * treated as a Unix timestamp and anything else is tried with
	 * strtotime. A date in the future is never a valid birthdate and is
	 * skipped with a reason instead of being imported.
	 *
	 * @param string $raw Stored value.
	 * @return array array( date string or '', reason string or '' ).
	 */
	private function parse_peepso_birthdate( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return array( '', '' );
		}
		$today = current_time( 'Y-m-d' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			$parts = explode( '-', $raw );
			if ( ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
				return array( '', CEAM_Faults::tag( 'CEAM-MEMBER-025', __( 'Birthdate unreadable - skipped', 'cosplay-event-attendees-manager' ) ) );
			}
			if ( $raw > $today ) {
				return array( '', CEAM_Faults::tag( 'CEAM-MEMBER-025', __( 'Birthdate is in the future - skipped', 'cosplay-event-attendees-manager' ) ) );
			}
			return array( $raw, '' );
		}
		if ( ctype_digit( $raw ) ) {
			$date = gmdate( 'Y-m-d', (int) $raw );
			if ( $date > $today ) {
				return array( '', CEAM_Faults::tag( 'CEAM-MEMBER-025', __( 'Birthdate is in the future - skipped', 'cosplay-event-attendees-manager' ) ) );
			}
			return array( $date, '' );
		}
		$timestamp = strtotime( $raw );
		if ( false !== $timestamp ) {
			$date = gmdate( 'Y-m-d', $timestamp );
			if ( $date > $today ) {
				return array( '', CEAM_Faults::tag( 'CEAM-MEMBER-025', __( 'Birthdate is in the future - skipped', 'cosplay-event-attendees-manager' ) ) );
			}
			return array( $date, '' );
		}
		return array( '', CEAM_Faults::tag( 'CEAM-MEMBER-025', __( 'Birthdate unreadable - skipped', 'cosplay-event-attendees-manager' ) ) );
	}

	/**
	 * Find a member's PeepSo avatar file, if they have a custom one.
	 *
	 * Avatars are plain files: {peepso uploads}/users/{id}/
	 * {hash}-avatar-full.jpg (or {hash}-avatar.jpg), hash from user meta
	 * peepso_avatar_hash, custom flag in peepso_users.usr_avatar_custom.
	 * Both the default uploads location and the older wp-content/peepso
	 * location are tried. The PeepSo original is never moved or deleted.
	 *
	 * @param int $user_id User ID.
	 * @return array array( status, path, note ). Status is one of found,
	 *               not_found, none, invalid.
	 */
	private function find_peepso_avatar( $user_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT usr_avatar_custom FROM {$wpdb->prefix}peepso_users WHERE usr_id = %d", $user_id ) );
		if ( ! $row || 1 !== (int) $row->usr_avatar_custom ) {
			return array( 'status' => 'none', 'path' => '', 'note' => __( 'No custom PeepSo avatar', 'cosplay-event-attendees-manager' ) );
		}
		$hash = trim( (string) get_user_meta( $user_id, 'peepso_avatar_hash', true ) );
		if ( '' === $hash ) {
			return array( 'status' => 'not_found', 'path' => '', 'note' => CEAM_Faults::tag( 'CEAM-MEMBER-026', __( 'Avatar marked custom but no file hash found', 'cosplay-event-attendees-manager' ) ) );
		}
		$hash    = sanitize_file_name( $hash );
		$uploads = wp_upload_dir();
		$bases   = array();
		if ( ! empty( $uploads['basedir'] ) ) {
			$bases[] = trailingslashit( $uploads['basedir'] ) . 'peepso/users/' . $user_id . '/';
		}
		$bases[] = WP_CONTENT_DIR . '/peepso/users/' . $user_id . '/';
		foreach ( $bases as $base ) {
			foreach ( array( $hash . '-avatar-full.jpg', $hash . '-avatar.jpg' ) as $file ) {
				$path = $base . $file;
				if ( ! is_file( $path ) ) {
					continue;
				}
				$type = wp_check_filetype( $path );
				if ( 'image/jpeg' !== $type['type'] ) {
					return array( 'status' => 'invalid', 'path' => $path, 'note' => CEAM_Faults::tag( 'CEAM-MEMBER-026', __( 'Avatar file is not a JPEG', 'cosplay-event-attendees-manager' ) ) );
				}
				return array( 'status' => 'found', 'path' => $path, 'note' => '' );
			}
		}
		return array( 'status' => 'not_found', 'path' => '', 'note' => CEAM_Faults::tag( 'CEAM-MEMBER-026', __( 'Avatar file not found in the PeepSo uploads folder', 'cosplay-event-attendees-manager' ) ) );
	}

	/**
	 * Copy a PeepSo avatar file into the Media Library.
	 *
	 * The PeepSo file is copied to a temporary file first, so the
	 * original is left untouched; media_handle_sideload() moves the
	 * temporary copy into the library.
	 *
	 * @param int    $user_id User ID (for the attachment title).
	 * @param string $path    Full path to the PeepSo avatar file.
	 * @return int|WP_Error Attachment ID, or an error.
	 */
	private function import_avatar( $user_id, $path ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( 'ceam-peepso-avatar-' . $user_id . '.jpg' );
		if ( ! $tmp || ! copy( $path, $tmp ) ) {
			return new WP_Error( 'ceam_avatar_copy', CEAM_Faults::tag( 'CEAM-MEMBER-026', __( 'Could not copy the PeepSo avatar file.', 'cosplay-event-attendees-manager' ) ) );
		}
		$file = array(
			'name'     => 'peepso-avatar-' . $user_id . '.jpg',
			'tmp_name' => $tmp,
			'type'     => 'image/jpeg',
			'error'    => 0,
			'size'     => filesize( $tmp ),
		);
		$attachment_id = media_handle_sideload( $file, 0 );
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}
		return absint( $attachment_id );
	}

	/**
	 * Collect every CA Member and work out what the port would do.
	 *
	 * Nothing is written here - this is used by both the dry-run preview
	 * and the real run, so the preview shows exactly what the run will do.
	 *
	 * Eligibility: the user holds the um_ca-member role AND their PeepSo
	 * status is Community Member or Community Administrator. Everyone
	 * else is listed with the reason they are excluded, so the preview
	 * can be checked against the membership before anything is imported.
	 *
	 * @return array array( available, candidates, counts ).
	 */
	private function collect_port_candidates() {
		global $wpdb;
		$result = array(
			'available'  => $this->peepso_table_exists(),
			'candidates' => array(),
			'counts'     => array( 'total' => 0, 'eligible' => 0, 'skipped' => 0 ),
		);
		if ( ! $result['available'] ) {
			return $result;
		}
		$city_id      = $this->peepso_custom_field_id( 'City', 3678 );
		$character_id = $this->peepso_custom_field_id( 'Character Info', 2030 );
		$users = get_users( array(
			'role'    => self::MEMBER_ROLE,
			'number'  => 0,
			'orderby' => 'display_name',
			'order'   => 'ASC',
		) );
		foreach ( $users as $user ) {
			$user_id = (int) $user->ID;
			$peepso  = $wpdb->get_row( $wpdb->prepare( "SELECT usr_role, usr_avatar_custom FROM {$wpdb->prefix}peepso_users WHERE usr_id = %d", $user_id ) );
			$candidate = array(
				'user_id'       => $user_id,
				'display_name'  => $user->display_name,
				'user_email'    => $user->user_email,
				'username'      => $user->user_login,
				'peepso_role'   => $peepso ? $peepso->usr_role : null,
				'eligible'      => false,
				'skip_reason'   => '',
				'town'          => '',
				'biography'     => '',
				'birthdate'     => '',
				'birthdate_note' => '',
				'avatar'        => array( 'status' => 'none', 'path' => '', 'note' => '' ),
			);
			if ( ! $peepso ) {
				$candidate['skip_reason'] = CEAM_Faults::tag( 'CEAM-MEMBER-024', __( 'No PeepSo record', 'cosplay-event-attendees-manager' ) );
			} elseif ( ! in_array( $peepso->usr_role, self::$port_eligible_roles, true ) ) {
				$candidate['skip_reason'] = CEAM_Faults::tag( 'CEAM-MEMBER-024', sprintf(
					/* translators: %s: PeepSo status label. */
					__( 'PeepSo status: %s', 'cosplay-event-attendees-manager' ),
					$this->peepso_role_label( $peepso->usr_role )
				) );
			} elseif ( get_user_meta( $user_id, 'ceam_ported_from_peepso', true ) ) {
				$candidate['skip_reason'] = CEAM_Faults::tag( 'CEAM-MEMBER-024', sprintf(
					/* translators: %s: date the member was ported. */
					__( 'Already ported on %s', 'cosplay-event-attendees-manager' ),
					get_user_meta( $user_id, 'ceam_ported_from_peepso', true )
				) );
			} elseif ( $this->has_ceam_profile( $user_id ) ) {
				$candidate['skip_reason'] = CEAM_Faults::tag( 'CEAM-MEMBER-024', __( 'Already has a CEAM profile', 'cosplay-event-attendees-manager' ) );
			} else {
				$candidate['eligible'] = true;
			}
			if ( $candidate['eligible'] ) {
				$candidate['town'] = $this->peepso_field_value( $user_id, $city_id );
				$about_me = trim( (string) get_user_meta( $user_id, 'description', true ) );
				$character_info = $this->peepso_field_value( $user_id, $character_id );
				if ( '' !== $about_me && '' !== $character_info ) {
					$candidate['biography'] = $about_me . "\n\n" . __( 'Characters: ', 'cosplay-event-attendees-manager' ) . $character_info;
				} elseif ( '' !== $character_info ) {
					$candidate['biography'] = __( 'Characters: ', 'cosplay-event-attendees-manager' ) . $character_info;
				} else {
					$candidate['biography'] = $about_me;
				}
				list( $candidate['birthdate'], $candidate['birthdate_note'] ) = $this->parse_peepso_birthdate( $this->peepso_field_value( $user_id, 'birthdate' ) );
				$candidate['avatar'] = $this->find_peepso_avatar( $user_id );
			}
			$result['candidates'][] = $candidate;
			++$result['counts']['total'];
			if ( $candidate['eligible'] ) {
				++$result['counts']['eligible'];
			} else {
				++$result['counts']['skipped'];
			}
		}
		return $result;
	}

	/**
	 * Import one eligible candidate.
	 *
	 * Writes only fields that have a value. The profile visibility is
	 * set to the default profile visibility from the Settings screen
	 * (Public unless the admin changed it).
	 *
	 * @param array $candidate Candidate from collect_port_candidates().
	 * @return array array( status, notes ). Status: imported, skipped, failed.
	 */
	private function import_candidate( $candidate ) {
		$user_id = (int) $candidate['user_id'];
		if ( ! $candidate['eligible'] ) {
			return array( 'status' => 'skipped', 'notes' => array( $candidate['skip_reason'] ) );
		}
		$notes = array();
		if ( '' !== $candidate['town'] ) {
			update_user_meta( $user_id, 'ceam_town_city', $candidate['town'] );
		}
		if ( '' !== $candidate['biography'] ) {
			update_user_meta( $user_id, 'ceam_biography', $candidate['biography'] );
		}
		if ( '' !== $candidate['birthdate'] ) {
			update_user_meta( $user_id, 'ceam_birthdate', $candidate['birthdate'] );
		} elseif ( '' !== $candidate['birthdate_note'] ) {
			$notes[] = $candidate['birthdate_note'];
		}
		if ( 'found' === $candidate['avatar']['status'] ) {
			$attachment_id = $this->import_avatar( $user_id, $candidate['avatar']['path'] );
			if ( is_wp_error( $attachment_id ) ) {
				$notes[] = CEAM_Faults::tag( 'CEAM-MEMBER-026', sprintf(
					/* translators: %s: avatar error message. */
					__( 'Avatar not migrated: %s', 'cosplay-event-attendees-manager' ),
					$attachment_id->get_error_message()
				) );
			} else {
				update_user_meta( $user_id, 'ceam_profile_image_id', $attachment_id );
			}
		} elseif ( 'not_found' === $candidate['avatar']['status'] || 'invalid' === $candidate['avatar']['status'] ) {
			$notes[] = $candidate['avatar']['note'];
		}
		update_user_meta( $user_id, 'ceam_profile_visibility', CEAM_Member_Portal::get_default_profile_visibility() );
		update_user_meta( $user_id, 'ceam_ported_from_peepso', current_time( 'mysql' ) );
		return array( 'status' => 'imported', 'notes' => $notes );
	}

	public function handle_import() {
		$this->access( 'ceam_peepso_import' );
		if ( ! $this->peepso_table_exists() ) {
			$this->redirect( 'no_peepso' );
		}
		$collected = $this->collect_port_candidates();
		$rows      = array();
		$counts    = array( 'imported' => 0, 'skipped' => 0, 'failed' => 0 );
		foreach ( $collected['candidates'] as $candidate ) {
			if ( ! $candidate['eligible'] ) {
				++$counts['skipped'];
				$rows[] = array(
					'user_id'      => $candidate['user_id'],
					'display_name' => $candidate['display_name'],
					'status'       => 'skipped',
					'notes'        => array( $candidate['skip_reason'] ),
				);
				continue;
			}
			$result = $this->import_candidate( $candidate );
			++$counts[ $result['status'] ];
			$rows[] = array(
				'user_id'      => $candidate['user_id'],
				'display_name' => $candidate['display_name'],
				'status'       => $result['status'],
				'notes'        => $result['notes'],
			);
		}
		update_option( self::PORT_LOG_OPTION, array(
			'run_at'   => current_time( 'mysql' ),
			'run_by'   => get_current_user_id(),
			'counts'   => $counts,
			'rows'     => $rows,
		), false );
		$this->redirect( 'imported' );
	}

	/**
	 * Render the onboarding admin page: pending approvals, then the port.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$msg = isset( $_GET['ceam_tool_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_tool_message'] ) ) : '';
		$tab = isset( $_GET['ceam_tab'] ) && 'declined' === $_GET['ceam_tab'] ? 'declined' : 'pending';
		$pending  = $this->users_by_status( 'pending' );
		$declined = $this->users_by_status( 'declined' );
		$users    = 'declined' === $tab ? $declined : $pending;
		$preview  = isset( $_GET['ceam_peepso_preview'] ) && '1' === $_GET['ceam_peepso_preview'];
		$collected = $preview || isset( $_GET['ceam_tool_message'] ) ? $this->collect_port_candidates() : null;
		$log = get_option( self::PORT_LOG_OPTION );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Member onboarding', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( $msg ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $this->message( $msg ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( 'um_ca-member' === get_option( 'default_role' ) ) : ?>
				<div class="notice notice-warning"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-004', __( 'New User Default Role is currently CA Member, so new accounts already hold the member role before they are approved here. Set Settings → General → New User Default Role to Subscriber if approval should gate membership.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Pending approvals', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'New accounts are listed here when they register. Approving adds the CA Member role; declining keeps the account but does not make them a member, and never deletes the user.', 'cosplay-event-attendees-manager' ); ?></p>
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-onboarding&ceam_tab=pending' ) ); ?>"<?php echo 'pending' === $tab ? ' class="current"' : ''; ?>><?php esc_html_e( 'Pending', 'cosplay-event-attendees-manager' ); ?> <span class="count">(<?php echo esc_html( count( $pending ) ); ?>)</span></a> | </li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-onboarding&ceam_tab=declined' ) ); ?>"<?php echo 'declined' === $tab ? ' class="current"' : ''; ?>><?php esc_html_e( 'Declined', 'cosplay-event-attendees-manager' ); ?> <span class="count">(<?php echo esc_html( count( $declined ) ); ?>)</span></a></li>
			</ul>
			<?php if ( $users ) : ?>
				<table class="widefat striped" style="max-width: 900px;">
					<thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Username', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Email', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Registered', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Action', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $users as $user ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $user->display_name ); ?></strong></td>
								<td><?php echo esc_html( $user->user_login ); ?></td>
								<td><?php echo esc_html( $user->user_email ); ?></td>
								<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $user->user_registered ) ) ); ?></td>
								<td>
									<?php if ( 'pending' === $tab ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
											<input type="hidden" name="action" value="ceam_onboarding_approve"><input type="hidden" name="ceam_user_id" value="<?php echo absint( $user->ID ); ?>"><?php wp_nonce_field( 'ceam_onboarding_approve' ); ?>
											<?php submit_button( __( 'Approve', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
										</form>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
											<input type="hidden" name="action" value="ceam_onboarding_decline"><input type="hidden" name="ceam_user_id" value="<?php echo absint( $user->ID ); ?>"><?php wp_nonce_field( 'ceam_onboarding_decline' ); ?>
											<?php submit_button( __( 'Decline', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
										</form>
									<?php else : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
											<input type="hidden" name="action" value="ceam_onboarding_reopen"><input type="hidden" name="ceam_user_id" value="<?php echo absint( $user->ID ); ?>"><?php wp_nonce_field( 'ceam_onboarding_reopen' ); ?>
											<?php submit_button( __( 'Move back to pending', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
										</form>
									<?php endif; ?>
								</td>
							</tr>
							<?php if ( 'pending' === $tab ) : ?>
								<?php // 0.92.0: the applicant's signup answers, when they gave any, so the decision is never made on a name and an email alone. ?>
								<?php $signup_answers = CEAM_Signup_Questions::answers_for_user( $user->ID ); ?>
								<?php if ( $signup_answers ) : ?>
									<tr>
										<td colspan="5">
											<strong><?php esc_html_e( 'Signup answers', 'cosplay-event-attendees-manager' ); ?></strong>
											<dl>
												<?php foreach ( $signup_answers as $signup_answer ) : ?>
													<dt><?php echo esc_html( $signup_answer['question'] ); ?></dt>
													<dd><?php echo '' !== $signup_answer['answer'] ? nl2br( esc_html( $signup_answer['answer'] ) ) : esc_html__( 'No answer given.', 'cosplay-event-attendees-manager' ); ?></dd>
												<?php endforeach; ?>
											</dl>
										</td>
									</tr>
								<?php endif; ?>
							<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><?php echo esc_html( 'pending' === $tab ? __( 'No members are waiting for approval.', 'cosplay-event-attendees-manager' ) : __( 'No members have been declined.', 'cosplay-event-attendees-manager' ) ); ?></p>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Peepso member port', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Imports the existing Peepso members into CEAM profiles. Only members holding the CA Member role whose Peepso status is Community Member or Community Administrator are imported. City becomes town, About Me becomes biography with their Character Info text appended, birthdate is imported, and a PeepSo avatar is copied into the Media Library as their profile image. Imported profiles start with the default profile visibility chosen on the Settings screen. Members already ported, and members who already have a CEAM profile, are skipped, so the port is safe to run more than once.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php if ( null === $collected ) : ?>
				<p><a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-onboarding&ceam_peepso_preview=1' ) ); ?>"><?php esc_html_e( 'Preview import', 'cosplay-event-attendees-manager' ); ?></a></p>
			<?php elseif ( ! $collected['available'] ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-023', __( 'The Peepso member table was not found in this database, so there is nothing to import.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php else : ?>
				<p>
					<?php
					echo esc_html( sprintf(
						/* translators: 1: number of CA Members, 2: number eligible, 3: number skipped. */
						__( '%1$d members hold the CA Member role: %2$d would be imported, %3$d skipped.', 'cosplay-event-attendees-manager' ),
						$collected['counts']['total'],
						$collected['counts']['eligible'],
						$collected['counts']['skipped']
					) );
					?>
				</p>
				<p><?php esc_html_e( 'PeepSo statuses found in the database:', 'cosplay-event-attendees-manager' ); ?>
					<?php
					$role_bits = array();
					foreach ( $this->peepso_role_counts() as $role => $count ) {
						$role_bits[] = $this->peepso_role_label( $role ) . ' (' . number_format_i18n( $count ) . ')';
					}
					echo esc_html( implode( ', ', $role_bits ) );
					?>
				</p>
				<?php if ( ! $preview ) : ?>
					<p><a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-onboarding&ceam_peepso_preview=1' ) ); ?>"><?php esc_html_e( 'Preview import', 'cosplay-event-attendees-manager' ); ?></a></p>
				<?php endif; ?>
				<?php if ( $preview ) : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'PeepSo status', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Town', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Biography', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Birthdate', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Avatar', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Result', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $collected['candidates'] as $candidate ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $candidate['display_name'] ); ?></strong><br><small><?php echo esc_html( $candidate['user_email'] ); ?></small></td>
									<td><?php echo esc_html( $this->peepso_role_label( $candidate['peepso_role'] ) ); ?></td>
									<td><?php echo $candidate['town'] ? esc_html( $candidate['town'] ) : '&mdash;'; ?></td>
									<td><?php echo $candidate['biography'] ? nl2br( esc_html( $candidate['biography'] ) ) : '&mdash;'; ?></td>
									<td><?php echo $candidate['birthdate'] ? esc_html( $candidate['birthdate'] ) : '&mdash;'; ?><?php if ( $candidate['birthdate_note'] ) : ?><br><small><?php echo esc_html( $candidate['birthdate_note'] ); ?></small><?php endif; ?></td>
									<td>
										<?php
										if ( 'found' === $candidate['avatar']['status'] ) {
											esc_html_e( 'Found - will be copied', 'cosplay-event-attendees-manager' );
										} elseif ( 'none' === $candidate['avatar']['status'] ) {
											echo '&mdash;';
										} else {
											echo esc_html( $candidate['avatar']['note'] );
										}
										?>
									</td>
									<td><?php echo $candidate['eligible'] ? esc_html__( 'Would import', 'cosplay-event-attendees-manager' ) : esc_html( $candidate['skip_reason'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php if ( $collected['counts']['eligible'] > 0 ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="ceam_peepso_import"><?php wp_nonce_field( 'ceam_peepso_import' ); ?>
							<p><?php esc_html_e( 'Check the preview above first. Running the import writes the values shown for every member marked “Would import”.', 'cosplay-event-attendees-manager' ); ?></p>
							<?php submit_button( __( 'Run the import', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?>
						</form>
					<?php else : ?>
						<p><?php esc_html_e( 'Nobody is left to import.', 'cosplay-event-attendees-manager' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( is_array( $log ) && ! empty( $log['rows'] ) ) : ?>
				<h2><?php esc_html_e( 'Last port run', 'cosplay-event-attendees-manager' ); ?></h2>
				<p>
					<?php
					echo esc_html( sprintf(
						/* translators: 1: run date, 2: imported count, 3: skipped count, 4: failed count. */
						__( 'Run on %1$s: %2$d imported, %3$d skipped, %4$d failed.', 'cosplay-event-attendees-manager' ),
						isset( $log['run_at'] ) ? $log['run_at'] : '',
						isset( $log['counts']['imported'] ) ? (int) $log['counts']['imported'] : 0,
						isset( $log['counts']['skipped'] ) ? (int) $log['counts']['skipped'] : 0,
						isset( $log['counts']['failed'] ) ? (int) $log['counts']['failed'] : 0
					) );
					?>
				</p>
				<table class="widefat striped" style="max-width: 900px;">
					<thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Result', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Notes', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $log['rows'] as $row ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $row['display_name'] ); ?></strong></td>
								<td><?php echo esc_html( ucfirst( $row['status'] ) ); ?></td>
								<td><?php echo ! empty( $row['notes'] ) ? esc_html( implode( '; ', $row['notes'] ) ) : '&mdash;'; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Email ported members', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'A one-off email to the members the port imported, telling them their profile is now on the website and inviting them to check it. The wording is the "Ported members one-off email" template on the Settings screen. This button is the only way the email is sent - it never fires automatically. Every send is recorded in the Mail log.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php $ported_ids = CEAM_Mail::ported_member_ids(); ?>
			<?php $ported_sent = get_option( CEAM_Mail::PORTED_SENT_OPTION ); ?>
			<?php if ( $ported_sent && ! empty( $ported_sent['sent_at'] ) ) : ?>
				<p>
					<?php
					echo esc_html( sprintf(
						/* translators: 1: date the email was sent, 2: number of emails accepted. */
						! empty( $ported_sent['queued'] ) ? __( 'This email was queued on %1$s for %2$d recipient(s). Queueing again will email every ported member again.', 'cosplay-event-attendees-manager' ) : __( 'This email was sent on %1$s (%2$d email(s) accepted by wp_mail()). Sending again will email every ported member again.', 'cosplay-event-attendees-manager' ),
						$ported_sent['sent_at'],
						isset( $ported_sent['count'] ) ? (int) $ported_sent['count'] : 0
					) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( $ported_ids ) : ?>
				<p>
					<?php
					echo esc_html( sprintf(
						/* translators: %d: number of ported members. */
						__( '%d ported member(s) would receive it.', 'cosplay-event-attendees-manager' ),
						count( $ported_ids )
					) );
					?>
				</p>
				<p><?php echo esc_html( CEAM_Mail::bulk_warning_text( count( $ported_ids ) ) ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ceam_email_ported_members"><?php wp_nonce_field( 'ceam_email_ported_members' ); ?>
					<p><button type="submit" class="button button-primary ceam-confirm-submit" data-ceam-confirm-label="<?php esc_attr_e( 'Click again to queue the email', 'cosplay-event-attendees-manager' ); ?>"><?php esc_html_e( 'Email ported members about their profile', 'cosplay-event-attendees-manager' ); ?></button></p>
				</form>
				<?php echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data. ?>
			<?php else : ?>
				<p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-027', __( 'No members have been ported yet, so there is nobody to email.', 'cosplay-event-attendees-manager' ) ) ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
