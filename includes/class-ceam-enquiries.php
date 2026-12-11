<?php
/**
 * Event appearance enquiries (0.54.0, Release A).
 *
 * An enquiry is not an event, and an organiser is not a
 * member. A public submission (the form is off by default)
 * or an administrator's manual entry creates one private
 * enquiry; nothing is published and no member is mailed
 * automatically. Administrators review it in a private
 * inbox, keep internal notes, link a private organiser
 * and venue record if they choose, write a member-safe
 * summary, and only then convert it - through a review
 * screen with an explicit allow-list of fields - into a
 * real CEAM event. Member interest reuses the existing
 * undated-event vote, and the vote invitation is always
 * sent by hand.
 *
 * Deliberately not here (later releases): organiser
 * accounts or a shared thread, attachments, inbound email
 * parsing, a public organiser or venue directory, record
 * merging, and silent retention deletion. The messages
 * and tokens tables have room for the thread; Release A
 * writes internal notes and verification tokens only.
 *
 * Access is manage_options, like every CEAM admin screen.
 * A small named enquiry capability was considered and
 * deferred: it would need role setup, a user picker and
 * its own testing, and the admin team is small.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Enquiries {

	const PAGE_SLUG = 'ceam-enquiries';

	/** Minimum seconds between the form being drawn and sent. */
	const MIN_FORM_SECONDS = 3;

	/** Most links allowed across all free-text boxes together. */
	const MAX_FREE_TEXT_LINKS = 3;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_shortcode( 'ceam_appearance_enquiry', array( $this, 'render_public_form' ) );
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_enquiry_action', array( $this, 'handle_admin_action' ) );
		add_action( 'init', array( $this, 'handle_verification' ) );
	}

	/**
	 * Add the Event enquiries submenu.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_submenu_page(
			'ceam-dashboard',
			__( 'Event enquiries', 'cosplay-event-attendees-manager' ),
			__( 'Event enquiries', 'cosplay-event-attendees-manager' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_admin' )
		);
	}

	// ---------------------------------------------------------------
	// Settings. Fallbacks are applied here, where the values are
	// read, and no 'default' is registered - the house pattern.
	// ---------------------------------------------------------------

	public static function form_enabled() {
		return 'yes' === get_option( 'ceam_enquiry_form_enabled', '' );
	}

	public static function verification_enabled() {
		return 'no' !== get_option( 'ceam_enquiry_verification', '' );
	}

	public static function alert_recipient() {
		$value = trim( (string) get_option( 'ceam_enquiry_alert_recipient', '' ) );
		return '' !== $value && is_email( $value ) ? $value : CEAM_Mail::get_admin_recipient();
	}

	/** The response-time wording, blank by default: no promise. */
	public static function response_promise() {
		return trim( (string) get_option( 'ceam_enquiry_response_promise', '' ) );
	}

	public static function privacy_url() {
		return trim( (string) get_option( 'ceam_enquiry_privacy_url', '' ) );
	}

	public static function privacy_contact() {
		$value = trim( (string) get_option( 'ceam_enquiry_privacy_contact', '' ) );
		return '' !== $value ? $value : __( 'Cosplay Allstars, via the site administrator', 'cosplay-event-attendees-manager' );
	}

	public static function privacy_version() {
		return trim( (string) get_option( 'ceam_enquiry_privacy_version', '' ) );
	}

	/**
	 * One whole-number setting, clamped to a sane range.
	 *
	 * @param string $option   Option name.
	 * @param int    $fallback Default when never saved or invalid.
	 * @param int    $min      Smallest accepted value.
	 * @param int    $max      Largest accepted value.
	 * @return int
	 */
	public static function int_setting( $option, $fallback, $min, $max ) {
		$value = get_option( $option, '' );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return $fallback;
		}
		return max( $min, min( $max, (int) $value ) );
	}

	public static function token_days() {
		return self::int_setting( 'ceam_enquiry_token_days', 7, 1, 60 );
	}

	// ---------------------------------------------------------------
	// Vocabularies. Keys are stored; labels are shown.
	// ---------------------------------------------------------------

	public static function statuses() {
		return array(
			'unverified'             => __( 'Unverified', 'cosplay-event-attendees-manager' ),
			'new'                    => __( 'New', 'cosplay-event-attendees-manager' ),
			'reviewing'              => __( 'Reviewing', 'cosplay-event-attendees-manager' ),
			'awaiting_organiser'     => __( 'Awaiting organiser', 'cosplay-event-attendees-manager' ),
			'approved_for_interest'  => __( 'Approved for member interest', 'cosplay-event-attendees-manager' ),
			'interest_open'          => __( 'Member interest open', 'cosplay-event-attendees-manager' ),
			'interest_closed'        => __( 'Member interest closed', 'cosplay-event-attendees-manager' ),
			'provisionally_accepted' => __( 'Provisionally accepted', 'cosplay-event-attendees-manager' ),
			'confirmed'              => __( 'Confirmed', 'cosplay-event-attendees-manager' ),
			'declined'               => __( 'Declined', 'cosplay-event-attendees-manager' ),
			'withdrawn'              => __( 'Withdrawn', 'cosplay-event-attendees-manager' ),
			'on_hold'                => __( 'On hold', 'cosplay-event-attendees-manager' ),
			'duplicate'              => __( 'Duplicate', 'cosplay-event-attendees-manager' ),
			'spam'                   => __( 'Spam', 'cosplay-event-attendees-manager' ),
			'archived'               => __( 'Archived', 'cosplay-event-attendees-manager' ),
		);
	}

	public static function sources() {
		return array(
			'public_form' => __( 'Website form', 'cosplay-event-attendees-manager' ),
			'email'       => __( 'Email', 'cosplay-event-attendees-manager' ),
			'phone'       => __( 'Phone', 'cosplay-event-attendees-manager' ),
			'text'        => __( 'Text message', 'cosplay-event-attendees-manager' ),
			'messenger'   => __( 'Messenger', 'cosplay-event-attendees-manager' ),
			'whatsapp'    => __( 'WhatsApp', 'cosplay-event-attendees-manager' ),
			'in_person'   => __( 'In person', 'cosplay-event-attendees-manager' ),
			'other'       => __( 'Other', 'cosplay-event-attendees-manager' ),
		);
	}

	public static function event_types() {
		return array(
			'carnival_parade'    => __( 'Carnival or parade', 'cosplay-event-attendees-manager' ),
			'festival_fete'      => __( 'Festival, fete or community event', 'cosplay-event-attendees-manager' ),
			'charity_fundraiser' => __( 'Charity fundraiser', 'cosplay-event-attendees-manager' ),
			'comic_con'          => __( 'Comic con or cosplay event', 'cosplay-event-attendees-manager' ),
			'school_youth'       => __( 'School or youth event', 'cosplay-event-attendees-manager' ),
			'corporate'          => __( 'Business or corporate', 'cosplay-event-attendees-manager' ),
			'private_party'      => __( 'Private party', 'cosplay-event-attendees-manager' ),
			'photo_promo'        => __( 'Photo, film or promotion', 'cosplay-event-attendees-manager' ),
			'other'              => __( 'Other', 'cosplay-event-attendees-manager' ),
		);
	}

	public static function decline_reasons() {
		return array(
			''                       => __( 'Not recorded', 'cosplay-event-attendees-manager' ),
			'date_clash'             => __( 'Date clash', 'cosplay-event-attendees-manager' ),
			'insufficient_volunteers' => __( 'Insufficient volunteers', 'cosplay-event-attendees-manager' ),
			'distance'               => __( 'Distance', 'cosplay-event-attendees-manager' ),
			'late_notice'            => __( 'Late notice', 'cosplay-event-attendees-manager' ),
			'unsuitable'             => __( 'Unsuitable', 'cosplay-event-attendees-manager' ),
			'facilities_safeguarding' => __( 'Facilities or safeguarding', 'cosplay-event-attendees-manager' ),
			'costs_logistics'        => __( 'Costs or logistics', 'cosplay-event-attendees-manager' ),
			'characters_unavailable' => __( 'Characters unavailable', 'cosplay-event-attendees-manager' ),
			'no_response'            => __( 'No response', 'cosplay-event-attendees-manager' ),
			'other'                  => __( 'Other', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * The enquiry fields, in form order. One definition
	 * drives the public form, the manual-entry form, the
	 * sanitiser and the detail screen, so they cannot drift.
	 * Conditional questions are ordinary labelled fields -
	 * no JavaScript is needed, and the server checks the
	 * conditions that matter.
	 *
	 * @return array Key => definition.
	 */
	private static function fields() {
		$you    = __( 'About you', 'cosplay-event-attendees-manager' );
		$event  = __( 'About the event', 'cosplay-event-attendees-manager' );
		$when   = __( 'When and where', 'cosplay-event-attendees-manager' );
		$ask    = __( 'What you would like', 'cosplay-event-attendees-manager' );
		$pract  = __( 'Practical details (optional)', 'cosplay-event-attendees-manager' );
		return array(
			'contact_name'        => array( $you, __( 'Your name', 'cosplay-event-attendees-manager' ), 'text', 200, null, '' ),
			'organisation_name'   => array( $you, __( 'Organisation or organiser', 'cosplay-event-attendees-manager' ), 'text', 200, null, __( 'For a private event, your own name or "Individual" is fine.', 'cosplay-event-attendees-manager' ) ),
			'organisation_type'   => array( $you, __( 'Organisation type (optional)', 'cosplay-event-attendees-manager' ), 'select', 50, array(
				''          => __( 'Please choose', 'cosplay-event-attendees-manager' ),
				'charity'   => __( 'Charity', 'cosplay-event-attendees-manager' ),
				'community' => __( 'Community group', 'cosplay-event-attendees-manager' ),
				'council'   => __( 'Council or public body', 'cosplay-event-attendees-manager' ),
				'school'    => __( 'School or youth organisation', 'cosplay-event-attendees-manager' ),
				'business'  => __( 'Business', 'cosplay-event-attendees-manager' ),
				'individual' => __( 'Individual', 'cosplay-event-attendees-manager' ),
				'other'     => __( 'Other', 'cosplay-event-attendees-manager' ),
			), '' ),
			'contact_role'        => array( $you, __( 'Your role (optional)', 'cosplay-event-attendees-manager' ), 'text', 100, null, '' ),
			'contact_email'       => array( $you, __( 'Email address', 'cosplay-event-attendees-manager' ), 'email', 100, null, '' ),
			'contact_phone'       => array( $you, __( 'Phone (optional)', 'cosplay-event-attendees-manager' ), 'tel', 50, null, '' ),
			'preferred_contact'   => array( $you, __( 'Preferred contact (optional)', 'cosplay-event-attendees-manager' ), 'select', 30, array(
				''      => __( 'No preference', 'cosplay-event-attendees-manager' ),
				'email' => __( 'Email', 'cosplay-event-attendees-manager' ),
				'phone' => __( 'Phone', 'cosplay-event-attendees-manager' ),
			), '' ),
			'website_url'         => array( $you, __( 'Website or social link (optional)', 'cosplay-event-attendees-manager' ), 'url', 255, null, '' ),
			'event_title'         => array( $event, __( 'Event name', 'cosplay-event-attendees-manager' ), 'text', 200, null, '' ),
			'event_type'          => array( $event, __( 'Event type', 'cosplay-event-attendees-manager' ), 'select', 50, array( '' => __( 'Please choose', 'cosplay-event-attendees-manager' ) ) + self::event_types(), __( 'Private party: please give the general type only. Do not include a child\'s name, exact age, school or photo.', 'cosplay-event-attendees-manager' ) ),
			'event_description'   => array( $event, __( 'About the event (optional)', 'cosplay-event-attendees-manager' ), 'textarea', 4000, null, '' ),
			'charity_name'        => array( $event, __( 'Charity or cause (charity fundraisers)', 'cosplay-event-attendees-manager' ), 'text', 200, null, '' ),
			'charity_number'      => array( $event, __( 'Registered charity number (optional)', 'cosplay-event-attendees-manager' ), 'text', 50, null, '' ),
			'attendance_band'     => array( $event, __( 'Expected attendance (optional)', 'cosplay-event-attendees-manager' ), 'select', 30, array(
				''           => __( 'Not known yet', 'cosplay-event-attendees-manager' ),
				'under_100'  => __( 'Under 100', 'cosplay-event-attendees-manager' ),
				'100_499'    => '100-499',
				'500_1999'   => '500-1,999',
				'2000_4999'  => '2,000-4,999',
				'5000_plus'  => '5,000+',
			), '' ),
			'indoor_outdoor'      => array( $event, __( 'Indoor or outdoor (optional)', 'cosplay-event-attendees-manager' ), 'select', 30, array(
				''        => __( 'Not known yet', 'cosplay-event-attendees-manager' ),
				'indoor'  => __( 'Indoor', 'cosplay-event-attendees-manager' ),
				'outdoor' => __( 'Outdoor', 'cosplay-event-attendees-manager' ),
				'both'    => __( 'Both', 'cosplay-event-attendees-manager' ),
			), '' ),
			'date_mode'           => array( $when, __( 'Dates', 'cosplay-event-attendees-manager' ), 'select', 30, array(
				'fixed'       => __( 'Fixed date(s)', 'cosplay-event-attendees-manager' ),
				'provisional' => __( 'Provisional date(s)', 'cosplay-event-attendees-manager' ),
				'month_range' => __( 'A month or range', 'cosplay-event-attendees-manager' ),
				'undecided'   => __( 'Not yet decided', 'cosplay-event-attendees-manager' ),
			), '' ),
			'start_date'          => array( $when, __( 'Start date (fixed or provisional)', 'cosplay-event-attendees-manager' ), 'date', 10, null, '' ),
			'end_date'            => array( $when, __( 'End date (if more than one day)', 'cosplay-event-attendees-manager' ), 'date', 10, null, '' ),
			'planned_month'       => array( $when, __( 'Planned month (if dates are not fixed)', 'cosplay-event-attendees-manager' ), 'month', 7, null, '' ),
			'date_notes'          => array( $when, __( 'Date notes or range (optional)', 'cosplay-event-attendees-manager' ), 'textarea', 1000, null, '' ),
			'times_text'          => array( $when, __( 'Approximate times', 'cosplay-event-attendees-manager' ), 'text', 200, null, __( '"Not known yet" is a perfectly good answer.', 'cosplay-event-attendees-manager' ) ),
			'venue_name'          => array( $when, __( 'Venue name', 'cosplay-event-attendees-manager' ), 'text', 200, null, __( 'Leave empty and tick below if the venue is not confirmed. Please do not give a home address.', 'cosplay-event-attendees-manager' ) ),
			'venue_not_confirmed' => array( $when, __( 'Venue not confirmed yet', 'cosplay-event-attendees-manager' ), 'checkbox', 1, null, '' ),
			'venue_town'          => array( $when, __( 'Town or area', 'cosplay-event-attendees-manager' ), 'text', 100, null, '' ),
			'venue_postcode'      => array( $when, __( 'Venue postcode (optional)', 'cosplay-event-attendees-manager' ), 'text', 20, null, '' ),
			'request_details'     => array( $ask, __( 'What would you like Cosplay Allstars to do?', 'cosplay-event-attendees-manager' ), 'textarea', 4000, null, '' ),
			'volunteers_hoped'    => array( $ask, __( 'How many volunteers are you hoping for? (optional)', 'cosplay-event-attendees-manager' ), 'text', 100, null, __( 'We can never guarantee numbers; this just helps us plan.', 'cosplay-event-attendees-manager' ) ),
			'characters_requested' => array( $ask, __( 'Franchises or character types (optional)', 'cosplay-event-attendees-manager' ), 'textarea', 2000, null, __( 'Particular characters can never be guaranteed.', 'cosplay-event-attendees-manager' ) ),
			'activities_requested' => array( $ask, __( 'Parade, stall, photo area, stage or other activities (optional)', 'cosplay-event-attendees-manager' ), 'textarea', 2000, null, __( 'For a parade, the route length and assembly time help if you know them.', 'cosplay-event-attendees-manager' ) ),
			'facilities_notes'    => array( $pract, __( 'Changing space, storage and toilets', 'cosplay-event-attendees-manager' ), 'textarea', 2000, null, '' ),
			'access_notes'        => array( $pract, __( 'Parking, travel and access', 'cosplay-event-attendees-manager' ), 'textarea', 2000, null, '' ),
			'expenses_notes'      => array( $pract, __( 'Expenses, donation or fee', 'cosplay-event-attendees-manager' ), 'textarea', 2000, null, __( 'Please do not include bank details.', 'cosplay-event-attendees-manager' ) ),
			'responsible_adults'  => array( $pract, __( 'School or youth event: responsible adults will be present throughout', 'cosplay-event-attendees-manager' ), 'checkbox', 1, null, __( 'Please collect no child data here; we never need children\'s names or details.', 'cosplay-event-attendees-manager' ) ),
			'safeguarding_notes'  => array( $pract, __( 'Safeguarding or photography notes', 'cosplay-event-attendees-manager' ), 'textarea', 2000, null, '' ),
			'answer_by'           => array( $pract, __( 'Date you need an answer by', 'cosplay-event-attendees-manager' ), 'date', 10, null, '' ),
			'heard_from'          => array( $pract, __( 'How did you hear about Cosplay Allstars?', 'cosplay-event-attendees-manager' ), 'text', 100, null, '' ),
			'additional_info'     => array( $pract, __( 'Anything else', 'cosplay-event-attendees-manager' ), 'textarea', 4000, null, '' ),
		);
	}

	// ---------------------------------------------------------------
	// Small shared helpers
	// ---------------------------------------------------------------

	private static function tables() {
		return CEAM_Database::get_table_names();
	}

	private static function db_ready() {
		return CEAM_DB_VERSION === get_option( 'ceam_db_version' );
	}

	private static function limit( $value, $max ) {
		$value = (string) $value;
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/** A real Y-m-d date, or '' for anything else. */
	private static function valid_date( $value ) {
		$value = trim( (string) $value );
		$date  = DateTime::createFromFormat( '!Y-m-d', $value );
		return $date && $date->format( 'Y-m-d' ) === $value ? $value : '';
	}

	/** A real Y-m month, or '' for anything else. */
	private static function valid_month( $value ) {
		$value = trim( (string) $value );
		$date  = DateTime::createFromFormat( '!Y-m', $value );
		return $date && $date->format( 'Y-m' ) === $value ? $value : '';
	}

	/** Lower-case, punctuation-light form for dedupe suggestions. */
	private static function normalised( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9]+/', ' ', $value );
		return trim( preg_replace( '/\s+/', ' ', (string) $value ) );
	}

	private static function domain_of( $url, $email = '' ) {
		$host = $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
		if ( ! $host && $email && false !== strpos( $email, '@' ) ) {
			$host = substr( $email, strrpos( $email, '@' ) + 1 );
		}
		return self::limit( preg_replace( '/^www\./', '', strtolower( trim( (string) $host ) ) ), 200 );
	}

	private static function get_enquiry( $id ) {
		global $wpdb;
		$t = self::tables();
		return $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['enquiries']} WHERE id = %d", $id ) ) : null;
	}

	/**
	 * Append one activity row and move the enquiry's last
	 * activity time. Details stay small and non-sensitive:
	 * never a token, never message text.
	 *
	 * @param int    $enquiry_id Enquiry ID.
	 * @param string $type       Activity type key.
	 * @param string $actor_type admin, organiser or system.
	 * @param string $from       Previous status, or ''.
	 * @param string $to         New status, or ''.
	 * @param int    $event_id   Linked event ID, or 0.
	 * @param string $details    Small plain-text detail.
	 * @return void
	 */
	private static function activity( $enquiry_id, $type, $actor_type = 'admin', $from = '', $to = '', $event_id = 0, $details = '' ) {
		global $wpdb;
		$t   = self::tables();
		$now = current_time( 'mysql' );
		$wpdb->insert( $t['enquiry_activity'], array(
			'enquiry_id'    => (int) $enquiry_id,
			'activity_type' => $type,
			'actor_type'    => $actor_type,
			'actor_user_id' => 'admin' === $actor_type ? get_current_user_id() : 0,
			'from_status'   => $from,
			'to_status'     => $to,
			'event_id'      => (int) $event_id,
			'details'       => self::limit( $details, 500 ),
			'created_at'    => $now,
		) );
		$wpdb->update( $t['enquiries'], array( 'last_activity_at' => $now, 'updated_at' => $now ), array( 'id' => (int) $enquiry_id ) );
	}

	/**
	 * A reference with a random component, so it exposes no
	 * enquiry volume and is never a password:
	 * CA-ENQ-2026-XXXXXX from an unambiguous alphabet.
	 *
	 * @return string Unused reference.
	 */
	private static function new_reference() {
		global $wpdb;
		$t        = self::tables();
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		for ( $try = 0; $try < 20; $try++ ) {
			$random = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$random .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
			}
			$reference = 'CA-ENQ-' . current_time( 'Y' ) . '-' . $random;
			if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['enquiries']} WHERE reference = %s LIMIT 1", $reference ) ) ) {
				return $reference;
			}
		}
		return 'CA-ENQ-' . current_time( 'Y' ) . '-' . strtoupper( wp_generate_password( 10, false, false ) );
	}

	/**
	 * Sanitise the posted enquiry fields against the one
	 * field definition. Selects are allow-lists, dates must
	 * be real, everything is length-limited.
	 *
	 * @param array $post Unslashed POST data.
	 * @return array Key => string or int value.
	 */
	private static function collect( $post ) {
		$values = array();
		foreach ( self::fields() as $key => $field ) {
			list( $section, $label, $type, $max, $options, $help ) = $field;
			$raw = isset( $post[ 'ceam_enq_' . $key ] ) && is_scalar( $post[ 'ceam_enq_' . $key ] ) ? $post[ 'ceam_enq_' . $key ] : '';
			if ( 'checkbox' === $type ) {
				$values[ $key ] = $raw ? 1 : 0;
			} elseif ( 'select' === $type ) {
				$raw            = sanitize_key( (string) $raw );
				$values[ $key ] = isset( $options[ $raw ] ) ? $raw : '';
			} elseif ( 'textarea' === $type ) {
				$values[ $key ] = self::limit( sanitize_textarea_field( (string) $raw ), $max );
			} elseif ( 'date' === $type ) {
				$values[ $key ] = self::valid_date( sanitize_text_field( (string) $raw ) );
			} elseif ( 'month' === $type ) {
				$values[ $key ] = self::valid_month( sanitize_text_field( (string) $raw ) );
			} elseif ( 'email' === $type ) {
				$values[ $key ] = self::limit( strtolower( sanitize_email( trim( (string) $raw ) ) ), $max );
			} elseif ( 'url' === $type ) {
				$url            = esc_url_raw( trim( (string) $raw ), array( 'http', 'https' ) );
				$values[ $key ] = self::limit( $url, $max );
			} else {
				$values[ $key ] = self::limit( sanitize_text_field( (string) $raw ), $max );
			}
		}
		if ( '' === $values['date_mode'] ) {
			$values['date_mode'] = 'undecided';
		}
		$values['venue_postcode'] = strtoupper( $values['venue_postcode'] );
		return $values;
	}

	/**
	 * Field errors for one collected enquiry. The public
	 * form is strict; a manual entry is deliberately light,
	 * because a real enquiry that arrived by phone may know
	 * almost nothing yet, and may have no email address.
	 *
	 * @param array $v      Collected values.
	 * @param bool  $manual Whether this is a manual entry.
	 * @return array Key => plain-English error.
	 */
	private static function validate( $v, $manual ) {
		$errors   = array();
		$required = __( 'Please fill this in.', 'cosplay-event-attendees-manager' );
		if ( $manual ) {
			if ( '' === $v['event_title'] ) {
				$errors['event_title'] = $required;
			}
			if ( '' === $v['contact_name'] && '' === $v['organisation_name'] ) {
				$errors['contact_name'] = __( 'Give at least a contact name or an organisation.', 'cosplay-event-attendees-manager' );
			}
			if ( '' !== $v['contact_email'] && ! is_email( $v['contact_email'] ) ) {
				$errors['contact_email'] = __( 'That email address does not look right.', 'cosplay-event-attendees-manager' );
			}
		} else {
			foreach ( array( 'contact_name', 'organisation_name', 'event_title', 'event_type', 'times_text', 'venue_town', 'request_details' ) as $key ) {
				if ( '' === $v[ $key ] ) {
					$errors[ $key ] = $required;
				}
			}
			if ( ! is_email( $v['contact_email'] ) ) {
				$errors['contact_email'] = __( 'Please give an email address we can reply to.', 'cosplay-event-attendees-manager' );
			}
			if ( '' === $v['venue_name'] && ! $v['venue_not_confirmed'] ) {
				$errors['venue_name'] = __( 'Give the venue name, or tick "Venue not confirmed yet".', 'cosplay-event-attendees-manager' );
			}
			if ( in_array( $v['date_mode'], array( 'fixed', 'provisional' ), true ) && '' === $v['start_date'] ) {
				$errors['start_date'] = __( 'Please give the start date, or choose a different dates option.', 'cosplay-event-attendees-manager' );
			}
			if ( 'month_range' === $v['date_mode'] && '' === $v['planned_month'] && '' === trim( $v['date_notes'] ) ) {
				$errors['planned_month'] = __( 'Please give a planned month, or describe the range in the date notes.', 'cosplay-event-attendees-manager' );
			}
			if ( '' !== $v['start_date'] && $v['start_date'] < current_time( 'Y-m-d' ) ) {
				$errors['start_date'] = __( 'That date is in the past.', 'cosplay-event-attendees-manager' );
			}
			if ( 'charity_fundraiser' === $v['event_type'] && '' === $v['charity_name'] ) {
				$errors['charity_name'] = __( 'Please name the charity or cause.', 'cosplay-event-attendees-manager' );
			}
			if ( 'school_youth' === $v['event_type'] && ! $v['responsible_adults'] ) {
				$errors['responsible_adults'] = __( 'Please confirm responsible adults will be present throughout.', 'cosplay-event-attendees-manager' );
			}
		}
		if ( '' !== $v['start_date'] && '' !== $v['end_date'] && $v['end_date'] < $v['start_date'] ) {
			$errors['end_date'] = __( 'The end date is before the start date.', 'cosplay-event-attendees-manager' );
		}
		return $errors;
	}

	/**
	 * Turn collected values into enquiry columns. Dates
	 * follow the date mode: exact modes keep both dates
	 * (a missing end is the start), other modes keep none,
	 * so a converted event can never inherit half a date.
	 *
	 * @param array $v Collected values.
	 * @return array Column => value.
	 */
	private static function columns( $v ) {
		$data = $v;
		unset( $data['venue_not_confirmed'] );
		$data['venue_confirmed'] = $v['venue_not_confirmed'] ? 0 : ( '' !== $v['venue_name'] ? 1 : 0 );
		if ( in_array( $v['date_mode'], array( 'fixed', 'provisional' ), true ) && '' !== $v['start_date'] ) {
			$data['end_date'] = '' !== $v['end_date'] ? $v['end_date'] : $v['start_date'];
		} else {
			$data['start_date'] = '';
			$data['end_date']   = '';
		}
		$data['planned_month'] = '' !== $v['planned_month'] ? $v['planned_month'] . '-01' : '';
		foreach ( array( 'start_date', 'end_date', 'planned_month', 'answer_by' ) as $key ) {
			if ( '' === $data[ $key ] ) {
				$data[ $key ] = null;
			}
		}
		return $data;
	}

	// ---------------------------------------------------------------
	// The public form: [ceam_appearance_enquiry]. CEAM's first
	// anonymous write surface, built as a CEAM custom form in
	// the registration form's shape - guidance line, fieldset
	// sections with legends, the same notice blocks, server
	// validation with the values preserved - not a generic
	// contact plugin. Like the registration form it renders
	// no heading of its own: the page's Heading block is the
	// title.
	// ---------------------------------------------------------------

	/**
	 * Draw the enquiry fields as fieldset sections.
	 *
	 * @param array $values Current values (preserved after errors).
	 * @param array $errors Key => error text.
	 * @param bool  $admin  Plain WordPress admin dress instead.
	 * @return string HTML.
	 */
	private static function render_fields( $values, $errors, $admin = false ) {
		$html    = '';
		$section = null;
		foreach ( self::fields() as $key => $field ) {
			list( $field_section, $label, $type, $max, $options, $help ) = $field;
			if ( $field_section !== $section ) {
				$html   .= null === $section ? '' : '</fieldset>';
				$section = $field_section;
				$html   .= '<fieldset class="ceam-enquiry-section"><legend>' . esc_html( $section ) . '</legend>';
			}
			$id    = 'ceam-enq-' . $key;
			$name  = 'ceam_enq_' . $key;
			$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
			$html .= '<p class="ceam-enquiry-field">';
			if ( 'checkbox' === $type ) {
				$html .= '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $value ), true, false ) . '> ' . esc_html( $label ) . '</label>';
			} else {
				$html .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
				if ( 'select' === $type ) {
					$html .= '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
					foreach ( $options as $option_key => $option_label ) {
						$html .= '<option value="' . esc_attr( $option_key ) . '"' . selected( (string) $value, (string) $option_key, false ) . '>' . esc_html( $option_label ) . '</option>';
					}
					$html .= '</select>';
				} elseif ( 'textarea' === $type ) {
					$html .= '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="4" maxlength="' . (int) $max . '">' . esc_textarea( $value ) . '</textarea>';
				} else {
					$class = $admin && in_array( $type, array( 'text', 'email', 'url', 'tel' ), true ) ? ' class="regular-text"' : '';
					$html .= '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" maxlength="' . (int) $max . '"' . $class . '>';
				}
			}
			if ( '' !== $help ) {
				$html .= '<small>' . esc_html( $help ) . '</small>';
			}
			if ( isset( $errors[ $key ] ) ) {
				$html .= '<span class="ceam-enquiry-error">' . esc_html( $errors[ $key ] ) . '</span>';
			}
			$html .= '</p>';
		}
		return $html . '</fieldset>';
	}

	private static function notice_html( $type, $message ) {
		return '<div class="ceam-notice ceam-notice-' . esc_attr( $type ) . '" role="' . ( 'error' === $type ? 'alert' : 'status' ) . '"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * The signed form-timing fields. The signature covers the
	 * issue time and the one-off submission token, so neither
	 * can be edited to beat the minimum time or to replay
	 * somebody else's submission.
	 *
	 * @param int    $issued Unix time the form was drawn.
	 * @param string $token  Random submission token.
	 * @return string HTML hidden fields.
	 */
	private static function timing_fields( $issued, $token ) {
		$signature = hash_hmac( 'sha256', $issued . '|' . $token, wp_salt() );
		return '<input type="hidden" name="ceam_enq_issued" value="' . (int) $issued . '">'
			. '<input type="hidden" name="ceam_enq_token" value="' . esc_attr( $token ) . '">'
			. '<input type="hidden" name="ceam_enq_signature" value="' . esc_attr( $signature ) . '">';
	}

	/**
	 * Render, and on POST handle, the public enquiry form.
	 * Handling inside the shortcode keeps the visitor's
	 * answers on the page after an error, exactly as a
	 * registration amendment comes back pre-filled; the
	 * one-off submission key makes a refresh after success
	 * harmless.
	 *
	 * @return string HTML.
	 */
	public function render_public_form() {
		wp_enqueue_style( 'ceam-public' );
		if ( ! self::db_ready() ) {
			return '<div class="ceam-enquiry"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The enquiry form is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		if ( ! self::form_enabled() ) {
			return '<div class="ceam-enquiry"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-ENQ-001', __( 'The event enquiry form is not open at the moment. Please contact Cosplay Allstars another way.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}

		$values  = array( 'date_mode' => 'fixed' );
		$errors  = array();
		$notice  = '';
		$issued  = time();
		$token   = wp_generate_password( 32, false, false );
		$privacy = 0;
		$marketing = 0;

		if ( isset( $_POST['ceam_enquiry_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked first inside handle_public_submit().
			$result = $this->handle_public_submit();
			if ( isset( $result['done'] ) ) {
				return '<div class="ceam-enquiry">' . $result['done'] . '</div>';
			}
			$values    = $result['values'];
			$errors    = $result['errors'];
			$notice    = $result['notice'];
			$issued    = $result['issued'];
			$token     = $result['token'];
			$privacy   = $result['privacy'];
			$marketing = $result['marketing'];
		}

		$html  = '<div class="ceam-enquiry">';
		$html .= '<p class="ceam-enquiry-guidance">' . esc_html__( 'Tell us about your event and we will review whether our volunteers may be able to attend. Submitting this form does not confirm an appearance, volunteer numbers or particular characters. "Not known yet" is always an acceptable answer.', 'cosplay-event-attendees-manager' ) . '</p>';
		if ( '' !== $notice ) {
			$html .= self::notice_html( 'error', $notice );
		}
		$html .= '<form method="post" class="ceam-enquiry-form">';
		$html .= wp_nonce_field( 'ceam_appearance_enquiry', 'ceam_enquiry_nonce', true, false );
		$html .= self::timing_fields( $issued, $token );
		// Honeypot: hidden from people, tempting to bots. The
		// label and name say nothing about what it is.
		$html .= '<p class="ceam-enquiry-extra" aria-hidden="true"><label>Company website <input type="text" name="ceam_enq_company_website" value="" tabindex="-1" autocomplete="off"></label></p>';
		$html .= self::render_fields( $values, $errors );

		$privacy_url = self::privacy_url();
		$privacy_text = sprintf(
			/* translators: %s: who is responsible for the data. */
			__( 'I have read the privacy notice. %s is responsible for the details I send; they are used to review this enquiry and coordinate volunteers, and members only ever see a summary written by an administrator, never my contact details.', 'cosplay-event-attendees-manager' ),
			self::privacy_contact()
		);
		$html .= '<p class="ceam-enquiry-field"><label><input type="checkbox" name="ceam_enq_privacy_ack" value="1"' . checked( ! empty( $privacy ), true, false ) . '> ' . esc_html( $privacy_text ) . '</label>';
		if ( '' !== $privacy_url ) {
			$html .= ' <a href="' . esc_url( $privacy_url ) . '">' . esc_html__( 'Privacy notice', 'cosplay-event-attendees-manager' ) . '</a>';
		}
		if ( isset( $errors['privacy_ack'] ) ) {
			$html .= '<span class="ceam-enquiry-error">' . esc_html( $errors['privacy_ack'] ) . '</span>';
		}
		$html .= '</p>';
		// Marketing consent: separate, unticked, never bundled.
		$html .= '<p class="ceam-enquiry-field"><label><input type="checkbox" name="ceam_enq_marketing" value="1"' . checked( ! empty( $marketing ), true, false ) . '> ' . esc_html__( 'Optional: email me occasionally about Cosplay Allstars availability for future events. This is separate from this enquiry and you can say no.', 'cosplay-event-attendees-manager' ) . '</label></p>';
		$html .= '<p><button type="submit" name="ceam_enquiry_submit" value="1">' . esc_html__( 'Send enquiry', 'cosplay-event-attendees-manager' ) . '</button></p>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * One public submission. Spam, timing, link and rate
	 * failures all return the same generic message, so the
	 * form is never an oracle for which check tripped or
	 * whether an email or reference already exists.
	 *
	 * @return array Either 'done' HTML, or the form state.
	 */
	private function handle_public_submit() {
		global $wpdb;
		$t         = self::tables();
		$post      = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitised in collect() or below.
		$values    = self::collect( $post );
		$issued    = isset( $post['ceam_enq_issued'] ) ? absint( $post['ceam_enq_issued'] ) : 0;
		$token     = isset( $post['ceam_enq_token'] ) ? sanitize_text_field( $post['ceam_enq_token'] ) : '';
		$state     = array(
			'values'    => $values,
			'errors'    => array(),
			'notice'    => '',
			'issued'    => $issued ? $issued : time(),
			'token'     => $token ? $token : wp_generate_password( 32, false, false ),
			'privacy'   => ! empty( $post['ceam_enq_privacy_ack'] ) ? 1 : 0,
			'marketing' => ! empty( $post['ceam_enq_marketing'] ) ? 1 : 0,
		);
		$generic = CEAM_Faults::tag( 'CEAM-ENQ-003', __( 'We could not accept that enquiry just now. Please wait a little, check the form and try again.', 'cosplay-event-attendees-manager' ) );

		if ( ! isset( $post['ceam_enquiry_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( $post['ceam_enquiry_nonce'] ), 'ceam_appearance_enquiry' ) ) {
			$state['notice'] = CEAM_Faults::nonce_message();
			$state['issued'] = time();
			$state['token']  = wp_generate_password( 32, false, false );
			return $state;
		}

		$signature = isset( $post['ceam_enq_signature'] ) ? sanitize_text_field( $post['ceam_enq_signature'] ) : '';
		$expected  = hash_hmac( 'sha256', $issued . '|' . $token, wp_salt() );
		$age       = time() - $issued;
		$links     = 0;
		foreach ( self::fields() as $key => $field ) {
			if ( 'textarea' === $field[2] ) {
				$links += (int) preg_match_all( '#(https?://|www\.)#i', (string) $values[ $key ] );
			}
		}
		if ( ! empty( $post['ceam_enq_company_website'] ) || ! $token || ! hash_equals( $expected, $signature )
			|| $age < self::MIN_FORM_SECONDS || $age > DAY_IN_SECONDS || $links > self::MAX_FREE_TEXT_LINKS ) {
			$state['notice'] = $generic;
			return $state;
		}

		// The same signed token sent again is the same
		// submission (a refresh, a double click), never a
		// second enquiry or a second verification email.
		$submission_key = hash( 'sha256', $token );
		$existing       = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['enquiries']} WHERE submission_key = %s LIMIT 1", $submission_key ) );
		if ( $existing ) {
			return array( 'done' => self::success_html( $existing, 'unverified' === $existing->status ) );
		}

		$errors = self::validate( $values, false );
		if ( ! $state['privacy'] ) {
			$errors['privacy_ack'] = __( 'Please tick to show you have read the privacy notice.', 'cosplay-event-attendees-manager' );
		}
		if ( $errors ) {
			$state['errors'] = $errors;
			$state['notice'] = CEAM_Faults::tag( 'CEAM-ENQ-002', __( 'Some answers need attention - they are marked under the questions below. Nothing has been sent yet.', 'cosplay-event-attendees-manager' ) );
			return $state;
		}

		// Rate limits on accepted enquiries in the last day,
		// by hashed address and normalised email. REMOTE_ADDR
		// only: forwarding headers are not trusted. Because
		// the verification email only follows an accepted
		// enquiry, this is also the mail-bombing limit.
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ip_hash = $ip ? hash_hmac( 'sha256', $ip, wp_salt() ) : '';
		$since   = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - DAY_IN_SECONDS );
		$by_ip   = $ip_hash ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['enquiries']} WHERE source = 'public_form' AND ip_hash = %s AND created_at >= %s", $ip_hash, $since ) ) : 0;
		$by_mail = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['enquiries']} WHERE source = 'public_form' AND contact_email = %s AND created_at >= %s", $values['contact_email'], $since ) );
		if ( $by_ip >= self::int_setting( 'ceam_enquiry_rate_ip', 10, 1, 500 ) || $by_mail >= self::int_setting( 'ceam_enquiry_rate_email', 5, 1, 500 ) ) {
			$state['notice'] = $generic;
			return $state;
		}

		// A possible duplicate is flagged for the admin, never
		// refused and never revealed to the submitter.
		$duplicate = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$t['enquiries']} WHERE contact_email = %s AND status NOT IN ('spam','duplicate') AND (LOWER(event_title) = LOWER(%s) OR (start_date IS NOT NULL AND start_date = %s)) ORDER BY id ASC LIMIT 1",
			$values['contact_email'],
			$values['event_title'],
			'' !== $values['start_date'] ? $values['start_date'] : '9999-12-31'
		) );

		$now  = current_time( 'mysql' );
		$data = self::columns( $values ) + array(
			'reference'              => self::new_reference(),
			'submission_key'         => $submission_key,
			'source'                 => 'public_form',
			'status'                 => self::verification_enabled() ? 'unverified' : 'new',
			'privacy_notice_version' => self::limit( self::privacy_version(), 50 ),
			'marketing_consent_at'   => $state['marketing'] ? $now : null,
			'ip_hash'                => $ip_hash,
			'user_agent_hash'        => $agent ? hash_hmac( 'sha256', $agent, wp_salt() ) : '',
			'duplicate_of_id'        => (int) $duplicate,
			'is_possible_duplicate'  => $duplicate ? 1 : 0,
			'reply_by'               => '' !== $values['answer_by'] ? $values['answer_by'] : null,
			'created_at'             => $now,
			'updated_at'             => $now,
			'last_activity_at'       => $now,
		);
		if ( ! $wpdb->insert( $t['enquiries'], $data ) ) {
			$state['notice'] = CEAM_Faults::tag( 'CEAM-ENQ-004', __( 'Your enquiry could not be saved. Please try again, or contact Cosplay Allstars another way.', 'cosplay-event-attendees-manager' ) );
			return $state;
		}
		$enquiry = self::get_enquiry( (int) $wpdb->insert_id );
		self::activity( $enquiry->id, 'submitted', 'organiser', '', $enquiry->status );

		if ( self::verification_enabled() ) {
			$sent = self::send_verification( $enquiry );
			$html = self::success_html( $enquiry, true );
			if ( ! $sent ) {
				$html .= self::notice_html( 'error', CEAM_Faults::tag( 'CEAM-ENQ-006', __( 'We could not send the verification email just now. Your enquiry is saved; please contact Cosplay Allstars and quote your reference.', 'cosplay-event-attendees-manager' ) ) );
			}
			return array( 'done' => $html );
		}
		self::send_received( $enquiry );
		self::send_admin_alert( $enquiry );
		return array( 'done' => self::success_html( $enquiry, false ) );
	}

	private static function success_html( $enquiry, $needs_verification ) {
		$html = self::notice_html( 'success', sprintf(
			/* translators: %s: enquiry reference. */
			__( 'Thank you. Your enquiry reference is %s.', 'cosplay-event-attendees-manager' ),
			$enquiry->reference
		) );
		$html .= '<p>' . esc_html( $needs_verification
			? __( 'Please check your email and use the link we have sent to confirm your address. We review the enquiry after that.', 'cosplay-event-attendees-manager' )
			: __( 'We will review whether our volunteers may be able to attend.', 'cosplay-event-attendees-manager' ) ) . '</p>';
		if ( '' !== self::response_promise() ) {
			$html .= '<p>' . esc_html( self::response_promise() ) . '</p>';
		}
		$html .= '<p>' . esc_html__( 'This does not confirm an appearance, volunteer numbers or particular characters.', 'cosplay-event-attendees-manager' ) . '</p>';
		return $html;
	}

	// ---------------------------------------------------------------
	// Enquiry email. Templates live in CEAM_Mail and every send
	// is logged there; the admin alert keeps fixed wording.
	// ---------------------------------------------------------------

	private static function placeholders( $enquiry, $extra = array() ) {
		return $extra + array(
			'{contact_name}'     => $enquiry->contact_name ? $enquiry->contact_name : __( 'there', 'cosplay-event-attendees-manager' ),
			'{reference}'        => $enquiry->reference,
			'{event_name}'       => $enquiry->event_title,
			'{response_promise}' => self::response_promise(),
			'{site_name}'        => (string) get_bloginfo( 'name' ),
			'{site_url}'         => home_url( '/' ),
		);
	}

	/**
	 * Issue a fresh verification token and email its link.
	 * Only the hash is stored; earlier unused verification
	 * tokens for the enquiry are revoked, so one live link
	 * exists at a time.
	 *
	 * @param object $enquiry Enquiry row.
	 * @return bool Whether wp_mail() accepted the email.
	 */
	private static function send_verification( $enquiry ) {
		global $wpdb;
		$t = self::tables();
		if ( ! is_email( $enquiry->contact_email ) ) {
			return false;
		}
		$now = current_time( 'mysql' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t['enquiry_tokens']} SET revoked_at = %s WHERE enquiry_id = %d AND purpose = 'verify' AND used_at IS NULL AND revoked_at IS NULL", $now, $enquiry->id ) );
		$token   = wp_generate_password( 64, false, false );
		$expires = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + self::token_days() * DAY_IN_SECONDS );
		if ( ! $wpdb->insert( $t['enquiry_tokens'], array(
			'enquiry_id' => (int) $enquiry->id,
			'purpose'    => 'verify',
			'token_hash' => hash( 'sha256', $token ),
			'expires_at' => $expires,
			'created_by' => get_current_user_id(),
			'created_at' => $now,
		) ) ) {
			return false;
		}
		$link = add_query_arg( 'ceam_enquiry_verify', $token, home_url( '/' ) );
		list( $subject, $body ) = CEAM_Mail::render_template( 'enquiry_verify', self::placeholders( $enquiry, array( '{verification_link}' => $link ) ) );
		return CEAM_Mail::send( 'enquiry_verify', $enquiry->contact_email, 0, $subject, $body );
	}

	private static function send_received( $enquiry ) {
		if ( ! is_email( $enquiry->contact_email ) ) {
			return false;
		}
		list( $subject, $body ) = CEAM_Mail::render_template( 'enquiry_received', self::placeholders( $enquiry ) );
		return CEAM_Mail::send( 'enquiry_received', $enquiry->contact_email, 0, $subject, $body );
	}

	/**
	 * The fixed admin alert, sent only after verification
	 * (or at once when verification is off). Reference and
	 * event only, plus the inbox link - not the private
	 * submission itself.
	 *
	 * @param object $enquiry Enquiry row.
	 * @return bool
	 */
	private static function send_admin_alert( $enquiry ) {
		$subject = sprintf(
			/* translators: 1: reference, 2: event name. */
			__( 'New event enquiry %1$s: %2$s', 'cosplay-event-attendees-manager' ),
			$enquiry->reference,
			$enquiry->event_title
		);
		$body = sprintf(
			/* translators: 1: reference, 2: event name, 3: town, 4: admin link. */
			__( "A new event appearance enquiry has been verified and is waiting for review.\n\nReference: %1\$s\nEvent: %2\$s\nTown or area: %3\$s\n\nReview it here: %4\$s", 'cosplay-event-attendees-manager' ),
			$enquiry->reference,
			$enquiry->event_title,
			$enquiry->venue_town,
			admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&enquiry_id=' . (int) $enquiry->id )
		);
		return CEAM_Mail::send( 'enquiry_admin', self::alert_recipient(), 0, $subject, $body );
	}

	/**
	 * The verification endpoint. One generic failure for an
	 * unknown, expired, revoked or already-used link, no
	 * caching and no indexing, and the token is never logged.
	 *
	 * @return void
	 */
	public function handle_verification() {
		if ( ! isset( $_GET['ceam_enquiry_verify'] ) || ! self::db_ready() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the hashed single-use token is the credential.
			return;
		}
		global $wpdb;
		$t     = self::tables();
		$token = sanitize_text_field( wp_unslash( $_GET['ceam_enquiry_verify'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
		$now   = current_time( 'mysql' );
		$row   = $token ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['enquiry_tokens']} WHERE token_hash = %s AND purpose = 'verify' LIMIT 1", hash( 'sha256', $token ) ) ) : null;
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		$title = __( 'Event enquiry', 'cosplay-event-attendees-manager' );
		if ( ! $row || $row->used_at || $row->revoked_at || $row->expires_at < $now ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-ENQ-005', __( 'That verification link is not valid any more. Please contact Cosplay Allstars if you still need to confirm an enquiry.', 'cosplay-event-attendees-manager' ) ) ), esc_html( $title ), array( 'response' => 400 ) );
		}
		// Claim the token first, conditionally, so two clicks
		// racing each other cannot both succeed.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$t['enquiry_tokens']} SET used_at = %s, last_used_at = %s WHERE id = %d AND used_at IS NULL AND revoked_at IS NULL", $now, $now, $row->id ) );
		$enquiry = self::get_enquiry( (int) $row->enquiry_id );
		if ( ! $claimed || ! $enquiry ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-ENQ-005', __( 'That verification link is not valid any more. Please contact Cosplay Allstars if you still need to confirm an enquiry.', 'cosplay-event-attendees-manager' ) ) ), esc_html( $title ), array( 'response' => 400 ) );
		}
		if ( 'unverified' === $enquiry->status ) {
			$wpdb->update( $t['enquiries'], array( 'status' => 'new', 'email_verified_at' => $now ), array( 'id' => (int) $enquiry->id ) );
			self::activity( $enquiry->id, 'verified', 'organiser', 'unverified', 'new' );
			$enquiry = self::get_enquiry( (int) $enquiry->id );
			self::send_received( $enquiry );
			self::send_admin_alert( $enquiry );
		}
		$message = sprintf(
			/* translators: %s: enquiry reference. */
			__( 'Thank you - your email address is confirmed and enquiry %s is waiting for review. This does not confirm an appearance, volunteer numbers or particular characters.', 'cosplay-event-attendees-manager' ),
			$enquiry->reference
		);
		if ( '' !== self::response_promise() ) {
			$message .= ' ' . self::response_promise();
		}
		wp_die( esc_html( $message ), esc_html( $title ), array( 'response' => 200 ) );
	}

	// ---------------------------------------------------------------
	// Administration: plain WordPress, manage_options.
	// ---------------------------------------------------------------

	private static function admin_url_for( $args = array() ) {
		return add_query_arg( array( 'page' => self::PAGE_SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	private static function leave_notice( $type, $message ) {
		set_transient( 'ceam_enquiry_notice_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 120 );
	}

	private static function redirect( $args = array() ) {
		wp_safe_redirect( self::admin_url_for( $args ) );
		exit;
	}

	private static function action_form( $op, $enquiry_id = 0 ) {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="ceam_enquiry_action">';
		$html .= '<input type="hidden" name="ceam_enquiry_op" value="' . esc_attr( $op ) . '">';
		$html .= '<input type="hidden" name="enquiry_id" value="' . (int) $enquiry_id . '">';
		$html .= wp_nonce_field( 'ceam_enquiry_' . $op . '_' . (int) $enquiry_id, 'ceam_enquiry_nonce', true, false );
		return $html;
	}

	private static function label_of( $map, $key ) {
		return isset( $map[ $key ] ) ? $map[ $key ] : (string) $key;
	}

	private static function date_text( $enquiry ) {
		if ( $enquiry->start_date ) {
			$format = get_option( 'date_format' );
			$text   = date_i18n( $format, strtotime( $enquiry->start_date . ' 12:00:00' ) );
			if ( $enquiry->end_date && $enquiry->end_date !== $enquiry->start_date ) {
				$text .= ' to ' . date_i18n( $format, strtotime( $enquiry->end_date . ' 12:00:00' ) );
			}
			return $text . ( 'provisional' === $enquiry->date_mode ? ' ' . __( '(provisional)', 'cosplay-event-attendees-manager' ) : '' );
		}
		if ( $enquiry->planned_month ) {
			return date_i18n( 'F Y', strtotime( $enquiry->planned_month . ' 12:00:00' ) ) . ' ' . __( '(planned)', 'cosplay-event-attendees-manager' );
		}
		return __( 'Not yet decided', 'cosplay-event-attendees-manager' );
	}

	/**
	 * The Event enquiries screen: inbox, manual entry,
	 * detail, conversion review or vote mail, by query args.
	 *
	 * @return void
	 */
	public function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		wp_enqueue_style( 'ceam-admin' );
		echo '<div class="wrap ceam-enquiries-admin">';
		if ( ! self::db_ready() ) {
			echo '<h1>' . esc_html__( 'Event enquiries', 'cosplay-event-attendees-manager' ) . '</h1><div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready. Check the Event Attendees dashboard for installation details.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		$notice = get_transient( 'ceam_enquiry_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'ceam_enquiry_notice_' . get_current_user_id() );
			$class = 'error' === $notice['type'] ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $notice['message'] ) . '</p></div>';
		}
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen choice.
		$id   = isset( $_GET['enquiry_id'] ) ? absint( $_GET['enquiry_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen choice.
		if ( 'manual' === $view ) {
			$this->render_manual();
		} elseif ( $id && 'convert' === $view ) {
			$this->render_convert( $id );
		} elseif ( $id && 'vote' === $view ) {
			$this->render_vote_mail( $id );
		} elseif ( $id ) {
			$this->render_detail( $id );
		} else {
			$this->render_inbox();
		}
		echo '</div>';
	}

	/**
	 * Retention review counts. Release A deletes nothing by
	 * itself: the inbox says what is past the agreed periods
	 * so a person decides.
	 *
	 * @return array Label => count, only where due.
	 */
	private static function retention_counts() {
		global $wpdb;
		$t      = self::tables();
		$now    = current_time( 'timestamp' );
		$counts = array();
		$spam   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['enquiries']} WHERE status = 'spam' AND updated_at < %s", gmdate( 'Y-m-d H:i:s', $now - self::int_setting( 'ceam_enquiry_retention_spam_days', 30, 1, 3650 ) * DAY_IN_SECONDS ) ) );
		$closed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['enquiries']} WHERE status IN ('declined','withdrawn') AND COALESCE(decision_at, updated_at) < %s", gmdate( 'Y-m-d H:i:s', $now - self::int_setting( 'ceam_enquiry_retention_declined_months', 12, 1, 240 ) * 30 * DAY_IN_SECONDS ) ) );
		$kept   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t['enquiries']} WHERE status IN ('confirmed','archived') AND COALESCE(end_date, DATE(updated_at)) < %s", gmdate( 'Y-m-d', $now - self::int_setting( 'ceam_enquiry_retention_confirmed_years', 3, 1, 50 ) * 365 * DAY_IN_SECONDS ) ) );
		if ( $spam ) {
			$counts[] = sprintf( /* translators: %d: number of enquiries. */ __( '%d spam past the retention period', 'cosplay-event-attendees-manager' ), $spam );
		}
		if ( $closed ) {
			$counts[] = sprintf( /* translators: %d: number of enquiries. */ __( '%d declined or withdrawn past the retention period', 'cosplay-event-attendees-manager' ), $closed );
		}
		if ( $kept ) {
			$counts[] = sprintf( /* translators: %d: number of enquiries. */ __( '%d confirmed or archived past the retention period', 'cosplay-event-attendees-manager' ), $kept );
		}
		return $counts;
	}

	private function render_inbox() {
		global $wpdb;
		$t       = self::tables();
		$status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$source  = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$assignee = isset( $_GET['assignee'] ) ? absint( $_GET['assignee'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$town    = isset( $_GET['town'] ) ? sanitize_text_field( wp_unslash( $_GET['town'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$month   = isset( $_GET['month'] ) ? self::valid_month( sanitize_text_field( wp_unslash( $_GET['month'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.

		$where = array( '1 = 1' );
		$args  = array();
		if ( isset( self::statuses()[ $status ] ) ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		if ( isset( self::sources()[ $source ] ) ) {
			$where[] = 'source = %s';
			$args[]  = $source;
		}
		if ( $assignee ) {
			$where[] = 'assigned_user_id = %d';
			$args[]  = $assignee;
		}
		if ( '' !== $town ) {
			$where[] = 'venue_town LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $town ) . '%';
		}
		if ( '' !== $month ) {
			$where[] = "(DATE_FORMAT(start_date, '%%Y-%%m') = %s OR DATE_FORMAT(planned_month, '%%Y-%%m') = %s)";
			$args[]  = $month;
			$args[]  = $month;
		}
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(reference LIKE %s OR event_title LIKE %s OR organisation_name LIKE %s OR contact_name LIKE %s OR contact_email LIKE %s OR venue_name LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like, $like, $like, $like ) );
		}
		$sql = "SELECT * FROM {$t['enquiries']} WHERE " . implode( ' AND ', $where )
			. " ORDER BY (status = 'new') DESC, (reply_by IS NOT NULL AND reply_by < '" . current_time( 'Y-m-d' ) . "') DESC, reply_by IS NULL ASC, reply_by ASC, last_activity_at DESC LIMIT 100";
		$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above when there are arguments; the date is the site clock.

		$counts = array();
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$t['enquiries']} GROUP BY status" ) as $row ) {
			$counts[ $row->status ] = (int) $row->total;
		}
		?>
		<h1><?php esc_html_e( 'Event enquiries', 'cosplay-event-attendees-manager' ); ?> <a class="page-title-action" href="<?php echo esc_url( self::admin_url_for( array( 'view' => 'manual' ) ) ); ?>"><?php esc_html_e( 'Add enquiry manually', 'cosplay-event-attendees-manager' ); ?></a></h1>
		<p><?php esc_html_e( 'Private appearance enquiries. Nothing here is public, an enquiry is not an event, and no member is emailed automatically. New and overdue enquiries come first; at most 100 are listed, so filter or search to narrow them.', 'cosplay-event-attendees-manager' ); ?></p>
		<p>
			<?php
			$parts = array();
			foreach ( self::statuses() as $key => $label ) {
				if ( ! empty( $counts[ $key ] ) ) {
					$parts[] = '<a href="' . esc_url( self::admin_url_for( array( 'status' => $key ) ) ) . '">' . esc_html( $label ) . ' (' . (int) $counts[ $key ] . ')</a>';
				}
			}
			echo $parts ? implode( ' | ', $parts ) : esc_html__( 'No enquiries yet.', 'cosplay-event-attendees-manager' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped labels and URLs above.
			?>
		</p>
		<?php $retention = self::retention_counts(); ?>
		<?php if ( $retention ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-ENQ-021', sprintf( /* translators: %s: retention counts. */ __( 'Retention review due: %s. Nothing is deleted automatically - review these enquiries and decide what to delete or anonymise.', 'cosplay-event-attendees-manager' ), implode( '; ', $retention ) ) ) ); ?></p></div>
		<?php endif; ?>
		<form method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>">
			<label><?php esc_html_e( 'Search', 'cosplay-event-attendees-manager' ); ?> <input type="search" name="s" value="<?php echo esc_attr( $search ); ?>"></label>
			<label><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?> <select name="status"><option value=""><?php esc_html_e( 'All', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( self::statuses() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Source', 'cosplay-event-attendees-manager' ); ?> <select name="source"><option value=""><?php esc_html_e( 'All', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( self::sources() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $source, $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Assigned to', 'cosplay-event-attendees-manager' ); ?> <select name="assignee"><option value="0"><?php esc_html_e( 'Anyone', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( get_users( array( 'role' => 'administrator', 'orderby' => 'display_name' ) ) as $admin_user ) : ?><option value="<?php echo (int) $admin_user->ID; ?>"<?php selected( $assignee, $admin_user->ID ); ?>><?php echo esc_html( $admin_user->display_name ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Town', 'cosplay-event-attendees-manager' ); ?> <input type="text" name="town" value="<?php echo esc_attr( $town ); ?>"></label>
			<label><?php esc_html_e( 'Month', 'cosplay-event-attendees-manager' ); ?> <input type="month" name="month" value="<?php echo esc_attr( $month ); ?>"></label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'cosplay-event-attendees-manager' ); ?></button>
		</form>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Event', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'When', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Town', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Source', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Reply by', 'cosplay-event-attendees-manager' ); ?></th>
				<th><?php esc_html_e( 'Next action', 'cosplay-event-attendees-manager' ); ?></th>
			</tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?>
				<tr><td colspan="7"><?php esc_html_e( 'No enquiries match.', 'cosplay-event-attendees-manager' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( (array) $rows as $row ) : ?>
				<?php $overdue = $row->reply_by && $row->reply_by < current_time( 'Y-m-d' ) && ! in_array( $row->status, array( 'declined', 'withdrawn', 'spam', 'duplicate', 'archived', 'confirmed' ), true ); ?>
				<tr<?php echo $overdue ? ' class="ceam-enquiry-overdue"' : ''; ?>>
					<td><a href="<?php echo esc_url( self::admin_url_for( array( 'enquiry_id' => $row->id ) ) ); ?>"><strong><?php echo esc_html( $row->event_title ? $row->event_title : $row->reference ); ?></strong></a><br><small><?php echo esc_html( $row->reference . ' - ' . ( $row->organisation_name ? $row->organisation_name : $row->contact_name ) ); ?><?php echo $row->is_possible_duplicate ? ' - ' . esc_html__( 'possible duplicate', 'cosplay-event-attendees-manager' ) : ''; ?><?php echo $row->converted_event_id ? ' - ' . esc_html__( 'converted', 'cosplay-event-attendees-manager' ) : ''; ?></small></td>
					<td><?php echo esc_html( self::label_of( self::statuses(), $row->status ) ); ?></td>
					<td><?php echo esc_html( self::date_text( $row ) ); ?></td>
					<td><?php echo esc_html( $row->venue_town ); ?></td>
					<td><?php echo esc_html( self::label_of( self::sources(), $row->source ) ); ?></td>
					<td><?php echo esc_html( $row->reply_by ? date_i18n( get_option( 'date_format' ), strtotime( $row->reply_by . ' 12:00:00' ) ) : '' ); ?><?php echo $overdue ? ' <strong>' . esc_html__( 'Overdue', 'cosplay-event-attendees-manager' ) . '</strong>' : ''; ?></td>
					<td><?php echo esc_html( $row->next_action ); ?><?php echo $row->next_action_date ? '<br><small>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row->next_action_date . ' 12:00:00' ) ) ) . '</small>' : ''; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function render_manual() {
		// A refused manual entry comes back through a per-user
		// transient, so nothing typed is lost.
		$state  = get_transient( 'ceam_enquiry_manual_' . get_current_user_id() );
		$values = $state ? $state['values'] : array( 'date_mode' => 'fixed' );
		$errors = $state ? $state['errors'] : array();
		$extra  = $state ? $state['extra'] : array( 'source' => 'email', 'status' => 'new', 'original_received_at' => '', 'source_detail' => '' );
		if ( $state ) {
			delete_transient( 'ceam_enquiry_manual_' . get_current_user_id() );
		}
		?>
		<h1><?php esc_html_e( 'Add enquiry manually', 'cosplay-event-attendees-manager' ); ?></h1>
		<p><a href="<?php echo esc_url( self::admin_url_for() ); ?>"><?php esc_html_e( 'Back to event enquiries', 'cosplay-event-attendees-manager' ); ?></a></p>
		<p><?php esc_html_e( 'For an enquiry that arrived by email, phone, text, Messenger, WhatsApp or in person. No email is sent. An email address is optional, though no shared thread will be possible later until one is supplied. Summarise rather than copying a whole chat, and leave out irrelevant personal details and photos.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php echo self::action_form( 'manual', 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening with escaped values. ?>
		<p><label><?php esc_html_e( 'Source', 'cosplay-event-attendees-manager' ); ?> <select name="ceam_enquiry_source"><?php foreach ( self::sources() as $key => $label ) : ?><?php if ( 'public_form' !== $key ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $extra['source'], $key ); ?>><?php echo esc_html( $label ); ?></option><?php endif; ?><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'Original received date', 'cosplay-event-attendees-manager' ); ?> <input type="date" name="ceam_enquiry_original" value="<?php echo esc_attr( $extra['original_received_at'] ); ?>"></label>
		<label><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?> <select name="ceam_enquiry_status"><?php foreach ( self::statuses() as $key => $label ) : ?><?php if ( 'unverified' !== $key ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $extra['status'], $key ); ?>><?php echo esc_html( $label ); ?></option><?php endif; ?><?php endforeach; ?></select></label></p>
		<p><label><?php esc_html_e( 'Source detail (optional)', 'cosplay-event-attendees-manager' ); ?><br><input type="text" class="regular-text" name="ceam_enquiry_source_detail" maxlength="200" value="<?php echo esc_attr( $extra['source_detail'] ); ?>"></label></p>
		<?php echo self::render_fields( $values, $errors, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped field HTML. ?>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add enquiry', 'cosplay-event-attendees-manager' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Which statuses may follow the current one. Deliberately
	 * practical rather than a maze: live enquiries move
	 * freely between live states, closed ones can only be
	 * reopened to Reviewing or archived, and nothing goes
	 * back to Unverified. Conversion has its own guards.
	 *
	 * @param string $status Current status.
	 * @return array Allowed status keys, current included.
	 */
	private static function allowed_transitions( $status ) {
		if ( 'unverified' === $status ) {
			return array( 'unverified', 'new', 'duplicate', 'spam', 'archived' );
		}
		if ( in_array( $status, array( 'declined', 'withdrawn', 'duplicate', 'spam', 'archived' ), true ) ) {
			return array_values( array_unique( array( $status, 'reviewing', 'archived' ) ) );
		}
		return array_values( array_diff( array_keys( self::statuses() ), array( 'unverified' ) ) );
	}

	/**
	 * Suggested organiser records: exact normalised name or
	 * exact website/email domain. Suggestions only - an
	 * administrator chooses, and nothing auto-merges.
	 *
	 * @param object $enquiry Enquiry row.
	 * @return array Organiser rows.
	 */
	private static function organiser_suggestions( $enquiry ) {
		global $wpdb;
		$t      = self::tables();
		$name   = self::normalised( $enquiry->organisation_name );
		$domain = self::domain_of( $enquiry->website_url, $enquiry->contact_email );
		if ( '' === $name && '' === $domain ) {
			return array();
		}
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$t['enquiry_organisers']} WHERE status = 'active' AND ((%s <> '' AND normalised_name = %s) OR (%s <> '' AND normalised_domain = %s)) ORDER BY organisation_name ASC LIMIT 10",
			$name, $name, $domain, $domain
		) );
	}

	private static function venue_suggestions( $enquiry ) {
		global $wpdb;
		$t        = self::tables();
		$name     = self::normalised( $enquiry->venue_name );
		$postcode = self::normalised( $enquiry->venue_postcode );
		if ( '' === $name && '' === $postcode ) {
			return array();
		}
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$t['enquiry_venues']} WHERE status = 'active' AND ((%s <> '' AND normalised_name = %s) OR (%s <> '' AND normalised_postcode = %s)) ORDER BY venue_name ASC LIMIT 10",
			$name, $name, $postcode, $postcode
		) );
	}

	/**
	 * One link-a-record form: suggestions first, then every
	 * other active record, plus create-from-snapshot and
	 * unlink. Merging records is deferred; linking to the
	 * right one here is what keeps duplicates from forming.
	 *
	 * @param object $enquiry     Enquiry row.
	 * @param string $kind        organiser or venue.
	 * @param array  $suggestions Suggested rows.
	 * @return void
	 */
	private function render_link_form( $enquiry, $kind, $suggestions ) {
		global $wpdb;
		$t          = self::tables();
		$is_org     = 'organiser' === $kind;
		$table      = $is_org ? $t['enquiry_organisers'] : $t['enquiry_venues'];
		$name_field = $is_org ? 'organisation_name' : 'venue_name';
		$linked_id  = (int) ( $is_org ? $enquiry->organiser_id : $enquiry->venue_id );
		$all        = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE status = 'active' ORDER BY {$name_field} ASC LIMIT 500" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column come from a fixed pair above.
		$suggested  = array();
		foreach ( $suggestions as $row ) {
			$suggested[ (int) $row->id ] = true;
		}
		$linked = null;
		foreach ( $all as $row ) {
			if ( (int) $row->id === $linked_id ) {
				$linked = $row;
			}
		}
		?>
		<h3><?php echo esc_html( $is_org ? __( 'Organiser record', 'cosplay-event-attendees-manager' ) : __( 'Venue record', 'cosplay-event-attendees-manager' ) ); ?></h3>
		<p><?php echo esc_html( $linked ? sprintf( /* translators: %s: record name. */ __( 'Linked: %s', 'cosplay-event-attendees-manager' ), $linked->$name_field ) : __( 'Not linked. Records are private and are never shown to members or the public.', 'cosplay-event-attendees-manager' ) ); ?>
		<?php if ( ! $is_org ) : ?><?php esc_html_e( 'Do not create a reusable venue record for a private home.', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></p>
		<?php echo self::action_form( $is_org ? 'link_organiser' : 'link_venue', $enquiry->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening. ?>
		<p><select name="ceam_enquiry_choice">
			<option value=""><?php esc_html_e( 'Keep as it is', 'cosplay-event-attendees-manager' ); ?></option>
			<?php foreach ( $suggestions as $row ) : ?>
				<option value="<?php echo (int) $row->id; ?>"><?php echo esc_html( sprintf( /* translators: %s: record name. */ __( 'Suggested: %s', 'cosplay-event-attendees-manager' ), $row->$name_field ) ); ?></option>
			<?php endforeach; ?>
			<?php foreach ( $all as $row ) : ?>
				<?php if ( empty( $suggested[ (int) $row->id ] ) ) : ?><option value="<?php echo (int) $row->id; ?>"><?php echo esc_html( $row->$name_field ); ?></option><?php endif; ?>
			<?php endforeach; ?>
			<option value="new"><?php esc_html_e( 'Create a new record from this enquiry', 'cosplay-event-attendees-manager' ); ?></option>
			<?php if ( $linked_id ) : ?><option value="unlink"><?php esc_html_e( 'Unlink', 'cosplay-event-attendees-manager' ); ?></option><?php endif; ?>
		</select> <button type="submit" class="button"><?php esc_html_e( 'Save link', 'cosplay-event-attendees-manager' ); ?></button></p>
		</form>
		<?php
	}

	private function render_detail( $id ) {
		global $wpdb;
		$t       = self::tables();
		$enquiry = self::get_enquiry( $id );
		if ( ! $enquiry ) {
			echo '<h1>' . esc_html__( 'Event enquiries', 'cosplay-event-attendees-manager' ) . '</h1><div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-ENQ-007', __( 'That enquiry could not be found.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			return;
		}
		$event = $enquiry->converted_event_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['events']} WHERE id = %d", $enquiry->converted_event_id ) ) : null;
		?>
		<h1><?php echo esc_html( $enquiry->event_title ? $enquiry->event_title : $enquiry->reference ); ?></h1>
		<p><a href="<?php echo esc_url( self::admin_url_for() ); ?>"><?php esc_html_e( 'Back to event enquiries', 'cosplay-event-attendees-manager' ); ?></a></p>
		<p><strong><?php echo esc_html( $enquiry->reference ); ?></strong> - <?php echo esc_html( self::label_of( self::statuses(), $enquiry->status ) ); ?> - <?php echo esc_html( self::label_of( self::sources(), $enquiry->source ) ); ?> - <?php echo esc_html( self::date_text( $enquiry ) ); ?>
		<?php if ( $enquiry->email_verified_at ) : ?>- <?php esc_html_e( 'email verified', 'cosplay-event-attendees-manager' ); ?><?php endif; ?>
		<?php if ( $enquiry->marketing_consent_at ) : ?>- <?php esc_html_e( 'marketing consent given', 'cosplay-event-attendees-manager' ); ?><?php endif; ?></p>
		<?php if ( $enquiry->is_possible_duplicate ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-ENQ-009', __( 'Possible duplicate: an earlier enquiry has the same email address and event name or start date. Check before replying twice.', 'cosplay-event-attendees-manager' ) ) ); ?>
			<?php if ( $enquiry->duplicate_of_id ) : ?><a href="<?php echo esc_url( self::admin_url_for( array( 'enquiry_id' => $enquiry->duplicate_of_id ) ) ); ?>"><?php esc_html_e( 'View the earlier enquiry', 'cosplay-event-attendees-manager' ); ?></a><?php endif; ?></p></div>
		<?php endif; ?>
		<?php if ( $enquiry->converted_event_id && ! $event ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-ENQ-015', __( 'The converted event no longer exists. The enquiry is kept; converting again will clear the old link first.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
		<?php endif; ?>
		<?php if ( $event ) : ?>
			<p><?php esc_html_e( 'Converted event:', 'cosplay-event-attendees-manager' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-events&event_id=' . (int) $event->id ) ); ?>"><strong><?php echo esc_html( $event->title ); ?></strong></a> (<?php echo esc_html( $event->status ); ?><?php echo $event->start_date ? ', ' . esc_html( $event->start_date ) : ', ' . esc_html__( 'no exact dates', 'cosplay-event-attendees-manager' ); ?>)
			- <?php echo esc_html( sprintf( /* translators: %d: vote count. */ _n( '%d member would come', '%d members would come', CEAM_Public::event_vote_count( $event->id ), 'cosplay-event-attendees-manager' ), CEAM_Public::event_vote_count( $event->id ) ) ); ?>
			<?php if ( self::vote_mail_event( $enquiry ) ) : ?><a class="button" href="<?php echo esc_url( self::admin_url_for( array( 'view' => 'vote', 'enquiry_id' => $enquiry->id ) ) ); ?>"><?php esc_html_e( 'Member vote email', 'cosplay-event-attendees-manager' ); ?></a><?php endif; ?></p>
		<?php elseif ( ! in_array( $enquiry->status, array( 'unverified', 'spam', 'duplicate', 'declined', 'withdrawn', 'archived' ), true ) ) : ?>
			<p><a class="button button-primary" href="<?php echo esc_url( self::admin_url_for( array( 'view' => 'convert', 'enquiry_id' => $enquiry->id ) ) ); ?>"><?php esc_html_e( 'Convert to an event', 'cosplay-event-attendees-manager' ); ?></a></p>
		<?php endif; ?>
		<?php if ( 'unverified' === $enquiry->status && is_email( $enquiry->contact_email ) ) : ?>
			<?php echo self::action_form( 'resend_verification', $enquiry->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening. ?>
			<p><button type="submit" class="button"><?php esc_html_e( 'Resend verification email', 'cosplay-event-attendees-manager' ); ?></button> <?php esc_html_e( 'The old link stops working.', 'cosplay-event-attendees-manager' ); ?></p></form>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Review', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Advisory checklist, not a score: credible organiser, date and clashes, travel, notice, suitability, changing space and toilets, parking and access, costs and expenses, safeguarding, photography, no specific-character promise, insurance or risk information, member summary safe. Record facts, not subjective labels - internal notes may be disclosable. Changing the status never emails the organiser.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php echo self::action_form( 'review', $enquiry->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening. ?>
		<table class="form-table">
			<tr><th scope="row"><label for="ceam-enquiry-status"><?php esc_html_e( 'Status', 'cosplay-event-attendees-manager' ); ?></label></th>
			<td><select id="ceam-enquiry-status" name="ceam_enquiry_status"><?php foreach ( self::allowed_transitions( $enquiry->status ) as $key ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $enquiry->status, $key ); ?>><?php echo esc_html( self::label_of( self::statuses(), $key ) ); ?></option><?php endforeach; ?></select></td></tr>
			<tr><th scope="row"><label for="ceam-enquiry-assigned"><?php esc_html_e( 'Assigned to', 'cosplay-event-attendees-manager' ); ?></label></th>
			<td><select id="ceam-enquiry-assigned" name="ceam_enquiry_assigned"><option value="0"><?php esc_html_e( 'Nobody', 'cosplay-event-attendees-manager' ); ?></option><?php foreach ( get_users( array( 'role' => 'administrator', 'orderby' => 'display_name' ) ) as $admin_user ) : ?><option value="<?php echo (int) $admin_user->ID; ?>"<?php selected( (int) $enquiry->assigned_user_id, $admin_user->ID ); ?>><?php echo esc_html( $admin_user->display_name ); ?></option><?php endforeach; ?></select></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Next action', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="text" class="regular-text" name="ceam_enquiry_next_action" maxlength="200" value="<?php echo esc_attr( $enquiry->next_action ); ?>"> <input type="date" name="ceam_enquiry_next_action_date" value="<?php echo esc_attr( $enquiry->next_action_date ? $enquiry->next_action_date : '' ); ?>"></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Reply by', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="date" name="ceam_enquiry_reply_by" value="<?php echo esc_attr( $enquiry->reply_by ? $enquiry->reply_by : '' ); ?>"></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Decline reason (internal)', 'cosplay-event-attendees-manager' ); ?></th>
			<td><select name="ceam_enquiry_decline_reason"><?php foreach ( self::decline_reasons() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"<?php selected( $enquiry->decline_reason, $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
			<p class="description"><?php esc_html_e( 'Never shown to the organiser automatically.', 'cosplay-event-attendees-manager' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Checklist notes', 'cosplay-event-attendees-manager' ); ?></th>
			<td><textarea name="ceam_enquiry_checklist_notes" rows="4" class="large-text"><?php echo esc_textarea( $enquiry->checklist_notes ? $enquiry->checklist_notes : '' ); ?></textarea></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Decision notes (internal)', 'cosplay-event-attendees-manager' ); ?></th>
			<td><textarea name="ceam_enquiry_decision_notes" rows="3" class="large-text"><?php echo esc_textarea( $enquiry->decision_notes ? $enquiry->decision_notes : '' ); ?></textarea></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Member-safe summary', 'cosplay-event-attendees-manager' ); ?></th>
			<td><textarea name="ceam_enquiry_member_summary" rows="6" class="large-text"><?php echo esc_textarea( $enquiry->member_summary ? $enquiry->member_summary : '' ); ?></textarea>
			<p class="description"><?php esc_html_e( 'Written by you, and the only enquiry text members ever see. Include the proposed date and times, town, type, volunteer role, indoor or outdoor, attendance band, changing and parking, practical support, deadline and uncertainties. Never include contact details, a private address, negotiation or internal notes.', 'cosplay-event-attendees-manager' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Member-safe location', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="text" class="regular-text" name="ceam_enquiry_member_location" maxlength="200" value="<?php echo esc_attr( $enquiry->member_location ); ?>"></td></tr>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save review', 'cosplay-event-attendees-manager' ); ?></button></p>
		</form>

		<?php if ( 'declined' === $enquiry->status && is_email( $enquiry->contact_email ) ) : ?>
			<h2><?php esc_html_e( 'Declined email', 'cosplay-event-attendees-manager' ); ?></h2>
			<p><?php esc_html_e( 'Optional, and sent only when you press the button. The internal decline reason is not included; write anything organiser-facing here.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php echo self::action_form( 'send_declined', $enquiry->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening. ?>
			<p><textarea name="ceam_enquiry_decline_message" rows="3" class="large-text"></textarea></p>
			<p><button type="submit" class="button"><?php esc_html_e( 'Send declined email to organiser', 'cosplay-event-attendees-manager' ); ?></button></p></form>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Organiser and venue', 'cosplay-event-attendees-manager' ); ?></h2>
		<?php $this->render_link_form( $enquiry, 'organiser', self::organiser_suggestions( $enquiry ) ); ?>
		<?php $this->render_link_form( $enquiry, 'venue', self::venue_suggestions( $enquiry ) ); ?>

		<h2><?php esc_html_e( 'Original enquiry', 'cosplay-event-attendees-manager' ); ?></h2>
		<table class="widefat striped"><tbody>
		<?php
		foreach ( self::fields() as $key => $field ) {
			if ( 'venue_not_confirmed' === $key ) {
				continue;
			}
			$value = isset( $enquiry->$key ) ? $enquiry->$key : '';
			if ( null === $value || '' === $value || ( '0' === (string) $value && 'checkbox' === $field[2] ) ) {
				continue;
			}
			if ( 'select' === $field[2] && isset( $field[4][ $value ] ) ) {
				$value = $field[4][ $value ];
			} elseif ( 'checkbox' === $field[2] ) {
				$value = __( 'Yes', 'cosplay-event-attendees-manager' );
			}
			echo '<tr><th scope="row" style="width:260px;">' . esc_html( $field[1] ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
		}
		$extras = array(
			__( 'Venue confirmed', 'cosplay-event-attendees-manager' ) => $enquiry->venue_confirmed ? __( 'Yes', 'cosplay-event-attendees-manager' ) : __( 'No', 'cosplay-event-attendees-manager' ),
			__( 'Source detail', 'cosplay-event-attendees-manager' )   => $enquiry->source_detail,
			__( 'Originally received', 'cosplay-event-attendees-manager' ) => $enquiry->original_received_at ? $enquiry->original_received_at : '',
			__( 'Recorded', 'cosplay-event-attendees-manager' )        => $enquiry->created_at,
			__( 'Privacy notice version', 'cosplay-event-attendees-manager' ) => $enquiry->privacy_notice_version,
		);
		foreach ( $extras as $label => $value ) {
			if ( '' !== (string) $value ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			}
		}
		?>
		</tbody></table>

		<h2><?php esc_html_e( 'Internal notes', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Administrators only, never sent anywhere. Summarise phone, WhatsApp or email contacts here rather than copying whole conversations.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['enquiry_messages']} WHERE enquiry_id = %d AND visibility = 'internal' ORDER BY created_at DESC, id DESC", $enquiry->id ) ) as $note ) : ?>
			<div class="ceam-enquiry-note"><p><?php echo nl2br( esc_html( $note->body ) ); ?></p><p><small><?php echo esc_html( $note->author_name . ' - ' . $note->created_at ); ?></small></p></div>
		<?php endforeach; ?>
		<?php echo self::action_form( 'note', $enquiry->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening. ?>
		<p><textarea name="ceam_enquiry_note" rows="4" class="large-text"></textarea></p>
		<p><button type="submit" class="button"><?php esc_html_e( 'Save internal note', 'cosplay-event-attendees-manager' ); ?></button></p></form>

		<h2><?php esc_html_e( 'Activity', 'cosplay-event-attendees-manager' ); ?></h2>
		<table class="widefat striped"><tbody>
		<?php foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['enquiry_activity']} WHERE enquiry_id = %d ORDER BY created_at DESC, id DESC LIMIT 100", $enquiry->id ) ) as $row ) : ?>
			<?php $actor = $row->actor_user_id ? get_userdata( $row->actor_user_id ) : null; ?>
			<tr><td style="width:180px;"><?php echo esc_html( $row->created_at ); ?></td><td><?php echo esc_html( str_replace( '_', ' ', $row->activity_type ) . ( $row->from_status || $row->to_status ? ': ' . $row->from_status . ' to ' . $row->to_status : '' ) . ( $row->details ? ' - ' . $row->details : '' ) ); ?></td><td><?php echo esc_html( $actor ? $actor->display_name : $row->actor_type ); ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php
	}

	private function render_convert( $id ) {
		$enquiry = self::get_enquiry( $id );
		if ( ! $enquiry ) {
			echo '<h1>' . esc_html__( 'Event enquiries', 'cosplay-event-attendees-manager' ) . '</h1><div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-ENQ-007', __( 'That enquiry could not be found.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			return;
		}
		$location = $enquiry->member_location ? $enquiry->member_location : trim( ( $enquiry->venue_name ? $enquiry->venue_name . ', ' : '' ) . $enquiry->venue_town );
		$month    = $enquiry->planned_month ? substr( $enquiry->planned_month, 0, 7 ) : ( $enquiry->start_date ? substr( $enquiry->start_date, 0, 7 ) : '' );
		?>
		<h1><?php esc_html_e( 'Convert enquiry to an event', 'cosplay-event-attendees-manager' ); ?></h1>
		<p><a href="<?php echo esc_url( self::admin_url_for( array( 'enquiry_id' => $enquiry->id ) ) ); ?>"><?php esc_html_e( 'Back to the enquiry', 'cosplay-event-attendees-manager' ); ?></a></p>
		<p><?php esc_html_e( 'A review screen, never a blind copy. Only what is on this screen reaches the event: the title, your member-safe summary as the description, the type, the member-safe location, the postcode only if you tick it, and the dates or planned month for the mode you choose. Contact details, the original submission, logistics and notes stay on the private enquiry. No cover, activities, questions, files, gallery, votes or registrations are invented, cards and public activities stay off, and nobody is emailed.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><?php esc_html_e( 'Member interest uses the existing vote, which only works while an event has no exact dates: choose the planned open mode and put the proposed exact date in the summary. Giving the event its dates later closes voting by itself. Past-dated conversion is refused, because a past event is auto-archived and can become public as Past.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php echo self::action_form( 'convert', $enquiry->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening. ?>
		<table class="form-table">
			<tr><th scope="row"><?php esc_html_e( 'Mode', 'cosplay-event-attendees-manager' ); ?></th><td>
				<p><label><input type="radio" name="ceam_enquiry_mode" value="draft_dated"> <?php esc_html_e( 'Draft dated event (private; no vote)', 'cosplay-event-attendees-manager' ); ?></label></p>
				<p><label><input type="radio" name="ceam_enquiry_mode" value="draft_planned"> <?php esc_html_e( 'Draft planned event (private, no exact dates)', 'cosplay-event-attendees-manager' ); ?></label></p>
				<p><label><input type="radio" name="ceam_enquiry_mode" value="planned_open" checked> <?php esc_html_e( 'Planned open event for member vote (active CA Members and administrators only, never public)', 'cosplay-event-attendees-manager' ); ?></label></p>
				<p class="description"><?php esc_html_e( 'There is deliberately no direct open dated shortcut.', 'cosplay-event-attendees-manager' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Event title', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="text" class="regular-text" name="ceam_enquiry_title" maxlength="200" value="<?php echo esc_attr( $enquiry->event_title ); ?>"></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Event type', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="text" class="regular-text" name="ceam_enquiry_type" maxlength="100" value="<?php echo esc_attr( self::label_of( self::event_types(), $enquiry->event_type ) ); ?>"></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Member-safe summary (event description)', 'cosplay-event-attendees-manager' ); ?></th>
			<td><textarea name="ceam_enquiry_summary" rows="7" class="large-text"><?php echo esc_textarea( $enquiry->member_summary ? $enquiry->member_summary : '' ); ?></textarea></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Member-safe location', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="text" class="regular-text" name="ceam_enquiry_location" maxlength="200" value="<?php echo esc_attr( $location ); ?>"></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Postcode', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="text" name="ceam_enquiry_postcode" maxlength="20" value="<?php echo esc_attr( $enquiry->venue_postcode ); ?>">
			<label><input type="checkbox" name="ceam_enquiry_show_postcode" value="1"> <?php esc_html_e( 'This postcode may be shown on the event', 'cosplay-event-attendees-manager' ); ?></label></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Exact dates (draft dated only)', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="date" name="ceam_enquiry_start" value="<?php echo esc_attr( $enquiry->start_date ? $enquiry->start_date : '' ); ?>"> <input type="date" name="ceam_enquiry_end" value="<?php echo esc_attr( $enquiry->end_date ? $enquiry->end_date : '' ); ?>">
			<p class="description"><?php esc_html_e( 'Both dates, or neither. Planned modes ignore these fields.', 'cosplay-event-attendees-manager' ); ?></p></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Planned month (planned modes)', 'cosplay-event-attendees-manager' ); ?></th>
			<td><input type="month" name="ceam_enquiry_month" value="<?php echo esc_attr( $month ); ?>"></td></tr>
		</table>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Create the event', 'cosplay-event-attendees-manager' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * The converted event when a vote email may be sent for
	 * it: it exists, is undated and open, and carries the
	 * member-safe summary as its description.
	 *
	 * @param object $enquiry Enquiry row.
	 * @return object|null Event row, or null.
	 */
	private static function vote_mail_event( $enquiry ) {
		global $wpdb;
		$t = self::tables();
		if ( ! $enquiry->converted_event_id ) {
			return null;
		}
		$event = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['events']} WHERE id = %d", $enquiry->converted_event_id ) );
		if ( ! $event || 'open' !== $event->status || $event->start_date || $event->end_date || '' === trim( (string) $event->description ) ) {
			return null;
		}
		return $event;
	}

	/**
	 * Vote email recipients: the existing broadcast audience
	 * (CA Member role minus announcement opt-outs), narrowed
	 * to active members, because planned events and voting
	 * are active-member only since 0.54.0.
	 *
	 * @return WP_User[]
	 */
	private static function vote_recipients() {
		$recipients = array();
		foreach ( CEAM_Mail::broadcast_recipients() as $user ) {
			if ( CEAM_Public::user_can_register( $user->ID ) ) {
				$recipients[] = $user;
			}
		}
		return $recipients;
	}

	private static function vote_rendering( $event, $member_name ) {
		$link = CEAM_Login_Box::page_url_for_shortcode( 'ceam_events_by_month' );
		return CEAM_Mail::render_template( 'enquiry_vote', array(
			'{member_name}'    => $member_name,
			'{event_name}'     => $event->title,
			'{member_summary}' => trim( (string) $event->description ),
			'{coming_up_link}' => $link ? $link : home_url( '/' ),
			'{site_name}'      => (string) get_bloginfo( 'name' ),
			'{site_url}'       => home_url( '/' ),
		) );
	}

	private function render_vote_mail( $id ) {
		$enquiry = self::get_enquiry( $id );
		$event   = $enquiry ? self::vote_mail_event( $enquiry ) : null;
		echo '<h1>' . esc_html__( 'Member vote email', 'cosplay-event-attendees-manager' ) . '</h1>';
		if ( ! $enquiry ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-ENQ-007', __( 'That enquiry could not be found.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			return;
		}
		echo '<p><a href="' . esc_url( self::admin_url_for( array( 'enquiry_id' => $enquiry->id ) ) ) . '">' . esc_html__( 'Back to the enquiry', 'cosplay-event-attendees-manager' ) . '</a></p>';
		if ( ! $event ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-ENQ-016', __( 'A vote email needs a converted event that is undated, open and carrying a member-safe summary. Nothing has been sent.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			return;
		}
		list( $subject, $body ) = self::vote_rendering( $event, __( '(member name)', 'cosplay-event-attendees-manager' ) );
		$count = count( self::vote_recipients() );
		?>
		<p><?php esc_html_e( 'Manual every time. The preview below is the exact rendering, with the member-safe summary from the event description and no organiser contact details. Recipients are active CA Members minus announcement opt-outs.', 'cosplay-event-attendees-manager' ); ?></p>
		<p><strong><?php echo esc_html( sprintf( /* translators: %d: recipient count. */ _n( '%d recipient', '%d recipients', $count, 'cosplay-event-attendees-manager' ), $count ) ); ?></strong>
		<?php if ( $enquiry->vote_mail_sent_at ) : ?>- <?php echo esc_html( sprintf( /* translators: 1: date and time, 2: number accepted. */ __( 'last sent %1$s, %2$d accepted by the mail system. Sending again is a deliberate reminder.', 'cosplay-event-attendees-manager' ), $enquiry->vote_mail_sent_at, $enquiry->vote_mail_count ) ); ?><?php endif; ?></p>
		<h2><?php esc_html_e( 'Preview', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><strong><?php esc_html_e( 'Subject:', 'cosplay-event-attendees-manager' ); ?></strong> <?php echo esc_html( $subject ); ?></p>
		<pre class="ceam-enquiry-preview"><?php echo esc_html( $body ); ?></pre>
		<?php echo self::action_form( 'vote_test', $enquiry->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening. ?>
		<p><button type="submit" class="button"><?php esc_html_e( 'Send test to the admin recipient only', 'cosplay-event-attendees-manager' ); ?></button></p></form>
		<?php echo self::action_form( 'vote_send', $enquiry->id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed form opening. ?>
		<p><label><input type="checkbox" name="ceam_enquiry_confirm_send" value="1"> <?php echo esc_html( sprintf( /* translators: %d: recipient count. */ __( 'Yes, email this vote invitation to %d active CA Members now.', 'cosplay-event-attendees-manager' ), $count ) ); ?></label></p>
		<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Send vote email', 'cosplay-event-attendees-manager' ); ?></button></p></form>
		<?php
	}

	// ---------------------------------------------------------------
	// Admin actions. One admin-post handler, a per-operation,
	// per-enquiry nonce, manage_options throughout.
	// ---------------------------------------------------------------

	public function handle_admin_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$op = isset( $_POST['ceam_enquiry_op'] ) ? sanitize_key( wp_unslash( $_POST['ceam_enquiry_op'] ) ) : '';
		$id = isset( $_POST['enquiry_id'] ) ? absint( $_POST['enquiry_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_enquiry_' . $op . '_' . $id, 'ceam_enquiry_nonce' );
		if ( ! self::db_ready() ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect();
		}
		$post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each operation sanitises what it reads.
		if ( 'manual' === $op ) {
			$this->do_manual( $post );
		}
		$enquiry = self::get_enquiry( $id );
		if ( ! $enquiry ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-007', __( 'That enquiry could not be found.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect();
		}
		switch ( $op ) {
			case 'review':
				$this->do_review( $enquiry, $post );
				break;
			case 'note':
				$this->do_note( $enquiry, $post );
				break;
			case 'link_organiser':
				$this->do_link( $enquiry, $post, true );
				break;
			case 'link_venue':
				$this->do_link( $enquiry, $post, false );
				break;
			case 'resend_verification':
				$sent = 'unverified' === $enquiry->status && self::send_verification( $enquiry );
				self::leave_notice( $sent ? 'success' : 'error', $sent
					? __( 'Verification email resent. The old link no longer works.', 'cosplay-event-attendees-manager' )
					: CEAM_Faults::tag( 'CEAM-ENQ-006', __( 'The verification email could not be sent. Check the Mail log and the site mail setup.', 'cosplay-event-attendees-manager' ) ) );
				self::redirect( array( 'enquiry_id' => $id ) );
				break;
			case 'send_declined':
				$this->do_send_declined( $enquiry, $post );
				break;
			case 'convert':
				$this->do_convert( $enquiry, $post );
				break;
			case 'vote_test':
				$this->do_vote_mail( $enquiry, $post, true );
				break;
			case 'vote_send':
				$this->do_vote_mail( $enquiry, $post, false );
				break;
			default:
				self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-007', __( 'That enquiry action was not recognised.', 'cosplay-event-attendees-manager' ) ) );
				self::redirect( array( 'enquiry_id' => $id ) );
		}
	}

	private function do_manual( $post ) {
		global $wpdb;
		$t      = self::tables();
		$values = self::collect( $post );
		$source = isset( $post['ceam_enquiry_source'] ) ? sanitize_key( $post['ceam_enquiry_source'] ) : 'other';
		$status = isset( $post['ceam_enquiry_status'] ) ? sanitize_key( $post['ceam_enquiry_status'] ) : 'new';
		$extra  = array(
			'source'               => isset( self::sources()[ $source ] ) && 'public_form' !== $source ? $source : 'other',
			'status'               => isset( self::statuses()[ $status ] ) && 'unverified' !== $status ? $status : 'new',
			'original_received_at' => isset( $post['ceam_enquiry_original'] ) ? self::valid_date( sanitize_text_field( $post['ceam_enquiry_original'] ) ) : '',
			'source_detail'        => isset( $post['ceam_enquiry_source_detail'] ) ? self::limit( sanitize_text_field( $post['ceam_enquiry_source_detail'] ), 200 ) : '',
		);
		$errors = self::validate( $values, true );
		if ( $errors ) {
			set_transient( 'ceam_enquiry_manual_' . get_current_user_id(), array( 'values' => $values, 'errors' => $errors, 'extra' => $extra ), 600 );
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-002', __( 'Some answers need attention - they are marked under the questions below. Nothing has been saved yet.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( array( 'view' => 'manual' ) );
		}
		$now  = current_time( 'mysql' );
		$data = self::columns( $values ) + array(
			'reference'            => self::new_reference(),
			'source'               => $extra['source'],
			'source_detail'        => $extra['source_detail'],
			'status'               => $extra['status'],
			'reply_by'             => '' !== $values['answer_by'] ? $values['answer_by'] : null,
			'created_by'           => get_current_user_id(),
			'original_received_at' => '' !== $extra['original_received_at'] ? $extra['original_received_at'] . ' 12:00:00' : null,
			'created_at'           => $now,
			'updated_at'           => $now,
			'last_activity_at'     => $now,
		);
		// No acknowledgement, no alert, no backdated messages.
		if ( ! $wpdb->insert( $t['enquiries'], $data ) ) {
			set_transient( 'ceam_enquiry_manual_' . get_current_user_id(), array( 'values' => $values, 'errors' => array(), 'extra' => $extra ), 600 );
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-004', __( 'The enquiry could not be saved. Check the error log and try again.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( array( 'view' => 'manual' ) );
		}
		$id = (int) $wpdb->insert_id;
		self::activity( $id, 'manual_created', 'admin', '', $extra['status'], 0, $extra['source'] );
		self::leave_notice( 'success', __( 'Enquiry added. No email was sent.', 'cosplay-event-attendees-manager' ) );
		self::redirect( array( 'enquiry_id' => $id ) );
	}

	private function do_review( $enquiry, $post ) {
		global $wpdb;
		$t      = self::tables();
		$status = isset( $post['ceam_enquiry_status'] ) ? sanitize_key( $post['ceam_enquiry_status'] ) : $enquiry->status;
		if ( ! in_array( $status, self::allowed_transitions( $enquiry->status ), true ) ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-008', __( 'That status change is not allowed from the current status. Closed enquiries can be reopened to Reviewing, and nothing goes back to Unverified. Nothing was saved.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( array( 'enquiry_id' => $enquiry->id ) );
		}
		$reason = isset( $post['ceam_enquiry_decline_reason'] ) ? sanitize_key( $post['ceam_enquiry_decline_reason'] ) : '';
		$date   = function ( $key ) use ( $post ) {
			$value = isset( $post[ $key ] ) ? self::valid_date( sanitize_text_field( $post[ $key ] ) ) : '';
			return '' !== $value ? $value : null;
		};
		$data = array(
			'status'           => $status,
			'assigned_user_id' => isset( $post['ceam_enquiry_assigned'] ) ? absint( $post['ceam_enquiry_assigned'] ) : 0,
			'next_action'      => isset( $post['ceam_enquiry_next_action'] ) ? self::limit( sanitize_text_field( $post['ceam_enquiry_next_action'] ), 200 ) : '',
			'next_action_date' => $date( 'ceam_enquiry_next_action_date' ),
			'reply_by'         => $date( 'ceam_enquiry_reply_by' ),
			'decline_reason'   => isset( self::decline_reasons()[ $reason ] ) ? $reason : '',
			'checklist_notes'  => isset( $post['ceam_enquiry_checklist_notes'] ) ? self::limit( sanitize_textarea_field( $post['ceam_enquiry_checklist_notes'] ), 8000 ) : '',
			'decision_notes'   => isset( $post['ceam_enquiry_decision_notes'] ) ? self::limit( sanitize_textarea_field( $post['ceam_enquiry_decision_notes'] ), 8000 ) : '',
			'member_summary'   => isset( $post['ceam_enquiry_member_summary'] ) ? self::limit( sanitize_textarea_field( $post['ceam_enquiry_member_summary'] ), 8000 ) : '',
			'member_location'  => isset( $post['ceam_enquiry_member_location'] ) ? self::limit( sanitize_text_field( $post['ceam_enquiry_member_location'] ), 200 ) : '',
		);
		if ( $status !== $enquiry->status && in_array( $status, array( 'declined', 'confirmed', 'provisionally_accepted', 'approved_for_interest' ), true ) ) {
			$data['decision_by'] = get_current_user_id();
			$data['decision_at'] = current_time( 'mysql' );
		}
		if ( false === $wpdb->update( $t['enquiries'], $data, array( 'id' => (int) $enquiry->id ) ) ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-004', __( 'The review could not be saved. Check the error log and try again.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( array( 'enquiry_id' => $enquiry->id ) );
		}
		self::activity( $enquiry->id, $status !== $enquiry->status ? 'status_changed' : 'review_saved', 'admin', $enquiry->status, $status );
		self::leave_notice( 'success', __( 'Review saved. The organiser was not emailed.', 'cosplay-event-attendees-manager' ) );
		self::redirect( array( 'enquiry_id' => $enquiry->id ) );
	}

	private function do_note( $enquiry, $post ) {
		global $wpdb;
		$t    = self::tables();
		$body = isset( $post['ceam_enquiry_note'] ) ? self::limit( sanitize_textarea_field( $post['ceam_enquiry_note'] ), 8000 ) : '';
		$user = wp_get_current_user();
		$ok   = '' !== trim( $body ) && $wpdb->insert( $t['enquiry_messages'], array(
			'enquiry_id'     => (int) $enquiry->id,
			'message_type'   => 'note',
			'visibility'     => 'internal',
			'author_user_id' => get_current_user_id(),
			'author_name'    => $user ? $user->display_name : '',
			'body'           => $body,
			'created_at'     => current_time( 'mysql' ),
		) );
		if ( ! $ok ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-020', __( 'The internal note was empty or could not be saved.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( array( 'enquiry_id' => $enquiry->id ) );
		}
		self::activity( $enquiry->id, 'note_added' );
		self::leave_notice( 'success', __( 'Internal note saved.', 'cosplay-event-attendees-manager' ) );
		self::redirect( array( 'enquiry_id' => $enquiry->id ) );
	}

	private function do_link( $enquiry, $post, $is_org ) {
		global $wpdb;
		$t      = self::tables();
		$table  = $is_org ? $t['enquiry_organisers'] : $t['enquiry_venues'];
		$column = $is_org ? 'organiser_id' : 'venue_id';
		$choice = isset( $post['ceam_enquiry_choice'] ) ? sanitize_text_field( $post['ceam_enquiry_choice'] ) : '';
		if ( '' === $choice ) {
			self::redirect( array( 'enquiry_id' => $enquiry->id ) );
		}
		$now = current_time( 'mysql' );
		if ( 'unlink' === $choice ) {
			$linked = 0;
		} elseif ( 'new' === $choice ) {
			$name = $is_org ? ( $enquiry->organisation_name ? $enquiry->organisation_name : $enquiry->contact_name ) : $enquiry->venue_name;
			if ( '' === trim( (string) $name ) ) {
				self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-010', __( 'There is no name on this enquiry to create a record from. Nothing was linked.', 'cosplay-event-attendees-manager' ) ) );
				self::redirect( array( 'enquiry_id' => $enquiry->id ) );
			}
			$data = $is_org ? array(
				'organisation_name' => $name,
				'organisation_type' => $enquiry->organisation_type,
				'website_url'       => $enquiry->website_url,
				'normalised_name'   => self::limit( self::normalised( $name ), 200 ),
				'normalised_domain' => self::domain_of( $enquiry->website_url, $enquiry->contact_email ),
			) : array(
				'venue_name'          => $name,
				'town'                => $enquiry->venue_town,
				'postcode'            => $enquiry->venue_postcode,
				'normalised_postcode' => self::limit( self::normalised( $enquiry->venue_postcode ), 20 ),
				'normalised_name'     => self::limit( self::normalised( $name ), 200 ),
			);
			$data += array( 'created_at' => $now, 'updated_at' => $now );
			if ( ! $wpdb->insert( $table, $data ) ) {
				self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-010', __( 'The record could not be created. Nothing was linked.', 'cosplay-event-attendees-manager' ) ) );
				self::redirect( array( 'enquiry_id' => $enquiry->id ) );
			}
			$linked = (int) $wpdb->insert_id;
		} else {
			$linked = absint( $choice );
			if ( ! $linked || ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d AND status = 'active' LIMIT 1", $linked ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table pair above.
				self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-010', __( 'That organiser or venue record could not be found. Nothing was linked.', 'cosplay-event-attendees-manager' ) ) );
				self::redirect( array( 'enquiry_id' => $enquiry->id ) );
			}
		}
		$wpdb->update( $t['enquiries'], array( $column => $linked ), array( 'id' => (int) $enquiry->id ) );
		self::activity( $enquiry->id, $is_org ? 'organiser_linked' : 'venue_linked', 'admin', '', '', 0, $linked ? (string) $linked : 'unlinked' );
		self::leave_notice( 'success', __( 'Link saved. Records are never merged automatically.', 'cosplay-event-attendees-manager' ) );
		self::redirect( array( 'enquiry_id' => $enquiry->id ) );
	}

	private function do_send_declined( $enquiry, $post ) {
		if ( 'declined' !== $enquiry->status || ! is_email( $enquiry->contact_email ) ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-019', __( 'A declined email needs a declined enquiry with an email address. Nothing has been sent.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( array( 'enquiry_id' => $enquiry->id ) );
		}
		$message = isset( $post['ceam_enquiry_decline_message'] ) ? self::limit( sanitize_textarea_field( $post['ceam_enquiry_decline_message'] ), 4000 ) : '';
		list( $subject, $body ) = CEAM_Mail::render_template( 'enquiry_declined', self::placeholders( $enquiry, array( '{decline_message}' => $message ) ) );
		$sent = CEAM_Mail::send( 'enquiry_declined', $enquiry->contact_email, 0, $subject, $body );
		if ( $sent ) {
			self::activity( $enquiry->id, 'declined_email_sent' );
		}
		self::leave_notice( $sent ? 'success' : 'error', $sent
			? __( 'Declined email sent and recorded in the Mail log.', 'cosplay-event-attendees-manager' )
			: CEAM_Faults::tag( 'CEAM-ENQ-019', __( 'The email could not be sent. Check the Mail log and the site mail setup.', 'cosplay-event-attendees-manager' ) ) );
		self::redirect( array( 'enquiry_id' => $enquiry->id ) );
	}

	/**
	 * Conversion. One transaction, the enquiry row locked,
	 * an existing converted event returned rather than
	 * duplicated, a missing one unlinked, the shared slug
	 * helper with a retry, and the explicit allow-list from
	 * the review screen. No mail of any kind: conversion
	 * bypasses the automatic new-event email by never
	 * calling it.
	 *
	 * @param object $enquiry Enquiry row.
	 * @param array  $post    Unslashed POST data.
	 * @return void
	 */
	private function do_convert( $enquiry, $post ) {
		global $wpdb;
		$t       = self::tables();
		$mode    = isset( $post['ceam_enquiry_mode'] ) ? sanitize_key( $post['ceam_enquiry_mode'] ) : '';
		$title   = isset( $post['ceam_enquiry_title'] ) ? self::limit( sanitize_text_field( $post['ceam_enquiry_title'] ), 200 ) : '';
		$summary = isset( $post['ceam_enquiry_summary'] ) ? self::limit( sanitize_textarea_field( $post['ceam_enquiry_summary'] ), 8000 ) : '';
		$start   = isset( $post['ceam_enquiry_start'] ) ? self::valid_date( sanitize_text_field( $post['ceam_enquiry_start'] ) ) : '';
		$end     = isset( $post['ceam_enquiry_end'] ) ? self::valid_date( sanitize_text_field( $post['ceam_enquiry_end'] ) ) : '';
		$month   = isset( $post['ceam_enquiry_month'] ) ? self::valid_month( sanitize_text_field( $post['ceam_enquiry_month'] ) ) : '';
		$back    = array( 'view' => 'convert', 'enquiry_id' => $enquiry->id );

		if ( in_array( $enquiry->status, array( 'unverified', 'spam', 'duplicate', 'declined', 'withdrawn', 'archived' ), true )
			|| ! in_array( $mode, array( 'draft_dated', 'draft_planned', 'planned_open' ), true )
			|| '' === $title || '' === trim( $summary ) ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-011', __( 'Conversion needs a live enquiry, a mode, an event title and a member-safe summary. Nothing was created.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( $back );
		}
		if ( 'draft_dated' === $mode ) {
			if ( '' === $start || '' === $end || $end < $start ) {
				self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-011', __( 'A dated event needs both exact dates, with the end on or after the start. Nothing was created.', 'cosplay-event-attendees-manager' ) ) );
				self::redirect( $back );
			}
			if ( $start < current_time( 'Y-m-d' ) ) {
				self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-013', __( 'Past-dated conversion is refused: a past event is auto-archived and can become public as Past. Historical enquiries stay enquiries. Nothing was created.', 'cosplay-event-attendees-manager' ) ) );
				self::redirect( $back );
			}
		} elseif ( '' !== $month && $month < current_time( 'Y-m' ) ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-013', __( 'That planned month has already passed. Choose a current or future month, or leave it empty. Nothing was created.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( $back );
		}

		$now = current_time( 'mysql' );
		$wpdb->query( 'START TRANSACTION' );
		$locked = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['enquiries']} WHERE id = %d FOR UPDATE", $enquiry->id ) );
		if ( ! $locked ) {
			$wpdb->query( 'ROLLBACK' );
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-007', __( 'That enquiry could not be found.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect();
		}
		if ( $locked->converted_event_id ) {
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['events']} WHERE id = %d LIMIT 1", $locked->converted_event_id ) );
			if ( $exists ) {
				$wpdb->query( 'ROLLBACK' );
				self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-012', __( 'This enquiry has already been converted, so no second event was created.', 'cosplay-event-attendees-manager' ) ) );
				self::redirect( array( 'enquiry_id' => $enquiry->id ) );
			}
			// The event was deleted outside the cascade, or
			// before 0.54.0 unlinked it: clear and carry on.
			$wpdb->update( $t['enquiries'], array( 'converted_event_id' => null, 'converted_by' => 0, 'converted_at' => null ), array( 'id' => (int) $enquiry->id ) );
		}

		$data = array(
			'title'                      => $title,
			'description'                => $summary,
			'event_type'                 => isset( $post['ceam_enquiry_type'] ) ? self::limit( sanitize_text_field( $post['ceam_enquiry_type'] ), 100 ) : '',
			'location'                   => isset( $post['ceam_enquiry_location'] ) ? self::limit( sanitize_text_field( $post['ceam_enquiry_location'] ), 200 ) : '',
			'postcode'                   => ! empty( $post['ceam_enquiry_show_postcode'] ) && isset( $post['ceam_enquiry_postcode'] ) ? self::limit( strtoupper( trim( sanitize_text_field( $post['ceam_enquiry_postcode'] ) ) ), 20 ) : '',
			'show_activities_publicly'   => 0,
			'character_cards_enabled'    => 0,
			'cover_image_id'             => 0,
			'start_date'                 => 'draft_dated' === $mode ? $start : null,
			'end_date'                   => 'draft_dated' === $mode ? $end : null,
			'planned_month'              => 'draft_dated' !== $mode && '' !== $month ? $month . '-01' : null,
			'registration_open'          => null,
			'registration_close'         => null,
			'status'                     => 'planned_open' === $mode ? 'open' : 'draft',
			'created_by'                 => get_current_user_id(),
			'created_at'                 => $now,
			'updated_at'                 => $now,
		);
		$event_id = 0;
		for ( $try = 0; $try < 3 && ! $event_id; $try++ ) {
			$data['slug'] = CEAM_Event_Admin::make_unique_slug( $title, 0, true );
			if ( $wpdb->insert( $t['events'], $data ) ) {
				$event_id = (int) $wpdb->insert_id;
			} elseif ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t['events']} WHERE slug = %s LIMIT 1 FOR UPDATE", $data['slug'] ) ) ) {
				break; // Not a slug race: a real failure.
			}
		}
		if ( ! $event_id ) {
			$wpdb->query( 'ROLLBACK' );
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-014', __( 'The event could not be created. Nothing was converted - check the error log and try again.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( $back );
		}
		$update = array(
			'converted_event_id' => $event_id,
			'converted_by'       => get_current_user_id(),
			'converted_at'       => $now,
			'member_summary'     => $summary,
			'member_location'    => $data['location'],
		);
		if ( 'planned_open' === $mode && ! in_array( $locked->status, array( 'confirmed', 'provisionally_accepted' ), true ) ) {
			$update['status'] = 'interest_open';
		}
		if ( false === $wpdb->update( $t['enquiries'], $update, array( 'id' => (int) $enquiry->id ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-014', __( 'The event could not be created. Nothing was converted - check the error log and try again.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( $back );
		}
		$wpdb->query( 'COMMIT' );
		self::activity( $enquiry->id, 'converted', 'admin', $locked->status, isset( $update['status'] ) ? $update['status'] : $locked->status, $event_id, $mode );
		self::leave_notice( 'success', __( 'Event created from the enquiry. Nobody was emailed; the vote email, if wanted, is sent by hand from the enquiry.', 'cosplay-event-attendees-manager' ) );
		self::redirect( array( 'enquiry_id' => $enquiry->id ) );
	}

	private function do_vote_mail( $enquiry, $post, $test ) {
		global $wpdb;
		$t     = self::tables();
		$event = self::vote_mail_event( $enquiry );
		$back  = array( 'view' => 'vote', 'enquiry_id' => $enquiry->id );
		if ( ! $event ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-016', __( 'A vote email needs a converted event that is undated, open and carrying a member-safe summary. Nothing has been sent.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( array( 'enquiry_id' => $enquiry->id ) );
		}
		if ( $test ) {
			$user = wp_get_current_user();
			list( $subject, $body ) = self::vote_rendering( $event, $user ? $user->display_name : '' );
			$sent = CEAM_Mail::send( 'enquiry_vote_test', CEAM_Mail::get_admin_recipient(), 0, $subject, $body );
			self::leave_notice( $sent ? 'success' : 'error', $sent
				? __( 'Test vote email sent to the admin recipient only. No member was emailed and the sent record is untouched.', 'cosplay-event-attendees-manager' )
				: CEAM_Faults::tag( 'CEAM-ENQ-019', __( 'The email could not be sent. Check the Mail log and the site mail setup.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( $back );
		}
		if ( empty( $post['ceam_enquiry_confirm_send'] ) ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-018', __( 'Tick the confirmation box to send the vote email. Nothing has been sent.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( $back );
		}
		$recipients = self::vote_recipients();
		if ( ! $recipients ) {
			self::leave_notice( 'error', CEAM_Faults::tag( 'CEAM-ENQ-017', __( 'There are no active CA Members to email once opt-outs are respected. Nothing has been sent.', 'cosplay-event-attendees-manager' ) ) );
			self::redirect( $back );
		}
		$sent = 0;
		foreach ( $recipients as $user ) {
			list( $subject, $body ) = self::vote_rendering( $event, $user->display_name );
			if ( CEAM_Mail::send_to_user( 'enquiry_vote', $user->ID, $subject, $body ) ) {
				++$sent;
			}
		}
		$wpdb->update( $t['enquiries'], array(
			'vote_mail_sent_at' => current_time( 'mysql' ),
			'vote_mail_count'   => $sent,
			'vote_mail_by'      => get_current_user_id(),
		), array( 'id' => (int) $enquiry->id ) );
		self::activity( $enquiry->id, 'vote_mail_sent', 'admin', '', '', (int) $event->id, (string) $sent );
		self::leave_notice( 'success', sprintf(
			/* translators: 1: number accepted, 2: recipient count. */
			__( 'Vote email sent: %1$d of %2$d accepted by the mail system, each recorded in the Mail log. Acceptance is not delivery.', 'cosplay-event-attendees-manager' ),
			$sent,
			count( $recipients )
		) );
		self::redirect( $back );
	}

	/**
	 * Unlink any enquiry converted to an event that is being
	 * deleted (0.54.0). Called inside the event deletion
	 * transaction, so the full event-data reset inherits it:
	 * the enquiry, its notes and its personal data survive,
	 * which the reset warning now says.
	 *
	 * @param int $event_id Event being deleted.
	 * @return bool Whether the unlink succeeded.
	 */
	public static function unlink_event( $event_id ) {
		global $wpdb;
		$t = self::tables();
		if ( ! isset( $t['enquiries'] ) || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return true;
		}
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t['enquiries']} WHERE converted_event_id = %d", $event_id ) ) );
		foreach ( $ids as $id ) {
			if ( false === $wpdb->update( $t['enquiries'], array( 'converted_event_id' => null, 'converted_by' => 0, 'converted_at' => null ), array( 'id' => $id ) ) ) {
				return false;
			}
			self::activity( $id, 'event_unlinked', 'admin', '', '', (int) $event_id, 'event deleted or reset' );
		}
		return true;
	}
}
