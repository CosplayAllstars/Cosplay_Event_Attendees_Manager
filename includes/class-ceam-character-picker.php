<?php
/**
 * The search first character picker (0.88.0).
 *
 * One shared home for the picker's moving parts, so the
 * member profile picker, the event registration picker,
 * the proposal search and the catalogue browse page all
 * search the catalogue the same way:
 *
 * - Matching is normalised with the proposals' duplicate
 *   check normalisation (CEAM_Character_Proposals::
 *   normalise_name()), and a search matches the character
 *   name, its franchise and its search aliases (the
 *   search_aliases column added in schema 1.17.0).
 * - Matches rank best first: exact name, name starts
 *   with, alias, then contains.
 * - Registration availability is worked out from batched
 *   data (one query for the characters, one for the slot
 *   rules, one for the allocation counts) by a pure
 *   function, availability_for_date(), whose answers the
 *   local tests compare against the old per character
 *   logic on the same fixture data.
 *
 * The six grouped Settings live here too, each applied
 * where it is read with Simon's chosen default, following
 * the admin settings rule: no 'default' is registered for
 * any of them on the Settings screen. Structural rules are
 * not settings and stay baked in: selected characters are
 * always submitted on the profile form, the server
 * rechecks every registration choice, and Reserved and
 * character lock rules are unchanged.
 *
 * @package CosplayEventAttendeesManager
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
class CEAM_Character_Picker {

	/** Whether the pickers show character pictures while choosing. Default no. */
	const PICTURES_OPTION = 'ceam_picker_pictures';

	/** How many matches a picker shows at a time. Default 20. */
	const PAGE_SIZE_OPTION = 'ceam_picker_page_size';

	/** Whether taken characters stay visible, labelled, in registration. Default yes. */
	const REG_SHOW_TAKEN_OPTION = 'ceam_registration_show_taken';

	/** Whether the member's own characters come first in registration. Default yes. */
	const REG_OWN_FIRST_OPTION = 'ceam_registration_own_first';

	/** Whether the browse page lists characters nobody portrays yet. Default no. */
	const DIRECTORY_UNCLAIMED_OPTION = 'ceam_directory_show_unclaimed';

	/** Whether the games may deal characters nobody portrays yet. Default no. */
	const GAMES_UNCLAIMED_OPTION = 'ceam_games_use_unclaimed';

	/**
	 * Whether pictures show while choosing a character
	 * (0.88.0). Off by default, as agreed: a small picture
	 * does not identify a character better than its name
	 * and franchise, and pictures stay where they earn
	 * their place, on profile cards and the browse page.
	 *
	 * @return bool
	 */
	public static function pictures_enabled() {
		return 'yes' === get_option( self::PICTURES_OPTION, 'no' );
	}

	/**
	 * Matches shown at a time in a picker (0.88.0).
	 *
	 * 20 by default, clamped to 5 to 50 where read, so a
	 * stored value can never empty or flood a picker.
	 *
	 * @return int
	 */
	public static function page_size() {
		$size = absint( get_option( self::PAGE_SIZE_OPTION, 20 ) );
		if ( $size < 5 ) {
			return 5;
		}
		if ( $size > 50 ) {
			return 50;
		}
		return $size;
	}

	/**
	 * Keep the matches-per-page setting a whole number
	 * (0.88.0). The clamp lives in page_size(), where the
	 * value is read.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public static function sanitize_page_size( $value ) {
		return absint( $value );
	}

	/**
	 * Whether taken characters stay visible and labelled
	 * in the registration picker (0.88.0). On by default,
	 * as agreed: a character that silently vanishes looks
	 * missing and invites a duplicate proposal.
	 *
	 * @return bool
	 */
	public static function registration_show_taken() {
		return 'no' !== get_option( self::REG_SHOW_TAKEN_OPTION, 'yes' );
	}

	/**
	 * Whether the member's own characters are offered
	 * first in the registration picker (0.88.0). On by
	 * default, as agreed.
	 *
	 * @return bool
	 */
	public static function registration_own_first() {
		return 'no' !== get_option( self::REG_OWN_FIRST_OPTION, 'yes' );
	}

	/**
	 * Whether the catalogue browse page lists characters
	 * nobody portrays yet (0.88.0). Off by default, as
	 * agreed: the browse page is the shop window, and it
	 * shows the characters our members portray.
	 *
	 * @return bool
	 */
	public static function directory_show_unclaimed() {
		return 'yes' === get_option( self::DIRECTORY_UNCLAIMED_OPTION, 'no' );
	}

	/**
	 * Whether the For Fun games may use characters nobody
	 * portrays yet (0.88.0). Off by default, as agreed, so
	 * the Random Cosplay Challenge does not deal out
	 * strangers and the Character Memory Game keeps real
	 * pictured characters.
	 *
	 * @return bool
	 */
	public static function games_use_unclaimed() {
		return 'yes' === get_option( self::GAMES_UNCLAIMED_OPTION, 'no' );
	}

	/**
	 * The aliases stored on one catalogue row (0.88.0).
	 *
	 * Aliases are stored as one plain text field, separated
	 * by commas or new lines. The returned list is trimmed
	 * and deduplicated in stored order, original casing
	 * kept for display; matching normalises separately.
	 *
	 * @param object|array $character Catalogue row.
	 * @return array Alias strings.
	 */
	public static function alias_list( $character ) {
		$raw = is_object( $character ) ? ( isset( $character->search_aliases ) ? (string) $character->search_aliases : '' ) : ( isset( $character['search_aliases'] ) ? (string) $character['search_aliases'] : '' );
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$aliases = array();
		$seen    = array();
		foreach ( preg_split( '/[\r\n,;]+/', $raw ) as $alias ) {
			$alias = trim( (string) $alias );
			if ( '' === $alias ) {
				continue;
			}
			$key = CEAM_Character_Proposals::normalise_name( $alias );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$aliases[]    = $alias;
		}
		return $aliases;
	}

	/**
	 * Clean an aliases value for storage (0.88.0).
	 *
	 * One alias per line is the stored shape the catalogue
	 * edit screen and the CSV both use: split on commas,
	 * semicolons and new lines, trim, drop empties and
	 * normalised duplicates, cap the field at 2,000
	 * characters without cutting an alias in half where
	 * that can be helped.
	 *
	 * @param string $raw Submitted aliases text.
	 * @return string Aliases, one per line.
	 */
	public static function clean_aliases( $raw ) {
		$probe = new stdClass();
		$probe->search_aliases = (string) $raw;
		$aliases = self::alias_list( $probe );
		$out = '';
		foreach ( $aliases as $alias ) {
			$line = ( '' === $out ? '' : "\n" ) . $alias;
			if ( strlen( $out ) + strlen( $line ) > 2000 ) {
				break;
			}
			$out .= $line;
		}
		return $out;
	}

	/**
	 * How well one character matches a search term (0.88.0).
	 *
	 * The term and every candidate string pass through the
	 * proposals' normalisation, so "Spider Man" finds
	 * "Spider-Man" and an alias finds its character.
	 * Ranks: 0 exact name, 1 name starts with the term,
	 * 2 alias exact or starts with, 3 name contains,
	 * 4 alias or franchise contains. An empty term matches
	 * everything at rank 3 (a franchise-only browse).
	 *
	 * @param object|array $character Catalogue row.
	 * @param string       $term      Raw search term.
	 * @return int Rank, or -1 when there is no match.
	 */
	public static function match_rank( $character, $term ) {
		$name      = CEAM_Character_Proposals::normalise_name( is_object( $character ) ? $character->character_name : $character['character_name'] );
		$franchise = CEAM_Character_Proposals::normalise_name( is_object( $character ) ? $character->franchise : $character['franchise'] );
		$term      = CEAM_Character_Proposals::normalise_name( $term );
		if ( '' === $term ) {
			return 3;
		}
		if ( $name === $term ) {
			return 0;
		}
		if ( '' !== $name && 0 === strpos( $name, $term ) ) {
			return 1;
		}
		$alias_contains = false;
		foreach ( self::alias_list( $character ) as $alias ) {
			$alias = CEAM_Character_Proposals::normalise_name( $alias );
			if ( '' === $alias ) {
				continue;
			}
			if ( $alias === $term || 0 === strpos( $alias, $term ) ) {
				return 2;
			}
			if ( false !== strpos( $alias, $term ) ) {
				$alias_contains = true;
			}
		}
		if ( '' !== $name && false !== strpos( $name, $term ) ) {
			return 3;
		}
		if ( $alias_contains ) {
			return 4;
		}
		if ( '' !== $franchise && false !== strpos( $franchise, $term ) ) {
			return 4;
		}
		return -1;
	}

	/**
	 * Search catalogue rows (0.88.0).
	 *
	 * Pure: the caller supplies the rows (active catalogue
	 * rows, normally), so the profile picker, registration
	 * picker, proposal search and the local tests all rank
	 * identically. A franchise filter compares normalised
	 * franchise names exactly. Results sort by rank, then
	 * name, then ID, and are sliced a page at a time; the
	 * total counts every match, so a picker can say how
	 * many more there are.
	 *
	 * @param array  $rows      Catalogue rows (objects).
	 * @param string $term      Raw search term; empty matches all.
	 * @param string $franchise Raw franchise filter; empty matches all.
	 * @param int    $limit     Page size; 0 returns every match.
	 * @param int    $offset    Matches to skip.
	 * @return array With keys rows (the page) and total (all matches).
	 */
	public static function search_characters( $rows, $term, $franchise = '', $limit = 0, $offset = 0 ) {
		$franchise_key = CEAM_Character_Proposals::normalise_name( $franchise );
		$matched = array();
		foreach ( (array) $rows as $row ) {
			if ( '' !== $franchise_key ) {
				$row_franchise = CEAM_Character_Proposals::normalise_name( is_object( $row ) ? $row->franchise : $row['franchise'] );
				if ( $row_franchise !== $franchise_key ) {
					continue;
				}
			}
			$rank = self::match_rank( $row, $term );
			if ( $rank < 0 ) {
				continue;
			}
			$matched[] = array( 'rank' => $rank, 'row' => $row );
		}
		usort( $matched, function ( $a, $b ) {
			if ( $a['rank'] !== $b['rank'] ) {
				return $a['rank'] - $b['rank'];
			}
			$by_name = strcasecmp( (string) ( is_object( $a['row'] ) ? $a['row']->character_name : $a['row']['character_name'] ), (string) ( is_object( $b['row'] ) ? $b['row']->character_name : $b['row']['character_name'] ) );
			if ( 0 !== $by_name ) {
				return $by_name;
			}
			return (int) ( is_object( $a['row'] ) ? $a['row']->id : $a['row']['id'] ) - (int) ( is_object( $b['row'] ) ? $b['row']->id : $b['row']['id'] );
		} );
		$total = count( $matched );
		$rows_out = array();
		$slice = $limit > 0 ? array_slice( $matched, max( 0, $offset ), $limit ) : array_slice( $matched, max( 0, $offset ) );
		foreach ( $slice as $item ) {
			$rows_out[] = $item['row'];
		}
		return array( 'rows' => $rows_out, 'total' => $total );
	}

	/**
	 * The compact name list a picker page downloads once
	 * (0.88.0).
	 *
	 * One entry per character: id, name, franchise, the
	 * normalised aliases, and the flags the picker words
	 * need (multiple, wanted, reserved for this member,
	 * already claimed by this member). At 1,000 characters
	 * this is roughly 100 KB before compression, sent once
	 * per page rather than once per date, and searching it
	 * in the browser is instant on a poor carnival signal.
	 *
	 * @param array $rows      Active catalogue rows.
	 * @param int   $user_id   Member the list is for.
	 * @param array $claimed_ids Character IDs the member already claims.
	 * @return array Compact entries.
	 */
	public static function compact_list( $rows, $user_id, $claimed_ids = array() ) {
		$claimed = array();
		foreach ( (array) $claimed_ids as $claimed_id ) {
			$claimed[ (int) $claimed_id ] = true;
		}
		$out = array();
		foreach ( (array) $rows as $row ) {
			$aliases = array();
			foreach ( self::alias_list( $row ) as $alias ) {
				$aliases[] = CEAM_Character_Proposals::normalise_name( $alias );
			}
			$out[] = array(
				'id'        => (int) $row->id,
				'name'      => (string) $row->character_name,
				'franchise' => (string) $row->franchise,
				'aliases'   => $aliases,
				// The picture address is only filled where the
				// picker pictures setting is on; pickers show no
				// pictures by default (see the class header).
				'image'     => self::pictures_enabled() && ! empty( $row->image_attachment_id ) && function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( (int) $row->image_attachment_id, 'thumbnail' ) : '',
				'multiple'  => 'multiple' === $row->allocation_type,
				'wanted'    => ! empty( $row->is_wanted ),
				'reserved'  => CEAM_Character_Admin::reserved_blocked_for( $row, $user_id ),
				'claimed'   => isset( $claimed[ (int) $row->id ] ),
			);
		}
		return $out;
	}

	/**
	 * Character IDs at least one member portrays (0.88.0).
	 *
	 * "Claimed" is derived, never stored: a character is
	 * claimed while a member_characters row names it, the
	 * same rows the public characters statistic counts.
	 * Used by the browse page default and the games.
	 *
	 * @return array Character IDs.
	 */
	public static function claimed_character_ids() {
		global $wpdb;
		$tables = CEAM_Database::get_table_names();
		return array_map( 'absint', (array) $wpdb->get_col( "SELECT DISTINCT character_id FROM {$tables['member_characters']}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name comes from CEAM_Database itself and there is no input.
	}

	/**
	 * Availability for every character on one date, from
	 * batched data (0.88.0).
	 *
	 * Pure: the caller fetches the characters, the slot
	 * character rules and the allocation counts in three
	 * queries for the whole event (see CEAM_Public), and
	 * this function reproduces, per character, exactly
	 * what the old per character logic answered:
	 *
	 * - visible: not hidden on at least one of the date's
	 *   activities (the old EXISTS rule in
	 *   get_visible_characters_for_date()).
	 * - full: at its allocation limit on every activity
	 *   where it is not hidden (the old
	 *   character_is_full_for_date()).
	 * - slots: per activity, one of available, taken,
	 *   full, reserved or hidden, the words the picker
	 *   shows for the activities a member has ticked.
	 *   Reserved is judged for the member asking, and an
	 *   activity where the character is hidden says
	 *   hidden whatever else is true, as the save does.
	 *
	 * The member's own registration never counts against
	 * them: the counts query excludes it before this
	 * function runs, exactly as the old code did.
	 *
	 * @param array $characters Active catalogue rows for the event.
	 * @param array $slots      The date's slot rows.
	 * @param array $rules      Slot character rule rows for those slots,
	 *                          keyed or listed; read by slot and character.
	 * @param array $counts     Allocation counts keyed
	 *                          "slot_id:character_id" for this date.
	 * @param int   $user_id    Member the availability is for.
	 * @return array Keyed by character ID: visible, full and
	 *               slots (keyed by slot ID).
	 */
	public static function availability_for_date( $characters, $slots, $rules, $counts, $user_id ) {
		$rule_by_pair = array();
		foreach ( (array) $rules as $rule ) {
			$rule_by_pair[ (int) $rule->slot_id . ':' . (int) $rule->character_id ] = $rule;
		}
		$out = array();
		foreach ( (array) $characters as $character ) {
			$character_id = (int) $character->id;
			$reserved = CEAM_Character_Admin::reserved_blocked_for( $character, $user_id );
			$visible = false;
			$considered = 0;
			$full_everywhere = true;
			$slot_states = array();
			foreach ( (array) $slots as $slot ) {
				$slot_id = (int) $slot->id;
				$rule = isset( $rule_by_pair[ $slot_id . ':' . $character_id ] ) ? $rule_by_pair[ $slot_id . ':' . $character_id ] : null;
				if ( $rule && 'hidden' === $rule->status ) {
					$slot_states[ $slot_id ] = 'hidden';
					continue;
				}
				$visible = true;
				if ( $reserved ) {
					$slot_states[ $slot_id ] = 'reserved';
					continue;
				}
				$type  = $rule && 'inherit' !== $rule->allocation_type ? $rule->allocation_type : $character->allocation_type;
				if ( 'multiple' === $type ) {
					$slot_states[ $slot_id ] = 'available';
					$full_everywhere = false;
					continue;
				}
				$limit = 'single' === $type ? 1 : ( 'capped' === $type ? ( $rule && 'capped' === $rule->allocation_type ? (int) $rule->allocation_limit : (int) $character->allocation_limit ) : 0 );
				if ( 'capped' === $type && $limit < 1 ) {
					// The old full check skipped a capped rule
					// with no usable limit; the save refuses it
					// as misconfigured. It is neither available
					// nor counted towards full here.
					$slot_states[ $slot_id ] = 'available';
					continue;
				}
				++$considered;
				$count = isset( $counts[ $slot_id . ':' . $character_id ] ) ? (int) $counts[ $slot_id . ':' . $character_id ] : 0;
				if ( $count < $limit ) {
					$slot_states[ $slot_id ] = 'available';
					$full_everywhere = false;
				} else {
					$slot_states[ $slot_id ] = 'single' === $type ? 'taken' : 'full';
				}
			}
			$out[ $character_id ] = array(
				'visible' => $visible,
				'full'    => $considered > 0 && $full_everywhere,
				'slots'   => $slot_states,
			);
		}
		return $out;
	}

	/**
	 * The plain words for one availability state (0.88.0).
	 *
	 * Status is always in words, never colour alone. The
	 * taken wording names the activity, so "Taken for the
	 * parade" is the label a member reads.
	 *
	 * @param string $state       One of available, taken, full, reserved, hidden.
	 * @param string $slot_label  The activity's plain label.
	 * @return string
	 */
	public static function availability_label( $state, $slot_label = '' ) {
		switch ( $state ) {
			case 'taken':
				/* translators: %s: activity name, for example the parade. */
				return '' !== $slot_label ? sprintf( __( 'Taken for the %s', 'cosplay-event-attendees-manager' ), $slot_label ) : __( 'Taken', 'cosplay-event-attendees-manager' );
			case 'full':
				return __( 'Full', 'cosplay-event-attendees-manager' );
			case 'reserved':
				return __( 'Reserved', 'cosplay-event-attendees-manager' );
			case 'hidden':
				return __( 'Not at this activity', 'cosplay-event-attendees-manager' );
			default:
				return __( 'Available', 'cosplay-event-attendees-manager' );
		}
	}
}
