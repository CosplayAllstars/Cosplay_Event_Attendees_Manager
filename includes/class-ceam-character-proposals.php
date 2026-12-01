<?php
/**
 * Member character proposals and administrator moderation.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CEAM_Character_Proposals {
	public function init() {
		add_shortcode('ceam_character_proposal',array($this,'form'));
		add_action('init',array($this,'submit'));
		add_action('admin_menu',array($this,'menu'));
		add_action('admin_post_ceam_moderate_proposal',array($this,'moderate'));
		add_action('admin_post_ceam_hide_proposal',array($this,'hide'));
		add_action('admin_post_ceam_clear_actioned_proposals',array($this,'clear_actioned'));
	}
	public function form() {
		wp_enqueue_style('ceam-public');
		if(!is_user_logged_in())return CEAM_Login_Box::render(__('Please log in to propose a character.','cosplay-event-attendees-manager'));
		if(CEAM_DB_VERSION!==get_option('ceam_db_version'))return '<p>'.esc_html__('Character proposals are unavailable.','cosplay-event-attendees-manager').'</p>';
		$msg=get_transient('ceam_proposal_result_'.get_current_user_id());if($msg)delete_transient('ceam_proposal_result_'.get_current_user_id());
		$out='<div class="ceam-character-proposal">';
		if($msg){$type=is_array($msg)&&isset($msg['type'])?$msg['type']:'info';$text=is_array($msg)&&isset($msg['message'])?$msg['message']:$msg;$class='error'===$type?'ceam-notice-error':'ceam-notice-success';$role='error'===$type?'alert':'status';$out.='<div class="ceam-notice '.$class.'" role="'.$role.'"><p>'.esc_html($text).'</p></div>';}
		$out.='<form method="post">'.wp_nonce_field('ceam_submit_proposal','ceam_proposal_nonce',true,false).'<p><label>'.esc_html__('Character name','cosplay-event-attendees-manager').'<br><input type="text" name="ceam_proposal_name" maxlength="200" required></label></p><p><label>'.esc_html__('Franchise / Theme','cosplay-event-attendees-manager').'<br><input type="text" name="ceam_proposal_franchise" maxlength="200"></label></p><p><label>'.esc_html__('Description or reference notes','cosplay-event-attendees-manager').'<br><textarea name="ceam_proposal_description" rows="4"></textarea></label></p><p><button type="submit" name="ceam_submit_proposal" value="1">'.esc_html__('Submit character proposal','cosplay-event-attendees-manager').'</button></p></form></div>';
		return $out;
	}
	public function submit() {
		if(empty($_POST['ceam_submit_proposal'])||!is_user_logged_in())return;
		if(!isset($_POST['ceam_proposal_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ceam_proposal_nonce'])),'ceam_submit_proposal'))return;
		global $wpdb;$t=CEAM_Database::get_table_names();$name=isset($_POST['ceam_proposal_name'])?sanitize_text_field(wp_unslash($_POST['ceam_proposal_name'])):'';$fr=isset($_POST['ceam_proposal_franchise'])?sanitize_text_field(wp_unslash($_POST['ceam_proposal_franchise'])):'';$desc=isset($_POST['ceam_proposal_description'])?sanitize_textarea_field(wp_unslash($_POST['ceam_proposal_description'])):'';
		if(!$name){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>__('Enter a character name.','cosplay-event-attendees-manager')),60);return;}
		$dupe=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND LOWER(TRIM(franchise))=LOWER(TRIM(%s)) AND status='active' LIMIT 1",$name,$fr));if($dupe){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>__('This character already appears in the active catalogue. Contact an administrator if you believe a separate entry is required.','cosplay-event-attendees-manager')),60);return;}
		$now=current_time('mysql');$ok=$wpdb->insert($t['proposals'],array('proposed_by'=>get_current_user_id(),'character_name'=>$name,'franchise'=>$fr,'description'=>$desc,'status'=>'pending','created_at'=>$now,'updated_at'=>$now),array('%d','%s','%s','%s','%s','%s','%s'));
		set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>$ok?'success':'error','message'=>$ok?__('Your proposal has been submitted for administrator review.','cosplay-event-attendees-manager'):__('The proposal could not be saved. Please try again.','cosplay-event-attendees-manager')),60);
	}
	public function menu(){add_submenu_page('ceam-dashboard',__('Character proposals','cosplay-event-attendees-manager'),__('Character proposals','cosplay-event-attendees-manager'),'manage_options','ceam-proposals',array($this,'page'));}
	/**
	 * Proposal IDs hidden from the admin list. Hidden proposals are kept
	 * in the database, just in case; hiding only removes them from view.
	 *
	 * @return int[]
	 */
	private function hidden_ids(){ $ids=get_option('ceam_proposals_hidden',array()); if(!is_array($ids))return array(); return array_map('absint',$ids); }
	private function hide_ids($ids){ $hidden=$this->hidden_ids(); foreach((array)$ids as $id){$id=absint($id);if($id&&!in_array($id,$hidden,true))$hidden[]=$id;} update_option('ceam_proposals_hidden',$hidden); }
	public function page(){
		if(!current_user_can('manage_options'))wp_die(esc_html__('Permission denied.','cosplay-event-attendees-manager'));
		wp_enqueue_style('ceam-admin');
		$filter=isset($_GET['ceam_filter'])?sanitize_key(wp_unslash($_GET['ceam_filter'])):'all';if(!in_array($filter,array('all','pending','approved','rejected','hidden'),true))$filter='all';
		global $wpdb;$t=CEAM_Database::get_table_names();$rows=$wpdb->get_results("SELECT p.*,u.display_name FROM {$t['proposals']} p LEFT JOIN {$wpdb->users} u ON u.ID=p.proposed_by ORDER BY FIELD(p.status,'pending','approved','rejected'),p.created_at DESC");
		$hidden=$this->hidden_ids();$counts=array('pending'=>0,'approved'=>0,'rejected'=>0,'hidden'=>0);
		foreach($rows as $r){if(in_array((int)$r->id,$hidden,true)){$counts['hidden']++;}elseif(isset($counts[$r->status]))$counts[$r->status]++;}
		$actioned_visible=$counts['approved']+$counts['rejected'];
		echo '<div class="wrap"><h1>'.esc_html__('Character proposals','cosplay-event-attendees-manager').'</h1>';
		if(isset($_GET['updated']))echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Moderation decision saved.','cosplay-event-attendees-manager').'</p></div>';
		if(isset($_GET['ceam_hidden']))echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Proposal hidden from this list. It is still stored in the database and can be shown again.','cosplay-event-attendees-manager').'</p></div>';
		if(isset($_GET['ceam_cleared']))echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Actioned proposals hidden from this list. They are still stored in the database and can be shown again.','cosplay-event-attendees-manager').'</p></div>';
		$base=admin_url('admin.php?page=ceam-proposals');
		echo '<h2 class="nav-tab-wrapper">';
		foreach(array('all'=>__('All','cosplay-event-attendees-manager'),'pending'=>__('Pending','cosplay-event-attendees-manager'),'approved'=>__('Approved','cosplay-event-attendees-manager'),'rejected'=>__('Rejected','cosplay-event-attendees-manager'),'hidden'=>__('Hidden','cosplay-event-attendees-manager')) as $key=>$label){$n='all'===$key?count($rows)-$counts['hidden']:$counts[$key];echo '<a href="'.esc_url(add_query_arg('ceam_filter',$key,$base)).'" class="nav-tab'.($filter===$key?' nav-tab-active':'').'">'.esc_html($label).' ('.absint($n).')</a>';}
		echo '</h2>';
		if($actioned_visible){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:12px 0"><input type="hidden" name="action" value="ceam_clear_actioned_proposals">';wp_nonce_field('ceam_clear_actioned_proposals','ceam_clear_actioned_nonce');echo '<button class="button" onclick="return window.confirm('.esc_attr(wp_json_encode(__('Hide all actioned proposals from this list? They will stay in the database and can be shown again.','cosplay-event-attendees-manager'))).');">'.esc_html__('Clear all actioned','cosplay-event-attendees-manager').'</button></form>';}
		$shown=0;
		foreach($rows as $p){
			$is_hidden=in_array((int)$p->id,$hidden,true);
			if('hidden'===$filter){if(!$is_hidden)continue;}else{if($is_hidden)continue;if('all'!==$filter&&$p->status!==$filter)continue;}
			$shown++;
			$pill='pending'===$p->status?__('Pending','cosplay-event-attendees-manager'):('approved'===$p->status?__('Approved','cosplay-event-attendees-manager'):__('Rejected','cosplay-event-attendees-manager'));
			echo '<section class="ceam-proposal-card"><h2>'.esc_html($p->character_name);
			if($p->franchise)echo ' <small>('.esc_html($p->franchise).')</small>';
			echo ' <span class="ceam-proposal-status ceam-proposal-status--'.esc_attr($p->status).'">'.esc_html($pill).'</span></h2>';
			echo '<p>'.esc_html($p->description?$p->description:__('No description given.','cosplay-event-attendees-manager')).'</p>';
			echo '<p>'.esc_html__('Submitted by','cosplay-event-attendees-manager').': '.esc_html($p->display_name).' | '.esc_html(date_i18n(get_option('date_format'),strtotime($p->created_at))).'</p>';
			if('approved'===$p->status){echo '<p><strong>'.esc_html__('Outcome:','cosplay-event-attendees-manager').'</strong> '.esc_html__('Approved as','cosplay-event-attendees-manager').' '.esc_html($p->character_name).($p->franchise?' ('.esc_html($p->franchise).')':'');if($p->approved_character_id)echo ' — '.esc_html__('catalogue character ID','cosplay-event-attendees-manager').' '.absint($p->approved_character_id);echo '</p>';}
			if('rejected'===$p->status)echo '<p><strong>'.esc_html__('Outcome:','cosplay-event-attendees-manager').'</strong> '.esc_html__('Rejected.','cosplay-event-attendees-manager').'</p>';
			if($p->admin_notes)echo '<p><strong>'.esc_html__('Moderation notes:','cosplay-event-attendees-manager').'</strong> '.esc_html($p->admin_notes).'</p>';
			if($p->status==='pending'){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_moderate_proposal"><input type="hidden" name="proposal_id" value="'.absint($p->id).'">';wp_nonce_field('ceam_moderate_proposal_'.$p->id,'ceam_proposal_admin_nonce');
				echo '<div class="ceam-proposal-form-grid"><p><label>'.esc_html__('Approved character name','cosplay-event-attendees-manager').'<input name="character_name" value="'.esc_attr($p->character_name).'" required></label></p><p><label>'.esc_html__('Franchise / Theme','cosplay-event-attendees-manager').'<input name="franchise" value="'.esc_attr($p->franchise).'"></label></p><p><label>'.esc_html__('Moderation notes','cosplay-event-attendees-manager').'<input name="admin_notes" class="regular-text"></label></p><p><label>'.esc_html__('Action','cosplay-event-attendees-manager').'<select name="decision"><option value="approve">Approve into catalogue</option><option value="merge">Merge with existing character ID</option><option value="reject">Reject</option></select></label></p><p><label>'.esc_html__('Existing character ID for merge','cosplay-event-attendees-manager').'<input type="number" min="1" name="merge_character_id"></label></p></div><p><button class="button button-primary">'.esc_html__('Save moderation decision','cosplay-event-attendees-manager').'</button></p></form>';}
			if('pending'!==$p->status&&!$is_hidden){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin-top:12px"><input type="hidden" name="action" value="ceam_hide_proposal"><input type="hidden" name="proposal_id" value="'.absint($p->id).'">';wp_nonce_field('ceam_hide_proposal_'.$p->id,'ceam_proposal_admin_nonce');echo '<button class="button" onclick="return window.confirm('.esc_attr(wp_json_encode(__('Hide this proposal from the list? It will stay in the database and can be shown again.','cosplay-event-attendees-manager'))).');">'.esc_html__('Hide from list','cosplay-event-attendees-manager').'</button></form>';}
			if($is_hidden){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin-top:12px"><input type="hidden" name="action" value="ceam_hide_proposal"><input type="hidden" name="proposal_id" value="'.absint($p->id).'"><input type="hidden" name="ceam_unhide" value="1">';wp_nonce_field('ceam_hide_proposal_'.$p->id,'ceam_proposal_admin_nonce');echo '<button class="button">'.esc_html__('Show in list again','cosplay-event-attendees-manager').'</button></form>';}
			echo '</section>';}
		if(!$rows)echo '<p>'.esc_html__('No character proposals have been submitted.','cosplay-event-attendees-manager').'</p>';
		elseif(!$shown)echo '<p>'.esc_html__('No proposals in this view.','cosplay-event-attendees-manager').'</p>';
		echo '</div>';
	}
	public function hide(){
		if(!current_user_can('manage_options'))wp_die(esc_html__('Permission denied.','cosplay-event-attendees-manager'));
		$id=isset($_POST['proposal_id'])?absint($_POST['proposal_id']):0;check_admin_referer('ceam_hide_proposal_'.$id,'ceam_proposal_admin_nonce');
		global $wpdb;$t=CEAM_Database::get_table_names();$p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['proposals']} WHERE id=%d AND status IN ('approved','rejected')",$id));if(!$p)wp_die(esc_html__('Only actioned proposals can be hidden.','cosplay-event-attendees-manager'));
		if(!empty($_POST['ceam_unhide'])){$hidden=array_values(array_diff($this->hidden_ids(),array($id)));update_option('ceam_proposals_hidden',$hidden);}
		else{$this->hide_ids(array($id));}
		wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_filter=hidden&ceam_hidden=1'));exit;
	}
	public function clear_actioned(){
		if(!current_user_can('manage_options'))wp_die(esc_html__('Permission denied.','cosplay-event-attendees-manager'));
		check_admin_referer('ceam_clear_actioned_proposals','ceam_clear_actioned_nonce');
		global $wpdb;$t=CEAM_Database::get_table_names();$ids=$wpdb->get_col("SELECT id FROM {$t['proposals']} WHERE status IN ('approved','rejected')");
		$this->hide_ids($ids);wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_cleared=1'));exit;
	}
	public function moderate(){
		if(!current_user_can('manage_options'))wp_die(esc_html__('Permission denied.','cosplay-event-attendees-manager'));$id=isset($_POST['proposal_id'])?absint($_POST['proposal_id']):0;check_admin_referer('ceam_moderate_proposal_'.$id,'ceam_proposal_admin_nonce');global $wpdb;$t=CEAM_Database::get_table_names();$p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['proposals']} WHERE id=%d AND status='pending'",$id));if(!$p)wp_die(esc_html__('Pending proposal not found.','cosplay-event-attendees-manager'));
		$decision=isset($_POST['decision'])?sanitize_key(wp_unslash($_POST['decision'])):'reject';$name=isset($_POST['character_name'])?sanitize_text_field(wp_unslash($_POST['character_name'])):$p->character_name;$fr=isset($_POST['franchise'])?sanitize_text_field(wp_unslash($_POST['franchise'])):$p->franchise;$notes=isset($_POST['admin_notes'])?sanitize_textarea_field(wp_unslash($_POST['admin_notes'])):'';
		if(!in_array($decision,array('approve','merge','reject'),true))wp_die('Invalid decision');$approved=0;$status='rejected';$now=current_time('mysql');
		if($decision==='approve'){if(!$name)wp_die(esc_html__('Character name is required.','cosplay-event-attendees-manager'));$duplicate=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND LOWER(TRIM(franchise))=LOWER(TRIM(%s)) AND status='active' LIMIT 1",$name,$fr));if($duplicate)wp_die(esc_html__('A matching active catalogue entry already exists. Use Merge and supply its ID instead.','cosplay-event-attendees-manager'));
			$ok=$wpdb->insert($t['characters'],array('character_name'=>$name,'franchise'=>$fr,'description'=>$p->description,'image_attachment_id'=>0,'allocation_type'=>'single','allocation_limit'=>1,'is_wanted'=>0,'status'=>'active','admin_notes'=>$notes,'created_at'=>$now,'updated_at'=>$now),array('%s','%s','%s','%d','%s','%d','%d','%s','%s','%s','%s'));if(false===$ok)wp_die(esc_html__('Could not create the catalogue character.','cosplay-event-attendees-manager'));$approved=(int)$wpdb->insert_id;$status='approved';
		}elseif($decision==='merge'){$approved=isset($_POST['merge_character_id'])?absint($_POST['merge_character_id']):0;$exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE id=%d",$approved));if(!$exists)wp_die(esc_html__('Select a valid existing character ID to merge.','cosplay-event-attendees-manager'));$status='approved';}
		$updated=$wpdb->update($t['proposals'],array('character_name'=>$name,'franchise'=>$fr,'status'=>$status,'approved_character_id'=>$approved,'admin_notes'=>$notes,'updated_at'=>$now),array('id'=>$id));if(false===$updated)wp_die(esc_html__('Moderation update failed.','cosplay-event-attendees-manager'));wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&updated=1'));exit;
	}
}
