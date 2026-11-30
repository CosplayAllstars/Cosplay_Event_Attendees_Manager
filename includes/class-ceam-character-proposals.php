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
	}
	public function form() {
		if(!is_user_logged_in())return '<p>'.esc_html__('Please log in to propose a character.','cosplay-event-attendees-manager').'</p>';
		if(CEAM_DB_VERSION!==get_option('ceam_db_version'))return '<p>'.esc_html__('Character proposals are unavailable.','cosplay-event-attendees-manager').'</p>';
		$msg=get_transient('ceam_proposal_result_'.get_current_user_id());if($msg)delete_transient('ceam_proposal_result_'.get_current_user_id());
		$out='<div class="ceam-character-proposal">';if($msg)$out.='<p class="ceam-notice">'.esc_html($msg).'</p>';
		$out.='<form method="post">'.wp_nonce_field('ceam_submit_proposal','ceam_proposal_nonce',true,false).'<p><label>'.esc_html__('Character name','cosplay-event-attendees-manager').'<br><input type="text" name="ceam_proposal_name" maxlength="200" required></label></p><p><label>'.esc_html__('Franchise / Theme','cosplay-event-attendees-manager').'<br><input type="text" name="ceam_proposal_franchise" maxlength="200"></label></p><p><label>'.esc_html__('Description or reference notes','cosplay-event-attendees-manager').'<br><textarea name="ceam_proposal_description" rows="4"></textarea></label></p><p><button type="submit" name="ceam_submit_proposal" value="1">'.esc_html__('Submit character proposal','cosplay-event-attendees-manager').'</button></p></form></div>';
		return $out;
	}
	public function submit() {
		if(empty($_POST['ceam_submit_proposal'])||!is_user_logged_in())return;
		if(!isset($_POST['ceam_proposal_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ceam_proposal_nonce'])),'ceam_submit_proposal'))return;
		global $wpdb;$t=CEAM_Database::get_table_names();$name=isset($_POST['ceam_proposal_name'])?sanitize_text_field(wp_unslash($_POST['ceam_proposal_name'])):'';$fr=isset($_POST['ceam_proposal_franchise'])?sanitize_text_field(wp_unslash($_POST['ceam_proposal_franchise'])):'';$desc=isset($_POST['ceam_proposal_description'])?sanitize_textarea_field(wp_unslash($_POST['ceam_proposal_description'])):'';
		if(!$name){set_transient('ceam_proposal_result_'.get_current_user_id(),__('Enter a character name.','cosplay-event-attendees-manager'),60);return;}
		$dupe=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND LOWER(TRIM(franchise))=LOWER(TRIM(%s)) AND status='active' LIMIT 1",$name,$fr));if($dupe){set_transient('ceam_proposal_result_'.get_current_user_id(),__('This character already appears in the active catalogue. Contact an administrator if you believe a separate entry is required.','cosplay-event-attendees-manager'),60);return;}
		$now=current_time('mysql');$ok=$wpdb->insert($t['proposals'],array('proposed_by'=>get_current_user_id(),'character_name'=>$name,'franchise'=>$fr,'description'=>$desc,'status'=>'pending','created_at'=>$now,'updated_at'=>$now),array('%d','%s','%s','%s','%s','%s','%s'));
		set_transient('ceam_proposal_result_'.get_current_user_id(),$ok?__('Your proposal has been submitted for administrator review.','cosplay-event-attendees-manager'):__('The proposal could not be saved. Please try again.','cosplay-event-attendees-manager'),60);
	}
	public function menu(){add_submenu_page('ceam-dashboard',__('Character proposals','cosplay-event-attendees-manager'),__('Character proposals','cosplay-event-attendees-manager'),'manage_options','ceam-proposals',array($this,'page'));}
	public function page(){
		if(!current_user_can('manage_options'))wp_die(esc_html__('Permission denied.','cosplay-event-attendees-manager'));global $wpdb;$t=CEAM_Database::get_table_names();$rows=$wpdb->get_results("SELECT p.*,u.display_name FROM {$t['proposals']} p LEFT JOIN {$wpdb->users} u ON u.ID=p.proposed_by ORDER BY FIELD(p.status,'pending','approved','rejected'),p.created_at DESC");
		echo '<div class="wrap"><h1>'.esc_html__('Character proposals','cosplay-event-attendees-manager').'</h1>';
		foreach($rows as $p){echo '<section style="background:#fff;border:1px solid #ccd0d4;padding:16px;margin:12px 0"><h2>'.esc_html($p->character_name).' <small>('.esc_html($p->franchise).')</small></h2><p>'.esc_html($p->description).'</p><p>'.esc_html__('Submitted by','cosplay-event-attendees-manager').': '.esc_html($p->display_name).' | '.esc_html($p->status).'</p>';
			if($p->status==='pending'){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_moderate_proposal"><input type="hidden" name="proposal_id" value="'.absint($p->id).'">';wp_nonce_field('ceam_moderate_proposal_'.$p->id,'ceam_proposal_admin_nonce');
				echo '<p><label>'.esc_html__('Approved character name','cosplay-event-attendees-manager').' <input name="character_name" value="'.esc_attr($p->character_name).'" required></label> <label>'.esc_html__('Franchise / Theme','cosplay-event-attendees-manager').' <input name="franchise" value="'.esc_attr($p->franchise).'"></label></p><p><label>'.esc_html__('Moderation notes','cosplay-event-attendees-manager').' <input name="admin_notes" class="regular-text"></label></p><p><label>'.esc_html__('Action','cosplay-event-attendees-manager').' <select name="decision"><option value="approve">Approve into catalogue</option><option value="merge">Merge with existing character ID</option><option value="reject">Reject</option></select></label> <label>'.esc_html__('Existing character ID for merge','cosplay-event-attendees-manager').' <input type="number" min="1" name="merge_character_id"></label> <button class="button button-primary">'.esc_html__('Save moderation decision','cosplay-event-attendees-manager').'</button></p></form>';}
			echo '</section>';}
		if(!$rows)echo '<p>'.esc_html__('No character proposals have been submitted.','cosplay-event-attendees-manager').'</p>';echo '</div>';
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
