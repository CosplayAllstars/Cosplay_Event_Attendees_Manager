<?php
/**
 * Administrator navigation, action counts and at a glance panels (0.81.0).
 *
 * Every screen keeps its original slug, callback and capability. The
 * eight section screens register under ceam-dashboard and the other
 * screens register as hidden WordPress pages, so WordPress access
 * checks still find them. This class adds short section tabs and
 * reads aggregate counts. It
 * never writes plugin data. The only writes it can make are a 60 second
 * WordPress transient holding aggregate action counts, and clearing
 * that transient after an Overview quick action (0.85.0).
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Admin_Navigation {

	const COUNTS_TRANSIENT = 'ceam_admin_action_counts';

	/** Menu key holding hidden screens. It has no top level menu row. */
	const HIDDEN_PARENT = 'ceam-hidden';

	/** @var array|null Counts already read in this request. */
	private static $counts = null;

	/**
	 * Register navigation and dashboard hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'decorate_menu' ), 999 );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ), 10, 2 );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ), 20 );
		add_action( 'admin_head', array( __CLASS__, 'highlight_hidden_screen' ) );
	}

	/**
	 * The nine visible sections and every screen in each one.
	 * 0.99.0 added the Resources section for the Maker
	 * Resource Directory, after Events.
	 *
	 * @return array
	 */
	public static function sections() {
		return array(
			'overview'      => array(
				'slug'    => 'ceam-dashboard',
				'label'   => __( 'Overview', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-dashboard' ),
			),
			'events'        => array(
				'slug'    => 'ceam-events',
				'label'   => __( 'Events', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-events', 'ceam-enquiries', 'ceam-character-cards', 'ceam-slots', 'ceam-event-fields', 'ceam-slot-character-rules', 'ceam-event-info', 'ceam-event-files', 'ceam-event-gallery', 'ceam-con-calendar', 'ceam-con-organisers', 'ceam-con-submissions' ),
			),
			'resources'     => array(
				'slug'    => 'ceam-directory',
				'label'   => __( 'Resources', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-directory', 'ceam-dir-organisations', 'ceam-dir-categories', 'ceam-dir-submissions', 'ceam-dir-import' ),
			),
			'registrations' => array(
				'slug'    => 'ceam-registrations',
				'label'   => __( 'Registrations', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-registrations' ),
			),
			'members'       => array(
				'slug'    => 'ceam-members',
				'label'   => __( 'Members', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-members', 'ceam-onboarding', 'ceam-history-queries', 'ceam-groups', 'ceam-awards', 'ceam-birthdays', 'ceam-member-finder', 'ceam-member-help' ),
			),
			'characters'    => array(
				'slug'    => 'ceam-characters',
				'label'   => __( 'Characters', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-characters', 'ceam-proposals', 'ceam-catalogue-tools' ),
			),
			'email'         => array(
				'slug'    => 'ceam-announcements',
				'label'   => __( 'Email', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-announcements', 'ceam-email-templates', 'ceam-mail-queue', 'ceam-mail-log' ),
			),
			'reports'       => array(
				'slug'    => 'ceam-reports',
				'label'   => __( 'Reports', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-reports', 'ceam-history', 'ceam-previous-events', 'ceam-history-import' ),
			),
			'settings'      => array(
				'slug'    => 'ceam-settings',
				'label'   => __( 'Settings', 'cosplay-event-attendees-manager' ),
				'screens' => array( 'ceam-settings', 'ceam-admin-help', 'ceam-branding' ),
			),
		);
	}


	/**
	 * Register one CEAM screen, visible or hidden, at registration time.
	 *
	 * Checked against current WordPress core, wp-admin/admin.php,
	 * includes/menu.php, includes/plugin.php, admin-header.php and
	 * menu-header.php. The 24 hidden screens register under one CEAM
	 * only key with no top level menu row and, at registration, no
	 * real parent map entry. That last point matters: core
	 * add_submenu_page() replaces a mapped parent slug before storing
	 * the row, so 0.81.2 stored every hidden row under ceam-dashboard
	 * and the menu showed all 32 again.
	 *
	 * Unmapped, the hidden parent is not empty. Core therefore finds
	 * the row for wp_admin_page_exists() and user_can_access_admin_page()
	 * in includes/menu.php, resolves admin_page_<slug> in admin.php,
	 * and finds the registered title in admin-header.php. No top level
	 * item has the hidden key, so _wp_menu_output() can only print the
	 * eight rows stored under ceam-dashboard. Highlighting is added
	 * later by highlight_hidden_screen(), after those checks.
	 *
	 * @param string        $parent_slug Requested parent, ceam-dashboard.
	 * @param string        $page_title Page title.
	 * @param string        $menu_title Menu title.
	 * @param string        $capability Capability.
	 * @param string        $menu_slug Screen slug.
	 * @param callable      $callback Render callback.
	 * @param int|float|null $position Menu position.
	 * @return string|false Hook suffix, or false without the capability.
	 */
	public static function register_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = '', $position = null ) {
		$visible = array();
		foreach ( self::sections() as $section ) {
			$visible[] = $section['slug'];
		}
		if ( 'ceam-dashboard' === $parent_slug && ! in_array( $menu_slug, $visible, true ) ) {
			$parent_slug = self::HIDDEN_PARENT;
		}
		return add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback, $position );
	}

	/**
	 * Point the current hidden screen at Event Attendees for the menu.
	 *
	 * admin_head is the clean late point in core order. Access has
	 * already passed in includes/menu.php, admin.php has resolved the
	 * callback hook, and admin-header.php has printed the registered
	 * title and run admin_enqueue_scripts. menu-header.php has not run
	 * yet. Recording the real parent only now, and only when a hidden
	 * CEAM screen is current, cannot move any stored row: registration
	 * is over. menu-header.php then applies parent_file and
	 * submenu_file and calls get_admin_page_parent() again; that scan
	 * resolves the hidden key to ceam-dashboard, so Event Attendees
	 * stays open and the bare visible section slug is current.
	 * _wp_menu_output() still prints only submenu rows stored under a
	 * top level item, which is the eight sections.
	 *
	 * @return void
	 */
	public static function highlight_hidden_screen() {
		$page = self::current_page();
		if ( null === self::section_for_page( $page ) ) {
			return;
		}
		foreach ( self::sections() as $section ) {
			if ( $page === $section['slug'] ) {
				return;
			}
		}
		global $_wp_real_parent_file;
		if ( ! is_array( $_wp_real_parent_file ) ) {
			$_wp_real_parent_file = array();
		}
		$_wp_real_parent_file[ self::HIDDEN_PARENT ] = 'ceam-dashboard';
	}

	/**
	 * Section key for a screen, or null outside CEAM.
	 *
	 * @param string $page Page slug.
	 * @return string|null
	 */
	public static function section_for_page( $page ) {
		foreach ( self::sections() as $key => $section ) {
			if ( in_array( $page, $section['screens'], true ) ) {
				return $key;
			}
		}
		return null;
	}

	/**
	 * Current admin page slug.
	 *
	 * @return string
	 */
	private static function current_page() {
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only navigation.
	}

	/**
	 * Keep the CEAM parent open on hidden screens.
	 *
	 * @param string $parent_file WordPress parent file.
	 * @return string
	 */
	public static function parent_file( $parent_file ) {
		return null !== self::section_for_page( self::current_page() ) ? 'ceam-dashboard' : $parent_file;
	}

	/**
	 * Highlight the visible section for a hidden screen.
	 *
	 * @param string $submenu_file WordPress submenu file.
	 * @param string $parent_file WordPress parent file.
	 * @return string
	 */
	public static function submenu_file( $submenu_file, $parent_file = '' ) {
		$key = self::section_for_page( self::current_page() );
		if ( null === $key ) {
			return $submenu_file;
		}
		$sections = self::sections();
		return $sections[ $key ]['slug'];
	}

	/**
	 * Native WordPress count bubble, or nothing at zero.
	 *
	 * @param int    $count Count.
	 * @param string $screen_reader_text Meaning of the count.
	 * @return string
	 */
	public static function count_bubble( $count, $screen_reader_text ) {
		$count = max( 0, (int) $count );
		if ( ! $count ) {
			return '';
		}
		return ' <span class="update-plugins count-' . esc_attr( $count ) . '"><span class="plugin-count" aria-hidden="true">' . esc_html( number_format_i18n( $count ) ) . '</span><span class="screen-reader-text">' . esc_html( $screen_reader_text ) . '</span></span>';
	}

	/**
	 * Order and label the visible submenu late, after registration.
	 *
	 * No row is removed here. Hidden screens were never in this
	 * submenu, and any row this class does not know is kept as it is.
	 *
	 * @return void
	 */
	public static function decorate_menu() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $menu, $submenu;
		if ( empty( $submenu['ceam-dashboard'] ) || ! is_array( $submenu['ceam-dashboard'] ) ) {
			return;
		}
		$existing = array();
		foreach ( $submenu['ceam-dashboard'] as $item ) {
			if ( isset( $item[2] ) ) {
				$existing[ $item[2] ] = $item;
			}
		}
		$counts   = self::action_counts();
		$sections = self::sections();
		$visible  = array();
		foreach ( $sections as $key => $section ) {
			if ( ! isset( $existing[ $section['slug'] ] ) ) {
				continue;
			}
			$item    = $existing[ $section['slug'] ];
			$count   = isset( $counts['sections'][ $key ] ) ? (int) $counts['sections'][ $key ] : 0;
			$item[0] = esc_html( $section['label'] ) . self::count_bubble(
				$count,
				sprintf(
					/* translators: 1: number of items, 2: admin section. */
					_n( '%1$d item needs doing in %2$s', '%1$d items need doing in %2$s', $count, 'cosplay-event-attendees-manager' ),
					$count,
					$section['label']
				)
			);
			$visible[] = $item;
		}
		foreach ( $existing as $slug => $item ) {
			$known = false;
			foreach ( $sections as $section ) {
				if ( $section['slug'] === $slug ) {
					$known = true;
				}
			}
			if ( ! $known ) {
				$visible[] = $item;
			}
		}
		if ( $visible ) {
			$submenu['ceam-dashboard'] = $visible;
		}
		if ( is_array( $menu ) ) {
			foreach ( $menu as $index => $item ) {
				if ( isset( $item[2] ) && 'ceam-dashboard' === $item[2] ) {
					$total = (int) $counts['total'];
					$menu[ $index ][0] = esc_html__( 'Event Attendees', 'cosplay-event-attendees-manager' ) . self::count_bubble(
						$total,
						sprintf(
							/* translators: %d: number of items. */
							_n( '%d item needs doing in Event Attendees', '%d items need doing in Event Attendees', $total, 'cosplay-event-attendees-manager' ),
							$total
						)
					);
					break;
				}
			}
		}
	}

	/**
	 * Short tabs for the current section.
	 *
	 * @param string $page Current slug.
	 * @return array Rows of label, url and active.
	 */
	public static function tabs_for_page( $page ) {
		$key = self::section_for_page( $page );
		if ( null === $key || 'overview' === $key ) {
			return array();
		}
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only navigation.
		if ( 'ceam-registrations' === $page && isset( $_GET['ceam_reg_event'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only navigation.
			$event_id = absint( $_GET['ceam_reg_event'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only navigation.
		}
		$workspace = array( 'ceam-events', 'ceam-slots', 'ceam-event-fields', 'ceam-slot-character-rules', 'ceam-event-info', 'ceam-event-files', 'ceam-event-gallery', 'ceam-registrations', 'ceam-character-cards' );
		if ( $event_id && in_array( $page, $workspace, true ) ) {
			$tabs = array(
				array( __( 'All events', 'cosplay-event-attendees-manager' ), 'ceam-events', array(), false ),
				array( __( 'Details', 'cosplay-event-attendees-manager' ), 'ceam-events', array( 'event_id' => $event_id ), 'ceam-events' === $page ),
				array( __( 'Activities', 'cosplay-event-attendees-manager' ), 'ceam-slots', array( 'event_id' => $event_id ), 'ceam-slots' === $page ),
				array( __( 'Registration questions', 'cosplay-event-attendees-manager' ), 'ceam-event-fields', array( 'event_id' => $event_id ), 'ceam-event-fields' === $page ),
				array( __( 'Activity character rules', 'cosplay-event-attendees-manager' ), 'ceam-slot-character-rules', array( 'event_id' => $event_id ), 'ceam-slot-character-rules' === $page ),
				array( __( 'Event information', 'cosplay-event-attendees-manager' ), 'ceam-event-info', array( 'event_id' => $event_id ), 'ceam-event-info' === $page ),
				array( __( 'Files', 'cosplay-event-attendees-manager' ), 'ceam-event-files', array( 'event_id' => $event_id ), 'ceam-event-files' === $page ),
				array( __( 'Gallery', 'cosplay-event-attendees-manager' ), 'ceam-event-gallery', array( 'event_id' => $event_id ), 'ceam-event-gallery' === $page ),
				array( __( 'Registrations', 'cosplay-event-attendees-manager' ), 'ceam-registrations', array( 'ceam_reg_event' => $event_id ), 'ceam-registrations' === $page ),
				array( __( 'Cards', 'cosplay-event-attendees-manager' ), 'ceam-character-cards', array( 'event_id' => $event_id ), 'ceam-character-cards' === $page ),
			);
			return self::tab_rows( $tabs );
		}
		if ( 'registrations' === $key ) {
			return array();
		}
		// 0.82.0: Settings has its own seven tabs and the Help
		// for this screen button, so a Settings and Admin Help
		// row above them would be a second map. Admin Help
		// keeps that row, so the way back is still there.
		if ( 'ceam-settings' === $page ) {
			return array();
		}
		$labels = array(
			'events'     => array(
				'ceam-events'          => __( 'Events', 'cosplay-event-attendees-manager' ),
				'ceam-enquiries'       => __( 'Event enquiries', 'cosplay-event-attendees-manager' ),
				'ceam-character-cards' => __( 'Character cards', 'cosplay-event-attendees-manager' ),
			),
			'resources'  => array(
				'ceam-directory'        => __( 'Resources', 'cosplay-event-attendees-manager' ),
				'ceam-dir-organisations' => __( 'Organisations', 'cosplay-event-attendees-manager' ),
				'ceam-dir-categories'   => __( 'Categories', 'cosplay-event-attendees-manager' ),
				'ceam-dir-submissions'  => __( 'Submissions', 'cosplay-event-attendees-manager' ),
				'ceam-dir-import'       => __( 'Import and export', 'cosplay-event-attendees-manager' ),
			),
			'members'    => array(
				'ceam-members'         => __( 'Members', 'cosplay-event-attendees-manager' ),
				'ceam-onboarding'      => __( 'Approvals', 'cosplay-event-attendees-manager' ),
				'ceam-history-queries' => __( 'History queries', 'cosplay-event-attendees-manager' ),
				'ceam-groups'          => __( 'Groups', 'cosplay-event-attendees-manager' ),
				'ceam-awards'          => __( 'Awards', 'cosplay-event-attendees-manager' ),
				'ceam-birthdays'       => __( 'Birthdays', 'cosplay-event-attendees-manager' ),
				'ceam-member-finder'   => __( 'Finder', 'cosplay-event-attendees-manager' ),
				'ceam-member-help'     => __( 'Member Help', 'cosplay-event-attendees-manager' ),
			),
			'characters' => array(
				'ceam-characters'      => __( 'Catalogue', 'cosplay-event-attendees-manager' ),
				'ceam-proposals'       => __( 'Character proposals', 'cosplay-event-attendees-manager' ),
				'ceam-catalogue-tools' => __( 'Catalogue tools', 'cosplay-event-attendees-manager' ),
			),
			'email'      => array(
				'ceam-announcements'   => __( 'Announcements', 'cosplay-event-attendees-manager' ),
				'ceam-email-templates' => __( 'Email templates', 'cosplay-event-attendees-manager' ),
				'ceam-mail-queue'      => __( 'Mail queue', 'cosplay-event-attendees-manager' ),
				'ceam-mail-log'        => __( 'Mail log', 'cosplay-event-attendees-manager' ),
			),
			'reports'    => array(
				'ceam-reports'         => __( 'Reports', 'cosplay-event-attendees-manager' ),
				'ceam-history'         => __( 'History entries', 'cosplay-event-attendees-manager' ),
				'ceam-previous-events' => __( 'Previous events', 'cosplay-event-attendees-manager' ),
				'ceam-history-import'  => __( 'Historical import', 'cosplay-event-attendees-manager' ),
			),
			'settings'   => array(
				'ceam-settings'   => __( 'Settings', 'cosplay-event-attendees-manager' ),
				'ceam-admin-help' => __( 'Admin Help', 'cosplay-event-attendees-manager' ),
				'ceam-branding'   => __( 'Branding', 'cosplay-event-attendees-manager' ),
			),
		);
		// An event tool opened with no event chosen has no workspace
		// tab of its own in this short bar, so Events is the active
		// section tab rather than leaving the bar with nothing lit.
		$active_page = $page;
		if ( 'events' === $key && ! isset( $labels[ $key ][ $page ] ) ) {
			$active_page = 'ceam-events';
		}
		$tabs = array();
		foreach ( $labels[ $key ] as $slug => $label ) {
			$tabs[] = array( $label, $slug, array(), $slug === $active_page );
		}
		return self::tab_rows( $tabs );
	}

	/**
	 * Turn tab definitions into URLs.
	 *
	 * @param array $tabs Definitions.
	 * @return array
	 */
	private static function tab_rows( $tabs ) {
		$rows = array();
		foreach ( $tabs as $tab ) {
			$args         = array_merge( array( 'page' => $tab[1] ), $tab[2] );
			$rows[]       = array(
				'label'  => $tab[0],
				'slug'   => $tab[1],
				'url'    => add_query_arg( $args, admin_url( 'admin.php' ) ),
				'active' => (bool) $tab[3],
			);
		}
		return $rows;
	}

	/**
	 * Print section tabs.
	 *
	 * @param string $page Current slug.
	 * @return void
	 */
	public static function render_tabs( $page ) {
		$tabs = self::tabs_for_page( $page );
		if ( ! $tabs ) {
			return;
		}
		echo '<h2 class="nav-tab-wrapper ceam-section-tabs">';
		foreach ( $tabs as $tab ) {
			echo '<a class="nav-tab' . ( $tab['active'] ? ' nav-tab-active' : '' ) . '"' . ( $tab['active'] ? ' aria-current="page"' : '' ) . ' href="' . esc_url( $tab['url'] ) . '">' . esc_html( $tab['label'] ) . '</a>';
		}
		echo '</h2>';
	}

	/**
	 * Whether counts must be fresh in this request.
	 *
	 * @return bool
	 */
	private static function wants_fresh_counts() {
		global $pagenow;
		return 'index.php' === $pagenow || null !== self::section_for_page( self::current_page() );
	}

	/**
	 * One aggregate query that returns zero if its table is unavailable.
	 *
	 * @param string $sql Prepared or fixed SQL.
	 * @return int
	 */
	private static function safe_count( $sql ) {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$value      = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- callers prepare values, table names are internal.
		$wpdb->suppress_errors( $suppressed );
		return null === $value ? 0 : max( 0, (int) $value );
	}

	/**
	 * Rows from one query, empty if its tables are unavailable.
	 *
	 * @param string $sql Prepared or fixed SQL.
	 * @return array
	 */
	private static function safe_results( $sql ) {
		global $wpdb;
		$suppressed = $wpdb->suppress_errors( true );
		$rows       = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- callers prepare values, table names are internal.
		$wpdb->suppress_errors( $suppressed );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Empty action count shape.
	 *
	 * @return array
	 */
	private static function empty_counts() {
		return array(
			'registrations'   => 0,
			'members'         => 0,
			'proposals'       => 0,
			'groups'          => 0,
			'history_queries' => 0,
			'enquiries'       => 0,
			'gallery'         => 0,
			'gallery_events'  => array(),
			'mail'            => 0,
			'sections'        => array( 'overview' => 0, 'events' => 0, 'registrations' => 0, 'members' => 0, 'characters' => 0, 'email' => 0, 'reports' => 0, 'settings' => 0 ),
			'total'           => 0,
		);
	}

	/**
	 * Forget the action counts, cached and in this request.
	 *
	 * Called after every successful Overview quick action
	 * (0.85.0), so no badge or widget can keep showing an
	 * item that has just been dealt with for the rest of
	 * the one minute transient.
	 *
	 * @return void
	 */
	public static function clear_action_counts() {
		delete_transient( self::COUNTS_TRANSIENT );
		self::$counts = null;
	}

	/**
	 * When a sending mail queue item counts as stuck.
	 *
	 * Claimed at least 30 minutes ago, in the stored clock.
	 * The count here and the Overview stuck mail items and
	 * actions (0.85.0) all read this one threshold, so a
	 * count and its items cannot disagree about stuck.
	 *
	 * @return string MySQL date time.
	 */
	public static function stuck_mail_threshold() {
		return gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . ' UTC' ) - 30 * MINUTE_IN_SECONDS );
	}

	/**
	 * Shared action counts for badges, Overview and the WP widget.
	 *
	 * Red means a person needs to act. No profile, normally queued mail,
	 * retention reviews, birthdays and stored card readiness are left out.
	 *
	 * @return array
	 */
	public static function action_counts() {
		if ( null !== self::$counts ) {
			return self::$counts;
		}
		if ( ! current_user_can( 'manage_options' ) || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			self::$counts = self::empty_counts();
			return self::$counts;
		}
		if ( ! self::wants_fresh_counts() ) {
			$cached = get_transient( self::COUNTS_TRANSIENT );
			if ( is_array( $cached ) && isset( $cached['total'], $cached['sections'] ) ) {
				self::$counts = array_merge( self::empty_counts(), $cached );
				return self::$counts;
			}
		}
		global $wpdb;
		$t      = CEAM_Database::get_table_names();
		$counts = self::empty_counts();
		$counts['registrations'] = self::safe_count( "SELECT COUNT(*) FROM {$t['registrations']} WHERE status = 'pending_approval'" );
		$counts['members']       = self::safe_count( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = 'ceam_approval_status' AND meta_value = 'pending'" );
		$hidden = get_option( 'ceam_proposals_hidden', array() );
		$hidden = is_array( $hidden ) ? array_values( array_unique( array_filter( array_map( 'absint', $hidden ) ) ) ) : array();
		if ( $hidden ) {
			$marks = implode( ',', array_fill( 0, count( $hidden ), '%d' ) );
			$counts['proposals'] = self::safe_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['proposals']} WHERE status = 'pending' AND id NOT IN ({$marks})", $hidden ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders only.
		} else {
			$counts['proposals'] = self::safe_count( "SELECT COUNT(*) FROM {$t['proposals']} WHERE status = 'pending'" );
		}
		$counts['groups']          = self::safe_count( "SELECT COUNT(*) FROM {$t['groups']} WHERE status = 'pending'" );
		$counts['history_queries'] = self::safe_count( "SELECT COUNT(*) FROM {$t['history_queries']} WHERE status = 'received'" );
		$counts['enquiries']       = self::safe_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['enquiries']} WHERE status = 'new' OR (reply_by IS NOT NULL AND reply_by < %s AND status NOT IN ('unverified','declined','withdrawn','spam','duplicate','archived','confirmed'))", current_time( 'Y-m-d' ) ) );
		$gallery = self::safe_results( "SELECT e.id AS event_id, e.title, COUNT(*) AS total FROM {$t['event_gallery']} g INNER JOIN {$t['events']} e ON e.id = g.event_id WHERE g.status = 'pending' GROUP BY e.id, e.title ORDER BY e.start_date ASC, e.id ASC" );
		foreach ( $gallery as $row ) {
			$total = max( 0, (int) $row->total );
			if ( $total ) {
				$counts['gallery_events'][] = array( 'event_id' => (int) $row->event_id, 'title' => (string) $row->title, 'total' => $total );
				$counts['gallery']         += $total;
			}
		}
		$counts['mail'] = self::safe_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['mail_queue']} WHERE status = 'sending' AND claimed_at IS NOT NULL AND claimed_at <= %s", self::stuck_mail_threshold() ) );

		$counts['sections']['events']        = $counts['enquiries'] + $counts['gallery'];
		$counts['sections']['registrations'] = $counts['registrations'];
		$counts['sections']['members']       = $counts['members'] + $counts['history_queries'] + $counts['groups'];
		$counts['sections']['characters']    = $counts['proposals'];
		$counts['sections']['email']         = $counts['mail'];
		$counts['total']                     = array_sum( $counts['sections'] );
		self::$counts = $counts;
		set_transient( self::COUNTS_TRANSIENT, $counts, MINUTE_IN_SECONDS );
		return $counts;
	}

	/**
	 * Non zero action rows in a stable job order.
	 *
	 * Each row has count, label, url, action, key and
	 * event_id (0.85.0). The key is the Needs doing queue
	 * key and event_id is 0 except for a gallery event
	 * group, so Overview can expand the same rows the
	 * badges count and the widget can stay aggregate only.
	 *
	 * @param array|null $counts Counts, mainly for tests.
	 * @return array
	 */
	public static function action_rows( $counts = null ) {
		$counts = null === $counts ? self::action_counts() : array_merge( self::empty_counts(), $counts );
		$rows   = array();
		$add    = function ( $key, $count, $label, $url, $action, $event_id = 0 ) use ( &$rows ) {
			if ( (int) $count > 0 ) {
				$rows[] = array( 'count' => (int) $count, 'label' => $label, 'url' => $url, 'action' => $action, 'key' => $key, 'event_id' => absint( $event_id ) );
			}
		};
		$n = (int) $counts['registrations'];
		$add( 'registrations', $n, _n( 'Registration pending approval', 'Registrations pending approval', $n, 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-registrations&ceam_reg_status=pending_approval' ), __( 'Review registrations', 'cosplay-event-attendees-manager' ) );
		$n = (int) $counts['members'];
		$add( 'members', $n, _n( 'Member awaiting approval', 'Members awaiting approval', $n, 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-onboarding&ceam_tab=pending' ), __( 'Review members', 'cosplay-event-attendees-manager' ) );
		$n = (int) $counts['enquiries'];
		$add( 'enquiries', $n, _n( 'Event enquiry new or overdue', 'Event enquiries new or overdue', $n, 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-enquiries' ), __( 'Open enquiries', 'cosplay-event-attendees-manager' ) );
		$n = (int) $counts['proposals'];
		$add( 'proposals', $n, _n( 'Character proposal pending', 'Character proposals pending', $n, 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-proposals&ceam_filter=pending' ), __( 'Moderate', 'cosplay-event-attendees-manager' ) );
		$n = (int) $counts['groups'];
		$add( 'groups', $n, _n( 'Group pending', 'Groups pending', $n, 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-groups&ceam_status=pending' ), __( 'Review groups', 'cosplay-event-attendees-manager' ) );
		$n = (int) $counts['history_queries'];
		$add( 'history_queries', $n, _n( 'History query received', 'History queries received', $n, 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-history-queries' ), __( 'Open history queries', 'cosplay-event-attendees-manager' ) );
		foreach ( (array) $counts['gallery_events'] as $event ) {
			$n = isset( $event['total'] ) ? (int) $event['total'] : 0;
			$add(
				'gallery',
				$n,
				sprintf(
					/* translators: %s: event title. */
					_n( 'Gallery photo pending for %s', 'Gallery photos pending for %s', $n, 'cosplay-event-attendees-manager' ),
					isset( $event['title'] ) ? $event['title'] : ''
				),
				add_query_arg( array( 'page' => 'ceam-event-gallery', 'event_id' => isset( $event['event_id'] ) ? absint( $event['event_id'] ) : 0 ), admin_url( 'admin.php' ) ),
				__( 'Review photos', 'cosplay-event-attendees-manager' ),
				isset( $event['event_id'] ) ? absint( $event['event_id'] ) : 0
			);
		}
		$n = (int) $counts['mail'];
		$add( 'mail', $n, _n( 'Mail queue item stuck', 'Mail queue items stuck', $n, 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-mail-queue' ), __( 'Open mail queue', 'cosplay-event-attendees-manager' ) );
		return $rows;
	}

	/**
	 * At a glance counts and next events.
	 *
	 * @return array
	 */
	public static function summary() {
		$ready = current_user_can( 'manage_options' ) && CEAM_DB_VERSION === get_option( 'ceam_db_version' );
		if ( ! $ready ) {
			return array( 'ready' => false, 'members' => 0, 'with_profile' => 0, 'no_profile' => 0, 'upcoming' => 0, 'confirmed' => 0, 'characters' => 0, 'characters_claimed' => 0, 'next_events' => array(), 'next_dated' => null );
		}
		global $wpdb;
		$t       = CEAM_Database::get_table_names();
		$suppressed = $wpdb->suppress_errors( true );
		$members    = CEAM_Members::get_member_counts();
		$wpdb->suppress_errors( $suppressed );
		$members    = array_merge( array( 'total' => 0, 'with_profile' => 0 ), is_array( $members ) ? $members : array() );
		$today   = current_time( 'Y-m-d' );
		$where   = "e.status <> 'archived' AND (e.end_date >= %s OR (e.end_date IS NULL AND (e.start_date IS NULL OR e.start_date >= %s)))";
		$upcoming = self::safe_count( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['events']} e WHERE {$where}", $today, $today ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed condition.
		$events = self::safe_results( $wpdb->prepare(
			"SELECT e.id, e.title, e.status, e.start_date, e.end_date, e.planned_month, e.registration_open, e.registration_close, (SELECT COUNT(*) FROM {$t['registrations']} r WHERE r.event_id = e.id AND r.status = 'confirmed') AS confirmed FROM {$t['events']} e WHERE {$where} ORDER BY COALESCE(e.start_date, e.planned_month, '9999-12-31') ASC, e.id ASC LIMIT 3", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed condition.
			$today,
			$today
		) );
		$dated = self::safe_results( $wpdb->prepare(
			"SELECT e.id, e.title, e.status, e.start_date, e.end_date, e.planned_month, e.registration_open, e.registration_close, 0 AS confirmed FROM {$t['events']} e WHERE {$where} AND e.start_date IS NOT NULL ORDER BY e.start_date ASC, e.id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed condition.
			$today,
			$today
		) );
		return array(
			'ready'        => true,
			'members'      => (int) $members['total'],
			'with_profile' => (int) $members['with_profile'],
			'no_profile'   => max( 0, (int) $members['total'] - (int) $members['with_profile'] ),
			'upcoming'     => $upcoming,
			'confirmed'    => self::safe_count( "SELECT COUNT(*) FROM {$t['registrations']} WHERE status = 'confirmed'" ),
			'characters'   => self::safe_count( "SELECT COUNT(*) FROM {$t['characters']}" ),
			// 0.88.0: listed and claimed are counted apart, so
			// a bigger researched catalogue can never read as
			// if every listed name were one of ours. Claimed
			// is the distinct active characters at least one
			// member portrays, derived from member_characters
			// as everywhere else.
			'characters_claimed' => self::safe_count( "SELECT COUNT(DISTINCT mc.character_id) FROM {$t['member_characters']} mc INNER JOIN {$t['characters']} c ON c.id = mc.character_id WHERE c.status = 'active'" ),
			'next_events'  => $events,
			'next_dated'   => $dated ? $dated[0] : null,
		);
	}

	/**
	 * Plain event date text.
	 *
	 * @param object $event Event row.
	 * @return string
	 */
	public static function event_date_text( $event ) {
		if ( ! empty( $event->start_date ) ) {
			$format = get_option( 'date_format' );
			$start  = date_i18n( $format, strtotime( $event->start_date . ' 12:00:00' ) );
			if ( ! empty( $event->end_date ) && $event->end_date !== $event->start_date ) {
				return $start . ' to ' . date_i18n( $format, strtotime( $event->end_date . ' 12:00:00' ) );
			}
			return $start;
		}
		if ( ! empty( $event->planned_month ) ) {
			return sprintf(
				/* translators: %s: planned month and year. */
				__( '%s, date to confirm', 'cosplay-event-attendees-manager' ),
				date_i18n( 'F Y', strtotime( $event->planned_month . ' 12:00:00' ) )
			);
		}
		return __( 'Date to confirm', 'cosplay-event-attendees-manager' );
	}

	/**
	 * Plain registration state for a next event.
	 *
	 * @param object $event Event row.
	 * @return string
	 */
	public static function event_state_text( $event ) {
		if ( empty( $event->start_date ) && empty( $event->end_date ) ) {
			return __( 'Planned', 'cosplay-event-attendees-manager' );
		}
		$now = current_time( 'mysql' );
		if ( 'open' === $event->status && ! empty( $event->registration_open ) && $event->registration_open > $now ) {
			return sprintf(
				/* translators: %s: registration opening date. */
				__( 'Registration opens %s', 'cosplay-event-attendees-manager' ),
				date_i18n( get_option( 'date_format' ), strtotime( $event->registration_open ) )
			);
		}
		if ( 'open' === $event->status && ( empty( $event->registration_close ) || $event->registration_close >= $now ) ) {
			return __( 'Registration open', 'cosplay-event-attendees-manager' );
		}
		$labels = array(
			'draft'  => __( 'Draft', 'cosplay-event-attendees-manager' ),
			'open'   => __( 'Registration closed', 'cosplay-event-attendees-manager' ),
			'closed' => __( 'Closed', 'cosplay-event-attendees-manager' ),
		);
		return isset( $labels[ $event->status ] ) ? $labels[ $event->status ] : ucfirst( (string) $event->status );
	}

	/**
	 * Print Needs doing rows as counts and links only.
	 *
	 * The WordPress Dashboard widget form. Overview itself
	 * expands these rows in CEAM_Needs_Doing (0.85.0); the
	 * widget keeps no names and no actions.
	 *
	 * @param bool $widget Compact widget form.
	 * @return void
	 */
	public static function render_action_rows( $widget = false ) {
		$rows = self::action_rows();
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nothing needs doing.', 'cosplay-event-attendees-manager' ) . '</p>';
			return;
		}
		echo '<ul class="ceam-needs-doing">';
		foreach ( $rows as $row ) {
			echo '<li><span class="update-plugins count-' . esc_attr( $row['count'] ) . '"><span class="plugin-count" aria-hidden="true">' . esc_html( number_format_i18n( $row['count'] ) ) . '</span><span class="screen-reader-text">' . esc_html( number_format_i18n( $row['count'] ) ) . '</span></span> ';
			if ( $widget ) {
				echo '<a href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['label'] ) . '</a>';
			} else {
				echo '<span class="ceam-needs-doing-label">' . esc_html( $row['label'] ) . '</span> <a href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['action'] ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Load the small plain admin layout where it is used.
	 *
	 * @return void
	 */
	public static function enqueue_styles() {
		global $pagenow;
		if ( current_user_can( 'manage_options' ) && ( 'index.php' === $pagenow || 'ceam-dashboard' === self::current_page() ) ) {
			wp_enqueue_style( 'ceam-admin' );
		}
	}

	/**
	 * Register the administrators only WordPress Dashboard widget.
	 *
	 * @return void
	 */
	public static function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'ceam_event_attendees', __( 'Event Attendees', 'cosplay-event-attendees-manager' ), array( __CLASS__, 'render_dashboard_widget' ) );
	}

	/**
	 * Print the WordPress Dashboard widget. Aggregate counts only.
	 *
	 * @return void
	 */
	public static function render_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$summary = self::summary();
		echo '<h3>' . esc_html__( 'Needs doing', 'cosplay-event-attendees-manager' ) . '</h3>';
		self::render_action_rows( true );
		echo '<p>' . esc_html( sprintf(
			/* translators: 1: members, 2: members with a profile, 3: confirmed registrations. */
			__( '%1$s members, %2$s with a profile, %3$s confirmed registrations', 'cosplay-event-attendees-manager' ),
			number_format_i18n( $summary['members'] ),
			number_format_i18n( $summary['with_profile'] ),
			number_format_i18n( $summary['confirmed'] )
		) ) . '</p>';
		if ( $summary['next_dated'] ) {
			echo '<p>' . esc_html( sprintf(
				/* translators: 1: event title, 2: event date. */
				__( 'Next: %1$s, %2$s', 'cosplay-event-attendees-manager' ),
				$summary['next_dated']->title,
				self::event_date_text( $summary['next_dated'] )
			) ) . '</p>';
		}
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=ceam-dashboard' ) ) . '">' . esc_html__( 'Open Event Attendees', 'cosplay-event-attendees-manager' ) . '</a></p>';
	}
}
