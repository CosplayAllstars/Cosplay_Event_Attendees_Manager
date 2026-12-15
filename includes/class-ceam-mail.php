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
	}

	/**
	 * Add the Announcements, Mail log and Email templates
	 * submenus.
	 *
	 * @return void
	 */
	public function add_menu_pages() {
		add_submenu_page(
			'ceam-dashboard',
			__( 'Announcements', 'cosplay-event-attendees-manager' ),
			__( 'Announcements', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-announcements',
			array( $this, 'render_announcements' )
		);
		add_submenu_page(
			'ceam-dashboard',
			__( 'Mail log', 'cosplay-event-attendees-manager' ),
			__( 'Mail log', 'cosplay-event-attendees-manager' ),
			'manage_options',
			'ceam-mail-log',
			array( $this, 'render_log' )
		);
		add_submenu_page(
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
				'label'   => __( 'Event announcements - the Announcements screen can email all CA Members (Q7, Q8). Members who opted out on My Profile never receive them (Q10).', 'cosplay-event-attendees-manager' ),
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
	 * logged as skipped, never an error.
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
			$sent ? 'sent' : 'failed',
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
	 * @param string $status         sent, failed or skipped.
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
	 * @return void
	 */
	public static function notify_registration_status( $user_id, $event_id, $new_status ) {
		if ( ! self::type_enabled( 'registration_status' ) ) {
			return;
		}
		$event        = self::get_event( $event_id );
		$placeholders = self::common_placeholders( get_userdata( $user_id ) ) + array(
			'{event_name}'          => $event ? $event->title : '',
			'{event_dates}'         => self::event_dates_text( $event ),
			'{registration_status}' => CEAM_Registration_Views::status_label( $new_status ),
			'{my_registrations_link}' => self::page_link( 'ceam_my_registrations' ),
		);
		list( $subject, $body ) = self::render_template( 'registration_status', $placeholders );
		self::send_to_user( 'registration_status', $user_id, $subject, $body );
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
	 * @return void
	 */
	public static function notify_membership_decision( $user_id, $decision ) {
		if ( ! self::type_enabled( 'membership_decision' ) ) {
			return;
		}
		$key          = 'approved' === $decision ? 'membership_approved' : 'membership_declined';
		$placeholders = self::common_placeholders( get_userdata( $user_id ) ) + array(
			'{login_link}'   => self::page_link( 'ceam_login' ),
			'{profile_link}' => self::page_link( 'ceam_member_profile' ),
		);
		list( $subject, $body ) = self::render_template( $key, $placeholders );
		self::send_to_user( $key, $user_id, $subject, $body );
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
	 * @return void
	 */
	public static function notify_proposal_outcome( $user_id, $character_name, $outcome, $admin_notes ) {
		if ( ! self::type_enabled( 'proposal_outcome' ) ) {
			return;
		}
		$placeholders = self::common_placeholders( get_userdata( $user_id ) ) + array(
			'{character_name}'  => $character_name,
			'{proposal_outcome}' => $outcome,
			'{admin_notes}'     => '' !== trim( (string) $admin_notes ) ? (string) $admin_notes : __( 'No notes were added.', 'cosplay-event-attendees-manager' ),
		);
		list( $subject, $body ) = self::render_template( 'proposal_outcome', $placeholders );
		self::send_to_user( 'proposal_outcome', $user_id, $subject, $body );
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
		self::broadcast( 'new_event', 'new_event', array(
			'{event_name}'       => $event->title,
			'{event_dates}'      => self::event_dates_text( $event ),
			'{registration_link}' => self::page_link( 'ceam_event_registration' ),
		) );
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
	 * @param int $count    Emails wp_mail() accepted.
	 * @return void
	 */
	private static function record_event_mailshot( $event_id, $count ) {
		$records                    = self::get_event_mailshot_records();
		$records[ (int) $event_id ] = array(
			'sent_at' => current_time( 'mysql' ),
			'count'   => (int) $count,
			'by'      => get_current_user_id(),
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
	 * @return int|null Emails wp_mail() accepted; 0 when the
	 *                  broadcast audience is empty (nothing is
	 *                  sent and no record is written); null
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
		) );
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
	 * Send a templated broadcast to every broadcast recipient,
	 * one email (and one log row) per member, with {member_name}
	 * filled per recipient.
	 *
	 * @param string $log_type          Log type key.
	 * @param string $template_key      Template key.
	 * @param array  $extra_placeholders Placeholders beyond the common set.
	 * @return int Number of emails wp_mail() accepted.
	 */
	public static function broadcast( $log_type, $template_key, $extra_placeholders = array() ) {
		$sent = 0;
		foreach ( self::broadcast_recipients() as $user ) {
			$placeholders = self::common_placeholders( $user ) + $extra_placeholders;
			list( $subject, $body ) = self::render_template( $template_key, $placeholders );
			if ( self::send_to_user( $log_type, $user->ID, $subject, $body ) ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * Send an admin-composed announcement (subject/body as typed
	 * on the Announcements screen) to every broadcast recipient.
	 * {member_name}, {site_name} and {site_url} are replaced per
	 * recipient.
	 *
	 * @param string $subject Subject as typed.
	 * @param string $body    Body as typed.
	 * @return int Number of emails wp_mail() accepted.
	 */
	public static function send_announcement( $subject, $body ) {
		$sent = 0;
		foreach ( self::broadcast_recipients() as $user ) {
			$placeholders = self::placeholder_aliases( self::common_placeholders( $user ) );
			if ( self::send_to_user( 'announcement', $user->ID, strtr( $subject, $placeholders ), strtr( $body, $placeholders ) ) ) {
				++$sent;
			}
		}
		return $sent;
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
	 * @return int Number of emails wp_mail() accepted.
	 */
	public static function send_ported_members_email() {
		$sent = 0;
		foreach ( self::ported_member_ids() as $user_id ) {
			$placeholders = self::common_placeholders( get_userdata( $user_id ) ) + array(
				'{login_link}'   => self::page_link( 'ceam_login' ),
				'{profile_link}' => self::page_link( 'ceam_member_profile' ),
			);
			list( $subject, $body ) = self::render_template( 'ported_members', $placeholders );
			if ( self::send_to_user( 'ported_members', $user_id, $subject, $body ) ) {
				++$sent;
			}
		}
		update_option( self::PORTED_SENT_OPTION, array(
			'sent_at' => current_time( 'mysql' ),
			'count'   => $sent,
			'by'      => get_current_user_id(),
		) );
		return $sent;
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
		$log = self::past_participant_mail_log();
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
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT recipient_email, status, sent_at FROM {$tables['mail_log']} WHERE email_type = %s AND status IN ('sent', 'failed') ORDER BY sent_at ASC, id ASC", 'past_participant' ) );
		$log    = array();
		foreach ( (array) $rows as $row ) {
			$key = strtolower( trim( (string) $row->recipient_email ) );
			if ( '' === $key || ! in_array( $row->status, array( 'sent', 'failed' ), true ) ) {
				continue;
			}
			if ( ! isset( $log[ $key ] ) ) {
				$log[ $key ] = array( 'sent' => '', 'failed' => '' );
			}
			$log[ $key ][ $row->status ] = (string) $row->sent_at;
		}
		return $log;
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

	/**
	 * Send the past-participant invitation to one person.
	 * Called only from the Email templates screen's send
	 * handler - never automatically.
	 *
	 * @param string $email Recipient address.
	 * @param string $name  Recipient's name from their history entry.
	 * @return bool True when wp_mail() accepted the message.
	 */
	public static function send_past_participant_invitation( $email, $name ) {
		$placeholders = array(
			'{participant_name}' => (string) $name,
			'{register_link}'    => self::register_link(),
			'{login_link}'       => self::page_link( 'ceam_login' ),
			'{site_name}'        => (string) get_bloginfo( 'name' ),
			'{site_url}'         => home_url( '/' ),
		);
		list( $subject, $body ) = self::render_template( 'past_participant', $placeholders );
		return self::send( 'past_participant', $email, 0, $subject, $body );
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
		$by_email = array();
		foreach ( self::past_participant_recipients() as $recipient ) {
			$by_email[ strtolower( $recipient['email'] ) ] = $recipient;
		}
		$sent = 0;
		$seen = array();
		foreach ( $selected as $email ) {
			$key = strtolower( (string) $email );
			// 0.73.1: one invitation per address per send,
			// however many times a stale or tampered form
			// repeats it.
			if ( isset( $seen[ $key ] ) || ! isset( $by_email[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			if ( self::send_past_participant_invitation( $by_email[ $key ]['email'], $by_email[ $key ]['name'] ) ) {
				++$sent;
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-email-templates', 'ceam_template' => 'past_participant', 'ceam_pp_sent' => $sent ), admin_url( 'admin.php' ) ) );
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
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-settings', 'ceam_test_mail' => $sent ? 'sent' : 'failed' ), admin_url( 'admin.php' ) ) );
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
		$subject = isset( $_POST['ceam_announcement_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_announcement_subject'] ) ) : '';
		$body    = isset( $_POST['ceam_announcement_body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ceam_announcement_body'] ) ) : '';
		if ( '' === $subject || '' === $body || ! self::type_enabled( 'announcement' ) ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-announcements', 'ceam_announcement' => 'error' ), admin_url( 'admin.php' ) ) );
			exit;
		}
		$sent = self::send_announcement( $subject, $body );
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-announcements', 'ceam_announcement' => 'sent', 'ceam_sent_count' => $sent ), admin_url( 'admin.php' ) ) );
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
		$pp_sent    = isset( $_GET['ceam_pp_sent'] ) ? absint( $_GET['ceam_pp_sent'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only.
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
				<div class="notice notice-success"><p><?php echo esc_html( sprintf( _n( 'Invitation sent to %d recipient. The send is recorded in the Mail log.', 'Invitations sent to %d recipients. The sends are recorded in the Mail log.', $pp_sent, 'cosplay-event-attendees-manager' ), $pp_sent ) ); ?></p></div>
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
		$not_invited_count = count( $recipients ) - $invited_count;
		?>
		<p><strong><?php echo esc_html( sprintf(
			/* translators: 1: qualifying addresses, 2: already invited, 3: not yet invited. */
			__( 'Qualifying addresses: %1$d. Already invited: %2$d. Not yet invited: %3$d.', 'cosplay-event-attendees-manager' ),
			count( $recipients ),
			$invited_count,
			$not_invited_count
		) ); ?></strong></p>
		<p><?php esc_html_e( 'Already invited comes from the CEAM mail log: a past participant invitation WordPress accepted for that address, with the latest date shown. Accepted is not proof of delivery, a failed attempt does not count as an invitation, and purging a row from the Mail log removes it from this check. Select all ticks only the people not yet invited. Somebody already invited can still be ticked by hand, one row at a time, where a second invitation is really meant.', 'cosplay-event-attendees-manager' ); ?></p>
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
				$not_invited_count
			) ); ?></label></p>
			<table class="widefat striped" style="max-width: 1100px;">
				<thead><tr><td class="check-column"></td><th><?php esc_html_e( 'Name', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Email', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Years they took part', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Invited', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Check before sending', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $recipients as $recipient ) : ?>
						<tr>
							<td class="check-column"><input type="checkbox" name="ceam_pp_recipients[]" value="<?php echo esc_attr( $recipient['email'] ); ?>"<?php echo '' !== $recipient['invited_at'] ? ' data-ceam-invited="1"' : ''; ?> aria-label="<?php echo esc_attr( sprintf(
								/* translators: 1: person name, 2: email address. */
								__( 'Select %1$s (%2$s)', 'cosplay-event-attendees-manager' ),
								$recipient['name'],
								$recipient['email']
							) ); ?>"></td>
							<td><?php echo esc_html( $recipient['name'] ); ?></td>
							<td><?php echo esc_html( $recipient['email'] ); ?></td>
							<td><?php echo esc_html( implode( ', ', $recipient['years'] ) ); ?></td>
							<td>
								<?php if ( '' !== $recipient['invited_at'] ) : ?>
									<strong><?php echo esc_html( sprintf(
										/* translators: %s: latest invited date. */
										__( 'Already invited: %s', 'cosplay-event-attendees-manager' ),
										self::past_participant_log_date( $recipient['invited_at'] )
									) ); ?></strong>
								<?php else : ?>
									<?php esc_html_e( 'Not invited', 'cosplay-event-attendees-manager' ); ?>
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
			<p><button type="submit" id="ceam-pp-send" class="button button-primary ceam-confirm-submit" data-ceam-confirm-label="<?php esc_attr_e( 'Click again to send the invitations', 'cosplay-event-attendees-manager' ); ?>" data-ceam-confirm-one="<?php esc_attr_e( 'Click again to send the invitation to 1 selected person', 'cosplay-event-attendees-manager' ); ?>" data-ceam-confirm-many="<?php esc_attr_e( 'Click again to send invitations to %d selected people', 'cosplay-event-attendees-manager' ); ?>"><?php esc_html_e( 'Send invitation to selected', 'cosplay-event-attendees-manager' ); ?></button></p>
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
	 * Render the Announcements screen (Q7, Q8): compose a subject
	 * and body and send them to all CA Members, minus opt-outs.
	 * The recipient count is shown before sending.
	 *
	 * @return void
	 */
	public function render_announcements() {
		$this->access();
		wp_enqueue_style( 'ceam-admin' );
		$enabled    = self::type_enabled( 'announcement' );
		$recipients = self::broadcast_recipients();
		$total      = count( (array) get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) ) );
		$result     = isset( $_GET['ceam_announcement'] ) ? sanitize_key( wp_unslash( $_GET['ceam_announcement'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Event announcements', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( 'sent' === $result ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( sprintf( __( 'Announcement sent. wp_mail() accepted %d email(s); every send is recorded in the Mail log.', 'cosplay-event-attendees-manager' ), isset( $_GET['ceam_sent_count'] ) ? absint( $_GET['ceam_sent_count'] ) : 0 ) ); ?></p></div>
			<?php elseif ( 'error' === $result ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-008', __( 'The announcement was not sent. Enter a subject and a message, and check that announcement emails are switched on in Settings.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Announcements go to all CA Members - not just the members registered for one event - so they work as promotion to the whole membership. Members who unticked "Email me about new events and announcements" on My Profile are never included.', 'cosplay-event-attendees-manager' ); ?></p>
			<p>
				<?php
				echo esc_html( sprintf(
					/* translators: 1: members who will receive it, 2: total CA Members, 3: opted-out members. */
					__( '%1$d of %2$d CA Members will receive this announcement (%3$d opted out).', 'cosplay-event-attendees-manager' ),
					count( $recipients ),
					$total,
					$total - count( $recipients )
				) );
				?>
			</p>
			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-MAIL-009', __( 'Announcement emails are switched off in Settings (Notifications), so this form cannot send. Turn them on there first.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ceam_send_announcement">
					<?php wp_nonce_field( 'ceam_send_announcement' ); ?>
					<table class="form-table" role="presentation">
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
					<?php submit_button( __( 'Send announcement', 'cosplay-event-attendees-manager' ) ); ?>
				</form>
			<?php endif; ?>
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
			<p><?php esc_html_e( 'Every email the plugin sends is recorded here - what was sent, to whom, when, and whether wp_mail() reported success. A "sent" entry means WordPress handed the message to the mail system; it is not proof of delivery. Entries are only ever removed by hand, using the purge below - nothing expires automatically.', 'cosplay-event-attendees-manager' ); ?></p>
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
									<td><?php echo esc_html( ucfirst( $row->status ) ); ?></td>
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
