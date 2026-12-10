( function ( $ ) {
	'use strict';

	function items( $list ) {
		return $list.children( '.ceam-reorder-item' );
	}

	function renumber( $list ) {
		items( $list ).each( function ( index ) {
			$( this ).find( '.ceam-reorder-position' ).first().val( index + 1 );
		} );
	}

	function restore( $list, previous ) {
		$.each( previous, function ( index, element ) {
			$list.append( element );
		} );
		renumber( $list );
	}

	function setStatus( $list, message, isError ) {
		var id = $list.attr( 'data-ceam-reorder-status' );
		var $status = id ? $( '#' + id ) : $();
		$status.text( message || '' ).toggleClass( 'ceam-reorder-status-error', !! isError );
	}

	function context( $list ) {
		try {
			return JSON.parse( $list.attr( 'data-ceam-reorder-context' ) || '{}' );
		} catch ( error ) {
			return {};
		}
	}

	function updateFingerprint( $list, fingerprint ) {
		if ( ! fingerprint ) {
			return;
		}
		var values = context( $list );
		values.fingerprint = fingerprint;
		$list.attr( 'data-ceam-reorder-context', JSON.stringify( values ) );
		$list.find( '.ceam-reorder-fingerprint' ).val( fingerprint );
	}

	function updateIndexedControls( $list ) {
		if ( '1' !== $list.attr( 'data-ceam-reorder-indexed' ) ) {
			return;
		}
		items( $list ).each( function ( index ) {
			var $item = $( this );
			$item.attr( 'data-ceam-reorder-id', index );
			$item.find( '.ceam-reorder-item-field' ).val( index );
			$item.find( '.ceam-reorder-index-link' ).each( function () {
				var parameter = $( this ).attr( 'data-ceam-index-param' );
				if ( ! parameter ) {
					return;
				}
				var url = new URL( this.href, window.location.href );
				url.searchParams.set( parameter, index );
				this.href = url.toString();
			} );
		} );
	}

	$( function () {
		$( '.ceam-reorder-list' ).each( function () {
			var $list = $( this );
			var previous = [];
			var saving = false;

			if ( items( $list ).length < 2 || ! $.fn.sortable ) {
				return;
			}

			$list.sortable( {
				items: '> .ceam-reorder-item',
				handle: '.ceam-reorder-handle',
				axis: 'y',
				containment: 'parent',
				tolerance: 'pointer',
				placeholder: 'ceam-reorder-placeholder',
				forcePlaceholderSize: true,
				helper: function ( event, item ) {
					var $helper = item.clone();
					$helper.children().each( function ( index ) {
						$( this ).width( item.children().eq( index ).width() );
					} );
					return $helper;
				},
				start: function () {
					previous = items( $list ).toArray();
				},
				update: function () {
					if ( saving ) {
						restore( $list, previous );
						return;
					}
					saving = true;
					$list.sortable( 'disable' );
					$list.find( '.ceam-reorder-move, .ceam-reorder-position' ).prop( 'disabled', true );
					renumber( $list );
					setStatus( $list, ceamReorderL10n.saving, false );

					var order = items( $list ).map( function () {
						return $( this ).attr( 'data-ceam-reorder-id' );
					} ).get();

					$.post( window.ajaxurl, {
						action: $list.attr( 'data-ceam-reorder-action' ),
						_ajax_nonce: $list.attr( 'data-ceam-reorder-nonce' ),
						ceam_reorder_context: context( $list ),
						ceam_reorder_order: order
					} ).done( function ( response ) {
						if ( ! response || ! response.success ) {
							restore( $list, previous );
							setStatus( $list, response && response.data && response.data.message ? response.data.message : ceamReorderL10n.error, true );
							return;
						}
						updateIndexedControls( $list );
						updateFingerprint( $list, response.data && response.data.fingerprint );
						renumber( $list );
						setStatus( $list, response.data && response.data.message ? response.data.message : ceamReorderL10n.saved, false );
					} ).fail( function ( request ) {
						restore( $list, previous );
						var message = request.responseJSON && request.responseJSON.data && request.responseJSON.data.message;
						setStatus( $list, message || ceamReorderL10n.error, true );
					} ).always( function () {
						saving = false;
						$list.find( '.ceam-reorder-move, .ceam-reorder-position' ).prop( 'disabled', false );
						$list.sortable( 'enable' );
					} );
				}
			} );
		} );
	} );
} )( jQuery );
