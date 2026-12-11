<?php
/**
 * Event cover images and event photo galleries (0.46.0).
 *
 * The owner's spec (2026-12-10): each event can have a
 * cover image - the team produces them at 1200 x 675 px,
 * JPG, under about 300 KB, and the event edit screen
 * says so beside the picker - and a photo gallery.
 * Members registered for an event can share their own
 * photos to its gallery; every photo is credited with
 * who submitted it ("Photo by <name>"), and a member's
 * submission waits for an administrator's approval
 * before it appears. Photos must stay light, so both
 * upload forms carry the same guidance (longest side
 * 1920 px or less, JPG, roughly 300-600 KB each) and
 * any upload over 8 MB is refused outright with a plain
 * explanation. Pages only ever display WordPress's
 * resized image sizes, never the uploaded original.
 *
 * The photos themselves live in the WordPress Media
 * Library, as every image in this plugin does: a
 * gallery row points at an attachment, and deleting
 * the row never deletes the attachment. The cover
 * image is a column on the events table
 * (cover_image_id); this class holds its display
 * helper beside the gallery it belongs with, plus the
 * gallery's admin screen, its member submission
 * handler and the public gallery strip.
 *
 * 0.58.0: photos can be added several at a time. An
 * administrator can choose up to 100 from the Media
 * Library or upload up to 20 in one submission; a
 * registered member can upload up to 10. Every file
 * still passes the same checks on its own, a batch
 * over its limit is refused whole before anything is
 * stored, and inside the limit the usable photos are
 * added in the order they were chosen while the rest
 * are counted back by reason. A photo already in the
 * event's gallery, or repeated in the same selection,
 * is skipped rather than added twice.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Event_Gallery {

	/** Most Media Library photos an administrator can add in one submission (0.58.0). */
	const MEDIA_BATCH_LIMIT = 100;

	/** Most new photos an administrator can upload in one submission (0.58.0). */
	const ADMIN_UPLOAD_LIMIT = 20;

	/** Most new photos a registered member can upload in one submission (0.58.0). */
	const MEMBER_UPLOAD_LIMIT = 10;

	/**
	 * Register hooks: the admin screen and its handlers,
	 * and the member submission handler.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_save_event_gallery_photo', array( $this, 'save_photo' ) );
		add_action( 'admin_post_ceam_upload_event_gallery_photo', array( $this, 'upload_photo' ) );
		add_action( 'admin_post_ceam_approve_event_gallery_photo', array( $this, 'approve_photo' ) );
		add_action( 'admin_post_ceam_delete_event_gallery_photo', array( $this, 'delete_photo' ) );
		add_action( 'init', array( $this, 'handle_member_submission' ) );
	}

	/**
	 * Register the Event gallery submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_submenu_page(
			'ceam-dashboard',
			__( 'Event gallery', 'cosplay-event-attendees-manager' ),
			__( 'Event gallery', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-event-gallery',
			array( $this, 'render_page' )
		);
	}

	/**
	 * The shared admin gate: capability, then a ready
	 * database (the Event files screen's pattern).
	 *
	 * @return void
	 */
	private function access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to manage event galleries.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The CEAM database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	// ---------------------------------------------------------------
	// Records
	// ---------------------------------------------------------------

	/**
	 * One event's gallery photos, oldest first (the
	 * order they joined the gallery). With no status,
	 * every photo is returned; pass 'approved' or
	 * 'pending' to narrow the list.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $status   Status to filter by, or '' for all.
	 * @return array Gallery rows.
	 */
	public static function get_photos( $event_id, $status = '' ) {
		if ( ! $event_id ) {
			return array();
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return array();
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( in_array( $status, array( 'approved', 'pending' ), true ) ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_gallery']} WHERE event_id = %d AND status = %s ORDER BY created_at ASC, id ASC", $event_id, $status ) );
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_gallery']} WHERE event_id = %d ORDER BY created_at ASC, id ASC", $event_id ) );
	}

	/**
	 * A member's display name for the credits and the
	 * admin lists, with a plain fallback for an account
	 * that no longer exists (its photos are kept).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function member_name( $user_id ) {
		if ( ! $user_id ) {
			return __( 'Unknown', 'cosplay-event-attendees-manager' );
		}
		$user = get_userdata( $user_id );
		if ( $user ) {
			return $user->display_name ? $user->display_name : $user->user_login;
		}
		/* translators: %d: user ID of a deleted account. */
		return sprintf( __( 'User #%d', 'cosplay-event-attendees-manager' ), $user_id );
	}

	// ---------------------------------------------------------------
	// Displays shared by the event lists
	// ---------------------------------------------------------------

	/**
	 * An event's cover image (0.46.0): the WordPress
	 * 'large' size of the attachment chosen on the event
	 * edit screen - a resized version, never the
	 * uploaded original. 0.57.1: the shared wrapper is
	 * displayed as a 16:9 centre crop in the stylesheet,
	 * so every front-end context lines up; the image
	 * itself is untouched. An event with no cover renders
	 * nothing, so its cards look exactly as they did
	 * before this release.
	 *
	 * @param object $event Event row.
	 * @return string HTML (possibly empty).
	 */
	public static function render_cover_image( $event ) {
		if ( ! $event || empty( $event->cover_image_id ) ) {
			return '';
		}
		$image = wp_get_attachment_image( (int) $event->cover_image_id, 'large', false, array( 'class' => 'ceam-event-cover-image', 'alt' => '' ) );
		if ( ! $image ) {
			return '';
		}
		return '<div class="ceam-event-cover">' . $image . '</div>';
	}

	/**
	 * The public gallery strip for one event (0.46.0):
	 * its APPROVED photos as thumbnails, each linking
	 * to the larger WordPress size and captioned with
	 * its credit, "Photo by <name>". Pending photos
	 * never appear here - this strip is the public
	 * showcase on the public events list, and it
	 * renders for logged-out visitors too. An event
	 * with no approved photos renders nothing.
	 *
	 * @param int $event_id Event ID.
	 * @return string HTML (possibly empty).
	 */
	public static function render_public_gallery( $event_id ) {
		$photos = self::get_photos( $event_id, 'approved' );
		if ( empty( $photos ) ) {
			return '';
		}
		$out = '<div class="ceam-event-gallery"><h4 class="ceam-event-gallery-title">' . esc_html__( 'Event gallery', 'cosplay-event-attendees-manager' ) . '</h4><div class="ceam-event-gallery-list">';
		foreach ( $photos as $photo ) {
			$attachment_id = (int) $photo->attachment_id;
			$thumb         = wp_get_attachment_image( $attachment_id, 'thumbnail', false, array( 'alt' => '' ) );
			if ( ! $thumb ) {
				continue;
			}
			$large_url = wp_get_attachment_image_url( $attachment_id, 'large' );
			$credit    = sprintf( /* translators: %s: display name of the member who submitted the photo. */ __( 'Photo by %s', 'cosplay-event-attendees-manager' ), self::member_name( (int) $photo->submitted_by ) );
			$out      .= '<figure class="ceam-event-gallery-item">';
			if ( $large_url ) {
				$out .= '<a href="' . esc_url( $large_url ) . '">' . $thumb . '</a>';
			} else {
				$out .= $thumb;
			}
			$out .= '<figcaption class="ceam-event-gallery-credit">' . esc_html( $credit ) . '</figcaption></figure>';
		}
		$out .= '</div></div>';
		return $out;
	}

	// ---------------------------------------------------------------
	// Member submissions
	// ---------------------------------------------------------------

	/**
	 * The size guidance both upload forms carry
	 * (0.46.0, the owner's spec): photos must stay
	 * light, and the 8 MB refusal is stated up front
	 * rather than only discovered on failure.
	 *
	 * @return string Plain text.
	 */
	public static function upload_guidance_text() {
		return __( 'Keep photos light: resize them so the longest side is 1920 px or less, save as JPG, and aim for roughly 300-600 KB each. A photo over 8 MB cannot be accepted.', 'cosplay-event-attendees-manager' );
	}

	/**
	 * The member gallery area for one event on the
	 * Event Registration page (0.46.0), placed beside
	 * the event files list: the result of the member's
	 * last submission to THIS event (left in a
	 * transient by the handler) and, when the member is
	 * registered for the event, the small upload form.
	 * A member who is not registered - and any
	 * logged-out visitor - gets nothing: no form, and
	 * no empty heading.
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  User ID.
	 * @return string HTML (possibly empty).
	 */
	public static function render_member_gallery_area( $event_id, $user_id ) {
		if ( ! $event_id || ! $user_id || ! is_user_logged_in() ) {
			return '';
		}
		if ( ! CEAM_Event_Files::user_is_registered( $event_id, $user_id ) ) {
			return '';
		}

		$out = '<div class="ceam-event-gallery-form">';

		// 0.47.1: the notice markup itself is built by
		// result_notice_markup(), shared with the
		// page-top rendering below. A result left for a
		// DIFFERENT event is not consumed here - it
		// stays in the transient for the page-top
		// rendering, which takes any event's result.
		$msg = get_transient( 'ceam_event_gallery_result_' . $user_id );
		if ( is_array( $msg ) && isset( $msg['event_id'] ) && (int) $msg['event_id'] === $event_id ) {
			delete_transient( 'ceam_event_gallery_result_' . $user_id );
			$out .= self::result_notice_markup( $msg );
		}

		// The URL of the page being rendered, carried in
		// a hidden field so the handler can send the
		// member back here (the vote form's pattern,
		// 0.45.1).
		$return_url = home_url( '/' );
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$current = esc_url_raw( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
			if ( $current ) {
				$return_url = $current;
			}
		}

		$out .= '<h4 class="ceam-event-gallery-form-title">' . esc_html__( 'Share your photos', 'cosplay-event-attendees-manager' ) . '</h4>';
		$out .= '<p>' . esc_html( sprintf( /* translators: %d: most photos in one submission. */ __( 'Add up to %d photos at a time to this event\'s gallery. An administrator approves each photo before it appears on the public events page, credited to you.', 'cosplay-event-attendees-manager' ), self::MEMBER_UPLOAD_LIMIT ) ) . '</p>';
		$out .= '<p class="ceam-event-gallery-guidance">' . esc_html( self::upload_guidance_text() ) . '</p>';
		$out .= '<form method="post" enctype="multipart/form-data">'
			. wp_nonce_field( 'ceam_submit_event_gallery_photo', 'ceam_event_gallery_nonce', true, false )
			. '<input type="hidden" name="ceam_gallery_event_id" value="' . absint( $event_id ) . '">'
			. '<input type="hidden" name="ceam_gallery_return" value="' . esc_url( $return_url ) . '">'
			. '<p><label>' . esc_html__( 'Photos (JPG, PNG or WebP)', 'cosplay-event-attendees-manager' ) . '<br><input type="file" name="ceam_gallery_photo[]" accept="image/jpeg,image/png,image/webp" multiple required data-ceam-gallery-limit="' . self::MEMBER_UPLOAD_LIMIT . '" data-ceam-gallery-limit-message="' . esc_attr( self::batch_limit_message( self::MEMBER_UPLOAD_LIMIT ) ) . '"></label></p>'
			. '<p><button type="submit" name="ceam_gallery_submit" value="1">' . esc_html__( 'Add photos to the gallery', 'cosplay-event-attendees-manager' ) . '</button></p>'
			. '</form></div>';
		return $out;
	}

	/**
	 * The notice HTML for one stored submission result
	 * (0.47.1), shared by the member gallery area above
	 * and the page-top rendering below, so the wording
	 * and markup of a result are defined in one place.
	 *
	 * @param array $msg Result array (type, message,
	 *                   event_id) from the transient.
	 * @return string HTML.
	 */
	private static function result_notice_markup( $msg ) {
		$type  = isset( $msg['type'] ) ? $msg['type'] : 'info';
		$text  = isset( $msg['message'] ) ? $msg['message'] : '';
		// 0.58.0: a part-added batch is a warning, and it
		// needs the same attention as a refusal here.
		$class = 'success' === $type ? 'ceam-notice-success' : 'ceam-notice-error';
		$role  = 'success' === $type ? 'status' : 'alert';
		return '<div class="ceam-notice ' . $class . '" role="' . $role . '"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The current member's stored gallery submission
	 * result, rendered for the TOP of the Event
	 * Registration page (0.47.1).
	 *
	 * The member gallery area above renders the same
	 * result inside the event's own block - but the
	 * registration list shows its events collapsed, so
	 * after submitting, a member lands back on the list
	 * and sees no confirmation at all (live-observed on
	 * 0.46.0). The vote handler's result is rendered at
	 * the top of the month view for exactly this
	 * reason; the gallery result now gets the same
	 * treatment here. The transient is consumed, so the
	 * notice shows exactly once: whichever of this
	 * rendering and the in-block one runs first takes
	 * it, and the other finds nothing. Unlike the
	 * in-block rendering, this one is not limited to
	 * the result's own event - a refusal left before
	 * any event's area could render (an early refusal,
	 * or an event that has since left the list) still
	 * deserves its notice at the top.
	 *
	 * @return string HTML (possibly empty).
	 */
	public static function render_result_notice_for_current_user() {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return '';
		}
		$msg = get_transient( 'ceam_event_gallery_result_' . $user_id );
		if ( ! is_array( $msg ) || ! isset( $msg['message'] ) ) {
			return '';
		}
		delete_transient( 'ceam_event_gallery_result_' . $user_id );
		return self::result_notice_markup( $msg );
	}

	/**
	 * Handle a member's gallery submission (0.46.0).
	 *
	 * The vote handler's pattern: the handler runs on
	 * init, checks the nonce, leaves its result in a
	 * per-user transient the registration page renders
	 * beside the form, and redirects back to the page
	 * the form was sent from. Only a member registered
	 * for the event (the plugin's existing definition,
	 * CEAM_Event_Files::user_is_registered()) may
	 * submit; the upload passes the shared guardrail
	 * (handle_gallery_upload()); and the photo lands
	 * as PENDING - it does not appear anywhere public
	 * until an administrator approves it on the Event
	 * gallery screen. A refused upload stores nothing:
	 * no gallery row, and no attachment either.
	 *
	 * @return void
	 */
	public function handle_member_submission() {
		if ( empty( $_POST['ceam_gallery_submit'] ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['ceam_event_gallery_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_event_gallery_nonce'] ) ), 'ceam_submit_event_gallery_photo' ) ) {
			// 0.53.0: a stale form gets the coded nonce message
			// through the same result transient as every other
			// refusal, instead of silence. Event 0, so the
			// page-top rendering (which takes any event's
			// result) shows it; nothing was uploaded or saved.
			$this->leave_submission_result( get_current_user_id(), 0, 'error', CEAM_Faults::nonce_message() );
			$this->redirect_back_from_submission();
		}
		$user_id  = get_current_user_id();
		$event_id = isset( $_POST['ceam_gallery_event_id'] ) ? absint( $_POST['ceam_gallery_event_id'] ) : 0;

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			$this->leave_submission_result( $user_id, $event_id, 'error', CEAM_Faults::tag( 'CEAM-FILE-006', __( 'Photo uploads are unavailable at the moment. Please try again later.', 'cosplay-event-attendees-manager' ) ) );
			$this->redirect_back_from_submission();
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$event  = $event_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) ) : null;
		if ( ! $event ) {
			$this->leave_submission_result( $user_id, $event_id, 'error', CEAM_Faults::tag( 'CEAM-FILE-007', __( 'That event could not be found, so your photo was not added.', 'cosplay-event-attendees-manager' ) ) );
			$this->redirect_back_from_submission();
		}
		if ( ! CEAM_Event_Files::user_is_registered( $event_id, $user_id ) ) {
			$this->leave_submission_result( $user_id, $event_id, 'error', CEAM_Faults::tag( 'CEAM-FILE-008', __( 'Only members registered for this event can add photos to its gallery.', 'cosplay-event-attendees-manager' ) ) );
			$this->redirect_back_from_submission();
		}

		// 0.58.0: up to ten files, each checked on its own.
		// The count is settled before any file is stored, so
		// an over-limit submission adds nothing at all rather
		// than quietly keeping the first ten.
		$files = self::normalised_uploads( 'ceam_gallery_photo' );
		if ( empty( $files ) ) {
			$this->leave_submission_result( $user_id, $event_id, 'error', CEAM_Faults::tag( 'CEAM-FILE-009', __( 'Choose a photo to upload first.', 'cosplay-event-attendees-manager' ) ) );
			$this->redirect_back_from_submission();
		}
		if ( count( $files ) > self::MEMBER_UPLOAD_LIMIT ) {
			$this->leave_submission_result( $user_id, $event_id, 'error', self::batch_limit_message( self::MEMBER_UPLOAD_LIMIT ) );
			$this->redirect_back_from_submission();
		}
		$result = self::add_uploaded_photos( 'ceam_gallery_photo', $files, $event_id, $user_id, 'pending' );
		$this->leave_submission_result( $user_id, $event_id, self::batch_result_type( $result ), self::batch_result_message( $result, false ) );
		$this->redirect_back_from_submission();
	}

	/**
	 * Leave a submission result in the member's
	 * transient for the registration page to render
	 * beside the form for that event (0.46.0), as the
	 * vote handler leaves its result for the month
	 * view.
	 *
	 * @param int    $user_id  Member's user ID.
	 * @param int    $event_id Event the submission was for.
	 * @param string $type     'success' or 'error'.
	 * @param string $message  Plain-text message.
	 * @return void
	 */
	private function leave_submission_result( $user_id, $event_id, $type, $message ) {
		set_transient( 'ceam_event_gallery_result_' . $user_id, array( 'type' => $type, 'message' => $message, 'event_id' => $event_id ), 60 );
	}

	/**
	 * Redirect back to the page the submission form
	 * was sent from (0.46.0): the URL the form itself
	 * carries, validated as a same-site address, with
	 * the referer and then the home page as fallbacks
	 * - the vote handler's redirect (0.45.1).
	 *
	 * @return void
	 */
	private function redirect_back_from_submission() {
		$target = '';
		if ( isset( $_POST['ceam_gallery_return'] ) ) {
			$target = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['ceam_gallery_return'] ) ), '' );
		}
		if ( ! $target ) {
			$target = wp_get_referer();
		}
		wp_safe_redirect( $target ? $target : home_url( '/' ) );
		exit;
	}

	// ---------------------------------------------------------------
	// The upload guardrail (shared by the member form
	// and the admin screen)
	// ---------------------------------------------------------------

	/**
	 * Accept one uploaded photo into the Media Library
	 * (0.46.0), under the owner's guardrail.
	 *
	 * The checks, in order: a file was actually
	 * uploaded and its transfer succeeded; its size is
	 * no more than 8 MB - refused before anything is
	 * stored, with a plain explanation that repeats
	 * the size guidance; WordPress accepts the upload;
	 * and the accepted file really is one of the
	 * plugin's image types (JPG, PNG or WebP - the
	 * profile image's rule), checked by its stored
	 * mime type, with an accepted upload of any other
	 * type deleted again, as the profile and costume
	 * uploads do. A refused upload leaves nothing
	 * behind: no attachment, and the caller writes no
	 * gallery row.
	 *
	 * @param string $file_key The $_FILES key to read.
	 * @return int|WP_Error Attachment ID, or a WP_Error
	 *                      whose message is the plain
	 *                      explanation to show.
	 */
	public static function handle_gallery_upload( $file_key ) {
		if ( empty( $_FILES[ $file_key ]['name'] ) ) {
			return new WP_Error( 'ceam_gallery_no_file', CEAM_Faults::tag( 'CEAM-FILE-009', __( 'Choose a photo to upload first.', 'cosplay-event-attendees-manager' ) ) );
		}
		$file       = $_FILES[ $file_key ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file array is passed to media_handle_upload(), which validates it.
		$error_code = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $error_code ) {
			return new WP_Error( 'ceam_gallery_upload_failed', CEAM_Faults::tag( 'CEAM-FILE-010', __( 'The photo upload failed. Please try again.', 'cosplay-event-attendees-manager' ) ) );
		}
		if ( ! empty( $file['size'] ) && (int) $file['size'] > 8 * MB_IN_BYTES ) {
			return new WP_Error( 'ceam_gallery_too_large', CEAM_Faults::tag( 'CEAM-FILE-011', __( 'That photo is too large: photos must be no larger than 8 MB. Please resize it first - longest side 1920 px or less, JPG, roughly 300-600 KB - and try again.', 'cosplay-event-attendees-manager' ) ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$upload = media_handle_upload( $file_key, 0 );
		if ( is_wp_error( $upload ) ) {
			return new WP_Error( 'ceam_gallery_upload_failed', CEAM_Faults::tag( 'CEAM-FILE-010', __( 'The photo upload failed. Please try again.', 'cosplay-event-attendees-manager' ) ) );
		}
		$mime = get_post_mime_type( $upload );
		if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return (int) $upload;
		}
		wp_delete_attachment( $upload, true );
		return new WP_Error( 'ceam_gallery_not_image', CEAM_Faults::tag( 'CEAM-FILE-012', __( 'That file is not a photo we can use. Please choose a JPG, PNG or WebP image.', 'cosplay-event-attendees-manager' ) ) );
	}

	/**
	 * The one over-limit refusal (0.58.0), shared by the
	 * server and by the file boxes' own check, so the
	 * wording and the code cannot drift. Nothing was
	 * added is exact: every caller settles the count
	 * before storing a file or writing a row.
	 *
	 * @param int $limit Most photos in one submission.
	 * @return string Plain text, code included.
	 */
	private static function batch_limit_message( $limit ) {
		return CEAM_Faults::tag( 'CEAM-FILE-015', sprintf( /* translators: %d: most photos in one submission. */ __( 'That is too many photos for one submission: choose no more than %d at a time. Nothing was added.', 'cosplay-event-attendees-manager' ), $limit ) );
	}

	/**
	 * One $_FILES entry as a plain list of single-file
	 * arrays (0.58.0), in the order the browser sent
	 * them.
	 *
	 * A multiple file box arrives transposed (every
	 * field an array of its own), the old single box and
	 * any hand-made single upload arrive flat, and both
	 * shapes come back from here the same way. Only the
	 * five fields WordPress needs are carried over, so
	 * nothing else the request sent, a client path above
	 * all, travels any further. An empty slot (no name,
	 * and no transfer or the no-file code) is dropped,
	 * so it never counts towards a limit; a slot that is
	 * present but malformed, a nested array where a name
	 * belongs or a missing field, is kept and marked, so
	 * it counts towards the limit and is refused in the
	 * report rather than vanishing.
	 *
	 * @param string $file_key The $_FILES key to read.
	 * @return array List of single-file arrays.
	 */
	private static function normalised_uploads( $file_key ) {
		if ( empty( $_FILES[ $file_key ] ) || ! is_array( $_FILES[ $file_key ] ) ) {
			return array();
		}
		$sent = $_FILES[ $file_key ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- shape-checked field by field below, then media_handle_upload() validates each file.
		if ( ! isset( $sent['name'] ) ) {
			return array();
		}
		$slots = array();
		if ( is_array( $sent['name'] ) ) {
			foreach ( array_keys( $sent['name'] ) as $index ) {
				$slot = array();
				foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $field ) {
					$slot[ $field ] = isset( $sent[ $field ] ) && is_array( $sent[ $field ] ) && array_key_exists( $index, $sent[ $field ] ) ? $sent[ $field ][ $index ] : null;
				}
				$slots[] = $slot;
			}
		} else {
			$slot = array();
			foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $field ) {
				$slot[ $field ] = isset( $sent[ $field ] ) ? $sent[ $field ] : null;
			}
			$slots[] = $slot;
		}

		$files = array();
		foreach ( $slots as $slot ) {
			$name  = is_string( $slot['name'] ) ? $slot['name'] : null;
			$error = is_scalar( $slot['error'] ) ? (int) $slot['error'] : null;
			if ( '' === $name && ( null === $error || UPLOAD_ERR_NO_FILE === $error ) ) {
				continue;
			}
			$malformed = null === $name || '' === $name || ! is_string( $slot['tmp_name'] ) || null === $error;
			$files[]   = array(
				'name'               => null === $name ? '' : $name,
				'type'               => is_string( $slot['type'] ) ? $slot['type'] : '',
				'tmp_name'           => is_string( $slot['tmp_name'] ) ? $slot['tmp_name'] : '',
				'error'              => null === $error ? UPLOAD_ERR_NO_FILE : $error,
				'size'               => is_scalar( $slot['size'] ) ? (int) $slot['size'] : 0,
				'ceam_malformed'     => $malformed,
			);
		}
		return $files;
	}

	/**
	 * Add one gallery row unless the event already holds
	 * that attachment (0.58.0).
	 *
	 * The table has no unique key on the pair and this
	 * release changes no schema, so the check and the
	 * insert run in one short transaction with the event
	 * row locked: two submissions for the same event at
	 * the same moment take turns here, and the second
	 * sees the first one's row. One photo at a time, so
	 * a batch keeps the photos that worked whatever
	 * happens to the rest. Rows a gallery already held
	 * twice before this release are left exactly as they
	 * are; this only stops a new second row.
	 *
	 * @param int    $event_id      Event ID.
	 * @param int    $attachment_id Attachment ID.
	 * @param int    $user_id       Who the photo is credited to.
	 * @param string $status        'approved' or 'pending'.
	 * @param string $created_at    The batch's one timestamp.
	 * @return string 'added', 'duplicate' or 'failed'.
	 */
	private static function insert_gallery_photo( $event_id, $attachment_id, $user_id, $status, $created_at ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return 'failed';
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d FOR UPDATE", $event_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return 'failed';
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['event_gallery']} WHERE event_id = %d AND attachment_id = %d LIMIT 1", $event_id, $attachment_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return 'duplicate';
		}
		$result = $wpdb->insert(
			$tables['event_gallery'],
			array(
				'event_id'      => $event_id,
				'attachment_id' => $attachment_id,
				'submitted_by'  => $user_id,
				'status'        => $status,
				'created_at'    => $created_at,
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);
		if ( false === $result || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return 'failed';
		}
		return 'added';
	}

	/**
	 * A fresh batch tally (0.58.0): photos added, photos
	 * skipped as duplicates, and refusals counted by
	 * reason. Counts only, never a file name or a path,
	 * so a report can be shown and quoted as it stands.
	 *
	 * @return array
	 */
	private static function empty_batch_result() {
		return array(
			'added'    => 0,
			'skipped'  => 0,
			'refusals' => array(),
		);
	}

	/**
	 * Upload and add a checked batch of new photos
	 * (0.58.0), in order, keeping what works.
	 *
	 * The caller has already settled the count, so this
	 * never sees an over-limit batch. media_handle_upload()
	 * reads one $_FILES key, so each file is staged under
	 * that key on its own and the entry the request sent
	 * is put back afterwards, whatever happened. Every
	 * file passes handle_gallery_upload() unchanged, the
	 * 8 MB and JPG, PNG or WebP rules included. A new
	 * attachment whose gallery row cannot be written, or
	 * which turns out to be in the gallery already, is
	 * deleted again: a refused photo leaves nothing
	 * behind, exactly as a refused single upload did.
	 * One timestamp for the whole batch, so the rows
	 * read back in the order they were chosen.
	 *
	 * @param string $file_key The $_FILES key to stage under.
	 * @param array  $files    Normalised single-file arrays.
	 * @param int    $event_id Event ID.
	 * @param int    $user_id  Who the photos are credited to.
	 * @param string $status   'approved' or 'pending'.
	 * @return array Batch tally.
	 */
	private static function add_uploaded_photos( $file_key, $files, $event_id, $user_id, $status ) {
		$result     = self::empty_batch_result();
		$created_at = current_time( 'mysql' );
		$sent       = isset( $_FILES[ $file_key ] ) ? $_FILES[ $file_key ] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- put back untouched below; each staged file is validated by media_handle_upload().
		try {
			foreach ( $files as $file ) {
				if ( ! empty( $file['ceam_malformed'] ) ) {
					$result['refusals']['upload_failed'] = isset( $result['refusals']['upload_failed'] ) ? $result['refusals']['upload_failed'] + 1 : 1;
					continue;
				}
				unset( $file['ceam_malformed'] );
				$_FILES[ $file_key ] = $file;
				$attachment_id       = self::handle_gallery_upload( $file_key );
				if ( is_wp_error( $attachment_id ) ) {
					$reason = 'upload_failed';
					if ( 'ceam_gallery_too_large' === $attachment_id->get_error_code() ) {
						$reason = 'too_large';
					} elseif ( 'ceam_gallery_not_image' === $attachment_id->get_error_code() ) {
						$reason = 'wrong_type';
					}
					$result['refusals'][ $reason ] = isset( $result['refusals'][ $reason ] ) ? $result['refusals'][ $reason ] + 1 : 1;
					continue;
				}
				$written = self::insert_gallery_photo( $event_id, (int) $attachment_id, $user_id, $status, $created_at );
				if ( 'added' === $written ) {
					$result['added']++;
					continue;
				}
				wp_delete_attachment( (int) $attachment_id, true );
				if ( 'duplicate' === $written ) {
					$result['skipped']++;
				} else {
					$result['refusals']['save_failed'] = isset( $result['refusals']['save_failed'] ) ? $result['refusals']['save_failed'] + 1 : 1;
				}
			}
		} finally {
			if ( null === $sent ) {
				unset( $_FILES[ $file_key ] );
			} else {
				$_FILES[ $file_key ] = $sent;
			}
		}
		return $result;
	}

	/**
	 * How a batch result should read at a glance
	 * (0.58.0): a success only when everything chosen
	 * was added, a warning when some of it was, and an
	 * error when none of it was.
	 *
	 * @param array $result Batch tally.
	 * @return string 'success', 'warning' or 'error'.
	 */
	private static function batch_result_type( $result ) {
		if ( empty( $result['added'] ) ) {
			return 'error';
		}
		return empty( $result['skipped'] ) && empty( $result['refusals'] ) ? 'success' : 'warning';
	}

	/**
	 * The batch report (0.58.0): how many were added,
	 * skipped and refused, what happens to the added
	 * ones, and the reasons counted, each carrying the
	 * fault code its single-photo message always had.
	 * A batch that simply worked carries no code at all,
	 * as a pure success never does. Counts and reasons
	 * only: no file name and no path is ever in it.
	 *
	 * @param array $result Batch tally.
	 * @param bool  $admin  Administrator batch, approved at
	 *                      once, rather than a member's.
	 * @return string Plain text.
	 */
	private static function batch_result_message( $result, $admin ) {
		$added   = (int) $result['added'];
		$skipped = (int) $result['skipped'];
		$refused = array_sum( $result['refusals'] );
		if ( $admin ) {
			/* translators: 1: photos added, 2: photos skipped, 3: photos refused. */
			$message = sprintf( __( '%1$d photo(s) added. %2$d skipped. %3$d refused.', 'cosplay-event-attendees-manager' ), $added, $skipped, $refused );
			if ( $added ) {
				$message .= ' ' . __( 'Added photos are approved straight away and credited to you.', 'cosplay-event-attendees-manager' );
			}
		} else {
			/* translators: 1: photos sent, 2: photos skipped, 3: photos refused. */
			$message = sprintf( __( '%1$d photo(s) sent to the administrators. %2$d skipped. %3$d refused.', 'cosplay-event-attendees-manager' ), $added, $skipped, $refused );
			if ( $added ) {
				$message .= ' ' . __( 'Thank you. Once approved, the added photos will appear in this event\'s gallery, credited to you.', 'cosplay-event-attendees-manager' );
			}
		}

		$reasons = array();
		if ( $skipped ) {
			$reasons[] = CEAM_Faults::tag( 'CEAM-FILE-016', sprintf( /* translators: %d: photos skipped. */ __( '%d already in this gallery or repeated in the selection', 'cosplay-event-attendees-manager' ), $skipped ) );
		}
		$labels = array(
			'too_large'     => array( 'CEAM-FILE-011', /* translators: %d: photos refused. */ __( '%d over 8 MB (please resize first: longest side 1920 px or less, JPG, roughly 300-600 KB)', 'cosplay-event-attendees-manager' ) ),
			'wrong_type'    => array( 'CEAM-FILE-012', /* translators: %d: photos refused. */ __( '%d not a JPG, PNG or WebP image', 'cosplay-event-attendees-manager' ) ),
			'not_image'     => array( 'CEAM-FILE-012', /* translators: %d: photos refused. */ __( '%d not an image', 'cosplay-event-attendees-manager' ) ),
			'invalid'       => array( 'CEAM-FILE-014', /* translators: %d: photos refused. */ __( '%d not a valid Media Library photo', 'cosplay-event-attendees-manager' ) ),
			'upload_failed' => array( 'CEAM-FILE-010', /* translators: %d: photos refused. */ __( '%d could not be uploaded', 'cosplay-event-attendees-manager' ) ),
			'save_failed'   => array( $admin ? 'CEAM-FILE-014' : 'CEAM-FILE-013', /* translators: %d: photos refused. */ __( '%d could not be saved', 'cosplay-event-attendees-manager' ) ),
		);
		foreach ( $labels as $reason => $label ) {
			if ( ! empty( $result['refusals'][ $reason ] ) ) {
				$reasons[] = CEAM_Faults::tag( $label[0], sprintf( $label[1], (int) $result['refusals'][ $reason ] ) );
			}
		}
		if ( $reasons ) {
			$message .= ' ' . sprintf( /* translators: %s: counted reasons, separated by semicolons. */ __( 'Reasons: %s.', 'cosplay-event-attendees-manager' ), implode( '; ', $reasons ) );
		}
		return $message;
	}

	// ---------------------------------------------------------------
	// Admin screen
	// ---------------------------------------------------------------

	/**
	 * Render the Event gallery screen: an event picker,
	 * then that event's two add forms and its photo
	 * list. The shape follows the Event files screen -
	 * one event at a time, chosen from a dropdown, with
	 * the Events list carrying a Gallery link per
	 * event, as it carries Files. An administrator adds
	 * photos either by choosing up to 100 already in
	 * the Media Library or by uploading up to 20 new
	 * ones (through the same guardrail the member form
	 * uses, file by file); their own additions are
	 * approved at once. A member's
	 * submissions sit in the list as Pending until they
	 * are approved here.
	 *
	 * A frozen archived event's gallery is read-only:
	 * the screen shows the archive's frozen message,
	 * the forms and the Approve/Delete actions are
	 * withheld, and the handlers refuse - the same rule
	 * the event's files live under.
	 *
	 * @return void
	 */
	public function render_page() {
		$this->access();

		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		$events   = $wpdb->get_results( "SELECT id, title FROM {$tables['events']} ORDER BY start_date DESC, id DESC" );
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : ( ! empty( $events ) ? (int) $events[0]->id : 0 );
		$event    = $event_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) ) : null;
		if ( $event ) {
			$event_id = (int) $event->id;
		} else {
			$event_id = 0;
		}
		$frozen = $event_id ? CEAM_Archive::event_is_frozen( $event_id ) : false;
		$photos = $event_id ? self::get_photos( $event_id ) : array();

		$message = isset( $_GET['ceam_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) : '';

		// 0.58.0: a batch report is counts and reasons, too
		// much for a message key in the address, so the
		// handler leaves it in a per-administrator transient
		// and the redirect only says one is waiting. It is
		// consumed here, and only for its own event, so it
		// shows exactly once and never over another gallery.
		$batch_notice = null;
		if ( 'gallery_batch' === $message ) {
			$stored = get_transient( 'ceam_event_gallery_admin_result_' . get_current_user_id() );
			if ( is_array( $stored ) && isset( $stored['event_id'], $stored['message'] ) && is_string( $stored['message'] ) && (int) $stored['event_id'] === $event_id ) {
				delete_transient( 'ceam_event_gallery_admin_result_' . get_current_user_id() );
				$batch_notice = $stored;
			}
		}

		wp_enqueue_style( 'ceam-admin' );
		wp_enqueue_media();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Event gallery', 'cosplay-event-attendees-manager' ); ?></h1>

			<?php if ( 'gallery_batch' === $message && $batch_notice ) : ?>
				<?php $batch_class = isset( $batch_notice['type'] ) && in_array( $batch_notice['type'], array( 'success', 'warning', 'error' ), true ) ? $batch_notice['type'] : 'warning'; ?>
				<div class="notice notice-<?php echo esc_attr( $batch_class ); ?> is-dismissible"><p><?php echo esc_html( $batch_notice['message'] ); ?></p></div>
			<?php elseif ( 'gallery_batch' === $message ) : ?>
				<div class="notice notice-warning is-dismissible"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The gallery result is no longer available. Check the photos in this gallery before adding them again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'photo_approved' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Photo approved. It now appears on the public events page.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'photo_deleted' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Photo removed from the gallery. The photo itself stays in the Media Library.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'photo_error' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The photo could not be added. Choose a photo and try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $events ) : ?>
				<p><?php esc_html_e( 'Create an event before adding photos to its gallery.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php else : ?>
				<form method="get">
					<input type="hidden" name="page" value="ceam-event-gallery">
					<label><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?>
						<select name="event_id" onchange="this.form.submit()">
							<?php foreach ( $events as $listed_event ) : ?>
								<option value="<?php echo absint( $listed_event->id ); ?>" <?php selected( $event_id, (int) $listed_event->id ); ?>><?php echo esc_html( $listed_event->title ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</form>

				<?php if ( $frozen ) : ?>
					<div class="notice notice-warning inline"><p><?php echo esc_html( CEAM_Archive::frozen_message() ); ?></p></div>
				<?php endif; ?>

				<?php if ( ! $frozen ) : ?>
					<h2><?php esc_html_e( 'Add photos', 'cosplay-event-attendees-manager' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="ceam_save_event_gallery_photo">
						<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
						<?php wp_nonce_field( 'ceam_save_event_gallery_photo_' . $event_id, 'ceam_gallery_nonce' ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Photos', 'cosplay-event-attendees-manager' ); ?></th>
								<td>
									<div class="ceam-event-gallery-picker">
										<span class="ceam-event-gallery-attachment-ids"></span>
										<button type="button" class="button ceam-event-gallery-select"><?php esc_html_e( 'Select photos', 'cosplay-event-attendees-manager' ); ?></button>
										<div class="ceam-event-gallery-preview" aria-live="polite"></div>
										<p class="description"><?php echo esc_html( sprintf( /* translators: %d: most photos in one submission. */ __( 'Choose up to %d photos from the Media Library. They are added in the order you choose them, credited to you and approved straight away. A photo already in this gallery is skipped.', 'cosplay-event-attendees-manager' ), self::MEDIA_BATCH_LIMIT ) ); ?></p>
									</div>
								</td>
							</tr>
						</table>
						<?php submit_button( __( 'Add photos', 'cosplay-event-attendees-manager' ) ); ?>
					</form>

					<h2><?php esc_html_e( 'Or upload new photos', 'cosplay-event-attendees-manager' ); ?></h2>
					<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="ceam_upload_event_gallery_photo">
						<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
						<?php wp_nonce_field( 'ceam_upload_event_gallery_photo_' . $event_id, 'ceam_gallery_upload_nonce' ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="ceam-gallery-upload"><?php esc_html_e( 'Photos', 'cosplay-event-attendees-manager' ); ?></label></th>
								<td>
									<input type="file" id="ceam-gallery-upload" name="ceam_gallery_upload[]" accept="image/jpeg,image/png,image/webp" multiple required data-ceam-gallery-limit="<?php echo absint( self::ADMIN_UPLOAD_LIMIT ); ?>" data-ceam-gallery-limit-message="<?php echo esc_attr( self::batch_limit_message( self::ADMIN_UPLOAD_LIMIT ) ); ?>">
									<p class="description"><?php echo esc_html( sprintf( /* translators: %d: most photos in one submission. */ __( 'Up to %d photos at a time, each checked on its own.', 'cosplay-event-attendees-manager' ), self::ADMIN_UPLOAD_LIMIT ) . ' ' . self::upload_guidance_text() ); ?></p>
								</td>
							</tr>
						</table>
						<?php submit_button( __( 'Upload photos', 'cosplay-event-attendees-manager' ) ); ?>
					</form>
				<?php endif; ?>

				<hr>
				<h2><?php esc_html_e( 'Photos in this gallery', 'cosplay-event-attendees-manager' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Photo', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Credit', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Added', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $photos ) ) : ?>
							<tr><td colspan="5"><?php esc_html_e( 'No photos have been added to this event\'s gallery yet.', 'cosplay-event-attendees-manager' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $photos as $photo ) : ?>
								<tr>
									<td>
										<?php echo wp_get_attachment_image( (int) $photo->attachment_id, 'thumbnail', false, array( 'alt' => '' ) ); ?>
										<br><small><?php echo esc_html( $this->attachment_label( (int) $photo->attachment_id ) ); ?></small>
									</td>
									<td><?php echo esc_html( sprintf( /* translators: %s: display name of the member who submitted the photo. */ __( 'Photo by %s', 'cosplay-event-attendees-manager' ), self::member_name( (int) $photo->submitted_by ) ) ); ?></td>
									<td><?php echo 'pending' === $photo->status ? esc_html__( 'Pending approval', 'cosplay-event-attendees-manager' ) : esc_html__( 'Approved', 'cosplay-event-attendees-manager' ); ?></td>
									<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $photo->created_at ) ) ); ?></td>
									<td>
										<?php if ( ! $frozen ) : ?>
											<?php if ( 'pending' === $photo->status ) : ?>
												<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_approve_event_gallery_photo&photo_id=' . absint( $photo->id ) . '&event_id=' . $event_id ), 'ceam_approve_event_gallery_photo_' . absint( $photo->id ) ) ); ?>"><?php esc_html_e( 'Approve', 'cosplay-event-attendees-manager' ); ?></a>
												|
											<?php endif; ?>
											<a class="ceam-confirm-link" data-ceam-confirm-label="<?php esc_attr_e( 'Confirm remove photo from the gallery?', 'cosplay-event-attendees-manager' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_delete_event_gallery_photo&photo_id=' . absint( $photo->id ) . '&event_id=' . $event_id ), 'ceam_delete_event_gallery_photo_' . absint( $photo->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<script>document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>
			<?php $this->media_script(); ?>
		</div>
		<?php
	}

	/**
	 * Add Media Library photos to an event's gallery
	 * (the picker form), up to 100 in selection order
	 * since 0.58.0. An administrator's own additions
	 * are approved at once and credited to them; a photo
	 * already in the gallery, or repeated in the
	 * selection, is skipped, and the usable rest are
	 * kept whatever is refused.
	 *
	 * @return void
	 */
	public function save_photo() {
		$this->access();

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_save_event_gallery_photo_' . $event_id, 'ceam_gallery_nonce' );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d", $event_id ) ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			wp_die( esc_html( CEAM_Archive::frozen_message() ) );
		}

		// 0.58.0: the picker sends one hidden field per
		// photo, in selection order. The old single field
		// is still read when no list was sent, so a form
		// left open over the update still works. The count
		// is the list as sent, repeats and rubbish included,
		// and it is settled before any row is written.
		$sent = null;
		if ( isset( $_POST['attachment_ids'] ) && is_array( $_POST['attachment_ids'] ) ) {
			$sent = array_values( (array) wp_unslash( $_POST['attachment_ids'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is shape-checked and passed through absint below.
		} elseif ( isset( $_POST['attachment_id'] ) && is_scalar( $_POST['attachment_id'] ) && absint( $_POST['attachment_id'] ) ) {
			$sent = array( absint( $_POST['attachment_id'] ) );
		}
		if ( empty( $sent ) ) {
			$this->redirect( $event_id, 'photo_error' );
		}
		if ( count( $sent ) > self::MEDIA_BATCH_LIMIT ) {
			$this->leave_admin_result( $event_id, 'error', self::batch_limit_message( self::MEDIA_BATCH_LIMIT ) );
			$this->redirect( $event_id, 'gallery_batch' );
		}

		$result     = self::empty_batch_result();
		$created_at = current_time( 'mysql' );
		$seen       = array();
		foreach ( $sent as $value ) {
			$attachment_id = is_scalar( $value ) ? absint( $value ) : 0;
			if ( ! $attachment_id ) {
				$result['refusals']['invalid'] = isset( $result['refusals']['invalid'] ) ? $result['refusals']['invalid'] + 1 : 1;
				continue;
			}
			if ( isset( $seen[ $attachment_id ] ) ) {
				$result['skipped']++;
				continue;
			}
			$seen[ $attachment_id ] = true;
			// The single-photo checks, unchanged and per photo:
			// a real attachment, and an image. The library is
			// not narrowed to the upload types here, as it
			// never was.
			if ( 'attachment' !== get_post_type( $attachment_id ) ) {
				$result['refusals']['invalid'] = isset( $result['refusals']['invalid'] ) ? $result['refusals']['invalid'] + 1 : 1;
				continue;
			}
			if ( ! wp_attachment_is_image( $attachment_id ) ) {
				$result['refusals']['not_image'] = isset( $result['refusals']['not_image'] ) ? $result['refusals']['not_image'] + 1 : 1;
				continue;
			}
			$written = self::insert_gallery_photo( $event_id, $attachment_id, get_current_user_id(), 'approved', $created_at );
			if ( 'added' === $written ) {
				$result['added']++;
			} elseif ( 'duplicate' === $written ) {
				$result['skipped']++;
			} else {
				$result['refusals']['save_failed'] = isset( $result['refusals']['save_failed'] ) ? $result['refusals']['save_failed'] + 1 : 1;
			}
		}
		$this->leave_admin_result( $event_id, self::batch_result_type( $result ), self::batch_result_message( $result, true ) );
		$this->redirect( $event_id, 'gallery_batch' );
	}

	/**
	 * Upload new photos to an event's gallery (the
	 * admin upload form), up to 20 since 0.58.0, each
	 * through the same guardrail the member form uses:
	 * over 8 MB or not a JPG, PNG or WebP is refused and
	 * counted, nothing of it is stored, and the usable
	 * rest are kept. An administrator's own uploads are
	 * approved at once and credited to them.
	 *
	 * @return void
	 */
	public function upload_photo() {
		$this->access();

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_upload_event_gallery_photo_' . $event_id, 'ceam_gallery_upload_nonce' );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d", $event_id ) ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			wp_die( esc_html( CEAM_Archive::frozen_message() ) );
		}

		$files = self::normalised_uploads( 'ceam_gallery_upload' );
		if ( empty( $files ) ) {
			$this->leave_admin_result( $event_id, 'error', CEAM_Faults::tag( 'CEAM-FILE-009', __( 'Choose a photo to upload first.', 'cosplay-event-attendees-manager' ) ) );
			$this->redirect( $event_id, 'gallery_batch' );
		}
		if ( count( $files ) > self::ADMIN_UPLOAD_LIMIT ) {
			$this->leave_admin_result( $event_id, 'error', self::batch_limit_message( self::ADMIN_UPLOAD_LIMIT ) );
			$this->redirect( $event_id, 'gallery_batch' );
		}
		$result = self::add_uploaded_photos( 'ceam_gallery_upload', $files, $event_id, get_current_user_id(), 'approved' );
		$this->leave_admin_result( $event_id, self::batch_result_type( $result ), self::batch_result_message( $result, true ) );
		$this->redirect( $event_id, 'gallery_batch' );
	}

	/**
	 * Approve one pending photo: it joins the public
	 * gallery strip on the public events list.
	 *
	 * @return void
	 */
	public function approve_photo() {
		$this->access();

		$photo_id = isset( $_GET['photo_id'] ) ? absint( $_GET['photo_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_approve_event_gallery_photo_' . $photo_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$photo  = $photo_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['event_gallery']} WHERE id = %d", $photo_id ) ) : null;
		if ( ! $photo ) {
			$this->redirect( isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0, 'photo_error' );
		}
		$event_id = (int) $photo->event_id;
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			wp_die( esc_html( CEAM_Archive::frozen_message() ) );
		}

		$result = $wpdb->update( $tables['event_gallery'], array( 'status' => 'approved' ), array( 'id' => $photo_id ), array( '%s' ), array( '%d' ) );
		$this->redirect( $event_id, false === $result ? 'photo_error' : 'photo_approved' );
	}

	/**
	 * Remove one photo from its event's gallery. The
	 * attachment itself stays in the Media Library - the
	 * plugin's standing convention for anything that
	 * points at an attachment.
	 *
	 * @return void
	 */
	public function delete_photo() {
		$this->access();

		$photo_id = isset( $_GET['photo_id'] ) ? absint( $_GET['photo_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_delete_event_gallery_photo_' . $photo_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$photo  = $photo_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['event_gallery']} WHERE id = %d", $photo_id ) ) : null;
		if ( ! $photo ) {
			$this->redirect( isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0, 'photo_error' );
		}
		$event_id = (int) $photo->event_id;
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			wp_die( esc_html( CEAM_Archive::frozen_message() ) );
		}

		$result = $wpdb->delete( $tables['event_gallery'], array( 'id' => $photo_id ), array( '%d' ) );
		$this->redirect( $event_id, false === $result ? 'photo_error' : 'photo_deleted' );
	}

	/**
	 * Leave a batch report for the administrator who
	 * sent it (0.58.0), to survive the redirect back to
	 * the gallery screen. Per administrator and named
	 * for its event, as the member result is; five
	 * minutes is long enough for a slow redirect and
	 * short enough that a stale report cannot greet a
	 * later visit, and the screen says plainly when one
	 * is no longer there.
	 *
	 * @param int    $event_id Event the batch was for.
	 * @param string $type     'success', 'warning' or 'error'.
	 * @param string $message  Plain-text report.
	 * @return void
	 */
	private function leave_admin_result( $event_id, $type, $message ) {
		set_transient( 'ceam_event_gallery_admin_result_' . get_current_user_id(), array( 'type' => $type, 'message' => $message, 'event_id' => $event_id ), 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * How an attachment reads in the admin list: its
	 * filename, which is what an admin recognises a
	 * photo by.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	private function attachment_label( $attachment_id ) {
		if ( ! $attachment_id ) {
			return '';
		}
		$path = get_attached_file( $attachment_id );
		if ( $path ) {
			return wp_basename( $path );
		}
		$title = get_the_title( $attachment_id );
		return $title ? $title : __( 'Unknown file', 'cosplay-event-attendees-manager' );
	}

	/**
	 * The media-library picker script for the photos
	 * field, and the upload box's own count check.
	 *
	 * 0.58.0: the frame takes a multiple selection. Over
	 * the limit it says so and sets nothing, leaving any
	 * earlier selection exactly as it was, because a
	 * quietly shortened selection would add photos the
	 * administrator never agreed to; the server refuses
	 * an over-limit list whole as well. Within it, one
	 * hidden field per photo is written in selection
	 * order, with the count and the file names beside
	 * the button, names set as text and never as markup.
	 * Choosing again replaces the selection, as the
	 * single picker replaced its photo.
	 *
	 * The file box checks its count when files are
	 * chosen for the same reason, and a plainer one: a
	 * host can drop files past its own upload count
	 * before CEAM ever sees the submission, so the
	 * browser is the last place the true count is known.
	 * Over the limit it says so and empties the box.
	 *
	 * @return void
	 */
	private function media_script() {
		$over = CEAM_Faults::tag( 'CEAM-FILE-015', sprintf( /* translators: %d: most photos in one submission. */ __( 'That is too many photos for one submission: choose no more than %d at a time. Your previous selection has not been changed.', 'cosplay-event-attendees-manager' ), self::MEDIA_BATCH_LIMIT ) );
		echo '<script>'
			. 'document.addEventListener("change",function(e){var input=e.target;if(!input.matches||!input.matches("input[type=file][data-ceam-gallery-limit]")){return;}if(input.files&&input.files.length>parseInt(input.getAttribute("data-ceam-gallery-limit"),10)){window.alert(input.getAttribute("data-ceam-gallery-limit-message")||"");input.value="";}});'
			. 'document.addEventListener("click",function(e){var btn=e.target.closest(".ceam-event-gallery-select");if(!btn){return;}e.preventDefault();if(typeof wp==="undefined"||!wp.media)return;var field=btn.closest(".ceam-event-gallery-picker");'
			. 'var frame=wp.media({title:' . wp_json_encode( __( 'Select gallery photos', 'cosplay-event-attendees-manager' ) ) . ',button:{text:' . wp_json_encode( __( 'Use these photos', 'cosplay-event-attendees-manager' ) ) . '},library:{type:"image"},multiple:true});'
			. 'frame.on("select",function(){var atts=frame.state().get("selection").toJSON();'
			. 'if(atts.length>' . self::MEDIA_BATCH_LIMIT . '){window.alert(' . wp_json_encode( $over ) . ');return;}'
			. 'var ids=field.querySelector(".ceam-event-gallery-attachment-ids");var preview=field.querySelector(".ceam-event-gallery-preview");ids.textContent="";preview.textContent="";'
			. 'var count=document.createElement("p");count.textContent=' . wp_json_encode( /* translators: %d: photos selected. */ __( '%d photo(s) selected.', 'cosplay-event-attendees-manager' ) ) . '.replace("%d",String(atts.length));preview.appendChild(count);'
			. 'var list=document.createElement("ul");atts.forEach(function(att){var hidden=document.createElement("input");hidden.type="hidden";hidden.name="attachment_ids[]";hidden.value=String(att.id);ids.appendChild(hidden);var item=document.createElement("li");item.textContent=att.filename||att.title||String(att.id);list.appendChild(item);});preview.appendChild(list);});'
			. 'frame.open();});</script>';
	}

	/**
	 * Redirect back to the Event gallery screen.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $message  Message key.
	 * @return void
	 */
	private function redirect( $event_id, $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'ceam-event-gallery',
					'event_id'     => $event_id,
					'ceam_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
