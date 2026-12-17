<?php
/**
 * Member awards (0.33.0).
 *
 * The awards scheme Simon settled on 2026-12-08: award types an
 * administrator defines (a label and an optional icon), given to
 * members as tick boxes, plus a per-member "Worthing Carnivals
 * Attended" count. Awards are public: they show on the member's
 * public profile page, on their own My Profile view, and through
 * the [ceam_my_awards] shortcode (built for the bottom of the
 * members sidebar pattern, where a member sees their own awards).
 *
 * Storage follows the option-held pattern of the 0.31.0 template
 * change log and the 0.32.0 mailshot records - no new table, so
 * the schema stays 0.9.0:
 *
 * - Award type definitions are one option (key => label + icon
 *   attachment ID). The owner's starter set of twelve types is
 *   seeded when the definitions are first created: Founding
 *   Member, Long Service, Event Team, Spotter, the 10 / 25 / 50
 *   Events milestones, Fundraiser, Maker, Photographer, Helping
 *   Hand and Dino Approved. Seeding happens once, at first use - a
 *   type an administrator later deletes is not seeded back. The
 *   keys are stable: renaming a type changes only its label, and
 *   the CSV import matches the two types it covers (founding and
 *   long service) by key, never by label. The milestone and
 *   other starter types are awarded by tick box only; nothing
 *   awards them automatically.
 * - The awards a member holds are a user-meta array of type keys;
 *   the carnival count is a separate integer user meta.
 *
 * The types are data, not settings: they are managed on this
 * class's own Awards screen, not on the Settings screen.
 *
 * Since 0.48.0 the Awards screen can reorder the types with the
 * shared CEAM_Reorder controls. The order is the definition
 * order in the same option, so no new storage is needed and the
 * database version is unchanged: a reorder rebuilds the
 * definitions in the final key order, leaving every key, label,
 * icon and member's stored award keys untouched. A new type is
 * still appended at the end.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Awards {

	/** Option holding the award type definitions: key => array( label, icon_id ). */
	const TYPES_OPTION = 'ceam_award_types';

	/** User-meta key holding the award type keys a member holds (an array). */
	const AWARDS_META = 'ceam_awards';

	/** User-meta key holding a member's Worthing Carnivals Attended count. */
	const CARNIVALS_META = 'ceam_carnivals_attended';

	/** Option holding the latest awards CSV import report (plain text). */
	const REPORT_OPTION = 'ceam_awards_import_report';

	/** How many report lines the import keeps before summarising the rest. */
	const REPORT_LINE_LIMIT = 50;

	/** Stable key of the seeded Founding Member award type. */
	const FOUNDING_KEY = 'founding_member';

	/** Stable key of the seeded Long Service award type. */
	const LONG_SERVICE_KEY = 'long_service';

	/**
	 * Register the Awards screen, its handlers and the
	 * [ceam_my_awards] shortcode.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_ceam_awards_save_type', array( $this, 'handle_save_type' ) );
		add_action( 'admin_post_ceam_awards_delete_type', array( $this, 'handle_delete_type' ) );
		add_action( 'admin_post_ceam_awards_import_csv', array( $this, 'handle_import_csv' ) );
		add_action( 'wp_ajax_ceam_awards_reorder_types', array( $this, 'handle_reorder_types_ajax' ) );
		add_action( 'admin_post_ceam_awards_move_type', array( $this, 'handle_move_type' ) );
		add_shortcode( 'ceam_my_awards', array( $this, 'render_my_awards' ) );
	}

	/**
	 * Add the Awards screen under Event Attendees.
	 *
	 * @return void
	 */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Awards', 'cosplay-event-attendees-manager' ), __( 'Awards', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-awards', array( $this, 'render' ) );
	}

	// ---------------------------------------------------------------
	// Award types
	// ---------------------------------------------------------------

	/**
	 * The seeded award types, written when the definitions are
	 * first created: the owner's full starter set (2026-12-09).
	 * Every seeded type starts with no icon.
	 *
	 * @return array Key => array( label, icon_id ).
	 */
	private static function default_types() {
		$labels = array(
			self::FOUNDING_KEY     => __( 'Founding Member', 'cosplay-event-attendees-manager' ),
			self::LONG_SERVICE_KEY => __( 'Long Service', 'cosplay-event-attendees-manager' ),
			'event_team'           => __( 'Event Team', 'cosplay-event-attendees-manager' ),
			'spotter'              => __( 'Spotter', 'cosplay-event-attendees-manager' ),
			'events_10'            => __( '10 Events', 'cosplay-event-attendees-manager' ),
			'events_25'            => __( '25 Events', 'cosplay-event-attendees-manager' ),
			'events_50'            => __( '50 Events', 'cosplay-event-attendees-manager' ),
			'fundraiser'           => __( 'Fundraiser', 'cosplay-event-attendees-manager' ),
			'maker'                => __( 'Maker', 'cosplay-event-attendees-manager' ),
			'photographer'         => __( 'Photographer', 'cosplay-event-attendees-manager' ),
			'helping_hand'         => __( 'Helping Hand', 'cosplay-event-attendees-manager' ),
			'dino_approved'        => __( 'Dino Approved', 'cosplay-event-attendees-manager' ),
		);
		$types = array();
		foreach ( $labels as $key => $label ) {
			$types[ $key ] = array( 'label' => $label, 'icon_id' => 0 );
		}
		return $types;
	}

	/**
	 * All award type definitions, in display order.
	 *
	 * The first read seeds the twelve starter types. Seeding keys
	 * off the option being absent entirely: if an administrator
	 * later deletes a type (or every type), the stored definitions
	 * are respected and nothing is seeded again.
	 *
	 * @return array Key => array( label, icon_id ).
	 */
	public static function get_types() {
		$stored = get_option( self::TYPES_OPTION, null );
		if ( null === $stored ) {
			$types = self::default_types();
			update_option( self::TYPES_OPTION, $types );
			return $types;
		}
		$types = array();
		if ( is_array( $stored ) ) {
			foreach ( $stored as $key => $type ) {
				$key = sanitize_key( $key );
				if ( '' === $key || ! is_array( $type ) ) {
					continue;
				}
				$label = isset( $type['label'] ) ? (string) $type['label'] : '';
				if ( '' === $label ) {
					continue;
				}
				$types[ $key ] = array(
					'label'   => $label,
					'icon_id' => isset( $type['icon_id'] ) ? absint( $type['icon_id'] ) : 0,
				);
			}
		}
		return $types;
	}

	/**
	 * How many members currently hold an award type.
	 *
	 * @param string $key Award type key.
	 * @return int
	 */
	public static function count_holders( $key ) {
		global $wpdb;
		$values = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", self::AWARDS_META ) );
		$count  = 0;
		foreach ( (array) $values as $value ) {
			$held = maybe_unserialize( $value );
			if ( is_array( $held ) && in_array( $key, $held, true ) ) {
				++$count;
			}
		}
		return $count;
	}

	// ---------------------------------------------------------------
	// Per-member awards
	// ---------------------------------------------------------------

	/**
	 * The award type keys a member holds, in definition order.
	 *
	 * Keys whose type has been deleted drop out here, so a stale
	 * stored key can never render.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array List of award type keys.
	 */
	public static function get_member_award_keys( $user_id ) {
		$stored = get_user_meta( $user_id, self::AWARDS_META, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$held = array();
		foreach ( array_keys( self::get_types() ) as $key ) {
			if ( in_array( $key, $stored, true ) ) {
				$held[] = $key;
			}
		}
		return $held;
	}

	/**
	 * Set the award types a member holds.
	 *
	 * Only keys of currently defined types are stored, in
	 * definition order, so the stored array is always renderable
	 * exactly as get_member_award_keys() returns it.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $keys    Award type keys to hold.
	 * @return void
	 */
	public static function set_member_awards( $user_id, $keys ) {
		$held = array();
		foreach ( array_keys( self::get_types() ) as $key ) {
			if ( in_array( $key, (array) $keys, true ) ) {
				$held[] = $key;
			}
		}
		update_user_meta( $user_id, self::AWARDS_META, $held );
	}

	/**
	 * A member's Worthing Carnivals Attended count (0 when unset).
	 *
	 * @param int $user_id WordPress user ID.
	 * @return int
	 */
	public static function get_carnivals_attended( $user_id ) {
		return absint( get_user_meta( $user_id, self::CARNIVALS_META, true ) );
	}

	// ---------------------------------------------------------------
	// Display
	// ---------------------------------------------------------------

	/**
	 * One member's awards as an HTML section.
	 *
	 * The single renderer behind every display surface - the
	 * public member detail page, the member's own My Profile view
	 * and the [ceam_my_awards] shortcode - so the format cannot
	 * drift between them. Since 0.33.1 an award with an icon
	 * renders as the icon alone (the owner's request): the name
	 * rides in a tooltip span the stylesheet reveals on hover and
	 * on focus, and the badge itself is keyboard-focusable with
	 * the name as its aria-label, so touch and screen-reader users
	 * get the name too. An award whose type has no icon keeps its
	 * label as plain text - icon-only rendering would make it
	 * invisible. Then "Worthing Carnivals Attended: N" as text
	 * when the count is above zero. A member with no awards and
	 * no count renders nothing at all.
	 *
	 * The caller passes a context. The default, 'profile', is
	 * the member detail page and My Profile behaviour shipped
	 * in 0.33.1: the badges in a wrapping row at 40px. The
	 * 'sidebar' context (passed by the [ceam_my_awards]
	 * shortcode since 0.33.2) adds the ceam-awards-compact
	 * modifier class to the section, whose stylesheet rules
	 * lay the same badges out as a compact grid - four to five
	 * per row at sidebar widths, slightly smaller - so a
	 * member with many awards gets a short block at the bottom
	 * of the sidebar rather than a long column. The markup is
	 * identical in both contexts; only the section class
	 * differs, so the tooltips and the text fallback behave
	 * the same way in the grid as in the row.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $context 'profile' (default) or 'sidebar'.
	 * @return string HTML, or '' when there is nothing to show.
	 */
	public static function render_awards_section( $user_id, $context = 'profile' ) {
		$user_id = (int) $user_id;
		if ( ! $user_id ) {
			return '';
		}
		$types = self::get_types();
		$held  = self::get_member_award_keys( $user_id );
		$count = self::get_carnivals_attended( $user_id );
		if ( ! $held && ! $count ) {
			return '';
		}
		$section_class = 'sidebar' === $context ? 'ceam-awards ceam-awards-compact' : 'ceam-awards';
		$out = '<section class="' . $section_class . '"><h3>' . esc_html__( 'Awards', 'cosplay-event-attendees-manager' ) . '</h3>';
		if ( $held ) {
			$out .= '<ul class="ceam-awards-list">';
			foreach ( $held as $key ) {
				$label = $types[ $key ]['label'];
				if ( ! empty( $types[ $key ]['icon_id'] ) ) {
					$out .= '<li class="ceam-award ceam-award-badge" tabindex="0" aria-label="' . esc_attr( $label ) . '">';
					$out .= wp_get_attachment_image( $types[ $key ]['icon_id'], array( 40, 40 ), false, array( 'class' => 'ceam-award-icon', 'alt' => '' ) );
					$out .= '<span class="ceam-award-tip" aria-hidden="true">' . esc_html( $label ) . '</span></li>';
				} else {
					$out .= '<li class="ceam-award"><span class="ceam-award-label">' . esc_html( $label ) . '</span></li>';
				}
			}
			$out .= '</ul>';
		}
		if ( $count ) {
			// translators: %s: number of Worthing Carnivals the member has attended.
			$out .= '<p class="ceam-awards-carnivals">' . esc_html( sprintf( __( 'Worthing Carnivals Attended: %s', 'cosplay-event-attendees-manager' ), number_format_i18n( $count ) ) ) . '</p>';
		}
		$out .= '</section>';
		return $out;
	}

	/**
	 * The [ceam_my_awards] shortcode: the logged-in member's own
	 * awards, in the shared format.
	 *
	 * Built for the bottom of the members sidebar pattern. Logged
	 * out it renders nothing (the sidebar is member furniture; a
	 * login prompt there would be noise), and a member with no
	 * awards renders nothing either. It passes the 'sidebar'
	 * context, so the badges render in the compact grid
	 * (0.33.2) rather than the profile row.
	 *
	 * @return string
	 */
	public function render_my_awards() {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		wp_enqueue_style( 'ceam-public' );
		return self::render_awards_section( get_current_user_id(), 'sidebar' );
	}

	// ---------------------------------------------------------------
	// Awards screen
	// ---------------------------------------------------------------

	/**
	 * Notice text for a message key.
	 *
	 * @param string $key Message key from the URL.
	 * @return string
	 */
	private function message( $key ) {
		$messages = array(
			'type_saved'     => __( 'Award type saved.', 'cosplay-event-attendees-manager' ),
			'type_added'     => __( 'Award type added. You can now tick it for members on their Members screen record.', 'cosplay-event-attendees-manager' ),
			'type_deleted'   => __( 'Award type deleted, and removed from every member who held it.', 'cosplay-event-attendees-manager' ),
			'type_invalid'   => CEAM_Faults::tag( 'CEAM-AWARD-001', __( 'That award type could not be saved. An award type needs a name.', 'cosplay-event-attendees-manager' ) ),
			'type_not_found' => CEAM_Faults::tag( 'CEAM-AWARD-002', __( 'That award type no longer exists.', 'cosplay-event-attendees-manager' ) ),
			'imported'       => __( 'Awards import completed. Review the import report below.', 'cosplay-event-attendees-manager' ),
			'bad_file'       => CEAM_Faults::tag( 'CEAM-AWARD-003', __( 'The CSV file could not be read or its headers were invalid. Nothing was imported.', 'cosplay-event-attendees-manager' ) ),
			'file_too_large' => CEAM_Faults::tag( 'CEAM-AWARD-004', __( 'The CSV file is larger than the 5 MB import limit. Nothing was imported.', 'cosplay-event-attendees-manager' ) ),
			'order_saved'    => __( 'Award type order saved.', 'cosplay-event-attendees-manager' ),
			'order_stale'    => CEAM_Faults::tag( 'CEAM-AWARD-005', __( 'The award types have changed since this page was loaded, so the order was not changed. Please try again.', 'cosplay-event-attendees-manager' ) ),
		);
		return isset( $messages[ $key ] ) ? $messages[ $key ] : '';
	}

	/**
	 * Redirect back to the Awards screen with a message.
	 *
	 * @param string $key Message key.
	 * @return void
	 */
	private function redirect( $key ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-awards', 'ceam_awards_message' => $key ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Capability + nonce + database gate for the handlers,
	 * following the catalogue tools' shape.
	 *
	 * @param string $nonce_action Nonce action to verify.
	 * @return void
	 */
	private function access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( $nonce_action );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	/**
	 * Render the Awards screen: the type manager, then the CSV
	 * import. A delete request swaps the type manager for that
	 * type's confirmation, in the Members screen's pattern.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Reorder::enqueue();
		wp_enqueue_media();
		$msg   = isset( $_GET['ceam_awards_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_awards_message'] ) ) : '';
		$types = self::get_types();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Awards', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( $msg && $this->message( $msg ) ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $this->message( $msg ) ); ?></p></div>
			<?php endif; ?>
			<?php
			$delete_key = isset( $_GET['ceam_award_delete'] ) ? sanitize_key( wp_unslash( $_GET['ceam_award_delete'] ) ) : '';
			if ( '' !== $delete_key && isset( $types[ $delete_key ] ) ) {
				$this->render_delete_confirm( $delete_key, $types[ $delete_key ] );
			} else {
				$this->render_type_manager( $types );
			}
			?>
			<hr>
			<h2><?php esc_html_e( 'Import awards from a CSV', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'CSV headers: Name, Email, Founding, Long Service, Carnivals. Each row is matched to a member account first by email address, then by name. A matched row sets that member\'s Founding Member and Long Service awards from the row (Y or 1 means they hold it; anything else, including blank, means they do not), and sets their Worthing Carnivals Attended count when the Carnivals cell holds a number - a blank Carnivals cell leaves the count unchanged. The import covers those two award types only; awards of any other type a member holds are untouched.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_awards_import_csv">
				<?php wp_nonce_field( 'ceam_awards_import_csv' ); ?>
				<input type="file" name="ceam_awards_csv" accept=".csv,text/csv" required>
				<?php submit_button( __( 'Import CSV', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php $report = get_option( self::REPORT_OPTION ); if ( $report ) : ?>
				<div class="notice notice-info inline"><p><?php echo nl2br( esc_html( $report ) ); ?></p></div>
			<?php endif; ?>
		</div>
		<?php
		$this->media_script();
	}

	/**
	 * The award type manager: one edit block per type, then the
	 * add form.
	 *
	 * The existing types are the direct items of one shared
	 * reorder list, identified by their stable award keys. Each
	 * block carries the shared reorder controls (whose position
	 * form is its own form) above that type's edit form, so the
	 * two forms are siblings and never nested. The context
	 * fingerprint is of the current ordered keys, so a page left
	 * open while the types change is refused rather than
	 * overwriting the newer list.
	 *
	 * @param array $types Award type definitions.
	 * @return void
	 */
	private function render_type_manager( $types ) {
		$context = array( 'fingerprint' => CEAM_Reorder::fingerprint( array_keys( $types ) ) );
		?>
		<p><?php esc_html_e( 'Award types are shown on a member\'s profile with their icon, and are given to members as tick boxes on their record on the Members screen. Renaming a type changes only its label - members keep the award.', 'cosplay-event-attendees-manager' ); ?></p>
		<h2><?php esc_html_e( 'Award types', 'cosplay-event-attendees-manager' ); ?></h2>
		<?php if ( ! $types ) : ?>
			<p><?php esc_html_e( 'No award types are defined. Add the first one below.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Drag a type by its handle, or enter its position and choose Move, to change the order awards are shown in.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php echo CEAM_Reorder::status( 'ceam-awards-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status line HTML built with escaped values in CEAM_Reorder. ?>
			<div class="ceam-reorder-list"<?php echo CEAM_Reorder::list_attributes( 'ceam_awards_reorder_types', 'ceam_awards_reorder_types', $context, 'ceam-awards-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped in CEAM_Reorder. ?>>
			<?php $position = 0; ?>
			<?php foreach ( $types as $key => $type ) : ?>
				<?php ++$position; ?>
				<div class="ceam-reorder-item ceam-award-type-block" data-ceam-reorder-id="<?php echo esc_attr( $key ); ?>">
				<h3><?php echo esc_html( $type['label'] ); ?></h3>
				<?php
				echo CEAM_Reorder::controls( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls HTML built with escaped values in CEAM_Reorder.
					array(
						'post_action'  => 'ceam_awards_move_type',
						'nonce_action' => 'ceam_awards_reorder_types',
						'item'         => $key,
						'position'     => $position,
						'count'        => count( $types ),
						'label'        => $type['label'],
						'context'      => $context,
					)
				);
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ceam_awards_save_type">
					<input type="hidden" name="ceam_award_key" value="<?php echo esc_attr( $key ); ?>">
					<?php wp_nonce_field( 'ceam_awards_save_type' ); ?>
					<table class="form-table">
						<tr><th scope="row"><label for="ceam_award_label_<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Name', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_award_label_<?php echo esc_attr( $key ); ?>" name="ceam_award_label" type="text" value="<?php echo esc_attr( $type['label'] ); ?>" maxlength="100" class="regular-text"></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Icon', 'cosplay-event-attendees-manager' ); ?></th><td><?php $this->icon_field( $type['icon_id'] ); ?></td></tr>
					</table>
					<p><?php submit_button( __( 'Save award type', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?> <a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-awards', 'ceam_award_delete' => $key ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Delete award type', 'cosplay-event-attendees-manager' ); ?></a></p>
				</form>
				</div>
			<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Add an award type', 'cosplay-event-attendees-manager' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_awards_save_type">
			<?php wp_nonce_field( 'ceam_awards_save_type' ); ?>
			<table class="form-table">
				<tr><th scope="row"><label for="ceam_award_new_label"><?php esc_html_e( 'Name', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_award_new_label" name="ceam_award_label" type="text" value="" maxlength="100" class="regular-text"></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Icon', 'cosplay-event-attendees-manager' ); ?></th><td><?php $this->icon_field( 0 ); ?></td></tr>
			</table>
			<p><?php submit_button( __( 'Add award type', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?></p>
		</form>
		<?php
	}

	/**
	 * The delete confirmation for one award type.
	 *
	 * Deleting a type removes it from every member who holds it,
	 * and the copy says so before the administrator commits -
	 * the Members screen's confirmation pattern, one screen
	 * state rather than a JavaScript confirm.
	 *
	 * @param string $key  Award type key.
	 * @param array  $type Award type definition.
	 * @return void
	 */
	private function render_delete_confirm( $key, $type ) {
		$holders = self::count_holders( $key );
		?>
		<h2><?php esc_html_e( 'Delete this award type', 'cosplay-event-attendees-manager' ); ?></h2>
		<div class="notice notice-error inline"><p><?php
			// translators: %s: award type label.
			echo esc_html( CEAM_Faults::tag( 'CEAM-AWARD-012', sprintf( __( 'Deleting the %s award type cannot be undone.', 'cosplay-event-attendees-manager' ), $type['label'] ) ) );
		?></p></div>
		<ul>
			<li><?php
				// translators: %s: number of members holding the award.
				echo esc_html( sprintf( _n( 'It will be removed from the %s member who holds it.', 'It will be removed from the %s members who hold it.', $holders, 'cosplay-event-attendees-manager' ), number_format_i18n( $holders ) ) );
			?></li>
			<li><?php esc_html_e( 'Members\' Worthing Carnivals Attended counts are not affected.', 'cosplay-event-attendees-manager' ); ?></li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_awards_delete_type">
			<input type="hidden" name="ceam_award_key" value="<?php echo esc_attr( $key ); ?>">
			<?php wp_nonce_field( 'ceam_awards_delete_type_' . $key ); ?>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Yes, delete this award type', 'cosplay-event-attendees-manager' ); ?></button> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-awards' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a></p>
		</form>
		<?php
	}

	/**
	 * One icon picker field: preview, hidden attachment ID, and
	 * Select / Remove buttons driven by the media script below.
	 * The field shape mirrors the character proposals' image
	 * field, with awards class names.
	 *
	 * @param int $icon_id Current icon attachment ID, or 0.
	 * @return void
	 */
	private function icon_field( $icon_id ) {
		?>
		<div class="ceam-award-icon-field">
			<span class="ceam-award-icon-preview"><?php if ( $icon_id ) : ?><?php echo wp_get_attachment_image( $icon_id, array( 60, 60 ) ); ?><?php endif; ?></span>
			<input type="hidden" class="ceam-award-icon-id" name="ceam_award_icon_id" value="<?php echo esc_attr( $icon_id ); ?>">
			<button type="button" class="button ceam-award-icon-select"><?php esc_html_e( 'Select image', 'cosplay-event-attendees-manager' ); ?></button>
			<button type="button" class="button ceam-award-icon-remove"><?php esc_html_e( 'Remove', 'cosplay-event-attendees-manager' ); ?></button>
			<p><small><?php esc_html_e( 'Optional. On member profiles the icon is shown on its own, with the award name as its tooltip; a type with no icon shows its name as text.', 'cosplay-event-attendees-manager' ); ?></small></p>
		</div>
		<?php
	}

	/**
	 * The media-library picker script for the icon fields: one
	 * wp.media frame per click, aimed at the field the button
	 * belongs to - the character proposals' pattern.
	 *
	 * @return void
	 */
	private function media_script() {
		echo '<script>document.addEventListener("click",function(e){var btn=e.target.closest(".ceam-award-icon-select");if(btn){e.preventDefault();if(typeof wp==="undefined"||!wp.media)return;var field=btn.closest(".ceam-award-icon-field");var frame=wp.media({title:' . wp_json_encode( __( 'Select an award icon', 'cosplay-event-attendees-manager' ) ) . ',button:{text:' . wp_json_encode( __( 'Use this image', 'cosplay-event-attendees-manager' ) ) . '},library:{type:"image"},multiple:false});frame.on("select",function(){var att=frame.state().get("selection").first().toJSON();field.querySelector(".ceam-award-icon-id").value=att.id;var url=(att.sizes&&att.sizes.thumbnail)?att.sizes.thumbnail.url:att.url;var preview=field.querySelector(".ceam-award-icon-preview");preview.innerHTML="";var img=document.createElement("img");img.src=url;img.alt="";img.style.maxWidth="60px";img.style.height="auto";preview.appendChild(img);});frame.open();return;}var removeBtn=e.target.closest(".ceam-award-icon-remove");if(removeBtn){e.preventDefault();var rField=removeBtn.closest(".ceam-award-icon-field");rField.querySelector(".ceam-award-icon-id").value="0";rField.querySelector(".ceam-award-icon-preview").innerHTML="";}});</script>';
	}

	// ---------------------------------------------------------------
	// Type handlers
	// ---------------------------------------------------------------

	/**
	 * Add an award type, or save an existing type's label and
	 * icon. The two forms on the Awards screen share this
	 * handler: no key in the post means add.
	 *
	 * A new type's key is generated from its label (sanitised,
	 * underscores, made unique with a numeric suffix). Renaming
	 * never changes a key, so members' stored awards and the CSV
	 * import's seeded-type matching are unaffected by renames.
	 *
	 * @return void
	 */
	public function handle_save_type() {
		$this->access( 'ceam_awards_save_type' );
		$key     = isset( $_POST['ceam_award_key'] ) ? sanitize_key( wp_unslash( $_POST['ceam_award_key'] ) ) : '';
		$label   = isset( $_POST['ceam_award_label'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_award_label'] ) ) : '';
		$icon_id = isset( $_POST['ceam_award_icon_id'] ) ? absint( $_POST['ceam_award_icon_id'] ) : 0;
		if ( $icon_id && ! wp_attachment_is_image( $icon_id ) ) {
			$icon_id = 0;
		}
		if ( '' === $label ) {
			$this->redirect( 'type_invalid' );
		}
		$types = self::get_types();
		if ( '' === $key ) {
			$base = str_replace( '-', '_', sanitize_key( $label ) );
			if ( '' === $base ) {
				$base = 'award';
			}
			$key    = $base;
			$suffix = 2;
			while ( isset( $types[ $key ] ) ) {
				$key = $base . '_' . $suffix;
				++$suffix;
			}
			$types[ $key ] = array( 'label' => $label, 'icon_id' => $icon_id );
			update_option( self::TYPES_OPTION, $types );
			$this->redirect( 'type_added' );
		}
		if ( ! isset( $types[ $key ] ) ) {
			$this->redirect( 'type_not_found' );
		}
		$types[ $key ] = array( 'label' => $label, 'icon_id' => $icon_id );
		update_option( self::TYPES_OPTION, $types );
		$this->redirect( 'type_saved' );
	}

	/**
	 * Delete an award type and remove it from every member who
	 * holds it. Carnival counts and other award types are
	 * untouched.
	 *
	 * @return void
	 */
	public function handle_delete_type() {
		$key = isset( $_POST['ceam_award_key'] ) ? sanitize_key( wp_unslash( $_POST['ceam_award_key'] ) ) : '';
		$this->access( 'ceam_awards_delete_type_' . $key );
		$types = self::get_types();
		if ( ! isset( $types[ $key ] ) ) {
			$this->redirect( 'type_not_found' );
		}
		unset( $types[ $key ] );
		update_option( self::TYPES_OPTION, $types );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", self::AWARDS_META ) );
		foreach ( (array) $rows as $row ) {
			$held = maybe_unserialize( $row->meta_value );
			if ( is_array( $held ) && in_array( $key, $held, true ) ) {
				update_user_meta( (int) $row->user_id, self::AWARDS_META, array_values( array_diff( $held, array( $key ) ) ) );
			}
		}
		$this->redirect( 'type_deleted' );
	}

	/**
	 * Whether a reorder request was made from a stale page: its
	 * context fingerprint no longer matches the current ordered
	 * award keys (a type added, deleted or reordered since the
	 * page was loaded).
	 *
	 * @param array $types Current award type definitions.
	 * @return bool
	 */
	private function reorder_is_stale( $types ) {
		$context = CEAM_Reorder::context();
		$posted  = isset( $context['fingerprint'] ) ? $context['fingerprint'] : '';
		return ! hash_equals( CEAM_Reorder::fingerprint( array_keys( $types ) ), $posted );
	}

	/**
	 * Store the definitions rebuilt in a final key order.
	 *
	 * The caller has already checked that the keys are exactly
	 * the current set. Only the definition order in the option
	 * changes: keys, labels, icons and members' stored award
	 * keys are untouched.
	 *
	 * @param array $types        Current award type definitions.
	 * @param array $ordered_keys Award keys in final order.
	 * @return void
	 */
	private function save_type_order( $types, $ordered_keys ) {
		$reordered = array();
		foreach ( $ordered_keys as $key ) {
			$reordered[ $key ] = $types[ $key ];
		}
		update_option( self::TYPES_OPTION, $reordered );
	}

	/**
	 * Save a drag reorder of the award types (AJAX).
	 *
	 * The shared gate checks manage_options, the nonce and the
	 * database version. A stale fingerprint is refused, and the
	 * posted order must be exactly the current award keys: same
	 * count, no duplicates, nothing missing and nothing extra.
	 * Success returns the new fingerprint, which the shared
	 * script stores before renumbering the position boxes, so a
	 * second drag from the same page is not stale.
	 *
	 * @return void
	 */
	public function handle_reorder_types_ajax() {
		CEAM_Reorder::ajax_access( 'ceam_awards_reorder_types' );
		$types = self::get_types();
		if ( $this->reorder_is_stale( $types ) ) {
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-AWARD-005', __( 'The award types have changed since this page was loaded, so the order was not changed. Reload the page and try again.', 'cosplay-event-attendees-manager' ) ), 409 );
		}
		$ordered_keys = CEAM_Reorder::valid_order( CEAM_Reorder::posted_order(), array_keys( $types ) );
		if ( null === $ordered_keys ) {
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-AWARD-006', __( 'The award type order does not match the current award types, so the order was not changed. Reload the page and try again.', 'cosplay-event-attendees-manager' ) ), 400 );
		}
		$this->save_type_order( $types, $ordered_keys );
		CEAM_Reorder::ajax_success( CEAM_Reorder::fingerprint( $ordered_keys ) );
	}

	/**
	 * Move one award type to an actual position (the
	 * no-JavaScript, keyboard and phone route).
	 *
	 * Same gate and stale check as the drag save. The shared
	 * move removes and inserts the type, clamping the position
	 * to the list, so everything between shifts; a key that is
	 * not in the current types is refused as stale.
	 *
	 * @return void
	 */
	public function handle_move_type() {
		$this->access( 'ceam_awards_reorder_types' );
		$types = self::get_types();
		if ( $this->reorder_is_stale( $types ) ) {
			$this->redirect( 'order_stale' );
		}
		$ordered_keys = CEAM_Reorder::move( array_keys( $types ), CEAM_Reorder::posted_item(), CEAM_Reorder::posted_position() );
		if ( null === $ordered_keys ) {
			$this->redirect( 'order_stale' );
		}
		$this->save_type_order( $types, $ordered_keys );
		$this->redirect( 'order_saved' );
	}

	// ---------------------------------------------------------------
	// CSV import
	// ---------------------------------------------------------------

	/**
	 * Normalise a person's name for matching: lowercase, every
	 * run of non-letter/non-number characters to one space,
	 * trimmed. The same normalisation the historical import
	 * matches names with (CEAM_Archive::normalise_name()).
	 *
	 * @param string $name Name as written.
	 * @return string
	 */
	private static function normalise_name( $name ) {
		$name = strtolower( (string) $name );
		$name = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name );
		$name = preg_replace( '/\s+/', ' ', (string) $name );
		return trim( (string) $name );
	}

	/**
	 * Whether a CSV flag cell marks the award as held: Y or 1
	 * (the owner's scheme), with yes / true accepted too. Anything
	 * else, including blank, means not held.
	 *
	 * @param string $cell Cell text.
	 * @return bool
	 */
	private static function flag_marked( $cell ) {
		return in_array( strtolower( trim( (string) $cell ) ), array( 'y', 'yes', '1', 'true' ), true );
	}

	/**
	 * Import one awards CSV.
	 *
	 * Follows the historical import's shape: capability + nonce +
	 * database check, header validation, the 5 MB and 10,000-row
	 * ceilings, and a stored plain-text report. Matching is by
	 * account email first, then by normalised display name; a
	 * name shared by more than one account matches nobody and is
	 * reported, never guessed. Matched rows SET the member's two
	 * seeded-type awards from the row's flags (matched by type
	 * key, so admin renames do not matter, and a seeded type the
	 * admin has deleted is simply not set) and set the carnival
	 * count when the Carnivals cell holds a number; a blank
	 * Carnivals cell leaves the count unchanged, so a sheet that
	 * leaves unknown counts blank cannot wipe counts recorded by
	 * hand. Awards of any other type are untouched.
	 *
	 * @return void
	 */
	public function handle_import_csv() {
		$this->access( 'ceam_awards_import_csv' );
		if ( empty( $_FILES['ceam_awards_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['ceam_awards_csv']['tmp_name'] ) ) {
			$this->redirect( 'bad_file' );
		}
		if ( isset( $_FILES['ceam_awards_csv']['size'] ) && (int) $_FILES['ceam_awards_csv']['size'] > 5 * MB_IN_BYTES ) {
			$this->redirect( 'file_too_large' );
		}
		$file = fopen( $_FILES['ceam_awards_csv']['tmp_name'], 'r' );
		if ( ! $file ) {
			$this->redirect( 'bad_file' );
		}
		$headers = fgetcsv( $file );
		if ( ! is_array( $headers ) ) {
			fclose( $file );
			$this->redirect( 'bad_file' );
		}
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] );
		$headers    = array_map( function( $header ) { return strtolower( trim( (string) $header ) ); }, $headers );
		$expected   = array( 'name', 'email', 'founding', 'long service', 'carnivals' );
		if ( array_diff( $expected, $headers ) ) {
			fclose( $file );
			$this->redirect( 'bad_file' );
		}

		// The account maps are built once: email address to user
		// ID (first account wins), and normalised display name to
		// the list of user IDs carrying it.
		$email_map = array();
		$name_map  = array();
		foreach ( get_users( array( 'fields' => array( 'ID', 'display_name', 'user_email' ) ) ) as $account ) {
			$account_email = strtolower( trim( $account->user_email ) );
			if ( '' !== $account_email && ! isset( $email_map[ $account_email ] ) ) {
				$email_map[ $account_email ] = (int) $account->ID;
			}
			$account_name = self::normalise_name( $account->display_name );
			if ( '' !== $account_name ) {
				$name_map[ $account_name ][] = (int) $account->ID;
			}
		}

		$types        = self::get_types();
		$processed    = 0;
		$updated_ids  = array();
		$unmatched    = 0;
		$reasons      = array();
		$suppressed   = 0;
		$add_reason   = function( $line ) use ( &$reasons, &$suppressed ) {
			if ( count( $reasons ) < self::REPORT_LINE_LIMIT ) {
				$reasons[] = $line;
			} else {
				++$suppressed;
			}
		};
		$row_number   = 1;
		$cap_noted    = false;
		while ( ( $data = fgetcsv( $file ) ) !== false ) {
			++$row_number;
			$trimmed = array_map( function( $cell ) { return trim( (string) $cell ); }, $data );
			if ( '' === implode( '', $trimmed ) ) {
				continue;
			}
			++$processed;
			if ( $row_number > 10001 ) {
				if ( ! $cap_noted ) {
					$cap_noted = true;
					$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-007', 'Import limit: only the first 10,000 rows were read; the rest of the file was not imported.' ) );
				}
				continue;
			}
			if ( count( $data ) !== count( $headers ) ) {
				$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-013', sprintf( 'Row %d: skipped - wrong number of columns.', $row_number ) ) );
				continue;
			}
			$row   = array_combine( $headers, $data );
			$name  = sanitize_text_field( $row['name'] );
			$email = strtolower( trim( sanitize_email( (string) $row['email'] ) ) );
			if ( '' === $name && '' === $email ) {
				$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-008', sprintf( 'Row %d: skipped - no name or email recorded.', $row_number ) ) );
				continue;
			}
			$who = '' !== $name ? $name : $email;

			$user_id = 0;
			if ( '' !== $email && isset( $email_map[ $email ] ) ) {
				$user_id = $email_map[ $email ];
			} elseif ( '' !== $name ) {
				$candidates = isset( $name_map[ self::normalise_name( $name ) ] ) ? $name_map[ self::normalise_name( $name ) ] : array();
				if ( 1 === count( $candidates ) ) {
					$user_id = $candidates[0];
				} elseif ( count( $candidates ) > 1 ) {
					++$unmatched;
					$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-009', sprintf( 'No single account matched: %s (%s) - the name matches more than one account.', $who, '' !== $email ? $email : 'no email given' ) ) );
					continue;
				}
			}
			if ( ! $user_id ) {
				++$unmatched;
				$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-010', sprintf( 'No account matched: %s (%s).', $who, '' !== $email ? $email : 'no email given' ) ) );
				continue;
			}

			// SET the two seeded-type awards from the row's flags.
			// Other types the member holds are carried through
			// untouched by set_member_awards().
			$held = self::get_member_award_keys( $user_id );
			foreach ( array( self::FOUNDING_KEY => $row['founding'], self::LONG_SERVICE_KEY => $row['long service'] ) as $type_key => $cell ) {
				if ( ! isset( $types[ $type_key ] ) ) {
					continue;
				}
				$has = in_array( $type_key, $held, true );
				if ( self::flag_marked( $cell ) && ! $has ) {
					$held[] = $type_key;
				} elseif ( ! self::flag_marked( $cell ) && $has ) {
					$held = array_values( array_diff( $held, array( $type_key ) ) );
				}
			}
			self::set_member_awards( $user_id, $held );

			// The count is set only when the cell holds a number;
			// blank leaves the recorded count unchanged.
			$carnivals_raw = trim( (string) $row['carnivals'] );
			if ( '' !== $carnivals_raw ) {
				if ( is_numeric( $carnivals_raw ) && (int) $carnivals_raw >= 0 ) {
					update_user_meta( $user_id, self::CARNIVALS_META, (int) $carnivals_raw );
				} else {
					$add_reason( CEAM_Faults::tag( 'CEAM-AWARD-011', sprintf( 'Row %d (%s): Carnivals value "%s" is not a number - the count was left unchanged.', $row_number, $who, $carnivals_raw ) ) );
				}
			}
			$updated_ids[ $user_id ] = true;
		}
		fclose( $file );

		$report = CEAM_Faults::tag( 'CEAM-AWARD-014', sprintf( 'Awards import results: %d rows processed, %d members updated, %d rows matched nobody.', $processed, count( $updated_ids ), $unmatched ) );
		if ( $reasons ) {
			$report .= "\n" . implode( "\n", $reasons );
		}
		if ( $suppressed ) {
			$report .= "\n" . CEAM_Faults::tag( 'CEAM-AWARD-014', sprintf( '...and %d more row(s) not listed.', $suppressed ) );
		}
		update_option( self::REPORT_OPTION, $report, false );
		$this->redirect( 'imported' );
	}
}
