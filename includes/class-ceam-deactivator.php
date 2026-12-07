<?php
/**
 * Plugin deactivation routines.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Deactivator {

	/**
	 * Run deactivation tasks.
	 *
	 * Deactivation intentionally preserves all plugin options and data.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// No scheduled tasks or temporary resources exist in version 0.1.0.
		// 0.19.0: drop the pretty member-URL rewrite rule again.
		flush_rewrite_rules();
	}
}
