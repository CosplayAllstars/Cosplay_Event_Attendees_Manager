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
		add_action( 'admin_post_ceam_admin_approve_registration', array( $this, 'approve' ) );
		add_action( 'admin_post_ceam_admin_withdraw_registration', array( $this, 'withdraw' ) );
		add_action( 'admin_post_ceam_admin_delete_registration', array( $this, 'delete' ) );
	}
	public function menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Registrations', 'cosplay-event-attendees-manager' ), __( 'Registrations', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-registrations', array( $this, 'page' ) );
	}
	private function access() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to manage registrations.', 'cosplay-event-attendees-manager' ) ) ) ); }
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) { wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The CEAM database is not ready.', 'cosplay-event-attendees-manager' ) ) ) ); }
	}
	public function page() {
		$this->access(); global $wpdb; $t=CEAM_Database::get_table_names();
		$id=isset($_GET['registration_id'])?absint($_GET['registration_id']):0;
		$adding=isset($_GET['add'])&&'1'===$_GET['add'];
		echo '<div class="wrap"><h1>'.esc_html__('Member registrations','cosplay-event-attendees-manager').'</h1>';
		if ( isset( $_GET['ceam_approve'] ) && 'done' === $_GET['ceam_approve'] ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Registration approved. Its character allocations are now active.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['ceam_approve'] ) && 'failed' === $_GET['ceam_approve'] ) {
			$approve_reasons = array(
				'not_pending'  => CEAM_Faults::tag( 'CEAM-REG-031', __( 'That registration is not awaiting approval.', 'cosplay-event-attendees-manager' ) ),
				'no_slots'     => CEAM_Faults::tag( 'CEAM-REG-032', __( 'That registration has no attendance activities to approve. Open it and add some first.', 'cosplay-event-attendees-manager' ) ),
				'no_character' => CEAM_Faults::tag( 'CEAM-REG-033', __( 'That registration has no character selected for every date. Open it and choose characters before approving.', 'cosplay-event-attendees-manager' ) ),
				'capacity'     => CEAM_Faults::tag( 'CEAM-REG-034', __( 'That registration could not be approved because a character has reached its allocation limit for an activity. Open it and change the character or activities first.', 'cosplay-event-attendees-manager' ) ),
				'frozen'       => CEAM_Faults::tag( 'CEAM-REG-035', __( 'That registration belongs to an archived event, which is frozen. Un-archive the event before changing its registrations.', 'cosplay-event-attendees-manager' ) ),
			);
			$reason = isset( $_GET['ceam_approve_reason'] ) ? sanitize_key( wp_unslash( $_GET['ceam_approve_reason'] ) ) : '';
			echo '<div class="notice notice-error"><p>' . esc_html( isset( $approve_reasons[ $reason ] ) ? $approve_reasons[ $reason ] : CEAM_Faults::tag( 'CEAM-REG-036', __( 'That registration could not be approved.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		if ( isset( $_GET['ceam_deleted'] ) && 'done' === $_GET['ceam_deleted'] ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Registration deleted, together with its activity attendance, character allocations and question responses.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}
		if ( isset( $_GET['ceam_deleted'] ) && 'frozen' === $_GET['ceam_deleted'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-REG-035', __( 'That registration belongs to an archived event, which is frozen. Un-archive the event before deleting its registrations.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		if ( isset( $_GET['ceam_deleted'] ) && 'failed' === $_GET['ceam_deleted'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-REG-037', __( 'The registration could not be deleted. Nothing was changed - please check the error log and try again.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		if($adding){
			$events=$wpdb->get_results("SELECT id,title FROM {$t['events']} ORDER BY start_date DESC");
			$users=get_users(array('fields'=>array('ID','display_name','user_email'),'orderby'=>'display_name'));
			echo '<h2>'.esc_html__('Add a member registration','cosplay-event-attendees-manager').'</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_admin_save_registration"><input type="hidden" name="registration_id" value="0">';wp_nonce_field('ceam_admin_save_registration_0','ceam_admin_nonce');
			echo '<p><label>'.esc_html__('Member','cosplay-event-attendees-manager').' <select name="user_id" required><option value="">'.esc_html__('Select member','cosplay-event-attendees-manager').'</option>';
			foreach($users as $u)echo '<option value="'.absint($u->ID).'">'.esc_html($u->display_name.' ('.$u->user_email.')').'</option>';
			echo '</select></label></p><p><label>'.esc_html__('Event','cosplay-event-attendees-manager').' <select name="event_id" required><option value="">'.esc_html__('Select event','cosplay-event-attendees-manager').'</option>';
			foreach($events as $e)echo '<option value="'.absint($e->id).'">'.esc_html($e->title).'</option>';
			echo '</select></label></p>';
			// 0.79.0: the add form carries the same Attending
			// as control as the edit screen. The save handler
			// has understood a submitted staff role since
			// 0.74.0, but this form never offered it and the
			// character pairs box was browser required, so an
			// administrator could not add staff by hand. The
			// pairs box is no longer browser required for
			// either role: the server stays the authority and
			// still refuses a character registration without
			// an active character for every selected date
			// (CEAM-REG-044), while staff needs no character.
			echo '<p><label>'.esc_html__('Attending as','cosplay-event-attendees-manager').' <select name="attendee_role"><option value="character">'.esc_html__('As a character','cosplay-event-attendees-manager').'</option><option value="staff">'.esc_html__('Staff - spotter, photographer or event team','cosplay-event-attendees-manager').'</option></select></label></p><p>'.esc_html__('To add a registration, select the member, event and Attending as, then submit the selected activity IDs below. A character registration also needs date character IDs, one pair per attended date. Staff needs no character and holds no character allocation or costume photo. The new registration is created confirmed and no email is sent, so tell the member yourself.','cosplay-event-attendees-manager').'</p><p><label>'.esc_html__('Activity IDs (comma separated)','cosplay-event-attendees-manager').' <input name="slot_ids_text" class="regular-text" required></label></p><p><label>'.esc_html__('Date to character ID pairs (one per line, YYYY-MM-DD=ID, character registrations only)','cosplay-event-attendees-manager').' <textarea name="character_pairs" rows="4" class="large-text"></textarea></label></p><p><label>'.esc_html__('Admin notes','cosplay-event-attendees-manager').' <textarea name="admin_notes" rows="3" class="large-text"></textarea></label></p><p><button class="button button-primary">'.esc_html__('Create registration','cosplay-event-attendees-manager').'</button></p></form></div>';return;
		}
		if($id){ $r=$wpdb->get_row($wpdb->prepare("SELECT r.*,e.title,e.id event_id FROM {$t['registrations']} r JOIN {$t['events']} e ON e.id=r.event_id WHERE r.id=%d",$id));
			if(!$r){echo '<p>'.esc_html( CEAM_Faults::tag( 'CEAM-REG-038', __( 'Registration not found.', 'cosplay-event-attendees-manager' ) ) ).'</p></div>';return;}
			$user=get_userdata($r->user_id);$slots=$wpdb->get_results($wpdb->prepare("SELECT s.* FROM {$t['slots']} s WHERE s.event_id=%d ORDER BY s.slot_date,s.sort_order,s.id",$r->event_id));
			// 0.20.0 fix: a withdrawn registration keeps its slot
			// rows as history, marked 'withdrawn' rather than
			// 'attending'. Reading only 'attending' rows here made
			// a withdrawn registration look wiped on this screen
			// (nothing ticked, "Choose character"), so read the
			// rows that match the registration's own state.
			$history_status = 'withdrawn' === $r->status ? 'withdrawn' : 'attending';
			$selected=array_map('intval',(array)$wpdb->get_col($wpdb->prepare("SELECT slot_id FROM {$t['registration_slots']} WHERE registration_id=%d AND status=%s",$id,$history_status)));
			// 0.24.0 (Stage 7, Q5): the member's costume photo for
			// each activity, shown read-only beside the activity.
			// Only the member registration form changes it; the
			// admin save below never writes costume_image_id, so
			// saving here leaves the photos untouched.
			$costume_images=array();foreach((array)$wpdb->get_results($wpdb->prepare("SELECT slot_id,costume_image_id FROM {$t['registration_slots']} WHERE registration_id=%d AND status=%s AND costume_image_id>0",$id,$history_status)) as $costume_row)$costume_images[(int)$costume_row->slot_id]=(int)$costume_row->costume_image_id;
			// 0.20.0: read allocations of any status - a pending
			// registration records its requested character as an
			// inactive allocation. Only keep dates the member is
			// still attending, so a stale choice for a dropped date
			// does not show as selected.
			$attending_dates=array();foreach($slots as $s){if(in_array((int)$s->id,$selected,true))$attending_dates[$s->slot_date]=true;}
			$alloc=$wpdb->get_results($wpdb->prepare("SELECT allocation_date,character_id FROM {$t['daily_allocations']} WHERE registration_id=%d",$id));$chars=array();foreach($alloc as $a){if(isset($attending_dates[$a->allocation_date]))$chars[$a->allocation_date]=(int)$a->character_id;}
			$answers=$wpdb->get_results($wpdb->prepare("SELECT f.field_label,f.field_type,fr.response_value FROM {$t['field_responses']} fr INNER JOIN {$t['event_fields']} f ON f.id=fr.event_field_id WHERE fr.registration_id=%d ORDER BY f.sort_order,f.id",$id));
			echo '<h2>'.esc_html($r->title).' : ';
			// 0.21.0 (Q6): link the member to their record on the
			// Members screen. A registration whose user is gone
			// ("User N") has no record to link to.
			if ( $user ) { echo '<a href="'.esc_url(admin_url('admin.php?page=ceam-members&member_id='.absint($r->user_id))).'">'.esc_html($user->display_name).'</a>'; } else { echo esc_html('User '.$r->user_id); }
			echo '</h2>';
			if($answers){echo '<h3>'.esc_html__('Event question responses','cosplay-event-attendees-manager').'</h3><table class="widefat striped" style="max-width:900px"><tbody>';foreach($answers as $answer){$display=('checkbox'===$answer->field_type&&'1'===$answer->response_value)?__('Yes','cosplay-event-attendees-manager'):(('checkbox'===$answer->field_type&&'0'===$answer->response_value)?__('No','cosplay-event-attendees-manager'):$answer->response_value);echo '<tr><th>'.esc_html($answer->field_label).'</th><td>'.nl2br(esc_html($display)).'</td></tr>';}echo '</tbody></table>';}
			// 0.20.0: the member's notes for the organiser, shown
			// read-only. Only the member form writes member_notes;
			// the admin save below leaves the column untouched.
			$member_notes_row = ( '' !== trim( (string) $r->member_notes ) ) ? '<tr><th>' . esc_html__( 'Member’s notes for the organiser', 'cosplay-event-attendees-manager' ) . '</th><td>' . nl2br( esc_html( $r->member_notes ) ) . '</td></tr>' : '';
			// 0.41.0: the member's attendee role. 0.74.0:
			// it is an administrator control, not read only,
			// because the character lock promises an
			// administrator override and that must include
			// changing another member between staff and a
			// character. The character pickers below are
			// therefore shown for staff too and ignored
			// while the role stays staff.
			$current_role = isset( $r->attendee_role ) && 'staff' === $r->attendee_role ? 'staff' : 'character';
			$role_row = '<tr><th>' . esc_html__( 'Attending as', 'cosplay-event-attendees-manager' ) . '</th><td><select name="attendee_role"><option value="character" ' . selected( $current_role, 'character', false ) . '>' . esc_html__( 'As a character', 'cosplay-event-attendees-manager' ) . '</option><option value="staff" ' . selected( $current_role, 'staff', false ) . '>' . esc_html__( 'Staff - spotter, photographer or event team', 'cosplay-event-attendees-manager' ) . '</option></select><p class="description">' . esc_html__( 'Administrator override, including after a character choices lock. Staff holds no character allocations or costume photo links. A character needs a character for every selected date.', 'cosplay-event-attendees-manager' ) . '</p></td></tr>';
			echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ceam_admin_save_registration"><input type="hidden" name="registration_id" value="'.absint($id).'">';wp_nonce_field('ceam_admin_save_registration_'.$id,'ceam_admin_nonce');
			echo '<table class="form-table"><tr><th>'.esc_html__('Registration status','cosplay-event-attendees-manager').'</th><td><select name="status"><option value="confirmed" '.selected($r->status,'confirmed',false).'>Confirmed</option><option value="pending_approval" '.selected($r->status,'pending_approval',false).'>Pending approval</option><option value="withdrawn" '.selected($r->status,'withdrawn',false).'>Withdrawn</option></select></td></tr>' . $role_row . $member_notes_row . '<tr><th><label for="ceam-admin-notes">'.esc_html__('Admin notes','cosplay-event-attendees-manager').'</label></th><td><textarea id="ceam-admin-notes" name="admin_notes" rows="4" class="large-text">'.esc_textarea($r->admin_notes).'</textarea></td></tr></table>';
			echo '<h2>'.esc_html__('Activities and daily characters','cosplay-event-attendees-manager').'</h2>';
			$bydate=array();foreach($slots as $s){$bydate[$s->slot_date][]=$s;}
			foreach($bydate as $date=>$day){echo '<fieldset style="border:1px solid #ccd0d4;padding:12px;margin:12px 0"><legend><strong>'.esc_html(date_i18n(get_option('date_format'),strtotime($date.' 12:00:00'))).'</strong></legend>';
				foreach($day as $s){$label='#'.absint($s->id).' '.$s->slot_name.($s->activity?' ('.$s->activity.')':'');echo '<label style="display:block;margin:6px 0"><input type="checkbox" name="slot_ids[]" value="'.absint($s->id).'" '.checked(in_array((int)$s->id,$selected,true),true,false).'> '.esc_html($label).' '.($s->status!=='active'?'['.esc_html($s->status).']':'').'</label>';if(isset($costume_images[(int)$s->id]))echo '<div style="margin:4px 0 8px 24px">'.wp_get_attachment_image($costume_images[(int)$s->id],'thumbnail',false,array('style'=>'max-width:150px;height:auto;')).'<br><small>'.esc_html__('Member’s costume photo','cosplay-event-attendees-manager').'</small></div>';}
				echo '<label>'.esc_html__('Character for this date','cosplay-event-attendees-manager').' <select name="characters['.esc_attr($date).']"><option value="0">'.esc_html__('Choose character','cosplay-event-attendees-manager').'</option>';
				$cs=$wpdb->get_results("SELECT id,character_name,franchise,is_reserved FROM {$t['characters']} WHERE status='active' ORDER BY franchise,character_name");foreach($cs as $c){echo '<option value="'.absint($c->id).'" '.selected(isset($chars[$date])?$chars[$date]:0,$c->id,false).'>'.esc_html('#'.absint($c->id).' '.$c->character_name.($c->franchise?' ('.$c->franchise.')':'').(!empty($c->is_reserved)?' - '.__('Reserved','cosplay-event-attendees-manager'):'' )).'</option>';}
				echo '</select></label></fieldset>';
			}
			echo '<p><button type="submit" class="button button-primary">'.esc_html__('Save registration','cosplay-event-attendees-manager').'</button> <a class="button" href="'.esc_url(admin_url('admin.php?page=ceam-registrations')).'">'.esc_html__('Back to registrations','cosplay-event-attendees-manager').'</a>';
			// 0.20.0: the orphan admin withdraw handler finally has a
			// button. It is the same withdrawal the member can do -
			// registration to withdrawn, slots withdrawn, allocations
			// inactive - and administrators are not bound by the
			// member withdrawal cut-off at the event start.
			// 0.20.0 fix: the link no longer uses an inline
			// window.confirm() - in automated browsers confirm()
			// is auto-dismissed (returns false), which cancelled
			// the navigation and made the link look dead (the
			// same failure the proposals bulk Apply fix already
			// documented). It is now a two-step in-page confirm:
			// the script below arms the link on the first click
			// ("Confirm withdrawal?") and lets the second click
			// through to the same nonce-protected handler.
			if ( in_array( $r->status, array( 'confirmed', 'pending_approval' ), true ) ) {
				$withdraw_url = wp_nonce_url( admin_url( 'admin-post.php?action=ceam_admin_withdraw_registration&registration_id=' . absint( $id ) ), 'ceam_admin_withdraw_' . $id );
				echo ' <a class="button ceam-confirm-link" data-ceam-confirm-label="' . esc_attr__( 'Confirm withdrawal?', 'cosplay-event-attendees-manager' ) . '" href="' . esc_url( $withdraw_url ) . '">' . esc_html__( 'Withdraw registration', 'cosplay-event-attendees-manager' ) . '</a>';
			}
			echo '</p></form>';
			if ( in_array( $r->status, array( 'confirmed', 'pending_approval' ), true ) ) {
				echo '<script>document.addEventListener("click",function(e){var link=e.target.closest(".ceam-confirm-link");if(!link){return;}if(link.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();link.setAttribute("data-ceam-armed","1");link.textContent=link.getAttribute("data-ceam-confirm-label")||"Confirm?";});</script>';
			}
			// 0.28.0: permanent delete for one registration -
			// the tool that clears test data and the orphan
			// registrations a deleted member leaves behind
			// (which block the Single-character tidy-up).
			// Two-step in-page confirmation, like the other
			// destructive admin actions; the handler refuses
			// registrations on frozen (archived) events.
			echo '<h2>' . esc_html__( 'Delete this registration', 'cosplay-event-attendees-manager' ) . '</h2><p>' . esc_html( CEAM_Faults::tag( 'CEAM-REG-049', __( 'Permanently delete this registration, together with its activity attendance, character allocations and question responses. The member and the event are not affected. This cannot be undone.', 'cosplay-event-attendees-manager' ) ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ceam_admin_delete_registration"><input type="hidden" name="registration_id" value="' . absint( $id ) . '">';wp_nonce_field( 'ceam_admin_delete_registration_' . $id, 'ceam_admin_delete_nonce' );
			echo '<button class="button ceam-confirm-submit" data-confirm-label="' . esc_attr__( 'Click again to delete permanently', 'cosplay-event-attendees-manager' ) . '">' . esc_html__( 'Delete registration permanently', 'cosplay-event-attendees-manager' ) . '</button></form>';echo CEAM_Mail::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data.
			echo '</div>';return;
		}
		// 0.20.0: event and status filters (Q7).
		$filter_event = isset( $_GET['ceam_reg_event'] ) ? absint( $_GET['ceam_reg_event'] ) : ( isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0 ); // Workspace links use ceam_reg_event; event_id is accepted too.
		$filter_status = isset( $_GET['ceam_reg_status'] ) ? sanitize_key( wp_unslash( $_GET['ceam_reg_status'] ) ) : '';
		if ( ! in_array( $filter_status, array( 'confirmed', 'pending_approval', 'withdrawn' ), true ) ) { $filter_status = ''; }
		// 0.21.0 (Q6): member filter, on top of the 0.20.0 filters
		// (not a rebuild of them). The dropdown lists the members
		// who actually hold a registration.
		$filter_member = isset( $_GET['ceam_reg_member'] ) ? absint( $_GET['ceam_reg_member'] ) : 0;
		$filter_members = $wpdb->get_results( "SELECT DISTINCT u.ID, u.display_name FROM {$t['registrations']} r JOIN {$wpdb->users} u ON u.ID = r.user_id ORDER BY u.display_name ASC" );
		$filter_events = $wpdb->get_results( "SELECT id, title FROM {$t['events']} ORDER BY start_date DESC, title ASC" );
		$where = array( '1=1' );
		$params = array();
		if ( $filter_event ) { $where[] = 'r.event_id = %d'; $params[] = $filter_event; }
		if ( $filter_status ) { $where[] = 'r.status = %s'; $params[] = $filter_status; }
		if ( $filter_member ) { $where[] = 'r.user_id = %d'; $params[] = $filter_member; }
		$rows=$wpdb->get_results($wpdb->prepare("SELECT r.id,r.status,r.attendee_role,r.user_id,e.title,e.start_date,u.display_name,u.user_email,(SELECT COUNT(*) FROM {$t['registration_slots']} rs WHERE rs.registration_id=r.id AND rs.status=IF(r.status='withdrawn','withdrawn','attending')) attendance_count FROM {$t['registrations']} r JOIN {$t['events']} e ON e.id=r.event_id LEFT JOIN {$wpdb->users} u ON u.ID=r.user_id WHERE " . implode( ' AND ', $where ) . " ORDER BY e.start_date DESC,r.id DESC",$params));
		echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=ceam-registrations&add=1')).'">'.esc_html__('Add registration','cosplay-event-attendees-manager').'</a></p>';
		echo '<form method="get" class="ceam-admin-filters"><input type="hidden" name="page" value="ceam-registrations"><label>'.esc_html__('Event','cosplay-event-attendees-manager').' <select name="ceam_reg_event"><option value="0">'.esc_html__('All events','cosplay-event-attendees-manager').'</option>';
		$out_event='';foreach($filter_events as $fe)$out_event.='<option value="'.absint($fe->id).'" '.selected($filter_event,$fe->id,false).'>'.esc_html($fe->title).'</option>';
		echo $out_event . '</select></label> <label>'.esc_html__('Status','cosplay-event-attendees-manager').' <select name="ceam_reg_status"><option value="">'.esc_html__('All statuses','cosplay-event-attendees-manager').'</option><option value="confirmed" '.selected($filter_status,'confirmed',false).'>'.esc_html__('Confirmed','cosplay-event-attendees-manager').'</option><option value="pending_approval" '.selected($filter_status,'pending_approval',false).'>'.esc_html__('Pending approval','cosplay-event-attendees-manager').'</option><option value="withdrawn" '.selected($filter_status,'withdrawn',false).'>'.esc_html__('Withdrawn','cosplay-event-attendees-manager').'</option></select></label> <label>'.esc_html__('Member','cosplay-event-attendees-manager').' <select name="ceam_reg_member"><option value="0">'.esc_html__('All members','cosplay-event-attendees-manager').'</option>';
		$out_member='';foreach($filter_members as $fm)$out_member.='<option value="'.absint($fm->ID).'" '.selected($filter_member,$fm->ID,false).'>'.esc_html($fm->display_name).'</option>';
		echo $out_member . '</select></label> <button class="button">'.esc_html__('Filter','cosplay-event-attendees-manager').'</button></form>';
		echo '<table class="widefat striped"><thead><tr><th>ID</th><th>'.esc_html__('Member','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Event','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Status','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Character(s)','cosplay-event-attendees-manager').'</th><th>'.esc_html__('Activities','cosplay-event-attendees-manager').'</th><th></th></tr></thead><tbody>';
		// 0.28.0: each registration's assigned character(s),
		// loaded in one query for the whole list. One name when
		// the character is the same on every date; a dated line
		// per date when they differ (Simon's decision,
		// 2026-12-07).
		$list_chars=array();foreach((array)$wpdb->get_results("SELECT da.registration_id,da.allocation_date,c.character_name FROM {$t['daily_allocations']} da JOIN {$t['characters']} c ON c.id=da.character_id ORDER BY da.allocation_date ASC") as $alloc_row)$list_chars[(int)$alloc_row->registration_id][]=$alloc_row;
		foreach($rows as $r){echo '<tr><td>'.absint($r->id).'</td><td>';
		// 0.21.0 (Q6): the member name links to their record on
		// the Members screen. A deleted user ("User N") has no
		// record to link to.
		if ( $r->display_name ) { echo '<a href="'.esc_url(admin_url('admin.php?page=ceam-members&member_id='.absint($r->user_id))).'">'.esc_html($r->display_name).'</a>'; } else { echo esc_html('User '.$r->user_id); }
		echo '<br><small>'.esc_html($r->user_email).'</small></td><td>'.esc_html($r->title).'</td><td>'.esc_html(CEAM_Registration_Views::status_label($r->status)).'</td><td>';
		$reg_chars=isset($list_chars[(int)$r->id])?$list_chars[(int)$r->id]:array();$char_names=array();foreach($reg_chars as $alloc_row)$char_names[]=$alloc_row->character_name;
		// 0.41.0: a staff registration is identified as
		// staff in this column - it holds no characters.
		if(isset($r->attendee_role)&&'staff'===$r->attendee_role)echo esc_html__('Staff','cosplay-event-attendees-manager');elseif(!$reg_chars)echo '&mdash;';elseif(count(array_unique($char_names))===1)echo esc_html($reg_chars[0]->character_name);else{$char_lines=array();foreach($reg_chars as $alloc_row)$char_lines[]=esc_html(date_i18n('d-m-Y',strtotime($alloc_row->allocation_date.' 12:00:00')).': '.$alloc_row->character_name);echo implode('<br>',$char_lines);}
		echo '</td><td>'.absint($r->attendance_count).'</td><td><a class="button" href="'.esc_url(add_query_arg(array('page'=>'ceam-registrations','registration_id'=>$r->id),admin_url('admin.php'))).'">'.esc_html__('View / edit','cosplay-event-attendees-manager').'</a>';
		// 0.20.0: quick approve for registrations awaiting approval
		// (Q1). Approving from the edit screen still works the same
		// way, through the status dropdown.
		if ( 'pending_approval' === $r->status ) {
			echo ' <form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="ceam_admin_approve_registration"><input type="hidden" name="registration_id" value="' . absint( $r->id ) . '">';
			wp_nonce_field( 'ceam_admin_approve_' . $r->id, 'ceam_admin_nonce' );
			echo '<button class="button button-primary">' . esc_html__( 'Approve', 'cosplay-event-attendees-manager' ) . '</button></form>';
		}
		echo '</td></tr>';}
		if(!$rows)echo '<tr><td colspan="7">'.esc_html__('No registrations found.','cosplay-event-attendees-manager').'</td></tr>';echo '</tbody></table></div>';
	}
	/**
	 * Check a character choice for every attended date (0.20.0).
	 *
	 * The same checks the member form runs: an active character for
	 * every date, no hidden rule for a selected activity, and the
	 * allocation limit not reached on any selected activity. The
	 * registration being edited is excluded from the counts, so
	 * re-saving with the same character still works. Only active
	 * allocations count, so a pending registration's inactive
	 * allocations never block anyone.
	 *
	 * @param int   $event_id Event ID.
	 * @param array $bydate Slots grouped by date.
	 * @param array $chars Character ID per date.
	 * @param int   $exclude_registration_id Registration to ignore.
	 * @return string Error message, or '' when everything is valid.
	 */
	private function check_character_allocations( $event_id, $bydate, $chars, $exclude_registration_id ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		foreach ( $bydate as $date => $day ) {
			$cid = isset( $chars[ $date ] ) ? absint( $chars[ $date ] ) : 0;
			$character = $cid ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['characters']} WHERE id = %d AND status = 'active'", $cid ) ) : null;
			if ( ! $character ) {
				return CEAM_Faults::tag( 'CEAM-REG-044', __( 'Choose an active character for every selected date.', 'cosplay-event-attendees-manager' ) );
			}
			foreach ( $day as $s ) {
				$rule = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['slot_character_rules']} WHERE slot_id = %d AND character_id = %d", $s->id, $cid ) );
				if ( $rule && 'hidden' === $rule->status ) {
					return CEAM_Faults::tag( 'CEAM-REG-045', __( 'That character is hidden for a selected activity.', 'cosplay-event-attendees-manager' ) );
				}
				$type = $rule && 'inherit' !== $rule->allocation_type ? $rule->allocation_type : $character->allocation_type;
				$limit = 'single' === $type ? 1 : ( 'capped' === $type ? ( $rule && 'capped' === $rule->allocation_type ? (int) $rule->allocation_limit : (int) $character->allocation_limit ) : 0 );
				if ( 'multiple' !== $type ) {
					$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT da.registration_id) FROM {$t['daily_allocations']} da JOIN {$t['registration_slots']} rs ON rs.registration_id = da.registration_id AND rs.status = 'attending' WHERE da.character_id = %d AND da.allocation_date = %s AND da.status = 'active' AND rs.slot_id = %d AND da.registration_id <> %d", $cid, $date, $s->id, $exclude_registration_id ) );
					if ( $count >= $limit ) {
						return CEAM_Faults::tag( 'CEAM-REG-046', __( 'Character capacity has been reached for an activity.', 'cosplay-event-attendees-manager' ) );
					}
				}
			}
		}
		return '';
	}
	public function save() {
		$this->access();$id=isset($_POST['registration_id'])?absint($_POST['registration_id']):0;CEAM_Faults::check_admin_referer('ceam_admin_save_registration_'.$id,'ceam_admin_nonce');
		global $wpdb;$t=CEAM_Database::get_table_names();$r=$id?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['registrations']} WHERE id=%d",$id)):null;
		$is_new=!$id;$old_status=$r?$r->status:'';$event_id=$is_new?(isset($_POST['event_id'])?absint($_POST['event_id']):0):($r?(int)$r->event_id:0);$user_id=$is_new?(isset($_POST['user_id'])?absint($_POST['user_id']):0):($r?(int)$r->user_id:0);
		if(!$event_id||!$user_id||($id&&!$r)||!get_userdata($user_id)||!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['events']} WHERE id=%d",$event_id)))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-REG-039', __( 'Select a valid member and event.', 'cosplay-event-attendees-manager' ) ) ));
		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// registrations cannot be created or changed.
		if(CEAM_Archive::event_is_frozen($event_id))wp_die(esc_html(CEAM_Archive::frozen_message()));
		if($is_new&&$wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['registrations']} WHERE event_id=%d AND user_id=%d",$event_id,$user_id)))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-REG-040', __( 'This member already has a registration for that event.', 'cosplay-event-attendees-manager' ) ) ));
		$status=isset($_POST['status'])?sanitize_key(wp_unslash($_POST['status'])):'confirmed';if(!in_array($status,array('confirmed','pending_approval','withdrawn'),true))$status='confirmed';
		// 0.79.0: the add form has no status control and a
		// registration created here has always been
		// confirmed, with no email. Say so on the server
		// too, so a crafted status cannot create an empty
		// withdrawn staff row or a pending row by hand.
		if($is_new)$status='confirmed';
		// 0.41.0: the attendee role is normally the
		// member's choice. 0.74.0: the edit screen carries
		// it as the administrator override the character
		// lock needs, so a valid submitted role wins. A
		// form with no role field keeps an existing stored
		// role and creates a character registration. Since
		// 0.79.0 the add form carries the role too, so staff
		// can be added by hand. This administrator save has
		// no character choices lock check at all: it is the
		// override, for adding and editing, staff and
		// character alike, subject to the frozen event,
		// activity and character checks below.
		$stored_role=($r&&isset($r->attendee_role)&&'staff'===$r->attendee_role)?'staff':'character';
		$submitted_role=isset($_POST['attendee_role'])?sanitize_key(wp_unslash($_POST['attendee_role'])):'';
		$attendee_role=in_array($submitted_role,array('character','staff'),true)?$submitted_role:$stored_role;$is_staff='staff'===$attendee_role;
		$wpdb->query('START TRANSACTION');
		if($is_new&&isset($_POST['slot_ids_text']))$slot_ids=array_values(array_unique(array_filter(array_map('absint',explode(',',sanitize_text_field(wp_unslash($_POST['slot_ids_text'])))))));
		$slot_ids=isset($_POST['slot_ids'])?array_values(array_unique(array_filter(array_map('absint',(array)wp_unslash($_POST['slot_ids']))))):($slot_ids??array());$slots=array();if($slot_ids){$ph=implode(',',array_fill(0,count($slot_ids),'%d'));$slots=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['slots']} WHERE event_id=%d AND id IN ($ph) ORDER BY id FOR UPDATE",array_merge(array($event_id),$slot_ids)));if(count($slots)!==count($slot_ids))wp_die(esc_html( CEAM_Faults::tag( 'CEAM-REG-041', __( 'Invalid activity selection.', 'cosplay-event-attendees-manager' ) ) ));}
		$bydate=array();foreach($slots as $s){if($s->status!=='active')wp_die(esc_html( CEAM_Faults::tag( 'CEAM-REG-042', __( 'An inactive activity cannot be selected.', 'cosplay-event-attendees-manager' ) ) ));$bydate[$s->slot_date][]=$s;}
		if('confirmed'===$status&&!$slots)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-REG-043', __( 'A confirmed registration must include at least one active activity.', 'cosplay-event-attendees-manager' ) ) ));
		$chars=isset($_POST['characters'])?(array)wp_unslash($_POST['characters']):array();
		if($is_new&&isset($_POST['character_pairs'])){foreach(preg_split('/\\r?\\n/',sanitize_textarea_field(wp_unslash($_POST['character_pairs']))) as $pair){if(strpos($pair,'=')!==false){list($date,$cid)=array_map('trim',explode('=',$pair,2));if(preg_match('/^\\d{4}-\\d{2}-\\d{2}$/',$date))$chars[$date]=absint($cid);}}}
		$now=current_time('mysql');
		$error='';
		// Item 12 (live inspection): same ID-burning flaw as the
		// member form - the row was inserted before the character
		// checks, so a rejected admin save rolled back but consumed
		// the AUTO_INCREMENT value. Validate first, insert after.
		// 0.20.0: a pending registration also needs at least one
		// activity - its slots are attending, and an empty pending
		// registration would be an empty card. The character checks
		// now live in check_character_allocations(), shared with
		// the quick approve action.
		if ( 'withdrawn' !== $status && empty( $bydate ) ) {
			$error = CEAM_Faults::tag( 'CEAM-REG-043', __( 'Select at least one activity.', 'cosplay-event-attendees-manager' ) );
		}
		if ( ! $error && ! $is_staff ) {
			$error = $this->check_character_allocations( $event_id, $bydate, $chars, $id );
		}
		if($is_new && !$error){$inserted=$wpdb->insert($t['registrations'],array('event_id'=>$event_id,'user_id'=>$user_id,'status'=>'confirmed','admin_notes'=>isset($_POST['admin_notes'])?sanitize_textarea_field(wp_unslash($_POST['admin_notes'])):'','created_at'=>$now,'updated_at'=>$now));if(false===$inserted)$error=CEAM_Faults::tag( 'CEAM-REG-047', __( 'Could not create registration.', 'cosplay-event-attendees-manager' ) );else $id=(int)$wpdb->insert_id;}
		if(!$error){$wpdb->update($t['registrations'],array('status'=>$status,'attendee_role'=>$attendee_role,'admin_notes'=>isset($_POST['admin_notes'])?sanitize_textarea_field(wp_unslash($_POST['admin_notes'])):'','updated_at'=>$now),array('id'=>$id));
			$wpdb->query($wpdb->prepare("UPDATE {$t['registration_slots']} SET status='withdrawn',updated_at=%s WHERE registration_id=%d AND status='attending'",$now,$id));
			$wpdb->query($wpdb->prepare("UPDATE {$t['daily_allocations']} SET status='inactive',updated_at=%s WHERE registration_id=%d AND status='active'",$now,$id));
			// 0.20.0: slots and allocations are rebuilt for both
			// confirmed and pending. Pending slots are attending
			// (the member can see what they asked for) but the
			// allocations are inactive - they consume no capacity
			// and stay out of the event character list until an
			// admin approves. The old code only rebuilt for
			// confirmed, so saving a registration as pending
			// silently wiped its attendance.
			if('withdrawn'!==$status){foreach($slots as $s){$wpdb->query($wpdb->prepare("INSERT INTO {$t['registration_slots']} (registration_id,slot_id,status,created_at,updated_at) VALUES (%d,%d,'attending',%s,%s) ON DUPLICATE KEY UPDATE status='attending',updated_at=VALUES(updated_at)",$id,$s->id,$now,$now));}
				if($is_staff){
					// 0.41.0: a staff registration holds no
					// character allocations - clear any the
					// registration somehow still has (the
					// update above only inactivated them)
					// and write none.
					$wpdb->delete($t['daily_allocations'],array('registration_id'=>$id));$wpdb->query($wpdb->prepare("UPDATE {$t['registration_slots']} SET costume_image_id=0,updated_at=%s WHERE registration_id=%d",$now,$id));
				}else{
				// Drop allocations for dates no longer attended.
				$existing_dates=$wpdb->get_col($wpdb->prepare("SELECT allocation_date FROM {$t['daily_allocations']} WHERE registration_id=%d",$id));foreach($existing_dates as $old_date){if(!isset($bydate[$old_date]))$wpdb->delete($t['daily_allocations'],array('registration_id'=>$id,'allocation_date'=>$old_date));}
				$allocation_status='confirmed'===$status?'active':'inactive';
				foreach($bydate as $date=>$day){$cid=absint($chars[$date]);$wpdb->query($wpdb->prepare("INSERT INTO {$t['daily_allocations']} (registration_id,event_id,allocation_date,character_id,user_id,status,created_at,updated_at) VALUES (%d,%d,%s,%d,%d,%s,%s,%s) ON DUPLICATE KEY UPDATE character_id=VALUES(character_id),status=VALUES(status),updated_at=VALUES(updated_at)",$id,$event_id,$date,$cid,$user_id,$allocation_status,$now,$now));}
				}
			}
		}
		if($error){$wpdb->query('ROLLBACK');wp_die(esc_html($error));}$wpdb->query('COMMIT');
		// 0.23.0 (Stage 6, Q2): tell the member when this save
		// changed their registration's status. A registration
		// created on this screen is not a change to an existing
		// one, so it sends nothing. After the commit, as with
		// every notification send.
		if ( ! $is_new && $old_status !== $status ) { CEAM_Mail::notify_registration_status( $user_id, $event_id, $status ); }
		wp_safe_redirect(admin_url('admin.php?page=ceam-registrations&registration_id='.$id.'&updated=1'));exit;
	}
	/**
	 * Narrow quick approve for a pending registration (0.85.0).
	 *
	 * The Overview Needs doing queue must never call the full
	 * save handler, whose omitted fields would default the
	 * status, blank admin notes and rebuild attendance from
	 * nothing. This method changes only the decision. The
	 * registration, event, attended activities and allocations
	 * are locked and re-read in one transaction, the
	 * registration must still be pending, the event must exist
	 * and not be frozen, there must be at least one attending
	 * activity, and every attended activity must belong to
	 * the event and be active. Character registrations then
	 * pass the same active character, hidden rule and capacity
	 * checks as the full screens. Staff allocations, if any
	 * stray rows exist, are left in place and inactive, never
	 * activated and never deleted here. The conditional
	 * registration update must change exactly one row and
	 * every allocation write is checked, or the whole decision
	 * rolls back. Mail is sent only after the commit.
	 *
	 * The caller is responsible for capability, database
	 * readiness, nonce and any queue toggle. This method is
	 * deliberately not hooked to a request by itself.
	 *
	 * @param int $id Registration ID.
	 * @return array ok, reason (done, stale, frozen,
	 *               no_activities, no_character, capacity or
	 *               error), mail (null where mail is off or
	 *               not attempted, true handed to the mail
	 *               system, false failed), event_id, user_id
	 *               and stray_allocations.
	 */
	public static function quick_approve_pending_registration( $id ) {
		global $wpdb;
		$t      = CEAM_Database::get_table_names();
		$id     = absint( $id );
		$result = function( $ok, $reason, $mail = null, $event_id = 0, $user_id = 0, $stray = 0 ) {
			return array(
				'ok'                => (bool) $ok,
				'reason'            => $reason,
				'mail'              => $mail,
				'event_id'          => (int) $event_id,
				'user_id'           => (int) $user_id,
				'stray_allocations' => (int) $stray,
			);
		};
		if ( ! $id ) {
			return $result( false, 'stale' );
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return $result( false, 'error' );
		}
		$rollback = function( $reason, $event_id = 0, $user_id = 0 ) use ( $wpdb, $result ) {
			$wpdb->query( 'ROLLBACK' );
			return $result( false, $reason, null, $event_id, $user_id );
		};
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT id, event_id, user_id, status, attendee_role FROM {$t['registrations']} WHERE id = %d FOR UPDATE", $id ) );
		if ( ! $r || 'pending_approval' !== $r->status ) {
			return $rollback( 'stale', $r ? $r->event_id : 0, $r ? $r->user_id : 0 );
		}
		$event = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$t['events']} WHERE id = %d FOR UPDATE", $r->event_id ) );
		if ( ! $event ) {
			return $rollback( 'stale', $r->event_id, $r->user_id );
		}
		if ( 'archived' === $event->status && CEAM_Archive::freeze_enabled() ) {
			return $rollback( 'frozen', $r->event_id, $r->user_id );
		}
		$slots = (array) $wpdb->get_results( $wpdb->prepare( "SELECT rs.slot_id AS attended_slot_id, s.id AS id, s.event_id, s.slot_name, s.slot_date, s.activity, s.start_time, s.end_time, s.sort_order, s.status FROM {$t['registration_slots']} rs LEFT JOIN {$t['slots']} s ON s.id = rs.slot_id WHERE rs.registration_id = %d AND rs.status = 'attending' ORDER BY s.slot_date ASC, s.sort_order ASC, rs.slot_id ASC FOR UPDATE", $id ) );
		if ( ! $slots ) {
			return $rollback( 'no_activities', $r->event_id, $r->user_id );
		}
		$bydate = array();
		foreach ( $slots as $s ) {
			if ( empty( $s->id ) || (int) $s->event_id !== (int) $r->event_id || 'active' !== $s->status ) {
				return $rollback( 'no_activities', $r->event_id, $r->user_id );
			}
			$bydate[ $s->slot_date ][] = $s;
		}
		$allocations = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, registration_id, event_id, allocation_date, character_id, user_id, status FROM {$t['daily_allocations']} WHERE registration_id = %d ORDER BY allocation_date ASC, id ASC FOR UPDATE", $id ) );
		$is_staff    = isset( $r->attendee_role ) && 'staff' === $r->attendee_role;
		if ( ! $is_staff ) {
			$chars = array();
			foreach ( $allocations as $a ) {
				if ( ! isset( $bydate[ $a->allocation_date ] ) ) {
					continue;
				}
				if ( (int) $a->event_id !== (int) $r->event_id || (int) $a->user_id !== (int) $r->user_id ) {
					return $rollback( 'no_character', $r->event_id, $r->user_id );
				}
				$chars[ $a->allocation_date ] = (int) $a->character_id;
			}
			$admin = new self();
			$error = $admin->check_character_allocations( (int) $r->event_id, $bydate, $chars, $id );
			if ( '' !== $error ) {
				return $rollback( false !== strpos( $error, '[CEAM-REG-046]' ) ? 'capacity' : 'no_character', $r->event_id, $r->user_id );
			}
		}
		$now     = current_time( 'mysql' );
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$t['registrations']} SET status = 'confirmed', updated_at = %s WHERE id = %d AND status = 'pending_approval'", $now, $id ) );
		if ( false === $updated ) {
			return $rollback( 'error', $r->event_id, $r->user_id );
		}
		if ( 1 !== (int) $updated ) {
			return $rollback( 'stale', $r->event_id, $r->user_id );
		}
		if ( $is_staff ) {
			// Leave any stray rows as an inactive record. A
			// quick approval is not the place to delete data
			// the administrator has not been shown, but staff
			// must hold no active allocation either.
			if ( $allocations && false === $wpdb->query( $wpdb->prepare( "UPDATE {$t['daily_allocations']} SET status = 'inactive', updated_at = %s WHERE registration_id = %d", $now, $id ) ) ) {
				return $rollback( 'error', $r->event_id, $r->user_id );
			}
		} else {
			foreach ( $allocations as $a ) {
				if ( isset( $bydate[ $a->allocation_date ] ) ) {
					$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$t['daily_allocations']} SET status = 'active', updated_at = %s WHERE id = %d AND registration_id = %d", $now, $a->id, $id ) );
				} else {
					// As the existing quick approve: an allocation
					// for a date no longer attended does not
					// survive approval.
					$changed = $wpdb->query( $wpdb->prepare( "DELETE FROM {$t['daily_allocations']} WHERE id = %d AND registration_id = %d", $a->id, $id ) );
				}
				if ( false === $changed ) {
					return $rollback( 'error', $r->event_id, $r->user_id );
				}
				if ( 1 !== (int) $changed ) {
					return $rollback( 'stale', $r->event_id, $r->user_id );
				}
			}
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $result( false, 'error', null, $r->event_id, $r->user_id );
		}
		$mail = CEAM_Mail::notify_registration_status( (int) $r->user_id, (int) $r->event_id, 'confirmed' );
		return $result( true, 'done', $mail, $r->event_id, $r->user_id, $is_staff ? count( $allocations ) : 0 );
	}

	/**
	 * Narrow quick withdraw for a pending registration (0.85.0).
	 *
	 * Only a registration still pending under lock can be
	 * withdrawn here, so a stale Overview tab can never
	 * withdraw one just approved, and a repeat cannot email
	 * again. Attendance rows are retained as withdrawn and
	 * allocations are retained inactive. A missing event is
	 * stale and a frozen event is refused, as on the full
	 * screen. Mail is sent only after the commit.
	 *
	 * The caller is responsible for capability, database
	 * readiness, nonce and any queue toggle.
	 *
	 * @param int $id Registration ID.
	 * @return array ok, reason (done, stale, frozen or error),
	 *               mail, event_id and user_id.
	 */
	public static function quick_withdraw_pending_registration( $id ) {
		global $wpdb;
		$t      = CEAM_Database::get_table_names();
		$id     = absint( $id );
		$result = function( $ok, $reason, $mail = null, $event_id = 0, $user_id = 0 ) {
			return array(
				'ok'       => (bool) $ok,
				'reason'   => $reason,
				'mail'     => $mail,
				'event_id' => (int) $event_id,
				'user_id'  => (int) $user_id,
			);
		};
		if ( ! $id ) {
			return $result( false, 'stale' );
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return $result( false, 'error' );
		}
		$rollback = function( $reason, $event_id = 0, $user_id = 0 ) use ( $wpdb, $result ) {
			$wpdb->query( 'ROLLBACK' );
			return $result( false, $reason, null, $event_id, $user_id );
		};
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT id, event_id, user_id, status FROM {$t['registrations']} WHERE id = %d FOR UPDATE", $id ) );
		if ( ! $r || 'pending_approval' !== $r->status ) {
			return $rollback( 'stale', $r ? $r->event_id : 0, $r ? $r->user_id : 0 );
		}
		$event = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$t['events']} WHERE id = %d FOR UPDATE", $r->event_id ) );
		if ( ! $event ) {
			return $rollback( 'stale', $r->event_id, $r->user_id );
		}
		if ( 'archived' === $event->status && CEAM_Archive::freeze_enabled() ) {
			return $rollback( 'frozen', $r->event_id, $r->user_id );
		}
		$now     = current_time( 'mysql' );
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$t['registrations']} SET status = 'withdrawn', updated_at = %s WHERE id = %d AND status = 'pending_approval'", $now, $id ) );
		if ( false === $updated ) {
			return $rollback( 'error', $r->event_id, $r->user_id );
		}
		if ( 1 !== (int) $updated ) {
			return $rollback( 'stale', $r->event_id, $r->user_id );
		}
		$slots       = $wpdb->query( $wpdb->prepare( "UPDATE {$t['registration_slots']} SET status = 'withdrawn', updated_at = %s WHERE registration_id = %d AND status = 'attending'", $now, $id ) );
		$allocations = false === $slots ? false : $wpdb->query( $wpdb->prepare( "UPDATE {$t['daily_allocations']} SET status = 'inactive', updated_at = %s WHERE registration_id = %d AND status <> 'inactive'", $now, $id ) );
		if ( false === $slots || false === $allocations ) {
			return $rollback( 'error', $r->event_id, $r->user_id );
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return $result( false, 'error', null, $r->event_id, $r->user_id );
		}
		$mail = CEAM_Mail::notify_registration_status( (int) $r->user_id, (int) $r->event_id, 'withdrawn' );
		return $result( true, 'done', $mail, $r->event_id, $r->user_id );
	}

	/**
	 * Quick approve from the Registrations list (0.20.0, Stage 3).
	 *
	 * A pending registration is only approved when it has at least
	 * one attending activity, a character for every date, and the
	 * capacity to take those allocations - the same checks the edit
	 * screen runs. Approving flips the registration to confirmed
	 * and activates its inactive allocations for the attended
	 * dates; allocations for dates no longer attended are deleted.
	 * A failure redirects back to the list with a reason, never a
	 * half-approved registration.
	 *
	 * @return void
	 */
	public function approve() {
		$this->access();
		$id = isset( $_POST['registration_id'] ) ? absint( $_POST['registration_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_admin_approve_' . $id, 'ceam_admin_nonce' );
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$redirect = admin_url( 'admin.php?page=ceam-registrations' );
		$fail = function( $reason ) use ( $redirect ) {
			wp_safe_redirect( add_query_arg( array( 'ceam_approve' => 'failed', 'ceam_approve_reason' => $reason ), $redirect ) );
			exit;
		};
		$r = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['registrations']} WHERE id = %d", $id ) ) : null;
		if ( ! $r || 'pending_approval' !== $r->status ) {
			$fail( 'not_pending' );
		}
		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// registrations cannot be approved.
		if ( CEAM_Archive::event_is_frozen( (int) $r->event_id ) ) {
			$fail( 'frozen' );
		}
		$slots = $wpdb->get_results( $wpdb->prepare( "SELECT s.* FROM {$t['slots']} s JOIN {$t['registration_slots']} rs ON rs.slot_id = s.id WHERE rs.registration_id = %d AND rs.status = 'attending' ORDER BY s.slot_date, s.sort_order, s.id", $id ) );
		if ( ! $slots ) {
			$fail( 'no_slots' );
		}
		$bydate = array();
		foreach ( $slots as $s ) {
			$bydate[ $s->slot_date ][] = $s;
		}
		$alloc = $wpdb->get_results( $wpdb->prepare( "SELECT allocation_date, character_id FROM {$t['daily_allocations']} WHERE registration_id = %d", $id ) );
		$chars = array();
		foreach ( $alloc as $a ) {
			if ( isset( $bydate[ $a->allocation_date ] ) ) {
				$chars[ $a->allocation_date ] = (int) $a->character_id;
			}
		}
		// 0.41.0: a staff registration has no characters to
		// check - it is approved on its activities alone.
		$error = ( isset( $r->attendee_role ) && 'staff' === $r->attendee_role ) ? '' : $this->check_character_allocations( (int) $r->event_id, $bydate, $chars, $id );
		if ( '' !== $error ) {
			$fail( false !== strpos( $error, 'capacity' ) ? 'capacity' : 'no_character' );
		}
		$wpdb->query( 'START TRANSACTION' );
		$now = current_time( 'mysql' );
		$ok = $wpdb->update( $t['registrations'], array( 'status' => 'confirmed', 'updated_at' => $now ), array( 'id' => $id ) );
		if ( false === $ok ) {
			$wpdb->query( 'ROLLBACK' );
			$fail( 'error' );
		}
		foreach ( $bydate as $date => $day ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t['daily_allocations']} SET status = 'active', updated_at = %s WHERE registration_id = %d AND allocation_date = %s AND status = 'inactive'", $now, $id, $date ) );
		}
		$existing_dates = $wpdb->get_col( $wpdb->prepare( "SELECT allocation_date FROM {$t['daily_allocations']} WHERE registration_id = %d", $id ) );
		foreach ( $existing_dates as $old_date ) {
			if ( ! isset( $bydate[ $old_date ] ) ) {
				$wpdb->delete( $t['daily_allocations'], array( 'registration_id' => $id, 'allocation_date' => $old_date ) );
			}
		}
		$wpdb->query( 'COMMIT' );
		// 0.23.0 (Stage 6, Q2): the approval is a status change,
		// so the member is told - after the commit.
		CEAM_Mail::notify_registration_status( (int) $r->user_id, (int) $r->event_id, 'confirmed' );
		wp_safe_redirect( add_query_arg( 'ceam_approve', 'done', $redirect ) );
		exit;
	}
	public function withdraw() { $this->access();$id=isset($_GET['registration_id'])?absint($_GET['registration_id']):0;CEAM_Faults::check_admin_referer('ceam_admin_withdraw_'.$id);global $wpdb;$t=CEAM_Database::get_table_names();
		// 0.20.0: refuse a withdraw for a registration that does not
		// exist, instead of reporting success for nothing.
		// 0.23.0: the row is loaded in full, because the member is
		// emailed about the withdrawal (Q2) and that needs the
		// member and event.
		$reg=$wpdb->get_row($wpdb->prepare("SELECT user_id, event_id FROM {$t['registrations']} WHERE id=%d",$id));if(!$reg)wp_die(esc_html( CEAM_Faults::tag( 'CEAM-REG-038', __( 'Registration not found.', 'cosplay-event-attendees-manager' ) ) ));
		// 0.26.0 (Stage 8, Q10): a frozen archived event's
		// registrations cannot be withdrawn either.
		if(CEAM_Archive::event_is_frozen((int)$reg->event_id))wp_die(esc_html(CEAM_Archive::frozen_message()));
		$wpdb->query('START TRANSACTION');$now=current_time('mysql');$a=$wpdb->update($t['registrations'],array('status'=>'withdrawn','updated_at'=>$now),array('id'=>$id));$b=$wpdb->update($t['registration_slots'],array('status'=>'withdrawn','updated_at'=>$now),array('registration_id'=>$id,'status'=>'attending'));$c=$wpdb->update($t['daily_allocations'],array('status'=>'inactive','updated_at'=>$now),array('registration_id'=>$id,'status'=>'active'));if(false===$a||false===$b||false===$c){$wpdb->query('ROLLBACK');wp_die(esc_html( CEAM_Faults::tag( 'CEAM-REG-048', __( 'Withdrawal failed.', 'cosplay-event-attendees-manager' ) ) ));}$wpdb->query('COMMIT');CEAM_Mail::notify_registration_status((int)$reg->user_id,(int)$reg->event_id,'withdrawn');wp_safe_redirect(admin_url('admin.php?page=ceam-registrations'));exit; }

	/**
	 * Permanently delete one registration (0.28.0).
	 *
	 * Removes the registration with everything that hangs off
	 * it - question responses, legacy allocations (through
	 * their registration_slots rows), the attendance rows
	 * themselves and the daily character allocations - in one
	 * transaction. This is the tool that clears test data and
	 * the orphan registrations a deleted member leaves behind.
	 * A registration on a frozen (archived) event is refused,
	 * like every other write to an archived event.
	 */
	public function delete() {
		$this->access();
		$id = isset( $_POST['registration_id'] ) ? absint( $_POST['registration_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_admin_delete_registration_' . $id, 'ceam_admin_delete_nonce' );
		global $wpdb; $t = CEAM_Database::get_table_names();
		$registration = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT id, event_id FROM {$t['registrations']} WHERE id = %d", $id ) ) : null;
		if ( ! $registration ) { wp_safe_redirect( admin_url( 'admin.php?page=ceam-registrations' ) ); exit; }
		if ( CEAM_Archive::event_is_frozen( (int) $registration->event_id ) ) {
			wp_safe_redirect( add_query_arg( 'ceam_deleted', 'frozen', admin_url( 'admin.php?page=ceam-registrations' ) ) );
			exit;
		}
		$wpdb->query( 'START TRANSACTION' );
		$ok = true;
		$ok = false !== $wpdb->delete( $t['field_responses'], array( 'registration_id' => $id ), array( '%d' ) ) && $ok;
		$slot_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['registration_slots']} WHERE registration_id = %d", $id ) ) );
		if ( $slot_ids ) {
			// The IDs are ints read back from the database.
			$ok = false !== $wpdb->query( "DELETE FROM {$t['allocations']} WHERE registration_slot_id IN (" . implode( ',', $slot_ids ) . ")" ) && $ok; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
		}
		$ok = false !== $wpdb->delete( $t['registration_slots'], array( 'registration_id' => $id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $t['daily_allocations'], array( 'registration_id' => $id ), array( '%d' ) ) && $ok;
		$ok = false !== $wpdb->delete( $t['registrations'], array( 'id' => $id ), array( '%d' ) ) && $ok;
		if ( $ok ) { $wpdb->query( 'COMMIT' ); } else { $wpdb->query( 'ROLLBACK' ); }
		wp_safe_redirect( add_query_arg( 'ceam_deleted', $ok ? 'done' : 'failed', admin_url( 'admin.php?page=ceam-registrations' ) ) );
		exit;
	}
}
