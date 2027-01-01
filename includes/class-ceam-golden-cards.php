<?php
/**
 * Golden 100% profile cards (0.104.0): the sweep, the
 * generator and the approval flow behind the profile
 * card collection in CEAM_Profile_Cards.
 *
 * The scheme, agreed with Simon on 29 December 2026:
 * from 1 January 2027, every CA Member whose profile
 * stands at 100 percent on the one completeness
 * calculation earns a golden card, generated from their
 * profile (photo, headline character, member since year
 * from their carnival history, group). A daily silent
 * sweep flags members as pending and keeps the flags
 * honest; an administrator runs generation in batches;
 * after each run an email advises
 * hellothere@cosplay-allstars.co.uk that cards are
 * waiting; nothing reaches a member until an
 * administrator approves it. Dropping below 100 percent,
 * or changing the profile image or headline character,
 * archives the live card and flags a regenerate.
 *
 * The card itself is the approved golden design
 * (golden-100-reggie-v3, built by the Python proof
 * script): the fixed artwork ships as a pre-rendered
 * template, and this class composites the member's photo
 * and draws the variable lines with GD, using the same
 * text helpers and size conversion as the event cards
 * in CEAM_Character_Cards, whose proof solved them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Golden_Cards {

	const SCHEME_START = '2027-01-01';
	// The key the 0.103.0 layout test seeded Simon's card
	// under; the rollout keeps it so that card is the
	// same record the sweep and the queues manage.
	const CARD_KEY = 'golden_100';
	const CARD_TITLE = '100% Profile';
	// The card's group line is always the group's own
	// name, for every member (Simon's ruling, 30
	// December 2026), never the member's other groups.
	const GROUP_NAME = 'Cosplay Allstars';
	const APPROVAL_EMAIL = 'hellothere@cosplay-allstars.co.uk';
	const LAST_SWEEP_OPTION = 'ceam_profile_cards_last_sweep';
	const LAST_BATCH_OPTION = 'ceam_profile_cards_last_batch';

	const NAVY = array( 16, 24, 64 );
	const INK = array( 12, 14, 24 );
	const GOLD = array( 245, 197, 35 );

	/* The card's facts for one member */

	/**
	 * Everything the golden card prints for a member, or
	 * null when the member cannot be carded (no user, or
	 * no claimed character at all - the completeness
	 * calculation already guarantees one at 100 percent,
	 * so this is a belt and braces check).
	 *
	 * The headline character follows the profile's own
	 * rule (0.60.1): the member's My Favourite Cosplay
	 * when it is a valid active claim; their only
	 * character when they have exactly one; with several
	 * and no favourite the profile shows no headline, but
	 * a card must name a character, so the card takes
	 * their first claim in the profile's own order
	 * (franchise, then name). The personal name a member
	 * gave their character wins over the catalogue name,
	 * as it does on the profile.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array|null code, member_name, character_name,
	 *                    franchise, image_id, photo_path,
	 *                    member_since, group_name.
	 */
	public static function card_data( $user_id ) {
		$user_id = (int) $user_id;
		$user    = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return null;
		}
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		$rows   = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id, c.character_name, c.franchise, mc.personal_name FROM {$tables['member_characters']} mc
			INNER JOIN {$tables['characters']} c ON c.id = mc.character_id
			WHERE mc.user_id = %d AND c.status = 'active'
			ORDER BY c.franchise, c.character_name",
			$user_id
		) );
		if ( ! $rows ) {
			return null;
		}
		$favourite_id = absint( get_user_meta( $user_id, CEAM_Member_Portal::FAVOURITE_CHARACTER_META, true ) );
		$headline     = null;
		foreach ( $rows as $row ) {
			if ( $favourite_id && (int) $row->id === $favourite_id ) {
				$headline = $row;
				break;
			}
		}
		if ( ! $headline ) {
			// Exactly one character: that one. Several and
			// no favourite: the first in the profile's own
			// order, per the docblock above.
			$headline = $rows[0];
		}
		$member_name = trim( $user->first_name . ' ' . $user->last_name );
		if ( '' === $member_name ) {
			$member_name = $user->display_name;
		}
		$image_id    = absint( get_user_meta( $user_id, 'ceam_profile_image_id', true ) );
		$photo_path  = $image_id ? (string) get_attached_file( $image_id ) : '';
		$history     = CEAM_Archive::member_history( $user_id );
		$since       = $history ? min( array_map( 'intval', array_keys( $history ) ) ) : 0;
		if ( ! $since ) {
			$since = $user->user_registered ? (int) gmdate( 'Y', strtotime( $user->user_registered ) ) : (int) gmdate( 'Y' );
		}
		$group_name = self::GROUP_NAME;
		return array(
			'user_id'         => $user_id,
			'code'            => CEAM_Profile_Cards::card_code( $user_id ),
			'member_name'     => $member_name,
			'character_name'  => '' !== trim( (string) $headline->personal_name ) ? (string) $headline->personal_name : (string) $headline->character_name,
			'character_id'    => (int) $headline->id,
			'franchise'       => (string) $headline->franchise,
			'image_id'        => $image_id,
			'photo_path'      => $photo_path,
			'member_since'    => $since,
			'group_name'      => $group_name,
		);
	}

	/**
	 * The change fingerprint for a card: profile image
	 * and headline character are the two changes the
	 * scheme watches (Simon's rule, 29 December 2026).
	 *
	 * @param array $data From card_data().
	 * @return string
	 */
	public static function snapshot( $data ) {
		return hash( 'sha256', (int) $data['image_id'] . '|' . (int) $data['character_id'] );
	}

	/* The sweep */

	/**
	 * The sweep's decision for one member's live golden
	 * row, kept pure so it can be tested without a
	 * database. $status is the live row's status, or ''
	 * when the member has no live row (archived rows are
	 * history and do not count).
	 *
	 * @param int    $percent       Completeness percent.
	 * @param string $status        Live row status or ''.
	 * @param string $snapshot_row  The live row's snapshot.
	 * @param string $snapshot_now  The member's snapshot now.
	 * @return string flag, clear, archive_and_flag,
	 *                to_pending, adopt or none.
	 */
	public static function decide( $percent, $status, $snapshot_row, $snapshot_now ) {
		if ( (int) $percent < 100 ) {
			if ( 'pending' === $status || 'generated' === $status ) {
				return 'clear';
			}
			if ( 'active' === $status ) {
				return 'archive_and_flag';
			}
			return 'none';
		}
		if ( '' === $status ) {
			return 'flag';
		}
		if ( 'pending' === $status ) {
			return 'none';
		}
		if ( 'generated' === $status ) {
			return $snapshot_row !== $snapshot_now ? 'to_pending' : 'none';
		}
		if ( 'active' === $status ) {
			if ( '' === (string) $snapshot_row ) {
				return 'adopt';
			}
			return $snapshot_row !== $snapshot_now ? 'archive_and_flag' : 'none';
		}
		return 'none';
	}

	/**
	 * The daily reconciliation: every CA Member's golden
	 * flag and live card brought into line with their
	 * current completeness and snapshot. Silent by
	 * design; the admin Profile cards screen shows when
	 * it last ran and what it holds. Does nothing before
	 * the scheme start, 1 January 2027.
	 *
	 * @return array started (bool) and counts by action.
	 */
	public static function sweep() {
		$summary = array( 'started' => false, 'flag' => 0, 'clear' => 0, 'archive_and_flag' => 0, 'to_pending' => 0, 'adopt' => 0 );
		$today   = current_time( 'Y-m-d' );
		if ( $today < self::SCHEME_START ) {
			return $summary;
		}
		$summary['started'] = true;
		$user_ids = get_users( array( 'role' => CEAM_Onboarding::MEMBER_ROLE, 'fields' => 'ID' ) );
		// Administrators who are also members (the founder
		// account among them) carry the member role
		// alongside their own; get_users by role already
		// returns them. Anyone the role query misses is
		// simply never flagged, which fails safe.
		$completeness = CEAM_Member_Portal::get_profile_completeness_for_users( $user_ids );
		foreach ( (array) $user_ids as $user_id ) {
			$user_id = (int) $user_id;
			$percent = isset( $completeness[ $user_id ]['percent'] ) ? (int) $completeness[ $user_id ]['percent'] : 0;
			$row     = CEAM_Profile_Cards::live_golden_row( $user_id );
			$status  = $row ? (string) $row->status : '';
			// The snapshot is only worth reading at 100
			// percent, and card_data needs a character;
			// below 100 the decision never looks at it.
			$snapshot_now = '';
			if ( $percent >= 100 && in_array( $status, array( 'generated', 'active' ), true ) ) {
				$data         = self::card_data( $user_id );
				$snapshot_now = $data ? self::snapshot( $data ) : '';
			}
			$action = self::decide( $percent, $status, $row ? (string) $row->snapshot : '', $snapshot_now );
			if ( 'none' === $action ) {
				continue;
			}
			$summary[ $action ]++;
			self::apply( $action, $user_id, $row, $today );
		}
		update_option( self::LAST_SWEEP_OPTION, current_time( 'mysql' ) );
		return $summary;
	}

	/**
	 * Carry out one sweep decision for one member.
	 *
	 * @param string     $action  From decide().
	 * @param int        $user_id Member.
	 * @param object|null $row    Live golden row, if any.
	 * @param string     $today   Y-m-d.
	 */
	private static function apply( $action, $user_id, $row, $today ) {
		switch ( $action ) {
			case 'flag':
				CEAM_Profile_Cards::insert_pending( $user_id, self::preserved_reached_date( $user_id, $today ) );
				break;
			case 'clear':
				if ( $row ) {
					CEAM_Profile_Cards::delete_row( $row );
				}
				break;
			case 'archive_and_flag':
				if ( $row ) {
					CEAM_Profile_Cards::update_row( (int) $row->id, array( 'status' => 'archived' ) );
					CEAM_Profile_Cards::insert_pending( $user_id, '' !== (string) $row->reached_date ? (string) $row->reached_date : $today );
				}
				break;
			case 'to_pending':
				if ( $row ) {
					CEAM_Profile_Cards::delete_row_files( $row );
					CEAM_Profile_Cards::update_row( (int) $row->id, array( 'status' => 'pending', 'file_name' => '', 'snapshot' => '', 'generated_at' => null ) );
				}
				break;
			case 'adopt':
				if ( $row ) {
					$data = self::card_data( $user_id );
					CEAM_Profile_Cards::update_row( (int) $row->id, array(
						'snapshot'     => $data ? self::snapshot( $data ) : '',
						'reached_date' => '' !== (string) $row->reached_date ? (string) $row->reached_date : ( (string) $row->issued_date ?: $today ),
					) );
				}
				break;
		}
	}

	/**
	 * The reached date a new flag carries: the date the
	 * member first reached 100 percent, preserved from
	 * an archived golden row when there is one (a
	 * regenerated card keeps the original date), else
	 * today.
	 *
	 * @param int    $user_id Member.
	 * @param string $today   Y-m-d.
	 * @return string
	 */
	private static function preserved_reached_date( $user_id, $today ) {
		global $wpdb;
		$table = CEAM_Database::get_table_names()['profile_cards'];
		$date  = $wpdb->get_var( $wpdb->prepare( "SELECT reached_date FROM {$table} WHERE user_id = %d AND card_key = %s AND reached_date IS NOT NULL ORDER BY id ASC LIMIT 1", $user_id, self::CARD_KEY ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from the plugin's own map.
		return $date ? (string) $date : $today;
	}

	/* Generation */

	/** Whether this host can generate cards at all. */
	public static function gd_available() {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' ) && function_exists( 'imagecreatefrompng' );
	}

	/**
	 * Generate every pending golden card, build the
	 * contact sheet and send the approval email. Cards
	 * land as "generated": visible to administrators,
	 * released to members only on approval.
	 *
	 * @return array generated (names), failed (name => reason).
	 */
	public static function generate_pending() {
		$result = array( 'generated' => array(), 'failed' => array() );
		if ( ! self::gd_available() ) {
			$result['failed']['_'] = __( 'This host has no GD image library, so cards cannot be generated here.', 'cosplay-event-attendees-manager' );
			return $result;
		}
		$assets = self::assets();
		if ( ! $assets ) {
			$result['failed']['_'] = __( 'The card template assets could not be prepared.', 'cosplay-event-attendees-manager' );
			return $result;
		}
		foreach ( CEAM_Profile_Cards::rows_by_status( 'pending', self::CARD_KEY ) as $row ) {
			$user_id = (int) $row->user_id;
			$user    = get_userdata( $user_id );
			$label   = $user ? $user->display_name : 'User ' . $user_id;
			$data    = self::card_data( $user_id );
			if ( ! $data ) {
				$result['failed'][ $label ] = __( 'No card data (member or character missing).', 'cosplay-event-attendees-manager' );
				continue;
			}
			if ( '' === $data['photo_path'] || ! is_readable( $data['photo_path'] ) ) {
				$result['failed'][ $label ] = __( 'The profile photo could not be read.', 'cosplay-event-attendees-manager' );
				continue;
			}
			$png = self::render_png( $data, $assets );
			if ( ! $png ) {
				$result['failed'][ $label ] = __( 'The card image could not be drawn.', 'cosplay-event-attendees-manager' );
				continue;
			}
			if ( ! CEAM_Profile_Cards::save_generated_card( $row, $png, self::snapshot( $data ) ) ) {
				$result['failed'][ $label ] = __( 'The card file could not be saved.', 'cosplay-event-attendees-manager' );
				continue;
			}
			$result['generated'][] = $data['member_name'] . ' (' . $data['code'] . ')';
		}
		if ( $result['generated'] ) {
			$contact = self::contact_sheet();
			update_option( self::LAST_BATCH_OPTION, array(
				'at'      => current_time( 'mysql' ),
				'names'   => $result['generated'],
				'contact' => $contact,
			) );
			self::send_approval_email( $result['generated'] );
		}
		return $result;
	}

	/**
	 * The approval email: after each generation run,
	 * advise the group inbox that images are waiting,
	 * with the count and the names. Sent through the
	 * plugin's shared mailer, so it carries the plugin's
	 * own From name and address.
	 *
	 * @param array $names Generated card labels.
	 */
	private static function send_approval_email( $names ) {
		$subject = sprintf( /* translators: %d: number of cards. */ __( 'Golden 100%% Profile cards waiting for approval (%d)', 'cosplay-event-attendees-manager' ), count( $names ) );
		$body    = __( 'New golden 100% Profile cards have been generated and are waiting for approval. Nothing has been released to members yet.', 'cosplay-event-attendees-manager' ) . "\n\n";
		foreach ( $names as $name ) {
			$body .= '- ' . $name . "\n";
		}
		$body .= "\n" . __( 'Check the contact sheet and approve them here:', 'cosplay-event-attendees-manager' ) . "\n" . admin_url( 'admin.php?page=ceam-profile-cards' ) . "\n";
		CEAM_Mail::send( 'golden_cards_approval', self::APPROVAL_EMAIL, 0, $subject, $body );
	}

	/**
	 * A contact sheet of the cards currently waiting for
	 * approval: their thumbnails in a grid with names,
	 * for a human check of photo crops before approval.
	 * Stored in protected storage; only the newest is
	 * kept. Returns the file name, or ''.
	 */
	private static function contact_sheet() {
		$rows = CEAM_Profile_Cards::rows_by_status( 'generated', self::CARD_KEY );
		if ( ! $rows ) {
			return '';
		}
		$dir = CEAM_Profile_Cards::storage_dir();
		if ( ! $dir ) {
			return '';
		}
		$cols   = 4;
		$cell_w = 320;
		$cell_h = 470;
		$lines  = (int) ceil( count( $rows ) / $cols );
		$sheet  = imagecreatetruecolor( $cols * $cell_w, $lines * $cell_h );
		$white  = imagecolorallocate( $sheet, 255, 255, 255 );
		imagefilledrectangle( $sheet, 0, 0, $cols * $cell_w, $lines * $cell_h, $white );
		$ink  = imagecolorallocate( $sheet, 12, 14, 24 );
		$font = self::asset( 'noto-regular.ttf' );
		foreach ( $rows as $i => $row ) {
			$path = $dir . '/' . $row->file_name;
			if ( ! is_readable( $path ) ) {
				continue;
			}
			$card = imagecreatefrompng( $path );
			if ( ! $card ) {
				continue;
			}
			$x = ( $i % $cols ) * $cell_w + 10;
			$y = (int) floor( $i / $cols ) * $cell_h + 10;
			imagecopyresampled( $sheet, $card, $x, $y, 0, 0, 300, 420, imagesx( $card ), imagesy( $card ) );
			imagedestroy( $card );
			$user = get_userdata( (int) $row->user_id );
			$text = ( $user ? $user->display_name : 'User ' . (int) $row->user_id ) . ' - ' . $row->card_code;
			if ( $font ) {
				imagettftext( $sheet, 11, 0, $x, $y + 445, $ink, $font, $text );
			}
		}
		$previous = get_option( self::LAST_BATCH_OPTION, array() );
		if ( ! empty( $previous['contact'] ) ) {
			@unlink( $dir . '/' . $previous['contact'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- superseded contact sheet.
		}
		$name = 'contact-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 6, false ) . '.png';
		imagepng( $sheet, $dir . '/' . $name );
		imagedestroy( $sheet );
		return $name;
	}

	/* Rendering */

	/**
	 * Materialise one bundled asset into protected
	 * storage (the event cards' pattern: the GitHub
	 * route is UTF-8 only, so images and fonts ship as
	 * base64 text and are hash checked on every use).
	 *
	 * @param string $name Asset file name.
	 * @return string Path or ''.
	 */
	private static function asset( $name ) {
		$dir = CEAM_Profile_Cards::storage_dir();
		if ( ! $dir ) {
			return '';
		}
		$assets = $dir . '/assets';
		if ( ! is_dir( $assets ) ) {
			wp_mkdir_p( $assets );
		}
		$source  = CEAM_PATH . 'assets/cards/' . $name . '.b64';
		$target  = $assets . '/' . $name;
		$encoded = is_readable( $source ) ? file_get_contents( $source ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled plugin asset.
		if ( false === $encoded ) {
			return '';
		}
		$data = base64_decode( $encoded, true );
		if ( false === $data || '' === $data ) {
			return '';
		}
		if ( ! is_readable( $target ) || hash_file( 'sha256', $target ) !== hash( 'sha256', $data ) ) {
			$tmp = $target . '.tmp-' . wp_generate_password( 8, false );
			if ( false === file_put_contents( $tmp, $data ) || ! rename( $tmp, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.rename_rename -- atomic asset write.
				@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary file cleanup.
				return '';
			}
		}
		return $target;
	}

	/** Every asset the renderer needs, or null. */
	private static function assets() {
		$assets = array();
		foreach ( array( 'base' => 'golden-template-base.png', 'sparkle' => 'golden-sparkle-overlay.png', 'frame' => 'golden-frame-overlay.png', 'seal' => 'golden-seal.png', 'bangers' => 'bangers.ttf', 'noto_xb' => 'noto-extrabold.ttf', 'noto' => 'noto-regular.ttf' ) as $key => $name ) {
			$path = self::asset( $name );
			if ( ! $path ) {
				return null;
			}
			$assets[ $key ] = $path;
		}
		return $assets;
	}

	/**
	 * Draw one golden card. Pure GD over the data array,
	 * the member's photo and the materialised assets, so
	 * the harness can render a card without WordPress.
	 * Geometry from the approved Python proof
	 * (build_golden_100.py): 750 x 1050, photo window
	 * 48,152 to 702,634, the crop centred across with
	 * its focal point a third of the way down the
	 * photo since 0.105.3 (top anchored in 0.105.2;
	 * a (0.5, 0.48) focal crop in the proof),
	 * the seal centred on (628, 545).
	 *
	 * @param array $data   From card_data().
	 * @param array $assets From assets().
	 * @return string|false PNG binary.
	 */
	public static function render_png( $data, $assets ) {
		$im = imagecreatefrompng( $assets['base'] );
		if ( ! $im ) {
			return false;
		}
		// Photo: cover-crop into the window, as the proof.
		$raw = is_readable( $data['photo_path'] ) ? file_get_contents( $data['photo_path'] ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- member's own uploaded photo.
		$src = false !== $raw ? imagecreatefromstring( $raw ) : false;
		if ( $src ) {
			$tw = 654; $th = 482;
			$sw = imagesx( $src ); $sh = imagesy( $src );
			$scale = max( $tw / $sw, $th / $sh );
			$nw = (int) round( $sw * $scale ); $nh = (int) round( $sh * $scale );
			$resized = imagecreatetruecolor( $nw, $nh );
			imagecopyresampled( $resized, $src, 0, 0, 0, 0, $nw, $nh, $sw, $sh );
			imagedestroy( $src );
			$cx = min( max( 0, (int) round( $nw * 0.5 - $tw / 2 ) ), $nw - $tw );
			// Focal point a third of the way down since
			// 0.105.3. The proof's centred crop (0.48)
			// cut the top of the head off portrait
			// photos in the first batch, and 0.105.2's
			// pure top anchor overcorrected for very
			// tall photos: Kevmorris's Jack Sparrow
			// photo (1520x3256) sat at the bottom of
			// the window with its shoulders cropped.
			// At 0.30 a tall photo frames head and
			// shoulders, and a photo whose scaled
			// height is near the window height clamps
			// to the top exactly as in 0.105.2, so
			// head-at-the-top photos are unchanged.
			$cy = min( max( 0, (int) round( $nh * 0.30 - $th / 2 ) ), $nh - $th );
			imagecopy( $im, $resized, 48, 152, $cx, $cy, $tw, $th );
			imagedestroy( $resized );
		}
		foreach ( array( 'sparkle' => array( 48, 152, 654, 482 ), 'frame' => array( 0, 0, 750, 1050 ) ) as $layer => $box ) {
			$overlay = imagecreatefrompng( $assets[ $layer ] );
			if ( $overlay ) {
				imagealphablending( $im, true );
				// Copy each overlay at its own size and
				// place: asking imagecopy for a larger
				// rectangle than the source paints the
				// overflow black on this GD build (found
				// by the 0.104.0 harness render).
				imagecopy( $im, $overlay, $box[0], $box[1], 0, 0, $box[2], $box[3] );
				imagedestroy( $overlay );
			}
		}
		$seal = imagecreatefrompng( $assets['seal'] );
		if ( $seal ) {
			imagealphablending( $im, true );
			imagecopyresampled( $im, $seal, 566, 483, 0, 0, 124, 124, imagesx( $seal ), imagesy( $seal ) );
			imagedestroy( $seal );
		}
		// Franchise pill: gold, centred on the photo's
		// bottom edge, sized to its text as in the proof.
		$franchise = self::upper( $data['franchise'] );
		if ( '' !== $franchise ) {
			$size = self::fit_size( $franchise, $assets['noto_xb'], 24, 470, 14 );
			$w    = self::text_width( $size, $assets['noto_xb'], $franchise ) + 52;
			$x    = (int) round( ( 750 - $w ) / 2 );
			self::panel( $im, array( $x, 612, $x + $w, 658 ), self::GOLD, 23, 3 );
			self::draw_text( $im, 375, 620, $franchise, $size, $assets['noto_xb'], self::NAVY, 'centre' );
		}
		// Header character name. The bundled weights are
		// Noto Regular and ExtraBold; the proof's Bold
		// field values and Black card code are drawn in
		// ExtraBold, the nearest bundled weight.
		self::draw_box( $im, 58, 43, self::upper( $data['character_name'] ), 54, $assets['bangers'], self::GOLD, 'left', 498, 24, true );
		self::draw_box( $im, 68, 838, $data['member_name'], 21, $assets['noto_xb'], self::NAVY, 'left', 310, 12 );
		self::draw_text( $im, 400, 838, (string) $data['member_since'], 21, $assets['noto_xb'], self::NAVY );
		self::draw_box( $im, 400, 900, $data['group_name'], 21, $assets['noto_xb'], self::NAVY, 'left', 286, 12 );
		self::draw_text( $im, 58, 968, $data['code'], 24, $assets['noto_xb'], self::GOLD );
		ob_start();
		imagepng( $im );
		$png = ob_get_clean();
		imagedestroy( $im );
		return $png ? $png : false;
	}

	/* GD text helpers: the event cards' proven set. */

	private static function colour( $im, $rgb, $alpha = 0 ) {
		return imagecolorallocatealpha( $im, $rgb[0], $rgb[1], $rgb[2], $alpha );
	}

	private static function rounded_fill( $im, $x0, $y0, $x1, $y1, $r, $colour ) {
		imagefilledrectangle( $im, $x0 + $r, $y0, $x1 - $r, $y1, $colour );
		imagefilledrectangle( $im, $x0, $y0 + $r, $x1, $y1 - $r, $colour );
		foreach ( array( array( $x0 + $r, $y0 + $r ), array( $x1 - $r, $y0 + $r ), array( $x0 + $r, $y1 - $r ), array( $x1 - $r, $y1 - $r ) ) as $c ) {
			imagefilledellipse( $im, $c[0], $c[1], $r * 2, $r * 2, $colour );
		}
	}

	private static function panel( $im, $box, $fill, $r = 20, $width = 4 ) {
		list( $x0, $y0, $x1, $y1 ) = $box;
		self::rounded_fill( $im, $x0 + 5, $y0 + 6, $x1 + 5, $y1 + 6, $r, self::colour( $im, array( 0, 0, 0 ), 82 ) );
		self::rounded_fill( $im, $x0, $y0, $x1, $y1, $r, self::colour( $im, self::INK ) );
		self::rounded_fill( $im, $x0 + $width, $y0 + $width, $x1 - $width, $y1 - $width, max( 2, $r - $width ), self::colour( $im, $fill ) );
	}

	// Design sizes are Pillow pixels; GD takes points at
	// 96 dpi. The event cards' 0.52.0 lesson, applied
	// identically here so measurement and drawing agree.
	private static function gd_size( $pixels ) {
		return $pixels * 72 / 96;
	}

	private static function text_width( $size, $font, $text ) {
		$b = imagettfbbox( self::gd_size( $size ), 0, $font, $text );
		return $b ? (int) ceil( $b[2] - $b[0] ) : 0;
	}

	private static function fit_size( $text, $font, $start, $max, $floor ) {
		$size = $start;
		while ( $size > $floor && self::text_width( $size, $font, $text ) > $max ) {
			$size--;
		}
		while ( $size > 10 && self::text_width( $size, $font, $text ) > $max ) {
			$size--;
		}
		return $size;
	}

	private static function clip_text( $text, $size, $font, $max ) {
		while ( $text && self::text_width( $size, $font, $text ) > $max ) {
			$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, -1, 'UTF-8' ) : substr( $text, 0, -1 );
			if ( self::text_width( $size, $font, $text . '…' ) <= $max ) {
				return $text . '…';
			}
		}
		return $text;
	}

	private static function draw_text( $im, $x, $y, $text, $size, $font, $rgb, $align = 'left', $stroke = false ) {
		$b = imagettfbbox( self::gd_size( $size ), 0, $font, $text );
		if ( ! $b ) {
			return;
		}
		$w = $b[2] - $b[0];
		if ( 'centre' === $align ) {
			$x -= $w / 2;
		} elseif ( 'right' === $align ) {
			$x -= $w;
		}
		$x        = (int) round( $x - $b[0] );
		$baseline = (int) round( $y - $b[7] );
		if ( $stroke ) {
			$black = self::colour( $im, self::INK );
			foreach ( array( array( -1, 0 ), array( 1, 0 ), array( 0, -1 ), array( 0, 1 ) ) as $o ) {
				imagettftext( $im, self::gd_size( $size ), 0, $x + $o[0], $baseline + $o[1], $black, $font, $text );
			}
		}
		imagettftext( $im, self::gd_size( $size ), 0, $x, $baseline, self::colour( $im, $rgb ), $font, $text );
	}

	private static function draw_box( $im, $x, $y, $text, $size, $font, $rgb, $align, $max, $floor = 11, $stroke = false ) {
		$size = self::fit_size( $text, $font, $size, $max, $floor );
		self::draw_text( $im, $x, $y, self::clip_text( $text, $size, $font, $max ), $size, $font, $rgb, $align, $stroke );
		return $size;
	}

	private static function upper( $text ) {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $text, 'UTF-8' ) : strtoupper( (string) $text );
	}
}
