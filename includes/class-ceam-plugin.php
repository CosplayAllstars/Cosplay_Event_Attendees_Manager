<?php
if(!defined('ABSPATH')){exit;}
class CEAM_Plugin{
private $admin,$public,$registration_views,$registration_admin,$character_proposals,$character_directory,$event_fields_admin,$member_portal;
public function __construct(){$this->admin=new CEAM_Admin();$this->public=new CEAM_Public();$this->registration_views=new CEAM_Registration_Views();$this->registration_admin=new CEAM_Registration_Admin();$this->character_proposals=new CEAM_Character_Proposals();$this->character_directory=new CEAM_Character_Directory();$this->event_fields_admin=new CEAM_Event_Fields_Admin();$this->member_portal=new CEAM_Member_Portal();}
public function run(){if(get_option('ceam_db_version')!==CEAM_DB_VERSION)CEAM_Database::install();$this->admin->init();$this->public->init();$this->registration_views->init();$this->registration_admin->init();$this->character_proposals->init();$this->character_directory->init();$this->event_fields_admin->init();$this->member_portal->init();add_action('admin_enqueue_scripts',array($this,'register_admin_assets'));add_action('wp_enqueue_scripts',array($this,'register_public_assets'));}
public function register_admin_assets(){wp_register_style('ceam-admin',CEAM_URL.'assets/css/ceam-admin.css',array(),CEAM_VERSION);}
public function register_public_assets(){wp_register_style('ceam-public',CEAM_URL.'assets/css/ceam-public.css',array(),CEAM_VERSION);wp_register_script('ceam-public',CEAM_URL.'assets/js/ceam-public.js',array(),CEAM_VERSION,true);}
}