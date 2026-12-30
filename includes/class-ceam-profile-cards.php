<?php
/**
 * Profile card collection (0.103.0).
 *
 * A member's collected cards (the golden 100% profile card
 * first, event and special cards as they come) shown as a
 * collection on their member profile: mini pictures, five
 * to a row, newest first. The grid is minis only; clicking
 * one opens a popup with the full size card, its caption
 * and its Download button (Simon's design, 2026-12-30,
 * after seeing the first version live). Downloads follow
 * the event cards' rule from 0.52.2: the card's owner or
 * an administrator only, everyone else is refused, and
 * the files live in protected storage under unguessable
 * names, never as Media Library attachments.
 *
 * This release is the layout test Simon approved on
 * 30 December 2026: the whole collection is gated to one
 * member, held in the ceam_profile_cards_test_user_id
 * option and defaulting to Simon's own profile (WordPress
 * user 3, the Cosplay Allstars profile, verified live on
 * 2026-12-30: display name Cosplay Allstars, Member since
 * 2018, Reggie the Raptor claimed). The gate is also the
 * only audience: the section renders on that member's
 * profile only when the viewer is that member or an
 * administrator, so no other member can see the test, and
 * the golden scheme stays the launch surprise the rollout
 * plan calls for. Widening the gate to every 100% profile
 * is a later release and, by design, a settings and sweep
 * change, not a change to this rendering.
 *
 * The one test card is bundled as a base64 asset, the
 * route the event card assets already take because the
 * GitHub push route is UTF-8 only, and is installed from
 * the Profile cards admin screen, never automatically.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Profile_Cards {

	const GATE_OPTION = 'ceam_profile_cards_test_user_id';

	/**
	 * The test gate's default: Simon's Cosplay Allstars
	 * profile. Stored as an option so the rollout changes
	 * the audience without new code; saving 0 closes the
	 * gate to everyone.
	 */
	const DEFAULT_TEST_USER_ID = 3;

	const TEST_CARD_KEY = 'golden_100';
	const TEST_ASSET    = 'golden-test-ca003.png';

	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_profile_card_file', array( $this, 'serve_file' ) );
		add_action( 'admin_post_ceam_profile_cards_gate', array( $this, 'save_gate' ) );
		add_action( 'admin_post_ceam_profile_cards_seed', array( $this, 'seed_test_card' ) );
	}

	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Profile cards', 'cosplay-event-attendees-manager' ), __( 'Profile cards', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-profile-cards', array( $this, 'render_admin' ) );
	}

	/* The gate */

	/**
	 * The one member the collection is switched on for.
	 * The option's fallback is Simon's profile, so a
	 * never saved value is the agreed test state; a saved
	 * 0 is a real stored value and closes the gate.
	 *
	 * @return int WordPress user ID, or 0 for nobody.
	 */
	public static function test_user_id() {
		return max( 0, (int) get_option( self::GATE_OPTION, self::DEFAULT_TEST_USER_ID ) );
	}

	/**
	 * Whether the collection may render for this profile
	 * and this viewer: the profile is the gated member's,
	 * and the viewer is that member or an administrator.
	 *
	 * @param int $profile_user_id Profile being viewed.
	 * @param int $viewer_id       Current viewer, 0 when logged out.
	 * @param bool $viewer_is_admin Whether the viewer can manage_options.
	 * @return bool
	 */
	public static function gate_allows( $profile_user_id, $viewer_id, $viewer_is_admin ) {
		$test_user = self::test_user_id();
		if ( ! $test_user || (int) $profile_user_id !== $test_user ) {
			return false;
		}
		return $viewer_is_admin || ( (int) $viewer_id === $test_user );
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

	/**
	 * Decode a bundled base64 asset once, into protected
	 * storage, checked by hash on every use. The same
	 * route as CEAM_Character_Cards::asset().
	 *
	 * @param string $name Asset file name.
	 * @return string Path or ''.
	 */
	private static function asset( $name ) {
		$dir = self::storage_dir();
		if ( ! $dir ) {
			return '';
		}
		$assets = $dir . '/assets';
		if ( ! is_dir( $assets ) ) {
			wp_mkdir_p( $assets );
		}
		$source = CEAM_PATH . 'assets/cards/' . $name . '.b64';
		$target = $assets . '/' . $name;
		$encoded = is_readable( $source ) ? file_get_contents( $source ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled plugin asset.
		if ( false === $encoded ) {
			return '';
		}
		$data = base64_decode( $encoded, true );
		if ( false === $data || '' === $data ) {
			return '';
		}
		if ( ! is_readable( $target ) || hash_file( 'sha256', $target ) !== hash( 'sha256', $data ) ) {
			$tmp = $target . '.tmp-' . wp_generate_password( 8, false );
			if ( false === file_put_contents( $tmp, $data ) || ! rename( $tmp, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.rename_rename -- atomic asset write.
				@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary file cleanup.
				return '';
			}
		}
		return $target;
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
		$t = CEAM_Database::get_table_names();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['profile_cards']} WHERE user_id = %d AND status = 'active' ORDER BY issued_date DESC, id DESC", (int) $user_id ) );
	}

	/* Member surface */

	private static function file_url( $row, $download = false, $thumb = false ) {
		$args = 'action=ceam_profile_card_file&card=' . (int) $row->id . ( $download ? '&download=1' : '' ) . ( $thumb ? '&thumb=1' : '' );
		return wp_nonce_url( admin_url( 'admin-post.php?' . $args ), 'ceam_profile_card_file_' . (int) $row->id );
	}

	/**
	 * The collection section for a member profile, or ''
	 * when the gate keeps it hidden. Called from
	 * CEAM_Member_Portal::render_member_detail() (the
	 * public profile) and from render_profile()'s view
	 * mode (the member's own My Profile), in both cases
	 * directly under the profile hero; both callers have
	 * already applied the profile's own access rules, and
	 * the gate here is stricter and wins.
	 *
	 * @param int $user_id Profile owner's WordPress user ID.
	 * @return string
	 */
	public static function render_collection( $user_id ) {
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '';
		}
		if ( ! self::gate_allows( $user_id, get_current_user_id(), current_user_can( 'manage_options' ) ) ) {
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
		$t = CEAM_Database::get_table_names();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['profile_cards']} WHERE id = %d AND status = 'active'", $card_id ) );
		// Own card only, the 0.52.2 rule: the owner or an
		// administrator, and everyone else gets the same
		// 404 as a card that does not exist.
		if ( ! $row || ( ! current_user_can( 'manage_options' ) && (int) $row->user_id !== get_current_user_id() ) ) {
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

	/* Admin */

	private function redirect_admin( $message ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-profile-cards', 'ceam_pc_message' => $message ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function save_gate() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( 'ceam_profile_cards_gate' );
		$user_id = isset( $_POST['test_user_id'] ) ? absint( $_POST['test_user_id'] ) : 0;
		if ( $user_id && ! get_userdata( $user_id ) ) {
			$this->redirect_admin( 'gate_no_user' );
		}
		update_option( self::GATE_OPTION, $user_id );
		$this->redirect_admin( 'gate_saved' );
	}

	/**
	 * Install the bundled test card for the gated member:
	 * the file into protected storage under an unguessable
	 * name, its mini made, and one active record. Running
	 * it again replaces the file and refreshes the record,
	 * so the test card on the profile is always this asset.
	 */
	public function seed_test_card() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( 'ceam_profile_cards_seed' );
		global $wpdb;
		$user_id = self::test_user_id();
		$source  = self::asset( self::TEST_ASSET );
		$dir     = self::storage_dir();
		if ( ! $user_id || ! $source || ! $dir ) {
			$this->redirect_admin( 'seed_failed' );
		}
		$t   = CEAM_Database::get_table_names();
		$now = current_time( 'mysql' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['profile_cards']} WHERE user_id = %d AND card_key = %s AND status = 'active'", $user_id, self::TEST_CARD_KEY ) );
		$file_name = $row && $row->file_name ? (string) $row->file_name : wp_generate_password( 32, false ) . '.png';
		$target    = $dir . '/' . $file_name;
		if ( ! copy( $source, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_copy -- installing the bundled test card into protected storage.
			$this->redirect_admin( 'seed_failed' );
		}
		$fields = array(
			'user_id'     => $user_id,
			'card_key'    => self::TEST_CARD_KEY,
			'card_code'   => self::card_code( $user_id ),
			'title'       => __( '100% Profile', 'cosplay-event-attendees-manager' ),
			'issued_date' => current_time( 'Y-m-d' ),
			'file_name'   => $file_name,
			'status'      => 'active',
			'updated_at'  => $now,
		);
		if ( $row ) {
			$wpdb->update( $t['profile_cards'], $fields, array( 'id' => (int) $row->id ) );
			$fields['id'] = (int) $row->id;
		} else {
			$fields['created_at'] = $now;
			$wpdb->insert( $t['profile_cards'], $fields );
			$fields['id'] = (int) $wpdb->insert_id;
		}
		// A stale mini of an earlier file must never
		// outlive the card it was made from.
		$thumb = self::thumb_path( (object) $fields );
		if ( $thumb && is_readable( $thumb ) ) {
			@unlink( $thumb ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- stale thumbnail of the replaced test card.
		}
		self::ensure_thumb( (object) $fields );
		$this->redirect_admin( 'seeded' );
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
			'gate_saved'   => array( 'success', __( 'Test member saved.', 'cosplay-event-attendees-manager' ) ),
			'gate_no_user' => array( 'error', CEAM_Faults::tag( 'CEAM-PCARD-001', __( 'That user ID does not belong to a WordPress user, so the gate was not changed.', 'cosplay-event-attendees-manager' ) ) ),
			'seeded'       => array( 'success', __( 'Test card installed for the gated member.', 'cosplay-event-attendees-manager' ) ),
			'seed_failed'  => array( 'error', CEAM_Faults::tag( 'CEAM-PCARD-002', __( 'The test card could not be installed. Check the gate is set and the uploads folder is writable.', 'cosplay-event-attendees-manager' ) ) ),
		);
		$message = isset( $_GET['ceam_pc_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_pc_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only.
		if ( isset( $messages[ $message ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $message ][0] ) . '"><p>' . esc_html( $messages[ $message ][1] ) . '</p></div>';
		}
		$test_user = self::test_user_id();
		$user      = $test_user ? get_userdata( $test_user ) : null;
		echo '<h2>' . esc_html__( 'Layout test gate', 'cosplay-event-attendees-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'The profile card collection is in layout test. It shows on one member\'s profile only, and only to that member and to administrators. Set the member\'s WordPress user ID here; 0 switches the collection off for everyone. Widening it to every member with a complete profile is a later release.', 'cosplay-event-attendees-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ceam_profile_cards_gate">';
		wp_nonce_field( 'ceam_profile_cards_gate' );
		echo '<p><label>' . esc_html__( 'Test member (user ID)', 'cosplay-event-attendees-manager' ) . ' <input type="number" name="test_user_id" min="0" value="' . absint( $test_user ) . '" style="width:90px"></label> ';
		if ( $user ) {
			echo esc_html( sprintf( __( 'Currently: %1$s (%2$s)', 'cosplay-event-attendees-manager' ), $user->display_name, self::card_code( $test_user ) ) ) . ' ';
		}
		echo '<button class="button">' . esc_html__( 'Save test member', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
		echo '<h2>' . esc_html__( 'Test card', 'cosplay-event-attendees-manager' ) . '</h2>';
		$cards = $test_user ? self::cards_for( $test_user ) : array();
		if ( $cards ) {
			foreach ( $cards as $card ) {
				echo '<p>' . esc_html( $card->card_code . ' - ' . $card->title . ' - ' . $card->issued_date ) . ' &middot; <a href="' . esc_url( self::file_url( $card ) ) . '">' . esc_html__( 'View', 'cosplay-event-attendees-manager' ) . '</a> &middot; <a href="' . esc_url( self::file_url( $card, true ) ) . '">' . esc_html__( 'Download', 'cosplay-event-attendees-manager' ) . '</a></p>';
			}
		} else {
			echo '<p>' . esc_html__( 'No card installed for the gated member yet.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ceam_profile_cards_seed">';
		wp_nonce_field( 'ceam_profile_cards_seed' );
		echo '<p><button class="button button-primary">' . esc_html__( 'Install the test card', 'cosplay-event-attendees-manager' ) . '</button></p></form>';
		echo '<p>' . esc_html__( 'The test card is the golden 100% Profile card bundled with this release. Installing it again replaces the stored file and refreshes the record.', 'cosplay-event-attendees-manager' ) . '</p>';
		echo '</div>';
	}
}
