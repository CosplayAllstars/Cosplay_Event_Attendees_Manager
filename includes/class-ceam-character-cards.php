<?php
/**
 * Character-card automation (0.52.0).
 *
 * Template A, approved by the owner: a 750 x 1050 PNG card
 * front generated in GD from a confirmed registration, with
 * shared Photo Pose and Carnival Spirit moves. Cards are off
 * per event by default and only the Worthing pattern - a
 * Sunday start and the following Monday end - is supported,
 * because the CA card IDs are defined for Sunday and Monday
 * and inventing IDs for other shapes would be guesswork.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Character_Cards {

	const BATCH = 20;

	public function init() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_post_ceam_card_file', array( $this, 'serve_file' ) );
		add_action( 'admin_post_ceam_cards_generate', array( $this, 'generate_batch' ) );
		add_action( 'admin_post_ceam_cards_crop', array( $this, 'save_crop' ) );
		add_action( 'admin_post_ceam_cards_export', array( $this, 'export_zip' ) );
	}

	public function add_menu_page() {
		CEAM_Admin_Navigation::register_page( 'ceam-dashboard', __( 'Character cards', 'cosplay-event-attendees-manager' ), __( 'Character cards', 'cosplay-event-attendees-manager' ), 'manage_options', 'ceam-character-cards', array( $this, 'render_admin' ) );
	}

	/**
	 * The one supported shape: Sunday to the following Monday.
	 *
	 * @param string $start Start date.
	 * @param string $end End date.
	 * @return bool
	 */
	public static function supported_dates( $start, $end ) {
		if ( ! $start || ! $end ) {
			return false;
		}
		$s = DateTime::createFromFormat( '!Y-m-d', (string) $start );
		$e = DateTime::createFromFormat( '!Y-m-d', (string) $end );
		if ( ! $s || ! $e || $s->format( 'Y-m-d' ) !== (string) $start || $e->format( 'Y-m-d' ) !== (string) $end ) {
			return false;
		}
		$next = clone $s;
		$next->modify( '+1 day' );
		return '0' === $s->format( 'w' ) && $next->format( 'Y-m-d' ) === $e->format( 'Y-m-d' );
	}

	public static function event_enabled( $event ) {
		return $event && ! empty( $event->character_cards_enabled ) && self::supported_dates( $event->start_date, $event->end_date );
	}

	private static function get_event( $event_id ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['events']} WHERE id = %d", (int) $event_id ) );
	}

	/* Storage */

	public static function storage_dir() {
		$uploads = wp_upload_dir();
		if ( empty( $uploads['basedir'] ) ) {
			return '';
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'ceam-character-cards';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( is_dir( $dir ) ) {
			$guards = array(
				'index.html' => '',
				'.htaccess'  => "Require all denied\nDeny from all\n",
				'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?><configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
			);
			foreach ( $guards as $name => $contents ) {
				if ( ! file_exists( $dir . '/' . $name ) ) {
					@file_put_contents( $dir . '/' . $name, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- guard files in the plugin storage directory.
				}
			}
		}
		return is_dir( $dir ) ? $dir : '';
	}

	/**
	 * Decode a bundled base64 asset once. The GitHub push
	 * route is UTF-8 only, so fonts and the background ship
	 * as base64 text and are materialised in protected
	 * storage, checked by hash on every use.
	 *
	 * @param string $name Asset file name.
	 * @return string Path or ''.
	 */
	private static function asset( $name ) {
		$dir = self::storage_dir();
		if ( ! $dir ) {
			return '';
		}
		$assets = $dir . '/assets';
		if ( ! is_dir( $assets ) ) {
			wp_mkdir_p( $assets );
		}
		$source = CEAM_PATH . 'assets/cards/' . $name . '.b64';
		$target = $assets . '/' . $name;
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

	/* Reconciliation */

	private static function photo_info( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return null;
		}
		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! is_readable( $path ) ) {
			return null;
		}
		$size = @getimagesize( $path );
		if ( ! $size || ! in_array( (int) $size[2], array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ), true ) ) {
			return null;
		}
		$w = (int) $size[0];
		$h = (int) $size[1];
		// Orientation 5-8 swaps the displayed dimensions.
		if ( IMAGETYPE_JPEG === (int) $size[2] && function_exists( 'exif_read_data' ) ) {
			$exif = @exif_read_data( $path );
			if ( ! empty( $exif['Orientation'] ) && (int) $exif['Orientation'] >= 5 ) {
				$swap = $w;
				$w = $h;
				$h = $swap;
			}
		}
		return array( 'id' => $attachment_id, 'path' => $path, 'w' => $w, 'h' => $h, 'type' => (int) $size[2], 'mtime' => (int) filemtime( $path ), 'bytes' => (int) filesize( $path ) );
	}

	private static function desired_cards( $event ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.id registration_id, r.user_id, da.allocation_date, da.character_id,
					c.character_name, c.franchise, mc.personal_name, mc.personal_bio, mc.personal_image_id
				FROM {$t['registrations']} r
				JOIN {$t['daily_allocations']} da ON da.registration_id = r.id AND da.event_id = r.event_id AND da.status = 'active' AND da.allocation_date IN (%s,%s)
				JOIN {$t['characters']} c ON c.id = da.character_id
				LEFT JOIN {$t['member_characters']} mc ON mc.user_id = r.user_id AND mc.character_id = da.character_id
				WHERE r.event_id = %d AND r.status = 'confirmed' AND r.attendee_role = 'character'
				ORDER BY r.user_id, da.allocation_date",
				$event->start_date,
				$event->end_date,
				(int) $event->id
			)
		);
		$costume = array();
		$photos = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT rs.registration_id, s.slot_date, rs.costume_image_id FROM {$t['registration_slots']} rs
				JOIN {$t['slots']} s ON s.id = rs.slot_id
				JOIN {$t['registrations']} r ON r.id = rs.registration_id
				WHERE r.event_id = %d AND rs.status = 'attending' AND rs.costume_image_id > 0
				ORDER BY s.sort_order, s.id",
				(int) $event->id
			)
		);
		foreach ( (array) $photos as $photo ) {
			$key = (int) $photo->registration_id . '|' . $photo->slot_date;
			if ( ! isset( $costume[ $key ] ) && self::photo_info( $photo->costume_image_id ) ) {
				$costume[ $key ] = (int) $photo->costume_image_id;
			}
		}
		$by_registration = array();
		foreach ( (array) $rows as $row ) {
			$by_registration[ (int) $row->registration_id ][ $row->allocation_date ] = $row;
		}
		$desired = array();
		foreach ( $by_registration as $registration_id => $days ) {
			$sunday = isset( $days[ $event->start_date ] ) ? $days[ $event->start_date ] : null;
			$monday = isset( $days[ $event->end_date ] ) ? $days[ $event->end_date ] : null;
			$specs = array();
			if ( $sunday && $monday && (int) $sunday->character_id === (int) $monday->character_id ) {
				$specs[] = array( $sunday, 'both', '', array( $event->start_date, $event->end_date ), $event->start_date );
			} else {
				if ( $sunday ) {
					$specs[] = array( $sunday, 'sunday', 'S', array( $event->start_date ), $event->start_date );
				}
				if ( $monday ) {
					$specs[] = array( $monday, 'monday', 'M', array( $event->end_date ), $event->end_date );
				}
			}
			foreach ( $specs as $spec ) {
				list( $row, $day_key, $suffix, $dates, $photo_date ) = $spec;
				$user = get_userdata( (int) $row->user_id );
				if ( ! $user ) {
					continue;
				}
				$photo_id = isset( $costume[ $registration_id . '|' . $photo_date ] ) ? $costume[ $registration_id . '|' . $photo_date ] : 0;
				if ( ! $photo_id && self::photo_info( $row->personal_image_id ) ) {
					$photo_id = (int) $row->personal_image_id;
				}
				$info = $photo_id ? self::photo_info( $photo_id ) : null;
				$readiness = 'missing';
				$warning = $info ? '' : CEAM_Faults::tag( 'CEAM-CARD-003', __( 'No real member photo yet.', 'cosplay-event-attendees-manager' ) );
				if ( $info ) {
					$scale = max( 654 / max( 1, $info['w'] ), 482 / max( 1, $info['h'] ) );
					if ( $scale > 3.5 ) {
						$warning = CEAM_Faults::tag( 'CEAM-CARD-004', __( 'Photo is too small to print.', 'cosplay-event-attendees-manager' ) );
						$info = null;
						$photo_id = 0;
					} elseif ( $scale > 1 ) {
						$readiness = 'low_res';
						$warning = CEAM_Faults::tag( 'CEAM-CARD-005', __( 'Low resolution for the card frame; it will print, but a larger photo would be sharper.', 'cosplay-event-attendees-manager' ) );
					} else {
						$readiness = 'ready';
					}
				}
				$data = array(
					'event_id' => (int) $event->id,
					'registration_id' => $registration_id,
					'user_id' => (int) $row->user_id,
					'character_id' => (int) $row->character_id,
					'card_id' => 'CA' . str_pad( (string) (int) $row->user_id, 3, '0', STR_PAD_LEFT ) . $suffix,
					'day_key' => $day_key,
					'allocation_dates' => implode( ',', $dates ),
					'source_attachment_id' => $photo_id,
					'readiness' => $readiness,
					'warning' => $warning,
					'text' => array(
						'name' => trim( (string) $row->personal_name ) ? trim( (string) $row->personal_name ) : (string) $row->character_name,
						'member' => $user->display_name,
						'franchise' => trim( (string) $row->franchise ) ? trim( (string) $row->franchise ) : 'Cosplay Allstars',
						'bio' => trim( wp_strip_all_tags( (string) $row->personal_bio ) ),
						'event' => (string) $event->title,
					),
					'photo' => $info ? array( $info['id'], $info['mtime'], $info['bytes'], $info['w'], $info['h'] ) : array(),
				);
				$data['identity'] = implode( '|', array( $registration_id, $data['card_id'], $data['character_id'], $data['day_key'], $data['allocation_dates'] ) );
				$desired[ $data['identity'] ] = $data;
			}
		}
		return $desired;
	}

	private static function fingerprint( $data, $crop ) {
		return hash( 'sha256', wp_json_encode( array( 'v' => 3, 'data' => $data, 'crop' => $crop ) ) );
	}

	/**
	 * Reconcile stored cards with current allocations.
	 * Metadata only; rendering is batched or on demand.
	 *
	 * @param int $event_id Event ID.
	 * @return array Active card rows with a desired property.
	 */
	public static function reconcile( $event_id ) {
		global $wpdb;
		$event = self::get_event( $event_id );
		if ( ! self::event_enabled( $event ) ) {
			return array();
		}
		$t = CEAM_Database::get_table_names();
		$lock = 'ceam_cards_' . (int) $event_id;
		$got = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) );
		if ( 1 !== $got ) {
			return array();
		}
		try {
			$desired = self::desired_cards( $event );
			$existing = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['character_cards']} WHERE event_id = %d AND status = 'active'", (int) $event_id ) );
			$by_identity = array();
			$predecessors = array();
			$now = current_time( 'mysql' );
			foreach ( (array) $existing as $row ) {
				$identity = implode( '|', array( (int) $row->registration_id, $row->card_id, (int) $row->character_id, $row->day_key, $row->allocation_dates ) );
				// Same registration, character, day and dates under an
				// older card ID (CA0181 before 0.52.1): the row is
				// superseded below, but its admin crop carries over.
				$same_card = implode( '|', array( (int) $row->registration_id, (int) $row->character_id, $row->day_key, $row->allocation_dates ) );
				if ( ! isset( $predecessors[ $same_card ] ) ) {
					$predecessors[ $same_card ] = $row;
				}
				if ( isset( $desired[ $identity ] ) && ! isset( $by_identity[ $identity ] ) ) {
					$by_identity[ $identity ] = $row;
				} else {
					$wpdb->update( $t['character_cards'], array( 'status' => 'superseded', 'superseded_at' => $now, 'updated_at' => $now ), array( 'id' => (int) $row->id ) );
				}
			}
			foreach ( $desired as $identity => $data ) {
				$row = isset( $by_identity[ $identity ] ) ? $by_identity[ $identity ] : null;
				if ( ! $row ) {
					$same_card = implode( '|', array( $data['registration_id'], $data['character_id'], $data['day_key'], $data['allocation_dates'] ) );
					$row = isset( $predecessors[ $same_card ] ) && isset( $desired[ $identity ] ) && ! in_array( $predecessors[ $same_card ], $by_identity, true ) ? $predecessors[ $same_card ] : null;
					// Crop source only: a new row is still inserted,
					// so the old ID stays superseded, never revived.
					$crop = $row ? array( (int) $row->focal_x, (int) $row->focal_y, (int) $row->zoom ) : array( 50, 35, 100 );
					$row = null;
				} else {
					$crop = array( (int) $row->focal_x, (int) $row->focal_y, (int) $row->zoom );
				}
				$fields = array(
					'event_id' => $data['event_id'], 'registration_id' => $data['registration_id'],
					'user_id' => $data['user_id'], 'character_id' => $data['character_id'],
					'card_id' => $data['card_id'], 'day_key' => $data['day_key'],
					'allocation_dates' => $data['allocation_dates'], 'source_attachment_id' => $data['source_attachment_id'],
					'status' => 'active', 'readiness' => $data['readiness'], 'warning' => $data['warning'],
					'fingerprint' => self::fingerprint( $data, $crop ), 'updated_at' => $now,
				);
				if ( $row ) {
					$wpdb->update( $t['character_cards'], $fields, array( 'id' => (int) $row->id ) );
				} else {
					$fields['focal_x'] = $crop[0];
					$fields['focal_y'] = $crop[1];
					$fields['zoom'] = $crop[2];
					$fields['file_name'] = wp_generate_password( 32, false ) . '.png';
					$fields['created_at'] = $now;
					$wpdb->insert( $t['character_cards'], $fields );
				}
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t['character_cards']} WHERE event_id = %d AND status = 'active' ORDER BY card_id, id", (int) $event_id ) );
			foreach ( (array) $rows as $row ) {
				$identity = implode( '|', array( (int) $row->registration_id, $row->card_id, (int) $row->character_id, $row->day_key, $row->allocation_dates ) );
				$row->desired = isset( $desired[ $identity ] ) ? $desired[ $identity ] : null;
			}
			return (array) $rows;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function file_path( $row ) {
		$dir = self::storage_dir();
		return $dir && ! empty( $row->file_name ) ? $dir . '/' . basename( (string) $row->file_name ) : '';
	}

	private static function is_current( $row ) {
		$path = self::file_path( $row );
		return $path && is_readable( $path ) && ! empty( $row->generated_fingerprint ) && $row->generated_fingerprint === $row->fingerprint;
	}

	/* Rendering: template A coordinates from the proof */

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

	private static function rounded_outline( $im, $x0, $y0, $x1, $y1, $r, $colour, $width ) {
		imagesetthickness( $im, $width );
		imageline( $im, $x0 + $r, $y0, $x1 - $r, $y0, $colour );
		imageline( $im, $x0 + $r, $y1, $x1 - $r, $y1, $colour );
		imageline( $im, $x0, $y0 + $r, $x0, $y1 - $r, $colour );
		imageline( $im, $x1, $y0 + $r, $x1, $y1 - $r, $colour );
		imagearc( $im, $x0 + $r, $y0 + $r, $r * 2, $r * 2, 180, 270, $colour );
		imagearc( $im, $x1 - $r, $y0 + $r, $r * 2, $r * 2, 270, 0, $colour );
		imagearc( $im, $x1 - $r, $y1 - $r, $r * 2, $r * 2, 0, 90, $colour );
		imagearc( $im, $x0 + $r, $y1 - $r, $r * 2, $r * 2, 90, 180, $colour );
		imagesetthickness( $im, 1 );
	}

	private static function panel( $im, $box, $fill, $r = 20, $width = 4 ) {
		list( $x0, $y0, $x1, $y1 ) = $box;
		self::rounded_fill( $im, $x0 + 5, $y0 + 6, $x1 + 5, $y1 + 6, $r, self::colour( $im, array( 0, 0, 0 ), 82 ) );
		self::rounded_fill( $im, $x0, $y0, $x1, $y1, $r, self::colour( $im, array( 12, 14, 24 ) ) );
		self::rounded_fill( $im, $x0 + $width, $y0 + $width, $x1 - $width, $y1 - $width, max( 2, $r - $width ), self::colour( $im, $fill ) );
	}

	// Template A sizes are design pixels from the Pillow proof.
	// GD takes points at 96 dpi, so passing them straight through
	// rendered every unfitted line a third larger - the clipped
	// HP 100 and Carnival Spirit seen live in 0.52.0. Convert
	// once, here, so measurement and drawing always agree.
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
		// Never clip an important name: below the design floor
		// it keeps shrinking, and the card warning says so.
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
		$x = (int) round( $x - $b[0] );
		$baseline = (int) round( $y - $b[7] );
		if ( $stroke ) {
			$black = self::colour( $im, array( 12, 14, 24 ) );
			foreach ( array( array( -1, 0 ), array( 1, 0 ), array( 0, -1 ), array( 0, 1 ) ) as $o ) {
				imagettftext( $im, self::gd_size( $size ), 0, $x + $o[0], $baseline + $o[1], $black, $font, $text );
			}
		}
		imagettftext( $im, self::gd_size( $size ), 0, $x, $baseline, self::colour( $im, $rgb ), $font, $text );
	}

	// Every line on the card goes through a safe box: shrink by
	// GD's own bounding box first, clip with an ellipsis only if
	// even the smallest size will not fit. Nothing is drawn at a
	// fixed size on trust.
	private static function draw_box( $im, $x, $y, $text, $size, $font, $rgb, $align, $max, $floor = 11, $stroke = false ) {
		$size = self::fit_size( $text, $font, $size, $max, $floor );
		self::draw_text( $im, $x, $y, self::clip_text( $text, $size, $font, $max ), $size, $font, $rgb, $align, $stroke );
		return $size;
	}

	private static function upper( $text ) {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( (string) $text, 'UTF-8' ) : strtoupper( (string) $text );
	}

	private static function wrap_text( $text, $size, $font, $max, $max_lines ) {
		$words = preg_split( '/\s+/u', trim( (string) $text ) );
		$lines = array();
		$current = '';
		foreach ( (array) $words as $word ) {
			$word = self::clip_text( $word, $size, $font, $max );
			$trial = trim( $current . ' ' . $word );
			if ( self::text_width( $size, $font, $trial ) <= $max ) {
				$current = $trial;
			} else {
				if ( '' !== $current ) {
					$lines[] = $current;
				}
				$current = $word;
			}
		}
		if ( '' !== $current ) {
			$lines[] = $current;
		}
		if ( count( $lines ) > $max_lines ) {
			$lines = array_slice( $lines, 0, $max_lines );
			$last = $lines[ $max_lines - 1 ];
			while ( $last && self::text_width( $size, $font, $last . '…' ) > $max ) {
				$pos = strrpos( $last, ' ' );
				$last = false === $pos ? '' : substr( $last, 0, $pos );
			}
			$lines[ $max_lines - 1 ] = $last . '…';
		}
		return $lines;
	}

	private static function load_photo( $info ) {
		$path = $info['path'];
		$temporary = '';
		// Imagick, where the host has it, orients and bounds a
		// huge upload before GD ever sees it. It is not assumed.
		if ( class_exists( 'Imagick' ) ) {
			try {
				$magick = new Imagick();
				$magick->readImage( $path );
				$magick->setIteratorIndex( 0 );
				if ( method_exists( $magick, 'autoOrient' ) ) {
					$magick->autoOrient();
				}
				$magick->setImageBackgroundColor( 'white' );
				$magick = $magick->mergeImageLayers( Imagick::LAYERMETHOD_FLATTEN );
				if ( $magick->getImageWidth() > 2400 || $magick->getImageHeight() > 2400 ) {
					$magick->thumbnailImage( 2400, 2400, true );
				}
				$magick->setImageFormat( 'jpeg' );
				$magick->setImageCompressionQuality( 92 );
				$temporary = wp_tempnam( 'ceam-card' );
				$magick->writeImage( $temporary );
				$magick->clear();
				$path = $temporary;
				$info['type'] = IMAGETYPE_JPEG;
			} catch ( Exception $e ) {
				$path = $info['path'];
				$temporary = '';
			}
		}
		$size = @getimagesize( $path );
		if ( ! $size || (int) $size[0] * (int) $size[1] > 45000000 ) {
			if ( $temporary ) {
				@unlink( $temporary ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary image cleanup.
			}
			return false;
		}
		$im = false;
		if ( IMAGETYPE_JPEG === (int) $size[2] ) {
			$im = @imagecreatefromjpeg( $path );
		} elseif ( IMAGETYPE_PNG === (int) $size[2] ) {
			$im = @imagecreatefrompng( $path );
		} elseif ( IMAGETYPE_WEBP === (int) $size[2] && function_exists( 'imagecreatefromwebp' ) ) {
			$im = @imagecreatefromwebp( $path );
		}
		if ( $im && ! $temporary && IMAGETYPE_JPEG === (int) $size[2] && function_exists( 'exif_read_data' ) ) {
			$exif = @exif_read_data( $path );
			$orientation = ! empty( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
			$angles = array( 3 => 180, 6 => -90, 8 => 90 );
			if ( isset( $angles[ $orientation ] ) ) {
				$rotated = imagerotate( $im, $angles[ $orientation ], 0 );
				if ( $rotated ) {
					imagedestroy( $im );
					$im = $rotated;
				}
			}
			if ( in_array( $orientation, array( 2, 4, 5, 7 ), true ) && function_exists( 'imageflip' ) ) {
				imageflip( $im, in_array( $orientation, array( 4, 5 ), true ) ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL );
			}
		}
		if ( $temporary ) {
			@unlink( $temporary ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary image cleanup.
		}
		if ( ! $im ) {
			return false;
		}
		// Flatten transparency on white.
		$flat = imagecreatetruecolor( imagesx( $im ), imagesy( $im ) );
		imagefilledrectangle( $flat, 0, 0, imagesx( $im ), imagesy( $im ), self::colour( $flat, array( 255, 255, 255 ) ) );
		imagecopy( $flat, $im, 0, 0, 0, 0, imagesx( $im ), imagesy( $im ) );
		imagedestroy( $im );
		return $flat;
	}

	private static function star( $im, $cx, $cy, $r, $rgb ) {
		$points = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$a = -M_PI / 2 + $i * M_PI / 5;
			$rr = 0 === $i % 2 ? $r : $r * 0.45;
			$points[] = (int) round( $cx + $rr * cos( $a ) );
			$points[] = (int) round( $cy + $rr * sin( $a ) );
		}
		imagefilledpolygon( $im, $points, 10, self::colour( $im, $rgb ) );
		imagesetthickness( $im, 2 );
		imagepolygon( $im, $points, 10, self::colour( $im, array( 12, 14, 24 ) ) );
		imagesetthickness( $im, 1 );
	}

	public static function render_card( $row ) {
		global $wpdb;
		if ( empty( $row->desired ) || 'missing' === $row->readiness || ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagettftext' ) ) {
			return false;
		}
		$background = self::asset( 'background.jpg' );
		$bang = self::asset( 'bangers.ttf' );
		$regular = self::asset( 'noto-regular.ttf' );
		$extra = self::asset( 'noto-extrabold.ttf' );
		$info = self::photo_info( $row->source_attachment_id );
		if ( ! $background || ! $bang || ! $regular || ! $extra || ! $info ) {
			return false;
		}
		$card = @imagecreatefromjpeg( $background );
		$photo = self::load_photo( $info );
		if ( ! $card || ! $photo ) {
			return false;
		}
		imagealphablending( $card, true );
		$navy = array( 16, 24, 64 );
		$black = array( 12, 14, 24 );
		$blue = array( 6, 133, 227 );
		$pink = array( 234, 79, 177 );
		$yellow = array( 251, 224, 6 );
		$cream = array( 255, 250, 232 );
		$white = array( 255, 255, 255 );
		$grey = array( 70, 74, 92 );
		self::rounded_outline( $card, 7, 7, 742, 1042, 34, self::colour( $card, array( 245, 197, 35 ) ), 14 );
		self::rounded_outline( $card, 17, 17, 732, 1032, 27, self::colour( $card, $black ), 3 );
		$text = $row->desired['text'];
		$warnings = array();
		if ( ! empty( $row->warning ) ) {
			$warnings[] = $row->warning;
		}
		// Header.
		self::panel( $card, array( 36, 34, 714, 132 ), $navy, 20 );
		$name = self::upper( $text['name'] );
		$size = self::fit_size( $name, $bang, 54, 498, 24 );
		if ( $size < 24 ) {
			$warnings[] = CEAM_Faults::tag( 'CEAM-CARD-006', __( 'Character name is very long and was shrunk below the design size.', 'cosplay-event-attendees-manager' ) );
		}
		self::draw_box( $card, 58, 43, $name, $size, $bang, $yellow, 'left', 498, 10, true );
		$member = self::upper( 'COSPLAYER  •  ' . $text['member'] );
		self::draw_box( $card, 60, 101, $member, 18, $extra, $white, 'left', 500, 12 );
		self::rounded_fill( $card, 580, 52, 696, 114, 16, self::colour( $card, $black ) );
		self::rounded_fill( $card, 583, 55, 693, 111, 14, self::colour( $card, $yellow ) );
		// Reserved box inside the yellow pill (583 to 693).
		self::draw_box( $card, 638, 60, 'HP 100', 42, $bang, $navy, 'centre', 92, 20 );
		// Photo, 654 x 482 at 48,152, cover crop with crop controls.
		self::panel( $card, array( 40, 144, 710, 642 ), $white, 22, 4 );
		$fw = 654;
		$fh = 482;
		$zoom = max( 100, min( 300, (int) $row->zoom ) ) / 100;
		$scale = max( $fw / imagesx( $photo ), $fh / imagesy( $photo ) ) * $zoom;
		$nw = max( $fw, (int) round( imagesx( $photo ) * $scale ) );
		$nh = max( $fh, (int) round( imagesy( $photo ) * $scale ) );
		$resized = imagecreatetruecolor( $nw, $nh );
		imagecopyresampled( $resized, $photo, 0, 0, 0, 0, $nw, $nh, imagesx( $photo ), imagesy( $photo ) );
		imagedestroy( $photo );
		$x = (int) min( max( 0, round( $nw * max( 0, min( 100, (int) $row->focal_x ) ) / 100 - $fw / 2 ) ), $nw - $fw );
		$y = (int) min( max( 0, round( $nh * max( 0, min( 100, (int) $row->focal_y ) ) / 100 - $fh / 2 ) ), $nh - $fh );
		$crop = imagecreatetruecolor( $fw, $fh );
		imagealphablending( $crop, false );
		imagesavealpha( $crop, true );
		imagefilledrectangle( $crop, 0, 0, $fw, $fh, imagecolorallocatealpha( $crop, 0, 0, 0, 127 ) );
		imagealphablending( $crop, true );
		imagecopy( $crop, $resized, 0, 0, $x, $y, $fw, $fh );
		imagedestroy( $resized );
		// Round only the four corner squares.
		imagealphablending( $crop, false );
		$clear = imagecolorallocatealpha( $crop, 0, 0, 0, 127 );
		for ( $cy = 0; $cy < 16; $cy++ ) {
			for ( $cx = 0; $cx < 16; $cx++ ) {
				if ( ( 16 - $cx ) * ( 16 - $cx ) + ( 16 - $cy ) * ( 16 - $cy ) > 256 ) {
					imagesetpixel( $crop, $cx, $cy, $clear );
					imagesetpixel( $crop, $fw - 1 - $cx, $cy, $clear );
					imagesetpixel( $crop, $cx, $fh - 1 - $cy, $clear );
					imagesetpixel( $crop, $fw - 1 - $cx, $fh - 1 - $cy, $clear );
				}
			}
		}
		imagecopy( $card, $crop, 48, 152, 0, 0, $fw, $fh );
		imagedestroy( $crop );
		self::rounded_outline( $card, 48, 152, 702, 634, 16, self::colour( $card, $black ), 2 );
		// Franchise pill.
		$franchise = self::upper( $text['franchise'] );
		$fsize = self::fit_size( $franchise, $extra, 24, 470, 14 );
		$w = self::text_width( $fsize, $extra, $franchise ) + 52;
		$x = (int) ( ( 750 - $w ) / 2 );
		self::panel( $card, array( $x, 612, $x + $w, 658 ), $pink, 23, 3 );
		self::draw_box( $card, 375, 622, $franchise, $fsize, $extra, $white, 'centre', 470, 10 );
		// Moves and bio.
		self::panel( $card, array( 40, 672, 710, 942 ), $cream, 20, 4 );
		$moves = array(
			array( 'PHOTO POSE', '30', 'Always ready to stop, smile and make someone’s day.', $blue ),
			array( 'CARNIVAL SPIRIT', '50', 'Brings the crowd together in true Cosplay Allstars style.', $pink ),
		);
		$y = 690;
		foreach ( $moves as $move ) {
			self::star( $card, 76, $y + 20, 17, $move[3] );
			self::star( $card, 112, $y + 20, 17, $yellow );
			self::draw_box( $card, 142, $y, $move[0], 36, $bang, $navy, 'left', 440, 18 );
			self::draw_box( $card, 684, $y - 2, $move[1], 42, $bang, $navy, 'right', 80, 20 );
			self::draw_box( $card, 68, $y + 43, $move[2], 19, $regular, $grey, 'left', 612, 12 );
			$y += 82;
			if ( 'PHOTO POSE' === $move[0] ) {
				imagesetthickness( $card, 2 );
				imageline( $card, 66, $y - 8, 684, $y - 8, self::colour( $card, array( 190, 190, 200 ) ) );
				imagesetthickness( $card, 1 );
			}
		}
		$bio = $text['bio'] ? $text['bio'] : 'Create. Inspire. Unite. One of the Cosplay Allstars bringing characters to life.';
		imagesetthickness( $card, 2 );
		imageline( $card, 66, 846, 684, 846, self::colour( $card, array( 190, 190, 200 ) ) );
		imagesetthickness( $card, 1 );
		foreach ( self::wrap_text( $bio, 19, $regular, 612, 3 ) as $i => $line ) {
			self::draw_box( $card, 375, 856 + $i * 24, $line, 19, $regular, $navy, 'centre', 612, 12 );
		}
		// Footer.
		self::panel( $card, array( 36, 956, 714, 1016 ), $navy, 16, 3 );
		// Three non-overlapping boxes: ID 54-154, event and tagline
		// centred in 165-575, day 585-696, with clear baselines.
		self::draw_box( $card, 54, 972, $row->card_id, 24, $extra, $yellow, 'left', 100, 12 );
		$event_title = self::upper( $text['event'] );
		self::draw_box( $card, 370, 963, $event_title, 20, $extra, $white, 'centre', 400, 11 );
		self::draw_box( $card, 370, 992, 'COSPLAY ALLSTARS  •  CREATE • INSPIRE • UNITE', 14, $extra, $white, 'centre', 400, 10 );
		$days = array( 'both' => 'BOTH DAYS', 'sunday' => 'SUNDAY', 'monday' => 'MONDAY' );
		$day = isset( $days[ $row->day_key ] ) ? $days[ $row->day_key ] : '';
		self::draw_box( $card, 696, 976, $day, 15, $extra, $white, 'right', 108, 10 );
		$target = self::file_path( $row );
		if ( ! $target ) {
			imagedestroy( $card );
			return false;
		}
		$tmp = $target . '.tmp-' . wp_generate_password( 8, false );
		$ok = imagepng( $card, $tmp, 6 );
		imagedestroy( $card );
		if ( ! $ok || ! rename( $tmp, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic card write.
			@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary card cleanup.
			return false;
		}
		$t = CEAM_Database::get_table_names();
		$wpdb->update( $t['character_cards'], array( 'generated_fingerprint' => $row->fingerprint, 'generated_at' => current_time( 'mysql' ), 'warning' => implode( ' ', array_unique( $warnings ) ), 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $row->id ) );
		$row->generated_fingerprint = $row->fingerprint;
		return true;
	}

	/* Admin and member surfaces */

	private static function file_url( $row, $download = false ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=ceam_card_file&card=' . (int) $row->id . ( $download ? '&download=1' : '' ) ), 'ceam_card_file_' . (int) $row->id );
	}

	public function render_admin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to access this page.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		wp_enqueue_style( 'ceam-admin' );
		echo '<div class="wrap"><h1>' . esc_html__( 'Character cards', 'cosplay-event-attendees-manager' ) . '</h1>';
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The plugin database is not ready.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		$messages = array(
			'generated' => __( 'Card batch generated. Generate again if cards still say Not generated.', 'cosplay-event-attendees-manager' ),
			'crop' => __( 'Crop saved and the card regenerated.', 'cosplay-event-attendees-manager' ),
			'export_blocked' => CEAM_Faults::tag( 'CEAM-CARD-008', __( 'The ZIP was not made because photo-ready cards still need generating. Generate every batch first, so an incomplete print set can never look complete.', 'cosplay-event-attendees-manager' ) ),
			'failed' => CEAM_Faults::tag( 'CEAM-CARD-009', __( 'That card action could not be completed. Check GD, the photo and the error log.', 'cosplay-event-attendees-manager' ) ),
		);
		$message = isset( $_GET['ceam_cards_message'] ) ? sanitize_key( wp_unslash( $_GET['ceam_cards_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- status flag only.
		if ( isset( $messages[ $message ] ) ) {
			echo '<div class="notice notice-' . ( in_array( $message, array( 'generated', 'crop' ), true ) ? 'success' : 'error' ) . '"><p>' . esc_html( $messages[ $message ] ) . '</p></div>';
		}
		$events = $wpdb->get_results( "SELECT * FROM {$t['events']} WHERE character_cards_enabled = 1 ORDER BY start_date, title" );
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only picker.
		if ( ! $event_id && $events ) {
			$event_id = (int) $events[0]->id;
		}
		echo '<form method="get"><input type="hidden" name="page" value="ceam-character-cards"><label>' . esc_html__( 'Event', 'cosplay-event-attendees-manager' ) . ' <select name="event_id">';
		foreach ( (array) $events as $event ) {
			echo '<option value="' . absint( $event->id ) . '" ' . selected( $event_id, (int) $event->id, false ) . '>' . esc_html( $event->title . ' (' . $event->start_date . ')' ) . '</option>';
		}
		echo '</select></label> <button class="button">' . esc_html__( 'Show', 'cosplay-event-attendees-manager' ) . '</button></form>';
		$event = $event_id ? self::get_event( $event_id ) : null;
		if ( ! $event ) {
			echo '<p>' . esc_html( CEAM_Faults::tag( 'CEAM-CARD-001', __( 'No event has character cards switched on. Tick Character cards on a Sunday to Monday event first.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div>';
			return;
		}
		if ( ! self::event_enabled( $event ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( CEAM_Faults::tag( 'CEAM-CARD-002', __( 'Character cards only support an event starting on a Sunday and ending the following Monday.', 'cosplay-event-attendees-manager' ) ) ) . '</p></div></div>';
			return;
		}
		$rows = self::reconcile( $event_id );
		$counts = array( 'ready' => 0, 'low_res' => 0, 'missing' => 0, 'generated' => 0 );
		foreach ( $rows as $row ) {
			$counts[ $row->readiness ]++;
			if ( self::is_current( $row ) ) {
				$counts['generated']++;
			}
		}
		echo '<h2>' . esc_html( $event->title ) . '</h2><p>' . esc_html( CEAM_Faults::tag( 'CEAM-CARD-007', sprintf( __( '%1$d active cards: %2$d ready, %3$d low resolution, %4$d missing a usable photo, %5$d generated and current. Staff, pending and withdrawn registrations have no active card.', 'cosplay-event-attendees-manager' ), count( $rows ), $counts['ready'], $counts['low_res'], $counts['missing'], $counts['generated'] ) ) ) . '</p>';
		echo '<p>';
		foreach ( array( 'ceam_cards_generate' => sprintf( __( 'Generate next %d cards', 'cosplay-event-attendees-manager' ), self::BATCH ), 'ceam_cards_export' => __( 'Download active ZIP and manifest', 'cosplay-event-attendees-manager' ) ) as $action => $label ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px"><input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="event_id" value="' . absint( $event_id ) . '">';
			wp_nonce_field( $action . '_' . $event_id );
			echo '<button class="button button-primary">' . esc_html( $label ) . '</button></form>';
		}
		echo '</p><div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:18px">';
		foreach ( $rows as $row ) {
			$text = $row->desired ? $row->desired['text'] : array( 'name' => '', 'member' => '' );
			echo '<section style="background:#fff;border:1px solid #c3c4c7;padding:12px"><h3>' . esc_html( $row->card_id . ' - ' . $text['name'] ) . '</h3>';
			echo '<p>' . esc_html( $text['member'] . ' | ' . $row->day_key . ' | ' . $row->readiness ) . '</p>';
			if ( self::is_current( $row ) ) {
				echo '<img src="' . esc_url( self::file_url( $row ) ) . '" alt="' . esc_attr( $row->card_id ) . '" style="width:100%;height:auto">';
				echo '<p><a href="' . esc_url( self::file_url( $row, true ) ) . '">' . esc_html__( 'Download PNG', 'cosplay-event-attendees-manager' ) . '</a></p>';
			} else {
				echo '<p><em>' . esc_html( 'missing' === $row->readiness ? CEAM_Faults::tag( 'CEAM-CARD-003', __( 'Missing photo', 'cosplay-event-attendees-manager' ) ) : CEAM_Faults::tag( 'CEAM-CARD-007', __( 'Not generated', 'cosplay-event-attendees-manager' ) ) ) . '</em></p>';
			}
			if ( $row->warning ) {
				echo '<p>' . esc_html( $row->warning ) . '</p>';
			}
			if ( 'missing' !== $row->readiness ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ceam_cards_crop"><input type="hidden" name="card" value="' . absint( $row->id ) . '">';
				wp_nonce_field( 'ceam_cards_crop_' . (int) $row->id );
				echo '<p><label>' . esc_html__( 'Focal X %', 'cosplay-event-attendees-manager' ) . ' <input type="number" name="focal_x" min="0" max="100" value="' . absint( $row->focal_x ) . '" style="width:70px"></label><br>';
				echo '<label>' . esc_html__( 'Focal Y %', 'cosplay-event-attendees-manager' ) . ' <input type="number" name="focal_y" min="0" max="100" value="' . absint( $row->focal_y ) . '" style="width:70px"></label><br>';
				echo '<label>' . esc_html__( 'Zoom %', 'cosplay-event-attendees-manager' ) . ' <input type="number" name="zoom" min="100" max="300" value="' . absint( $row->zoom ) . '" style="width:70px"></label></p>';
				echo '<button class="button">' . esc_html__( 'Save crop and regenerate', 'cosplay-event-attendees-manager' ) . '</button></form>';
			}
			echo '</section>';
		}
		echo '</div>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No confirmed character registrations yet.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
		echo '</div>';
	}

	private function redirect_admin( $event_id, $message ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-character-cards', 'event_id' => (int) $event_id, 'ceam_cards_message' => $message ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function generate_batch() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_cards_generate_' . $event_id );
		$done = 0;
		$failed = false;
		foreach ( self::reconcile( $event_id ) as $row ) {
			if ( $done >= self::BATCH ) {
				break;
			}
			if ( 'missing' !== $row->readiness && ! self::is_current( $row ) ) {
				$failed = ! self::render_card( $row ) || $failed;
				$done++;
			}
		}
		$this->redirect_admin( $event_id, $failed ? 'failed' : 'generated' );
	}

	public function save_crop() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		global $wpdb;
		$card_id = isset( $_POST['card'] ) ? absint( $_POST['card'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_cards_crop_' . $card_id );
		$t = CEAM_Database::get_table_names();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['character_cards']} WHERE id = %d AND status = 'active'", $card_id ) );
		if ( ! $row ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-CARD-010', __( 'Card not found.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$wpdb->update(
			$t['character_cards'],
			array(
				'focal_x' => max( 0, min( 100, isset( $_POST['focal_x'] ) ? absint( $_POST['focal_x'] ) : 50 ) ),
				'focal_y' => max( 0, min( 100, isset( $_POST['focal_y'] ) ? absint( $_POST['focal_y'] ) : 35 ) ),
				'zoom' => max( 100, min( 300, isset( $_POST['zoom'] ) ? absint( $_POST['zoom'] ) : 100 ) ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $card_id )
		);
		$ok = false;
		foreach ( self::reconcile( (int) $row->event_id ) as $fresh ) {
			if ( (int) $fresh->id === $card_id ) {
				$ok = self::render_card( $fresh );
			}
		}
		$this->redirect_admin( (int) $row->event_id, $ok ? 'crop' : 'failed' );
	}

	public static function render_member_cards( $event_id, $user_id ) {
		$event = self::get_event( $event_id );
		if ( ! self::event_enabled( $event ) ) {
			return '';
		}
		$mine = array();
		foreach ( self::reconcile( $event_id ) as $row ) {
			if ( (int) $row->user_id === (int) $user_id ) {
				$mine[] = $row;
			}
		}
		if ( ! $mine ) {
			return '';
		}
		$out = '<div class="ceam-member-cards"><h4>' . esc_html__( 'Character cards', 'cosplay-event-attendees-manager' ) . '</h4><ul>';
		foreach ( $mine as $row ) {
			$name = $row->desired ? $row->desired['text']['name'] : '';
			$out .= '<li>' . esc_html( $row->card_id . ' - ' . $name ) . ' ';
			$out .= 'missing' === $row->readiness
				? esc_html( __( '(add a costume or personal character photo to make this card)', 'cosplay-event-attendees-manager' ) )
				: '<a class="ceam-button ceam-button--neutral ceam-button--compact" href="' . esc_url( self::file_url( $row, true ) ) . '">' . esc_html__( 'Download card', 'cosplay-event-attendees-manager' ) . '</a>';
			$out .= '</li>';
		}
		return $out . '</ul></div>';
	}

	public function serve_file() {
		global $wpdb;
		$card_id = isset( $_GET['card'] ) ? absint( $_GET['card'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_card_file_' . $card_id );
		$t = CEAM_Database::get_table_names();
		$stored = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t['character_cards']} WHERE id = %d", $card_id ) );
		if ( ! $stored || ( ! current_user_can( 'manage_options' ) && (int) $stored->user_id !== get_current_user_id() ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-CARD-010', __( 'Card not found.', 'cosplay-event-attendees-manager' ) ) ), '', array( 'response' => 404 ) );
		}
		$row = null;
		foreach ( self::reconcile( (int) $stored->event_id ) as $fresh ) {
			if ( (int) $fresh->id === $card_id ) {
				$row = $fresh;
			}
		}
		// Superseded and switched-off cards are never served,
		// even to an administrator holding an old link.
		if ( ! $row || 'missing' === $row->readiness || ( ! self::is_current( $row ) && ! self::render_card( $row ) ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-CARD-010', __( 'Card not found.', 'cosplay-event-attendees-manager' ) ) ), '', array( 'response' => 404 ) );
		}
		$path = self::file_path( $row );
		nocache_headers();
		header( 'Content-Type: image/png' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: ' . ( empty( $_GET['download'] ) ? 'inline' : 'attachment' ) . '; filename="' . $row->card_id . '.png"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- authorised protected card.
		exit;
	}

	private static function csv_cell( $value ) {
		$value = (string) $value;
		return preg_match( '/^[=+\-@]/', $value ) ? "'" . $value : $value;
	}

	public function export_zip() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		$event_id = isset( $_POST['event_id'] ) ? absint( $_POST['event_id'] ) : 0;
		CEAM_Faults::check_admin_referer( 'ceam_cards_export_' . $event_id );
		$event = self::get_event( $event_id );
		$rows = self::reconcile( $event_id );
		foreach ( $rows as $row ) {
			if ( 'missing' !== $row->readiness && ! self::is_current( $row ) ) {
				$this->redirect_admin( $event_id, 'export_blocked' );
			}
		}
		$dir = self::storage_dir();
		if ( ! $event || ! $dir ) {
			$this->redirect_admin( $event_id, 'failed' );
		}
		$tmp_dir = $dir . '/export-' . wp_generate_password( 12, false );
		wp_mkdir_p( $tmp_dir );
		$manifest = fopen( $tmp_dir . '/manifest.csv', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- temporary export manifest.
		fputcsv( $manifest, array( 'card_id', 'day', 'dates', 'character', 'franchise', 'member', 'status', 'file', 'warning' ) );
		$files = array( $tmp_dir . '/manifest.csv' );
		foreach ( $rows as $row ) {
			$text = $row->desired ? $row->desired['text'] : array( 'name' => '', 'franchise' => '', 'member' => '' );
			$file = '';
			if ( 'missing' !== $row->readiness ) {
				$file = $row->card_id . '.png';
				copy( self::file_path( $row ), $tmp_dir . '/' . $file );
				$files[] = $tmp_dir . '/' . $file;
			}
			fputcsv( $manifest, array_map( array( __CLASS__, 'csv_cell' ), array( $row->card_id, $row->day_key, $row->allocation_dates, $text['name'], $text['franchise'], $text['member'], $row->readiness, $file, $row->warning ) ) );
		}
		fclose( $manifest ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- temporary export manifest.
		$zip_path = $tmp_dir . '.zip';
		$ok = false;
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			if ( true === $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
				foreach ( $files as $file ) {
					$zip->addFile( $file, basename( $file ) );
				}
				$ok = $zip->close();
			}
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$zip = new PclZip( $zip_path );
			$ok = 0 !== $zip->create( $files, PCLZIP_OPT_REMOVE_PATH, $tmp_dir );
		}
		foreach ( $files as $file ) {
			@unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary export cleanup.
		}
		@rmdir( $tmp_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- temporary export cleanup.
		if ( ! $ok || ! is_readable( $zip_path ) ) {
			$this->redirect_admin( $event_id, 'failed' );
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Length: ' . filesize( $zip_path ) );
		header( 'Content-Disposition: attachment; filename="ceam-character-cards-' . $event_id . '.zip"' );
		readfile( $zip_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- authorised export.
		@unlink( $zip_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temporary export cleanup.
		exit;
	}

	public static function event_file_names( $event_id ) {
		global $wpdb;
		$t = CEAM_Database::get_table_names();
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT file_name FROM {$t['character_cards']} WHERE event_id = %d AND file_name != ''", (int) $event_id ) );
	}

	public static function delete_files( $names ) {
		$dir = self::storage_dir();
		if ( ! $dir ) {
			return;
		}
		foreach ( (array) $names as $name ) {
			@unlink( $dir . '/' . basename( (string) $name ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- deleted event card cleanup.
		}
	}
}
