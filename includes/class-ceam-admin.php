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
	 * Register administration hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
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
	 * Render the initial dashboard.
	 *
	 * @return void
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) );
		}

		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Cosplay Event Attendees Manager', 'cosplay-event-attendees-manager' ); ?></h1>

			<p><?php esc_html_e( 'The plugin foundation is installed. Event, registration and character-management features will be added in subsequent development milestones.', 'cosplay-event-attendees-manager' ); ?></p>

			<div class="notice notice-info inline">
				<p>
					<strong><?php esc_html_e( 'Development version 0.1.0', 'cosplay-event-attendees-manager' ); ?></strong>
					<?php esc_html_e( 'No event or member data is currently stored by this plugin.', 'cosplay-event-attendees-manager' ); ?>
				</p>
			</div>

			<h2><?php esc_html_e( 'Installation details', 'cosplay-event-attendees-manager' ); ?></h2>
			<table class="widefat striped" style="max-width: 700px;">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Plugin version', 'cosplay-event-attendees-manager' ); ?></th>
						<td><?php echo esc_html( CEAM_VERSION ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Database version', 'cosplay-event-attendees-manager' ); ?></th>
						<td><?php echo esc_html( get_option( 'ceam_db_version', 'Not installed' ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'WordPress user integration', 'cosplay-event-attendees-manager' ); ?></th>
						<td><?php esc_html_e( 'Uses existing WordPress accounts; no separate member accounts are created.', 'cosplay-event-attendees-manager' ); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}
}
