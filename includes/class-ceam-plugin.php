<?php
if(!defined('ABSPATH')){exit;}
class CEAM_Plugin{
private $admin,$public,$registration_views,$registration_admin,$character_proposals,$character_directory,$event_fields_admin,$member_portal;
public function __construct(){$this->admin=new CEAM_Admin();$this->public=new CEAM_Public();$this->registration_views=new CEAM_Registration_Views();$this->registration_admin=new CEAM_Registration_Admin();$this->character_proposals=new CEAM_Character_Proposals();$this->character_directory=new CEAM_Character_Directory();$this->event_fields_admin=new CEAM_Event_Fields_Admin();$this->member_portal=new CEAM_Member_Portal();}
public function run(){if(get_option('ceam_db_version')!==CEAM_DB_VERSION)CEAM_Database::install();$this->admin->init();$this->public->init();$this->registration_views->init();$this->registration_admin->init();$this->character_proposals->init();$this->character_directory->init();$this->event_fields_admin->init();$this->member_portal->init();CEAM_Login_Box::init();add_action('admin_enqueue_scripts',array($this,'register_admin_assets'));add_action('wp_enqueue_scripts',array($this,'register_public_assets'));}
public function register_admin_assets(){wp_register_style('ceam-admin',CEAM_URL.'assets/css/ceam-admin.css',array(),$this->asset_version('assets/css/ceam-admin.css'));}
public function register_public_assets(){wp_register_style('ceam-public',CEAM_URL.'assets/css/ceam-public.css',array(),$this->asset_version('assets/css/ceam-public.css'));wp_register_script('ceam-public',CEAM_URL.'assets/js/ceam-public.js',array(),$this->asset_version('assets/js/ceam-public.js'),true);}
// Asset versions change with each build: the stylesheet/script URL
// carries the file's modification time, so a browser cannot keep
// serving a cached copy from an earlier build that shared the same
// version number (0.18.3 was installed twice and the old CSS won
// until a hard refresh). Falls back to CEAM_VERSION if unreadable.
private function asset_version($relative_path){$path=CEAM_PATH.$relative_path;$mtime=@filemtime($path);return false!==$mtime?(string)$mtime:CEAM_VERSION;}
}