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
		// 0.78.0: stop the bulk mail queue job too. Queued
		// rows stay exactly as they are and CEAM_Mail::init()
		// schedules the job again on reactivation, so
		// deactivating pauses bulk mail rather than losing it.
		wp_clear_scheduled_hook( CEAM_Mail::CRON_HOOK );
		// 0.93.0: stop the daily profile view rollup too.
		// The counted rows stay exactly as they are and
		// CEAM_Profile_Views::init() schedules the job
		// again on reactivation.
		wp_clear_scheduled_hook( CEAM_Profile_Views::CRON_HOOK );
		// 0.19.0: drop the pretty member-URL rewrite rule again.
		flush_rewrite_rules();
	}
}
