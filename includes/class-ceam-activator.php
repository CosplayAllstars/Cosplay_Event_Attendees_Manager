<?php
/**
 * Plugin activation routines.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Activator {

	/**
	 * Run activation tasks.
	 *
	 * The initial foundation deliberately creates no event tables. The final
	 * schema will be installed once the event and attendance relationships
	 * have been agreed and documented.
	 *
	 * @return void
	 */
	public static function activate() {
		add_option( 'ceam_version', CEAM_VERSION );
		add_option( 'ceam_db_version', CEAM_DB_VERSION );
		add_option( 'ceam_installed_at', current_time( 'mysql', true ) );
	}
}
