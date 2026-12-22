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

		// 0.26.0 (Stage 8): the daily auto-archive job. It is
		// also (re)scheduled from CEAM_Archive::init(), because
		// updating the plugin by replacing its files does not
		// re-run this hook.
		if ( ! wp_next_scheduled( CEAM_Archive::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', CEAM_Archive::CRON_HOOK );
		}

		// 0.93.0: the daily profile view rollup, in the
		// same position as the auto-archive job above. It
		// is also (re)scheduled from
		// CEAM_Profile_Views::init().
		if ( ! wp_next_scheduled( CEAM_Profile_Views::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', CEAM_Profile_Views::CRON_HOOK );
		}

		// 0.19.0: pretty member URLs. The directory rewrite rule is
		// registered on init, which has already fired on the activation
		// request, so register it here as well and flush - otherwise
		// /members-directory/<name> would 404 until the next flush
		// (for example, re-saving Settings → Permalinks).
		// 0.50.0: the public event rule is in the same position, so
		// both rules are registered before the one flush - flushing
		// with either missing would store a rule set without it.
		// ceam_rewrite_version is deliberately not recorded here:
		// activation can happen before an events page exists, and
		// the 0.50.1 stored-rule check on wp_loaded stamps it only
		// once the exact event rule is really in the stored rules.
		$portal = new CEAM_Member_Portal();
		$portal->register_member_rewrite_rules();
		$public = new CEAM_Public();
		$public->register_event_rewrite_rules();
		flush_rewrite_rules();
	}
}
