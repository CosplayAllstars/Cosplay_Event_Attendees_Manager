<?php
/**
 * Event files: documents attached to an event, who may
 * open them, and the log of who did (0.44.0).
 *
 * The owner's decisions (2026-12-09): an event can carry
 * files (information packs, site plans and the like); a
 * file is available ONLY to members registered for that
 * event, unless a flag on the individual file makes it
 * available to ALL members; and every view of a file is
 * logged - who opened it, and when.
 *
 * Files themselves live in the WordPress Media Library,
 * as every image in this plugin does: an event file row
 * points at an attachment, and deleting the row never
 * deletes the attachment. Delivery is through this
 * class's admin-post endpoint, never the raw media URL,
 * so the access check and the view log cannot be
 * bypassed by a copied link.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Event_Files {

	/**
	 * Register hooks: the admin screen and its handlers,
	 * and the member download endpoint.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_save_event_file', array( $this, 'save_file' ) );
		add_action( 'admin_post_ceam_delete_event_file', array( $this, 'delete_file' ) );
		add_action( 'admin_post_ceam_download_event_file', array( $this, 'download_file' ) );
	}

	/**
	 * Register the Event files submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Event files', 'cosplay-event-attendees-manager' ),
			__( 'Event files', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-event-files',
			array( $this, 'render_page' )
		);
	}

	/**
	 * The shared admin gate: capability, then a ready
	 * database (the Event Fields screen's pattern).
	 *
	 * @return void
	 */
	private function access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to manage event files.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The CEAM database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	// ---------------------------------------------------------------
	// The access rule (shared by the endpoint and the displays)
	// ---------------------------------------------------------------

	/**
	 * Whether a member counts as registered for an event.
	 *
	 * The plugin's own definition, the one the
	 * registration form reads its existing registrations
	 * by: a registrations row for this event and member
	 * with the status 'confirmed' or 'pending_approval'.
	 * A withdrawn registration does not count.
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  User ID.
	 * @return bool
	 */
	public static function user_is_registered( $event_id, $user_id ) {
		if ( ! $event_id || ! $user_id ) {
			return false;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$found  = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d AND status IN ('confirmed','pending_approval') LIMIT 1",
				$event_id,
				$user_id
			)
		);
		return ! empty( $found );
	}

	/**
	 * Whether a member may open one file: its all-members
	 * flag is set, or the member is registered for the
	 * file's event.
	 *
	 * @param object $file Event file row.
	 * @param int    $user_id User ID.
	 * @return bool
	 */
	public static function user_can_access_file( $file, $user_id ) {
		if ( ! $file || ! $user_id ) {
			return false;
		}
		if ( ! empty( $file->all_members ) ) {
			return true;
		}
		return self::user_is_registered( (int) $file->event_id, $user_id );
	}

	/**
	 * The files of one event that a member may open, in
	 * title order: all of them when the member is
	 * registered for the event, only the all-members
	 * files when they are not.
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  User ID.
	 * @return array File rows (empty when none are accessible).
	 */
	public static function get_accessible_files( $event_id, $user_id ) {
		if ( ! $event_id || ! $user_id ) {
			return array();
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return array();
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		if ( self::user_is_registered( $event_id, $user_id ) ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$tables['event_files']} WHERE event_id = %d ORDER BY title ASC, id ASC",
					$event_id
				)
			);
		}
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$tables['event_files']} WHERE event_id = %d AND all_members = 1 ORDER BY title ASC, id ASC",
				$event_id
			)
		);
	}

	/**
	 * The delivery endpoint's address for one file. This
	 * is the only address member-facing markup ever
	 * carries for a file: the raw media URL is never
	 * printed, so a file cannot be reached around the
	 * access check and the view log.
	 *
	 * @param int $file_id Event file ID.
	 * @return string URL.
	 */
	public static function file_download_url( $file_id ) {
		return admin_url( 'admin-post.php?action=ceam_download_event_file&file_id=' . absint( $file_id ) );
	}

	/**
	 * The shared member-facing "Event files" list for one
	 * event: a heading and one link per file the member
	 * may open, and an empty string when they may open
	 * none (or are logged out). Used by the Event
	 * Registration list and by My Event Registrations, so
	 * the two surfaces cannot drift.
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  User ID.
	 * @return string HTML (possibly empty).
	 */
	public static function render_event_files_for_member( $event_id, $user_id ) {
		if ( ! $user_id || ! is_user_logged_in() ) {
			return '';
		}
		$files = self::get_accessible_files( $event_id, $user_id );
		if ( empty( $files ) ) {
			return '';
		}
		$out  = '<div class="ceam-event-files"><h4 class="ceam-event-files-title">' . esc_html__( 'Event files', 'cosplay-event-attendees-manager' ) . '</h4><ul class="ceam-event-files-list">';
		foreach ( $files as $file ) {
			$out .= '<li><a href="' . esc_url( self::file_download_url( (int) $file->id ) ) . '">' . esc_html( $file->title ) . '</a></li>';
		}
		$out .= '</ul></div>';
		return $out;
	}

	// ---------------------------------------------------------------
	// Delivery
	// ---------------------------------------------------------------

	/**
	 * Deliver one file to a member (the admin-post
	 * endpoint every file link points at).
	 *
	 * The checks, in order: the member is logged in (a
	 * logged-out request never reaches this handler -
	 * no nopriv action is registered, so WordPress
	 * answers it itself); the database is ready; the
	 * file exists; and the member may open it - its
	 * all-members flag, or a registration for its event.
	 * Only then is the view logged (file, member, now)
	 * and the attachment streamed with its own content
	 * type as a download. No nonce: the link is a read,
	 * its authority is the access check itself, and the
	 * only side effect is the view log entry the brief
	 * requires.
	 *
	 * @return void
	 */
	public function download_file() {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-006', __( 'Please log in to open event files.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Event files are unavailable.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		$file_id = isset( $_GET['file_id'] ) ? absint( $_GET['file_id'] ) : 0;

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$file   = $file_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['event_files']} WHERE id = %d", $file_id ) ) : null;
		if ( ! $file ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-FILE-001', __( 'That file could not be found.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		$user_id = get_current_user_id();
		if ( ! self::user_can_access_file( $file, $user_id ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-FILE-002', __( 'You do not have access to this file. Event files are available to members registered for the event, unless a file is marked as available to all members.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		$attachment_id = (int) $file->attachment_id;
		$path          = $attachment_id ? get_attached_file( $attachment_id ) : '';
		if ( ! $path || ! file_exists( $path ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-FILE-003', __( 'That file is no longer available. Please contact an administrator.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		// The view is logged before the file is streamed,
		// so a delivery that starts is a delivery counted.
		$wpdb->insert(
			$tables['event_file_views'],
			array(
				'file_id'   => (int) $file->id,
				'user_id'   => $user_id,
				'viewed_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s' )
		);

		$mime = get_post_mime_type( $attachment_id );
		if ( ! $mime ) {
			$mime = 'application/octet-stream';
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . wp_basename( $path ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming an attachment this endpoint has authorised.
		exit;
	}

	// ---------------------------------------------------------------
	// Admin screen
	// ---------------------------------------------------------------

	/**
	 * Render the Event files screen: an event picker,
	 * then that event's add/edit form, its file list, and
	 * (when one is chosen) a file's view log. The shape
	 * follows the Registration questions screen - one
	 * event at a time, chosen from a dropdown - with the
	 * Events list carrying a Files link per event, as it
	 * carries Manage activities.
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

		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;
		$edit    = ( $edit_id && $event_id ) ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['event_files']} WHERE id = %d AND event_id = %d", $edit_id, $event_id ) ) : null;

		$files = $event_id ? $wpdb->get_results(
			$wpdb->prepare(
				"SELECT f.*, (SELECT COUNT(*) FROM {$tables['event_file_views']} v WHERE v.file_id = f.id) AS view_count FROM {$tables['event_files']} f WHERE f.event_id = %d ORDER BY f.title ASC, f.id ASC",
				$event_id
			)
		) : array();

		$view_file = null;
		$views     = array();
		$view_total = 0;
		$view_id   = isset( $_GET['view_file'] ) ? absint( $_GET['view_file'] ) : 0;
		if ( $view_id && $event_id ) {
			$view_file = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['event_files']} WHERE id = %d AND event_id = %d", $view_id, $event_id ) );
			if ( $view_file ) {
				$view_total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['event_file_views']} WHERE file_id = %d", $view_id ) );
				$views      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_file_views']} WHERE file_id = %d ORDER BY viewed_at DESC, id DESC LIMIT 100", $view_id ) );
			}
		}

		$message = isset( $_GET['ceam_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_message'] ) ) : '';

		wp_enqueue_style( 'ceam-admin' );
		wp_enqueue_media();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Event files', 'cosplay-event-attendees-manager' ); ?></h1>

			<?php if ( 'file_saved' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'File saved.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'file_deleted' === $message ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'File removed from the event, together with its view log. The file itself stays in the Media Library.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'file_error' === $message ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-FILE-004', __( 'The file could not be saved. Choose a file from the Media Library and try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $events ) : ?>
				<p><?php esc_html_e( 'Create an event before adding files to it.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php else : ?>
				<form method="get">
					<input type="hidden" name="page" value="ceam-event-files">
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

				<?php if ( $view_file ) : ?>
					<h2><?php echo esc_html( sprintf( /* translators: %s: file title. */ __( 'Views of "%s"', 'cosplay-event-attendees-manager' ), $view_file->title ) ); ?></h2>
					<p>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-event-files&event_id=' . $event_id ) ); ?>"><?php esc_html_e( 'Back to the event\'s files', 'cosplay-event-attendees-manager' ); ?></a>
					</p>
					<p><?php echo esc_html( sprintf( /* translators: %d: total number of recorded views. */ __( '%d view(s) recorded in total.', 'cosplay-event-attendees-manager' ), $view_total ) ); ?><?php if ( $view_total > count( $views ) ) : ?> <?php echo esc_html( sprintf( /* translators: %d: number of views listed below. */ __( 'Showing the %d most recent.', 'cosplay-event-attendees-manager' ), count( $views ) ) ); ?><?php endif; ?></p>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Viewed', 'cosplay-event-attendees-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $views ) ) : ?>
								<tr><td colspan="2"><?php esc_html_e( 'Nobody has viewed this file yet.', 'cosplay-event-attendees-manager' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $views as $view ) : ?>
									<tr>
										<td><?php echo esc_html( $this->member_name( (int) $view->user_id ) ); ?></td>
										<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $view->viewed_at ) ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				<?php else : ?>
					<?php if ( ! $frozen ) : ?>
						<h2><?php echo $edit ? esc_html__( 'Edit file', 'cosplay-event-attendees-manager' ) : esc_html__( 'Add a file', 'cosplay-event-attendees-manager' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="ceam_save_event_file">
							<input type="hidden" name="event_id" value="<?php echo esc_attr( $event_id ); ?>">
							<input type="hidden" name="file_id" value="<?php echo esc_attr( $edit ? $edit->id : 0 ); ?>">
							<?php wp_nonce_field( 'ceam_save_event_file_' . $event_id, 'ceam_file_nonce' ); ?>
							<table class="form-table" role="presentation">
								<tr>
									<th scope="row"><?php esc_html_e( 'File', 'cosplay-event-attendees-manager' ); ?></th>
									<td>
										<div class="ceam-event-file-picker">
											<input type="hidden" class="ceam-event-file-attachment-id" name="attachment_id" value="<?php echo esc_attr( $edit ? $edit->attachment_id : 0 ); ?>">
											<span class="ceam-event-file-preview"><?php echo esc_html( $edit ? $this->attachment_label( (int) $edit->attachment_id ) : '' ); ?></span>
											<button type="button" class="button ceam-event-file-select"><?php esc_html_e( 'Select file', 'cosplay-event-attendees-manager' ); ?></button>
											<p class="description"><?php esc_html_e( 'Choose a file from the Media Library, or upload a new one there. The file stays in the Media Library if it is removed from this event.', 'cosplay-event-attendees-manager' ); ?></p>
										</div>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="ceam-event-file-title"><?php esc_html_e( 'Title', 'cosplay-event-attendees-manager' ); ?></label></th>
									<td>
										<input type="text" class="regular-text" id="ceam-event-file-title" name="title" maxlength="200" value="<?php echo esc_attr( $edit ? $edit->title : '' ); ?>">
										<p class="description"><?php esc_html_e( 'What members see in the Event files list. Leave empty to use the file\'s own title.', 'cosplay-event-attendees-manager' ); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Availability', 'cosplay-event-attendees-manager' ); ?></th>
									<td><label><input type="checkbox" name="all_members" value="1" <?php checked( $edit ? $edit->all_members : 0, 1 ); ?>> <?php esc_html_e( 'Available to all members', 'cosplay-event-attendees-manager' ); ?></label>
									<p class="description"><?php esc_html_e( 'Unticked, only members registered for this event can open the file. Ticked, any logged-in member can.', 'cosplay-event-attendees-manager' ); ?></p></td>
								</tr>
							</table>
							<?php submit_button( $edit ? __( 'Update file', 'cosplay-event-attendees-manager' ) : __( 'Add file', 'cosplay-event-attendees-manager' ) ); ?>
							<?php if ( $edit ) : ?>
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-event-files&event_id=' . $event_id ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a>
							<?php endif; ?>
						</form>
					<?php endif; ?>

					<hr>
					<h2><?php esc_html_e( 'Files for this event', 'cosplay-event-attendees-manager' ); ?></h2>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'File', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Available to', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Views', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Added by', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Added', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $files ) ) : ?>
								<tr><td colspan="6"><?php esc_html_e( 'No files have been added to this event yet.', 'cosplay-event-attendees-manager' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $files as $file ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $file->title ); ?></strong><br><small><?php echo esc_html( $this->attachment_label( (int) $file->attachment_id ) ); ?></small></td>
										<td><?php echo ! empty( $file->all_members ) ? esc_html__( 'All members', 'cosplay-event-attendees-manager' ) : esc_html__( 'Registered members only', 'cosplay-event-attendees-manager' ); ?></td>
										<td><?php echo absint( $file->view_count ); ?></td>
										<td><?php echo esc_html( $this->member_name( (int) $file->uploaded_by ) ); ?></td>
										<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $file->created_at ) ) ); ?></td>
										<td>
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-event-files&event_id=' . $event_id . '&view_file=' . absint( $file->id ) ) ); ?>"><?php esc_html_e( 'View log', 'cosplay-event-attendees-manager' ); ?></a>
											<?php if ( ! $frozen ) : ?>
												|
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-event-files&event_id=' . $event_id . '&edit=' . absint( $file->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a>
												|
												<a class="ceam-confirm-link" data-ceam-confirm-label="<?php esc_attr_e( 'Confirm remove file & its view log?', 'cosplay-event-attendees-manager' ); ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ceam_delete_event_file&file_id=' . absint( $file->id ) . '&event_id=' . $event_id ), 'ceam_delete_event_file_' . absint( $file->id ) ) ); ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>
			<script>document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>
			<?php $this->media_script(); ?>
		</div>
		<?php
	}

	/**
	 * Add a file to an event, or save an existing file's
	 * attachment, title and availability flag.
	 *
	 * @return void
	 */
	public function save_file() {
		$this->access();

		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_save_event_file_' . $event_id, 'ceam_file_nonce' );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();

		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['events']} WHERE id = %d", $event_id ) ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Invalid event.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		// A frozen archived event's files cannot be
		// changed, as its questions cannot (0.26.0 rule).
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			wp_die( esc_html( CEAM_Archive::frozen_message() ) );
		}

		$file_id       = isset( $_POST['file_id'] ) ? absint( $_POST['file_id'] ) : 0;
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$title         = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$all_members   = isset( $_POST['all_members'] ) ? 1 : 0;

		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			$this->redirect( $event_id, 'file_error' );
		}
		if ( $file_id && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['event_files']} WHERE id = %d AND event_id = %d", $file_id, $event_id ) ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-FILE-005', __( 'File not found for this event.', 'cosplay-event-attendees-manager' ) ) ) );
		}

		// The title defaults to the attachment's own
		// title, and to its filename when it has none.
		if ( '' === $title ) {
			$title = get_the_title( $attachment_id );
		}
		if ( '' === $title ) {
			$path  = get_attached_file( $attachment_id );
			$title = $path ? wp_basename( $path ) : __( 'Event file', 'cosplay-event-attendees-manager' );
		}

		$data = array(
			'attachment_id' => $attachment_id,
			'title'         => $title,
			'all_members'   => $all_members,
		);

		if ( $file_id ) {
			$result = $wpdb->update( $tables['event_files'], $data, array( 'id' => $file_id, 'event_id' => $event_id ), array( '%d', '%s', '%d' ), array( '%d', '%d' ) );
		} else {
			$data['event_id']    = $event_id;
			$data['uploaded_by'] = get_current_user_id();
			$data['created_at']  = current_time( 'mysql' );
			$result              = $wpdb->insert( $tables['event_files'], $data, array( '%d', '%s', '%d', '%d', '%d', '%s' ) );
		}

		if ( false === $result ) {
			$this->redirect( $event_id, 'file_error' );
		}
		$this->redirect( $event_id, 'file_saved' );
	}

	/**
	 * Remove one file from its event, together with its
	 * view log. The attachment itself stays in the Media
	 * Library - the plugin's standing convention for
	 * anything that points at an attachment.
	 *
	 * @return void
	 */
	public function delete_file() {
		$this->access();

		$file_id  = isset( $_GET['file_id'] ) ? absint( $_GET['file_id'] ) : 0;
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_delete_event_file_' . $file_id );

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$file   = $file_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['event_files']} WHERE id = %d", $file_id ) ) : null;
		if ( ! $file ) {
			$this->redirect( $event_id, 'file_error' );
		}
		$event_id = (int) $file->event_id;
		if ( CEAM_Archive::event_is_frozen( $event_id ) ) {
			wp_die( esc_html( CEAM_Archive::frozen_message() ) );
		}

		$wpdb->query( 'START TRANSACTION' );
		$ok = false !== $wpdb->delete( $tables['event_file_views'], array( 'file_id' => $file_id ), array( '%d' ) );
		$ok = false !== $wpdb->delete( $tables['event_files'], array( 'id' => $file_id ), array( '%d' ) ) && $ok;
		if ( $ok ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		$this->redirect( $event_id, $ok ? 'file_deleted' : 'file_error' );
	}

	/**
	 * A member's display name for the admin lists, with
	 * a plain fallback for an account that no longer
	 * exists (its view rows are kept).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function member_name( $user_id ) {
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
	 * How an attachment reads in the admin lists: its
	 * filename, which is what an admin recognises a
	 * document by.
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
	 * The media-library picker script for the file field:
	 * one wp.media frame per click, aimed at the field
	 * the button belongs to - the Awards icon picker's
	 * pattern, without its image-only library filter
	 * (event files are documents). Choosing a file fills
	 * the preview with its filename and, while the title
	 * box is still empty, its title.
	 *
	 * @return void
	 */
	private function media_script() {
		echo '<script>document.addEventListener("click",function(e){var btn=e.target.closest(".ceam-event-file-select");if(!btn){return;}e.preventDefault();if(typeof wp==="undefined"||!wp.media)return;var field=btn.closest(".ceam-event-file-picker");var frame=wp.media({title:' . wp_json_encode( __( 'Select an event file', 'cosplay-event-attendees-manager' ) ) . ',button:{text:' . wp_json_encode( __( 'Use this file', 'cosplay-event-attendees-manager' ) ) . '},multiple:false});frame.on("select",function(){var att=frame.state().get("selection").first().toJSON();field.querySelector(".ceam-event-file-attachment-id").value=att.id;field.querySelector(".ceam-event-file-preview").textContent=att.filename||"";var title=document.getElementById("ceam-event-file-title");if(title&&!title.value){title.value=att.title||att.filename||"";}});frame.open();});</script>';
	}

	/**
	 * Redirect back to the Event files screen.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $message  Message key.
	 * @return void
	 */
	private function redirect( $event_id, $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'ceam-event-files',
					'event_id'     => $event_id,
					'ceam_message' => $message,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
