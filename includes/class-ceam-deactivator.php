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
		// 0.26.0 (Stage 8): stop the daily auto-archive job.
		// CEAM_Archive::init() schedules it again if the plugin
		// is reactivated.
		wp_clear_scheduled_hook( CEAM_Archive::CRON_HOOK );
		// 0.19.0: drop the pretty member-URL rewrite rule again.
		flush_rewrite_rules();
	}
}
