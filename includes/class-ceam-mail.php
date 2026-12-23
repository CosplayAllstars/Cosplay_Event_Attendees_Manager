<?php
/**
 * Email notifications: one shared sender, templates, triggers,
 * announcements and the sent-mail log (0.23.0, Stage 6).
 *
 * Every email the plugin sends goes through this class. No other
 * class calls wp_mail() - that keeps the sender (From address and
 * name from the Settings screen), the skip-if-nobody-to-email
 * guard and the sent-mail log in exactly one place. Transport is
 * plain wp_mail(); there is no SMTP configuration in the plugin.
 *
 * Sends are always called AFTER the change that caused them has
 * been saved (after the transaction commits, after the role/meta
 * update), so a mail problem can never roll back a save, and a
 * failed save never sends an email.
 *
 * 0.31.0: the editable templates moved off the Settings screen
 * onto their own Email templates screen (this class), one
 * template at a time behind a picker, with a change log of who
 * edited which template and when. The same release adds the
 * past-participant invitation template and its manual send
 * panel: history entries with an email address who are not
 * members, ticked by hand - it is never sent automatically.
 *
 * 0.32.0: the new-event email gains a manual mailshot (Simon's
 * decision, 2026-12-09). The automatic send stays exactly as
 * it was, behind its default-off toggle; the Events screen's
 * Mailshot button is the normal way to announce an event - it
 * sends the same template to the same broadcast audience when
 * an administrator presses it, and each event's latest mailshot
 * is recorded in an option for the list's sent indicator. A
 * Test mailshot button sends the same rendering to the admin
 * recipient only, so a mailshot can be previewed in the admin
 * inbox without emailing the membership; a test never touches
 * an event's sent record.
 *
 * Each email type is a toggleable setting on the Settings screen
 * (grouped under Notifications), defaulting to Simon's Stage 6
 * answers. The one exception is the automatic new-event email,
 * which defaults OFF (Simon's explicit decision, 2026-12-07).
 * The ported-members email has no toggle: it only ever sends when
 * an administrator presses its button on the Member onboarding
 * screen, so the button is the control.
 *
 * 0.73.1: the past-participant mailshot safety fix. A live
 * template edit used {register_url} where the code only
 * replaced {register_link}, so every link placeholder now
 * also answers to its _url spelling (and {site_url} to
 * {site_link}) in the one render path, without touching any
 * stored template. The invitation panel reads the CEAM mail
 * log, flags who has already been invited and when, keeps
 * them out of Select all, warns about repeated exact names
 * and suspicious addresses without changing any data, and
 * the two-step confirm says how many people are selected.
 * No automatic send is added and no email is sent by the fix.
 *
 * 0.78.0: bulk mail throttling and honest delivery state,
 * after the host discarded most of a 112 recipient mailshot
 * it had accepted. Lists are queued and handed over in
 * batches under a rolling hourly ceiling; one person
 * emails still go at once. See the queue section below.
 *
 * 0.94.1: the Announcements screen gains targeted
 * audiences. An announcement can still go to every member,
 * or only to members with a profile or only to members
 * without one. The profile test is the shared member count
 * test, and announcement opt outs are excluded from every
 * audience.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Mail {

	/** User meta key: '1' means the member opted out of announcement and new-event emails. */
	const OPT_OUT_META = 'ceam_announcements_optout';

	/** Option recording the ported-members one-off send (array: sent_at, count, by). */
	const PORTED_SENT_OPTION = 'ceam_ported_email_sent';

	/** Option holding each event's latest manual mailshot (0.32.0): event ID => array(sent_at, count, by). */
	const MAILSHOT_RECORDS_OPTION = 'ceam_event_mailshots';

	/** Option holding the email template change log (0.31.0): a capped array of entries, oldest first. */
	const TPL_CHANGELOG_OPTION = 'ceam_mail_tpl_changelog';

	/** How many template change log entries are kept (0.31.0). */
	const TPL_CHANGELOG_LIMIT = 50;

	/** Option holding the hourly CEAM mail ceiling (0.78.0). */
	const HOURLY_LIMIT_OPTION = 'ceam_mail_hourly_limit';

	/** Scheduled job that hands over one bulk batch (0.78.0). */
	const CRON_HOOK = 'ceam_process_mail_queue';

	/** Most queue rows one batch touches (0.78.0), structural: small enough for one request, and the hourly ceiling is the setting that matters. */
	const BATCH_SIZE = 25;

	/** Qualifying past participants, read once per request by the queue recheck. */
	private static $past_cache = null;

	/**
	 * Register mail hooks: the Announcements, Mail log and Email
	 * templates screens and their handlers.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_pages' ) );
		add_action( 'admin_post_ceam_send_test_email', array( $this, 'handle_test_send' ) );
		add_action( 'admin_post_ceam_send_announcement', array( $this, 'handle_announcement_send' ) );
		add_action( 'admin_post_ceam_mail_log_purge', array( $this, 'handle_log_purge' ) );
		add_action( 'admin_post_ceam_save_email_template', array( $this, 'handle_template_save' ) );
		add_action( 'admin_post_ceam_reset_email_template', array( $this, 'handle_template_reset' ) );
		add_action( 'admin_post_ceam_send_past_participant', array( $this, 'handle_past_participant_send' ) );
		// 0.78.0: the bulk queue. The schedule is registered
		// in every context, cron included, and the job is
		// rescheduled here because replacing the plugin files
		// does not re-run activation. It runs every five
		// minutes and does nothing while the queue is empty,
		// which is what makes installing send nothing.
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'process_queue' ) );
		add_action( 'admin_post_ceam_mail_queue_action', array( $this, 'handle_queue_action' ) );
		add_action( 'admin_post_ceam_rejected_requeue', array( $this, 'handle_rejected_requeue' ) );
		add_action( 'deleted_user', array( __CLASS__, 'handle_deleted_user' ) );
		if ( self::queue_ready() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'ceam_five_minutes', self::CRON_HOOK );
		}
	}

	/**
	 * Add the Announcements, Mail log and Email templates
	 * submenus.
	 *
	 * @return void
	 */
	public function add_menu_pages() {
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Announcements', 'cosplay-event-attendees-manager' ),
			__( 'Announcements', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-announcements',
			array( $this, 'render_announcements' )
		);
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Mail log', 'cosplay-event-attendees-manager' ),
			__( 'Mail log', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-mail-log',
			array( $this, 'render_log' )
		);
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Mail queue', 'cosplay-event-attendees-manager' ),
			__( 'Mail queue', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-mail-queue',
			array( $this, 'render_queue' )
		);
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Email templates', 'cosplay-event-attendees-manager' ),
			__( 'Email templates', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-email-templates',
			array( $this, 'render_email_templates' )
		);
	}

	// ---------------------------------------------------------------
	// Settings: toggles, templates, sender
	// ---------------------------------------------------------------

	/**
	 * The toggleable email types, with the Settings-screen label
	 * and the default each starts from (Simon's Stage 6 answers).
	 *
	 * 'new_event' is the only default-off type (Simon's explicit
	 * decision, 2026-12-07). The ported-members email is not in
	 * this list: it is fired by hand from its onboarding button,
	 * so it needs no toggle.
	 *
	 * @return array Type key => array( label, default ).
	 */
	public static function get_email_types() {
		return array(
			'registration_status' => array(
				'label'   => __( 'Registration status emails to members - sent when an administrator approves, withdraws or otherwise changes a member\'s registration status (Q2).', 'cosplay-event-attendees-manager' ),
				'default' => true,
			),
			'registration_admin'  => array(
				'label'   => __( 'Registration alerts to the admin recipient - sent when a member registers, amends a registration or withdraws (Q3).', 'cosplay-event-attendees-manager' ),
				'default' => true,
			),
			'membership_decision' => array(
				'label'   => __( 'Membership decision emails - sent to a new member when their account is approved or declined (Q4).', 'cosplay-event-attendees-manager' ),
				'default' => true,
			),
			'proposal_outcome'    => array(
				'label'   => __( 'Proposal outcome emails to proposers - sent when a character proposal is approved, merged or rejected, including the administrator\'s notes (Q5).', 'cosplay-event-attendees-manager' ),
				'default' => true,
			),
			'proposal_admin'      => array(
				'label'   => __( 'New proposal alerts to the admin recipient - sent when a member submits a character proposal (Q6).', 'cosplay-event-attendees-manager' ),
				'default' => true,
			),
			'announcement'        => array(
				'label'   => __( 'Event announcements - the Announcements screen can email all CA Members, only members with a profile, or only members without a profile (Q7, Q8). Members who opted out on My Profile never receive them (Q10).', 'cosplay-event-attendees-manager' ),
				'default' => true,
			),
			// 0.76.0: history queries. Both on by default and
			// transactional: one alert for a query the member
			// chose to send, one outcome for that member. No
			// mailshot and no announcement opt-out question.
			'history_query_admin' => array(
				'label'   => __( 'History query alerts to the admin recipient - sent when an active member sends a history query or the extra information asked for, with no message text or contact details.', 'cosplay-event-attendees-manager' ),
				'default' => true,
			),
			'history_query_outcome' => array(
				'label'   => __( 'History query outcome emails to the member - sent when an administrator asks for more information, sorts a query or closes it as not changed, including the note to the member.', 'cosplay-event-attendees-manager' ),
				'default' => true,
			),
			'new_event'           => array(
				'label'   => __( 'Automatic new-event email - when a new event is created in the admin, email all CA Members (minus opt-outs) that a new event is live. Defaults OFF (Simon\'s decision, 2026-12-07).', 'cosplay-event-attendees-manager' ),
				'default' => false,
			),
		);
	}

	/**
	 * Whether an email type is switched on.
	 *
	 * @param string $type Type key from get_email_types().
	 * @return bool
	 */
	public static function type_enabled( $type ) {
		$types = self::get_email_types();
		if ( ! isset( $types[ $type ] ) ) {
			return true;
		}
		$value = get_option( 'ceam_mail_notify_' . $type, '' );
		if ( '' === $value ) {
			return ! empty( $types[ $type ]['default'] );
		}
		return 'yes' === $value;
	}

	/**
	 * The editable templates (Q9): label, the placeholders each
	 * template can use, and the default subject and body.
	 *
	 * Only member-facing emails are templated. The two admin
	 * alerts are factual notices and keep fixed wording in the
	 * trigger methods below. A stored template replaces the
	 * default; clearing a stored field falls back to the default
	 * here, so a template can never be saved empty by accident.
	 *
	 * Since 0.31.0 the templates are edited on the Email
	 * templates screen, one at a time. 'past_participant' (also
	 * 0.31.0) has no automatic trigger and no toggle, like
	 * 'ported_members': it only ever sends when an administrator
	 * ticks recipients on that screen and presses its button.
	 *
	 * @return array Template key => array( label, placeholders, subject, body ).
	 */
	public static function get_template_definitions() {
		return array(
			'registration_status' => array(
				'label'        => __( 'Registration status changed (to the member)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {event_name}, {event_dates}, {registration_status}, {my_registrations_link}, {site_name}, {site_url}',
				'subject'      => 'Your registration for {event_name} is now {registration_status}',
				'body'         => "Hello {member_name},\n\nThe status of your registration for {event_name} ({event_dates}) has changed. It is now: {registration_status}.\n\nYou can see your registrations here: {my_registrations_link}\n\n{site_name}\n{site_url}",
			),
			'membership_approved' => array(
				'label'        => __( 'Membership approved (to the new member)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {login_link}, {profile_link}, {site_name}, {site_url}',
				'subject'      => 'Your {site_name} membership has been approved',
				'body'         => "Hello {member_name},\n\nGood news - your membership of {site_name} has been approved. You can now log in and use the member pages, including registering for events.\n\nLog in: {login_link}\nComplete your profile: {profile_link}\n\nWelcome aboard.\n\n{site_name}\n{site_url}",
			),
			'membership_declined' => array(
				'label'        => __( 'Membership declined (to the new member)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {site_name}, {site_url}',
				'subject'      => 'Your {site_name} membership application',
				'body'         => "Hello {member_name},\n\nThank you for applying to join {site_name}. We are sorry, but your membership has not been approved on this occasion.\n\nIf you think this is a mistake, please reply to this email and an administrator will look into it.\n\n{site_name}\n{site_url}",
			),
			'proposal_outcome'    => array(
				'label'        => __( 'Character proposal outcome (to the proposer)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {character_name}, {proposal_outcome}, {admin_notes}, {site_name}, {site_url}',
				'subject'      => 'Your character proposal for {character_name} has been {proposal_outcome}',
				'body'         => "Hello {member_name},\n\nYour character proposal for {character_name} has been {proposal_outcome}.\n\nAdministrator notes: {admin_notes}\n\n{site_name}\n{site_url}",
			),
			'new_event'           => array(
				'label'        => __( 'New event created (automatic, to all CA Members)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {event_name}, {event_dates}, {registration_link}, {site_name}, {site_url}',
				'subject'      => 'New event: {event_name}',
				'body'         => "Hello {member_name},\n\nA new event has been added: {event_name} ({event_dates}).\n\nYou can register for events here: {registration_link}\n\n{site_name}\n{site_url}",
			),
			'ported_members'      => array(
				'label'        => __( 'Ported members one-off email (Member onboarding button)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {login_link}, {profile_link}, {site_name}, {site_url}',
				'subject'      => 'Your {site_name} member profile has moved',
				'body'         => "Hello {member_name},\n\nYour Cosplay Allstars member profile is now on our website. We have moved it over from the old system, so you may find some details already filled in.\n\nPlease log in and check your profile - you can update anything that has changed: {profile_link}\n\nLog in: {login_link}\n\n{site_name}\n{site_url}",
			),
			'past_participant'    => array(
				'label'        => __( 'Past participant invitation (to a past participant who is not a member)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{participant_name}, {register_link} (or {register_url}), {login_link}, {site_name}, {site_url}',
				'subject'      => 'You are invited to join the {site_name} members area',
				'body'         => "Hello {participant_name},\n\nYou have taken part in past Cosplay Allstars carnival events with us, and we would like to invite you to join the new members area on our website.\n\nThe members area is where we now organise everything: register for events, keep your characters up to date and hear about what is coming up. Joining is free - just create your account here:\n\n{register_link}\n\nAlready have an account? Log in here: {login_link}\n\nWe hope to see you at a carnival again soon.\n\n{site_name}\n{site_url}",
			),
			// 0.54.0: event appearance enquiries. The
			// organiser templates never promise attendance,
			// numbers or particular characters, and the vote
			// invitation carries only the administrator's
			// member-safe summary. {response_promise} is the
			// Settings text, blank by default, so a blank
			// setting makes no promise at all. The admin
			// alert keeps fixed wording, like the other
			// admin alerts.
			'enquiry_verify'      => array(
				'label'        => __( 'Appearance enquiry - verify your email address (to the organiser)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{contact_name}, {reference}, {event_name}, {verification_link}, {site_name}, {site_url}',
				'subject'      => 'Please confirm your Cosplay Allstars enquiry {reference}',
				'body'         => "Hello {contact_name},\n\nThank you for telling us about {event_name}. Please confirm this email address so we can review your enquiry:\n\n{verification_link}\n\nYour reference is {reference}. Submitting an enquiry does not confirm an appearance or particular characters. If you did not send this enquiry, you can ignore this email.\n\n{site_name}\n{site_url}",
			),
			'enquiry_received'    => array(
				'label'        => __( 'Appearance enquiry received (to the organiser)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{contact_name}, {reference}, {event_name}, {response_promise}, {site_name}, {site_url}',
				'subject'      => 'We have received your Cosplay Allstars enquiry {reference}',
				'body'         => "Hello {contact_name},\n\nThank you. We have received your enquiry about {event_name}, reference {reference}, and will review whether our volunteers may be able to attend.\n\n{response_promise}\n\nThis does not confirm an appearance, volunteer numbers or particular characters. Please quote your reference if you contact us.\n\n{site_name}\n{site_url}",
			),
			'enquiry_declined'    => array(
				'label'        => __( 'Appearance enquiry declined (sent only when an administrator chooses)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{contact_name}, {reference}, {event_name}, {decline_message}, {site_name}, {site_url}',
				'subject'      => 'Your Cosplay Allstars enquiry {reference}',
				'body'         => "Hello {contact_name},\n\nThank you for thinking of Cosplay Allstars for {event_name} (reference {reference}). We are sorry, but our volunteers will not be able to attend on this occasion.\n\n{decline_message}\n\nThank you again for getting in touch.\n\n{site_name}\n{site_url}",
			),
			'enquiry_vote'        => array(
				'label'        => __( 'Member interest vote invitation (manual, to active CA Members)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {event_name}, {member_summary}, {coming_up_link}, {site_name}, {site_url}',
				'subject'      => 'Would you come to this? {event_name}',
				'body'         => "Hello {member_name},\n\nWe have been asked about a possible event and would like to know whether you would come. Nothing is confirmed yet.\n\n{event_name}\n\n{member_summary}\n\nTell us on the Coming Up page: {coming_up_link}\n\n{site_name}\n{site_url}",
			),
			// 0.75.0 Release B. Notification bodies carry a
			// secure link and no message text or contact
			// details; CEAM_Enquiries strips a link from a
			// subject, because the Mail log keeps subjects,
			// and adds it where an edited body lost it.
			'enquiry_thread_link' => array(
				'label'        => __( 'Appearance enquiry secure conversation link (to the organiser)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{contact_name}, {reference}, {event_name}, {thread_link}, {link_days}, {site_name}, {site_url}',
				'subject'      => 'Your Cosplay Allstars enquiry {reference}',
				'body'         => "Hello {contact_name},\n\nYou can discuss your enquiry about {event_name}, reference {reference}, with Cosplay Allstars here:\n\n{thread_link}\n\nThis private link is only for this enquiry, lasts {link_days} days and replaces any earlier conversation link. Please do not share it, and please use the secure link rather than replying to this email: email replies are not added to the conversation.\n\n{site_name}\n{site_url}",
			),
			'enquiry_thread_update' => array(
				'label'        => __( 'Appearance enquiry conversation update (to the organiser)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{contact_name}, {reference}, {event_name}, {thread_link}, {link_days}, {site_name}, {site_url}',
				'subject'      => 'A message about your Cosplay Allstars enquiry {reference}',
				'body'         => "Hello {contact_name},\n\nCosplay Allstars has sent a message about {event_name}, reference {reference}. Read and reply here:\n\n{thread_link}\n\nThis private link is only for this enquiry, lasts {link_days} days and replaces any earlier conversation link. Please do not share it, and please use the secure link rather than replying to this email: email replies are not added to the conversation.\n\n{site_name}\n{site_url}",
			),
			'enquiry_thread_admin' => array(
				'label'        => __( 'Appearance enquiry conversation update (admin)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{reference}, {event_name}, {update_type}, {admin_link}, {site_name}, {site_url}',
				'subject'      => 'Enquiry {reference}: {update_type}',
				'body'         => "An organiser has sent {update_type} for {event_name}, reference {reference}.\n\nReview it here: {admin_link}\n\nNo message text or contact details are included in this email.\n\n{site_name}\n{site_url}",
			),
			'enquiry_email_change' => array(
				'label'        => __( 'Appearance enquiry email confirmation (to the new address)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{contact_name}, {reference}, {event_name}, {confirmation_link}, {link_days}, {site_name}, {site_url}',
				'subject'      => 'Please confirm this address for enquiry {reference}',
				'body'         => "Hello {contact_name},\n\nPlease confirm this email address for the Cosplay Allstars enquiry about {event_name}, reference {reference}:\n\n{confirmation_link}\n\nThe link lasts {link_days} days and works once. Earlier secure links no longer work. If you did not expect this, you can ignore this email.\n\n{site_name}\n{site_url}",
			),
			// 0.76.0: member history queries. The admin alert
			// carries no member message or contact detail; the
			// private inbox holds both. The member outcome
			// carries the note written for that member.
			'history_query_admin' => array(
				'label'        => __( 'History query alert (admin)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {update_type}, {query_type}, {query_year}, {event_name}, {query_status}, {admin_link}, {site_name}, {site_url}',
				'subject'      => 'History query: {query_type} ({query_year})',
				'body'         => "{member_name} has sent {update_type}.\n\n{query_type}, {query_year}, {event_name}. Status: {query_status}.\n\nReview it here: {admin_link}\n\nNo message text or contact details are included in this email.\n\n{site_name}\n{site_url}",
			),
			'history_query_outcome' => array(
				'label'        => __( 'History query outcome (to the member)', 'cosplay-event-attendees-manager' ),
				'placeholders' => '{member_name}, {query_type}, {query_year}, {event_name}, {query_status}, {admin_note}, {profile_link}, {site_name}, {site_url}',
				'subject'      => 'Your history query is now {query_status}',
				'body'         => "Hello {member_name},\n\nYour history query about {query_type}, {query_year}, {event_name}, is now: {query_status}.\n\nNote from Cosplay Allstars: {admin_note}\n\nYou can see the query under Your History on My Profile: {profile_link}\n\n{site_name}\n{site_url}",
			),
		);
	}

	/**
	 * The effective template for a key: the admin's stored wording,
	 * or the default where a field was never saved or was cleared.
	 *
	 * @param string $key Template key.
	 * @return array array( subject, body ).
	 */
	public static function get_template( $key ) {
		$definitions = self::get_template_definitions();
		if ( ! isset( $definitions[ $key ] ) ) {
			return array( 'subject' => '', 'body' => '' );
		}
		$subject = trim( (string) get_option( 'ceam_mail_tpl_' . $key . '_subject', '' ) );
		$body    = trim( (string) get_option( 'ceam_mail_tpl_' . $key . '_body', '' ) );
		return array(
			'subject' => '' !== $subject ? $subject : $definitions[ $key ]['subject'],
			'body'    => '' !== $body ? $body : $definitions[ $key ]['body'],
		);
	}

	/**
	 * The From address for plugin email: the Settings value when
	 * one is set and valid, otherwise the site admin email
	 * (Simon's answer, 2026-12-04).
	 *
	 * @return string
	 */
	public static function get_from_email() {
		$value = trim( (string) get_option( 'ceam_mail_from_email', '' ) );
		return '' !== $value && is_email( $value ) ? $value : (string) get_option( 'admin_email' );
	}

	/**
	 * The From name for plugin email: the Settings value when set,
	 * otherwise the site name.
	 *
	 * @return string
	 */
	public static function get_from_name() {
		$value = trim( (string) get_option( 'ceam_mail_from_name', '' ) );
		return '' !== $value ? $value : (string) get_bloginfo( 'name' );
	}

	/**
	 * Where admin alerts go: the Settings value when set and
	 * valid, otherwise the site admin email (assumption recorded
	 * in the 0.23.0 plan, flagged to Simon 2026-12-04).
	 *
	 * @return string
	 */
	public static function get_admin_recipient() {
		$value = trim( (string) get_option( 'ceam_mail_admin_recipient', '' ) );
		return '' !== $value && is_email( $value ) ? $value : (string) get_option( 'admin_email' );
	}

	/** wp_mail_from filter: apply the plugin's From address for one send. */
	public static function filter_from_email() {
		return self::get_from_email();
	}

	/** wp_mail_from_name filter: apply the plugin's From name for one send. */
	public static function filter_from_name() {
		return self::get_from_name();
	}

	// ---------------------------------------------------------------
	// Sending and logging
	// ---------------------------------------------------------------

	/**
	 * Send one email and record it in the sent-mail log.
	 *
	 * The From filters are added only around this send and removed
	 * straight afterwards, so WordPress core mail and other plugins
	 * keep their own sender. A recipient with no valid address is
	 * logged as skipped, never an error. 0.78.0: this is the
	 * one person path, transactional mail and the queue's
	 * own batch. Transactional mail goes at once even where
	 * the hourly ceiling is reached; the ceiling governs
	 * bulk headroom, and this row in the log is what makes
	 * the queue yield. A success is stored handed_over.
	 *
	 * @param string $email_type     Log type key (e.g. registration_status).
	 * @param string $to_email       Recipient address.
	 * @param int    $to_user_id     Recipient user ID, or 0 for a bare address.
	 * @param string $subject        Subject line.
	 * @param string $body           Plain-text body.
	 * @return bool True when wp_mail() accepted the message.
	 */
	public static function send( $email_type, $to_email, $to_user_id, $subject, $body ) {
		$to_email = trim( (string) $to_email );
		// 0.27.0 (Stage 10, defence in depth): placeholders are
		// substituted into subjects after the templates are
		// sanitised, and some placeholder values are
		// member-controlled (display name, event title). Strip
		// line breaks from the final subject here so a crafted
		// value can never split a mail header, without relying
		// on wp_mail/PHPMailer to do it.
		$subject = trim( preg_replace( '/[\r\n]+/', ' ', (string) $subject ) );
		if ( '' === $to_email || ! is_email( $to_email ) ) {
			self::write_log( $email_type, $to_email, $to_user_id, $subject, 'skipped', CEAM_Faults::tag( 'CEAM-MAIL-003', __( 'No valid recipient email address.', 'cosplay-event-attendees-manager' ) ) );
			return false;
		}
		add_filter( 'wp_mail_from', array( __CLASS__, 'filter_from_email' ) );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'filter_from_name' ) );
		$sent = wp_mail( $to_email, $subject, $body );
		remove_filter( 'wp_mail_from', array( __CLASS__, 'filter_from_email' ) );
		remove_filter( 'wp_mail_from_name', array( __CLASS__, 'filter_from_name' ) );
		self::write_log(
			$email_type,
			$to_email,
			$to_user_id,
			$subject,
			$sent ? 'handed_over' : 'failed',
			$sent ? '' : CEAM_Faults::tag( 'CEAM-MAIL-002', __( 'wp_mail() returned false - WordPress could not hand the message to the mail system.', 'cosplay-event-attendees-manager' ) )
		);
		return (bool) $sent;
	}

	/**
	 * Send one email to a WordPress user, guarding the deleted-user
	 * case (registrations can outlive their member - see the
	 * "User N" rows on the Registrations screen).
	 *
	 * @param string $email_type Log type key.
	 * @param int    $user_id    Recipient user ID.
	 * @param string $subject    Subject line.
	 * @param string $body       Plain-text body.
	 * @return bool
	 */
	public static function send_to_user( $email_type, $user_id, $subject, $body ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			self::write_log( $email_type, '', $user_id, $subject, 'skipped', CEAM_Faults::tag( 'CEAM-MAIL-004', __( 'Recipient account no longer exists.', 'cosplay-event-attendees-manager' ) ) );
			return false;
		}
		return self::send( $email_type, $user->user_email, (int) $user_id, $subject, $body );
	}

	/**
	 * Write one row to the sent-mail log.
	 *
	 * @param string $email_type     Log type key.
	 * @param string $recipient_email Recipient address ('' when unknown).
	 * @param int    $recipient_user_id Recipient user ID (0 stores NULL).
	 * @param string $subject        Subject line.
	 * @param string $status         handed_over, failed, skipped or rejected. Older sent rows mean handed_over.
	 * @param string $details        Extra detail (failure/skip reason).
	 * @return void
	 */
	private static function write_log( $email_type, $recipient_email, $recipient_user_id, $subject, $status, $details = '' ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$data = array(
			'sent_at'         => current_time( 'mysql' ),
			'email_type'      => $email_type,
			'recipient_email' => (string) $recipient_email,
			'subject'         => (string) $subject,
			'status'          => $status,
			'details'         => (string) $details,
		);
		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s' );
		if ( $recipient_user_id ) {
			$data['recipient_user_id'] = (int) $recipient_user_id;
			$formats[] = '%d';
		}
		$wpdb->insert( $tables['mail_log'], $data, $formats );
	}

	/**
	 * Friendly labels for the log's type filter and table.
	 *
	 * @return array Type key => label.
	 */
	/** An honest mail log state (0.78.0): older sent rows were never more than handed over. */
	public static function log_status_label( $status ) {
		$labels = array(
			'sent'        => __( 'Handed to the mail system', 'cosplay-event-attendees-manager' ),
			'handed_over' => __( 'Handed to the mail system', 'cosplay-event-attendees-manager' ),
			'failed'      => __( 'Failed', 'cosplay-event-attendees-manager' ),
			'skipped'     => __( 'Skipped', 'cosplay-event-attendees-manager' ),
			'rejected'    => __( 'Rejected after acceptance', 'cosplay-event-attendees-manager' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( (string) $status );
	}

	public static function get_log_type_labels() {
		return array(
			'registration_status' => __( 'Registration status (member)', 'cosplay-event-attendees-manager' ),
			'registration_admin'  => __( 'Registration alert (admin)', 'cosplay-event-attendees-manager' ),
			'membership_approved' => __( 'Membership approved', 'cosplay-event-attendees-manager' ),
			'membership_declined' => __( 'Membership declined', 'cosplay-event-attendees-manager' ),
			'proposal_outcome'    => __( 'Proposal outcome (proposer)', 'cosplay-event-attendees-manager' ),
			'proposal_admin'      => __( 'New proposal alert (admin)', 'cosplay-event-attendees-manager' ),
			'announcement'        => __( 'Announcement', 'cosplay-event-attendees-manager' ),
			'new_event'           => __( 'New event (automatic)', 'cosplay-event-attendees-manager' ),
			'ported_members'      => __( 'Ported members one-off', 'cosplay-event-attendees-manager' ),
			'past_participant'    => __( 'Past participant invitation', 'cosplay-event-attendees-manager' ),
			'test'                => __( 'Test email', 'cosplay-event-attendees-manager' ),
			'enquiry_verify'      => __( 'Appearance enquiry verification (organiser)', 'cosplay-event-attendees-manager' ),
			'enquiry_received'    => __( 'Appearance enquiry received (organiser)', 'cosplay-event-attendees-manager' ),
			'enquiry_admin'       => __( 'Appearance enquiry alert (admin)', 'cosplay-event-attendees-manager' ),
			'enquiry_declined'    => __( 'Appearance enquiry declined (organiser)', 'cosplay-event-attendees-manager' ),
			'enquiry_vote'        => __( 'Member interest vote invitation', 'cosplay-event-attendees-manager' ),
			'enquiry_vote_test'   => __( 'Member interest vote test (admin)', 'cosplay-event-attendees-manager' ),
			'enquiry_thread_link' => __( 'Appearance enquiry secure link (organiser)', 'cosplay-event-attendees-manager' ),
			'enquiry_thread_update' => __( 'Appearance enquiry conversation update (organiser)', 'cosplay-event-attendees-manager' ),
			'enquiry_thread_admin' => __( 'Appearance enquiry conversation update (admin)', 'cosplay-event-attendees-manager' ),
			'enquiry_email_change' => __( 'Appearance enquiry email confirmation', 'cosplay-event-attendees-manager' ),
			'history_query_admin' => __( 'History query alert (admin)', 'cosplay-event-attendees-manager' ),
			'history_query_outcome' => __( 'History query outcome (member)', 'cosplay-event-attendees-manager' ),
		);
	}


	// ---------------------------------------------------------------
	// Bulk mail queue and hourly throttling (0.78.0)
	// ---------------------------------------------------------------
	//
	// On 2026-12-15 a 112 recipient past participant mailshot
	// was handed to the mail system in one request. The host
	// allows 100 emails an hour for the whole domain and
	// discarded the excess, while CEAM and the mail logger
	// both said sent, because WordPress had accepted every
	// message. Two lessons shape this code. First, bulk mail
	// is never sent in the request that starts it: it is
	// queued, one row per recipient, and a scheduled job
	// hands over small batches under an hourly ceiling.
	// Second, the honest word for a wp_mail() success is
	// handed to the mail system, never delivered.
	//
	// Bulk means one action emailing a list: announcements,
	// the automatic and manual new-event mailshots, the
	// ported members one-off, past participant invitations
	// and the enquiry member vote invitation. Everything
	// else is transactional, one email caused by one
	// person's own action or one administrator decision,
	// plus the admin test emails. Transactional mail still
	// sends at once and is never trapped behind a mailshot;
	// it counts towards the hour, so the queue yields to it.

	/** Whether the queue tables can be used. */
	public static function queue_ready() {
		return CEAM_DB_VERSION === get_option( 'ceam_db_version' );
	}

	/**
	 * The hourly ceiling, cleaned: a whole number from 1 to
	 * 500, with anything blank, not a number or not positive
	 * reading as the default 80 rather than as no mail or as
	 * a huge number a typing mistake made.
	 *
	 * @param mixed $value Stored or submitted value.
	 * @return int
	 */
	public static function sanitize_hourly_limit( $value ) {
		if ( ! is_numeric( $value ) || (int) $value < 1 ) {
			return 80;
		}
		return min( 500, (int) $value );
	}

	/**
	 * Maximum CEAM emails an hour (Settings, Notifications).
	 * 80 by default, safely under the host's 100 for the
	 * whole domain, because WordPress core, other plugins
	 * and the mailbox itself share that host limit and CEAM
	 * can only count its own mail.
	 *
	 * @return int
	 */
	public static function hourly_limit() {
		return self::sanitize_hourly_limit( get_option( self::HOURLY_LIMIT_OPTION, '' ) );
	}

	/**
	 * The start of the rolling hour ending at a site local
	 * time. Rolling, not a fixed clock hour, because a host
	 * limit is almost certainly a rolling window and a fixed
	 * window would let two full batches out either side of
	 * the hour. The mail log stores site local times, so the
	 * arithmetic is done on that wall clock in UTC terms:
	 * no server timezone can move the result.
	 *
	 * @param string $now Site local Y-m-d H:i:s.
	 * @return string Site local Y-m-d H:i:s an hour earlier.
	 */
	public static function window_start( $now ) {
		return gmdate( 'Y-m-d H:i:s', strtotime( $now . ' UTC' ) - HOUR_IN_SECONDS );
	}

	/**
	 * CEAM mail in the rolling hour, from the mail log.
	 * Handed over counts the new handed_over rows and the
	 * older sent rows, which mean the same thing. Attempts
	 * adds failed rows, and attempts is what the queue
	 * throttles on: a host may well count a refused message
	 * against the domain, and a queue that ignored failures
	 * would keep trying a fresh batch every few minutes
	 * while the mail system was refusing everything.
	 * Purging recent log rows therefore also purges the
	 * throttle's memory, which the Mail log screen says.
	 *
	 * @return array array( handed, failed, attempts ).
	 */
	public static function window_counts() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$start  = self::window_start( current_time( 'mysql' ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$tables['mail_log']} WHERE sent_at > %s AND status IN ('sent', 'handed_over', 'failed') GROUP BY status", $start ) );
		$counts = array( 'handed' => 0, 'failed' => 0, 'attempts' => 0 );
		foreach ( (array) $rows as $row ) {
			if ( 'failed' === $row->status ) {
				$counts['failed'] += (int) $row->n;
			} else {
				$counts['handed'] += (int) $row->n;
			}
		}
		$counts['attempts'] = $counts['handed'] + $counts['failed'];
		return $counts;
	}

	/**
	 * How a bulk send of a given size would run: scheduled
	 * batches of at most BATCH_SIZE every five minutes, held
	 * under the rolling hourly ceiling. The mail already in
	 * the hour is treated as if it all went just now, so the
	 * minutes are the slowest honest case for CEAM's own
	 * rules. Real life can be faster, where that mail is
	 * older, or slower, because WordPress scheduled jobs
	 * need visits to the site and transactional mail takes
	 * room in the hour first.
	 *
	 * @param int $count Recipients.
	 * @param int $limit Hourly ceiling.
	 * @param int $used  CEAM attempts already in the hour.
	 * @return array array( batches, minutes ).
	 */
	public static function estimate_bulk( $count, $limit, $used ) {
		$count = max( 0, (int) $count );
		$limit = max( 1, (int) $limit );
		$sent  = array();
		for ( $i = 0; $i < max( 0, (int) $used ); $i++ ) {
			$sent[] = 0;
		}
		$batches = 0;
		$minute  = 0;
		$last    = 0;
		while ( $count > 0 ) {
			$in_hour = 0;
			foreach ( $sent as $at ) {
				if ( $at > $minute - 60 ) {
					++$in_hour;
				}
			}
			$batch = min( self::BATCH_SIZE, $count, max( 0, $limit - $in_hour ) );
			if ( $batch > 0 ) {
				++$batches;
				$last   = $minute;
				$count -= $batch;
				for ( $i = 0; $i < $batch; $i++ ) {
					$sent[] = $minute;
				}
			}
			$minute += 5;
		}
		return array( 'batches' => $batches, 'minutes' => $last );
	}

	/**
	 * The plain warning shown before every bulk send: how
	 * many people, the ceiling, what CEAM has already done
	 * this hour, and an estimate that says what it cannot
	 * promise.
	 *
	 * @param int $count Recipients.
	 * @return string
	 */
	public static function bulk_warning_text( $count ) {
		$limit    = self::hourly_limit();
		$window   = self::window_counts();
		// Validator fix: mail already queued in active
		// campaigns goes first (campaign order), so the
		// estimate must run it ahead of this send, not
		// pretend the queue is empty. Paused campaigns
		// are left out, as they send nothing until resumed.
		$ahead = 0;
		if ( self::queue_ready() ) {
			global $wpdb;
			$tables = CEAM_Database::get_table_names();
			$ahead  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['mail_queue']} q INNER JOIN {$tables['mail_campaigns']} c ON c.id = q.campaign_id WHERE q.status IN ('queued', 'sending') AND c.status = 'active'" );
		}
		$estimate = self::estimate_bulk( (int) $count + $ahead, $limit, $window['attempts'] );
		return sprintf(
			/* translators: 1: recipients, 2: hourly ceiling, 3: handed over this hour, 4: attempts including failures, 5: batches, 6: minutes. */
			__( 'Bulk mail is queued, never sent all at once. This would queue %1$d email(s) under a ceiling of %2$d CEAM emails an hour. CEAM has handed %3$d email(s) to the mail system in the last hour (%4$d counting failed attempts, which the queue also counts). %7$d email(s) are already queued ahead of it in active campaigns. At that rate, those and this together are about %5$d batch(es) over up to about %6$d minute(s) once the scheduled job starts. That is an estimate, not a promise: WordPress scheduled jobs need visits to the site, everyday emails take room in the hour first, and the host limit also counts other mail from this domain that CEAM cannot see. Handed to the mail system is never proof of delivery. Progress, pause and cancel are on the Mail queue screen.', 'cosplay-event-attendees-manager' ),
			(int) $count,
			$limit,
			$window['handed'],
			$window['attempts'],
			$estimate['batches'],
			$estimate['minutes'],
			$ahead
		);
	}

	/** The five minute schedule for the queue job. */
	public static function cron_schedules( $schedules ) {
		$schedules['ceam_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes (CEAM mail queue)', 'cosplay-event-attendees-manager' ),
		);
		return $schedules;
	}

	/**
	 * Queue one bulk campaign. The subject and body are a
	 * snapshot, rendered per recipient now: editing a
	 * template, an event or an announcement half way through
	 * a campaign must not change what the second half of the
	 * membership receives, and the administrator approved
	 * the wording they saw. Who may still receive it is a
	 * different question and is checked again at send time.
	 *
	 * One recipient once, in code and in the database unique
	 * key, and the campaign and its rows are one transaction,
	 * so a failure queues nothing rather than half a list.
	 * There is no fall back to sending at once.
	 *
	 * @param string $email_type Log type key.
	 * @param string $label      Administrator label.
	 * @param int    $source_id  Event ID where one applies.
	 * @param array  $items      Rows of user_id, email, subject, body.
	 * @return int|false Recipients queued, 0 for nobody,
	 *                   false where nothing could be queued.
	 */
	public static function queue_campaign( $email_type, $label, $source_id, $items ) {
		$unique = array();
		foreach ( (array) $items as $item ) {
			$user_id = isset( $item['user_id'] ) ? (int) $item['user_id'] : 0;
			$email   = trim( (string) ( isset( $item['email'] ) ? $item['email'] : '' ) );
			$key     = $user_id ? 'u' . $user_id : 'e' . md5( strtolower( $email ) );
			if ( ! isset( $unique[ $key ] ) && ( $user_id || is_email( $email ) ) ) {
				$unique[ $key ] = array(
					'key'     => $key,
					'user_id' => $user_id,
					'email'   => $email,
					'subject' => function_exists( 'mb_substr' ) ? mb_substr( trim( preg_replace( '/[\r\n]+/', ' ', (string) $item['subject'] ) ), 0, 255 ) : substr( trim( preg_replace( '/[\r\n]+/', ' ', (string) $item['subject'] ) ), 0, 255 ),
					'body'    => (string) $item['body'],
				);
			}
		}
		if ( ! $unique ) {
			return 0;
		}
		if ( ! self::queue_ready() ) {
			return false;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );
		$wpdb->query( 'START TRANSACTION' );
		$ok = $wpdb->insert( $tables['mail_campaigns'], array(
			'email_type' => $email_type,
			'label'      => function_exists( 'mb_substr' ) ? mb_substr( (string) $label, 0, 200 ) : substr( (string) $label, 0, 200 ),
			'source_id'  => (int) $source_id,
			'status'     => 'active',
			'created_by' => get_current_user_id(),
			'created_at' => $now,
			'updated_at' => $now,
		) );
		$campaign_id = $ok ? (int) $wpdb->insert_id : 0;
		$queued      = 0;
		if ( $campaign_id ) {
			foreach ( $unique as $item ) {
				$row = $wpdb->query( $wpdb->prepare(
					"INSERT IGNORE INTO {$tables['mail_queue']} (campaign_id, recipient_key, recipient_email, recipient_user_id, subject, body, status, created_at) VALUES (%d, %s, %s, %d, %s, %s, 'queued', %s)",
					$campaign_id,
					$item['key'],
					$item['email'],
					$item['user_id'],
					$item['subject'],
					$item['body'],
					$now
				) );
				if ( false === $row ) {
					$ok = false;
					break;
				}
				$queued += (int) $row;
			}
		}
		if ( ! $ok || ! $campaign_id || ! $queued ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
		return $queued;
	}

	/** The database lock name for this site's queue. */
	private static function queue_lock_name() {
		global $wpdb;
		return 'ceam_mail_' . md5( DB_NAME . '|' . $wpdb->prefix );
	}

	/**
	 * Take the queue lock. A MySQL named lock, because it is
	 * atomic where a transient is a hope, it belongs to this
	 * database connection, and a crashed request releases it
	 * by itself.
	 *
	 * @param int $wait Seconds to wait.
	 * @return bool
	 */
	private static function take_queue_lock( $wait = 0 ) {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::queue_lock_name(), (int) $wait ) );
	}

	/** Release the queue lock. */
	private static function release_queue_lock() {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::queue_lock_name() ) );
	}

	/**
	 * May this recipient still receive this campaign, and at
	 * what address? The wording is the queued snapshot, the
	 * audience is not: somebody who has since joined, opted
	 * out, lost the member role, become inactive where the
	 * send was active members only, or had their account
	 * deleted is skipped, and a member who changed their
	 * address is emailed at the new one. A deleted event, or
	 * a vote event no longer undated, open and summarised,
	 * stops its remaining rows the same way.
	 *
	 * @param object $row Queue row with its campaign type and source.
	 * @return string|false Address to use, or false to skip.
	 */
	private static function queue_recheck( $row ) {
		if ( 'past_participant' === $row->email_type ) {
			if ( null === self::$past_cache ) {
				self::$past_cache = array();
				foreach ( self::past_participant_recipients() as $recipient ) {
					self::$past_cache[ strtolower( $recipient['email'] ) ] = $recipient['email'];
				}
			}
			$key = strtolower( (string) $row->recipient_email );
			return isset( self::$past_cache[ $key ] ) ? self::$past_cache[ $key ] : false;
		}
		if ( ( 'new_event' === $row->email_type && $row->source_id && ! self::get_event( (int) $row->source_id ) )
			|| ( 'enquiry_vote' === $row->email_type && ! CEAM_Enquiries::vote_event_is_eligible( (int) $row->source_id ) ) ) {
			return false;
		}
		$user = get_userdata( (int) $row->recipient_user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return false;
		}
		if ( 'ported_members' === $row->email_type ) {
			return get_user_meta( $user->ID, 'ceam_ported_from_peepso', true ) ? $user->user_email : false;
		}
		if ( ! in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true ) || self::announcements_opted_out( $user->ID ) ) {
			return false;
		}
		if ( 'enquiry_vote' === $row->email_type && ! CEAM_Public::user_can_register( $user->ID ) ) {
			return false;
		}
		return $user->user_email;
	}

	/**
	 * Hand over one batch: the scheduled job, and the Mail
	 * queue screen's button for a site with too few visits to
	 * wake WordPress scheduled jobs. Both take exactly the
	 * same path, so the button can never outrun the ceiling.
	 *
	 * The hour is counted again before every message, so
	 * transactional mail sent meanwhile takes the room first.
	 * A row is claimed by a conditional update from queued to
	 * sending inside the database lock, so overlapping jobs
	 * cannot send it twice. A crash after the claim leaves
	 * the row sending and it is never retried by itself: at
	 * most once, with the stuck row shown on the Mail queue
	 * screen for an administrator to mark failed or, knowing
	 * it may duplicate, requeue. Failed rows are finished
	 * too; nothing retries itself. The body is cleared when
	 * a row finishes, so the queue does not become a second
	 * copy of everybody's mail.
	 *
	 * @return array array( handed, failed, skipped, waiting ).
	 */
	public static function process_queue() {
		$result = array( 'handed' => 0, 'failed' => 0, 'skipped' => 0, 'waiting' => 0, 'locked' => 0 );
		if ( ! self::queue_ready() ) {
			return $result;
		}
		if ( ! self::take_queue_lock() ) {
			$result['locked'] = 1;
			return $result;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		for ( $done = 0; $done < self::BATCH_SIZE; $done++ ) {
			if ( self::window_counts()['attempts'] >= self::hourly_limit() ) {
				break;
			}
			$row = $wpdb->get_row( "SELECT q.*, c.email_type, c.source_id FROM {$tables['mail_queue']} q INNER JOIN {$tables['mail_campaigns']} c ON c.id = q.campaign_id WHERE q.status = 'queued' AND c.status = 'active' ORDER BY q.campaign_id ASC, q.id ASC LIMIT 1" );
			if ( ! $row ) {
				break;
			}
			$now     = current_time( 'mysql' );
			$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['mail_queue']} SET status = 'sending', claimed_at = %s WHERE id = %d AND status = 'queued'", $now, $row->id ) );
			if ( 1 !== (int) $claimed ) {
				continue;
			}
			$email = self::queue_recheck( $row );
			if ( false === $email ) {
				$details = __( 'Skipped at send time: the recipient or the event no longer qualifies for this email.', 'cosplay-event-attendees-manager' );
				self::write_log( $row->email_type, (string) $row->recipient_email, (int) $row->recipient_user_id, (string) $row->subject, 'skipped', $details );
				$wpdb->update( $tables['mail_queue'], array( 'status' => 'skipped', 'body' => '', 'details' => $details, 'finished_at' => current_time( 'mysql' ) ), array( 'id' => (int) $row->id, 'status' => 'sending' ) );
				++$result['skipped'];
				continue;
			}
			$sent = self::send( $row->email_type, $email, (int) $row->recipient_user_id, (string) $row->subject, (string) $row->body );
			$wpdb->update( $tables['mail_queue'], array(
				'status'          => $sent ? 'handed_over' : 'failed',
				'recipient_email' => $email,
				'body'            => '',
				'finished_at'     => current_time( 'mysql' ),
			), array( 'id' => (int) $row->id, 'status' => 'sending' ) );
			++$result[ $sent ? 'handed' : 'failed' ];
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$tables['mail_campaigns']} c SET c.status = 'completed', c.updated_at = %s WHERE c.status = 'active' AND NOT EXISTS (SELECT 1 FROM {$tables['mail_queue']} q WHERE q.campaign_id = c.id AND q.status IN ('queued', 'sending'))", current_time( 'mysql' ) ) );
		$result['waiting'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['mail_queue']} q INNER JOIN {$tables['mail_campaigns']} c ON c.id = q.campaign_id WHERE q.status = 'queued' AND c.status = 'active'" );
		self::release_queue_lock();
		return $result;
	}

	/**
	 * An account is deleted: its queued bulk mail is cancelled
	 * and the bodies cleared, rather than waiting to be
	 * skipped. A row already sending is left to the recheck
	 * and the stuck row rule. The mail log stays, as it
	 * always has, until an administrator purges it.
	 *
	 * @param int $user_id Deleted user.
	 * @return void
	 */
	public static function handle_deleted_user( $user_id ) {
		if ( ! self::queue_ready() ) {
			return;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$wpdb->query( $wpdb->prepare( "UPDATE {$tables['mail_queue']} SET status = 'cancelled', body = '', finished_at = %s WHERE recipient_user_id = %d AND status = 'queued'", current_time( 'mysql' ), (int) $user_id ) );
	}

	/**
	 * Addresses from a pasted list: one a line, or separated
	 * by commas, semicolons or spaces, with names and angle
	 * brackets around them where a mail program put them
	 * there. Anything carrying an @ that is not an address is
	 * counted, never guessed at, and a repeated address is
	 * counted once as a duplicate however it was capitalised.
	 *
	 * @param string $text Pasted text.
	 * @return array array( emails, duplicates, invalid ).
	 */
	public static function parse_address_list( $text ) {
		$emails     = array();
		$duplicates = 0;
		$invalid    = 0;
		foreach ( preg_split( '/[\s,;]+/', (string) $text ) as $token ) {
			$token = trim( $token, "<>()[]\"':" );
			if ( '' === $token || false === strpos( $token, '@' ) ) {
				continue;
			}
			$token = rtrim( $token, '.' );
			if ( ! is_email( $token ) ) {
				++$invalid;
				continue;
			}
			$key = strtolower( $token );
			if ( isset( $emails[ $key ] ) ) {
				++$duplicates;
			} else {
				$emails[ $key ] = $token;
			}
		}
		return array( 'emails' => $emails, 'duplicates' => $duplicates, 'invalid' => $invalid );
	}

	/**
	 * A pasted rejected list against the live records. Matched
	 * means a qualifying past participant with an invitation
	 * in the mail log and nothing already queued: only those
	 * can be marked rejected and requeued. Somebody who has
	 * since registered, somebody already queued, and an
	 * address CEAM does not know or never invited are each
	 * counted apart and never emailed from this route.
	 *
	 * @param array $emails Normalised address => address.
	 * @return array Buckets, matched holding recipient rows.
	 */
	private static function classify_rejected( $emails ) {
		$by_email = array();
		foreach ( self::past_participant_recipients() as $recipient ) {
			$by_email[ strtolower( $recipient['email'] ) ] = $recipient;
		}
		$out = array( 'matched' => array(), 'registered' => 0, 'queued' => 0, 'unmatched' => 0 );
		foreach ( $emails as $key => $email ) {
			if ( isset( $by_email[ $key ] ) && $by_email[ $key ]['queued'] ) {
				++$out['queued'];
			} elseif ( isset( $by_email[ $key ] ) && $by_email[ $key ]['ever_handed'] ) {
				$out['matched'][ $key ] = $by_email[ $key ];
			} elseif ( email_exists( $email ) ) {
				++$out['registered'];
			} else {
				++$out['unmatched'];
			}
		}
		return $out;
	}

	// ---------------------------------------------------------------
	// Placeholders and shared lookups
	// ---------------------------------------------------------------

	/**
	 * Placeholders every email can fill.
	 *
	 * @param WP_User|false $user Recipient (false when unknown).
	 * @return array Placeholder => value.
	 */
	private static function common_placeholders( $user ) {
		return array(
			'{member_name}' => $user ? $user->display_name : '',
			'{site_name}'   => (string) get_bloginfo( 'name' ),
			'{site_url}'    => home_url( '/' ),
		);
	}

	/**
	 * URL of the member page carrying a shortcode, falling back to
	 * the home page when the page cannot be found.
	 *
	 * @param string $shortcode Shortcode tag (without brackets).
	 * @return string
	 */
	private static function page_link( $shortcode ) {
		$url = CEAM_Login_Box::page_url_for_shortcode( $shortcode );
		return $url ? $url : home_url( '/' );
	}

	/**
	 * The site's registration page URL (0.31.0): the WordPress
	 * registration form, built the core way. Used by the
	 * past-participant invitation, whose recipients have no
	 * account yet - the plugin has no registration page of its
	 * own to link to.
	 *
	 * @return string
	 */
	private static function register_link() {
		return wp_registration_url();
	}

	/**
	 * Load an event row.
	 *
	 * @param int $event_id Event ID.
	 * @return object|null
	 */
	private static function get_event( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) );
	}

	/**
	 * An event's dates as plain text for an email body: one date,
	 * or "start to end" when the event runs over several days.
	 *
	 * @param object|null $event Event row.
	 * @return string
	 */
	private static function event_dates_text( $event ) {
		if ( ! $event || empty( $event->start_date ) ) {
			return '';
		}
		$format = get_option( 'date_format' );
		$start  = date_i18n( $format, strtotime( $event->start_date . ' 12:00:00' ) );
		if ( ! empty( $event->end_date ) && $event->end_date !== $event->start_date ) {
			return $start . ' to ' . date_i18n( $format, strtotime( $event->end_date . ' 12:00:00' ) );
		}
		return $start;
	}

	/**
	 * Add the safe placeholder aliases (0.73.1).
	 *
	 * A live past-participant template was edited to use
	 * {register_url} where the code only replaced
	 * {register_link}, so the placeholder would have been sent
	 * as typed. The audit of every template found one pattern
	 * that is always unambiguous: a placeholder whose value is
	 * an address can plausibly be spelled ending in _link or
	 * _url, and both spellings mean the same address. So where
	 * a send supplies one spelling, the other is filled from
	 * it: register, login, profile, my_registrations,
	 * registration, verification and coming_up, plus
	 * {site_link} from {site_url}. Nothing else is aliased.
	 * Names, dates, statuses, notes and references keep one
	 * spelling only, because a guessed alias there could mean
	 * a different person or a different thing, and an alias is
	 * only ever added where the send already supplies the
	 * value, so no template gains data its email never had.
	 * Stored templates are not read, rewritten or migrated.
	 *
	 * @param array $placeholders Placeholder => value.
	 * @return array Placeholder => value, aliases added.
	 */
	private static function placeholder_aliases( $placeholders ) {
		$stems = array( 'register', 'login', 'profile', 'my_registrations', 'registration', 'verification', 'coming_up', 'site' );
		foreach ( $stems as $stem ) {
			$link = '{' . $stem . '_link}';
			$url  = '{' . $stem . '_url}';
			if ( isset( $placeholders[ $link ] ) && ! isset( $placeholders[ $url ] ) ) {
				$placeholders[ $url ] = $placeholders[ $link ];
			} elseif ( isset( $placeholders[ $url ] ) && ! isset( $placeholders[ $link ] ) ) {
				$placeholders[ $link ] = $placeholders[ $url ];
			}
		}
		return $placeholders;
	}

	/**
	 * Render a template with its placeholders replaced.
	 * Public since 0.54.0 so CEAM_Enquiries renders its
	 * templates through this one path.
	 *
	 * @param string $key          Template key.
	 * @param array  $placeholders Placeholder => value.
	 * @return array array( subject, body ).
	 */
	public static function render_template( $key, $placeholders ) {
		$template     = self::get_template( $key );
		$placeholders = self::placeholder_aliases( $placeholders );
		return array(
			strtr( $template['subject'], $placeholders ),
			strtr( $template['body'], $placeholders ),
		);
	}

	// ---------------------------------------------------------------
	// Trigger notifications (called from the flow that changed)
	// ---------------------------------------------------------------

	/**
	 * Q2: an administrator changed a registration's status.
	 *
	 * Called from CEAM_Registration_Admin::save() (status changed
	 * on the edit screen), approve() and withdraw(), always after
	 * the change has committed.
	 *
	 * @param int    $user_id    Member's user ID.
	 * @param int    $event_id   Event ID.
	 * @param string $new_status New registration status.
	 * @return bool|null Null where the type is switched off
	 *                   (0.85.0), otherwise whether the mail
	 *                   system accepted the message. Callers
	 *                   that ignore the result are unchanged.
	 */
	public static function notify_registration_status( $user_id, $event_id, $new_status ) {
		if ( ! self::type_enabled( 'registration_status' ) ) {
			return null;
		}
		$event        = self::get_event( $event_id );
		$placeholders = self::common_placeholders( get_userdata( $user_id ) ) + array(
			'{event_name}'          => $event ? $event->title : '',
			'{event_dates}'         => self::event_dates_text( $event ),
			'{registration_status}' => CEAM_Registration_Views::status_label( $new_status ),
			'{my_registrations_link}' => self::page_link( 'ceam_my_registrations' ),
		);
		list( $subject, $body ) = self::render_template( 'registration_status', $placeholders );
		return self::send_to_user( 'registration_status', $user_id, $subject, $body );
	}

	/**
	 * Q3: a member registered, amended or withdrew.
	 *
	 * Called from CEAM_Public::handle_registration() after the
	 * save commits (actions 'registered' and 'amended'), and from
	 * CEAM_Registration_Views::handle_withdrawal() after the
	 * withdrawal commits (action 'withdrawn').
	 *
	 * @param int    $user_id  Member's user ID.
	 * @param int    $event_id Event ID.
	 * @param string $action   registered, amended or withdrawn.
	 * @return void
	 */
	public static function notify_admin_registration( $user_id, $event_id, $action ) {
		if ( ! self::type_enabled( 'registration_admin' ) ) {
			return;
		}
		$user  = get_userdata( $user_id );
		$event = self::get_event( $event_id );
		$verbs = array(
			'registered' => __( 'registered for', 'cosplay-event-attendees-manager' ),
			'amended'    => __( 'amended their registration for', 'cosplay-event-attendees-manager' ),
			'withdrawn'  => __( 'withdrew from', 'cosplay-event-attendees-manager' ),
		);
		$verb        = isset( $verbs[ $action ] ) ? $verbs[ $action ] : $verbs['registered'];
		$member_name = $user ? $user->display_name : sprintf( __( 'User %d', 'cosplay-event-attendees-manager' ), $user_id );
		$event_name  = $event ? $event->title : sprintf( __( 'Event %d', 'cosplay-event-attendees-manager' ), $event_id );
		$subject     = sprintf(
			/* translators: 1: site name, 2: member name, 3: what they did, 4: event name. */
			__( '[%1$s] %2$s %3$s %4$s', 'cosplay-event-attendees-manager' ),
			(string) get_bloginfo( 'name' ),
			$member_name,
			$verb,
			$event_name
		);
		$lines = array(
			sprintf( __( '%s (%s) %s %s.', 'cosplay-event-attendees-manager' ), $member_name, $user ? $user->user_email : '', $verb, $event_name ),
			'',
			sprintf( __( 'Event dates: %s', 'cosplay-event-attendees-manager' ), self::event_dates_text( $event ) ),
			sprintf( __( 'Review registrations: %s', 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-registrations' ) ),
		);
		self::send( 'registration_admin', self::get_admin_recipient(), 0, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Q4: a new member's account was approved or declined.
	 *
	 * Called from CEAM_Onboarding::handle_approve() and
	 * handle_decline() after the decision has been recorded.
	 *
	 * @param int    $user_id  New member's user ID.
	 * @param string $decision approved or declined.
	 * @return bool|null Null where the type is switched off
	 *                   (0.85.0), otherwise whether the mail
	 *                   system accepted the message. Callers
	 *                   that ignore the result are unchanged.
	 */
	public static function notify_membership_decision( $user_id, $decision ) {
		if ( ! self::type_enabled( 'membership_decision' ) ) {
			return null;
		}
		$key          = 'approved' === $decision ? 'membership_approved' : 'membership_declined';
		$placeholders = self::common_placeholders( get_userdata( $user_id ) ) + array(
			'{login_link}'   => self::page_link( 'ceam_login' ),
			'{profile_link}' => self::page_link( 'ceam_member_profile' ),
		);
		list( $subject, $body ) = self::render_template( $key, $placeholders );
		return self::send_to_user( $key, $user_id, $subject, $body );
	}

	/**
	 * Q5: a character proposal was decided.
	 *
	 * Called from CEAM_Character_Proposals::moderate() after the
	 * decision has been saved.
	 *
	 * @param int    $user_id       Proposer's user ID.
	 * @param string $character_name Character the decision is about.
	 * @param string $outcome       Outcome wording for {proposal_outcome}.
	 * @param string $admin_notes   The moderation notes (may be '').
	 * @return bool|null Null where the type is switched off
	 *                   (0.85.0), otherwise whether the mail
	 *                   system accepted the message. Callers
	 *                   that ignore the result are unchanged.
	 */
	public static function notify_proposal_outcome( $user_id, $character_name, $outcome, $admin_notes ) {
		if ( ! self::type_enabled( 'proposal_outcome' ) ) {
			return null;
		}
		$placeholders = self::common_placeholders( get_userdata( $user_id ) ) + array(
			'{character_name}'  => $character_name,
			'{proposal_outcome}' => $outcome,
			'{admin_notes}'     => '' !== trim( (string) $admin_notes ) ? (string) $admin_notes : __( 'No notes were added.', 'cosplay-event-attendees-manager' ),
		);
		list( $subject, $body ) = self::render_template( 'proposal_outcome', $placeholders );
		return self::send_to_user( 'proposal_outcome', $user_id, $subject, $body );
	}

	/**
	 * Q6: a member submitted a new character proposal.
	 *
	 * Called from CEAM_Character_Proposals::submit() after the
	 * proposal has been saved.
	 *
	 * @param int    $user_id       Proposer's user ID.
	 * @param string $character_name Proposed character name.
	 * @param string $franchise     Proposed franchise/theme (may be '').
	 * @return void
	 */
	public static function notify_admin_proposal( $user_id, $character_name, $franchise ) {
		if ( ! self::type_enabled( 'proposal_admin' ) ) {
			return;
		}
		$user    = get_userdata( $user_id );
		$subject = sprintf(
			/* translators: 1: site name, 2: character name. */
			__( '[%1$s] New character proposal: %2$s', 'cosplay-event-attendees-manager' ),
			(string) get_bloginfo( 'name' ),
			$character_name
		);
		$lines = array(
			sprintf(
				/* translators: 1: member name, 2: member email. */
				__( '%1$s (%2$s) has proposed a new character for the catalogue.', 'cosplay-event-attendees-manager' ),
				$user ? $user->display_name : sprintf( __( 'User %d', 'cosplay-event-attendees-manager' ), $user_id ),
				$user ? $user->user_email : ''
			),
			'',
			sprintf( __( 'Character: %s', 'cosplay-event-attendees-manager' ), $character_name ),
			sprintf( __( 'Franchise / theme: %s', 'cosplay-event-attendees-manager' ), '' !== $franchise ? $franchise : __( 'Not given', 'cosplay-event-attendees-manager' ) ),
			'',
			sprintf( __( 'Review proposals: %s', 'cosplay-event-attendees-manager' ), admin_url( 'admin.php?page=ceam-proposals' ) ),
		);
		self::send( 'proposal_admin', self::get_admin_recipient(), 0, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Automatic new-event email (Simon's addition, 2026-12-07).
	 *
	 * Called from CEAM_Event_Admin::save_event() after - and only
	 * after - a brand-new event has been inserted. Edits to an
	 * existing event never reach this. Behind its own toggle,
	 * which defaults OFF.
	 *
	 * @param int $event_id New event ID.
	 * @return void
	 */
	public static function notify_new_event( $event_id ) {
		if ( ! self::type_enabled( 'new_event' ) ) {
			return;
		}
		$event = self::get_event( $event_id );
		if ( ! $event ) {
			return;
		}
		// 0.78.0: a list, so it is queued like every other
		// bulk send, even though nobody pressed a button. A
		// queue failure is logged rather than sent at once.
		$queued = self::broadcast( 'new_event', 'new_event', array(
			'{event_name}'       => $event->title,
			'{event_dates}'      => self::event_dates_text( $event ),
			'{registration_link}' => self::page_link( 'ceam_event_registration' ),
		), (int) $event->id, sprintf( /* translators: %s: event name. */ __( 'Automatic new-event email: %s', 'cosplay-event-attendees-manager' ), $event->title ) );
		if ( false === $queued ) {
			self::write_log( 'new_event', '', 0, (string) $event->title, 'skipped', CEAM_Faults::tag( 'CEAM-MAIL-012', __( 'The bulk email could not be queued, so nothing was sent. CEAM never falls back to sending a list all at once. Check the database and the error log, then try again.', 'cosplay-event-attendees-manager' ) ) );
		}
	}

	// ---------------------------------------------------------------
	// Manual event mailshot (0.32.0): the Events screen buttons
	// ---------------------------------------------------------------

	/**
	 * Every event's latest manual mailshot, keyed by event ID
	 * (0.32.0). Held in a single option, the same option-held
	 * pattern as the template change log: one small record per
	 * event does not need its own table, and the events table
	 * keeps its 0.9.0 shape.
	 *
	 * @return array Event ID => array( sent_at, count, by ).
	 */
	public static function get_event_mailshot_records() {
		$records = get_option( self::MAILSHOT_RECORDS_OPTION, array() );
		return is_array( $records ) ? $records : array();
	}

	/**
	 * One event's latest manual mailshot, or null when the event
	 * has never been mailshotted (0.32.0).
	 *
	 * @param int $event_id Event ID.
	 * @return array|null array( sent_at, count, by ).
	 */
	public static function get_event_mailshot_record( $event_id ) {
		$records  = self::get_event_mailshot_records();
		$event_id = (int) $event_id;
		return isset( $records[ $event_id ] ) && is_array( $records[ $event_id ] ) ? $records[ $event_id ] : null;
	}

	/**
	 * Record an event's latest manual mailshot (0.32.0),
	 * replacing any earlier record for the event: the Events
	 * list indicator always shows the most recent send.
	 *
	 * @param int $event_id Event ID.
	 * @param int $count    Recipients queued (0.78.0).
	 * @return void
	 */
	private static function record_event_mailshot( $event_id, $count ) {
		$records                    = self::get_event_mailshot_records();
		$records[ (int) $event_id ] = array(
			'sent_at' => current_time( 'mysql' ),
			'count'   => (int) $count,
			'by'      => get_current_user_id(),
			'queued'  => true,
		);
		update_option( self::MAILSHOT_RECORDS_OPTION, $records );
	}

	/**
	 * The manual event mailshot (0.32.0, Simon's decision,
	 * 2026-12-09): the Events screen's Mailshot button.
	 *
	 * This deliberately does NOT consult the 'new_event' type
	 * toggle. That toggle governs only the automatic email in
	 * notify_new_event() above, and it defaults off because the
	 * owner chose the manual button as the mechanism: a mailshot
	 * goes out when, and only when, an administrator presses
	 * the button for that event. The send itself is the same
	 * broadcast as the automatic one - same 'new_event'
	 * template, same audience (all CA Members minus the
	 * announcement opt-outs), same Mail log type - and the send
	 * is recorded against the event for the list's indicator.
	 * Re-sending is allowed; the record is replaced each time.
	 *
	 * @param int $event_id Event ID.
	 * @return int|false|null Recipients queued (0.78.0); 0 when
	 *                  the broadcast audience is empty (nothing
	 *                  is queued and no record is written);
	 *                  false where the queue refused; null
	 *                  when the event does not exist.
	 */
	public static function send_event_mailshot( $event_id ) {
		$event = self::get_event( $event_id );
		if ( ! $event ) {
			return null;
		}
		if ( ! self::broadcast_recipients() ) {
			return 0;
		}
		$sent = self::broadcast( 'new_event', 'new_event', array(
			'{event_name}'        => $event->title,
			'{event_dates}'       => self::event_dates_text( $event ),
			'{registration_link}' => self::page_link( 'ceam_event_registration' ),
		), (int) $event->id, sprintf( /* translators: %s: event name. */ __( 'Event mailshot: %s', 'cosplay-event-attendees-manager' ), $event->title ) );
		if ( false === $sent ) {
			return false;
		}
		self::record_event_mailshot( (int) $event->id, $sent );
		return $sent;
	}

	/**
	 * The test mailshot (0.32.0): the same 'new_event' rendering
	 * as a real mailshot for the event, sent to the admin
	 * recipient ONLY, so the owner can preview a mailshot in
	 * his own inbox before the real send - and so a mailshot
	 * can be checked end to end without ever emailing the
	 * membership. The {member_name} is the acting
	 * administrator's, as the preview's reader.
	 *
	 * Logged under the 'new_event' type like the real send,
	 * with the subject prefixed "[Test]" - the log stores the
	 * subject, so the prefix is what marks the row as a test
	 * there, the same labelling trick as the plugin's test
	 * email; the template itself is unchanged. A test send
	 * NEVER writes the event's mailshot record: only a real
	 * mailshot moves the Events list indicator.
	 *
	 * @param int $event_id Event ID.
	 * @return bool|null True when wp_mail() accepted the
	 *                   message; false when it refused; null
	 *                   when the event does not exist.
	 */
	public static function send_event_mailshot_test( $event_id ) {
		$event = self::get_event( $event_id );
		if ( ! $event ) {
			return null;
		}
		$placeholders = self::common_placeholders( wp_get_current_user() ) + array(
			'{event_name}'        => $event->title,
			'{event_dates}'       => self::event_dates_text( $event ),
			'{registration_link}' => self::page_link( 'ceam_event_registration' ),
		);
		list( $subject, $body ) = self::render_template( 'new_event', $placeholders );
		$subject = sprintf(
			/* translators: %s: the new-event email's subject line. */
			__( '[Test] %s', 'cosplay-event-attendees-manager' ),
			$subject
		);
		return self::send( 'new_event', self::get_admin_recipient(), 0, $subject, $body );
	}

	// ---------------------------------------------------------------
	// Broadcasts: announcements and the new-event email
	// ---------------------------------------------------------------

	/**
	 * Whether a member has opted out of announcement emails
	 * (Q10 - the checkbox on My Profile). Transactional emails
	 * (registration status, decisions, proposal outcomes) are
	 * not affected by the opt-out and always send.
	 *
	 * @param int $user_id Member's user ID.
	 * @return bool
	 */
	public static function announcements_opted_out( $user_id ) {
		return '1' === (string) get_user_meta( $user_id, self::OPT_OUT_META, true );
	}

	/**
	 * All CA Members who would receive a broadcast: every holder
	 * of the CA Member role, minus the opt-outs.
	 *
	 * @return WP_User[]
	 */
	public static function broadcast_recipients() {
		$members    = get_users( array(
			'role'    => CEAM_Onboarding::MEMBER_ROLE,
			'orderby' => 'display_name',
			'order'   => 'ASC',
		) );
		$recipients = array();
		foreach ( (array) $members as $member ) {
			if ( ! self::announcements_opted_out( $member->ID ) ) {
				$recipients[] = $member;
			}
		}
		return $recipients;
	}

	/**
	 * Announcement audience choices, in screen order. The
	 * first entry is the default and preserves the original
	 * Announcements behaviour.
	 *
	 * @return array Audience key => screen label.
	 */
	public static function announcement_audiences() {
		return array(
			'all'          => __( 'All members', 'cosplay-event-attendees-manager' ),
			'no_profile'   => __( 'Members without a profile', 'cosplay-event-attendees-manager' ),
			'with_profile' => __( 'Members with a profile', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Whether a value names one of the announcement audiences.
	 *
	 * @param mixed $audience Submitted or supplied audience.
	 * @return bool
	 */
	public static function announcement_audience_is_valid( $audience ) {
		return is_string( $audience ) && isset( self::announcement_audiences()[ $audience ] );
	}

	/**
	 * Plain wording for an audience in a campaign label.
	 *
	 * @param string $audience Audience key.
	 * @return string Label suffix wording, or an empty string
	 *                for an unrecognised audience.
	 */
	public static function announcement_audience_label( $audience ) {
		$labels = array(
			'all'          => __( 'all members', 'cosplay-event-attendees-manager' ),
			'no_profile'   => __( 'members without a profile', 'cosplay-event-attendees-manager' ),
			'with_profile' => __( 'members with a profile', 'cosplay-event-attendees-manager' ),
		);
		return isset( $labels[ $audience ] ) ? $labels[ $audience ] : '';
	}

	/**
	 * The sendable recipients for one announcement audience.
	 * Every audience starts from broadcast_recipients(), so
	 * the CA Member role and announcement opt out rules are
	 * identical in each one. The two targeted audiences are
	 * then split by CEAM_Members::member_ids_with_profile(),
	 * the shared profile test behind the member counts.
	 *
	 * @param string $audience Audience key.
	 * @return WP_User[]|false Recipients, or false for an
	 *                         unrecognised audience.
	 */
	public static function announcement_recipients( $audience = 'all' ) {
		if ( ! self::announcement_audience_is_valid( $audience ) ) {
			return false;
		}
		$recipients = self::broadcast_recipients();
		if ( 'all' === $audience ) {
			return $recipients;
		}
		$with_profile = array();
		foreach ( CEAM_Members::member_ids_with_profile() as $user_id ) {
			$with_profile[ (int) $user_id ] = true;
		}
		$targeted = array();
		foreach ( $recipients as $member ) {
			$has_profile = isset( $with_profile[ (int) $member->ID ] );
			if ( ( 'with_profile' === $audience && $has_profile ) || ( 'no_profile' === $audience && ! $has_profile ) ) {
				$targeted[] = $member;
			}
		}
		return $targeted;
	}

	/**
	 * Send a templated broadcast to every broadcast recipient,
	 * one email (and one log row) per member, with {member_name}
	 * filled per recipient.
	 *
	 * @param string $log_type          Log type key.
	 * @param string $template_key      Template key.
	 * @param array  $extra_placeholders Placeholders beyond the common set.
	 * @return int|false Recipients queued (0.78.0), or false where nothing could be queued.
	 */
	public static function broadcast( $log_type, $template_key, $extra_placeholders = array(), $source_id = 0, $label = '' ) {
		$items = array();
		foreach ( self::broadcast_recipients() as $user ) {
			$placeholders = self::common_placeholders( $user ) + $extra_placeholders;
			list( $subject, $body ) = self::render_template( $template_key, $placeholders );
			$items[] = array( 'user_id' => (int) $user->ID, 'email' => $user->user_email, 'subject' => $subject, 'body' => $body );
		}
		return self::queue_campaign( $log_type, $label ? $label : $log_type, $source_id, $items );
	}

	/**
	 * Send an admin-composed announcement (subject/body as typed
	 * on the Announcements screen) to one announcement audience.
	 * {member_name}, {site_name} and {site_url} are replaced per
	 * recipient. An unrecognised audience queues nothing.
	 *
	 * @param string $subject  Subject as typed.
	 * @param string $body     Body as typed.
	 * @param string $audience Audience key.
	 * @return int|false Recipients queued (0.78.0), or false where nothing could be queued.
	 */
	public static function send_announcement( $subject, $body, $audience = 'all' ) {
		$recipients = self::announcement_recipients( $audience );
		if ( false === $recipients ) {
			return false;
		}
		$items = array();
		foreach ( $recipients as $user ) {
			$placeholders = self::placeholder_aliases( self::common_placeholders( $user ) );
			$items[]      = array( 'user_id' => (int) $user->ID, 'email' => $user->user_email, 'subject' => strtr( $subject, $placeholders ), 'body' => strtr( $body, $placeholders ) );
		}
		$label = sprintf(
			/* translators: 1: announcement subject, 2: audience wording. */
			__( 'Announcement: %1$s (Audience: %2$s)', 'cosplay-event-attendees-manager' ),
			$subject,
			self::announcement_audience_label( $audience )
		);
		return self::queue_campaign( 'announcement', $label, 0, $items );
	}

	// ---------------------------------------------------------------
	// Ported members one-off email (Member onboarding button)
	// ---------------------------------------------------------------

	/**
	 * The users the Peepso port imported.
	 *
	 * The port records each import two ways: a row in the
	 * ceam_peepso_port_log option (which only ever holds the LAST
	 * run) and the ceam_ported_from_peepso user meta, which it
	 * sets on every imported user and itself uses to skip people
	 * already ported. The meta is the durable record across runs,
	 * so the recipient list is built from it: exactly the users
	 * the port imported.
	 *
	 * @return int[] User IDs.
	 */
	public static function ported_member_ids() {
		return array_map( 'intval', (array) get_users( array(
			'meta_key' => 'ceam_ported_from_peepso',
			'fields'   => 'ID',
			'number'   => 0,
			'orderby'  => 'display_name',
			'order'    => 'ASC',
		) ) );
	}

	/**
	 * Send the ported-members email to every ported member and
	 * record the send (option timestamp + the log rows written by
	 * send()). Called only from the onboarding button handler -
	 * never automatically.
	 *
	 * @return int|false Recipients queued (0.78.0), or false where nothing could be queued.
	 */
	public static function send_ported_members_email() {
		$items = array();
		foreach ( self::ported_member_ids() as $user_id ) {
			$user         = get_userdata( $user_id );
			$placeholders = self::common_placeholders( $user ) + array(
				'{login_link}'   => self::page_link( 'ceam_login' ),
				'{profile_link}' => self::page_link( 'ceam_member_profile' ),
			);
			list( $subject, $body ) = self::render_template( 'ported_members', $placeholders );
			$items[] = array( 'user_id' => (int) $user_id, 'email' => $user ? $user->user_email : '', 'subject' => $subject, 'body' => $body );
		}
		$queued = self::queue_campaign( 'ported_members', __( 'Ported members one-off email', 'cosplay-event-attendees-manager' ), 0, $items );
		if ( false === $queued ) {
			return false;
		}
		update_option( self::PORTED_SENT_OPTION, array(
			'sent_at' => current_time( 'mysql' ),
			'count'   => $queued,
			'by'      => get_current_user_id(),
			'queued'  => true,
		) );
		return $queued;
	}

	// ---------------------------------------------------------------
	// Email templates screen (0.31.0): editor, change log, resets
	// ---------------------------------------------------------------

	/**
	 * The template change log (0.31.0): every save and reset on
	 * the Email templates screen appends one entry - which
	 * template, who did it, when, and which fields changed.
	 * Held in a single option, oldest first, capped at the
	 * latest TPL_CHANGELOG_LIMIT entries: a settings audit
	 * trail does not need its own table.
	 *
	 * @return array List of entries (template, user_id, user_name, time, fields).
	 */
	public static function get_template_changelog() {
		$log = get_option( self::TPL_CHANGELOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Append one entry to the template change log.
	 *
	 * @param string   $key    Template key.
	 * @param string[] $fields What changed: 'subject', 'body' and/or 'reset'.
	 * @return void
	 */
	private static function log_template_change( $key, $fields ) {
		$user = wp_get_current_user();
		$log  = self::get_template_changelog();
		$log[] = array(
			'template'  => $key,
			'user_id'   => $user ? (int) $user->ID : 0,
			'user_name' => $user ? $user->display_name : '',
			'time'      => current_time( 'mysql' ),
			'fields'    => array_values( (array) $fields ),
		);
		if ( count( $log ) > self::TPL_CHANGELOG_LIMIT ) {
			$log = array_slice( $log, -self::TPL_CHANGELOG_LIMIT );
		}
		update_option( self::TPL_CHANGELOG_OPTION, $log );
	}

	/**
	 * Save one template from the Email templates screen.
	 *
	 * Writes the same ceam_mail_tpl_<key>_subject/_body options
	 * the Settings screen used to write, sanitised here because
	 * the templates are no longer Settings API fields - so every
	 * existing send picks the edits up with no change to the
	 * send paths. The change is recorded in the change log with
	 * the fields that actually changed.
	 *
	 * @return void
	 */
	public function handle_template_save() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_save_email_template' );
		$key         = isset( $_POST['ceam_template_key'] ) ? sanitize_key( wp_unslash( $_POST['ceam_template_key'] ) ) : '';
		$definitions = self::get_template_definitions();
		$base        = admin_url( 'admin.php?page=ceam-email-templates' );
		if ( ! isset( $definitions[ $key ] ) ) {
			wp_safe_redirect( add_query_arg( 'ceam_tpl_notice', 'error', $base ) );
			exit;
		}
		$subject = isset( $_POST['ceam_tpl_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_tpl_subject'] ) ) : '';
		$body    = isset( $_POST['ceam_tpl_body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ceam_tpl_body'] ) ) : '';
		$changed = array();
		if ( $subject !== (string) get_option( 'ceam_mail_tpl_' . $key . '_subject', '' ) ) {
			$changed[] = 'subject';
		}
		if ( $body !== (string) get_option( 'ceam_mail_tpl_' . $key . '_body', '' ) ) {
			$changed[] = 'body';
		}
		update_option( 'ceam_mail_tpl_' . $key . '_subject', $subject );
		update_option( 'ceam_mail_tpl_' . $key . '_body', $body );
		self::log_template_change( $key, $changed );
		wp_safe_redirect( add_query_arg( array( 'ceam_template' => $key, 'ceam_tpl_notice' => 'saved' ), $base ) );
		exit;
	}

	/**
	 * Reset one template to its default wording: delete the
	 * stored options, so get_template() falls back to the
	 * definition. Recorded in the change log as a reset.
	 *
	 * @return void
	 */
	public function handle_template_reset() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_reset_email_template' );
		$key         = isset( $_POST['ceam_template_key'] ) ? sanitize_key( wp_unslash( $_POST['ceam_template_key'] ) ) : '';
		$definitions = self::get_template_definitions();
		$base        = admin_url( 'admin.php?page=ceam-email-templates' );
		if ( ! isset( $definitions[ $key ] ) ) {
			wp_safe_redirect( add_query_arg( 'ceam_tpl_notice', 'error', $base ) );
			exit;
		}
		delete_option( 'ceam_mail_tpl_' . $key . '_subject' );
		delete_option( 'ceam_mail_tpl_' . $key . '_body' );
		self::log_template_change( $key, array( 'reset' ) );
		wp_safe_redirect( add_query_arg( array( 'ceam_template' => $key, 'ceam_tpl_notice' => 'reset' ), $base ) );
		exit;
	}

	// ---------------------------------------------------------------
	// Past participant invitations (0.31.0): manual sends only
	// ---------------------------------------------------------------

	/**
	 * The people the past-participant invitation can be sent
	 * to: imported history entries carrying an email address
	 * who are not members. Not a member means both halves of
	 * the rule: the entry is not assigned to an account
	 * (user_id = 0), and no WordPress account exists with that
	 * email address. Entries are grouped by email address - one
	 * recipient per person, with every year they took part.
	 *
	 * Since 0.73.1 each recipient also carries what the CEAM
	 * mail log knows and any check-before-sending warnings,
	 * so the panel and the send handler read one list. The
	 * qualifying rule itself is unchanged: already invited
	 * people still qualify, because an administrator may
	 * deliberately tick one by hand, and a warning never
	 * removes, merges or corrects anybody.
	 *
	 * @return array List of array( name, email, years,
	 *               invited_at, failed_at, name_count,
	 *               suspicious, warnings ).
	 */
	public static function past_participant_recipients() {
		global $wpdb;
		$tables     = CEAM_Database::get_table_names();
		$rows       = $wpdb->get_results( "SELECT person_name, email, entry_year FROM {$tables['history']} WHERE user_id = 0 AND TRIM(email) <> '' ORDER BY person_name ASC, entry_year ASC" );
		$recipients = array();
		foreach ( (array) $rows as $row ) {
			$email = sanitize_email( trim( (string) $row->email ) );
			if ( '' === $email || ! is_email( $email ) ) {
				continue;
			}
			$key = strtolower( $email );
			if ( ! isset( $recipients[ $key ] ) ) {
				$recipients[ $key ] = array(
					'name'  => (string) $row->person_name,
					'email' => $email,
					'years' => array(),
				);
			}
			$year = (int) $row->entry_year;
			if ( $year && ! in_array( $year, $recipients[ $key ]['years'], true ) ) {
				$recipients[ $key ]['years'][] = $year;
			}
		}
		foreach ( array_keys( $recipients ) as $key ) {
			if ( email_exists( $recipients[ $key ]['email'] ) ) {
				unset( $recipients[ $key ] );
			}
		}
		// 0.73.1: repeated exact names. Exact means the same
		// name once case and repeated spaces are set aside,
		// never a fuzzy match: two different people can share
		// a name, and one person can be in the history under
		// two addresses, so this is a check for a person to
		// make, not a merge for the plugin to guess at.
		$name_counts = array();
		foreach ( $recipients as $recipient ) {
			$name_key = self::past_participant_name_key( $recipient['name'] );
			if ( '' !== $name_key ) {
				$name_counts[ $name_key ] = isset( $name_counts[ $name_key ] ) ? $name_counts[ $name_key ] + 1 : 1;
			}
		}
		$log    = self::past_participant_mail_log();
		$queued = self::past_participant_queued();
		foreach ( $recipients as $key => $recipient ) {
			$name_key   = self::past_participant_name_key( $recipient['name'] );
			$name_count = '' !== $name_key && isset( $name_counts[ $name_key ] ) ? $name_counts[ $name_key ] : 1;
			$warnings   = array();
			if ( $name_count > 1 ) {
				$warnings[] = sprintf(
					/* translators: %d: how many addresses in the list carry this exact name. */
					__( 'Same exact name as another address in this list (%d addresses in all). It may be one person with two addresses, or two people who share a name.', 'cosplay-event-attendees-manager' ),
					$name_count
				);
			}
			$suspicious                        = self::suspicious_email_warnings( $recipient['email'] );
			$recipients[ $key ]['invited_at']  = isset( $log[ $key ]['sent'] ) ? $log[ $key ]['sent'] : '';
			$recipients[ $key ]['failed_at']   = isset( $log[ $key ]['failed'] ) ? $log[ $key ]['failed'] : '';
			$recipients[ $key ]['rejected_at'] = isset( $log[ $key ]['rejected'] ) ? $log[ $key ]['rejected'] : '';
			$recipients[ $key ]['ever_handed'] = ! empty( $log[ $key ]['ever_handed'] );
			$recipients[ $key ]['queued']      = isset( $queued[ $key ] );
			$recipients[ $key ]['name_count']  = $name_count;
			$recipients[ $key ]['suspicious']  = ! empty( $suspicious );
			$recipients[ $key ]['warnings']    = array_merge( $warnings, $suspicious );
		}
		return array_values( $recipients );
	}

	/**
	 * A name reduced for the repeated exact name check
	 * (0.73.1): trimmed, repeated spaces collapsed, case set
	 * aside. Punctuation and spelling still count, so a near
	 * duplicate is never reported as an exact one.
	 *
	 * @param string $name Name from a history entry.
	 * @return string
	 */
	private static function past_participant_name_key( $name ) {
		$name = trim( preg_replace( '/\s+/', ' ', (string) $name ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
	}

	/**
	 * What the CEAM mail log knows about past-participant
	 * invitations (0.73.1), by normalised address.
	 *
	 * Only this email type is read, and the two statuses are
	 * kept apart on purpose. 'sent' means wp_mail() accepted
	 * the invitation, so that address counts as already
	 * invited and stays out of Select all. 'failed' means
	 * WordPress could not hand the message to the mail system
	 * at all, so nobody was invited: the attempt is shown,
	 * but it never suppresses a later send. 'skipped' rows
	 * carry no valid address to match and are not read. The
	 * latest row of each status wins. sent_at is written with
	 * current_time( 'mysql' ), the site timezone, so it is
	 * displayed as that local date and never converted. The
	 * log is the whole record: purging a past-participant row
	 * on the Mail log screen removes that invitation from
	 * this check, which the panel and Admin Help say plainly.
	 *
	 * @return array Normalised email => array( sent, failed ).
	 */
	private static function past_participant_mail_log() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		// 0.78.0: read in log order, because the story is the
		// order. Handed over (older sent rows included) means
		// invited, a later rejected row means the host
		// discarded it and they were not invited after all,
		// and a still later hand over invites them again.
		// Failed never suppresses anything and never erases an
		// invitation. Queued is not in the log at all: it is
		// read from the queue, below.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT recipient_email, status, sent_at FROM {$tables['mail_log']} WHERE email_type = %s AND status IN ('sent', 'handed_over', 'failed', 'rejected') ORDER BY id ASC", 'past_participant' ) );
		$log  = array();
		foreach ( (array) $rows as $row ) {
			$key = strtolower( trim( (string) $row->recipient_email ) );
			if ( '' === $key ) {
				continue;
			}
			if ( ! isset( $log[ $key ] ) ) {
				$log[ $key ] = array( 'sent' => '', 'failed' => '', 'rejected' => '', 'ever_handed' => false );
			}
			if ( 'sent' === $row->status || 'handed_over' === $row->status ) {
				$log[ $key ]['sent']        = (string) $row->sent_at;
				$log[ $key ]['rejected']    = '';
				$log[ $key ]['ever_handed'] = true;
			} elseif ( 'rejected' === $row->status && '' !== $log[ $key ]['sent'] ) {
				$log[ $key ]['rejected'] = (string) $row->sent_at;
				$log[ $key ]['sent']     = '';
			} elseif ( 'failed' === $row->status ) {
				$log[ $key ]['failed'] = (string) $row->sent_at;
			}
		}
		return $log;
	}

	/**
	 * Past participant addresses already in the queue
	 * (0.78.0), queued or sending, paused campaigns included:
	 * a paused invitation is still an invitation waiting, so
	 * it must not be queued a second time. Cancelled, failed,
	 * skipped and handed over rows do not block anything.
	 *
	 * @return array Normalised address => true.
	 */
	private static function past_participant_queued() {
		if ( ! self::queue_ready() ) {
			return array();
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$queued = array();
		foreach ( (array) $wpdb->get_col( "SELECT q.recipient_email FROM {$tables['mail_queue']} q INNER JOIN {$tables['mail_campaigns']} c ON c.id = q.campaign_id WHERE c.email_type = 'past_participant' AND q.status IN ('queued', 'sending')" ) as $email ) {
			$queued[ strtolower( trim( (string) $email ) ) ] = true;
		}
		return $queued;
	}

	/**
	 * Conservative check-before-sending warnings for one
	 * address (0.73.1). Warnings only: the address is never
	 * corrected, removed or guessed at, and a warning can be
	 * a perfectly real address an administrator recognises.
	 *
	 * Three patterns, each explained on the screen:
	 * 1. Eight or more digits in a row before the @, which is
	 *    how a phone number pasted into an address looks. A
	 *    year or a short number never trips it.
	 * 2. A mistyped ending such as .con, .cmo, .ocm, .comm,
	 *    .couk or .co.ik.
	 * 3. A domain very close to a well known mail provider,
	 *    or a well known provider name with an unusual common
	 *    ending. Known provider domains, including real ones
	 *    that merely look close such as mail.com and
	 *    ymail.com, are never warned about, and a provider
	 *    domain in another country, such as a .fr or .de
	 *    address, is left alone.
	 *
	 * @param string $email A syntactically valid address.
	 * @return string[] Warnings, empty where nothing looks odd.
	 */
	private static function suspicious_email_warnings( $email ) {
		$warnings = array();
		$at       = strrpos( (string) $email, '@' );
		if ( false === $at ) {
			return $warnings;
		}
		$local  = substr( (string) $email, 0, $at );
		$domain = strtolower( substr( (string) $email, $at + 1 ) );
		if ( preg_match( '/[0-9]{8,}/', $local ) ) {
			$warnings[] = __( 'The part before the @ contains 8 or more digits in a row, which can mean a phone number was pasted into the address.', 'cosplay-event-attendees-manager' );
		}
		$common = array( 'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.co.uk', 'outlook.com', 'outlook.co.uk', 'live.com', 'live.co.uk', 'yahoo.com', 'yahoo.co.uk', 'icloud.com', 'btinternet.com', 'virginmedia.com', 'talktalk.net', 'ntlworld.com', 'sky.com', 'aol.com', 'msn.com', 'me.com', 'protonmail.com', 'proton.me' );
		$known  = array_merge( $common, array( 'googlemail.co.uk', 'mail.com', 'ymail.com', 'rocketmail.com', 'gmx.com', 'gmx.co.uk', 'fastmail.com', 'zoho.com', 'tutanota.com', 'tuta.com', 'blueyonder.co.uk', 'tiscali.co.uk', 'wanadoo.co.uk', 'freeserve.co.uk', 'orange.net', 'o2.co.uk', 'tesco.net', 'plus.com', 'force9.co.uk', 'dsl.pipex.com' ) );
		if ( in_array( $domain, $known, true ) ) {
			return $warnings;
		}
		if ( preg_match( '/\.(con|cmo|ocm|comm|couk)$/', $domain ) || preg_match( '/\.co\.ik$/', $domain ) ) {
			$warnings[] = __( 'The ending of the domain looks mistyped.', 'cosplay-event-attendees-manager' );
			return $warnings;
		}
		$dot    = strpos( $domain, '.' );
		$label  = false === $dot ? $domain : substr( $domain, 0, $dot );
		$suffix = false === $dot ? '' : substr( $domain, $dot + 1 );
		$providers = array( 'gmail', 'googlemail', 'hotmail', 'outlook', 'yahoo', 'icloud', 'btinternet', 'virginmedia', 'protonmail' );
		if ( in_array( $label, $providers, true ) && in_array( $suffix, array( 'com', 'co.uk', 'net', 'org', 'me', 'co' ), true ) ) {
			$warnings[] = __( 'The domain uses a well known mail provider name with an unusual ending.', 'cosplay-event-attendees-manager' );
			return $warnings;
		}
		foreach ( $common as $provider_domain ) {
			$distance = levenshtein( $domain, $provider_domain );
			$provider_dot = strpos( $provider_domain, '.' );
			$close = 1 === $distance || ( 2 === $distance && strlen( $provider_domain ) >= 9 && '' !== $domain && $domain[0] === $provider_domain[0] && $suffix === substr( $provider_domain, $provider_dot + 1 ) );
			if ( $close ) {
				$warnings[] = sprintf(
					/* translators: %s: the well known mail domain this address is very close to. */
					__( 'The domain is very close to %s, so it may be a typing mistake.', 'cosplay-event-attendees-manager' ),
					$provider_domain
				);
				break;
			}
		}
		return $warnings;
	}

	/**
	 * A mail log date for the invitation panel (0.73.1).
	 * sent_at is site local time, so only its date part is
	 * taken and it is formatted at noon, the same way event
	 * dates are: no timezone conversion can move the day.
	 *
	 * @param string $sent_at Mail log sent_at value.
	 * @return string Formatted date, or the raw value where it
	 *                does not look like a stored date.
	 */
	private static function past_participant_log_date( $sent_at ) {
		$date = substr( (string) $sent_at, 0, 10 );
		if ( ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $date ) ) {
			return (string) $sent_at;
		}
		return date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) );
	}


	/** The invitation wording for one person, as queued (0.78.0). */
	private static function render_past_participant_invitation( $name ) {
		return self::render_template( 'past_participant', array(
			'{participant_name}' => (string) $name,
			'{register_link}'    => self::register_link(),
			'{login_link}'       => self::page_link( 'ceam_login' ),
			'{site_name}'        => (string) get_bloginfo( 'name' ),
			'{site_url}'         => home_url( '/' ),
		) );
	}

	/**
	 * Send the invitation to the recipients ticked on the Email
	 * templates screen. The ticked addresses are re-checked
	 * against the live recipient list, so a stale or tampered
	 * form can only ever email people who qualify right now,
	 * and since 0.73.1 each address is sent to at most once
	 * per send however many times the form repeats it. An
	 * already invited address ticked by hand is still sent:
	 * Select all leaves them out, the server does not overrule
	 * a deliberate tick.
	 *
	 * @return void
	 */
	public function handle_past_participant_send() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_send_past_participant' );
		$selected = isset( $_POST['ceam_pp_recipients'] ) ? array_map( 'sanitize_email', (array) wp_unslash( $_POST['ceam_pp_recipients'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each address is sanitised by the array_map callback.
		// Validator fix: classify and queue under the queue
		// lock, so two administrators, or a double submit,
		// cannot both see the same people as not queued and
		// invite them in two campaigns.
		if ( ! self::queue_ready() || ! self::take_queue_lock( 5 ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-email-templates', 'ceam_template' => 'past_participant', 'ceam_pp_sent' => 'error' ), admin_url( 'admin.php' ) ) );
			exit;
		}
		$by_email = array();
		foreach ( self::past_participant_recipients() as $recipient ) {
			$by_email[ strtolower( $recipient['email'] ) ] = $recipient;
		}
		$items = array();
		$seen  = array();
		foreach ( $selected as $email ) {
			$key = strtolower( (string) $email );
			// 0.73.1: one invitation per address per send,
			// however many times a stale or tampered form
			// repeats it. 0.78.0: somebody already queued or
			// sending is left out on the server too, so a second
			// campaign can never double invite them. Somebody
			// already invited and ticked by hand still goes in.
			if ( isset( $seen[ $key ] ) || ! isset( $by_email[ $key ] ) || $by_email[ $key ]['queued'] ) {
				continue;
			}
			$seen[ $key ] = true;
			list( $subject, $body ) = self::render_past_participant_invitation( $by_email[ $key ]['name'] );
			$items[] = array( 'user_id' => 0, 'email' => $by_email[ $key ]['email'], 'subject' => $subject, 'body' => $body );
		}
		$queued = self::queue_campaign( 'past_participant', __( 'Past participant invitations', 'cosplay-event-attendees-manager' ), 0, $items );
		self::release_queue_lock();
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-email-templates', 'ceam_template' => 'past_participant', 'ceam_pp_sent' => false === $queued ? 'error' : $queued ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * The small two-step confirm script for admin submit buttons
	 * with the ceam-confirm-submit class: the first click arms the
	 * button and re-labels it ("Click again to confirm"), the
	 * second submits. The plugin's answer to window.confirm(),
	 * which automated browsers auto-dismiss - the same pattern the
	 * proposals screen uses for its Delete link.
	 *
	 * @return string Script tag.
	 */
	public static function confirm_submit_script() {
		return '<script>document.addEventListener("submit",function(e){var btn=e.target.querySelector(".ceam-confirm-submit");if(!btn){return;}if(btn.getAttribute("data-ceam-armed")==="1"){return;}e.preventDefault();btn.setAttribute("data-ceam-armed","1");btn.textContent=btn.getAttribute("data-ceam-confirm-label")||"Click again to confirm";});</script>';
	}

	// ---------------------------------------------------------------
	// Admin handlers: test send, announcement send, log purge
	// ---------------------------------------------------------------

	private function access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	/**
	 * Send the test email from the Settings screen and report the
	 * result back there. The test send is logged like any other.
	 *
	 * @return void
	 */
	public function handle_test_send() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_send_test_email' );
		$recipient = self::get_admin_recipient();
		$subject   = sprintf(
			/* translators: %s: site name. */
			__( '[%s] CEAM test email', 'cosplay-event-attendees-manager' ),
			(string) get_bloginfo( 'name' )
		);
		$body = implode( "\n", array(
			__( 'This is a test email from the Cosplay Event Attendees Manager plugin on your WordPress site.', 'cosplay-event-attendees-manager' ),
			'',
			sprintf( __( 'Sent at: %s', 'cosplay-event-attendees-manager' ), current_time( 'mysql' ) ),
			sprintf( __( 'From: %1$s <%2$s>', 'cosplay-event-attendees-manager' ), self::get_from_name(), self::get_from_email() ),
			'',
			__( 'If this email arrived, WordPress mail from the plugin is working, and the notification emails will use these same From settings. wp_mail() reporting success only means WordPress handed the message to the mail system - if a test email does not arrive, the problem is the site\'s mail transport, not the plugin.', 'cosplay-event-attendees-manager' ),
		) );
		$sent = self::send( 'test', $recipient, 0, $subject, $body );
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-settings', 'ceam_tab' => 'email', 'ceam_test_mail' => $sent ? 'sent' : 'failed' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Send the composed announcement from the Announcements screen.
	 *
	 * @return void
	 */
	public function handle_announcement_send() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_send_announcement' );
		$subject  = isset( $_POST['ceam_announcement_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_announcement_subject'] ) ) : '';
		$body     = isset( $_POST['ceam_announcement_body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ceam_announcement_body'] ) ) : '';
		$audience = isset( $_POST['ceam_announcement_audience'] ) ? sanitize_key( wp_unslash( $_POST['ceam_announcement_audience'] ) ) : '';
		if ( '' === $subject || '' === $body || ! self::announcement_audience_is_valid( $audience ) || ! self::type_enabled( 'announcement' ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-announcements', 'ceam_announcement' => 'error' ), admin_url( 'admin.php' ) ) );
			exit;
		}
		$sent = self::send_announcement( $subject, $body, $audience );
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-announcements', 'ceam_announcement' => false === $sent ? 'queue_error' : 'sent', 'ceam_sent_count' => false === $sent ? 0 : $sent ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Purge the log rows ticked on the Mail log screen. Manual
	 * housekeeping only - nothing is ever deleted automatically.
	 *
	 * @return void
	 */
	public function handle_log_purge() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_mail_log_purge' );
		$ids = isset( $_POST['ceam_log_ids'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ceam_log_ids'] ) ) ) ) : array();
		$deleted = 0;
		if ( $ids ) {
			global $wpdb;
			$tables       = CEAM_Database::get_table_names();
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$deleted      = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['mail_log']} WHERE id IN ({$placeholders})", $ids ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-mail-log', 'ceam_purged' => $deleted ), admin_url( 'admin.php' ) ) );
		exit;
	}

	// ---------------------------------------------------------------
	// Admin screens: Email templates, Announcements and Mail log
	// ---------------------------------------------------------------

	/**
	 * Render the Email templates screen (0.31.0).
	 *
	 * The templates used to be one long section of the Settings
	 * screen - every template's subject and body on one page.
	 * Here a picker chooses one template and only that template
	 * is edited, with its placeholders, a reset to the default
	 * wording, and the change log of who edited what. When the
	 * past-participant invitation is the chosen template, its
	 * recipient panel appears below the editor: the send is
	 * always manual, a few ticked people at a time.
	 *
	 * @return void
	 */
	public function render_email_templates() {
		$this->access();
		wp_enqueue_style( 'ceam-admin' );
		$definitions = self::get_template_definitions();
		$selected    = isset( $_GET['ceam_template'] ) ? sanitize_key( wp_unslash( $_GET['ceam_template'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only picker.
		if ( ! isset( $definitions[ $selected ] ) ) {
			$keys     = array_keys( $definitions );
			$selected = $keys[0];
		}
		$definition = $definitions[ $selected ];
		$values     = self::get_template( $selected );
		$customised = '' !== trim( (string) get_option( 'ceam_mail_tpl_' . $selected . '_subject', '' ) ) || '' !== trim( (string) get_option( 'ceam_mail_tpl_' . $selected . '_body', '' ) );
		$notice     = isset( $_GET['ceam_tpl_notice'] ) ? sanitize_key( wp_unslash( $_GET['ceam_tpl_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only.
		$pp_sent    = isset( $_GET['ceam_pp_sent'] ) ? ( 'error' === sanitize_key( wp_unslash( $_GET['ceam_pp_sent'] ) ) ? 'error' : absint( $_GET['ceam_pp_sent'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only.
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Email templates', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( 'saved' === $notice ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Template saved. Every email of this type sent from now on uses the new wording.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'reset' === $notice ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Template reset to the default wording.', 'cosplay-event-attendees-manager' ); ?></p></div>
			<?php elseif ( 'error' === $notice ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-010', __( 'That template could not be found, so nothing was changed.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>
			<?php if ( null !== $pp_sent ) : ?>
				<?php if ( 'error' === $pp_sent ) : ?><div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-012', __( 'The bulk email could not be queued, so nothing was sent. CEAM never falls back to sending a list all at once. Check the database and the error log, then try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div><?php else : ?><div class="notice notice-success"><p><?php echo esc_html( sprintf( _n( 'Invitation queued for %d recipient. Nothing has been handed to the mail system yet; progress is on the Mail queue screen.', 'Invitations queued for %d recipients. Nothing has been handed to the mail system yet; progress is on the Mail queue screen.', $pp_sent, 'cosplay-event-attendees-manager' ), $pp_sent ) ); ?></p></div><?php endif; ?>
			<?php endif; ?>
			<p><?php esc_html_e( 'The subject and message for each member-facing email the plugin sends. Pick a template to edit it - only that template is shown. Clearing a field and saving restores the default wording for that field. Only the placeholders listed under the template can be used in it; anything else is sent as typed. Which email types are switched on, and the From settings, stay on the Settings screen.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="get">
				<input type="hidden" name="page" value="ceam-email-templates">
				<p>
					<label for="ceam_template"><?php esc_html_e( 'Email template', 'cosplay-event-attendees-manager' ); ?></label>
					<select id="ceam_template" name="ceam_template">
						<?php foreach ( $definitions as $key => $item ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $selected, $key ); ?>><?php echo esc_html( $item['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Show template', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
				</p>
			</form>
			<h2><?php echo esc_html( $definition['label'] ); ?></h2>
			<p><?php echo esc_html( $customised ? __( 'This template has been customised - the wording below is what is sent.', 'cosplay-event-attendees-manager' ) : __( 'This template is using the default wording - the wording below is what is sent.', 'cosplay-event-attendees-manager' ) ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_save_email_template">
				<input type="hidden" name="ceam_template_key" value="<?php echo esc_attr( $selected ); ?>">
				<?php wp_nonce_field( 'ceam_save_email_template' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="ceam_tpl_subject"><?php esc_html_e( 'Subject', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td><input id="ceam_tpl_subject" name="ceam_tpl_subject" type="text" class="large-text" value="<?php echo esc_attr( $values['subject'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ceam_tpl_body"><?php esc_html_e( 'Message', 'cosplay-event-attendees-manager' ); ?></label></th>
						<td>
							<textarea id="ceam_tpl_body" name="ceam_tpl_body" class="large-text" rows="12"><?php echo esc_textarea( $values['body'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Placeholders:', 'cosplay-event-attendees-manager' ); ?> <?php echo esc_html( $definition['placeholders'] ); ?></p>
						<p class="description"><?php esc_html_e( 'A link placeholder also works ending in _url instead of _link, so {register_url} and {register_link} give the same address, and {site_link} works as well as {site_url}. Every other placeholder has one spelling only.', 'cosplay-event-attendees-manager' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save template', 'cosplay-event-attendees-manager' ) ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ceam_reset_email_template">
				<input type="hidden" name="ceam_template_key" value="<?php echo esc_attr( $selected ); ?>">
				<?php wp_nonce_field( 'ceam_reset_email_template' ); ?>
				<p><button type="submit" class="button ceam-confirm-submit" data-ceam-confirm-label="<?php esc_attr_e( 'Click again to reset to the default wording', 'cosplay-event-attendees-manager' ); ?>"><?php esc_html_e( 'Reset to default wording', 'cosplay-event-attendees-manager' ); ?></button></p>
			</form>
			<?php if ( 'past_participant' === $selected ) : ?>
				<?php $this->render_past_participant_panel(); ?>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Template change log', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Who last changed the templates, and what they changed. The latest 50 changes are kept.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php $changelog = array_reverse( self::get_template_changelog() ); ?>
			<?php if ( ! $changelog ) : ?>
				<p><?php esc_html_e( 'No template has been changed yet.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width: 900px;">
					<thead><tr><th><?php esc_html_e( 'When', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Template', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Changed by', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'What changed', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $changelog as $entry ) : ?>
							<?php
							$entry_key   = isset( $entry['template'] ) ? (string) $entry['template'] : '';
							$entry_label = isset( $definitions[ $entry_key ] ) ? $definitions[ $entry_key ]['label'] : $entry_key;
							$field_labels = array(
								'subject' => __( 'Subject', 'cosplay-event-attendees-manager' ),
								'body'    => __( 'Message', 'cosplay-event-attendees-manager' ),
								'reset'   => __( 'Reset to default wording', 'cosplay-event-attendees-manager' ),
							);
							$changed_labels = array();
							foreach ( (array) ( isset( $entry['fields'] ) ? $entry['fields'] : array() ) as $field ) {
								$changed_labels[] = isset( $field_labels[ $field ] ) ? $field_labels[ $field ] : $field;
							}
							?>
							<tr>
								<td><?php echo esc_html( isset( $entry['time'] ) ? (string) $entry['time'] : '' ); ?></td>
								<td><?php echo esc_html( $entry_label ); ?></td>
								<td><?php echo esc_html( isset( $entry['user_name'] ) && '' !== $entry['user_name'] ? (string) $entry['user_name'] : sprintf( __( 'User %d', 'cosplay-event-attendees-manager' ), isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0 ) ); ?></td>
								<td><?php echo esc_html( $changed_labels ? implode( ', ', $changed_labels ) : __( 'Saved (no changes)', 'cosplay-event-attendees-manager' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php echo self::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data. ?>
		</div>
		<?php
	}

	/**
	 * The past-participant recipient panel (0.31.0), shown on
	 * the Email templates screen when the invitation template
	 * is selected: everyone the invitation can be sent to, one
	 * checkbox each, sent by hand. This is the pilot mechanism -
	 * an administrator can tick just one or two people.
	 *
	 * 0.73.1 makes a big send checkable before it happens: the
	 * exact qualifying, already invited and not yet invited
	 * counts, an Invited column from the CEAM mail log with
	 * the latest invited date, Select all ticking only the
	 * people not yet invited, plain warnings about repeated
	 * exact names and suspicious addresses, and a two-step
	 * confirm that says how many people are selected. Changing
	 * the ticks after the first click disarms the button, so
	 * the count that was read is always the count that sends.
	 * An already invited person can still be ticked by hand.
	 * Nothing here sends, deletes, merges or corrects anything.
	 *
	 * @return void
	 */
	private function render_past_participant_panel() {
		?>
		<h2><?php esc_html_e( 'Send the invitation', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'People from the imported history who have an email address and are not members: their entries are not linked to an account, and no account exists with their email address. The invitation is never sent automatically - tick the people to send it to and press the button. A good way to try it is to send it to one or two people first.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready, so the recipient list is unavailable.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php return; ?>
		<?php endif; ?>
		<?php $recipients = self::past_participant_recipients(); ?>
		<?php if ( ! $recipients ) : ?>
			<p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-011', __( 'Nobody is waiting for an invitation: everyone in the history with an email address already has an account, or has no email address stored. An email address can be added to an entry on the History entries screen.', 'cosplay-event-attendees-manager' ) ) ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<?php
		$invited_count     = 0;
		$duplicate_count   = 0;
		$suspicious_count  = 0;
		foreach ( $recipients as $recipient ) {
			if ( '' !== $recipient['invited_at'] ) {
				++$invited_count;
			}
			if ( $recipient['name_count'] > 1 ) {
				++$duplicate_count;
			}
			if ( $recipient['suspicious'] ) {
				++$suspicious_count;
			}
		}
		$queued_count = 0;
		foreach ( $recipients as $recipient ) { if ( $recipient['queued'] ) { ++$queued_count; } }
		$not_invited_count = count( $recipients ) - $invited_count;
		$selectable_count = 0;
		foreach ( $recipients as $recipient ) { if ( '' === $recipient['invited_at'] && ! $recipient['queued'] ) { ++$selectable_count; } }
		?>
		<p><strong><?php echo esc_html( sprintf(
			/* translators: 1: qualifying addresses, 2: already invited, 3: not yet invited. */
			__( 'Qualifying addresses: %1$d. Already invited: %2$d. Not yet invited: %3$d.', 'cosplay-event-attendees-manager' ),
			count( $recipients ),
			$invited_count,
			$not_invited_count
		) ); ?></strong></p>
		<p><?php esc_html_e( 'Already invited comes from the CEAM mail log: an invitation handed to the mail system for that address, with the latest date shown. Handed over is not proof of delivery, and an invitation an administrator has since marked rejected on the Mail queue screen counts as not invited again. A failed attempt does not count as an invitation, somebody already queued cannot be ticked or queued twice, and purging a row from the Mail log removes it from this check. Select all ticks only the people not yet invited and not queued. Somebody already invited can still be ticked by hand, one row at a time, where a second invitation is really meant. Rejected invitations are requeued from the Mail queue screen, from the host list, without emailing anybody else.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><?php echo esc_html( sprintf( /* translators: %d: people already queued. */ __( 'Already queued: %d. If you select everybody not yet invited and not queued, the estimate is this.', 'cosplay-event-attendees-manager' ), $queued_count ) . ' ' . self::bulk_warning_text( $selectable_count ) ); ?></p>
		<p><?php echo esc_html( sprintf(
			/* translators: 1: rows sharing an exact name, 2: rows with a suspicious address. */
			__( 'Check before sending: %1$d rows share an exact name with another address, and %2$d rows have an address that looks suspicious. The reason is on each row. A warning never removes, merges or corrects anybody, and a warned address can be a real one you recognise. Near duplicates with a different spelling are not guessed at, so read the list as well.', 'cosplay-event-attendees-manager' ),
			$duplicate_count,
			$suspicious_count
		) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_send_past_participant">
			<?php wp_nonce_field( 'ceam_send_past_participant' ); ?>
			<p><label><input type="checkbox" id="ceam-pp-select-all"> <?php echo esc_html( sprintf(
				/* translators: %d: people not yet invited. */
				__( 'Select all not yet invited (%d)', 'cosplay-event-attendees-manager' ),
				$selectable_count
			) ); ?></label></p>
			<table class="widefat striped" style="max-width: 1100px;">
				<thead><tr><td class="check-column"></td><th><?php esc_html_e( 'Name', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Email', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Years they took part', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Invited', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Check before sending', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $recipients as $recipient ) : ?>
						<tr>
							<td class="check-column"><input type="checkbox" name="ceam_pp_recipients[]" value="<?php echo esc_attr( $recipient['email'] ); ?>"<?php echo '' !== $recipient['invited_at'] || $recipient['queued'] ? ' data-ceam-invited="1"' : ''; ?><?php disabled( $recipient['queued'] ); ?> aria-label="<?php echo esc_attr( sprintf(
								/* translators: 1: person name, 2: email address. */
								__( 'Select %1$s (%2$s)', 'cosplay-event-attendees-manager' ),
								$recipient['name'],
								$recipient['email']
							) ); ?>"></td>
							<td><?php echo esc_html( $recipient['name'] ); ?></td>
							<td><?php echo esc_html( $recipient['email'] ); ?></td>
							<td><?php echo esc_html( implode( ', ', $recipient['years'] ) ); ?></td>
							<td>
								<?php if ( $recipient['queued'] ) : ?>
									<strong><?php esc_html_e( 'Queued', 'cosplay-event-attendees-manager' ); ?></strong>
								<?php elseif ( '' !== $recipient['invited_at'] ) : ?>
									<strong><?php echo esc_html( sprintf(
										/* translators: %s: latest invited date. */
										__( 'Already invited: %s', 'cosplay-event-attendees-manager' ),
										self::past_participant_log_date( $recipient['invited_at'] )
									) ); ?></strong>
								<?php else : ?>
									<?php esc_html_e( 'Not invited', 'cosplay-event-attendees-manager' ); ?>
									<?php if ( '' !== $recipient['rejected_at'] ) : ?><br><small><?php echo esc_html( sprintf( /* translators: %s: date marked rejected. */ __( 'An earlier invitation was marked rejected on %s, so it was not delivered.', 'cosplay-event-attendees-manager' ), self::past_participant_log_date( $recipient['rejected_at'] ) ) ); ?></small><?php endif; ?>
									<?php if ( '' !== $recipient['failed_at'] ) : ?>
										<br><small><?php echo esc_html( sprintf(
											/* translators: %s: date a send failed. */
											__( 'A send failed on %s, so no invitation went out.', 'cosplay-event-attendees-manager' ),
											self::past_participant_log_date( $recipient['failed_at'] )
										) ); ?></small>
									<?php endif; ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $recipient['warnings'] ) : ?>
									<?php foreach ( $recipient['warnings'] as $warning ) : ?>
										<?php echo esc_html( $warning ); ?><br>
									<?php endforeach; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p><?php esc_html_e( 'Selected:', 'cosplay-event-attendees-manager' ); ?> <strong id="ceam-pp-selected-count">0</strong></p>
			<p><button type="submit" id="ceam-pp-send" class="button button-primary ceam-confirm-submit" data-ceam-confirm-label="<?php esc_attr_e( 'Click again to queue the invitations', 'cosplay-event-attendees-manager' ); ?>" data-ceam-confirm-one="<?php esc_attr_e( 'Click again to queue the invitation for 1 selected person', 'cosplay-event-attendees-manager' ); ?>" data-ceam-confirm-many="<?php esc_attr_e( 'Click again to queue invitations for %d selected people', 'cosplay-event-attendees-manager' ); ?>"><?php esc_html_e( 'Queue invitation for selected', 'cosplay-event-attendees-manager' ); ?></button></p>
			<script>
			(function () {
				var all = document.getElementById("ceam-pp-select-all");
				var button = document.getElementById("ceam-pp-send");
				var count = document.getElementById("ceam-pp-selected-count");
				var boxes = document.querySelectorAll("input[name=\"ceam_pp_recipients[]\"]");
				if (!all || !button || !count) { return; }
				var original = button.textContent;
				function update(disarm) {
					var n = 0;
					for (var i = 0; i < boxes.length; i++) { if (boxes[i].checked) { n++; } }
					count.textContent = String(n);
					button.disabled = 0 === n;
					button.setAttribute("data-ceam-confirm-label", 1 === n ? button.getAttribute("data-ceam-confirm-one") : button.getAttribute("data-ceam-confirm-many").replace("%d", String(n)));
					if (disarm) {
						button.removeAttribute("data-ceam-armed");
						button.textContent = original;
					}
				}
				all.addEventListener("change", function () {
					for (var i = 0; i < boxes.length; i++) {
						if (all.checked) {
							if ("1" !== boxes[i].getAttribute("data-ceam-invited")) { boxes[i].checked = true; }
						} else {
							boxes[i].checked = false;
						}
					}
					update(true);
				});
				for (var i = 0; i < boxes.length; i++) {
					boxes[i].addEventListener("change", function () { update(true); });
				}
				update(false);
			})();
			</script>
		</form>
		<?php
	}

	/**
	 * Render the Announcements screen (Q7, Q8): choose an
	 * audience, compose a subject and body and send them to
	 * that audience, minus opt-outs. The sendable recipient
	 * count for every audience is shown before sending.
	 *
	 * @return void
	 */
	public function render_announcements() {
		$this->access();
		wp_enqueue_style( 'ceam-admin' );
		$enabled             = self::type_enabled( 'announcement' );
		$audiences           = self::announcement_audiences();
		$audience_recipients = array();
		foreach ( array_keys( $audiences ) as $audience_key ) {
			$audience_recipients[ $audience_key ] = self::announcement_recipients( $audience_key );
		}
		$recipients = $audience_recipients['all'];
		$total      = count( (array) get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) ) );
		$result     = isset( $_GET['ceam_announcement'] ) ? sanitize_key( wp_unslash( $_GET['ceam_announcement'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Event announcements', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( 'sent' === $result ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sprintf( __( 'Announcement queued for %d recipient(s). Nothing has been handed to the mail system yet; progress is on the Mail queue screen and every hand over is recorded in the Mail log.', 'cosplay-event-attendees-manager' ), isset( $_GET['ceam_sent_count'] ) ? absint( $_GET['ceam_sent_count'] ) : 0 ) ); ?></p></div>
			<?php elseif ( 'queue_error' === $result ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-012', __( 'The bulk email could not be queued, so nothing was sent. CEAM never falls back to sending a list all at once. Check the database and the error log, then try again.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( 'error' === $result ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-008', __( 'The announcement was not sent. Enter a subject and a message, and check that announcement emails are switched on in Settings.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Choose who receives the announcement: all CA Members, only members without a profile, or only members with a profile. Members who unticked "Email me about new events and announcements" on My Profile are never included in any audience.', 'cosplay-event-attendees-manager' ); ?></p>
			<p>
				<?php
				echo esc_html( sprintf(
					/* translators: 1: members who will receive it with All members selected, 2: total CA Members, 3: opted-out members. */
					__( 'With All members selected, %1$d of %2$d CA Members will receive this announcement (%3$d opted out). The count beside each audience below is the number who will receive it for that audience.', 'cosplay-event-attendees-manager' ),
					count( $recipients ),
					$total,
					$total - count( $recipients )
				) );
				?>
			</p>
			<p><strong><?php esc_html_e( 'Queue estimate for All members:', 'cosplay-event-attendees-manager' ); ?></strong> <?php echo esc_html( self::bulk_warning_text( count( $recipients ) ) ); ?></p>
			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-009', __( 'Announcement emails are switched off in Settings (Notifications), so this form cannot send. Turn them on there first.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ceam_send_announcement">
					<?php wp_nonce_field( 'ceam_send_announcement' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Audience', 'cosplay-event-attendees-manager' ); ?></th>
							<td>
								<fieldset>
									<legend class="screen-reader-text"><?php esc_html_e( 'Audience', 'cosplay-event-attendees-manager' ); ?></legend>
									<?php foreach ( $audiences as $audience_key => $audience_label ) : ?>
										<label><input type="radio" name="ceam_announcement_audience" value="<?php echo esc_attr( $audience_key ); ?>"<?php checked( 'all', $audience_key ); ?>> <?php echo esc_html( sprintf( '%s (%d)', $audience_label, count( $audience_recipients[ $audience_key ] ) ) ); ?></label><br>
									<?php endforeach; ?>
								</fieldset>
								<p class="description"><?php esc_html_e( 'Counts are live and exclude members who have opted out of announcements.', 'cosplay-event-attendees-manager' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="ceam_announcement_subject"><?php esc_html_e( 'Subject', 'cosplay-event-attendees-manager' ); ?></label></th>
							<td><input id="ceam_announcement_subject" name="ceam_announcement_subject" type="text" class="large-text" required maxlength="200"></td>
						</tr>
						<tr>
							<th scope="row"><label for="ceam_announcement_body"><?php esc_html_e( 'Message', 'cosplay-event-attendees-manager' ); ?></label></th>
							<td>
								<textarea id="ceam_announcement_body" name="ceam_announcement_body" class="large-text" rows="10" required></textarea>
								<p class="description"><?php esc_html_e( 'Plain text. You can use {member_name}, {site_name} and {site_url} - they are replaced for each member.', 'cosplay-event-attendees-manager' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Queue announcement', 'cosplay-event-attendees-manager' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}


	/**
	 * Stuck queue rows for Overview Needs doing (0.85.0),
	 * oldest claim first.
	 *
	 * The badge condition exactly, through the one threshold
	 * CEAM_Admin_Navigation::stuck_mail_threshold() holds, so
	 * the count and the items cannot disagree. The campaign
	 * is left joined, because the badge counts an orphan row
	 * the Mail queue screen hides and Overview must label it
	 * campaign missing rather than lose it. The body is never
	 * selected: a decision needs the claim, campaign, type,
	 * recipient, subject and queued time, and nothing in the
	 * message text.
	 *
	 * @param int $limit Most rows to return.
	 * @return array Queue rows with their campaign, where there is one.
	 */
	public static function needs_doing_stuck( $limit = 10 ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT q.id, q.campaign_id, q.recipient_email, q.subject, q.status, q.claimed_at, q.created_at, c.id AS campaign_found, c.email_type, c.label AS campaign_label, c.status AS campaign_status FROM {$tables['mail_queue']} q LEFT JOIN {$tables['mail_campaigns']} c ON c.id = q.campaign_id WHERE q.status = 'sending' AND q.claimed_at IS NOT NULL AND q.claimed_at <= %s ORDER BY q.claimed_at ASC, q.id ASC LIMIT %d",
			CEAM_Admin_Navigation::stuck_mail_threshold(),
			max( 1, (int) $limit )
		) );
	}

	/**
	 * Decide one stuck row, the 0.78.0 conditional updates
	 * in one place (0.85.0).
	 *
	 * Mark failed clears the stored body whatever the
	 * campaign, including a campaign that is missing or
	 * finished, because the row itself is what is stuck.
	 * Requeue joins the campaign and takes an active or
	 * paused one only; nothing sends here, a later batch does
	 * that, and a paused campaign waits until it is resumed.
	 * Both require the row to still be sending and still past
	 * the one stuck threshold, and Overview adds the exact
	 * claimed time its form was loaded with, so a row claimed
	 * again since then is never decided unseen. The Mail
	 * queue screen passes no claimed time and behaves exactly
	 * as it did.
	 *
	 * @param int         $id         Queue row ID.
	 * @param string      $action     failed or requeue.
	 * @param string|null $claimed_at Claimed time from a form, or null.
	 * @return int|false Rows changed, or false on a database error.
	 */
	private static function decide_stuck_row( $id, $action, $claimed_at = null ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$stuck  = CEAM_Admin_Navigation::stuck_mail_threshold();
		if ( 'failed' === $action ) {
			$sql  = "UPDATE {$tables['mail_queue']} SET status = 'failed', body = '', finished_at = %s, details = %s WHERE id = %d AND status = 'sending' AND claimed_at <= %s";
			$args = array( current_time( 'mysql' ), __( 'Marked failed by an administrator after the send was interrupted. It may or may not have been handed to the mail system.', 'cosplay-event-attendees-manager' ), (int) $id, $stuck );
			if ( null !== $claimed_at ) {
				$sql   .= ' AND claimed_at = %s';
				$args[] = $claimed_at;
			}
		} else {
			$sql  = "UPDATE {$tables['mail_queue']} q INNER JOIN {$tables['mail_campaigns']} c ON c.id = q.campaign_id SET q.status = 'queued', q.claimed_at = NULL WHERE q.id = %d AND q.status = 'sending' AND q.claimed_at <= %s AND c.status IN ('active', 'paused')";
			$args = array( (int) $id, $stuck );
			if ( null !== $claimed_at ) {
				$sql   .= ' AND q.claimed_at = %s';
				$args[] = $claimed_at;
			}
		}
		return $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above; only a fixed claimed time condition varies.
	}

	/**
	 * Mark one stuck row failed or requeue it from Overview
	 * (0.85.0), and nothing else.
	 *
	 * Exactly one row must change. A row finished, decided,
	 * claimed again or, for a requeue, under a campaign no
	 * longer active or paused changes none and is refused as
	 * stale, never reported as a success. CEAM cannot know
	 * whether the original was handed to the mail system, so
	 * the caller says that before either button; a requeue
	 * may duplicate and sends nothing at once. Process a
	 * batch, pause, resume, cancel, delete a campaign and
	 * the rejected address route stay on the Mail queue
	 * screen. The caller has checked the administrator, the
	 * nonce and the quick action setting.
	 *
	 * @param int    $id         Queue row ID.
	 * @param string $action     failed or requeue.
	 * @param string $claimed_at Claimed time from the form.
	 * @return string done, stale, invalid or error.
	 */
	public static function needs_doing_stuck_decision( $id, $action, $claimed_at ) {
		$id = (int) $id;
		if ( ! $id || ! in_array( $action, array( 'failed', 'requeue' ), true ) ) {
			return 'invalid';
		}
		$parsed = DateTime::createFromFormat( '!Y-m-d H:i:s', (string) $claimed_at );
		if ( ! $parsed || $parsed->format( 'Y-m-d H:i:s' ) !== (string) $claimed_at ) {
			return 'stale';
		}
		$changed = self::decide_stuck_row( $id, $action, (string) $claimed_at );
		if ( false === $changed ) {
			return 'error';
		}
		return 1 === (int) $changed ? 'done' : 'stale';
	}

	/**
	 * Mail queue actions (0.78.0): process a due batch now,
	 * pause, resume or cancel a campaign, delete a finished
	 * one, and decide a stuck row. Every change is a
	 * conditional update, so a stale screen cannot pause a
	 * finished campaign or touch a row that has moved on.
	 *
	 * @return void
	 */
	public function handle_queue_action() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_mail_queue_action' );
		$op   = isset( $_POST['ceam_queue_op'] ) ? sanitize_key( wp_unslash( $_POST['ceam_queue_op'] ) ) : '';
		$id   = isset( $_POST['ceam_queue_id'] ) ? absint( $_POST['ceam_queue_id'] ) : 0;
		$back = admin_url( 'admin.php?page=ceam-mail-queue' );
		if ( ! self::queue_ready() ) {
			wp_safe_redirect( add_query_arg( 'ceam_queue_notice', 'error', $back ) );
			exit;
		}
		if ( 'process' === $op ) {
			$result = self::process_queue();
			wp_safe_redirect( add_query_arg( array(
				'ceam_queue_notice' => ! empty( $result['locked'] ) ? 'busy' : 'processed',
				'ceam_handed'       => $result['handed'],
				'ceam_failed'       => $result['failed'],
				'ceam_skipped'      => $result['skipped'],
				'ceam_waiting'      => $result['waiting'],
			), $back ) );
			exit;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );
		$done   = false;
		if ( 'pause' === $op || 'resume' === $op ) {
			$done = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$tables['mail_campaigns']} SET status = %s, updated_at = %s WHERE id = %d AND status = %s", 'pause' === $op ? 'paused' : 'active', $now, $id, 'pause' === $op ? 'active' : 'paused' ) );
		} elseif ( 'cancel' === $op ) {
			$done = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$tables['mail_campaigns']} SET status = 'cancelled', updated_at = %s WHERE id = %d AND status IN ('active', 'paused')", $now, $id ) );
			if ( $done && false === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['mail_queue']} SET status = 'cancelled', body = '', finished_at = %s WHERE campaign_id = %d AND status = 'queued'", $now, $id ) ) ) {
				// Never leave queued rows under a cancelled
				// campaign: they would block past participants
				// for ever. Put the campaign back and report.
				$wpdb->query( $wpdb->prepare( "UPDATE {$tables['mail_campaigns']} SET status = 'paused', updated_at = %s WHERE id = %d AND status = 'cancelled'", $now, $id ) );
				$done = false;
			}
		} elseif ( 'delete' === $op ) {
			$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$tables['mail_campaigns']} WHERE id = %d", $id ) );
			$unfinished = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['mail_queue']} WHERE campaign_id = %d AND status IN ('queued', 'sending')", $id ) );
			if ( in_array( $status, array( 'completed', 'cancelled' ), true ) && ! $unfinished && false !== $wpdb->delete( $tables['mail_queue'], array( 'campaign_id' => $id ), array( '%d' ) ) ) {
				$done = 1 === (int) $wpdb->delete( $tables['mail_campaigns'], array( 'id' => $id ), array( '%d' ) );
			}
		} elseif ( 'stuck_failed' === $op || 'stuck_requeue' === $op ) {
			// 0.85.0: the same conditional updates Overview
			// uses, with no claimed time from this screen.
			$done = 1 === (int) self::decide_stuck_row( $id, 'stuck_failed' === $op ? 'failed' : 'requeue' );
		}
		wp_safe_redirect( add_query_arg( 'ceam_queue_notice', $done ? 'done' : 'error', $back ) );
		exit;
	}

	/**
	 * Confirm a rejected past participant requeue (0.78.0).
	 * The addresses are classified again here, under the queue
	 * lock, so the preview is never trusted: somebody who
	 * registered or was queued in between drops out. A
	 * rejected row is added to the mail log rather than an old
	 * row being rewritten, so the log keeps the whole story,
	 * and the new invitations go through the throttled queue
	 * like any other bulk mail. Nobody else is emailed.
	 *
	 * @return void
	 */
	public function handle_rejected_requeue() {
		$this->access();
		CEAM_Faults::check_admin_referer( 'ceam_rejected_requeue' );
		$back      = admin_url( 'admin.php?page=ceam-mail-queue' );
		$submitted = isset( $_POST['ceam_rejected_emails'] ) ? (array) wp_unslash( $_POST['ceam_rejected_emails'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed and validated by parse_address_list below.
		$submitted = array_filter( $submitted, 'is_scalar' );
		$raw       = implode( "\n", array_map( 'strval', $submitted ) );
		$parsed    = count( $submitted ) > 500 || strlen( $raw ) > 20000 ? array( 'emails' => array_fill( 0, 501, '' ), 'duplicates' => 0, 'invalid' => 0 ) : self::parse_address_list( $raw );
		if ( ! self::queue_ready() || count( $parsed['emails'] ) > 500 || ! self::take_queue_lock( 5 ) ) {
			wp_safe_redirect( add_query_arg( 'ceam_queue_notice', 'queue_error', $back ) );
			exit;
		}
		$matched = self::classify_rejected( $parsed['emails'] )['matched'];
		$items   = array();
		foreach ( $matched as $recipient ) {
			list( $subject, $body ) = self::render_past_participant_invitation( $recipient['name'] );
			$items[] = array( 'user_id' => 0, 'email' => $recipient['email'], 'subject' => $subject, 'body' => $body );
		}
		$queued = $items ? self::queue_campaign( 'past_participant', __( 'Past participant invitations requeued after rejection', 'cosplay-event-attendees-manager' ), 0, $items ) : 0;
		if ( false !== $queued ) {
			// Queue first, log second: a failed queue must
			// change nobody's invited state.
			foreach ( $matched as $recipient ) {
				if ( '' !== $recipient['invited_at'] ) {
					self::write_log( 'past_participant', $recipient['email'], 0, __( 'Past participant invitation', 'cosplay-event-attendees-manager' ), 'rejected', __( 'Marked rejected by an administrator: the mail system accepted the invitation and the host then discarded it, so it was not delivered.', 'cosplay-event-attendees-manager' ) );
				}
			}
		}
		self::release_queue_lock();
		wp_safe_redirect( add_query_arg( false === $queued ? array( 'ceam_queue_notice' => 'queue_error' ) : array( 'ceam_queue_notice' => 'requeued', 'ceam_queued' => $queued ), $back ) );
		exit;
	}

	/** One small queue action form. */
	private function queue_action_form( $op, $id, $label, $confirm = '' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
			<input type="hidden" name="action" value="ceam_mail_queue_action">
			<input type="hidden" name="ceam_queue_op" value="<?php echo esc_attr( $op ); ?>">
			<input type="hidden" name="ceam_queue_id" value="<?php echo absint( $id ); ?>">
			<?php wp_nonce_field( 'ceam_mail_queue_action' ); ?>
			<button type="submit" class="button<?php echo $confirm ? ' ceam-confirm-submit' : ''; ?>"<?php echo $confirm ? ' data-ceam-confirm-label="' . esc_attr( $confirm ) . '"' : ''; ?>><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * The Mail queue screen (0.78.0), plain WordPress: the
	 * ceiling and the hour so far, every recent campaign with
	 * its progress, stuck rows, and the rejected past
	 * participant route with its preview.
	 *
	 * @return void
	 */
	public function render_queue() {
		$this->access();
		wp_enqueue_style( 'ceam-admin' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Mail queue', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( ! self::queue_ready() ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready, so the mail queue is unavailable. Bulk mail will not be sent at once instead.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
				</div>
				<?php return; ?>
			<?php endif; ?>
			<?php
			global $wpdb;
			$tables = CEAM_Database::get_table_names();
			$notice = isset( $_GET['ceam_queue_notice'] ) ? sanitize_key( wp_unslash( $_GET['ceam_queue_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only.
			if ( 'processed' === $notice ) {
				echo '<div class="notice notice-success"><p>' . esc_html( sprintf(
					/* translators: 1: handed over, 2: failed, 3: skipped, 4: still queued. */
					__( 'Batch processed: %1$d handed to the mail system, %2$d failed, %3$d skipped, %4$d still queued. Handed over is not proof of delivery.', 'cosplay-event-attendees-manager' ),
					isset( $_GET['ceam_handed'] ) ? absint( $_GET['ceam_handed'] ) : 0,
					isset( $_GET['ceam_failed'] ) ? absint( $_GET['ceam_failed'] ) : 0,
					isset( $_GET['ceam_skipped'] ) ? absint( $_GET['ceam_skipped'] ) : 0,
					isset( $_GET['ceam_waiting'] ) ? absint( $_GET['ceam_waiting'] ) : 0
				) ) . '</p></div>';
			} elseif ( 'busy' === $notice ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Another mail batch is already running, so this click sent nothing. Reload in a moment to see its progress.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			} elseif ( 'requeued' === $notice ) {
				echo '<div class="notice notice-success"><p>' . esc_html( sprintf(
					/* translators: %d: invitations queued. */
					__( '%d rejected invitation(s) marked in the Mail log and queued again. Nobody else was emailed, and nothing has been handed over yet.', 'cosplay-event-attendees-manager' ),
					isset( $_GET['ceam_queued'] ) ? absint( $_GET['ceam_queued'] ) : 0
				) ) . '</p></div>';
			} elseif ( 'queue_error' === $notice ) {
				echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-MAIL-012', __( 'The bulk email could not be queued, so nothing was sent. CEAM never falls back to sending a list all at once. Check the database and the error log, then try again.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			} elseif ( 'error' === $notice ) {
				echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-MAIL-014', __( 'That mail queue change could not be made. The campaign or row may have moved on since this screen was loaded, so reload and read its state again.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			} elseif ( 'done' === $notice ) {
				echo '<div class="notice notice-success"><p>' . esc_html__( 'Mail queue updated.', 'cosplay-event-attendees-manager' ) . '</p></div>';
			}
			$window = self::window_counts();
			$next   = wp_next_scheduled( self::CRON_HOOK );
			?>
			<p><?php echo esc_html( sprintf(
				/* translators: 1: ceiling, 2: handed over, 3: attempts, 4: batch size. */
				__( 'Announcements, event mailshots, the ported members email, past participant invitations and member vote invitations are queued here and handed to the mail system in batches of up to %4$d every five minutes, under a ceiling of %1$d CEAM emails in any rolling hour. CEAM has handed %2$d email(s) over in the last hour, %3$d counting failed attempts. The ceiling is in Settings, Notifications, and it should stay below the host limit for the whole domain, which also counts WordPress core, other plugins and the mailbox. Everyday emails about one person still go at once and take room in the hour first, so a mailshot yields to them. Handed to the mail system is never proof of delivery: a host can accept a message and discard it afterwards.', 'cosplay-event-attendees-manager' ),
				self::hourly_limit(),
				$window['handed'],
				$window['attempts'],
				self::BATCH_SIZE
			) ); ?></p>
			<p><?php echo esc_html( $next ? sprintf(
				/* translators: %s: date and time. */
				__( 'The next scheduled batch is due %s. WordPress scheduled jobs only run when the site is visited, so a quiet site can run late. The button below processes one due batch now, under exactly the same ceiling.', 'cosplay-event-attendees-manager' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next )
			) : __( 'No scheduled batch is showing, which can happen just after an update. Reloading an admin screen schedules it again, and the button below processes one due batch now, under exactly the same ceiling.', 'cosplay-event-attendees-manager' ) ); ?></p>
			<?php $this->queue_action_form( 'process', 0, __( 'Process a due batch now', 'cosplay-event-attendees-manager' ) ); ?>
			<?php
			$campaigns = $wpdb->get_results( "SELECT * FROM {$tables['mail_campaigns']} ORDER BY id DESC LIMIT 50" );
			$counts    = array();
			foreach ( (array) $wpdb->get_results( "SELECT campaign_id, status, COUNT(*) AS n FROM {$tables['mail_queue']} GROUP BY campaign_id, status" ) as $count ) {
				$counts[ (int) $count->campaign_id ][ $count->status ] = (int) $count->n;
			}
			?>
			<h2><?php esc_html_e( 'Campaigns', 'cosplay-event-attendees-manager' ); ?></h2>
			<?php if ( ! $campaigns ) : ?>
				<p><?php esc_html_e( 'Nothing has been queued yet. Installing the queue sent nothing and queued nobody.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Queued', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Campaign', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'State', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Progress', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $campaigns as $campaign ) : ?>
						<?php $c = isset( $counts[ (int) $campaign->id ] ) ? $counts[ (int) $campaign->id ] : array(); ?>
						<tr>
							<td><?php echo esc_html( $campaign->created_at ); ?></td>
							<td><?php echo esc_html( $campaign->label ); ?><br><small><?php echo esc_html( $campaign->email_type ); ?></small></td>
							<td><?php echo esc_html( ucfirst( $campaign->status ) ); ?></td>
							<td><?php echo esc_html( sprintf(
								/* translators: 1: total, 2: queued, 3: sending, 4: handed over, 5: failed, 6: skipped, 7: cancelled. */
								__( '%1$d in all: %2$d queued, %3$d sending, %4$d handed to the mail system, %5$d failed, %6$d skipped, %7$d cancelled.', 'cosplay-event-attendees-manager' ),
								array_sum( $c ),
								isset( $c['queued'] ) ? $c['queued'] : 0,
								isset( $c['sending'] ) ? $c['sending'] : 0,
								isset( $c['handed_over'] ) ? $c['handed_over'] : 0,
								isset( $c['failed'] ) ? $c['failed'] : 0,
								isset( $c['skipped'] ) ? $c['skipped'] : 0,
								isset( $c['cancelled'] ) ? $c['cancelled'] : 0
							) ); ?></td>
							<td>
								<?php if ( 'active' === $campaign->status ) : ?>
									<?php $this->queue_action_form( 'pause', $campaign->id, __( 'Pause', 'cosplay-event-attendees-manager' ) ); ?>
								<?php elseif ( 'paused' === $campaign->status ) : ?>
									<?php $this->queue_action_form( 'resume', $campaign->id, __( 'Resume', 'cosplay-event-attendees-manager' ) ); ?>
								<?php endif; ?>
								<?php if ( in_array( $campaign->status, array( 'active', 'paused' ), true ) ) : ?>
									<?php $this->queue_action_form( 'cancel', $campaign->id, __( 'Cancel', 'cosplay-event-attendees-manager' ), __( 'Click again to cancel the queued remainder', 'cosplay-event-attendees-manager' ) ); ?>
								<?php else : ?>
									<?php $this->queue_action_form( 'delete', $campaign->id, __( 'Delete record', 'cosplay-event-attendees-manager' ), __( 'Click again to delete this finished campaign record', 'cosplay-event-attendees-manager' ) ); ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Pausing stops later batches and keeps the queue. Cancelling cancels everybody still queued and clears their message text; a message already sending cannot be called back. A finished campaign record can be deleted here, which removes its queue rows and addresses; the Mail log is separate and stays until it is purged there. Message text is cleared as each row finishes either way.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php endif; ?>
			<?php
			$stuck_at = CEAM_Admin_Navigation::stuck_mail_threshold();
			$stuck    = $wpdb->get_results( $wpdb->prepare( "SELECT q.*, c.label, c.status AS campaign_status FROM {$tables['mail_queue']} q INNER JOIN {$tables['mail_campaigns']} c ON c.id = q.campaign_id WHERE q.status = 'sending' AND q.claimed_at <= %s ORDER BY q.id ASC", $stuck_at ) );
			if ( $stuck ) :
				?>
				<h2><?php esc_html_e( 'Interrupted sends', 'cosplay-event-attendees-manager' ); ?></h2>
				<p><?php esc_html_e( 'These rows were claimed more than 30 minutes ago and never finished, so the request probably crashed. CEAM cannot know whether the message was handed over and will not retry it by itself, because a silent duplicate is worse than a row waiting for a decision. Mark it failed to leave it unsent, or requeue it knowing the person may receive it twice.', 'cosplay-event-attendees-manager' ); ?></p>
				<table class="widefat striped"><tbody>
				<?php foreach ( $stuck as $row ) : ?>
					<tr><td><?php echo esc_html( $row->claimed_at ); ?></td><td><?php echo esc_html( $row->label ); ?></td><td><?php echo esc_html( $row->recipient_email ); ?></td><td>
						<?php $this->queue_action_form( 'stuck_failed', $row->id, __( 'Mark failed', 'cosplay-event-attendees-manager' ) ); ?>
						<?php if ( in_array( $row->campaign_status, array( 'active', 'paused' ), true ) ) : ?><?php $this->queue_action_form( 'stuck_requeue', $row->id, __( 'Requeue, may duplicate', 'cosplay-event-attendees-manager' ), __( 'Click again to requeue, knowing it may duplicate', 'cosplay-event-attendees-manager' ) ); ?><?php endif; ?>
					</td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Rejected past participant invitations', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Where the host discarded invitations it had accepted, paste the rejected addresses here, one a line or separated by commas. Nothing is changed or emailed by the preview. Only qualifying past participants with an invitation in the Mail log and nothing already queued can be marked rejected and queued again, through the same throttled queue. Somebody who has since registered is never emailed from here, and everybody not in the list is left alone. The pasted list itself is not stored.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php
			if ( isset( $_POST['ceam_rejected_preview'] ) ) {
				CEAM_Faults::check_admin_referer( 'ceam_rejected_preview' );
				$text   = isset( $_POST['ceam_rejected_text'] ) ? (string) wp_unslash( $_POST['ceam_rejected_text'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- length checked, then parsed and validated address by address.
				$parsed = strlen( $text ) > 20000 ? null : self::parse_address_list( $text );
				if ( null === $parsed || count( $parsed['emails'] ) > 500 ) {
					echo '<div class="notice notice-error inline"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-MAIL-013', __( 'That rejected list is too large to check safely: at most 500 addresses and 20,000 characters at a time. Nothing was changed or emailed. Split the list and preview each part.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
				} else {
					$found = self::classify_rejected( $parsed['emails'] );
					?>
					<div class="notice notice-info inline"><p><strong><?php echo esc_html( sprintf(
						/* translators: 1: matched, 2: registered, 3: queued, 4: unmatched, 5: duplicates, 6: invalid. */
						__( 'Preview only, nothing changed: %1$d matched and can be requeued, %2$d now registered, %3$d already queued, %4$d unmatched or never invited, %5$d duplicate(s), %6$d not an address.', 'cosplay-event-attendees-manager' ),
						count( $found['matched'] ),
						$found['registered'],
						$found['queued'],
						$found['unmatched'],
						$parsed['duplicates'],
						$parsed['invalid']
					) ); ?></strong></p>
					<?php if ( $found['matched'] ) : ?>
						<p><?php echo esc_html( self::bulk_warning_text( count( $found['matched'] ) ) ); ?></p>
						<ul>
						<?php foreach ( $found['matched'] as $recipient ) : ?>
							<li><?php echo esc_html( $recipient['name'] . ' <' . $recipient['email'] . '>' ); ?></li>
						<?php endforeach; ?>
						</ul>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="ceam_rejected_requeue">
							<?php wp_nonce_field( 'ceam_rejected_requeue' ); ?>
							<?php foreach ( $found['matched'] as $recipient ) : ?>
								<input type="hidden" name="ceam_rejected_emails[]" value="<?php echo esc_attr( $recipient['email'] ); ?>">
							<?php endforeach; ?>
							<p><button type="submit" class="button button-primary ceam-confirm-submit" data-ceam-confirm-label="<?php echo esc_attr( sprintf(
								/* translators: %d: invitations. */
								__( 'Click again to mark %d invitation(s) rejected and queue them again', 'cosplay-event-attendees-manager' ),
								count( $found['matched'] )
							) ); ?>"><?php esc_html_e( 'Mark rejected and queue again', 'cosplay-event-attendees-manager' ); ?></button></p>
						</form>
					<?php endif; ?>
					</div>
					<?php
				}
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=ceam-mail-queue' ) ); ?>">
				<?php wp_nonce_field( 'ceam_rejected_preview' ); ?>
				<p><label for="ceam_rejected_text"><?php esc_html_e( 'Rejected addresses', 'cosplay-event-attendees-manager' ); ?></label><br>
				<textarea id="ceam_rejected_text" name="ceam_rejected_text" class="large-text" rows="8" maxlength="20000"></textarea></p>
				<p><button type="submit" name="ceam_rejected_preview" value="1" class="button"><?php esc_html_e( 'Preview rejected list', 'cosplay-event-attendees-manager' ); ?></button></p>
			</form>
			<?php echo self::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data. ?>
		</div>
		<?php
	}

	/**
	 * Render the sent-mail log: paginated, newest first, with a
	 * type filter and the purge (bulk delete) housekeeping action.
	 *
	 * @return void
	 */
	public function render_log() {
		$this->access();
		wp_enqueue_style( 'ceam-admin' );
		global $wpdb;
		$tables     = CEAM_Database::get_table_names();
		$labels     = self::get_log_type_labels();
		$type       = isset( $_GET['ceam_type'] ) ? sanitize_key( wp_unslash( $_GET['ceam_type'] ) ) : '';
		if ( '' !== $type && ! isset( $labels[ $type ] ) ) {
			$type = '';
		}
		$per_page = 20;
		$page     = isset( $_GET['ceam_log_page'] ) ? max( 1, absint( $_GET['ceam_log_page'] ) ) : 1;
		$where    = '';
		$params   = array();
		if ( '' !== $type ) {
			$where    = ' WHERE email_type = %s';
			$params[] = $type;
		}
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['mail_log']}{$where}", $params ) );
		$pages = max( 1, (int) ceil( $total / $per_page ) );
		if ( $page > $pages ) {
			$page = $pages;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['mail_log']}{$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ) );
		$purged = isset( $_GET['ceam_purged'] ) ? absint( $_GET['ceam_purged'] ) : null;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Mail log', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( null !== $purged ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sprintf( _n( '%d log entry deleted.', '%d log entries deleted.', $purged, 'cosplay-event-attendees-manager' ), $purged ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Every email CEAM attempts is recorded here, and bulk campaigns are on the Mail queue screen until each row is handed over, failed or skipped. Handed to the mail system, including older rows stored as sent, means WordPress accepted the message; it is not proof of delivery, because a host can accept a message and discard it afterwards. Rejected means an administrator has since learned that happened. Entries are only ever removed by hand, using the purge below, and nothing expires automatically. Purging a past participant row removes it from the already invited check, and purging rows from the last hour also removes them from the hourly throttle, so do not purge recent mail to make room.', 'cosplay-event-attendees-manager' ); ?></p>
			<form method="get">
				<input type="hidden" name="page" value="ceam-mail-log">
				<p>
					<label for="ceam_type"><?php esc_html_e( 'Email type', 'cosplay-event-attendees-manager' ); ?></label>
					<select id="ceam_type" name="ceam_type">
						<option value=""><?php esc_html_e( 'All types', 'cosplay-event-attendees-manager' ); ?></option>
						<?php foreach ( $labels as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $type, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Filter', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?>
				</p>
			</form>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No emails have been logged yet.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ceam_mail_log_purge">
					<?php wp_nonce_field( 'ceam_mail_log_purge' ); ?>
					<div class="tablenav top">
						<div class="alignleft actions">
							<button type="submit" class="button ceam-confirm-submit" data-ceam-confirm-label="<?php esc_attr_e( 'Click again to delete the selected entries', 'cosplay-event-attendees-manager' ); ?>"><?php esc_html_e( 'Delete selected', 'cosplay-event-attendees-manager' ); ?></button>
						</div>
						<div class="tablenav-pages">
							<span class="displaying-num"><?php echo esc_html( sprintf( __( '%d entries', 'cosplay-event-attendees-manager' ), $total ) ); ?></span>
							<?php
							echo paginate_links( array(
								'base'      => add_query_arg( array( 'page' => 'ceam-mail-log', 'ceam_type' => $type, 'ceam_log_page' => '%#%' ), admin_url( 'admin.php' ) ),
								'format'    => '',
								'current'   => $page,
								'total'     => $pages,
								'prev_text' => '&lsaquo;',
								'next_text' => '&rsaquo;',
							) );
							?>
						</div>
						<br class="clear">
					</div>
					<table class="widefat striped">
						<thead>
							<tr>
								<td class="check-column"><input type="checkbox" id="ceam-log-select-all"></td>
								<th><?php esc_html_e( 'When', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Type', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Recipient', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Subject', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
								<th><?php esc_html_e( 'Details', 'cosplay-event-attendees-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<td class="check-column"><input type="checkbox" name="ceam_log_ids[]" value="<?php echo absint( $row->id ); ?>"></td>
									<td><?php echo esc_html( $row->sent_at ); ?></td>
									<td><?php echo esc_html( isset( $labels[ $row->email_type ] ) ? $labels[ $row->email_type ] : $row->email_type ); ?></td>
									<td><?php echo esc_html( $row->recipient_email ); ?><?php if ( $row->recipient_user_id ) : ?><br><small><?php echo esc_html( sprintf( __( 'User %d', 'cosplay-event-attendees-manager' ), $row->recipient_user_id ) ); ?></small><?php endif; ?></td>
									<td><?php echo esc_html( $row->subject ); ?></td>
									<td><?php echo esc_html( self::log_status_label( $row->status ) ); ?></td>
									<td><?php echo esc_html( $row->details ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<script>document.getElementById("ceam-log-select-all").addEventListener("change",function(){var boxes=document.querySelectorAll("input[name=\"ceam_log_ids[]\"]");for(var i=0;i<boxes.length;i++){boxes[i].checked=this.checked;}});</script>
					<?php echo self::confirm_submit_script(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed script, no user data. ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
