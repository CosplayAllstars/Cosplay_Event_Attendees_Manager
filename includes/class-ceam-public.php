<?php
/**
 * Public-facing event registration component.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Public {

	/**
	 * The published page carrying [ceam_events_public], cached
	 * for this request (0.50.0). False means "not looked up
	 * yet"; null means "looked up, there is none".
	 *
	 * @var WP_Post|null|false
	 */
	private static $events_public_page = false;

	/**
	 * Public events resolved by slug this request (0.50.0),
	 * slug => event row or null. Nulls are cached too, so an
	 * unknown slug is only queried once however many hooks
	 * ask about it.
	 *
	 * @var array
	 */
	private static $resolved_public_events = array();

	/**
	 * Whether this request was handed back to a real child
	 * page of the events page (0.50.0). The slug can still
	 * be sitting in the raw GET parameters then, and nothing
	 * may pick it up again and 404 the real page.
	 *
	 * @var bool
	 */
	private static $real_child_page_protected = false;

	/**
	 * Register public hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_shortcode( 'ceam_event_registration', array( $this, 'render_registration' ) );
		add_shortcode( 'ceam_events_public', array( $this, 'render_events_public' ) );
		add_shortcode( 'ceam_events_upcoming', array( $this, 'render_events_upcoming' ) );
		add_shortcode( 'ceam_events_by_month', array( $this, 'render_events_by_month' ) );
		add_action( 'init', array( $this, 'handle_registration' ) );
		add_action( 'init', array( $this, 'handle_event_vote' ) );
		add_action( 'wp_ajax_ceam_submit_registration', array( $this, 'handle_registration_ajax' ) );
		// 0.50.0: each public event gets its own page under
		// the events page. 0.50.1: the stored-rule check runs
		// on wp_loaded, not init - core defers a flush asked
		// for before wp_loaded, so the old one-time flush could
		// be stamped done without ever being stored (see
		// maybe_flush_event_rewrite_rules()). By wp_loaded the
		// event and member directory rules are both registered
		// on this request, and priority 20 also sits after any
		// flush core itself deferred to wp_loaded.
		add_action( 'init', array( $this, 'register_event_rewrite_rules' ) );
		add_action( 'wp_loaded', array( $this, 'maybe_flush_event_rewrite_rules' ), 20 );
		add_filter( 'query_vars', array( $this, 'add_event_query_var' ) );
		add_filter( 'request', array( $this, 'protect_real_child_pages' ) );
		add_action( 'template_redirect', array( $this, 'handle_public_event_request' ) );
		add_filter( 'document_title_parts', array( $this, 'public_event_title_parts' ) );
	}

	/**
	 * The published page carrying [ceam_events_public]
	 * (0.50.0), or null when no published page carries it.
	 *
	 * Found by content, lowest ID first - the same lookup
	 * the member directory and CEAM_Login_Box use, so the
	 * events page keeps working if it is renamed and no
	 * slug is hard-coded here. Cached for the request: the
	 * rewrite rule, the request filter and every event link
	 * all ask for it.
	 *
	 * @return WP_Post|null
	 */
	private static function get_events_public_page() {
		if ( false !== self::$events_public_page ) {
			return self::$events_public_page;
		}
		global $wpdb;
		$like    = '%' . $wpdb->esc_like( '[ceam_events_public' ) . '%';
		$page_id = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
			$like
		) );
		self::$events_public_page = $page_id ? get_post( $page_id ) : null;
		return self::$events_public_page;
	}

	/**
	 * URL of the public events page (0.50.0).
	 *
	 * When no published page carries the shortcode the
	 * shortcode can still be rendering somewhere (a draft
	 * preview, say), so the current page is the fallback
	 * base and the home page the last resort; no rewrite
	 * rule is registered in that state, so event links take
	 * the query form.
	 *
	 * @return string
	 */
	private static function get_events_public_url() {
		$page = self::get_events_public_page();
		if ( $page ) {
			$url = get_permalink( $page->ID );
			if ( $url ) {
				return $url;
			}
		}
		$current = get_permalink();
		return $current ? $current : home_url( '/' );
	}

	/**
	 * URL of one public event's own page (0.50.0).
	 *
	 * The pretty form, /events/<slug>/ under wherever the
	 * events page lives, when that page is found and the
	 * site uses pretty permalinks; otherwise the
	 * ?ceam_event_slug=<slug> query form, which the
	 * shortcode reads either way.
	 *
	 * @param object $event Event row.
	 * @return string
	 */
	public static function get_public_event_url( $event ) {
		$base = self::get_events_public_url();
		$slug = isset( $event->slug ) ? trim( (string) $event->slug ) : '';
		if ( '' === $slug ) {
			return $base;
		}
		if ( self::get_events_public_page() && '' !== get_option( 'permalink_structure' ) ) {
			return trailingslashit( $base ) . rawurlencode( $slug ) . '/';
		}
		return add_query_arg( 'ceam_event_slug', $slug, $base );
	}

	/**
	 * The exact pretty event-URL rule this site should store
	 * (0.50.1), or null when there should be none.
	 *
	 * One builder for registering the rule and for checking
	 * the stored rule set, so the check can never look for a
	 * different pattern or target from the one registration
	 * writes. The rule is built from the events page's full
	 * path (get_page_uri()), not just its own slug, so an
	 * events page nested under a parent still routes, and
	 * the path is preg_quoted before it goes into the
	 * pattern. Null on plain permalinks, where path rules
	 * cannot apply, while no published page carries the
	 * shortcode, or while that page has no path.
	 *
	 * @return array|null Pattern and target, or null.
	 */
	private static function expected_event_rewrite_rule() {
		if ( '' === get_option( 'permalink_structure' ) ) {
			return null;
		}
		$page = self::get_events_public_page();
		if ( ! $page ) {
			return null;
		}
		$path = trim( (string) get_page_uri( $page ), '/' );
		if ( '' === $path ) {
			return null;
		}
		return array(
			'pattern' => '^' . preg_quote( $path, '/' ) . '/([^/]+)/?$',
			'target'  => 'index.php?pagename=' . $path . '&ceam_event_slug=$matches[1]',
		);
	}

	/**
	 * Register the pretty event-URL rewrite rule (0.50.0).
	 *
	 * <events page path>/<slug>/ resolves to the events
	 * page with the ceam_event_slug query var. The rule sits
	 * at the top, like the member directory's; a real child
	 * page of the events page is handed back to WordPress by
	 * protect_real_child_pages() below, so the top rule
	 * never hijacks one.
	 *
	 * @return void
	 */
	public function register_event_rewrite_rules() {
		$rule = self::expected_event_rewrite_rule();
		if ( ! $rule ) {
			return;
		}
		add_rewrite_rule( $rule['pattern'], $rule['target'], 'top' );
	}

	/**
	 * Whether the stored rewrite rules carry a rule exactly
	 * (0.50.1): same pattern, same target.
	 *
	 * The rewrite_rules option is autoloaded, so this is an
	 * in-memory array lookup, not a query. Anything that is
	 * not an array - false while the option has never been
	 * stored, an empty string while core has cleared it -
	 * simply does not carry the rule.
	 *
	 * @param array $rule Expected pattern and target.
	 * @return bool
	 */
	private static function stored_rewrite_rules_carry( $rule ) {
		$stored = get_option( 'rewrite_rules' );
		return is_array( $stored ) && isset( $stored[ $rule['pattern'] ] ) && $rule['target'] === $stored[ $rule['pattern'] ];
	}

	/**
	 * Make sure the event rule is actually stored (0.50.1).
	 *
	 * 0.50.0 flushed once on init:99 and stamped
	 * ceam_rewrite_version straight away. That was the bug
	 * the live update hit: WP_Rewrite::flush_rules() called
	 * before wp_loaded does not store anything - it defers itself to wp_loaded and
	 * returns - so the stamp was written for a flush that
	 * had not happened yet. If that first request then ended
	 * before wp_loaded (an early exit or redirect during the
	 * update), or the deferred flush was overwritten by a
	 * later rule set built without this rule, the version
	 * said done, no request ever flushed again, and every
	 * pretty event address 404ed while the query form
	 * worked, until Settings, Permalinks was saved by hand.
	 *
	 * So this no longer trusts a stamp. On wp_loaded - after
	 * the event and member directory rules are registered on
	 * this request, so a flush here keeps both, and late
	 * enough that core stores the flush synchronously
	 * instead of deferring it - the stored rule set is
	 * checked for the exact expected event pattern and
	 * target. Present: nothing is flushed, the success stamp
	 * is recorded if it is behind, and any failure record is
	 * cleared. Missing: one flush, then the stored rules are
	 * read back, and success is stamped only if the rule is
	 * really there. That also heals a rule set overwritten
	 * later, and an events page that moves, because the
	 * expected pattern moves with it.
	 *
	 * If a flush still cannot produce the rule - another
	 * plugin filtering it out of rewrite_rules_array, say -
	 * nothing is stamped, and the failed pattern and time are
	 * recorded so the same missing rule is retried at most
	 * once an hour instead of flushing on every request. A
	 * different pattern is never throttled by an old failure.
	 * Plain permalinks and no events page expect no rule, so
	 * nothing is checked, flushed or stamped.
	 *
	 * @return void
	 */
	public function maybe_flush_event_rewrite_rules() {
		$rule = self::expected_event_rewrite_rule();
		if ( ! $rule ) {
			return;
		}
		if ( ! self::stored_rewrite_rules_carry( $rule ) ) {
			$failure = get_option( 'ceam_rewrite_flush_failure' );
			if ( is_array( $failure ) && isset( $failure['pattern'], $failure['time'] ) && $rule['pattern'] === $failure['pattern'] && time() >= (int) $failure['time'] && time() - (int) $failure['time'] < HOUR_IN_SECONDS ) {
				return;
			}
			flush_rewrite_rules();
			if ( ! self::stored_rewrite_rules_carry( $rule ) ) {
				update_option(
					'ceam_rewrite_flush_failure',
					array(
						'pattern' => $rule['pattern'],
						'time'    => time(),
					)
				);
				return;
			}
		}
		if ( '0.50.1' !== get_option( 'ceam_rewrite_version' ) ) {
			update_option( 'ceam_rewrite_version', '0.50.1' );
		}
		if ( false !== get_option( 'ceam_rewrite_flush_failure' ) ) {
			delete_option( 'ceam_rewrite_flush_failure' );
		}
	}

	/**
	 * Expose the event-slug query var to WordPress (0.50.0).
	 *
	 * @param array $vars Registered query vars.
	 * @return array
	 */
	public function add_event_query_var( $vars ) {
		$vars[] = 'ceam_event_slug';
		return $vars;
	}

	/**
	 * Give a real child page of the events page back to
	 * WordPress (0.50.0).
	 *
	 * The event rule is a top rule, so /events/<anything>/
	 * arrives here as the events page plus a slug - even
	 * when <anything> is a genuine WordPress page sitting
	 * under the events page. When the slug names such a
	 * page, pagename is restored to that page's full path
	 * and the event var is dropped, so WordPress serves
	 * the real page (or its own 404 or preview handling
	 * for an unpublished one) and no event is ever looked
	 * up. Only a request the rule shaped - the events
	 * page's own path as pagename, with a slug - is
	 * touched; the plain-permalink query form and every
	 * other request pass through unchanged.
	 *
	 * @param array $query_vars The request's query vars.
	 * @return array
	 */
	public function protect_real_child_pages( $query_vars ) {
		if ( empty( $query_vars['ceam_event_slug'] ) || ! is_scalar( $query_vars['ceam_event_slug'] ) || empty( $query_vars['pagename'] ) ) {
			return $query_vars;
		}
		$page = self::get_events_public_page();
		if ( ! $page ) {
			return $query_vars;
		}
		$host_path = trim( (string) get_page_uri( $page ), '/' );
		if ( '' === $host_path || trim( (string) $query_vars['pagename'], '/' ) !== $host_path ) {
			return $query_vars;
		}
		$slug = sanitize_title( (string) $query_vars['ceam_event_slug'] );
		if ( '' === $slug ) {
			return $query_vars;
		}
		$child = get_page_by_path( $host_path . '/' . $slug );
		if ( ! $child ) {
			return $query_vars;
		}
		$query_vars['pagename'] = trim( (string) get_page_uri( $child ), '/' );
		unset( $query_vars['ceam_event_slug'] );
		self::$real_child_page_protected = true;
		return $query_vars;
	}

	/**
	 * The event slug this request asks for (0.50.0), or ''.
	 *
	 * The registered query var first (the pretty rule and
	 * the query form both land there), with the raw GET
	 * parameter as a fallback for any context where the
	 * query var has not been parsed.
	 *
	 * @return string
	 */
	private static function requested_event_slug() {
		if ( self::$real_child_page_protected ) {
			return '';
		}
		$slug = get_query_var( 'ceam_event_slug' );
		if ( ! is_scalar( $slug ) || '' === (string) $slug ) {
			$slug = isset( $_GET['ceam_event_slug'] ) && is_scalar( $_GET['ceam_event_slug'] ) ? wp_unslash( $_GET['ceam_event_slug'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing parameter, sanitised below.
		}
		return sanitize_title( (string) $slug );
	}

	/**
	 * The public event a slug names (0.50.0), or null.
	 *
	 * Exactly the events the public list shows: open,
	 * closed or archived, with a real start date. A draft,
	 * an undated (unplanned) event, a zero start date and
	 * an unknown slug all resolve to null alike, so the
	 * 404 they get gives nothing away about which it was.
	 * Cached per slug for the request.
	 *
	 * @param string $slug Sanitised event slug.
	 * @return object|null Event row, or null.
	 */
	private static function resolve_public_event( $slug ) {
		if ( '' === $slug ) {
			return null;
		}
		if ( array_key_exists( $slug, self::$resolved_public_events ) ) {
			return self::$resolved_public_events[ $slug ];
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$event  = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$tables['events']} WHERE slug = %s AND status IN ('open','closed','archived') AND start_date IS NOT NULL AND start_date <> '0000-00-00' LIMIT 1",
			$slug
		) );
		self::$resolved_public_events[ $slug ] = $event ? $event : null;
		return self::$resolved_public_events[ $slug ];
	}

	/**
	 * Whether WordPress resolved this request to the
	 * published events page itself (0.50.0). The 404,
	 * no-cache and document-title handling is scoped by
	 * this, so an event slug pasted onto any other address
	 * can never hijack that page.
	 *
	 * @return bool
	 */
	private static function is_events_page_request() {
		$page = self::get_events_public_page();
		return $page && (int) get_queried_object_id() === (int) $page->ID;
	}

	/**
	 * Answer an event-page request before the template is
	 * chosen (0.50.0).
	 *
	 * Only a request carrying an event slug is touched, so
	 * the events list, its search and the rest of the site
	 * are never affected. A slug that resolves to no
	 * public event - unknown, draft or unplanned - is a
	 * real 404: the query is set to 404 so the theme's
	 * 404 template answers, with the status header and
	 * no-cache headers to match. A resolved event whose
	 * information fields include restricted values (the
	 * ones only some visitors may see) is sent no-cache,
	 * so a page cache never stores one visitor's version
	 * and serves it to the next. While the database is not
	 * ready nothing is decided here; the shortcode shows
	 * its unavailable message instead.
	 *
	 * @return void
	 */
	public function handle_public_event_request() {
		$slug = self::requested_event_slug();
		if ( '' === $slug || ! self::is_events_page_request() || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return;
		}
		$event = self::resolve_public_event( $slug );
		if ( ! $event ) {
			global $wp_query;
			if ( $wp_query ) {
				$wp_query->set_404();
			}
			status_header( 404 );
			nocache_headers();
			return;
		}
		if ( CEAM_Event_Info::has_restricted_values( (int) $event->id ) ) {
			nocache_headers();
		}
	}

	/**
	 * The event's own name as the document title on its
	 * page (0.50.0), instead of the events page's title.
	 *
	 * @param array $parts Document title parts.
	 * @return array
	 */
	public function public_event_title_parts( $parts ) {
		$slug = self::requested_event_slug();
		if ( '' === $slug || ! self::is_events_page_request() || CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return $parts;
		}
		$event = self::resolve_public_event( $slug );
		if ( $event ) {
			$parts['title'] = $event->title;
		}
		return $parts;
	}

	/**
	 * Whether an event is past on the public pages
	 * (0.50.0, the public list's rule shared with the
	 * event's own page): an archived event is always past,
	 * whatever its dates say; any other event is past once
	 * its end date - or its start date, when it has no end
	 * date - is before today.
	 *
	 * @param object $event Event row.
	 * @return bool
	 */
	private static function public_event_is_past( $event ) {
		if ( 'archived' === $event->status ) {
			return true;
		}
		$last_date = ! empty( $event->end_date ) ? $event->end_date : $event->start_date;
		return $last_date < current_time( 'Y-m-d' );
	}

	/**
	 * Whether a user may register for events (0.20.0, Stage 3).
	 *
	 * Event registration is for CA Members - holders of the
	 * um_ca-member role. Administrators can always register, so
	 * they can test the form and register on a member's behalf.
	 * The role slug lives in CEAM_Onboarding::MEMBER_ROLE so it
	 * is defined in one place. 0.21.0 (Stage 4): an inactive
	 * member still holds the role, so the check cannot be
	 * role-only - inactive members are refused too.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool
	 */
	public static function user_can_register( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		if ( CEAM_Members::is_member_inactive( $user_id ) ) {
			return false;
		}
		return in_array( CEAM_Onboarding::MEMBER_ROLE, (array) $user->roles, true );
	}

	/**
	 * Whether members can add costume photos when registering
	 * (0.24.0, Stage 7, Q5).
	 *
	 * A Settings toggle (ceam_catalogue_costume_photos), default
	 * 'yes' - Simon's Stage 7 answer. Turning it off hides the
	 * upload fields on the registration form and ignores any
	 * costume upload posted anyway; photos already stored keep
	 * showing in My Registrations and the admin screens.
	 *
	 * @return bool
	 */
	public static function costume_photos_enabled() {
		return 'yes' === get_option( 'ceam_catalogue_costume_photos', 'yes' );
	}

	/**
	 * When member character choices lock for an event
	 * (0.74.0).
	 *
	 * The per-event Character choices lock is the setting.
	 * Empty means the registration closing time, and both
	 * empty means no member character lock beyond the
	 * existing event status and registration window rules.
	 * Times are stored and compared as site-local MySQL
	 * datetimes, exactly as the registration window is.
	 * A stored zero datetime is treated as empty rather
	 * than as a lock in year zero.
	 *
	 * @param object $event Event row, or a row carrying
	 *                      the two datetime fields.
	 * @return string MySQL datetime, or '' for no lock.
	 */
	public static function character_lock_time( $event ) {
		foreach ( array( 'character_lock', 'registration_close' ) as $field ) {
			$value = isset( $event->$field ) ? trim( (string) $event->$field ) : '';
			if ( '' !== $value && '0000-' !== substr( $value, 0, 5 ) ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Whether member character choices are locked now
	 * (0.74.0).
	 *
	 * The lock takes effect at its stated time: before it
	 * choices are open, at and after it they are locked.
	 * This answers the time only. The registration handler
	 * separately leaves administrators free to override,
	 * and the registration window and event status rules
	 * still decide whether the form can be saved at all.
	 *
	 * @param object $event Event row.
	 * @param string $now   Site-local MySQL datetime, or
	 *                      '' to read the current time.
	 * @return bool
	 */
	public static function character_choices_locked( $event, $now = '' ) {
		$lock = self::character_lock_time( $event );
		return '' !== $lock && ( '' !== $now ? $now : current_time( 'mysql' ) ) >= $lock;
	}

	/**
	 * A character lock time in the site's own date and
	 * time formats (0.74.0).
	 *
	 * @param string $lock Site-local MySQL datetime.
	 * @return string Plain text (escaped by the caller).
	 */
	public static function character_lock_label( $lock ) {
		return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $lock ) );
	}

	/**
	 * The dates-and-venue line for one event row (0.28.0,
	 * Layout A): "29 August 2027 to 30 August 2027 · Steyne
	 * Gardens, Worthing", with either part omitted when the
	 * event does not carry it.
	 *
	 * @param object $event Event row.
	 * @return string Plain text (escaped by the caller).
	 */
	private function event_row_meta( $event ) {
		$parts = array();
		$dates = self::event_dates_text( $event );
		if ( '' !== $dates ) {
			$parts[] = $dates;
		}
		if ( ! empty( $event->location ) ) {
			$parts[] = $event->location;
		}
		return implode( ' · ', $parts );
	}

	/**
	 * An event's dates alone (0.50.0, split out of
	 * event_row_meta() for the event's own page, where the
	 * dates and the venue are separate lines): "29 August
	 * 2027 to 30 August 2027", one date for a one-day
	 * event, and '' for an undated one.
	 *
	 * 0.80.0: public and static, so the Gallery
	 * (CEAM_Event_Gallery) reads an event's dates in
	 * exactly these words rather than keeping a second
	 * copy of the rule, and the zero date counts as no
	 * date here as it does everywhere else.
	 *
	 * @param object $event Event row.
	 * @return string Plain text (escaped by the caller).
	 */
	public static function event_dates_text( $event ) {
		if ( ! $event || self::event_date_is_empty( isset( $event->start_date ) ? $event->start_date : null ) ) {
			return '';
		}
		$dates = date_i18n( get_option( 'date_format' ), strtotime( $event->start_date . ' 12:00:00' ) );
		if ( ! self::event_date_is_empty( isset( $event->end_date ) ? $event->end_date : null ) && $event->end_date !== $event->start_date ) {
			$dates .= ' ' . __( 'to', 'cosplay-event-attendees-manager' ) . ' ' . date_i18n( get_option( 'date_format' ), strtotime( $event->end_date . ' 12:00:00' ) );
		}
		return $dates;
	}

	/**
	 * The head of one event's Layout A row (0.28.0): the event
	 * name, its dates and venue, the member's status chip, and
	 * - when the event has a form to show - the Register now /
	 * Amend button that expands it. The button is progressive
	 * enhancement: without JavaScript every form starts
	 * visible, and ceam-public.js collapses the rows on load.
	 *
	 * @param object $event                 Event row.
	 * @param object $existing_registration The member's live
	 *                                      registration row, or
	 *                                      null.
	 * @param bool   $expandable            Whether the row has
	 *                                      a form to expand.
	 * @param bool   $is_open_row           Whether this row
	 *                                      starts expanded
	 *                                      (deep link / just
	 *                                      saved).
	 * @return string HTML.
	 */
	private function event_row_head( $event, $existing_registration, $expandable, $is_open_row ) {
		$html  = '<div class="ceam-event-row-head">';
		// 0.46.0: the event's cover image, where one is
		// set (an event without one renders exactly as
		// before).
		$html .= CEAM_Event_Gallery::render_cover_image( $event );
		$html .= '<h3 class="ceam-event-row-title ceam-title">' . esc_html( $event->title ) . '</h3>';
		$meta  = $this->event_row_meta( $event );
		if ( '' !== $meta ) {
			$html .= '<p class="ceam-event-row-meta">' . esc_html( $meta ) . '</p>';
		}
		if ( $existing_registration && 'confirmed' === $existing_registration->status ) {
			$chip_class = 'confirmed';
			$chip_label = sprintf( __( 'Registered - %s', 'cosplay-event-attendees-manager' ), CEAM_Registration_Views::status_label( 'confirmed' ) );
		} elseif ( $existing_registration && 'pending_approval' === $existing_registration->status ) {
			$chip_class = 'pending_approval';
			$chip_label = sprintf( __( 'Registered - %s', 'cosplay-event-attendees-manager' ), CEAM_Registration_Views::status_label( 'pending_approval' ) );
		} else {
			$chip_class = 'none';
			$chip_label = __( 'Not registered', 'cosplay-event-attendees-manager' );
		}
		$html .= '<p class="ceam-event-row-status"><span class="ceam-status ceam-status--' . esc_attr( $chip_class ) . '">' . esc_html( $chip_label ) . '</span></p>';
		if ( $expandable ) {
			$html .= '<button type="button" class="ceam-event-toggle ceam-button ceam-button--primary" data-ceam-event-toggle aria-expanded="' . ( $is_open_row ? 'true' : 'false' ) . '">' . esc_html( $existing_registration ? __( 'Amend', 'cosplay-event-attendees-manager' ) : __( 'Register now', 'cosplay-event-attendees-manager' ) ) . '</button>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Render the member registration form.
	 *
	 * @return string
	 */
	public function render_registration() {
		wp_enqueue_style( 'ceam-public' );
		wp_enqueue_script( 'ceam-public' );
		wp_localize_script( 'ceam-public', 'ceamPublic', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ) );
		if ( ! is_user_logged_in() ) {
			return '<div class="ceam-registration">' . CEAM_Login_Box::render( __( 'Please log in to register for events.', 'cosplay-event-attendees-manager' ) ) . '</div>';
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-registration"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Event registration is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}

		// 0.20.0: event registration is for CA Members only. A
		// member whose registration already exists can still see it
		// on My Registrations, but they cannot amend it here until
		// they hold the role. $output already carries the result
		// markup above, so a refused save still shows its message.
		// 0.21.0: an inactive member holds the role but still
		// cannot register, so they get their own message.
		if ( ! self::user_can_register( get_current_user_id() ) ) {
			if ( CEAM_Members::is_member_inactive( get_current_user_id() ) ) {
				return $output . '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-REG-001', __( 'Your membership is currently inactive, so you cannot register for events. Please contact an administrator if this is wrong.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			}
			return $output . '<p>' . esc_html( __( 'Event registration is for Cosplay Allstars members. Your account does not hold the CA Member role yet - once an administrator has approved your membership you will be able to register for events here.', 'cosplay-event-attendees-manager' ) ) . '</p></div>';
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );
		// 0.42.0: an unplanned event (both dates empty)
		// is never listed here - there is nothing to
		// register for until it has dates. Members see it
		// in the month view's "Dates to be confirmed" box
		// instead.
		$events = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$tables['events']}
				WHERE status = 'open'
				AND (start_date IS NOT NULL OR end_date IS NOT NULL)
				AND (registration_open IS NULL OR registration_open <= %s)
				AND (registration_close IS NULL OR registration_close >= %s)
				ORDER BY start_date ASC, id ASC",
				$now,
				$now
			)
		);

		// 0.28.0 (Layout A): the page is a compact list of event
		// rows; each row's form expands in place under its head.
		// The result of a save belongs to one event's row, so
		// the stored result is taken here and placed inside that
		// row below; a result with no event (an early refusal)
		// still prints at the top, as before. A row also starts
		// expanded when it is deep-linked (?event=<id>, or the
		// #ceam-event-<id> anchor the Amend links use).
		$result          = $this->take_result();
		$result_event_id = $result && ! empty( $result['event_id'] ) ? (int) $result['event_id'] : 0;
		$result_html     = $result ? $this->result_markup( $result ) : '';
		$focus_event_id  = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only deep link that only chooses which row starts expanded.
		if ( $result_event_id ) {
			$focus_event_id = $result_event_id;
		}

		$output  = '<div class="ceam-registration">';
		// 0.47.1: a gallery submission result (0.46.0) is
		// rendered at the top of the page as well as in
		// the event's own block - the list shows its
		// events collapsed, so the in-block notice alone
		// was effectively invisible after submitting.
		// The helper consumes the transient, so the
		// notice still shows exactly once.
		$output .= CEAM_Event_Gallery::render_result_notice_for_current_user();
		// 0.39.0: the "Need help?" line at the top of the
		// list; renders nothing while the Member Help page
		// URL setting is empty.
		$output .= CEAM_Help::render_help_link();
		if ( $result_html && ! $result_event_id ) {
			$output .= $result_html;
		}

		$any_open = $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['events']} WHERE status = 'open' AND (start_date IS NOT NULL OR end_date IS NOT NULL)" );
		if ( empty( $events ) && ! $any_open ) {
			return $output . '<p>' . esc_html( __( 'There are no events currently open for registration.', 'cosplay-event-attendees-manager' ) ) . '</div>';
		}
		$output .= '<p class="ceam-registration-guidance">' . esc_html__( 'Each event is saved separately, and existing selections are pre-filled so you can amend them. Choose one character for each date you attend - it applies to every activity selected on that date.', 'cosplay-event-attendees-manager' ) . '</p>';

		foreach ( $events as $event ) {
			$slots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$tables['slots']}
					WHERE event_id = %d AND status = 'active'
					ORDER BY slot_date ASC, sort_order ASC, id ASC",
					$event->id
				)
			);

			// 0.28.0: the member's live registration is read
			// before the row head, which shows its status chip.
			// (The pre-fill comment stays with the reads below.)
			$existing_registration = $wpdb->get_row( $wpdb->prepare(
				"SELECT id, status, member_notes, attendee_role FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d AND status IN ('confirmed','pending_approval')",
				$event->id,
				get_current_user_id()
			) );

			// 0.74.0: the character lock for this row. The
			// time is answered once here for the wording and
			// the disabled controls; the save checks the
			// stored event and registration again on the
			// server, so this display is never the guard.
			// An administrator is told the members' lock has
			// passed and keeps a working form, as the
			// override.
			$character_lock = self::character_lock_time( $event );
			$choices_locked = self::character_choices_locked( $event, $now );
			$member_locked  = $choices_locked && ! current_user_can( 'manage_options' );

			// 0.44.0: the event's files that this member may
			// open (all of them when registered, the
			// all-members ones when not), rendered by the
			// one shared helper and placed inside the row
			// below, whichever shape the row takes.
			$event_files_html = CEAM_Event_Files::render_event_files_for_member( (int) $event->id, get_current_user_id() );

			// 0.46.0: the gallery area for this event -
			// the member's submission result and, when
			// they are registered for the event, the photo
			// upload form - placed beside the files list
			// in the same row shapes.
			$event_gallery_html = CEAM_Event_Gallery::render_member_gallery_area( (int) $event->id, get_current_user_id() );

			$is_open_row = ( $focus_event_id === (int) $event->id );
			$output .= '<div class="ceam-event-row' . ( $is_open_row ? ' is-open' : '' ) . '" id="ceam-event-' . absint( $event->id ) . '">';
			$output .= $this->event_row_head( $event, $existing_registration, ! empty( $slots ), $is_open_row );

			if ( empty( $slots ) ) {
				// Item 3 (live inspection): an event with no activities
				// used to vanish from this page without a word, while
				// the dashboard still called its registration open.
				// Show the event with the reason instead - in
				// Layout A, the explanatory row with no button.
				$output .= '<div class="ceam-event-row-body"><p>' . esc_html( __( 'No activities have been published for this event yet, so registration is not available.', 'cosplay-event-attendees-manager' ) ) . '</p>' . $event_files_html . $event_gallery_html . '</div></div>';
				continue;
			}

			$output .= '<div class="ceam-event-row-body">';
			if ( $result_html && $result_event_id === (int) $event->id ) {
				$output .= $result_html;
			}
			$output .= '<form method="post" class="ceam-registration-form" enctype="multipart/form-data">';
			$output .= wp_nonce_field( 'ceam_member_registration', 'ceam_registration_nonce', true, false );
			$output .= '<input type="hidden" name="ceam_events[]" value="' . absint( $event->id ) . '">';

			// 0.41.0: the role question sits at the top of the
			// form. A member attends as a character (the
			// default, and the only way before this release)
			// or as staff - spotter, photographer or event
			// team. The saved role is preselected when
			// amending; the script hides the form's character
			// fields while "As staff" is chosen, and the save
			// stores no character allocations for a staff
			// registration whatever is submitted (see
			// handle_registration()).
			$existing_attendee_role = $existing_registration && isset( $existing_registration->attendee_role ) && 'staff' === $existing_registration->attendee_role ? 'staff' : 'character';
			// 0.74.0: after the lock a member with no live
			// registration, a withdrawn one included, can
			// only start again as staff online. A live
			// registration keeps its role. Disabled controls
			// submit nothing, so the fixed role, and below a
			// live character registration's activities and
			// characters, travel as hidden values and are
			// compared with the database on save.
			$form_attendee_role  = $member_locked && ! $existing_registration ? 'staff' : $existing_attendee_role;
			$lock_character_fields = $member_locked && $existing_registration && 'character' === $existing_attendee_role;
			if ( '' !== $character_lock ) {
				$lock_label = self::character_lock_label( $character_lock );
				if ( ! $choices_locked ) {
					$lock_notice = sprintf(
						/* translators: %s: date and time character choices lock. */
						__( 'Character choices lock at %s. Please make sure your character and activities are right before then. After the lock, only an administrator can change a character choice or add a character registration.', 'cosplay-event-attendees-manager' ),
						$lock_label
					);
				} elseif ( ! $member_locked ) {
					$lock_notice = sprintf(
						/* translators: %s: date and time character choices locked. */
						__( 'Character choices locked at %s for members. You are an administrator, so this form still lets you override the lock.', 'cosplay-event-attendees-manager' ),
						$lock_label
					);
				} elseif ( $lock_character_fields ) {
					$lock_notice = sprintf(
						/* translators: %s: date and time character choices locked. */
						__( 'Character choices locked at %s. Your role, activities and character are shown as saved and cannot be changed online. You can still update your other registration details while registration is open. Contact an administrator if your character must change.', 'cosplay-event-attendees-manager' ),
						$lock_label
					);
				} elseif ( $existing_registration ) {
					$lock_notice = sprintf(
						/* translators: %s: date and time character choices locked. */
						__( 'Character choices locked at %s. You are attending as staff, so you can still update your activities and other registration details while registration is open, but you cannot change to a character online. Contact an administrator if that must change.', 'cosplay-event-attendees-manager' ),
						$lock_label
					);
				} else {
					$lock_notice = sprintf(
						/* translators: %s: date and time character choices locked. */
						__( 'Character choices locked at %s, so new character registrations are closed online. You can still register as staff while registration is open, or contact an administrator about attending as a character.', 'cosplay-event-attendees-manager' ),
						$lock_label
					);
				}
				$output .= '<div class="ceam-notice ceam-notice--info ceam-character-lock-notice"><p>' . esc_html( $lock_notice ) . '</p></div>';
			}
			$output .= '<fieldset class="ceam-attendee-role"><legend>' . esc_html__( 'How are you attending?', 'cosplay-event-attendees-manager' ) . '</legend>';
			if ( $member_locked ) {
				$output .= '<input type="hidden" name="ceam_attendee_role[' . absint( $event->id ) . ']" value="' . esc_attr( $form_attendee_role ) . '">';
			}
			$output .= '<label class="ceam-role-option"><input type="radio" name="ceam_attendee_role[' . absint( $event->id ) . ']" value="character" ' . checked( $form_attendee_role, 'character', false ) . ( $member_locked ? ' disabled' : '' ) . '> ' . esc_html__( 'As a character', 'cosplay-event-attendees-manager' ) . '</label>';
			$output .= '<label class="ceam-role-option"><input type="radio" name="ceam_attendee_role[' . absint( $event->id ) . ']" value="staff" ' . checked( $form_attendee_role, 'staff', false ) . ( $member_locked ? ' disabled' : '' ) . '> ' . esc_html__( 'As staff - spotter, photographer or event team', 'cosplay-event-attendees-manager' ) . '</label>';
			$output .= '</fieldset>';

			// 0.20.0: pre-fill covers confirmed and pending_approval
			// registrations, so a member can see and amend what they
			// asked for while it awaits approval. A withdrawn
			// registration is not pre-filled - re-registering starts
			// fresh. (0.28.0: the query itself moved above the
			// Layout A row head; these reads build on it.)
			$existing_registration_id = $existing_registration ? (int) $existing_registration->id : 0;
			$existing_member_notes    = $existing_registration ? (string) $existing_registration->member_notes : '';
			$existing_slot_ids = array();
			$existing_characters = array();
			$existing_costume_images = array();
			if ( $existing_registration_id ) {
				$existing_slot_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
					"SELECT slot_id FROM {$tables['registration_slots']} WHERE registration_id = %d AND status = 'attending'",
					$existing_registration_id
				) ) );
				// 0.20.0: a pending registration records its requested
				// character as an inactive allocation (see
				// handle_registration()), so read allocations of any
				// status here - one row per date, so this is exact.
				$allocations = $wpdb->get_results( $wpdb->prepare(
					"SELECT allocation_date, character_id FROM {$tables['daily_allocations']} WHERE registration_id = %d",
					$existing_registration_id
				) );
				foreach ( $allocations as $allocation ) {
					$existing_characters[ $allocation->allocation_date ] = (int) $allocation->character_id;
				}
				// 0.24.0 (Stage 7, Q5): the costume photo already
				// saved for each attended activity, so the form can
				// show it and offer replace/remove.
				$costume_rows = $wpdb->get_results( $wpdb->prepare(
					"SELECT slot_id, costume_image_id FROM {$tables['registration_slots']} WHERE registration_id = %d AND status = 'attending'",
					$existing_registration_id
				) );
				foreach ( $costume_rows as $costume_row ) {
					if ( (int) $costume_row->costume_image_id > 0 ) {
						$existing_costume_images[ (int) $costume_row->slot_id ] = (int) $costume_row->costume_image_id;
					}
				}
			}

			$by_date = array();
			foreach ( $slots as $slot ) {
				$by_date[ $slot->slot_date ][] = $slot;
			}

			// 0.88.0: the search first registration picker. The
			// old code ran get_visible_characters_for_date() per
			// date, which with character_is_full_for_date() ran
			// roughly two queries per character per date (about
			// 468 queries for one date at 233 characters). The
			// picker now reads the whole event in a handful of
			// batched queries - every character, every slot
			// rule for the event, every allocation count for
			// the event, and the member's own claims - and
			// CEAM_Character_Picker::availability_for_date()
			// works the per date answers out of that data, so
			// the answers are the old answers (the local tests
			// compare them on fixture data). The page carries
			// one shared compact name list per event, not a
			// full dropdown per date, and availability travels
			// as sparse per activity state lists. A staff form
			// renders no character data at all, so none of this
			// is read for one.
			$picker_by_id        = array();
			$picker_active       = array();
			$picker_claimed_ids  = array();
			$picker_availability = array();
			$picker_franchises   = array();
			$picker_json  = '';
			if ( 'staff' !== $form_attendee_role ) {
				$picker_user_id   = get_current_user_id();
				$picker_active    = array();
				foreach ( (array) $wpdb->get_results( "SELECT * FROM {$tables['characters']} ORDER BY franchise ASC, character_name ASC, id ASC" ) as $picker_character ) {
					$picker_by_id[ (int) $picker_character->id ] = $picker_character;
					if ( 'active' === $picker_character->status ) {
						$picker_active[] = $picker_character;
					}
				}
				$picker_claimed_ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( "SELECT character_id FROM {$tables['member_characters']} WHERE user_id = %d", $picker_user_id ) ) );
				$picker_rules = (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.* FROM {$tables['slot_character_rules']} r INNER JOIN {$tables['slots']} s ON s.id = r.slot_id WHERE s.event_id = %d", $event->id ) );
				$picker_counts_by_date = array();
				foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT da.allocation_date AS allocation_date, rs.slot_id AS slot_id, da.character_id AS character_id, COUNT(DISTINCT da.registration_id) AS taken FROM {$tables['daily_allocations']} da INNER JOIN {$tables['registration_slots']} rs ON rs.registration_id = da.registration_id WHERE da.event_id = %d AND da.status = 'active' AND rs.status = 'attending' AND da.registration_id != %d GROUP BY da.allocation_date, rs.slot_id, da.character_id", $event->id, $existing_registration_id ) ) as $picker_count_row ) {
					$picker_counts_by_date[ $picker_count_row->allocation_date ][ (int) $picker_count_row->slot_id . ':' . (int) $picker_count_row->character_id ] = (int) $picker_count_row->taken;
				}
				$picker_availability = array();
				$picker_dates_json   = array();
				foreach ( $by_date as $picker_date => $picker_date_slots ) {
					$picker_counts = isset( $picker_counts_by_date[ $picker_date ] ) ? $picker_counts_by_date[ $picker_date ] : array();
					$picker_availability[ $picker_date ] = CEAM_Character_Picker::availability_for_date( $picker_active, $picker_date_slots, $picker_rules, $picker_counts, $picker_user_id );
					$picker_slot_json = array();
					foreach ( $picker_date_slots as $picker_slot ) {
						$picker_slot_json[] = array( 'id' => (int) $picker_slot->id, 'label' => (string) $picker_slot->slot_name, 'activity' => (string) $picker_slot->activity );
					}
					$picker_sparse = array();
					foreach ( $picker_availability[ $picker_date ] as $picker_character_id => $picker_state ) {
						if ( ! $picker_state['visible'] ) {
							continue;
						}
						$picker_sparse[ $picker_character_id ] = $picker_state;
					}
					$picker_dates_json[ $picker_date ] = array( 'slots' => $picker_slot_json, 'availability' => $picker_sparse );
				}
				$picker_franchises = array();
				foreach ( $picker_active as $picker_franchise_character ) {
					$picker_franchise_label = trim( (string) $picker_franchise_character->franchise );
					if ( '' !== $picker_franchise_label ) {
						$picker_franchises[ strtolower( $picker_franchise_label ) ] = $picker_franchise_label;
					}
				}
				ksort( $picker_franchises );
				$picker_json = '<script type="application/json" class="ceam-reg-picker-data" data-event="' . absint( $event->id ) . '">' . wp_json_encode( array(
					'characters' => CEAM_Character_Picker::compact_list( $picker_active, $picker_user_id, $picker_claimed_ids ),
					'dates'      => $picker_dates_json,
					'pageSize'   => CEAM_Character_Picker::page_size(),
					'showTaken'  => CEAM_Character_Picker::registration_show_taken(),
					'ownFirst'   => CEAM_Character_Picker::registration_own_first(),
					'pictures'   => CEAM_Character_Picker::pictures_enabled(),
				) ) . '</script>';
			}

			// 0.20.0: an anchor per event, so the "Amend" link on
			// My Registrations can jump straight to this event's
			// form. 0.28.0 (Layout A): the anchor - the
			// ceam-event-<id> id - now sits on the row wrapper
			// above, and the event's name is the row head's
			// title, so the form no longer repeats it in a
			// fieldset legend.

			$field_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['event_fields']} WHERE event_id = %d AND is_active = 1 ORDER BY sort_order,id", $event->id ) );
			$saved_responses = array();
			if ( $existing_registration_id ) { $saved = $wpdb->get_results( $wpdb->prepare( "SELECT event_field_id,response_value FROM {$tables['field_responses']} WHERE registration_id=%d", $existing_registration_id ) ); foreach ( $saved as $row ) { $saved_responses[(int)$row->event_field_id] = $row->response_value; } }
			if ( $event->description ) {
				$output .= '<div class="ceam-event-description">' . wp_kses_post( wpautop( $event->description ) ) . '</div>';
			}

			foreach ( $field_rows as $field ) {
				$fid=(int)$field->id; $name='ceam_field_responses['.absint($event->id).']['.$fid.']'; $value=$saved_responses[$fid]??'';
				$output .= '<p class="ceam-event-question"><label>'.esc_html($field->field_label).($field->is_required?' *':'');
				if ( in_array($field->field_type,array('textarea','long_text'),true) ) { $output .= '<textarea name="'.esc_attr($name).'"'.($field->is_required?' required':'').'>'.esc_textarea($value).'</textarea>'; }
				elseif ( in_array($field->field_type,array('yesno','yes_no'),true) ) { $output .= '<select name="'.esc_attr($name).'"'.($field->is_required?' required':'').'><option value="">'.esc_html__('Select an answer','cosplay-event-attendees-manager').'</option><option value="yes" '.selected($value,'yes',false).'>'.esc_html__('Yes','cosplay-event-attendees-manager').'</option><option value="no" '.selected($value,'no',false).'>'.esc_html__('No','cosplay-event-attendees-manager').'</option></select>'; }
				elseif ( 'checkbox' === $field->field_type ) { $output .= '<input type="checkbox" name="'.esc_attr($name).'" value="1" '.checked($value,'1',false).'>'; }
				elseif ( in_array($field->field_type,array('select','dropdown'),true) ) { $output .= '<select name="'.esc_attr($name).'"'.($field->is_required?' required':'').'><option value="">'.esc_html__('Select an option','cosplay-event-attendees-manager').'</option>'; foreach(preg_split('/\\r?\\n/',(string)$field->field_options) as $option){$option=trim($option);if($option!=='')$output.='<option value="'.esc_attr($option).'" '.selected($value,$option,false).'>'.esc_html($option).'</option>';} $output.='</select>'; }
				else { $output .= '<input type="text" name="'.esc_attr($name).'" value="'.esc_attr($value).'"'.($field->is_required?' required':'').'>'; }
				$output .= '</label></p>';
			}
			$output .= $picker_json;
			foreach ( $by_date as $date => $date_slots ) {
				$output .= '<fieldset class="ceam-day-section">';
				$output .= '<legend>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) ) ) . '</legend>';
				$output .= '<div class="ceam-slot-options">';
				foreach ( $date_slots as $slot ) {
					$label = $slot->slot_name;
					if ( $slot->activity ) {
						$label .= ' (' . $slot->activity . ')';
					}
					if ( $slot->start_time ) {
						$label .= ' ' . substr( $slot->start_time, 0, 5 );
						if ( $slot->end_time ) {
							$label .= ' to ' . substr( $slot->end_time, 0, 5 );
						}
					}
					$output .= '<div class="ceam-slot-entry">';
					// 0.74.0: a locked live character
					// registration keeps exactly its active
					// activities. Adding or dropping one could
					// grab or free a Single or Capped character
					// in that activity, so the boxes are
					// disabled and the saved ones are hidden
					// values for the server to compare. Staff
					// activities stay editable: they hold no
					// character place.
					if ( $lock_character_fields && in_array( (int) $slot->id, $existing_slot_ids, true ) ) {
						$output .= '<input type="hidden" name="ceam_slots[' . absint( $event->id ) . '][]" value="' . absint( $slot->id ) . '">';
					}
					$output .= '<label class="ceam-slot-option"><input type="checkbox" name="ceam_slots[' . absint( $event->id ) . '][]" value="' . absint( $slot->id ) . '" ' . checked( in_array( (int) $slot->id, $existing_slot_ids, true ), true, false ) . ( $lock_character_fields ? ' disabled' : '' ) . '> ' . esc_html( $label ) . '</label>';
					// 0.24.0 (Stage 7, Q5): an optional photo of the
					// member's own costume for this activity, stored
					// on the registration slot (costume_image_id) -
					// deliberately separate from the catalogue
					// character image. An existing photo is shown
					// with replace/remove controls; the upload is
					// only saved when the activity stays ticked.
					if ( self::costume_photos_enabled() ) {
						$costume_image_id = isset( $existing_costume_images[ (int) $slot->id ] ) ? $existing_costume_images[ (int) $slot->id ] : 0;
						$output .= '<div class="ceam-costume-photo">';
						if ( $costume_image_id ) {
							$output .= wp_get_attachment_image( $costume_image_id, 'thumbnail', false, array( 'class' => 'ceam-costume-thumb', 'alt' => '' ) );
							$output .= '<label class="ceam-costume-remove"><input type="checkbox" name="ceam_costume_remove[' . absint( $event->id ) . '][' . absint( $slot->id ) . ']" value="1"> ' . esc_html__( 'Remove costume photo', 'cosplay-event-attendees-manager' ) . '</label>';
						}
						$output .= '<label class="ceam-costume-upload">' . esc_html( $costume_image_id ? __( 'Replace costume photo (JPG, PNG or WebP)', 'cosplay-event-attendees-manager' ) : __( 'Costume photo (optional, JPG, PNG or WebP)', 'cosplay-event-attendees-manager' ) ) . '<br><input type="file" name="ceam_costume_image[' . absint( $event->id ) . '][' . absint( $slot->id ) . ']" accept="image/jpeg,image/png,image/webp"></label>';
						$output .= '</div>';
					}
					$output .= '</div>';
				}
				$output .= '</div>';

				// 0.88.0: the search first picker for this date,
				// fed by the batched data read above. The member's
				// own characters are one tap radio choices first
				// (the same ceam_characters field the save has
				// always read), search results are radios the
				// script adds to the same group, and the summary
				// line names the current choice with a Change
				// button. Without the script the member still has
				// their own characters as radios and a plain full
				// list in the noscript fallback below, submitted
				// on its own field and honoured by the save when
				// no picker choice was made. A staff form renders
				// none of this (see the picker data read above).
				$ceam_date_label = date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) );
				$existing_choice_id = isset( $existing_characters[ $date ] ) ? (int) $existing_characters[ $date ] : 0;
				$existing_choice = $existing_choice_id && isset( $picker_by_id[ $existing_choice_id ] ) ? $picker_by_id[ $existing_choice_id ] : null;
				if ( 'staff' === $form_attendee_role ) {
					$output .= '<p class="ceam-staff-character-note">' . esc_html__( 'You are attending as staff, so there are no character choices for this date. To attend as a character instead, withdraw from this event and register again as a character, or contact an administrator.', 'cosplay-event-attendees-manager' ) . '</p>';
				} elseif ( $lock_character_fields && $existing_choice_id ) {
					// A locked registration shows the saved
					// character and no picker, as before; the
					// hidden input carries the saved choice.
					$output .= '<p class="ceam-character-choice">' . esc_html__( 'Character for this date', 'cosplay-event-attendees-manager' ) . ': <strong>' . esc_html( $existing_choice ? $existing_choice->character_name : __( 'Your saved character', 'cosplay-event-attendees-manager' ) ) . '</strong>';
					$output .= '<input type="hidden" name="ceam_characters[' . absint( $event->id ) . '][' . esc_attr( $date ) . ']" value="' . absint( $existing_choice_id ) . '">';
					$output .= '</p>';
				} else {
					$date_availability = isset( $picker_availability[ $date ] ) ? $picker_availability[ $date ] : array();
					$output .= '<div class="ceam-character-choice ceam-reg-picker" data-event="' . absint( $event->id ) . '" data-date="' . esc_attr( $date ) . '">';
					$output .= '<p class="ceam-picker-chosen-line">' . esc_html__( 'Character for this date', 'cosplay-event-attendees-manager' ) . ': <strong class="ceam-picker-chosen-name">' . esc_html( $existing_choice ? $existing_choice->character_name : __( 'None chosen yet', 'cosplay-event-attendees-manager' ) ) . '</strong> <button type="button" class="ceam-picker-change ceam-button ceam-button--neutral ceam-button--compact" hidden>' . esc_html__( 'Change', 'cosplay-event-attendees-manager' ) . '</button></p>';
					// Your characters first, as one tap choices.
					$own_shown = array();
					$own_html  = '';
					if ( CEAM_Character_Picker::registration_own_first() ) {
						foreach ( $picker_claimed_ids as $claimed_id ) {
							if ( ! isset( $picker_by_id[ $claimed_id ] ) || 'active' !== $picker_by_id[ $claimed_id ]->status ) {
								continue;
							}
							$claimed_state = isset( $date_availability[ $claimed_id ] ) ? $date_availability[ $claimed_id ] : null;
							if ( ! $claimed_state || ! $claimed_state['visible'] ) {
								continue;
							}
							$own_shown[ $claimed_id ] = true;
							$claimed_character = $picker_by_id[ $claimed_id ];
							$claimed_reserved = CEAM_Character_Admin::reserved_blocked_for( $claimed_character, $picker_user_id );
							$claimed_disabled = ( ( $claimed_state['full'] || $claimed_reserved ) && $claimed_id !== $existing_choice_id );
							$own_html .= '<label class="ceam-reg-picker-option ceam-reg-picker-own"><input type="radio" name="ceam_characters[' . absint( $event->id ) . '][' . esc_attr( $date ) . ']" value="' . absint( $claimed_id ) . '" ' . checked( $claimed_id, $existing_choice_id, false ) . ( $claimed_disabled ? ' disabled' : '' ) . '> ' . esc_html( $claimed_character->character_name . ( '' !== trim( (string) $claimed_character->franchise ) ? ' (' . $claimed_character->franchise . ')' : '' ) ) . '</label>';
						}
						if ( $own_shown ) {
							$output .= '<p class="ceam-reg-picker-yours-label">' . esc_html__( 'Your characters', 'cosplay-event-attendees-manager' ) . '</p><div class="ceam-reg-picker-yours">' . $own_html . '</div>';
						}
					}
					// With Your characters first switched off, the
					// saved choice still renders as its own ticked
					// radio while it can be offered, so amending a
					// registration never silently drops it; search
					// offers every other character.
					if ( $existing_choice_id && ! isset( $own_shown[ $existing_choice_id ] ) && $existing_choice && 'active' === $existing_choice->status && isset( $date_availability[ $existing_choice_id ] ) && $date_availability[ $existing_choice_id ]['visible'] ) {
						$output .= '<p class="ceam-picker-saved-note"><label class="ceam-reg-picker-option"><input type="radio" name="ceam_characters[' . absint( $event->id ) . '][' . esc_attr( $date ) . ']" value="' . absint( $existing_choice_id ) . '" checked> ' . esc_html( $existing_choice->character_name . ( '' !== trim( (string) $existing_choice->franchise ) ? ' (' . $existing_choice->franchise . ')' : '' ) ) . '</label> ' . esc_html__( 'Your saved character for this date.', 'cosplay-event-attendees-manager' ) . '</p>';
						$own_shown[ $existing_choice_id ] = true;
					}
					// A saved choice that cannot be offered now
					// (archived, hidden on every activity, or, with
					// taken characters hidden by the setting, full)
					// stays visible and explained, never silently
					// dropped. It is not submitted: the member
					// chooses again, as the old dropdown forced.
					$existing_offered = $existing_choice_id && isset( $date_availability[ $existing_choice_id ] ) && $date_availability[ $existing_choice_id ]['visible'] && ( CEAM_Character_Picker::registration_show_taken() || ! $date_availability[ $existing_choice_id ]['full'] || isset( $own_shown[ $existing_choice_id ] ) );
					if ( $existing_choice_id && ! $existing_offered ) {
						$output .= '<p class="ceam-picker-saved-note"><label class="ceam-reg-picker-option"><input type="radio" disabled> ' . esc_html( $existing_choice ? $existing_choice->character_name : __( 'Your saved character', 'cosplay-event-attendees-manager' ) ) . '</label> ' . esc_html__( 'Your saved character is not available for this date any more, so choose another character. Your saved registration is not changed until you save.', 'cosplay-event-attendees-manager' ) . '</p>';
					}
					$output .= '<p class="ceam-reg-picker-search-row"><label>' . esc_html__( 'Search all characters', 'cosplay-event-attendees-manager' ) . ' <input type="search" class="ceam-reg-picker-search" placeholder="' . esc_attr__( 'Search characters…', 'cosplay-event-attendees-manager' ) . '" aria-label="' . esc_attr( sprintf( __( 'Search characters for %s', 'cosplay-event-attendees-manager' ), $ceam_date_label ) ) . '"' . ( $member_locked ? ' disabled' : '' ) . '></label> <label>' . esc_html__( 'Franchise', 'cosplay-event-attendees-manager' ) . ' <select class="ceam-reg-picker-franchise" aria-label="' . esc_attr( sprintf( __( 'Franchise for %s', 'cosplay-event-attendees-manager' ), $ceam_date_label ) ) . '"><option value="">' . esc_html__( 'All franchises', 'cosplay-event-attendees-manager' ) . '</option>';
					foreach ( $picker_franchises as $picker_franchise_option ) {
						$output .= '<option value="' . esc_attr( $picker_franchise_option ) . '">' . esc_html( $picker_franchise_option ) . '</option>';
					}
					$output .= '</select></label></p>';
					$output .= '<p class="ceam-picker-status" role="status" aria-live="polite"></p>';
					$output .= '<div class="ceam-reg-picker-results" role="group" aria-label="' . esc_attr( sprintf( __( 'Character matches for %s', 'cosplay-event-attendees-manager' ), $ceam_date_label ) ) . '"></div>';
					$output .= '<button type="button" class="ceam-picker-more ceam-button ceam-button--neutral ceam-button--compact" hidden>' . esc_html__( 'Show more', 'cosplay-event-attendees-manager' ) . '</button>';
					// The no-JavaScript fallback: the plain full
					// list on its own field. Taken characters are
					// in it only while the setting shows them, and
					// a character full on every activity is
					// disabled there, as the old dropdown's list
					// was already filtered to the same answers by
					// get_visible_characters_for_date().
					$output .= '<noscript><p><label>' . esc_html__( 'Character for this date', 'cosplay-event-attendees-manager' ) . ' <select name="ceam_characters_fallback[' . absint( $event->id ) . '][' . esc_attr( $date ) . ']" aria-label="' . esc_attr( sprintf( __( 'Character for %s', 'cosplay-event-attendees-manager' ), $ceam_date_label ) ) . '"><option value="">' . esc_html__( 'Choose a character', 'cosplay-event-attendees-manager' ) . '</option>';
					$fallback_franchise = null;
					foreach ( $picker_active as $fallback_character ) {
						$fallback_state = isset( $date_availability[ (int) $fallback_character->id ] ) ? $date_availability[ (int) $fallback_character->id ] : null;
						if ( ! $fallback_state || ! $fallback_state['visible'] ) {
							continue;
						}
						if ( $fallback_state['full'] && ! CEAM_Character_Picker::registration_show_taken() && (int) $fallback_character->id !== $existing_choice_id ) {
							continue;
						}
						$fallback_label = '' !== trim( (string) $fallback_character->franchise ) ? $fallback_character->franchise : __( 'Other', 'cosplay-event-attendees-manager' );
						if ( $fallback_label !== $fallback_franchise ) {
							if ( null !== $fallback_franchise ) {
								$output .= '</optgroup>';
							}
							$fallback_franchise = $fallback_label;
							$output .= '<optgroup label="' . esc_attr( $fallback_label ) . '">';
						}
						$fallback_reserved = CEAM_Character_Admin::reserved_blocked_for( $fallback_character, $picker_user_id );
						$fallback_disabled = ( $fallback_reserved || $fallback_state['full'] ) && (int) $fallback_character->id !== $existing_choice_id;
						$output .= '<option value="' . absint( $fallback_character->id ) . '" ' . selected( $existing_choice_id, (int) $fallback_character->id, false ) . ( $fallback_disabled ? ' disabled' : '' ) . '>' . esc_html( $fallback_character->character_name . ( $fallback_reserved ? ' (' . __( 'Reserved', 'cosplay-event-attendees-manager' ) . ')' : '' ) . ( $fallback_state['full'] && ! $fallback_reserved ? ' (' . __( 'Full', 'cosplay-event-attendees-manager' ) . ')' : '' ) ) . '</option>';
					}
					if ( null !== $fallback_franchise ) {
						$output .= '</optgroup>';
					}
					$output .= '</select></label></p></noscript>';
					$output .= '</div>';
				}
				$output .= '</fieldset>';
			}
			// 0.20.0: notes for the organiser, stored in the
			// registrations.member_notes column and shown to admins
			// on the registration edit screen.
			$output .= '<p class="ceam-event-notes"><label>' . esc_html__( 'Notes for the organiser', 'cosplay-event-attendees-manager' ) . '<br><small>' . esc_html__( 'Optional - anything the event organisers should know about this registration. Only administrators see this.', 'cosplay-event-attendees-manager' ) . '</small><br><textarea name="ceam_member_notes[' . absint( $event->id ) . ']" rows="3">' . esc_textarea( $existing_member_notes ) . '</textarea></label></p>';
			$output .= '<p><button type="submit" name="ceam_submit_registration" value="1" class="ceam-button ceam-button--primary">' . esc_html( sprintf( __( 'Save registration for %s', 'cosplay-event-attendees-manager' ), $event->title ) ) . '</button></p>';
			$output .= '</form>' . $event_files_html . $event_gallery_html . '</div></div>';
		}

		// Item 3 (live inspection): an event whose registration window has not opened yet (or has already closed) used to vanish from this page without a word. Show it with the reason, so members can see when registration opens instead of wondering why the event is missing.
		$rendered_ids = array_map( 'intval', wp_list_pluck( $events, 'id' ) );
		$open_events  = $wpdb->get_results( "SELECT * FROM {$tables['events']} WHERE status = 'open' AND (start_date IS NOT NULL OR end_date IS NOT NULL) ORDER BY start_date ASC, id ASC" );
		foreach ( $open_events as $open_event ) {
			if ( in_array( (int) $open_event->id, $rendered_ids, true ) ) {
				continue;
			}
			if ( ! empty( $open_event->registration_open ) && $open_event->registration_open > $now ) {
				$reason = sprintf( __( 'Registration opens on %s.', 'cosplay-event-attendees-manager' ), date_i18n( get_option( 'date_format' ), strtotime( $open_event->registration_open ) ) );
			} elseif ( ! empty( $open_event->registration_close ) && $open_event->registration_close < $now ) {
				$reason = sprintf( __( 'Registration closed on %s.', 'cosplay-event-attendees-manager' ), date_i18n( get_option( 'date_format' ), strtotime( $open_event->registration_close ) ) );
			} else {
				$reason = __( 'Registration is not currently open for this event.', 'cosplay-event-attendees-manager' );
			}
			// 0.28.0 (Layout A): the same row shape as the
			// registrable events - head with the name and the
			// dates/venue line, then the reason - with no
			// button and no status chip (registration is not
			// open, so a chip would mislead).
			$open_meta = $this->event_row_meta( $open_event );
			$output .= '<div class="ceam-event-row" id="ceam-event-' . absint( $open_event->id ) . '"><div class="ceam-event-row-head">' . CEAM_Event_Gallery::render_cover_image( $open_event ) . '<h3 class="ceam-event-row-title ceam-title">' . esc_html( $open_event->title ) . '</h3>' . ( '' !== $open_meta ? '<p class="ceam-event-row-meta">' . esc_html( $open_meta ) . '</p>' : '' ) . '</div><div class="ceam-event-row-body"><p>' . esc_html( $reason ) . '</p>' . CEAM_Event_Files::render_event_files_for_member( (int) $open_event->id, get_current_user_id() ) . CEAM_Event_Gallery::render_member_gallery_area( (int) $open_event->id, get_current_user_id() ) . '</div></div>';
		}

		$output .= '</div>';

		return $output;
	}

	/**
	 * Render the public events list (0.34.0; archived events
	 * join the Past section in 0.34.2): [ceam_events_public].
	 *
	 * The public counterpart of the member registration list
	 * above, for a public events page any visitor can read.
	 * There is deliberately no login gate and no member-only
	 * data. 0.50.0: the list is a master list of cards, each
	 * with a Read More link to the event's own page, and the
	 * same shortcode renders that page when the request
	 * carries an event slug (render_public_event_detail()
	 * below) - the description, gallery and the rest moved
	 * there, so nothing on a card points a visitor at the
	 * members-only registration page to dead-end.
	 *
	 * Published events are listed, and the archived ones
	 * too, in the Past section. Every row needs a start
	 * date to be listed - an undated event has nothing to
	 * list it by - and 'draft' events are unpublished,
	 * never shown. An 'archived' event (the frozen
	 * historical-archive records, 0.26.0) is always past
	 * here, whatever its dates say. 0.42.0: undated
	 * (unplanned) events are never public, so they are
	 * excluded here entirely, archived ones included -
	 * before this release an archived row without a
	 * start date could sink into the Past section.
	 * Members see unplanned events instead, in the month
	 * view's "Dates to be confirmed" box.
	 *
	 * Upcoming events come first, soonest first. A published
	 * event is past once its end date - or its start date,
	 * when it has no end date - is before today; past events
	 * sit under their own "Past events" heading, most recent
	 * first across the published and archived rows together,
	 * each clearly marked as past. 0.50.0: a stored zero
	 * start date is excluded with the undated events, the
	 * same test the event's own page resolves by, so every
	 * card links to a page that answers. Past events
	 * stay listed and searchable rather than being hidden
	 * (the owner's decision, 2026-12-09). The search box
	 * mirrors the member directory's: a GET parameter
	 * (ceam_event_search) filtered server-side on the event
	 * name and location, across both sections and the
	 * archived rows.
	 *
	 * @return string HTML.
	 */
	public function render_events_public() {
		wp_enqueue_style( 'ceam-public' );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-events-public"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The events list is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}

		// 0.50.0: an event slug means the event's own page,
		// decided before the list's search is even read. A
		// slug that resolves to no public event has already
		// been answered with a real 404 on template_redirect;
		// if the shortcode is reached anyway, the answer is
		// the same generic not found for an unknown, draft or
		// unplanned event alike.
		$slug = self::requested_event_slug();
		if ( '' !== $slug ) {
			$event = self::resolve_public_event( $slug );
			if ( ! $event ) {
				return '<div class="ceam-events-public ceam-event-detail ceam-event-not-found"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-EVENT-012', __( 'Event not found.', 'cosplay-event-attendees-manager' ) ) ) . '</p>' . $this->events_back_link() . '</div>';
			}
			return $this->render_public_event_detail( $event );
		}

		$search = isset( $_GET['ceam_event_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ceam_event_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search filter, the same pattern as the member directory's ceam_member_search.
		$events = $this->public_event_rows( $search );

		$upcoming = array();
		$past     = array();
		foreach ( (array) $events as $event ) {
			// An archived event is always past on this
			// public list, whatever its dates say (0.34.2):
			// it never joins the upcoming list. The rule is
			// public_event_is_past(), shared with the event's
			// own page (0.50.0).
			if ( self::public_event_is_past( $event ) ) {
				$past[] = $event;
			} else {
				$upcoming[] = $event;
			}
		}
		// The query arrives soonest-first, which is the
		// upcoming order. The past list reads most recent
		// first across the published and archived rows
		// together, ordered by start date with the newest
		// row first on a tie (the order 0.34.0 got by
		// reversing the query order).
		usort(
			$past,
			function ( $a, $b ) {
				$date_a = ( ! empty( $a->start_date ) && '0000-00-00' !== $a->start_date ) ? $a->start_date : '';
				$date_b = ( ! empty( $b->start_date ) && '0000-00-00' !== $b->start_date ) ? $b->start_date : '';
				if ( $date_a === $date_b ) {
					if ( (int) $a->id === (int) $b->id ) {
						return 0;
					}
					return ( (int) $a->id < (int) $b->id ) ? 1 : -1;
				}
				return strcmp( $date_b, $date_a );
			}
		);

		$output  = '<div class="ceam-events-public">';
		$output .= '<form method="get" class="ceam-view-filters"><label>' . esc_html__( 'Search events', 'cosplay-event-attendees-manager' ) . ' <input type="search" name="ceam_event_search" value="' . esc_attr( $search ) . '"></label><button type="submit" class="ceam-button ceam-button--primary">' . esc_html__( 'Search', 'cosplay-event-attendees-manager' ) . '</button></form>';

		if ( empty( $upcoming ) && empty( $past ) ) {
			$output .= '<p>' . esc_html__( '' !== $search ? 'No events match your search.' : 'There are no events to show at the moment.', 'cosplay-event-attendees-manager' ) . '</p>';
			return $output . '</div>';
		}

		if ( ! empty( $upcoming ) ) {
			$output .= '<h2 class="ceam-title">' . esc_html__( 'Upcoming events', 'cosplay-event-attendees-manager' ) . '</h2>';
			$output .= '<div class="ceam-event-grid ceam-event-grid--upcoming">';
			foreach ( $upcoming as $event ) {
				$output .= $this->public_event_row( $event, false );
			}
			$output .= '</div>';
		}

		if ( ! empty( $past ) ) {
			$output .= '<h2 class="ceam-title">' . esc_html__( 'Past events', 'cosplay-event-attendees-manager' ) . '</h2>';
			$output .= '<div class="ceam-event-grid ceam-event-grid--past">';
			foreach ( $past as $event ) {
				$output .= $this->public_event_row( $event, true );
			}
			$output .= '</div>';
		}

		$output .= '</div>';
		return $output;
	}

	/**
	 * The event rows any visitor may see (0.57.0, split
	 * out of render_events_public() unchanged so the
	 * homepage shortcode below cannot drift from the
	 * public Events page): dated open, closed or archived
	 * events only, a stored zero start date excluded with
	 * the undated events, soonest first. Drafts and
	 * planned or unplanned events are never in here,
	 * whatever asks. A search narrows by name or location,
	 * exactly as the public list always has; no search is
	 * the whole public set. Splitting upcoming from past
	 * stays with public_event_is_past().
	 *
	 * @param string $search Search words, or '' for none.
	 * @return array Event rows.
	 */
	private function public_event_rows( $search = '' ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$sql    = "SELECT * FROM {$tables['events']} WHERE (status IN ('open','closed','archived') AND start_date IS NOT NULL AND start_date <> '0000-00-00')";
		$args   = array();
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$sql .= ' AND (title LIKE %s OR location LIKE %s)';
			$args = array( $like, $like );
		}
		$sql .= ' ORDER BY start_date ASC, id ASC';
		return $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the no-search query has no placeholders; the search query is prepared above.
	}

	/**
	 * Render the next few public events (0.57.0):
	 * [ceam_events_upcoming limit="3"], for the home page
	 * and anywhere else a short list belongs.
	 *
	 * This is the public Events page's Upcoming section
	 * and nothing else: the same public_event_rows() query,
	 * the same public_event_is_past() split, the same
	 * soonest-first order and the same card, so a draft, a
	 * planned or unplanned event, an archived event and a
	 * finished event can never appear here while they are
	 * kept off there. A planned event members are voting
	 * on stays members-only. No search box, no Past
	 * section and no heading of its own: the page supplies
	 * its Heading block, and the cards' names are the h3
	 * the Events page already prints under its h2.
	 *
	 * Placing this shortcode has no side effects. It is
	 * not [ceam_events_public], so the page carrying it
	 * never becomes the events page, no rewrite rule is
	 * built from it, and every Read More link is
	 * get_public_event_url(), addressed under the real
	 * published events page. While no such page exists
	 * those links take that helper's existing query form,
	 * as the Events list's own cards do in that state.
	 *
	 * limit defaults to 3. A plain whole number is kept
	 * between 1 and 12, so 0 shows one event and 99 shows
	 * twelve; anything else - words, a decimal, an empty
	 * value - is not guessed at and falls back to 3. There
	 * is no setting: how many cards a page wants belongs
	 * to that page. No upcoming event is a normal state,
	 * so its line carries no fault code (0.54.1); a
	 * database that is not ready is a real problem and
	 * keeps CEAM-GEN-003, as the Events page does.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string HTML.
	 */
	public function render_events_upcoming( $atts ) {
		wp_enqueue_style( 'ceam-public' );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-events-public ceam-events-upcoming"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The events list is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}
		$atts  = shortcode_atts( array( 'limit' => '3' ), $atts, 'ceam_events_upcoming' );
		$limit = trim( (string) $atts['limit'] );
		$limit = preg_match( '/^-?\d+$/', $limit ) ? max( 1, min( 12, (int) $limit ) ) : 3;

		$upcoming = array();
		foreach ( (array) $this->public_event_rows() as $event ) {
			if ( ! self::public_event_is_past( $event ) ) {
				$upcoming[] = $event;
			}
		}
		$upcoming = array_slice( $upcoming, 0, $limit );

		$output = '<div class="ceam-events-public ceam-events-upcoming">';
		if ( empty( $upcoming ) ) {
			return $output . '<p>' . esc_html__( 'There are no upcoming events to show at the moment. Please check back soon.', 'cosplay-event-attendees-manager' ) . '</p></div>';
		}
		$output .= '<div class="ceam-event-grid ceam-event-grid--upcoming">';
		foreach ( $upcoming as $event ) {
			$output .= $this->public_event_row( $event, false );
		}
		$output .= '</div></div>';
		return $output;
	}

	/**
	 * One event's card in the public list (0.34.0, a card
	 * since 0.50.0): the cover image where one is set, the
	 * name as a plain-text heading, the dates-and-venue line
	 * from event_row_meta(), and a Read More link to the
	 * event's own page. Strictly that - the description,
	 * gallery, postcode and event type live on the event's
	 * page now, and there is no excerpt. No status chip:
	 * those are member-only. A past event's card carries a
	 * modifier class (the stylesheet mutes it) and a "Past
	 * event" label, so it reads as finished at a glance.
	 *
	 * @param object $event   Event row.
	 * @param bool   $is_past Whether the event is past.
	 * @return string HTML.
	 */
	private function public_event_row( $event, $is_past ) {
		$html  = '<div class="ceam-event-row' . ( $is_past ? ' ceam-event-row--past' : '' ) . '">';
		// 0.46.0: the event's cover image, where one is
		// set, at the top of the card.
		$html .= CEAM_Event_Gallery::render_cover_image( $event );
		$html .= '<div class="ceam-event-row-head">';
		$html .= '<h3 class="ceam-event-row-title">' . esc_html( $event->title ) . '</h3>';
		if ( $is_past ) {
			$html .= '<p class="ceam-event-row-status"><span class="ceam-event-past-label">' . esc_html__( 'Past event', 'cosplay-event-attendees-manager' ) . '</span></p>';
		}
		$meta = $this->event_row_meta( $event );
		if ( '' !== $meta ) {
			$html .= '<p class="ceam-event-row-meta">' . esc_html( $meta ) . '</p>';
		}
		$html .= '</div>';
		$html .= '<p class="ceam-event-actions"><a class="ceam-event-read-more ceam-button ceam-button--secondary" href="' . esc_url( self::get_public_event_url( $event ) ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: event name. */ __( 'Read More about %s', 'cosplay-event-attendees-manager' ), $event->title ) ) . '">' . esc_html__( 'Read More', 'cosplay-event-attendees-manager' ) . '</a></p>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * The way back to the events list (0.50.0), shown at
	 * the top and foot of an event's page.
	 *
	 * @return string HTML.
	 */
	private function events_back_link() {
		return '<p class="ceam-event-back"><a class="ceam-event-back-link" href="' . esc_url( self::get_events_public_url() ) . '">' . esc_html__( 'Back to Events', 'cosplay-event-attendees-manager' ) . '</a></p>';
	}

	/**
	 * One public event's own page (0.50.0).
	 *
	 * The cover, the name, a "Past event" label where the
	 * event is finished, the dates, the venue and postcode
	 * with a directions link, the event type, the full
	 * description, the event's information fields
	 * (CEAM_Event_Info, which decides for itself which
	 * values this visitor may see), the activities where
	 * the event shows them publicly, the confirmed
	 * characters, and the approved gallery. Event files
	 * never appear here: they stay member-only.
	 *
	 * An upcoming open event ends with a link to the
	 * registration page, deep-linked to this event's row
	 * there. The registration window is not second-guessed
	 * here - an open event whose window has not opened or
	 * has closed still links, and the registration page
	 * explains the state, as it already does for its own
	 * rows. A closed, past or archived event gets no link.
	 *
	 * @param object $event Event row, already resolved as
	 *                      public.
	 * @return string HTML.
	 */
	private function render_public_event_detail( $event ) {
		$is_past  = self::public_event_is_past( $event );
		$location = isset( $event->location ) ? trim( (string) $event->location ) : '';
		$postcode = isset( $event->postcode ) ? trim( (string) $event->postcode ) : '';

		$html  = '<div class="ceam-events-public ceam-event-detail">';
		$html .= $this->events_back_link();
		$html .= CEAM_Event_Gallery::render_cover_image( $event );
		$html .= '<h2 class="ceam-title">' . esc_html( $event->title ) . '</h2>';
		if ( $is_past ) {
			$html .= '<p class="ceam-event-row-status"><span class="ceam-event-past-label">' . esc_html__( 'Past event', 'cosplay-event-attendees-manager' ) . '</span></p>';
		}
		$dates = self::event_dates_text( $event );
		if ( '' !== $dates ) {
			$html .= '<p class="ceam-event-detail-dates">' . esc_html( $dates ) . '</p>';
		}
		if ( '' !== $location || '' !== $postcode ) {
			$venue = implode( ', ', array_filter( array( $location, $postcode ) ) );
			$html .= '<p class="ceam-event-detail-location">' . esc_html( $venue ) . '</p>';
			$destination = trim( $location . ' ' . $postcode );
			$html       .= '<p class="ceam-event-directions"><a class="ceam-event-directions-link" href="' . esc_url( 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $destination ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get directions', 'cosplay-event-attendees-manager' ) . '</a></p>';
		}
		$event_type = isset( $event->event_type ) ? trim( (string) $event->event_type ) : '';
		if ( '' !== $event_type ) {
			$html .= '<p class="ceam-event-detail-type">' . esc_html( sprintf( /* translators: %s: the event's type, as typed in admin. */ __( 'Event type: %s', 'cosplay-event-attendees-manager' ), $event_type ) ) . '</p>';
		}
		if ( $event->description ) {
			$html .= '<div class="ceam-event-description">' . wp_kses_post( wpautop( $event->description ) ) . '</div>';
		}
		$html .= CEAM_Event_Info::render_for_event( $event );
		if ( ! empty( $event->show_activities_publicly ) ) {
			$html .= $this->public_event_activities( $event );
		}
		$html .= $this->public_event_characters( $event );
		// The approved gallery strip, each photo credited
		// where it has a credit, and since 0.80.0 each
		// photo opening in the same larger view as the
		// Gallery. Nothing renders with no approved photos.
		$html .= CEAM_Event_Gallery::render_public_gallery( (int) $event->id, $event->title );
		if ( ! $is_past && 'open' === $event->status ) {
			$registration_url = CEAM_Login_Box::page_url_for_shortcode( 'ceam_event_registration' );
			if ( $registration_url ) {
				$registration_url = add_query_arg( 'event', (int) $event->id, $registration_url ) . '#ceam-event-' . (int) $event->id;
				$html            .= '<p class="ceam-event-register"><a class="ceam-event-read-more ceam-event-register-link ceam-button ceam-button--primary" href="' . esc_url( $registration_url ) . '">' . esc_html__( 'Register for this event', 'cosplay-event-attendees-manager' ) . '</a></p>';
			}
		}
		$html .= $this->events_back_link();
		$html .= '</div>';
		return $html;
	}

	/**
	 * An event's activities on its public page (0.50.0),
	 * for an event that shows them publicly: its active
	 * slots in date, sort and ID order, grouped under their
	 * day, each as the slot name (and its activity, where
	 * one is set) with its times where it carries them.
	 * Nothing renders when the event has no active slots.
	 *
	 * @param object $event Event row.
	 * @return string HTML (possibly empty).
	 */
	private function public_event_activities( $event ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$slots  = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$tables['slots']} WHERE event_id = %d AND status = 'active' ORDER BY slot_date ASC, sort_order ASC, id ASC",
			(int) $event->id
		) );
		if ( empty( $slots ) ) {
			return '';
		}
		$html         = '<section class="ceam-event-activities-public"><h3 class="ceam-event-activities-title">' . esc_html__( 'Activities', 'cosplay-event-attendees-manager' ) . '</h3>';
		$current_date = null;
		foreach ( $slots as $slot ) {
			if ( $slot->slot_date !== $current_date ) {
				if ( null !== $current_date ) {
					$html .= '</ul></div>';
				}
				$current_date = $slot->slot_date;
				$html        .= '<div class="ceam-event-activities-day"><h4 class="ceam-event-activities-date">' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $slot->slot_date . ' 12:00:00' ) ) ) . '</h4><ul class="ceam-event-activities-list">';
			}
			$name = $slot->slot_name;
			if ( ! empty( $slot->activity ) ) {
				$name .= ' (' . $slot->activity . ')';
			}
			$times = '';
			if ( ! empty( $slot->start_time ) && ! empty( $slot->end_time ) ) {
				$times = substr( $slot->start_time, 0, 5 ) . ' ' . __( 'to', 'cosplay-event-attendees-manager' ) . ' ' . substr( $slot->end_time, 0, 5 );
			} elseif ( ! empty( $slot->start_time ) ) {
				$times = substr( $slot->start_time, 0, 5 );
			} elseif ( ! empty( $slot->end_time ) ) {
				$times = substr( $slot->end_time, 0, 5 );
			}
			$html .= '<li class="ceam-event-activity"><span class="ceam-event-activity-name">' . esc_html( $name ) . '</span>' . ( '' !== $times ? ' <span class="ceam-event-activity-time">' . esc_html( $times ) . '</span>' : '' ) . '</li>';
		}
		$html .= '</ul></div></section>';
		return $html;
	}

	/**
	 * The confirmed characters on an event's public page
	 * (0.50.0).
	 *
	 * Confirmed character registrations only - staff hold
	 * no character, and a pending or cancelled registration
	 * is not a promise - through their active daily
	 * allocations, grouped under their day in date,
	 * character name and user order. The catalogue row is
	 * taken whatever its status, so a past event still
	 * names a character since archived from the catalogue.
	 *
	 * Who is inside the costume follows the member's own
	 * profile visibility, exactly. A public, active member
	 * is named, linked to their profile, with their
	 * Facebook and Instagram links where they have set
	 * them, and the character carries the member's personal
	 * name for it where they have one. Everyone else - a
	 * private or members-only profile, no profile at all,
	 * an inactive member, a deleted account - is the master
	 * character and the day alone: no name, no link, no
	 * social links, no personal name. Email addresses and
	 * towns are never read here at all.
	 *
	 * Nothing renders at all while nobody is confirmed
	 * (0.87.2): Simon asked for the empty section to be
	 * hidden, because a past event whose characters are
	 * never linked otherwise showed a bare heading and an
	 * empty state line above its gallery. With one or
	 * more confirmed characters the section renders
	 * exactly as before.
	 *
	 * @param object $event Event row.
	 * @return string HTML (possibly empty).
	 */
	private function public_event_characters( $event ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = $wpdb->get_results( $wpdb->prepare(
			"SELECT da.allocation_date, da.user_id, c.character_name, u.ID AS wp_user_id, u.display_name, u.user_nicename, um_visibility.meta_value AS profile_visibility, um_status.meta_value AS member_status, mc.personal_name
			FROM {$tables['daily_allocations']} da
			INNER JOIN {$tables['registrations']} r ON r.id = da.registration_id AND r.event_id = da.event_id AND r.user_id = da.user_id
			INNER JOIN {$tables['characters']} c ON c.id = da.character_id
			LEFT JOIN {$wpdb->users} u ON u.ID = da.user_id
			LEFT JOIN {$wpdb->usermeta} um_visibility ON um_visibility.user_id = da.user_id AND um_visibility.meta_key = 'ceam_profile_visibility'
			LEFT JOIN {$wpdb->usermeta} um_status ON um_status.user_id = da.user_id AND um_status.meta_key = 'ceam_member_status'
			LEFT JOIN {$tables['member_characters']} mc ON mc.user_id = da.user_id AND mc.character_id = da.character_id
			WHERE da.event_id = %d AND da.status = 'active' AND r.status = 'confirmed' AND r.attendee_role = 'character'
			ORDER BY da.allocation_date ASC, c.character_name ASC, da.user_id ASC",
			(int) $event->id
		) );

		if ( empty( $rows ) ) {
			return '';
		}
		$html = '<section class="ceam-event-characters-public"><h3 class="ceam-event-characters-title">' . esc_html__( 'Confirmed characters', 'cosplay-event-attendees-manager' ) . '</h3>';
		$social_labels = CEAM_Member_Portal::get_social_link_definitions();
		$current_date  = null;
		foreach ( $rows as $row ) {
			if ( $row->allocation_date !== $current_date ) {
				if ( null !== $current_date ) {
					$html .= '</ul></div>';
				}
				$current_date = $row->allocation_date;
				$html        .= '<div class="ceam-event-characters-day"><h4 class="ceam-event-characters-date">' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row->allocation_date . ' 12:00:00' ) ) ) . '</h4><ul class="ceam-event-characters-list">';
			}
			$is_public = ! empty( $row->wp_user_id ) && 'public' === $row->profile_visibility && 'inactive' !== $row->member_status;
			$name      = $row->character_name;
			if ( $is_public && isset( $row->personal_name ) && '' !== trim( (string) $row->personal_name ) ) {
				$name = trim( (string) $row->personal_name );
			}
			$html .= '<li class="ceam-event-character"><span class="ceam-event-character-name">' . esc_html( $name ) . '</span>';
			if ( $is_public && '' !== trim( (string) $row->display_name ) ) {
				$profile_url = CEAM_Member_Portal::get_member_detail_url( (int) $row->user_id, isset( $row->user_nicename ) ? (string) $row->user_nicename : '' );
				$html       .= ' <span class="ceam-event-character-member"><a class="ceam-event-character-profile-link" href="' . esc_url( $profile_url ) . '">' . esc_html( $row->display_name ) . '</a></span>';
				$links       = CEAM_Member_Portal::get_member_social_links( (int) $row->user_id );
				$social      = '';
				foreach ( array( 'facebook', 'instagram' ) as $network ) {
					if ( empty( $links[ $network ] ) ) {
						continue;
					}
					$label   = isset( $social_labels[ $network ] ) ? $social_labels[ $network ] : $network;
					$social .= ( '' !== $social ? ' ' : '' ) . '<a class="ceam-social-link ceam-event-character-social-link" href="' . esc_url( $links[ $network ] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
				}
				if ( '' !== $social ) {
					$html .= ' <span class="ceam-event-character-social">' . $social . '</span>';
				}
			}
			$html .= '</li>';
		}
		$html .= '</ul></div></section>';
		return $html;
	}

	/**
	 * Whether an event can be voted on (0.43.0).
	 *
	 * Voting attaches to unplanned events only (the
	 * owner's decision, 2026-12-09): the event has no
	 * dates at all and is published - the events table's
	 * 'open' or 'closed' states. A dated, draft or
	 * archived event is never votable, so giving an
	 * event its dates closes its voting by itself.
	 *
	 * @param object $event Event row.
	 * @return bool
	 */
	public static function event_is_votable( $event ) {
		if ( ! $event ) {
			return false;
		}
		return self::event_date_is_empty( isset( $event->start_date ) ? $event->start_date : null )
			&& self::event_date_is_empty( isset( $event->end_date ) ? $event->end_date : null )
			&& in_array( isset( $event->status ) ? $event->status : '', array( 'open', 'closed' ), true );
	}

	/**
	 * Whether an event date value counts as "no date"
	 * (0.43.0): dates are only ever written through the
	 * event save's sanitiser, which stores null for an
	 * empty field; the empty string and the zero date
	 * are treated the same way, defensively.
	 *
	 * @param string|null $value Date value from an event row.
	 * @return bool
	 */
	private static function event_date_is_empty( $value ) {
		return null === $value || '' === $value || '0000-00-00' === $value;
	}

	/**
	 * A stored planned month as its YYYY-MM box key (0.49.0),
	 * or '' when there is none. The event save only ever writes
	 * the first of a real month; anything else in the column is
	 * treated as no month rather than trusted.
	 *
	 * @param string|null $value Stored planned_month.
	 * @return string YYYY-MM, or ''.
	 */
	private static function planned_month_key( $value ) {
		if ( ! $value ) {
			return '';
		}
		$month = DateTime::createFromFormat( '!Y-m-d', (string) $value );
		return $month && $month->format( 'Y-m-d' ) === (string) $value ? $month->format( 'Y-m' ) : '';
	}

	/**
	 * How many members would come to an event (0.43.0).
	 *
	 * @param int $event_id Event ID.
	 * @return int
	 */
	public static function event_vote_count( $event_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['event_votes']} WHERE event_id = %d", $event_id ) );
	}

	/**
	 * Whether a member has said they would come to an
	 * event (0.43.0).
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  WordPress user ID.
	 * @return bool
	 */
	public static function user_has_event_vote( $event_id, $user_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['event_votes']} WHERE event_id = %d AND user_id = %d LIMIT 1", $event_id, $user_id ) );
	}

	/**
	 * Handle a member's vote on an unplanned event
	 * (0.43.0).
	 *
	 * The group suggestion handler's pattern: the
	 * handler runs on init, checks the nonce, and leaves
	 * its result in a per-user transient the month view
	 * renders on the next page load - the handler then
	 * redirects back to the page the form was sent
	 * from, using the URL the form itself carries
	 * (0.45.1). One vote per member per event: casting
	 * inserts the member's row (the table's unique key
	 * makes a duplicate impossible), withdrawing
	 * deletes only their own row. A vote is accepted
	 * only for a votable event - unplanned and
	 * published; anything else is refused with a plain
	 * notice, and the stored votes of an event that has
	 * since been given dates are kept, just unreachable
	 * from the form.
	 *
	 * @return void
	 */
	public function handle_event_vote() {
		if ( ! isset( $_POST['ceam_event_vote'] ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['ceam_event_vote_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_event_vote_nonce'] ) ), 'ceam_event_vote' ) ) {
			// 0.53.0: a stale or missing nonce used to return
			// silently. Leave the generic security message in
			// the same per-user result transient every other
			// vote result uses, so the month view shows it on
			// this load. Nothing was saved, and the message
			// says nothing about which check failed.
			$this->leave_vote_result( get_current_user_id(), 'error', CEAM_Faults::nonce_message() );
			return;
		}
		$user_id  = get_current_user_id();
		$event_id = isset( $_POST['ceam_event_id'] ) ? absint( $_POST['ceam_event_id'] ) : 0;
		$action   = sanitize_text_field( wp_unslash( $_POST['ceam_event_vote'] ) );

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			$this->leave_vote_result( $user_id, 'error', CEAM_Faults::tag( 'CEAM-REG-027', __( 'Voting is unavailable at the moment. Please try again later.', 'cosplay-event-attendees-manager' ) ) );
			$this->redirect_back_from_vote();
		}

		// 0.54.0: planned events can carry a member-safe
		// summary of a private appearance enquiry, so voting
		// is for active CA Members and administrators only -
		// the same gate as registration - not any logged-in
		// account. The refusal names no event.
		if ( ! self::user_can_register( $user_id ) ) {
			$this->leave_vote_result( $user_id, 'error', CEAM_Faults::tag( 'CEAM-REG-050', __( 'Planned events and voting are for active CA Members only.', 'cosplay-event-attendees-manager' ) ) );
			$this->redirect_back_from_vote();
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$event  = $event_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d", $event_id ) ) : null;

		if ( ! self::event_is_votable( $event ) ) {
			$this->leave_vote_result( $user_id, 'error', CEAM_Faults::tag( 'CEAM-REG-028', __( 'That event cannot be voted on - voting is only open while an event has no dates.', 'cosplay-event-attendees-manager' ) ) );
			$this->redirect_back_from_vote();
		}

		if ( 'withdraw' === $action ) {
			$wpdb->delete( $tables['event_votes'], array( 'event_id' => $event_id, 'user_id' => $user_id ), array( '%d', '%d' ) );
			$this->leave_vote_result( $user_id, 'success', __( 'Your vote has been withdrawn.', 'cosplay-event-attendees-manager' ) );
		} elseif ( 'cast' === $action ) {
			if ( self::user_has_event_vote( $event_id, $user_id ) ) {
				$this->leave_vote_result( $user_id, 'success', CEAM_Faults::tag( 'CEAM-REG-029', __( 'You have already said you would come to this event.', 'cosplay-event-attendees-manager' ) ) );
			} else {
				$ok = $wpdb->insert(
					$tables['event_votes'],
					array(
						'event_id'   => $event_id,
						'user_id'    => $user_id,
						'created_at' => current_time( 'mysql' ),
					),
					array( '%d', '%d', '%s' )
				);
				$this->leave_vote_result( $user_id, $ok ? 'success' : 'error', $ok ? __( 'Thank you - your interest has been noted.', 'cosplay-event-attendees-manager' ) : CEAM_Faults::tag( 'CEAM-REG-030', __( 'Your vote could not be saved. Please try again.', 'cosplay-event-attendees-manager' ) ) );
			}
		} else {
			$this->leave_vote_result( $user_id, 'error', CEAM_Faults::tag( 'CEAM-REG-030', __( 'That vote did not look right. Please try again.', 'cosplay-event-attendees-manager' ) ) );
		}
		$this->redirect_back_from_vote();
	}

	/**
	 * Leave a vote result in the member's transient for
	 * the month view to render (0.43.0), as the group
	 * suggestion handler leaves its result for the
	 * suggestion form.
	 *
	 * @param int    $user_id Member's user ID.
	 * @param string $type    'success' or 'error'.
	 * @param string $message Plain-text message.
	 * @return void
	 */
	private function leave_vote_result( $user_id, $type, $message ) {
		set_transient( 'ceam_event_vote_result_' . $user_id, array( 'type' => $type, 'message' => $message ), 60 );
	}

	/**
	 * Redirect back to the page the vote form was sent
	 * from (0.43.0). The form carries that page's URL
	 * in a hidden field, and the redirect uses it once
	 * validated as a same-site URL (0.45.1) - relying
	 * on the Referer header alone proved unreliable
	 * and sent members to the home page instead. The
	 * referer, then the home page, remain the fallbacks
	 * when the field is missing or fails validation.
	 *
	 * @return void
	 */
	private function redirect_back_from_vote() {
		$target = '';
		if ( isset( $_POST['ceam_vote_return'] ) ) {
			$target = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['ceam_vote_return'] ) ), '' );
		}
		if ( ! $target ) {
			$target = wp_get_referer();
		}
		wp_safe_redirect( $target ? $target : home_url( '/' ) );
		exit;
	}

	/**
	 * The vote line under one unplanned event in the
	 * month view (0.43.0): how many members would come,
	 * and the member's own state - an "I would come to
	 * this" button, or "You said you would come" with a
	 * Withdraw button. A small POST form per event, no
	 * JavaScript, in the suggestion form's shape. The
	 * form also carries the current page's URL in a
	 * hidden field, so the handler can redirect back
	 * to this page (0.45.1).
	 *
	 * @param object $event     Event row.
	 * @param int    $count     The event's current vote count.
	 * @param bool   $has_voted Whether the viewing member has voted.
	 * @return string HTML.
	 */
	/**
	 * A planned event's description in the month view
	 * (0.54.0). For a converted appearance enquiry this is
	 * the administrator's member-safe summary, proposed
	 * exact date included; the raw enquiry is never read
	 * here. Plain text, escaped, line breaks kept.
	 *
	 * @param object $event Event row.
	 * @return string HTML, or '' with no description.
	 */
	private static function planned_summary_html( $event ) {
		$summary = isset( $event->description ) ? trim( (string) $event->description ) : '';
		return '' === $summary ? '' : '<div class="ceam-month-event-summary">' . nl2br( esc_html( $summary ) ) . '</div>';
	}

	private function event_vote_line( $event, $count, $has_voted ) {
		if ( $count > 0 ) {
			$count_text = sprintf(
				/* translators: %d: number of members who would come. */
				_n( '%d member would come', '%d members would come', $count, 'cosplay-event-attendees-manager' ),
				$count
			);
		} else {
			$count_text = __( 'No members yet', 'cosplay-event-attendees-manager' );
		}

		// The URL of the page being rendered, carried in
		// a hidden field so the handler can send the
		// member back here without relying on the
		// Referer header (0.45.1) - the login box's
		// pattern for the current page's URL.
		$return_url = home_url( '/' );
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$current = esc_url_raw( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
			if ( $current ) {
				$return_url = $current;
			}
		}

		$html  = '<div class="ceam-month-event-vote">';
		$html .= '<span class="ceam-month-event-vote-count">' . esc_html( $count_text ) . '</span> ';
		$html .= '<form class="ceam-event-vote-form" method="post">'
			. wp_nonce_field( 'ceam_event_vote', 'ceam_event_vote_nonce', true, false )
			. '<input type="hidden" name="ceam_event_id" value="' . absint( $event->id ) . '">'
			. '<input type="hidden" name="ceam_vote_return" value="' . esc_url( $return_url ) . '">';
		if ( $has_voted ) {
			$html .= '<span class="ceam-month-event-vote-state">' . esc_html__( 'You said you would come', 'cosplay-event-attendees-manager' ) . '</span> ';
			$html .= '<button type="submit" name="ceam_event_vote" value="withdraw" class="ceam-button ceam-button--danger-outline">' . esc_html__( 'Withdraw', 'cosplay-event-attendees-manager' ) . '</button>';
		} else {
			$html .= '<button type="submit" name="ceam_event_vote" value="cast" class="ceam-button ceam-button--primary">' . esc_html__( 'I would come to this', 'cosplay-event-attendees-manager' ) . '</button>';
		}
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * Render the members' month-by-month events view
	 * (0.42.0): [ceam_events_by_month].
	 *
	 * The companion to the public list above: where that
	 * list is for visitors, this one is members-only and
	 * looks ahead, in the Event Registration view's
	 * spirit - one box per month-year that has an event,
	 * stating the event's name and linking to its page.
	 * Dated future events (published - the events table's
	 * 'open' and 'closed' states - with a start date
	 * today or later) fill the month boxes, soonest
	 * first. Each event is one line: its name, the
	 * dates-and-venue line the other lists use, and a
	 * "View event" link. 0.50.3: that link goes to the
	 * event's own automatic page (0.50.0), built by the
	 * same helper as the public list's Read More, instead
	 * of the event's row on the member registration page.
	 * The event page carries the full details, any
	 * information this member may see and, for an upcoming
	 * open event, the registration link. Closed dated
	 * events have public pages too, so they link as well.
	 * If the site has no published events page, or an
	 * event somehow has no slug, the line carries no link
	 * rather than a button to the wrong place.
	 *
	 * Unplanned events (no exact dates) are never
	 * public, but members can see them here. 0.49.0: one
	 * with a current or future planned month sits in that
	 * month's box after the dated events, labelled "Exact
	 * dates to be confirmed"; one with no month, or a
	 * planned month that has passed, closes the view in a
	 * "Dates to be confirmed" box:
	 * name and location only, no dates and no
	 * registration link, because there is nothing to
	 * register for until dates are set. Under each one
	 * sits its vote line (0.43.0): how many members
	 * would come, and the member's own "I would come to
	 * this" button - or their voted state with a
	 * Withdraw button. Draft and archived events never
	 * appear in this view.
	 *
	 * @return string HTML.
	 */
	public function render_events_by_month() {
		wp_enqueue_style( 'ceam-public' );
		if ( ! is_user_logged_in() ) {
			return '<div class="ceam-events-by-month">' . CEAM_Login_Box::render( __( 'Please log in to see upcoming events.', 'cosplay-event-attendees-manager' ) ) . '</div>';
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			return '<div class="ceam-events-by-month"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The events list is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
		}

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$today  = current_time( 'Y-m-d' );

		$dated = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$tables['events']}
				WHERE status IN ('open','closed') AND start_date IS NOT NULL AND start_date >= %s
				ORDER BY start_date ASC, id ASC",
				$today
			)
		);

		// 0.54.0: planned events may carry a member-safe
		// summary of a private appearance enquiry, so they are
		// shown - and votable - to active CA Members and
		// administrators only. Dated events above are
		// unchanged: any logged-in account still sees them.
		$unplanned = self::user_can_register( get_current_user_id() ) ? $wpdb->get_results(
			"SELECT * FROM {$tables['events']}
			WHERE status IN ('open','closed') AND start_date IS NULL AND end_date IS NULL
			ORDER BY title ASC, id ASC"
		) : array();

		$output = '<div class="ceam-events-by-month">';

		// The result of the member's last vote, left in a
		// transient by handle_event_vote() (0.43.0), as the
		// group suggestion form renders its result.
		$vote_msg = get_transient( 'ceam_event_vote_result_' . get_current_user_id() );
		if ( $vote_msg ) {
			delete_transient( 'ceam_event_vote_result_' . get_current_user_id() );
			$type  = is_array( $vote_msg ) && isset( $vote_msg['type'] ) ? $vote_msg['type'] : 'info';
			$text  = is_array( $vote_msg ) && isset( $vote_msg['message'] ) ? $vote_msg['message'] : $vote_msg;
			$class = 'error' === $type ? 'ceam-notice--error' : 'ceam-notice--success';
			$role  = 'error' === $type ? 'alert' : 'status';
			$output .= '<div class="ceam-notice ' . $class . '" role="' . $role . '"><p>' . esc_html( $text ) . '</p></div>';
		}

		if ( empty( $dated ) && empty( $unplanned ) ) {
			$output .= '<p>' . esc_html__( 'No upcoming events are listed yet.', 'cosplay-event-attendees-manager' ) . '</p>';
			return $output . '</div>';
		}

		// 0.49.0: vote counts and the viewing member's own
		// votes for every unplanned event, wherever it sits,
		// in one query each (0.43.0).
		$vote_counts = array();
		$my_votes    = array();
		if ( ! empty( $unplanned ) ) {
			$unplanned_ids = array_map( 'absint', wp_list_pluck( $unplanned, 'id' ) );
			$id_list       = implode( ',', $unplanned_ids );
			foreach ( (array) $wpdb->get_results( "SELECT event_id, COUNT(*) AS votes FROM {$tables['event_votes']} WHERE event_id IN ({$id_list}) GROUP BY event_id" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded.
				$vote_counts[ (int) $row->event_id ] = (int) $row->votes;
			}
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT event_id FROM {$tables['event_votes']} WHERE user_id = %d AND event_id IN ({$id_list})", get_current_user_id() ) ) as $voted_id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer IDs from the database, imploded; the user ID is prepared.
				$my_votes[ (int) $voted_id ] = true;
			}
		}

		// 0.49.0: dated events and planned-month events share
		// a month box. The current month is the site timezone's
		// month (current_time), so an event planned for this
		// month stays in this month's box all month. A planned
		// month that has passed, and an event with no month at
		// all, close the view in Dates to be confirmed, so
		// neither ever disappears.
		$this_month = current_time( 'Y-m' );
		$boxes      = array();
		foreach ( (array) $dated as $event ) {
			$month_key = substr( (string) $event->start_date, 0, 7 );
			if ( ! isset( $boxes[ $month_key ] ) ) {
				$boxes[ $month_key ] = array( 'dated' => array(), 'planned' => array() );
			}
			$boxes[ $month_key ]['dated'][] = $event;
		}
		$unconfirmed = array();
		foreach ( (array) $unplanned as $event ) {
			$month_key = self::planned_month_key( isset( $event->planned_month ) ? $event->planned_month : null );
			if ( '' !== $month_key && $month_key >= $this_month ) {
				if ( ! isset( $boxes[ $month_key ] ) ) {
					$boxes[ $month_key ] = array( 'dated' => array(), 'planned' => array() );
				}
				$boxes[ $month_key ]['planned'][] = $event;
			} else {
				$unconfirmed[] = $event;
			}
		}
		ksort( $boxes );

		// 0.50.2: the boxes sit in their own wrapper, so the
		// alternating blue/pink top borders count boxes only.
		// A vote result notice above them can never shift the
		// sequence, and Dates to be confirmed, inside the same
		// wrapper, takes its turn after the month boxes.
		$output .= '<div class="ceam-month-boxes">';

		foreach ( $boxes as $month_key => $box ) {
			$output .= '<div class="ceam-month-box"><h2 class="ceam-title">' . esc_html( date_i18n( 'F Y', strtotime( $month_key . '-01 12:00:00' ) ) ) . '</h2><ul class="ceam-month-events">';
			// Dated events first, in date order from the query.
			foreach ( $box['dated'] as $event ) {
				$output .= '<li class="ceam-month-event">';
				$output .= '<span class="ceam-month-event-name">' . esc_html( $event->title ) . '</span>';
				$meta = $this->event_row_meta( $event );
				if ( '' !== $meta ) {
					$output .= ' <span class="ceam-month-event-meta">' . esc_html( $meta ) . '</span>';
				}
				// 0.50.3: the event's own page, the same
				// address Read More uses. The dated query
				// selects the whole row, slug included.
				if ( self::get_events_public_page() && ! empty( $event->slug ) ) {
					$output .= ' <a class="ceam-month-event-link ceam-button ceam-button--secondary" href="' . esc_url( self::get_public_event_url( $event ) ) . '">' . esc_html__( 'View event', 'cosplay-event-attendees-manager' ) . '</a>';
				}
				$output .= '</li>';
			}
			// Then planned events, alphabetical from the query,
			// labelled and carrying the existing vote control.
			// No registration link: there is nothing to register
			// for until exact dates are set.
			foreach ( $box['planned'] as $event ) {
				$output .= '<li class="ceam-month-event"><span class="ceam-month-event-name">' . esc_html( $event->title ) . '</span>';
				$output .= ' <span class="ceam-month-event-meta">' . esc_html__( 'Exact dates to be confirmed', 'cosplay-event-attendees-manager' ) . ( ! empty( $event->location ) ? ' - ' . esc_html( $event->location ) : '' ) . '</span>';
				$output .= self::planned_summary_html( $event );
				$output .= $this->event_vote_line( $event, isset( $vote_counts[ (int) $event->id ] ) ? $vote_counts[ (int) $event->id ] : 0, ! empty( $my_votes[ (int) $event->id ] ) );
				$output .= '</li>';
			}
			$output .= '</ul></div>';
		}

		if ( ! empty( $unconfirmed ) ) {
			$output .= '<div class="ceam-month-box ceam-month-box--unplanned"><h2 class="ceam-title">' . esc_html__( 'Dates to be confirmed', 'cosplay-event-attendees-manager' ) . '</h2>';
			$output .= '<p class="ceam-month-note">' . esc_html__( 'Registration opens once dates are set.', 'cosplay-event-attendees-manager' ) . '</p>';
			$output .= '<ul class="ceam-month-events">';
			foreach ( $unconfirmed as $event ) {
				$output .= '<li class="ceam-month-event"><span class="ceam-month-event-name">' . esc_html( $event->title ) . '</span>';
				$month_key = self::planned_month_key( isset( $event->planned_month ) ? $event->planned_month : null );
				if ( '' !== $month_key ) {
					// A planned month that has passed still names
					// its month here, rather than disappearing.
					$output .= ' <span class="ceam-month-event-meta">' . esc_html( sprintf(
						/* translators: %s: planned month and year, for example December 2027. */
						__( 'Planned: %s', 'cosplay-event-attendees-manager' ),
						date_i18n( 'F Y', strtotime( $month_key . '-01 12:00:00' ) )
					) ) . ( ! empty( $event->location ) ? ' - ' . esc_html( $event->location ) : '' ) . '</span>';
				} elseif ( ! empty( $event->location ) ) {
					$output .= ' <span class="ceam-month-event-meta">' . esc_html( $event->location ) . '</span>';
				}
				$output .= self::planned_summary_html( $event );
				$output .= $this->event_vote_line( $event, isset( $vote_counts[ (int) $event->id ] ) ? $vote_counts[ (int) $event->id ] : 0, ! empty( $my_votes[ (int) $event->id ] ) );
				$output .= '</li>';
			}
			$output .= '</ul></div>';
		}

		$output .= '</div></div>';
		return $output;
	}

	/**
	 * Get active catalogue characters visible in at least one slot on a date.
	 *
	 * Final eligibility is checked against every selected slot on submission.
	 *
	 * @param array $slots Slots for the date.
	 * @return array
	 */
	private function get_visible_characters_for_date( $slots ) {
		global $wpdb;
		$tables  = CEAM_Database::get_table_names();
		$slot_ids = array_map( 'absint', wp_list_pluck( $slots, 'id' ) );
		$placeholders = implode( ',', array_fill( 0, count( $slot_ids ), '%d' ) );

		$sql = "SELECT DISTINCT c.* FROM {$tables['characters']} c
			WHERE c.status = 'active'
			AND EXISTS (
				SELECT 1 FROM {$tables['slots']} s
				WHERE s.id IN ({$placeholders})
				AND NOT EXISTS (
					SELECT 1 FROM {$tables['slot_character_rules']} r
					WHERE r.character_id = c.id AND r.slot_id = s.id AND r.status = 'hidden'
				)
			)
			ORDER BY c.franchise ASC, c.character_name ASC, c.id ASC";

		$characters = $wpdb->get_results( $wpdb->prepare( $sql, $slot_ids ) );

		// Item 11 (live inspection): characters already at their
		// allocation limit were still offered in the dropdown and only
		// failed on save. Leave out a character that is full on every
		// activity on this date (a character full on some activities
		// but not others stays, because the member may only pick an
		// activity where it is still available; the save-time check
		// still guards that case). A member's own existing allocation
		// for this event does not count against them. 0.20.0: the
		// lookup covers pending registrations too, so a member
		// amending a pending request is not blocked by their own
		// inactive allocation.
		$event_id = $slots ? (int) $slots[0]->event_id : 0;
		$own_registration_id = $event_id ? (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d AND status IN ('confirmed','pending_approval')",
			$event_id,
			get_current_user_id()
		) ) : 0;
		$visible = array();
		foreach ( $characters as $character ) {
			if ( ! $this->character_is_full_for_date( $character, $slots, $event_id, $own_registration_id ) ) {
				$visible[] = $character;
			}
		}
		return $visible;
	}

	/**
	 * Whether a character is at its allocation limit on every
	 * activity on a date (ignoring activities where it is hidden).
	 *
	 * @param object $character Catalogue character row.
	 * @param array  $slots Slots on the date.
	 * @param int    $event_id Event ID.
	 * @param int    $exclude_registration_id Registration to ignore (the member's own).
	 * @return bool
	 */
	private function character_is_full_for_date( $character, $slots, $event_id, $exclude_registration_id ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$considered = 0;
		foreach ( $slots as $slot ) {
			$rule = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM {$tables['slot_character_rules']} WHERE slot_id = %d AND character_id = %d",
				$slot->id,
				$character->id
			) );
			if ( $rule && 'hidden' === $rule->status ) {
				continue;
			}
			$type  = $rule && 'inherit' !== $rule->allocation_type ? $rule->allocation_type : $character->allocation_type;
			if ( 'multiple' === $type ) {
				return false;
			}
			$limit = 'single' === $type ? 1 : ( 'capped' === $type ? ( $rule && 'capped' === $rule->allocation_type ? (int) $rule->allocation_limit : (int) $character->allocation_limit ) : 0 );
			if ( 'capped' === $type && $limit < 1 ) {
				continue;
			}
			$considered++;
			$count = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT da.registration_id) FROM {$tables['daily_allocations']} da JOIN {$tables['registration_slots']} rs ON rs.registration_id = da.registration_id WHERE da.event_id = %d AND da.character_id = %d AND da.allocation_date = %s AND da.status = 'active' AND rs.slot_id = %d AND rs.status = 'attending' AND da.registration_id != %d",
				$event_id,
				$character->id,
				$slot->slot_date,
				$slot->id,
				$exclude_registration_id
			) );
			if ( $count < $limit ) {
				return false;
			}
		}
		return $considered > 0;
	}

	/**
	 * Handle one costume photo upload (0.24.0, Stage 7, Q5).
	 *
	 * Modelled on the profile image upload
	 * (CEAM_Member_Portal::handle_profile_image_upload()): the
	 * same 5 MB limit and the same JPG/PNG/WebP types. The file
	 * input is nested (ceam_costume_image[event][slot]), so the
	 * per-slot entry is rebuilt into the flat shape
	 * media_handle_upload() expects.
	 *
	 * @param int $event_id Event ID.
	 * @param int $slot_id Slot (activity) ID.
	 * @return int|WP_Error Attachment ID, 0 when no file was
	 *                      chosen for this slot, WP_Error when a
	 *                      chosen file could not be accepted.
	 */
	private function handle_costume_upload( $event_id, $slot_id ) {
		if ( empty( $_FILES['ceam_costume_image']['name'][ $event_id ][ $slot_id ] ) ) {
			return 0;
		}
		$files      = $_FILES['ceam_costume_image']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file array is passed to media_handle_upload(), which validates it.
		$error_code = isset( $files['error'][ $event_id ][ $slot_id ] ) ? (int) $files['error'][ $event_id ][ $slot_id ] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_NO_FILE === $error_code ) {
			return 0;
		}
		if ( UPLOAD_ERR_OK !== $error_code ) {
			return new WP_Error( 'ceam_costume_upload', CEAM_Faults::tag( 'CEAM-REG-018', __( 'The costume photo upload failed.', 'cosplay-event-attendees-manager' ) ) );
		}
		$max_image_size = 5 * MB_IN_BYTES;
		if ( ! empty( $files['size'][ $event_id ][ $slot_id ] ) && (int) $files['size'][ $event_id ][ $slot_id ] > $max_image_size ) {
			return new WP_Error( 'ceam_costume_upload', CEAM_Faults::tag( 'CEAM-REG-018', __( 'The costume photo is too large.', 'cosplay-event-attendees-manager' ) ) );
		}
		$_FILES['ceam_costume_file'] = array(
			'name'     => $files['name'][ $event_id ][ $slot_id ],
			'type'     => isset( $files['type'][ $event_id ][ $slot_id ] ) ? $files['type'][ $event_id ][ $slot_id ] : '',
			'tmp_name' => isset( $files['tmp_name'][ $event_id ][ $slot_id ] ) ? $files['tmp_name'][ $event_id ][ $slot_id ] : '',
			'error'    => $error_code,
			'size'     => isset( $files['size'][ $event_id ][ $slot_id ] ) ? (int) $files['size'][ $event_id ][ $slot_id ] : 0,
		);
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$upload = media_handle_upload( 'ceam_costume_file', 0 );
		unset( $_FILES['ceam_costume_file'] );
		if ( is_wp_error( $upload ) ) {
			return $upload;
		}
		$mime = get_post_mime_type( $upload );
		if ( in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return (int) $upload;
		}
		wp_delete_attachment( $upload, true );
		return new WP_Error( 'ceam_costume_upload', CEAM_Faults::tag( 'CEAM-REG-018', __( 'The costume photo must be a JPG, PNG or WebP image.', 'cosplay-event-attendees-manager' ) ) );
	}

	/**
	 * Handle an AJAX registration submission.
	 *
	 * @return void
	 */
	public function handle_registration_ajax() {
		$_POST['ceam_submit_registration'] = 1;
		$this->handle_registration();
		wp_send_json_error( array( 'message' => CEAM_Faults::tag( 'CEAM-REG-023', __( 'The registration could not be processed.', 'cosplay-event-attendees-manager' ) ) ) );
	}

	/**
	 * Process a member registration submission.
	 *
	 * Each event is stored separately. A single daily allocation is shared by
	 * all selected activities on that date.
	 *
	 * @return void
	 */
	public function handle_registration() {
		// Per-event forms (0.18.3): each form submits a single event id in
		// ceam_events[] (hidden field), so only that event's required
		// questions, slots and character allocations are validated.
		// A multi-event submission still works the same way, event by event.
		if ( empty( $_POST['ceam_submit_registration'] ) ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( ! isset( $_POST['ceam_registration_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ceam_registration_nonce'] ) ), 'ceam_member_registration' )
		) {
			// 0.53.0: a stale or missing nonce used to return
			// silently (over AJAX that fell through to the
			// generic could-not-be-processed error). The
			// member now gets the generic security message
			// through the usual result route - a JSON error
			// over AJAX, the result transient otherwise.
			// Nothing was saved, and the message says nothing
			// about which check failed. A logged-out post
			// still returns above, exactly as before.
			$this->set_result( 'error', CEAM_Faults::nonce_message() );
			return;
		}

		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			$this->set_result( 'error', CEAM_Faults::tag( 'CEAM-GEN-003', __( 'Registration is unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) );
			return;
		}

		$user_id = get_current_user_id();

		// 0.20.0: only CA Members may register. This is checked
		// here as well as in render_registration(), so a save posted
		// directly (without the form) is refused too. 0.21.0: an
		// inactive member gets their own message, not the role one.
		if ( ! self::user_can_register( $user_id ) ) {
			if ( CEAM_Members::is_member_inactive( $user_id ) ) {
				$this->set_result( 'error', CEAM_Faults::tag( 'CEAM-REG-001', __( 'Your membership is currently inactive, so this registration was not saved.', 'cosplay-event-attendees-manager' ) ) );
				return;
			}
			$this->set_result( 'error', CEAM_Faults::tag( 'CEAM-REG-002', __( 'Event registration is for Cosplay Allstars members. Your account does not hold the CA Member role, so this registration was not saved.', 'cosplay-event-attendees-manager' ) ) );
			return;
		}

		$event_ids = isset( $_POST['ceam_events'] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ceam_events'] ) ) ) ) ) : array();
		sort( $event_ids, SORT_NUMERIC );

		if ( empty( $event_ids ) ) {
			$this->set_result( 'error', CEAM_Faults::tag( 'CEAM-REG-005', __( 'Select at least one event before saving.', 'cosplay-event-attendees-manager' ) ) );
			return;
		}

		$slots_input = isset( $_POST['ceam_slots'] ) ? (array) wp_unslash( $_POST['ceam_slots'] ) : array();
		$chars_input = isset( $_POST['ceam_characters'] ) ? (array) wp_unslash( $_POST['ceam_characters'] ) : array();
		// 0.88.0: the registration picker's no-JavaScript
		// fallback list submits on its own field. It is only
		// ever read where the picker field itself carries no
		// choice for that date, and the chosen ID then goes
		// through exactly the same validation below - the
		// fallback changes where the choice came from, never
		// how strictly it is checked.
		$chars_fallback_input = isset( $_POST['ceam_characters_fallback'] ) ? (array) wp_unslash( $_POST['ceam_characters_fallback'] ) : array();
		$roles_input = isset( $_POST['ceam_attendee_role'] ) ? (array) wp_unslash( $_POST['ceam_attendee_role'] ) : array();
		$notes_input = isset( $_POST['ceam_member_notes'] ) ? (array) wp_unslash( $_POST['ceam_member_notes'] ) : array();
		$costume_remove_input = isset( $_POST['ceam_costume_remove'] ) ? (array) wp_unslash( $_POST['ceam_costume_remove'] ) : array();

		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$now    = current_time( 'mysql' );

		// 0.24.0 (Stage 7, Q5): costume photo uploads are handled
		// before the transaction starts. media_handle_upload()
		// writes its own attachment rows, which a rollback of the
		// registration save could not undo anyway; uploading first
		// also means a bad file fails the whole save with a clear
		// message before anything is written. Only files for
		// activities actually ticked in this submission are read.
		$costume_uploads = array();
		if ( self::costume_photos_enabled() && ! empty( $_FILES['ceam_costume_image'] ) ) {
			foreach ( $event_ids as $upload_event_id ) {
				// 0.41.0: a staff registration holds no costume
				// photos either (they are part of attending as
				// a character), so its uploads are not even
				// processed - nothing is written to the Media
				// Library for a form saved as staff.
				if ( isset( $roles_input[ $upload_event_id ] ) && 'staff' === $roles_input[ $upload_event_id ] ) {
					continue;
				}
				$upload_slots = isset( $slots_input[ $upload_event_id ] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $slots_input[ $upload_event_id ] ) ) ) ) : array();
				foreach ( $upload_slots as $upload_slot_id ) {
					$uploaded_id = $this->handle_costume_upload( $upload_event_id, $upload_slot_id );
					if ( is_wp_error( $uploaded_id ) ) {
						$this->set_result( 'error', CEAM_Faults::tag( 'CEAM-REG-018', __( 'A costume photo could not be uploaded. Use a JPG, PNG or WebP image no larger than 5 MB. No changes have been saved.', 'cosplay-event-attendees-manager' ) ) );
						return;
					}
					if ( $uploaded_id > 0 ) {
						$costume_uploads[ $upload_event_id ][ $upload_slot_id ] = $uploaded_id;
					}
				}
			}
		}

		$wpdb->query( 'START TRANSACTION' );
		$error = '';
		// 0.20.0: the status each saved registration ended up
		// with, for the confirmation message. The summary itself
		// is built after the commit by build_combined_summary(),
		// so it covers every current registration, not just the
		// ones in this submission.
		$saved_statuses = array();
		// 0.23.0 (Stage 6, Q3): what each saved event's admin
		// alert should say - a new registration (including a
		// re-registration of a withdrawn one) or an amendment of
		// a live one. The alerts themselves are sent after the
		// commit below, never inside the transaction.
		$mail_events = array();
		// 0.28.0 (Layout A): the event a save was attempted for,
		// so the result message can be delivered back at that
		// event's row (see set_result()).
		$attempted_event_id = 0;

		foreach ( $event_ids as $event_id ) {
			$attempted_event_id = $event_id;
			// 0.74.0: the event row is locked first, as the
			// other event writers lock it, and the time is
			// read again after any costume uploads and any
			// wait for that lock. A form opened before the
			// character lock, or an upload that crosses it,
			// is therefore judged at the time it is saved,
			// and two member saves for one event cannot
			// interleave their allocation checks.
			$event = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$tables['events']} WHERE id = %d FOR UPDATE", $event_id )
			);
			$now = current_time( 'mysql' );

			if ( ! $event || 'open' !== $event->status ||
				( $event->registration_open && $event->registration_open > $now ) ||
				( $event->registration_close && $event->registration_close < $now )
			) {
				$error = CEAM_Faults::tag( 'CEAM-REG-006', __( 'One of the selected events is no longer open for registration. No changes have been saved.', 'cosplay-event-attendees-manager' ) );
				break;
			}

			// 0.42.0: an unplanned event (both dates empty)
			// is not registrable. It never appears in the
			// registration list, and a directly posted save
			// against it is refused here too.
			if ( empty( $event->start_date ) && empty( $event->end_date ) ) {
				$error = CEAM_Faults::tag( 'CEAM-REG-007', __( 'One of the selected events has no dates yet, so registration is not open for it. No changes have been saved.', 'cosplay-event-attendees-manager' ) );
				break;
			}

			$selected_slots = isset( $slots_input[ $event_id ] ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) $slots_input[ $event_id ] ) ) ) ) : array();
			if ( empty( $selected_slots ) ) {
				$error = CEAM_Faults::tag( 'CEAM-REG-008', __( 'Select at least one attendance activity for each event you selected.', 'cosplay-event-attendees-manager' ) );
				break;
			}

			sort( $selected_slots, SORT_NUMERIC );
			$slot_placeholders = implode( ',', array_fill( 0, count( $selected_slots ), '%d' ) );

			$locked_slots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$tables['slots']}
					WHERE id IN ({$slot_placeholders}) AND event_id = %d AND status = 'active'
					ORDER BY id ASC FOR UPDATE",
					array_merge( $selected_slots, array( $event_id ) )
				)
			);

			if ( count( $locked_slots ) !== count( $selected_slots ) ) {
				$error = CEAM_Faults::tag( 'CEAM-REG-009', __( 'One or more selected attendance activities are no longer available. No changes have been saved.', 'cosplay-event-attendees-manager' ) );
				break;
			}

			$submitted_fields = isset($_POST['ceam_field_responses'][$event_id]) ? (array)wp_unslash($_POST['ceam_field_responses'][$event_id]) : array();
			$active_fields = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$tables['event_fields']} WHERE event_id=%d AND is_active=1",$event_id));
			$field_values=array();
			foreach($active_fields as $field){$fid=(int)$field->id;$value=isset($submitted_fields[$fid])?$submitted_fields[$fid]:'';if('checkbox'===$field->field_type){$value=isset($submitted_fields[$fid])?'1':'0';}elseif(in_array($field->field_type,array('textarea','long_text'),true)){$value=sanitize_textarea_field($value);}else{$value=sanitize_text_field($value);}
				if($field->is_required&&(''===trim($value)||('checkbox'===$field->field_type&&'1'!==$value))){$error=CEAM_Faults::tag( 'CEAM-REG-010', sprintf(__('Please answer the required question: %s','cosplay-event-attendees-manager'),$field->field_label) );break;}
				if(in_array($field->field_type,array('select','dropdown'),true)&&''!==$value&&!in_array($value,array_map('trim',preg_split('/\\r?\\n/',(string)$field->field_options)),true)){$error=CEAM_Faults::tag( 'CEAM-REG-011', __( 'Invalid event question answer.', 'cosplay-event-attendees-manager' ) );break;}
				if(in_array($field->field_type,array('yesno','yes_no'),true)&&''!==$value&&!in_array($value,array('yes','no'),true)){$error=CEAM_Faults::tag( 'CEAM-REG-011', __( 'Invalid event question answer.', 'cosplay-event-attendees-manager' ) );break;}
				$field_values[$fid]=$value;
			}
			if($error){break;}
			$slots_by_date = array();
			foreach ( $locked_slots as $slot ) {
				$slots_by_date[ $slot->slot_date ][] = $slot;
			}

			// Item 12 (live inspection): rejected submissions used to
			// burn registration IDs. The registration row was inserted
			// first and the character/allocation checks ran afterwards,
			// so a failed save rolled the row back but MySQL had already
			// consumed the AUTO_INCREMENT value (IDs 3 and 5 went missing
			// this way). Validate characters and allocation limits
			// before any row is written, so a rejected submission writes
			// nothing at all.
			// Read-only lookup first: the member's own registration (0
			// for a new one) is excluded from the allocation counts
			// below, so re-saving with the same character still works.
			// 0.20.0: the status is read too, because it decides what
			// the registration ends up as - a member re-save must
			// never confirm a registration on its own. Only a
			// registration that is already confirmed stays confirmed;
			// a new registration, a pending one being amended, and a
			// withdrawn one being re-registered all end up as
			// pending_approval, so an administrator approves them.
			$existing_registration = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, status, attendee_role FROM {$tables['registrations']} WHERE event_id = %d AND user_id = %d FOR UPDATE",
					$event_id,
					$user_id
				)
			);
			$registration_id = $existing_registration ? (int) $existing_registration->id : 0;
			$existing_status = $existing_registration ? $existing_registration->status : '';
			$new_status      = ( 'confirmed' === $existing_status ) ? 'confirmed' : 'pending_approval';
			$member_notes    = isset( $notes_input[ $event_id ] ) ? sanitize_textarea_field( $notes_input[ $event_id ] ) : '';
			// 0.41.0: the member's role for this event. A staff
			// registration carries no characters: the validation
			// loop below and the allocation writes at the end
			// both run over $character_dates, which is empty
			// for staff, so character picks submitted with a
			// staff save are ignored - and the rebuild's
			// delete further down has already cleared any
			// allocations the registration previously held.
			// Anything other than the exact 'staff' value is a
			// character registration, as before this release.
			$attendee_role   = isset( $roles_input[ $event_id ] ) && 'staff' === $roles_input[ $event_id ] ? 'staff' : 'character';
			$is_staff        = 'staff' === $attendee_role;
			$date_characters = array();
			$character_dates = $is_staff ? array() : $slots_by_date;

			// 0.74.0: the character lock, on the server and
			// inside the transaction, before any character
			// validation or write. Administrators override
			// it here and on the Registrations screen.
			//
			// A live character registration, confirmed or
			// pending, must come back with its role, exactly
			// its still-active activities and exactly its
			// character for every attended date. Activities
			// are part of the choice because allocation is
			// per activity: adding one could grab a Single
			// or Capped place, dropping one could free it,
			// and a new date would need a new character.
			// An activity an administrator has since
			// cancelled is not demanded back, because the
			// member form cannot select it. Questions,
			// notes and costume photos still follow the
			// ordinary registration close.
			//
			// A live staff registration holds no character
			// place, so its activities and details stay
			// editable, but it cannot become a character.
			// With no live registration, a withdrawn one
			// included, no character registration can be
			// started or restarted online after the lock:
			// a late new request could take a place freed
			// by a genuine withdrawal, and withdrawal
			// followed by re-registering must never be a
			// way to change character. Staff registration
			// stays open until the ordinary close, and
			// withdrawal itself is unchanged, so nobody who
			// genuinely cannot attend is trapped. An
			// administrator can still add or restore a
			// character registration deliberately.
			if ( self::character_choices_locked( $event, $now ) && ! current_user_can( 'manage_options' ) ) {
				$lock_label  = self::character_lock_label( self::character_lock_time( $event ) );
				$is_live     = in_array( $existing_status, array( 'confirmed', 'pending_approval' ), true );
				$stored_role = $existing_registration && isset( $existing_registration->attendee_role ) && 'staff' === $existing_registration->attendee_role ? 'staff' : 'character';
				if ( ! $is_live && ! $is_staff ) {
					$error = CEAM_Faults::tag( 'CEAM-REG-052', sprintf(
						/* translators: %s: date and time character choices locked. */
						__( 'Character choices locked at %s, so a character registration cannot be started or restarted online. You can still register as staff while registration is open, or contact an administrator. No changes have been saved.', 'cosplay-event-attendees-manager' ),
						$lock_label
					) );
				} elseif ( $is_live && $attendee_role !== $stored_role ) {
					$error = CEAM_Faults::tag( 'CEAM-REG-051', sprintf(
						/* translators: %s: date and time character choices locked. */
						__( 'Character choices locked at %s, so that change cannot be made online. No changes have been saved. Contact an administrator if your character must change.', 'cosplay-event-attendees-manager' ),
						$lock_label
					) );
				} elseif ( $is_live && 'character' === $stored_role ) {
					$stored_slots = $wpdb->get_results( $wpdb->prepare(
						"SELECT s.id, s.slot_date FROM {$tables['registration_slots']} rs JOIN {$tables['slots']} s ON s.id = rs.slot_id WHERE rs.registration_id = %d AND rs.status = 'attending' AND s.event_id = %d AND s.status = 'active' ORDER BY s.id ASC",
						$registration_id,
						$event_id
					) );
					$stored_slot_ids   = array();
					$stored_characters = array();
					foreach ( (array) $stored_slots as $stored_slot ) {
						$stored_slot_ids[] = (int) $stored_slot->id;
						$stored_characters[ $stored_slot->slot_date ] = 0;
					}
					// Any allocation status: a confirmed
					// registration holds active rows and a
					// pending one records its request as
					// inactive rows, one per date either way.
					foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT allocation_date, character_id FROM {$tables['daily_allocations']} WHERE registration_id = %d", $registration_id ) ) as $stored_allocation ) {
						if ( isset( $stored_characters[ $stored_allocation->allocation_date ] ) ) {
							$stored_characters[ $stored_allocation->allocation_date ] = (int) $stored_allocation->character_id;
						}
					}
					$submitted_characters = array();
					foreach ( $slots_by_date as $date => $date_slots ) {
						$submitted_characters[ $date ] = isset( $chars_input[ $event_id ][ $date ] ) ? absint( $chars_input[ $event_id ][ $date ] ) : 0;
					}
					ksort( $stored_characters );
					ksort( $submitted_characters );
					if ( $selected_slots !== $stored_slot_ids || $submitted_characters !== $stored_characters ) {
						$error = CEAM_Faults::tag( 'CEAM-REG-051', sprintf(
							/* translators: %s: date and time character choices locked. */
							__( 'Character choices locked at %s, so that change cannot be made online. No changes have been saved. Contact an administrator if your character must change.', 'cosplay-event-attendees-manager' ),
							$lock_label
						) );
					}
				}
				if ( $error ) {
					break;
				}
			}

			foreach ( $character_dates as $date => $date_slots ) {
				$character_id = isset( $chars_input[ $event_id ][ $date ] ) ? absint( $chars_input[ $event_id ][ $date ] ) : 0;
				if ( ! $character_id && isset( $chars_fallback_input[ $event_id ][ $date ] ) ) {
					$character_id = absint( $chars_fallback_input[ $event_id ][ $date ] );
				}
				// 0.88.0: the character refusals below name the
				// character, the date and, where one activity is
				// responsible, the activity, so a member whose
				// choice went stale between loading the page and
				// saving can see exactly what to change. The
				// checks themselves are exactly as strict as
				// they were.
				$character_date_label = date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) );
				if ( ! $character_id ) {
					$error = CEAM_Faults::tag( 'CEAM-REG-012', __( 'Choose one character for every date on which you are attending.', 'cosplay-event-attendees-manager' ) );
					break 2;
				}

				$character = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$tables['characters']} WHERE id = %d AND status = 'active'",
						$character_id
					)
				);
				if ( ! $character ) {
					$character_any = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT * FROM {$tables['characters']} WHERE id = %d",
							$character_id
						)
					);
					$error = CEAM_Faults::tag( 'CEAM-REG-013', sprintf(
						/* translators: 1: character name, 2: date. */
						__( 'The character %1$s is no longer available for %2$s. Choose another character. No changes have been saved.', 'cosplay-event-attendees-manager' ),
						$character_any ? $character_any->character_name : __( 'you chose', 'cosplay-event-attendees-manager' ),
						$character_date_label
					) );
					break 2;
				}
				// 0.28.0: a Reserved character can only be newly
				// claimed by its assigned member. An allocation
				// this registration already holds for this date
				// may stay (Simon's Q2) - that exact case is
				// looked for before refusing.
				if ( CEAM_Character_Admin::reserved_blocked_for( $character, $user_id ) ) {
					$already_held = $registration_id ? (int) $wpdb->get_var( $wpdb->prepare(
						"SELECT id FROM {$tables['daily_allocations']} WHERE registration_id = %d AND allocation_date = %s AND character_id = %d LIMIT 1",
						$registration_id,
						$date,
						$character_id
					) ) : 0;
					if ( ! $already_held ) {
						$error = CEAM_Faults::tag( 'CEAM-REG-014', sprintf(
							/* translators: 1: character name, 2: date. */
							__( 'The character %1$s is reserved for another member on %2$s. Choose another character. No changes have been saved.', 'cosplay-event-attendees-manager' ),
							$character->character_name,
							$character_date_label
						) );
						break 2;
					}
				}
				// Kept from the validation loop; the confirmation
				// summary now reads the saved rows back (see
				// build_combined_summary()), so it always covers
				// every current registration.
				$date_characters[ $date ] = $character;

				foreach ( $date_slots as $slot ) {
					$rule = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT * FROM {$tables['slot_character_rules']} WHERE slot_id = %d AND character_id = %d",
							$slot->id,
							$character_id
						)
					);

					if ( $rule && 'hidden' === $rule->status ) {
						$error = CEAM_Faults::tag( 'CEAM-REG-015', sprintf(
							/* translators: 1: character name, 2: date, 3: activity name. */
							__( 'The character %1$s is not available for the %3$s on %2$s. Review your character and activities.', 'cosplay-event-attendees-manager' ),
							$character->character_name,
							$character_date_label,
							$slot->slot_name . ( $slot->activity ? ' (' . $slot->activity . ')' : '' )
						) );
						break 3;
					}

					$type  = $rule && 'inherit' !== $rule->allocation_type ? $rule->allocation_type : $character->allocation_type;
					$limit = 'single' === $type ? 1 : ( 'capped' === $type ? ( $rule && 'capped' === $rule->allocation_type ? (int) $rule->allocation_limit : (int) $character->allocation_limit ) : 0 );

					if ( 'capped' === $type && $limit < 1 ) {
						$error = CEAM_Faults::tag( 'CEAM-REG-016', __( 'A character allocation rule is incorrectly configured. Please contact an administrator.', 'cosplay-event-attendees-manager' ) );
						break 3;
					}

					if ( 'multiple' !== $type ) {
						$count = (int) $wpdb->get_var(
							$wpdb->prepare(
								"SELECT COUNT(DISTINCT da.id)
								FROM {$tables['daily_allocations']} da
								INNER JOIN {$tables['registration_slots']} rs ON rs.registration_id = da.registration_id
								WHERE da.character_id = %d
								AND da.allocation_date = %s
								AND da.status = 'active'
								AND rs.slot_id = %d
								AND rs.status = 'attending'
								AND da.registration_id != %d",
								$character_id,
								$date,
								$slot->id,
								$registration_id
							)
						);

						if ( $count >= $limit ) {
							$error = CEAM_Faults::tag( 'CEAM-REG-017', sprintf(
								/* translators: 1: character name, 2: date, 3: activity name. */
								__( 'The character %1$s has reached its allocation limit for the %3$s on %2$s. Choose another character or change your activities.', 'cosplay-event-attendees-manager' ),
								$character->character_name,
								$character_date_label,
								$slot->slot_name . ( $slot->activity ? ' (' . $slot->activity . ')' : '' )
							) );
							break 3;
						}
					}
				}
			}

			// 0.24.0 (Stage 7, Q5): costume photos live on the
			// registration slot rows this save deletes and rebuilds
			// just below, so read them first; the rebuild carries
			// each photo over unless it was replaced by a new
			// upload or the member ticked Remove.
			$previous_costume_images = array();
			if ( $registration_id ) {
				$previous_costume_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT slot_id, costume_image_id FROM {$tables['registration_slots']} WHERE registration_id = %d",
						$registration_id
					)
				);
				foreach ( $previous_costume_rows as $previous_costume_row ) {
					$previous_costume_images[ (int) $previous_costume_row->slot_id ] = (int) $previous_costume_row->costume_image_id;
				}
			}

			if ( $registration_id ) {
				$wpdb->update(
					$tables['registrations'],
					array( 'status' => $new_status, 'member_notes' => $member_notes, 'attendee_role' => $attendee_role, 'updated_at' => $now ),
					array( 'id' => $registration_id ),
					array( '%s', '%s', '%s', '%s' ),
					array( '%d' )
				);
				$wpdb->delete( $tables['registration_slots'], array( 'registration_id' => $registration_id ), array( '%d' ) );
				$wpdb->delete( $tables['daily_allocations'], array( 'registration_id' => $registration_id ), array( '%d' ) );
			} else {
				$inserted = $wpdb->insert(
					$tables['registrations'],
					array(
						'event_id'      => $event_id,
						'user_id'       => $user_id,
						'status'        => $new_status,
						'member_notes'  => $member_notes,
						'attendee_role' => $attendee_role,
						'created_at'    => $now,
						'updated_at'    => $now,
					),
					array( '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
				);
				if ( false === $inserted ) {
					$error = CEAM_Faults::tag( 'CEAM-REG-019', __( 'The registration could not be created. No changes have been saved.', 'cosplay-event-attendees-manager' ) );
					break;
				}
				$registration_id = (int) $wpdb->insert_id;
			}

			foreach($field_values as $field_id=>$field_value){$saved=$wpdb->query($wpdb->prepare("INSERT INTO {$tables['field_responses']} (registration_id,event_field_id,response_value,created_at,updated_at) VALUES (%d,%d,%s,%s,%s) ON DUPLICATE KEY UPDATE response_value=VALUES(response_value),updated_at=VALUES(updated_at)",$registration_id,$field_id,$field_value,$now,$now));if(false===$saved){$error=CEAM_Faults::tag( 'CEAM-REG-020', __( 'Event question responses could not be saved.', 'cosplay-event-attendees-manager' ) );break 2;}}
			foreach ( $locked_slots as $slot ) {
				// 0.24.0 (Stage 7, Q5): the costume photo for this
				// activity - a new upload wins, then an explicit
				// Remove, then the photo carried over from the
				// previous save. Removing only clears the reference;
				// the file stays in the Media Library, exactly as
				// removing a profile image behaves.
				$costume_image_id = isset( $previous_costume_images[ (int) $slot->id ] ) ? $previous_costume_images[ (int) $slot->id ] : 0;
				if ( ! empty( $costume_remove_input[ $event_id ][ (int) $slot->id ] ) ) {
					$costume_image_id = 0;
				}
				if ( isset( $costume_uploads[ $event_id ][ (int) $slot->id ] ) ) {
					$costume_image_id = $costume_uploads[ $event_id ][ (int) $slot->id ];
				}
				// 0.41.0: a staff registration stores no costume
				// photo links either - the photos are part of
				// attending as a character. The files stay in
				// the Media Library, exactly as a Remove
				// behaves; only the link is dropped.
				if ( $is_staff ) {
					$costume_image_id = 0;
				}
				$inserted = $wpdb->insert(
					$tables['registration_slots'],
					array(
						'registration_id' => $registration_id,
						'slot_id'         => (int) $slot->id,
						'status'          => 'attending',
						'costume_image_id' => $costume_image_id,
						'created_at'      => $now,
						'updated_at'      => $now,
					),
					array( '%d', '%d', '%s', '%d', '%s', '%s' )
				);
				if ( false === $inserted ) {
					$error = CEAM_Faults::tag( 'CEAM-REG-021', __( 'Attendance activities could not be saved. No changes have been saved.', 'cosplay-event-attendees-manager' ) );
					break 2;
				}
			}

			// 0.41.0: for a staff registration $character_dates
			// is empty, so this loop writes no allocations -
			// the staff member attends without a character.
			foreach ( $character_dates as $date => $date_slots ) {
				$character_id = absint( $chars_input[ $event_id ][ $date ] );
				// 0.20.0: only a confirmed registration holds an active
				// allocation. A pending registration records the
				// requested character as an inactive allocation, so it
				// does not count against the allocation limit and does
				// not show in the event character list until an
				// administrator approves it - but the member can still
				// see what they asked for.
				$inserted = $wpdb->insert(
					$tables['daily_allocations'],
					array(
						'registration_id' => $registration_id,
						'event_id'        => $event_id,
						'allocation_date' => $date,
						'character_id'    => $character_id,
						'user_id'         => $user_id,
						'status'          => ( 'confirmed' === $new_status ) ? 'active' : 'inactive',
						'created_at'      => $now,
						'updated_at'      => $now,
					),
					array( '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s' )
				);
				if ( false === $inserted ) {
					$error = CEAM_Faults::tag( 'CEAM-REG-022', __( 'Daily character allocations could not be saved. No changes have been saved.', 'cosplay-event-attendees-manager' ) );
					break 2;
				}
			}

			$saved_statuses[] = $new_status;
			$mail_events[]    = array(
				'event_id' => $event_id,
				'action'   => ( $existing_registration && 'withdrawn' !== $existing_status ) ? 'amended' : 'registered',
			);
		}

		if ( $error ) {
			$wpdb->query( 'ROLLBACK' );
			$this->set_result( 'error', $error, '', $attempted_event_id );
			return;
		}

		$wpdb->query( 'COMMIT' );

		// 0.23.0 (Stage 6, Q3): tell the admin recipient about
		// each registration saved here. This runs after the
		// commit and before set_result() (which exits), so a
		// failed save sends nothing and a mail problem cannot
		// affect the save. There is deliberately no receipt
		// email to the member (Q1: No).
		foreach ( $mail_events as $mail_event ) {
			CEAM_Mail::notify_admin_registration( $user_id, $mail_event['event_id'], $mail_event['action'] );
		}

		// 0.20.0: the message says whether anything is still
		// awaiting approval; the summary lists what was saved.
		$has_pending   = in_array( 'pending_approval', $saved_statuses, true );
		$has_confirmed = in_array( 'confirmed', $saved_statuses, true );
		if ( $has_pending && ! $has_confirmed ) {
			$message = __( 'Your event registration has been saved and is awaiting approval.', 'cosplay-event-attendees-manager' );
		} elseif ( $has_confirmed && ! $has_pending ) {
			$message = __( 'Your event registration has been saved.', 'cosplay-event-attendees-manager' );
		} else {
			$message = __( 'Your event registrations have been saved. Some are awaiting approval.', 'cosplay-event-attendees-manager' );
		}
		// 0.20.0 fix: the summary covers ALL of the member's
		// current registrations (Simon's decision, 2026-12-06),
		// not only the event(s) in this submission - saving a
		// second event no longer replaces the first event's
		// summary with one that mentions only the second. The
		// just-saved event(s) come first. The same HTML goes to
		// the AJAX modal and the non-AJAX fallback notice, which
		// both read it from set_result().
		$this->set_result( 'success', $message, $this->build_combined_summary( $user_id, $event_ids ), $event_ids[0] );
	}

	/**
	 * Summary of one saved registration (0.20.0, Stage 3).
	 *
	 * Event, status, and per date the character and the activities.
	 * Every value is escaped here, so the result is safe to output
	 * as HTML in the confirmation modal and the fallback notice.
	 *
	 * @param object $event Event row.
	 * @param string $status Resulting registration status.
	 * @param array  $slots_by_date Slots grouped by date.
	 * @param array  $date_characters Character row per date.
	 * @param string $attendee_role Attendee role (0.41.0): a
	 *                              'staff' registration's dates
	 *                              read "Attending as staff".
	 * @return string
	 */
	private function build_registration_summary( $event, $status, $slots_by_date, $date_characters, $attendee_role = 'character' ) {
		$html  = '<div class="ceam-registration-summary"><h3 class="ceam-title">' . esc_html( $event->title ) . '</h3>';
		$html .= '<p><strong>' . esc_html( CEAM_Registration_Views::status_label( $status ) ) . '</strong></p>';
		foreach ( $slots_by_date as $date => $date_slots ) {
			$character = isset( $date_characters[ $date ] ) ? $date_characters[ $date ] : null;
			// 0.41.0: a staff registration has no character on
			// any date by design, so its summary line says so
			// instead of reading "Character not selected".
			$character_label = 'staff' === $attendee_role ? __( 'Attending as staff', 'cosplay-event-attendees-manager' ) : ( $character ? $character->character_name . ( $character->franchise ? ' (' . $character->franchise . ')' : '' ) : __( 'Character not selected', 'cosplay-event-attendees-manager' ) );
			$html .= '<p><strong>' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date . ' 12:00:00' ) ) ) . ':</strong> ' . esc_html( $character_label ) . '</p><ul>';
			foreach ( $date_slots as $slot ) {
				$label = $slot->slot_name;
				if ( $slot->activity ) {
					$label .= ' (' . $slot->activity . ')';
				}
				if ( $slot->start_time ) {
					$label .= ' ' . substr( $slot->start_time, 0, 5 );
					if ( $slot->end_time ) {
						$label .= ' to ' . substr( $slot->end_time, 0, 5 );
					}
				}
				$html .= '<li>' . esc_html( $label ) . '</li>';
			}
			$html .= '</ul>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Combined confirmation summary (0.20.0 fix, Simon's decision
	 * 2026-12-06).
	 *
	 * One build_registration_summary() block for every current
	 * registration the member holds - every event, excluding
	 * withdrawn registrations - with the just-saved event(s)
	 * first and the rest in event-date order. Called after the
	 * save transaction commits, so the blocks are read back from
	 * what was actually written and always match My
	 * Registrations.
	 *
	 * @param int   $user_id            Member's WordPress user ID.
	 * @param array $priority_event_ids Event IDs saved in this
	 *                                  submission, shown first.
	 * @return string Summary HTML ('' when the member somehow
	 *                has no current registrations).
	 */
	private function build_combined_summary( $user_id, $priority_event_ids = array() ) {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$registrations = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id AS registration_id, r.status AS registration_status, r.attendee_role AS attendee_role, e.*
				FROM {$tables['registrations']} r
				JOIN {$tables['events']} e ON e.id = r.event_id
				WHERE r.user_id = %d AND r.status <> 'withdrawn'
				ORDER BY e.start_date, e.title",
				$user_id
			)
		);
		if ( ! $registrations ) {
			return '';
		}
		// Just-saved events first, in submission order; the rest
		// keep the query's event-date order.
		$priority = array_map( 'absint', (array) $priority_event_ids );
		$ordered  = array();
		foreach ( $priority as $priority_event_id ) {
			foreach ( $registrations as $key => $registration ) {
				if ( (int) $registration->id === $priority_event_id ) {
					$ordered[] = $registration;
					unset( $registrations[ $key ] );
				}
			}
		}
		$ordered = array_merge( $ordered, array_values( $registrations ) );

		$html = '';
		foreach ( $ordered as $registration ) {
			$registration_id = (int) $registration->registration_id;
			$slots = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT s.* FROM {$tables['registration_slots']} rs
					JOIN {$tables['slots']} s ON s.id = rs.slot_id
					WHERE rs.registration_id = %d AND rs.status = 'attending'
					ORDER BY s.slot_date, s.sort_order, s.id",
					$registration_id
				)
			);
			$slots_by_date = array();
			foreach ( $slots as $slot ) {
				$slots_by_date[ $slot->slot_date ][] = $slot;
			}
			// The allocation join has no status filter, matching
			// My Registrations: a pending registration shows the
			// character it asked for (its allocation is inactive
			// until approved). A date whose character was deleted
			// is left unset, so the block reads "Character not
			// selected" for it.
			$allocations = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT da.allocation_date, c.character_name, c.franchise
					FROM {$tables['daily_allocations']} da
					LEFT JOIN {$tables['characters']} c ON c.id = da.character_id
					WHERE da.registration_id = %d",
					$registration_id
				)
			);
			$date_characters = array();
			foreach ( $allocations as $allocation ) {
				if ( '' !== (string) $allocation->character_name ) {
					$date_characters[ $allocation->allocation_date ] = $allocation;
				}
			}
			$html .= $this->build_registration_summary( $registration, $registration->registration_status, $slots_by_date, $date_characters, isset( $registration->attendee_role ) ? $registration->attendee_role : 'character' );
		}
		return $html;
	}

	/**
	 * Store a one-request result message.
	 *
	 * 0.20.0: a successful save also carries the registration
	 * summary HTML (built by build_registration_summary() from
	 * escaped values), so the confirmation shows what was saved
	 * instead of a single generic sentence.
	 *
	 * @param string $type Message type.
	 * @param string $message Message.
	 * @param string $summary Registration summary HTML, success only.
	 * @return void
	 */
	private function set_result( $type, $message, $summary = '', $event_id = 0 ) {
		if ( wp_doing_ajax() ) {
			if ( 'success' === $type ) {
				// 0.28.3: also store the result transient on the
				// AJAX success path. The JavaScript redirects to
				// the saved event's row after the confirmation
				// modal, and the landing page renders the in-row
				// notice from this transient (take_result());
				// without it, JavaScript users never saw the
				// notice inside the row as designed.
				set_transient( 'ceam_registration_result_' . get_current_user_id(), array( 'type' => $type, 'message' => $message, 'summary' => $summary, 'event_id' => (int) $event_id ), 60 );
				wp_send_json_success( array( 'message' => $message, 'summary' => $summary, 'event_id' => (int) $event_id ) );
			}
			wp_send_json_error( array( 'message' => $message, 'event_id' => (int) $event_id ) );
		}
		set_transient( 'ceam_registration_result_' . get_current_user_id(), array( 'type' => $type, 'message' => $message, 'summary' => $summary, 'event_id' => (int) $event_id ), 60 );
		// 0.28.0 (Layout A): the non-JavaScript return lands on
		// the saved event's row, not just the top of the page.
		$redirect = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		if ( $event_id ) {
			$redirect = strtok( $redirect, '#' ) . '#ceam-event-' . (int) $event_id;
		}
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Take the stored one-request result, if any (0.28.0).
	 *
	 * Split out of get_result_markup() so render_registration()
	 * can place the notice inside the saved event's row
	 * (Layout A) instead of always at the top of the page.
	 *
	 * @return array|null Result array (type, message, summary,
	 *                    event_id), or null when there is none.
	 */
	private function take_result() {
		$result = get_transient( 'ceam_registration_result_' . get_current_user_id() );
		if ( empty( $result ) || ! is_array( $result ) ) {
			return null;
		}
		delete_transient( 'ceam_registration_result_' . get_current_user_id() );
		return $result;
	}

	/**
	 * The notice HTML for a stored result (0.28.0).
	 *
	 * @param array $result Result from take_result().
	 * @return string
	 */
	private function result_markup( $result ) {
		$class = 'success' === $result['type'] ? 'ceam-notice--success' : 'ceam-notice--error';
		$html  = '<div class="ceam-notice ' . esc_attr( $class ) . '" role="alert"><p>' . esc_html( $result['message'] ) . '</p>';
		if ( ! empty( $result['summary'] ) ) {
			$html .= wp_kses_post( $result['summary'] );
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Get a registration result message.
	 *
	 * @return string
	 */
	private function get_result_markup() {
		$result = $this->take_result();
		return $result ? $this->result_markup( $result ) : '';
	}
}
