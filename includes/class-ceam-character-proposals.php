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
		add_action('admin_enqueue_scripts',array($this,'enqueue_moderation_assets'));
		add_action('admin_post_ceam_moderate_proposal',array($this,'moderate'));
		add_action('admin_post_ceam_hide_proposal',array($this,'hide'));
		add_action('admin_post_ceam_clear_actioned_proposals',array($this,'clear_actioned'));
		add_action('admin_post_ceam_revoke_proposal',array($this,'revoke'));
		add_action('admin_post_ceam_delete_proposal',array($this,'delete_proposal'));
		add_action('admin_post_ceam_bulk_proposals',array($this,'bulk'));
	}
	public function form() {
		wp_enqueue_style('ceam-public');
		// 0.88.0: the in-browser proposal search.
		wp_enqueue_script('ceam-public');
		if(!is_user_logged_in())return CEAM_Login_Box::render(__('Please log in to propose a character.','cosplay-event-attendees-manager'));
		if(CEAM_DB_VERSION!==get_option('ceam_db_version'))return '<p>'.esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __('Character proposals are unavailable.','cosplay-event-attendees-manager') ) ).'</p>';
		// 0.24.0 (Stage 7, Q10): proposing is for CA Members -
		// the same gate as event registration - unless the
		// Settings toggle turns members-only off.
		if(!self::user_can_propose(get_current_user_id()))return '<div class="ceam-character-proposal"><p>'.esc_html( __('Character proposals are for Cosplay Allstars members. Your account does not hold the CA Member role yet - once an administrator has approved your membership you will be able to propose characters here.','cosplay-event-attendees-manager') ).'</p></div>';
		$msg=get_transient('ceam_proposal_result_'.get_current_user_id());if($msg)delete_transient('ceam_proposal_result_'.get_current_user_id());
		$out='<div class="ceam-character-proposal">';
		if($msg){$type=is_array($msg)&&isset($msg['type'])?$msg['type']:'info';$text=is_array($msg)&&isset($msg['message'])?$msg['message']:$msg;$class='error'===$type?'ceam-notice--error':'ceam-notice--success';$role='error'===$type?'alert':'status';$out.='<div class="ceam-notice '.$class.'" role="'.$role.'"><p>'.esc_html($text).'</p></div>';}
		$out.='<p class="ceam-proposal-intro">'.esc_html__('Can\'t find the character you want to portray in the character directory? Propose it here. Tell us the character name, the franchise or theme, and anything that helps identify it. An administrator will review your proposal - if it is approved, the character will be added to the catalogue so you and other members can choose it when registering for events.','cosplay-event-attendees-manager').'</p>';
		// 0.88.0: search first. Before the proposal form, one
		// search box checks the catalogue with the same
		// normalised matching the administrator moderation
		// screen has always used (find_catalogue_matches()),
		// extended to search aliases through the shared
		// picker search. A match is named, with Add to my
		// characters taking the member to their profile
		// picker; a Reserved match says so plainly here,
		// instead of the proposal being silently accepted as
		// it was before. With no close match the proposal
		// form below opens with the searched name (and any
		// franchise) already filled in. The pickers link here
		// with ceam_proposal_name, which prefills the same
		// way. Without JavaScript the search is a plain GET
		// form of its own and the server renders the matches;
		// with it, the same search runs in the browser
		// against the compact list printed after the form.
		global $wpdb;$picker_tables=CEAM_Database::get_table_names();$picker_user_id=get_current_user_id();
		$prefill_name=isset($_GET['ceam_proposal_name'])?sanitize_text_field(wp_unslash($_GET['ceam_proposal_name'])):'';
		$prefill_franchise=isset($_GET['ceam_proposal_franchise'])?sanitize_text_field(wp_unslash($_GET['ceam_proposal_franchise'])):'';
		$check_name=isset($_GET['ceam_proposal_check'])?sanitize_text_field(wp_unslash($_GET['ceam_proposal_check'])):$prefill_name;
		$active_rows=(array)$wpdb->get_results("SELECT id,character_name,franchise,search_aliases,allocation_type,is_wanted,is_reserved,reserved_user_id FROM {$picker_tables['characters']} WHERE status='active' ORDER BY character_name ASC");
		$profile_url=CEAM_Login_Box::page_url_for_shortcode('ceam_member_profile');if($profile_url)$profile_url=add_query_arg('ceam_edit_profile','1',$profile_url);
		$out.='<form method="get" class="ceam-proposal-search-form"><p><label>'.esc_html__('First, search the catalogue','cosplay-event-attendees-manager').'<br><input type="search" class="ceam-proposal-search" name="ceam_proposal_check" value="'.esc_attr($check_name).'" placeholder="'.esc_attr__('Type a character name…','cosplay-event-attendees-manager').'" autocomplete="off"></label> <button type="submit" class="ceam-button ceam-button--primary">'.esc_html__('Search','cosplay-event-attendees-manager').'</button></p></form>';
		$out.='<div class="ceam-proposal-matches" aria-live="polite">';
		if(''!==$check_name){
			$match_ids=array();$matches=array();
			foreach(self::find_catalogue_matches($check_name,$prefill_franchise) as $match_row){$match_ids[(int)$match_row->id]=true;$matches[]=$match_row;}
			$alias_search=CEAM_Character_Picker::search_characters($active_rows,$check_name,'',0,0);
			foreach($alias_search['rows'] as $alias_row){if(!isset($match_ids[(int)$alias_row->id])&&CEAM_Character_Picker::match_rank($alias_row,$check_name)<=2){$match_ids[(int)$alias_row->id]=true;$matches[]=$alias_row;}}
			if($matches){
				$out.='<p><strong>'.esc_html__('This looks like it is already listed:','cosplay-event-attendees-manager').'</strong></p><ul class="ceam-proposal-match-list">';
				foreach($matches as $match_row){
					$match_label=$match_row->character_name.(''!==trim((string)$match_row->franchise)?' ('.$match_row->franchise.')':'');
					$match_reserved=CEAM_Character_Admin::reserved_blocked_for($match_row,$picker_user_id);
					$out.='<li>'.esc_html($match_label);
					if($match_reserved){$out.=' - '.esc_html__('This character is Reserved for another member, so it cannot be added to your characters. An administrator can tell you more.','cosplay-event-attendees-manager');}
					elseif($profile_url){$out.=' <a href="'.esc_url($profile_url).'">'.esc_html__('Add to my characters','cosplay-event-attendees-manager').'</a>';}
					$out.='</li>';
				}
				$out.='</ul>';
			}else{
				$out.='<p>'.esc_html__('No close match in the catalogue. Use the form below to propose it - the name is filled in for you.','cosplay-event-attendees-manager').'</p>';
				if(''===$prefill_name)$prefill_name=$check_name;
			}
		}
		$out.='</div>';
		$out.='<form method="post" enctype="multipart/form-data">'.wp_nonce_field('ceam_submit_proposal','ceam_proposal_nonce',true,false).'<p><label>'.esc_html__('Character name','cosplay-event-attendees-manager').'<br><input type="text" name="ceam_proposal_name" maxlength="200" required value="'.esc_attr($prefill_name).'"></label></p><p><label>'.esc_html__('Franchise / Theme','cosplay-event-attendees-manager').'<br><input type="text" name="ceam_proposal_franchise" maxlength="200" value="'.esc_attr($prefill_franchise).'"></label></p><p><label>'.esc_html__('Description or reference notes','cosplay-event-attendees-manager').'<br><textarea name="ceam_proposal_description" rows="4"></textarea></label></p>';
		// 0.24.0 (Stage 7, Q4): one optional image and optional
		// reference links, so the administrator moderating the
		// proposal can see exactly which character is meant. The
		// image finally writes the proposals.image_attachment_id
		// column that has been in the schema since the table was
		// created; the links go in the new reference_links column.
		if(self::proposal_attachments_enabled()){
			$out.='<p><label>'.esc_html__('Character image (optional, JPG, PNG or WebP)','cosplay-event-attendees-manager').'<br><input type="file" name="ceam_proposal_image" accept="image/jpeg,image/png,image/webp"></label></p><p><label>'.esc_html__('Reference links (optional, one web address per line)','cosplay-event-attendees-manager').'<br><textarea name="ceam_proposal_links" rows="3"></textarea></label></p>';
		}
		$out.='<p><button type="submit" name="ceam_submit_proposal" value="1" class="ceam-button ceam-button--primary">'.esc_html__('Submit character proposal','cosplay-event-attendees-manager').'</button></p></form>';
		// 0.88.0: the compact catalogue list the in-browser
		// proposal search reads, the same list shape the
		// pickers use. Claimed is judged for this member, so
		// a match can offer Add to my characters honestly.
		$claimed_ids=array_map('absint',(array)$wpdb->get_col($wpdb->prepare("SELECT character_id FROM {$picker_tables['member_characters']} WHERE user_id=%d",$picker_user_id)));
		$out.='<script type="application/json" id="ceam-proposal-picker-data">'.wp_json_encode(array('characters'=>CEAM_Character_Picker::compact_list($active_rows,$picker_user_id,$claimed_ids),'pageSize'=>CEAM_Character_Picker::page_size(),'profileUrl'=>$profile_url)).'</script>';
		$out.='</div>';
		return $out;
	}
	public function submit() {
		if(empty($_POST['ceam_submit_proposal'])||!is_user_logged_in())return;
		if(!isset($_POST['ceam_proposal_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ceam_proposal_nonce'])),'ceam_submit_proposal')){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::nonce_message()),60);return;}
		// 0.24.0 (Stage 7, Q10): the members-only gate is checked
		// here as well as in form(), so a proposal posted directly
		// (without the form) is refused too.
		if(!self::user_can_propose(get_current_user_id())){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::tag( 'CEAM-CHAR-008', __('Character proposals are for Cosplay Allstars members. Your account does not hold the CA Member role yet.','cosplay-event-attendees-manager') )),60);return;}
		global $wpdb;$t=CEAM_Database::get_table_names();$name=isset($_POST['ceam_proposal_name'])?wp_strip_all_tags(sanitize_text_field(wp_unslash($_POST['ceam_proposal_name']))):'';$fr=isset($_POST['ceam_proposal_franchise'])?wp_strip_all_tags(sanitize_text_field(wp_unslash($_POST['ceam_proposal_franchise']))):'';$desc=isset($_POST['ceam_proposal_description'])?wp_strip_all_tags(sanitize_textarea_field(wp_unslash($_POST['ceam_proposal_description']))):'';
		if(!$name){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::tag( 'CEAM-CHAR-009', __('Enter a character name.','cosplay-event-attendees-manager') )),60);return;}
		// Item 10 (live inspection): the catalogue check required the
		// franchise to match as well, so a proposal with no franchise
		// slipped past a catalogue character that does have one
		// (Deadpool was proposed with no franchise although Deadpool
		// is already in the catalogue). A name match is a duplicate
		// whenever the submitted franchise is empty or matches; a
		// different franchise is still a separate entry.
		// 0.28.4 (Simon's Q1 for 0.28.0, reconfirmed 2026-12-08):
		// a match on a Reserved character does NOT block - the
		// proposal is allowed through, and the proposals list
		// and moderation card flag it to the admin, who decides
		// (reserved_flag_for_matches(), computed at display
		// time, so nothing extra is stored here). The ORDER BY
		// examines a non-reserved match first when several
		// same-name characters exist, so the block still applies
		// whenever any matching character is not Reserved; only
		// when every match is Reserved does the proposal
		// proceed.
		$dupe=$wpdb->get_row($wpdb->prepare("SELECT id,is_reserved FROM {$t['characters']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND status='active' AND (%s='' OR LOWER(TRIM(franchise))=LOWER(TRIM(%s))) ORDER BY is_reserved ASC LIMIT 1",$name,$fr,$fr));if($dupe&&empty($dupe->is_reserved)){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::tag( 'CEAM-CHAR-010', __('This character already appears in the active catalogue. Contact an administrator if you believe a separate entry is required.','cosplay-event-attendees-manager') )),60);return;}
		// 0.88.0: the same normalised matching the search
		// above (and the admin moderation screen) uses, so a
		// spelling or punctuation variant the exact check
		// above lets through - Spider Man for Spider-Man -
		// is refused here and named, instead of becoming a
		// duplicate for an administrator to clear up. A match
		// that is Reserved for someone else still does not
		// block, exactly as the check above has always
		// treated Reserved matches (0.28.4).
		$normalised_matches=self::find_catalogue_matches($name,$fr);$normalised_block=null;foreach($normalised_matches as $normalised_match){if(!CEAM_Character_Admin::reserved_blocked_for($normalised_match,get_current_user_id())){$normalised_block=$normalised_match;break;}}
		if($normalised_block){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::tag( 'CEAM-CHAR-010', sprintf(__('This character already appears in the active catalogue as %s. Add it to your characters from your member profile instead. Contact an administrator if you believe a separate entry is required.','cosplay-event-attendees-manager'),$normalised_block->character_name) )),60);return;}
		$pending_dupe=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['proposals']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND status='pending' AND (%s='' OR LOWER(TRIM(franchise))=LOWER(TRIM(%s))) LIMIT 1",$name,$fr,$fr));if($pending_dupe){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::tag( 'CEAM-CHAR-011', __('This character has already been proposed and is awaiting administrator review.','cosplay-event-attendees-manager') )),60);return;}
		// 0.24.0 (Stage 7, Q4): the optional image and reference
		// links. The upload follows the profile-image pattern -
		// 5 MB limit, JPG/PNG/WebP only, a rejected type deletes
		// the attachment again - and a failed upload fails the
		// whole proposal with a clear message, rather than
		// quietly dropping the image the member chose.
		$image_id=0;$links='';
		if(self::proposal_attachments_enabled()){
			$links=isset($_POST['ceam_proposal_links'])?self::clean_reference_links(sanitize_textarea_field(wp_unslash($_POST['ceam_proposal_links']))):'';
			if(!empty($_FILES['ceam_proposal_image']['name'])){
				if(!empty($_FILES['ceam_proposal_image']['size'])&&(int)$_FILES['ceam_proposal_image']['size']>5*MB_IN_BYTES){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::tag( 'CEAM-CHAR-014', __('The character image could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB.','cosplay-event-attendees-manager') )),60);return;}
				require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
				$upload=media_handle_upload('ceam_proposal_image',0);
				if(is_wp_error($upload)){set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::tag( 'CEAM-CHAR-014', __('The character image could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB.','cosplay-event-attendees-manager') )),60);return;}
				$mime=get_post_mime_type($upload);
				if(in_array($mime,array('image/jpeg','image/png','image/webp'),true)){$image_id=(int)$upload;}
				else{wp_delete_attachment($upload,true);set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>'error','message'=>CEAM_Faults::tag( 'CEAM-CHAR-014', __('The character image could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB.','cosplay-event-attendees-manager') )),60);return;}
			}
		}
		$now=current_time('mysql');$ok=$wpdb->insert($t['proposals'],array('proposed_by'=>get_current_user_id(),'character_name'=>$name,'franchise'=>$fr,'description'=>$desc,'image_attachment_id'=>$image_id,'reference_links'=>$links,'status'=>'pending','created_at'=>$now,'updated_at'=>$now),array('%d','%s','%s','%s','%d','%s','%s','%s','%s'));
		// 0.23.0 (Stage 6, Q6): tell the admin recipient a new
		// proposal has arrived - after the proposal has saved.
		if($ok){CEAM_Mail::notify_admin_proposal(get_current_user_id(),$name,$fr);}
		set_transient('ceam_proposal_result_'.get_current_user_id(),array('type'=>$ok?'success':'error','message'=>$ok?__('Your proposal has been submitted for administrator review.','cosplay-event-attendees-manager'):CEAM_Faults::tag( 'CEAM-CHAR-015', __('The proposal could not be saved. Please try again.','cosplay-event-attendees-manager') )),60);
	}
	/**
	 * Load the WordPress media modal on the proposals screen
	 * only (0.24.0, Stage 7, Q9): moderation can set the new
	 * catalogue character's image in the same step as approval.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_moderation_assets($hook) {
		if ( 'admin_page_ceam-proposals' !== $hook && 'event-attendees_page_ceam-proposals' !== $hook ) { return; }
		wp_enqueue_media();
	}
	/**
	 * Whether character proposals are limited to CA Members
	 * (0.24.0, Stage 7, Q10).
	 *
	 * A Settings toggle (ceam_catalogue_proposals_members_only),
	 * default 'yes' - Simon's Stage 7 answer. Untick it and any
	 * logged-in user can propose again, as before Stage 7.
	 *
	 * @return bool
	 */
	public static function proposals_members_only() {
		return 'yes' === get_option( 'ceam_catalogue_proposals_members_only', 'yes' );
	}
	/**
	 * Whether the proposal form offers an image and reference
	 * links (0.24.0, Stage 7, Q4). Settings toggle
	 * (ceam_catalogue_proposal_attachments), default 'yes'.
	 *
	 * @return bool
	 */
	public static function proposal_attachments_enabled() {
		return 'yes' === get_option( 'ceam_catalogue_proposal_attachments', 'yes' );
	}
	/**
	 * Whether a user may propose a character (0.24.0, Q10).
	 *
	 * When proposals are members-only, the gate is exactly the
	 * registration gate (CEAM_Public::user_can_register()): the
	 * um_ca-member role or an administrator, and not an inactive
	 * member. When the setting is off, any logged-in user may
	 * propose, as before Stage 7.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool
	 */
	public static function user_can_propose($user_id) {
		if ( ! self::proposals_members_only() ) { return $user_id > 0 && (bool) get_userdata( $user_id ); }
		return CEAM_Public::user_can_register( $user_id );
	}
	/**
	 * Normalise a character name for comparison (0.24.0, R7 fix).
	 *
	 * Lowercase, punctuation removed, whitespace collapsed - so
	 * "Spider-Man", "Spider Man" and "SPIDER-MAN" all compare
	 * equal when looking for a catalogue character a proposal
	 * might duplicate.
	 *
	 * 0.40.0: made public - the member character picker matches
	 * imported history names against the catalogue with this
	 * same normalisation, so a history name can never create a
	 * second catalogue record for a character the catalogue
	 * already holds under a differently punctuated spelling.
	 *
	 * @param string $name Raw name.
	 * @return string Normalised name.
	 */
	public static function normalise_name($name) {
		$name = strtolower( (string) $name );
		$name = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $name );
		$name = preg_replace( '/\s+/', ' ', (string) $name );
		return trim( (string) $name );
	}
	/**
	 * A name with a trailing parenthetical removed when the
	 * parenthetical just repeats the franchise (0.24.0, R7 fix):
	 * "Batman (DC)" with franchise "DC" is the catalogue's
	 * "Batman" in franchise DC, not a different character.
	 *
	 * @param string $name Raw character name.
	 * @param string $franchise Franchise the name belongs with.
	 * @return string Name without the redundant parenthetical.
	 */
	private static function strip_franchise_parenthetical($name,$franchise) {
		if ( preg_match( '/^(.*?)\s*\(([^()]*)\)\s*$/', (string) $name, $m ) ) {
			if ( '' !== self::normalise_name( $franchise ) && self::normalise_name( $m[2] ) === self::normalise_name( $franchise ) ) {
				return $m[1];
			}
		}
		return (string) $name;
	}
	/**
	 * Existing catalogue characters a proposal might duplicate
	 * (0.24.0, R7 fix).
	 *
	 * The 0.21.0 live test (R7) showed approval creating a
	 * second catalogue character when the proposed name string
	 * differed from the catalogue entry ("Batman (DC)" proposed
	 * while "Batman" sat in franchise DC): the duplicate check
	 * was an exact name+franchise match. Candidates here match
	 * on the normalised name - case- and punctuation-insensitive,
	 * ignoring a trailing parenthetical that duplicates the
	 * franchise - with a compatible franchise: equal after
	 * normalising, either side empty, or one side's franchise
	 * appearing as the other name's parenthetical. Active
	 * characters only: an archived entry is not a merge target.
	 *
	 * @param string $name Proposed character name.
	 * @param string $franchise Proposed franchise.
	 * @return array Catalogue rows (id, character_name, franchise).
	 */
	public static function find_catalogue_matches($name,$franchise) {
		global $wpdb;$t=CEAM_Database::get_table_names();
		$target=self::normalise_name(self::strip_franchise_parenthetical($name,$franchise));
		if(''===$target)return array();
		$target_franchise=self::normalise_name($franchise);
		$rows=$wpdb->get_results("SELECT id,character_name,franchise,is_reserved,reserved_user_id FROM {$t['characters']} WHERE status='active' ORDER BY character_name ASC");
		$matches=array();
		foreach((array)$rows as $row){
			$candidate=self::normalise_name(self::strip_franchise_parenthetical($row->character_name,$row->franchise));
			if($candidate!==$target)continue;
			$candidate_franchise=self::normalise_name($row->franchise);
			$compatible=''===$target_franchise||''===$candidate_franchise||$candidate_franchise===$target_franchise;
			if(!$compatible){
				// One side may carry the other's franchise as the
				// name parenthetical instead ("Batman (DC)" with
				// no franchise given, against Batman in DC).
				if(preg_match('/\(([^()]*)\)\s*$/',(string)$name,$m)&&self::normalise_name($m[1])===$candidate_franchise)$compatible=true;
				if(preg_match('/\(([^()]*)\)\s*$/',(string)$row->character_name,$m)&&self::normalise_name($m[1])===$target_franchise)$compatible=true;
			}
			if($compatible)$matches[]=$row;
		}
		return $matches;
	}
	/**
	 * The Reserved flag markup shown to the admin (0.28.0).
	 *
	 * Simon's Q1: a proposal whose name matches a Reserved
	 * character is allowed - it is not blocked at submission -
	 * but it must be flagged to the admin, who then decides.
	 * The flag is computed at display time from the live
	 * catalogue matches, so it is always current and needs no
	 * stored state.
	 *
	 * @param array $matches Rows from find_catalogue_matches().
	 * @return string HTML, or '' when no match is reserved.
	 */
	private static function reserved_flag_for_matches($matches) {
		foreach((array)$matches as $match){
			if(!empty($match->is_reserved)){
				$assignee=(int)$match->reserved_user_id>0?get_userdata((int)$match->reserved_user_id):false;
				$who=$assignee?$assignee->display_name:__('nobody assigned','cosplay-event-attendees-manager');
				return '<span class="ceam-reserved-flag">'.esc_html(sprintf(__('Reserved - assigned to %s','cosplay-event-attendees-manager'),$who)).'</span>';
			}
		}
		return '';
	}
	/**
	 * Whether one reference-link line is a genuine web address
	 * (0.24.0 fix round, §5): an http or https scheme and a
	 * host that is shaped like a hostname. esc_url_raw() alone
	 * is not a test - it "rescues" text like "not a url" by
	 * prepending http:// and encoding the spaces, producing
	 * http://not%20a%20url, which the 0.24.0 live test then
	 * showed rendered as a link in the admin list and
	 * moderation cards. The hostname shape test is what rejects
	 * that stored value at render time: "%20a%20url" is not a
	 * hostname label.
	 *
	 * @param string $line One submitted or stored line.
	 * @return bool
	 */
	private static function is_valid_reference_link($line) {
		$parts=wp_parse_url(trim((string)$line));
		if(!is_array($parts)||!isset($parts['scheme'])||!in_array(strtolower($parts['scheme']),array('http','https'),true)||empty($parts['host']))return false;
		return 1===preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/i',$parts['host']);
	}
	/**
	 * Clean a submitted reference-links value (0.24.0, Q4): one
	 * URL per line, invalid lines dropped, stored as plain text.
	 * 0.24.0 fix round (§5): "invalid" is tested with
	 * is_valid_reference_link() - esc_url_raw() on its own kept
	 * non-URLs, as described there.
	 *
	 * @param string $raw Submitted textarea value.
	 * @return string Cleaned links, one per line.
	 */
	private static function clean_reference_links($raw) {
		$links=array();
		foreach(preg_split('/\r\n|\r|\n/',(string)$raw) as $line){$line=trim($line);if(''===$line)continue;if(!self::is_valid_reference_link($line))continue;$links[]=esc_url_raw($line);}
		return implode("\n",$links);
	}
	public function menu(){CEAM_Admin_Navigation::register_page('ceam-dashboard',__('Character proposals','cosplay-event-attendees-manager'),__('Character proposals','cosplay-event-attendees-manager'),'manage_options','ceam-proposals',array($this,'page'));}
	/**
	 * Proposal IDs hidden from the admin list. Hidden proposals are kept
	 * in the database, just in case; hiding only removes them from view.
	 *
	 * @return int[]
	 */
	private function hidden_ids(){ $ids=get_option('ceam_proposals_hidden',array()); if(!is_array($ids))return array(); return array_map('absint',$ids); }
	private function hide_ids($ids){ $hidden=$this->hidden_ids(); foreach((array)$ids as $id){$id=absint($id);if($id&&!in_array($id,$hidden,true))$hidden[]=$id;} update_option('ceam_proposals_hidden',$hidden); }
	/**
	 * The member-supplied image and reference links for a
	 * proposal (0.24.0, Stage 7, Q4), as admin HTML: a thumbnail
	 * linked to the full image, and each link on its own line.
	 * Used by the proposals list and the moderation cards.
	 *
	 * @param object $p Proposal row.
	 * @return string Escaped HTML, or '' when nothing was attached.
	 */
	private function attachments_html($p){
		$out='';
		if(!empty($p->image_attachment_id)){
			$thumb=wp_get_attachment_image((int)$p->image_attachment_id,'thumbnail',false,array('style'=>'max-width:150px;height:auto;'));
			$full=wp_get_attachment_image_url((int)$p->image_attachment_id,'full');
			if($thumb)$out.='<br>'.($full?'<a href="'.esc_url($full).'" target="_blank" rel="noopener">'.$thumb.'</a>':$thumb);
		}
		if(!empty($p->reference_links)){
			// 0.24.0 fix round (§5): render only lines that are
			// genuine web addresses, and omit the block entirely
			// when none are - values stored before the save-side
			// validation existed must not surface as links.
			$valid_links=array();
			foreach(preg_split('/\r\n|\r|\n/',(string)$p->reference_links) as $link){$link=trim($link);if(''===$link)continue;if(self::is_valid_reference_link($link))$valid_links[]=esc_url_raw($link);}
			if($valid_links){
				$out.='<br><span class="description"><strong>'.esc_html__('Reference links:','cosplay-event-attendees-manager').'</strong></span>';
				foreach($valid_links as $valid_link){$out.='<br><a href="'.esc_url($valid_link).'" target="_blank" rel="noopener noreferrer">'.esc_html($valid_link).'</a>';}
			}
		}
		return $out;
	}
	public function page(){
		if(!current_user_can('manage_options'))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __('Permission denied.','cosplay-event-attendees-manager') ) ));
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
		if(isset($_GET['ceam_revoked']))echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Decision revoked. The proposal is pending again.','cosplay-event-attendees-manager').(isset($_GET['ceam_character_archived'])?' '.esc_html( CEAM_Faults::tag( 'CEAM-CHAR-028', __('The catalogue character was in use, so it was archived instead of removed.','cosplay-event-attendees-manager') ) ):'').'</p></div>';
		if(isset($_GET['ceam_deleted']))echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Proposal permanently deleted.','cosplay-event-attendees-manager').(isset($_GET['ceam_character_archived'])?' '.esc_html( CEAM_Faults::tag( 'CEAM-CHAR-028', __('The catalogue character was in use, so it was archived instead of removed.','cosplay-event-attendees-manager') ) ):'').(isset($_GET['ceam_character_kept'])?' '.esc_html( CEAM_Faults::tag( 'CEAM-CHAR-028', __('Its catalogue character was kept because it is in use.','cosplay-event-attendees-manager') ) ):'').'</p></div>';
		if(isset($_GET['ceam_bulk']))echo '<div class="notice notice-success is-dismissible"><p>'.esc_html(sprintf(__('Bulk action applied: %1$d hidden, %2$d revoked, %3$d deleted, %4$d skipped.','cosplay-event-attendees-manager'),isset($_GET['hidden'])?absint($_GET['hidden']):0,isset($_GET['revoked'])?absint($_GET['revoked']):0,isset($_GET['deleted'])?absint($_GET['deleted']):0,isset($_GET['skipped'])?absint($_GET['skipped']):0)).(isset($_GET['ceam_character_kept'])?' '.esc_html( CEAM_Faults::tag( 'CEAM-CHAR-028', __('A catalogue character was kept because it is in use.','cosplay-event-attendees-manager') ) ):'').'</p></div>';
		if(isset($_GET['ceam_error']))echo '<div class="notice notice-error is-dismissible"><p>'.esc_html('revoke'===sanitize_key(wp_unslash($_GET['ceam_error']))?CEAM_Faults::tag( 'CEAM-CHAR-025', __('The decision could not be revoked because the catalogue character could not be removed. The proposal is unchanged - please check the error log and try again.','cosplay-event-attendees-manager') ):CEAM_Faults::tag( 'CEAM-CHAR-026', __('The proposal could not be deleted because the catalogue character could not be removed. The proposal is unchanged - please check the error log and try again.','cosplay-event-attendees-manager') )).'</p></div>';
		if(isset($_GET['ceam_bulk_errors'])&&absint($_GET['ceam_bulk_errors'])>0)echo '<div class="notice notice-error is-dismissible"><p>'.esc_html(CEAM_Faults::tag( 'CEAM-CHAR-027', sprintf(__('The bulk action could not be completed for %d proposal(s) because their catalogue characters could not be removed. Those proposals are unchanged - please check the error log and try again.','cosplay-event-attendees-manager'),absint($_GET['ceam_bulk_errors'])) )).'</p></div>';
		$base=admin_url('admin.php?page=ceam-proposals');
		echo '<h2 class="nav-tab-wrapper">';
		foreach(array('all'=>__('Visible','cosplay-event-attendees-manager'),'pending'=>__('Pending','cosplay-event-attendees-manager'),'approved'=>__('Approved','cosplay-event-attendees-manager'),'rejected'=>__('Rejected','cosplay-event-attendees-manager'),'hidden'=>__('Hidden','cosplay-event-attendees-manager')) as $key=>$label){$n='all'===$key?count($rows)-$counts['hidden']:$counts[$key];echo '<a href="'.esc_url(add_query_arg('ceam_filter',$key,$base)).'" class="nav-tab'.($filter===$key?' nav-tab-active':'').'">'.esc_html($label).' ('.absint($n).')</a>';}
		echo '</h2>';
		if($actioned_visible){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:12px 0"><input type="hidden" name="action" value="ceam_clear_actioned_proposals">';wp_nonce_field('ceam_clear_actioned_proposals','ceam_clear_actioned_nonce');echo '<button class="button ceam-confirm-submit" data-confirm-label="'.esc_attr__('Click again to hide all actioned','cosplay-event-attendees-manager').'">'.esc_html__('Clear all actioned','cosplay-event-attendees-manager').'</button></form>';echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data.
}
		$visible=array();
		foreach($rows as $p){$is_hidden=in_array((int)$p->id,$hidden,true);if('hidden'===$filter){if(!$is_hidden)continue;}else{if($is_hidden)continue;if('all'!==$filter&&$p->status!==$filter)continue;}$visible[]=$p;}
		if(!$rows)echo '<p>'.esc_html__('No character proposals have been submitted.','cosplay-event-attendees-manager').'</p>';
		elseif(!$visible)echo '<p>'.esc_html__('No proposals in this view.','cosplay-event-attendees-manager').'</p>';
		else{
			echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_bulk_proposals">';wp_nonce_field('ceam_bulk_proposals','ceam_bulk_nonce');
			echo '<div class="tablenav top"><div class="alignleft actions"><select name="ceam_bulk_action"><option value="">'.esc_html__('Bulk actions','cosplay-event-attendees-manager').'</option><option value="hide">'.esc_html__('Hide selected','cosplay-event-attendees-manager').'</option><option value="revoke">'.esc_html__('Revoke selected','cosplay-event-attendees-manager').'</option><option value="delete">'.esc_html__('Delete selected','cosplay-event-attendees-manager').'</option></select> <button type="submit" class="button">'.esc_html__('Apply','cosplay-event-attendees-manager').'</button></div></div>';
			// No inline window.confirm() on Apply: in automated browsers
			// confirm() is auto-dismissed (returns false) and cancels the
			// submit, which made Apply look inert. Bulk actions already
			// need proposals ticked and an action chosen, as in WordPress
			// core lists. (0.28.0: the single Revoke/Hide links now
			// use the same two-step in-page confirmation as Delete -
			// no window.confirm() remains on this screen.)
			echo '<table class="widefat striped ceam-proposals-table"><thead><tr><th class="check-column"><input type="checkbox" id="ceam-select-all" aria-label="'.esc_attr__('Select all proposals','cosplay-event-attendees-manager').'"></th><th>'.esc_html__('Character','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Franchise / Theme','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Submitted by','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Submitted','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Status','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Actions','cosplay-event-attendees-manager').'</th></tr></thead><tbody>';
			foreach($visible as $p){
				$is_hidden=in_array((int)$p->id,$hidden,true);
				$pill='pending'===$p->status?__('Pending','cosplay-event-attendees-manager'):('approved'===$p->status?__('Approved','cosplay-event-attendees-manager'):__('Rejected','cosplay-event-attendees-manager'));
				echo '<tr><td><input type="checkbox" name="proposal_ids[]" value="'.absint($p->id).'"></td>';
				echo '<td><strong>'.esc_html($p->character_name).'</strong>';
				// 0.24.0 (Stage 7, Q9): the catalogue character ID
				// is a link straight to that character's edit
				// screen, instead of plain text the admin had to
				// go and find.
				if('approved'===$p->status&&$p->approved_character_id)echo '<br><span class="description">'.esc_html__('Catalogue character ID','cosplay-event-attendees-manager').' <a href="'.esc_url(add_query_arg(array('page'=>'ceam-characters','character_id'=>absint($p->approved_character_id)),admin_url('admin.php'))).'">'.absint($p->approved_character_id).'</a></span>';
				if($p->description)echo '<br><span class="description">'.esc_html($p->description).'</span>';else echo '<br><span class="description">'.esc_html__('No description given.','cosplay-event-attendees-manager').'</span>';
				echo $this->attachments_html($p);
				if($p->admin_notes)echo '<br><span class="description"><strong>'.esc_html__('Moderation notes:','cosplay-event-attendees-manager').'</strong> '.esc_html($p->admin_notes).'</span>';
				if('pending'===$p->status){$row_flag=self::reserved_flag_for_matches(self::find_catalogue_matches($p->character_name,$p->franchise));if(''!==$row_flag)echo '<br>'.$row_flag;}
				echo '</td>';
				echo '<td>'.($p->franchise?esc_html($p->franchise):'&mdash;').'</td>';
				echo '<td>'.esc_html($p->display_name?$p->display_name:__('Unknown','cosplay-event-attendees-manager')).'</td>';
				echo '<td>'.esc_html(date_i18n(get_option('date_format'),strtotime($p->created_at))).'</td>';
				echo '<td><span class="ceam-proposal-status ceam-proposal-status--'.esc_attr($p->status).'">'.esc_html($pill).'</span></td>';
				echo '<td>';
				if('pending'===$p->status)echo '<a href="#ceam-moderate-'.absint($p->id).'">'.esc_html__('Moderate','cosplay-event-attendees-manager').'</a>';
				if('pending'!==$p->status&&!$is_hidden){
					echo '<a class="button button-small ceam-confirm-link" data-ceam-confirm-label="'.esc_attr__('Confirm revoke?','cosplay-event-attendees-manager').'" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=ceam_revoke_proposal&proposal_id='.absint($p->id)),'ceam_revoke_proposal_'.absint($p->id),'ceam_proposal_admin_nonce')).'">'.esc_html__('Revoke','cosplay-event-attendees-manager').'</a> ';
					echo '<a class="button button-small ceam-confirm-link" data-ceam-confirm-label="'.esc_attr__('Confirm hide?','cosplay-event-attendees-manager').'" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=ceam_hide_proposal&proposal_id='.absint($p->id)),'ceam_hide_proposal_'.absint($p->id),'ceam_proposal_admin_nonce')).'">'.esc_html__('Hide','cosplay-event-attendees-manager').'</a> ';
				}
				if($is_hidden)echo '<a class="button button-small" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=ceam_hide_proposal&proposal_id='.absint($p->id).'&ceam_unhide=1'),'ceam_hide_proposal_'.absint($p->id),'ceam_proposal_admin_nonce')).'">'.esc_html__('Show again','cosplay-event-attendees-manager').'</a> ';
				// 0.20.0 fix: the Delete link no longer uses an
				// inline window.confirm() - in automated browsers
				// confirm() is auto-dismissed (returns false),
				// which cancelled the navigation and made the
				// link look dead (the same failure the bulk Apply
				// fix above already documented). The script below
				// turns it into a two-step in-page confirm: the
				// first click arms the link ("Confirm delete?")
				// and the second click follows it to the same
				// nonce-protected handler.
				echo '<a class="button button-small ceam-confirm-link" data-ceam-confirm-label="' . esc_attr__( 'Confirm delete?', 'cosplay-event-attendees-manager' ) . '" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=ceam_delete_proposal&proposal_id='.absint($p->id)),'ceam_delete_proposal_'.absint($p->id),'ceam_proposal_admin_nonce')).'">'.esc_html__('Delete','cosplay-event-attendees-manager').'</a>';
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			echo '<script>document.getElementById("ceam-select-all").addEventListener("change",function(){var boxes=document.querySelectorAll("input[name=\"proposal_ids[]\"]");for(var i=0;i<boxes.length;i++){boxes[i].checked=this.checked;}});document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>';
			// 0.24.0 (Stage 7, Q9): the moderation image picker.
			// One wp.media frame per click, aimed at the card the
			// button belongs to (the hidden input and preview sit
			// in the same .ceam-proposal-image-field).
			echo '<script>document.addEventListener("click",function(e){var btn=e.target.closest(".ceam-proposal-image-select");if(btn){e.preventDefault();if(typeof wp==="undefined"||!wp.media)return;var field=btn.closest(".ceam-proposal-image-field");var frame=wp.media({title:'.wp_json_encode(__('Select a character image','cosplay-event-attendees-manager')).',button:{text:'.wp_json_encode(__('Use this image','cosplay-event-attendees-manager')).'},library:{type:"image"},multiple:false});frame.on("select",function(){var att=frame.state().get("selection").first().toJSON();field.querySelector(".ceam-proposal-image-id").value=att.id;var url=(att.sizes&&att.sizes.thumbnail)?att.sizes.thumbnail.url:att.url;var preview=field.querySelector(".ceam-proposal-image-preview");preview.innerHTML="";var img=document.createElement("img");img.src=url;img.alt="";img.style.maxWidth="150px";img.style.height="auto";preview.appendChild(img);});frame.open();return;}var removeBtn=e.target.closest(".ceam-proposal-image-remove");if(removeBtn){e.preventDefault();var rField=removeBtn.closest(".ceam-proposal-image-field");rField.querySelector(".ceam-proposal-image-id").value="0";rField.querySelector(".ceam-proposal-image-preview").innerHTML="";}});</script>';
			echo '</form>';
			$pending=array_filter($visible,function($p){return 'pending'===$p->status;});
			if($pending){
				echo '<h2>'.esc_html__('Moderate pending proposals','cosplay-event-attendees-manager').'</h2>';
				// 0.24.0: the merge target is picked from a list,
				// not typed as a bare ID the admin had to go and
				// look up first.
				$all_characters=$wpdb->get_results("SELECT id,character_name,franchise,status FROM {$t['characters']} ORDER BY character_name ASC, id ASC");
				foreach($pending as $p){
					$matches=self::find_catalogue_matches($p->character_name,$p->franchise);
					echo '<section class="ceam-proposal-card" id="ceam-moderate-'.absint($p->id).'"><h2>'.esc_html($p->character_name);if($p->franchise)echo ' <small>('.esc_html($p->franchise).')</small>';echo '</h2>';
					$card_attachments=$this->attachments_html($p);
					if($card_attachments)echo '<div class="ceam-proposal-card-attachments">'.$card_attachments.'</div>';
					echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_moderate_proposal"><input type="hidden" name="proposal_id" value="'.absint($p->id).'">';wp_nonce_field('ceam_moderate_proposal_'.$p->id,'ceam_proposal_admin_nonce');
					echo '<div class="ceam-proposal-form-grid"><p><label>'.esc_html__('Approved character name','cosplay-event-attendees-manager').'<input name="character_name" value="'.esc_attr($p->character_name).'" required></label></p><p><label>'.esc_html__('Franchise / Theme','cosplay-event-attendees-manager').'<input name="franchise" value="'.esc_attr($p->franchise).'"></label></p><p><label>'.esc_html__('Moderation notes','cosplay-event-attendees-manager').'<input name="admin_notes" class="regular-text"></label></p><p><label>'.esc_html__('Action','cosplay-event-attendees-manager').'<select name="decision"><option value="approve">Approve into catalogue</option><option value="merge">Merge with existing character</option><option value="reject">Reject</option></select></label></p>';
					echo '<p><label>'.esc_html__('Existing character for merge','cosplay-event-attendees-manager').'<select name="merge_character_id"><option value="0">'.esc_html__('Choose a character…','cosplay-event-attendees-manager').'</option>';
					foreach((array)$all_characters as $mc){echo '<option value="'.absint($mc->id).'"'.selected($matches?(int)$matches[0]->id:0,(int)$mc->id,false).'>'.esc_html($mc->character_name.($mc->franchise?' ('.$mc->franchise.')':'').' - #'.absint($mc->id).('archived'===$mc->status?' ('.__('Archived','cosplay-event-attendees-manager').')':'')).'</option>';}
					echo '</select></label></p>';
					// 0.24.0 (Stage 7, Q9): the image and allocation
					// rule for the new character are set here, in
					// the approval step. 0.74.0: a member image
					// never becomes the catalogue master by
					// itself, not even for a custom or one off
					// character. The submitted image is shown
					// with the proposal above, the catalogue
					// image starts empty, and it is used only
					// where the administrator ticks the box
					// below or deliberately selects an image.
					$proposal_image_id=!empty($p->image_attachment_id)?(int)$p->image_attachment_id:0;
					echo '<p class="ceam-proposal-image-field"><label>'.esc_html__('Catalogue image (for approval)','cosplay-event-attendees-manager').'</label><input type="hidden" name="image_attachment_id" class="ceam-proposal-image-id" value="0"><span class="ceam-proposal-image-preview">';
					echo '</span><button type="button" class="button ceam-proposal-image-select">'.esc_html__('Select image','cosplay-event-attendees-manager').'</button> <button type="button" class="button ceam-proposal-image-remove">'.esc_html__('Remove image','cosplay-event-attendees-manager').'</button></p>';
					if($proposal_image_id){
						echo '<p><label><input type="checkbox" name="use_submitted_image" value="1"> '.esc_html__('Use submitted image as catalogue image','cosplay-event-attendees-manager').'</label><br><span class="description">'.esc_html__('Off unless ticked. The member submitted image stays with the proposal and never replaces a catalogue master image by itself. If you select a catalogue image above, that selected image is used instead. Merging into an existing character never changes its catalogue image.','cosplay-event-attendees-manager').'</span></p>';
					}
					echo '<p><label>'.esc_html__('Allocation rule (for approval)','cosplay-event-attendees-manager').'<select name="allocation_type"><option value="single">'.esc_html__('Single: one allocation per attendance slot','cosplay-event-attendees-manager').'</option><option value="multiple">'.esc_html__('Multiple: no allocation cap','cosplay-event-attendees-manager').'</option><option value="capped">'.esc_html__('Capped: set a maximum per attendance slot','cosplay-event-attendees-manager').'</option></select></label></p><p><label>'.esc_html__('Maximum allocations (Capped only)','cosplay-event-attendees-manager').'<input type="number" min="1" step="1" name="allocation_limit" value="1"></label></p></div>';
					// 0.24.0 (R7 fix): when the proposal looks like
					// a character already in the catalogue, Approve
					// must not silently create a duplicate - the
					// admin chooses here, in the page, which one
					// happens. "Use existing" is pre-chosen because
					// it is the choice that cannot duplicate.
					if($matches){
						echo '<div class="ceam-proposal-matches"><p><strong>'.esc_html( CEAM_Faults::tag( 'CEAM-CHAR-013', __('This proposal looks like a character already in the catalogue. If you approve, which should happen?','cosplay-event-attendees-manager') ) ).'</strong></p>';
						foreach($matches as $i=>$match){echo '<p><label><input type="radio" name="match_choice" value="existing:'.absint($match->id).'"'.checked(0===$i,true,false).'> '.esc_html(sprintf(__('Use the existing character: %1$s (%2$s)','cosplay-event-attendees-manager'),$match->character_name,$match->franchise)).'</label></p>';}
						echo '<p><label><input type="radio" name="match_choice" value="new"> '.esc_html__('Create a new character anyway','cosplay-event-attendees-manager').'</label></p></div>';
					}
					$reserved_flag=self::reserved_flag_for_matches($matches);
					if(''!==$reserved_flag)echo '<p>'.$reserved_flag.' '.esc_html( CEAM_Faults::tag( 'CEAM-CHAR-012', __('This proposal matches a Reserved character. It is allowed (the admin decides here), but the reservation still applies: approving it does not give the proposer the character unless they are the assigned member.','cosplay-event-attendees-manager') ) ).'</p>';
					echo '<p><button class="button button-primary">'.esc_html__('Save moderation decision','cosplay-event-attendees-manager').'</button></p></form></section>';
				}
			}
		}
		echo '</div>';
	}
	/**
	 * Remove a catalogue character created from a proposal, honouring
	 * the allocation safeguard: if the character has any active daily
	 * allocations or allocations, archive it instead of deleting it,
	 * so registration history is not broken.
	 *
	 * @param int $char_id Catalogue character ID.
	 * @return string 'deleted', 'archived', 'error' or 'none'.
	 */
	private function remove_catalogue_character($char_id){
		global $wpdb;$t=CEAM_Database::get_table_names();$char_id=absint($char_id);if(!$char_id)return 'none';
		$exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE id=%d",$char_id));if(!$exists)return 'none';
		$active=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['daily_allocations']} WHERE character_id=%d AND status='active'",$char_id));
		$active+=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['allocations']} WHERE character_id=%d AND status='active'",$char_id));
		if($active>0){$r=$wpdb->update($t['characters'],array('status'=>'archived'),array('id'=>$char_id),array('%s'),array('%d'));if(false===$r)return 'error';return 'archived';}
		$ok1=$wpdb->delete($t['member_characters'],array('character_id'=>$char_id),array('%d'));
		$ok2=$wpdb->delete($t['slot_character_rules'],array('character_id'=>$char_id),array('%d'));
		$ok3=$wpdb->delete($t['characters'],array('id'=>$char_id),array('%d'));
		if(false===$ok1||false===$ok2||false===$ok3)return 'error';
		return 'deleted';
	}
	/**
	 * Delete-path companion to remove_catalogue_character()
	 * (0.24.0 fix round, Fix E). The permanent Delete path must
	 * not take the linked catalogue character with it when
	 * anything else refers to that character: the helper above
	 * only safeguards active allocations and deletes the
	 * character's member claims and slot rules along with it,
	 * so deleting an approved proposal that had been merged
	 * into a pre-existing, in-use character (or whose proposer
	 * now claims it) would remove that character. Here the
	 * character is deleted with the proposal ONLY when it
	 * passes exactly the reference checks
	 * CEAM_Character_Admin::delete_character() applies -
	 * any allocations row, any active daily_allocations row,
	 * any slot_character_rules row, any member_characters row,
	 * and any proposals row - with the proposals check
	 * excluding the proposal being deleted. Otherwise the
	 * character is left completely untouched (not archived)
	 * and only the proposal is deleted. Revoke keeps using
	 * remove_catalogue_character() and is unchanged.
	 *
	 * @param int $char_id     Catalogue character ID.
	 * @param int $proposal_id Proposal being deleted.
	 * @return string 'deleted', 'kept', 'error' or 'none'.
	 */
	private function delete_catalogue_character_with_proposal($char_id,$proposal_id){
		global $wpdb;$t=CEAM_Database::get_table_names();$char_id=absint($char_id);if(!$char_id)return 'none';
		$exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE id=%d",$char_id));if(!$exists)return 'none';
		$refs=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['allocations']} WHERE character_id=%d LIMIT 1",$char_id));
		if(!$refs)$refs=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['daily_allocations']} WHERE character_id=%d AND status='active' LIMIT 1",$char_id));
		if(!$refs)$refs=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['slot_character_rules']} WHERE character_id=%d LIMIT 1",$char_id));
		if(!$refs)$refs=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['member_characters']} WHERE character_id=%d LIMIT 1",$char_id));
		if(!$refs)$refs=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['proposals']} WHERE approved_character_id=%d AND id<>%d LIMIT 1",$char_id,absint($proposal_id)));
		if($refs)return 'kept';
		$r=$wpdb->delete($t['characters'],array('id'=>$char_id),array('%d'));
		if(false===$r)return 'error';
		return 'deleted';
	}
	public function revoke(){
		if(!current_user_can('manage_options'))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __('Permission denied.','cosplay-event-attendees-manager') ) ));
		$id=isset($_REQUEST['proposal_id'])?absint($_REQUEST['proposal_id']):0;CEAM_Faults::check_admin_referer('ceam_revoke_proposal_'.$id,'ceam_proposal_admin_nonce');
		global $wpdb;$t=CEAM_Database::get_table_names();$p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['proposals']} WHERE id=%d AND status IN ('approved','rejected')",$id));if(!$p)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-017', __('Only an approved or rejected proposal can be revoked.','cosplay-event-attendees-manager') ) ));
		$archived=false;
		if($p->approved_character_id){$res=$this->remove_catalogue_character($p->approved_character_id);if('error'===$res){wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_error=revoke'));exit;}if('archived'===$res)$archived=true;}
		$wpdb->update($t['proposals'],array('status'=>'pending','approved_character_id'=>0,'updated_at'=>current_time('mysql')),array('id'=>$id),array('%s','%d','%s'),array('%d'));
		$hidden=array_values(array_diff($this->hidden_ids(),array($id)));update_option('ceam_proposals_hidden',$hidden);
		wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_revoked=1'.($archived?'&ceam_character_archived=1':'')));exit;
	}
	public function delete_proposal(){
		if(!current_user_can('manage_options'))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __('Permission denied.','cosplay-event-attendees-manager') ) ));
		$id=isset($_REQUEST['proposal_id'])?absint($_REQUEST['proposal_id']):0;CEAM_Faults::check_admin_referer('ceam_delete_proposal_'.$id,'ceam_proposal_admin_nonce');
		global $wpdb;$t=CEAM_Database::get_table_names();$p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['proposals']} WHERE id=%d",$id));if(!$p)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-016', __('Proposal not found.','cosplay-event-attendees-manager') ) ));
		// 0.24.0 fix round (Fix E): the Delete path uses the
		// stricter helper - the linked character is deleted
		// with the proposal only when nothing else refers to
		// it; otherwise it is kept, untouched, and the notice
		// says so. (Revoke above still archives via
		// remove_catalogue_character().)
		$kept=false;
		if($p->approved_character_id){$res=$this->delete_catalogue_character_with_proposal($p->approved_character_id,$id);if('error'===$res){wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_error=delete'));exit;}if('kept'===$res)$kept=true;}
		$wpdb->delete($t['proposals'],array('id'=>$id),array('%d'));
		$hidden=array_values(array_diff($this->hidden_ids(),array($id)));update_option('ceam_proposals_hidden',$hidden);
		wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_deleted=1'.($kept?'&ceam_character_kept=1':'')));exit;
	}
	public function bulk(){
		if(!current_user_can('manage_options'))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __('Permission denied.','cosplay-event-attendees-manager') ) ));
		CEAM_Faults::check_admin_referer('ceam_bulk_proposals','ceam_bulk_nonce');
		$action=isset($_POST['ceam_bulk_action'])?sanitize_key(wp_unslash($_POST['ceam_bulk_action'])):'';if(!in_array($action,array('hide','revoke','delete'),true)){wp_safe_redirect(admin_url('admin.php?page=ceam-proposals'));exit;}
		$ids=isset($_POST['proposal_ids'])?array_map('absint',(array)wp_unslash($_POST['proposal_ids'])):array();
		global $wpdb;$t=CEAM_Database::get_table_names();$hidden=0;$revoked=0;$deleted=0;$skipped=0;$errors=0;$archived=false;$kept=false;
		foreach($ids as $id){if(!$id){$skipped++;continue;}$p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['proposals']} WHERE id=%d",$id));if(!$p){$skipped++;continue;}
			// Bulk Hide works for any status: hiding only removes a proposal
			// from the visible list (it stays in the database and can be
			// shown again), so pending proposals were previously skipped
			// silently and Hide appeared to do nothing on them.
			if('hide'===$action){$this->hide_ids(array($id));$hidden++;}
			elseif('revoke'===$action){if(!in_array($p->status,array('approved','rejected'),true)){$skipped++;continue;}if($p->approved_character_id){$res=$this->remove_catalogue_character($p->approved_character_id);if('error'===$res){$errors++;continue;}if('archived'===$res)$archived=true;}$wpdb->update($t['proposals'],array('status'=>'pending','approved_character_id'=>0,'updated_at'=>current_time('mysql')),array('id'=>$id),array('%s','%d','%s'),array('%d'));$h=array_values(array_diff($this->hidden_ids(),array($id)));update_option('ceam_proposals_hidden',$h);$revoked++;}
			else{if($p->approved_character_id){$res=$this->delete_catalogue_character_with_proposal($p->approved_character_id,$id);if('error'===$res){$errors++;continue;}if('kept'===$res)$kept=true;}$wpdb->delete($t['proposals'],array('id'=>$id),array('%d'));$h=array_values(array_diff($this->hidden_ids(),array($id)));update_option('ceam_proposals_hidden',$h);$deleted++;}
		}
		wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_bulk=1&hidden='.absint($hidden).'&revoked='.absint($revoked).'&deleted='.absint($deleted).'&skipped='.absint($skipped).($archived?'&ceam_character_archived=1':'').($kept?'&ceam_character_kept=1':'').($errors?'&ceam_bulk_errors='.absint($errors):'')));exit;
	}
	public function hide(){
		if(!current_user_can('manage_options'))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __('Permission denied.','cosplay-event-attendees-manager') ) ));
		$id=isset($_REQUEST['proposal_id'])?absint($_REQUEST['proposal_id']):0;CEAM_Faults::check_admin_referer('ceam_hide_proposal_'.$id,'ceam_proposal_admin_nonce');
		global $wpdb;$t=CEAM_Database::get_table_names();$p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['proposals']} WHERE id=%d AND status IN ('approved','rejected')",$id));if(!$p)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-018', __('Only actioned proposals can be hidden.','cosplay-event-attendees-manager') ) ));
		if(!empty($_REQUEST['ceam_unhide'])){$hidden=array_values(array_diff($this->hidden_ids(),array($id)));update_option('ceam_proposals_hidden',$hidden);}
		else{$this->hide_ids(array($id));}
		wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_filter=hidden&ceam_hidden=1'));exit;
	}
	public function clear_actioned(){
		if(!current_user_can('manage_options'))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __('Permission denied.','cosplay-event-attendees-manager') ) ));
		CEAM_Faults::check_admin_referer('ceam_clear_actioned_proposals','ceam_clear_actioned_nonce');
		global $wpdb;$t=CEAM_Database::get_table_names();$ids=$wpdb->get_col("SELECT id FROM {$t['proposals']} WHERE status IN ('approved','rejected')");
		$this->hide_ids($ids);wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&ceam_cleared=1'));exit;
	}
	/**
	 * Hidden proposal IDs with exactly the navigation badge
	 * sanitisation (0.85.0), so the Needs doing count, its
	 * items and its reject guard can never disagree about a
	 * malformed option.
	 *
	 * @return int[]
	 */
	public static function needs_doing_hidden_ids() {
		$hidden = get_option( 'ceam_proposals_hidden', array() );
		return is_array( $hidden ) ? array_values( array_unique( array_filter( array_map( 'absint', $hidden ) ) ) ) : array();
	}

	/**
	 * The proposals screen thumbnail and validated reference
	 * links for the Needs doing queue (0.85.0). The existing
	 * helper itself, so a stored non-URL stays rejected.
	 *
	 * @param object $p Proposal row.
	 * @return string Escaped HTML, or ''.
	 */
	public static function proposal_attachments_html( $p ) {
		$proposals = new self();
		return $proposals->attachments_html( $p );
	}

	/**
	 * The proposals screen Reserved flag for the Needs doing
	 * queue (0.85.0).
	 *
	 * @param array $matches Rows from find_catalogue_matches().
	 * @return string Escaped HTML, or ''.
	 */
	public static function proposal_reserved_flag_html( $matches ) {
		return self::reserved_flag_for_matches( $matches );
	}

	/**
	 * Narrow quick reject for a pending proposal (0.85.0).
	 *
	 * Reject only. Approve and Merge stay on the full
	 * moderation card, where the corrected name, match,
	 * Reserved flag, catalogue image and allocation rule are
	 * actual choices rather than code defaults. This method
	 * never calls moderate(): name and franchise are not in
	 * the update at all, absent notes leave the stored notes
	 * column untouched, and notes present but blank clear it
	 * deliberately. A hidden proposal is refused, and the
	 * conditional update repeats pending and not hidden and
	 * must change exactly one row. The proposer is then
	 * usually emailed the effective notes, as on the full
	 * card.
	 *
	 * The caller is responsible for capability, database
	 * readiness, nonce and any queue toggle. This method is
	 * deliberately not hooked to a request by itself.
	 *
	 * @param int    $id            Proposal ID.
	 * @param bool   $notes_present Whether notes were posted.
	 * @param string $notes         Posted notes, where present.
	 * @return array ok, reason (done, stale or error) and mail
	 *               (null where mail is off or not attempted,
	 *               true handed to the mail system, false
	 *               failed).
	 */
	public static function quick_reject_pending_proposal( $id, $notes_present, $notes = '' ) {
		global $wpdb;
		$t      = CEAM_Database::get_table_names();
		$id     = absint( $id );
		$result = function( $ok, $reason, $mail = null ) {
			return array( 'ok' => (bool) $ok, 'reason' => $reason, 'mail' => $mail );
		};
		$hidden = self::needs_doing_hidden_ids();
		if ( ! $id || in_array( $id, $hidden, true ) ) {
			return $result( false, 'stale' );
		}
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT id, proposed_by, character_name, admin_notes, status FROM {$t['proposals']} WHERE id = %d", $id ) );
		if ( ! $p || 'pending' !== $p->status ) {
			return $result( false, 'stale' );
		}
		$set  = array( "status = 'rejected'", 'approved_character_id = 0', 'updated_at = %s' );
		$args = array( current_time( 'mysql' ) );
		if ( $notes_present ) {
			$set[]  = 'admin_notes = %s';
			$args[] = wp_strip_all_tags( sanitize_textarea_field( (string) $notes ) );
		}
		$sql    = "UPDATE {$t['proposals']} SET " . implode( ', ', $set ) . " WHERE id = %d AND status = 'pending'";
		$args[] = $id;
		if ( $hidden ) {
			$sql  .= ' AND id NOT IN (' . implode( ',', array_fill( 0, count( $hidden ), '%d' ) ) . ')';
			$args  = array_merge( $args, $hidden );
		}
		$updated = $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed columns above, every value is prepared.
		if ( false === $updated ) {
			return $result( false, 'error' );
		}
		if ( 1 !== (int) $updated ) {
			return $result( false, 'stale' );
		}
		$saved = $wpdb->get_row( $wpdb->prepare( "SELECT proposed_by, character_name, admin_notes FROM {$t['proposals']} WHERE id = %d", $id ) );
		$saved = $saved ? $saved : $p;
		$mail  = CEAM_Mail::notify_proposal_outcome( (int) $saved->proposed_by, (string) $saved->character_name, 'rejected', (string) $saved->admin_notes );
		return $result( true, 'done', $mail );
	}
	public function moderate(){
		if(!current_user_can('manage_options'))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __('Permission denied.','cosplay-event-attendees-manager') ) ));$id=isset($_POST['proposal_id'])?absint($_POST['proposal_id']):0;CEAM_Faults::check_admin_referer('ceam_moderate_proposal_'.$id,'ceam_proposal_admin_nonce');global $wpdb;$t=CEAM_Database::get_table_names();$p=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['proposals']} WHERE id=%d AND status='pending'",$id));if(!$p)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-016', __('Pending proposal not found.','cosplay-event-attendees-manager') ) ));
		$decision=isset($_POST['decision'])?sanitize_key(wp_unslash($_POST['decision'])):'reject';$name=isset($_POST['character_name'])?wp_strip_all_tags(sanitize_text_field(wp_unslash($_POST['character_name']))):$p->character_name;$fr=isset($_POST['franchise'])?wp_strip_all_tags(sanitize_text_field(wp_unslash($_POST['franchise']))):$p->franchise;$notes=isset($_POST['admin_notes'])?wp_strip_all_tags(sanitize_textarea_field(wp_unslash($_POST['admin_notes']))):'';
		if(!in_array($decision,array('approve','merge','reject'),true))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-019', 'Invalid decision' ) ));$approved=0;$status='rejected';$now=current_time('mysql');$used_existing=false;
		if($decision==='approve'){if(!$name)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-020', __('Character name is required.','cosplay-event-attendees-manager') ) ));
			// 0.24.0 (R7 fix): if the (possibly corrected) name
			// looks like a character already in the catalogue,
			// the admin's in-page choice decides - use the
			// existing character, or create a new one anyway.
			// No explicit choice (the form always offers one
			// when matches exist) falls back to the existing
			// character, the choice that cannot duplicate.
			$matches=self::find_catalogue_matches($name,$fr);
			$use_existing=0;
			if($matches){
				$match_choice=isset($_POST['match_choice'])?sanitize_text_field(wp_unslash($_POST['match_choice'])):'';
				if(0===strpos($match_choice,'existing:')){$wanted_id=absint(substr($match_choice,9));foreach($matches as $match_row){if((int)$match_row->id===$wanted_id)$use_existing=$wanted_id;}}
				if(!$use_existing&&'new'!==$match_choice)$use_existing=(int)$matches[0]->id;
			}
			if($use_existing){$approved=$use_existing;$status='approved';$used_existing=true;}
			else{
				$duplicate=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE LOWER(TRIM(character_name))=LOWER(TRIM(%s)) AND status='active' AND (%s='' OR LOWER(TRIM(franchise))=LOWER(TRIM(%s))) LIMIT 1",$name,$fr,$fr));if($duplicate)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-021', __('A matching active catalogue entry already exists. Use the existing character instead.','cosplay-event-attendees-manager') ) ));
				// 0.24.0 (Stage 7, Q9): the new character is
				// created with the image and allocation rule set
				// on the moderation card, not with no image and a
				// Single default the admin then had to fix on the
				// Characters screen. 0.74.0: the catalogue
				// master is the administrator's deliberate
				// choice only. A selected image wins; with
				// none selected, the submitted image is read
				// from the stored proposal, never from the
				// form, and used only where Use submitted
				// image as catalogue image was ticked. Unticked
				// means no catalogue image. This whole branch
				// creates a new character: merge and use
				// existing write no character row at all, so
				// an existing master can never be replaced
				// from a proposal, and the proposer's claim
				// below carries no personal image either.
				$new_image_id=isset($_POST['image_attachment_id'])?absint($_POST['image_attachment_id']):0;
				if(!$new_image_id&&!empty($_POST['use_submitted_image']))$new_image_id=!empty($p->image_attachment_id)?(int)$p->image_attachment_id:0;
				if($new_image_id&&('attachment'!==get_post_type($new_image_id)||!wp_attachment_is_image($new_image_id)))$new_image_id=0;
				$new_alloc_type=isset($_POST['allocation_type'])?sanitize_key(wp_unslash($_POST['allocation_type'])):'single';if(!in_array($new_alloc_type,array('single','multiple','capped'),true))$new_alloc_type='single';
				$new_alloc_limit=isset($_POST['allocation_limit'])?absint($_POST['allocation_limit']):1;
				$ok=$wpdb->insert($t['characters'],array('character_name'=>$name,'franchise'=>$fr,'description'=>$p->description,'image_attachment_id'=>$new_image_id,'allocation_type'=>$new_alloc_type,'allocation_limit'=>('multiple'===$new_alloc_type?0:('single'===$new_alloc_type?1:max(1,$new_alloc_limit))),'is_wanted'=>0,'status'=>'active','admin_notes'=>$notes,'created_at'=>$now,'updated_at'=>$now),array('%s','%s','%s','%d','%s','%d','%d','%s','%s','%s','%s'));if(false===$ok)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-023', __('Could not create the catalogue character.','cosplay-event-attendees-manager') ) ));$approved=(int)$wpdb->insert_id;$status='approved';
			}
		}elseif($decision==='merge'){$approved=isset($_POST['merge_character_id'])?absint($_POST['merge_character_id']):0;$exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['characters']} WHERE id=%d",$approved));if(!$exists)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-022', __('Select a valid existing character to merge with.','cosplay-event-attendees-manager') ) ));$status='approved';}
		$updated=$wpdb->update($t['proposals'],array('character_name'=>$name,'franchise'=>$fr,'status'=>$status,'approved_character_id'=>$approved,'admin_notes'=>$notes,'updated_at'=>$now),array('id'=>$id));if(false===$updated)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-CHAR-024', __('Moderation update failed.','cosplay-event-attendees-manager') ) ));
		// 0.21.0 (regardless-fix): an approved proposal also links
		// the proposer to the new (or merged) catalogue character
		// in member_characters - they proposed it because they can
		// portray it. This is the proposer's own claim, not admin
		// verification, so it does not depend on Q5. A rejected
		// proposal links nobody. The link is skipped if the proposer
		// already claims the character. 0.28.0: the link is also
		// skipped when the character is Reserved for a different
		// member - the approval stands (the admin saw the Reserved
		// flag and decided), but a reservation is never overridden
		// by an automatic claim.
		if('approved'===$status&&$approved>0&&(int)$p->proposed_by>0&&get_userdata((int)$p->proposed_by)&&!CEAM_Character_Admin::reserved_blocked_for_id($approved,(int)$p->proposed_by)){$already=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t['member_characters']} WHERE user_id=%d AND character_id=%d",$p->proposed_by,$approved));if(!$already){$wpdb->insert($t['member_characters'],array('user_id'=>(int)$p->proposed_by,'character_id'=>$approved,'created_at'=>$now),array('%d','%d','%s'));}}
		// 0.23.0 (Stage 6, Q5): tell the proposer the outcome,
		// with the moderation notes - after the decision has
		// saved. Kept inside moderate() itself, so it survives
		// any later rework of the moderation flow around it.
		// For a merge, the email names the character the proposal
		// was merged into, not the proposed name.
		$outcome_text='reject'===$decision?'rejected':(('merge'===$decision||$used_existing)?'approved and merged into an existing catalogue character':'approved');
		$email_character_name=$name;
		if(('merge'===$decision||$used_existing)&&$approved){$merged_character=$wpdb->get_row($wpdb->prepare("SELECT character_name FROM {$t['characters']} WHERE id=%d",$approved));if($merged_character)$email_character_name=$merged_character->character_name;}
		CEAM_Mail::notify_proposal_outcome((int)$p->proposed_by,$email_character_name,$outcome_text,$notes);
		wp_safe_redirect(admin_url('admin.php?page=ceam-proposals&updated=1'));exit;
	}
}
