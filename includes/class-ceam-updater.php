<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Self-update checks against the plugin's public GitHub
 * repository (0.27.1, Simon's request): WordPress's own update
 * flow is fed the version published on the repository's main
 * branch, so a landed release appears on the Plugins screen
 * and under Dashboard → Updates and installs with the normal
 * one click - no more download-and-upload for main releases.
 * Branch builds are never offered: only main is tracked.
 *
 * The repository is public, so the check needs no token: it
 * reads the plugin file's Version header from the raw file on
 * main, cached in a transient so the check is polite (12 hours
 * after a successful read, 1 hour after a failed one). The
 * download package is the main-branch ZIP from codeload; its
 * folder is named after the repository and branch, so
 * upgrader_source_selection renames it to this plugin's actual
 * folder during installation.
 *
 * The whole mechanism can be turned off in Settings
 * ("Plugin updates"), defaulting to on.
 */
class CEAM_Updater {

	const REPO_OWNER     = 'CosplayAllstars';
	const REPO_NAME      = 'Cosplay_Event_Attendees_Manager';
	const REPO_BRANCH    = 'main';
	const ENABLED_OPTION = 'ceam_github_updates_enabled';
	const CACHE_KEY      = 'ceam_github_latest_version';

	/**
	 * Hook the updater into WordPress's update flow.
	 *
	 * The update_plugins transient filter and the
	 * process-complete action are registered in EVERY
	 * context, not just admin (0.28.5): WordPress also
	 * rebuilds the update_plugins transient from WP-Cron
	 * (wp_update_plugins), and a rebuild that runs without
	 * the filter strips this plugin's offer from the
	 * transient - the offer then vanishes from the Plugins
	 * screen and Dashboard → Updates, and clicking
	 * "Update now" against a stripped transient fails with
	 * "The plugin is at the latest version." The check
	 * costs little outside admin: remote_version() is
	 * transient-cached (12 hours after a successful read,
	 * 1 hour after a failure), so a cron-context rebuild
	 * costs at most one GitHub read per cache window. The
	 * remaining hooks only serve admin screens, so they
	 * stay admin-only.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_for_update' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache_after_update' ), 10, 2 );
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'rename_source' ), 10, 4 );
	}

	/**
	 * Whether GitHub update checks are enabled (Settings →
	 * Plugin updates; default on).
	 *
	 * @return bool
	 */
	public static function updates_enabled() {
		return 'no' !== get_option( self::ENABLED_OPTION, 'yes' );
	}

	/**
	 * The repository home page.
	 *
	 * @return string
	 */
	public static function repo_url() {
		return 'https://github.com/' . self::REPO_OWNER . '/' . self::REPO_NAME;
	}

	/**
	 * The main-branch ZIP WordPress downloads when updating.
	 *
	 * @return string
	 */
	private static function package_url() {
		return 'https://codeload.github.com/' . self::REPO_OWNER . '/' . self::REPO_NAME . '/zip/refs/heads/' . self::REPO_BRANCH;
	}

	/**
	 * The latest version published on main, or '' when it
	 * cannot be determined. Cached: 12 hours after a
	 * successful read, 1 hour after a failure, so a network
	 * problem never turns into a request on every page load.
	 *
	 * @return string
	 */
	public static function remote_version() {
		$cached = get_transient( self::CACHE_KEY );
		if ( false !== $cached ) {
			return (string) $cached;
		}
		$version  = '';
		$url      = 'https://raw.githubusercontent.com/' . self::REPO_OWNER . '/' . self::REPO_NAME . '/' . self::REPO_BRANCH . '/cosplay-event-attendees-manager.php';
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'text/plain' ),
			)
		);
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$body = wp_remote_retrieve_body( $response );
			if ( preg_match( '/^[ \t]*\*?[ \t]*Version:[ \t]*([0-9]+\.[0-9]+\.[0-9]+)/m', $body, $matches ) ) {
				$version = $matches[1];
			}
		}
		set_transient( self::CACHE_KEY, $version, '' !== $version ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $version;
	}

	/**
	 * Feed the GitHub version into WordPress's plugin update
	 * transient when main is ahead of the installed version.
	 *
	 * @param mixed $transient The update_plugins transient.
	 * @return mixed
	 */
	public static function check_for_update( $transient ) {
		if ( ! self::updates_enabled() || ! is_object( $transient ) ) {
			return $transient;
		}
		$remote = self::remote_version();
		if ( '' === $remote ) {
			return $transient;
		}
		if ( version_compare( $remote, CEAM_VERSION, '>' ) ) {
			$item              = new stdClass();
			$item->id          = 'github.com/' . self::REPO_OWNER . '/' . self::REPO_NAME;
			$item->slug        = dirname( CEAM_BASENAME );
			$item->plugin      = CEAM_BASENAME;
			$item->new_version = $remote;
			$item->url         = self::repo_url();
			$item->package     = self::package_url();
			$transient->response[ CEAM_BASENAME ] = $item;
		} elseif ( isset( $transient->response[ CEAM_BASENAME ] ) ) {
			// Main is no longer ahead (for example the plugin
			// was updated by hand): drop any stale offer.
			unset( $transient->response[ CEAM_BASENAME ] );
		}
		return $transient;
	}

	/**
	 * The "View details" popup for this plugin, served from
	 * the GitHub information instead of wordpress.org.
	 *
	 * @param mixed  $result The plugins_api result.
	 * @param string $action The API action requested.
	 * @param object $args   The API arguments.
	 * @return mixed
	 */
	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || dirname( CEAM_BASENAME ) !== $args->slug ) {
			return $result;
		}
		$remote          = self::remote_version();
		$info            = new stdClass();
		$info->name      = 'Cosplay Event Attendees Manager';
		$info->slug      = dirname( CEAM_BASENAME );
		$info->version   = '' !== $remote ? $remote : CEAM_VERSION;
		$info->author    = 'Cosplay Allstars';
		$info->homepage  = self::repo_url();
		$info->download_link = self::package_url();
		$info->sections  = array(
			'description' => '<p>' . esc_html__( 'Event registration, member profiles, a character catalogue and reporting for Cosplay Allstars. This plugin is distributed through its GitHub repository; updates are published on the main branch.', 'cosplay-event-attendees-manager' ) . '</p>',
			'changelog'   => '<p>' . esc_html__( 'See the changelog file in the repository for the full history of each version.', 'cosplay-event-attendees-manager' ) . '</p>',
		);
		return $info;
	}

	/**
	 * GitHub's ZIP extracts to a folder named after the
	 * repository and branch ("Cosplay_Event_Attendees_Manager-main");
	 * rename it to this plugin's actual folder so the update
	 * lands in place, whatever the folder is called.
	 *
	 * @param string $source        The extracted source folder.
	 * @param string $remote_source The folder sources extract into.
	 * @param object $upgrader      The upgrader instance (unused).
	 * @param array  $hook_extra    Extra upgrade context.
	 * @return string
	 */
	public static function rename_source( $source, $remote_source, $upgrader, $hook_extra ) {
		if ( empty( $hook_extra['plugin'] ) || CEAM_BASENAME !== $hook_extra['plugin'] ) {
			return $source;
		}
		$expected = trailingslashit( $remote_source ) . dirname( CEAM_BASENAME );
		// The returned path must keep its trailing slash: core's
		// check_package() runs after this filter on the same hook
		// and globs "<path>*.php" - an unslashed path makes it look
		// in the parent folder and the update fails with "No valid
		// plugins were found." (fixed 0.28.1).
		if ( trailingslashit( $source ) === trailingslashit( $expected ) ) {
			return trailingslashit( $expected );
		}
		global $wp_filesystem;
		if ( $wp_filesystem && $wp_filesystem->move( $source, $expected, true ) ) {
			return trailingslashit( $expected );
		}
		return $source;
	}

	/**
	 * After this plugin updates, forget the cached GitHub
	 * version so the next check reads the new state of main.
	 *
	 * @param object $upgrader   The upgrader instance (unused).
	 * @param array  $hook_extra Extra upgrade context.
	 * @return void
	 */
	public static function clear_cache_after_update( $upgrader, $hook_extra ) {
		if ( isset( $hook_extra['type'] ) && 'plugin' === $hook_extra['type']
			&& isset( $hook_extra['action'] ) && 'update' === $hook_extra['action']
			&& isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] )
			&& in_array( CEAM_BASENAME, $hook_extra['plugins'], true ) ) {
			delete_transient( self::CACHE_KEY );
		}
	}
}
