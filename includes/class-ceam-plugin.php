<?php
/**
 * Main plugin loader.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Plugin {

	/**
	 * Admin component.
	 *
	 * @var CEAM_Admin
	 */
	private $admin;

	/**
	 * Public component.
	 *
	 * @var CEAM_Public
	 */
	private $public;

	private $registration_views;

	private $registration_admin;

	private $character_proposals;

	/**
	 * Initialise components.
	 */
	public function __construct() {
		$this->admin  = new CEAM_Admin();
		$this->public = new CEAM_Public();
		$this->registration_views = new CEAM_Registration_Views();
		$this->registration_admin = new CEAM_Registration_Admin();
		$this->character_proposals = new CEAM_Character_Proposals();
	}

	/**
	 * Register plugin hooks.
	 *
	 * @return void
	 */
	public function run() {
		$this->maybe_upgrade_database();

		$this->admin->init();
		$this->public->init();
		$this->registration_views->init();
		$this->registration_admin->init();
		$this->character_proposals->init();

		add_action( 'admin_enqueue_scripts', array( $this, 'register_admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_public_assets' ) );
	}

	/**
	 * Apply database upgrades when the stored schema version is behind.
	 *
	 * @return void
	 */
	private function maybe_upgrade_database() {
		if ( get_option( 'ceam_db_version' ) !== CEAM_DB_VERSION ) {
			CEAM_Database::install();
		}
	}

	/**
	 * Register admin assets.
	 *
	 * @return void
	 */
	public function register_admin_assets() {
		wp_register_style(
			'ceam-admin',
			CEAM_URL . 'assets/css/ceam-admin.css',
			array(),
			CEAM_VERSION
		);
	}

	/**
	 * Register public assets. Public components enqueue them when rendered.
	 *
	 * @return void
	 */
	public function register_public_assets() {
		wp_register_style(
			'ceam-public',
			CEAM_URL . 'assets/css/ceam-public.css',
			array(),
			CEAM_VERSION
		);

		wp_register_script(
			'ceam-public',
			CEAM_URL . 'assets/js/ceam-public.js',
			array(),
			CEAM_VERSION,
			true
		);
	}
}
