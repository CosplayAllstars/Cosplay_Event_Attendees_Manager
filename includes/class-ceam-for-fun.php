<?php
/**
 * For Fun pages (0.71.0).
 *
 * Eight plugin served pages under the For Fun hub, plus
 * the breadcrumb trail every plugin served page carries
 * because these pages sit outside Astra and would
 * otherwise be a dead end. The display gate in
 * CEAM_Display_Dashboards owns routing, refusals, the
 * database check and the one visit counting point, and
 * hands a proved feature slug here.
 *
 * Privacy shape. The games and generators work logged
 * out, need no account and store nothing on the server.
 * Carnival Bingo alone keeps its card and taps in the
 * visitor's own browser local storage, said plainly on
 * the page with a clear reset. Catalogue pages read
 * active master catalogue rows only, never a member,
 * a personal photo or an admin note. Countdown Share
 * Cards read dated public upcoming events through the
 * display class, so a planned event can never gain an
 * invented date or countdown. Since 0.73.0 every
 * downloadable or printed card carries the real site
 * logo where WordPress holds one, the website and the
 * motto, and copied words carry the website too. Our Allstars is the
 * one page with member data and its audience is proved
 * inside its data method: Public profiles in public,
 * Members only added only for a logged in active CEAM
 * member or administrator, Private, missing, unknown,
 * inactive and opted out profiles never, with no admin
 * override.
 *
 * All artwork is original coded SVG or canvas code. No
 * official logo, still or character artwork, and no
 * binary picture to upload. Type is Rajdhani and Barlow
 * from Google Fonts, both SIL Open Font License, the
 * pages' one external dependency, recorded in the
 * Admin Help. No sound at all.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CEAM_For_Fun {

	/** User-meta flag: the member unticked Show me on Our Allstars. */
	const HOMAGE_OPT_OUT_META = 'ceam_homage_opt_out';

	/** User-meta flag: use this member's profile photo on Our Allstars. */
	const HOMAGE_PROFILE_PHOTO_META = 'ceam_homage_use_profile_photo';

	/** Option: homage photo preference. */
	const PHOTO_PREFERENCE_OPTION = 'ceam_homage_photo_preference';

	/** Option: logo address override for downloadable cards. */
	const LOGO_URL_OPTION = 'ceam_for_fun_logo_url';

	/**
	 * Every For Fun feature, in hub order.
	 *
	 * The slug is the route name, the query form value and
	 * the visit counter key, so the three can never drift.
	 * Every slug fits the counter column that already
	 * exists, which is why this release needs no database
	 * change.
	 *
	 * @return array Slug to feature definition.
	 */
	public static function features() {
		return array(
			'random-cosplay-challenge' => array(
				'title'       => __( 'Random Cosplay Challenge', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Spin the wheel for a character from the Cosplay Allstars catalogue, a budget and a twist, then copy or download your challenge card.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Spin the wheel', 'cosplay-event-attendees-manager' ),
			),
			'which-allstar-are-you'    => array(
				'title'       => __( 'Which Allstar Are You?', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Six parade day questions and one character type at the end. A bit of fun about you, never a real member and never a ranking.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Take the quiz', 'cosplay-event-attendees-manager' ),
			),
			'carnival-bingo'           => array(
				'title'       => __( 'Carnival Bingo', 'cosplay-event-attendees-manager' ),
				'description' => __( 'A phone bingo card for parade day. Spot a trooper, a dinosaur and a spotter with water, and tap them off as you go.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Play bingo', 'cosplay-event-attendees-manager' ),
			),
			'character-memory-game'    => array(
				'title'       => __( 'Character Memory Game', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Turn the cards and match the pairs, using character pictures from the Cosplay Allstars catalogue.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Match the pairs', 'cosplay-event-attendees-manager' ),
			),
			'reggie-says'              => array(
				'title'       => __( 'Reggie Says', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Cosplay tips, carnival advice and very serious dinosaur wisdom from Sir Reginald Clawsworth III.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Hear from Reggie', 'cosplay-event-attendees-manager' ),
			),
			'cosplay-name-generator'   => array(
				'title'       => __( 'Cosplay Name Generator', 'cosplay-event-attendees-manager' ),
				'description' => __( 'A heroic name, a team to belong to and a catchphrase to shout, with a card to download and share.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Generate a name', 'cosplay-event-attendees-manager' ),
			),
			'countdown-share-cards'    => array(
				'title'       => __( 'Countdown Share Cards', 'cosplay-event-attendees-manager' ),
				'description' => __( 'Choose any dated Cosplay Allstars event, pick a style and download a branded countdown picture for your socials, from the real events.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Make a card', 'cosplay-event-attendees-manager' ),
			),
			'our-allstars'             => array(
				'title'       => __( 'Our Allstars', 'cosplay-event-attendees-manager' ),
				'description' => __( 'A thank you to the people who make Cosplay Allstars happen, founding members, spotters and everyone, with nobody ranked against anybody else.', 'cosplay-event-attendees-manager' ),
				'link_label'  => __( 'Meet our Allstars', 'cosplay-event-attendees-manager' ),
			),
		);
	}

	/**
	 * The on or off option name for one feature.
	 *
	 * @param string $slug Feature slug.
	 * @return string
	 */
	public static function enabled_option( $slug ) {
		return 'ceam_for_fun_' . str_replace( '-', '_', $slug ) . '_enabled';
	}

	/**
	 * Whether one feature may be served. On by default.
	 *
	 * @param string $slug Feature slug.
	 * @return bool
	 */
	public static function feature_enabled( $slug ) {
		$features = self::features();
		return isset( $features[ $slug ] ) && 'no' !== get_option( self::enabled_option( $slug ), 'yes' );
	}

	/**
	 * Whether at least one feature is switched on.
	 *
	 * @return bool
	 */
	public static function any_feature_enabled() {
		foreach ( array_keys( self::features() ) as $slug ) {
			if ( self::feature_enabled( $slug ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One feature address, pretty or query form.
	 *
	 * Plain permalinks, and a genuine WordPress page at
	 * for-fun/<slug>, get the query form with the same
	 * query var as the hub, the index and every console.
	 * A genuine page wins its own address only.
	 *
	 * @param string $slug Feature slug.
	 * @return string
	 */
	public static function feature_url( $slug ) {
		if ( '' !== get_option( 'permalink_structure' ) && ! get_page_by_path( 'for-fun/' . $slug ) ) {
			return home_url( '/for-fun/' . $slug . '/' );
		}
		return add_query_arg( CEAM_Display_Dashboards::QUERY_VAR, $slug, home_url( '/' ) );
	}

	/**
	 * The homage yes or no settings, grouped in Settings.
	 *
	 * Plausibly changeable choices only, each defaulting
	 * to the proposal recommendation. Visibility, Private
	 * never, inactive excluded, no contact fields, no
	 * private history and no ranking are baked in.
	 *
	 * @return array Option name to label.
	 */
	public static function homage_toggles() {
		return array(
			'ceam_homage_story'         => __( 'Show the group growth story', 'cosplay-event-attendees-manager' ),
			'ceam_homage_founding'      => __( 'Show the founding members section', 'cosplay-event-attendees-manager' ),
			'ceam_homage_spotters'      => __( 'Show the spotters section', 'cosplay-event-attendees-manager' ),
			'ceam_homage_member_since'  => __( 'Show Member since on cards', 'cosplay-event-attendees-manager' ),
			'ceam_homage_awards'        => __( 'Show awards and carnival count on cards', 'cosplay-event-attendees-manager' ),
			'ceam_homage_groups'        => __( 'Show approved cosplay groups on cards', 'cosplay-event-attendees-manager' ),
		);
	}

	/**
	 * Whether one homage toggle is on. On by default.
	 *
	 * @param string $option Option name.
	 * @return bool
	 */
	public static function homage_toggle( $option ) {
		return 'no' !== get_option( $option, 'yes' );
	}

	/**
	 * The editable homage wording, with proposal defaults.
	 *
	 * @return array Option name to label and default text.
	 */
	public static function homage_wording() {
		return array(
			'ceam_homage_opening'  => array(
				'label'   => __( 'Opening wording', 'cosplay-event-attendees-manager' ),
				'default' => __( 'Cosplay Allstars is people giving their time, in costume and out of it. This page says thank you properly, to the founding members, to the spotters, and to everyone who makes it happen. Nobody here is ranked against anybody else.', 'cosplay-event-attendees-manager' ),
			),
			'ceam_homage_founding_text' => array(
				'label'   => __( 'Founding members wording', 'cosplay-event-attendees-manager' ),
				'default' => __( 'It started with three people at Worthing Carnival in 2018. Thank you to the founding members who took that first step, and to everyone who has walked with us since.', 'cosplay-event-attendees-manager' ),
			),
			'ceam_homage_spotters_text' => array(
				'label'   => __( 'Spotters wording', 'cosplay-event-attendees-manager' ),
				'default' => __( 'Our spotters are the unsung heroes. They keep characters safe, hydrated and moving, watch the gaps in the costume, and make the day possible. Thank you.', 'cosplay-event-attendees-manager' ),
			),
		);
	}

	/**
	 * One homage wording value, or its default where blank.
	 *
	 * @param string $option Option name.
	 * @return string
	 */
	public static function homage_text( $option ) {
		$wording = self::homage_wording();
		$value   = trim( (string) get_option( $option, '' ) );
		return '' !== $value ? $value : $wording[ $option ]['default'];
	}

	/**
	 * The homage photo preference, personal first by default.
	 *
	 * @return string personal or profile.
	 */
	public static function photo_preference() {
		return 'profile' === get_option( self::PHOTO_PREFERENCE_OPTION, 'personal' ) ? 'profile' : 'personal';
	}

	/**
	 * Sanitise the photo preference setting.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_photo_preference( $value ) {
		return 'profile' === $value ? 'profile' : 'personal';
	}

	/**
	 * Whether one member chose their profile photo here.
	 *
	 * Off unless the member, or an administrator on the
	 * existing member edit screen, deliberately ticked it,
	 * so adding the choice changes nobody's card.
	 *
	 * @param int $user_id Member ID.
	 * @return bool
	 */
	public static function homage_profile_photo_chosen( $user_id ) {
		return '1' === (string) get_user_meta( $user_id, self::HOMAGE_PROFILE_PHOTO_META, true );
	}

	/**
	 * Set or clear one member's Our Allstars photo choice.
	 *
	 * The member's own My Profile save and the administrator
	 * member edit save both come through here, after their
	 * own capability, nonce and identity checks. This writes
	 * one flag and nothing else: no personal character photo,
	 * favourite, profile photo or global preference changes.
	 *
	 * @param int  $user_id Member ID.
	 * @param bool $chosen  Whether to use the profile photo.
	 * @return void
	 */
	public static function set_homage_profile_photo_choice( $user_id, $chosen ) {
		if ( $chosen ) {
			update_user_meta( $user_id, self::HOMAGE_PROFILE_PHOTO_META, '1' );
		} else {
			delete_user_meta( $user_id, self::HOMAGE_PROFILE_PHOTO_META );
		}
	}

	/**
	 * One Our Allstars photo, under the member's own choice.
	 *
	 * A ticked choice with a real profile photo wins for
	 * that member alone. A ticked choice with no profile
	 * photo falls back to the existing global rule rather
	 * than leaving a blank card, and an unticked member gets
	 * the existing global rule exactly as before. Inclusion
	 * is settled before this is called, so it can never put
	 * a Private, inactive or opted out member on the page.
	 *
	 * @param string $personal_photo Personal headline character photo.
	 * @param string $profile_photo  Profile photo.
	 * @param string $preference     Global personal or profile preference.
	 * @param bool   $use_profile    This member's own choice.
	 * @return string
	 */
	public static function homage_photo( $personal_photo, $profile_photo, $preference, $use_profile ) {
		if ( $use_profile && '' !== $profile_photo ) {
			return $profile_photo;
		}
		return 'profile' === $preference
			? ( '' !== $profile_photo ? $profile_photo : $personal_photo )
			: ( '' !== $personal_photo ? $personal_photo : $profile_photo );
	}

	/**
	 * The real site logo address, or an empty string.
	 *
	 * Simon, 15 December 2026: anything downloadable
	 * carries the Cosplay Allstars logo and website, to
	 * maximise exposure. This is the site's own logo,
	 * never a redrawn imitation. An administrator override
	 * in Settings wins, then the WordPress site logo, then
	 * the theme custom logo Astra sets, then the site icon.
	 * Nothing set anywhere gives an empty string and the
	 * cards fall back to clean words alone.
	 *
	 * @return string
	 */
	public static function logo_url() {
		$override = trim( (string) get_option( self::LOGO_URL_OPTION, '' ) );
		if ( '' !== $override ) {
			return $override;
		}
		foreach ( array( absint( get_option( 'site_logo' ) ), absint( get_theme_mod( 'custom_logo' ) ) ) as $attachment_id ) {
			if ( $attachment_id ) {
				$url = (string) wp_get_attachment_image_url( $attachment_id, 'full' );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return (string) get_site_icon_url( 512 );
	}

	/**
	 * The branding every downloadable card carries.
	 *
	 * The website is read from the site address itself, so
	 * the cards always name the site they came from, and
	 * the motto is the one group facts copy the consoles
	 * and Our Allstars already use.
	 *
	 * @return array Logo, website and motto.
	 */
	public static function brand() {
		$group = CEAM_Display_Dashboards::group_facts();
		$host  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return array(
			'logo_url' => self::logo_url(),
			'website'  => '' !== $host ? $host : home_url( '/' ),
			'home_url' => home_url( '/' ),
			'motto'    => $group['motto'],
		);
	}

	/**
	 * An asset URL versioned by file modification time.
	 *
	 * @param string $relative_path Path inside the plugin.
	 * @return string
	 */
	public static function asset_url( $relative_path ) {
		$mtime = @filemtime( CEAM_PATH . $relative_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a missing file falls back to the plugin version.
		return add_query_arg( 'ver', false !== $mtime ? (string) $mtime : CEAM_VERSION, CEAM_URL . $relative_path );
	}

	/**
	 * The breadcrumb stylesheet link, for every served page.
	 *
	 * @return void
	 */
	public static function breadcrumb_style() {
		echo '<link rel="stylesheet" href="' . esc_url( self::asset_url( 'assets/css/ceam-breadcrumbs.css' ) ) . '">' . "\n";
	}

	/**
	 * Print one breadcrumb trail near the top of a page.
	 *
	 * Simon, 15 December 2026: breadcrumb links back to
	 * the main site near the top of each page built
	 * outside Astra. The trail sits in normal flow above
	 * the page, never fixed or absolute, so it can never
	 * overlap a console header, clock or control at any
	 * width. Home is the main homepage, every other
	 * address follows its own pretty or query form rules,
	 * and a switched off parent keeps its name as plain
	 * text rather than linking to a not available page.
	 * The last item is the current page.
	 *
	 * @param array  $trail   List of label and url pairs.
	 * @param string $variant Page variant for the accent.
	 * @return void
	 */
	public static function breadcrumbs( $trail, $variant ) {
		echo '<nav class="ceam-crumbs ceam-crumbs-' . esc_attr( $variant ) . '" aria-label="' . esc_attr__( 'Breadcrumb', 'cosplay-event-attendees-manager' ) . '"><ol>';
		$last = count( $trail ) - 1;
		foreach ( $trail as $index => $item ) {
			echo '<li>';
			if ( $index > 0 ) {
				echo '<span class="ceam-crumbs-sep" aria-hidden="true">&#8250;</span>';
			}
			if ( $index === $last ) {
				echo '<span class="ceam-crumbs-here" aria-current="page">' . esc_html( $item['label'] ) . '</span>';
			} elseif ( ! empty( $item['url'] ) ) {
				echo '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>';
			} else {
				echo '<span class="ceam-crumbs-plain">' . esc_html( $item['label'] ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ol></nav>' . "\n";
	}

	/**
	 * The shared trail start: Home, then For Fun.
	 *
	 * @return array
	 */
	public static function trail_start() {
		return array(
			array( 'label' => __( 'Home', 'cosplay-event-attendees-manager' ), 'url' => home_url( '/' ) ),
			array( 'label' => __( 'For Fun', 'cosplay-event-attendees-manager' ), 'url' => CEAM_Display_Dashboards::for_fun_enabled() ? CEAM_Display_Dashboards::for_fun_url() : '' ),
		);
	}

	/**
	 * The Dashboards trail item, plain where the index is off.
	 *
	 * @return array
	 */
	public static function dashboards_crumb() {
		return array( 'label' => __( 'Dashboards', 'cosplay-event-attendees-manager' ), 'url' => CEAM_Display_Dashboards::index_enabled() ? CEAM_Display_Dashboards::index_url() : '' );
	}

	/**
	 * Active master catalogue characters for the games.
	 *
	 * Name, franchise and the master picture only. No
	 * member, personal photo, description, admin note,
	 * reserved member or allocation is read, so nothing
	 * about a person can reach a game page. Where pictures
	 * are asked for, a row needs a real local attachment
	 * picture, one card per picture, and the pool is
	 * shuffled here so an alphabetical cap can never make
	 * the same first characters the whole game.
	 *
	 * @param bool $with_images Only rows with a picture.
	 * @return array Character arrays.
	 */
	private static function catalogue( $with_images ) {
		global $wpdb;
		$t    = CEAM_Database::get_table_names();
		// 0.88.0: by default the games draw on the characters
		// our members portray, so the Random Cosplay
		// Challenge does not deal out strangers and the
		// Character Memory Game keeps real pictured
		// characters. The Settings switch (Games use
		// characters nobody portrays yet) returns the whole
		// active catalogue. Claimed is derived from
		// member_characters, as everywhere else.
		$claimed_only = ! CEAM_Character_Picker::games_use_unclaimed();
		$claimed_ids  = $claimed_only ? array_flip( CEAM_Character_Picker::claimed_character_ids() ) : array();
		$rows = (array) $wpdb->get_results( "SELECT id, character_name, franchise, image_attachment_id FROM {$t['characters']} WHERE status = 'active' ORDER BY character_name ASC, id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself and there is no input.
		if ( $claimed_only ) {
			$rows = array_values( array_filter( $rows, function ( $row ) use ( $claimed_ids ) {
				return isset( $claimed_ids[ (int) $row->id ] );
			} ) );
		}
		$out  = array();
		$seen = array();
		foreach ( $rows as $row ) {
			$name = trim( (string) $row->character_name );
			if ( '' === $name ) {
				continue;
			}
			$item = array(
				'name'      => $name,
				'franchise' => trim( (string) $row->franchise ),
			);
			if ( $with_images ) {
				$image_id = absint( $row->image_attachment_id );
				if ( ! $image_id || isset( $seen[ $image_id ] ) ) {
					continue;
				}
				$url = (string) wp_get_attachment_image_url( $image_id, 'ceam-character-square' );
				if ( '' === $url ) {
					continue;
				}
				$seen[ $image_id ] = true;
				$item['image_url'] = $url;
			}
			$out[] = $item;
		}
		if ( $with_images ) {
			shuffle( $out );
			$out = array_slice( $out, 0, 24 );
		}
		return $out;
	}

	/**
	 * Every member Our Allstars may show this viewer.
	 *
	 * The audience is proved again inside this method, so
	 * no caller can leak the members version. Public
	 * profiles always, Members only only where the viewer
	 * is a logged in active CEAM member or administrator
	 * through the same gate as the dashboard members
	 * panel. Private, missing and unknown visibility,
	 * inactive members, accounts without the CEAM member
	 * role and members who unticked Show me on Our
	 * Allstars are all excluded, with no admin override
	 * for an award or anything else. Text only history
	 * names never appear: history is read only as the one
	 * Member since year CEAM already shows on a profile.
	 *
	 * Each card carries display name, one local supplied
	 * photo, the profile headline character, Member since,
	 * award labels, carnival count, approved group names
	 * and the profile link. No email, town, postcode,
	 * phone, biography, private history, registration or
	 * future attendance is read. A catalogue or branded
	 * name card image is never presented as the member,
	 * and no Gravatar or other service is called. Order is
	 * alphabetical by display name, everyone once, the
	 * same card for everybody and no ranking of any kind.
	 *
	 * @return array Member card arrays.
	 */
	private static function homage_members() {
		$allowed = CEAM_Display_Dashboards::viewer_may_see_members() ? array( 'public', 'members' ) : array( 'public' );
		$ids     = array_map( 'intval', (array) get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) ) );
		$types   = CEAM_Awards::get_types();
		$members = array();
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		foreach ( $ids as $user_id ) {
			$visibility = get_user_meta( $user_id, 'ceam_profile_visibility', true );
			if ( ! in_array( $visibility, $allowed, true ) || CEAM_Members::is_member_inactive( $user_id ) || '1' === (string) get_user_meta( $user_id, self::HOMAGE_OPT_OUT_META, true ) ) {
				continue;
			}
			$user = get_userdata( $user_id );
			if ( ! $user || '' === trim( (string) $user->display_name ) ) {
				continue;
			}
			$characters = (array) $wpdb->get_results( $wpdb->prepare(
				"SELECT c.id, c.character_name, mc.personal_name, mc.personal_image_id FROM {$t['member_characters']} mc
				INNER JOIN {$t['characters']} c ON c.id = mc.character_id
				WHERE mc.user_id = %d AND c.status = 'active' ORDER BY c.character_name ASC, c.id ASC",
				$user_id
			) );
			// The existing profile headline rule: a valid
			// favourite, or the only active character, and
			// no headline at all with several and no
			// favourite rather than guessing.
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
			$character_name = '';
			$personal_photo = '';
			if ( $headline ) {
				$personal       = isset( $headline->personal_name ) ? trim( (string) $headline->personal_name ) : '';
				$character_name = '' !== $personal ? $personal : (string) $headline->character_name;
				if ( absint( $headline->personal_image_id ) ) {
					$personal_photo = (string) wp_get_attachment_image_url( absint( $headline->personal_image_id ), 'medium' );
				}
			}
			$profile_photo = '';
			$photo_id      = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) );
			if ( $photo_id ) {
				$profile_photo = (string) wp_get_attachment_image_url( $photo_id, 'medium' );
			}
			$photo = self::homage_photo( $personal_photo, $profile_photo, self::photo_preference(), self::homage_profile_photo_chosen( $user_id ) );
			$award_keys   = CEAM_Awards::get_member_award_keys( $user_id );
			$award_labels = array();
			foreach ( $award_keys as $key ) {
				if ( isset( $types[ $key ]['label'] ) ) {
					$award_labels[] = (string) $types[ $key ]['label'];
				}
			}
			// 0.83.0: Profile Warrior after the manual awards,
			// in this card's existing text label format. The
			// visibility, inactive and opt out checks above have
			// already decided whether this member appears at all.
			if ( CEAM_Awards::has_profile_warrior( $user_id ) ) {
				$award_labels[] = CEAM_Awards::get_profile_warrior()['label'];
			}
			$groups = array();
			foreach ( (array) CEAM_Groups::get_member_groups( $user_id ) as $group ) {
				$groups[] = (string) $group->group_name;
			}
			$members[] = array(
				'name'        => (string) $user->display_name,
				'photo_url'   => $photo,
				'character'   => $character_name,
				'since'       => CEAM_Member_Portal::get_member_since_year( $user ),
				'award_keys'  => $award_keys,
				'awards'      => $award_labels,
				'carnivals'   => CEAM_Awards::get_carnivals_attended( $user_id ),
				'groups'      => $groups,
				'url'         => CEAM_Member_Portal::get_member_detail_url( $user_id, (string) $user->user_nicename ),
				'_sort_id'    => $user_id,
			);
		}
		usort( $members, array( __CLASS__, 'compare_homage_members' ) );
		foreach ( $members as $index => $member ) {
			unset( $members[ $index ]['_sort_id'] );
		}
		return $members;
	}

	/**
	 * Alphabetical by display name, never by merit.
	 *
	 * @param array $a First member.
	 * @param array $b Second member.
	 * @return int
	 */
	private static function compare_homage_members( $a, $b ) {
		$by_name = strcasecmp( $a['name'], $b['name'] );
		if ( 0 !== $by_name ) {
			return $by_name;
		}
		return $a['_sort_id'] < $b['_sort_id'] ? -1 : ( $a['_sort_id'] > $b['_sort_id'] ? 1 : 0 );
	}

	/**
	 * One star polygon for a preview scene.
	 *
	 * @param float  $x      Centre x.
	 * @param float  $y      Centre y.
	 * @param float  $radius Outer radius.
	 * @param string $fill   Colour.
	 * @return string SVG.
	 */
	private static function svg_star( $x, $y, $radius, $fill ) {
		$points = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$r        = 0 === $i % 2 ? $radius : $radius * 0.46;
			$angle    = -M_PI / 2 + $i * M_PI / 5;
			$points[] = round( $x + $r * cos( $angle ), 1 ) . ',' . round( $y + $r * sin( $angle ), 1 );
		}
		return '<polygon points="' . implode( ' ', $points ) . '" fill="' . $fill . '"/>';
	}

	/**
	 * The shared warm room behind every For Fun preview.
	 *
	 * Bunting, confetti, spotlights and a wooden floor in
	 * the hub family, so nine cards read as one set while
	 * each scene in front stays its own. Original coded
	 * SVG: no official logo, still, character artwork,
	 * traced asset or binary screenshot, and no event,
	 * date, count or member fact in any scene.
	 *
	 * @param string $slug Feature slug, for unique IDs.
	 * @param string $top  Wall colour at the top.
	 * @param string $low  Wall colour at the floor.
	 * @return string SVG opening and room.
	 */
	private static function svg_room( $slug, $top, $low ) {
		$colours = array( '#ff7078', '#ffb020', '#2dd4bf', '#7dd3fc', '#f472b6', '#facc15' );
		$out     = '<svg viewBox="0 0 640 360" role="presentation" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs>';
		$out    .= '<linearGradient id="ff-' . $slug . '-wall" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $top . '"/><stop offset="1" stop-color="' . $low . '"/></linearGradient>';
		$out    .= '<linearGradient id="ff-' . $slug . '-floor" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7a4a2e"/><stop offset="1" stop-color="#452716"/></linearGradient>';
		$out    .= '<radialGradient id="ff-' . $slug . '-glow"><stop offset="0" stop-color="#ffffff"/><stop offset=".4" stop-color="#ffe1a0"/><stop offset="1" stop-color="#b4762a"/></radialGradient></defs>';
		$out    .= '<rect x="0" y="0" width="640" height="360" fill="url(#ff-' . $slug . '-wall)"/>';
		for ( $i = 0; $i < 36; $i++ ) {
			$out .= '<circle cx="' . ( 14 + ( $i * 97 ) % 612 ) . '" cy="' . ( 12 + ( $i * 53 ) % 272 ) . '" r="' . ( 1.4 + ( $i % 3 ) * 0.8 ) . '" fill="#ffd9a0" opacity="' . ( 0.18 + ( $i % 4 ) * 0.1 ) . '"/>';
		}
		foreach ( array( 0, 320 ) as $start ) {
			$points = array();
			for ( $i = 0; $i <= 16; $i++ ) {
				$points[] = ( $start + $i * 20 ) . ',' . round( 6 + 44 * sin( $i / 16 * M_PI ), 1 );
			}
			$out .= '<polyline points="' . implode( ' ', $points ) . '" fill="none" stroke="#f5e3c8" stroke-width="2.5"/>';
			for ( $i = 0; $i < 8; $i++ ) {
				$x    = $start + 12 + $i * 40;
				$y    = round( 8 + 42 * sin( ( $i + 0.5 ) / 8 * M_PI ), 1 );
				$out .= '<polygon points="' . $x . ',' . $y . ' ' . ( $x + 26 ) . ',' . $y . ' ' . ( $x + 13 ) . ',' . ( $y + 29 ) . '" fill="' . $colours[ $i % 6 ] . '"/>';
			}
		}
		$out .= '<polygon points="76,64 170,304 16,304" fill="#ffd9a0" opacity=".10"/><polygon points="564,64 624,304 470,304" fill="#ffd9a0" opacity=".10"/>';
		$out .= '<rect x="0" y="302" width="640" height="58" fill="url(#ff-' . $slug . '-floor)"/>';
		foreach ( array( 314, 328, 343 ) as $y ) {
			$out .= '<line x1="0" y1="' . $y . '" x2="640" y2="' . $y . '" stroke="#331c0e" stroke-width="2"/>';
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$x    = 44 + $i * 80;
			$out .= '<line x1="' . $x . '" y1="302" x2="' . ( $x - 18 ) . '" y2="360" stroke="#331c0e" stroke-width="2" opacity=".7"/>';
		}
		for ( $i = 0; $i < 22; $i++ ) {
			$x    = 18 + ( $i * 149 ) % 604;
			$y    = 86 + ( $i * 67 ) % 206;
			$out .= '<rect x="' . $x . '" y="' . $y . '" width="8" height="4" rx="2" fill="' . $colours[ $i % 6 ] . '" transform="rotate(' . ( ( $i * 37 ) % 110 - 55 ) . ' ' . $x . ' ' . $y . ')" opacity=".85"/>';
		}
		return $out;
	}

	/**
	 * One finished original preview scene for a feature.
	 *
	 * Decorative and hidden from screen readers beside a
	 * real heading, description and link. The countdown
	 * scene carries no number or date, so a preview can
	 * never invent the event it points at, and the homage
	 * scene is framed stars rather than invented people.
	 *
	 * @param string $slug Feature slug.
	 * @return void
	 */
	public static function preview( $slug ) {
		$colours = array( '#ff7078', '#ffb020', '#2dd4bf', '#7dd3fc', '#f472b6', '#facc15' );
		$rooms   = array(
			'random-cosplay-challenge' => array( '#4a2440', '#241126' ),
			'which-allstar-are-you'    => array( '#2c2a5e', '#171433' ),
			'carnival-bingo'           => array( '#14504a', '#0b2926' ),
			'character-memory-game'    => array( '#1d3a5f', '#0d1c31' ),
			'reggie-says'              => array( '#4d3520', '#271a0e' ),
			'cosplay-name-generator'   => array( '#5e2438', '#2c111d' ),
			'countdown-share-cards'    => array( '#155e75', '#0b2c3a' ),
			'our-allstars'             => array( '#46306b', '#211538' ),
		);
		if ( ! isset( $rooms[ $slug ] ) ) {
			return;
		}
		$out = self::svg_room( $slug, $rooms[ $slug ][0], $rooms[ $slug ][1] );
		if ( 'random-cosplay-challenge' === $slug ) {
			$out .= '<polygon points="286,318 320,206 354,318" fill="#33202b"/><rect x="252" y="312" width="136" height="12" rx="6" fill="#1d1219"/>';
			for ( $i = 0; $i < 12; $i++ ) {
				$a1 = $i * M_PI / 6;
				$a2 = ( $i + 1 ) * M_PI / 6;
				$out .= '<path d="M320 186 L' . round( 320 + 112 * cos( $a1 ), 1 ) . ' ' . round( 186 + 112 * sin( $a1 ), 1 ) . ' A112 112 0 0 1 ' . round( 320 + 112 * cos( $a2 ), 1 ) . ' ' . round( 186 + 112 * sin( $a2 ), 1 ) . ' Z" fill="' . $colours[ $i % 6 ] . '" stroke="#2a1429" stroke-width="3"/>';
				$mid = $a1 + M_PI / 12;
				$out .= self::svg_star( 320 + 82 * cos( $mid ), 186 + 82 * sin( $mid ), 11, 'rgba(255,255,255,.88)' );
				$out .= '<circle cx="' . round( 320 + 124 * cos( $a1 ), 1 ) . '" cy="' . round( 186 + 124 * sin( $a1 ), 1 ) . '" r="7" fill="url(#ff-' . $slug . '-glow)"/>';
			}
			$out .= '<circle cx="320" cy="186" r="118" fill="none" stroke="#f5e3c8" stroke-width="5"/><circle cx="320" cy="186" r="34" fill="#2a1429" stroke="#ffb020" stroke-width="5"/>';
			$out .= self::svg_star( 320, 186, 20, '#ffb020' );
			$out .= '<polygon points="320,44 300,16 340,16" fill="#ffffff" stroke="#2a1429" stroke-width="3"/><circle cx="320" cy="18" r="8" fill="#ff7078"/>';
		} elseif ( 'which-allstar-are-you' === $slug ) {
			foreach ( array( array( 150, -14, '#ff7078' ), array( 245, -5, '#ffb020' ), array( 340, 5, '#2dd4bf' ), array( 435, 14, '#7dd3fc' ) ) as $card ) {
				$out .= '<g transform="rotate(' . $card[1] . ' ' . ( $card[0] + 52 ) . ' 300)"><rect x="' . $card[0] . '" y="112" width="104" height="188" rx="14" fill="#fff7ea" stroke="' . $card[2] . '" stroke-width="7"/><circle cx="' . ( $card[0] + 52 ) . '" cy="168" r="31" fill="' . $card[2] . '"/>';
				$out .= self::svg_star( $card[0] + 52, 168, 20, '#ffffff' );
				$out .= '<rect x="' . ( $card[0] + 18 ) . '" y="222" width="68" height="9" rx="4" fill="#8a7a68"/><rect x="' . ( $card[0] + 28 ) . '" y="244" width="48" height="8" rx="4" fill="#c2b2a0"/><rect x="' . ( $card[0] + 22 ) . '" y="268" width="60" height="16" rx="8" fill="' . $card[2] . '"/></g>';
			}
			$out .= '<circle cx="320" cy="86" r="42" fill="#facc15" stroke="#ffffff" stroke-width="6"/><text x="320" y="108" text-anchor="middle" font-family="Rajdhani, sans-serif" font-size="62" font-weight="700" fill="#2c2a5e">?</text>';
		} elseif ( 'carnival-bingo' === $slug ) {
			$out .= '<rect x="196" y="66" width="248" height="248" rx="18" fill="#fff7ea" stroke="#ffb020" stroke-width="7"/><rect x="196" y="66" width="248" height="38" rx="18" fill="#14504a"/>';
			$out .= '<text x="320" y="94" text-anchor="middle" font-family="Rajdhani, sans-serif" font-size="25" font-weight="700" letter-spacing="7" fill="#ffffff">BINGO</text>';
			for ( $r = 0; $r < 4; $r++ ) {
				for ( $c = 0; $c < 4; $c++ ) {
					$x = 212 + $c * 56;
					$y = 116 + $r * 47;
					$hit = in_array( $r * 4 + $c, array( 0, 5, 6, 10, 15 ), true );
					$out .= '<rect x="' . $x . '" y="' . $y . '" width="48" height="40" rx="8" fill="' . ( $hit ? '#2dd4bf' : '#e9dfcf' ) . '"/>';
					$out .= $hit ? self::svg_star( $x + 24, $y + 20, 13, '#ffffff' ) : '<circle cx="' . ( $x + 24 ) . '" cy="' . ( $y + 20 ) . '" r="9" fill="' . $colours[ ( $r * 4 + $c ) % 6 ] . '" opacity=".75"/>';
				}
			}
			foreach ( array( array( 132, 286, '#ff7078' ), array( 176, 306, '#7dd3fc' ), array( 486, 300, '#facc15' ), array( 526, 276, '#f472b6' ) ) as $ball ) {
				$out .= '<circle cx="' . $ball[0] . '" cy="' . $ball[1] . '" r="25" fill="' . $ball[2] . '"/><circle cx="' . $ball[0] . '" cy="' . $ball[1] . '" r="14" fill="#ffffff"/>' . self::svg_star( $ball[0], $ball[1], 9, $ball[2] );
			}
		} elseif ( 'character-memory-game' === $slug ) {
			for ( $i = 0; $i < 6; $i++ ) {
				$x = 128 + ( $i % 3 ) * 136;
				$y = 76 + (int) ( $i / 3 ) * 126;
				$open = in_array( $i, array( 1, 4 ), true );
				$out .= '<rect x="' . $x . '" y="' . $y . '" width="112" height="112" rx="14" fill="' . ( $open ? '#fff7ea' : '#274a73' ) . '" stroke="' . $colours[ $i ] . '" stroke-width="6"/>';
				if ( $open ) {
					$out .= '<circle cx="' . ( $x + 56 ) . '" cy="' . ( $y + 50 ) . '" r="30" fill="#facc15"/><circle cx="' . ( $x + 70 ) . '" cy="' . ( $y + 42 ) . '" r="27" fill="#fff7ea"/>';
					$out .= self::svg_star( $x + 78, $y + 76, 11, '#f472b6' );
				} else {
					$out .= '<rect x="' . ( $x + 12 ) . '" y="' . ( $y + 12 ) . '" width="88" height="88" rx="10" fill="none" stroke="rgba(255,255,255,.45)" stroke-width="3" stroke-dasharray="6 7"/>';
					$out .= self::svg_star( $x + 56, $y + 56, 25, $colours[ $i ] );
				}
			}
		} elseif ( 'reggie-says' === $slug ) {
			$out .= '<ellipse cx="320" cy="312" rx="180" ry="14" fill="rgba(0,0,0,.35)"/>';
			$out .= '<rect x="330" y="76" width="236" height="128" rx="28" fill="#fff7ea"/><polygon points="372,204 340,248 420,204" fill="#fff7ea"/>';
			foreach ( array( array( 362, 112, 172 ), array( 362, 140, 132 ), array( 362, 168, 154 ) ) as $line ) {
				$out .= '<rect x="' . $line[0] . '" y="' . $line[1] . '" width="' . $line[2] . '" height="11" rx="5" fill="#8a7a68"/>';
			}
			$out .= self::svg_star( 528, 92, 15, '#ffb020' );
			$out .= '<rect x="150" y="88" width="128" height="142" rx="12" fill="#211a24"/><rect x="150" y="196" width="128" height="26" fill="#8e2f4f"/><rect x="166" y="100" width="20" height="118" rx="10" fill="rgba(255,255,255,.16)"/>';
			$out .= '<ellipse cx="214" cy="238" rx="112" ry="20" fill="#171219"/><ellipse cx="214" cy="232" rx="112" ry="18" fill="#2c2230"/>';
			$out .= '<circle cx="318" cy="258" r="34" fill="rgba(190,230,245,.28)" stroke="#e9c46a" stroke-width="7"/><path d="M344 284 C 386 326 438 300 452 330" fill="none" stroke="#e9c46a" stroke-width="4" stroke-dasharray="2 8" stroke-linecap="round"/>';
			$out .= '<polygon points="196,262 232,262 224,326 214,340 204,326" fill="#f5e3c8"/><polygon points="196,262 214,286 204,326" fill="#e0c8a4"/><circle cx="214" cy="266" r="10" fill="#8e2f4f"/>';
		} elseif ( 'cosplay-name-generator' === $slug ) {
			$out .= '<path d="M320 58 L452 96 V196 C452 262 398 306 320 334 C242 306 188 262 188 196 V96 Z" fill="#7c2440" stroke="#f5e3c8" stroke-width="8"/>';
			$out .= '<path d="M320 78 L432 110 V194 C432 248 386 286 320 312 C254 286 208 248 208 194 V110 Z" fill="#2c2a5e"/>';
			$out .= '<circle cx="320" cy="168" r="66" fill="#facc15"/><circle cx="320" cy="168" r="54" fill="#ffb020"/>';
			$out .= self::svg_star( 320, 168, 44, '#ffffff' );
			$out .= '<path d="M206 252 C 258 228 382 228 434 252 L434 292 C 382 268 258 268 206 292 Z" fill="#fff7ea"/><polygon points="206,252 164,238 178,272 164,306 206,292" fill="#e0c8a4"/><polygon points="434,252 476,238 462,272 476,306 434,292" fill="#e0c8a4"/>';
			$out .= '<rect x="258" y="258" width="124" height="10" rx="5" fill="#8e2f4f"/>';
			foreach ( array( array( 150, 130 ), array( 490, 130 ), array( 176, 210 ), array( 464, 210 ) ) as $star ) {
				$out .= self::svg_star( $star[0], $star[1], 17, '#facc15' );
			}
		} elseif ( 'countdown-share-cards' === $slug ) {
			$out .= '<circle cx="500" cy="104" r="44" fill="url(#ff-' . $slug . '-glow)"/>';
			for ( $i = 0; $i < 12; $i++ ) {
				$a    = $i * M_PI / 6;
				$out .= '<line x1="' . round( 500 + 54 * cos( $a ), 1 ) . '" y1="' . round( 104 + 54 * sin( $a ), 1 ) . '" x2="' . round( 500 + 68 * cos( $a ), 1 ) . '" y2="' . round( 104 + 68 * sin( $a ), 1 ) . '" stroke="#ffe1a0" stroke-width="5" stroke-linecap="round"/>';
			}
			$out .= '<rect x="150" y="86" width="252" height="238" rx="18" fill="#fff7ea" stroke="#0e7490" stroke-width="7"/><path d="M150 104 a18 18 0 0 1 18-18 h216 a18 18 0 0 1 18 18 v38 h-252 Z" fill="#e11d63"/>';
			foreach ( array( 196, 276, 356 ) as $x ) {
				$out .= '<rect x="' . $x . '" y="66" width="12" height="42" rx="6" fill="#334155"/>';
			}
			for ( $r = 0; $r < 4; $r++ ) {
				for ( $c = 0; $c < 7; $c++ ) {
					$x = 176 + $c * 31;
					$y = 168 + $r * 36;
					$out .= ( 2 === $r && 4 === $c )
						? '<circle cx="' . $x . '" cy="' . $y . '" r="15" fill="none" stroke="#e11d63" stroke-width="5"/>' . self::svg_star( $x, $y, 9, '#ffb020' )
						: '<circle cx="' . $x . '" cy="' . $y . '" r="6" fill="#b8c7cf"/>';
				}
			}
			$out .= '<path d="M452 176 h84 M452 318 h84" stroke="#e9c46a" stroke-width="9" stroke-linecap="round"/><path d="M462 180 C462 226 526 226 526 180 M462 314 C462 268 526 268 526 314" fill="rgba(190,230,245,.30)" stroke="#e9c46a" stroke-width="5"/>';
			$out .= '<polygon points="472,196 516,196 494,238" fill="#facc15"/><polygon points="466,314 522,314 494,272" fill="#facc15"/><line x1="494" y1="238" x2="494" y2="286" stroke="#facc15" stroke-width="4"/>';
		} else {
			for ( $i = 0; $i < 6; $i++ ) {
				$x = 112 + ( $i % 3 ) * 148;
				$y = 72 + (int) ( $i / 3 ) * 128;
				$out .= '<rect x="' . $x . '" y="' . $y . '" width="120" height="112" rx="10" fill="#3a2a18" stroke="#e9c46a" stroke-width="6"/><rect x="' . ( $x + 12 ) . '" y="' . ( $y + 12 ) . '" width="96" height="88" rx="6" fill="' . $colours[ $i ] . '" opacity=".88"/>';
				$out .= '<circle cx="' . ( $x + 60 ) . '" cy="' . ( $y + 48 ) . '" r="27" fill="rgba(255,255,255,.92)"/>';
				$out .= self::svg_star( $x + 60, $y + 48, 19, '#46306b' );
				$out .= '<rect x="' . ( $x + 34 ) . '" y="' . ( $y + 84 ) . '" width="52" height="8" rx="4" fill="rgba(255,255,255,.9)"/>';
			}
			$out .= '<polygon points="292,306 320,286 348,306 338,348 320,336 302,348" fill="#e11d63"/><circle cx="320" cy="298" r="24" fill="#facc15" stroke="#ffffff" stroke-width="4"/>';
			$out .= self::svg_star( 320, 298, 15, '#ffffff' );
		}
		echo $out . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- original coded SVG built from fixed colours and numbers above.
	}

	/**
	 * One homage card, the same size for everybody.
	 *
	 * @param array $member Member card data.
	 * @return void
	 */
	private static function homage_card( $member ) {
		echo '<article class="ceam-ff-member">';
		if ( '' !== $member['photo_url'] ) {
			echo '<img src="' . esc_url( $member['photo_url'] ) . '" alt="" loading="lazy">';
		} else {
			$initial = function_exists( 'mb_substr' ) ? mb_substr( $member['name'], 0, 1 ) : substr( $member['name'], 0, 1 );
			echo '<span class="ceam-ff-initial" aria-hidden="true">' . esc_html( strtoupper( $initial ) ) . '</span>';
		}
		echo '<h3><a href="' . esc_url( $member['url'] ) . '">' . esc_html( $member['name'] ) . '</a></h3>';
		if ( '' !== $member['character'] ) {
			echo '<p class="ceam-ff-character">' . esc_html( $member['character'] ) . '</p>';
		}
		if ( self::homage_toggle( 'ceam_homage_member_since' ) && '' !== $member['since'] ) {
			echo '<p class="ceam-ff-since">' . esc_html( sprintf( __( 'Member since %s', 'cosplay-event-attendees-manager' ), $member['since'] ) ) . '</p>';
		}
		if ( self::homage_toggle( 'ceam_homage_awards' ) && $member['awards'] ) {
			echo '<ul class="ceam-ff-awards">';
			foreach ( $member['awards'] as $award ) {
				echo '<li>' . esc_html( $award ) . '</li>';
			}
			echo '</ul>';
		}
		if ( self::homage_toggle( 'ceam_homage_awards' ) && $member['carnivals'] > 0 ) {
			echo '<p class="ceam-ff-carnivals">' . esc_html( sprintf( __( 'Worthing Carnivals Attended: %s', 'cosplay-event-attendees-manager' ), number_format_i18n( $member['carnivals'] ) ) ) . '</p>';
		}
		if ( self::homage_toggle( 'ceam_homage_groups' ) && $member['groups'] ) {
			echo '<p class="ceam-ff-groups">' . esc_html( implode( ', ', $member['groups'] ) ) . '</p>';
		}
		echo '</article>';
	}

	/**
	 * The Our Allstars sections (0.71.0).
	 *
	 * The recommended lean homage: the group story,
	 * founding members and spotters named in their own
	 * sections from their award keys, then every included
	 * member once alphabetically, founding members and
	 * spotters included, because the shout out is extra
	 * thanks and not a separate class. Long Service stays
	 * a badge on the card. The Spotter award is the only
	 * reliable spotter record, so nobody is guessed from
	 * a staff registration. A section with no included
	 * names keeps its thank you wording and announces no
	 * gap, and no count of named people is ever shown.
	 *
	 * @return void
	 */
	private static function render_homage() {
		$members = self::homage_members();
		$group   = CEAM_Display_Dashboards::group_facts();
		echo '<section class="ceam-ff-panel ceam-ff-story"><p>' . esc_html( self::homage_text( 'ceam_homage_opening' ) ) . '</p>';
		if ( self::homage_toggle( 'ceam_homage_story' ) ) {
			echo '<p>' . esc_html( $group['history'] ) . '</p><ol class="ceam-ff-growth">';
			foreach ( $group['growth'] as $point ) {
				echo '<li><strong>' . esc_html( $point['label'] ) . '</strong><span>' . esc_html( $point['year'] ) . '</span></li>';
			}
			echo '</ol><p class="ceam-ff-note">' . esc_html__( 'Parade numbers over the years. Cosplay Allstars started in June 2024.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		echo '</section>';
		$sections = array();
		if ( self::homage_toggle( 'ceam_homage_founding' ) ) {
			$sections[] = array( __( 'Where it began: our founding members', 'cosplay-event-attendees-manager' ), self::homage_text( 'ceam_homage_founding_text' ), CEAM_Awards::FOUNDING_KEY );
		}
		if ( self::homage_toggle( 'ceam_homage_spotters' ) ) {
			$sections[] = array( __( 'The unsung heroes: our spotters', 'cosplay-event-attendees-manager' ), self::homage_text( 'ceam_homage_spotters_text' ), 'spotter' );
		}
		foreach ( $sections as $section ) {
			echo '<section class="ceam-ff-homage-section"><h2>' . esc_html( $section[0] ) . '</h2><p class="ceam-ff-section-text">' . esc_html( $section[1] ) . '</p>';
			$holders = array();
			foreach ( $members as $member ) {
				if ( in_array( $section[2], $member['award_keys'], true ) ) {
					$holders[] = $member;
				}
			}
			if ( $holders ) {
				echo '<div class="ceam-ff-members">';
				foreach ( $holders as $member ) {
					self::homage_card( $member );
				}
				echo '</div>';
			}
			echo '</section>';
		}
		echo '<section class="ceam-ff-homage-section"><h2>' . esc_html__( 'Everyone who makes it happen', 'cosplay-event-attendees-manager' ) . '</h2>';
		if ( $members ) {
			echo '<div class="ceam-ff-members">';
			foreach ( $members as $member ) {
				self::homage_card( $member );
			}
			echo '</div>';
		} else {
			echo '<p class="ceam-ff-section-text">' . esc_html__( 'Member profiles will appear here.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		echo '</section>';
		echo '<section class="ceam-ff-panel"><p>' . esc_html__( 'Thank you to everyone who has taken part over the years, including the people not named on this page. Create. Inspire. Unite.', 'cosplay-event-attendees-manager' ) . '</p></section>';
	}

	/**
	 * Serve one proved For Fun feature page (0.71.0).
	 *
	 * Called only by the display gate, after the slug is
	 * known and switched on, the database is ready and
	 * the visit has been counted under the same rules as
	 * every other page. No-cache headers either way, which
	 * is also what keeps a logged in Our Allstars answer
	 * from ever being handed to a visitor. The games carry
	 * one bundled script and only the data that page
	 * needs. Our Allstars has no JavaScript at all.
	 *
	 * @param string $slug Feature slug the gate proved.
	 * @return void
	 */
	public static function render( $slug ) {
		$features = self::features();
		$feature  = $features[ $slug ];
		$data     = array( 'slug' => $slug, 'brand' => self::brand() );
		if ( 'random-cosplay-challenge' === $slug ) {
			$data['characters'] = self::catalogue( false );
		} elseif ( 'character-memory-game' === $slug ) {
			$data['characters'] = self::catalogue( true );
		} elseif ( 'countdown-share-cards' === $slug ) {
			$countdown = CEAM_Display_Dashboards::countdown_events();
			$data['events'] = $countdown['events'];
			$data['default_index'] = $countdown['default_index'];
		}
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
<title><?php echo esc_html( $feature['title'] . ' - ' . __( 'Cosplay Allstars', 'cosplay-event-attendees-manager' ) ); ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Rajdhani:wght@600;700&amp;family=Barlow:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo esc_url( self::asset_url( 'assets/css/ceam-for-fun-pages.css' ) ); ?>">
<?php self::breadcrumb_style(); ?>
</head>
<body>
<?php
		$trail   = self::trail_start();
		$trail[] = array( 'label' => $feature['title'], 'url' => '' );
		self::breadcrumbs( $trail, $slug );
?>
<main class="ceam-ff ceam-ff-<?php echo esc_attr( $slug ); ?>">
	<header class="ceam-ff-header">
		<div class="ceam-ff-hero"><?php self::preview( $slug ); ?></div>
		<p class="ceam-ff-brand"><?php esc_html_e( 'Cosplay Allstars - For Fun', 'cosplay-event-attendees-manager' ); ?></p>
		<h1><?php echo esc_html( $feature['title'] ); ?></h1>
		<p class="ceam-ff-intro"><?php echo esc_html( $feature['description'] ); ?></p>
	</header>
<?php if ( 'our-allstars' === $slug ) { ?>
<?php self::render_homage(); ?>
<?php } else { ?>
	<div id="ceam-ff-app"></div>
	<noscript><section class="ceam-ff-panel"><p><?php esc_html_e( 'This page needs JavaScript switched on in your browser to play. Nothing is sent to the site and no account is needed.', 'cosplay-event-attendees-manager' ); ?></p></section></noscript>
<?php if ( 'carnival-bingo' === $slug ) { ?>
	<p class="ceam-ff-privacy"><?php esc_html_e( 'Your bingo card and taps are kept only in this browser on this device, so they survive a refresh on parade day. They are never sent to Cosplay Allstars, there is no account and no cookie, and Reset card clears them.', 'cosplay-event-attendees-manager' ); ?></p>
<?php } elseif ( 'countdown-share-cards' === $slug ) { ?>
	<p class="ceam-ff-privacy"><?php esc_html_e( 'Every date comes from a real dated Cosplay Allstars event. Planned events with no exact date, drafts and events that have finished are never offered, so no countdown is ever invented.', 'cosplay-event-attendees-manager' ); ?></p>
<?php } else { ?>
	<p class="ceam-ff-privacy"><?php esc_html_e( 'Just for fun, in your browser. No account, and nothing you do here is sent to or stored by Cosplay Allstars.', 'cosplay-event-attendees-manager' ); ?></p>
<?php } ?>
<?php } ?>
	<footer class="ceam-ff-footer"><p><?php esc_html_e( 'CREATE. INSPIRE. UNITE.', 'cosplay-event-attendees-manager' ); ?></p></footer>
</main>
<?php if ( 'our-allstars' !== $slug ) { ?>
<script type="application/json" id="ceam-ff-data"><?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with every HTML hex flag above. ?></script>
<script src="<?php echo esc_url( self::asset_url( 'assets/js/ceam-for-fun.js' ) ); ?>"></script>
<?php } ?>
</body>
</html>
		<?php
		exit;
	}
}
