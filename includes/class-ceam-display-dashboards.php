<?php
/**
 * Display dashboards and their shared data contract (0.62.0).
 *
 * Simon asked for the animated Jarvis console on the website
 * first, with Star Wars, Toy Story and later themes displaying
 * the same agreed data rather than separate copies that can
 * drift apart. This class therefore has two jobs and keeps
 * them apart:
 *
 * 1. public_data() is the one shared display contract. It
 *    contains only events and facts a public visitor may see.
 *    A future theme is a new skin over this array, not a new
 *    set of queries.
 * 2. The Jarvis renderer serves one full screen document at
 *    /dashboards/jarvis/, directly from the plugin. No theme
 *    template, child theme, Astra header or page container is
 *    involved.
 *
 * 0.63.0 adds the second skin, a Star Wars inspired targeting
 * computer and radar at /dashboards/star-wars/, over exactly
 * the same public_data() contract and the same server gated
 * members_panel_data(). It runs no events or counts query of
 * its own. Inspired means inspired: the emblems and the radar
 * fighter silhouettes are original code drawn for CEAM, with
 * no official logo, still, artwork or traced asset.
 *
 * 0.64.0 adds the third skin, a Toy Story inspired child's
 * room and claw machine at /dashboards/toy-story/, over
 * exactly the same public_data() contract and the same server
 * gated members_panel_data(). It runs no events or counts
 * query of its own. The wallpaper, claw machine, drawing
 * tablet, toy order menu, spelling toy, building blocks and
 * boot are original code drawn for CEAM, with no official
 * logo, still, character artwork or traced asset.
 *
 * 0.65.0 adds the fourth skin, a Ghostbusters inspired
 * firehouse containment console at /dashboards/ghostbusters/,
 * over exactly the same public_data() contract and the same
 * server gated members_panel_data(). It runs no events or
 * counts query of its own. The containment unit, spectral
 * meter, canisters, spectre and stream are original code drawn
 * for CEAM, with no official logo, still, character artwork,
 * traced asset, branded equipment name or film catchphrase.
 *
 * 0.66.0 adds the fifth skin, a Back to the Future inspired
 * time circuit console at /dashboards/back-to-the-future/,
 * over exactly the same public_data() contract and the same
 * server gated members_panel_data(). It runs no events or
 * counts query of its own. The circuits are held to the
 * contract: a planned destination is a month and year with
 * dashes for the day and UNCONFIRMED, never the first, no
 * event clock time is shown because none is carried, and
 * last time departed is the earliest parade growth year
 * only, because no past event date is carried either. The
 * dashboard, speedometer, time field, clock tower and town
 * square are original code drawn for CEAM, with no official
 * logo, still, car artwork, character artwork, traced
 * asset, branded name or film catchphrase.
 *
 * 0.67.0 adds the sixth skin, a Doctor Who inspired
 * console room at /dashboards/doctor-who/, over exactly
 * the same contract and members gate, no query of its own.
 * Original central column, roundels, scanner screens,
 * generic pocket scanner, plain blue panelled door and
 * vortex, with no official logo, still, broadcaster
 * artwork, traced ship, police box signage, character
 * artwork or catchphrase.
 *
 * Planned events are the one deliberate console exception to
 * the standing rule that planned events are never public.
 * Simon approved them here marked UNCONFIRMED, with a planned
 * month where one is set and never an invented exact date or
 * countdown. The exception is narrow: drafts never appear,
 * descriptions are never read, and an undated event converted
 * from a private appearance enquiry never appears at all,
 * because its title, member-safe summary and location were
 * written for members voting on it, not for a public wall
 * screen. Every other public CEAM surface is unchanged.
 *
 * The members panel is not part of public_data(). It is built
 * separately, only after the server has proved that the
 * viewer is an active CEAM member or an administrator, and
 * the whole document is sent with no-cache headers so a host
 * cache can never hand a member response to a visitor.
 *
 * 0.70.0 adds the For Fun hub at /for-fun/, the parent
 * page above the dashboards index, because the site menu
 * has FOR FUN with Dashboards under it and both entries
 * should not land on the same page. The hub is settings
 * only, like the index: one card for each child page that
 * exists and is switched on, today the dashboards index
 * alone, and no member, event or count data at all.
 *
 * 0.72.0 adds previous and next dashboard links at the
 * bottom of each console, dressed in that console's own
 * colours, so a visitor can keep scrolling between them
 * without going back to the index. The links are built
 * from index_cards(), the one list the index itself uses,
 * so their order, names, switches and addresses can never
 * drift from the index, and they read settings only.
 *
 * The consoles themselves need no database change: settings
 * live in options, and every count is derived from existing
 * rows or from a small display fact an administrator can
 * correct. 0.69.0 adds one small table beside them, the
 * privacy light visit counter in CEAM_Dashboard_Visits,
 * counted once in the gate below and read by administrators
 * only. It changes no console data and no console output.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Display_Dashboards {

	/** Query var carrying the theme name. */
	const QUERY_VAR = 'ceam_display';

	/** Option: the Jarvis console on or off. Default on. */
	const JARVIS_ENABLED_OPTION = 'ceam_display_jarvis_enabled';

	/** Option: the logged in members panel on or off. Default on. */
	const MEMBERS_PANEL_OPTION = 'ceam_display_members_panel_enabled';

	/** Option: most events a console may carry. Default 12. */
	const MAX_EVENTS_OPTION = 'ceam_display_max_events';

	/** Option: auto cycle seconds, or 0 for no auto cycle. Default 8. */
	const AUTO_CYCLE_OPTION = 'ceam_display_auto_cycle_seconds';

	/** Option: whether a visitor may switch console sound on. Default on. */
	const SOUND_ALLOWED_OPTION = 'ceam_display_sound_allowed';

	/** Option: the season year in the event quantity label. Default 2027. */
	const SEASON_YEAR_OPTION = 'ceam_display_season_year';

	/** Option: Worthing Carnival event ID, or 0 to find it. */
	const WORTHING_EVENT_OPTION = 'ceam_display_worthing_event_id';

	/** Option: carnival quantity override, or 0 to derive it. */
	const CARNIVAL_QTY_OPTION = 'ceam_display_carnival_qty_override';

	/** Option: maximum character attendance display text. */
	const MAX_ATTENDANCE_OPTION = 'ceam_display_max_attendance';

	/** Option: year of the maximum character attendance. */
	const MAX_ATTENDANCE_YEAR_OPTION = 'ceam_display_max_attendance_year';

	/** Option: parade growth years, values and labels. */
	const PARADE_GROWTH_OPTION = 'ceam_display_parade_growth';

	/** Option: optional Sir Reginald image URL for Jarvis. */
	const JARVIS_IMAGE_OPTION = 'ceam_display_jarvis_character_image_url';

	/** Option: the Star Wars inspired console on or off. Default on. */
	const STAR_WARS_ENABLED_OPTION = 'ceam_display_star_wars_enabled';

	/** Option: optional Mr No Stripe hologram image URL. */
	const STAR_WARS_IMAGE_OPTION = 'ceam_display_star_wars_character_image_url';

	/** Option: the Toy Story inspired console on or off. Default on. */
	const TOY_STORY_ENABLED_OPTION = 'ceam_display_toy_story_enabled';

	/** Option: optional Sir Reginald wind-up toy image URL. */
	const TOY_STORY_IMAGE_OPTION = 'ceam_display_toy_story_character_image_url';

	/** Option: the Ghostbusters inspired console on or off. Default on. */
	const GHOSTBUSTERS_ENABLED_OPTION = 'ceam_display_ghostbusters_enabled';

	/** Option: optional Sir Reginald containment image URL. */
	const GHOSTBUSTERS_IMAGE_OPTION = 'ceam_display_ghostbusters_character_image_url';

	/** Option: the Back to the Future inspired console on or off. Default on. */
	const BACK_TO_THE_FUTURE_ENABLED_OPTION = 'ceam_display_back_to_the_future_enabled';

	/** Option: optional Sir Reginald time console image URL. */
	const BACK_TO_THE_FUTURE_IMAGE_OPTION = 'ceam_display_back_to_the_future_character_image_url';

	/** Option: the Doctor Who inspired console on or off. Default on. */
	const DOCTOR_WHO_ENABLED_OPTION = 'ceam_display_doctor_who_enabled';

	/** Option: optional Sir Reginald console room image URL. */
	const DOCTOR_WHO_IMAGE_OPTION = 'ceam_display_doctor_who_character_image_url';

	/** Option: the dashboards index page on or off. Default on. */
	const INDEX_ENABLED_OPTION = 'ceam_display_index_enabled';

	/** Option: the For Fun hub page on or off. Default on. */
	const FOR_FUN_ENABLED_OPTION = 'ceam_display_for_fun_enabled';

	/** Option: previous and next dashboard links on or off. Default on. */
	const DASHBOARD_LINKS_OPTION = 'ceam_display_dashboard_links_enabled';

	/** Events visible in the console window at one time. */
	const EVENTS_PER_PAGE = 3;

	/** Most random member profiles sent to an eligible viewer. */
	const MEMBER_PANEL_LIMIT = 12;

	/**
	 * Register the console route and renderer.
	 *
	 * The stored rule check follows the public event rule:
	 * it runs on wp_loaded, after every CEAM rule is
	 * registered for the request, so an update can heal a
	 * missing rule without an administrator saving the
	 * Permalinks screen by hand.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_flush_rewrite_rules' ), 20 );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_request' ), 5 );
	}

	/**
	 * Every console rewrite rule this site should store.
	 *
	 * Plain permalinks cannot apply a path rule, so the
	 * query form is used there, ?ceam_display=for-fun for
	 * the For Fun hub, ?ceam_display=index for the
	 * dashboards index and the theme name for a console. A
	 * genuine WordPress page at for-fun wins over the hub
	 * and one at dashboards wins over the
	 * index in exactly the same way, and one at
	 * dashboards/jarvis, dashboards/star-wars,
	 * dashboards/toy-story, dashboards/ghostbusters or
	 * dashboards/back-to-the-future or
	 * dashboards/doctor-who also wins for its own console
	 * only: the plugin never hijacks a page Simon has made,
	 * and one such page never takes another console's pretty
	 * address away.
	 *
	 * @return array List of pattern and target pairs.
	 */
	private static function expected_rewrite_rules() {
		if ( '' === get_option( 'permalink_structure' ) ) {
			return array();
		}
		$rules = array();
		if ( ! get_page_by_path( 'for-fun' ) ) {
			$rules[] = array(
				'pattern' => '^for-fun/?$',
				'target'  => 'index.php?' . self::QUERY_VAR . '=for-fun',
			);
		}
		if ( ! get_page_by_path( 'dashboards' ) ) {
			$rules[] = array(
				'pattern' => '^dashboards/?$',
				'target'  => 'index.php?' . self::QUERY_VAR . '=index',
			);
		}
		foreach ( array_keys( CEAM_For_Fun::features() ) as $feature ) {
			if ( ! get_page_by_path( 'for-fun/' . $feature ) ) {
				$rules[] = array(
					'pattern' => '^for-fun/' . $feature . '/?$',
					'target'  => 'index.php?' . self::QUERY_VAR . '=' . $feature,
				);
			}
		}
		foreach ( array( 'jarvis', 'star-wars', 'toy-story', 'ghostbusters', 'back-to-the-future', 'doctor-who' ) as $theme ) {
			if ( ! get_page_by_path( 'dashboards/' . $theme ) ) {
				$rules[] = array(
					'pattern' => '^dashboards/' . $theme . '/?$',
					'target'  => 'index.php?' . self::QUERY_VAR . '=' . $theme,
				);
			}
		}
		return $rules;
	}

	/**
	 * Register the pretty console addresses.
	 *
	 * @return void
	 */
	public static function register_rewrite_rules() {
		foreach ( self::expected_rewrite_rules() as $rule ) {
			add_rewrite_rule( $rule['pattern'], $rule['target'], 'top' );
		}
	}

	/**
	 * Whether the stored rewrite rules carry a rule exactly.
	 *
	 * @param array $rule Expected pattern and target.
	 * @return bool
	 */
	private static function stored_rewrite_rules_carry( $rule ) {
		$stored = get_option( 'rewrite_rules' );
		return is_array( $stored ) && isset( $stored[ $rule['pattern'] ] ) && $rule['target'] === $stored[ $rule['pattern'] ];
	}

	/**
	 * Whether the stored rules match the hub, index and six consoles.
	 *
	 * Every expected rule must be stored exactly, and no
	 * known console pattern may linger where it is no longer
	 * expected, for example after a genuine page is made at
	 * that address or permalinks go plain. That second half
	 * is what stops a stale stored rule hijacking a page the
	 * registration above has already stood aside for.
	 *
	 * @param array $rules Expected rules.
	 * @return bool
	 */
	private static function stored_rewrite_rules_match( $rules ) {
		$expected = array();
		foreach ( $rules as $rule ) {
			if ( ! self::stored_rewrite_rules_carry( $rule ) ) {
				return false;
			}
			$expected[ $rule['pattern'] ] = true;
		}
		$stored = get_option( 'rewrite_rules' );
		if ( is_array( $stored ) ) {
			$known_patterns = array( '^for-fun/?$', '^dashboards/?$', '^dashboards/jarvis/?$', '^dashboards/star-wars/?$', '^dashboards/toy-story/?$', '^dashboards/ghostbusters/?$', '^dashboards/back-to-the-future/?$', '^dashboards/doctor-who/?$' );
			foreach ( array_keys( CEAM_For_Fun::features() ) as $feature ) {
				$known_patterns[] = '^for-fun/' . $feature . '/?$';
			}
			foreach ( $known_patterns as $known ) {
				if ( isset( $stored[ $known ] ) && ! isset( $expected[ $known ] ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Make sure the hub, index and six console rules are stored.
	 *
	 * No success stamp is trusted. A mismatch gets one flush
	 * and a read back; a rule another plugin keeps filtering
	 * out is retried at most once an hour rather than
	 * flushing on every request. The failure record names
	 * the whole expected set, so the Jarvis only record from
	 * 0.62.0 can never suppress the first flush that adds
	 * Star Wars, nor the two console record the first flush
	 * that adds Toy Story, nor the three console record the
	 * first flush that adds Ghostbusters, nor the four console record the
	 * first flush that adds Back to the Future, nor the six
	 * console record the first flush that adds the dashboards
	 * index, nor the seven rule record the first flush that
	 * adds the For Fun hub, and a later page or permalink change is a
	 * different set again. Every pattern is anchored, so the
	 * index rule can never swallow a console address, and a
	 * stale hub or index rule is removed by the same match
	 * check where a genuine for-fun or dashboards page has
	 * since been made.
	 *
	 * @return void
	 */
	public static function maybe_flush_rewrite_rules() {
		$rules    = self::expected_rewrite_rules();
		$patterns = array();
		foreach ( $rules as $rule ) {
			$patterns[] = $rule['pattern'];
		}
		$signature = implode( '|', $patterns );
		if ( ! self::stored_rewrite_rules_match( $rules ) ) {
			$failure = get_option( 'ceam_display_rewrite_flush_failure' );
			if ( is_array( $failure ) && isset( $failure['pattern'], $failure['time'] ) && $signature === $failure['pattern'] && time() >= (int) $failure['time'] && time() - (int) $failure['time'] < HOUR_IN_SECONDS ) {
				return;
			}
			flush_rewrite_rules();
			if ( ! self::stored_rewrite_rules_match( $rules ) ) {
				update_option(
					'ceam_display_rewrite_flush_failure',
					array(
						'pattern' => $signature,
						'time'    => time(),
					)
				);
				return;
			}
		}
		if ( false !== get_option( 'ceam_display_rewrite_flush_failure' ) ) {
			delete_option( 'ceam_display_rewrite_flush_failure' );
		}
	}

	/**
	 * Expose the display query var to WordPress.
	 *
	 * @param array $vars Registered query vars.
	 * @return array
	 */
	public static function add_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * The For Fun hub address for links and Settings.
	 *
	 * Pretty permalinks give /for-fun/ where no genuine
	 * WordPress page lives there. Plain permalinks, and a
	 * site whose own page wins that address, get the query
	 * form, ?ceam_display=for-fun, the same query var and
	 * the same fallback shape as the index and every
	 * console, with no second query var to keep in step.
	 *
	 * @return string
	 */
	public static function for_fun_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'for-fun' ) ) {
			return home_url( '/for-fun/' );
		}
		return add_query_arg( self::QUERY_VAR, 'for-fun', home_url( '/' ) );
	}

	/**
	 * The dashboards index address for links and Settings.
	 *
	 * Pretty permalinks give /dashboards/ where no genuine
	 * WordPress page lives there. Plain permalinks, and a
	 * site whose own page wins that address, get the query
	 * form, ?ceam_display=index, exactly as each console
	 * falls back to its own theme name.
	 *
	 * @return string
	 */
	public static function index_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards' ) ) {
			return home_url( '/dashboards/' );
		}
		return add_query_arg( self::QUERY_VAR, 'index', home_url( '/' ) );
	}

	/**
	 * The Jarvis console address for links and Settings.
	 *
	 * @return string
	 */
	public static function jarvis_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/jarvis' ) ) {
			return home_url( '/dashboards/jarvis/' );
		}
		return add_query_arg( self::QUERY_VAR, 'jarvis', home_url( '/' ) );
	}

	/**
	 * The Star Wars inspired console address for links.
	 *
	 * @return string
	 */
	public static function star_wars_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/star-wars' ) ) {
			return home_url( '/dashboards/star-wars/' );
		}
		return add_query_arg( self::QUERY_VAR, 'star-wars', home_url( '/' ) );
	}

	/**
	 * The Toy Story inspired console address for links.
	 *
	 * @return string
	 */
	public static function toy_story_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/toy-story' ) ) {
			return home_url( '/dashboards/toy-story/' );
		}
		return add_query_arg( self::QUERY_VAR, 'toy-story', home_url( '/' ) );
	}

	/**
	 * The Ghostbusters inspired console address for links.
	 *
	 * @return string
	 */
	public static function ghostbusters_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/ghostbusters' ) ) {
			return home_url( '/dashboards/ghostbusters/' );
		}
		return add_query_arg( self::QUERY_VAR, 'ghostbusters', home_url( '/' ) );
	}

	/**
	 * The Back to the Future inspired console address for links.
	 *
	 * @return string
	 */
	public static function back_to_the_future_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/back-to-the-future' ) ) {
			return home_url( '/dashboards/back-to-the-future/' );
		}
		return add_query_arg( self::QUERY_VAR, 'back-to-the-future', home_url( '/' ) );
	}

	/**
	 * The Doctor Who inspired console address for links.
	 *
	 * @return string
	 */
	public static function doctor_who_url() {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'dashboards/doctor-who' ) ) {
			return home_url( '/dashboards/doctor-who/' );
		}
		return add_query_arg( self::QUERY_VAR, 'doctor-who', home_url( '/' ) );
	}

	/**
	 * A yes or no display setting, defaulting to on.
	 *
	 * Only a stored no turns one off, the same fallback
	 * shape as the other CEAM settings.
	 *
	 * @param string $option Option name.
	 * @return bool
	 */
	private static function enabled( $option ) {
		return 'no' !== get_option( $option, 'yes' );
	}

	/**
	 * Whether the Jarvis console may be served.
	 *
	 * @return bool
	 */
	public static function jarvis_enabled() {
		return self::enabled( self::JARVIS_ENABLED_OPTION );
	}

	/**
	 * Whether the Star Wars inspired console may be served.
	 *
	 * @return bool
	 */
	public static function star_wars_enabled() {
		return self::enabled( self::STAR_WARS_ENABLED_OPTION );
	}

	/**
	 * Whether the Toy Story inspired console may be served.
	 *
	 * @return bool
	 */
	public static function toy_story_enabled() {
		return self::enabled( self::TOY_STORY_ENABLED_OPTION );
	}

	/**
	 * Whether the Ghostbusters inspired console may be served.
	 *
	 * @return bool
	 */
	public static function ghostbusters_enabled() {
		return self::enabled( self::GHOSTBUSTERS_ENABLED_OPTION );
	}

	/**
	 * Whether the Back to the Future inspired console may be served.
	 *
	 * @return bool
	 */
	public static function back_to_the_future_enabled() {
		return self::enabled( self::BACK_TO_THE_FUTURE_ENABLED_OPTION );
	}

	/**
	 * Whether the Doctor Who inspired console may be served.
	 *
	 * @return bool
	 */
	public static function doctor_who_enabled() {
		return self::enabled( self::DOCTOR_WHO_ENABLED_OPTION );
	}

	/**
	 * Whether the dashboards index page may be served.
	 *
	 * @return bool
	 */
	public static function index_enabled() {
		return self::enabled( self::INDEX_ENABLED_OPTION );
	}

	/**
	 * Whether the For Fun hub page may be served.
	 *
	 * @return bool
	 */
	public static function for_fun_enabled() {
		return self::enabled( self::FOR_FUN_ENABLED_OPTION );
	}

	/**
	 * Whether the previous and next dashboard links show.
	 *
	 * On by default. This is a plain kill switch for a wall
	 * screen that should stay one console, nothing more: the
	 * order, the wrap at the ends and the switched off rules
	 * are the same wherever the links show.
	 *
	 * @return bool
	 */
	public static function dashboard_links_enabled() {
		return self::enabled( self::DASHBOARD_LINKS_OPTION );
	}

	/**
	 * Whether at least one console is switched on.
	 *
	 * The index itself shows an honest empty state where
	 * none is, but the member feature notice has nothing
	 * worth announcing then, so it asks this first.
	 *
	 * @return bool
	 */
	public static function any_console_enabled() {
		return self::jarvis_enabled() || self::star_wars_enabled() || self::toy_story_enabled() || self::ghostbusters_enabled() || self::back_to_the_future_enabled() || self::doctor_who_enabled();
	}

	/**
	 * Whether eligible viewers may receive the members panel.
	 *
	 * @return bool
	 */
	public static function members_panel_enabled() {
		return self::enabled( self::MEMBERS_PANEL_OPTION );
	}

	/**
	 * Whether a visitor may switch console sound on.
	 *
	 * Sound itself always starts off in the browser. This
	 * setting only decides whether the control exists.
	 *
	 * @return bool
	 */
	public static function sound_allowed() {
		return self::enabled( self::SOUND_ALLOWED_OPTION );
	}

	/**
	 * One whole number setting, clamped where it is read.
	 *
	 * A missing or blank option uses the default. Zero is
	 * kept where the caller allows it, for auto cycle off
	 * and for the two automatic count choices.
	 *
	 * @param string $option  Option name.
	 * @param int    $default Default value.
	 * @param int    $minimum Smallest allowed value.
	 * @param int    $maximum Largest allowed value.
	 * @return int
	 */
	public static function int_setting( $option, $default, $minimum, $maximum ) {
		$value = get_option( $option, false );
		if ( false === $value || '' === $value || ! is_scalar( $value ) || ! preg_match( '/^-?\d+$/', trim( (string) $value ) ) ) {
			$value = $default;
		}
		return max( $minimum, min( $maximum, (int) $value ) );
	}

	/**
	 * Every display setting in the shape themes consume.
	 *
	 * @return array
	 */
	public static function settings() {
		$max_attendance = trim( (string) get_option( self::MAX_ATTENDANCE_OPTION, '' ) );
		return array(
			'jarvis_enabled'       => self::jarvis_enabled(),
			'star_wars_enabled'    => self::star_wars_enabled(),
			'toy_story_enabled'    => self::toy_story_enabled(),
			'ghostbusters_enabled' => self::ghostbusters_enabled(),
			'back_to_the_future_enabled' => self::back_to_the_future_enabled(),
			'doctor_who_enabled'  => self::doctor_who_enabled(),
			'index_enabled'       => self::index_enabled(),
			'for_fun_enabled'     => self::for_fun_enabled(),
			'dashboard_links_enabled' => self::dashboard_links_enabled(),
			'members_panel'        => self::members_panel_enabled(),
			'max_events'           => self::int_setting( self::MAX_EVENTS_OPTION, 12, 3, 12 ),
			'events_per_page'      => self::EVENTS_PER_PAGE,
			'auto_cycle_seconds'   => self::int_setting( self::AUTO_CYCLE_OPTION, 8, 0, 60 ),
			'sound_allowed'        => self::sound_allowed(),
			'season_year'          => self::int_setting( self::SEASON_YEAR_OPTION, 2027, 2000, 2100 ),
			'worthing_event_id'    => self::int_setting( self::WORTHING_EVENT_OPTION, 0, 0, 2147483647 ),
			'carnival_qty_override' => self::int_setting( self::CARNIVAL_QTY_OPTION, 0, 0, 500 ),
			'max_attendance'       => '' !== $max_attendance ? $max_attendance : __( 'Over 120', 'cosplay-event-attendees-manager' ),
			'max_attendance_year'  => self::int_setting( self::MAX_ATTENDANCE_YEAR_OPTION, 2025, 2000, 2100 ),
		);
	}

	/**
	 * Whether a stored date is a real calendar date.
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	private static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
			return false;
		}
		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * Whether a stored date counts as no date.
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	private static function empty_date( $value ) {
		return null === $value || '' === $value || '0000-00-00' === $value;
	}

	/**
	 * A stored planned month as YYYY-MM, or an empty string.
	 *
	 * The event save writes the first of a real month.
	 * Anything else is treated as no month rather than
	 * trusted, exactly as the members month view does.
	 *
	 * @param mixed $value Stored planned month.
	 * @return string
	 */
	private static function planned_month_key( $value ) {
		if ( ! self::valid_date( $value ) || '01' !== substr( $value, 8, 2 ) ) {
			return '';
		}
		return substr( $value, 0, 7 );
	}

	/**
	 * The event columns a console may read.
	 *
	 * Description is deliberately absent. A dated event
	 * description is public on its own page, but a planned
	 * description can be a member-safe summary, and no
	 * console needs either one.
	 *
	 * @return string SQL column list with the e alias.
	 */
	private static function event_columns() {
		return 'e.id, e.title, e.slug, e.event_type, e.location, e.postcode, e.cover_image_id, e.start_date, e.end_date, e.planned_month, e.status';
	}

	/**
	 * Dated console events: upcoming open or closed only.
	 *
	 * @return array Event rows.
	 */
	private static function dated_event_rows() {
		global $wpdb;
		$t     = CEAM_Database::get_table_names();
		$today = current_time( 'Y-m-d' );
		$rows  = (array) $wpdb->get_results(
			"SELECT " . self::event_columns() . " FROM {$t['events']} e
			WHERE e.status IN ('open','closed') AND e.start_date IS NOT NULL AND e.start_date <> '0000-00-00'
			ORDER BY e.start_date ASC, e.id ASC"
		);
		$events = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_date( $row->start_date ) ) {
				continue;
			}
			$end = self::empty_date( $row->end_date ) ? $row->start_date : $row->end_date;
			if ( ! self::valid_date( $end ) || $end < $row->start_date || $end < $today ) {
				continue;
			}
			$row->ceam_display_end = $end;
			$events[]              = $row;
		}
		return $events;
	}

	/**
	 * Planned console events under Simon's narrow exception.
	 *
	 * Open or closed, no exact dates, never a draft, and
	 * never an undated event converted from a private
	 * appearance enquiry. A planned month that has already
	 * passed is stale on a public screen and is omitted;
	 * the members month view still keeps it, unchanged.
	 *
	 * @return array Event rows.
	 */
	private static function planned_event_rows() {
		global $wpdb;
		$t    = CEAM_Database::get_table_names();
		$rows = (array) $wpdb->get_results(
			"SELECT " . self::event_columns() . " FROM {$t['events']} e
			WHERE e.status IN ('open','closed')
			AND (e.start_date IS NULL OR e.start_date = '0000-00-00')
			AND (e.end_date IS NULL OR e.end_date = '0000-00-00')
			AND NOT EXISTS (SELECT 1 FROM {$t['enquiries']} q WHERE q.converted_event_id = e.id)
			ORDER BY e.planned_month ASC, e.title ASC, e.id ASC"
		);
		$this_month = current_time( 'Y-m' );
		$events     = array();
		foreach ( $rows as $row ) {
			$month = self::planned_month_key( $row->planned_month );
			if ( '' !== $month && $month < $this_month ) {
				continue;
			}
			$row->ceam_display_month = $month;
			$events[]                = $row;
		}
		return $events;
	}

	/**
	 * Midnight at the start of an event date in site time.
	 *
	 * The offset travels with the contract, so a wall screen
	 * in another timezone still counts down to the site's
	 * event date rather than its own midnight.
	 *
	 * @param string $date Valid event start date.
	 * @return string ISO 8601 date and time.
	 */
	private static function countdown_target( $date ) {
		$target = date_create_immutable( $date . ' 00:00:00', wp_timezone() );
		return $target ? $target->format( 'c' ) : $date . 'T00:00:00';
	}

	/**
	 * One event in the shared display contract.
	 *
	 * A planned event carries null exact dates and a null
	 * countdown target by construction, so no theme can
	 * accidentally count down to the first of its month.
	 * It also carries no event page link, because planned
	 * events have no public event page.
	 *
	 * @param object $event   Event row.
	 * @param bool   $planned Whether this is a planned event.
	 * @return array
	 */
	private static function event_contract( $event, $planned ) {
		$cover = '';
		if ( ! empty( $event->cover_image_id ) ) {
			$cover = (string) wp_get_attachment_image_url( (int) $event->cover_image_id, 'medium_large' );
		}
		$month = $planned && isset( $event->ceam_display_month ) ? $event->ceam_display_month : '';
		if ( $planned ) {
			$date_label = '' !== $month
				? sprintf(
					/* translators: %s: planned month and year. */
					__( 'Planned %s', 'cosplay-event-attendees-manager' ),
					date_i18n( 'F Y', strtotime( $month . '-01 12:00:00' ) )
				)
				: __( 'Date to be confirmed', 'cosplay-event-attendees-manager' );
		} else {
			$start_label = date_i18n( get_option( 'date_format' ), strtotime( $event->start_date . ' 12:00:00' ) );
			$date_label  = $event->ceam_display_end === $event->start_date
				? $start_label
				: sprintf(
					/* translators: 1: first date, 2: last date. */
					__( '%1$s to %2$s', 'cosplay-event-attendees-manager' ),
					$start_label,
					date_i18n( get_option( 'date_format' ), strtotime( $event->ceam_display_end . ' 12:00:00' ) )
				);
		}
		return array(
			'title'            => (string) $event->title,
			'state'            => $planned ? 'unconfirmed' : 'confirmed',
			'state_label'      => $planned ? __( 'UNCONFIRMED', 'cosplay-event-attendees-manager' ) : __( 'CONFIRMED', 'cosplay-event-attendees-manager' ),
			'start_date'       => $planned ? null : $event->start_date,
			'end_date'         => $planned ? null : $event->ceam_display_end,
			'countdown_target' => $planned ? null : self::countdown_target( $event->start_date ),
			'planned_month'    => $planned && '' !== $month ? $month : null,
			'date_label'       => $date_label,
			'location'         => trim( (string) $event->location ),
			'postcode'         => trim( (string) $event->postcode ),
			'event_type'       => trim( (string) $event->event_type ),
			'cover_url'        => $cover,
			'url'              => $planned ? '' : CEAM_Public::get_public_event_url( $event ),
			'_sort'            => $planned ? ( '' !== $month ? $month . '-01' : '9999-12-31' ) : $event->start_date,
			'_planned'         => $planned ? 1 : 0,
			'_id'              => (int) $event->id,
		);
	}

	/**
	 * Compare two contract events before sort fields are removed.
	 *
	 * @param array $a First event.
	 * @param array $b Second event.
	 * @return int
	 */
	private static function compare_display_events( $a, $b ) {
		if ( $a['_sort'] !== $b['_sort'] ) {
			return $a['_sort'] < $b['_sort'] ? -1 : 1;
		}
		if ( $a['_planned'] !== $b['_planned'] ) {
			return $a['_planned'] < $b['_planned'] ? -1 : 1;
		}
		return $a['_id'] < $b['_id'] ? -1 : ( $a['_id'] > $b['_id'] ? 1 : 0 );
	}

	/**
	 * Console events in display order, capped by Settings.
	 *
	 * Dated and planned events share one order. A planned
	 * month sorts by that month without ever exposing the
	 * first as a date, a dated event wins a tie, and an
	 * event with no month closes the list.
	 *
	 * @param int $maximum Most events to carry.
	 * @return array Contract events.
	 */
	private static function display_events( $maximum ) {
		$events = array();
		foreach ( self::dated_event_rows() as $event ) {
			$events[] = self::event_contract( $event, false );
		}
		foreach ( self::planned_event_rows() as $event ) {
			$events[] = self::event_contract( $event, true );
		}
		usort( $events, array( __CLASS__, 'compare_display_events' ) );
		$events = array_slice( $events, 0, $maximum );
		foreach ( $events as $index => $event ) {
			unset( $events[ $index ]['_sort'], $events[ $index ]['_planned'], $events[ $index ]['_id'] );
		}
		return $events;
	}

	/**
	 * Events in one season year, without the display cap.
	 *
	 * A dated event counts in its start year whether it is
	 * open, closed or archived, so the season quantity does
	 * not shrink as the year passes. A planned event counts
	 * only where its planned month names the year and only
	 * under the same public console exception, so drafts,
	 * enquiry conversions and no-month events never count.
	 *
	 * @param int $year Season year.
	 * @return int
	 */
	private static function season_event_count( $year ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$t['events']} e WHERE
			(e.status IN ('open','closed','archived') AND e.start_date IS NOT NULL AND YEAR(e.start_date) = %d)
			OR (e.status IN ('open','closed')
				AND (e.start_date IS NULL OR e.start_date = '0000-00-00')
				AND (e.end_date IS NULL OR e.end_date = '0000-00-00')
				AND e.planned_month IS NOT NULL AND YEAR(e.planned_month) = %d
				AND NOT EXISTS (SELECT 1 FROM {$t['enquiries']} q WHERE q.converted_event_id = e.id))",
			$year,
			$year
		) );
	}

	/**
	 * Worthing Carnival rows by title, for the automatic counts.
	 *
	 * Both words must be in the title. The event ID setting
	 * exists for the next carnival if its title ever stops
	 * saying Worthing Carnival; the historical quantity has
	 * its own override for the same reason.
	 *
	 * @return array Event rows.
	 */
	private static function worthing_carnival_rows() {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT " . self::event_columns() . " FROM {$t['events']} e
			WHERE e.status IN ('open','closed','archived') AND e.title LIKE %s AND e.title LIKE %s
			AND e.start_date IS NOT NULL AND e.start_date <> '0000-00-00'
			ORDER BY e.start_date ASC, e.id ASC",
			'%' . $wpdb->esc_like( 'Worthing' ) . '%',
			'%' . $wpdb->esc_like( 'Carnival' ) . '%'
		) );
	}

	/**
	 * The next Worthing Carnival, or null.
	 *
	 * An administrator chosen event ID wins where it still
	 * names an upcoming open or closed dated event. Otherwise
	 * the soonest upcoming open or closed Worthing Carnival
	 * is used.
	 *
	 * @param array $settings Display settings.
	 * @return object|null
	 */
	private static function next_worthing_carnival( $settings ) {
		global $wpdb;
		$t     = CEAM_Database::get_table_names();
		$today = current_time( 'Y-m-d' );
		if ( $settings['worthing_event_id'] > 0 ) {
			$chosen = $wpdb->get_row( $wpdb->prepare(
				"SELECT " . self::event_columns() . " FROM {$t['events']} e WHERE e.id = %d AND e.status IN ('open','closed') LIMIT 1",
				$settings['worthing_event_id']
			) );
			if ( $chosen && self::valid_date( $chosen->start_date ) ) {
				$end = self::empty_date( $chosen->end_date ) ? $chosen->start_date : $chosen->end_date;
				if ( self::valid_date( $end ) && $end >= $today ) {
					return $chosen;
				}
			}
		}
		foreach ( self::worthing_carnival_rows() as $event ) {
			if ( ! in_array( $event->status, array( 'open', 'closed' ), true ) || ! self::valid_date( $event->start_date ) ) {
				continue;
			}
			$end = self::empty_date( $event->end_date ) ? $event->start_date : $event->end_date;
			if ( self::valid_date( $end ) && $end >= $today ) {
				return $event;
			}
		}
		return null;
	}

	/**
	 * Distinct confirmed characters for one event.
	 *
	 * The public event page definition, counted: active
	 * daily allocations on confirmed character
	 * registrations. Staff, pending and withdrawn
	 * registrations add nothing, and a character on two
	 * days or with two members counts once.
	 *
	 * @param int $event_id Event ID, or 0.
	 * @return int
	 */
	private static function confirmed_character_count( $event_id ) {
		if ( ! $event_id ) {
			return 0;
		}
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT da.character_id) FROM {$t['daily_allocations']} da
			INNER JOIN {$t['registrations']} r ON r.id = da.registration_id AND r.event_id = da.event_id AND r.user_id = da.user_id
			INNER JOIN {$t['characters']} c ON c.id = da.character_id
			WHERE da.event_id = %d AND da.status = 'active' AND r.status = 'confirmed' AND r.attendee_role = 'character'",
			$event_id
		) );
	}

	/**
	 * Worthing Carnivals already attended.
	 *
	 * Distinct years of finished Worthing Carnival events,
	 * so the quantity increments by itself after the next
	 * carnival and duplicate rows in one year cannot inflate
	 * it. The override setting is there if the archive and
	 * the real history ever disagree.
	 *
	 * @param array $settings Display settings.
	 * @return int
	 */
	private static function carnival_quantity( $settings ) {
		if ( $settings['carnival_qty_override'] > 0 ) {
			return $settings['carnival_qty_override'];
		}
		$today = current_time( 'Y-m-d' );
		$years = array();
		foreach ( self::worthing_carnival_rows() as $event ) {
			if ( ! self::valid_date( $event->start_date ) ) {
				continue;
			}
			$end = self::empty_date( $event->end_date ) ? $event->start_date : $event->end_date;
			if ( self::valid_date( $end ) && $end < $today ) {
				$years[ substr( $event->start_date, 0, 4 ) ] = true;
			}
		}
		return count( $years );
	}

	/**
	 * An English ordinal for a small positive number.
	 *
	 * @param int $number Number.
	 * @return string
	 */
	private static function ordinal( $number ) {
		$number = (int) $number;
		$last_two = $number % 100;
		if ( $last_two >= 11 && $last_two <= 13 ) {
			return $number . 'th';
		}
		$suffixes = array( 1 => 'st', 2 => 'nd', 3 => 'rd' );
		$last     = $number % 10;
		return $number . ( isset( $suffixes[ $last ] ) ? $suffixes[ $last ] : 'th' );
	}

	/**
	 * The parade growth CEAM ships with.
	 *
	 * Simon, 15 December 2026: 2019 was 10, which the
	 * archived 2019 event notes also say, and 2021 was 14
	 * in his recollection, in his words "I think". That is
	 * exactly why the figures are an administrator setting
	 * now rather than code: a remembered number can be
	 * corrected in Settings the moment better evidence
	 * turns up. There is no 2020 bar.
	 *
	 * @return array Year, value and label rows.
	 */
	public static function parade_growth_defaults() {
		return array(
			array( 'year' => 2018, 'value' => 3, 'label' => '3' ),
			array( 'year' => 2019, 'value' => 10, 'label' => '10' ),
			array( 'year' => 2021, 'value' => 14, 'label' => '14' ),
			array( 'year' => 2022, 'value' => 20, 'label' => '20' ),
			array( 'year' => 2023, 'value' => 39, 'label' => '39' ),
			array( 'year' => 2024, 'value' => 65, 'label' => '65' ),
			array( 'year' => 2025, 'value' => 120, 'label' => __( 'Over 120', 'cosplay-event-attendees-manager' ) ),
		);
	}

	/**
	 * Parade growth rows proved safe to display, or none.
	 *
	 * One validator for the Settings save and for every
	 * read, so a value damaged outside CEAM gets exactly
	 * the same answer as a bad form. Blank rows and rows
	 * ticked for removal are how years are added and taken
	 * away. Anything else must be whole and sane: at most
	 * 20 years, one row a year, a year from 1900 to 2100,
	 * a positive whole value for the bar, and a short label
	 * where one is given, the value itself where it is not.
	 * One bad row refuses the whole setting rather than
	 * quietly showing a partial history, and the caller
	 * falls back to the shipped figures. Rows come back in
	 * year order whatever order they were typed in.
	 *
	 * @param mixed $value Submitted or stored value.
	 * @return array Valid rows, or an empty array.
	 */
	private static function validated_parade_growth( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$rows = array();
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				return array();
			}
			if ( isset( $row['remove'] ) && is_scalar( $row['remove'] ) && '1' === (string) $row['remove'] ) {
				continue;
			}
			$fields = array();
			foreach ( array( 'year', 'value', 'label' ) as $field ) {
				if ( isset( $row[ $field ] ) && ! is_scalar( $row[ $field ] ) ) {
					return array();
				}
				$fields[ $field ] = isset( $row[ $field ] ) ? trim( (string) $row[ $field ] ) : '';
			}
			if ( '' === $fields['year'] && '' === $fields['value'] && '' === $fields['label'] ) {
				continue;
			}
			$label  = sanitize_text_field( $fields['label'] );
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $label ) : strlen( $label );
			if ( ! preg_match( '/^\d+$/', $fields['year'] ) || ! preg_match( '/^\d+$/', $fields['value'] ) || $length > 30 ) {
				return array();
			}
			$year  = (int) $fields['year'];
			$count = (int) $fields['value'];
			if ( $year < 1900 || $year > 2100 || $count < 1 || $count > 100000 || isset( $rows[ $year ] ) ) {
				return array();
			}
			$rows[ $year ] = array(
				'year'  => $year,
				'value' => $count,
				'label' => '' !== $label ? $label : (string) $count,
			);
		}
		if ( ! $rows || count( $rows ) > 20 ) {
			return array();
		}
		ksort( $rows );
		return array_values( $rows );
	}

	/**
	 * Sanitise the parade growth setting.
	 *
	 * An empty or invalid save stores an empty value, which
	 * parade_growth() reads as the shipped figures, so the
	 * consoles can never be left with no history or half of
	 * one.
	 *
	 * @param mixed $value Submitted value.
	 * @return array Valid rows, or an empty array.
	 */
	public static function sanitize_parade_growth( $value ) {
		return self::validated_parade_growth( $value );
	}

	/**
	 * The parade growth every console and Our Allstars show.
	 *
	 * @return array Year, value and label rows.
	 */
	public static function parade_growth() {
		$rows = self::validated_parade_growth( get_option( self::PARADE_GROWTH_OPTION, array() ) );
		return $rows ? $rows : self::parade_growth_defaults();
	}

	/**
	 * The agreed group facts, one copy for every page.
	 *
	 * The consoles and Our Allstars read the same history
	 * and parade growth here, so no second typed copy can
	 * drift. Since 0.73.0 the growth figures come from the
	 * one administrator setting, with the shipped figures
	 * where it is empty or invalid. Mr No Stripe started in
	 * 2018, the first Worthing Carnival. Cosplay Allstars
	 * started in June 2024.
	 *
	 * @return array
	 */
	public static function group_facts() {
		return array(
			'name'    => 'Cosplay Allstars',
			'motto'   => __( 'Create. Inspire. Unite.', 'cosplay-event-attendees-manager' ),
			'history' => __( 'Mr No Stripe started in 2018, the first Worthing Carnival. Cosplay Allstars started in June 2024.', 'cosplay-event-attendees-manager' ),
			'growth'  => self::parade_growth(),
		);
	}

	/**
	 * Every event a countdown card may be made for (0.73.0).
	 *
	 * Simon asked for an event selector so anyone can make
	 * a card for any event. The list is the consoles' own
	 * dated rows, in date order, through the same contract:
	 * open or closed, a real exact start date, a real end
	 * date no earlier than the start, and not finished, so
	 * an event underway today is included and says so.
	 * That one rule answers every edge plainly. A planned
	 * or undated event has no exact date and is never
	 * offered, so no countdown can be invented. A draft is
	 * not public and is never offered. A past or archived
	 * event has finished and a countdown to it would be a
	 * lie, so it is never offered either. An event
	 * converted from a private appearance enquiry starts
	 * life as a draft where it is dated, so it appears here
	 * only once an administrator has deliberately opened
	 * or closed it as a public dated event, exactly as it
	 * appears on the consoles and its own public page, and
	 * only its public title, dates and location travel.
	 *
	 * The default is the next Worthing Carnival through the
	 * same choice as the consoles, where it is in the list,
	 * otherwise the soonest event. The shape is lean on
	 * purpose: no postcode, cover, description, registration
	 * or member field is carried, and the end of the last
	 * day travels with the site timezone offset so underway
	 * means the site's day anywhere in the world.
	 *
	 * @return array Events and the default index.
	 */
	public static function countdown_events() {
		$next    = self::next_worthing_carnival( self::settings() );
		$events  = array();
		$default = 0;
		foreach ( self::dated_event_rows() as $event ) {
			$contract = self::event_contract( $event, false );
			$end      = date_create_immutable( $event->ceam_display_end . ' 23:59:59', wp_timezone() );
			if ( $next && (int) $event->id === (int) $next->id ) {
				$default = count( $events );
			}
			$events[] = array(
				'title'            => $contract['title'],
				'date_label'       => $contract['date_label'],
				'location'         => $contract['location'],
				'start_date'       => $contract['start_date'],
				'end_date'         => $contract['end_date'],
				'countdown_target' => $contract['countdown_target'],
				'countdown_end'    => $end ? $end->format( 'c' ) : $contract['countdown_target'],
			);
		}
		return array( 'events' => $events, 'default_index' => $default );
	}

	/**
	 * The one shared public display data contract.
	 *
	 * Jarvis consumes this now. Star Wars, Toy Story and
	 * later themes must consume the same array rather than
	 * querying events or counts for themselves. It carries
	 * no member data, no private dashboard aggregate, no
	 * enquiry data and no registration list.
	 *
	 * @return array
	 */
	public static function public_data() {
		$settings = self::settings();
		$next     = self::next_worthing_carnival( $settings );
		$quantity = self::carnival_quantity( $settings );
		$next_detail = __( 'Worthing Carnivals attended', 'cosplay-event-attendees-manager' );
		if ( $next ) {
			$next_detail = sprintf(
				/* translators: 1: next carnival year, 2: ordinal such as 9th. */
				__( '%1$s is the %2$s', 'cosplay-event-attendees-manager' ),
				substr( $next->start_date, 0, 4 ),
				self::ordinal( $quantity + 1 )
			);
		}
		return array(
			'schema_version' => 1,
			'generated_at'   => wp_date( 'c' ),
			'settings'       => array(
				'max_events'         => $settings['max_events'],
				'events_per_page'    => $settings['events_per_page'],
				'auto_cycle_seconds' => $settings['auto_cycle_seconds'],
				'sound_allowed'      => $settings['sound_allowed'],
			),
			'events'         => self::display_events( $settings['max_events'] ),
			'counts'         => array(
				array(
					'key'    => 'season_events',
					'label'  => sprintf(
						/* translators: %d: season year. */
						__( '%d Event Qty', 'cosplay-event-attendees-manager' ),
						$settings['season_year']
					),
					'value'  => (string) self::season_event_count( $settings['season_year'] ),
					'detail' => __( 'Confirmed and unconfirmed', 'cosplay-event-attendees-manager' ),
				),
				array(
					'key'    => 'worthing_characters',
					'label'  => __( 'Worthing Carnival Character Count', 'cosplay-event-attendees-manager' ),
					'value'  => (string) self::confirmed_character_count( $next ? (int) $next->id : 0 ),
					'detail' => $next ? (string) $next->title : __( 'No next carnival set', 'cosplay-event-attendees-manager' ),
				),
				array(
					'key'    => 'carnival_quantity',
					'label'  => __( 'Carnival Qty', 'cosplay-event-attendees-manager' ),
					'value'  => (string) $quantity,
					'detail' => $next_detail,
				),
				array(
					'key'    => 'max_attendance',
					'label'  => __( 'Max Character Attendance', 'cosplay-event-attendees-manager' ),
					'value'  => $settings['max_attendance'],
					'detail' => sprintf(
						/* translators: %d: parade year. */
						__( '%d parade', 'cosplay-event-attendees-manager' ),
						$settings['max_attendance_year']
					),
				),
			),
			'group'          => self::group_facts(),
		);
	}

	/**
	 * Whether this viewer may receive the members panel.
	 *
	 * Active CEAM members and administrators only, through
	 * the registration gate, with inactive checked first.
	 * A logged in pending subscriber is a public visitor
	 * here.
	 *
	 * @return bool
	 */
	public static function viewer_may_see_members() {
		$user_id = get_current_user_id();
		return $user_id > 0 && ! CEAM_Members::is_member_inactive( $user_id ) && CEAM_Public::user_can_register( $user_id );
	}

	/**
	 * A member's genuine favourite cosplay name, or blank.
	 *
	 * The stored choice counts only while it is still an
	 * active claim. The personal name wins where set. No
	 * favourite is invented from card order.
	 *
	 * @param int $user_id Member user ID.
	 * @return string
	 */
	private static function favourite_cosplay( $user_id ) {
		$favourite_id = absint( get_user_meta( $user_id, CEAM_Member_Portal::FAVOURITE_CHARACTER_META, true ) );
		if ( ! $favourite_id ) {
			return '';
		}
		global $wpdb;
		$t   = CEAM_Database::get_table_names();
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT c.character_name, mc.personal_name FROM {$t['member_characters']} mc
			INNER JOIN {$t['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND mc.character_id = %d AND c.status = 'active' LIMIT 1",
			$user_id,
			$favourite_id
		) );
		if ( ! $row ) {
			return '';
		}
		$personal = isset( $row->personal_name ) ? trim( (string) $row->personal_name ) : '';
		return '' !== $personal ? $personal : (string) $row->character_name;
	}

	/**
	 * Random member profiles for an eligible viewer only.
	 *
	 * The audience is proved again inside this method, so a
	 * future theme cannot leak the panel by calling it for
	 * a visitor. Profiles must carry an explicit Public or
	 * Members only visibility: Private, missing and unknown
	 * values are all excluded, with no default visibility
	 * fallback. Inactive members and accounts without the
	 * CEAM member role are excluded. Only display name,
	 * local profile photo, genuine favourite cosplay, bio
	 * and profile link are returned. Email, town, postcode,
	 * history, registrations and approval state are never
	 * read for the panel. A missing photo stays missing
	 * rather than calling Gravatar or another service.
	 *
	 * @return array
	 */
	private static function members_panel_data() {
		if ( ! self::members_panel_enabled() || ! self::viewer_may_see_members() ) {
			return array();
		}
		$ids = array_map( 'intval', (array) get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) ) );
		shuffle( $ids );
		$members = array();
		foreach ( $ids as $user_id ) {
			$visibility = get_user_meta( $user_id, 'ceam_profile_visibility', true );
			if ( ! in_array( $visibility, array( 'public', 'members' ), true ) || CEAM_Members::is_member_inactive( $user_id ) ) {
				continue;
			}
			$user = get_userdata( $user_id );
			if ( ! $user || '' === trim( (string) $user->display_name ) ) {
				continue;
			}
			$photo    = '';
			$photo_id = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) );
			if ( $photo_id ) {
				$photo = (string) wp_get_attachment_image_url( $photo_id, 'medium' );
			}
			$members[] = array(
				'name'      => (string) $user->display_name,
				'photo_url' => $photo,
				'favourite' => self::favourite_cosplay( $user_id ),
				'bio'       => trim( wp_strip_all_tags( (string) get_user_meta( $user_id, 'ceam_biography', true ) ) ),
				'url'       => CEAM_Member_Portal::get_member_detail_url( $user_id, (string) $user->user_nicename ),
			);
			if ( count( $members ) >= self::MEMBER_PANEL_LIMIT ) {
				break;
			}
		}
		return $members;
	}

	/**
	 * An asset URL versioned by file modification time.
	 *
	 * @param string $relative_path Path inside the plugin.
	 * @return string
	 */
	private static function asset_url( $relative_path ) {
		$mtime = @filemtime( CEAM_PATH . $relative_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file falls back to the plugin version.
		return add_query_arg( 'ver', false !== $mtime ? (string) $mtime : CEAM_VERSION, CEAM_URL . $relative_path );
	}

	/**
	 * Send a small standalone refusal document and stop.
	 *
	 * A switched off or unknown console is a normal state
	 * and carries no fault code. A database that is not
	 * ready is a real problem and keeps CEAM-GEN-003.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Plain message.
	 * @return void
	 */
	private static function refuse( $status, $message ) {
		status_header( $status );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html__( 'Cosplay Allstars display', 'cosplay-event-attendees-manager' ) . '</title></head><body><main><h1>' . esc_html__( 'Cosplay Allstars display', 'cosplay-event-attendees-manager' ) . '</h1><p>' . esc_html( $message ) . '</p><p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ) . '</a></p></main></body></html>';
		exit;
	}

	/**
	 * Serve a display console request.
	 *
	 * Jarvis, the Star Wars inspired console, the Toy Story
	 * inspired console, the Ghostbusters inspired console and
	 * the Back to the Future inspired console share this gate,
	 * then Star Wars, Toy Story, Ghostbusters and Back to the
	 * Future hand over to their own renderers below
	 * and Jarvis continues exactly as it did in 0.62.1. The document has bundled CSS
	 * and JavaScript, no theme and no wp_head. Its one external
	 * dependency is Google Fonts for the prototype Orbitron,
	 * Rajdhani and Share Tech Mono type. Member data is added
	 * only where the server
	 * gate allows it, and no-cache headers are sent either
	 * way.
	 *
	 * @return void
	 */
	public static function handle_request() {
		$theme = get_query_var( self::QUERY_VAR );
		if ( '' === $theme || null === $theme ) {
			return;
		}
		$theme = is_scalar( $theme ) ? sanitize_key( $theme ) : '';
		$features = CEAM_For_Fun::features();
		$known    = array_merge( array( 'for-fun', 'index', 'jarvis', 'star-wars', 'toy-story', 'ghostbusters', 'back-to-the-future', 'doctor-who' ), array_keys( $features ) );
		if ( ! in_array( $theme, $known, true ) || ( isset( $features[ $theme ] ) && ! CEAM_For_Fun::feature_enabled( $theme ) ) || ( 'jarvis' === $theme && ! self::jarvis_enabled() ) || ( 'star-wars' === $theme && ! self::star_wars_enabled() ) || ( 'toy-story' === $theme && ! self::toy_story_enabled() ) || ( 'ghostbusters' === $theme && ! self::ghostbusters_enabled() ) || ( 'back-to-the-future' === $theme && ! self::back_to_the_future_enabled() ) || ( 'doctor-who' === $theme && ! self::doctor_who_enabled() ) || ( 'index' === $theme && ! self::index_enabled() ) || ( 'for-fun' === $theme && ! self::for_fun_enabled() ) ) {
			self::refuse( 404, __( 'That display is not available.', 'cosplay-event-attendees-manager' ) );
		}
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			self::refuse( 503, CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The display is temporarily unavailable because the database is not ready.', 'cosplay-event-attendees-manager' ) ) );
		}
		// 0.69.0: the one counting point, after both refusals
		// and before any renderer, so every served page is
		// counted exactly once and a 404, a switched off
		// console and a database not ready answer never are.
		// The counter applies its own switch, method,
		// administrator and bot rules and swallows its own
		// failures, so it can never break the page below.
		CEAM_Dashboard_Visits::record( $theme );
		if ( 'for-fun' === $theme ) {
			self::render_for_fun();
		}
		if ( isset( $features[ $theme ] ) ) {
			CEAM_For_Fun::render( $theme );
		}
		if ( 'index' === $theme ) {
			self::render_index();
		}
		if ( 'star-wars' === $theme ) {
			self::render_star_wars();
		}
		if ( 'toy-story' === $theme ) {
			self::render_toy_story();
		}
		if ( 'ghostbusters' === $theme ) {
			self::render_ghostbusters();
		}
		if ( 'back-to-the-future' === $theme ) {
			self::render_back_to_the_future();
		}
		if ( 'doctor-who' === $theme ) {
			self::render_doctor_who();
		}

		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::JARVIS_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'A full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'R.E.G.G.I.E. Jarvis Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@500;700;900&amp;family=Rajdhani:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-jarvis.css' ) ); ?>">
<?php CEAM_For_Fun::breadcrumb_style(); ?>
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-dashboard-links.css' ) ); ?>">
</head>
<body>
<?php $ceam_trail = CEAM_For_Fun::trail_start(); $ceam_trail[] = CEAM_For_Fun::dashboards_crumb(); $ceam_trail[] = array( 'label' => __( 'Jarvis', 'cosplay-event-attendees-manager' ), 'url' => '' ); CEAM_For_Fun::breadcrumbs( $ceam_trail, 'jarvis' ); ?>
<main class="ceam-jarvis" id="ceam-jarvis">
	<header class="ceam-jarvis-strip">
		<div class="ceam-jarvis-brand"><strong>R.E.G.G.I.E.</strong><span><?php esc_html_e( 'Cosplay Allstars display system', 'cosplay-event-attendees-manager' ); ?></span></div>
		<p class="ceam-jarvis-motto" id="ceam-jarvis-motto"></p>
		<p class="ceam-jarvis-online"><span aria-hidden="true"></span><?php esc_html_e( 'SYSTEM ONLINE', 'cosplay-event-attendees-manager' ); ?></p>
	</header>

	<div class="ceam-jarvis-grid">
		<section class="ceam-jarvis-panel ceam-jarvis-events" aria-labelledby="ceam-jarvis-events-title">
			<div class="ceam-jarvis-panel-head">
				<h2 class="ceam-title" id="ceam-jarvis-events-title"><?php esc_html_e( 'Event targets', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-jarvis-event-range"></span>
			</div>
			<div id="ceam-jarvis-event-list"></div>
			<div class="ceam-jarvis-pager">
				<button type="button" id="ceam-jarvis-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-jarvis-event-page"></span>
				<button type="button" id="ceam-jarvis-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-jarvis-intel" id="ceam-jarvis-intel"></div>
		</section>

		<section class="ceam-jarvis-centre" aria-label="<?php esc_attr_e( 'Jarvis core and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-jarvis-panel ceam-jarvis-core-panel">
				<div class="ceam-jarvis-stage">
					<canvas id="ceam-jarvis-core" aria-hidden="true"></canvas>
					<div class="ceam-jarvis-readout">
						<p id="ceam-jarvis-greeting"></p>
						<p class="ceam-jarvis-clock" id="ceam-jarvis-clock"></p>
						<p id="ceam-jarvis-date"></p>
						<p class="ceam-jarvis-core-motto"><?php esc_html_e( 'CREATE. INSPIRE. UNITE.', 'cosplay-event-attendees-manager' ); ?></p>
					</div>
				</div>
				<p class="ceam-jarvis-voice"><strong>R.E.G.G.I.E.</strong> <span id="ceam-jarvis-status"></span></p>
				<canvas id="ceam-jarvis-wave" aria-hidden="true"></canvas>
			</div>
			<div class="ceam-jarvis-panel ceam-jarvis-target">
				<p class="ceam-jarvis-lock" id="ceam-jarvis-lock"></p>
				<h1 id="ceam-jarvis-target-title"></h1>
				<p id="ceam-jarvis-target-meta"></p>
				<div class="ceam-jarvis-countdown" id="ceam-jarvis-countdown"></div>
			</div>
		</section>

		<aside class="ceam-jarvis-side">
			<section class="ceam-jarvis-panel" aria-labelledby="ceam-jarvis-counts-title">
				<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-counts-title"><?php esc_html_e( 'Allstar intel', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div class="ceam-jarvis-counts" id="ceam-jarvis-counts"></div>
				<p class="ceam-jarvis-history" id="ceam-jarvis-history"></p>
			</section>
			<section class="ceam-jarvis-panel" aria-labelledby="ceam-jarvis-growth-title">
				<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-jarvis-growth"></div>
			</section>
			<section class="ceam-jarvis-panel" aria-labelledby="ceam-jarvis-feed-title">
				<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-feed-title"><?php esc_html_e( 'System feed', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-jarvis-feed" id="ceam-jarvis-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-jarvis-bottom">
		<section class="ceam-jarvis-panel ceam-jarvis-character" aria-labelledby="ceam-jarvis-character-title">
			<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-character-title"><?php esc_html_e( 'Character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-jarvis-character"></div>
		</section>
		<section class="ceam-jarvis-panel ceam-jarvis-members" id="ceam-jarvis-members-panel" aria-labelledby="ceam-jarvis-members-title" hidden>
			<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-jarvis-member"></div>
			<button type="button" id="ceam-jarvis-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-jarvis-panel ceam-jarvis-controls" aria-labelledby="ceam-jarvis-controls-title">
			<div class="ceam-jarvis-panel-head"><h2 class="ceam-title" id="ceam-jarvis-controls-title"><?php esc_html_e( 'Display controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<button type="button" id="ceam-jarvis-wake"><?php esc_html_e( 'Wake the core', 'cosplay-event-attendees-manager' ); ?></button>
			<button type="button" id="ceam-jarvis-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-jarvis-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-jarvis-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-jarvis-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-jarvis-generated"></span></footer>
<?php self::dashboard_links( 'jarvis' ); ?>
</main>
<script type="application/json" id="ceam-jarvis-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-jarvis.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Serve the Star Wars inspired console (0.63.0).
	 *
	 * The second skin over public_data(), and nothing more:
	 * the same events, four counts, corrected history and
	 * display settings Jarvis receives, plus the same
	 * members_panel_data() behind the same server gate, so a
	 * logged out response carries no member data here either.
	 * No events or counts query runs for this theme.
	 *
	 * Inspired, not copied. The two emblems below are
	 * original inline SVG drawn for CEAM, an orange chevron
	 * ring and a red hexagon ring, never an official Imperial
	 * or Resistance logo, and the radar fighters in the
	 * script are original twin panel and four wing outlines
	 * in canvas code, with no still, artwork or traced asset.
	 *
	 * Type: Rajdhani and Share Tech Mono from Google Fonts
	 * carry every event name, date and venue, so the facts
	 * stay readable. Star Jedi and Aurebesh Bold are embedded
	 * as base64 WOFF2 in the console stylesheet, because the
	 * snapshot workflow carries UTF-8 only. Star Jedi is used
	 * sparingly for headings, shown in its cleaner lowercase
	 * letterforms while the readable words stay in the
	 * document, and Aurebesh is decorative labelling only,
	 * hidden from screen readers beside plain text headings.
	 * Licences are recorded in the Admin Help. No direct font
	 * download is offered beyond normal webfont loading.
	 *
	 * The Mr No Stripe hologram is a binary image, so like
	 * Sir Reginald it belongs in the Media Library with its
	 * address in Settings. An empty setting shows the
	 * character file without an image, never a crude drawing.
	 *
	 * @return void
	 */
	private static function render_star_wars() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::STAR_WARS_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Mr No Stripe', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'The trooper who started it all', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'A Stormtrooper from A New Hope with no blue tube stripes, which is exactly where the name came from. Mr No Stripe started in 2018, the first Worthing Carnival, with 3 participants.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'No blue tube stripes', 'cosplay-event-attendees-manager' ),
				__( 'First Worthing Carnival, 2018', 'cosplay-event-attendees-manager' ),
				__( 'Cosplay Allstars started in June 2024', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Star Wars Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-star-wars.css' ) ); ?>">
<?php CEAM_For_Fun::breadcrumb_style(); ?>
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-dashboard-links.css' ) ); ?>">
</head>
<body>
<?php $ceam_trail = CEAM_For_Fun::trail_start(); $ceam_trail[] = CEAM_For_Fun::dashboards_crumb(); $ceam_trail[] = array( 'label' => __( 'Star Wars inspired', 'cosplay-event-attendees-manager' ), 'url' => '' ); CEAM_For_Fun::breadcrumbs( $ceam_trail, 'star-wars' ); ?>
<main class="ceam-sw" id="ceam-sw" data-faction="rebel">
	<header class="ceam-sw-strip">
		<div class="ceam-sw-brand">
			<span class="ceam-sw-emblem" aria-hidden="true">
				<svg class="ceam-sw-emblem-rebel" viewBox="0 0 64 64" focusable="false"><circle cx="32" cy="32" r="28" fill="none" stroke="currentColor" stroke-width="3"/><path d="M12 40 L32 20 L52 40 L44 40 L32 29 L20 40 Z" fill="currentColor"/><path d="M20 49 L32 38 L44 49 L38 49 L32 44 L26 49 Z" fill="currentColor"/><rect x="29" y="8" width="6" height="9" fill="currentColor"/></svg>
				<svg class="ceam-sw-emblem-imperial" viewBox="0 0 64 64" focusable="false"><path d="M32 4 L56 18 L56 46 L32 60 L8 46 L8 18 Z" fill="none" stroke="currentColor" stroke-width="3"/><circle cx="32" cy="32" r="9" fill="none" stroke="currentColor" stroke-width="3"/><path d="M32 12 L32 21 M32 43 L32 52 M13 22 L21 27 M43 37 L51 42 M51 22 L43 27 M21 37 L13 42" stroke="currentColor" stroke-width="4"/></svg>
			</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-sw-subtitle"><?php esc_html_e( 'Rebel mission computer', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-sw-motto"><span class="ceam-sw-aurebesh" aria-hidden="true">create inspire unite</span><span id="ceam-sw-motto"></span></p>
		<p class="ceam-sw-online"><span aria-hidden="true"></span><span id="ceam-sw-online-label"><?php esc_html_e( 'TARGETING COMPUTER ONLINE', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-sw-grid">
		<section class="ceam-sw-panel ceam-sw-events" aria-labelledby="ceam-sw-events-title">
			<div class="ceam-sw-panel-head">
				<h2 id="ceam-sw-events-title"><?php esc_html_e( 'Mission targets', 'cosplay-event-attendees-manager' ); ?></h2>
				<span class="ceam-sw-aurebesh" aria-hidden="true">missions</span>
				<span id="ceam-sw-event-range"></span>
			</div>
			<div id="ceam-sw-event-list"></div>
			<div class="ceam-sw-pager">
				<button type="button" id="ceam-sw-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-sw-event-page"></span>
				<button type="button" id="ceam-sw-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-sw-intel" id="ceam-sw-intel"></div>
		</section>

		<section class="ceam-sw-centre" aria-label="<?php esc_attr_e( 'Targeting radar and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-sw-panel ceam-sw-radar-panel">
				<div class="ceam-sw-stage">
					<canvas id="ceam-sw-radar" aria-hidden="true"></canvas>
					<div class="ceam-sw-readout">
						<p id="ceam-sw-clock-label"><?php esc_html_e( 'MISSION CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
						<p class="ceam-sw-clock" id="ceam-sw-clock"></p>
						<p id="ceam-sw-date"></p>
					</div>
				</div>
				<p class="ceam-sw-legend"><?php esc_html_e( 'Radar contacts: twin panel fighter and four wing fighter, original outlines drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-sw-voice"><strong id="ceam-sw-droid-name">R2-ALLSTARS</strong> <span id="ceam-sw-status"></span></p>
			</div>
			<div class="ceam-sw-panel ceam-sw-target">
				<p class="ceam-sw-lock" id="ceam-sw-lock"></p>
				<h1 id="ceam-sw-target-title"></h1>
				<p id="ceam-sw-target-meta"></p>
				<div class="ceam-sw-countdown" id="ceam-sw-countdown"></div>
			</div>
		</section>

		<aside class="ceam-sw-side">
			<section class="ceam-sw-panel" aria-labelledby="ceam-sw-counts-title">
				<div class="ceam-sw-panel-head"><h2 id="ceam-sw-counts-title"><?php esc_html_e( 'Fleet intel', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">intel</span></div>
				<div class="ceam-sw-counts" id="ceam-sw-counts"></div>
				<p class="ceam-sw-history" id="ceam-sw-history"></p>
			</section>
			<section class="ceam-sw-panel" aria-labelledby="ceam-sw-growth-title">
				<div class="ceam-sw-panel-head"><h2 id="ceam-sw-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">parade</span></div>
				<div id="ceam-sw-growth"></div>
			</section>
			<section class="ceam-sw-panel" aria-labelledby="ceam-sw-feed-title">
				<div class="ceam-sw-panel-head"><h2 id="ceam-sw-feed-title"><?php esc_html_e( 'Droid feed', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">droid</span></div>
				<ul class="ceam-sw-feed" id="ceam-sw-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-sw-bottom">
		<section class="ceam-sw-panel ceam-sw-character" aria-labelledby="ceam-sw-character-title">
			<div class="ceam-sw-panel-head"><h2 id="ceam-sw-character-title"><?php esc_html_e( 'Hologram character file', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">hologram</span></div>
			<div id="ceam-sw-character"></div>
		</section>
		<section class="ceam-sw-panel ceam-sw-members" id="ceam-sw-members-panel" aria-labelledby="ceam-sw-members-title" hidden>
			<div class="ceam-sw-panel-head"><h2 id="ceam-sw-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-sw-member"></div>
			<button type="button" id="ceam-sw-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-sw-panel ceam-sw-controls" aria-labelledby="ceam-sw-controls-title">
			<div class="ceam-sw-panel-head"><h2 id="ceam-sw-controls-title"><?php esc_html_e( 'Cockpit controls', 'cosplay-event-attendees-manager' ); ?></h2><span class="ceam-sw-aurebesh" aria-hidden="true">cockpit</span></div>
			<div class="ceam-sw-factions" role="group" aria-label="<?php esc_attr_e( 'Console faction', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-sw-faction-rebel" aria-pressed="true"><?php esc_html_e( 'Rebel orange', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-sw-faction-imperial" aria-pressed="false"><?php esc_html_e( 'Imperial red', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-sw-punch"><?php esc_html_e( 'Punch it', 'cosplay-event-attendees-manager' ); ?></button>
			<button type="button" id="ceam-sw-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-sw-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-sw-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-sw-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Star Wars product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-sw-generated"></span></footer>
<?php self::dashboard_links( 'star-wars' ); ?>
</main>
<script type="application/json" id="ceam-sw-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-star-wars.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Serve the Toy Story inspired console (0.64.0).
	 *
	 * The third skin over public_data(), and nothing more:
	 * the same events, four counts, corrected history and
	 * display settings Jarvis and Star Wars receive, plus the
	 * same members_panel_data() behind the same server gate,
	 * so a logged out response carries no member data here
	 * either. No events or counts query runs for this theme,
	 * and no count is hard coded in the skin.
	 *
	 * Inspired, not copied. The cloud wallpaper and the boot
	 * below are original inline SVG drawn for CEAM, and the
	 * claw machine in the script is original canvas code,
	 * with no official logo, still, character artwork or
	 * traced asset. The drawing tablet and the spelling toy
	 * are generic toys and carry no brand name.
	 *
	 * Type: Fredoka, Nunito and Space Mono from Google Fonts,
	 * all open source under the SIL Open Font License.
	 * Fredoka carries the toy headings and numbers, Nunito
	 * every event name, date and venue, and Space Mono the
	 * spelling toy screen and small labels, so the facts stay
	 * readable. Google Fonts is the console's one external
	 * dependency, recorded in the Admin Help.
	 *
	 * The Sir Reginald wind-up toy is a binary image, so like
	 * the other character files it belongs in the Media
	 * Library with its address in Settings. An empty setting
	 * shows the character file without an image, never a
	 * crude drawing.
	 *
	 * 0.64.1: a double tap or double click on the machine
	 * drops the claw too, because on a phone the button is a
	 * long scroll from the machine and the grab was over by
	 * the time a visitor scrolled back. Simon ruled that with
	 * a double tap the button can stay where it is, so Drop
	 * the Claw is neither moved nor duplicated, and one small
	 * hint under the machine says so. The script owns the
	 * gesture; no fact, query or setting changes.
	 *
	 * @return void
	 */
	private static function render_toy_story() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::TOY_STORY_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor, wind-up edition', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'Sir Reginald as a wind-up toy for the display. The real Sir Reginald is a full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Brass wind-up key, for display only', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light">
<title><?php esc_html_e( 'Cosplay Allstars Toy Story Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&amp;family=Nunito:wght@400;600;700;800&amp;family=Space+Mono:wght@400;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-toy-story.css' ) ); ?>">
<?php CEAM_For_Fun::breadcrumb_style(); ?>
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-dashboard-links.css' ) ); ?>">
</head>
<body>
<?php $ceam_trail = CEAM_For_Fun::trail_start(); $ceam_trail[] = CEAM_For_Fun::dashboards_crumb(); $ceam_trail[] = array( 'label' => __( 'Toy Story inspired', 'cosplay-event-attendees-manager' ), 'url' => '' ); CEAM_For_Fun::breadcrumbs( $ceam_trail, 'toy-story' ); ?>
<svg class="ceam-toy-wallpaper" aria-hidden="true" focusable="false"><defs><g id="ceam-toy-cloud" fill="#ffffff"><ellipse cx="78" cy="72" rx="62" ry="20"/><circle cx="50" cy="60" r="24"/><circle cx="82" cy="48" r="31"/><circle cx="112" cy="61" r="22"/></g><pattern id="ceam-toy-clouds" width="330" height="220" patternUnits="userSpaceOnUse"><use href="#ceam-toy-cloud"/><use href="#ceam-toy-cloud" transform="translate(178 112) scale(.82)"/></pattern></defs><rect width="100%" height="100%" fill="url(#ceam-toy-clouds)"/></svg>
<main class="ceam-toy" id="ceam-toy" data-mode="cowboy">
	<header class="ceam-toy-strip">
		<div class="ceam-toy-brand">
			<span class="ceam-toy-badge" aria-hidden="true">CA</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-toy-subtitle"><?php esc_html_e( 'Cowboy toy box', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-toy-motto"><span id="ceam-toy-motto"></span></p>
		<p class="ceam-toy-online"><span aria-hidden="true"></span><span id="ceam-toy-online-label"><?php esc_html_e( 'TOY BOX OPEN', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-toy-grid">
		<section class="ceam-toy-panel ceam-toy-events" aria-labelledby="ceam-toy-events-title">
			<div class="ceam-toy-panel-head">
				<h2 id="ceam-toy-events-title"><?php esc_html_e( 'Round up the events', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-toy-event-range"></span>
			</div>
			<div id="ceam-toy-event-list"></div>
			<div class="ceam-toy-pager">
				<button type="button" id="ceam-toy-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-toy-event-page"></span>
				<button type="button" id="ceam-toy-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-toy-intel" id="ceam-toy-intel"></div>
		</section>

		<section class="ceam-toy-centre" aria-label="<?php esc_attr_e( 'Claw machine and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-toy-panel ceam-toy-machine-panel">
				<div class="ceam-toy-stage">
					<canvas id="ceam-toy-claw" aria-hidden="true"></canvas>
				</div>
				<p class="ceam-toy-claw-hint"><?php esc_html_e( 'Double tap or double click the machine to drop the claw.', 'cosplay-event-attendees-manager' ); ?></p>
				<div class="ceam-toy-readout">
					<p id="ceam-toy-clock-label"><?php esc_html_e( 'BEDROOM CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-toy-clock" id="ceam-toy-clock"></p>
					<p id="ceam-toy-date"></p>
				</div>
				<p class="ceam-toy-legend"><?php esc_html_e( 'The claw machine carries a numbered capsule for each event on this page, with the chosen capsule ringed in the lights. An unconfirmed capsule carries a question mark. Original artwork drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-toy-voice"><strong id="ceam-toy-host-name"><?php esc_html_e( 'SHERIFF SIR REGINALD', 'cosplay-event-attendees-manager' ); ?></strong> <span id="ceam-toy-status"></span></p>
			</div>
			<div class="ceam-toy-tablet">
				<div class="ceam-toy-tablet-screen">
					<p class="ceam-toy-lock" id="ceam-toy-lock"></p>
					<h1 id="ceam-toy-target-title"></h1>
					<p id="ceam-toy-target-meta"></p>
					<div class="ceam-toy-countdown" id="ceam-toy-countdown"></div>
				</div>
				<span class="ceam-toy-knob ceam-toy-knob-left" aria-hidden="true"></span>
				<p class="ceam-toy-tablet-word" aria-hidden="true"><?php esc_html_e( 'DRAW THE CARNIVAL', 'cosplay-event-attendees-manager' ); ?></p>
				<span class="ceam-toy-knob ceam-toy-knob-right" aria-hidden="true"></span>
			</div>
		</section>

		<aside class="ceam-toy-side">
			<section class="ceam-toy-panel ceam-toy-menu" aria-labelledby="ceam-toy-counts-title">
				<div class="ceam-toy-panel-head"><h2 id="ceam-toy-counts-title"><?php esc_html_e( 'Toy order menu', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-toy-counts"></div>
				<p class="ceam-toy-history" id="ceam-toy-history"></p>
				<svg class="ceam-toy-boot" viewBox="0 0 340 162" role="img" aria-label="<?php esc_attr_e( 'A toy cowboy boot marked Cosplay Allstars', 'cosplay-event-attendees-manager' ); ?>" focusable="false"><path d="M62 22 C48 8 44 4 50 2 C60 0 66 10 68 20 Z M128 20 C132 8 140 0 148 3 C154 6 146 12 136 24 Z" fill="#64401f"/><path d="M58 12 L138 12 L132 76 C130 92 144 100 172 105 L240 111 C280 115 306 118 310 126 L54 126 C56 88 56 48 58 12 Z" fill="#a9713d" stroke="#4a2c12" stroke-width="3"/><path d="M58 12 L138 12 L133 82 L59 82 C57 58 57 34 58 12 Z" fill="#1d7a72" stroke="#123f3b" stroke-width="3"/><path d="M58 12 L138 12 L137 26 L58 26 Z" fill="#c73e2e"/><g fill="none" stroke="#fff3d6" stroke-width="2.5" stroke-dasharray="5 4"><path d="M72 76 C70 52 84 44 98 34 C112 44 126 52 124 76"/><path d="M82 76 C82 60 90 54 98 48 C106 54 114 60 114 76"/><path d="M214 108 C226 100 244 104 252 114"/><path d="M66 88 L128 88"/></g><circle cx="98" cy="62" r="7" fill="#ffd94d" stroke="#8a5a00" stroke-width="2"/><path d="M54 126 L310 126 L306 146 L112 146 L106 136 L94 136 L90 158 L56 158 Z" fill="#4a2c12"/><text x="204" y="141" text-anchor="middle" font-family="Fredoka, Nunito, sans-serif" font-size="16" font-weight="600" letter-spacing="1" fill="#fff3d6">Cosplay Allstars</text></svg>
			</section>
			<section class="ceam-toy-panel" aria-labelledby="ceam-toy-growth-title">
				<div class="ceam-toy-panel-head"><h2 id="ceam-toy-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-toy-growth"></div>
			</section>
			<section class="ceam-toy-panel ceam-toy-spelling" aria-labelledby="ceam-toy-feed-title">
				<div class="ceam-toy-panel-head"><h2 id="ceam-toy-feed-title"><?php esc_html_e( 'Spelling toy', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-toy-feed" id="ceam-toy-feed"></ul>
				<div class="ceam-toy-tiles" aria-hidden="true"><span>C</span><span>R</span><span>E</span><span>A</span><span>T</span><span>E</span><span>!</span></div>
			</section>
		</aside>
	</div>

	<div class="ceam-toy-bottom">
		<section class="ceam-toy-panel ceam-toy-character" aria-labelledby="ceam-toy-character-title">
			<div class="ceam-toy-panel-head"><h2 id="ceam-toy-character-title"><?php esc_html_e( 'Wind-up character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-toy-character"></div>
		</section>
		<section class="ceam-toy-panel ceam-toy-members" id="ceam-toy-members-panel" aria-labelledby="ceam-toy-members-title" hidden>
			<div class="ceam-toy-panel-head"><h2 id="ceam-toy-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-toy-member"></div>
			<button type="button" id="ceam-toy-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-toy-panel ceam-toy-controls" aria-labelledby="ceam-toy-controls-title">
			<div class="ceam-toy-panel-head"><h2 id="ceam-toy-controls-title"><?php esc_html_e( 'Toy box controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div class="ceam-toy-modes" role="group" aria-label="<?php esc_attr_e( 'Console mode', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-toy-mode-cowboy" aria-pressed="true"><?php esc_html_e( 'Cowboy', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-toy-mode-ranger" aria-pressed="false"><?php esc_html_e( 'Space ranger', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-toy-drop"><?php esc_html_e( 'Drop the Claw', 'cosplay-event-attendees-manager' ); ?></button>
			<button type="button" id="ceam-toy-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-toy-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-toy-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-toy-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Toy Story product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-toy-generated"></span></footer>
<?php self::dashboard_links( 'toy-story' ); ?>
</main>
<script type="application/json" id="ceam-toy-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-toy-story.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}
	/**
	 * Serve the Ghostbusters inspired console (0.65.0).
	 *
	 * The fourth skin over the same contract: public_data()
	 * and the server gated members_panel_data(), nothing else
	 * for facts, no events or counts query of its own and no
	 * count hard coded in the skin. The call log, containment
	 * unit, spectral meter, countdown timer, station
	 * inventory, glass parade growth tubes and dispatch log
	 * are presentation only. The meter is decorative: it
	 * reacts to which event is chosen and measures nothing
	 * real. Planned events stay UNCONFIRMED with a planned
	 * month only and no countdown.
	 *
	 * Inspired, not copied. The containment unit, meter,
	 * canisters, spectre and stream in the script are
	 * original canvas code drawn for CEAM, with no official
	 * logo, still, character artwork, traced asset, branded
	 * equipment name or film catchphrase.
	 *
	 * Type: Black Ops One, Barlow and Share Tech Mono from
	 * Google Fonts, all open source under the SIL Open Font
	 * License. Black Ops One carries the stencilled station
	 * headings, Barlow every event name, date and venue, and
	 * Share Tech Mono the dispatch log and small labels, so
	 * the facts stay readable. The display font Simon
	 * supplied was checked and found free for personal use
	 * only, so it is not used, embedded or copied. Google
	 * Fonts is the console's one external dependency,
	 * recorded in the Admin Help.
	 *
	 * Simon's claw lesson is built in from the start: the
	 * Start the Containment Stream button sits directly
	 * under the unit, so on a phone the button and the
	 * animation are on screen together, and a double tap or
	 * double click on the unit starts the same stream. The
	 * button remains the primary control.
	 *
	 * The Sir Reginald containment picture is a binary image,
	 * so like the other character files it belongs in the
	 * Media Library with its address in Settings. An empty
	 * setting shows the character file without an image,
	 * never a crude drawing.
	 *
	 * @return void
	 */
	private static function render_ghostbusters() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::GHOSTBUSTERS_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor, night duty', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'Sir Reginald on containment duty for the display. The real Sir Reginald is a full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Containment duty, for display only', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Ghostbusters Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Black+Ops+One&amp;family=Barlow:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-ghostbusters.css' ) ); ?>">
<?php CEAM_For_Fun::breadcrumb_style(); ?>
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-dashboard-links.css' ) ); ?>">
</head>
<body>
<?php $ceam_trail = CEAM_For_Fun::trail_start(); $ceam_trail[] = CEAM_For_Fun::dashboards_crumb(); $ceam_trail[] = array( 'label' => __( 'Ghostbusters inspired', 'cosplay-event-attendees-manager' ), 'url' => '' ); CEAM_For_Fun::breadcrumbs( $ceam_trail, 'ghostbusters' ); ?>
<main class="ceam-ghost" id="ceam-ghost" data-mode="containment">
	<header class="ceam-ghost-strip">
		<div class="ceam-ghost-brand">
			<span class="ceam-ghost-badge" aria-hidden="true">CA</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-ghost-subtitle"><?php esc_html_e( 'Firehouse containment console', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-ghost-motto"><span id="ceam-ghost-motto"></span></p>
		<p class="ceam-ghost-online"><span aria-hidden="true"></span><span id="ceam-ghost-online-label"><?php esc_html_e( 'CONTAINMENT STEADY', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-ghost-grid">
		<section class="ceam-ghost-panel ceam-ghost-events" aria-labelledby="ceam-ghost-events-title">
			<div class="ceam-ghost-panel-head">
				<h2 id="ceam-ghost-events-title"><?php esc_html_e( 'Call log', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-ghost-event-range"></span>
			</div>
			<div id="ceam-ghost-event-list"></div>
			<div class="ceam-ghost-pager">
				<button type="button" id="ceam-ghost-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-ghost-event-page"></span>
				<button type="button" id="ceam-ghost-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-ghost-intel" id="ceam-ghost-intel"></div>
		</section>

		<section class="ceam-ghost-centre" aria-label="<?php esc_attr_e( 'Containment unit and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-ghost-panel ceam-ghost-unit-panel">
				<div class="ceam-ghost-stage">
					<canvas id="ceam-ghost-unit" aria-hidden="true"></canvas>
				</div>
				<button type="button" id="ceam-ghost-stream"><?php esc_html_e( 'Start the Containment Stream', 'cosplay-event-attendees-manager' ); ?></button>
				<p class="ceam-ghost-unit-hint"><?php esc_html_e( 'Or double tap or double click the unit.', 'cosplay-event-attendees-manager' ); ?></p>
				<div class="ceam-ghost-readout">
					<p id="ceam-ghost-clock-label"><?php esc_html_e( 'STATION CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-ghost-clock" id="ceam-ghost-clock"></p>
					<p id="ceam-ghost-date"></p>
				</div>
				<p class="ceam-ghost-legend"><?php esc_html_e( 'The containment unit carries a numbered canister for each event on this page, with the spectre over the chosen canister and a question mark on an unconfirmed one. The spectral meter is decorative and reacts to the chosen call. Original artwork drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-ghost-voice"><strong id="ceam-ghost-host-name"><?php esc_html_e( 'SIR REGINALD, NIGHT DUTY', 'cosplay-event-attendees-manager' ); ?></strong> <span id="ceam-ghost-status"></span></p>
			</div>
			<div class="ceam-ghost-timer">
				<p class="ceam-ghost-lock" id="ceam-ghost-lock"></p>
				<h1 id="ceam-ghost-target-title"></h1>
				<p id="ceam-ghost-target-meta"></p>
				<div class="ceam-ghost-countdown" id="ceam-ghost-countdown"></div>
			</div>
		</section>

		<aside class="ceam-ghost-side">
			<section class="ceam-ghost-panel" aria-labelledby="ceam-ghost-counts-title">
				<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-counts-title"><?php esc_html_e( 'Station inventory', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-ghost-counts"></div>
				<p class="ceam-ghost-history" id="ceam-ghost-history"></p>
			</section>
			<section class="ceam-ghost-panel" aria-labelledby="ceam-ghost-growth-title">
				<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-ghost-growth"></div>
			</section>
			<section class="ceam-ghost-panel" aria-labelledby="ceam-ghost-feed-title">
				<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-feed-title"><?php esc_html_e( 'Dispatch log', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-ghost-feed" id="ceam-ghost-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-ghost-bottom">
		<section class="ceam-ghost-panel ceam-ghost-character" aria-labelledby="ceam-ghost-character-title">
			<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-character-title"><?php esc_html_e( 'Containment character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-ghost-character"></div>
		</section>
		<section class="ceam-ghost-panel ceam-ghost-members" id="ceam-ghost-members-panel" aria-labelledby="ceam-ghost-members-title" hidden>
			<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-ghost-member"></div>
			<button type="button" id="ceam-ghost-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-ghost-panel ceam-ghost-controls" aria-labelledby="ceam-ghost-controls-title">
			<div class="ceam-ghost-panel-head"><h2 id="ceam-ghost-controls-title"><?php esc_html_e( 'Station controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div class="ceam-ghost-modes" role="group" aria-label="<?php esc_attr_e( 'Console mode', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-ghost-mode-containment" aria-pressed="true"><?php esc_html_e( 'Containment', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-ghost-mode-alarm" aria-pressed="false"><?php esc_html_e( 'Alarm', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-ghost-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-ghost-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-ghost-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-ghost-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Ghostbusters product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-ghost-generated"></span></footer>
<?php self::dashboard_links( 'ghostbusters' ); ?>
</main>
<script type="application/json" id="ceam-ghost-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-ghostbusters.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Serve the Back to the Future inspired console (0.66.0).
	 *
	 * The fifth skin over the same contract: public_data()
	 * and the server gated members_panel_data(), nothing else
	 * for facts, no events or counts query of its own and no
	 * count hard coded in the skin. The time circuits,
	 * destination list, town almanac entry, dashboard,
	 * countdown, dashboard record, lit road parade growth and
	 * console log are presentation only.
	 *
	 * Circuit honesty is the point of this skin. Destination
	 * is a confirmed contract start date exactly, or a planned
	 * month and year with dashes for the day and UNCONFIRMED,
	 * never the first of the month, and dashes throughout
	 * where no month is set. The contract carries no event
	 * clock time, so the destination row shows its state where
	 * a time would sit, not an invented hour. Present is the
	 * visitor browser live clock. The contract carries no past
	 * event date either, so last time departed shows only the
	 * earliest parade growth year, labelled as the first
	 * Worthing Carnival year, with dashes for month and day.
	 * The speed test is decorative and sets no date.
	 *
	 * Inspired, not copied. The circuits, dashboard,
	 * speedometer, time field, clock tower, town square and
	 * destination plates in the script are original canvas
	 * code drawn for CEAM, with no official logo, still, car
	 * artwork, character artwork, traced asset, branded name
	 * or film catchphrase. The almanac is a plain generic town
	 * almanac page, with no official cover.
	 *
	 * Type: Audiowide, Barlow and Share Tech Mono from Google
	 * Fonts, all open source under the SIL Open Font License.
	 * Audiowide carries the dashboard headings, Barlow every
	 * event name, date and venue, and Share Tech Mono the
	 * circuits, log and small labels, so the facts stay
	 * readable. No personal use font is used. Google Fonts is
	 * the console's one external dependency, recorded in the
	 * Admin Help.
	 *
	 * Simon's claw lesson is built in from the start: the Run
	 * the Speed Test to 88 button sits directly under the
	 * dashboard, so on a phone the button and the animation
	 * are on screen together, and a double tap or double click
	 * on the dashboard starts the same test. The button remains
	 * the primary control.
	 *
	 * The Sir Reginald time console picture is a binary image,
	 * so like the other character files it belongs in the
	 * Media Library with its address in Settings. An empty
	 * setting shows the character file without an image,
	 * never a crude drawing.
	 *
	 * @return void
	 */
	private static function render_back_to_the_future() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::BACK_TO_THE_FUTURE_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor, timekeeper', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'Sir Reginald keeping the time circuits for the display. The real Sir Reginald is a full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Timekeeping, for display only', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Back to the Future Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Audiowide&amp;family=Barlow:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-back-to-the-future.css' ) ); ?>">
<?php CEAM_For_Fun::breadcrumb_style(); ?>
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-dashboard-links.css' ) ); ?>">
</head>
<body>
<?php $ceam_trail = CEAM_For_Fun::trail_start(); $ceam_trail[] = CEAM_For_Fun::dashboards_crumb(); $ceam_trail[] = array( 'label' => __( 'Back to the Future inspired', 'cosplay-event-attendees-manager' ), 'url' => '' ); CEAM_For_Fun::breadcrumbs( $ceam_trail, 'back-to-the-future' ); ?>
<main class="ceam-time" id="ceam-time" data-mode="dashboard">
	<header class="ceam-time-strip">
		<div class="ceam-time-brand">
			<span class="ceam-time-badge" aria-hidden="true">CA</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-time-subtitle"><?php esc_html_e( 'Time circuit console, 1985 dashboard', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-time-motto"><span id="ceam-time-motto"></span></p>
		<p class="ceam-time-online"><span aria-hidden="true"></span><span id="ceam-time-online-label"><?php esc_html_e( 'CIRCUITS LIT', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-time-grid">
		<section class="ceam-time-panel ceam-time-events" aria-labelledby="ceam-time-events-title">
			<div class="ceam-time-panel-head">
				<h2 id="ceam-time-events-title"><?php esc_html_e( 'Destination list', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-time-event-range"></span>
			</div>
			<div id="ceam-time-event-list"></div>
			<div class="ceam-time-pager">
				<button type="button" id="ceam-time-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-time-event-page"></span>
				<button type="button" id="ceam-time-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-time-intel" id="ceam-time-intel"></div>
		</section>

		<section class="ceam-time-centre" aria-label="<?php esc_attr_e( 'Time circuits, dashboard and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-time-panel ceam-time-dashboard-panel">
				<div class="ceam-time-circuits">
					<div class="ceam-time-circuit is-destination">
						<p class="ceam-time-circuit-label"><span><?php esc_html_e( 'DESTINATION TIME', 'cosplay-event-attendees-manager' ); ?></span><span><?php esc_html_e( 'DATE ONLY, NO EVENT CLOCK TIME SET', 'cosplay-event-attendees-manager' ); ?></span></p>
						<div class="ceam-time-circuit-fields">
							<div><span class="ceam-time-led" id="ceam-time-dest-month">---</span><small><?php esc_html_e( 'MONTH', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-dest-day">--</span><small><?php esc_html_e( 'DAY', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-dest-year">----</span><small><?php esc_html_e( 'YEAR', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led ceam-time-led-state" id="ceam-time-dest-state"></span><small><?php esc_html_e( 'STATE', 'cosplay-event-attendees-manager' ); ?></small></div>
						</div>
					</div>
					<div class="ceam-time-circuit is-present">
						<p class="ceam-time-circuit-label"><span><?php esc_html_e( 'PRESENT TIME', 'cosplay-event-attendees-manager' ); ?></span><span><?php esc_html_e( 'YOUR LIVE CLOCK', 'cosplay-event-attendees-manager' ); ?></span></p>
						<div class="ceam-time-circuit-fields">
							<div><span class="ceam-time-led" id="ceam-time-present-month">---</span><small><?php esc_html_e( 'MONTH', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-present-day">--</span><small><?php esc_html_e( 'DAY', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-present-year">----</span><small><?php esc_html_e( 'YEAR', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-present-time"></span><small><?php esc_html_e( 'TIME', 'cosplay-event-attendees-manager' ); ?></small></div>
						</div>
					</div>
					<div class="ceam-time-circuit is-last">
						<p class="ceam-time-circuit-label"><span><?php esc_html_e( 'LAST TIME DEPARTED', 'cosplay-event-attendees-manager' ); ?></span><span><?php esc_html_e( 'YEAR ONLY', 'cosplay-event-attendees-manager' ); ?></span></p>
						<div class="ceam-time-circuit-fields">
							<div><span class="ceam-time-led" id="ceam-time-last-month">---</span><small><?php esc_html_e( 'MONTH', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-last-day">--</span><small><?php esc_html_e( 'DAY', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led" id="ceam-time-last-year">----</span><small><?php esc_html_e( 'YEAR', 'cosplay-event-attendees-manager' ); ?></small></div>
							<div><span class="ceam-time-led ceam-time-led-state" id="ceam-time-last-state"><?php esc_html_e( 'YEAR ONLY', 'cosplay-event-attendees-manager' ); ?></span><small><?php esc_html_e( 'RECORD', 'cosplay-event-attendees-manager' ); ?></small></div>
						</div>
						<p class="ceam-time-circuit-note" id="ceam-time-last-note"></p>
					</div>
				</div>
				<div class="ceam-time-stage">
					<canvas id="ceam-time-dashboard" aria-hidden="true"></canvas>
				</div>
				<button type="button" id="ceam-time-run"><?php esc_html_e( 'Run the Speed Test to 88', 'cosplay-event-attendees-manager' ); ?></button>
				<p class="ceam-time-dashboard-hint"><?php esc_html_e( 'Or double tap or double click the dashboard. A display test only, it sets no date.', 'cosplay-event-attendees-manager' ); ?></p>
				<div class="ceam-time-readout">
					<p id="ceam-time-clock-label"><?php esc_html_e( 'TOWN CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-time-clock" id="ceam-time-clock"></p>
					<p id="ceam-time-date"></p>
				</div>
				<p class="ceam-time-legend"><?php esc_html_e( 'The dashboard carries a numbered destination plate for each event on this page, the chosen plate ringed in the lights and a question mark on an unconfirmed one. The clock tower shows your live time. The speedometer and time field are decorative. Original artwork drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-time-voice"><strong id="ceam-time-host-name"><?php esc_html_e( 'SIR REGINALD, TIMEKEEPER', 'cosplay-event-attendees-manager' ); ?></strong> <span id="ceam-time-status"></span></p>
			</div>
			<div class="ceam-time-timer">
				<p class="ceam-time-lock" id="ceam-time-lock"></p>
				<h1 id="ceam-time-target-title"></h1>
				<p id="ceam-time-target-meta"></p>
				<div class="ceam-time-countdown" id="ceam-time-countdown"></div>
			</div>
		</section>

		<aside class="ceam-time-side">
			<section class="ceam-time-panel" aria-labelledby="ceam-time-counts-title">
				<div class="ceam-time-panel-head"><h2 id="ceam-time-counts-title"><?php esc_html_e( 'Dashboard record', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-time-counts"></div>
				<p class="ceam-time-history" id="ceam-time-history"></p>
			</section>
			<section class="ceam-time-panel" aria-labelledby="ceam-time-growth-title">
				<div class="ceam-time-panel-head"><h2 id="ceam-time-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-time-growth"></div>
			</section>
			<section class="ceam-time-panel" aria-labelledby="ceam-time-feed-title">
				<div class="ceam-time-panel-head"><h2 id="ceam-time-feed-title"><?php esc_html_e( 'Console log', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-time-feed" id="ceam-time-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-time-bottom">
		<section class="ceam-time-panel ceam-time-character" aria-labelledby="ceam-time-character-title">
			<div class="ceam-time-panel-head"><h2 id="ceam-time-character-title"><?php esc_html_e( 'Timekeeper character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-time-character"></div>
		</section>
		<section class="ceam-time-panel ceam-time-members" id="ceam-time-members-panel" aria-labelledby="ceam-time-members-title" hidden>
			<div class="ceam-time-panel-head"><h2 id="ceam-time-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-time-member"></div>
			<button type="button" id="ceam-time-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-time-panel ceam-time-controls" aria-labelledby="ceam-time-controls-title">
			<div class="ceam-time-panel-head"><h2 id="ceam-time-controls-title"><?php esc_html_e( 'Console controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div class="ceam-time-modes" role="group" aria-label="<?php esc_attr_e( 'Console mode', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-time-mode-dashboard" aria-pressed="true"><?php esc_html_e( '1985 Dashboard', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-time-mode-lightning" aria-pressed="false"><?php esc_html_e( 'Lightning Night', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-time-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-time-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-time-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-time-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Back to the Future product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-time-generated"></span></footer>
<?php self::dashboard_links( 'back-to-the-future' ); ?>
</main>
<script type="application/json" id="ceam-time-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-back-to-the-future.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * The Doctor Who inspired console (0.67.0).
	 *
	 * Sixth skin over the same public_data() contract and
	 * server gated members_panel_data(), no query of its own.
	 * Original console room, central column, roundels, scanner
	 * screens, generic pocket scanner, plain blue panelled door
	 * and vortex. No official logo, still, broadcaster artwork,
	 * traced ship, police box signage, character artwork or
	 * catchphrase. Cinzel, Barlow and Share Tech Mono from
	 * Google Fonts, SIL Open Font License; external request
	 * recorded in Admin Help. Vortex button directly under the
	 * visual, guarded double tap too, button primary. Binary
	 * Sir Reginald picture belongs in Media Library; empty
	 * setting shows no image. No-cache either way.
	 *
	 * @return void
	 */
	private static function render_doctor_who() {
		$data            = self::public_data();
		$data['members'] = self::members_panel_data();
		$image_url       = trim( (string) get_option( self::DOCTOR_WHO_IMAGE_OPTION, '' ) );
		$data['character'] = array(
			'name'        => __( 'Sir Reginald Clawsworth III', 'cosplay-event-attendees-manager' ),
			'also_known'  => __( 'Reggie the Raptor, console keeper', 'cosplay-event-attendees-manager' ),
			'image_url'   => $image_url,
			'description' => __( 'Sir Reginald keeping the console room for the display. The real Sir Reginald is a full size walk-around dinosaur based in Worthing, about 2.5 metres tall and 4 metres long, with blinking eyes, an opening mouth and realistic sounds.', 'cosplay-event-attendees-manager' ),
			'facts'       => array(
				__( 'Top hat, monocle and cravat', 'cosplay-event-attendees-manager' ),
				__( 'Console keeping, for display only', 'cosplay-event-attendees-manager' ),
				__( 'Camera in his nose', 'cosplay-event-attendees-manager' ),
				__( 'Joined Cosplay Allstars in September 2026', 'cosplay-event-attendees-manager' ),
			),
		);
		$json = wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( false === $json ) {
			$json = '{}';
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Doctor Who Inspired Display', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&amp;family=Barlow:wght@400;500;600;700&amp;family=Share+Tech+Mono&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-doctor-who.css' ) ); ?>">
<?php CEAM_For_Fun::breadcrumb_style(); ?>
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-dashboard-links.css' ) ); ?>">
</head>
<body>
<?php $ceam_trail = CEAM_For_Fun::trail_start(); $ceam_trail[] = CEAM_For_Fun::dashboards_crumb(); $ceam_trail[] = array( 'label' => __( 'Doctor Who inspired', 'cosplay-event-attendees-manager' ), 'url' => '' ); CEAM_For_Fun::breadcrumbs( $ceam_trail, 'doctor-who' ); ?>
<main class="ceam-who" id="ceam-who" data-mode="console">
	<header class="ceam-who-strip">
		<div class="ceam-who-brand">
			<span class="ceam-who-badge" aria-hidden="true">CA</span>
			<div><strong>Cosplay Allstars</strong><span id="ceam-who-subtitle"><?php esc_html_e( 'Console room, Worthing coordinates', 'cosplay-event-attendees-manager' ); ?></span></div>
		</div>
		<p class="ceam-who-motto"><span id="ceam-who-motto"></span></p>
		<p class="ceam-who-online"><span aria-hidden="true"></span><span id="ceam-who-online-label"><?php esc_html_e( 'ROTOR TURNING', 'cosplay-event-attendees-manager' ); ?></span></p>
	</header>

	<div class="ceam-who-grid">
		<section class="ceam-who-panel ceam-who-events" aria-labelledby="ceam-who-events-title">
			<div class="ceam-who-panel-head">
				<h2 id="ceam-who-events-title"><?php esc_html_e( 'Scanner coordinates', 'cosplay-event-attendees-manager' ); ?></h2>
				<span id="ceam-who-event-range"></span>
			</div>
			<div id="ceam-who-event-list"></div>
			<div class="ceam-who-pager">
				<button type="button" id="ceam-who-events-previous"><?php esc_html_e( 'Previous events', 'cosplay-event-attendees-manager' ); ?></button>
				<span id="ceam-who-event-page"></span>
				<button type="button" id="ceam-who-events-next"><?php esc_html_e( 'More events', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<div class="ceam-who-intel" id="ceam-who-intel"></div>
		</section>

		<section class="ceam-who-centre" aria-label="<?php esc_attr_e( 'Console room and countdown', 'cosplay-event-attendees-manager' ); ?>">
			<div class="ceam-who-panel ceam-who-room-panel">
				<div class="ceam-who-stage">
					<canvas id="ceam-who-console" aria-hidden="true"></canvas>
				</div>
				<button type="button" id="ceam-who-run"><?php esc_html_e( 'Take a Vortex Flight', 'cosplay-event-attendees-manager' ); ?></button>
				<p class="ceam-who-room-hint"><?php esc_html_e( 'Or double tap or double click the console room. A display flight only, it changes no date.', 'cosplay-event-attendees-manager' ); ?></p>
				<div class="ceam-who-readout">
					<p id="ceam-who-clock-label"><?php esc_html_e( 'CONSOLE ROOM CLOCK', 'cosplay-event-attendees-manager' ); ?></p>
					<p class="ceam-who-clock" id="ceam-who-clock"></p>
					<p id="ceam-who-date"></p>
				</div>
				<p class="ceam-who-legend"><?php esc_html_e( 'The console room carries a numbered coordinate orb for each event on this page, the chosen orb ringed in the lights and a question mark on an unconfirmed one. The central column, roundels, scanner screens and generic pocket scanner are decorative. Original artwork drawn for this console.', 'cosplay-event-attendees-manager' ); ?></p>
				<p class="ceam-who-voice"><strong id="ceam-who-host-name"><?php esc_html_e( 'SIR REGINALD, CONSOLE KEEPER', 'cosplay-event-attendees-manager' ); ?></strong> <span id="ceam-who-status"></span></p>
			</div>
			<div class="ceam-who-timer">
				<p class="ceam-who-lock" id="ceam-who-lock"></p>
				<h1 id="ceam-who-target-title"></h1>
				<p id="ceam-who-target-meta"></p>
				<div class="ceam-who-countdown" id="ceam-who-countdown"></div>
			</div>
		</section>

		<aside class="ceam-who-side">
			<section class="ceam-who-panel" aria-labelledby="ceam-who-counts-title">
				<div class="ceam-who-panel-head"><h2 id="ceam-who-counts-title"><?php esc_html_e( 'Console record', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-who-counts"></div>
				<p class="ceam-who-history" id="ceam-who-history"></p>
			</section>
			<section class="ceam-who-panel" aria-labelledby="ceam-who-growth-title">
				<div class="ceam-who-panel-head"><h2 id="ceam-who-growth-title"><?php esc_html_e( 'Parade growth', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<div id="ceam-who-growth"></div>
			</section>
			<section class="ceam-who-panel" aria-labelledby="ceam-who-feed-title">
				<div class="ceam-who-panel-head"><h2 id="ceam-who-feed-title"><?php esc_html_e( 'Pocket scanner feed', 'cosplay-event-attendees-manager' ); ?></h2></div>
				<ul class="ceam-who-feed" id="ceam-who-feed"></ul>
			</section>
		</aside>
	</div>

	<div class="ceam-who-bottom">
		<section class="ceam-who-panel ceam-who-character" aria-labelledby="ceam-who-character-title">
			<div class="ceam-who-panel-head"><h2 id="ceam-who-character-title"><?php esc_html_e( 'Console keeper character file', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div id="ceam-who-character"></div>
		</section>
		<section class="ceam-who-panel ceam-who-members" id="ceam-who-members-panel" aria-labelledby="ceam-who-members-title" hidden>
			<div class="ceam-who-panel-head"><h2 id="ceam-who-members-title"><?php esc_html_e( 'Member spotlight', 'cosplay-event-attendees-manager' ); ?></h2><span><?php esc_html_e( 'Members only', 'cosplay-event-attendees-manager' ); ?></span></div>
			<div id="ceam-who-member"></div>
			<button type="button" id="ceam-who-member-next"><?php esc_html_e( 'Another member', 'cosplay-event-attendees-manager' ); ?></button>
		</section>
		<section class="ceam-who-panel ceam-who-controls" aria-labelledby="ceam-who-controls-title">
			<div class="ceam-who-panel-head"><h2 id="ceam-who-controls-title"><?php esc_html_e( 'Console controls', 'cosplay-event-attendees-manager' ); ?></h2></div>
			<div class="ceam-who-modes" role="group" aria-label="<?php esc_attr_e( 'Console mode', 'cosplay-event-attendees-manager' ); ?>">
				<button type="button" id="ceam-who-mode-console" aria-pressed="true"><?php esc_html_e( 'Console Room', 'cosplay-event-attendees-manager' ); ?></button>
				<button type="button" id="ceam-who-mode-vortex" aria-pressed="false"><?php esc_html_e( 'Vortex Flight', 'cosplay-event-attendees-manager' ); ?></button>
			</div>
			<button type="button" id="ceam-who-cycle" aria-pressed="false"><?php esc_html_e( 'Auto cycle', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-who-animation" aria-pressed="true"><?php esc_html_e( 'Animation', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-who-sound" aria-pressed="false" hidden><?php esc_html_e( 'Console sound', 'cosplay-event-attendees-manager' ); ?> <span></span></button>
			<button type="button" id="ceam-who-fullscreen"><?php esc_html_e( 'Fullscreen', 'cosplay-event-attendees-manager' ); ?></button>
			<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		</section>
	</div>
	<footer><span><?php esc_html_e( 'Cosplay Allstars. A fan made inspired display, not an official Doctor Who product.', 'cosplay-event-attendees-manager' ); ?></span><span id="ceam-who-generated"></span></footer>
<?php self::dashboard_links( 'doctor-who' ); ?>
</main>
<script type="application/json" id="ceam-who-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-display-doctor-who.js' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}


	/**
	 * The dashboards index cards, switched on consoles only.
	 *
	 * Settings only, by design. The index needs no event,
	 * count or member fact to describe a console, so it
	 * calls neither the public contract nor the members
	 * panel and runs no CEAM table query of any kind. A
	 * switched off console is simply not in this list, so
	 * its name, preview and address never reach the page.
	 * Each address comes from that console's own URL
	 * method, so pretty permalinks, plain permalinks and a
	 * genuine page at one console address are all answered
	 * by the rules that console already follows.
	 *
	 * @return array List of card arrays.
	 */
	private static function index_cards() {
		$cards = array();
		if ( self::jarvis_enabled() ) {
			$cards[] = array(
				'slug'        => 'jarvis',
				'title'       => __( 'Jarvis', 'cosplay-event-attendees-manager' ),
				'description' => __( 'A glowing core, event targets and a live countdown, with Sir Reginald in the character file.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Open the Jarvis dashboard', 'cosplay-event-attendees-manager' ),
				'url'         => self::jarvis_url(),
			);
		}
		if ( self::star_wars_enabled() ) {
			$cards[] = array(
				'slug'        => 'star-wars',
				'title'       => __( 'Star Wars inspired', 'cosplay-event-attendees-manager' ),
				'description' => __( 'A radar scope and targeting computer over a starfield, in Rebel orange or Imperial red.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Open the Star Wars inspired dashboard', 'cosplay-event-attendees-manager' ),
				'url'         => self::star_wars_url(),
			);
		}
		if ( self::toy_story_enabled() ) {
			$cards[] = array(
				'slug'        => 'toy-story',
				'title'       => __( 'Toy Story inspired', 'cosplay-event-attendees-manager' ),
				'description' => __( 'A claw machine full of event capsules. Drop the claw, or double tap the machine.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Open the Toy Story inspired dashboard', 'cosplay-event-attendees-manager' ),
				'url'         => self::toy_story_url(),
			);
		}
		if ( self::ghostbusters_enabled() ) {
			$cards[] = array(
				'slug'        => 'ghostbusters',
				'title'       => __( 'Ghostbusters inspired', 'cosplay-event-attendees-manager' ),
				'description' => __( 'A firehouse containment unit, a spectral meter and one canister for each event.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Open the Ghostbusters inspired dashboard', 'cosplay-event-attendees-manager' ),
				'url'         => self::ghostbusters_url(),
			);
		}
		if ( self::back_to_the_future_enabled() ) {
			$cards[] = array(
				'slug'        => 'back-to-the-future',
				'title'       => __( 'Back to the Future inspired', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Time circuits over a steel dashboard and clock tower. Planned dates stay unconfirmed.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Open the Back to the Future inspired dashboard', 'cosplay-event-attendees-manager' ),
				'url'         => self::back_to_the_future_url(),
			);
		}
		if ( self::doctor_who_enabled() ) {
			$cards[] = array(
				'slug'        => 'doctor-who',
				'title'       => __( 'Doctor Who inspired', 'cosplay-event-attendees-manager' ),
				'description' => __( 'A copper and teal console room with a moving central column and a vortex flight.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Open the Doctor Who inspired dashboard', 'cosplay-event-attendees-manager' ),
				'url'         => self::doctor_who_url(),
			);
		}
		return $cards;
	}

	/**
	 * Where the previous and next links on a console lead.
	 *
	 * The cards are index_cards(), already in dashboards
	 * index order with every switched off console absent, so
	 * this is only the ring arithmetic and it holds no second
	 * copy of the order. The ends wrap, because the point is
	 * to keep scrolling between the dashboards: the last
	 * console's next link is the first switched on console,
	 * and the first one's previous link is the last. One
	 * switched on console, or a console that is not in the
	 * list at all, gives no links, because a link to the page
	 * a visitor is already on is pointless. Two switched on
	 * consoles give one link, not two: previous and next
	 * would both be the same other console, and two big
	 * targets to one address would read as a mistake.
	 *
	 * @param string $current Console slug being served.
	 * @param array  $cards   Switched on consoles, index order.
	 * @return array List of direction and card pairs.
	 */
	private static function dashboard_link_targets( $current, $cards ) {
		$count    = count( $cards );
		$position = false;
		foreach ( $cards as $index => $card ) {
			if ( $current === $card['slug'] ) {
				$position = $index;
				break;
			}
		}
		if ( false === $position || $count < 2 ) {
			return array();
		}
		if ( 2 === $count ) {
			return array(
				array(
					'direction' => 'other',
					'card'      => $cards[ 1 - $position ],
				),
			);
		}
		return array(
			array(
				'direction' => 'previous',
				'card'      => $cards[ ( $position - 1 + $count ) % $count ],
			),
			array(
				'direction' => 'next',
				'card'      => $cards[ ( $position + 1 ) % $count ],
			),
		);
	}

	/**
	 * Previous and next dashboard links, at the bottom.
	 *
	 * Simon asked for dashboard themed links at the bottom of
	 * each dashboard so people can scroll between them. They
	 * sit in normal flow below the console footer and inside
	 * the console element, never fixed or absolute, so nothing
	 * can overlap a panel, clock or control, and a console
	 * that changes its colour variables for a mode takes the
	 * links with it. The breadcrumbs stay at the top and are
	 * unchanged. Settings only: index_cards() reads the
	 * console switches and each console's own address method,
	 * so pretty permalinks, plain permalinks and a genuine
	 * WordPress page at one console address are answered by
	 * the rules that console already follows, a switched off
	 * console is skipped, and the links still work where the
	 * index page itself is switched off. No member, event or
	 * count data, no JavaScript and no tracking of any kind:
	 * following a link is an ordinary page load, counted by
	 * the existing visit counter when the destination is
	 * served, under exactly its usual rules. The whole card
	 * is the link, with the direction in words and the full
	 * dashboard name, so a phone target is big and a screen
	 * reader hears where it leads rather than an arrow.
	 *
	 * @param string $current Console slug being served.
	 * @return void
	 */
	private static function dashboard_links( $current ) {
		if ( ! self::dashboard_links_enabled() ) {
			return;
		}
		$targets = self::dashboard_link_targets( $current, self::index_cards() );
		if ( empty( $targets ) ) {
			return;
		}
		$labels = array(
			'previous' => __( 'Previous dashboard', 'cosplay-event-attendees-manager' ),
			'next'     => __( 'Next dashboard', 'cosplay-event-attendees-manager' ),
			'other'    => __( 'The other dashboard', 'cosplay-event-attendees-manager' ),
		);
		$rels   = array(
			'previous' => 'prev',
			'next'     => 'next',
			'other'    => '',
		);
		?>
	<nav class="ceam-dash-nav ceam-dash-nav-<?php echo esc_attr( $current ); ?><?php echo 1 === count( $targets ) ? ' ceam-dash-nav-single' : ''; ?>" aria-label="<?php esc_attr_e( 'Previous and next dashboards', 'cosplay-event-attendees-manager' ); ?>">
		<?php foreach ( $targets as $target ) : ?>
		<a class="ceam-dash-nav-<?php echo esc_attr( $target['direction'] ); ?>" href="<?php echo esc_url( $target['card']['url'] ); ?>"<?php echo '' !== $rels[ $target['direction'] ] ? ' rel="' . esc_attr( $rels[ $target['direction'] ] ) . '"' : ''; ?>>
			<span class="ceam-dash-nav-arrow" aria-hidden="true"><?php echo 'previous' === $target['direction'] ? '&larr;' : '&rarr;'; ?></span>
			<span class="ceam-dash-nav-text"><span class="ceam-dash-nav-kicker"><?php echo esc_html( $labels[ $target['direction'] ] ); ?></span><span class="ceam-dash-nav-name"><?php echo esc_html( $target['card']['title'] ); ?></span></span>
		</a>
		<?php endforeach; ?>
	</nav>
		<?php
	}

	/**
	 * One original preview scene for an index card.
	 *
	 * Inline SVG drawn for CEAM, one finished mini scene a
	 * theme: the Jarvis core, a radar scope, the claw
	 * machine, the containment unit, the clock tower and
	 * dashboard, and the console room. No official logo,
	 * still, character artwork or traced asset, and no
	 * binary screenshot to go stale. The configured
	 * character image addresses are deliberately not used
	 * here: any of them may be empty, they would load six
	 * large Media Library pictures to decorate a menu, and
	 * a character portrait would not show what a console
	 * looks like. Every scene is decorative, hidden from
	 * screen readers beside a real heading and description,
	 * and carries no event, date, count or member fact.
	 *
	 * @param string $slug Console slug.
	 * @return void
	 */
	private static function index_preview( $slug ) {
		if ( 'jarvis' === $slug ) {
			?>
<svg viewBox="0 0 640 360" role="presentation" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="jv-bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0a2742"/><stop offset="1" stop-color="#020912"/></linearGradient><radialGradient id="jv-core"><stop offset="0" stop-color="#ffffff"/><stop offset=".35" stop-color="#8ee9ff"/><stop offset="1" stop-color="#087ea8"/></radialGradient><pattern id="jv-grid" width="32" height="32" patternUnits="userSpaceOnUse"><path d="M32 0H0V32" fill="none" stroke="#1d5b78" stroke-width="1"/></pattern></defs><rect x="0" y="0" width="640" height="360" fill="url(#jv-bg)"/><rect x="0" y="0" width="640" height="360" fill="url(#jv-grid)" opacity=".38"/><text x="320" y="36" text-anchor="middle" font-family="Rajdhani, sans-serif" font-size="23" font-weight="700" letter-spacing="7" fill="#bdefff">R.E.G.G.I.E.</text><rect x="26" y="58" width="132" height="250" fill="#061a2e" rx="14" stroke="#2d7ea3" stroke-width="2"/><rect x="42" y="78" width="100" height="10" fill="#35c6ef" rx="5"/><rect x="42" y="108" width="100" height="8" fill="#174d6b" rx="4"/><circle cx="138" cy="112" r="4" fill="#55e0c2"/><rect x="42" y="142" width="82" height="8" fill="#174d6b" rx="4"/><circle cx="138" cy="146" r="4" fill="#ffb454"/><rect x="42" y="176" width="64" height="8" fill="#174d6b" rx="4"/><circle cx="138" cy="180" r="4" fill="#55e0c2"/><rect x="42" y="210" width="100" height="8" fill="#174d6b" rx="4"/><circle cx="138" cy="214" r="4" fill="#ffb454"/><rect x="42" y="244" width="82" height="8" fill="#174d6b" rx="4"/><circle cx="138" cy="248" r="4" fill="#55e0c2"/><rect x="44" y="286" width="10" height="8" fill="#1598c4" rx="2"/><rect x="62" y="279" width="10" height="15" fill="#1598c4" rx="2"/><rect x="80" y="272" width="10" height="22" fill="#1598c4" rx="2"/><rect x="98" y="265" width="10" height="29" fill="#1598c4" rx="2"/><rect x="116" y="282" width="10" height="12" fill="#1598c4" rx="2"/><rect x="134" y="275" width="10" height="19" fill="#1598c4" rx="2"/><rect x="482" y="58" width="132" height="250" fill="#061a2e" rx="14" stroke="#2d7ea3" stroke-width="2"/><rect x="498" y="78" width="100" height="10" fill="#35c6ef" rx="5"/><rect x="498" y="108" width="100" height="8" fill="#174d6b" rx="4"/><circle cx="594" cy="112" r="4" fill="#55e0c2"/><rect x="498" y="142" width="82" height="8" fill="#174d6b" rx="4"/><circle cx="594" cy="146" r="4" fill="#ffb454"/><rect x="498" y="176" width="64" height="8" fill="#174d6b" rx="4"/><circle cx="594" cy="180" r="4" fill="#55e0c2"/><rect x="498" y="210" width="100" height="8" fill="#174d6b" rx="4"/><circle cx="594" cy="214" r="4" fill="#ffb454"/><rect x="498" y="244" width="82" height="8" fill="#174d6b" rx="4"/><circle cx="594" cy="248" r="4" fill="#55e0c2"/><rect x="500" y="286" width="10" height="8" fill="#1598c4" rx="2"/><rect x="518" y="279" width="10" height="15" fill="#1598c4" rx="2"/><rect x="536" y="272" width="10" height="22" fill="#1598c4" rx="2"/><rect x="554" y="265" width="10" height="29" fill="#1598c4" rx="2"/><rect x="572" y="282" width="10" height="12" fill="#1598c4" rx="2"/><rect x="590" y="275" width="10" height="19" fill="#1598c4" rx="2"/><path d="M320 178 L414 104 A122 122 0 0 1 438 158 Z" fill="#35c6ef" opacity=".16"/><circle cx="320" cy="178" r="122" fill="none" stroke="#45d2f2" stroke-width="2" stroke-dasharray="4 9"/><circle cx="320" cy="178" r="104" fill="none" stroke="#45d2f2" stroke-width="5" stroke-dasharray="18 8"/><circle cx="320" cy="178" r="82" fill="none" stroke="#45d2f2" stroke-width="2" stroke-dasharray="3 6"/><circle cx="320" cy="178" r="62" fill="none" stroke="#45d2f2" stroke-width="4" stroke-dasharray="26 10"/><circle cx="320" cy="178" r="46" fill="none" stroke="#45d2f2" stroke-width="2"/><line x1="440" y1="178" x2="452" y2="178" stroke="#7ee7ff" stroke-width="2"/><line x1="444" y1="200" x2="450" y2="201" stroke="#7ee7ff" stroke-width="2"/><line x1="438" y1="221" x2="444" y2="223" stroke="#7ee7ff" stroke-width="2"/><line x1="424" y1="238" x2="434" y2="244" stroke="#7ee7ff" stroke-width="2"/><line x1="417" y1="259" x2="421" y2="263" stroke="#7ee7ff" stroke-width="2"/><line x1="401" y1="275" x2="405" y2="279" stroke="#7ee7ff" stroke-width="2"/><line x1="380" y1="282" x2="386" y2="292" stroke="#7ee7ff" stroke-width="2"/><line x1="363" y1="296" x2="365" y2="302" stroke="#7ee7ff" stroke-width="2"/><line x1="342" y1="302" x2="343" y2="308" stroke="#7ee7ff" stroke-width="2"/><line x1="320" y1="298" x2="320" y2="310" stroke="#7ee7ff" stroke-width="2"/><line x1="298" y1="302" x2="297" y2="308" stroke="#7ee7ff" stroke-width="2"/><line x1="277" y1="296" x2="275" y2="302" stroke="#7ee7ff" stroke-width="2"/><line x1="260" y1="282" x2="254" y2="292" stroke="#7ee7ff" stroke-width="2"/><line x1="239" y1="275" x2="235" y2="279" stroke="#7ee7ff" stroke-width="2"/><line x1="223" y1="259" x2="219" y2="263" stroke="#7ee7ff" stroke-width="2"/><line x1="216" y1="238" x2="206" y2="244" stroke="#7ee7ff" stroke-width="2"/><line x1="202" y1="221" x2="196" y2="223" stroke="#7ee7ff" stroke-width="2"/><line x1="196" y1="200" x2="190" y2="201" stroke="#7ee7ff" stroke-width="2"/><line x1="200" y1="178" x2="188" y2="178" stroke="#7ee7ff" stroke-width="2"/><line x1="196" y1="156" x2="190" y2="155" stroke="#7ee7ff" stroke-width="2"/><line x1="202" y1="135" x2="196" y2="133" stroke="#7ee7ff" stroke-width="2"/><line x1="216" y1="118" x2="206" y2="112" stroke="#7ee7ff" stroke-width="2"/><line x1="223" y1="97" x2="219" y2="93" stroke="#7ee7ff" stroke-width="2"/><line x1="239" y1="81" x2="235" y2="77" stroke="#7ee7ff" stroke-width="2"/><line x1="260" y1="74" x2="254" y2="64" stroke="#7ee7ff" stroke-width="2"/><line x1="277" y1="60" x2="275" y2="54" stroke="#7ee7ff" stroke-width="2"/><line x1="298" y1="54" x2="297" y2="48" stroke="#7ee7ff" stroke-width="2"/><line x1="320" y1="58" x2="320" y2="46" stroke="#7ee7ff" stroke-width="2"/><line x1="342" y1="54" x2="343" y2="48" stroke="#7ee7ff" stroke-width="2"/><line x1="363" y1="60" x2="365" y2="54" stroke="#7ee7ff" stroke-width="2"/><line x1="380" y1="74" x2="386" y2="64" stroke="#7ee7ff" stroke-width="2"/><line x1="401" y1="81" x2="405" y2="77" stroke="#7ee7ff" stroke-width="2"/><line x1="417" y1="97" x2="421" y2="93" stroke="#7ee7ff" stroke-width="2"/><line x1="424" y1="118" x2="434" y2="112" stroke="#7ee7ff" stroke-width="2"/><line x1="438" y1="135" x2="444" y2="133" stroke="#7ee7ff" stroke-width="2"/><line x1="444" y1="156" x2="450" y2="155" stroke="#7ee7ff" stroke-width="2"/><circle cx="320" cy="178" r="36" fill="url(#jv-core)"/><circle cx="320" cy="178" r="15" fill="#eafcff"/><circle cx="226" cy="96" r="6" fill="#071c30" stroke="#6ee7ff" stroke-width="3"/><circle cx="226" cy="96" r="2" fill="#fff"/><circle cx="420" cy="252" r="6" fill="#071c30" stroke="#6ee7ff" stroke-width="3"/><circle cx="420" cy="252" r="2" fill="#fff"/><circle cx="398" cy="82" r="6" fill="#071c30" stroke="#6ee7ff" stroke-width="3"/><circle cx="398" cy="82" r="2" fill="#fff"/><circle cx="238" cy="268" r="6" fill="#071c30" stroke="#6ee7ff" stroke-width="3"/><circle cx="238" cy="268" r="2" fill="#fff"/><polyline points="190,332 220,332 236,314 252,346 268,326 292,326 308,304 326,350 342,320 366,320 382,332 450,332" fill="none" stroke="#55e0c2" stroke-width="3" stroke-linejoin="round"/></svg>
			<?php
		} 		elseif ( 'star-wars' === $slug ) {
			?>
<svg viewBox="0 0 640 360" role="presentation" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="sw-bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0a0f1e"/><stop offset="1" stop-color="#020308"/></linearGradient><radialGradient id="sw-moon"><stop offset="0" stop-color="#f2f4f8"/><stop offset="1" stop-color="#7d8798"/></radialGradient></defs><rect x="0" y="0" width="640" height="360" fill="url(#sw-bg)"/><circle cx="55" cy="190" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="179" cy="84" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="377" cy="26" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="111" cy="112" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="13" cy="118" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="187" cy="28" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="553" cy="58" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="561" cy="240" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="567" cy="102" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="223" cy="220" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="551" cy="18" r="1.7" fill="#dbeafe" opacity="0.35"/><circle cx="525" cy="48" r="2.4" fill="#dbeafe" opacity="0.48"/><circle cx="451" cy="182" r="1.0" fill="#dbeafe" opacity="0.61"/><circle cx="131" cy="180" r="1.7" fill="#dbeafe" opacity="0.74"/><circle cx="509" cy="122" r="2.4" fill="#dbeafe" opacity="0.87"/><circle cx="57" cy="168" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="95" cy="102" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="95" cy="60" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="535" cy="162" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="119" cy="24" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="535" cy="158" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="571" cy="204" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="15" cy="202" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="209" cy="216" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="235" cy="214" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="289" cy="164" r="1.7" fill="#dbeafe" opacity="0.35"/><circle cx="631" cy="186" r="2.4" fill="#dbeafe" opacity="0.48"/><circle cx="467" cy="224" r="1.0" fill="#dbeafe" opacity="0.61"/><circle cx="275" cy="206" r="1.7" fill="#dbeafe" opacity="0.74"/><circle cx="563" cy="108" r="2.4" fill="#dbeafe" opacity="0.87"/><circle cx="361" cy="218" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="551" cy="16" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="501" cy="198" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="101" cy="212" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="107" cy="266" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="313" cy="16" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="527" cy="222" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="563" cy="52" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="65" cy="130" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="405" cy="208" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="263" cy="118" r="1.7" fill="#dbeafe" opacity="0.35"/><circle cx="443" cy="204" r="2.4" fill="#dbeafe" opacity="0.48"/><circle cx="149" cy="34" r="1.0" fill="#dbeafe" opacity="0.61"/><circle cx="285" cy="200" r="1.7" fill="#dbeafe" opacity="0.74"/><circle cx="9" cy="134" r="2.4" fill="#dbeafe" opacity="0.87"/><circle cx="93" cy="180" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="601" cy="50" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="51" cy="208" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="311" cy="174" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="367" cy="196" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="503" cy="250" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="423" cy="16" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="517" cy="86" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="299" cy="20" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="127" cy="50" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="145" cy="80" r="1.7" fill="#dbeafe" opacity="0.35"/><circle cx="373" cy="278" r="2.4" fill="#dbeafe" opacity="0.48"/><circle cx="7" cy="252" r="1.0" fill="#dbeafe" opacity="0.61"/><circle cx="409" cy="210" r="1.7" fill="#dbeafe" opacity="0.74"/><circle cx="473" cy="104" r="2.4" fill="#dbeafe" opacity="0.87"/><circle cx="171" cy="270" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="475" cy="196" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="483" cy="218" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="517" cy="32" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="561" cy="14" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="125" cy="204" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="155" cy="202" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="319" cy="96" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="137" cy="198" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="247" cy="100" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="43" cy="266" r="1.7" fill="#dbeafe" opacity="0.35"/><circle cx="327" cy="96" r="2.4" fill="#dbeafe" opacity="0.48"/><circle cx="395" cy="174" r="1.0" fill="#dbeafe" opacity="0.61"/><circle cx="141" cy="220" r="1.7" fill="#dbeafe" opacity="0.74"/><circle cx="495" cy="10" r="2.4" fill="#dbeafe" opacity="0.87"/><circle cx="277" cy="128" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="511" cy="238" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="5" cy="36" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="63" cy="146" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="269" cy="88" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="249" cy="94" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="71" cy="228" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="433" cy="50" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="513" cy="112" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="505" cy="22" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="566" cy="58" r="34" fill="url(#sw-moon)"/><circle cx="552" cy="48" r="7" fill="#9aa3b2"/><circle cx="580" cy="72" r="5" fill="#8b95a5"/><polygon points="0,360 190,252 450,252 640,360" fill="#111827"/><line x1="208" y1="252" x2="-100" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="236" y1="252" x2="5" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="264" y1="252" x2="110" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="292" y1="252" x2="215" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="320" y1="252" x2="320" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="348" y1="252" x2="425" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="376" y1="252" x2="530" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="404" y1="252" x2="635" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="432" y1="252" x2="740" y2="360" stroke="#7c3f12" stroke-width="2"/><line x1="230" y1="268" x2="410" y2="268" stroke="#a85a18" stroke-width="2"/><line x1="195" y1="290" x2="445" y2="290" stroke="#a85a18" stroke-width="2"/><line x1="145" y1="320" x2="495" y2="320" stroke="#a85a18" stroke-width="2"/><path d="M320 168 L426 96 A126 126 0 0 1 444 150 Z" fill="#ff8a1e" opacity=".18"/><circle cx="320" cy="168" r="126" fill="none" stroke="#ff9a2e" stroke-width="2" opacity=".9"/><circle cx="320" cy="168" r="92" fill="none" stroke="#ff9a2e" stroke-width="2" opacity=".9"/><circle cx="320" cy="168" r="58" fill="none" stroke="#ff9a2e" stroke-width="2" opacity=".9"/><circle cx="320" cy="168" r="24" fill="none" stroke="#ff9a2e" stroke-width="2" opacity=".9"/><line x1="194" y1="168" x2="446" y2="168" stroke="#b86416" stroke-width="1"/><line x1="320" y1="42" x2="320" y2="294" stroke="#b86416" stroke-width="1"/><circle cx="320" cy="168" r="6" fill="#ffd29a"/><g fill="#cbd5e1" stroke="#475569" stroke-width="3"><polygon points="92,74 122,58 122,158 92,142"/><polygon points="176,74 146,58 146,158 176,142"/><rect x="118" y="103" width="32" height="10" fill="#64748b"/><circle cx="134" cy="108" r="19"/></g><circle cx="134" cy="108" r="9" fill="#172033"/><path d="M102 82 L112 76 V140 L102 134 Z M166 82 L156 76 V140 L166 134 Z" fill="#7f8b9d"/><g stroke="#d7dde8" stroke-width="7" stroke-linecap="round"><path d="M500 142 L442 104 M500 142 L442 184 M500 142 L560 108 M500 142 L560 180"/></g><polygon points="474,142 516,128 548,142 516,158" fill="#e2e8f0" stroke="#64748b" stroke-width="3"/><circle cx="512" cy="142" r="9" fill="#273449"/><circle cx="442" cy="104" r="5" fill="#ff5a2e"/><circle cx="442" cy="184" r="5" fill="#ff5a2e"/><circle cx="560" cy="108" r="5" fill="#ff5a2e"/><circle cx="560" cy="180" r="5" fill="#ff5a2e"/><circle cx="238" cy="96" r="5" fill="#ffcf87"/><circle cx="238" cy="96" r="12" fill="none" stroke="#ff8a1e" stroke-width="2"/><circle cx="392" cy="220" r="5" fill="#ffcf87"/><circle cx="392" cy="220" r="12" fill="none" stroke="#ff8a1e" stroke-width="2"/><circle cx="268" cy="238" r="5" fill="#ffcf87"/><circle cx="268" cy="238" r="12" fill="none" stroke="#ff8a1e" stroke-width="2"/><rect x="36" y="306" width="568" height="34" fill="#0b1120" rx="8" stroke="#7c3f12" stroke-width="2"/><circle cx="70" cy="323" r="6" fill="#e63b2e"/><circle cx="104" cy="323" r="6" fill="#ff8a1e"/><circle cx="138" cy="323" r="6" fill="#ff8a1e"/><circle cx="172" cy="323" r="6" fill="#e63b2e"/><circle cx="206" cy="323" r="6" fill="#ff8a1e"/><circle cx="240" cy="323" r="6" fill="#ff8a1e"/><circle cx="274" cy="323" r="6" fill="#e63b2e"/><circle cx="308" cy="323" r="6" fill="#ff8a1e"/><circle cx="342" cy="323" r="6" fill="#ff8a1e"/><circle cx="376" cy="323" r="6" fill="#e63b2e"/><circle cx="410" cy="323" r="6" fill="#ff8a1e"/><circle cx="444" cy="323" r="6" fill="#ff8a1e"/><circle cx="478" cy="323" r="6" fill="#e63b2e"/><circle cx="512" cy="323" r="6" fill="#ff8a1e"/><circle cx="546" cy="323" r="6" fill="#ff8a1e"/></svg>
			<?php
		} 		elseif ( 'toy-story' === $slug ) {
			?>
<svg viewBox="0 0 640 360" role="presentation" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="ty-sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#65b9ec"/><stop offset="1" stop-color="#c9ecff"/></linearGradient><linearGradient id="ty-red" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#a91f2d"/><stop offset=".5" stop-color="#e63b45"/><stop offset="1" stop-color="#951a28"/></linearGradient></defs><rect x="0" y="0" width="640" height="360" fill="url(#ty-sky)"/><g fill="#ffffff" opacity=".95"><ellipse cx="90" cy="62" rx="58" ry="22"/><ellipse cx="62" cy="68" rx="36" ry="17"/><ellipse cx="120" cy="67" rx="40" ry="18"/></g><g fill="#ffffff" opacity=".95"><ellipse cx="540" cy="52" rx="63.800000000000004" ry="24.200000000000003"/><ellipse cx="509.2" cy="58" rx="39.6" ry="18.700000000000003"/><ellipse cx="573.0" cy="57" rx="44.0" ry="19.8"/></g><g fill="#ffffff" opacity=".95"><ellipse cx="120" cy="150" rx="43.5" ry="16.5"/><ellipse cx="99.0" cy="156" rx="27.0" ry="12.75"/><ellipse cx="142.5" cy="155" rx="30.0" ry="13.5"/></g><g fill="#ffffff" opacity=".95"><ellipse cx="555" cy="150" rx="40.599999999999994" ry="15.399999999999999"/><ellipse cx="535.4" cy="156" rx="25.2" ry="11.899999999999999"/><ellipse cx="576.0" cy="155" rx="28.0" ry="12.6"/></g><rect x="0" y="302" width="640" height="58" fill="#b97943"/><line x1="0" y1="314" x2="640" y2="314" stroke="#8d572e" stroke-width="2"/><line x1="0" y1="326" x2="640" y2="326" stroke="#8d572e" stroke-width="2"/><line x1="0" y1="338" x2="640" y2="338" stroke="#8d572e" stroke-width="2"/><line x1="0" y1="350" x2="640" y2="350" stroke="#8d572e" stroke-width="2"/><g font-family="Barlow, sans-serif" font-size="34" font-weight="700" text-anchor="middle"><rect x="42" y="238" width="64" height="64" rx="8" fill="#ffd23f" stroke="#fff" stroke-width="5"/><text x="74" y="283" fill="#b91c1c">C</text><rect x="100" y="258" width="58" height="58" rx="8" fill="#2f9e8f" stroke="#fff" stroke-width="5"/><text x="129" y="300" fill="#fff">A</text></g><circle cx="548" cy="272" r="48" fill="#f8fafc"/><path d="M500 272 A48 48 0 0 1 596 272 Z" fill="#e63b45"/><path d="M512 306 A48 48 0 0 0 584 306 L560 272 L536 272 Z" fill="#ffd23f"/><circle cx="548" cy="272" r="12" fill="#2563eb"/><rect x="188" y="28" width="264" height="316" fill="url(#ty-red)" rx="28" stroke="#70131e" stroke-width="4"/><rect x="206" y="42" width="228" height="38" fill="#7c1622" rx="18"/><circle cx="228" cy="61" r="8" fill="#ffe08a" stroke="#d97706" stroke-width="2"/><circle cx="254" cy="61" r="8" fill="#ffe08a" stroke="#d97706" stroke-width="2"/><circle cx="280" cy="61" r="8" fill="#ffe08a" stroke="#d97706" stroke-width="2"/><circle cx="306" cy="61" r="8" fill="#ffe08a" stroke="#d97706" stroke-width="2"/><circle cx="332" cy="61" r="8" fill="#ffe08a" stroke="#d97706" stroke-width="2"/><circle cx="358" cy="61" r="8" fill="#ffe08a" stroke="#d97706" stroke-width="2"/><circle cx="384" cy="61" r="8" fill="#ffe08a" stroke="#d97706" stroke-width="2"/><circle cx="410" cy="61" r="8" fill="#ffe08a" stroke="#d97706" stroke-width="2"/><rect x="210" y="92" width="220" height="176" fill="#dff6ff" rx="16" stroke="#f8fafc" stroke-width="6"/><circle cx="238" cy="244" r="19" fill="#ef4444"/><path d="M219 244 A19 19 0 0 1 257 244 Z" fill="#ffffff" opacity=".82"/><circle cx="231" cy="236" r="4" fill="#fff" opacity=".9"/><circle cx="272" cy="244" r="19" fill="#f59e0b"/><path d="M253 244 A19 19 0 0 1 291 244 Z" fill="#ffffff" opacity=".82"/><circle cx="265" cy="236" r="4" fill="#fff" opacity=".9"/><circle cx="306" cy="244" r="19" fill="#22c55e"/><path d="M287 244 A19 19 0 0 1 325 244 Z" fill="#ffffff" opacity=".82"/><circle cx="299" cy="236" r="4" fill="#fff" opacity=".9"/><circle cx="340" cy="244" r="19" fill="#3b82f6"/><path d="M321 244 A19 19 0 0 1 359 244 Z" fill="#ffffff" opacity=".82"/><circle cx="333" cy="236" r="4" fill="#fff" opacity=".9"/><circle cx="374" cy="244" r="19" fill="#a855f7"/><path d="M355 244 A19 19 0 0 1 393 244 Z" fill="#ffffff" opacity=".82"/><circle cx="367" cy="236" r="4" fill="#fff" opacity=".9"/><circle cx="408" cy="244" r="19" fill="#ec4899"/><path d="M389 244 A19 19 0 0 1 427 244 Z" fill="#ffffff" opacity=".82"/><circle cx="401" cy="236" r="4" fill="#fff" opacity=".9"/><circle cx="246" cy="217" r="19" fill="#14b8a6"/><path d="M227 217 A19 19 0 0 1 265 217 Z" fill="#ffffff" opacity=".82"/><circle cx="239" cy="209" r="4" fill="#fff" opacity=".9"/><circle cx="280" cy="217" r="19" fill="#ef4444"/><path d="M261 217 A19 19 0 0 1 299 217 Z" fill="#ffffff" opacity=".82"/><circle cx="273" cy="209" r="4" fill="#fff" opacity=".9"/><circle cx="314" cy="217" r="19" fill="#f59e0b"/><path d="M295 217 A19 19 0 0 1 333 217 Z" fill="#ffffff" opacity=".82"/><circle cx="307" cy="209" r="4" fill="#fff" opacity=".9"/><circle cx="348" cy="217" r="19" fill="#22c55e"/><path d="M329 217 A19 19 0 0 1 367 217 Z" fill="#ffffff" opacity=".82"/><circle cx="341" cy="209" r="4" fill="#fff" opacity=".9"/><circle cx="382" cy="217" r="19" fill="#3b82f6"/><path d="M363 217 A19 19 0 0 1 401 217 Z" fill="#ffffff" opacity=".82"/><circle cx="375" cy="209" r="4" fill="#fff" opacity=".9"/><circle cx="416" cy="217" r="19" fill="#a855f7"/><path d="M397 217 A19 19 0 0 1 435 217 Z" fill="#ffffff" opacity=".82"/><circle cx="409" cy="209" r="4" fill="#fff" opacity=".9"/><circle cx="238" cy="190" r="19" fill="#ec4899"/><path d="M219 190 A19 19 0 0 1 257 190 Z" fill="#ffffff" opacity=".82"/><circle cx="231" cy="182" r="4" fill="#fff" opacity=".9"/><circle cx="272" cy="190" r="19" fill="#14b8a6"/><path d="M253 190 A19 19 0 0 1 291 190 Z" fill="#ffffff" opacity=".82"/><circle cx="265" cy="182" r="4" fill="#fff" opacity=".9"/><circle cx="306" cy="190" r="19" fill="#ef4444"/><path d="M287 190 A19 19 0 0 1 325 190 Z" fill="#ffffff" opacity=".82"/><circle cx="299" cy="182" r="4" fill="#fff" opacity=".9"/><circle cx="340" cy="190" r="19" fill="#f59e0b"/><path d="M321 190 A19 19 0 0 1 359 190 Z" fill="#ffffff" opacity=".82"/><circle cx="333" cy="182" r="4" fill="#fff" opacity=".9"/><circle cx="374" cy="190" r="19" fill="#22c55e"/><path d="M355 190 A19 19 0 0 1 393 190 Z" fill="#ffffff" opacity=".82"/><circle cx="367" cy="182" r="4" fill="#fff" opacity=".9"/><circle cx="408" cy="190" r="19" fill="#3b82f6"/><path d="M389 190 A19 19 0 0 1 427 190 Z" fill="#ffffff" opacity=".82"/><circle cx="401" cy="182" r="4" fill="#fff" opacity=".9"/><line x1="222" y1="108" x2="418" y2="108" stroke="#64748b" stroke-width="6"/><rect x="302" y="96" width="36" height="22" fill="#475569" rx="6"/><line x1="320" y1="118" x2="320" y2="158" stroke="#334155" stroke-width="4"/><g fill="none" stroke="#475569" stroke-width="7" stroke-linecap="round"><path d="M320 156 C286 166 282 196 298 212"/><path d="M320 156 C354 166 358 196 342 212"/><path d="M320 156 V196"/></g><circle cx="320" cy="198" r="24" fill="#a855f7"/><path d="M296 198 A24 24 0 0 1 344 198 Z" fill="#fff" opacity=".9"/><circle cx="311" cy="187" r="5" fill="#fff"/><polygon points="232,92 282,92 226,268 210,268 210,150" fill="#ffffff" opacity=".18"/><rect x="210" y="282" width="220" height="44" fill="#7c1622" rx="10"/><line x1="268" y1="318" x2="268" y2="292" stroke="#cbd5e1" stroke-width="6"/><circle cx="268" cy="288" r="13" fill="#ffd23f"/><circle cx="356" cy="304" r="17" fill="#22c55e" stroke="#dcfce7" stroke-width="4"/><rect x="388" y="292" width="28" height="24" fill="#111827" rx="4"/></svg>
			<?php
		} 		elseif ( 'ghostbusters' === $slug ) {
			?>
<svg viewBox="0 0 640 360" role="presentation" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs><pattern id="gh-brick" width="64" height="32" patternUnits="userSpaceOnUse"><rect width="64" height="32" fill="#4a2b28"/><path d="M0 0H64M0 16H64M0 32H64M32 0V16M0 16V32M64 16V32" stroke="#2d1a18" stroke-width="3"/></pattern><pattern id="gh-hazard" width="28" height="28" patternUnits="userSpaceOnUse" patternTransform="rotate(35)"><rect width="14" height="28" fill="#f2c230"/><rect x="14" width="14" height="28" fill="#171717"/></pattern><radialGradient id="gh-glow"><stop offset="0" stop-color="#d9ffe2"/><stop offset=".45" stop-color="#35d873"/><stop offset="1" stop-color="#075c35"/></radialGradient><linearGradient id="gh-steel" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#29333b"/><stop offset=".5" stop-color="#5b6a72"/><stop offset="1" stop-color="#242d34"/></linearGradient></defs><rect x="0" y="0" width="640" height="360" fill="url(#gh-brick)"/><rect x="0" y="318" width="640" height="42" fill="#1c1f22"/><rect x="70" y="20" width="24" height="300" fill="#33414a" rx="10"/><rect x="65" y="60" width="34" height="12" fill="#697780" rx="4"/><rect x="65" y="130" width="34" height="12" fill="#697780" rx="4"/><rect x="65" y="200" width="34" height="12" fill="#697780" rx="4"/><rect x="65" y="270" width="34" height="12" fill="#697780" rx="4"/><rect x="540" y="20" width="24" height="300" fill="#33414a" rx="10"/><rect x="535" y="60" width="34" height="12" fill="#697780" rx="4"/><rect x="535" y="130" width="34" height="12" fill="#697780" rx="4"/><rect x="535" y="200" width="34" height="12" fill="#697780" rx="4"/><rect x="535" y="270" width="34" height="12" fill="#697780" rx="4"/><path d="M82 54 C170 20 220 42 260 58 M552 54 C470 20 420 42 382 58" fill="none" stroke="#46545e" stroke-width="18"/><rect x="184" y="38" width="272" height="306" fill="url(#gh-steel)" rx="22" stroke="#12181d" stroke-width="5"/><rect x="202" y="54" width="236" height="30" fill="#182126" rx="8"/><text x="320" y="76" text-anchor="middle" font-family="Rajdhani, sans-serif" font-size="19" font-weight="700" letter-spacing="4" fill="#b7f7c8">CONTAINMENT</text><rect x="184" y="92" width="272" height="18" fill="url(#gh-hazard)"/><circle cx="320" cy="188" r="82" fill="#151d23"/><circle cx="320" cy="188" r="70" fill="url(#gh-glow)"/><path d="M268 188 C286 142 350 140 366 178 C378 210 340 240 310 228 C286 218 286 188 306 180 C324 173 340 188 332 204" fill="none" stroke="#d9ffe2" stroke-width="8" stroke-linecap="round" opacity=".75"/><circle cx="282" cy="226" r="4" fill="#d9ffe2" opacity=".75"/><circle cx="299" cy="203" r="6" fill="#d9ffe2" opacity=".75"/><circle cx="316" cy="180" r="8" fill="#d9ffe2" opacity=".75"/><circle cx="333" cy="157" r="4" fill="#d9ffe2" opacity=".75"/><circle cx="350" cy="206" r="6" fill="#d9ffe2" opacity=".75"/><circle cx="367" cy="183" r="8" fill="#d9ffe2" opacity=".75"/><circle cx="400" cy="188" r="5" fill="#aeb9c0"/><circle cx="389" cy="228" r="5" fill="#aeb9c0"/><circle cx="360" cy="257" r="5" fill="#aeb9c0"/><circle cx="320" cy="268" r="5" fill="#aeb9c0"/><circle cx="280" cy="257" r="5" fill="#aeb9c0"/><circle cx="251" cy="228" r="5" fill="#aeb9c0"/><circle cx="240" cy="188" r="5" fill="#aeb9c0"/><circle cx="251" cy="148" r="5" fill="#aeb9c0"/><circle cx="280" cy="119" r="5" fill="#aeb9c0"/><circle cx="320" cy="108" r="5" fill="#aeb9c0"/><circle cx="360" cy="119" r="5" fill="#aeb9c0"/><circle cx="389" cy="148" r="5" fill="#aeb9c0"/><circle cx="222" cy="142" r="27" fill="#e8e2cf" stroke="#151d23" stroke-width="6"/><line x1="205" y1="142" x2="200" y2="142" stroke="#334155" stroke-width="2"/><line x1="207" y1="133" x2="203" y2="131" stroke="#334155" stroke-width="2"/><line x1="213" y1="127" x2="211" y2="123" stroke="#334155" stroke-width="2"/><line x1="222" y1="125" x2="222" y2="120" stroke="#334155" stroke-width="2"/><line x1="231" y1="127" x2="233" y2="123" stroke="#334155" stroke-width="2"/><line x1="237" y1="133" x2="241" y2="131" stroke="#334155" stroke-width="2"/><line x1="239" y1="142" x2="244" y2="142" stroke="#334155" stroke-width="2"/><line x1="222" y1="142" x2="236" y2="126" stroke="#c62f2f" stroke-width="4"/><circle cx="222" cy="142" r="5" fill="#222"/><circle cx="418" cy="142" r="27" fill="#e8e2cf" stroke="#151d23" stroke-width="6"/><line x1="401" y1="142" x2="396" y2="142" stroke="#334155" stroke-width="2"/><line x1="403" y1="133" x2="399" y2="131" stroke="#334155" stroke-width="2"/><line x1="409" y1="127" x2="407" y2="123" stroke="#334155" stroke-width="2"/><line x1="418" y1="125" x2="418" y2="120" stroke="#334155" stroke-width="2"/><line x1="427" y1="127" x2="429" y2="123" stroke="#334155" stroke-width="2"/><line x1="433" y1="133" x2="437" y2="131" stroke="#334155" stroke-width="2"/><line x1="435" y1="142" x2="440" y2="142" stroke="#334155" stroke-width="2"/><line x1="418" y1="142" x2="432" y2="126" stroke="#c62f2f" stroke-width="4"/><circle cx="418" cy="142" r="5" fill="#222"/><g stroke="#c62f2f" stroke-width="7" fill="none"><circle cx="222" cy="228" r="25"/><path d="M197 228H247M222 203V253M204 210L240 246M240 210L204 246"/></g><circle cx="222" cy="228" r="8" fill="#7f1d1d"/><rect x="252" y="282" width="40" height="52" fill="#202a31" rx="9" stroke="#93a3ad" stroke-width="3"/><rect x="260" y="294" width="24" height="24" fill="#1f9d5c" rx="5"/><circle cx="272" cy="288" r="4" fill="#7dffad"/><rect x="300" y="282" width="40" height="52" fill="#202a31" rx="9" stroke="#93a3ad" stroke-width="3"/><rect x="308" y="294" width="24" height="24" fill="#1f9d5c" rx="5"/><circle cx="320" cy="288" r="4" fill="#7dffad"/><rect x="348" y="282" width="40" height="52" fill="#202a31" rx="9" stroke="#93a3ad" stroke-width="3"/><rect x="356" y="294" width="24" height="24" fill="#1f9d5c" rx="5"/><circle cx="368" cy="288" r="4" fill="#7dffad"/><circle cx="410" cy="228" r="6" fill="#35d873"/><circle cx="426" cy="228" r="6" fill="#f2c230"/><circle cx="442" cy="228" r="6" fill="#35d873"/><path d="M500 92 C500 52 532 34 556 52 C584 72 580 112 584 142 L566 128 L552 146 L536 128 L520 146 L506 128 C492 142 500 118 500 92 Z" fill="#8ff5b1" opacity=".82"/><circle cx="534" cy="84" r="6" fill="#07351f"/><circle cx="560" cy="84" r="6" fill="#07351f"/><ellipse cx="547" cy="106" rx="9" ry="13" fill="#07351f"/><circle cx="522" cy="64" r="10" fill="#d9ffe2" opacity=".7"/></svg>
			<?php
		} 		elseif ( 'back-to-the-future' === $slug ) {
			?>
<svg viewBox="0 0 640 360" role="presentation" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="bf-night" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#101b3d"/><stop offset="1" stop-color="#35456e"/></linearGradient><linearGradient id="bf-steel" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#8b98a5"/><stop offset=".35" stop-color="#46525e"/><stop offset="1" stop-color="#151c24"/></linearGradient></defs><rect x="0" y="0" width="640" height="360" fill="url(#bf-night)"/><circle cx="547" cy="146" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="347" cy="24" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="579" cy="70" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="33" cy="148" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="303" cy="110" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="51" cy="20" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="173" cy="126" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="583" cy="60" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="93" cy="14" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="341" cy="104" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="269" cy="110" r="1.7" fill="#dbeafe" opacity="0.35"/><circle cx="347" cy="132" r="2.4" fill="#dbeafe" opacity="0.48"/><circle cx="455" cy="106" r="1.0" fill="#dbeafe" opacity="0.61"/><circle cx="147" cy="12" r="1.7" fill="#dbeafe" opacity="0.74"/><circle cx="447" cy="130" r="2.4" fill="#dbeafe" opacity="0.87"/><circle cx="533" cy="112" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="393" cy="106" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="273" cy="120" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="377" cy="162" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="323" cy="116" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="561" cy="34" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="127" cy="180" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="271" cy="66" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="601" cy="28" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="195" cy="130" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="41" cy="132" r="1.7" fill="#dbeafe" opacity="0.35"/><circle cx="487" cy="18" r="2.4" fill="#dbeafe" opacity="0.48"/><circle cx="455" cy="16" r="1.0" fill="#dbeafe" opacity="0.61"/><circle cx="157" cy="130" r="1.7" fill="#dbeafe" opacity="0.74"/><circle cx="617" cy="20" r="2.4" fill="#dbeafe" opacity="0.87"/><circle cx="177" cy="158" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="125" cy="136" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="593" cy="158" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="605" cy="20" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="9" cy="142" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="485" cy="120" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="155" cy="74" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="371" cy="72" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="409" cy="18" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="299" cy="180" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="55" cy="22" r="1.7" fill="#dbeafe" opacity="0.35"/><circle cx="127" cy="132" r="2.4" fill="#dbeafe" opacity="0.48"/><circle cx="225" cy="30" r="1.0" fill="#dbeafe" opacity="0.61"/><circle cx="583" cy="124" r="1.7" fill="#dbeafe" opacity="0.74"/><circle cx="617" cy="30" r="2.4" fill="#dbeafe" opacity="0.87"/><circle cx="473" cy="28" r="1.0" fill="#dbeafe" opacity="0.35"/><circle cx="597" cy="46" r="1.7" fill="#dbeafe" opacity="0.48"/><circle cx="441" cy="176" r="2.4" fill="#dbeafe" opacity="0.61"/><circle cx="633" cy="142" r="1.0" fill="#dbeafe" opacity="0.74"/><circle cx="329" cy="40" r="1.7" fill="#dbeafe" opacity="0.87"/><circle cx="65" cy="126" r="2.4" fill="#dbeafe" opacity="0.35"/><circle cx="263" cy="64" r="1.0" fill="#dbeafe" opacity="0.48"/><circle cx="429" cy="10" r="1.7" fill="#dbeafe" opacity="0.61"/><circle cx="103" cy="28" r="2.4" fill="#dbeafe" opacity="0.74"/><circle cx="179" cy="126" r="1.0" fill="#dbeafe" opacity="0.87"/><circle cx="574" cy="48" r="27" fill="#e5e7eb"/><circle cx="562" cy="42" r="24" fill="#101b3d"/><rect x="18" y="100" width="105" height="112" fill="#26324f"/><polygon points="13,100 70,72 128,100" fill="#17213a"/><rect x="32" y="114" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="60" y="114" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="88" y="114" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="32" y="142" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="60" y="142" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="88" y="142" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="122" y="124" width="82" height="88" fill="#303c5c"/><polygon points="117,124 163,96 209,124" fill="#17213a"/><rect x="136" y="138" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="164" y="138" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="192" y="138" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="136" y="166" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="164" y="166" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="192" y="166" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="438" y="120" width="84" height="92" fill="#2a3552"/><polygon points="433,120 480,92 527,120" fill="#17213a"/><rect x="452" y="134" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="480" y="134" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="508" y="134" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="452" y="162" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="480" y="162" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="508" y="162" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="522" y="94" width="100" height="118" fill="#232e4a"/><polygon points="517,94 572,66 627,94" fill="#17213a"/><rect x="536" y="108" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="564" y="108" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="592" y="108" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="536" y="136" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="564" y="136" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="592" y="136" width="15" height="19" fill="#ffd98a" opacity=".9"/><rect x="272" y="74" width="96" height="148" fill="#6d7180" stroke="#3e4352" stroke-width="4"/><polygon points="258,78 320,18 382,78" fill="#30384f"/><polygon points="306,34 320,4 334,34" fill="#20283e"/><line x1="276" y1="96" x2="364" y2="96" stroke="#565c6c" stroke-width="2"/><line x1="276" y1="118" x2="364" y2="118" stroke="#565c6c" stroke-width="2"/><line x1="276" y1="140" x2="364" y2="140" stroke="#565c6c" stroke-width="2"/><line x1="276" y1="162" x2="364" y2="162" stroke="#565c6c" stroke-width="2"/><line x1="276" y1="184" x2="364" y2="184" stroke="#565c6c" stroke-width="2"/><line x1="276" y1="206" x2="364" y2="206" stroke="#565c6c" stroke-width="2"/><circle cx="320" cy="104" r="38" fill="#f3e8c8" stroke="#333a4d" stroke-width="7"/><line x1="347" y1="104" x2="352" y2="104" stroke="#333a4d" stroke-width="3"/><line x1="343" y1="118" x2="348" y2="120" stroke="#333a4d" stroke-width="3"/><line x1="334" y1="127" x2="336" y2="132" stroke="#333a4d" stroke-width="3"/><line x1="320" y1="131" x2="320" y2="136" stroke="#333a4d" stroke-width="3"/><line x1="306" y1="127" x2="304" y2="132" stroke="#333a4d" stroke-width="3"/><line x1="297" y1="118" x2="292" y2="120" stroke="#333a4d" stroke-width="3"/><line x1="293" y1="104" x2="288" y2="104" stroke="#333a4d" stroke-width="3"/><line x1="297" y1="90" x2="292" y2="88" stroke="#333a4d" stroke-width="3"/><line x1="306" y1="81" x2="304" y2="76" stroke="#333a4d" stroke-width="3"/><line x1="320" y1="77" x2="320" y2="72" stroke="#333a4d" stroke-width="3"/><line x1="334" y1="81" x2="336" y2="76" stroke="#333a4d" stroke-width="3"/><line x1="343" y1="90" x2="348" y2="88" stroke="#333a4d" stroke-width="3"/><line x1="320" y1="104" x2="320" y2="78" stroke="#22283a" stroke-width="5"/><line x1="320" y1="104" x2="342" y2="116" stroke="#22283a" stroke-width="5"/><circle cx="320" cy="104" r="6" fill="#22283a"/><path d="M298 222 V182 A22 22 0 0 1 342 182 V222 Z" fill="#252c40"/><line x1="150" y1="222" x2="150" y2="154" stroke="#161d30" stroke-width="6"/><circle cx="150" cy="146" r="13" fill="#ffe1a0"/><circle cx="150" cy="146" r="25" fill="#ffd98a" opacity=".22"/><line x1="486" y1="222" x2="486" y2="154" stroke="#161d30" stroke-width="6"/><circle cx="486" cy="146" r="13" fill="#ffe1a0"/><circle cx="486" cy="146" r="25" fill="#ffd98a" opacity=".22"/><rect x="0" y="212" width="640" height="30" fill="#1d2947"/><path d="M18 360 C42 258 140 228 320 228 C500 228 598 258 622 360 Z" fill="url(#bf-steel)" stroke="#0d131c" stroke-width="5"/><rect x="48" y="258" width="190" height="78" fill="#090d14" rx="10" stroke="#697583" stroke-width="3"/><rect x="66" y="270" width="28" height="13" fill="#ff3b30" rx="3" opacity=".92"/><rect x="104" y="270" width="28" height="13" fill="#ff3b30" rx="3" opacity=".92"/><rect x="142" y="270" width="28" height="13" fill="#ff3b30" rx="3" opacity=".92"/><rect x="180" y="270" width="28" height="13" fill="#ff3b30" rx="3" opacity=".92"/><rect x="66" y="292" width="28" height="13" fill="#2ee66b" rx="3" opacity=".92"/><rect x="104" y="292" width="28" height="13" fill="#2ee66b" rx="3" opacity=".92"/><rect x="142" y="292" width="28" height="13" fill="#2ee66b" rx="3" opacity=".92"/><rect x="180" y="292" width="28" height="13" fill="#2ee66b" rx="3" opacity=".92"/><rect x="66" y="314" width="28" height="13" fill="#ffb020" rx="3" opacity=".92"/><rect x="104" y="314" width="28" height="13" fill="#ffb020" rx="3" opacity=".92"/><rect x="142" y="314" width="28" height="13" fill="#ffb020" rx="3" opacity=".92"/><rect x="180" y="314" width="28" height="13" fill="#ffb020" rx="3" opacity=".92"/><circle cx="320" cy="304" r="58" fill="#0a0f17" stroke="#aeb9c4" stroke-width="6"/><line x1="284" y1="325" x2="277" y2="329" stroke="#dbeafe" stroke-width="4"/><line x1="278" y1="308" x2="270" y2="309" stroke="#dbeafe" stroke-width="4"/><line x1="280" y1="291" x2="272" y2="289" stroke="#dbeafe" stroke-width="4"/><line x1="289" y1="276" x2="283" y2="271" stroke="#dbeafe" stroke-width="4"/><line x1="303" y1="266" x2="300" y2="258" stroke="#dbeafe" stroke-width="4"/><line x1="320" y1="262" x2="320" y2="254" stroke="#dbeafe" stroke-width="4"/><line x1="337" y1="266" x2="340" y2="258" stroke="#dbeafe" stroke-width="4"/><line x1="351" y1="276" x2="357" y2="271" stroke="#dbeafe" stroke-width="4"/><line x1="360" y1="291" x2="368" y2="289" stroke="#dbeafe" stroke-width="4"/><line x1="362" y1="308" x2="370" y2="309" stroke="#ff5a3c" stroke-width="4"/><line x1="356" y1="325" x2="363" y2="329" stroke="#ff5a3c" stroke-width="4"/><line x1="320" y1="304" x2="356" y2="270" stroke="#ff3b30" stroke-width="5"/><circle cx="320" cy="304" r="8" fill="#cbd5e1"/><text x="320" y="344" text-anchor="middle" font-family="Rajdhani, sans-serif" font-size="20" font-weight="700" fill="#ffcf87">88</text><rect x="424" y="250" width="164" height="92" fill="#101923" rx="14" stroke="#7dd3fc" stroke-width="3"/><g fill="none" stroke="#56d8ff" stroke-width="8" stroke-linecap="round"><path d="M506 296 L506 268 M506 296 L466 326 M506 296 L546 326"/></g><g fill="none" stroke="#d9f6ff" stroke-width="3"><path d="M506 296 L506 268 M506 296 L466 326 M506 296 L546 326"/></g><circle cx="506" cy="296" r="15" fill="#bdf1ff"/><circle cx="506" cy="264" r="9" fill="#f2c230" stroke="#fff2c2" stroke-width="3"/><circle cx="462" cy="330" r="9" fill="#f2c230" stroke="#fff2c2" stroke-width="3"/><circle cx="550" cy="330" r="9" fill="#f2c230" stroke="#fff2c2" stroke-width="3"/><path d="M30 246 C180 220 460 220 610 246" fill="none" stroke="#ff5a3c" stroke-width="4" opacity=".8"/><path d="M38 256 C190 232 450 232 602 256" fill="none" stroke="#56d8ff" stroke-width="3" opacity=".8"/></svg>
			<?php
		} 		elseif ( 'doctor-who' === $slug ) {
			?>
<svg viewBox="0 0 640 360" role="presentation" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="dw-bg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#123d43"/><stop offset="1" stop-color="#07191d"/></linearGradient><radialGradient id="dw-round"><stop offset="0" stop-color="#c9f6ef"/><stop offset=".55" stop-color="#2b7d7a"/><stop offset="1" stop-color="#103d42"/></radialGradient><linearGradient id="dw-copper" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#6e3d22"/><stop offset=".5" stop-color="#c47a3d"/><stop offset="1" stop-color="#5f331e"/></linearGradient></defs><rect x="0" y="0" width="640" height="360" fill="url(#dw-bg)"/><circle cx="58" cy="58" r="31" fill="#8a532d"/><circle cx="58" cy="58" r="25" fill="url(#dw-round)"/><circle cx="50" cy="49" r="6" fill="#e6fffa" opacity=".65"/><circle cx="58" cy="140" r="31" fill="#8a532d"/><circle cx="58" cy="140" r="25" fill="url(#dw-round)"/><circle cx="50" cy="131" r="6" fill="#e6fffa" opacity=".65"/><circle cx="58" cy="222" r="31" fill="#8a532d"/><circle cx="58" cy="222" r="25" fill="url(#dw-round)"/><circle cx="50" cy="213" r="6" fill="#e6fffa" opacity=".65"/><circle cx="150" cy="58" r="31" fill="#8a532d"/><circle cx="150" cy="58" r="25" fill="url(#dw-round)"/><circle cx="142" cy="49" r="6" fill="#e6fffa" opacity=".65"/><circle cx="150" cy="140" r="31" fill="#8a532d"/><circle cx="150" cy="140" r="25" fill="url(#dw-round)"/><circle cx="142" cy="131" r="6" fill="#e6fffa" opacity=".65"/><circle cx="150" cy="222" r="31" fill="#8a532d"/><circle cx="150" cy="222" r="25" fill="url(#dw-round)"/><circle cx="142" cy="213" r="6" fill="#e6fffa" opacity=".65"/><circle cx="426" cy="58" r="31" fill="#8a532d"/><circle cx="426" cy="58" r="25" fill="url(#dw-round)"/><circle cx="418" cy="49" r="6" fill="#e6fffa" opacity=".65"/><circle cx="426" cy="140" r="31" fill="#8a532d"/><circle cx="426" cy="140" r="25" fill="url(#dw-round)"/><circle cx="418" cy="131" r="6" fill="#e6fffa" opacity=".65"/><circle cx="426" cy="222" r="31" fill="#8a532d"/><circle cx="426" cy="222" r="25" fill="url(#dw-round)"/><circle cx="418" cy="213" r="6" fill="#e6fffa" opacity=".65"/><circle cx="518" cy="58" r="31" fill="#8a532d"/><circle cx="518" cy="58" r="25" fill="url(#dw-round)"/><circle cx="510" cy="49" r="6" fill="#e6fffa" opacity=".65"/><circle cx="518" cy="140" r="31" fill="#8a532d"/><circle cx="518" cy="140" r="25" fill="url(#dw-round)"/><circle cx="510" cy="131" r="6" fill="#e6fffa" opacity=".65"/><circle cx="518" cy="222" r="31" fill="#8a532d"/><circle cx="518" cy="222" r="25" fill="url(#dw-round)"/><circle cx="510" cy="213" r="6" fill="#e6fffa" opacity=".65"/><circle cx="610" cy="58" r="31" fill="#8a532d"/><circle cx="610" cy="58" r="25" fill="url(#dw-round)"/><circle cx="602" cy="49" r="6" fill="#e6fffa" opacity=".65"/><circle cx="610" cy="140" r="31" fill="#8a532d"/><circle cx="610" cy="140" r="25" fill="url(#dw-round)"/><circle cx="602" cy="131" r="6" fill="#e6fffa" opacity=".65"/><circle cx="610" cy="222" r="31" fill="#8a532d"/><circle cx="610" cy="222" r="25" fill="url(#dw-round)"/><circle cx="602" cy="213" r="6" fill="#e6fffa" opacity=".65"/><path d="M0 360 C120 292 520 292 640 360 Z" fill="#26343a"/><ellipse cx="320" cy="356" rx="110" ry="27" fill="none" stroke="#3f6d6c" stroke-width="3"/><ellipse cx="320" cy="356" rx="190" ry="47" fill="none" stroke="#3f6d6c" stroke-width="3"/><ellipse cx="320" cy="356" rx="275" ry="68" fill="none" stroke="#3f6d6c" stroke-width="3"/><rect x="38" y="176" width="126" height="86" fill="#0a2028" rx="12" stroke="#c47a3d" stroke-width="5"/><circle cx="101" cy="219" r="34" fill="none" stroke="#55d6c2" stroke-width="3"/><circle cx="101" cy="219" r="18" fill="none" stroke="#2b7d7a" stroke-width="2"/><line x1="101" y1="219" x2="128" y2="194" stroke="#8ff5e4" stroke-width="4"/><circle cx="56" cy="196" r="2.5" fill="#c9f6ef"/><circle cx="72" cy="209" r="2.5" fill="#c9f6ef"/><circle cx="88" cy="222" r="2.5" fill="#c9f6ef"/><circle cx="104" cy="235" r="2.5" fill="#c9f6ef"/><circle cx="120" cy="200" r="2.5" fill="#c9f6ef"/><circle cx="136" cy="213" r="2.5" fill="#c9f6ef"/><circle cx="152" cy="226" r="2.5" fill="#c9f6ef"/><rect x="512" y="92" width="92" height="222" fill="#174a7c" rx="6" stroke="#0b2d4f" stroke-width="6"/><rect x="526" y="112" width="30" height="36" fill="#cfe8f5" rx="3" stroke="#0b2d4f" stroke-width="3"/><rect x="566" y="112" width="30" height="36" fill="#cfe8f5" rx="3" stroke="#0b2d4f" stroke-width="3"/><rect x="526" y="160" width="30" height="36" fill="#123d68" rx="3" stroke="#0b2d4f" stroke-width="3"/><rect x="566" y="160" width="30" height="36" fill="#123d68" rx="3" stroke="#0b2d4f" stroke-width="3"/><rect x="526" y="208" width="30" height="36" fill="#123d68" rx="3" stroke="#0b2d4f" stroke-width="3"/><rect x="566" y="208" width="30" height="36" fill="#123d68" rx="3" stroke="#0b2d4f" stroke-width="3"/><rect x="526" y="256" width="30" height="36" fill="#123d68" rx="3" stroke="#0b2d4f" stroke-width="3"/><rect x="566" y="256" width="30" height="36" fill="#123d68" rx="3" stroke="#0b2d4f" stroke-width="3"/><circle cx="552" cy="226" r="5" fill="#d8b25c"/><rect x="282" y="24" width="76" height="226" fill="#bdeeea" rx="34" opacity=".28" stroke="#9ee8dd" stroke-width="4"/><rect x="313" y="34" width="14" height="210" fill="url(#dw-copper)" rx="7"/><ellipse cx="320" cy="58" rx="42" ry="13" fill="none" stroke="#d99a55" stroke-width="7"/><ellipse cx="320" cy="87" rx="35" ry="13" fill="none" stroke="#7ff0dc" stroke-width="7"/><ellipse cx="320" cy="116" rx="42" ry="13" fill="none" stroke="#d99a55" stroke-width="7"/><ellipse cx="320" cy="145" rx="35" ry="13" fill="none" stroke="#7ff0dc" stroke-width="7"/><ellipse cx="320" cy="174" rx="42" ry="13" fill="none" stroke="#d99a55" stroke-width="7"/><ellipse cx="320" cy="203" rx="35" ry="13" fill="none" stroke="#7ff0dc" stroke-width="7"/><circle cx="320" cy="140" r="24" fill="#c9f6ef" opacity=".9"/><circle cx="320" cy="140" r="11" fill="#ffffff"/><path d="M320 24 C250 4 190 18 150 48 M320 24 C390 4 450 18 490 48" fill="none" stroke="#8a532d" stroke-width="10"/><polygon points="190,270 252,238 388,238 450,270 414,336 226,336" fill="url(#dw-copper)" stroke="#3c2415" stroke-width="5"/><polygon points="214,272 264,250 316,250 316,286 240,292" fill="#12333a"/><polygon points="324,250 378,250 428,272 402,292 324,286" fill="#173f45"/><polygon points="242,300 398,300 414,336 226,336" fill="#2c211b"/><circle cx="238" cy="270" r="6" fill="#f2c230"/><circle cx="256" cy="270" r="6" fill="#55d6c2"/><circle cx="274" cy="270" r="6" fill="#f2c230"/><circle cx="292" cy="270" r="6" fill="#55d6c2"/><circle cx="310" cy="270" r="6" fill="#f2c230"/><circle cx="344" cy="270" r="6" fill="#55d6c2"/><circle cx="362" cy="270" r="6" fill="#f2c230"/><circle cx="380" cy="270" r="6" fill="#55d6c2"/><circle cx="398" cy="270" r="6" fill="#f2c230"/><circle cx="416" cy="270" r="6" fill="#55d6c2"/><line x1="262" y1="318" x2="238" y2="276" stroke="#d8dee6" stroke-width="6"/><circle cx="238" cy="272" r="11" fill="#c62f2f"/><line x1="320" y1="318" x2="328" y2="276" stroke="#d8dee6" stroke-width="6"/><circle cx="328" cy="272" r="11" fill="#2b7d7a"/><line x1="382" y1="318" x2="408" y2="276" stroke="#d8dee6" stroke-width="6"/><circle cx="408" cy="272" r="11" fill="#c62f2f"/><circle cx="320" cy="252" r="34" fill="#5f331e"/><circle cx="320" cy="252" r="24" fill="#2b7d7a"/></svg>
			<?php
		}
	}

	/**
	 * Serve the dashboards index page (0.68.0).
	 *
	 * Simon asked for a dashboards page showing the
	 * different dashboard types with links to the pages.
	 * This is that page and nothing more: a standalone
	 * document with one bundled stylesheet, no theme, no
	 * wp_head, no JavaScript at all, no sound and nothing
	 * that moves by itself. It reads the display switches
	 * and the console addresses only. No member data is
	 * built, and no event or count is queried either,
	 * because the cards are plain descriptions of the
	 * consoles rather than a second copy of their facts.
	 *
	 * Where every console is switched off the page still
	 * answers, with an honest empty state in words, rather
	 * than a 404 at an address a menu may point to. The
	 * index switch itself is the way to take the page away
	 * altogether, and that returns the same plain uncoded
	 * 404 as a switched off console. A database that is
	 * not ready keeps CEAM-GEN-003 in the shared gate,
	 * because every card would otherwise link to a console
	 * that cannot answer.
	 *
	 * Type: Rajdhani and Barlow from Google Fonts, both
	 * open source under the SIL Open Font License, Rajdhani
	 * for headings and Barlow for every description and
	 * link, so the words stay readable. That is the page's
	 * one external dependency, recorded in the Admin Help.
	 *
	 * @return void
	 */
	private static function render_index() {
		$cards = self::index_cards();
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'Cosplay Allstars Dashboards', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@600;700&amp;family=Barlow:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-index.css' ) ); ?>">
<?php CEAM_For_Fun::breadcrumb_style(); ?>
</head>
<body>
<?php $ceam_trail = CEAM_For_Fun::trail_start(); $ceam_trail[] = array( 'label' => __( 'Dashboards', 'cosplay-event-attendees-manager' ), 'url' => '' ); CEAM_For_Fun::breadcrumbs( $ceam_trail, 'index' ); ?>
<main class="ceam-index">
	<header class="ceam-index-header">
		<p class="ceam-index-brand"><?php esc_html_e( 'Cosplay Allstars', 'cosplay-event-attendees-manager' ); ?></p>
		<h1><?php esc_html_e( 'Dashboards', 'cosplay-event-attendees-manager' ); ?></h1>
		<p class="ceam-index-intro"><?php esc_html_e( 'Choose a display. Every dashboard uses the same Cosplay Allstars events and counts, dressed a different way, and each one fills the screen.', 'cosplay-event-attendees-manager' ); ?></p>
		<p class="ceam-index-motto"><?php esc_html_e( 'CREATE. INSPIRE. UNITE.', 'cosplay-event-attendees-manager' ); ?></p>
	</header>
<?php if ( $cards ) { ?>
	<div class="ceam-index-grid">
<?php foreach ( $cards as $card ) { ?>
		<article class="ceam-index-card ceam-index-card-<?php echo esc_attr( $card['slug'] ); ?>">
			<div class="ceam-index-preview"><?php self::index_preview( $card['slug'] ); ?></div>
			<div class="ceam-index-card-body">
				<h2><?php echo esc_html( $card['title'] ); ?></h2>
				<p><?php echo esc_html( $card['description'] ); ?></p>
				<p class="ceam-index-card-link"><a href="<?php echo esc_url( $card['url'] ); ?>"><?php echo esc_html( $card['link_label'] ); ?></a></p>
			</div>
		</article>
<?php } ?>
	</div>
<?php } else { ?>
	<section class="ceam-index-empty">
		<h2><?php esc_html_e( 'No dashboards are switched on', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'No display dashboards are switched on at the moment. Please check back later.', 'cosplay-event-attendees-manager' ); ?></p>
	</section>
<?php } ?>
	<footer class="ceam-index-footer">
		<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
		<p><?php esc_html_e( 'The inspired dashboards are fan made displays, not official products.', 'cosplay-event-attendees-manager' ); ?></p>
	</footer>
</main>
</body>
</html>
		<?php
		exit;
	}


	/**
	 * The For Fun hub cards, built child pages only (0.70.0).
	 *
	 * Settings only, by design, exactly as the dashboards
	 * index: no member, event or count fact is needed to
	 * describe a child page, so the hub calls neither the
	 * public contract nor the members panel and runs no
	 * CEAM table query of any kind, the visit counter in
	 * the shared gate apart.
	 *
	 * Dashboards first, then the eight 0.71.0 For Fun
	 * pages in their own order, each guarded by its own
	 * switch so a disabled feature is simply absent, with
	 * its preview scene in CEAM_For_Fun. Nothing unbuilt is listed,
	 * named or promised, and there is no coming soon card.
	 *
	 * The Dashboards card appears only where it leads
	 * somewhere worth going: the index switched on and at
	 * least one console switched on. Where the index is
	 * off the card would link to a plain not available
	 * page, and where every console is off it would link
	 * to an empty index, so in both cases the card is
	 * simply absent. The hub shows its honest empty state
	 * only where no card at all can be shown. That is the same rule the member
	 * feature notice already follows.
	 *
	 * @return array List of card arrays.
	 */
	private static function for_fun_cards() {
		$cards = array();
		if ( self::index_enabled() && self::any_console_enabled() ) {
			$cards[] = array(
				'slug'        => 'dashboards',
				'title'       => __( 'Dashboards', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Full screen display dashboards for a browser, television or wall screen. Every one uses the same Cosplay Allstars events and counts, dressed a different way.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Choose a dashboard', 'cosplay-event-attendees-manager' ),
				'url'         => self::index_url(),
			);
		}
		foreach ( CEAM_For_Fun::features() as $slug => $feature ) {
			if ( CEAM_For_Fun::feature_enabled( $slug ) ) {
				$cards[] = array(
					'slug'        => $slug,
					'title'       => $feature['title'],
					'description' => $feature['description'],
					'link_label'  => $feature['link_label'],
					'url'         => CEAM_For_Fun::feature_url( $slug ),
				);
			}
		}
		return $cards;
	}

	/**
	 * One original preview scene for a For Fun card.
	 *
	 * Inline SVG drawn for CEAM, as on the dashboards
	 * index: no official logo, still, character artwork or
	 * traced asset, and no binary screenshot to go stale.
	 * The Dashboards scene is a display screen in a warm
	 * room rather than one console, so it stays true
	 * whichever consoles are switched on, and it carries
	 * no event, date, count or member fact. Every scene is
	 * decorative, hidden from screen readers beside a real
	 * heading and description.
	 *
	 * @param string $slug Card slug.
	 * @return void
	 */
	private static function for_fun_preview( $slug ) {
		if ( 'dashboards' !== $slug ) {
			CEAM_For_Fun::preview( $slug );
			return;
		}
		if ( 'dashboards' === $slug ) {
			?>
<svg viewBox="0 0 640 360" role="presentation" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="ff-wall" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4a2440"/><stop offset="1" stop-color="#241126"/></linearGradient><linearGradient id="ff-screen" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0d2c4d"/><stop offset="1" stop-color="#040b18"/></linearGradient><radialGradient id="ff-core"><stop offset="0" stop-color="#ffffff"/><stop offset=".35" stop-color="#8ee9ff"/><stop offset="1" stop-color="#087ea8"/></radialGradient><linearGradient id="ff-floor" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7a4a2e"/><stop offset="1" stop-color="#4a2a1a"/></linearGradient><pattern id="ff-grid" width="26" height="26" patternUnits="userSpaceOnUse"><path d="M26 0H0V26" fill="none" stroke="#1d5b78" stroke-width="1"/></pattern></defs><rect x="0" y="0" width="640" height="360" fill="url(#ff-wall)"/><circle cx="18" cy="14" r="1.6" fill="#ffd9a0" opacity="0.25"/><circle cx="115" cy="67" r="2.3" fill="#ffd9a0" opacity="0.37"/><circle cx="212" cy="120" r="3.0" fill="#ffd9a0" opacity="0.49"/><circle cx="309" cy="173" r="1.6" fill="#ffd9a0" opacity="0.61"/><circle cx="406" cy="226" r="2.3" fill="#ffd9a0" opacity="0.25"/><circle cx="503" cy="279" r="3.0" fill="#ffd9a0" opacity="0.37"/><circle cx="600" cy="62" r="1.6" fill="#ffd9a0" opacity="0.49"/><circle cx="87" cy="115" r="2.3" fill="#ffd9a0" opacity="0.61"/><circle cx="184" cy="168" r="3.0" fill="#ffd9a0" opacity="0.25"/><circle cx="281" cy="221" r="1.6" fill="#ffd9a0" opacity="0.37"/><circle cx="378" cy="274" r="2.3" fill="#ffd9a0" opacity="0.49"/><circle cx="475" cy="57" r="3.0" fill="#ffd9a0" opacity="0.61"/><circle cx="572" cy="110" r="1.6" fill="#ffd9a0" opacity="0.25"/><circle cx="59" cy="163" r="2.3" fill="#ffd9a0" opacity="0.37"/><circle cx="156" cy="216" r="3.0" fill="#ffd9a0" opacity="0.49"/><circle cx="253" cy="269" r="1.6" fill="#ffd9a0" opacity="0.61"/><circle cx="350" cy="52" r="2.3" fill="#ffd9a0" opacity="0.25"/><circle cx="447" cy="105" r="3.0" fill="#ffd9a0" opacity="0.37"/><circle cx="544" cy="158" r="1.6" fill="#ffd9a0" opacity="0.49"/><circle cx="31" cy="211" r="2.3" fill="#ffd9a0" opacity="0.61"/><circle cx="128" cy="264" r="3.0" fill="#ffd9a0" opacity="0.25"/><circle cx="225" cy="47" r="1.6" fill="#ffd9a0" opacity="0.37"/><circle cx="322" cy="100" r="2.3" fill="#ffd9a0" opacity="0.49"/><circle cx="419" cy="153" r="3.0" fill="#ffd9a0" opacity="0.61"/><circle cx="516" cy="206" r="1.6" fill="#ffd9a0" opacity="0.25"/><circle cx="613" cy="259" r="2.3" fill="#ffd9a0" opacity="0.37"/><circle cx="100" cy="42" r="3.0" fill="#ffd9a0" opacity="0.49"/><circle cx="197" cy="95" r="1.6" fill="#ffd9a0" opacity="0.61"/><circle cx="294" cy="148" r="2.3" fill="#ffd9a0" opacity="0.25"/><circle cx="391" cy="201" r="3.0" fill="#ffd9a0" opacity="0.37"/><circle cx="488" cy="254" r="1.6" fill="#ffd9a0" opacity="0.49"/><circle cx="585" cy="37" r="2.3" fill="#ffd9a0" opacity="0.61"/><circle cx="72" cy="90" r="3.0" fill="#ffd9a0" opacity="0.25"/><circle cx="169" cy="143" r="1.6" fill="#ffd9a0" opacity="0.37"/><circle cx="266" cy="196" r="2.3" fill="#ffd9a0" opacity="0.49"/><circle cx="363" cy="249" r="3.0" fill="#ffd9a0" opacity="0.61"/><circle cx="460" cy="32" r="1.6" fill="#ffd9a0" opacity="0.25"/><circle cx="557" cy="85" r="2.3" fill="#ffd9a0" opacity="0.37"/><circle cx="44" cy="138" r="3.0" fill="#ffd9a0" opacity="0.49"/><circle cx="141" cy="191" r="1.6" fill="#ffd9a0" opacity="0.61"/><polyline points="0,6 16,15 33,23 50,29 66,35 82,40 99,45 115,48 132,50 148,52 165,52 182,52 198,50 214,48 231,45 248,40 264,35 280,29 297,23 314,15 330,6" fill="none" stroke="#f5e3c8" stroke-width="2.5"/><polygon points="7,17 35,17 21,47" fill="#ff7078"/><polygon points="48,34 76,34 62,64" fill="#ffb020"/><polygon points="89,46 117,46 103,76" fill="#2dd4bf"/><polygon points="130,51 158,51 144,81" fill="#7dd3fc"/><polygon points="172,51 200,51 186,81" fill="#f472b6"/><polygon points="213,46 241,46 227,76" fill="#facc15"/><polygon points="254,34 282,34 268,64" fill="#ff7078"/><polygon points="295,17 323,17 309,47" fill="#ffb020"/><polyline points="310,6 326,15 343,23 360,29 376,35 392,40 409,45 426,48 442,50 458,52 475,52 492,52 508,50 524,48 541,45 558,40 574,35 590,29 607,23 624,15 640,6" fill="none" stroke="#f5e3c8" stroke-width="2.5"/><polygon points="317,17 345,17 331,47" fill="#7dd3fc"/><polygon points="358,34 386,34 372,64" fill="#f472b6"/><polygon points="399,46 427,46 413,76" fill="#facc15"/><polygon points="440,51 468,51 454,81" fill="#ff7078"/><polygon points="482,51 510,51 496,81" fill="#ffb020"/><polygon points="523,46 551,46 537,76" fill="#2dd4bf"/><polygon points="564,34 592,34 578,64" fill="#7dd3fc"/><polygon points="605,17 633,17 619,47" fill="#f472b6"/><rect x="0" y="302" width="640" height="58" fill="url(#ff-floor)"/><line x1="0" y1="314" x2="640" y2="314" stroke="#3a2012" stroke-width="2"/><line x1="0" y1="327" x2="640" y2="327" stroke="#3a2012" stroke-width="2"/><line x1="0" y1="341" x2="640" y2="341" stroke="#3a2012" stroke-width="2"/><line x1="40" y1="302" x2="22" y2="360" stroke="#3a2012" stroke-width="2" opacity=".7"/><line x1="120" y1="302" x2="102" y2="360" stroke="#3a2012" stroke-width="2" opacity=".7"/><line x1="200" y1="302" x2="182" y2="360" stroke="#3a2012" stroke-width="2" opacity=".7"/><line x1="280" y1="302" x2="262" y2="360" stroke="#3a2012" stroke-width="2" opacity=".7"/><line x1="360" y1="302" x2="342" y2="360" stroke="#3a2012" stroke-width="2" opacity=".7"/><line x1="440" y1="302" x2="422" y2="360" stroke="#3a2012" stroke-width="2" opacity=".7"/><line x1="520" y1="302" x2="502" y2="360" stroke="#3a2012" stroke-width="2" opacity=".7"/><line x1="600" y1="302" x2="582" y2="360" stroke="#3a2012" stroke-width="2" opacity=".7"/><polygon points="70,58 150,302 20,302" fill="#ffd9a0" opacity=".10"/><polygon points="570,58 620,302 490,302" fill="#ffd9a0" opacity=".10"/><circle cx="70" cy="58" r="10" fill="#ffe1a0"/><circle cx="570" cy="58" r="10" fill="#ffe1a0"/><rect x="118" y="62" width="404" height="232" fill="#14100f" rx="16" stroke="#57413a" stroke-width="4"/><rect x="132" y="76" width="376" height="204" fill="url(#ff-screen)" rx="9"/><rect x="132" y="76" width="376" height="204" fill="url(#ff-grid)" opacity=".35" rx="9"/><text x="320" y="102" text-anchor="middle" font-family="Rajdhani, sans-serif" font-size="18" font-weight="700" letter-spacing="5" fill="#bdefff">COSPLAY ALLSTARS</text><rect x="148" y="116" width="56" height="128" fill="#061a2e" rx="8" stroke="#2d7ea3" stroke-width="2"/><rect x="157" y="127" width="38" height="7" fill="#35c6ef" rx="3"/><rect x="157" y="148" width="38" height="6" fill="#174d6b" rx="3"/><circle cx="196" cy="151" r="3" fill="#55e0c2"/><rect x="157" y="168" width="32" height="6" fill="#174d6b" rx="3"/><circle cx="196" cy="171" r="3" fill="#ffb454"/><rect x="157" y="188" width="26" height="6" fill="#174d6b" rx="3"/><circle cx="196" cy="191" r="3" fill="#55e0c2"/><rect x="157" y="208" width="20" height="6" fill="#174d6b" rx="3"/><circle cx="196" cy="211" r="3" fill="#ffb454"/><rect x="158" y="232" width="7" height="6" fill="#1598c4" rx="2"/><rect x="169" y="225" width="7" height="13" fill="#1598c4" rx="2"/><rect x="180" y="232" width="7" height="6" fill="#1598c4" rx="2"/><rect x="191" y="225" width="7" height="13" fill="#1598c4" rx="2"/><rect x="436" y="116" width="56" height="128" fill="#061a2e" rx="8" stroke="#2d7ea3" stroke-width="2"/><rect x="445" y="127" width="38" height="7" fill="#35c6ef" rx="3"/><rect x="445" y="148" width="38" height="6" fill="#174d6b" rx="3"/><circle cx="484" cy="151" r="3" fill="#55e0c2"/><rect x="445" y="168" width="32" height="6" fill="#174d6b" rx="3"/><circle cx="484" cy="171" r="3" fill="#ffb454"/><rect x="445" y="188" width="26" height="6" fill="#174d6b" rx="3"/><circle cx="484" cy="191" r="3" fill="#55e0c2"/><rect x="445" y="208" width="20" height="6" fill="#174d6b" rx="3"/><circle cx="484" cy="211" r="3" fill="#ffb454"/><rect x="446" y="232" width="7" height="6" fill="#1598c4" rx="2"/><rect x="457" y="225" width="7" height="13" fill="#1598c4" rx="2"/><rect x="468" y="232" width="7" height="6" fill="#1598c4" rx="2"/><rect x="479" y="225" width="7" height="13" fill="#1598c4" rx="2"/><path d="M320 182 L388 128 A88 88 0 0 1 406 168 Z" fill="#35c6ef" opacity=".16"/><circle cx="320" cy="182" r="88" fill="none" stroke="#45d2f2" stroke-width="2" stroke-dasharray="4 8"/><circle cx="320" cy="182" r="74" fill="none" stroke="#45d2f2" stroke-width="5" stroke-dasharray="16 8"/><circle cx="320" cy="182" r="58" fill="none" stroke="#45d2f2" stroke-width="2" stroke-dasharray="3 6"/><circle cx="320" cy="182" r="44" fill="none" stroke="#45d2f2" stroke-width="4" stroke-dasharray="22 9"/><line x1="412" y1="182" x2="420" y2="182" stroke="#7ee7ff" stroke-width="2"/><line x1="409" y1="206" x2="413" y2="207" stroke="#7ee7ff" stroke-width="2"/><line x1="400" y1="228" x2="403" y2="230" stroke="#7ee7ff" stroke-width="2"/><line x1="385" y1="247" x2="388" y2="250" stroke="#7ee7ff" stroke-width="2"/><line x1="366" y1="262" x2="368" y2="265" stroke="#7ee7ff" stroke-width="2"/><line x1="344" y1="271" x2="345" y2="275" stroke="#7ee7ff" stroke-width="2"/><line x1="320" y1="274" x2="320" y2="282" stroke="#7ee7ff" stroke-width="2"/><line x1="296" y1="271" x2="295" y2="275" stroke="#7ee7ff" stroke-width="2"/><line x1="274" y1="262" x2="272" y2="265" stroke="#7ee7ff" stroke-width="2"/><line x1="255" y1="247" x2="252" y2="250" stroke="#7ee7ff" stroke-width="2"/><line x1="240" y1="228" x2="237" y2="230" stroke="#7ee7ff" stroke-width="2"/><line x1="231" y1="206" x2="227" y2="207" stroke="#7ee7ff" stroke-width="2"/><line x1="228" y1="182" x2="220" y2="182" stroke="#7ee7ff" stroke-width="2"/><line x1="231" y1="158" x2="227" y2="157" stroke="#7ee7ff" stroke-width="2"/><line x1="240" y1="136" x2="237" y2="134" stroke="#7ee7ff" stroke-width="2"/><line x1="255" y1="117" x2="252" y2="114" stroke="#7ee7ff" stroke-width="2"/><line x1="274" y1="102" x2="272" y2="99" stroke="#7ee7ff" stroke-width="2"/><line x1="296" y1="93" x2="295" y2="89" stroke="#7ee7ff" stroke-width="2"/><line x1="320" y1="90" x2="320" y2="82" stroke="#7ee7ff" stroke-width="2"/><line x1="344" y1="93" x2="345" y2="89" stroke="#7ee7ff" stroke-width="2"/><line x1="366" y1="102" x2="368" y2="99" stroke="#7ee7ff" stroke-width="2"/><line x1="385" y1="117" x2="388" y2="114" stroke="#7ee7ff" stroke-width="2"/><line x1="400" y1="136" x2="403" y2="134" stroke="#7ee7ff" stroke-width="2"/><line x1="409" y1="158" x2="413" y2="157" stroke="#7ee7ff" stroke-width="2"/><circle cx="320" cy="182" r="27" fill="url(#ff-core)"/><circle cx="320" cy="182" r="11" fill="#eafcff"/><polyline points="238,266 264,266 276,252 288,276 300,262 320,262 332,246 346,278 358,258 378,258 390,266 404,266" fill="none" stroke="#55e0c2" stroke-width="3" stroke-linejoin="round"/><rect x="296" y="294" width="48" height="12" fill="#14100f"/><rect x="252" y="306" width="136" height="8" fill="#14100f" rx="4"/><circle cx="245" cy="286" r="5" fill="#ff7078"/><circle cx="275" cy="286" r="5" fill="#ffb020"/><circle cx="305" cy="286" r="5" fill="#2dd4bf"/><circle cx="335" cy="286" r="5" fill="#7dd3fc"/><circle cx="365" cy="286" r="5" fill="#f472b6"/><circle cx="395" cy="286" r="5" fill="#facc15"/><rect x="16" y="70" width="8" height="4" rx="2" fill="#ff7078" transform="rotate(-60 16 70)" opacity=".9"/><rect x="99" y="137" width="8" height="4" rx="2" fill="#ffb020" transform="rotate(-23 99 137)" opacity=".9"/><rect x="600" y="204" width="8" height="4" rx="2" fill="#2dd4bf" transform="rotate(14 600 204)" opacity=".9"/><rect x="30" y="271" width="8" height="4" rx="2" fill="#7dd3fc" transform="rotate(51 30 271)" opacity=".9"/><rect x="600" y="108" width="8" height="4" rx="2" fill="#f472b6" transform="rotate(-32 600 108)" opacity=".9"/><rect x="30" y="175" width="8" height="4" rx="2" fill="#facc15" transform="rotate(5 30 175)" opacity=".9"/><rect x="600" y="242" width="8" height="4" rx="2" fill="#ff7078" transform="rotate(42 600 242)" opacity=".9"/><rect x="597" y="79" width="8" height="4" rx="2" fill="#ffb020" transform="rotate(-41 597 79)" opacity=".9"/><rect x="68" y="146" width="8" height="4" rx="2" fill="#2dd4bf" transform="rotate(-4 68 146)" opacity=".9"/><rect x="30" y="213" width="8" height="4" rx="2" fill="#7dd3fc" transform="rotate(33 30 213)" opacity=".9"/><rect x="600" y="280" width="8" height="4" rx="2" fill="#f472b6" transform="rotate(-50 600 280)" opacity=".9"/><rect x="30" y="117" width="8" height="4" rx="2" fill="#facc15" transform="rotate(-13 30 117)" opacity=".9"/><rect x="600" y="184" width="8" height="4" rx="2" fill="#ff7078" transform="rotate(24 600 184)" opacity=".9"/><rect x="30" y="251" width="8" height="4" rx="2" fill="#ffb020" transform="rotate(-59 30 251)" opacity=".9"/><rect x="566" y="88" width="8" height="4" rx="2" fill="#2dd4bf" transform="rotate(-22 566 88)" opacity=".9"/><rect x="37" y="155" width="8" height="4" rx="2" fill="#7dd3fc" transform="rotate(15 37 155)" opacity=".9"/><rect x="600" y="222" width="8" height="4" rx="2" fill="#f472b6" transform="rotate(52 600 222)" opacity=".9"/><rect x="30" y="289" width="8" height="4" rx="2" fill="#facc15" transform="rotate(-31 30 289)" opacity=".9"/><rect x="600" y="126" width="8" height="4" rx="2" fill="#ff7078" transform="rotate(6 600 126)" opacity=".9"/><rect x="30" y="193" width="8" height="4" rx="2" fill="#ffb020" transform="rotate(43 30 193)" opacity=".9"/><rect x="600" y="260" width="8" height="4" rx="2" fill="#2dd4bf" transform="rotate(-40 600 260)" opacity=".9"/><rect x="535" y="97" width="8" height="4" rx="2" fill="#7dd3fc" transform="rotate(-3 535 97)" opacity=".9"/><rect x="618" y="164" width="8" height="4" rx="2" fill="#f472b6" transform="rotate(34 618 164)" opacity=".9"/><rect x="89" y="231" width="8" height="4" rx="2" fill="#facc15" transform="rotate(-49 89 231)" opacity=".9"/><rect x="172" y="298" width="8" height="4" rx="2" fill="#ff7078" transform="rotate(-12 172 298)" opacity=".9"/><rect x="30" y="135" width="8" height="4" rx="2" fill="#ffb020" transform="rotate(25 30 135)" opacity=".9"/><path d="M52 224 C 44 252 62 274 52 302" fill="none" stroke="#f5e3c8" stroke-width="2"/><ellipse cx="52" cy="190" rx="24" ry="30" fill="#ff7078"/><ellipse cx="44" cy="180" rx="7" ry="11" fill="#ffffff" opacity=".45"/><polygon points="47,220 57,220 52,228" fill="#ff7078"/><path d="M88 184 C 80 212 98 234 88 262" fill="none" stroke="#f5e3c8" stroke-width="2"/><ellipse cx="88" cy="150" rx="24" ry="30" fill="#ffb020"/><ellipse cx="80" cy="140" rx="7" ry="11" fill="#ffffff" opacity=".45"/><polygon points="83,180 93,180 88,188" fill="#ffb020"/><path d="M588 224 C 580 252 598 274 588 302" fill="none" stroke="#f5e3c8" stroke-width="2"/><ellipse cx="588" cy="190" rx="24" ry="30" fill="#2dd4bf"/><ellipse cx="580" cy="180" rx="7" ry="11" fill="#ffffff" opacity=".45"/><polygon points="583,220 593,220 588,228" fill="#2dd4bf"/><path d="M552 184 C 544 212 562 234 552 262" fill="none" stroke="#f5e3c8" stroke-width="2"/><ellipse cx="552" cy="150" rx="24" ry="30" fill="#f472b6"/><ellipse cx="544" cy="140" rx="7" ry="11" fill="#ffffff" opacity=".45"/><polygon points="547,180 557,180 552,188" fill="#f472b6"/></svg>
			<?php
		}
	}

	/**
	 * Serve the For Fun hub page (0.70.0).
	 *
	 * Simon, 15 December 2026: the For Fun menu shows
	 * dashboards, and so does Dashboards under it, so For
	 * Fun needs a page of its own with a link to its child
	 * pages. This is that parent page and nothing more: a
	 * standalone document in the same clean full screen
	 * family as the dashboards index, warmer and clearly
	 * the page above it, with one bundled stylesheet, no
	 * theme, no wp_head, no JavaScript at all, no sound
	 * and nothing that moves by itself. It reads the
	 * display switches and the child page addresses only.
	 * No member data is built, and no event or count is
	 * queried either.
	 *
	 * Where no child card can be shown the page still
	 * answers, with an honest empty state in words, rather
	 * than a 404 at an address the main menu points to.
	 * The hub switch itself is the way to take the page
	 * away altogether, and that returns the same plain
	 * uncoded 404 as a switched off console. A database
	 * that is not ready keeps CEAM-GEN-003 in the shared
	 * gate, because a card would otherwise link to a page
	 * that cannot answer.
	 *
	 * Type: Rajdhani and Barlow from Google Fonts, both
	 * open source under the SIL Open Font License, Rajdhani
	 * for headings and Barlow for every description and
	 * link, so the words stay readable. That is the page's
	 * one external dependency, recorded in the Admin Help.
	 *
	 * @return void
	 */
	private static function render_for_fun() {
		$cards = self::for_fun_cards();
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: same-origin' );
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark">
<title><?php esc_html_e( 'For Fun - Cosplay Allstars', 'cosplay-event-attendees-manager' ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@600;700&amp;family=Barlow:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-display-for-fun.css' ) ); ?>">
<?php CEAM_For_Fun::breadcrumb_style(); ?>
</head>
<body>
<?php CEAM_For_Fun::breadcrumbs( CEAM_For_Fun::trail_start(), 'for-fun' ); ?>
<main class="ceam-fun">
	<header class="ceam-fun-header">
		<p class="ceam-fun-brand"><?php esc_html_e( 'Cosplay Allstars', 'cosplay-event-attendees-manager' ); ?></p>
		<h1><?php esc_html_e( 'For Fun', 'cosplay-event-attendees-manager' ); ?></h1>
		<p class="ceam-fun-intro"><?php esc_html_e( 'The playful corner of Cosplay Allstars, here just for enjoyment.', 'cosplay-event-attendees-manager' ); ?></p>
		<p class="ceam-fun-motto"><?php esc_html_e( 'CREATE. INSPIRE. UNITE.', 'cosplay-event-attendees-manager' ); ?></p>
	</header>
<?php if ( $cards ) { ?>
	<div class="ceam-fun-grid">
<?php foreach ( $cards as $card ) { ?>
		<article class="ceam-fun-card ceam-fun-card-<?php echo esc_attr( $card['slug'] ); ?>">
			<div class="ceam-fun-preview"><?php self::for_fun_preview( $card['slug'] ); ?></div>
			<div class="ceam-fun-card-body">
				<h2><?php echo esc_html( $card['title'] ); ?></h2>
				<p><?php echo esc_html( $card['description'] ); ?></p>
				<p class="ceam-fun-card-link"><a href="<?php echo esc_url( $card['url'] ); ?>"><?php echo esc_html( $card['link_label'] ); ?></a></p>
			</div>
		</article>
<?php } ?>
	</div>
<?php } else { ?>
	<section class="ceam-fun-empty">
		<h2><?php esc_html_e( 'Nothing here at the moment', 'cosplay-event-attendees-manager' ); ?></h2>
		<p><?php esc_html_e( 'Nothing in For Fun is switched on at the moment. Please check back later.', 'cosplay-event-attendees-manager' ); ?></p>
	</section>
<?php } ?>
	<footer class="ceam-fun-footer">
		<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Cosplay Allstars home', 'cosplay-event-attendees-manager' ); ?></a></p>
	</footer>
</main>
</body>
</html>
		<?php
		exit;
	}

}
