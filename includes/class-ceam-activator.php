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
	 * @return void
	 */
	public static function activate() {
		CEAM_Database::install();

		if ( ! get_option( 'ceam_installed_at' ) ) {
			add_option( 'ceam_installed_at', current_time( 'mysql', true ) );
		}
	}
}
