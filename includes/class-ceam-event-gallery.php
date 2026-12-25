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
 * 0.80.0: the Gallery. This event gallery stays the one
 * home for event photos, with the event's cover image
 * as its hero; there is no second gallery to keep in
 * step. Photos gain one manual order per event
 * (sort_order, schema 1.15.0, pending and approved
 * together, dragged or moved by position in admin),
 * an administrator adding photos chooses the credit,
 * no credit or any WordPress user, starting on
 * themselves, and [ceam_gallery] shows the archived
 * events that have approved photos: hero whole, the
 * first few photos, and the rest under See more. A
 * photo in public, here and on the event's own page,
 * opens in a larger view where the script is available
 * and is a plain link to the larger WordPress size
 * where it is not. Member submissions are unchanged in
 * kind: credited to the member, and pending until an
 * administrator approves them.
 *
 * 0.80.1: an administrator can put an existing photo's
 * credit right without removing and adding it again.
 * Every credit choice is No credit, Photographer
 * credited in image, then the WordPress users. The
 * generic choice is its own database flag (schema
 * 1.16.0), never a fake user, for a watermarked photo
 * or a photographer who is not a member. Existing
 * photos save together from one form, and a separate
 * confirmed Update all and save can apply one credit
 * to every pending and approved photo in that event.
 * Neither route touches a photo's order or status.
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

	/** Gallery photos shown before See more (0.80.0). */
	const PHOTOS_BEFORE_MORE_OPTION = 'ceam_gallery_photos_before_more';

	/** Gallery event order: newest or oldest first (0.80.0). */
	const ORDER_OPTION = 'ceam_gallery_order';

	/** Nonce action shared by the drag and position controls (0.80.0). */
	const REORDER_NONCE = 'ceam_reorder_event_gallery';

	/** Dropdown value for Photographer credited in image (0.80.1). */
	const CREDIT_IN_IMAGE_VALUE = 'image';

	/** The existing-photo credits form, named for its table controls (0.80.1). */
	const CREDITS_FORM_ID = 'ceam-event-gallery-credits-form';

	/**
	 * WordPress users for this screen's credit choices,
	 * read once however many photo rows are listed.
	 *
	 * @var array|null
	 */
	private $credit_users = null;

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
		add_action( 'wp_ajax_ceam_reorder_event_gallery', array( $this, 'reorder_ajax' ) );
		add_action( 'admin_post_ceam_move_event_gallery_photo', array( $this, 'move_photo' ) );
		add_action( 'admin_post_ceam_save_event_gallery_credits', array( $this, 'save_credits' ) );
		add_action( 'admin_post_ceam_update_all_event_gallery_credits', array( $this, 'update_all_credits' ) );
		add_action( 'init', array( $this, 'handle_member_submission' ) );
		add_shortcode( 'ceam_gallery', array( __CLASS__, 'render_gallery_shortcode' ) );
	}

	/**
	 * Register the Event gallery submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page(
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
	// Settings (0.80.0)
	// ---------------------------------------------------------------

	/**
	 * How many gallery photos show before See more.
	 *
	 * 4 by default, the hero not counted, clamped to
	 * 1-24: enough for a generous first look, never so
	 * many that See more stops meaning anything on a
	 * long archive page. A blank, negative or otherwise
	 * unusable stored value reads as the default, as the
	 * birthday window does.
	 *
	 * @return int 1-24.
	 */
	public static function photos_before_more() {
		$count = get_option( self::PHOTOS_BEFORE_MORE_OPTION, 4 );
		if ( ! is_numeric( $count ) || (int) $count < 1 ) {
			return 4;
		}
		return min( 24, (int) $count );
	}

	/**
	 * Sanitise the photos before See more setting.
	 *
	 * The same rule photos_before_more() reads by, so a
	 * typed negative or blank value stores the default
	 * rather than absint() turning -5 into 5 photos.
	 *
	 * @param mixed $value Submitted value.
	 * @return int 1-24.
	 */
	public static function sanitize_photos_before_more( $value ) {
		if ( ! is_numeric( $value ) || (int) $value < 1 ) {
			return 4;
		}
		return min( 24, (int) $value );
	}

	/**
	 * The Gallery's event order.
	 *
	 * Newest first by default, so the latest event leads
	 * the page; oldest first tells the story from the
	 * beginning instead. An archived event with no start
	 * date sits after the dated events either way, rather
	 * than being guessed into a year.
	 *
	 * @return string 'newest' or 'oldest'.
	 */
	public static function gallery_order() {
		return 'oldest' === get_option( self::ORDER_OPTION, 'newest' ) ? 'oldest' : 'newest';
	}

	/**
	 * Sanitise the Gallery order setting.
	 *
	 * @param mixed $value Submitted value.
	 * @return string 'newest' or 'oldest'.
	 */
	public static function sanitize_gallery_order( $value ) {
		return 'oldest' === $value ? 'oldest' : 'newest';
	}

	// ---------------------------------------------------------------
	// Records
	// ---------------------------------------------------------------

	/**
	 * One event's gallery photos in their manual order
	 * (0.80.0; the 1.15.0 upgrade numbered them in the
	 * created_at, id order they always showed in). With
	 * no status,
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
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_gallery']} WHERE event_id = %d AND status = %s ORDER BY " . self::photo_order_sql(), $event_id, $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the order clause is a fixed string from photo_order_sql(), with no user data in it.
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_gallery']} WHERE event_id = %d ORDER BY " . self::photo_order_sql(), $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the order clause is a fixed string from photo_order_sql(), with no user data in it.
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

	/**
	 * The one gallery order clause (0.80.0).
	 *
	 * The manual number first, with created_at and id
	 * settling any repeat the same way every time. A row
	 * with no usable number (0 or less, which the 1.15.0
	 * backfill and every write since leave behind only if
	 * something outside the plugin wrote the row) sorts
	 * after the numbered photos, never in front of a
	 * manual order. A fixed string with no user data in
	 * it, shared by every read so the admin list, the
	 * event page, the Gallery and the reorder checks can
	 * never disagree about the current order.
	 *
	 * @return string SQL order clause, without ORDER BY.
	 */
	private static function photo_order_sql() {
		return '( sort_order <= 0 ) ASC, sort_order ASC, created_at ASC, id ASC';
	}

	/**
	 * One gallery credit in the shape every gallery
	 * route shares (0.80.1).
	 *
	 * A generic credit always clears the user ID, so
	 * Photographer credited in image can never also be a
	 * person, and no credit and a chosen user both carry
	 * the flag at 0. That is the database rule as well:
	 * submitted_by and credit_in_image, with no sentinel
	 * or fake WordPress user anywhere in it.
	 *
	 * @param int $user_id         Credited user ID, 0 for none.
	 * @param int $credit_in_image 1 for the generic credit.
	 * @return array User ID and generic credit flag.
	 */
	private static function make_credit( $user_id = 0, $credit_in_image = 0 ) {
		if ( $credit_in_image ) {
			return array(
				'user_id'         => 0,
				'credit_in_image' => 1,
			);
		}
		return array(
			'user_id'         => max( 0, (int) $user_id ),
			'credit_in_image' => 0,
		);
	}

	/**
	 * A credit array, or an older plain user ID, in the
	 * shared shape (0.80.1).
	 *
	 * @param array|int $credit Credit array or user ID.
	 * @return array User ID and generic credit flag.
	 */
	private static function normalise_credit( $credit ) {
		if ( is_array( $credit ) ) {
			return self::make_credit(
				isset( $credit['user_id'] ) ? (int) $credit['user_id'] : 0,
				! empty( $credit['credit_in_image'] ) ? 1 : 0
			);
		}
		return self::make_credit( (int) $credit );
	}

	/**
	 * The credit stored on one gallery row (0.80.1).
	 *
	 * A row read before the flag existed has no such
	 * property and reads as flag 0, which is also the
	 * 1.16.0 migration default. The generic flag wins
	 * over any user ID a row outside the plugin might
	 * have been left with, so public words can never
	 * claim both credits at once.
	 *
	 * @param object $photo Gallery row.
	 * @return array User ID and generic credit flag.
	 */
	private static function credit_from_row( $photo ) {
		return self::make_credit(
			isset( $photo->submitted_by ) ? (int) $photo->submitted_by : 0,
			! empty( $photo->credit_in_image ) ? 1 : 0
		);
	}

	/**
	 * One credit as its dropdown value (0.80.1): 0 for
	 * no credit, image for the generic credit, or the
	 * credited user's ID.
	 *
	 * @param array|int $credit Credit array or user ID.
	 * @return string Dropdown value.
	 */
	private static function credit_value( $credit ) {
		$credit = self::normalise_credit( $credit );
		return $credit['credit_in_image'] ? self::CREDIT_IN_IMAGE_VALUE : (string) $credit['user_id'];
	}

	/**
	 * A photo's credit in public, or '' where there is
	 * none to show.
	 *
	 * 0.80.0: submitted_by 0 is no credit, chosen by an
	 * administrator or simply never recorded, and an
	 * account that no longer exists has no name a visitor
	 * should be shown either. Both render no credit line
	 * at all: member_name() and its Unknown and User #id
	 * fallbacks are for the admin list, and never reach a
	 * public or member page through here.
	 *
	 * 0.80.1: the generic flag reads exactly
	 * Photographer credited in image. It is a complete
	 * credit in its own right, so Photo by is never put
	 * in front of it. A chosen user still reads Photo by
	 * and their name.
	 *
	 * @param array|int $credit Credit array, or a plain
	 *                          user ID from an older caller.
	 * @return string Plain text, or ''.
	 */
	public static function public_credit_text( $credit ) {
		$credit = self::normalise_credit( $credit );
		if ( $credit['credit_in_image'] ) {
			return __( 'Photographer credited in image', 'cosplay-event-attendees-manager' );
		}
		$user_id = $credit['user_id'];
		if ( ! $user_id ) {
			return '';
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}
		$name = $user->display_name ? $user->display_name : $user->user_login;
		if ( '' === trim( (string) $name ) ) {
			return '';
		}
		/* translators: %s: display name of the person the photo is credited to. */
		return sprintf( __( 'Photo by %s', 'cosplay-event-attendees-manager' ), $name );
	}

	/**
	 * A photo's credit in the admin list.
	 *
	 * No credit is said plainly, because since 0.80.0 it
	 * is a choice an administrator can make and should be
	 * able to see they made. 0.80.1 says the generic
	 * credit in the same exact public words. A deleted
	 * account keeps the User #id fallback here, where it
	 * is a record rather than a caption.
	 *
	 * @param array|int $credit Credit array or user ID.
	 * @return string Plain text.
	 */
	private static function admin_credit_text( $credit ) {
		$credit = self::normalise_credit( $credit );
		if ( $credit['credit_in_image'] ) {
			return __( 'Photographer credited in image', 'cosplay-event-attendees-manager' );
		}
		if ( ! $credit['user_id'] ) {
			return __( 'No credit', 'cosplay-event-attendees-manager' );
		}
		/* translators: %s: display name of the person the photo is credited to. */
		return sprintf( __( 'Photo by %s', 'cosplay-event-attendees-manager' ), self::member_name( $credit['user_id'] ) );
	}

	/**
	 * One event gallery for Overview Needs doing (0.85.0).
	 *
	 * The event, its frozen state, pending, approved and
	 * total counts, the oldest pending time and up to ten
	 * pending photos in the one manual order, each with its
	 * position across every row in that gallery, filename,
	 * credit in words, the credit value a form carries back
	 * and a larger size where the attachment is still a
	 * usable image. Credit is labelled credit by the caller,
	 * never proven submitter, because there is no separate
	 * submitter column. A frozen archived event still counts
	 * and still shows here; the caller shows no buttons for
	 * it. Positions are places in the actual order, not the
	 * stored numbers, so a gap left outside the plugin can
	 * never print a position nobody can see.
	 *
	 * @param int $event_id Event ID.
	 * @param int $limit    Most pending photos to return.
	 * @return array|null Context, or null where the event is gone.
	 */
	public static function needs_doing_context( $event_id, $limit = 10 ) {
		$event_id = (int) $event_id;
		if ( ! $event_id ) {
			return null;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$event  = $wpdb->get_row( $wpdb->prepare( "SELECT id, title, status, start_date, end_date, planned_month FROM {$tables['events']} WHERE id = %d", $event_id ) );
		if ( ! $event ) {
			return null;
		}
		$photos   = (array) self::get_photos( $event_id );
		$pending  = array();
		$approved = 0;
		$oldest   = '';
		foreach ( $photos as $index => $photo ) {
			if ( 'approved' === $photo->status ) {
				++$approved;
			}
			if ( 'pending' !== $photo->status ) {
				continue;
			}
			if ( '' === $oldest || (string) $photo->created_at < $oldest ) {
				$oldest = (string) $photo->created_at;
			}
			$pending[] = array( $index + 1, $photo );
		}
		$shown = array();
		foreach ( array_slice( $pending, 0, max( 1, (int) $limit ) ) as $place ) {
			$photo  = $place[1];
			$urls   = self::gallery_image_urls( (int) $photo->attachment_id );
			$path   = $photo->attachment_id ? get_attached_file( (int) $photo->attachment_id ) : false;
			$title  = $photo->attachment_id ? get_the_title( (int) $photo->attachment_id ) : '';
			$shown[] = array(
				'photo'       => $photo,
				'position'    => (int) $place[0],
				'credit_text' => self::admin_credit_text( self::credit_from_row( $photo ) ),
				'credit'      => self::credit_value( self::credit_from_row( $photo ) ),
				'filename'    => $path ? wp_basename( $path ) : ( $title ? $title : __( 'Unknown file', 'cosplay-event-attendees-manager' ) ),
				'usable'      => null !== $urls,
				'large_url'   => $urls ? $urls['href'] : '',
			);
		}
		return array(
			'event'          => $event,
			'frozen'         => CEAM_Archive::event_is_frozen( $event_id ),
			'pending_count'  => count( $pending ),
			'approved_count' => $approved,
			'total_count'    => count( $photos ),
			'oldest_pending' => $oldest,
			'photos'         => $shown,
		);
	}

	/**
	 * Approve or remove one pending photo from Overview
	 * (0.85.0), and nothing else.
	 *
	 * One transaction, the event locked first as an insert,
	 * delete, credit save or reorder locks it, then the
	 * photo. A frozen event is refused, and the photo must
	 * still be in that event, still pending and still carry
	 * the attachment and credit the form was loaded with, so
	 * Overview can never publish a credit nobody saw or
	 * delete a photo approved since the page loaded. Approve
	 * also needs the attachment to still be a usable image
	 * and writes only the status, in one conditional update
	 * that must change exactly one row; there is no
	 * unapprove, here or on the full screen. Remove deletes
	 * the pending gallery row only, renumbers what remains in
	 * the order it already showed and leaves the Media
	 * Library file where it is, so a missing attachment can
	 * still be removed. No mail is sent either way. Credits,
	 * Update all, reorder and adding photos stay on the full
	 * screen. The caller has checked the administrator, the
	 * nonce and the quick action setting.
	 *
	 * @param int    $photo_id      Gallery row ID.
	 * @param string $action        approve or remove.
	 * @param int    $event_id      Event from the form, or 0.
	 * @param int    $attachment_id Attachment from the form.
	 * @param string $credit        Credit value from the form.
	 * @return array Notice key and the event ID to return to.
	 */
	public static function needs_doing_photo_decision( $photo_id, $action, $event_id, $attachment_id, $credit ) {
		$photo_id = (int) $photo_id;
		$event_id = (int) $event_id;
		if ( ! $photo_id || ! in_array( $action, array( 'approve', 'remove' ), true ) ) {
			return array( 'notice' => 'invalid', 'event_id' => $event_id );
		}
		if ( ! (int) $attachment_id || ! is_string( $credit ) || 1 !== preg_match( '/^(image|[0-9]+)$/', $credit ) ) {
			return array( 'notice' => 'stale', 'event_id' => $event_id );
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$found  = $wpdb->get_row( $wpdb->prepare( "SELECT id, event_id FROM {$tables['event_gallery']} WHERE id = %d", $photo_id ) );
		if ( ! $found ) {
			return array( 'notice' => 'stale', 'event_id' => $event_id );
		}
		if ( $event_id && $event_id !== (int) $found->event_id ) {
			return array( 'notice' => 'stale', 'event_id' => (int) $found->event_id );
		}
		$event_id = (int) $found->event_id;
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return array( 'notice' => 'error', 'event_id' => $event_id );
		}
		$refuse = function( $notice ) use ( $wpdb, $event_id ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return array( 'notice' => $notice, 'event_id' => $event_id );
		};
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d FOR UPDATE", $event_id ) ) ) {
			return $refuse( 'stale' );
		}
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			return $refuse( 'frozen' );
		}
		$photo = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['event_gallery']} WHERE id = %d FOR UPDATE", $photo_id ) );
		if ( ! $photo || (int) $photo->event_id !== $event_id || 'pending' !== $photo->status || (int) $photo->attachment_id !== (int) $attachment_id || self::credit_value( self::credit_from_row( $photo ) ) !== $credit ) {
			return $refuse( 'stale' );
		}
		$where = array(
			'id'              => $photo_id,
			'event_id'        => $event_id,
			'status'          => 'pending',
			'attachment_id'   => (int) $photo->attachment_id,
			'submitted_by'    => (int) $photo->submitted_by,
			'credit_in_image' => (int) $photo->credit_in_image,
		);
		$formats = array( '%d', '%d', '%s', '%d', '%d', '%d' );
		if ( 'approve' === $action ) {
			if ( null === self::gallery_image_urls( (int) $photo->attachment_id ) ) {
				return $refuse( 'invalid' );
			}
			$updated = $wpdb->update( $tables['event_gallery'], array( 'status' => 'approved' ), $where, array( '%s' ), $formats );
			if ( false === $updated ) {
				return $refuse( 'error' );
			}
			if ( 1 !== $updated ) {
				return $refuse( 'stale' );
			}
		} else {
			$current   = self::ordered_gallery_photo_ids( $event_id, true );
			$deleted   = $wpdb->delete( $tables['event_gallery'], $where, $formats );
			$remaining = array_values( array_diff( $current, array( $photo_id ) ) );
			if ( false === $deleted ) {
				return $refuse( 'error' );
			}
			if ( 1 !== $deleted ) {
				return $refuse( 'stale' );
			}
			if ( ! self::renumber_gallery_photos( $event_id, $remaining ) ) {
				return $refuse( 'error' );
			}
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- transaction control.
			return $refuse( 'error' );
		}
		return array( 'notice' => 'done', 'event_id' => $event_id );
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
	 * Load the Gallery style and larger-view script
	 * (0.80.0), only where a gallery actually renders.
	 *
	 * The shared public style goes first, because the
	 * event titles are ceam-title headings and the event
	 * page strip keeps its existing classes. Each gallery
	 * asset is enqueued only where its file is there, and
	 * versioned by modification time as the plugin's other
	 * assets are, so a rebuilt file is never served from a
	 * browser cache. With no script the photos stay plain
	 * links to the larger WordPress size, so nothing here
	 * depends on the script arriving.
	 *
	 * @return void
	 */
	private static function enqueue_gallery_assets() {
		wp_enqueue_style( 'ceam-public' );
		$css = CEAM_PATH . 'assets/css/ceam-gallery.css';
		if ( file_exists( $css ) ) {
			$mtime = @filemtime( $css ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable asset falls back to the plugin version.
			wp_enqueue_style( 'ceam-gallery', CEAM_URL . 'assets/css/ceam-gallery.css', array( 'ceam-public', 'ceam-buttons' ), false !== $mtime ? (string) $mtime : CEAM_VERSION );
		}
		$js = CEAM_PATH . 'assets/js/ceam-gallery-lightbox.js';
		if ( file_exists( $js ) ) {
			$mtime = @filemtime( $js ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable asset falls back to the plugin version.
			wp_enqueue_script( 'ceam-gallery-lightbox', CEAM_URL . 'assets/js/ceam-gallery-lightbox.js', array(), false !== $mtime ? (string) $mtime : CEAM_VERSION, true );
		}
	}

	/**
	 * Attachment words as one plain line (0.80.0): tags
	 * out, runs of whitespace closed up, nothing else
	 * rewritten. Escaping stays with the caller, which
	 * knows whether the words are going into an attribute
	 * or onto the page.
	 *
	 * @param mixed $text Stored alt text or caption.
	 * @return string Plain text.
	 */
	private static function plain_attachment_text( $text ) {
		return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
	}

	/**
	 * A photo's alt text from the Media Library (0.80.0),
	 * or '' where nobody has written one. Nothing is
	 * invented from a file name: an empty alt with a named
	 * link around it reads better than a camera's idea of
	 * a name.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string Plain text.
	 */
	private static function attachment_alt_text( $attachment_id ) {
		return self::plain_attachment_text( get_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * The words under a photo in the larger view (0.80.0).
	 *
	 * The Media Library caption where there is one, the
	 * alt text standing in where there is not, never both
	 * saying the same thing twice, and the public credit
	 * after them where the photo has one. A photo with no
	 * words and no credit gets '', and the larger view
	 * shows the photo alone.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param array $credit Shared gallery credit.
	 * @return string Plain text.
	 */
	private static function lightbox_caption_text( $attachment_id, $credit ) {
		$caption = self::plain_attachment_text( wp_get_attachment_caption( (int) $attachment_id ) );
		$words   = '' !== $caption ? $caption : self::attachment_alt_text( $attachment_id );
		$parts   = array_filter( array( $words, self::public_credit_text( $credit ) ) );
		return implode( ' · ', $parts );
	}

	/**
	 * The addresses a gallery photo can open (0.80.0), or
	 * null where there is no photo to show.
	 *
	 * A row whose attachment has been deleted from the
	 * Media Library, or was never an image, renders
	 * nothing anywhere rather than an empty frame, and an
	 * event left with no showable approved photo leaves
	 * the Gallery with it. The plain link is the larger
	 * WordPress size, as the event page always linked; the
	 * full address is carried for the larger view alone,
	 * so the page itself still only ever displays resized
	 * sizes.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|null href and full addresses.
	 */
	private static function gallery_image_urls( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return null;
		}
		$full  = wp_get_attachment_image_url( $attachment_id, 'full' );
		$large = wp_get_attachment_image_url( $attachment_id, 'large' );
		if ( ! $full && ! $large ) {
			return null;
		}
		return array(
			'href' => $large ? $large : $full,
			'full' => $full ? $full : $large,
		);
	}

	/**
	 * One photo as a larger-view link (0.80.0), the one
	 * markup contract the script reads.
	 *
	 * The group is the event, so the larger view steps
	 * through that event's photos and no other event's,
	 * on the Gallery and on the event's own page alike.
	 * Without the script this is still a plain link to
	 * the larger WordPress size. The link is named for a
	 * screen reader from the caption or alt text where
	 * there is one, and from the event where there is
	 * not, because a page of links all called the same
	 * thing helps nobody.
	 *
	 * @param int    $event_id       Event ID.
	 * @param int    $attachment_id  Attachment ID.
	 * @param array  $credit         Shared gallery credit.
	 * @param string $image_html     The image inside the link.
	 * @param array  $urls           Addresses from gallery_image_urls().
	 * @param string $event_title    Event title, where the caller has it.
	 * @return string HTML.
	 */
	private static function lightbox_link( $event_id, $attachment_id, $credit, $image_html, $urls, $event_title = '' ) {
		$caption = self::plain_attachment_text( wp_get_attachment_caption( (int) $attachment_id ) );
		$words   = '' !== $caption ? $caption : self::attachment_alt_text( $attachment_id );
		if ( '' !== $words ) {
			/* translators: %s: the photo's caption or alt text. */
			$label = sprintf( __( 'View larger photo: %s', 'cosplay-event-attendees-manager' ), $words );
		} elseif ( '' !== trim( (string) $event_title ) ) {
			/* translators: %s: the event's title. */
			$label = sprintf( __( 'View larger photo from %s', 'cosplay-event-attendees-manager' ), $event_title );
		} else {
			$label = __( 'View larger photo', 'cosplay-event-attendees-manager' );
		}
		return '<a class="ceam-gallery-lightbox" href="' . esc_url( $urls['href'] ) . '"'
			. ' data-ceam-gallery-group="event-' . absint( $event_id ) . '"'
			. ' data-ceam-gallery-caption="' . esc_attr( self::lightbox_caption_text( $attachment_id, $credit ) ) . '"'
			. ' data-ceam-gallery-full="' . esc_url( $urls['full'] ) . '"'
			. ' aria-label="' . esc_attr( $label ) . '">' . $image_html . '</a>';
	}

	/**
	 * One approved gallery photo as a figure (0.80.0),
	 * shared by the Gallery and the event's own page so
	 * the link, the alt text and the credit rule are
	 * written once; only the size and the classes differ.
	 * No credit, or an account that no longer exists,
	 * renders no caption line at all.
	 *
	 * @param int    $event_id     Event ID.
	 * @param object $photo        Approved gallery row.
	 * @param string $size         WordPress image size.
	 * @param string $item_class   Figure class.
	 * @param string $credit_class Caption class.
	 * @param string $event_title  Event title, where the caller has it.
	 * @return string HTML, or '' where the photo cannot show.
	 */
	private static function photo_figure_html( $event_id, $photo, $size, $item_class, $credit_class, $event_title = '' ) {
		$attachment_id = (int) $photo->attachment_id;
		$urls          = self::gallery_image_urls( $attachment_id );
		if ( ! $urls ) {
			return '';
		}
		$image = wp_get_attachment_image(
			$attachment_id,
			$size,
			false,
			array(
				'alt'     => self::attachment_alt_text( $attachment_id ),
				'loading' => 'lazy',
			)
		);
		if ( ! $image ) {
			return '';
		}
		$stored_credit = self::credit_from_row( $photo );
		$html          = '<figure class="' . esc_attr( $item_class ) . '">';
		$html         .= self::lightbox_link( $event_id, $attachment_id, $stored_credit, $image, $urls, $event_title );
		$credit        = self::public_credit_text( $stored_credit );
		if ( '' !== $credit ) {
			$html .= '<figcaption class="' . esc_attr( $credit_class ) . '">' . esc_html( $credit ) . '</figcaption>';
		}
		$html .= '</figure>';
		return $html;
	}

	/**
	 * The public gallery strip for one event (0.46.0):
	 * its APPROVED photos as thumbnails in their manual
	 * order, each captioned with its credit where it has
	 * one. Pending photos never appear here - this strip
	 * is the public showcase on the event's own page, and
	 * it renders for logged-out visitors too. An event
	 * with no showable approved photos renders nothing,
	 * and loads no gallery assets either.
	 *
	 * 0.80.0: each photo opens in the Gallery's larger
	 * view, grouped by this event, with the larger
	 * WordPress size as the plain link underneath. The
	 * strip keeps its existing classes and its place on
	 * the page, and the cover above it is untouched: the
	 * cover is the Gallery's hero, while this page already
	 * shows it as the event's heading image. A photo with
	 * no credit no longer reads Photo by Unknown.
	 *
	 * @param int    $event_id    Event ID.
	 * @param string $event_title Event title, for the links' names.
	 * @return string HTML (possibly empty).
	 */
	public static function render_public_gallery( $event_id, $event_title = '' ) {
		$items = array();
		foreach ( self::get_photos( $event_id, 'approved' ) as $photo ) {
			$item = self::photo_figure_html( $event_id, $photo, 'thumbnail', 'ceam-event-gallery-item', 'ceam-event-gallery-credit', $event_title );
			if ( '' !== $item ) {
				$items[] = $item;
			}
		}
		if ( empty( $items ) ) {
			return '';
		}
		self::enqueue_gallery_assets();
		return '<div class="ceam-event-gallery"><h4 class="ceam-event-gallery-title">' . esc_html__( 'Event gallery', 'cosplay-event-attendees-manager' ) . '</h4><div class="ceam-event-gallery-list">'
			. implode( '', $items ) . '</div></div>';
	}

	/**
	 * One event's hero on the Gallery (0.80.0): the whole
	 * photo, never the 16:9 centre crop the event lists
	 * line their covers up with, so this carries the
	 * gallery hero class and not the event cover classes.
	 * The page displays the larger WordPress size and the
	 * larger view carries the full address, as every
	 * other photo here does.
	 *
	 * @param object $event          Event row.
	 * @param int    $attachment_id  Hero attachment ID.
	 * @param array  $credit         Shared gallery credit.
	 * @return string HTML, or '' where the photo cannot show.
	 */
	private static function gallery_hero_html( $event, $attachment_id, $credit ) {
		$urls = self::gallery_image_urls( $attachment_id );
		if ( ! $urls ) {
			return '';
		}
		$image = wp_get_attachment_image( (int) $attachment_id, 'large', false, array( 'alt' => self::attachment_alt_text( $attachment_id ) ) );
		if ( ! $image ) {
			return '';
		}
		$html        = '<figure class="ceam-gallery-hero">';
		$html       .= self::lightbox_link( (int) $event->id, $attachment_id, $credit, $image, $urls, $event->title );
		$credit_text = self::public_credit_text( $credit );
		if ( '' !== $credit_text ) {
			$html .= '<figcaption class="ceam-gallery-credit">' . esc_html( $credit_text ) . '</figcaption>';
		}
		$html .= '</figure>';
		return $html;
	}

	/**
	 * The [ceam_gallery] shortcode (0.80.0): the Gallery.
	 *
	 * Archived events only, and only an archived event
	 * with at least one approved gallery photo that can
	 * still show. A cover on its own is not a gallery, so
	 * a hero alone never appears, and drafts, planned,
	 * open and closed events are excluded whatever photos
	 * they hold. Pending photos are never read here at
	 * all. Newest first by default, oldest first where
	 * Settings says so, an undated archived event after
	 * the dated ones either way, with jump links to each
	 * event at the top.
	 *
	 * Each event reads as its title, dates, location and
	 * description, its hero whole, then the Settings
	 * number of photos and the rest under See more, with
	 * the count worked out from the photos actually
	 * hidden there. The hero is the cover image where one
	 * is set and can show, and the first approved photo in
	 * the manual order where there is none. Where the
	 * cover attachment is also a gallery photo, that
	 * photo is left out of the displayed list under the
	 * hero: it is already on the page whole, and listing
	 * it again would show the same photo twice and step
	 * through it twice in the larger view. Only the
	 * display changes. The row, its manual place and its
	 * credit are untouched, the credit is carried onto
	 * the hero, and the event's own page still shows the
	 * photo in its strip. The fallback hero is left out
	 * of the list in the same way, repeats of the same
	 * attachment included.
	 *
	 * @return string HTML.
	 */
	public static function render_gallery_shortcode() {
		self::enqueue_gallery_assets();
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-gallery-archive"><p class="ceam-gallery-empty">' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The Gallery is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}

		global $wpdb;
		$tables    = CEAM_Database::get_table_names();
		$direction = 'oldest' === self::gallery_order() ? 'ASC' : 'DESC';
		// The direction is one of two fixed words chosen
		// above, never anything that arrived in a request.
		$events = $wpdb->get_results(
			"SELECT e.* FROM {$tables['events']} e
			WHERE e.status = 'archived'
			AND EXISTS ( SELECT 1 FROM {$tables['event_gallery']} g WHERE g.event_id = e.id AND g.status = 'approved' )
			ORDER BY ( e.start_date IS NULL OR e.start_date = '0000-00-00' ) ASC, e.start_date {$direction}, e.end_date {$direction}, e.id {$direction}" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from CEAM_Database and a fixed ASC or DESC chosen above.
		);

		// 0.94.3 (Simon's spec, 2026-12-25): the Gallery is
		// a grid of event cards, two across on wide screens
		// on the events list pattern, each card carrying
		// the event's cover, title, dates, venue and the
		// 50 character description cut from 0.94.2, with a
		// button showing the photo count. The button opens
		// a modal holding that event's whole photo grid,
		// where the photos keep the existing popup. The
		// full width event sections are retired.
		$cards  = array();
		$modals = array();
		foreach ( (array) $events as $event ) {
			$photos = array();
			foreach ( self::get_photos( (int) $event->id, 'approved' ) as $photo ) {
				if ( self::gallery_image_urls( (int) $photo->attachment_id ) ) {
					$photos[] = $photo;
				}
			}
			if ( empty( $photos ) ) {
				continue;
			}

			// The card's cover is the event's cover image
			// where one is set and showable, otherwise its
			// first photo. The cover also appears in the
			// modal grid below as an ordinary item, so the
			// modal always holds the event's complete set.
			$cover_id = isset( $event->cover_image_id ) ? (int) $event->cover_image_id : 0;
			if ( ! $cover_id || ! self::gallery_image_urls( $cover_id ) ) {
				$cover_id = (int) $photos[0]->attachment_id;
			}
			$cover = wp_get_attachment_image( $cover_id, 'medium_large', false, array( 'alt' => self::attachment_alt_text( $cover_id ), 'loading' => 'lazy' ) );
			if ( ! $cover ) {
				continue;
			}

			$items = array();
			foreach ( $photos as $photo ) {
				$item = self::photo_figure_html( (int) $event->id, $photo, 'medium_large', 'ceam-gallery-item', 'ceam-gallery-credit', $event->title );
				if ( '' !== $item ) {
					$items[] = $item;
				}
			}
			if ( empty( $items ) ) {
				continue;
			}

			$event_id = (int) $event->id;
			$modal_id = 'ceam-gallery-modal-' . $event_id;

			$card  = '<article class="ceam-gallery-card">';
			$card .= '<div class="ceam-gallery-card-cover">' . $cover . '</div>';
			$card .= '<h2 class="ceam-title">' . esc_html( $event->title ) . '</h2>';
			$dates = CEAM_Public::event_dates_text( $event );
			if ( '' !== $dates ) {
				$card .= '<p class="ceam-gallery-event-dates">' . esc_html( $dates ) . '</p>';
			}
			$location = isset( $event->location ) ? trim( (string) $event->location ) : '';
			$postcode = isset( $event->postcode ) ? trim( (string) $event->postcode ) : '';
			$venue    = implode( ', ', array_filter( array( $location, $postcode ) ) );
			if ( '' !== $venue ) {
				$card .= '<p class="ceam-gallery-event-location">' . esc_html( $venue ) . '</p>';
			}
			// 0.94.2 (Simon's ask, 2026-12-25): the card
			// shows a 50 character plain text cut of the
			// description, back to the last whole word
			// where one is in reach. The event's own page
			// keeps the full description, as before.
			$desc = isset( $event->description ) ? trim( wp_strip_all_tags( (string) $event->description ) ) : '';
			if ( '' !== $desc ) {
				if ( mb_strlen( $desc ) > 50 ) {
					$desc_cut = mb_substr( $desc, 0, 50 );
					$desc_sp  = mb_strrpos( $desc_cut, ' ' );
					if ( false !== $desc_sp && $desc_sp >= 30 ) { $desc_cut = mb_substr( $desc_cut, 0, $desc_sp ); }
					$card .= '<div class="ceam-gallery-event-description"><p>' . esc_html( rtrim( $desc_cut ) ) . ' &hellip;</p></div>';
				} else {
					$card .= '<div class="ceam-gallery-event-description"><p>' . esc_html( $desc ) . '</p></div>';
				}
			}
			$card .= '<p class="ceam-gallery-card-actions"><button type="button" class="ceam-button ceam-button--primary" data-ceam-gallery-open="' . esc_attr( $modal_id ) . '" aria-haspopup="dialog">'
				. esc_html( sprintf( /* translators: %d: photos in this event's gallery. */ _n( 'View %d photo', 'View %d photos', count( $items ), 'cosplay-event-attendees-manager' ), count( $items ) ) )
				. '</button></p>';
			$card   .= '</article>';
			$cards[] = $card;

			$modal  = '<dialog class="ceam-gallery-modal" id="' . esc_attr( $modal_id ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: event title. */ __( 'Photos from %s', 'cosplay-event-attendees-manager' ), (string) $event->title ) ) . '">';
			$modal .= '<div class="ceam-gallery-modal-head"><h2 class="ceam-title">' . esc_html( $event->title ) . '</h2>'
				. '<button type="button" class="ceam-button ceam-button--secondary" data-ceam-gallery-close>' . esc_html__( 'Close', 'cosplay-event-attendees-manager' ) . '</button></div>';
			$modal .= '<div class="ceam-gallery-grid">' . implode( '', $items ) . '</div>';
			$modal .= '</dialog>';
			$modals[] = $modal;
		}

		if ( empty( $cards ) ) {
			return '<div class="ceam-gallery-archive"><p class="ceam-gallery-empty">' . esc_html__( 'There are no event photos to show yet.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}

		$out  = '<div class="ceam-gallery-archive">';
		$out .= '<div class="ceam-gallery-cards">' . implode( '', $cards ) . '</div>';
		$out .= implode( '', $modals );
		$out .= '</div>';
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

		// 0.80.0: a frozen archived event's gallery is
		// closed to members as it already was to
		// administrators, so no form is offered for one.
		// A result left by a submission sent before the
		// event froze still shows above; the handler
		// refuses a frozen event either way.
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			return '<div class="ceam-event-gallery-form">' === $out ? '' : $out . '</div>';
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
			. '<p><button type="submit" name="ceam_gallery_submit" value="1" class="ceam-button ceam-button--primary">' . esc_html__( 'Add photos to the gallery', 'cosplay-event-attendees-manager' ) . '</button></p>'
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
		$class = 'success' === $type ? 'ceam-notice--success' : 'ceam-notice--error';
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
		// 0.80.0: the archive freeze reaches this handler
		// too. Nothing is uploaded or stored, and the
		// member is told plainly rather than shown the
		// administrators' un-archive instructions.
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$this->leave_submission_result( $user_id, $event_id, 'error', CEAM_Faults::tag( 'CEAM-FILE-006', __( 'This event gallery is closed, so your photo was not added.', 'cosplay-event-attendees-manager' ) ) );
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
		$result = self::add_uploaded_photos( 'ceam_gallery_photo', $files, $event_id, self::make_credit( $user_id ), 'pending' );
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
	 * One event's photo IDs and numbers in their actual
	 * current order (0.80.0), pending and approved
	 * together, by the one order clause every read uses.
	 *
	 * @param int  $event_id   Event ID.
	 * @param bool $for_update Lock the rows inside a transaction.
	 * @return array Rows with id and sort_order.
	 */
	private static function ordered_gallery_photos( $event_id, $for_update = false ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$sql    = $wpdb->prepare( "SELECT id, sort_order FROM {$tables['event_gallery']} WHERE event_id = %d ORDER BY " . self::photo_order_sql(), $event_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the order clause is a fixed string from photo_order_sql(), with no user data in it.
		if ( $for_update ) {
			$sql .= ' FOR UPDATE';
		}
		return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above; only a fixed FOR UPDATE may be appended.
	}

	/**
	 * One event's photo IDs in their actual current order
	 * (0.80.0).
	 *
	 * @param int  $event_id   Event ID.
	 * @param bool $for_update Lock the rows inside a transaction.
	 * @return int[] Photo IDs.
	 */
	private static function ordered_gallery_photo_ids( $event_id, $for_update = false ) {
		$ids = array();
		foreach ( self::ordered_gallery_photos( $event_id, $for_update ) as $row ) {
			$ids[] = (int) $row->id;
		}
		return $ids;
	}

	/**
	 * Renumber one event's photos 1..N in the order given
	 * (0.80.0).
	 *
	 * The gallery's own renumber rather than
	 * CEAM_Reorder::renumber_database(), which also writes
	 * an updated_at this table has never had; the shape is
	 * the shared one all the same, and the event stays in
	 * every update's scope as a second guard beside the
	 * caller's exact-set check. The caller owns the
	 * transaction.
	 *
	 * @param int   $event_id Event ID.
	 * @param array $ids      Photo IDs in final order.
	 * @return bool Whether every update succeeded.
	 */
	private static function renumber_gallery_photos( $event_id, $ids ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		foreach ( array_values( $ids ) as $index => $id ) {
			$result = $wpdb->update(
				$tables['event_gallery'],
				array( 'sort_order' => $index + 1 ),
				array(
					'id'       => (int) $id,
					'event_id' => (int) $event_id,
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
			if ( false === $result ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Add one gallery row unless the event already holds
	 * that attachment (0.58.0).
	 *
	 * The table has no unique key on the pair, so the
	 * check and the insert run in one short transaction
	 * with the event row locked: two submissions for the
	 * same event at the same moment take turns here, and
	 * the second sees the first one's row. One photo at a
	 * time, so a batch keeps the photos that worked
	 * whatever happens to the rest. Rows a gallery
	 * already held twice before 0.58.0 are left exactly
	 * as they are; this only stops a new second row.
	 *
	 * 0.80.0: a new photo joins the end of the manual
	 * order, so a batch lands in the order it was chosen
	 * and nothing an administrator has arranged moves.
	 * The event lock above is what serialises this with a
	 * reorder or a delete of the same event, which lock
	 * the event first in the same way. Numbers that are
	 * not already 1..N, a gap or a repeat left by anything
	 * outside the plugin, are closed in the order everyone
	 * saw before the new photo is numbered; a clean list
	 * is not rewritten photo by photo just to add one.
	 *
	 * @param int    $event_id      Event ID.
	 * @param int    $attachment_id Attachment ID.
	 * @param array  $credit        Shared gallery credit.
	 * @param string $status        'approved' or 'pending'.
	 * @param string $created_at    The batch's one timestamp.
	 * @return string 'added', 'duplicate' or 'failed'.
	 */
	private static function insert_gallery_photo( $event_id, $attachment_id, $credit, $status, $created_at ) {
		$credit = self::normalise_credit( $credit );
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
		$current = self::ordered_gallery_photos( $event_id, true );
		$clean   = true;
		foreach ( $current as $index => $row ) {
			if ( (int) $row->sort_order !== $index + 1 ) {
				$clean = false;
				break;
			}
		}
		if ( ! $clean ) {
			$ids = array();
			foreach ( $current as $row ) {
				$ids[] = (int) $row->id;
			}
			if ( ! self::renumber_gallery_photos( $event_id, $ids ) ) {
				$wpdb->query( 'ROLLBACK' );
				return 'failed';
			}
		}
		$result = $wpdb->insert(
			$tables['event_gallery'],
			array(
				'event_id'        => $event_id,
				'attachment_id'   => $attachment_id,
				'submitted_by'    => $credit['user_id'],
				'credit_in_image' => $credit['credit_in_image'],
				'status'          => $status,
				'sort_order'      => count( $current ) + 1,
				'created_at'      => $created_at,
			),
			array( '%d', '%d', '%d', '%d', '%s', '%d', '%s' )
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
	 * @param array  $credit   Shared gallery credit.
	 * @param string $status   'approved' or 'pending'.
	 * @return array Batch tally.
	 */
	private static function add_uploaded_photos( $file_key, $files, $event_id, $credit, $status ) {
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
				$written = self::insert_gallery_photo( $event_id, (int) $attachment_id, $credit, $status, $created_at );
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
	 * @param array    $result         Batch tally.
	 * @param bool     $admin          Administrator batch, approved at
	 *                                  once, rather than a member's.
	 * @param array|null $credit        Credit an administrator chose,
	 *                                  null where no choice was
	 *                                  in play.
	 * @return string Plain text.
	 */
	private static function batch_result_message( $result, $admin, $credit = null ) {
		$added   = (int) $result['added'];
		$skipped = (int) $result['skipped'];
		$refused = array_sum( $result['refusals'] );
		if ( $admin ) {
			/* translators: 1: photos added, 2: photos skipped, 3: photos refused. */
			$message = sprintf( __( '%1$d photo(s) added. %2$d skipped. %3$d refused.', 'cosplay-event-attendees-manager' ), $added, $skipped, $refused );
			$credit = null === $credit ? null : self::normalise_credit( $credit );
			if ( $added && null !== $credit && $credit['credit_in_image'] ) {
				$message .= ' ' . __( 'Added photos are approved straight away and show Photographer credited in image.', 'cosplay-event-attendees-manager' );
			} elseif ( $added && null !== $credit && ! $credit['user_id'] ) {
				$message .= ' ' . __( 'Added photos are approved straight away, with no credit.', 'cosplay-event-attendees-manager' );
			} elseif ( $added && null !== $credit ) {
				/* translators: %s: display name of the person the photos are credited to. */
				$message .= ' ' . sprintf( __( 'Added photos are approved straight away and credited to %s.', 'cosplay-event-attendees-manager' ), self::member_name( $credit['user_id'] ) );
			} elseif ( $added ) {
				$message .= ' ' . __( 'Added photos are approved straight away.', 'cosplay-event-attendees-manager' );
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
	 * The WordPress users a gallery credit can name,
	 * read once for the whole admin screen (0.80.1).
	 *
	 * The list and its display-name order are the ones
	 * the 0.80.0 add forms already used. Caching it on
	 * this object matters now every existing photo row
	 * has the same choice: a long gallery must not ask
	 * WordPress for every user once per photo.
	 *
	 * @return array User rows.
	 */
	private function credit_users() {
		if ( null === $this->credit_users ) {
			$this->credit_users = get_users( array( 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name', 'user_login', 'user_email' ) ) );
		}
		return $this->credit_users;
	}

	/**
	 * One gallery credit dropdown (0.80.1), shared by
	 * the add forms, every existing photo and Update
	 * all and save so their choices can never drift.
	 *
	 * The order is always No credit, Photographer
	 * credited in image, then the WordPress users in
	 * display-name order. The email beside each name is
	 * the reserved character picker's pattern, there to
	 * tell two people with one name apart, and it stays
	 * on this administrators-only screen.
	 *
	 * An existing photo credited to a deleted account
	 * keeps that exact account as a selected final
	 * option. Leaving it out would make the browser
	 * choose No credit and a save of another row could
	 * silently erase the record. The save check allows
	 * that deleted ID for that row only, never as a new
	 * credit for another photo or for the whole event.
	 *
	 * @param string $field_id   Element ID.
	 * @param string $field_name Posted field name.
	 * @param array  $credit     Selected shared credit.
	 * @param string $form_id    Form this control belongs
	 *                           to, where it sits in the
	 *                           photo table.
	 * @return string HTML select.
	 */
	private function credit_select_html( $field_id, $field_name, $credit, $form_id = '' ) {
		$credit   = self::normalise_credit( $credit );
		$selected = self::credit_value( $credit );
		$html     = '<select id="' . esc_attr( $field_id ) . '" name="' . esc_attr( $field_name ) . '"';
		if ( '' !== $form_id ) {
			$html .= ' form="' . esc_attr( $form_id ) . '"';
		}
		$html    .= '>';
		$html    .= '<option value="0"' . selected( $selected, '0', false ) . '>' . esc_html__( 'No credit', 'cosplay-event-attendees-manager' ) . '</option>';
		$html    .= '<option value="' . esc_attr( self::CREDIT_IN_IMAGE_VALUE ) . '"' . selected( $selected, self::CREDIT_IN_IMAGE_VALUE, false ) . '>' . esc_html__( 'Photographer credited in image', 'cosplay-event-attendees-manager' ) . '</option>';
		$user_ids = array();
		foreach ( $this->credit_users() as $credit_user ) {
			$user_id               = (int) $credit_user->ID;
			$user_ids[ $user_id ]  = true;
			$name                  = $credit_user->display_name ? $credit_user->display_name : $credit_user->user_login;
			$html                 .= '<option value="' . absint( $user_id ) . '"' . selected( $selected, (string) $user_id, false ) . '>' . esc_html( $name . ' (' . $credit_user->user_email . ')' ) . '</option>';
		}
		if ( $credit['user_id'] && ! isset( $user_ids[ $credit['user_id'] ] ) ) {
			/* translators: %d: user ID of a deleted account. */
			$deleted = sprintf( __( 'User #%d (deleted account)', 'cosplay-event-attendees-manager' ), $credit['user_id'] );
			$html   .= '<option value="' . absint( $credit['user_id'] ) . '"' . selected( $selected, (string) $credit['user_id'], false ) . '>' . esc_html( $deleted ) . '</option>';
		}
		$html .= '</select>';
		return $html;
	}

	/**
	 * The credit choice on an administrator's add form:
	 * no credit, Photographer credited in image or any
	 * WordPress user, starting on the administrator
	 * themselves, which is what every administrator
	 * addition was credited as before 0.80.0. A member
	 * gets no such choice: their own submission is
	 * always credited to them.
	 *
	 * @param string $field_id Element ID, one per form.
	 * @return string HTML table row.
	 */
	private function credit_field_html( $field_id ) {
		$html  = '<tr><th scope="row"><label for="' . esc_attr( $field_id ) . '">' . esc_html__( 'Credit', 'cosplay-event-attendees-manager' ) . '</label></th><td>';
		$html .= $this->credit_select_html( $field_id, 'ceam_gallery_credit', self::make_credit( get_current_user_id() ) );
		$html .= '<p class="description">' . esc_html__( 'Starts on you. Choose another person where the photos are theirs, Photographer credited in image where a photo is watermarked or the photographer is not a member, or No credit where no name should show. The choice applies to every photo in this submission.', 'cosplay-event-attendees-manager' ) . '</p>';
		$html .= '</td></tr>';
		return $html;
	}

	/**
	 * One posted credit value, checked exactly
	 * (0.80.1).
	 *
	 * The only usable values are 0, image, or the ID of
	 * a WordPress user who exists. An array, a decimal,
	 * a negative number absint() would quietly turn
	 * into somebody else, an unknown ID and every other
	 * word are refused rather than guessed at. The one
	 * narrow exception is an existing photo's own
	 * deleted account, passed in by the per-photo save
	 * after that row has been locked, so keeping its
	 * record is possible without letting a deleted ID
	 * be chosen anywhere new.
	 *
	 * @param mixed $raw              Posted value.
	 * @param int   $existing_user_id This row's stored user
	 *                                ID, where there is one.
	 * @return array|null Shared credit, or null where invalid.
	 */
	private static function parse_credit_value( $raw, $existing_user_id = 0 ) {
		if ( ! is_string( $raw ) && ! is_int( $raw ) ) {
			return null;
		}
		$raw = sanitize_text_field( (string) $raw );
		if ( self::CREDIT_IN_IMAGE_VALUE === $raw ) {
			return self::make_credit( 0, 1 );
		}
		if ( 1 !== preg_match( '/^(0|[1-9][0-9]*)$/', $raw ) ) {
			return null;
		}
		$user_id = (int) $raw;
		if ( ! $user_id ) {
			return self::make_credit();
		}
		if ( get_userdata( $user_id ) || $user_id === (int) $existing_user_id ) {
			return self::make_credit( $user_id );
		}
		return null;
	}

	/**
	 * The credit an administrator posted on an add form,
	 * checked before a file is stored or a row written.
	 *
	 * No field at all is a form left open over an older
	 * update, and keeps the old behaviour, the
	 * administrator themselves. The 0.80.0 field name is
	 * still read where the new one is absent, so a form
	 * left open over 0.80.1 keeps the no credit or user
	 * choice it showed.
	 *
	 * @return array|null Shared credit, or null where invalid.
	 */
	private function posted_credit() {
		foreach ( array( 'ceam_gallery_credit', 'ceam_gallery_credit_user_id' ) as $field ) {
			if ( isset( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller has already checked its own form nonce.
				return self::parse_credit_value( wp_unslash( $_POST[ $field ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the caller checked its nonce and parse_credit_value() shape-checks and sanitises the value.
			}
		}
		return self::make_credit( get_current_user_id() );
	}

	/**
	 * Refuse an invalid add-form credit before anything
	 * is stored, through the same per-administrator
	 * result a batch report uses.
	 *
	 * @param int $event_id Event ID.
	 * @return void
	 */
	private function refuse_invalid_credit( $event_id ) {
		$this->leave_admin_result( $event_id, 'error', CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The credit chosen is not No credit, Photographer credited in image or a user on this site. Nothing was added. Choose a credit and try again.', 'cosplay-event-attendees-manager' ) ) );
		$this->redirect( $event_id, 'gallery_batch' );
	}

	/**
	 * A fingerprint for one gallery's photo set and
	 * stored credits (0.80.1).
	 *
	 * Photo IDs are sorted before hashing, so dragging
	 * the same photos into a new order does not make a
	 * credit form stale. Adding or removing a photo, or
	 * another administrator changing any credit, does.
	 * Status is left out on purpose: approving a pending
	 * photo changes neither the set nor its credit, and
	 * a credit save must leave status exactly as it is.
	 *
	 * @param array $photos Gallery rows.
	 * @return string SHA-256 fingerprint.
	 */
	private static function gallery_credits_fingerprint( $photos ) {
		$state = array();
		foreach ( (array) $photos as $photo ) {
			$state[ (int) $photo->id ] = self::credit_value( self::credit_from_row( $photo ) );
		}
		ksort( $state, SORT_NUMERIC );
		return CEAM_Reorder::fingerprint( $state );
	}

	/**
	 * Lock and verify one event gallery for a credit
	 * change, leaving the transaction open on success
	 * (0.80.1).
	 *
	 * The event row is locked first, as an insert,
	 * delete or reorder locks it, then every photo row
	 * in that event only. The archive freeze and the
	 * fingerprint the page was loaded with are checked
	 * against the locked records, so a frozen event, a
	 * changed photo set and another administrator's
	 * newer credits are all refused before a write. On
	 * error the transaction has already been rolled
	 * back.
	 *
	 * @param int    $event_id             Event ID.
	 * @param string $expected_fingerprint Fingerprint from the form.
	 * @return array Photos, or an error key.
	 */
	private function begin_gallery_credit_change( $event_id, $expected_fingerprint ) {
		$event_id = (int) $event_id;
		if ( ! $event_id ) {
			return array( 'error' => 'invalid_event' );
		}
		if ( ! is_string( $expected_fingerprint ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $expected_fingerprint ) ) {
			return array( 'error' => 'stale' );
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return array( 'error' => 'database' );
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d FOR UPDATE", $event_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'error' => 'invalid_event' );
		}
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'error' => 'frozen' );
		}
		$sql     = $wpdb->prepare( "SELECT * FROM {$tables['event_gallery']} WHERE event_id = %d ORDER BY " . self::photo_order_sql(), $event_id ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the order clause is a fixed string from photo_order_sql(), with no user data in it.
		$sql    .= ' FOR UPDATE';
		$photos  = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above; only a fixed FOR UPDATE is appended.
		if ( ! $photos ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'error' => 'empty' );
		}
		if ( ! hash_equals( self::gallery_credits_fingerprint( $photos ), $expected_fingerprint ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'error' => 'stale' );
		}
		return array( 'photos' => $photos );
	}

	/**
	 * Write validated credits and commit them together
	 * (0.80.1).
	 *
	 * Only submitted_by and credit_in_image are in an
	 * update, with the event in every WHERE as a second
	 * guard beside the caller's locked exact set. Photo,
	 * status, manual order and created time cannot move
	 * through here. A row already carrying the chosen
	 * pair is not rewritten, so the changed count is the
	 * number of rows that really changed. Any database
	 * failure rolls the whole save back.
	 *
	 * @param int   $event_id Event ID.
	 * @param array $photos   Locked gallery rows.
	 * @param array $credits  Shared credits by photo ID.
	 * @return array Changed and total counts, or an error key.
	 */
	private function finish_gallery_credit_change( $event_id, $photos, $credits ) {
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$changed = 0;
		foreach ( $photos as $photo ) {
			$photo_id = (int) $photo->id;
			$credit   = self::normalise_credit( $credits[ $photo_id ] );
			$stored   = array(
				'user_id'         => isset( $photo->submitted_by ) ? (int) $photo->submitted_by : 0,
				'credit_in_image' => ! empty( $photo->credit_in_image ) ? 1 : 0,
			);
			if ( $stored === $credit ) {
				continue;
			}
			$result = $wpdb->update(
				$tables['event_gallery'],
				array(
					'submitted_by'    => $credit['user_id'],
					'credit_in_image' => $credit['credit_in_image'],
				),
				array(
					'id'       => $photo_id,
					'event_id' => (int) $event_id,
				),
				array( '%d', '%d' ),
				array( '%d', '%d' )
			);
			if ( 1 !== $result ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'error' => 'database' );
			}
			++$changed;
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'error' => 'database' );
		}
		return array(
			'changed' => $changed,
			'total'   => count( $photos ),
		);
	}

	/**
	 * Save the credit chosen for every existing photo
	 * in one event (0.80.1).
	 *
	 * The posted IDs must be exactly the locked photo
	 * set, pending and approved together, and every
	 * credit is checked before the first update. One
	 * missing, extra, malformed or unknown choice
	 * therefore changes nothing at all. A row may keep
	 * its own deleted account, but that ID is not valid
	 * for any other row.
	 *
	 * @param int    $event_id             Event ID.
	 * @param mixed  $posted               Credit values by photo ID.
	 * @param string $expected_fingerprint Fingerprint from the form.
	 * @return array Changed and total counts, or an error key.
	 */
	private function save_gallery_credits( $event_id, $posted, $expected_fingerprint ) {
		$scope = $this->begin_gallery_credit_change( $event_id, $expected_fingerprint );
		if ( isset( $scope['error'] ) ) {
			return $scope;
		}
		global $wpdb;
		$photos = $scope['photos'];
		if ( ! is_array( $posted ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'error' => 'invalid_credit' );
		}

		$sent = array();
		foreach ( $posted as $key => $raw ) {
			if ( is_int( $key ) && $key > 0 ) {
				$photo_id = $key;
			} elseif ( is_string( $key ) && 1 === preg_match( '/^[1-9][0-9]*$/', $key ) ) {
				$photo_id = (int) $key;
			} else {
				$wpdb->query( 'ROLLBACK' );
				return array( 'error' => 'stale' );
			}
			if ( array_key_exists( $photo_id, $sent ) ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'error' => 'stale' );
			}
			$sent[ $photo_id ] = $raw;
		}
		if ( count( $sent ) !== count( $photos ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'error' => 'stale' );
		}

		$credits = array();
		foreach ( $photos as $photo ) {
			$photo_id = (int) $photo->id;
			if ( ! array_key_exists( $photo_id, $sent ) ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'error' => 'stale' );
			}
			$existing            = self::credit_from_row( $photo );
			$credit              = self::parse_credit_value( $sent[ $photo_id ], $existing['user_id'] );
			if ( null === $credit ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'error' => 'invalid_credit' );
			}
			$credits[ $photo_id ] = $credit;
		}
		return $this->finish_gallery_credit_change( $event_id, $photos, $credits );
	}

	/**
	 * Apply one credit to every existing photo in one
	 * event (0.80.1).
	 *
	 * This is the same locked, frozen and fingerprint
	 * checked scope as the per-photo save, pending and
	 * approved together, with the one chosen credit
	 * checked before a write. A deleted account is never
	 * a usable whole-event credit, even where one row
	 * already carries it. Nothing outside the event is
	 * read into the list or named in an update.
	 *
	 * @param int    $event_id             Event ID.
	 * @param mixed  $raw_credit           Posted credit value.
	 * @param string $expected_fingerprint Fingerprint from the form.
	 * @return array Changed, total and credit, or an error key.
	 */
	private function update_all_gallery_credits( $event_id, $raw_credit, $expected_fingerprint ) {
		$scope = $this->begin_gallery_credit_change( $event_id, $expected_fingerprint );
		if ( isset( $scope['error'] ) ) {
			return $scope;
		}
		global $wpdb;
		$credit = self::parse_credit_value( $raw_credit );
		if ( null === $credit ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'error' => 'invalid_credit' );
		}
		$credits = array();
		foreach ( $scope['photos'] as $photo ) {
			$credits[ (int) $photo->id ] = $credit;
		}
		$result = $this->finish_gallery_credit_change( $event_id, $scope['photos'], $credits );
		if ( ! isset( $result['error'] ) ) {
			$result['credit'] = $credit;
		}
		return $result;
	}

	/**
	 * The plain message for a credit change error key
	 * (0.80.1). The gallery failure code already covers
	 * an invalid credit and a stale or hand-made admin
	 * gallery submission, so this point fix adds no
	 * fault code.
	 *
	 * @param string $error Error key.
	 * @return string
	 */
	private function credit_change_error_message( $error ) {
		if ( 'frozen' === $error ) {
			return CEAM_Archive::frozen_message();
		}
		if ( 'invalid_event' === $error ) {
			return CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) );
		}
		if ( 'stale' === $error ) {
			return CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The photo credits were not saved because this gallery has changed since the page was loaded. Nothing was changed. Reload the page and try again.', 'cosplay-event-attendees-manager' ) );
		}
		if ( 'invalid_credit' === $error ) {
			return CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The photo credits were not saved because a credit chosen is not No credit, Photographer credited in image or a user on this site. Nothing was changed. Reload the page and try again.', 'cosplay-event-attendees-manager' ) );
		}
		if ( 'empty' === $error ) {
			return CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The photo credits were not saved because this gallery has no photos. Nothing was changed. Reload the page and try again.', 'cosplay-event-attendees-manager' ) );
		}
		return CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The photo credits could not be saved because of a database error. Nothing was changed. Check the error log and try again.', 'cosplay-event-attendees-manager' ) );
	}

	/**
	 * The honest result of a per-photo credit save
	 * (0.80.1): rows really changed, out of the whole
	 * locked gallery.
	 *
	 * @param int $changed Rows changed.
	 * @param int $total   Photos in the gallery.
	 * @return string Plain text.
	 */
	private static function saved_credits_message( $changed, $total ) {
		if ( ! $changed ) {
			/* translators: %d: photos in the gallery. */
			return sprintf( _n( 'No photo credits needed changing. The %d photo already had the credit chosen.', 'No photo credits needed changing. All %d photos already had the credits chosen.', $total, 'cosplay-event-attendees-manager' ), $total );
		}
		/* translators: 1: photo credits changed, 2: photos in the gallery. */
		return sprintf( _n( 'Photo credits saved. %1$d of %2$d photo credit changed.', 'Photo credits saved. %1$d of %2$d photo credits changed.', $total, 'cosplay-event-attendees-manager' ), $changed, $total );
	}

	/**
	 * The honest result of Update all and save
	 * (0.80.1): rows really changed, the whole locked
	 * gallery, and the credit every photo now carries.
	 *
	 * @param int   $changed Rows changed.
	 * @param int   $total   Photos in the gallery.
	 * @param array $credit  Shared credit applied.
	 * @return string Plain text.
	 */
	private static function updated_all_credits_message( $changed, $total, $credit ) {
		$credit_text = self::admin_credit_text( $credit );
		if ( ! $changed ) {
			/* translators: 1: photos in the gallery, 2: credit every photo already has. */
			return sprintf( _n( 'No photo credits needed changing. The %1$d photo in this event already has this credit: %2$s.', 'No photo credits needed changing. All %1$d photos in this event already have this credit: %2$s.', $total, 'cosplay-event-attendees-manager' ), $total, $credit_text );
		}
		/* translators: 1: photo credits changed, 2: photos in the gallery, 3: credit every photo now has. */
		return sprintf( _n( 'Update all and save finished. %1$d of %2$d photo credit changed. The photo in this event now has this credit: %3$s.', 'Update all and save finished. %1$d of %2$d photo credits changed. Every photo in this event now has this credit: %3$s.', $total, 'cosplay-event-attendees-manager' ), $changed, $total, $credit_text );
	}

	/**
	 * The plain message for a reorder error key (0.80.0).
	 * The order codes are the shared ones the other
	 * reorder screens already use, so this screen adds no
	 * fault code of its own.
	 *
	 * @param string $error Error key.
	 * @return string
	 */
	private function reorder_error_message( $error ) {
		if ( 'frozen' === $error ) {
			return CEAM_Archive::frozen_message();
		}
		if ( 'reorder_stale' === $error ) {
			return CEAM_Faults::tag( 'CEAM-GEN-007', __( 'The photo order was not changed because this gallery has changed since the page was loaded. Reload the page and try again.', 'cosplay-event-attendees-manager' ) );
		}
		return CEAM_Faults::tag( 'CEAM-GEN-007', __( 'The photo order was not changed because the event or photo list could not be verified, or because of a database error.', 'cosplay-event-attendees-manager' ) );
	}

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
	 * uses, file by file); their additions are approved
	 * at once, credited as chosen on the form since
	 * 0.80.0. A member's submissions sit in the list as
	 * Pending until they are approved here. The list is
	 * the manual order, pending and approved together,
	 * dragged or moved by typed position through the
	 * shared CEAM_Reorder controls.
	 *
	 * 0.80.1: at the top of an existing gallery, one
	 * confirmed Update all and save form can apply one
	 * credit to every pending and approved photo in the
	 * event. Each row also has its own credit dropdown,
	 * saved together with Save credits at the top and
	 * bottom of the table. That form sits outside the
	 * table and the row controls name it with the HTML
	 * form attribute, because each typed position is
	 * already a form of its own and forms must never be
	 * nested. Both credit forms carry the same photo set
	 * and stored credit fingerprint.
	 *
	 * A frozen archived event's gallery is read-only:
	 * the screen shows the archive's frozen message,
	 * the forms, the reorder controls and the
	 * Approve/Delete actions are withheld, the positions
	 * read as plain numbers, and every handler refuses -
	 * the same rule the event's files live under.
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

		$photo_ids = array();
		foreach ( (array) $photos as $listed_photo ) {
			$photo_ids[] = (int) $listed_photo->id;
		}
		$reorder_enabled = $event_id && ! $frozen && ! empty( $photo_ids );
		$reorder_context = array(
			'event_id'    => $event_id,
			'fingerprint' => CEAM_Reorder::fingerprint( $photo_ids ),
		);
		$credits_enabled     = $event_id && ! $frozen && ! empty( $photos );
		$credits_fingerprint = $credits_enabled ? self::gallery_credits_fingerprint( $photos ) : '';
		if ( $reorder_enabled ) {
			CEAM_Reorder::enqueue();
		} else {
			wp_enqueue_style( 'ceam-admin' );
		}
		wp_enqueue_media();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Event gallery', 'cosplay-event-attendees-manager' ); ?></h1>

			<?php if ( 'gallery_batch' === $message && $batch_notice ) : ?>
				<?php $batch_class = isset( $batch_notice['type'] ) && in_array( $batch_notice['type'], array( 'success', 'warning', 'error' ), true ) ? $batch_notice['type'] : 'warning'; ?>
				<div class="notice notice-<?php echo esc_attr( $batch_class ); ?> is-dismissible"><p><?php echo esc_html( $batch_notice['message'] ); ?></p></div>
			<?php elseif ( 'gallery_batch' === $message ) : ?>
				<div class="notice notice-warning is-dismissible"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The gallery result is no longer available. Check the photos in this gallery before adding or changing them again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'photo_approved' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Photo approved. It now appears on the public events page.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'photo_deleted' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Photo removed from the gallery. The photo itself stays in the Media Library.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'photo_error' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-FILE-014', __( 'The photo could not be added. Choose a photo and try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'reorder_saved' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Order saved.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( in_array( $message, array( 'reorder_stale', 'reorder_error', 'frozen' ), true ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $this->reorder_error_message( $message ) ); ?></p></div>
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
										<p class="description"><?php echo esc_html( sprintf( /* translators: %d: most photos in one submission. */ __( 'Choose up to %d photos from the Media Library. They are added at the end of the gallery, in the order you choose them, and approved straight away. A photo already in this gallery is skipped.', 'cosplay-event-attendees-manager' ), self::MEDIA_BATCH_LIMIT ) ); ?></p>
									</div>
								</td>
							</tr>
							<?php echo $this->credit_field_html( 'ceam-gallery-media-credit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts. ?>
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
							<?php echo $this->credit_field_html( 'ceam-gallery-upload-credit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts. ?>
						</table>
						<?php submit_button( __( 'Upload photos', 'cosplay-event-attendees-manager' ) ); ?>
					</form>
				<?php endif; ?>

				<hr>
				<h2><?php esc_html_e( 'Photos in this gallery', 'cosplay-event-attendees-manager' ); ?></h2>
				<?php if ( $credits_enabled ) : ?>
					<h3><?php esc_html_e( 'Update every photo credit', 'cosplay-event-attendees-manager' ); ?></h3>
					<p class="description"><strong><?php esc_html_e( 'Warning:', 'cosplay-event-attendees-manager' ); ?></strong> <?php echo esc_html( sprintf( /* translators: %d: photos in this event gallery. */ _n( 'Update all and save replaces the credit on the %d photo in this event, pending or approved. It does not change photo order or status. Any per-photo credit changes below that you have not saved will be lost.', 'Update all and save replaces the credit on all %d photos in this event, pending and approved. It does not change photo order or status. Any per-photo credit changes below that you have not saved will be lost.', count( $photos ), 'cosplay-event-attendees-manager' ), count( $photos ) ) ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="ceam_update_all_event_gallery_credits">
						<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
						<input type="hidden" name="ceam_gallery_credits_fingerprint" value="<?php echo esc_attr( $credits_fingerprint ); ?>">
						<?php wp_nonce_field( 'ceam_update_all_event_gallery_credits_' . $event_id, 'ceam_gallery_update_all_credits_nonce' ); ?>
						<p>
							<label for="ceam-gallery-update-all-credit"><?php esc_html_e( 'Credit for every photo', 'cosplay-event-attendees-manager' ); ?></label>
							<?php echo $this->credit_select_html( 'ceam-gallery-update-all-credit', 'ceam_gallery_update_all_credit', self::make_credit() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts. ?>
							<button type="submit" class="button ceam-confirm-submit" data-confirm-label="<?php echo esc_attr( sprintf( /* translators: %d: photos in this event gallery. */ _n( 'Click again to update the %d photo', 'Click again to update all %d photos', count( $photos ), 'cosplay-event-attendees-manager' ), count( $photos ) ) ); ?>"><?php esc_html_e( 'Update all and save', 'cosplay-event-attendees-manager' ); ?></button>
						</p>
					</form>
					<?php echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data. ?>
				<?php endif; ?>
				<?php if ( $reorder_enabled ) : ?>
					<p class="description"><?php esc_html_e( 'This is the order the photos show in. Drag a photo by its handle, or type its position and choose Move. Pending photos keep their place in the same list, so approving one never moves it, and a new photo joins the end.', 'cosplay-event-attendees-manager' ); ?></p>
					<?php echo CEAM_Reorder::status( 'ceam-event-gallery-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status line HTML built with escaped values in CEAM_Reorder. ?>
				<?php endif; ?>
				<?php if ( $credits_enabled ) : ?>
					<form id="<?php echo esc_attr( self::CREDITS_FORM_ID ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="ceam_save_event_gallery_credits">
						<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
						<input type="hidden" name="ceam_gallery_credits_fingerprint" value="<?php echo esc_attr( $credits_fingerprint ); ?>">
						<?php wp_nonce_field( 'ceam_save_event_gallery_credits_' . $event_id, 'ceam_gallery_credits_nonce' ); ?>
						<p>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Save credits', 'cosplay-event-attendees-manager' ); ?></button>
							<span class="description"><?php esc_html_e( 'Change any photo credits below, then save them together. Photo order and status will not change.', 'cosplay-event-attendees-manager' ); ?></span>
						</p>
					</form>
				<?php endif; ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Photo', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Position', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Credit', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Added', 'cosplay-event-attendees-manager' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
						</tr>
					</thead>
					<?php if ( $reorder_enabled ) : ?>
					<tbody class="ceam-reorder-list"<?php echo CEAM_Reorder::list_attributes( 'ceam_reorder_event_gallery', self::REORDER_NONCE, $reorder_context, 'ceam-event-gallery-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped in CEAM_Reorder. ?>>
					<?php else : ?>
					<tbody>
					<?php endif; ?>
						<?php if ( empty( $photos ) ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'No photos have been added to this event\'s gallery yet.', 'cosplay-event-attendees-manager' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $photos as $photo_index => $photo ) : ?>
								<?php $attachment_label = $this->attachment_label( (int) $photo->attachment_id ); ?>
								<tr class="ceam-reorder-item" data-ceam-reorder-id="<?php echo esc_attr( (int) $photo->id ); ?>">
									<td>
										<?php echo wp_get_attachment_image( (int) $photo->attachment_id, 'thumbnail', false, array( 'alt' => '' ) ); ?>
										<br><small><?php echo esc_html( $attachment_label ); ?></small>
									</td>
									<td>
										<?php
										echo CEAM_Reorder::controls( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls HTML built with escaped values in CEAM_Reorder.
											array(
												'post_action'  => 'ceam_move_event_gallery_photo',
												'nonce_action' => self::REORDER_NONCE,
												'item'         => (int) $photo->id,
												'position'     => $photo_index + 1,
												'count'        => count( $photos ),
												'label'        => $attachment_label,
												'context'      => $reorder_context,
												'enabled'      => $reorder_enabled,
											)
										);
										?>
									</td>
								<td>
									<?php if ( $credits_enabled ) : ?>
										<label class="screen-reader-text" for="ceam-gallery-credit-<?php echo absint( $photo->id ); ?>"><?php echo esc_html( sprintf( /* translators: %s: photo file name. */ __( 'Credit for %s', 'cosplay-event-attendees-manager' ), $attachment_label ) ); ?></label>
										<?php echo $this->credit_select_html( 'ceam-gallery-credit-' . (int) $photo->id, 'ceam_gallery_credits[' . (int) $photo->id . ']', self::credit_from_row( $photo ), self::CREDITS_FORM_ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts. ?>
									<?php else : ?>
										<?php echo esc_html( self::admin_credit_text( self::credit_from_row( $photo ) ) ); ?>
									<?php endif; ?>
								</td>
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
				<?php if ( $credits_enabled ) : ?>
					<p><button type="submit" form="<?php echo esc_attr( self::CREDITS_FORM_ID ); ?>" class="button button-primary"><?php esc_html_e( 'Save credits', 'cosplay-event-attendees-manager' ); ?></button></p>
				<?php endif; ?>
			<?php endif; ?>
			<script>document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>
			<?php $this->media_script(); ?>
		</div>
		<?php
	}

	/**
	 * Add Media Library photos to an event's gallery
	 * (the picker form), up to 100 in selection order
	 * since 0.58.0. An administrator's additions are
	 * approved at once and credited as chosen on the
	 * form, no credit, Photographer credited in image
	 * or any WordPress user, starting on themselves; a
	 * photo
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

		$credit = $this->posted_credit();
		if ( null === $credit ) {
			$this->refuse_invalid_credit( $event_id );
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
			$written = self::insert_gallery_photo( $event_id, $attachment_id, $credit, 'approved', $created_at );
			if ( 'added' === $written ) {
				$result['added']++;
			} elseif ( 'duplicate' === $written ) {
				$result['skipped']++;
			} else {
				$result['refusals']['save_failed'] = isset( $result['refusals']['save_failed'] ) ? $result['refusals']['save_failed'] + 1 : 1;
			}
		}
		$this->leave_admin_result( $event_id, self::batch_result_type( $result ), self::batch_result_message( $result, true, $credit ) );
		$this->redirect( $event_id, 'gallery_batch' );
	}

	/**
	 * Upload new photos to an event's gallery (the
	 * admin upload form), up to 20 since 0.58.0, each
	 * through the same guardrail the member form uses:
	 * over 8 MB or not a JPG, PNG or WebP is refused and
	 * counted, nothing of it is stored, and the usable
	 * rest are kept. An administrator's uploads are
	 * approved at once and credited as chosen on the
	 * form, no credit, Photographer credited in image
	 * or any WordPress user, starting on themselves.
	 * The credit is checked before
	 * a file is stored, so an invalid one uploads
	 * nothing.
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

		$credit = $this->posted_credit();
		if ( null === $credit ) {
			$this->refuse_invalid_credit( $event_id );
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
		$result = self::add_uploaded_photos( 'ceam_gallery_upload', $files, $event_id, $credit, 'approved' );
		$this->leave_admin_result( $event_id, self::batch_result_type( $result ), self::batch_result_message( $result, true, $credit ) );
		$this->redirect( $event_id, 'gallery_batch' );
	}

	/**
	 * Leave one credit change result and return to the
	 * gallery (0.80.1).
	 *
	 * A frozen event and an invalid event stop plainly,
	 * as the other gallery handlers stop. Every other
	 * refusal and the honest success count use the same
	 * per-administrator result as a batch report, named
	 * for this event and shown once.
	 *
	 * @param int    $event_id        Event ID.
	 * @param array  $result          Core credit change result.
	 * @param string $success_message Message where it worked.
	 * @return void
	 */
	private function leave_credit_change_result( $event_id, $result, $success_message ) {
		if ( isset( $result['error'] ) ) {
			$message = $this->credit_change_error_message( $result['error'] );
			if ( in_array( $result['error'], array( 'frozen', 'invalid_event' ), true ) ) {
				wp_die( esc_html( $message ) );
			}
			$this->leave_admin_result( $event_id, 'error', $message );
		} else {
			$this->leave_admin_result( $event_id, 'success', $success_message );
		}
		$this->redirect( $event_id, 'gallery_batch' );
	}

	/**
	 * Save the credit chosen for each existing photo in
	 * one event (0.80.1).
	 *
	 * Capability and the event's own nonce come first.
	 * The core then locks the event and its photos,
	 * rechecks the freeze, fingerprint and exact photo
	 * set, and checks every credit before one update,
	 * so a stale page or one invalid choice changes
	 * nothing. Pending and approved photos are in the
	 * same list, and only their credit pair can change.
	 *
	 * @return void
	 */
	public function save_credits() {
		$this->access();

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_save_event_gallery_credits_' . $event_id, 'ceam_gallery_credits_nonce' );

		$fingerprint = isset( $_POST['ceam_gallery_credits_fingerprint'] ) && is_scalar( $_POST['ceam_gallery_credits_fingerprint'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_gallery_credits_fingerprint'] ) ) : '';
		$posted      = isset( $_POST['ceam_gallery_credits'] ) ? wp_unslash( $_POST['ceam_gallery_credits'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save_gallery_credits() shape-checks every ID and parse_credit_value() sanitises every credit before a write.
		$result      = $this->save_gallery_credits( $event_id, $posted, $fingerprint );
		$message     = isset( $result['error'] ) ? '' : self::saved_credits_message( $result['changed'], $result['total'] );
		$this->leave_credit_change_result( $event_id, $result, $message );
	}

	/**
	 * Update all and save: apply one credit to every
	 * existing photo in one event (0.80.1).
	 *
	 * The screen warns with the photo count and the
	 * plugin's two-step confirm button arms before it
	 * submits. Capability and the event's own nonce come
	 * first here all the same, and the core locks and
	 * rechecks that event, its freeze, fingerprint and
	 * chosen credit before one update. Pending and
	 * approved photos change together or not at all;
	 * order, status and every other event stay exactly
	 * as they were.
	 *
	 * @return void
	 */
	public function update_all_credits() {
		$this->access();

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_update_all_event_gallery_credits_' . $event_id, 'ceam_gallery_update_all_credits_nonce' );

		$fingerprint = isset( $_POST['ceam_gallery_credits_fingerprint'] ) && is_scalar( $_POST['ceam_gallery_credits_fingerprint'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_gallery_credits_fingerprint'] ) ) : '';
		$posted      = isset( $_POST['ceam_gallery_update_all_credit'] ) ? wp_unslash( $_POST['ceam_gallery_update_all_credit'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parse_credit_value() shape-checks and sanitises the credit before a write.
		$result      = $this->update_all_gallery_credits( $event_id, $posted, $fingerprint );
		$message     = isset( $result['error'] ) ? '' : self::updated_all_credits_message( $result['changed'], $result['total'], $result['credit'] );
		$this->leave_credit_change_result( $event_id, $result, $message );
	}

	/**
	 * Approve one pending photo: it joins the public
	 * gallery in the place it already holds in the manual
	 * order (0.80.0). Only the status is written, so
	 * approving a photo can never move it or any other.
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

		$result = $wpdb->update( $tables['event_gallery'], array( 'status' => 'approved' ), array( 'id' => $photo_id, 'event_id' => $event_id ), array( '%s' ), array( '%d', '%d' ) );
		$this->redirect( $event_id, false === $result ? 'photo_error' : 'photo_approved' );
	}

	/**
	 * Remove one photo from its event's gallery. The
	 * attachment itself stays in the Media Library - the
	 * plugin's standing convention for anything that
	 * points at an attachment.
	 *
	 * 0.80.0: one transaction, the event locked first as
	 * an insert or a reorder locks it, so the three take
	 * turns rather than numbering over each other. The
	 * photo is rechecked under the lock, then the
	 * remaining photos are renumbered 1..N in the order
	 * they already showed, so a delete closes its own gap
	 * and moves nothing else. A failure rolls the lot
	 * back, the photo included.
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

		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			$this->redirect( $event_id, 'photo_error' );
		}
		$wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d FOR UPDATE", $event_id ) );
		$current = self::ordered_gallery_photo_ids( $event_id, true );
		if ( ! in_array( $photo_id, $current, true ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( $event_id, 'photo_error' );
		}
		$deleted   = $wpdb->delete( $tables['event_gallery'], array( 'id' => $photo_id, 'event_id' => $event_id ), array( '%d', '%d' ) );
		$remaining = array_values( array_diff( $current, array( $photo_id ) ) );
		if ( 1 !== $deleted || ! self::renumber_gallery_photos( $event_id, $remaining ) || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( $event_id, 'photo_error' );
		}
		$this->redirect( $event_id, 'photo_deleted' );
	}

	/**
	 * Save a dragged photo order for one event (0.80.0).
	 *
	 * The shared reorder shape: the posted order must be
	 * exactly this event's current photos, pending
	 * included, and the fingerprint must still match the
	 * list the page was loaded with. Anything else is
	 * refused plainly rather than guessed at.
	 *
	 * @return void
	 */
	public function reorder_ajax() {
		CEAM_Reorder::ajax_access( self::REORDER_NONCE );
		$scope = $this->begin_gallery_reorder();
		if ( isset( $scope['error'] ) ) {
			CEAM_Reorder::ajax_error( $this->reorder_error_message( $scope['error'] ), $scope['status'] );
		}
		$ordered = CEAM_Reorder::valid_order( CEAM_Reorder::posted_order(), $scope['ids'] );
		if ( null === $ordered ) {
			global $wpdb;
			$wpdb->query( 'ROLLBACK' );
			CEAM_Reorder::ajax_error( $this->reorder_error_message( 'reorder_error' ) );
		}
		if ( ! $this->finish_gallery_reorder( $scope, $ordered ) ) {
			CEAM_Reorder::ajax_error( $this->reorder_error_message( 'reorder_error' ), 500 );
		}
		CEAM_Reorder::ajax_success( CEAM_Reorder::fingerprint( array_map( 'intval', $ordered ) ) );
	}

	/**
	 * Move one photo to a typed position (0.80.0).
	 *
	 * The no-JavaScript, keyboard and phone route, with
	 * exactly the same scope validation as dragging.
	 * Everything between the old and new places shifts;
	 * this is never a swap.
	 *
	 * @return void
	 */
	public function move_photo() {
		$this->access();
		CEAM_Faults::check_admin_referer( self::REORDER_NONCE );
		$scope = $this->begin_gallery_reorder();
		if ( isset( $scope['error'] ) ) {
			$this->redirect( $scope['event_id'], $scope['error'] );
		}
		$ordered = CEAM_Reorder::move( $scope['ids'], CEAM_Reorder::posted_item(), CEAM_Reorder::posted_position() );
		if ( null === $ordered ) {
			global $wpdb;
			$wpdb->query( 'ROLLBACK' );
			$this->redirect( $scope['event_id'], 'reorder_error' );
		}
		if ( ! $this->finish_gallery_reorder( $scope, $ordered ) ) {
			$this->redirect( $scope['event_id'], 'reorder_error' );
		}
		$this->redirect( $scope['event_id'], 'reorder_saved' );
	}

	/**
	 * Validate one reorder request and leave its
	 * transaction open on success (0.80.0).
	 *
	 * The event row and its photo rows are locked, the
	 * event first as an insert or a delete locks it, then
	 * the event, the archive freeze and the fingerprint
	 * of the ordered IDs are all checked against current
	 * records. Nothing outside the posted event is read
	 * into the list, so neither endpoint can move a photo
	 * into another event, and a frozen archived event is
	 * refused here as every other gallery handler refuses
	 * it. On error the transaction has already been
	 * rolled back.
	 *
	 * @return array Scope with event_id and ids, or error,
	 *               status and event_id.
	 */
	private function begin_gallery_reorder() {
		$context  = CEAM_Reorder::context();
		$event_id = isset( $context['event_id'] ) ? absint( $context['event_id'] ) : 0;
		if ( ! $event_id || empty( $context['fingerprint'] ) ) {
			return array(
				'error'    => 'reorder_error',
				'status'   => 400,
				'event_id' => $event_id,
			);
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return array(
				'error'    => 'reorder_error',
				'status'   => 500,
				'event_id' => $event_id,
			);
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d FOR UPDATE", $event_id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array(
				'error'    => 'reorder_error',
				'status'   => 404,
				'event_id' => $event_id,
			);
		}
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array(
				'error'    => 'frozen',
				'status'   => 403,
				'event_id' => $event_id,
			);
		}
		$ids = self::ordered_gallery_photo_ids( $event_id, true );
		if ( ! $ids ) {
			$wpdb->query( 'ROLLBACK' );
			return array(
				'error'    => 'reorder_error',
				'status'   => 400,
				'event_id' => $event_id,
			);
		}
		if ( ! hash_equals( CEAM_Reorder::fingerprint( $ids ), (string) $context['fingerprint'] ) ) {
			$wpdb->query( 'ROLLBACK' );
			return array(
				'error'    => 'reorder_stale',
				'status'   => 409,
				'event_id' => $event_id,
			);
		}
		return array(
			'event_id' => $event_id,
			'ids'      => $ids,
		);
	}

	/**
	 * Renumber a validated gallery 1..N and commit it
	 * (0.80.0).
	 *
	 * @param array $scope   Scope from begin_gallery_reorder().
	 * @param array $ordered Exact photo IDs in final order.
	 * @return bool
	 */
	private function finish_gallery_reorder( $scope, $ordered ) {
		global $wpdb;
		if ( ! self::renumber_gallery_photos( $scope['event_id'], array_map( 'intval', $ordered ) ) || false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		return true;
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
