<?php
/**
 * Profile card collection (0.103.0, rollout 0.104.0).
 *
 * A member's collected cards (the golden 100% profile
 * card first, event and special cards as they come)
 * shown as a collection on their member profile: mini
 * pictures, five to a row, newest first. The grid is
 * minis only; clicking one opens a popup with the full
 * size card, its caption and its Download button
 * (Simon's design, 2026-12-30, after seeing the first
 * version live). Downloads follow the event cards' rule
 * from 0.52.2: the card's owner or an administrator
 * only, everyone else is refused, and the files live in
 * protected storage under unguessable names, never as
 * Media Library attachments.
 *
 * 0.103.0 and 0.103.1 were the layout test, gated to
 * Simon's own profile. 0.104.0 is the rollout agreed on
 * 29 December 2026: the collection shows for any member
 * who holds a released card, visible to that member and
 * to administrators, and this class's admin screen runs
 * the golden scheme's queue - the daily sweep's flags,
 * batch generation, the contact sheet and approval -
 * with the generation itself in CEAM_Golden_Cards.
 * Nothing reaches a member before an administrator
 * approves it.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Profile_Cards {

	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_profile_card_file', array( $this, 'serve_file' ) );
		add_action( 'admin_post_ceam_profile_cards_sweep', array( $this, 'handle_sweep' ) );
		add_action( 'admin_post_ceam_profile_cards_generate', array( $this, 'handle_generate' ) );
		add_action( 'admin_post_ceam_profile_cards_approve', array( $this, 'handle_approve' ) );
		add_action( 'admin_post_ceam_profile_cards_reject', array( $this, 'handle_reject' ) );
		add_action( 'admin_post_ceam_profile_cards_contact', array( $this, 'handle_contact_sheet' ) );
		add_action( 'ceam_profile_cards_daily_sweep', array( 'CEAM_Golden_Cards', 'sweep' ) );
		if ( class_exists( 'CEAM_Legacy_Cards' ) ) {
			CEAM_Legacy_Cards::init();
		}
		if ( ! wp_next_scheduled( 'ceam_profile_cards_daily_sweep' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ceam_profile_cards_daily_sweep' );
		}
	}

	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Profile cards', 'cosplay-event-attendees-manager' ), __( 'Profile cards', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-profile-cards', array( $this, 'render_admin' ) );
	}

	/* Visibility */

	/**
	 * Whether the collection may render for this profile
	 * and this viewer: the viewer is the profile's owner
	 * or an administrator. (0.103.0's layout test gate to
	 * one member was retired by the 0.104.0 rollout; a
	 * member only ever sees a section when they hold a
	 * released card, because the render asks for active
	 * cards first.)
	 *
	 * @param int $profile_user_id Profile being viewed.
	 * @param int $viewer_id       Current viewer, 0 when logged out.
	 * @param bool $viewer_is_admin Whether the viewer can manage_options.
	 * @return bool
	 */
	public static function can_view( $profile_user_id, $viewer_id, $viewer_is_admin ) {
		return (int) $profile_user_id > 0 && ( $viewer_is_admin || (int) $viewer_id === (int) $profile_user_id );
	}

	/**
	 * The member-facing card number: CA plus the WordPress
	 * user ID, 3-digit minimum padding, longer IDs never
	 * truncated, no day suffix (a profile card, not a day
	 * card). Simon's rule, 2026-12-11.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string
	 */
	public static function card_code( $user_id ) {
		return 'CA' . str_pad( (string) max( 0, (int) $user_id ), 3, '0', STR_PAD_LEFT );
	}

	/* Storage */

	public static function storage_dir() {
		$uploads = wp_upload_dir();
		if ( empty( $uploads['basedir'] ) ) {
			return '';
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'ceam-profile-cards';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( is_dir( $dir ) ) {
			$guards = array(
				'index.html' => '',
				'.htaccess'  => "Require all denied\nDeny from all\n",
				'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?><configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
			);
			foreach ( $guards as $name => $contents ) {
				if ( ! file_exists( $dir . '/' . $name ) ) {
					@file_put_contents( $dir . '/' . $name, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- guard files in the plugin storage directory.
				}
			}
		}
		return is_dir( $dir ) ? $dir : '';
	}

	private static function file_path( $row ) {
		$dir = self::storage_dir();
		return $dir && ! empty( $row->file_name ) ? $dir . '/' . basename( (string) $row->file_name ) : '';
	}

	private static function thumb_name( $file_name ) {
		return preg_replace( '/\.png$/i', '-thumb.png', (string) $file_name );
	}

	private static function thumb_path( $row ) {
		$dir = self::storage_dir();
		return $dir && ! empty( $row->file_name ) ? $dir . '/' . basename( self::thumb_name( $row->file_name ) ) : '';
	}

	/**
	 * Make the 300 x 420 mini of a stored card, once.
	 * Best effort: a missing mini falls back to the full
	 * card in the grid, never to a broken image.
	 *
	 * @param object $row Card row.
	 * @return bool
	 */
	private static function ensure_thumb( $row ) {
		$thumb = self::thumb_path( $row );
		if ( ! $thumb || is_readable( $thumb ) ) {
			return $thumb && is_readable( $thumb );
		}
		$full = self::file_path( $row );
		if ( ! $full || ! is_readable( $full ) || ! function_exists( 'imagecreatefrompng' ) ) {
			return false;
		}
		$im = @imagecreatefrompng( $full );
		if ( ! $im ) {
			return false;
		}
		$mini = imagecreatetruecolor( 300, 420 );
		imagecopyresampled( $mini, $im, 0, 0, 0, 0, 300, 420, imagesx( $im ), imagesy( $im ) );
		imagedestroy( $im );
		$tmp = $thumb . '.tmp-' . wp_generate_password( 8, false );
		$ok = imagepng( $mini, $tmp, 6 );
		imagedestroy( $mini );
		if ( ! $ok || ! rename( $tmp, $thumb ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic thumbnail write.
			@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary file cleanup.
			return false;
		}
		return true;
	}

	/* Records */

	private static function table() {
		$t = CEAM_Database::get_table_names();
		return $t['profile_cards'];
	}

	/**
	 * A member's active cards, newest first (Simon's
	 * order, 30 December 2026): issued date descending,
	 * then the newest record first within a day.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array Card rows.
	 */
	public static function cards_for( $user_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE user_id = %d AND status = 'active' ORDER BY issued_date DESC, id DESC", (int) $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's own map, values prepared.
	}

	/**
	 * A member's live golden row: the one row in the
	 * pending, generated or active state, if any.
	 * Archived rows are history, never the live row.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return object|null
	 */
	public static function live_golden_row( $user_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE user_id = %d AND card_key = %s AND status IN ('pending','generated','active') ORDER BY id DESC LIMIT 1", (int) $user_id, CEAM_Golden_Cards::CARD_KEY ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's own map, values prepared.
		return $row ? $row : null;
	}

	/**
	 * Golden rows in one lifecycle state, oldest flag
	 * first, so a generation run works the queue in the
	 * order members reached 100 percent.
	 *
	 * @param string $status   Lifecycle state.
	 * @param string $card_key Card key, '' for any.
	 * @return array
	 */
	public static function rows_by_status( $status, $card_key = '' ) {
		global $wpdb;
		if ( '' !== $card_key ) {
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE status = %s AND card_key = %s ORDER BY reached_date ASC, id ASC", $status, $card_key ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's own map, values prepared.
		}
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE status = %s ORDER BY id DESC", $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's own map, values prepared.
	}

	/** Flag a member as pending a golden card. */
	public static function insert_pending( $user_id, $reached_date ) {
		global $wpdb;
		$now = current_time( 'mysql' );
		$wpdb->insert( self::table(), array(
			'user_id'      => (int) $user_id,
			'card_key'     => CEAM_Golden_Cards::CARD_KEY,
			'card_code'    => self::card_code( $user_id ),
			'title'        => CEAM_Golden_Cards::CARD_TITLE,
			'reached_date' => $reached_date,
			'status'       => 'pending',
			'created_at'   => $now,
			'updated_at'   => $now,
		) );
		return (int) $wpdb->insert_id;
	}

	/** Update one card row, stamping its update time. */
	public static function update_row( $row_id, $fields ) {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql' );
		return false !== $wpdb->update( self::table(), $fields, array( 'id' => (int) $row_id ) );
	}

	/** Delete a card's stored files (card and mini). */
	public static function delete_row_files( $row ) {
		foreach ( array( self::file_path( $row ), self::thumb_path( $row ) ) as $path ) {
			if ( $path && is_readable( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- superseded card file in protected storage.
			}
		}
	}

	/** Delete a card row and its files outright. */
	public static function delete_row( $row ) {
		global $wpdb;
		self::delete_row_files( $row );
		$wpdb->delete( self::table(), array( 'id' => (int) $row->id ) );
	}

	/**
	 * Store a freshly generated card against its pending
	 * row: the PNG into protected storage under an
	 * unguessable name, its mini made, and the row moved
	 * to generated with the snapshot it was drawn from.
	 *
	 * @param object $row      Pending card row.
	 * @param string $png      PNG binary.
	 * @param string $snapshot CEAM_Golden_Cards snapshot.
	 * @return bool
	 */
	public static function save_generated_card( $row, $png, $snapshot ) {
		$dir = self::storage_dir();
		if ( ! $dir || '' === (string) $png ) {
			return false;
		}
		$file_name = wp_generate_password( 32, false ) . '.png';
		$tmp       = $dir . '/' . $file_name . '.tmp-' . wp_generate_password( 8, false );
		if ( false === file_put_contents( $tmp, $png ) || ! rename( $tmp, $dir . '/' . $file_name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.rename_rename -- atomic card write.
			@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- failed card write.
			return false;
		}
		if ( ! self::update_row( (int) $row->id, array(
			'file_name'   => $file_name,
			'status'      => 'generated',
			'snapshot'    => $snapshot,
			'generated_at' => current_time( 'mysql' ),
		) ) ) {
			return false;
		}
		$fresh = clone $row;
		$fresh->file_name = $file_name;
		self::ensure_thumb( $fresh );
		return true;
	}

	/* Member surface */

	private static function file_url( $row, $download = false, $thumb = false ) {
		$args = 'action=ceam_profile_card_file&card=' . (int) $row->id . ( $download ? '&download=1' : '' ) . ( $thumb ? '&thumb=1' : '' );
		return wp_nonce_url( admin_url( 'admin-post.php?' . $args ), 'ceam_profile_card_file_' . (int) $row->id );
	}

	/**
	 * The collection section for a member profile, or ''
	 * when the viewer may not see it or the member holds
	 * no released card. Called from
	 * CEAM_Member_Portal::render_member_detail() (the
	 * public profile) and from render_profile()'s view
	 * mode (the member's own My Profile), in both cases
	 * directly under the profile hero; both callers have
	 * already applied the profile's own access rules, and
	 * the owner-or-administrator rule here is stricter
	 * and wins.
	 *
	 * @param int $user_id Profile owner's WordPress user ID.
	 * @return string
	 */
	public static function render_collection( $user_id ) {
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '';
		}
		if ( ! self::can_view( $user_id, get_current_user_id(), current_user_can( 'manage_options' ) ) ) {
			return '';
		}
		$cards = self::cards_for( $user_id );
		if ( ! $cards ) {
			return '';
		}
		wp_enqueue_style( 'ceam-profile-cards' );
		wp_enqueue_script( 'ceam-profile-cards' );
		$out  = '<section class="ceam-profile-cards" aria-label="' . esc_attr__( 'My character cards', 'cosplay-event-attendees-manager' ) . '">';
		$out .= '<h3 class="ceam-profile-cards__title">' . esc_html__( 'My Character Cards', 'cosplay-event-attendees-manager' ) . '</h3>';
		$out .= '<p class="ceam-profile-cards__note">' . esc_html__( 'Newest first &middot; click a card to see it full size', 'cosplay-event-attendees-manager' ) . '</p>';
		// 0.103.1: the grid is minis only. The caption and
		// the Download button moved into the popup that
		// opens when a card is clicked (Simon's design,
		// 2026-12-30, after seeing 0.103.0 live). Without
		// JavaScript the mini still links to the full
		// card, so nothing depends on the popup working.
		$out .= '<div class="ceam-profile-cards__grid">';
		foreach ( $cards as $card ) {
			$full = self::file_url( $card );
			$img  = self::ensure_thumb( $card ) ? self::file_url( $card, false, true ) : $full;
			$out .= '<figure class="ceam-profile-card">';
			$out .= '<a class="ceam-profile-card__link" href="' . esc_url( $full ) . '" data-ceam-card-dialog="ceam-pc-dialog-' . (int) $card->id . '"><img class="ceam-profile-card__img" src="' . esc_url( $img ) . '" alt="' . esc_attr( $card->title ) . '" loading="lazy"></a>';
			$out .= '</figure>';
		}
		$out .= '</div>';
		foreach ( $cards as $card ) {
			$date = $card->issued_date ? date_i18n( 'j M Y', strtotime( (string) $card->issued_date ) ) : '';
			$out .= '<dialog class="ceam-profile-card-dialog" id="ceam-pc-dialog-' . (int) $card->id . '" aria-label="' . esc_attr( $card->title ) . '">';
			$out .= '<img class="ceam-profile-card-dialog__img" src="' . esc_url( self::file_url( $card ) ) . '" alt="' . esc_attr( $card->title ) . '">';
			$out .= '<p class="ceam-profile-card-dialog__caption"><strong class="ceam-profile-card-dialog__name">' . esc_html( $card->title ) . '</strong>';
			if ( $date ) {
				$out .= '<span class="ceam-profile-card-dialog__date">' . esc_html( $date ) . '</span>';
			}
			$out .= '</p>';
			$out .= '<p class="ceam-profile-card-dialog__actions"><a class="ceam-button ceam-button--primary ceam-profile-card-dialog__download" href="' . esc_url( self::file_url( $card, true ) ) . '">' . esc_html__( 'Download', 'cosplay-event-attendees-manager' ) . '</a> ';
			$out .= '<button type="button" class="ceam-button ceam-button--neutral ceam-profile-card-dialog__close">' . esc_html__( 'Close', 'cosplay-event-attendees-manager' ) . '</button></p>';
			$out .= '</dialog>';
		}
		$out .= '</section>';
		return $out;
	}

	public function serve_file() {
		global $wpdb;
		$card_id = isset( $_GET['card'] ) ? absint( $_GET['card'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_profile_card_file_' . $card_id );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE id = %d AND status IN ('active','generated')", $card_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's own map, values prepared.
		// Own card only, the 0.52.2 rule: the owner or an
		// administrator, and everyone else gets the same
		// 404 as a card that does not exist. A card still
		// waiting for approval is administrators only,
		// even for its owner: approval is the release.
		$is_admin = current_user_can( 'manage_options' );
		if ( ! $row || ( ! $is_admin && ( (int) $row->user_id !== get_current_user_id() || 'active' !== $row->status ) ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-CARD-010', __( 'Card not found.', 'cosplay-event-attendees-manager' ) ) ), '', array( 'response' => 404 ) );
		}
		$thumb = ! empty( $_GET['thumb'] );
		$path  = $thumb && self::ensure_thumb( $row ) ? self::thumb_path( $row ) : self::file_path( $row );
		if ( ! $path || ! is_readable( $path ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-CARD-010', __( 'Card not found.', 'cosplay-event-attendees-manager' ) ) ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: image/png' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: ' . ( empty( $_GET['download'] ) || $thumb ? 'inline' : 'attachment' ) . '; filename="' . ( $thumb ? basename( $path ) : $row->card_code . '.png' ) . '"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- authorised protected card.
		exit;
	}

	/* Admin actions */

	private function redirect_admin( $message ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-profile-cards', 'ceam_pc_message' => $message ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private function require_admin( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( $nonce_action );
	}

	public function handle_sweep() {
		$this->require_admin( 'ceam_profile_cards_sweep' );
		$summary = CEAM_Golden_Cards::sweep();
		$this->redirect_admin( $summary['started'] ? 'swept' : 'not_started' );
	}

	public function handle_generate() {
		$this->require_admin( 'ceam_profile_cards_generate' );
		$result = CEAM_Golden_Cards::generate_pending();
		set_transient( 'ceam_pc_last_generate', $result, 5 * MINUTE_IN_SECONDS );
		$this->redirect_admin( 'generated' );
	}

	public function handle_approve() {
		$this->require_admin( 'ceam_profile_cards_approve' );
		$card_id = isset( $_POST['card'] ) ? absint( $_POST['card'] ) : 0;
		$rows    = array();
		if ( $card_id ) {
			global $wpdb;
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE id = %d AND status = 'generated'", $card_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's own map, values prepared.
			if ( $row ) {
				$rows = array( $row );
			}
		} elseif ( ! empty( $_POST['all'] ) ) {
			$rows = self::rows_by_status( 'generated', CEAM_Golden_Cards::CARD_KEY );
		}
		foreach ( $rows as $row ) {
			self::update_row( (int) $row->id, array(
				'status'      => 'active',
				'issued_date' => '' !== (string) $row->reached_date ? (string) $row->reached_date : current_time( 'Y-m-d' ),
			) );
		}
		$this->redirect_admin( 'approved' );
	}

	public function handle_reject() {
		$this->require_admin( 'ceam_profile_cards_reject' );
		$card_id = isset( $_POST['card'] ) ? absint( $_POST['card'] ) : 0;
		global $wpdb;
		$row = $card_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . self::table() . " WHERE id = %d AND status = 'generated'", $card_id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's own map, values prepared.
		if ( $row ) {
			self::delete_row_files( $row );
			self::update_row( (int) $row->id, array( 'status' => 'pending', 'file_name' => '', 'snapshot' => '', 'generated_at' => null ) );
		}
		$this->redirect_admin( 'rejected' );
	}

	public function handle_contact_sheet() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( 'ceam_profile_cards_contact' );
		$batch = get_option( CEAM_Golden_Cards::LAST_BATCH_OPTION, array() );
		$dir   = self::storage_dir();
		$path  = $dir && ! empty( $batch['contact'] ) ? $dir . '/' . basename( (string) $batch['contact'] ) : '';
		if ( ! $path || ! is_readable( $path ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-PCARD-003', __( 'No contact sheet is stored yet. Generate a batch of cards first.', 'cosplay-event-attendees-manager' ) ) ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: image/png' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: inline; filename="' . basename( $path ) . '"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- administrator-only contact sheet.
		exit;
	}

	/* Admin screen */

	private function member_label( $user_id ) {
		$user = get_userdata( (int) $user_id );
		return $user ? $user->display_name : 'User ' . (int) $user_id;
	}

	private function action_form( $action, $nonce, $label, $primary = false, $card_id = 0, $all = false ) {
		$out  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		if ( $card_id ) {
			$out .= '<input type="hidden" name="card" value="' . absint( $card_id ) . '">';
		}
		if ( $all ) {
			$out .= '<input type="hidden" name="all" value="1">';
		}
		$out .= wp_nonce_field( $nonce, '_wpnonce', true, false );
		$out .= '<button class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $label ) . '</button></form> ';
		return $out;
	}

	public function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		wp_enqueue_style( 'ceam-admin' );
		echo '<div class="wrap"><h1>' . esc_html__( 'Profile cards', 'cosplay-event-attendees-manager' ) . '</h1>';
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		$messages = array(
			'swept'       => array( 'success', __( 'Sweep run. The queues below are up to date.', 'cosplay-event-attendees-manager' ) ),
			'not_started' => array( 'warning', __( 'The golden card scheme starts on 1 January 2027, so the sweep has nothing to do yet.', 'cosplay-event-attendees-manager' ) ),
			'approved'    => array( 'success', __( 'Card approved and released to the member.', 'cosplay-event-attendees-manager' ) ),
			'rejected'    => array( 'success', __( 'Card sent back to the pending queue. It will be generated again on the next run.', 'cosplay-event-attendees-manager' ) ),
			'legacy_imported' => array( 'success', __( 'The 2026 card import has run. Its full report is in the Worthing Carnival 2026 cards section below.', 'cosplay-event-attendees-manager' ) ),
		);
		$message = isset( $_GET['ceam_pc_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_pc_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only.
		if ( 'generated' === $message ) {
			$result = get_transient( 'ceam_pc_last_generate' );
			delete_transient( 'ceam_pc_last_generate' );
			$generated = is_array( $result ) && ! empty( $result['generated'] ) ? $result['generated'] : array();
			$failed    = is_array( $result ) && ! empty( $result['failed'] ) ? $result['failed'] : array();
			if ( $generated ) {
				echo '<div class="notice notice-success"><p>' . esc_html( sprintf( /* translators: %d: number of cards. */ __( 'Generated %d card(s), now waiting for approval below. The approval email has been sent to the group inbox.', 'cosplay-event-attendees-manager' ), count( $generated ) ) ) . '</p></div>';
			} else {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'No cards were generated. Either the pending queue was empty or every card failed; failures are listed below the queues.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			}
			if ( $failed ) {
				echo '<div class="notice notice-error"><p>';
				foreach ( $failed as $name => $reason ) {
					echo esc_html( ( '_' === $name ? '' : $name . ': ' ) . $reason ) . '<br>';
				}
				echo '</p></div>';
			}
		} elseif ( isset( $messages[ $message ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $message ][0] ) . '"><p>' . esc_html( $messages[ $message ][1] ) . '</p></div>';
		}

		$pending   = self::rows_by_status( 'pending', CEAM_Golden_Cards::CARD_KEY );
		$generated = self::rows_by_status( 'generated', CEAM_Golden_Cards::CARD_KEY );
		$active    = self::rows_by_status( 'active', CEAM_Golden_Cards::CARD_KEY );
		$archived  = self::rows_by_status( 'archived', CEAM_Golden_Cards::CARD_KEY );
		$last_sweep = get_option( CEAM_Golden_Cards::LAST_SWEEP_OPTION, '' );
		$batch      = get_option( CEAM_Golden_Cards::LAST_BATCH_OPTION, array() );

		echo '<h2>' . esc_html__( 'Golden 100% Profile cards', 'cosplay-event-attendees-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Every member whose profile stands at 100 percent earns a golden card. A daily sweep flags new qualifiers and keeps the flags honest; generation draws the cards in a batch; nothing is released to a member until it is approved here. The scheme runs from 1 January 2027.', 'cosplay-event-attendees-manager' ) . '</p>';
		echo '<p>' . esc_html( sprintf( /* translators: %s: date and time. */ __( 'Last sweep: %s.', 'cosplay-event-attendees-manager' ), $last_sweep ? (string) $last_sweep : __( 'never', 'cosplay-event-attendees-manager' ) ) ) . ' ';
		if ( ! CEAM_Golden_Cards::gd_available() ) {
			echo '<strong>' . esc_html__( 'This host has no GD image library, so cards cannot be generated here.', 'cosplay-event-attendees-manager' ) . '</strong> ';
		}
		echo $this->action_form( 'ceam_profile_cards_sweep', 'ceam_profile_cards_sweep', __( 'Run the sweep now', 'cosplay-event-attendees-manager' ) );
		echo $this->action_form( 'ceam_profile_cards_generate', 'ceam_profile_cards_generate', sprintf( /* translators: %d: number of pending cards. */ __( 'Generate pending cards (%d)', 'cosplay-event-attendees-manager' ), count( $pending ) ), true );
		if ( ! empty( $batch['contact'] ) ) {
			$contact_url = wp_nonce_url( admin_url( 'admin-post.php?action=ceam_profile_cards_contact' ), 'ceam_profile_cards_contact' );
			echo ' <a class="button" href="' . esc_url( $contact_url ) . '">' . esc_html__( 'Latest contact sheet', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		echo '</p>';

		echo '<h2>' . esc_html__( 'Waiting for approval', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( $generated ) {
			echo '<p>' . $this->action_form( 'ceam_profile_cards_approve', 'ceam_profile_cards_approve', __( 'Approve all', 'cosplay-event-attendees-manager' ), true, 0, true ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Card', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Member', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Reached 100%', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Generated', 'cosplay-event-attendees-manager' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $generated as $card ) {
				echo '<tr><td><a href="' . esc_url( self::file_url( $card ) ) . '"><img src="' . esc_url( self::file_url( $card, false, true ) ) . '" alt="" width="60" height="84"></a></td>';
				echo '<td>' . esc_html( $this->member_label( $card->user_id ) ) . '<br>' . esc_html( $card->card_code ) . '</td>';
				echo '<td>' . esc_html( (string) $card->reached_date ) . '</td><td>' . esc_html( (string) $card->generated_at ) . '</td>';
				echo '<td>' . $this->action_form( 'ceam_profile_cards_approve', 'ceam_profile_cards_approve', __( 'Approve', 'cosplay-event-attendees-manager' ), true, (int) $card->id ) . $this->action_form( 'ceam_profile_cards_reject', 'ceam_profile_cards_reject', __( 'Reject', 'cosplay-event-attendees-manager' ), false, (int) $card->id ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No cards are waiting for approval.', 'cosplay-event-attendees-manager' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Pending', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( $pending ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Member', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Card', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Reached 100%', 'cosplay-event-attendees-manager' ) . '</th></tr></thead><tbody>';
			foreach ( $pending as $card ) {
				echo '<tr><td>' . esc_html( $this->member_label( $card->user_id ) ) . '</td><td>' . esc_html( $card->card_code ) . '</td><td>' . esc_html( (string) $card->reached_date ) . '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'Nobody is waiting for a card.', 'cosplay-event-attendees-manager' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Released cards', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( $active ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Member', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Card', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Issued', 'cosplay-event-attendees-manager' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $active as $card ) {
				echo '<tr><td>' . esc_html( $this->member_label( $card->user_id ) ) . '</td><td>' . esc_html( $card->card_code ) . '</td><td>' . esc_html( (string) $card->issued_date ) . '</td>';
				echo '<td><a href="' . esc_url( self::file_url( $card ) ) . '">' . esc_html__( 'View', 'cosplay-event-attendees-manager' ) . '</a> &middot; <a href="' . esc_url( self::file_url( $card, true ) ) . '">' . esc_html__( 'Download', 'cosplay-event-attendees-manager' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No cards have been released yet.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		if ( $archived ) {
			echo '<p>' . esc_html( sprintf( /* translators: %d: number of archived cards. */ __( '%d earlier card(s) are archived: kept as history, never shown or served.', 'cosplay-event-attendees-manager' ), count( $archived ) ) ) . '</p>';
		}
		if ( class_exists( 'CEAM_Legacy_Cards' ) ) {
			CEAM_Legacy_Cards::render_section();
		}
		echo '</div>';
	}
}
