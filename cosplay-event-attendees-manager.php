<?php
/**
 * Plugin Name: Cosplay Event Attendees Manager
 * Description: Event registration and character allocation management for Cosplay Allstars
 * Version: 0.56.0
 * Author: K2Joom
 * Author URI: https://k2joom.com/
 * Text Domain: cosplay-event-attendees-manager
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */
if(!defined('ABSPATH')){exit;}
define('CEAM_VERSION','0.56.0');define('CEAM_DB_VERSION','1.9.0');define('CEAM_FILE',__FILE__);define('CEAM_PATH',plugin_dir_path(__FILE__));define('CEAM_URL',plugin_dir_url(__FILE__));define('CEAM_BASENAME',plugin_basename(__FILE__));
require_once CEAM_PATH.'includes/class-ceam-faults.php';require_once CEAM_PATH.'includes/class-ceam-database.php';require_once CEAM_PATH.'includes/class-ceam-activator.php';require_once CEAM_PATH.'includes/class-ceam-deactivator.php';require_once CEAM_PATH.'includes/class-ceam-reorder.php';require_once CEAM_PATH.'includes/class-ceam-admin.php';require_once CEAM_PATH.'includes/class-ceam-event-admin.php';require_once CEAM_PATH.'includes/class-ceam-slot-admin.php';require_once CEAM_PATH.'includes/class-ceam-character-admin.php';require_once CEAM_PATH.'includes/class-ceam-slot-character-rule-admin.php';require_once CEAM_PATH.'includes/class-ceam-public.php';require_once CEAM_PATH.'includes/class-ceam-registration-views.php';require_once CEAM_PATH.'includes/class-ceam-registration-admin.php';require_once CEAM_PATH.'includes/class-ceam-character-proposals.php';require_once CEAM_PATH.'includes/class-ceam-character-directory.php';require_once CEAM_PATH.'includes/class-ceam-login-box.php';require_once CEAM_PATH.'includes/class-ceam-stats.php';require_once CEAM_PATH.'includes/class-ceam-event-fields-admin.php';require_once CEAM_PATH.'includes/class-ceam-catalogue-tools.php';require_once CEAM_PATH.'includes/class-ceam-member-portal.php';require_once CEAM_PATH.'includes/class-ceam-onboarding.php';require_once CEAM_PATH.'includes/class-ceam-members.php';require_once CEAM_PATH.'includes/class-ceam-mail.php';require_once CEAM_PATH.'includes/class-ceam-reports.php';require_once CEAM_PATH.'includes/class-ceam-archive.php';require_once CEAM_PATH.'includes/class-ceam-awards.php';require_once CEAM_PATH.'includes/class-ceam-groups.php';require_once CEAM_PATH.'includes/class-ceam-help.php';require_once CEAM_PATH.'includes/class-ceam-event-files.php';require_once CEAM_PATH.'includes/class-ceam-event-gallery.php';require_once CEAM_PATH.'includes/class-ceam-event-info.php';require_once CEAM_PATH.'includes/class-ceam-character-cards.php';require_once CEAM_PATH.'includes/class-ceam-enquiries.php';require_once CEAM_PATH.'includes/class-ceam-admin-help.php';require_once CEAM_PATH.'includes/class-ceam-updater.php';require_once CEAM_PATH.'includes/class-ceam-plugin.php';
register_activation_hook(CEAM_FILE,array('CEAM_Activator','activate'));register_deactivation_hook(CEAM_FILE,array('CEAM_Deactivator','deactivate'));
function ceam_run_plugin(){ $plugin=new CEAM_Plugin();$plugin->run();}add_action('plugins_loaded','ceam_run_plugin');
function ceam_register_image_sizes(){add_image_size('ceam-character-square',396,396,true);}add_action('after_setup_theme','ceam_register_image_sizes');