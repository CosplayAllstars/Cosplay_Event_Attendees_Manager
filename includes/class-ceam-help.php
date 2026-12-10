<?php
/**
 * Member Help (0.39.0).
 *
 * A [ceam_member_help] shortcode rendering a frequently asked
 * questions accordion for members, plus the shared "Need help?"
 * line the member-facing screens (My Profile, Event
 * Registration, My Event Registrations) show near their top.
 *
 * The accordion uses native <details>/<summary> elements, so
 * it works with no JavaScript at all and is keyboard and
 * screen-reader accessible as the platform provides it. The
 * questions and answers are defined in code (get_faqs()) and
 * pass through the 'ceam_member_help_faqs' filter before
 * rendering, so the list can be extended or reworded without
 * editing this class. The wording is deliberately plain:
 * short sentences, no jargon, one idea per sentence - the
 * membership includes people with dyslexia, ADHD and autism.
 *
 * The address of the page carrying the shortcode is a
 * Settings value (ceam_member_help_url), not a page the
 * plugin hunts for: the administrator creates the Member Help
 * page wherever it belongs in the site's menus and pastes
 * its address into Settings. The "Need help?" lines render
 * only while the setting is non-empty, so leaving it blank
 * turns the whole feature's signposting off without removing
 * the page.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Help {

	/** Option holding the Member Help page address (empty = no help lines). */
	const HELP_URL_OPTION = 'ceam_member_help_url';

	/**
	 * Register the [ceam_member_help] shortcode.
	 *
	 * @return void
	 */
	public function init() {
		add_shortcode( 'ceam_member_help', array( $this, 'render_member_help' ) );
	}

	/**
	 * The Member Help page address from Settings, trimmed.
	 *
	 * Empty means the administrator has not set one (or has
	 * cleared it): the help lines stay hidden everywhere.
	 *
	 * @return string URL, or ''.
	 */
	public static function help_page_url() {
		return trim( (string) get_option( self::HELP_URL_OPTION, '' ) );
	}

	/**
	 * The shared "Need help?" line for the member-facing
	 * screens.
	 *
	 * One helper behind all three placements (My Profile in
	 * view mode, the Event Registration list and My Event
	 * Registrations), so the wording and the setting check
	 * cannot drift between them. Renders nothing while the
	 * help page address setting is empty.
	 *
	 * @return string HTML, or '' when no help page is set.
	 */
	public static function render_help_link() {
		$url = self::help_page_url();
		if ( '' === $url ) {
			return '';
		}
		return '<p class="ceam-help-link">' . esc_html__( 'Need help? See the', 'cosplay-event-attendees-manager' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Member Help page', 'cosplay-event-attendees-manager' ) . '</a>.</p>';
	}

	/**
	 * The frequently asked questions, in display order.
	 *
	 * Each entry is a question and an answer. Answers are
	 * short plain-language text; simple inline markup
	 * (<strong>) is allowed and is passed through
	 * wp_kses_post() at render time.
	 *
	 * @return array List of array( question, answer ).
	 */
	public static function get_faqs() {
		return array(
			array(
				'question' => __( 'How do I log in?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Use the login icon at the top of the site, or the login form if one is shown. If you have forgotten your password, choose <strong>Lost your password?</strong> on the login form. WordPress will email you a link to set a new password.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I complete my profile?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Go to <strong>My Profile</strong> and choose <strong>Edit profile</strong>. Add a photo, your town, and a short biography about yourself. The bar at the top of My Profile shows how complete your profile is. It also tells you what is still missing.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'Who can see my profile?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'You choose when you edit your profile. <strong>Private</strong> means only you can see it. <strong>Members only</strong> means other logged-in members can see it. <strong>Public</strong> means anyone can see it, and it appears in the public Our Members list.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I add the characters I can portray?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Edit your profile and tick the characters in the <strong>Characters I can portray</strong> list. Use the search box at the top of the list to find a character quickly. Save your profile, and the characters appear on it.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I make a character my own?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'In the same list, each character you have ticked has its own panel. There you can add your own name for the character, such as a TK number. You can also add your own photo and a short biography. Leave a box empty to use the shared catalogue version.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I register for an event?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Open <strong>Event Registration</strong> and find the event. Use its Register button, answer the questions for that event, and save. You will get an email confirming your registration.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I change or leave an event registration?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Open <strong>My Event Registrations</strong>. There you can update your answers for an event. You can also withdraw from the event if you can no longer come.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I join a cosplay group, or suggest a new one?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Edit your profile and tick the groups you belong to in <strong>My other groups</strong>. If your group is not in the list, use the <strong>Suggest a group</strong> form under the profile form. An administrator checks each suggestion before it appears.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'What are the badges on my profile?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Badges are awards from the Cosplay Allstars team. They mark things like helping at events or long service. They appear on your profile and under the menu on the left. Administrators award badges, so members cannot add their own.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I share my profile?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'If your profile is set to <strong>Public</strong>, My Profile shows a Share my profile box. It holds your profile link and a Copy button. Profiles set to Private or Members only do not get a public link.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I close my account?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'At the bottom of My Profile there is a close-account option. Closing your account removes your profile and your characters. Records of the events you attended are kept.', 'cosplay-event-attendees-manager' ),
			),
		);
	}

	/**
	 * The [ceam_member_help] shortcode: the FAQ accordion.
	 *
	 * Native <details>/<summary> elements only - no JavaScript
	 * is loaded or needed, and the questions work with a
	 * keyboard and a screen reader as the platform provides.
	 * Entries missing a question or an answer (a filter could
	 * supply one) are skipped rather than rendered half-empty.
	 *
	 * @return string HTML, or '' when no FAQs remain.
	 */
	public function render_member_help() {
		wp_enqueue_style( 'ceam-public' );
		$faqs = apply_filters( 'ceam_member_help_faqs', self::get_faqs() );
		if ( ! is_array( $faqs ) || ! $faqs ) {
			return '';
		}
		$out = '<div class="ceam-member-help">';
		foreach ( $faqs as $faq ) {
			if ( ! is_array( $faq ) || empty( $faq['question'] ) || empty( $faq['answer'] ) ) {
				continue;
			}
			$out .= '<details class="ceam-help-item"><summary>' . esc_html( $faq['question'] ) . '</summary><div class="ceam-help-answer">' . wp_kses_post( wpautop( (string) $faq['answer'] ) ) . '</div></details>';
		}
		return $out . '</div>';
	}
}
