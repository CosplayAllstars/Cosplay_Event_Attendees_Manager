<?php
/**
 * Registration questions (0.92.0).
 *
 * Questions an applicant answers while creating their
 * account, so a pending approval is never judged on a
 * name and an email alone. Simon's ruling, 22 December
 * 2026, after an unrecognised signup arrived with no
 * context at all: a short set of questions at the door,
 * the answers in front of the approver.
 *
 * The site has no signup form of its own: the Join page
 * links to the WordPress core registration form
 * (/wp-login.php?action=register), so the questions
 * ride that form through its standard hooks and there
 * is no second form to maintain. register_form prints
 * the fields, registration_errors validates them, and
 * user_register stores the answers. Nothing here needs
 * JavaScript: the form works exactly as core prints it.
 *
 * The questions live in one option, ceam_signup_questions:
 * five slots, each with a switch, the question wording,
 * a type (short text, long text or a dropdown list), the
 * dropdown choices and a required flag. They are edited
 * on the Registration tab of Settings (group
 * ceam_settings_registration), where CEAM_Admin registers
 * the option with this class's sanitiser. Reading the
 * setting never writes it: questions() and slots() merge
 * the stored row over the defaults in memory only.
 *
 * The defaults are the agreed starter set: why do you
 * want to join (long text, required), how did you hear
 * about us (a dropdown, so the answers can be counted),
 * and do you know anyone in the group already (short
 * text, optional). Slots four and five start switched
 * off and empty, ready to be worded on the tab.
 *
 * Answers are stored as one user meta row,
 * ceam_signup_answers: a list of question and answer
 * pairs, in slot order, where the question text is a
 * snapshot of the wording as it stood when the person
 * registered. Rewording a question later never rewrites
 * what an earlier applicant was actually asked. The
 * answers are administrator only. They are shown on the
 * Member onboarding pending screen and on the member's
 * admin record, and nowhere else: never on a public or
 * member facing page.
 *
 * They also reach the administrator one more way, added
 * on Simon's instruction during this build: appended to
 * the WordPress core "New user registration on your
 * site" email, the notification core sends the site
 * admin about every new account (CEAM sends no
 * registration email of its own; CEAM_Mail covers
 * membership decisions only). The append happens in
 * add_answers_to_notification_email(), which is hooked
 * to both of core's new user notification filters and
 * adds the section only when the email's recipient is
 * the site admin address, so the new user's own welcome
 * email can never carry the answers. Accounts with no
 * answers leave the core email byte for byte untouched.
 *
 * The form carries a hidden marker field,
 * ceam_signup_questions=1, and answers are stored only
 * when it is present, so accounts created in the admin,
 * by import or from the command line are never given
 * empty answer rows. Validation is deliberately not
 * gated on the marker: registration_errors is the core
 * form's own check, and a required question must hold
 * for every submission through that form.
 *
 * Length caps are structural, not settings: 200
 * characters for a short text or dropdown answer, 1000
 * for a long text answer. Validation refuses more, and
 * the store truncates as a backstop, so an answer can
 * never arrive longer than the approver should have to
 * read.
 *
 * No database change: one option and one user meta key.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Signup_Questions {

	/** The option holding the five question slots. */
	const OPTION = 'ceam_signup_questions';

	/** The user meta key holding one applicant's answers. */
	const ANSWERS_META = 'ceam_signup_answers';

	/** How many question slots the setting carries. */
	const SLOT_COUNT = 5;

	/** Character cap for short text and dropdown answers. */
	const TEXT_MAX = 200;

	/** Character cap for long text answers. */
	const TEXTAREA_MAX = 1000;

	/** The question types the form can print. */
	const TYPES = array( 'text', 'textarea', 'select' );

	/**
	 * Hook the registration form, its validation, the
	 * answer store and nothing else. The Settings tab is
	 * rendered by render_settings_fields(), which
	 * CEAM_Admin calls from its Registration tab branch;
	 * the option itself is registered by CEAM_Admin with
	 * every other setting, in this class's sanitiser.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'register_form', array( __CLASS__, 'render_form_fields' ) );
		add_filter( 'registration_errors', array( __CLASS__, 'validate_answers' ), 10, 3 );
		// Priority 20, after CEAM_Onboarding's flag at the
		// default priority: the two writes are independent
		// user meta rows, but the answers landing after the
		// pending flag keeps the order easy to follow.
		add_action( 'user_register', array( __CLASS__, 'save_answers' ), 20 );
		// The answers also ride the core admin notification
		// of a new registration. Current core filters that
		// email through wp_new_user_notification_email_admin
		// and the new user's own welcome email through
		// wp_new_user_notification_email (the split dates
		// from WordPress 4.9.0; before it, the one filter
		// covered the admin email). Both are hooked to the
		// same method, which appends only when the email is
		// addressed to the site admin, so the answers can
		// only ever reach the admin's copy, on any core.
		add_filter( 'wp_new_user_notification_email_admin', array( __CLASS__, 'add_answers_to_notification_email' ), 10, 3 );
		add_filter( 'wp_new_user_notification_email', array( __CLASS__, 'add_answers_to_notification_email' ), 10, 3 );
	}

	/**
	 * The starter set, exactly as agreed: three questions
	 * switched on and two empty slots switched off. These
	 * are also the registered defaults, so a site where
	 * the Registration tab was never opened asks the
	 * starter set.
	 *
	 * @return array Five slots, each with enabled, question, type, choices and required.
	 */
	public static function defaults() {
		return array(
			array(
				'enabled'  => true,
				'question' => 'Why do you want to join Cosplay Allstars?',
				'type'     => 'textarea',
				'choices'  => '',
				'required' => true,
			),
			array(
				'enabled'  => true,
				'question' => 'How did you hear about us?',
				'type'     => 'select',
				'choices'  => "At an event\nInstagram\nFacebook\nFrom a member of the group\nGoogle or a web search\nOther",
				'required' => false,
			),
			array(
				'enabled'  => true,
				'question' => 'Do you know anyone in the group already? If so, who?',
				'type'     => 'text',
				'choices'  => '',
				'required' => false,
			),
			array(
				'enabled'  => false,
				'question' => '',
				'type'     => 'text',
				'choices'  => '',
				'required' => false,
			),
			array(
				'enabled'  => false,
				'question' => '',
				'type'     => 'text',
				'choices'  => '',
				'required' => false,
			),
		);
	}

	/**
	 * Every slot, saved values merged over the defaults,
	 * in slot order and keyed by slot index. The merge
	 * happens in memory: reading never writes the option.
	 *
	 * @return array Five slots, keys 0 to 4.
	 */
	public static function slots() {
		$stored = get_option( self::OPTION, null );
		if ( ! is_array( $stored ) ) {
			return self::defaults();
		}
		return self::sanitize_questions( $stored );
	}

	/**
	 * The questions the registration form asks: the
	 * switched on slots with wording, in slot order,
	 * keyed by their stable slot index (the index is part
	 * of each field's name, so it must survive filtering).
	 * A switched on slot with no wording is not a
	 * question and is never printed, validated or stored.
	 *
	 * @return array Slot index to slot.
	 */
	public static function questions() {
		$questions = array();
		foreach ( self::slots() as $index => $slot ) {
			if ( $slot['enabled'] && '' !== $slot['question'] ) {
				$questions[ $index ] = $slot;
			}
		}
		return $questions;
	}

	/**
	 * Keep a submitted or stored questions value to the
	 * five slot shape. Registered as the option's
	 * sanitize callback, and used by slots() so a stored
	 * row is read through the same rules it was written
	 * by. A key a slot does not carry falls back to that
	 * slot's default, so a partial row can never produce
	 * a half shaped slot.
	 *
	 * @param mixed $value Submitted or stored value.
	 * @return array Five sanitised slots.
	 */
	public static function sanitize_questions( $value ) {
		$defaults = self::defaults();
		$slots    = array();
		for ( $index = 0; $index < self::SLOT_COUNT; $index++ ) {
			$raw     = is_array( $value ) && isset( $value[ $index ] ) && is_array( $value[ $index ] ) ? $value[ $index ] : array();
			$default = $defaults[ $index ];
			$slot    = array(
				'enabled'  => array_key_exists( 'enabled', $raw ) ? ! empty( $raw['enabled'] ) : $default['enabled'],
				'question' => array_key_exists( 'question', $raw ) ? sanitize_text_field( (string) $raw['question'] ) : $default['question'],
				'type'     => array_key_exists( 'type', $raw ) ? (string) $raw['type'] : $default['type'],
				'choices'  => array_key_exists( 'choices', $raw ) ? self::sanitize_choices( $raw['choices'] ) : $default['choices'],
				'required' => array_key_exists( 'required', $raw ) ? ! empty( $raw['required'] ) : $default['required'],
			);
			if ( ! in_array( $slot['type'], self::TYPES, true ) ) {
				$slot['type'] = 'text';
			}
			$slots[ $index ] = $slot;
		}
		return $slots;
	}

	/**
	 * Keep a choices value to one clean choice per line:
	 * each line trimmed and run through the text field
	 * sanitiser, empty lines dropped, the survivors
	 * rejoined with newlines for storage.
	 *
	 * @param mixed $value Submitted or stored choices.
	 * @return string
	 */
	private static function sanitize_choices( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$choices = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $line ) {
			$line = sanitize_text_field( $line );
			if ( '' !== $line ) {
				$choices[] = $line;
			}
		}
		return implode( "\n", $choices );
	}

	/**
	 * One slot's dropdown choices as a list.
	 *
	 * @param array $slot A slot from slots() or questions().
	 * @return array Choice strings, in order.
	 */
	public static function choices_list( $slot ) {
		if ( ! isset( $slot['choices'] ) || '' === $slot['choices'] ) {
			return array();
		}
		return explode( "\n", $slot['choices'] );
	}

	/**
	 * The character cap for one slot's type.
	 *
	 * @param array $slot A slot from slots() or questions().
	 * @return int
	 */
	private static function answer_cap( $slot ) {
		return isset( $slot['type'] ) && 'textarea' === $slot['type'] ? self::TEXTAREA_MAX : self::TEXT_MAX;
	}

	/**
	 * Sanitise one answer by its question's type, and
	 * hold it to the type's cap. Validation refuses an
	 * over long answer before an account exists, so the
	 * truncation here is only a backstop for a store
	 * reached any other way.
	 *
	 * @param array  $slot  A slot from slots() or questions().
	 * @param string $value The raw answer.
	 * @return string
	 */
	private static function sanitize_answer( $slot, $value ) {
		$clean = isset( $slot['type'] ) && 'textarea' === $slot['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
		$cap   = self::answer_cap( $slot );
		if ( self::answer_length( $clean ) > $cap ) {
			$clean = function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, $cap ) : substr( $clean, 0, $cap );
		}
		return $clean;
	}

	/**
	 * Character count, multibyte aware where available.
	 *
	 * @param string $value The text to measure.
	 * @return int
	 */
	private static function answer_length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
	}

	/**
	 * One field's submitted value in this request, as a
	 * string, or null when the field was not submitted
	 * (or was submitted as an array, which no field here
	 * ever is).
	 *
	 * @param int $index Slot index.
	 * @return string|null
	 */
	private static function raw_posted_answer( $index ) {
		if ( ! isset( $_POST[ 'ceam_q_' . $index ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the core registration form carries no nonce for these fields; values are sanitised before any use.
			return null;
		}
		$raw = wp_unslash( $_POST[ 'ceam_q_' . $index ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
		return is_string( $raw ) ? $raw : null;
	}

	/**
	 * Print the enabled questions inside the core
	 * registration form, in core's own markup shape: a
	 * paragraph holding a label, a line break and the
	 * field. Values are repopulated from the submitted
	 * request, so a registration core refuses for another
	 * reason does not cost the applicant their answers.
	 *
	 * @return void
	 */
	public static function render_form_fields() {
		$questions = self::questions();
		if ( ! $questions ) {
			return;
		}
		?>
		<input type="hidden" name="ceam_signup_questions" value="1">
		<?php foreach ( $questions as $index => $slot ) : ?>
			<?php
			$field_id = 'ceam_q_' . $index;
			$posted   = self::raw_posted_answer( $index );
			$value    = null === $posted ? '' : self::sanitize_answer( $slot, $posted );
			$label    = $slot['question'] . ( $slot['required'] ? ' ' . __( '(required)', 'cosplay-event-attendees-manager' ) : '' );
			?>
			<p>
				<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $label ); ?><br>
				<?php if ( 'textarea' === $slot['type'] ) : ?>
					<textarea name="<?php echo esc_attr( $field_id ); ?>" id="<?php echo esc_attr( $field_id ); ?>" class="input" rows="4" cols="30"><?php echo esc_textarea( $value ); ?></textarea>
				<?php elseif ( 'select' === $slot['type'] ) : ?>
					<select name="<?php echo esc_attr( $field_id ); ?>" id="<?php echo esc_attr( $field_id ); ?>" class="input">
						<option value=""><?php esc_html_e( 'Please choose', 'cosplay-event-attendees-manager' ); ?></option>
						<?php foreach ( self::choices_list( $slot ) as $choice ) : ?>
							<option value="<?php echo esc_attr( $choice ); ?>"<?php selected( $value, $choice ); ?>><?php echo esc_html( $choice ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php else : ?>
					<input type="text" name="<?php echo esc_attr( $field_id ); ?>" id="<?php echo esc_attr( $field_id ); ?>" class="input" value="<?php echo esc_attr( $value ); ?>">
				<?php endif; ?>
				</label>
			</p>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Validate the answers with the rest of the core
	 * form's checks: a required question left unanswered,
	 * a dropdown answer that is not one of its choices,
	 * and any answer over its type's cap each add an
	 * error naming the question. The wording is member
	 * facing, so it carries no plugin name: the question
	 * text itself says what is missing.
	 *
	 * @param WP_Error $errors               Errors collected so far.
	 * @param string   $sanitized_user_login The submitted username.
	 * @param string   $user_email           The submitted email.
	 * @return WP_Error
	 */
	public static function validate_answers( $errors, $sanitized_user_login = '', $user_email = '' ) {
		foreach ( self::questions() as $index => $slot ) {
			$posted = self::raw_posted_answer( $index );
			$value  = null === $posted ? '' : self::sanitize_answer( $slot, $posted );
			if ( '' === $value ) {
				if ( $slot['required'] ) {
					/* translators: %s: the registration question that was not answered. */
					$errors->add( 'ceam_signup_answer_required', sprintf( __( 'Please answer: %s', 'cosplay-event-attendees-manager' ), $slot['question'] ) );
				}
				continue;
			}
			if ( self::answer_length( $posted ) > self::answer_cap( $slot ) ) {
				/* translators: %s: the registration question whose answer is too long. */
				$errors->add( 'ceam_signup_answer_too_long', sprintf( __( 'Please shorten your answer to: %s', 'cosplay-event-attendees-manager' ), $slot['question'] ) );
				continue;
			}
			if ( 'select' === $slot['type'] && ! in_array( $value, self::choices_list( $slot ), true ) ) {
				/* translators: %s: the registration question whose answer is not one of its choices. */
				$errors->add( 'ceam_signup_answer_not_a_choice', sprintf( __( 'Please choose an answer from the list for: %s', 'cosplay-event-attendees-manager' ), $slot['question'] ) );
			}
		}
		return $errors;
	}

	/**
	 * Store a new account's answers, on user_register.
	 * Only a request that carried the form's marker is a
	 * registration through the form, so accounts created
	 * any other way store nothing. Each entry snapshots
	 * the question wording as asked, with the answer
	 * sanitised by its type, in slot order, for the
	 * questions that were printed: the enabled set at
	 * submission time, nothing else.
	 *
	 * @param int $user_id New user ID.
	 * @return void
	 */
	public static function save_answers( $user_id ) {
		if ( ! isset( $_POST['ceam_signup_questions'] ) || '1' !== (string) wp_unslash( $_POST['ceam_signup_questions'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- marker check only; the core registration form carries no nonce for these fields.
			return;
		}
		$answers = array();
		foreach ( self::questions() as $index => $slot ) {
			$posted    = self::raw_posted_answer( $index );
			$answers[] = array(
				'question' => $slot['question'],
				'answer'   => null === $posted ? '' : self::sanitize_answer( $slot, $posted ),
			);
		}
		if ( $answers ) {
			update_user_meta( $user_id, self::ANSWERS_META, $answers );
		}
	}

	/**
	 * Append the signup answers to the core new user
	 * notification email, when that email is the one
	 * addressed to the site admin.
	 *
	 * Core sends two emails about a new account and
	 * filters each separately (the split dates from
	 * WordPress 4.9.0, verified against the WordPress
	 * developer reference for both hooks):
	 * wp_new_user_notification_email_admin filters the
	 * admin's "New user registration on your site" email,
	 * whose recipient is the site admin address, and
	 * wp_new_user_notification_email filters the new
	 * user's own welcome email, whose recipient is the
	 * user. This method is hooked to both and is the
	 * belt and braces: whatever path an email arrives
	 * by, the section is added only when its recipient
	 * is exactly the site admin address, and every other
	 * email, the user's welcome email above all, is
	 * returned untouched. Subject, headers and the core
	 * body are never altered: the section is appended to
	 * the end of the message, a "Signup answers:" heading
	 * and one question and answer block per stored pair,
	 * in the stored order. A user with no stored answers
	 * (an admin created or imported account) leaves the
	 * email byte for byte the core email.
	 *
	 * The timing holds because the answers are saved on
	 * user_register, which fires inside user creation,
	 * and wp_new_user_notification() runs after creation
	 * in the registration flow, so the meta is already
	 * stored when either filter is applied.
	 *
	 * @param array   $email   The email parts: to, subject, message, headers.
	 * @param WP_User $user    The new user.
	 * @param string  $blogname The site title.
	 * @return array The email parts, with the answers appended when they belong.
	 */
	public static function add_answers_to_notification_email( $email, $user, $blogname = '' ) {
		if ( ! is_array( $email ) || ! isset( $email['to'], $email['message'] ) || ! $user || ! isset( $user->ID ) ) {
			return $email;
		}
		if ( (string) $email['to'] !== (string) get_option( 'admin_email' ) ) {
			return $email;
		}
		$answers = self::answers_for_user( $user->ID );
		if ( ! $answers ) {
			return $email;
		}
		$section = "\r\n" . __( 'Signup answers:', 'cosplay-event-attendees-manager' ) . "\r\n\r\n";
		foreach ( $answers as $answer ) {
			$section .= $answer['question'] . "\r\n" . ( '' !== $answer['answer'] ? $answer['answer'] : __( 'No answer given.', 'cosplay-event-attendees-manager' ) ) . "\r\n\r\n";
		}
		$email['message'] .= $section;
		return $email;
	}

	/**
	 * One user's stored signup answers, for the admin
	 * screens that show them: the Member onboarding
	 * pending list and the member's admin record. An
	 * empty list means the account gave no answers (it
	 * was created in the admin, imported, or registered
	 * before the questions existed), and the screens
	 * show nothing extra for it.
	 *
	 * @param int $user_id User ID.
	 * @return array List of question and answer pairs.
	 */
	public static function answers_for_user( $user_id ) {
		$stored = get_user_meta( $user_id, self::ANSWERS_META, true );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$answers = array();
		foreach ( $stored as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$answers[] = array(
				'question' => isset( $entry['question'] ) ? (string) $entry['question'] : '',
				'answer'   => isset( $entry['answer'] ) ? (string) $entry['answer'] : '',
			);
		}
		return $answers;
	}

	/**
	 * Render the Registration tab's fields, called by
	 * CEAM_Admin from its Registration tab branch, inside
	 * that tab's own form: the five slots, each with its
	 * switch, wording, type, choices and required flag.
	 * The values shown are the saved slots merged over
	 * the defaults, so a tab never opened still shows the
	 * starter set it is actually asking.
	 *
	 * @return void
	 */
	public static function render_settings_fields() {
		$slots = self::slots();
		$types = array(
			'text'     => __( 'Short text', 'cosplay-event-attendees-manager' ),
			'textarea' => __( 'Long text', 'cosplay-event-attendees-manager' ),
			'select'   => __( 'Dropdown list', 'cosplay-event-attendees-manager' ),
		);
		?>
		<div class="ceam-settings-grid">
			<section class="ceam-settings-panel ceam-settings-panel-wide">
				<h2><?php esc_html_e( 'Registration questions', 'cosplay-event-attendees-manager' ); ?></h2>
				<p><?php esc_html_e( 'These questions appear on the account registration form, the standard WordPress form the Join page links to. Applicants answer them before their account reaches the pending approvals list, and their answers are shown there, and on their member record, so an approval is never judged on a name and an email alone. The answers are for administrators only: they are never shown on the site or to other members.', 'cosplay-event-attendees-manager' ); ?></p>
				<p><?php esc_html_e( 'There are five question slots. Tick Use to switch a question on, write its wording, choose its type and tick Required if an applicant must answer it before their account is created. A switched on slot with no wording asks nothing. Changes take effect on the registration form as soon as this tab is saved; answers already given keep the wording they were asked, exactly as it stood.', 'cosplay-event-attendees-manager' ); ?></p>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Slot', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Use', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Question', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Type', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Choices', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Required', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $slots as $index => $slot ) : ?>
						<?php $base = self::OPTION . '[' . $index . ']'; ?>
						<tr>
							<td><strong><?php echo esc_html( sprintf( /* translators: %d: question slot number. */ __( 'Question %d', 'cosplay-event-attendees-manager' ), $index + 1 ) ); ?></strong></td>
							<td>
								<input type="hidden" name="<?php echo esc_attr( $base . '[enabled]' ); ?>" value="0">
								<label><input type="checkbox" id="<?php echo esc_attr( self::OPTION . '_' . $index . '_enabled' ); ?>" name="<?php echo esc_attr( $base . '[enabled]' ); ?>" value="1"<?php checked( $slot['enabled'] ); ?>> <?php esc_html_e( 'Use', 'cosplay-event-attendees-manager' ); ?></label>
							</td>
							<td>
								<label class="screen-reader-text" for="<?php echo esc_attr( self::OPTION . '_' . $index . '_question' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: question slot number. */ __( 'Question %d wording', 'cosplay-event-attendees-manager' ), $index + 1 ) ); ?></label>
								<input type="text" class="large-text" id="<?php echo esc_attr( self::OPTION . '_' . $index . '_question' ); ?>" name="<?php echo esc_attr( $base . '[question]' ); ?>" value="<?php echo esc_attr( $slot['question'] ); ?>">
							</td>
							<td>
								<label class="screen-reader-text" for="<?php echo esc_attr( self::OPTION . '_' . $index . '_type' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: question slot number. */ __( 'Question %d type', 'cosplay-event-attendees-manager' ), $index + 1 ) ); ?></label>
								<select id="<?php echo esc_attr( self::OPTION . '_' . $index . '_type' ); ?>" name="<?php echo esc_attr( $base . '[type]' ); ?>">
									<?php foreach ( $types as $type => $type_label ) : ?>
										<option value="<?php echo esc_attr( $type ); ?>"<?php selected( $slot['type'], $type ); ?>><?php echo esc_html( $type_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td>
								<label class="screen-reader-text" for="<?php echo esc_attr( self::OPTION . '_' . $index . '_choices' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: question slot number. */ __( 'Question %d choices', 'cosplay-event-attendees-manager' ), $index + 1 ) ); ?></label>
								<textarea class="large-text" id="<?php echo esc_attr( self::OPTION . '_' . $index . '_choices' ); ?>" name="<?php echo esc_attr( $base . '[choices]' ); ?>" rows="6"><?php echo esc_textarea( $slot['choices'] ); ?></textarea>
							</td>
							<td>
								<input type="hidden" name="<?php echo esc_attr( $base . '[required]' ); ?>" value="0">
								<label><input type="checkbox" id="<?php echo esc_attr( self::OPTION . '_' . $index . '_required' ); ?>" name="<?php echo esc_attr( $base . '[required]' ); ?>" value="1"<?php checked( $slot['required'] ); ?>> <?php esc_html_e( 'Required', 'cosplay-event-attendees-manager' ); ?></label>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Choices: one choice per line, used only by the dropdown list type. Short text answers are held to 200 characters and long text answers to 1000; the form refuses longer answers and asks the applicant to shorten them.', 'cosplay-event-attendees-manager' ); ?></p>
			</section>
		</div>
		<?php
	}
}
