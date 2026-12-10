<?php
if(!defined('ABSPATH')){exit;}
class CEAM_Plugin{
private $admin,$public,$registration_views,$registration_admin,$character_proposals,$character_directory,$event_fields_admin,$member_portal,$onboarding,$members,$mail,$reports,$archive,$awards,$groups,$help,$event_files,$event_gallery,$event_info,$character_cards;
public function __construct(){$this->admin=new CEAM_Admin();$this->public=new CEAM_Public();$this->registration_views=new CEAM_Registration_Views();$this->registration_admin=new CEAM_Registration_Admin();$this->character_proposals=new CEAM_Character_Proposals();$this->character_directory=new CEAM_Character_Directory();$this->event_fields_admin=new CEAM_Event_Fields_Admin();$this->member_portal=new CEAM_Member_Portal();$this->onboarding=new CEAM_Onboarding();$this->members=new CEAM_Members();$this->mail=new CEAM_Mail();$this->reports=new CEAM_Reports();$this->archive=new CEAM_Archive();$this->awards=new CEAM_Awards();$this->groups=new CEAM_Groups();$this->help=new CEAM_Help();$this->event_files=new CEAM_Event_Files();$this->event_gallery=new CEAM_Event_Gallery();$this->event_info=new CEAM_Event_Info();$this->character_cards=new CEAM_Character_Cards();}
public function run(){if(get_option('ceam_db_version')!==CEAM_DB_VERSION)CEAM_Database::install();$this->admin->init();$this->members->init();$this->reports->init();$this->archive->init();$this->awards->init();$this->groups->init();$this->help->init();$this->event_files->init();$this->event_gallery->init();$this->event_info->init();$this->character_cards->init();$this->mail->init();$this->public->init();$this->registration_views->init();$this->registration_admin->init();$this->character_proposals->init();$this->character_directory->init();$this->event_fields_admin->init();$this->member_portal->init();$this->onboarding->init();CEAM_Login_Box::init();CEAM_Stats::init();CEAM_Updater::init();add_filter('login_message',array($this,'closed_account_notice'));add_action('admin_enqueue_scripts',array($this,'register_admin_assets'));add_action('wp_enqueue_scripts',array($this,'register_public_assets'));}
public function register_admin_assets(){wp_register_style('ceam-admin',CEAM_URL.'assets/css/ceam-admin.css',array(),$this->asset_version('assets/css/ceam-admin.css'));}
public function register_public_assets(){wp_register_style('ceam-public',CEAM_URL.'assets/css/ceam-public.css',array(),$this->asset_version('assets/css/ceam-public.css'));wp_register_script('ceam-public',CEAM_URL.'assets/js/ceam-public.js',array(),$this->asset_version('assets/js/ceam-public.js'),true);}
// 0.19.0: after an account closure the member lands on wp-login.php
// with ?ceam_account_closed=1, so tell them what happened instead of
// leaving them staring at the login form.
public function closed_account_notice($message){if(isset($_GET['ceam_account_closed'])&&'1'===$_GET['ceam_account_closed']){$message.='<p class="message">'.esc_html__('Your account has been closed and your personal information deleted.','cosplay-event-attendees-manager').'</p>';}return $message;}
// Asset versions change with each build: the stylesheet/script URL
// carries the file's modification time, so a browser cannot keep
// serving a cached copy from an earlier build that shared the same
// version number (0.18.3 was installed twice and the old CSS won
// until a hard refresh). Falls back to CEAM_VERSION if unreadable.
private function asset_version($relative_path){$path=CEAM_PATH.$relative_path;$mtime=@filemtime($path);return false!==$mtime?(string)$mtime:CEAM_VERSION;}
}