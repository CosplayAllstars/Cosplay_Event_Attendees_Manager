<?php
/**
 * Worthing Carnival 2026 legacy cards (0.105.0).
 *
 * The 2026 character cards were made outside the plugin
 * and handed out at Worthing Carnival 2026 (30 and 31
 * August 2026). The finished card images were uploaded
 * to the Media Library with numbered file names, for
 * example 001-SAILOR-MOON.jpg. On 30 December 2026
 * Simon asked for those cards to be attached to their
 * owners' profile collections, so a member who was a
 * character at the 2026 carnival finds that card in the
 * same My Character Cards collection as their golden
 * 100% Profile card.
 *
 * Who owns which card was settled by a cross-check
 * (30 December 2026) of the card images against the
 * 2026 character applications and the carnival
 * attendance list, whose CD numbers match the card
 * numbers, and then against the site's user list. The
 * card numbers alone were not trusted; every entry in
 * the manifest below is backed by the attendance row
 * for that number and the member's own application for
 * that character. The manifest is that cross-check,
 * frozen: card number, the Media Library file label,
 * the caption character name and the owner's username.
 * Only owners with a site account are listed; the
 * other 2026 cards have no profile to attach to.
 *
 * The import runs from the Profile cards screen. For
 * each entry it finds the numbered Media Library file,
 * converts it to a PNG in the profile cards' protected
 * storage (the collection serves PNG only) and releases
 * a card row at once: these cards were issued in the
 * real world in 2026, so there is no approval queue.
 * The import is idempotent; running it again reports
 * the cards already in place and only retries the rest.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Legacy_Cards {

	/** Card key for the 2026 legacy cards. */
	const CARD_KEY = 'legacy_2026';

	/** The Monday of the 2026 carnival, when the cards were in members' hands. */
	const ISSUED_DATE = '2026-08-31';

	/** Option holding the last import report. */
	const REPORT_OPTION = 'ceam_legacy_2026_import_report';

	public static function init() {
		add_action( 'admin_post_ceam_legacy_2026_import', array( __CLASS__, 'handle_import' ) );
	}

	/**
	 * The cross-check manifest: one entry per 2026 card
	 * whose owner has a site account.
	 *
	 * 'no' is the number in the Media Library file name
	 * and printed on the card, 'label' is the file name's
	 * character label (matched loosely, token by token),
	 * 'title' is the character name the collection
	 * caption carries, and 'user' is the owner's
	 * WordPress username.
	 *
	 * @return array[]
	 */
	public static function manifest() {
		return array(
			array( 'no' => 1,  'label' => 'SAILOR MOON',                  'title' => 'Sailor Moon',                      'user' => 'thatcrazymagicalgirl' ),
			array( 'no' => 2,  'label' => 'Jokk Hellfire Kalor',          'title' => 'Jokk Hellfire Kalor',              'user' => 'shuk_Nova' ),
			array( 'no' => 3,  'label' => 'The Winter Soldier',           'title' => 'The Winter Soldier',               'user' => 'Undertaker' ),
			array( 'no' => 4,  'label' => 'Jango Fett',                   'title' => 'Jango Fett',                       'user' => 'Geekandcosplay' ),
			array( 'no' => 9,  'label' => 'Captain Jack',                 'title' => 'Captain Jack Sparrow',             'user' => 'Kevmorris' ),
			array( 'no' => 11, 'label' => 'ANNA',                         'title' => 'Anna',                             'user' => 'WhatsersCosplay' ),
			array( 'no' => 12, 'label' => 'THE ARMOURER',                 'title' => 'The Armourer',                     'user' => 'WitchCraftyCosplay' ),
			array( 'no' => 13, 'label' => 'AXE WOLVES',                   'title' => 'Axe Woves',                        'user' => 'Jules L' ),
			array( 'no' => 14, 'label' => 'SHORE TROOPER',                'title' => 'Shoretrooper',                     'user' => 'Darth Cosplayer' ),
			array( 'no' => 17, 'label' => 'BOBA FETT',                    'title' => 'Boba Fett',                        'user' => 'the_essex_fett' ),
			array( 'no' => 19, 'label' => 'Hip Hop Trooper',              'title' => 'Hip Hop Trooper',                  'user' => 'Chewie89' ),
			array( 'no' => 22, 'label' => 'Zatanna',                      'title' => 'Zatanna',                          'user' => 'B' ),
			array( 'no' => 24, 'label' => 'TOOTH FAIRY',                  'title' => 'Tooth Fairy',                      'user' => 'StuartW' ),
			array( 'no' => 25, 'label' => 'Twilek rebel',                 'title' => 'Twi\'lek Rebel',                   'user' => 'Tini' ),
			array( 'no' => 25, 'label' => 'Prof Minerva McGonagall',      'title' => 'Prof. Minerva McGonagall',         'user' => 'Tini' ),
			array( 'no' => 26, 'label' => 'Hagrid',                       'title' => 'Hagrid',                           'user' => 'Adrian Bristow' ),
			array( 'no' => 28, 'label' => 'DEADPOOL DP3',                 'title' => 'Deadpool',                         'user' => 'Benpool' ),
			array( 'no' => 31, 'label' => 'Wolverine',                    'title' => 'Wolverine',                        'user' => 'Sentient Octocustard' ),
			array( 'no' => 35, 'label' => 'Qimir (The Stranger)',         'title' => 'Qimir (The Stranger)',             'user' => 'smithjr' ),
			array( 'no' => 39, 'label' => 'Ghostbuster Goldsmith',        'title' => 'Ghostbuster',                      'user' => 'RetroRob76' ),
			array( 'no' => 40, 'label' => 'Punk Trooper',                 'title' => 'Punk Trooper',                     'user' => 'JonTK421' ),
			array( 'no' => 46, 'label' => 'JAWAS',                        'title' => 'Jawas',                            'user' => 'FBragg79' ),
			array( 'no' => 51, 'label' => 'Mad Eye Moody',                'title' => 'Mad Eye Moody',                    'user' => 'therealeggman' ),
			array( 'no' => 55, 'label' => 'Marty McFly 1985',             'title' => 'Marty McFly 1985',                 'user' => 'Marty1985' ),
			array( 'no' => 56, 'label' => 'Captain hydra',                'title' => 'Captain Hydra',                    'user' => 'samdevine20@hotmail.co.uk' ),
			array( 'no' => 63, 'label' => 'Elsa Queen of Arendelle',      'title' => 'Elsa',                             'user' => 'PhantomTeaCosplay' ),
			array( 'no' => 64, 'label' => 'Shin Hati',                    'title' => 'Shin Hati',                        'user' => 'Katie272' ),
			array( 'no' => 65, 'label' => 'Rapunzel and Mother Gothel',   'title' => 'Rapunzel and Mother Gothel',       'user' => 'OJKatrina' ),
			array( 'no' => 66, 'label' => 'captain america',              'title' => 'Captain America',                  'user' => 'gary curtis' ),
			array( 'no' => 69, 'label' => 'Ghostbuster Walker',           'title' => 'Ghostbuster',                      'user' => 'John-Paul Walker' ),
			array( 'no' => 70, 'label' => 'Spiderman',                    'title' => 'Spider-Man',                       'user' => 'Tobybparker' ),
			array( 'no' => 71, 'label' => 'SPIDERMAN NOIR',               'title' => 'Spider-Man Noir',                  'user' => 'Han Polo' ),
			array( 'no' => 76, 'label' => 'Death Korps of Krieg Infantryman', 'title' => 'Death Korps of Krieg Infantryman', 'user' => 'Muzzers' ),
		);
	}

	/* Matching */

	/**
	 * A file name as loose tokens: lower case, every run
	 * of non letters and digits becomes one space.
	 *
	 * @param string $name File name or label.
	 * @return string[]
	 */
	private static function tokens( $name ) {
		$name = strtolower( (string) $name );
		$name = preg_replace( '/[^a-z0-9]+/', ' ', $name );
		return array_values( array_filter( explode( ' ', trim( (string) $name ) ), 'strlen' ) );
	}

	/**
	 * Whether an attachment file name is the card an
	 * entry describes: its first token is the card
	 * number and every label token appears in the rest.
	 * The number is what keeps the 2026 card apart from
	 * older uploads of the same character.
	 *
	 * @param array  $entry     Manifest entry.
	 * @param string $file_name Attachment file name.
	 * @return bool
	 */
	public static function file_matches( $entry, $file_name ) {
		$base = basename( (string) $file_name );
		$base = preg_replace( '/\.(jpe?g|png|gif|webp)$/i', '', $base );
		$tokens = self::tokens( $base );
		if ( ! $tokens || ! is_numeric( $tokens[0] ) || (int) $tokens[0] !== (int) $entry['no'] ) {
			return false;
		}
		$rest = array_slice( $tokens, 1 );
		foreach ( self::tokens( $entry['label'] ) as $want ) {
			if ( ! in_array( $want, $rest, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Every Media Library attachment whose file matches
	 * an entry, as attachment ID => file path.
	 *
	 * @param array $entry Manifest entry.
	 * @return array
	 */
	private static function find_candidates( $entry ) {
		$found = array();
		$query = new WP_Query( array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		) );
		foreach ( (array) $query->posts as $attachment_id ) {
			$path = get_attached_file( (int) $attachment_id );
			if ( $path && self::file_matches( $entry, basename( $path ) ) ) {
				$found[ (int) $attachment_id ] = $path;
			}
		}
		return $found;
	}

	/* Storage */

	/**
	 * Convert a card image to a PNG in the profile
	 * cards' protected storage under an unguessable
	 * name, the same pattern as a generated card.
	 *
	 * @param string $source_path Media Library file.
	 * @return string Stored file name, '' on failure.
	 */
	private static function store_png( $source_path ) {
		$dir = CEAM_Profile_Cards::storage_dir();
		if ( ! $dir || ! is_readable( $source_path ) || ! function_exists( 'imagecreatefromstring' ) ) {
			return '';
		}
		$binary = file_get_contents( $source_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- reading the site's own Media Library file to copy it into protected storage.
		$image  = $binary ? @imagecreatefromstring( $binary ) : false;
		if ( ! $image ) {
			return '';
		}
		$file_name = wp_generate_password( 32, false ) . '.png';
		$tmp       = $dir . '/' . $file_name . '.tmp-' . wp_generate_password( 8, false );
		$ok        = imagepng( $image, $tmp, 6 );
		imagedestroy( $image );
		if ( ! $ok || ! rename( $tmp, $dir . '/' . $file_name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic card write.
			@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- failed card write.
			return '';
		}
		return $file_name;
	}

	private static function table() {
		$t = CEAM_Database::get_table_names();
		return $t['profile_cards'];
	}

	private static function card_code( $entry ) {
		return 'CA' . str_pad( (string) (int) $entry['no'], 3, '0', STR_PAD_LEFT );
	}

	/* Import */

	/**
	 * Run the import over the whole manifest.
	 *
	 * @return array Report lines and counts.
	 */
	public static function import() {
		global $wpdb;
		$lines    = array();
		$imported = 0;
		$present  = 0;
		$failed   = 0;
		foreach ( self::manifest() as $entry ) {
			$code  = self::card_code( $entry );
			$label = $code . ' ' . $entry['title'];
			$user  = get_user_by( 'login', $entry['user'] );
			if ( ! $user ) {
				$lines[] = $label . ': the account ' . $entry['user'] . ' was not found, so the card was skipped.';
				$failed++;
				continue;
			}
			// The title is part of the match since
			// 0.105.4: one member can hold two cards
			// with the same printed number (Tini has
			// two CA025 cards), and keying on the
			// number alone reported her McGonagall
			// card as already present when only her
			// Twi'lek Rebel card was (1 January 2027).
			$title    = $entry['title'] . ', Worthing Carnival 2026';
			$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE user_id = %d AND card_key = %s AND card_code = %s AND title = %s LIMIT 1', (int) $user->ID, self::CARD_KEY, $code, $title ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name from the plugin's own map, values prepared.
			if ( $existing ) {
				$lines[] = $label . ': already in ' . $user->display_name . '\'s collection.';
				$present++;
				continue;
			}
			$candidates = self::find_candidates( $entry );
			if ( ! $candidates ) {
				$lines[] = $label . ': no Media Library file matches the numbered card name, so the card was skipped.';
				$failed++;
				continue;
			}
			$attachment_id = max( array_keys( $candidates ) );
			$file_name     = self::store_png( $candidates[ $attachment_id ] );
			if ( ! $file_name ) {
				$lines[] = $label . ': the Media Library image could not be converted for the collection, so the card was skipped.';
				$failed++;
				continue;
			}
			$now = current_time( 'mysql' );
			$inserted = $wpdb->insert( self::table(), array(
				'user_id'     => (int) $user->ID,
				'card_key'    => self::CARD_KEY,
				'card_code'   => $code,
				'title'       => $title,
				'issued_date' => self::ISSUED_DATE,
				'file_name'   => $file_name,
				'status'      => 'active',
				'created_at'  => $now,
				'updated_at'  => $now,
			) );
			if ( ! $inserted ) {
				$lines[] = $label . ': the card image was stored but its record could not be saved, so the card was skipped.';
				$failed++;
				continue;
			}
			$note = count( $candidates ) > 1 ? ' (' . count( $candidates ) . ' matching files, the newest upload was used)' : '';
			$lines[] = $label . ': added to ' . $user->display_name . '\'s collection' . $note . '.';
			$imported++;
		}
		$report = array(
			'when'     => current_time( 'mysql' ),
			'imported' => $imported,
			'present'  => $present,
			'failed'   => $failed,
			'lines'    => $lines,
		);
		update_option( self::REPORT_OPTION, $report, false );
		return $report;
	}

	public static function handle_import() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to perform this action.', 'cosplay-event-attendees-manager' ) ) ) );
		}
		CEAM_Faults::check_admin_referer( 'ceam_legacy_2026_import' );
		self::import();
		wp_safe_redirect( add_query_arg( array( 'page' => 'ceam-profile-cards', 'ceam_pc_message' => 'legacy_imported' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* Admin screen section */

	private static function member_label( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return '#' . (int) $user_id;
		}
		return $user->display_name . ' (' . $user->user_login . ')';
	}

	private static function file_url( $row ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=ceam_profile_card_file&card=' . (int) $row->id ), 'ceam_profile_card_file_' . (int) $row->id );
	}

	/**
	 * The Worthing Carnival 2026 cards section of the
	 * Profile cards screen: the import button, the last
	 * report, and the cards in collections so far.
	 *
	 * @return void
	 */
	public static function render_section() {
		$rows   = CEAM_Profile_Cards::rows_by_status( 'active', self::CARD_KEY );
		$report = get_option( self::REPORT_OPTION, array() );
		echo '<h2>' . esc_html__( 'Worthing Carnival 2026 cards', 'cosplay-event-attendees-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'The character cards handed out at Worthing Carnival 2026 were made outside the plugin. Their images are in the Media Library under numbered file names, and the cross-check of 30 December 2026 settled which member each card belongs to. Importing attaches each card to its owner\'s profile collection, next to their golden card, with the issued date 31 August 2026. Only members with a site account are imported, and importing again is safe: cards already in a collection are reported and skipped.', 'cosplay-event-attendees-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="ceam_legacy_2026_import">';
		wp_nonce_field( 'ceam_legacy_2026_import' );
		echo '<button type="submit" class="button button-primary">' . esc_html( sprintf( /* translators: %d: number of cards in the manifest. */ __( 'Import the 2026 cards (%d)', 'cosplay-event-attendees-manager' ), count( self::manifest() ) ) ) . '</button>';
		echo '</form>';
		if ( ! empty( $report['lines'] ) ) {
			echo '<h3>' . esc_html( sprintf( /* translators: %s: date and time of the last import run. */ __( 'Last import: %s', 'cosplay-event-attendees-manager' ), (string) $report['when'] ) ) . '</h3>';
			echo '<p>' . esc_html( sprintf( /* translators: 1: imported count, 2: already present count, 3: skipped count. */ __( '%1$d imported, %2$d already in place, %3$d skipped.', 'cosplay-event-attendees-manager' ), (int) $report['imported'], (int) $report['present'], (int) $report['failed'] ) ) . '</p>';
			echo '<ul class="ul-disc">';
			foreach ( (array) $report['lines'] as $line ) {
				echo '<li>' . esc_html( (string) $line ) . '</li>';
			}
			echo '</ul>';
		}
		if ( $rows ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Member', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Card', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Title', 'cosplay-event-attendees-manager' ) . '</th><th>' . esc_html__( 'Issued', 'cosplay-event-attendees-manager' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $card ) {
				echo '<tr><td>' . esc_html( self::member_label( $card->user_id ) ) . '</td><td>' . esc_html( $card->card_code ) . '</td><td>' . esc_html( $card->title ) . '</td><td>' . esc_html( (string) $card->issued_date ) . '</td>';
				echo '<td><a href="' . esc_url( self::file_url( $card ) ) . '">' . esc_html__( 'View', 'cosplay-event-attendees-manager' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No 2026 cards have been imported yet.', 'cosplay-event-attendees-manager' ) . '</p>';
		}
	}
}
