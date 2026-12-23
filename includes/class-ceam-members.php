<?php
/**
 * Administrator member management (0.21.0, Stage 4).
 *
 * The Members screen is the admin side of membership: every CA Member
 * in one list, with search and filters, a full profile view, admin
 * editing of profile fields and character capabilities, per-member
 * registration history, status indicators, the inactive status and
 * admin-initiated account closure.
 *
 * It is deliberately distinct from Member onboarding (0.19.0), which
 * is new-account approval only: approved members never appear there
 * again. The two screens link to each other rather than merging.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Members {

	/** User-meta key holding the member status: 'inactive', or absent. */
	const STATUS_META = 'ceam_member_status';

	/** User-meta key holding the last profile-update time (MySQL datetime). */
	const UPDATED_META = 'ceam_profile_updated_at';

	/**
	 * CEAM profile fields stored as user meta.
	 *
	 * Same list as CEAM_Onboarding::has_ceam_profile() - the two
	 * definitions must stay in sync. A member "has a CEAM profile"
	 * when any of these is set, or when they have member_characters
	 * rows (a proposer linked on approval has characters but may
	 * not have filled in the profile form yet).
	 */
	private static $profile_meta_keys = array( 'ceam_town_city', 'ceam_postcode_area', 'ceam_biography', 'ceam_profile_image_id', 'ceam_birthdate', 'ceam_profile_visibility' );

	/**
	 * Register the menu and the admin-post handlers.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_ceam_members_save_profile', array( $this, 'handle_save_profile' ) );
		add_action( 'admin_post_ceam_members_set_status', array( $this, 'handle_set_status' ) );
		add_action( 'admin_post_ceam_members_close_account', array( $this, 'handle_close_account' ) );
	}

	/**
	 * Add the Members screen under Event Attendees.
	 *
	 * @return void
	 */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Members', 'cosplay-event-attendees-manager' ), __( 'Members', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-members', array( $this, 'render' ) );
	}

	/**
	 * Whether a member is inactive.
	 *
	 * Inactive is a per-member data state: the meta value is
	 * 'inactive', or the meta is absent (active). Anything else
	 * counts as active, so a stray value can never hide a member.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool
	 */
	public static function is_member_inactive( $user_id ) {
		return 'inactive' === get_user_meta( $user_id, self::STATUS_META, true );
	}

	/**
	 * Display label for a member's status.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string Active or Inactive.
	 */
	public static function member_status_label( $user_id ) {
		return self::is_member_inactive( $user_id ) ? __( 'Inactive', 'cosplay-event-attendees-manager' ) : __( 'Active', 'cosplay-event-attendees-manager' );
	}

	/**
	 * Whether a user has a CEAM profile.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool
	 */
	public static function has_ceam_profile( $user_id ) {
		foreach ( self::$profile_meta_keys as $key ) {
			if ( '' !== trim( (string) get_user_meta( $user_id, $key, true ) ) ) {
				return true;
			}
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['member_characters']} WHERE user_id = %d", $user_id ) ) > 0;
	}

	/**
	 * IDs of CA Members who have a profile, using the same
	 * batched test as get_member_counts(): any profile meta key
	 * holds a non-empty value, or the member has at least one
	 * claimed character. This is the shared source for member
	 * counts and targeted announcement audiences, so those
	 * figures cannot drift apart.
	 *
	 * @param array|null $user_ids Specific user IDs to test, or
	 *                             null for every CA Member.
	 * @return int[] Matching user IDs, in the order tested.
	 */
	public static function member_ids_with_profile( $user_ids = null ) {
		if ( null === $user_ids ) {
			$user_ids = get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $user_ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		global $wpdb;
		$tables            = CEAM_Database::get_table_names();
		$placeholders      = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$meta_placeholders = implode( ',', array_fill( 0, count( self::$profile_meta_keys ), '%s' ) );
		$with_meta         = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE user_id IN ({$placeholders}) AND meta_key IN ({$meta_placeholders}) AND meta_value <> ''",
			array_merge( $ids, self::$profile_meta_keys )
		) );
		$with_characters   = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT user_id FROM {$tables['member_characters']} WHERE user_id IN ({$placeholders})",
			$ids
		) );
		$with_profile      = array();
		foreach ( array_merge( (array) $with_meta, (array) $with_characters ) as $id ) {
			$with_profile[ (int) $id ] = true;
		}
		$matching = array();
		foreach ( $ids as $id ) {
			if ( isset( $with_profile[ $id ] ) ) {
				$matching[] = $id;
			}
		}
		return $matching;
	}

	/**
	 * Completeness band for a percentage (Q1 filter).
	 *
	 * Bands: incomplete is under 50%, partly complete is 50–99%,
	 * complete is 100%. A first-time member is at 50% (name + email),
	 * so "incomplete" really means "name or email missing, or a
	 * profile that was never started".
	 *
	 * @param int $percent Completeness percentage.
	 * @return string incomplete, partly or complete.
	 */
	public static function completeness_band( $percent ) {
		if ( $percent >= 100 ) {
			return 'complete';
		}
		if ( $percent >= 50 ) {
			return 'partly';
		}
		return 'incomplete';
	}

	/**
	 * Labels for the completeness bands, in filter order.
	 *
	 * @return array Band key => label.
	 */
	public static function completeness_band_labels() {
		return array(
			'incomplete' => __( 'Incomplete (under 50%)', 'cosplay-event-attendees-manager' ),
			'partly'     => __( 'Partly complete (50–99%)', 'cosplay-event-attendees-manager' ),
			'complete'   => __( 'Complete (100%)', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Dashboard member counts (regardless-fix, 0.21.0).
	 *
	 * Total CA Members, how many of them have a CEAM profile, and
	 * how many are inactive. The profile check is done in two
	 * batched queries (any CEAM meta set, or any member_characters
	 * rows) rather than once per member.
	 *
	 * @return array total, with_profile, inactive.
	 */
	public static function get_member_counts() {
		$members = get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) );
		$total   = count( $members );
		if ( ! $total ) {
			return array( 'total' => 0, 'with_profile' => 0, 'inactive' => 0 );
		}
		$ids          = array_map( 'absint', $members );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		global $wpdb;
		$with_profile = count( self::member_ids_with_profile( $ids ) );
		$inactive = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE user_id IN ({$placeholders}) AND meta_key = 'ceam_member_status' AND meta_value = 'inactive'",
			$ids
		) );
		return array( 'total' => $total, 'with_profile' => $with_profile, 'inactive' => $inactive );
	}

	/**
	 * Batched per-member facts for a list of user IDs.
	 *
	 * Two queries: which of them have a CEAM profile (any CEAM meta
	 * set, or any member_characters rows) and which have ever held a
	 * registration. The list screen uses these instead of querying
	 * once per member.
	 *
	 * @param array $user_ids WordPress user IDs.
	 * @return array with_profile (id => true), ever_registered (id => true).
	 */
	private static function member_fact_sets( $user_ids ) {
		$sets = array( 'with_profile' => array(), 'ever_registered' => array() );
		$user_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $user_ids ) ) ) );
		if ( ! $user_ids ) {
			return $sets;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$placeholders = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );
		foreach ( self::member_ids_with_profile( $user_ids ) as $id ) {
			$sets['with_profile'][ (int) $id ] = true;
		}
		$registered = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT user_id FROM {$tables['registrations']} WHERE user_id IN ({$placeholders})",
			$user_ids
		) );
		foreach ( $registered as $id ) {
			$sets['ever_registered'][ (int) $id ] = true;
		}
		return $sets;
	}

	/**
	 * Notice text for a message key.
	 *
	 * @param string $key Message key from the URL.
	 * @return string
	 */
	private function message( $key ) {
		$messages = array(
			'saved'                 => __( 'Member profile saved.', 'cosplay-event-attendees-manager' ),
			'edit_failed'           => CEAM_Faults::tag( 'CEAM-MEMBER-008', __( 'That member profile could not be saved. Please try again.', 'cosplay-event-attendees-manager' ) ),
			'edit_invalid_postcode' => CEAM_Faults::tag( 'CEAM-MEMBER-009', __( 'The postcode area was not recognised, so nothing was saved. Enter the outward code only, for example BN11.', 'cosplay-event-attendees-manager' ) ),
			'edit_invalid_birthdate' => CEAM_Faults::tag( 'CEAM-MEMBER-010', __( 'The birthdate was not recognised, so nothing was saved. Enter a real date in the past.', 'cosplay-event-attendees-manager' ) ),
			'not_member'            => CEAM_Faults::tag( 'CEAM-MEMBER-005', __( 'That user is not a CA Member.', 'cosplay-event-attendees-manager' ) ),
			'status_inactive'       => __( 'Member marked inactive. They are hidden from the member directory and the finder, and cannot register for events.', 'cosplay-event-attendees-manager' ),
			'status_active'         => __( 'Member marked active again.', 'cosplay-event-attendees-manager' ),
			'status_failed'         => CEAM_Faults::tag( 'CEAM-MEMBER-019', __( 'That member status could not be changed.', 'cosplay-event-attendees-manager' ) ),
			'status_self'           => CEAM_Faults::tag( 'CEAM-MEMBER-020', __( 'You cannot change your own member status here. Ask another administrator.', 'cosplay-event-attendees-manager' ) ),
			'closed'                => __( 'Member account closed. Their personal information was deleted; their registrations are kept as an unlinked record.', 'cosplay-event-attendees-manager' ),
			'close_failed'          => CEAM_Faults::tag( 'CEAM-MEMBER-021', __( 'That account could not be closed.', 'cosplay-event-attendees-manager' ) ),
			'close_refused_admin'   => CEAM_Faults::tag( 'CEAM-MEMBER-022', __( 'Administrators cannot be closed from the Members screen. Use Users in the WordPress admin.', 'cosplay-event-attendees-manager' ) ),
		);
		return isset( $messages[ $key ] ) ? $messages[ $key ] : '';
	}

	/**
	 * Redirect back to the Members screen with a message.
	 *
	 * @param string $key Message key, or '' for none.
	 * @param int    $member_id Member to show, or 0 for the list.
	 * @param array  $extra Extra query arguments.
	 * @return void
	 */
	private function redirect( $key, $member_id = 0, $extra = array() ) {
		$args = array( 'page' => 'ceam-members' );
		if ( $member_id ) {
			$args['member_id'] = $member_id;
		}
		if ( $key ) {
			$args['ceam_members_message'] = $key;
		}
		$args = array_merge( $args, $extra );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the Members screen: list, or one member's record.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		wp_enqueue_style( 'ceam-admin' );
		$msg = isset( $_GET['ceam_members_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_members_message'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Members', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( $msg && $this->message( $msg ) ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $this->message( $msg ) ); ?></p></div>
			<?php endif; ?>
			<?php
			if ( isset( $_GET['member_id'] ) ) {
				$this->render_detail( absint( $_GET['member_id'] ) );
			} else {
				$this->render_list();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render the member list (Q1, Q7).
	 *
	 * Every user holding the CA Member role, with search (name,
	 * email, username) and filters for profile, visibility,
	 * completeness band and status. Completeness is computed with
	 * the same helper the member profile uses
	 * (CEAM_Member_Portal::get_profile_completeness()), so the
	 * numbers here always match what the member sees.
	 *
	 * @return void
	 */
	private function render_list() {
		$search             = isset( $_GET['ceam_member_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_member_search'] ) ) : '';
		$filter_profile     = isset( $_GET['ceam_filter_profile'] ) ? sanitize_key( wp_unslash( $_GET['ceam_filter_profile'] ) ) : 'all';
		$filter_visibility  = isset( $_GET['ceam_filter_visibility'] ) ? sanitize_key( wp_unslash( $_GET['ceam_filter_visibility'] ) ) : 'all';
		$filter_completeness = isset( $_GET['ceam_filter_completeness'] ) ? sanitize_key( wp_unslash( $_GET['ceam_filter_completeness'] ) ) : 'all';
		$filter_status      = isset( $_GET['ceam_filter_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_filter_status'] ) ) : 'all';
		if ( ! in_array( $filter_profile, array( 'all', 'with', 'without' ), true ) ) {
			$filter_profile = 'all';
		}
		if ( ! in_array( $filter_visibility, array( 'all', 'private', 'members', 'public' ), true ) ) {
			$filter_visibility = 'all';
		}
		if ( ! in_array( $filter_completeness, array( 'all', 'incomplete', 'partly', 'complete' ), true ) ) {
			$filter_completeness = 'all';
		}
		if ( ! in_array( $filter_status, array( 'all', 'active', 'inactive' ), true ) ) {
			$filter_status = 'all';
		}
		$query_args = array(
			'role'    => CEAM_Onboarding::MEMBER_ROLE,
			'orderby' => 'display_name',
			'order'   => 'ASC',
			'number'  => 201,
		);
		if ( '' !== $search ) {
			$query_args['search']         = '*' . $search . '*';
			$query_args['search_columns'] = array( 'display_name', 'user_email', 'user_login' );
		}
		$users     = get_users( $query_args );
		$total_members = count( $users );
		$truncated = $total_members > 200;
		if ( $truncated ) {
			$users = array_slice( $users, 0, 200 );
		}
		$user_ids      = wp_list_pluck( $users, 'ID' );
		$facts         = self::member_fact_sets( $user_ids );
		$rows          = array();
		foreach ( $users as $user ) {
			$has_profile  = isset( $facts['with_profile'][ (int) $user->ID ] );
			$visibility   = $has_profile ? get_user_meta( $user->ID, 'ceam_profile_visibility', true ) : '';
			$completeness = CEAM_Member_Portal::get_profile_completeness( $user->ID );
			$band         = self::completeness_band( $completeness['percent'] );
			$is_inactive  = self::is_member_inactive( $user->ID );
			if ( 'with' === $filter_profile && ! $has_profile ) {
				continue;
			}
			if ( 'without' === $filter_profile && $has_profile ) {
				continue;
			}
			if ( 'all' !== $filter_visibility && $visibility !== $filter_visibility ) {
				continue;
			}
			if ( 'all' !== $filter_completeness && $band !== $filter_completeness ) {
				continue;
			}
			if ( 'active' === $filter_status && $is_inactive ) {
				continue;
			}
			if ( 'inactive' === $filter_status && ! $is_inactive ) {
				continue;
			}
			$rows[] = array(
				'user'            => $user,
				'has_profile'     => $has_profile,
				'visibility'      => $visibility,
				'completeness'    => $completeness['percent'],
				'is_inactive'     => $is_inactive,
				'ever_registered' => isset( $facts['ever_registered'][ (int) $user->ID ] ),
				'last_updated'    => get_user_meta( $user->ID, self::UPDATED_META, true ),
			);
		}
		$visibility_labels = array(
			'private' => __( 'Private', 'cosplay-event-attendees-manager' ),
			'members' => __( 'Members only', 'cosplay-event-attendees-manager' ),
			'public'  => __( 'Public', 'cosplay-event-attendees-manager' ),
		);
		$filters_active = '' !== $search || 'all' !== $filter_profile || 'all' !== $filter_visibility || 'all' !== $filter_completeness || 'all' !== $filter_status;
		?>
		<p><?php esc_html_e( 'Established CA Members - everyone holding the CA Member role. New accounts waiting for an approval decision are not here; they are on', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-onboarding' ) ); ?>"><?php esc_html_e( 'Member onboarding', 'cosplay-event-attendees-manager' ); ?></a>.</p>
		<form method="get" class="ceam-admin-filters">
			<input type="hidden" name="page" value="ceam-members">
			<label><?php esc_html_e( 'Search name or email', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="ceam_member_search" value="<?php echo esc_attr( $search ); ?>"></label>
			<label><?php esc_html_e( 'Profile', 'cosplay-event-attendees-manager' ); ?> <select name="ceam_filter_profile"><option value="all"><?php esc_html_e( 'All members', 'cosplay-event-attendees-manager' ); ?></option><option value="with" <?php selected( $filter_profile, 'with' ); ?>><?php esc_html_e( 'Has a CEAM profile', 'cosplay-event-attendees-manager' ); ?></option><option value="without" <?php selected( $filter_profile, 'without' ); ?>><?php esc_html_e( 'No CEAM profile', 'cosplay-event-attendees-manager' ); ?></option></select></label>
			<label><?php esc_html_e( 'Visibility', 'cosplay-event-attendees-manager' ); ?> <select name="ceam_filter_visibility"><option value="all"><?php esc_html_e( 'Any visibility', 'cosplay-event-attendees-manager' ); ?></option><option value="private" <?php selected( $filter_visibility, 'private' ); ?>><?php esc_html_e( 'Private', 'cosplay-event-attendees-manager' ); ?></option><option value="members" <?php selected( $filter_visibility, 'members' ); ?>><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></option><option value="public" <?php selected( $filter_visibility, 'public' ); ?>><?php esc_html_e( 'Public', 'cosplay-event-attendees-manager' ); ?></option></select></label>
			<label><?php esc_html_e( 'Completeness', 'cosplay-event-attendees-manager' ); ?> <select name="ceam_filter_completeness"><option value="all"><?php esc_html_e( 'Any completeness', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( self::completeness_band_labels() as $band_key => $band_label ) : ?><option value="<?php echo esc_attr( $band_key ); ?>" <?php selected( $filter_completeness, $band_key ); ?>><?php echo esc_html( $band_label ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?> <select name="ceam_filter_status"><option value="all"><?php esc_html_e( 'Active and inactive', 'cosplay-event-attendees-manager' ); ?></option><option value="active" <?php selected( $filter_status, 'active' ); ?>><?php esc_html_e( 'Active', 'cosplay-event-attendees-manager' ); ?></option><option value="inactive" <?php selected( $filter_status, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'cosplay-event-attendees-manager' ); ?></option></select></label>
			<button class="button"><?php esc_html_e( 'Filter', 'cosplay-event-attendees-manager' ); ?></button>
			<?php if ( $filters_active ) : ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members' ) ); ?>"><?php esc_html_e( 'Clear filters', 'cosplay-event-attendees-manager' ); ?></a><?php endif; ?>
		</form>
		<p><?php
			// translators: 1: number of members shown, 2: number of CA Members found.
			echo esc_html( sprintf( _n( 'Showing %1$d of %2$d CA Member.', 'Showing %1$d of %2$d CA Members.', $total_members, 'cosplay-event-attendees-manager' ), count( $rows ), $total_members ) );
		?></p>
		<?php if ( $truncated ) : ?><p><?php esc_html_e( 'The list is limited to the first 200 members.', 'cosplay-event-attendees-manager' ); ?></p><?php endif; ?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Email', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'CEAM profile', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Visibility', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Completeness', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Last updated', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Ever registered', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
			<tbody>
			<?php if ( $rows ) : foreach ( $rows as $row ) : $detail_url = admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $row['user']->ID ) ); ?>
				<tr>
					<td><a href="<?php echo esc_url( $detail_url ); ?>"><strong><?php echo esc_html( $row['user']->display_name ); ?></strong></a><br><small><?php echo esc_html( $row['user']->user_login ); ?></small></td>
					<td><?php echo esc_html( $row['user']->user_email ); ?></td>
					<td><?php echo esc_html( $row['is_inactive'] ? __( 'Inactive', 'cosplay-event-attendees-manager' ) : __( 'Active', 'cosplay-event-attendees-manager' ) ); ?></td>
					<td><?php echo esc_html( $row['has_profile'] ? __( 'Yes', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ) ); ?></td>
					<td><?php echo $row['visibility'] && isset( $visibility_labels[ $row['visibility'] ] ) ? esc_html( $visibility_labels[ $row['visibility'] ] ) : '&mdash;'; ?></td>
					<td><?php echo esc_html( $row['completeness'] . '%' ); ?></td>
					<td><?php echo $row['last_updated'] ? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row['last_updated'] ) ) ) : '&mdash;'; ?></td>
					<td><?php echo esc_html( $row['ever_registered'] ? __( 'Yes', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ) ); ?></td>
				</tr>
			<?php endforeach; else : ?>
				<tr><td colspan="8"><?php esc_html_e( 'No members match these filters.', 'cosplay-event-attendees-manager' ); ?></td></tr>
			<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * A stored birthdate in words for the read only record (0.84.0).
	 *
	 * Display only: the stored year-month-day value and the date
	 * picker are unchanged. Blank stays blank. A value that is not
	 * a real stored date is shown as stored, escaped by the caller,
	 * so an administrator can see and fix it rather than the code
	 * inventing a date.
	 *
	 * @param mixed $value Stored birthdate.
	 * @return string
	 */
	private static function birthdate_display( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches ) || ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
			return $value;
		}
		return date_i18n( 'j F Y', strtotime( $value . ' 12:00:00' ) );
	}

	/**
	 * Render one member's record (Q2, Q6, Q7, Q8, Q9).
	 *
	 * Full profile (email, town, postcode, birthdate, visibility,
	 * completeness, characters with claim dates), per-member
	 * registration history, and the status and closure actions. The
	 * edit form and the closure confirmation replace parts of this
	 * view when requested, instead of living on separate screens.
	 *
	 * @param int $member_id WordPress user ID.
	 * @return void
	 */
	private function render_detail( $member_id ) {
		$user = get_userdata( $member_id );
		if ( ! $user ) {
			echo '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-006', __( 'Member not found.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ceam-members' ) ) . '">' . esc_html__( 'Back to members', 'cosplay-event-attendees-manager' ) . '</a></p>';
			return;
		}
		// The finder can link here for someone who has CEAM data
		// but no longer holds the CA Member role (for example a
		// declined member whose profile was never removed). Their
		// record is still viewable, but member actions are not.
		$is_member      = in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true );
		$editing        = $is_member && isset( $_GET['ceam_edit'] ) && '1' === $_GET['ceam_edit'];
		$close_confirm  = $is_member && isset( $_GET['ceam_close_confirm'] ) && '1' === $_GET['ceam_close_confirm'];
		$completeness   = CEAM_Member_Portal::get_profile_completeness( $member_id );
		$has_profile    = self::has_ceam_profile( $member_id );
		$is_inactive    = self::is_member_inactive( $member_id );
		$is_admin       = user_can( $member_id, 'manage_options' );
		$is_self        = $member_id === get_current_user_id();
		$last_updated   = get_user_meta( $member_id, self::UPDATED_META, true );
		$approval       = get_user_meta( $member_id, 'ceam_approval_status', true );
		$visibility     = get_user_meta( $member_id, 'ceam_profile_visibility', true );
		$visibility_labels = array(
			'private' => __( 'Private', 'cosplay-event-attendees-manager' ),
			'members' => __( 'Members only', 'cosplay-event-attendees-manager' ),
			'public'  => __( 'Public', 'cosplay-event-attendees-manager' ),
		);
		$completeness_labels = CEAM_Member_Portal::get_completeness_labels();
		$missing_labels = array();
		foreach ( $completeness['missing'] as $missing_component ) {
			if ( isset( $completeness_labels[ $missing_component ] ) ) {
				$missing_labels[] = $completeness_labels[ $missing_component ];
			}
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$characters = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id, c.character_name, c.franchise, c.status, mc.created_at, mc.personal_name FROM {$tables['member_characters']} mc INNER JOIN {$tables['characters']} c ON c.id = mc.character_id WHERE mc.user_id = %d ORDER BY c.status, c.franchise, c.character_name",
			$member_id
		) );
		$registrations = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.id, r.status, e.title, e.start_date, (SELECT COUNT(*) FROM {$tables['registration_slots']} rs WHERE rs.registration_id = r.id AND rs.status = 'attending') AS attendance_count FROM {$tables['registrations']} r JOIN {$tables['events']} e ON e.id = r.event_id WHERE r.user_id = %d ORDER BY e.start_date DESC, r.id DESC",
			$member_id
		) );
		$ever_registered = count( $registrations ) > 0;
		$detail_url = admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $member_id ) );
		$image_id = absint( get_user_meta( $member_id, 'ceam_profile_image_id', true ) );
		$image = $image_id ? wp_get_attachment_image( $image_id, 'thumbnail', false, array( 'alt' => esc_attr( $user->display_name ) ) ) : get_avatar( $member_id, 96 );
		?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members' ) ); ?>"><?php esc_html_e( 'Back to members', 'cosplay-event-attendees-manager' ); ?></a></p>
		<h2><?php echo esc_html( $user->display_name ); ?></h2>
		<table class="widefat striped" style="max-width: 700px;">
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Username', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( $user->user_login ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Email', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( $user->user_email ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Roles', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( implode( ', ', $user->roles ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Registered', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $user->user_registered ) ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Member status', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( self::member_status_label( $member_id ) ); ?><?php if ( $is_inactive ) : ?> - <?php esc_html_e( 'Hidden from the member directory and finder, and blocked from new event registrations.', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Approval status', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo $approval ? esc_html( ucfirst( $approval ) ) : '&mdash;'; ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'CEAM profile', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( $has_profile ? __( 'Yes', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Profile completeness', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( $completeness['percent'] . '%' ); ?><?php if ( $missing_labels ) : ?> - <?php esc_html_e( 'Still to add:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( implode( ', ', $missing_labels ) ); ?><?php endif; ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Last profile update', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo $last_updated ? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $last_updated ) ) ) : esc_html__( 'Never - no profile save has been recorded since this release.', 'cosplay-event-attendees-manager' ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Ever registered', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( $ever_registered ? __( 'Yes', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ) ); ?></td></tr>
			</tbody>
		</table>
		<?php $signup_answers = CEAM_Signup_Questions::answers_for_user( $member_id ); ?>
		<?php if ( $signup_answers ) : ?>
		<h2><?php esc_html_e( 'Signup answers', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'The answers this member gave to the registration questions when they signed up, with the wording as it stood then. Administrators only: they are never shown on the site or to other members.', 'cosplay-event-attendees-manager' ); ?></p>
		<table class="widefat striped" style="max-width: 700px;">
			<tbody>
				<?php foreach ( $signup_answers as $signup_answer ) : ?>
				<tr><th scope="row"><?php echo esc_html( $signup_answer['question'] ); ?></th><td><?php echo '' !== $signup_answer['answer'] ? nl2br( esc_html( $signup_answer['answer'] ) ) : esc_html__( 'No answer given.', 'cosplay-event-attendees-manager' ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
		<?php
		if ( $close_confirm ) {
			$this->render_close_confirmation( $user );
			return;
		}
		if ( $editing ) {
			$this->render_edit_form( $user, $characters );
			return;
		}
		?>
		<h2><?php esc_html_e( 'Profile', 'cosplay-event-attendees-manager' ); ?></h2>
		<table class="widefat striped" style="max-width: 700px;">
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Profile image', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo $image; ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Town / city', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( get_user_meta( $member_id, 'ceam_town_city', true ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Postcode area', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( get_user_meta( $member_id, 'ceam_postcode_area', true ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Biography', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo nl2br( esc_html( get_user_meta( $member_id, 'ceam_biography', true ) ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Birthdate', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( self::birthdate_display( get_user_meta( $member_id, 'ceam_birthdate', true ) ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Profile visibility', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo $visibility && isset( $visibility_labels[ $visibility ] ) ? esc_html( $visibility_labels[ $visibility ] ) : '&mdash;'; ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Characters', 'cosplay-event-attendees-manager' ); ?></th><td>
					<?php if ( $characters ) : ?>
						<ul style="margin: 0;">
						<?php foreach ( $characters as $character ) : ?>
							<li><?php
							// 0.36.0: a member's personal name for the
							// character leads, with the master name
							// (and franchise) in brackets, so the
							// member stays identifiable by the
							// catalogue character - "TK-421
							// (Stormtrooper, Star Wars)".
							$personal_label = isset( $character->personal_name ) ? trim( (string) $character->personal_name ) : '';
							if ( '' !== $personal_label && $personal_label !== $character->character_name ) {
								echo esc_html( $personal_label . ' (' . $character->character_name . ( $character->franchise ? ', ' . $character->franchise : '' ) . ')' );
							} else {
								echo esc_html( $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) );
							}
							?><?php if ( 'active' !== $character->status ) : ?> - <?php esc_html_e( 'archived', 'cosplay-event-attendees-manager' ); ?><?php endif; ?> <small>(<?php
							// translators: %s: date the member first claimed the character.
							echo esc_html( sprintf( __( 'claimed %s', 'cosplay-event-attendees-manager' ), date_i18n( get_option( 'date_format' ), strtotime( $character->created_at ) ) ) ); ?>)</small></li>
						<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<?php esc_html_e( 'No characters claimed.', 'cosplay-event-attendees-manager' ); ?>
					<?php endif; ?>
				</td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Awards', 'cosplay-event-attendees-manager' ); ?></th><td>
					<?php $member_award_items = CEAM_Awards::get_member_award_items( $member_id ); $carnivals_attended = CEAM_Awards::get_carnivals_attended( $member_id ); ?>
					<?php if ( $member_award_items ) : ?>
						<ul style="margin: 0;">
						<?php foreach ( $member_award_items as $award_item ) : ?>
							<li><?php if ( ! empty( $award_item['icon_id'] ) ) : ?><?php echo wp_get_attachment_image( $award_item['icon_id'], array( 20, 20 ) ); ?> <?php endif; ?><?php echo esc_html( $award_item['label'] ); ?><?php if ( CEAM_Awards::PROFILE_WARRIOR_KEY === $award_item['key'] ) : ?> <small><?php esc_html_e( '(automatic, profile 100% complete)', 'cosplay-event-attendees-manager' ); ?></small><?php endif; ?></li>
						<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<?php esc_html_e( 'No awards recorded.', 'cosplay-event-attendees-manager' ); ?>
					<?php endif; ?>
					<?php if ( $carnivals_attended ) : ?><p style="margin-bottom: 0;"><?php
						// translators: %s: number of Worthing Carnivals the member has attended.
						echo esc_html( sprintf( __( 'Worthing Carnivals Attended: %s', 'cosplay-event-attendees-manager' ), number_format_i18n( $carnivals_attended ) ) );
					?></p><?php endif; ?>
				</td></tr>
			</tbody>
		</table>
		<h2><?php esc_html_e( 'Registration history', 'cosplay-event-attendees-manager' ); ?></h2>
		<?php if ( $registrations ) : ?>
			<table class="widefat striped" style="max-width: 900px;">
				<thead><tr><th><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Activities', 'cosplay-event-attendees-manager' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $registrations as $registration ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $registration->title ); ?></strong><?php if ( $registration->start_date ) : ?><br><small><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $registration->start_date . ' 12:00:00' ) ) ); ?></small><?php endif; ?></td>
						<td><?php echo esc_html( CEAM_Registration_Views::status_label( $registration->status ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $registration->attendance_count ) ); ?></td>
						<td><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-registrations&registration_id=' . absint( $registration->id ) ) ); ?>"><?php esc_html_e( 'View / edit', 'cosplay-event-attendees-manager' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p><?php esc_html_e( 'This member has never registered for an event.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php endif; ?>
		<?php if ( $is_member ) : ?>
		<h2><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></h2>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'ceam_edit', '1', $detail_url ) ); ?>"><?php esc_html_e( 'Edit profile', 'cosplay-event-attendees-manager' ); ?></a>
			<?php if ( ! $is_self ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<input type="hidden" name="action" value="ceam_members_set_status">
					<input type="hidden" name="ceam_member_id" value="<?php echo absint( $member_id ); ?>">
					<input type="hidden" name="ceam_member_status" value="<?php echo $is_inactive ? 'active' : 'inactive'; ?>">
					<?php wp_nonce_field( 'ceam_members_set_status_' . $member_id ); ?>
					<button class="button"><?php echo esc_html( $is_inactive ? __( 'Mark active', 'cosplay-event-attendees-manager' ) : __( 'Mark inactive', 'cosplay-event-attendees-manager' ) ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( ! $is_admin && ! $is_self ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'ceam_close_confirm', '1', $detail_url ) ); ?>"><?php esc_html_e( 'Close account', 'cosplay-event-attendees-manager' ); ?></a>
			<?php endif; ?>
		</p>
		<?php if ( $is_self ) : ?><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-020', __( 'You cannot change your own member status or close your own account from here.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php endif; ?>
		<?php if ( $is_admin ) : ?><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-022', __( 'Administrators cannot be closed from the Members screen. Use Users in the WordPress admin.', 'cosplay-event-attendees-manager' ) ) ); ?></p><?php endif; ?>
		<?php else : ?>
		<p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-005', __( 'This user does not hold the CA Member role, so member actions (edit, status, closure) are not available here.', 'cosplay-event-attendees-manager' ) ) ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render the admin profile edit form (Q3, Q4).
	 *
	 * The same fields the member edits on My Profile, plus the
	 * member's archived characters listed read-only (they are kept
	 * on the profile - the admin cannot untick what the form does
	 * not show). Name and email belong to the WordPress account and
	 * are shown read-only; they change in Users, not here.
	 *
	 * @param WP_User $user Member being edited.
	 * @param array   $characters The member's current characters.
	 * @return void
	 */
	private function render_edit_form( $user, $characters ) {
		$member_id = (int) $user->ID;
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$all_characters = $wpdb->get_results( "SELECT id, character_name, franchise FROM {$tables['characters']} WHERE status = 'active' ORDER BY franchise, character_name" );
		$selected = array();
		$archived = array();
		$active_claims = array();
		foreach ( $characters as $character ) {
			if ( 'active' === $character->status ) {
				$selected[] = (int) $character->id;
				$active_claims[] = $character;
			} else {
				$archived[] = $character;
			}
		}
		// 0.60.1: the stored favourite is a current choice only
		// when it is one of those active claims. An archived,
		// unticked or deleted stored ID is never presented as
		// current: the dropdown starts at No favourite and the
		// form says saving clears the stale stored choice.
		$favourite_character_id = absint( get_user_meta( $member_id, CEAM_Member_Portal::FAVOURITE_CHARACTER_META, true ) );
		$favourite_is_active = $favourite_character_id && in_array( $favourite_character_id, $selected, true );
		$visibility = get_user_meta( $member_id, 'ceam_profile_visibility', true );
		if ( ! $visibility ) {
			$visibility = 'private';
		}
		$detail_url = admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $member_id ) );
		$image_id = absint( get_user_meta( $member_id, 'ceam_profile_image_id', true ) );
		?>
		<h2><?php esc_html_e( 'Edit profile', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Name and email belong to the WordPress account - change them in Users, not here. The mandatory-profile-fields setting on the Settings screen is not enforced on admin edits; it is a gate for members saving their own profile.', 'cosplay-event-attendees-manager' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="ceam_members_save_profile">
			<input type="hidden" name="ceam_member_id" value="<?php echo absint( $member_id ); ?>">
			<?php wp_nonce_field( 'ceam_members_save_profile_' . $member_id ); ?>
			<table class="form-table">
				<tr><th scope="row"><?php esc_html_e( 'Name', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( $user->display_name ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Email', 'cosplay-event-attendees-manager' ); ?></th><td><?php echo esc_html( $user->user_email ); ?></td></tr>
				<tr><th scope="row"><label for="ceam_member_town"><?php esc_html_e( 'Town / city', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_member_town" name="ceam_town_city" type="text" value="<?php echo esc_attr( get_user_meta( $member_id, 'ceam_town_city', true ) ); ?>" maxlength="100" class="regular-text"></td></tr>
				<tr><th scope="row"><label for="ceam_member_postcode"><?php esc_html_e( 'Postcode area (outward code only)', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_member_postcode" name="ceam_postcode_area" type="text" value="<?php echo esc_attr( get_user_meta( $member_id, 'ceam_postcode_area', true ) ); ?>" maxlength="4" class="regular-text" placeholder="e.g. BN11"></td></tr>
				<tr><th scope="row"><label for="ceam_member_birthdate"><?php esc_html_e( 'Birthdate', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_member_birthdate" name="ceam_birthdate" type="date" value="<?php echo esc_attr( get_user_meta( $member_id, 'ceam_birthdate', true ) ); ?>"></td></tr>
				<tr><th scope="row"><label for="ceam_member_biography"><?php esc_html_e( 'Biography', 'cosplay-event-attendees-manager' ); ?></label></th><td><textarea id="ceam_member_biography" name="ceam_biography" rows="4" class="large-text"><?php echo esc_textarea( get_user_meta( $member_id, 'ceam_biography', true ) ); ?></textarea></td></tr>
				<tr><th scope="row"><label for="ceam_member_visibility"><?php esc_html_e( 'Profile visibility', 'cosplay-event-attendees-manager' ); ?></label></th><td><select id="ceam_member_visibility" name="ceam_profile_visibility"><option value="private" <?php selected( $visibility, 'private' ); ?>><?php esc_html_e( 'Private', 'cosplay-event-attendees-manager' ); ?></option><option value="members" <?php selected( $visibility, 'members' ); ?>><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></option><option value="public" <?php selected( $visibility, 'public' ); ?>><?php esc_html_e( 'Public', 'cosplay-event-attendees-manager' ); ?></option></select></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Profile image', 'cosplay-event-attendees-manager' ); ?></th><td>
					<?php if ( $image_id ) : ?><p><?php echo wp_get_attachment_image( $image_id, 'thumbnail' ); ?></p><p><label><input type="checkbox" name="ceam_remove_profile_image" value="1"> <?php esc_html_e( 'Remove the current profile image', 'cosplay-event-attendees-manager' ); ?></label></p><?php endif; ?>
					<p><label for="ceam_profile_image"><?php esc_html_e( 'Upload a new profile image (JPG, PNG or WebP, no larger than 5 MB)', 'cosplay-event-attendees-manager' ); ?></label><br><input id="ceam_profile_image" name="ceam_profile_image" type="file" accept="image/jpeg,image/png,image/webp"></p>
				</td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Characters', 'cosplay-event-attendees-manager' ); ?></th><td>
					<?php foreach ( $all_characters as $character ) : ?><label style="display:block"><input type="checkbox" name="ceam_character_ids[]" value="<?php echo esc_attr( $character->id ); ?>" <?php checked( in_array( $character->id, $selected, false ) ); ?>> <?php echo esc_html( $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) ); ?></label><?php endforeach; ?>
					<?php if ( $archived ) : ?><p><small><?php esc_html_e( 'Archived characters kept on this profile (not selectable, not removed by saving):', 'cosplay-event-attendees-manager' ); ?> <?php $archived_labels = array(); foreach ( $archived as $character ) { $archived_labels[] = $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ); } echo esc_html( implode( ', ', $archived_labels ) ); ?></small></p><?php endif; ?>
				</td></tr>
				<tr><th scope="row"><label for="ceam_member_favourite"><?php esc_html_e( 'My Favourite Cosplay', 'cosplay-event-attendees-manager' ); ?></label></th><td>
					<select id="ceam_member_favourite" name="ceam_favourite_character_id">
						<option value="0" <?php selected( $favourite_is_active ? $favourite_character_id : 0, 0 ); ?>><?php esc_html_e( 'No favourite', 'cosplay-event-attendees-manager' ); ?></option>
						<?php foreach ( $active_claims as $claim ) : $claim_personal = isset( $claim->personal_name ) ? trim( (string) $claim->personal_name ) : ''; $claim_label = '' !== $claim_personal && $claim_personal !== (string) $claim->character_name ? $claim_personal . ' (' . $claim->character_name . ( $claim->franchise ? ', ' . $claim->franchise : '' ) . ')' : $claim->character_name . ( $claim->franchise ? ' (' . $claim->franchise . ')' : '' ); ?>
						<option value="<?php echo esc_attr( $claim->id ); ?>" <?php selected( $favourite_is_active ? $favourite_character_id : 0, (int) $claim->id ); ?>><?php echo esc_html( $claim_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p><small><?php esc_html_e( 'The character shown under the member\'s name, with its card first. Only their current active characters are listed; a character ticked in this save can be chosen after the form reloads. With several characters and no favourite, none is shown under their name; a single character is shown either way.', 'cosplay-event-attendees-manager' ); ?></small></p>
					<?php if ( $favourite_character_id && ! $favourite_is_active ) : ?><p><small><?php esc_html_e( 'A previously stored favourite is not a current active character, so it is not shown on the profile or listed here. Saving this form clears that stale stored choice unless a current character is chosen above.', 'cosplay-event-attendees-manager' ); ?></small></p><?php endif; ?>
				</td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Our Allstars photo', 'cosplay-event-attendees-manager' ); ?></th><td>
					<input type="hidden" name="ceam_homage_profile_photo_submitted" value="1">
					<p><label><input type="checkbox" name="ceam_homage_use_profile_photo" value="1" <?php checked( CEAM_For_Fun::homage_profile_photo_chosen( $member_id ) ); ?>> <?php esc_html_e( 'Use profile photo on Our Allstars', 'cosplay-event-attendees-manager' ); ?></label></p>
					<p><small><?php esc_html_e( 'The same choice the member has on My Profile, off unless ticked. Tick it to show this member\'s profile photo on their Our Allstars card instead of their personal cosplay photo, or untick it to return them to the usual photo preference. It changes this member only and does not change their personal character photo, favourite cosplay or the global preference. With no profile photo, CEAM uses the usual photo rather than leaving the card blank. Profile visibility and Show me on Our Allstars always win.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Awards', 'cosplay-event-attendees-manager' ); ?></th><td>
					<?php $award_types = CEAM_Awards::get_types(); $current_award_types = CEAM_Awards::get_currently_awarding_types( $award_types ); $member_award_keys = CEAM_Awards::get_member_award_keys( $member_id ); $profile_warrior = CEAM_Awards::get_profile_warrior(); ?>
					<input type="hidden" name="ceam_awards_submitted" value="1">
					<?php if ( $current_award_types ) : ?>
						<?php foreach ( $current_award_types as $award_key => $award_type ) : ?><input type="hidden" name="ceam_award_shown[]" value="<?php echo esc_attr( $award_key ); ?>"><label style="display:block"><input type="checkbox" name="ceam_award_types[]" value="<?php echo esc_attr( $award_key ); ?>" <?php checked( in_array( $award_key, $member_award_keys, true ) ); ?>> <?php echo esc_html( $award_type['label'] ); ?></label><?php endforeach; ?>
					<?php elseif ( $award_types ) : ?>
						<p><?php esc_html_e( 'No manual award type is currently awarding.', 'cosplay-event-attendees-manager' ); ?></p>
					<?php else : ?>
						<?php esc_html_e( 'No award types are defined yet. Add them on the Awards screen.', 'cosplay-event-attendees-manager' ); ?>
					<?php endif; ?>
					<?php $not_current_labels = array(); foreach ( $award_types as $award_key => $award_type ) { if ( ! isset( $current_award_types[ $award_key ] ) && in_array( $award_key, $member_award_keys, true ) ) { $not_current_labels[] = $award_type['label']; } } ?>
					<?php if ( $not_current_labels ) : ?><p><small><?php esc_html_e( 'Held, but not currently awarding (kept when this form is saved):', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( implode( ', ', $not_current_labels ) ); ?></small></p><?php endif; ?>
					<p><small><?php echo esc_html( sprintf( /* translators: 1: Profile Warrior, 2: Yes or No. */ __( '%1$s: %2$s. Automatic and read only, shown only while this profile is 100%% complete.', 'cosplay-event-attendees-manager' ), $profile_warrior['label'], CEAM_Awards::has_profile_warrior( $member_id ) ? __( 'Yes', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ) ) ); ?></small></p>
					<p><small><?php esc_html_e( 'Award types are managed on the Awards screen. Awards show on the member\'s profile.', 'cosplay-event-attendees-manager' ); ?></small></p>
				</td></tr>
				<tr><th scope="row"><label for="ceam_member_carnivals"><?php esc_html_e( 'Worthing Carnivals Attended', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_member_carnivals" name="ceam_carnivals_attended" type="number" min="0" step="1" value="<?php echo esc_attr( CEAM_Awards::get_carnivals_attended( $member_id ) ); ?>" class="small-text"></td></tr>
			</table>
			<p><?php submit_button( __( 'Save profile', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?> <a class="button" href="<?php echo esc_url( $detail_url ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a></p>
		</form>
		<?php
	}

	/**
	 * Render the account-closure confirmation (Q9).
	 *
	 * Same wording and same data rules as the member's own
	 * "Close my account" confirmation (0.19.0): personal data is
	 * deleted, registrations are kept unlinked, catalogue
	 * characters are kept, posts are reassigned.
	 *
	 * @param WP_User $user Member whose account would close.
	 * @return void
	 */
	private function render_close_confirmation( $user ) {
		$member_id = (int) $user->ID;
		?>
		<h2><?php esc_html_e( 'Close this account', 'cosplay-event-attendees-manager' ); ?></h2>
		<div class="notice notice-error inline"><p><?php
			// translators: %s: member display name.
			echo esc_html( CEAM_Faults::tag( 'CEAM-MEMBER-028', sprintf( __( 'Closing %s’s account cannot be undone. Their profile, personal information and character choices will be deleted.', 'cosplay-event-attendees-manager' ), $user->display_name ) ) );
		?></p></div>
		<ul>
			<li><?php esc_html_e( 'Their profile and personal information will be deleted.', 'cosplay-event-attendees-manager' ); ?></li>
			<li><?php esc_html_e( 'Their registrations are kept as a record that they attended an event, but they will no longer be linked to them.', 'cosplay-event-attendees-manager' ); ?></li>
			<li><?php esc_html_e( 'Any characters they created are kept, but they will no longer be associated with them, so someone else may be associated with them.', 'cosplay-event-attendees-manager' ); ?></li>
			<li><?php esc_html_e( 'Any posts they wrote are reassigned to an administrator.', 'cosplay-event-attendees-manager' ); ?></li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_members_close_account">
			<input type="hidden" name="ceam_member_id" value="<?php echo absint( $member_id ); ?>">
			<?php wp_nonce_field( 'ceam_members_close_account_' . $member_id ); ?>
			<p><button type="submit" class="button button-primary" name="ceam_members_close_account" value="1"><?php esc_html_e( 'Yes, close this account', 'cosplay-event-attendees-manager' ); ?></button> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-members&member_id=' . absint( $member_id ) ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a></p>
		</form>
		<?php
	}

	/**
	 * Save an admin edit of a member's profile (Q3, Q4).
	 *
	 * Same validation as the member's own save for postcode and
	 * birthdate - an invalid value saves nothing at all. The
	 * mandatory-profile-fields setting is NOT enforced here: it is
	 * a gate for members saving their own profile, and an admin
	 * fixing a profile should not be blocked by it. The last-update
	 * time is recorded on a successful save.
	 *
	 * @return void
	 */
	public function handle_save_profile() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$member_id = isset( $_POST['ceam_member_id'] ) ? absint( $_POST['ceam_member_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_members_save_profile_' . $member_id );
		$user = get_userdata( $member_id );
		if ( ! $user || ! in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true ) ) {
			$this->redirect( 'not_member', $member_id );
		}
		// Postcode: same outward-code check as the member save.
		$postcode_input = isset( $_POST['ceam_postcode_area'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['ceam_postcode_area'] ) ) ) : '';
		$postcode_parts = preg_split( '/\\s+/', trim( $postcode_input ) );
		$postcode_area  = isset( $postcode_parts[0] ) ? $postcode_parts[0] : '';
		if ( '' !== $postcode_area && ! preg_match( '/^[A-Z]{1,2}[0-9][0-9A-Z]?$/', $postcode_area ) ) {
			$this->redirect( 'edit_invalid_postcode', $member_id, array( 'ceam_edit' => '1' ) );
		}
		// Birthdate: same real-past-date check as the member save.
		$birthdate_check = isset( $_POST['ceam_birthdate'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_birthdate'] ) ) : '';
		if ( '' !== $birthdate_check ) {
			$birthdate_parts = explode( '-', $birthdate_check );
			$birthdate_valid = 3 === count( $birthdate_parts ) && checkdate( (int) $birthdate_parts[1], (int) $birthdate_parts[2], (int) $birthdate_parts[0] ) && $birthdate_check <= current_time( 'Y-m-d' );
			if ( ! $birthdate_valid ) {
				$this->redirect( 'edit_invalid_birthdate', $member_id, array( 'ceam_edit' => '1' ) );
			}
		}
		update_user_meta( $member_id, 'ceam_town_city', isset( $_POST['ceam_town_city'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_town_city'] ) ) : '' );
		update_user_meta( $member_id, 'ceam_postcode_area', $postcode_area );
		update_user_meta( $member_id, 'ceam_biography', isset( $_POST['ceam_biography'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ceam_biography'] ) ) : '' );
		update_user_meta( $member_id, 'ceam_birthdate', $birthdate_check );
		$visibility = isset( $_POST['ceam_profile_visibility'] ) ? sanitize_key( wp_unslash( $_POST['ceam_profile_visibility'] ) ) : 'private';
		if ( ! in_array( $visibility, array( 'private', 'members', 'public' ), true ) ) {
			$visibility = 'private';
		}
		update_user_meta( $member_id, 'ceam_profile_visibility', $visibility );
		// 0.73.0: the member's Our Allstars photo choice,
		// through the same one flag as My Profile and only
		// after the capability, nonce and member checks
		// above. The submitted marker means a form left
		// open over the update preserves it.
		if ( isset( $_POST['ceam_homage_profile_photo_submitted'] ) ) {
			CEAM_For_Fun::set_homage_profile_photo_choice( $member_id, isset( $_POST['ceam_homage_use_profile_photo'] ) && is_scalar( $_POST['ceam_homage_use_profile_photo'] ) && '1' === (string) wp_unslash( $_POST['ceam_homage_use_profile_photo'] ) );
		}
		// 0.33.0: awards and the carnival count save with the rest
		// of the admin-edited fields. 0.83.0: only tick boxes the
		// form showed and that are still currently awarding can
		// change, so a held award that is not currently awarding
		// is preserved. A form left open over the update has no
		// submitted marker and leaves awards alone. Profile
		// Warrior is automatic and is never saved here.
		if ( isset( $_POST['ceam_awards_submitted'] ) && '1' === (string) wp_unslash( $_POST['ceam_awards_submitted'] ) ) {
			$shown_keys = isset( $_POST['ceam_award_shown'] ) ? (array) wp_unslash( $_POST['ceam_award_shown'] ) : array();
			$award_keys = isset( $_POST['ceam_award_types'] ) ? (array) wp_unslash( $_POST['ceam_award_types'] ) : array();
			CEAM_Awards::save_member_award_ticks( $member_id, $shown_keys, $award_keys );
		}
		if ( isset( $_POST['ceam_carnivals_attended'] ) ) {
			update_user_meta( $member_id, CEAM_Awards::CARNIVALS_META, absint( $_POST['ceam_carnivals_attended'] ) );
		}
		if ( isset( $_POST['ceam_remove_profile_image'] ) && '1' === $_POST['ceam_remove_profile_image'] ) {
			delete_user_meta( $member_id, 'ceam_profile_image_id' );
		} else {
			CEAM_Member_Portal::handle_profile_image_upload( $member_id );
		}
		$character_ids = isset( $_POST['ceam_character_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ceam_character_ids'] ) ) : array();
		$save_ok = CEAM_Member_Portal::save_member_characters( $member_id, $character_ids );
		if ( $save_ok ) {
			// 0.60.1: My Favourite Cosplay, after the claim save
			// and through the member save's own validation, so
			// No favourite, a character unticked in this same
			// save or any other value that is not now an actual
			// active claim clears the choice. An absent field,
			// from a form left open over the update, preserves it.
			if ( isset( $_POST['ceam_favourite_character_id'] ) ) {
				$favourite_input = wp_unslash( $_POST['ceam_favourite_character_id'] );
				CEAM_Member_Portal::save_favourite_character( $member_id, is_scalar( $favourite_input ) ? absint( $favourite_input ) : 0 );
			}
			update_user_meta( $member_id, self::UPDATED_META, current_time( 'mysql' ) );
			$this->redirect( 'saved', $member_id );
		}
		$this->redirect( 'edit_failed', $member_id, array( 'ceam_edit' => '1' ) );
	}

	/**
	 * Mark a member active or inactive (Q8).
	 *
	 * An admin cannot change their own status here, and the target
	 * must hold the CA Member role. Inactive is reversible at any
	 * time by the same button.
	 *
	 * @return void
	 */
	public function handle_set_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$member_id = isset( $_POST['ceam_member_id'] ) ? absint( $_POST['ceam_member_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_members_set_status_' . $member_id );
		if ( $member_id === get_current_user_id() ) {
			$this->redirect( 'status_self', $member_id );
		}
		$user = get_userdata( $member_id );
		if ( ! $user || ! in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true ) ) {
			$this->redirect( 'not_member', $member_id );
		}
		$action = isset( $_POST['ceam_member_status'] ) ? sanitize_key( wp_unslash( $_POST['ceam_member_status'] ) ) : '';
		if ( 'inactive' === $action ) {
			update_user_meta( $member_id, self::STATUS_META, 'inactive' );
			$this->redirect( 'status_inactive', $member_id );
		}
		if ( 'active' === $action ) {
			delete_user_meta( $member_id, self::STATUS_META );
			$this->redirect( 'status_active', $member_id );
		}
		$this->redirect( 'status_failed', $member_id );
	}

	/**
	 * Close a member's account from the Members screen (Q9).
	 *
	 * Follows exactly the 0.19.0 self-closure rules, through the
	 * same shared code: member_characters rows deleted, then
	 * wp_delete_user() with posts reassigned to the first
	 * administrator. Registrations, allocations and catalogue
	 * characters are untouched. Administrators cannot be closed
	 * here, and an admin cannot close their own account.
	 *
	 * @return void
	 */
	public function handle_close_account() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$member_id = isset( $_POST['ceam_member_id'] ) ? absint( $_POST['ceam_member_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_members_close_account_' . $member_id );
		$user = get_userdata( $member_id );
		if ( ! $user ) {
			$this->redirect( 'close_failed' );
		}
		if ( user_can( $member_id, 'manage_options' ) || $member_id === get_current_user_id() ) {
			$this->redirect( 'close_refused_admin', $member_id );
		}
		if ( ! CEAM_Member_Portal::close_account( $member_id ) ) {
			$this->redirect( 'close_failed', $member_id );
		}
		$this->redirect( 'closed' );
	}
}
