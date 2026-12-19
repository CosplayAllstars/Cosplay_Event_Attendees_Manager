<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class CEAM_Registration_Views {
	public function init() {
		add_shortcode( 'ceam_my_registrations', array( $this, 'mine' ) );
		add_shortcode( 'ceam_event_characters', array( $this, 'characters' ) );
		add_action( 'init', array( $this, 'handle_withdrawal' ) );
	}

	/**
	 * Friendly label for a registration status (0.20.0, Stage 3).
	 *
	 * Members and admins see "Pending approval", never the raw
	 * `pending_approval` string. Shared by the member views, the
	 * confirmation summary and the admin list.
	 *
	 * @param string $status Raw status value.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'confirmed'        => __( 'Confirmed', 'cosplay-event-attendees-manager' ),
			'pending_approval' => __( 'Pending approval', 'cosplay-event-attendees-manager' ),
			'withdrawn'        => __( 'Withdrawn', 'cosplay-event-attendees-manager' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucwords( str_replace( '_', ' ', (string) $status ) );
	}

	/**
	 * Whether a member may still withdraw from an event (0.20.0).
	 *
	 * Withdrawal locks at the start of the event's first day - the
	 * event starts at 00:00 on its start date. An event with no
	 * start date has nothing to lock against. Administrators are
	 * not bound by this; they can withdraw at any time.
	 *
	 * @param string $start_date Event start date (Y-m-d) or ''.
	 * @return bool
	 */
	public static function withdrawal_open( $start_date ) {
		if ( empty( $start_date ) ) {
			return true;
		}
		return current_time( 'Y-m-d' ) < $start_date;
	}
	private function assets() { wp_enqueue_style( 'ceam-public' ); wp_enqueue_script( 'ceam-public' ); }
	public function mine() {
		$this->assets();
		if ( ! is_user_logged_in() ) return CEAM_Login_Box::render( __( 'Please log in to view your registrations.', 'cosplay-event-attendees-manager' ) );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) return '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Registration data is unavailable.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
		global $wpdb; $t=CEAM_Database::get_table_names(); $uid=get_current_user_id();
		$rows=$wpdb->get_results($wpdb->prepare("SELECT r.id rid,r.status,r.attendee_role,e.id eid,e.title,e.start_date,e.registration_open,e.registration_close,e.character_lock FROM {$t['registrations']} r JOIN {$t['events']} e ON e.id=r.event_id WHERE r.user_id=%d ORDER BY e.start_date,e.title",$uid));
		$this->assets();
		$withdraw_result = get_transient( 'ceam_withdraw_result_' . get_current_user_id() );
		if ( $withdraw_result ) delete_transient( 'ceam_withdraw_result_' . get_current_user_id() );
		$filter=isset($_GET['ceam_reg_event'])?absint($_GET['ceam_reg_event']):0;$sort=isset($_GET['ceam_reg_sort'])?sanitize_key(wp_unslash($_GET['ceam_reg_sort'])):'date';if(!in_array($sort,array('date','title','status'),true))$sort='date';
		if($sort==='title')usort($rows,function($a,$b){return strcasecmp($a->title,$b->title);});if($sort==='status')usort($rows,function($a,$b){return strcasecmp($a->status,$b->status);});
		$out='<div class="ceam-my-registrations">';
		// 0.39.0: the "Need help?" line at the top of the
		// list; renders nothing while the Member Help page
		// URL setting is empty.
		$out .= CEAM_Help::render_help_link();
		if ( 'success' === $withdraw_result ) $out .= '<div class="ceam-notice ceam-notice--success" role="status"><p>' . esc_html__( 'You have withdrawn from this event.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		if ( 'nonce' === $withdraw_result ) $out .= '<div class="ceam-notice ceam-notice--error" role="alert"><p>' . esc_html( CEAM_Faults::nonce_message() ) . '</p></div>';
		if ( 'error' === $withdraw_result ) $out .= '<div class="ceam-notice ceam-notice--error" role="alert"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-REG-026', __( 'Your withdrawal could not be completed. Please try again or contact an administrator.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		if ( 'too_late' === $withdraw_result ) $out .= '<div class="ceam-notice ceam-notice--error" role="alert"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-REG-025', __( 'This event has started, so you can no longer withdraw online. Please contact an administrator if you need to withdraw.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		$out .= '<form method="get" class="ceam-view-filters"><label>'.esc_html__('Event','cosplay-event-attendees-manager').' <select name="ceam_reg_event"><option value="0">'.esc_html__('All events','cosplay-event-attendees-manager').'</option>';
		foreach($rows as $r)$out.='<option value="'.absint($r->eid).'" '.selected($filter,$r->eid,false).'>'.esc_html($r->title).'</option>';
		$out.='</select></label><label>'.esc_html__('Sort','cosplay-event-attendees-manager').' <select name="ceam_reg_sort"><option value="date" '.selected($sort,'date',false).'>'.esc_html__('Date','cosplay-event-attendees-manager').'</option><option value="title" '.selected($sort,'title',false).'>'.esc_html__('Event name','cosplay-event-attendees-manager').'</option><option value="status" '.selected($sort,'status',false).'>'.esc_html__('Status','cosplay-event-attendees-manager').'</option></select></label><button type="submit" class="ceam-button ceam-button--primary">'.esc_html__('Apply','cosplay-event-attendees-manager').'</button></form>';
		$n=0;foreach($rows as $r){if($filter&&$filter!==(int)$r->eid)continue;$n++;
		// 0.20.0 fix: a withdrawn registration keeps its slot
		// rows as history, marked 'withdrawn' rather than
		// 'attending'. Reading only 'attending' rows made a
		// withdrawn card list no days at all - the attendance
		// looked wiped even though the rows were still there.
		$slot_status = 'withdrawn' === $r->status ? 'withdrawn' : 'attending';
		$slots=$wpdb->get_results($wpdb->prepare("SELECT s.slot_date,s.slot_name,s.activity,s.start_time,s.end_time,rs.costume_image_id,c.character_name,c.franchise FROM {$t['registration_slots']} rs JOIN {$t['slots']} s ON s.id=rs.slot_id LEFT JOIN {$t['daily_allocations']} da ON da.registration_id=rs.registration_id AND da.allocation_date=s.slot_date LEFT JOIN {$t['characters']} c ON c.id=da.character_id WHERE rs.registration_id=%d AND rs.status=%s ORDER BY s.slot_date,s.sort_order,s.id",$r->rid,$slot_status));
		$out.='<article class="ceam-view-card"><h3 class="ceam-title">'.esc_html($r->title).'</h3><p class="ceam-registration-status-line"><strong>'.esc_html__('Status:','cosplay-event-attendees-manager').'</strong> <span class="ceam-status ceam-status--'.esc_attr($r->status).'">'.esc_html(self::status_label($r->status)).'</span></p>';
		// 0.20.0: the character is shown once per day, with the
		// day's activities under it, instead of repeated on every
		// activity line. The allocation join above has no status
		// filter, so a pending registration shows the character it
		// asked for (its allocation is inactive until approved).
		$days=array();foreach($slots as $s){if(!isset($days[$s->slot_date]))$days[$s->slot_date]=array('character'=>'','activities'=>array());$lab=$s->slot_name;if($s->activity)$lab.=' ('.$s->activity.')';if($s->start_time)$lab.=' '.substr($s->start_time,0,5).($s->end_time?' to '.substr($s->end_time,0,5):'');$days[$s->slot_date]['activities'][]=array('label'=>$lab,'costume_image_id'=>(int)$s->costume_image_id);if(''===$days[$s->slot_date]['character']&&$s->character_name)$days[$s->slot_date]['character']=$s->character_name.($s->franchise?' ('.$s->franchise.')':'');}
		$out.='<ul class="ceam-registration-days">';
		// 0.41.0: a staff registration lists no characters -
		// each day reads "Attending as staff" where the
		// character would otherwise be named.
		$is_staff_registration = isset( $r->attendee_role ) && 'staff' === $r->attendee_role;
		foreach($days as $date=>$day){$ch=$day['character']?$day['character']:__('Character not selected','cosplay-event-attendees-manager');$character_line=$is_staff_registration?esc_html__('Attending as staff','cosplay-event-attendees-manager'):esc_html__('Character:','cosplay-event-attendees-manager').' '.esc_html($ch);$out.='<li><strong>'.esc_html(date_i18n(get_option('date_format'),strtotime($date.' 12:00:00'))).':</strong> <span class="ceam-slot-character">'.$character_line.'</span><ul>';foreach($day['activities'] as $activity){$out.='<li>'.esc_html($activity['label']);if($activity['costume_image_id'])$out.='<br>'.wp_get_attachment_image($activity['costume_image_id'],'thumbnail',false,array('class'=>'ceam-costume-thumb','alt'=>''));$out.='</li>';}$out.='</ul></li>';}
		$out.='</ul>';
		// 0.74.0: the character lock in plain words on the
		// member's own card, before and after. A withdrawn
		// card is history and gets no line. Withdrawal is
		// never blocked by the lock, so a locked character
		// registration is told the whole position before
		// the button below: withdrawing is still possible,
		// coming back as a character online is not.
		$character_lock = CEAM_Public::character_lock_time( $r );
		if ( '' !== $character_lock && in_array( $r->status, array( 'confirmed', 'pending_approval' ), true ) ) {
			$lock_label = CEAM_Public::character_lock_label( $character_lock );
			if ( ! CEAM_Public::character_choices_locked( $r ) ) {
				$lock_notice = sprintf(
					/* translators: %s: date and time character choices lock. */
					__( 'Character choices lock at %s. Please make sure your character and activities are right before then.', 'cosplay-event-attendees-manager' ),
					$lock_label
				);
			} elseif ( $is_staff_registration ) {
				$lock_notice = sprintf(
					/* translators: %s: date and time character choices locked. */
					__( 'Character choices locked at %s. You are attending as staff; contact an administrator if that must change to a character.', 'cosplay-event-attendees-manager' ),
					$lock_label
				);
			} else {
				$lock_notice = sprintf(
					/* translators: %s: date and time character choices locked. */
					__( 'Character choices locked at %s, so your role, activities and character cannot be changed online. You can still withdraw if you cannot attend, but you cannot then re-register as a character online. Contact an administrator if your character must change.', 'cosplay-event-attendees-manager' ),
					$lock_label
				);
			}
			$out .= '<div class="ceam-notice ceam-notice--info ceam-character-lock-notice"><p>' . esc_html( $lock_notice ) . '</p></div>';
		}
		// 0.44.0: the event's files, under the same access
		// rule as everywhere (the shared helper renders
		// nothing when this member may open none of them -
		// a withdrawn registration, for instance, no longer
		// counts as registered, so only the event's
		// all-members files would show).
		$out .= CEAM_Event_Files::render_event_files_for_member( (int) $r->eid, $uid );
		$out .= CEAM_Character_Cards::render_member_cards( (int) $r->eid, $uid );
		// 0.20.0: an Amend link on cards the member can still
		// change (confirmed or pending, while the registration
		// window is open), jumping to that event's form. Withdrawn
		// cards get no link - re-registering is by re-submitting
		// the form, and nothing points at it (Q4).
		$amendable = in_array( $r->status, array( 'confirmed', 'pending_approval' ), true );
		if ( $amendable ) {
			$now_dt = current_time( 'mysql' );
			$window_open = ( empty( $r->registration_open ) || $r->registration_open <= $now_dt ) && ( empty( $r->registration_close ) || $r->registration_close >= $now_dt );
			$registration_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_event_registration' );
			if ( $window_open && $registration_url ) {
				$out .= '<p class="ceam-registration-amend"><a href="' . esc_url( $registration_url . '#ceam-event-' . absint( $r->eid ) ) . '">' . esc_html__( 'Amend registration', 'cosplay-event-attendees-manager' ) . '</a></p>';
			}
			if ( self::withdrawal_open( $r->start_date ) ) {
				$out .= '<form method="post" class="ceam-withdraw-form">';
				$out .= wp_nonce_field( 'ceam_withdraw_' . absint( $r->rid ), 'ceam_withdraw_nonce', true, false );
				$out .= '<input type="hidden" name="ceam_withdraw_registration" value="' . absint( $r->rid ) . '">';
				// 0.20.0 fix: no inline window.confirm() - in
				// automated browsers confirm() is auto-dismissed
				// (returns false), which cancelled the submit and
				// made the button look dead. ceam-public.js turns
				// the first click into an in-page confirmation
				// (the button re-labels to "Confirm withdrawal?")
				// and lets the second click submit the form. If
				// the script does not load, the button simply
				// submits as before.
				$out .= '<button type="submit" class="ceam-withdraw-button ceam-button ceam-button--danger-outline" data-ceam-confirm-label="' . esc_attr__( 'Confirm withdrawal?', 'cosplay-event-attendees-manager' ) . '">' . esc_html__( 'Withdraw from event', 'cosplay-event-attendees-manager' ) . '</button>';
				$out .= '</form>';
			} else {
				$out .= '<p class="ceam-withdraw-closed">' . esc_html( __( 'This event has started, so you can no longer withdraw online. Please contact an administrator if you need to withdraw.', 'cosplay-event-attendees-manager' ) ) . '</p>';
			}
		}
		$out .= '</article>';}
		if(!$n)$out.='<p>'.esc_html__('No registrations found.','cosplay-event-attendees-manager').'</p>';
		// 0.27.0 fix round: the member history section moved
		// from here to My Profile (Simon's call, 2026-12-08) -
		// see CEAM_Member_Portal::render_profile().
		return $out.'</div>';
	}
	/**
	 * Process a member withdrawal without deleting registration history.
	 *
	 * @return void
	 */
	public function handle_withdrawal() {
		if ( empty( $_POST['ceam_withdraw_registration'] ) || ! is_user_logged_in() ) {
			return;
		}
		$registration_id = absint( $_POST['ceam_withdraw_registration'] );
		if ( ! $registration_id || ! isset( $_POST['ceam_withdraw_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_withdraw_nonce'] ) ), 'ceam_withdraw_' . $registration_id ) ) {
			// 0.53.0: a stale or missing nonce used to return
			// silently. Leave a 'nonce' result in the same
			// per-user transient the other withdrawal results
			// use, so My Event Registrations shows the
			// generic security message on this load. Nothing
			// was changed, and the message says nothing about
			// which check failed.
			set_transient( 'ceam_withdraw_result_' . get_current_user_id(), 'nonce', 60 );
			return;
		}
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		// 0.20.0: a member may withdraw a confirmed or a pending
		// registration (Q8), but only while the event has not
		// started (Q3). The event start date is read here so the
		// cut-off cannot be bypassed by posting directly.
		$registration = $wpdb->get_row( $wpdb->prepare(
			"SELECT r.id, r.event_id, e.start_date FROM {$t['registrations']} r JOIN {$t['events']} e ON e.id = r.event_id WHERE r.id = %d AND r.user_id = %d AND r.status IN ('confirmed','pending_approval')",
			$registration_id,
			get_current_user_id()
		) );
		if ( ! $registration ) {
			return;
		}
		if ( ! self::withdrawal_open( $registration->start_date ) ) {
			set_transient( 'ceam_withdraw_result_' . get_current_user_id(), 'too_late', 60 );
			wp_safe_redirect( self::my_registrations_url() );
			exit;
		}
		$wpdb->query( 'START TRANSACTION' );
		$now = current_time( 'mysql' );
		$a = $wpdb->update( $t['registrations'], array( 'status' => 'withdrawn', 'updated_at' => $now ), array( 'id' => $registration_id, 'user_id' => get_current_user_id() ), array( '%s', '%s' ), array( '%d', '%d' ) );
		$b = $wpdb->update( $t['registration_slots'], array( 'status' => 'withdrawn', 'updated_at' => $now ), array( 'registration_id' => $registration_id, 'status' => 'attending' ), array( '%s', '%s' ), array( '%d', '%s' ) );
		$c = $wpdb->update( $t['daily_allocations'], array( 'status' => 'inactive', 'updated_at' => $now ), array( 'registration_id' => $registration_id, 'status' => 'active' ), array( '%s', '%s' ), array( '%d', '%s' ) );
		if ( false === $a || false === $b || false === $c ) {
			$wpdb->query( 'ROLLBACK' );
			set_transient( 'ceam_withdraw_result_' . get_current_user_id(), 'error', 60 );
		} else {
			$wpdb->query( 'COMMIT' );
			set_transient( 'ceam_withdraw_result_' . get_current_user_id(), 'success', 60 );
			// 0.23.0 (Stage 6, Q3): tell the admin recipient the
			// member withdrew - after the commit, as with every
			// notification send.
			CEAM_Mail::notify_admin_registration( get_current_user_id(), (int) $registration->event_id, 'withdrawn' );
		}
		wp_safe_redirect( self::my_registrations_url() );
		exit;
	}

	/**
	 * Where a member lands after withdrawing (0.28.0).
	 *
	 * The withdrawal form lives on My Event Registrations, and
	 * the result notice is shown there - but the handler used
	 * to redirect to the referer, and when no referer was sent
	 * the member landed on the home page with no notice at all
	 * (observed in the 0.20.0 retest). The My Registrations
	 * page is now found by its shortcode, as the dashboard
	 * links find it; the referer and then the home page remain
	 * as fallbacks for a site without that page.
	 *
	 * @return string URL.
	 */
	private static function my_registrations_url() {
		$url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_my_registrations' );
		if ( $url ) {
			return $url;
		}
		return wp_get_referer() ? wp_get_referer() : home_url( '/' );
	}

	public function characters($atts){
		$this->assets();
		$atts=shortcode_atts(array('event_id'=>0),$atts,'ceam_event_characters');$eid=absint($atts['event_id']);if(!$eid&&isset($_GET['ceam_event_id']))$eid=absint($_GET['ceam_event_id']);
		if(!$eid)return '<p>'.esc_html( CEAM_Faults::tag( 'CEAM-GEN-009', __( 'Please specify an event ID in the shortcode.', 'cosplay-event-attendees-manager' ) ) ).'</p>';if(!is_user_logged_in())return CEAM_Login_Box::render(__( 'Please log in to view this list.', 'cosplay-event-attendees-manager' ));if(CEAM_DB_VERSION!==get_option('ceam_db_version'))return '<p>'.esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Event data is unavailable.', 'cosplay-event-attendees-manager' ) ) ).'</p>';
		global $wpdb;$t=CEAM_Database::get_table_names();$e=$wpdb->get_row($wpdb->prepare("SELECT title FROM {$t['events']} WHERE id=%d",$eid));if(!$e)return '<p>'.esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Event not found.', 'cosplay-event-attendees-manager' ) ) ).'</p>';
		$rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT s.id slot_id,s.slot_date,s.slot_name,s.activity,s.start_time,s.end_time,c.id character_id,c.character_name,c.franchise,c.allocation_type,c.allocation_limit,r.id registration_id,da.user_id FROM {$t['slots']} s JOIN {$t['registration_slots']} rs ON rs.slot_id=s.id AND rs.status='attending' JOIN {$t['registrations']} r ON r.id=rs.registration_id AND r.status='confirmed' JOIN {$t['daily_allocations']} da ON da.registration_id=r.id AND da.allocation_date=s.slot_date AND da.status='active' JOIN {$t['characters']} c ON c.id=da.character_id WHERE s.event_id=%d ORDER BY s.slot_date,s.sort_order,c.franchise,c.character_name",$eid));
		$q=isset($_GET['ceam_character_search'])?sanitize_text_field(wp_unslash($_GET['ceam_character_search'])):'';$date=isset($_GET['ceam_character_date'])?sanitize_text_field(wp_unslash($_GET['ceam_character_date'])):'';
		$groups=array();foreach($rows as $r){$key=$r->character_id.'|'.$r->slot_date;if(!isset($groups[$key]))$groups[$key]=array('name'=>$r->character_name,'franchise'=>$r->franchise,'date'=>$r->slot_date,'activities'=>array(),'people'=>array(),'remaining'=>null,'unlimited'=>true);$activity=$r->slot_name;if($r->activity)$activity.=' ('.$r->activity.')';if($r->start_time)$activity.=' '.substr($r->start_time,0,5).($r->end_time?' to '.substr($r->end_time,0,5):'');$groups[$key]['activities'][$r->slot_id]=$activity;$groups[$key]['people'][$r->registration_id]=true;
			$rule=$wpdb->get_row($wpdb->prepare("SELECT allocation_type,allocation_limit FROM {$t['slot_character_rules']} WHERE slot_id=%d AND character_id=%d AND status='active'",$r->slot_id,$r->character_id));
			$type=$rule&&$rule->allocation_type!=='inherit'?$rule->allocation_type:$r->allocation_type;$cap=$type==='single'?1:($type==='capped'?(int)($rule&&$rule->allocation_type==='capped'?$rule->allocation_limit:$r->allocation_limit):0);
			if($type!=='multiple')$groups[$key]['unlimited']=false;if($type==='multiple'){}else {$remaining=max(0,$cap-(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT da.registration_id) FROM {$t['daily_allocations']} da JOIN {$t['registration_slots']} rs ON rs.registration_id=da.registration_id WHERE da.event_id=%d AND da.character_id=%d AND da.allocation_date=%s AND da.status='active' AND rs.slot_id=%d AND rs.status='attending'",$eid,$r->character_id,$r->slot_date,$r->slot_id)));$groups[$key]['remaining']=$groups[$key]['remaining']===null?$remaining:min($groups[$key]['remaining'],$remaining);}
		}
		$out='<div class="ceam-event-characters"><h2 class="ceam-event-characters-title ceam-title">'.esc_html($e->title).'</h2><form method="get" class="ceam-view-filters ceam-live-filters"><label>'.esc_html__('Character','cosplay-event-attendees-manager').' <input type="search" data-ceam-filter="character" name="ceam_character_search" value="'.esc_attr($q).'"></label><label>'.esc_html__('Franchise','cosplay-event-attendees-manager').' <input type="search" data-ceam-filter="franchise" name="ceam_franchise_search" value="'.esc_attr(isset($_GET['ceam_franchise_search'])?sanitize_text_field(wp_unslash($_GET['ceam_franchise_search'])):'').'"></label><label>'.esc_html__('Date','cosplay-event-attendees-manager').' <input type="date" name="ceam_character_date" data-ceam-filter="date" value="'.esc_attr($date).'"></label><button type="submit" class="ceam-button ceam-button--primary">'.esc_html__('Filter','cosplay-event-attendees-manager').'</button></form><div class="ceam-table-wrap"><table class="ceam-character-table"><thead><tr><th><button type="button" class="ceam-sort" data-sort="character" aria-label="' . esc_attr__( 'Sort by Character', 'cosplay-event-attendees-manager' ) . '">'.esc_html__('Character','cosplay-event-attendees-manager').'</button></th><th><button type="button" class="ceam-sort" data-sort="franchise" aria-label="' . esc_attr__( 'Sort by Franchise', 'cosplay-event-attendees-manager' ) . '">'.esc_html__('Franchise','cosplay-event-attendees-manager').'</button></th><th><button type="button" class="ceam-sort" data-sort="date" aria-label="' . esc_attr__( 'Sort by Date', 'cosplay-event-attendees-manager' ) . '">'.esc_html__('Date','cosplay-event-attendees-manager').'</button></th><th>'.esc_html__('Activities','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Registered','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Places remaining','cosplay-event-attendees-manager').'</th></tr></thead><tbody>';
		$n=0;foreach($groups as $g){if($date&&$date!==$g['date'])continue;if($q&&stripos($g['name'],$q)===false)continue;$fq=isset($_GET['ceam_franchise_search'])?sanitize_text_field(wp_unslash($_GET['ceam_franchise_search'])):'';if($fq&&stripos($g['franchise'],$fq)===false)continue;$n++;$remaining=$g['unlimited']?__('Unlimited','cosplay-event-attendees-manager'):(null===$g['remaining']?__('Not limited','cosplay-event-attendees-manager'):number_format_i18n($g['remaining']));$out.='<tr data-date="'.esc_attr($g['date']).'"><td data-sort-value="'.esc_attr($g['name']).'"><strong>'.esc_html($g['name']).'</strong></td><td data-sort-value="'.esc_attr($g['franchise']).'">'.esc_html($g['franchise']).'</td><td data-sort-value="'.esc_attr($g['date']).'">'.esc_html(date_i18n(get_option('date_format'),strtotime($g['date'].' 12:00:00'))).'</td><td><ul>';foreach($g['activities'] as $activity)$out.='<li>'.esc_html($activity).'</li>';$out.='</ul></td><td>'.number_format_i18n(count($g['people'])).'</td><td>'.esc_html($remaining).'</td></tr>';}
		if(!$n)$out.='<tr><td colspan="6">'.esc_html__('No matching character registrations found.','cosplay-event-attendees-manager').'</td></tr>';$out.='</tbody></table></div></div>';return $out;
	}
}
