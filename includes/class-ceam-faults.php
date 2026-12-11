<?php
/**
 * Fault codes (0.53.0).
 *
 * One central place for the codes shown at the end of
 * failure, warning and refusal messages, for example
 * "[CEAM-EVENT-005]". The register itself - every code
 * with its area, severity, audience, message, condition,
 * source, why, fix and status - is bundled with the
 * plugin at docs/admin-help/ceam-fault-codes.json, beside
 * the admin guide that carries the same register as its
 * chapter 5, and Admin Help reads it from here so the
 * lookup can never drift from the guide quietly.
 *
 * Messages stay where they are in the code, in their
 * existing translation calls: tag() only appends the
 * code. Pure success messages are not coded. The two
 * security codes stay generic on purpose - every
 * permission failure shown is CEAM-GEN-001 and every
 * nonce failure shown is CEAM-GEN-002, whichever screen
 * or check produced it, so a code never tells a prober
 * which check they passed. Two nonce paths show nothing
 * by design and keep their 0.52.2 behaviour: a stale
 * profile-prompt dismissal link is ignored, and a stale
 * member account-closure form redirects home without
 * closing anything; the guide names both.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Faults {

	/**
	 * The one shape a code may take: CEAM-AREA-NNN.
	 *
	 * No version, no date, no severity letter. Areas are
	 * short fixed prefixes and numbers are three digits,
	 * zero padded; see chapter 5 of the admin guide.
	 */
	const CODE_PATTERN = '/^CEAM-[A-Z]+-[0-9]{3}$/';

	/** The bundled register, relative to the plugin folder. */
	const REGISTER_FILE = 'docs/admin-help/ceam-fault-codes.json';

	/**
	 * The register as read from the bundled JSON, cached
	 * for the request. Null until first read; an unreadable
	 * or malformed file caches as an empty register rather
	 * than being retried on every call.
	 *
	 * @var array[]|null Code => register entry.
	 */
	private static $register = null;

	/**
	 * Whether a string is a well-formed fault code.
	 *
	 * Shape only, deliberately: tag() is called on message
	 * paths, including refusal paths, and must not need the
	 * register file to be readable to do its job.
	 *
	 * @param mixed $code Candidate code.
	 * @return bool
	 */
	public static function is_valid_code( $code ) {
		return is_string( $code ) && 1 === preg_match( self::CODE_PATTERN, $code );
	}

	/**
	 * Append a fault code to a message: "message [CODE]".
	 *
	 * Idempotent - a message that already carries this
	 * code in square brackets is returned unchanged, so a
	 * message tagged where it is raised and again where it
	 * is shown still shows the code once. An invalid code
	 * leaves the message exactly as it was: a broken code
	 * must never replace, or hide, the plain English an
	 * administrator needs. Plain text in, plain text out;
	 * escaping stays with the caller, as it was before.
	 *
	 * @param string $code    Fault code, for example
	 *                        'CEAM-EVENT-005'.
	 * @param string $message The message, already translated
	 *                        and with any variable parts
	 *                        filled in.
	 * @return string
	 */
	public static function tag( $code, $message ) {
		$message = (string) $message;
		if ( ! self::is_valid_code( $code ) ) {
			return $message;
		}
		if ( false !== strpos( $message, '[' . $code . ']' ) ) {
			return $message;
		}
		$message = rtrim( $message );
		return '' === $message ? '[' . $code . ']' : $message . ' [' . $code . ']';
	}

	/**
	 * The Admin Help address for one fault code.
	 *
	 * An invalid code goes to Admin Help itself rather than
	 * to a lookup that cannot succeed.
	 *
	 * @param string $code Fault code.
	 * @return string Admin URL, unescaped.
	 */
	public static function url( $code ) {
		$args = array( 'page' => CEAM_Admin_Help::PAGE_SLUG );
		if ( self::is_valid_code( $code ) ) {
			$args['ceam_help_code'] = $code;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The one nonce-failure message, coded CEAM-GEN-002.
	 *
	 * The same generic wording for administrators, AJAX
	 * and members, whichever check failed and why: a stale
	 * page, an expired session, a copied old link or a form
	 * left open too long all read the same, and nothing in
	 * it says which check was reached. Member forms with
	 * a notice mechanism that returned silently before
	 * 0.53.0 show this instead, and still save nothing;
	 * the two no-notice paths named at the top of this
	 * file are unchanged.
	 *
	 * @return string Plain text, code included.
	 */
	public static function nonce_message() {
		return self::tag(
			'CEAM-GEN-002',
			__( 'Your session or this form has expired, so nothing was saved. Reload the page, log in again if needed, and try again.', 'cosplay-event-attendees-manager' )
		);
	}

	/**
	 * Verify an admin nonce, or refuse with CEAM-GEN-002.
	 *
	 * The same verification as WordPress core's
	 * check_admin_referer(): the nonce is read from
	 * $_REQUEST under $query_arg, or under '_wpnonce' when
	 * no argument is named, and verified against $action
	 * with wp_verify_nonce(). Nothing is verified more
	 * loosely, and no extra condition is added. Only the
	 * refusal differs: instead of core's expired-link
	 * screen, the administrator gets the coded generic
	 * message with a 403, so the report they send carries
	 * the code.
	 *
	 * @param string|int  $action    Nonce action.
	 * @param string|bool $query_arg Request argument holding
	 *                               the nonce, or false for
	 *                               '_wpnonce'.
	 * @return bool True when the nonce verifies; a failure
	 *              does not return.
	 */
	public static function check_admin_referer( $action, $query_arg = false ) {
		$result = self::verify_request_nonce( $action, $query_arg ? $query_arg : '_wpnonce' );
		/** Core fires this after verifying; keep firing it. */
		do_action( 'check_admin_referer', $action, $result );
		if ( ! $result ) {
			wp_die(
				esc_html( self::nonce_message() ),
				esc_html__( 'Cosplay Event Attendees Manager', 'cosplay-event-attendees-manager' ),
				array( 'response' => 403 )
			);
		}
		return true;
	}

	/**
	 * Verify an AJAX nonce, or refuse with CEAM-GEN-002.
	 *
	 * The same verification as WordPress core's
	 * check_ajax_referer(): the nonce is read from
	 * $_REQUEST under $query_arg when one is named, and
	 * otherwise under '_ajax_nonce' when that is present
	 * and '_wpnonce' when it is not - which is the order
	 * core uses, and the shared reorder script sends
	 * '_ajax_nonce'. A failure answers 403 with the coded
	 * generic message in the 'message' field the plugin's
	 * scripts already read from a failed request
	 * (responseJSON.data.message, so the previous order is
	 * restored and the coded message is what is shown),
	 * and the code again as its own 'code' field, so no
	 * script has to parse it out of the text.
	 *
	 * @param string|int  $action    Nonce action.
	 * @param string|bool $query_arg Request argument holding
	 *                               the nonce, or false for
	 *                               core's own order.
	 * @return bool True when the nonce verifies; a failure
	 *              does not return.
	 */
	public static function check_ajax_referer( $action, $query_arg = false ) {
		if ( ! $query_arg ) {
			$query_arg = isset( $_REQUEST['_ajax_nonce'] ) ? '_ajax_nonce' : '_wpnonce'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce verification.
		}
		$result = self::verify_request_nonce( $action, $query_arg );
		/** Core fires this after verifying; keep firing it. */
		do_action( 'check_ajax_referer', $action, $result );
		if ( ! $result ) {
			wp_send_json_error(
				array(
					'message' => self::nonce_message(),
					'code'    => 'CEAM-GEN-002',
				),
				403
			);
		}
		return true;
	}

	/**
	 * Verify the nonce in one request argument.
	 *
	 * A missing argument, or one that is not a plain string
	 * (an array sent where a nonce belongs), is a failure,
	 * never a warning and never a pass.
	 *
	 * @param string|int $action    Nonce action.
	 * @param string     $query_arg Request argument.
	 * @return bool
	 */
	private static function verify_request_nonce( $action, $query_arg ) {
		if ( ! isset( $_REQUEST[ $query_arg ] ) || ! is_string( $_REQUEST[ $query_arg ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce verification.
			return false;
		}
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST[ $query_arg ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce verification.
		return false !== wp_verify_nonce( $nonce, $action );
	}

	/**
	 * The whole bundled register, in register order.
	 *
	 * Read once per request and cached. Only well-formed
	 * entries are kept - a code of the right shape, once -
	 * and every field is kept as plain text, because Admin
	 * Help prints them escaped and nothing here is markup.
	 * An unreadable file is an empty register: Admin Help
	 * says so plainly, and message paths, which never read
	 * the register, are unaffected.
	 *
	 * @return array[] Code => entry, each with 'code',
	 *                 'area', 'severity', 'audience',
	 *                 'message', 'condition',
	 *                 'source_file', 'why', 'fix' and
	 *                 'status'.
	 */
	public static function register() {
		if ( null !== self::$register ) {
			return self::$register;
		}
		self::$register = array();
		$path           = CEAM_PATH . self::REGISTER_FILE;
		if ( ! is_readable( $path ) ) {
			return self::$register;
		}
		$decoded = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file bundled with the plugin, not a remote address.
		if ( ! is_array( $decoded ) || ! isset( $decoded['codes'] ) || ! is_array( $decoded['codes'] ) ) {
			return self::$register;
		}
		$fields = array( 'code', 'area', 'severity', 'audience', 'message', 'condition', 'source_file', 'why', 'fix', 'status' );
		foreach ( $decoded['codes'] as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['code'] ) || ! self::is_valid_code( $entry['code'] ) || isset( self::$register[ $entry['code'] ] ) ) {
				continue;
			}
			$clean = array();
			foreach ( $fields as $field ) {
				$clean[ $field ] = isset( $entry[ $field ] ) && is_scalar( $entry[ $field ] ) ? (string) $entry[ $field ] : '';
			}
			self::$register[ $clean['code'] ] = $clean;
		}
		return self::$register;
	}

	/**
	 * One register entry, or null when there is no such code.
	 *
	 * @param string $code Fault code.
	 * @return array|null
	 */
	public static function get( $code ) {
		if ( ! self::is_valid_code( $code ) ) {
			return null;
		}
		$register = self::register();
		return isset( $register[ $code ] ) ? $register[ $code ] : null;
	}
}
