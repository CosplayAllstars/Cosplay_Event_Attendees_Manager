<?php
/**
 * Member Help (0.39.0, admin-editable list 0.39.1).
 *
 * A [ceam_member_help] shortcode rendering a frequently asked
 * questions accordion for members, plus the shared "Need help?"
 * line the member-facing screens (My Profile, Event
 * Registration, My Event Registrations) show near their top.
 *
 * The accordion uses native <details>/<summary> elements, so
 * it works with no JavaScript at all and is keyboard and
 * screen-reader accessible as the platform provides it. The
 * wording is deliberately plain: short sentences, no jargon,
 * one idea per sentence - the membership includes people with
 * dyslexia, ADHD and autism.
 *
 * The question list (0.39.1): the eleven built-in questions
 * live in code (default_faqs()). An administrator can edit,
 * add, reorder and delete questions on this class's own
 * Member Help screen under Event Attendees; the edited list
 * is stored as one option (ceam_member_help_faqs), an ordered
 * array of question/answer pairs. The effective list is the
 * stored one when the option holds a non-empty array, and
 * the built-in defaults otherwise - so a fresh install, and
 * any site that has never saved an edit, renders exactly the
 * built-in eleven. Every handler starts from the effective
 * list and saves the whole list, so the first save of any
 * kind stores the built-in questions with that one change
 * applied and no default is ever lost by editing just one.
 * "Reset to the built-in questions" deletes the option and
 * the defaults return. Whichever list is in force still
 * passes through the 'ceam_member_help_faqs' filter before
 * rendering, as it did in 0.39.0. No new table - the schema
 * stays 1.1.0.
 *
 * Reordering (0.48.0) uses the shared CEAM_Reorder standard:
 * drag by the handle, or type an actual position and choose
 * Move. Questions have no stored IDs, so a question is named
 * by its list index and every reorder request carries a
 * fingerprint of the effective question and answer content.
 * A page left open while the list changes is refused rather
 * than reordering the wrong questions. A new question can be
 * inserted at an actual position (the end by default);
 * editing keeps a question where it is. The first reorder or
 * addition still stores the whole effective list, built-ins
 * included, and there is no schema change.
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

	/** Option holding the administrator-edited FAQ list (absent = built-in defaults). */
	const FAQS_OPTION = 'ceam_member_help_faqs';

	/**
	 * Register the [ceam_member_help] shortcode, the Member
	 * Help admin screen and its handlers.
	 *
	 * @return void
	 */
	public function init() {
		add_shortcode( 'ceam_member_help', array( $this, 'render_member_help' ) );
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_ceam_help_save_faq', array( $this, 'handle_save_faq' ) );
		add_action( 'admin_post_ceam_help_move_faq', array( $this, 'handle_move_faq' ) );
		add_action( 'wp_ajax_ceam_help_reorder_faqs', array( $this, 'handle_reorder_faqs' ) );
		add_action( 'admin_post_ceam_help_delete_faq', array( $this, 'handle_delete_faq' ) );
		add_action( 'admin_post_ceam_help_reset_faqs', array( $this, 'handle_reset_faqs' ) );
	}

	/**
	 * Add the Member Help screen under Event Attendees.
	 *
	 * @return void
	 */
	public function add_menu() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Member Help', 'cosplay-event-attendees-manager' ), __( 'Member Help', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-member-help', array( $this, 'render_admin' ) );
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

	// ---------------------------------------------------------------
	// The question list
	// ---------------------------------------------------------------

	/**
	 * The built-in frequently asked questions, in display
	 * order: the 0.39.0 set, unchanged.
	 *
	 * Each entry is a question and an answer. Answers are
	 * short plain-language text; simple inline markup
	 * (<strong>) is allowed and is passed through
	 * wp_kses_post() at render time.
	 *
	 * @return array List of array( question, answer ).
	 */
	public static function default_faqs() {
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
				'answer'   => __( 'Badges are awards from the Cosplay Allstars team. They mark things like helping at events or long service. They appear on your profile and under the menu on the left. Administrators award most badges, so members cannot add their own. Profile Warrior is the exception. It appears by itself while your member profile is 100% complete.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'What is Profile Warrior?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Profile Warrior is an automatic Cosplay Allstars badge. It appears on your member profile while your profile is <strong>100% complete</strong>. If your profile drops below 100%, the badge goes away. Complete your profile again and it comes back. My Profile tells you what is still missing.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I share my profile?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'If your profile is set to <strong>Public</strong>, My Profile shows a Share my profile box. It holds your profile link and a Copy button. Profiles set to Private or Members only do not get a public link.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'Can I have a birthday shout out?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Only if you ask for one. Edit <strong>My Profile</strong>, add your birthdate and tick <strong>Show a birthday shout out for me</strong>. On your birthday, logged in Cosplay Allstars members will see a Happy Birthday card on My Dashboard. Your year and age are never shown. A Private profile never appears, and you can untick the box at any time.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'Where are event photos?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'Approved photos appear on the event page. Once an event is archived and has approved photos, it also appears in the <strong>Gallery</strong>. Tap a photo to see it larger and move through that event.', 'cosplay-event-attendees-manager' ),
			),
			array(
				'question' => __( 'How do I close my account?', 'cosplay-event-attendees-manager' ),
				'answer'   => __( 'At the bottom of My Profile there is a close-account option. Closing your account removes your profile and your characters. Records of the events you attended are kept.', 'cosplay-event-attendees-manager' ),
			),
		);
	}

	/**
	 * The stored FAQ list, normalised, or null when no usable
	 * list is stored.
	 *
	 * The option is written only by this class's handlers,
	 * already sanitised, but the read still checks the shape:
	 * anything that is not an array of question/answer pairs
	 * with both parts non-empty is dropped, and a stored value
	 * with nothing usable in it counts as not stored at all.
	 *
	 * @return array|null List of array( question, answer ), or null.
	 */
	private static function stored_faqs() {
		$stored = get_option( self::FAQS_OPTION, null );
		if ( ! is_array( $stored ) || ! $stored ) {
			return null;
		}
		$faqs = array();
		foreach ( $stored as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$question = isset( $item['question'] ) ? (string) $item['question'] : '';
			$answer   = isset( $item['answer'] ) ? (string) $item['answer'] : '';
			if ( '' === trim( $question ) || '' === trim( $answer ) ) {
				continue;
			}
			$faqs[] = array( 'question' => $question, 'answer' => $answer );
		}
		return $faqs ? $faqs : null;
	}

	/**
	 * Whether the list currently in force is a stored,
	 * administrator-edited one (as opposed to the built-in
	 * defaults).
	 *
	 * @return bool
	 */
	public static function has_stored_faqs() {
		return null !== self::stored_faqs();
	}

	/**
	 * The effective frequently asked questions, in display
	 * order: the stored list when one is saved, the built-in
	 * defaults otherwise.
	 *
	 * @return array List of array( question, answer ).
	 */
	public static function get_faqs() {
		$stored = self::stored_faqs();
		return null !== $stored ? $stored : self::default_faqs();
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

	// ---------------------------------------------------------------
	// Member Help screen
	// ---------------------------------------------------------------

	/**
	 * Notice text for a message key.
	 *
	 * @param string $key Message key from the URL.
	 * @return string
	 */
	private function message( $key ) {
		$messages = array(
			'faq_saved'     => __( 'Question saved.', 'cosplay-event-attendees-manager' ),
			'faq_deleted'   => __( 'Question deleted.', 'cosplay-event-attendees-manager' ),
			'faq_moved'     => __( 'Question moved.', 'cosplay-event-attendees-manager' ),
			'faqs_reset'    => __( 'FAQs reset to the built-in questions.', 'cosplay-event-attendees-manager' ),
			'faq_invalid'   => CEAM_Faults::tag( 'CEAM-HELP-001', __( 'That question could not be saved. A question needs both a question and an answer.', 'cosplay-event-attendees-manager' ) ),
			'faq_not_found' => CEAM_Faults::tag( 'CEAM-HELP-002', __( 'That question no longer exists.', 'cosplay-event-attendees-manager' ) ),
			'faq_stale'     => CEAM_Faults::tag( 'CEAM-HELP-003', __( 'The questions have changed since this page was loaded, so nothing was changed. Please check the current list and try again.', 'cosplay-event-attendees-manager' ) ),
		);
		return isset( $messages[ $key ] ) ? $messages[ $key ] : '';
	}

	/**
	 * Redirect back to the Member Help screen with a message.
	 *
	 * @param string $key Message key.
	 * @return void
	 */
	private function redirect( $key ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-member-help', 'ceam_help_message' => $key ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Capability + nonce + database gate for the handlers,
	 * following the Awards screen's shape.
	 *
	 * @param string $nonce_action Nonce action to verify.
	 * @return void
	 */
	private function access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( $nonce_action );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ) ) );
		}
	}

	/**
	 * The reorder context for the effective list.
	 *
	 * Questions are named by index, so the fingerprint covers
	 * the whole effective question and answer content, in
	 * order: any edit, addition, deletion, reset or reorder
	 * since the page loaded makes its indexes unsafe to trust.
	 *
	 * @param array $faqs The effective FAQ list.
	 * @return array Scalar context for CEAM_Reorder.
	 */
	private static function reorder_context( $faqs ) {
		return array( 'fingerprint' => CEAM_Reorder::fingerprint( array_values( $faqs ) ) );
	}

	/**
	 * Whether the posted reorder context still matches the
	 * effective list.
	 *
	 * @param array $faqs The effective FAQ list.
	 * @return bool
	 */
	private static function reorder_is_current( $faqs ) {
		$context = CEAM_Reorder::context();
		$current = self::reorder_context( $faqs );
		return isset( $context['fingerprint'] ) && hash_equals( $current['fingerprint'], $context['fingerprint'] );
	}

	/**
	 * The questions in a validated index order.
	 *
	 * @param array $faqs    The effective FAQ list.
	 * @param array $indexes Every list index, in final order.
	 * @return array
	 */
	private static function faqs_in_order( $faqs, $indexes ) {
		$ordered = array();
		foreach ( $indexes as $index ) {
			$ordered[] = $faqs[ $index ];
		}
		return $ordered;
	}

	/**
	 * Render the Member Help screen: the question list and the
	 * add/edit form, then the reset action. A delete request
	 * swaps the list for that question's confirmation, in the
	 * Awards screen's pattern.
	 *
	 * @return void
	 */
	public function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Reorder::enqueue();
		$msg    = isset( $_GET['ceam_help_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_help_message'] ) ) : '';
		$faqs   = self::get_faqs();
		$stored = self::has_stored_faqs();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Member Help', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( $msg && $this->message( $msg ) ) : ?>
				<div class="notice notice-info"><p><?php echo esc_html( $this->message( $msg ) ); ?></p></div>
			<?php endif; ?>
			<?php
			$delete_index = isset( $_GET['ceam_help_delete'] ) ? (int) $_GET['ceam_help_delete'] : -1;
			if ( $delete_index >= 0 && isset( $faqs[ $delete_index ] ) ) {
				$this->render_delete_confirm( $delete_index, $faqs[ $delete_index ] );
			} else {
				$this->render_list( $faqs, $stored );
				$this->render_form( $faqs );
				$this->render_reset( $stored );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The question list: one row per question, in order, with
	 * the shared reorder controls and its Edit and Delete
	 * actions.
	 *
	 * The table body is the shared reorder list and each row
	 * is named by its list index. The Edit and Delete links
	 * are marked as index links, so the shared script points
	 * them at the question's new index after a drag save,
	 * along with the row and its position form.
	 *
	 * @param array $faqs   The effective FAQ list.
	 * @param bool  $stored Whether the list is a stored one.
	 * @return void
	 */
	private function render_list( $faqs, $stored ) {
		$context = self::reorder_context( $faqs );
		?>
		<p><?php esc_html_e( 'These questions appear on the Member Help page, in this order. Answers may use simple formatting such as <strong>bold</strong>.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php if ( $stored ) : ?>
			<p><?php esc_html_e( 'This list has been edited and saved. Use "Reset to the built-in questions" below to go back to the original questions.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'This is the built-in list - nothing has been edited yet. The first change you save stores the whole list, built-in questions included, so editing one question never loses the others.', 'cosplay-event-attendees-manager' ); ?></p>
		<?php endif; ?>
		<?php echo CEAM_Reorder::status( 'ceam-help-reorder-status' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status line HTML built with escaped values in CEAM_Reorder. ?>
		<table class="widefat striped">
			<thead><tr><th scope="col"><?php esc_html_e( 'Position', 'cosplay-event-attendees-manager' ); ?></th><th scope="col"><?php esc_html_e( 'Question', 'cosplay-event-attendees-manager' ); ?></th><th scope="col"><?php esc_html_e( 'Actions', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
			<tbody class="ceam-reorder-list"<?php echo CEAM_Reorder::list_attributes( 'ceam_help_reorder_faqs', 'ceam_help_reorder_faqs', $context, 'ceam-help-reorder-status', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped in CEAM_Reorder. ?>>
			<?php
			foreach ( $faqs as $index => $faq ) :
				$controls = CEAM_Reorder::controls(
					array(
						'post_action'  => 'ceam_help_move_faq',
						'nonce_action' => 'ceam_help_move_faq',
						'item'         => $index,
						'position'     => $index + 1,
						'count'        => count( $faqs ),
						'label'        => $faq['question'],
						'context'      => $context,
					)
				);
				?>
				<tr class="ceam-reorder-item" data-ceam-reorder-id="<?php echo esc_attr( $index ); ?>">
					<td><?php echo $controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls HTML built with escaped values in CEAM_Reorder. ?></td>
					<td><?php echo esc_html( $faq['question'] ); ?></td>
					<td>
						<a class="ceam-reorder-index-link" data-ceam-index-param="ceam_help_edit" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-member-help', 'ceam_help_edit' => $index ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'cosplay-event-attendees-manager' ); ?></a>
						| <a class="ceam-reorder-index-link" data-ceam-index-param="ceam_help_delete" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ceam-member-help', 'ceam_help_delete' => $index ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Delete', 'cosplay-event-attendees-manager' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * The add/edit form. With an edit position in the URL the
	 * form is prefilled with that question and saving updates
	 * it in place, keeping its order, so it has no position
	 * field. Otherwise the form adds a new question at the
	 * actual position chosen, the end of the list by default.
	 *
	 * @param array $faqs The effective FAQ list.
	 * @return void
	 */
	private function render_form( $faqs ) {
		$edit_index = isset( $_GET['ceam_help_edit'] ) ? (int) $_GET['ceam_help_edit'] : -1;
		$editing    = $edit_index >= 0 && isset( $faqs[ $edit_index ] );
		$question   = $editing ? $faqs[ $edit_index ]['question'] : '';
		$answer     = $editing ? $faqs[ $edit_index ]['answer'] : '';
		?>
		<h2><?php echo $editing ? esc_html__( 'Edit question', 'cosplay-event-attendees-manager' ) : esc_html__( 'Add a question', 'cosplay-event-attendees-manager' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_help_save_faq">
			<?php if ( $editing ) : ?>
				<input type="hidden" name="ceam_help_index" value="<?php echo esc_attr( $edit_index ); ?>">
				<?php $context = self::reorder_context( $faqs ); ?>
				<input type="hidden" name="ceam_reorder_context[fingerprint]" value="<?php echo esc_attr( $context['fingerprint'] ); ?>">
			<?php endif; ?>
			<?php wp_nonce_field( 'ceam_help_save_faq' ); ?>
			<table class="form-table">
				<tr><th scope="row"><label for="ceam_help_question"><?php esc_html_e( 'Question', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_help_question" name="ceam_help_question" type="text" value="<?php echo esc_attr( $question ); ?>" class="large-text"></td></tr>
				<tr><th scope="row"><label for="ceam_help_answer"><?php esc_html_e( 'Answer', 'cosplay-event-attendees-manager' ); ?></label></th><td><textarea id="ceam_help_answer" name="ceam_help_answer" rows="6" class="large-text"><?php echo esc_textarea( $answer ); ?></textarea><p class="description"><?php esc_html_e( 'Keep answers short and plain: short sentences, no jargon, one idea per sentence. Simple formatting such as <strong>bold</strong> is allowed.', 'cosplay-event-attendees-manager' ); ?></p></td></tr>
				<?php if ( ! $editing ) : ?>
					<tr><th scope="row"><label for="ceam_help_position"><?php esc_html_e( 'Position', 'cosplay-event-attendees-manager' ); ?></label></th><td><input id="ceam_help_position" name="ceam_reorder_position" type="number" min="1" max="<?php echo esc_attr( count( $faqs ) + 1 ); ?>" step="1" value="<?php echo esc_attr( count( $faqs ) + 1 ); ?>" class="small-text"><p class="description"><?php esc_html_e( '1 is first. Leave the default to put the new question last.', 'cosplay-event-attendees-manager' ); ?></p></td></tr>
				<?php endif; ?>
			</table>
			<p><?php submit_button( $editing ? __( 'Save question', 'cosplay-event-attendees-manager' ) : __( 'Add question', 'cosplay-event-attendees-manager' ), 'primary', 'submit', false ); ?><?php if ( $editing ) : ?> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-member-help' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a><?php endif; ?></p>
		</form>
		<?php
	}

	/**
	 * The delete confirmation for one question.
	 *
	 * Deleting is a two-step action - the list's Delete link
	 * arms this screen, and only the button here commits - in
	 * the Awards screen's confirmation pattern. The copy names
	 * the question being deleted before the administrator
	 * commits.
	 *
	 * @param int   $index List position of the question.
	 * @param array $faq   The question and answer.
	 * @return void
	 */
	private function render_delete_confirm( $index, $faq ) {
		?>
		<h2><?php esc_html_e( 'Delete this question', 'cosplay-event-attendees-manager' ); ?></h2>
		<div class="notice notice-error inline"><p><?php
			// translators: %s: the question text.
			echo esc_html( CEAM_Faults::tag( 'CEAM-HELP-006', sprintf( __( 'Deleting the question "%s" cannot be undone.', 'cosplay-event-attendees-manager' ), $faq['question'] ) ) );
		?></p></div>
		<ul>
			<li><?php esc_html_e( 'It will no longer appear on the Member Help page.', 'cosplay-event-attendees-manager' ); ?></li>
			<li><?php esc_html_e( 'Every other question stays, in the same order.', 'cosplay-event-attendees-manager' ); ?></li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_help_delete_faq">
			<input type="hidden" name="ceam_help_index" value="<?php echo esc_attr( $index ); ?>">
			<?php wp_nonce_field( 'ceam_help_delete_faq_' . $index ); ?>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Yes, delete this question', 'cosplay-event-attendees-manager' ); ?></button> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=ceam-member-help' ) ); ?>"><?php esc_html_e( 'Cancel', 'cosplay-event-attendees-manager' ); ?></a></p>
		</form>
		<?php
	}

	/**
	 * The reset action: shown only while a stored list exists
	 * to clear.
	 *
	 * @param bool $stored Whether the list is a stored one.
	 * @return void
	 */
	private function render_reset( $stored ) {
		if ( ! $stored ) {
			return;
		}
		?>
		<hr>
		<h2><?php esc_html_e( 'Reset', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Reset removes every edit and brings back the original built-in questions, in their original order and wording.', 'cosplay-event-attendees-manager' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ceam_help_reset_faqs">
			<?php wp_nonce_field( 'ceam_help_reset_faqs' ); ?>
			<p><?php submit_button( __( 'Reset to the built-in questions', 'cosplay-event-attendees-manager' ), 'secondary', 'submit', false ); ?></p>
		</form>
		<?php
	}

	// ---------------------------------------------------------------
	// Handlers
	// ---------------------------------------------------------------

	/**
	 * Add a question, or save an edited question in place.
	 *
	 * The two forms on the Member Help screen share this
	 * handler: an index in the post means edit that item (its
	 * place in the order is unchanged); no index means insert
	 * the new question immediately at the posted actual
	 * position, clamped to the list, with the end as the
	 * default for a missing or non-numeric value. Either way
	 * the handler starts from the effective list and saves
	 * the whole list, so the first save stores the built-in
	 * questions too.
	 *
	 * @return void
	 */
	public function handle_save_faq() {
		$this->access( 'ceam_help_save_faq' );
		$question = isset( $_POST['ceam_help_question'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_help_question'] ) ) : '';
		$answer   = isset( $_POST['ceam_help_answer'] ) ? wp_kses_post( wp_unslash( $_POST['ceam_help_answer'] ) ) : '';
		if ( '' === $question || '' === trim( wp_strip_all_tags( $answer ) ) ) {
			$this->redirect( 'faq_invalid' );
		}
		$faqs  = self::get_faqs();
		$index = isset( $_POST['ceam_help_index'] ) ? (int) $_POST['ceam_help_index'] : -1;
		$item  = array( 'question' => $question, 'answer' => $answer );
		if ( $index >= 0 ) {
			// The edit form also names its question by index, so
			// a list reordered after the form was loaded must
			// not let the save land on a different question.
			if ( ! self::reorder_is_current( $faqs ) ) {
				$this->redirect( 'faq_stale' );
			}
			if ( ! isset( $faqs[ $index ] ) ) {
				$this->redirect( 'faq_not_found' );
			}
			$faqs[ $index ] = $item;
		} else {
			$faqs = CEAM_Reorder::insert( $faqs, $item, CEAM_Reorder::posted_position() );
		}
		update_option( self::FAQS_OPTION, array_values( $faqs ) );
		$this->redirect( 'faq_saved' );
	}

	/**
	 * Move a question to an actual position: remove it and
	 * insert it there, so everything between shifts. This is
	 * the position form's endpoint, and is never a swap.
	 *
	 * The posted fingerprint must still match the effective
	 * list, because the question is named by index; a stale
	 * page is refused with a plain notice and nothing is
	 * saved. The whole list is saved, so the first move of
	 * the built-in questions stores them all.
	 *
	 * @return void
	 */
	public function handle_move_faq() {
		$this->access( 'ceam_help_move_faq' );
		$faqs = self::get_faqs();
		if ( ! self::reorder_is_current( $faqs ) ) {
			$this->redirect( 'faq_stale' );
		}
		$indexes = CEAM_Reorder::move( array_keys( $faqs ), CEAM_Reorder::posted_item(), CEAM_Reorder::posted_position() );
		if ( null === $indexes ) {
			$this->redirect( 'faq_not_found' );
		}
		update_option( self::FAQS_OPTION, self::faqs_in_order( $faqs, $indexes ) );
		$this->redirect( 'faq_moved' );
	}

	/**
	 * Save a dragged question order.
	 *
	 * The posted fingerprint must still match the effective
	 * list, and the posted order must be exactly its index
	 * set: same count, no duplicates, nothing missing and
	 * nothing else. Anything stale or mismatched is refused
	 * and the shared script restores the previous order. The
	 * whole list is saved, so the first drag of the built-in
	 * questions stores them all, and the reply carries the
	 * new fingerprint for the next drag or position move.
	 *
	 * @return void
	 */
	public function handle_reorder_faqs() {
		CEAM_Reorder::ajax_access( 'ceam_help_reorder_faqs' );
		$faqs = self::get_faqs();
		if ( ! self::reorder_is_current( $faqs ) ) {
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-HELP-004', __( 'The questions have changed since this page was loaded, so the order was not changed. Please reload the page and try again.', 'cosplay-event-attendees-manager' ) ), 409 );
		}
		$indexes = CEAM_Reorder::valid_order( CEAM_Reorder::posted_order(), array_keys( $faqs ) );
		if ( null === $indexes ) {
			CEAM_Reorder::ajax_error( CEAM_Faults::tag( 'CEAM-HELP-005', __( 'That question order does not match the current list, so the order was not changed. Please reload the page and try again.', 'cosplay-event-attendees-manager' ) ) );
		}
		$ordered = self::faqs_in_order( $faqs, $indexes );
		update_option( self::FAQS_OPTION, $ordered );
		$context = self::reorder_context( $ordered );
		CEAM_Reorder::ajax_success( $context['fingerprint'] );
	}

	/**
	 * Delete one question and save the rest of the list, in
	 * the same order.
	 *
	 * @return void
	 */
	public function handle_delete_faq() {
		$index = isset( $_POST['ceam_help_index'] ) ? (int) $_POST['ceam_help_index'] : -1;
		$this->access( 'ceam_help_delete_faq_' . $index );
		$faqs = self::get_faqs();
		if ( ! isset( $faqs[ $index ] ) ) {
			$this->redirect( 'faq_not_found' );
		}
		unset( $faqs[ $index ] );
		update_option( self::FAQS_OPTION, array_values( $faqs ) );
		$this->redirect( 'faq_deleted' );
	}

	/**
	 * Reset the list: delete the stored option, so the
	 * built-in questions return exactly as shipped.
	 *
	 * @return void
	 */
	public function handle_reset_faqs() {
		$this->access( 'ceam_help_reset_faqs' );
		delete_option( self::FAQS_OPTION );
		$this->redirect( 'faqs_reset' );
	}
}
