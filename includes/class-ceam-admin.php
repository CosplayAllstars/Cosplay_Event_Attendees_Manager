<?php
/**
 * WordPress administration interface.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Admin {

	/**
	 * Event administration component.
	 *
	 * @var CEAM_Event_Admin
	 */
	private $events;

	/**
	 * Activity administration component.
	 *
	 * @var CEAM_Slot_Admin
	 */
	private $slots;

	/**
	 * Character administration component.
	 *
	 * @var CEAM_Character_Admin
	 */
	private $characters;

	/**
	 * Slot-specific character rule administration component.
	 *
	 * @var CEAM_Slot_Character_Rule_Admin
	 */
	private $slot_character_rules;

	/** Catalogue tools component. */
	private $catalogue_tools;

	/**
	 * Initialise administration components.
	 */
	public function __construct() {
		$this->events               = new CEAM_Event_Admin();
		$this->slots                = new CEAM_Slot_Admin();
		$this->characters           = new CEAM_Character_Admin();
		$this->slot_character_rules = new CEAM_Slot_Character_Rule_Admin();
		$this->catalogue_tools = new CEAM_Catalogue_Tools();
	}

	/**
	 * Register administration hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		$this->events->init();
		$this->slots->init();
		$this->characters->init();
		$this->slot_character_rules->init();
		$this->catalogue_tools->init();
	}

	/**
	 * Add the plugin's top-level administration page.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_menu_page(
			__( 'Cosplay Event Attendees', 'cosplay-event-attendees-manager' ),
			__( 'Event Attendees', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-dashboard',
			array( $this, 'render_dashboard' ),
			'dashicons-groups',
			58
		);
	}

	/**
	 * Render the dashboard.
	 *
	 * @return void
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) );
		}

		global $wpdb;
		$tables      = CEAM_Database::get_table_names();
		$db_ready    = CEAM_DB_VERSION === get_option( 'ceam_db_version' );
		$event_count = $db_ready ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['events']}" ) : 0;
		$dashboard_events = $db_ready ? $wpdb->get_results( "SELECT e.id, e.title, e.status, COUNT(DISTINCT da.character_id) AS character_count, COUNT(DISTINCT da.id) AS allocation_count FROM {$tables['events']} e LEFT JOIN {$tables['daily_allocations']} da ON da.event_id = e.id AND da.status = 'active' GROUP BY e.id ORDER BY e.start_date ASC, e.id ASC" ) : array();
		$db_error    = get_option( 'ceam_db_error' );

		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Cosplay Event Attendees Manager', 'cosplay-event-attendees-manager' ); ?></h1>
			<p><?php esc_html_e( 'Manage Cosplay Allstars events and, as the system develops, member registrations and character allocations.', 'cosplay-event-attendees-manager' ); ?></p>

			<?php if ( $db_error ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $db_error ); ?></p></div>
			<?php endif; ?>

			<div class="notice notice-info inline">
				<p>
					<strong><?php echo esc_html( sprintf( __( 'Plugin version %s', 'cosplay-event-attendees-manager' ), CEAM_VERSION ) ); ?></strong>
					<?php esc_html_e( 'Event, activity, character catalogue, activity-specific rules, initial member registration, catalogue import/export and demo dataset tools are available. Administrator registration management and character proposal submission/moderation are available. The member character directory remains under development.', 'cosplay-event-attendees-manager' ); ?>
				</p>
			</div>

			<h2><?php esc_html_e( 'Current records', 'cosplay-event-attendees-manager' ); ?></h2>
			<table class="widefat striped" style="max-width: 700px;">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Events', 'cosplay-event-attendees-manager' ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $event_count ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Database version', 'cosplay-event-attendees-manager' ); ?></th>
						<td><?php echo esc_html( $db_ready ? get_option( 'ceam_db_version' ) : __( 'Not ready', 'cosplay-event-attendees-manager' ) ); ?></td>
					</tr>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Event overview', 'cosplay-event-attendees-manager' ); ?></h2>
			<?php if ( empty( $dashboard_events ) ) : ?>
				<p><?php esc_html_e( 'No events have been created yet.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width: 900px;">
					<thead><tr><th><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Unique characters', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Character allocations', 'cosplay-event-attendees-manager' ); ?></th></tr></thead><tbody>
					<?php foreach ( $dashboard_events as $dashboard_event ) : ?>
						<tr><td><a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events' ) ); ?>"><strong><?php echo esc_html( $dashboard_event->title ); ?></strong></a><br><small><?php echo esc_html( sprintf( __( 'Event ID: %d', 'cosplay-event-attendees-manager' ), $dashboard_event->id ) ); ?></small></td><td><?php echo esc_html( ucfirst( $dashboard_event->status ) ); ?></td><td><?php echo esc_html( number_format_i18n( $dashboard_event->character_count ) ); ?></td><td><?php echo esc_html( number_format_i18n( $dashboard_event->allocation_count ) ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events' ) ); ?>"><?php esc_html_e( 'Manage events', 'cosplay-event-attendees-manager' ); ?></a></p>
		</div>
		<?php
	}
}
