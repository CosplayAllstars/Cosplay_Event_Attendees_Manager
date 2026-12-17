<?php
/**
 * Happy Birthday shout outs (0.77.0).
 *
 * Simon's choice, 15 December 2026: members only, opt
 * in. The birthdate field promised that other members
 * would never see it, so nobody is included from a
 * birthdate alone. A member must deliberately tick
 * "Show a birthday shout out for me" on My Profile, and
 * the tick starts off for everybody, including members
 * whose birthdate arrived in the Peepso port. There is
 * no administrator control for the tick, because the
 * choice is the member's own.
 *
 * On the day itself, and only on that day, a Happy
 * Birthday card appears in the member portal on My
 * Dashboard for a logged in active member or
 * administrator, through the same server gate as the
 * dashboard members panel. Nobody else is sent any
 * birthday data at all. The member celebrated must
 * hold the member role, be active, have ticked the
 * box, have a real birthdate in the past and have an
 * explicit Public or Members only profile, the Our
 * Allstars visibility rule: Private, missing and
 * unknown visibility never appear, whatever the tick
 * says. A card carries display name, the profile
 * headline cosplay and one local photo only. The year,
 * age, full birthdate, email, town and postcode are
 * never shown to members, and the administrators'
 * upcoming list shows the day and month only, even
 * though the Members screen already holds the full
 * birthdate on a member record.
 *
 * There is deliberately no birthday email, no social
 * posting and no scheduled job in this release. The
 * plain WordPress Birthdays screen lists the same
 * opted in members who will actually show, for an
 * administrator to prepare a shout out by hand. The
 * tick is for the members area, so the screen says to
 * ask the member before naming them anywhere public.
 *
 * No database change: the tick is one user meta flag,
 * so account closure and WordPress user deletion,
 * which both end in wp_delete_user(), remove it with
 * the rest of the account. It is not a profile
 * completeness component and does not by itself count
 * as having a CEAM profile.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class CEAM_Birthdays {

	/** User meta: '1' only where the member ticked the box. */
	const OPT_IN_META = 'ceam_birthday_shout_out';

	/** Default-on kill switch for the whole feature. */
	const ENABLED_OPTION = 'ceam_birthday_shout_outs_enabled';

	/** Calendar days on the administrators' upcoming list, today included. */
	const UPCOMING_DAYS_OPTION = 'ceam_birthday_upcoming_days';

	/** Where 29 February is celebrated in a year without one: feb28 or mar1. */
	const LEAP_DAY_OPTION = 'ceam_birthday_leap_day';

	/** The administrators' screen slug. */
	const PAGE_SLUG = 'ceam-birthdays';

	/**
	 * Register the administrators' screen and the portal
	 * no-cache headers (0.77.0).
	 *
	 * There is no shortcode of its own: the card is part
	 * of the existing member portal, so My Dashboard
	 * needs no rebuilding and the same card can never be
	 * placed twice by accident.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu_page' ) );
		add_action( 'template_redirect', array( __CLASS__, 'portal_no_cache' ) );
	}

	/**
	 * Add Birthdays under Event Attendees.
	 *
	 * @return void
	 */
	public static function add_menu_page() {
		CEAM_Admin_Navigation::register_page(
			'ceam-dashboard',
			__( 'Birthdays', 'cosplay-event-attendees-manager' ),
			__( 'Birthdays', 'cosplay-event-attendees-manager' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_admin' )
		);
	}

	/**
	 * Whether birthday shout outs are switched on.
	 *
	 * On by default, which is safe only because every
	 * member's own tick starts off: installing this
	 * release shows nobody. Only a stored 'no' turns the
	 * feature off, hiding the tick box, the dashboard
	 * card and the upcoming list together. Ticks already
	 * recorded stay recorded, so switching it back on
	 * restores the members' own choices.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return 'no' !== get_option( self::ENABLED_OPTION, 'yes' );
	}

	/**
	 * Days on the upcoming list, today included.
	 *
	 * 30 by default, clamped to 1-90. A stored value
	 * that is not a usable number reads back as the
	 * default rather than an empty or year long list.
	 *
	 * @return int
	 */
	public static function upcoming_days() {
		$days = get_option( self::UPCOMING_DAYS_OPTION, 30 );
		if ( ! is_numeric( $days ) || (int) $days < 1 ) {
			return 30;
		}
		return min( 90, (int) $days );
	}

	/**
	 * Sanitise the upcoming window setting.
	 *
	 * The same rule upcoming_days() reads by, so a typed
	 * negative or blank value stores the default rather
	 * than absint() turning -5 into 5 days.
	 *
	 * @param mixed $value Submitted value.
	 * @return int 1-90.
	 */
	public static function sanitize_upcoming_days( $value ) {
		if ( ! is_numeric( $value ) || (int) $value < 1 ) {
			return 30;
		}
		return min( 90, (int) $value );
	}

	/**
	 * Where 29 February is celebrated in a non-leap year.
	 *
	 * 28 February by default. People genuinely divide on
	 * this one, so it is a Settings choice rather than a
	 * rule buried in code, and the member wording under
	 * the tick box follows the saved choice.
	 *
	 * @return string feb28 or mar1.
	 */
	public static function leap_day() {
		return 'mar1' === get_option( self::LEAP_DAY_OPTION, 'feb28' ) ? 'mar1' : 'feb28';
	}

	/**
	 * Sanitise the leap day setting.
	 *
	 * @param mixed $value Submitted value.
	 * @return string feb28 or mar1.
	 */
	public static function sanitize_leap_day( $value ) {
		return 'mar1' === $value ? 'mar1' : 'feb28';
	}

	/**
	 * The leap day rule in member words, for My Profile.
	 *
	 * @return string
	 */
	public static function member_leap_sentence() {
		return 'mar1' === self::leap_day()
			? __( 'A 29 February birthday is celebrated on 1 March in years without a 29 February.', 'cosplay-event-attendees-manager' )
			: __( 'A 29 February birthday is celebrated on 28 February in years without a 29 February.', 'cosplay-event-attendees-manager' );
	}

	/**
	 * Whether one member ticked the box.
	 *
	 * @param int $user_id Member ID.
	 * @return bool
	 */
	public static function opted_in( $user_id ) {
		return '1' === (string) get_user_meta( $user_id, self::OPT_IN_META, true );
	}

	/**
	 * Set or clear one member's own tick.
	 *
	 * Called only from the member's own My Profile save,
	 * after its login and nonce checks. No administrator
	 * screen calls this: an administrator cannot opt a
	 * member in, and unticking is the member's to do.
	 * Off deletes the flag, so "not asked" and "said no"
	 * are the same clean state and neither shows.
	 *
	 * @param int  $user_id Member ID.
	 * @param bool $chosen  Whether the box was ticked.
	 * @return void
	 */
	public static function set_opt_in( $user_id, $chosen ) {
		if ( $chosen ) {
			update_user_meta( $user_id, self::OPT_IN_META, '1' );
		} else {
			delete_user_meta( $user_id, self::OPT_IN_META );
		}
	}

	/**
	 * Whether a stored birthdate may be used at all.
	 *
	 * The profile completeness rule exactly: a strict
	 * Y-m-d value, a real calendar date, and not in the
	 * future. The profile and administrator saves already
	 * refuse anything else, but a value written some
	 * other way is simply never celebrated rather than
	 * guessed at.
	 *
	 * @param string $birthdate Stored value.
	 * @param string $today     Site-local Y-m-d.
	 * @return bool
	 */
	private static function valid_birthdate( $birthdate, $today ) {
		if ( ! is_string( $birthdate ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $birthdate ) ) {
			return false;
		}
		$parts = explode( '-', $birthdate );
		return checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) && $birthdate <= $today;
	}

	/**
	 * The day one birthdate is celebrated in one year.
	 *
	 * The same month and day, with the one exception the
	 * calendar forces: 29 February in a year without one
	 * follows the Settings choice, 28 February by
	 * default or 1 March. In a leap year it is 29
	 * February itself, never both days.
	 *
	 * @param string $birthdate Valid Y-m-d birthdate.
	 * @param int    $year      Celebration year.
	 * @param string $leap      feb28 or mar1.
	 * @return string Y-m-d.
	 */
	private static function celebration_date( $birthdate, $year, $leap ) {
		$month = (int) substr( $birthdate, 5, 2 );
		$day   = (int) substr( $birthdate, 8, 2 );
		if ( 2 === $month && 29 === $day && ! checkdate( 2, 29, (int) $year ) ) {
			return 'mar1' === $leap ? sprintf( '%04d-03-01', $year ) : sprintf( '%04d-02-28', $year );
		}
		return sprintf( '%04d-%02d-%02d', $year, $month, $day );
	}

	/**
	 * The next celebration of one birthdate, today counted.
	 *
	 * This year's day where it has not passed, next
	 * year's where it has, so a January birthday is on a
	 * December upcoming list and a birthday yesterday is
	 * never shown late. There is no catch-up: a card
	 * missed because the feature was off, or the member
	 * ticked the box the day after, waits for next year.
	 *
	 * @param string $birthdate Valid Y-m-d birthdate.
	 * @param string $today     Site-local Y-m-d.
	 * @param string $leap      feb28 or mar1.
	 * @return string Y-m-d.
	 */
	private static function next_celebration( $birthdate, $today, $leap ) {
		$year = (int) substr( $today, 0, 4 );
		$date = self::celebration_date( $birthdate, $year, $leap );
		return $date >= $today ? $date : self::celebration_date( $birthdate, $year + 1, $leap );
	}

	/**
	 * A Y-m-d date moved by whole calendar days.
	 *
	 * Worked out in UTC at midnight on a date with no
	 * time in it, so a daylight saving change inside the
	 * window can never move the last day.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days to add.
	 * @return string Y-m-d.
	 */
	private static function add_days( $date, $days ) {
		$start = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );
		return $start ? $start->modify( '+' . (int) $days . ' days' )->format( 'Y-m-d' ) : $date;
	}

	/**
	 * Every member who may be celebrated in one window.
	 *
	 * One eligibility rule for the dashboard card and the
	 * administrators' list, so the list is always the
	 * members who will actually show and never a wider
	 * one: the member role itself, active, the member's
	 * own tick, a real birthdate in the past, and an
	 * explicit Public or Members only profile with no
	 * default visibility fallback. A pure administrator
	 * without the member role is not a subject, as on Our
	 * Allstars and the dashboard members panel, and a
	 * pending account who ticked the box appears only
	 * once approved and active.
	 *
	 * The birthdate is read here and goes no further:
	 * what leaves this method is the celebration day,
	 * display name, headline cosplay, one local photo
	 * and the profile link. No year of birth, age, email,
	 * town or postcode is returned for a renderer to
	 * print by mistake. Order is celebration day, then
	 * alphabetical by display name, everyone the same
	 * size and no ranking.
	 *
	 * @param int $days Calendar days from today, today included.
	 * @return array Member arrays.
	 */
	private static function members_in_window( $days ) {
		$today = current_time( 'Y-m-d' );
		$last  = self::add_days( $today, max( 1, (int) $days ) - 1 );
		$leap  = self::leap_day();
		$ids   = array_map( 'intval', (array) get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) ) );
		$found = array();
		foreach ( $ids as $user_id ) {
			if ( ! self::opted_in( $user_id ) || CEAM_Members::is_member_inactive( $user_id ) ) {
				continue;
			}
			$visibility = get_user_meta( $user_id, 'ceam_profile_visibility', true );
			if ( ! in_array( $visibility, array( 'public', 'members' ), true ) ) {
				continue;
			}
			$birthdate = trim( (string) get_user_meta( $user_id, 'ceam_birthdate', true ) );
			if ( ! self::valid_birthdate( $birthdate, $today ) ) {
				continue;
			}
			$date = self::next_celebration( $birthdate, $today, $leap );
			if ( $date > $last ) {
				continue;
			}
			$user = get_userdata( $user_id );
			if ( ! $user || '' === trim( (string) $user->display_name ) ) {
				continue;
			}
			$card           = self::card_details( $user_id );
			$found[]        = array(
				'date'      => $date,
				'name'      => trim( (string) $user->display_name ),
				'character' => $card['character'],
				'photo_url' => $card['photo_url'],
				'url'       => CEAM_Member_Portal::get_member_detail_url( $user_id, (string) $user->user_nicename ),
				'_sort_id'  => $user_id,
			);
		}
		usort( $found, array( __CLASS__, 'compare_members' ) );
		foreach ( $found as $index => $member ) {
			unset( $found[ $index ]['_sort_id'] );
		}
		return $found;
	}

	/**
	 * Celebration day, then alphabetical, never by merit.
	 *
	 * @param array $a First member.
	 * @param array $b Second member.
	 * @return int
	 */
	private static function compare_members( $a, $b ) {
		if ( $a['date'] !== $b['date'] ) {
			return $a['date'] < $b['date'] ? -1 : 1;
		}
		$by_name = strcasecmp( $a['name'], $b['name'] );
		if ( 0 !== $by_name ) {
			return $by_name;
		}
		return $a['_sort_id'] < $b['_sort_id'] ? -1 : ( $a['_sort_id'] > $b['_sort_id'] ? 1 : 0 );
	}

	/**
	 * The headline cosplay and one local photo for a card.
	 *
	 * The existing profile headline rule, as Our Allstars
	 * reads it: a valid My Favourite Cosplay, or the only
	 * active character, and no headline at all with
	 * several and no favourite rather than guessing. The
	 * personal name wins where set. The photo goes
	 * through the Our Allstars photo choice, so a member
	 * who asked for their profile photo there is not
	 * shown a different picture here, and it is only ever
	 * their own personal character photo or profile
	 * photo: a catalogue or branded name card image is
	 * never presented as the member, and no Gravatar or
	 * other service is called. The Our Allstars opt out
	 * is not read, because that is a choice about the
	 * thank you page and this tick is its own choice.
	 *
	 * @param int $user_id Member ID.
	 * @return array character and photo_url, either may be ''.
	 */
	private static function card_details( $user_id ) {
		global $wpdb;
		$t          = CEAM_Database::get_table_names();
		$characters = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id, c.character_name, mc.personal_name, mc.personal_image_id FROM {$t['member_characters']} mc
			INNER JOIN {$t['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND c.status = 'active' ORDER BY c.character_name ASC, c.id ASC",
			$user_id
		) );
		$headline     = null;
		$favourite_id = absint( get_user_meta( $user_id, CEAM_Member_Portal::FAVOURITE_CHARACTER_META, true ) );
		foreach ( $characters as $character ) {
			if ( $favourite_id && (int) $character->id === $favourite_id ) {
				$headline = $character;
			}
		}
		if ( ! $headline && 1 === count( $characters ) ) {
			$headline = $characters[0];
		}
		$name           = '';
		$personal_photo = '';
		if ( $headline ) {
			$personal = isset( $headline->personal_name ) ? trim( (string) $headline->personal_name ) : '';
			$name     = '' !== $personal ? $personal : (string) $headline->character_name;
			if ( absint( $headline->personal_image_id ) ) {
				$personal_photo = (string) wp_get_attachment_image_url( absint( $headline->personal_image_id ), 'medium' );
			}
		}
		$profile_photo = '';
		$photo_id      = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) );
		if ( $photo_id ) {
			$profile_photo = (string) wp_get_attachment_image_url( $photo_id, 'medium' );
		}
		return array(
			'character' => $name,
			'photo_url' => CEAM_For_Fun::homage_photo( $personal_photo, $profile_photo, CEAM_For_Fun::photo_preference(), CEAM_For_Fun::homage_profile_photo_chosen( $user_id ) ),
		);
	}

	/**
	 * No copy of the member portal page in a cache.
	 *
	 * The portal was already one member's own page; from
	 * this release it can also carry another member's
	 * birthday, so the page carrying its shortcode is
	 * sent with WordPress no-cache headers before
	 * anything is rendered, the display dashboards'
	 * pattern. Scoped to that page and to the feature
	 * being on, so no other page changes. A host cache
	 * that ignores the headers is outside what code can
	 * promise, which is why the card itself is also never
	 * rendered for a viewer outside the audience.
	 *
	 * @return void
	 */
	public static function portal_no_cache() {
		if ( ! self::enabled() || ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( $post && has_shortcode( (string) $post->post_content, 'ceam_member_portal' ) ) {
			nocache_headers();
		}
	}

	/**
	 * Today's Happy Birthday cards, or nothing at all.
	 *
	 * Called by the member portal, and the audience is
	 * proved again inside this method so no caller can
	 * leak it: switched off, logged out, a pending or
	 * inactive account and anybody else outside the
	 * active member and administrator gate get an empty
	 * string, with no heading, name or count to read.
	 * Nobody celebrating today is the same empty string,
	 * so My Dashboard is unchanged on an ordinary day
	 * and never announces that there is no birthday.
	 *
	 * @return string HTML, or ''.
	 */
	public static function render_today() {
		if ( ! self::enabled() || ! CEAM_Display_Dashboards::viewer_may_see_members() ) {
			return '';
		}
		$members = self::members_in_window( 1 );
		if ( ! $members ) {
			return '';
		}
		$out  = '<section class="ceam-birthdays" aria-label="' . esc_attr__( 'Happy Birthday', 'cosplay-event-attendees-manager' ) . '">';
		$out .= '<h2 class="ceam-title">' . esc_html__( 'Happy Birthday!', 'cosplay-event-attendees-manager' ) . '</h2>';
		$out .= '<ul class="ceam-birthday-list">';
		foreach ( $members as $member ) {
			$out .= '<li class="ceam-birthday-card">';
			if ( '' !== $member['photo_url'] ) {
				$out .= '<img src="' . esc_url( $member['photo_url'] ) . '" alt="" loading="lazy">';
			} else {
				$initial = function_exists( 'mb_substr' ) ? mb_substr( $member['name'], 0, 1 ) : substr( $member['name'], 0, 1 );
				$out    .= '<span class="ceam-birthday-initial" aria-hidden="true">' . esc_html( strtoupper( $initial ) ) . '</span>';
			}
			$out .= '<p class="ceam-birthday-name"><a href="' . esc_url( $member['url'] ) . '">' . esc_html( $member['name'] ) . '</a></p>';
			if ( '' !== $member['character'] ) {
				$out .= '<p class="ceam-birthday-character">' . esc_html( $member['character'] ) . '</p>';
			}
			$out .= '</li>';
		}
		$out .= '</ul></section>';
		return $out;
	}

	/**
	 * The administrators' upcoming list, plain WordPress.
	 *
	 * Read only, administrators only, and the same
	 * eligibility as the dashboard card, so a Private,
	 * inactive or unticked member is not here either and
	 * the list can never become a way round the tick.
	 * Day and month only, with the weekday, and no year
	 * of birth, age, email, town or postcode. Nothing is
	 * posted or emailed from here.
	 *
	 * @return void
	 */
	public static function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Birthdays', 'cosplay-event-attendees-manager' ); ?></h1>
			<?php if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The CEAM database is not ready.', 'cosplay-event-attendees-manager' ) ) ); ?></p></div>
			<?php elseif ( ! self::enabled() ) : ?>
				<p><?php esc_html_e( 'Birthday shout outs are switched off in Settings, so no member is listed here and no card shows on My Dashboard. The ticks members recorded are kept.', 'cosplay-event-attendees-manager' ); ?></p>
			<?php else : ?>
				<?php $days = self::upcoming_days(); ?>
				<?php $members = self::members_in_window( $days ); ?>
				<p><?php echo esc_html( sprintf( /* translators: %d: calendar days, today included. */ __( 'Members who ticked "Show a birthday shout out for me" and will actually show on My Dashboard in the next %d days, today included. Active members with a Public or Members only profile only, so a Private, inactive or unticked member is never here. Day and month only: no year, age or contact details. Nothing is posted or emailed from this screen. The tick is for the members area, so please ask the member first before naming them on social media or anywhere else public.', 'cosplay-event-attendees-manager' ), $days ) ); ?></p>
				<?php if ( ! $members ) : ?>
					<p><?php esc_html_e( 'No opted in birthdays in this window. Every member starts unticked, so this stays empty until members tick the box on My Profile.', 'cosplay-event-attendees-manager' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Day', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Member', 'cosplay-event-attendees-manager' ); ?></th><th><?php esc_html_e( 'Cosplay', 'cosplay-event-attendees-manager' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $members as $member ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'l j F', strtotime( $member['date'] . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) ) ); ?><?php if ( current_time( 'Y-m-d' ) === $member['date'] ) : ?> <strong><?php esc_html_e( '(today)', 'cosplay-event-attendees-manager' ); ?></strong><?php endif; ?></td>
								<td><a href="<?php echo esc_url( $member['url'] ); ?>"><?php echo esc_html( $member['name'] ); ?></a></td>
								<td><?php echo esc_html( $member['character'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
