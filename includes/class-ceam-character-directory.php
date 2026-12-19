<?php
if(!defined('ABSPATH')){exit;}
class CEAM_Character_Directory{
public function init(){add_shortcode('ceam_character_directory',array($this,'render'));}
public function render(){
wp_enqueue_style('ceam-public');
if(!is_user_logged_in())return CEAM_Login_Box::render(__('Please log in to view the character directory.','cosplay-event-attendees-manager'));
// 0.88.0: the directory is members only, as the admin
// help has always called it. Before this release the
// check stopped at logged in, so any account could read
// it; the gate is now the registration gate (the CA
// Member role or an administrator, and not an inactive
// member), the same gate proposals use.
if(!CEAM_Public::user_can_register(get_current_user_id())||CEAM_Members::is_member_inactive(get_current_user_id()))return '<div class="ceam-character-directory"><p>'.esc_html(__('The character directory is for Cosplay Allstars members. Your account does not hold the CA Member role yet - once an administrator has approved your membership you will be able to browse the characters here.','cosplay-event-attendees-manager')).'</p></div>';
if(CEAM_DB_VERSION!==get_option('ceam_db_version'))return '<p>'.esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __('The character directory is unavailable because the database is not ready.','cosplay-event-attendees-manager') ) ).'</p>';
global $wpdb;$t=CEAM_Database::get_table_names();
$q=isset($_GET['ceam_dir_search'])?sanitize_text_field(wp_unslash($_GET['ceam_dir_search'])):'';
$f=isset($_GET['ceam_dir_franchise'])?sanitize_text_field(wp_unslash($_GET['ceam_dir_franchise'])):'';
$want=!empty($_GET['ceam_dir_wanted']);$eid=isset($_GET['ceam_dir_event'])?absint($_GET['ceam_dir_event']):0;$sid=isset($_GET['ceam_dir_slot'])?absint($_GET['ceam_dir_slot']):0;
// 0.88.0: draft and archived events no longer appear
// in the dropdown (or answer a hand-typed address):
// before this release every event was listed, so draft
// and archived titles showed to any logged in user.
$events=$wpdb->get_results("SELECT id,title FROM {$t['events']} WHERE status NOT IN ('draft','archived') ORDER BY start_date DESC,id DESC");
$event=$eid?$wpdb->get_row($wpdb->prepare("SELECT id,title FROM {$t['events']} WHERE id=%d AND status NOT IN ('draft','archived')",$eid)):null;if($event)$eid=(int)$event->id;else $eid=0;
$slots=$event?$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['slots']} WHERE event_id=%d ORDER BY slot_date,sort_order,id",$eid)):array();
$slot=null;foreach($slots as $s){if((int)$s->id===$sid&&'active'===$s->status){$slot=$s;break;}}if(!$slot)$sid=0;
$fr=$wpdb->get_col("SELECT DISTINCT franchise FROM {$t['characters']} WHERE status='active' AND franchise<>'' ORDER BY franchise");
$w=array("c.status='active'");$args=array();if($q){$w[]='(c.character_name LIKE %s OR c.search_aliases LIKE %s)';$args[]='%'.$wpdb->esc_like($q).'%';$args[]='%'.$wpdb->esc_like($q).'%';}
// 0.88.0: by default the browse page shows the
// characters our members portray (a member_characters
// claim is what claimed means, as in the public
// counts). The Settings switch lists every active
// catalogue character instead.
if(!CEAM_Character_Picker::directory_show_unclaimed()){$w[]="EXISTS(SELECT 1 FROM {$t['member_characters']} mc WHERE mc.character_id=c.id)";}if($f){$w[]='c.franchise=%s';$args[]=$f;}if($want)$w[]='c.is_wanted=1';if($slot){$w[]="NOT EXISTS(SELECT 1 FROM {$t['slot_character_rules']} h WHERE h.slot_id=%d AND h.character_id=c.id AND h.status='hidden')";$args[]=$sid;}
$sql="SELECT c.* FROM {$t['characters']} c WHERE ".implode(' AND ',$w)." ORDER BY c.is_wanted DESC,c.franchise,c.character_name,c.id";$chars=$args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);
$o='<div class="ceam-character-directory"><form method="get" class="ceam-view-filters"><label>'.esc_html__('Character','cosplay-event-attendees-manager').'<input type="search" name="ceam_dir_search" value="'.esc_attr($q).'"></label><label>'.esc_html__('Franchise / Theme','cosplay-event-attendees-manager').'<select name="ceam_dir_franchise"><option value="">'.esc_html__('All','cosplay-event-attendees-manager').'</option>';foreach($fr as $v)$o.='<option value="'.esc_attr($v).'" '.selected($f,$v,false).'>'.esc_html($v).'</option>';
$o.='</select></label><label>'.esc_html__('Event','cosplay-event-attendees-manager').'<select name="ceam_dir_event"><option value="0">'.esc_html__('No availability context','cosplay-event-attendees-manager').'</option>';foreach($events as $e)$o.='<option value="'.absint($e->id).'" '.selected($eid,(int)$e->id,false).'>'.esc_html($e->title).'</option>';$o.='</select></label>';
if($event){$o.='<label>'.esc_html__('Activity/date','cosplay-event-attendees-manager').'<select name="ceam_dir_slot"><option value="0">'.esc_html__('Select activity','cosplay-event-attendees-manager').'</option>';foreach($slots as $s){if($s->status!=='active')continue;$label=date_i18n(get_option('date_format'),strtotime($s->slot_date.' 12:00:00')).' | '.$s->slot_name;if($s->activity)$label.=' ('.$s->activity.')';if($s->start_time)$label.=' '.substr($s->start_time,0,5).($s->end_time?' to '.substr($s->end_time,0,5):'');$o.='<option value="'.absint($s->id).'" '.selected($sid,(int)$s->id,false).'>'.esc_html($label).'</option>';}$o.='</select></label>';}
$o.='<label class="ceam-directory-wanted">'.esc_html__('Wanted only','cosplay-event-attendees-manager').' <input type="checkbox" name="ceam_dir_wanted" value="1" '.checked($want,true,false).'></label><button type="submit" class="ceam-button ceam-button--primary">'.esc_html__('Filter','cosplay-event-attendees-manager').'</button></form>';
if($slot)$o.='<p>'.esc_html__('Availability for','cosplay-event-attendees-manager').' <strong>'.esc_html($event->title).'</strong>, '.esc_html(date_i18n(get_option('date_format'),strtotime($slot->slot_date.' 12:00:00'))).'</p>';
if(!$chars)return $o.'<p>'.esc_html__('No characters match.','cosplay-event-attendees-manager').'</p></div>';
// Item 5 (live inspection): show how many characters matched, so it is obvious at a glance when the directory is filtered or when some catalogue characters are not active.
// 0.88.0: cards render a page at a time, 24, with a
// Show more link that carries every filter. Only the
// rendered page pays the per character availability
// queries below. The count line says how many of the
// matches are on the page.
$total=count($chars);$show=isset($_GET['ceam_dir_show'])?absint($_GET['ceam_dir_show']):0;$page_limit=$show>0?min($show,$total):min(24,$total);if($page_limit<1)$page_limit=min(24,$total);$chars=array_slice($chars,0,$page_limit);
$o.='<p class="ceam-directory-count">'.esc_html(sprintf(__('%1$d of %2$d characters','cosplay-event-attendees-manager'),count($chars),$total)).'</p>';
$o.='<div class="ceam-character-grid">';foreach($chars as $c){$avail='';$places='';$wanted=(bool)$c->is_wanted;if($slot){$r=$wpdb->get_row($wpdb->prepare("SELECT allocation_type,allocation_limit,is_wanted,status FROM {$t['slot_character_rules']} WHERE slot_id=%d AND character_id=%d",$sid,$c->id));$type=$r&&$r->allocation_type!=='inherit'?$r->allocation_type:$c->allocation_type;$limit=$r&&$r->allocation_type==='capped'?(int)$r->allocation_limit:(int)$c->allocation_limit;if($r&&$r->is_wanted!==null)$wanted=(bool)$r->is_wanted;$count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT da.registration_id) FROM {$t['daily_allocations']} da JOIN {$t['registration_slots']} rs ON rs.registration_id=da.registration_id AND rs.slot_id=%d AND rs.status='attending' JOIN {$t['registrations']} reg ON reg.id=da.registration_id AND reg.status='confirmed' WHERE da.event_id=%d AND da.character_id=%d AND da.allocation_date=%s AND da.status='active'",$sid,$eid,$c->id,$slot->slot_date));if($type==='multiple'){$avail=__('Unlimited','cosplay-event-attendees-manager');$places=__('No allocation cap','cosplay-event-attendees-manager');}else{$cap=$type==='single'?1:max(0,$limit);$remain=max(0,$cap-$count);$avail=$remain?__('Available','cosplay-event-attendees-manager'):($type==='single'?__('Taken','cosplay-event-attendees-manager'):__('Full','cosplay-event-attendees-manager'));$places=sprintf(__('%1$d of %2$d allocated','cosplay-event-attendees-manager'),$count,$cap);}}
$img=$c->image_attachment_id?wp_get_attachment_image((int)$c->image_attachment_id,'ceam-character-square',false,array('class'=>'ceam-character-image','alt'=>esc_attr($c->character_name),'loading'=>'lazy')):'';if(''===$img)$img=CEAM_Member_Portal::get_character_placeholder_image('ceam-character-image',$c->character_name);$o.='<article class="ceam-character-card">';$o.='<div class="ceam-character-card-image'.($img?'':' ceam-character-card-image--empty').'">'.$img.'</div>';$o.='<div class="ceam-character-card-content"><h3 class="ceam-title">'.esc_html($c->character_name).'</h3>';if($c->franchise)$o.='<p class="ceam-character-franchise">'.esc_html($c->franchise).'</p>';if($c->description)$o.='<div>'.wp_kses_post(wpautop($c->description)).'</div>';if($slot)$o.='<p class="ceam-character-availability"><span class="ceam-pill ceam-pill--'.esc_attr(strtolower($avail)).'">'.esc_html($avail).'</span> <span class="ceam-availability-places">'.esc_html($places).'</span></p>';if($wanted)$o.='<p class="ceam-character-wanted">'.esc_html__('Wanted: additional participants welcome','cosplay-event-attendees-manager').'</p>';$o.='</div></article>';}$o.='</div>';
if($page_limit<$total){$more_args=array('ceam_dir_show'=>$page_limit+24);if($q)$more_args['ceam_dir_search']=$q;if($f)$more_args['ceam_dir_franchise']=$f;if($want)$more_args['ceam_dir_wanted']='1';if($eid)$more_args['ceam_dir_event']=$eid;if($sid)$more_args['ceam_dir_slot']=$sid;$o.='<p class="ceam-directory-more"><a class="button ceam-button ceam-button--neutral" href="'.esc_url(add_query_arg($more_args)).'">'.esc_html(sprintf(__('Show more (%d more)','cosplay-event-attendees-manager'),$total-$page_limit)).'</a></p>';}
$o.='</div>';return $o;
}}
