<?php
/**
 * Event-specific registration question administration.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class CEAM_Event_Fields_Admin {
	public function init() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_ceam_save_event_field', array( $this, 'save' ) );
		add_action( 'admin_post_ceam_toggle_event_field', array( $this, 'toggle' ) );
	}
	public function menu() {
		add_submenu_page( 'ceam-dashboard', __( 'Registration questions', 'cosplay-event-attendees-manager' ), __( 'Registration questions', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-event-fields', array( $this, 'page' ) );
	}
	private function access() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to manage event questions.', 'cosplay-event-attendees-manager' ) ); }
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) { wp_die( esc_html__( 'The CEAM database is not ready.', 'cosplay-event-attendees-manager' ) ); }
	}
	public function page() {
		$this->access(); global $wpdb; $t=CEAM_Database::get_table_names();
		$events=$wpdb->get_results("SELECT id,title FROM {$t['events']} ORDER BY start_date DESC,id DESC");
		$event_id=isset($_GET['event_id'])?absint($_GET['event_id']):(!empty($events)?(int)$events[0]->id:0);
		$edit_id=isset($_GET['edit'])?absint($_GET['edit']):0;
		$edit=$edit_id?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['event_fields']} WHERE id=%d AND event_id=%d",$edit_id,$event_id)):null;
		$fields=$event_id?$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['event_fields']} WHERE event_id=%d ORDER BY sort_order,id",$event_id)):array();
		// Item 18 (live inspection): every question had Display order 0,
		// because 0 is the default for a new question and nothing ever
		// assigned a distinct order. Default a new question to one past
		// the highest existing order for this event.
		$next_order=1;foreach($fields as $existing_field){$next_order=max($next_order,(int)$existing_field->sort_order+1);}
		// Item 18 (retest fix): questions still at order 0 are renumbered
		// on save after the highest order, so a new question must default
		// past them too — otherwise it takes order 1 and the older
		// questions land after it (2-9).
		foreach($fields as $existing_field){if((int)$existing_field->sort_order<=0)$next_order++;}
		echo '<div class="wrap"><h1>'.esc_html__('Event registration questions','cosplay-event-attendees-manager').'</h1>';
		if(!$events){echo '<p>'.esc_html__('Create an event before adding registration questions.','cosplay-event-attendees-manager').'</p></div>';return;}
		echo '<form method="get"><input type="hidden" name="page" value="ceam-event-fields"><label>'.esc_html__('Event','cosplay-event-attendees-manager').' <select name="event_id" onchange="this.form.submit()">';
		foreach($events as $event){echo '<option value="'.absint($event->id).'" '.selected($event_id,$event->id,false).'>'.esc_html($event->title).'</option>';}
		echo '</select></label></form>';
		echo '<h2>'.($edit?esc_html__('Edit question','cosplay-event-attendees-manager'):esc_html__('Add question','cosplay-event-attendees-manager')).'</h2>';
		echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_save_event_field"><input type="hidden" name="event_id" value="'.absint($event_id).'"><input type="hidden" name="field_id" value="'.absint($edit?$edit->id:0).'">';
		wp_nonce_field('ceam_save_event_field_'.$event_id,'ceam_field_nonce');
		echo '<table class="form-table"><tr><th><label for="ceam-field-label">'.esc_html__('Question','cosplay-event-attendees-manager').'</label></th><td><input class="regular-text" required maxlength="200" id="ceam-field-label" name="field_label" value="'.esc_attr($edit?$edit->field_label:'').'"></td></tr>';
		echo '<tr><th><label for="ceam-field-type">'.esc_html__('Answer type','cosplay-event-attendees-manager').'</label></th><td><select id="ceam-field-type" name="field_type">';
		$types=array('text'=>__('Short text','cosplay-event-attendees-manager'),'textarea'=>__('Long text','cosplay-event-attendees-manager'),'yesno'=>__('Yes / no','cosplay-event-attendees-manager'),'checkbox'=>__('Checkbox','cosplay-event-attendees-manager'),'select'=>__('Dropdown','cosplay-event-attendees-manager'));
		foreach($types as $type=>$label){echo '<option value="'.esc_attr($type).'" '.selected($edit?$edit->field_type:'text',$type,false).'>'.esc_html($label).'</option>';}
		echo '</select></td></tr><tr><th><label for="ceam-field-options">'.esc_html__('Dropdown options','cosplay-event-attendees-manager').'</label></th><td><textarea class="large-text" rows="4" id="ceam-field-options" name="field_options">'.esc_textarea($edit?$edit->field_options:'').'</textarea><p class="description">'.esc_html__('Enter one option per line. Used only for dropdown questions.','cosplay-event-attendees-manager').'</p></td></tr>';
		echo '<tr><th>'.esc_html__('Required','cosplay-event-attendees-manager').'</th><td><label><input type="checkbox" name="is_required" value="1" '.checked($edit?$edit->is_required:0,1,false).'> '.esc_html__('Member must answer this question','cosplay-event-attendees-manager').'</label></td></tr><tr><th>'.esc_html__('Active','cosplay-event-attendees-manager').'</th><td><label><input type="checkbox" name="is_active" value="1" '.checked($edit?$edit->is_active:1,1,false).'> '.esc_html__('Show this question on the registration form','cosplay-event-attendees-manager').'</label></td></tr><tr><th><label for="ceam-sort">'.esc_html__('Display order','cosplay-event-attendees-manager').'</label></th><td><input type="number" id="ceam-sort" name="sort_order" value="'.esc_attr($edit?$edit->sort_order:$next_order).'"><p class="description">'.esc_html__('Questions are shown in display order; questions with the same order are shown in the order they were added.','cosplay-event-attendees-manager').'</p></td></tr></table>';
		submit_button($edit?__('Update question','cosplay-event-attendees-manager'):__('Add question','cosplay-event-attendees-manager'));
		if($edit){echo ' <a class="button" href="'.esc_url(admin_url('admin.php?page=ceam-event-fields&event_id='.$event_id)).'">'.esc_html__('Cancel','cosplay-event-attendees-manager').'</a>';}
		echo '</form><hr><h2>'.esc_html__('Existing questions','cosplay-event-attendees-manager').'</h2><table class="widefat striped"><thead><tr><th>'.esc_html__('Question','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Type','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Required','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Order','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Status','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Actions','cosplay-event-attendees-manager').'</th></tr></thead><tbody>';
		foreach($fields as $field){$toggle=wp_nonce_url(admin_url('admin-post.php?action=ceam_toggle_event_field&field_id='.$field->id.'&event_id='.$event_id),'ceam_toggle_event_field_'.$field->id);echo '<tr><td>'.esc_html($field->field_label).'</td><td>'.esc_html($types[$field->field_type]??$field->field_type).'</td><td>'.($field->is_required?esc_html__('Yes','cosplay-event-attendees-manager'):esc_html__('No','cosplay-event-attendees-manager')).'</td><td>'.absint($field->sort_order).'</td><td>'.($field->is_active?esc_html__('Active','cosplay-event-attendees-manager'):esc_html__('Inactive','cosplay-event-attendees-manager')).'</td><td><a href="'.esc_url(admin_url('admin.php?page=ceam-event-fields&event_id='.$event_id.'&edit='.$field->id)).'">'.esc_html__('Edit','cosplay-event-attendees-manager').'</a> | <a href="'.esc_url($toggle).'">'.($field->is_active?esc_html__('Deactivate','cosplay-event-attendees-manager'):esc_html__('Activate','cosplay-event-attendees-manager')).'</a></td></tr>';}
		if(!$fields){echo '<tr><td colspan="6">'.esc_html__('No questions have been created for this event.','cosplay-event-attendees-manager').'</td></tr>';}
		echo '</tbody></table></div>';
	}
	public function save() {
		$this->access(); $event_id=isset($_POST['event_id'])?absint($_POST['event_id']):0; check_admin_referer('ceam_save_event_field_'.$event_id,'ceam_field_nonce');
		global $wpdb; $t=CEAM_Database::get_table_names();
		if(!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['events']} WHERE id=%d",$event_id))){wp_die(esc_html__('Invalid event.','cosplay-event-attendees-manager'));}
		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// registration questions cannot be changed.
		if(CEAM_Archive::event_is_frozen($event_id)){wp_die(esc_html(CEAM_Archive::frozen_message()));}
		$id=isset($_POST['field_id'])?absint($_POST['field_id']):0;
		$label=isset($_POST['field_label'])?sanitize_text_field(wp_unslash($_POST['field_label'])):'';
		$type=isset($_POST['field_type'])?sanitize_key(wp_unslash($_POST['field_type'])):'text';
		$valid=array('text','textarea','yesno','checkbox','select');
		if(''===$label||!in_array($type,$valid,true)){wp_die(esc_html__('Enter a valid question and answer type.','cosplay-event-attendees-manager'));}
		if($id&&!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['event_fields']} WHERE id=%d AND event_id=%d",$id,$event_id))){wp_die(esc_html__('Question not found for this event.','cosplay-event-attendees-manager'));}
		$options=isset($_POST['field_options'])?sanitize_textarea_field(wp_unslash($_POST['field_options'])):'';
		if('select'===$type&&!array_filter(array_map('trim',preg_split('/\\r?\\n/',$options)))){wp_die(esc_html__('Add at least one dropdown option.','cosplay-event-attendees-manager'));}
		// Item 18 (retest fix): renumber any 0-order questions for this
		// event BEFORE saving, so a question saved now takes the highest
		// order (max+1) instead of landing ahead of the renumbered ones.
		$zero_ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$t['event_fields']} WHERE event_id=%d AND sort_order<=0 ORDER BY id ASC",$event_id));
		if($zero_ids){$next_order=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(sort_order),0) FROM {$t['event_fields']} WHERE event_id=%d",$event_id));foreach($zero_ids as $zero_id){$next_order++;$wpdb->update($t['event_fields'],array('sort_order'=>$next_order),array('id'=>$zero_id));}}
		$data=array('field_label'=>$label,'field_key'=>'question_'.$id,'field_type'=>$type,'field_options'=>$options,'is_required'=>isset($_POST['is_required'])?1:0,'is_active'=>isset($_POST['is_active'])?1:0,'sort_order'=>isset($_POST['sort_order'])?intval($_POST['sort_order']):0,'updated_at'=>current_time('mysql'));
		if((int)$data['sort_order']<=0){$data['sort_order']=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(sort_order),0)+1 FROM {$t['event_fields']} WHERE event_id=%d",$event_id));}
		if($id){$wpdb->update($t['event_fields'],$data,array('id'=>$id,'event_id'=>$event_id));}
		else{$data['event_id']=$event_id;$data['field_key']='question_'.wp_generate_uuid4();$data['created_at']=current_time('mysql');$wpdb->insert($t['event_fields'],$data);}
		wp_safe_redirect(admin_url('admin.php?page=ceam-event-fields&event_id='.$event_id.'&saved=1'));exit;
	}
	public function toggle() {
		$this->access();$id=isset($_GET['field_id'])?absint($_GET['field_id']):0;$event_id=isset($_GET['event_id'])?absint($_GET['event_id']):0;check_admin_referer('ceam_toggle_event_field_'.$id);
		global $wpdb;$t=CEAM_Database::get_table_names();$row=$wpdb->get_row($wpdb->prepare("SELECT is_active FROM {$t['event_fields']} WHERE id=%d AND event_id=%d",$id,$event_id));
		// 0.26.0 (Stage 8, Q10): toggling a question is an edit,
		// so a frozen archived event refuses it too.
		if($row&&CEAM_Archive::event_is_frozen($event_id)){wp_die(esc_html(CEAM_Archive::frozen_message()));}
		if($row){$wpdb->update($t['event_fields'],array('is_active'=>$row->is_active?0:1,'updated_at'=>current_time('mysql')),array('id'=>$id));}
		wp_safe_redirect(admin_url('admin.php?page=ceam-event-fields&event_id='.$event_id));exit;
	}
}
