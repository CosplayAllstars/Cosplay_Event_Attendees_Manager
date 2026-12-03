<?php
/**
 * Administrator registration management.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class CEAM_Registration_Admin {
	public function init() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_ceam_admin_save_registration', array( $this, 'save' ) );
		add_action( 'admin_post_ceam_admin_withdraw_registration', array( $this, 'withdraw' ) );
	}
	public function menu() {
		add_submenu_page( 'ceam-dashboard', __( 'Registrations', 'cosplay-event-attendees-manager' ), __( 'Registrations', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-registrations', array( $this, 'page' ) );
	}
	private function access() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to manage registrations.', 'cosplay-event-attendees-manager' ) ); }
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) { wp_die( esc_html__( 'The CEAM database is not ready.', 'cosplay-event-attendees-manager' ) ); }
	}
	public function page() {
		$this->access(); global $wpdb; $t=CEAM_Database::get_table_names();
		$id=isset($_GET['registration_id'])?absint($_GET['registration_id']):0;
		$adding=isset($_GET['add'])&&'1'===$_GET['add'];
		echo '<div class="wrap"><h1>'.esc_html__('Member registrations','cosplay-event-attendees-manager').'</h1>';
		if($adding){
			$events=$wpdb->get_results("SELECT id,title FROM {$t['events']} ORDER BY start_date DESC");
			$users=get_users(array('fields'=>array('ID','display_name','user_email'),'orderby'=>'display_name'));
			echo '<h2>'.esc_html__('Add a member registration','cosplay-event-attendees-manager').'</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_admin_save_registration"><input type="hidden" name="registration_id" value="0">';wp_nonce_field('ceam_admin_save_registration_0','ceam_admin_nonce');
			echo '<p><label>'.esc_html__('Member','cosplay-event-attendees-manager').' <select name="user_id" required><option value="">'.esc_html__('Select member','cosplay-event-attendees-manager').'</option>';
			foreach($users as $u)echo '<option value="'.absint($u->ID).'">'.esc_html($u->display_name.' ('.$u->user_email.')').'</option>';
			echo '</select></label></p><p><label>'.esc_html__('Event','cosplay-event-attendees-manager').' <select name="event_id" required><option value="">'.esc_html__('Select event','cosplay-event-attendees-manager').'</option>';
			foreach($events as $e)echo '<option value="'.absint($e->id).'">'.esc_html($e->title).'</option>';
			echo '</select></label></p><p>'.esc_html__('To add a registration, select the member and event, then submit the selected activity IDs and date character IDs below.','cosplay-event-attendees-manager').'</p><p><label>'.esc_html__('Activity IDs (comma separated)','cosplay-event-attendees-manager').' <input name="slot_ids_text" class="regular-text" required></label></p><p><label>'.esc_html__('Date to character ID pairs (one per line, YYYY-MM-DD=ID)','cosplay-event-attendees-manager').' <textarea name="character_pairs" rows="4" class="large-text" required></textarea></label></p><p><label>'.esc_html__('Admin notes','cosplay-event-attendees-manager').' <textarea name="admin_notes" rows="3" class="large-text"></textarea></label></p><p><button class="button button-primary">'.esc_html__('Create registration','cosplay-event-attendees-manager').'</button></p></form></div>';return;
		}
		if($id){ $r=$wpdb->get_row($wpdb->prepare("SELECT r.*,e.title,e.id event_id FROM {$t['registrations']} r JOIN {$t['events']} e ON e.id=r.event_id WHERE r.id=%d",$id));
			if(!$r){echo '<p>'.esc_html__('Registration not found.','cosplay-event-attendees-manager').'</p></div>';return;}
			$user=get_userdata($r->user_id);$slots=$wpdb->get_results($wpdb->prepare("SELECT s.* FROM {$t['slots']} s WHERE s.event_id=%d ORDER BY s.slot_date,s.sort_order,s.id",$r->event_id));
			$selected=array_map('intval',(array)$wpdb->get_col($wpdb->prepare("SELECT slot_id FROM {$t['registration_slots']} WHERE registration_id=%d AND status='attending'",$id)));
			$alloc=$wpdb->get_results($wpdb->prepare("SELECT allocation_date,character_id FROM {$t['daily_allocations']} WHERE registration_id=%d AND status='active'",$id));$chars=array();foreach($alloc as $a){$chars[$a->allocation_date]=(int)$a->character_id;}
			$answers=$wpdb->get_results($wpdb->prepare("SELECT f.field_label,f.field_type,fr.response_value FROM {$t['field_responses']} fr INNER JOIN {$t['event_fields']} f ON f.id=fr.event_field_id WHERE fr.registration_id=%d ORDER BY f.sort_order,f.id",$id));
			echo '<h2>'.esc_html($r->title).' : '.esc_html($user?$user->display_name:'User '.$r->user_id).'</h2>';
			if($answers){echo '<h3>'.esc_html__('Event question responses','cosplay-event-attendees-manager').'</h3><table class="widefat striped" style="max-width:900px"><tbody>';foreach($answers as $answer){$display=('checkbox'===$answer->field_type&&'1'===$answer->response_value)?__('Yes','cosplay-event-attendees-manager'):(('checkbox'===$answer->field_type&&'0'===$answer->response_value)?__('No','cosplay-event-attendees-manager'):$answer->response_value);echo '<tr><th>'.esc_html($answer->field_label).'</th><td>'.nl2br(esc_html($display)).'</td></tr>';}echo '</tbody></table>';}
			echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_admin_save_registration"><input type="hidden" name="registration_id" value="'.absint($id).'">';wp_nonce_field('ceam_admin_save_registration_'.$id,'ceam_admin_nonce');
			echo '<table class="form-table"><tr><th>'.esc_html__('Registration status','cosplay-event-attendees-manager').'</th><td><select name="status"><option value="confirmed" '.selected($r->status,'confirmed',false).'>Confirmed</option><option value="pending_approval" '.selected($r->status,'pending_approval',false).'>Pending approval</option><option value="withdrawn" '.selected($r->status,'withdrawn',false).'>Withdrawn</option></select></td></tr><tr><th><label for="ceam-admin-notes">'.esc_html__('Admin notes','cosplay-event-attendees-manager').'</label></th><td><textarea id="ceam-admin-notes" name="admin_notes" rows="4" class="large-text">'.esc_textarea($r->admin_notes).'</textarea></td></tr></table>';
			echo '<h2>'.esc_html__('Activities and daily characters','cosplay-event-attendees-manager').'</h2>';
			$bydate=array();foreach($slots as $s){$bydate[$s->slot_date][]=$s;}
			foreach($bydate as $date=>$day){echo '<fieldset style="border:1px solid #ccd0d4;padding:12px;margin:12px 0"><legend><strong>'.esc_html(date_i18n(get_option('date_format'),strtotime($date.' 12:00:00'))).'</strong></legend>';
				foreach($day as $s){$label='#'.absint($s->id).' '.$s->slot_name.($s->activity?' ('.$s->activity.')':'');echo '<label style="display:block;margin:6px 0"><input type="checkbox" name="slot_ids[]" value="'.absint($s->id).'" '.checked(in_array((int)$s->id,$selected,true),true,false).'> '.esc_html($label).' '.($s->status!=='active'?'['.esc_html($s->status).']':'').'</label>';}
				echo '<label>'.esc_html__('Character for this date','cosplay-event-attendees-manager').' <select name="characters['.esc_attr($date).']"><option value="0">'.esc_html__('Choose character','cosplay-event-attendees-manager').'</option>';
				$cs=$wpdb->get_results("SELECT id,character_name,franchise FROM {$t['characters']} WHERE status='active' ORDER BY franchise,character_name");foreach($cs as $c){echo '<option value="'.absint($c->id).'" '.selected(isset($chars[$date])?$chars[$date]:0,$c->id,false).'>'.esc_html('#'.absint($c->id).' '.$c->character_name.($c->franchise?' ('.$c->franchise.')':'')).'</option>';}
				echo '</select></label></fieldset>';
			}
			echo '<p><button type="submit" class="button button-primary">'.esc_html__('Save registration','cosplay-event-attendees-manager').'</button> <a class="button" href="'.esc_url(admin_url('admin.php?page=ceam-registrations')).'">'.esc_html__('Back to registrations','cosplay-event-attendees-manager').'</a></p></form>';
			echo '</div>';return;
		}
		$rows=$wpdb->get_results("SELECT r.id,r.status,r.user_id,e.title,e.start_date,u.display_name,u.user_email,(SELECT COUNT(*) FROM {$t['registration_slots']} rs WHERE rs.registration_id=r.id AND rs.status='attending') attendance_count FROM {$t['registrations']} r JOIN {$t['events']} e ON e.id=r.event_id LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id ORDER BY e.start_date DESC,r.id DESC");
		echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ceam-registrations&add=1')).'">'.esc_html__('Add registration','cosplay-event-attendees-manager').'</a></p>';
		echo '<table class="widefat striped"><thead><tr><th>ID</th><th>'.esc_html__('Member','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Event','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Status','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Activities','cosplay-event-attendees-manager').'</th><th></th></tr></thead><tbody>';
		foreach($rows as $r){echo '<tr><td>'.absint($r->id).'</td><td>'.esc_html($r->display_name?$r->display_name:'User '.$r->user_id).'<br><small>'.esc_html($r->user_email).'</small></td><td>'.esc_html($r->title).'</td><td>'.esc_html($r->status).'</td><td>'.absint($r->attendance_count).'</td><td><a class="button" href="'.esc_url(add_query_arg(array('page'=>'ceam-registrations','registration_id'=>$r->id),admin_url('admin.php'))).'">'.esc_html__('View / edit','cosplay-event-attendees-manager').'</a></td></tr>';}
		if(!$rows)echo '<tr><td colspan="6">'.esc_html__('No registrations found.','cosplay-event-attendees-manager').'</td></tr>';echo '</tbody></table></div>';
	}
	public function save() {
		$this->access();$id=isset($_POST['registration_id'])?absint($_POST['registration_id']):0;check_admin_referer('ceam_admin_save_registration_'.$id,'ceam_admin_nonce');
		global $wpdb;$t=CEAM_Database::get_table_names();$r=$id?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['registrations']} WHERE id=%d",$id)):null;
		$is_new=!$id;$event_id=$is_new?(isset($_POST['event_id'])?absint($_POST['event_id']):0):($r?(int)$r->event_id:0);$user_id=$is_new?(isset($_POST['user_id'])?absint($_POST['user_id']):0):($r?(int)$r->user_id:0);
		if(!$event_id||!$user_id||($id&&!$r)||!get_userdata($user_id)||!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['events']} WHERE id=%d",$event_id)))wp_die(esc_html__('Select a valid member and event.','cosplay-event-attendees-manager'));
		if($is_new&&$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['registrations']} WHERE event_id=%d AND user_id=%d",$event_id,$user_id)))wp_die(esc_html__('This member already has a registration for that event.','cosplay-event-attendees-manager'));
		$status=isset($_POST['status'])?sanitize_key(wp_unslash($_POST['status'])):'confirmed';if(!in_array($status,array('confirmed','pending_approval','withdrawn'),true))$status='confirmed';
		$wpdb->query('START TRANSACTION');
		if($is_new&&isset($_POST['slot_ids_text']))$slot_ids=array_values(array_unique(array_filter(array_map('absint',explode(',',sanitize_text_field(wp_unslash($_POST['slot_ids_text'])))))));
		$slot_ids=isset($_POST['slot_ids'])?array_values(array_unique(array_filter(array_map('absint',(array)wp_unslash($_POST['slot_ids']))))):($slot_ids??array());$slots=array();if($slot_ids){$ph=implode(',',array_fill(0,count($slot_ids),'%d'));$slots=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['slots']} WHERE event_id=%d AND id IN ($ph) ORDER BY id FOR UPDATE",array_merge(array($event_id),$slot_ids)));if(count($slots)!==count($slot_ids))wp_die(esc_html__('Invalid activity selection.','cosplay-event-attendees-manager'));}
		$bydate=array();foreach($slots as $s){if($s->status!=='active')wp_die(esc_html__('An inactive activity cannot be selected.','cosplay-event-attendees-manager'));$bydate[$s->slot_date][]=$s;}
		if('confirmed'===$status&&!$slots)wp_die(esc_html__('A confirmed registration must include at least one active activity.','cosplay-event-attendees-manager'));
		$chars=isset($_POST['characters'])?(array)wp_unslash($_POST['characters']):array();
		if($is_new&&isset($_POST['character_pairs'])){foreach(preg_split('/\\r?\\n/',sanitize_textarea_field(wp_unslash($_POST['character_pairs']))) as $pair){if(strpos($pair,'=')!==false){list($date,$cid)=array_map('trim',explode('=',$pair,2));if(preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$date))$chars[$date]=absint($cid);}}}
		$now=current_time('mysql');
		$error='';
		// Item 12 (live inspection): same ID-burning flaw as the
		// member form — the row was inserted before the character
		// checks, so a rejected admin save rolled back but consumed
		// the AUTO_INCREMENT value. Validate first, insert after.
		foreach($bydate as $date=>$day){$cid=isset($chars[$date])?absint($chars[$date]):0;$character=$cid?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['characters']} WHERE id=%d AND status='active'",$cid)):null;if(!$character){$error=__('Choose an active character for every selected date.','cosplay-event-attendees-manager');break;}
			foreach($day as $s){$rule=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['slot_character_rules']} WHERE slot_id=%d AND character_id=%d",$s->id,$cid));if($rule&&'hidden'===$rule->status){$error=__('That character is hidden for a selected activity.','cosplay-event-attendees-manager');break 2;}
				$type=$rule&&'inherit'!==$rule->allocation_type?$rule->allocation_type:$character->allocation_type;$limit='single'===$type?1:('capped'===$type?($rule&&'capped'===$rule->allocation_type?(int)$rule->allocation_limit:(int)$character->allocation_limit):0);
				if('multiple'!==$type){$count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT da.registration_id) FROM {$t['daily_allocations']} da JOIN {$t['registration_slots']} rs ON rs.registration_id=da.registration_id AND rs.status='attending' WHERE da.character_id=%d AND da.allocation_date=%s AND da.status='active' AND rs.slot_id=%d AND da.registration_id<>%d",$cid,$date,$s->id,$id));if($count>=$limit){$error=__('Character capacity has been reached for an activity.','cosplay-event-attendees-manager');break 2;}}
			}
		}
		if($is_new && !$error){$inserted=$wpdb->insert($t['registrations'],array('event_id'=>$event_id,'user_id'=>$user_id,'status'=>'confirmed','admin_notes'=>isset($_POST['admin_notes'])?sanitize_textarea_field(wp_unslash($_POST['admin_notes'])):'','created_at'=>$now,'updated_at'=>$now));if(false===$inserted)$error=__('Could not create registration.','cosplay-event-attendees-manager');else $id=(int)$wpdb->insert_id;}
		if(!$error){$wpdb->update($t['registrations'],array('status'=>$status,'admin_notes'=>isset($_POST['admin_notes'])?sanitize_textarea_field(wp_unslash($_POST['admin_notes'])):'','updated_at'=>$now),array('id'=>$id));
			$wpdb->query($wpdb->prepare("UPDATE {$t['registration_slots']} SET status='withdrawn',updated_at=%s WHERE registration_id=%d AND status='attending'",$now,$id));
			$wpdb->query($wpdb->prepare("UPDATE {$t['daily_allocations']} SET status='inactive',updated_at=%s WHERE registration_id=%d AND status='active'",$now,$id));
			if('confirmed'===$status){foreach($slots as $s){$wpdb->query($wpdb->prepare("INSERT INTO {$t['registration_slots']} (registration_id,slot_id,status,created_at,updated_at) VALUES (%d,%d,'attending',%s,%s) ON DUPLICATE KEY UPDATE status='attending',updated_at=VALUES(updated_at)",$id,$s->id,$now,$now));}
				foreach($bydate as $date=>$day){$cid=absint($chars[$date]);$wpdb->query($wpdb->prepare("INSERT INTO {$t['daily_allocations']} (registration_id,event_id,allocation_date,character_id,user_id,status,created_at,updated_at) VALUES (%d,%d,%s,%d,%d,'active',%s,%s) ON DUPLICATE KEY UPDATE character_id=VALUES(character_id),status='active',updated_at=VALUES(updated_at)",$id,$event_id,$date,$cid,$user_id,$now,$now));}
			}
		}
		if($error){$wpdb->query('ROLLBACK');wp_die(esc_html($error));}$wpdb->query('COMMIT');wp_safe_redirect(admin_url('admin.php?page=ceam-registrations&registration_id='.$id.'&updated=1'));exit;
	}
	public function withdraw() { $this->access();$id=isset($_GET['registration_id'])?absint($_GET['registration_id']):0;check_admin_referer('ceam_admin_withdraw_'.$id);global $wpdb;$t=CEAM_Database::get_table_names();$wpdb->query('START TRANSACTION');$now=current_time('mysql');$a=$wpdb->update($t['registrations'],array('status'=>'withdrawn','updated_at'=>$now),array('id'=>$id));$b=$wpdb->update($t['registration_slots'],array('status'=>'withdrawn','updated_at'=>$now),array('registration_id'=>$id,'status'=>'attending'));$c=$wpdb->update($t['daily_allocations'],array('status'=>'inactive','updated_at'=>$now),array('registration_id'=>$id,'status'=>'active'));if(false===$a||false===$b||false===$c){$wpdb->query('ROLLBACK');wp_die(esc_html__('Withdrawal failed.','cosplay-event-attendees-manager'));}$wpdb->query('COMMIT');wp_safe_redirect(admin_url('admin.php?page=ceam-registrations'));exit; }
}
