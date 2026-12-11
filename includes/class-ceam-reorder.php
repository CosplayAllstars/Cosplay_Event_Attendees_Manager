<?php
/**
 * Shared administrator list reordering (0.48.0).
 *
 * One plain WordPress admin standard for lists whose manual
 * order is already stored: a drag handle, the item's actual
 * 1..N position in a small number box, and a Move button.
 * Dragging saves by AJAX through the owning screen's endpoint;
 * the position form is the no-JavaScript, keyboard and phone
 * route. This class owns the UI contract and the pure order
 * checks. Each screen still owns its records, scope, nonce,
 * capability check and storage, so a shared control can never
 * widen what a screen is allowed to change.
 *
 * @package CosplayEventAttendeesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEAM_Reorder {

	/**
	 * Load the shared admin style and script.
	 *
	 * jquery-ui-sortable and jquery-touch-punch are script
	 * handles registered by WordPress core; no external library
	 * is loaded. The script is versioned by modification time,
	 * following the plugin's other assets.
	 *
	 * @return void
	 */
	public static function enqueue() {
		wp_enqueue_style( 'ceam-admin' );
		$path  = CEAM_PATH . 'assets/js/ceam-reorder.js';
		$mtime = @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable asset falls back to the plugin version.
		wp_enqueue_script(
			'ceam-reorder',
			CEAM_URL . 'assets/js/ceam-reorder.js',
			array( 'jquery', 'jquery-ui-sortable', 'jquery-touch-punch' ),
			false !== $mtime ? (string) $mtime : CEAM_VERSION,
			true
		);
		wp_localize_script(
			'ceam-reorder',
			'ceamReorderL10n',
			array(
				'saving' => __( 'Saving order...', 'cosplay-event-attendees-manager' ),
				'saved'  => __( 'Order saved.', 'cosplay-event-attendees-manager' ),
				'error'  => CEAM_Faults::tag( 'CEAM-GEN-008', __( 'The order could not be saved. The previous order has been restored.', 'cosplay-event-attendees-manager' ) ),
			)
		);
	}

	/**
	 * A stable fingerprint for a list state.
	 *
	 * Screens include this in the reorder context and compare
	 * it with the current records before saving. A page left
	 * open while another administrator changes the list is
	 * therefore refused instead of overwriting the newer list.
	 *
	 * @param mixed $value JSON-encodable list state.
	 * @return string SHA-256 fingerprint.
	 */
	public static function fingerprint( $value ) {
		return hash( 'sha256', (string) wp_json_encode( $value ) );
	}

	/**
	 * Clamp a posted actual position to 1..count.
	 *
	 * @param mixed    $raw     Posted value.
	 * @param int      $count   Highest valid position.
	 * @param int|null $default Position for a missing or non-numeric value.
	 * @return int
	 */
	public static function clamp_position( $raw, $count, $default = null ) {
		$count = max( 1, (int) $count );
		if ( null === $raw || ! is_numeric( $raw ) ) {
			$raw = null === $default ? $count : $default;
		}
		return min( $count, max( 1, (int) $raw ) );
	}

	/**
	 * Move one item to an actual position by removing and
	 * inserting it. Everything between shifts; this is never
	 * a swap.
	 *
	 * @param array  $items    Current scalar item identifiers.
	 * @param mixed  $item     Item to move.
	 * @param mixed  $position Requested 1..N position.
	 * @return array|null Reordered items, or null when absent.
	 */
	public static function move( $items, $item, $position ) {
		$items = array_values( $items );
		$index = null;
		foreach ( $items as $candidate_index => $candidate ) {
			if ( (string) $candidate === (string) $item ) {
				$index = $candidate_index;
				break;
			}
		}
		if ( null === $index ) {
			return null;
		}
		$held = $items[ $index ];
		array_splice( $items, $index, 1 );
		$target = self::clamp_position( $position, count( $items ) + 1, $index + 1 ) - 1;
		array_splice( $items, $target, 0, array( $held ) );
		return $items;
	}

	/**
	 * Insert a new item at an actual position.
	 *
	 * @param array $items    Current items.
	 * @param mixed $item     New item.
	 * @param mixed $position Requested 1..N+1 position.
	 * @return array
	 */
	public static function insert( $items, $item, $position ) {
		$items  = array_values( $items );
		$target = self::clamp_position( $position, count( $items ) + 1, count( $items ) + 1 ) - 1;
		array_splice( $items, $target, 0, array( $item ) );
		return $items;
	}

	/**
	 * Validate that a posted order is exactly the current item
	 * set: same count, no duplicates, nothing missing and
	 * nothing from another scope.
	 *
	 * @param array $posted  Posted scalar identifiers.
	 * @param array $current Current scalar identifiers.
	 * @return array|null Current values in posted order, or null.
	 */
	public static function valid_order( $posted, $current ) {
		$current = array_values( $current );
		if ( ! is_array( $posted ) || count( $posted ) !== count( $current ) ) {
			return null;
		}
		$by_key = array();
		foreach ( $current as $item ) {
			$key = (string) $item;
			if ( isset( $by_key[ $key ] ) ) {
				return null;
			}
			$by_key[ $key ] = $item;
		}
		$ordered = array();
		$seen    = array();
		foreach ( $posted as $item ) {
			if ( ! is_scalar( $item ) ) {
				return null;
			}
			$key = (string) $item;
			if ( ! isset( $by_key[ $key ] ) || isset( $seen[ $key ] ) ) {
				return null;
			}
			$seen[ $key ] = true;
			$ordered[]    = $by_key[ $key ];
		}
		return $ordered;
	}

	/**
	 * The scalar context posted with a reorder request.
	 *
	 * @return array String keys and string values.
	 */
	public static function context() {
		$context = isset( $_POST['ceam_reorder_context'] ) && is_array( $_POST['ceam_reorder_context'] ) ? wp_unslash( $_POST['ceam_reorder_context'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every scalar is sanitised below and checked by the owning screen.
		$clean   = array();
		foreach ( $context as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$clean[ sanitize_key( $key ) ] = sanitize_text_field( (string) $value );
			}
		}
		return $clean;
	}

	/**
	 * The item identifiers posted by a drag save.
	 *
	 * @return array Strings.
	 */
	public static function posted_order() {
		$order = isset( $_POST['ceam_reorder_order'] ) && is_array( $_POST['ceam_reorder_order'] ) ? wp_unslash( $_POST['ceam_reorder_order'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every scalar is sanitised below and exact-set checked by the owning screen.
		$clean = array();
		foreach ( $order as $item ) {
			if ( is_scalar( $item ) ) {
				$clean[] = sanitize_text_field( (string) $item );
			}
		}
		return $clean;
	}

	/**
	 * The item posted by a position form.
	 *
	 * @return string
	 */
	public static function posted_item() {
		return isset( $_POST['ceam_reorder_item'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_reorder_item'] ) ) : '';
	}

	/**
	 * The raw position posted by a position form.
	 *
	 * @return string|null
	 */
	public static function posted_position() {
		return isset( $_POST['ceam_reorder_position'] ) ? sanitize_text_field( wp_unslash( $_POST['ceam_reorder_position'] ) ) : null;
	}

	/**
	 * Capability, nonce and database gate for AJAX endpoints.
	 *
	 * @param string $nonce_action Nonce action to verify.
	 * @return void
	 */
	public static function ajax_access( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::ajax_error( CEAM_Faults::tag( 'CEAM-GEN-001', __( 'You do not have permission to reorder this list.', 'cosplay-event-attendees-manager' ) ), 403 );
		}
		CEAM_Faults::check_ajax_referer( $nonce_action );
		if ( CEAM_DB_VERSION !== get_option( 'ceam_db_version' ) ) {
			self::ajax_error( CEAM_Faults::tag( 'CEAM-GEN-003', __( 'The database is not ready.', 'cosplay-event-attendees-manager' ) ), 503 );
		}
	}

	/**
	 * Send a plain AJAX reorder error.
	 *
	 * @param string $message Message for the status line.
	 * @param int    $status  HTTP status.
	 * @return void
	 */
	public static function ajax_error( $message, $status = 400 ) {
		wp_send_json_error( array( 'message' => $message ), $status );
	}

	/**
	 * Send a successful AJAX reorder response.
	 *
	 * @param string $fingerprint New list fingerprint.
	 * @return void
	 */
	public static function ajax_success( $fingerprint ) {
		wp_send_json_success(
			array(
				'message'     => __( 'Order saved.', 'cosplay-event-attendees-manager' ),
				'fingerprint' => $fingerprint,
			)
		);
	}

	/**
	 * The shared aria-live status line for drag saves.
	 *
	 * @param string $id Element ID.
	 * @return string HTML.
	 */
	public static function status( $id ) {
		return '<p id="' . esc_attr( $id ) . '" class="ceam-reorder-status" aria-live="polite"></p>';
	}

	/**
	 * Data attributes that turn a container into a shared
	 * reorder list. The caller adds the ceam-reorder-list class
	 * and marks each direct item ceam-reorder-item with a
	 * data-ceam-reorder-id attribute.
	 *
	 * @param string $ajax_action  AJAX action name.
	 * @param string $nonce_action Nonce action.
	 * @param array  $context      Scalar scope values, including fingerprint.
	 * @param string $status_id    Status element ID.
	 * @param bool   $indexed      Whether item IDs are list indexes.
	 * @return string Escaped attributes, with a leading space.
	 */
	public static function list_attributes( $ajax_action, $nonce_action, $context, $status_id, $indexed = false ) {
		return ' data-ceam-reorder-action="' . esc_attr( $ajax_action ) . '"'
			. ' data-ceam-reorder-nonce="' . esc_attr( wp_create_nonce( $nonce_action ) ) . '"'
			. ' data-ceam-reorder-context="' . esc_attr( (string) wp_json_encode( $context ) ) . '"'
			. ' data-ceam-reorder-status="' . esc_attr( $status_id ) . '"'
			. ( $indexed ? ' data-ceam-reorder-indexed="1"' : '' );
	}

	/**
	 * The shared drag handle and position form for one item.
	 *
	 * @param array $args {
	 *     @type string $post_action  admin-post action.
	 *     @type string $nonce_action Nonce action.
	 *     @type mixed  $item         Stable ID/key, or index for FAQs.
	 *     @type int    $position     Actual current position.
	 *     @type int    $count        Items in this scope.
	 *     @type string $label        Item label for accessible names.
	 *     @type array  $context      Scalar scope values, including fingerprint.
	 *     @type bool   $enabled      Whether controls are active.
	 * }
	 * @return string HTML.
	 */
	public static function controls( $args ) {
		$position = max( 1, (int) $args['position'] );
		if ( isset( $args['enabled'] ) && ! $args['enabled'] ) {
			return '<span class="ceam-reorder-position-static">' . esc_html( number_format_i18n( $position ) ) . '</span>';
		}
		$context = isset( $args['context'] ) && is_array( $args['context'] ) ? $args['context'] : array();
		$id      = 'ceam-reorder-position-' . md5( $args['post_action'] . '|' . (string) $args['item'] . '|' . (string) wp_json_encode( $context ) );
		$html    = '<span class="ceam-reorder-controls">';
		$html   .= '<span class="ceam-reorder-handle dashicons dashicons-move" aria-hidden="true" title="' . esc_attr__( 'Drag to reorder', 'cosplay-event-attendees-manager' ) . '"></span>';
		$html   .= '<form class="ceam-reorder-position-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html   .= '<input type="hidden" name="action" value="' . esc_attr( $args['post_action'] ) . '">';
		$html   .= '<input type="hidden" class="ceam-reorder-item-field" name="ceam_reorder_item" value="' . esc_attr( (string) $args['item'] ) . '">';
		foreach ( $context as $key => $value ) {
			$html .= '<input type="hidden" class="ceam-reorder-context-field' . ( 'fingerprint' === $key ? ' ceam-reorder-fingerprint' : '' ) . '" name="ceam_reorder_context[' . esc_attr( $key ) . ']" value="' . esc_attr( (string) $value ) . '">';
		}
		$html .= wp_nonce_field( $args['nonce_action'], '_wpnonce', true, false );
		$html .= '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html(
			sprintf(
				// translators: %s: item label.
				__( 'Position for %s', 'cosplay-event-attendees-manager' ),
				$args['label']
			)
		) . '</label>';
		$html .= '<input id="' . esc_attr( $id ) . '" class="ceam-reorder-position" type="number" name="ceam_reorder_position" min="1" max="' . esc_attr( max( 1, (int) $args['count'] ) ) . '" step="1" value="' . esc_attr( $position ) . '">';
		$html .= '<button type="submit" class="button button-small ceam-reorder-move">' . esc_html__( 'Move', 'cosplay-event-attendees-manager' ) . '</button>';
		$html .= '</form></span>';
		return $html;
	}

	/**
	 * Renumber database rows 1..N in the supplied order.
	 *
	 * The caller validates the exact scope first and owns any
	 * transaction. The common scope columns are included in
	 * every update as a second guard.
	 *
	 * @param string $table Table name from CEAM_Database.
	 * @param array  $ids   Row IDs in final order.
	 * @param array  $where Common scope columns.
	 * @return bool Whether every update succeeded.
	 */
	public static function renumber_database( $table, $ids, $where = array() ) {
		global $wpdb;
		$now = current_time( 'mysql' );
		foreach ( array_values( $ids ) as $index => $id ) {
			$row_where       = $where;
			$row_where['id'] = (int) $id;
			$result          = $wpdb->update(
				$table,
				array(
					'sort_order' => $index + 1,
					'updated_at' => $now,
				),
				$row_where
			);
			if ( false === $result ) {
				return false;
			}
		}
		return true;
	}
}
