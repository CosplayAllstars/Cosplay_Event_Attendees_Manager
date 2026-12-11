/*
 * Cosplay Event Attendees Manager - fault-code links (0.53.0).
 *
 * Loaded on CEAM admin screens only, for administrators only.
 * A fault code in square brackets in the screen's text, for
 * example [CEAM-EVENT-005], becomes a link to that code in
 * Admin Help. This is an enhancement and nothing more: the
 * code is printed by the server either way, so without
 * JavaScript it can still be read and copied into the Admin
 * Help search.
 *
 * Text nodes only, built with createElement and textContent,
 * so nothing on the screen is ever re-read as markup. Links,
 * form fields, code and preformatted text, scripts, styles
 * and anything editable are left exactly as they are.
 */
( function () {
	'use strict';

	var settings = window.ceamAdminHelp || {};
	if ( ! settings.helpUrl ) {
		return;
	}

	var CODE = /\[(CEAM-[A-Z]+-[0-9]{3})\]/g;
	var SKIPPED = {
		A: true,
		BUTTON: true,
		CODE: true,
		INPUT: true,
		OPTION: true,
		PRE: true,
		SCRIPT: true,
		SELECT: true,
		STYLE: true,
		TEXTAREA: true,
		TITLE: true
	};

	function skipped( node ) {
		for ( var element = node.parentNode; element && 1 === element.nodeType; element = element.parentNode ) {
			if ( SKIPPED[ element.tagName ] || element.isContentEditable ) {
				return true;
			}
		}
		return false;
	}

	function codeUrl( code ) {
		return settings.helpUrl +
			( -1 === settings.helpUrl.indexOf( '?' ) ? '?' : '&' ) +
			'ceam_help_code=' + encodeURIComponent( code );
	}

	function linkify( node ) {
		var text = node.nodeValue;
		var fragment = document.createDocumentFragment();
		var last = 0;
		var match;

		CODE.lastIndex = 0;
		while ( null !== ( match = CODE.exec( text ) ) ) {
			fragment.appendChild( document.createTextNode( text.slice( last, match.index ) ) );
			var link = document.createElement( 'a' );
			link.href = codeUrl( match[ 1 ] );
			link.className = 'ceam-fault-code';
			link.textContent = match[ 0 ];
			if ( settings.codeLabel ) {
				link.setAttribute( 'aria-label', settings.codeLabel.replace( '%s', match[ 1 ] ) );
			}
			fragment.appendChild( link );
			last = match.index + match[ 0 ].length;
		}
		if ( ! last ) {
			return;
		}
		fragment.appendChild( document.createTextNode( text.slice( last ) ) );
		node.parentNode.replaceChild( fragment, node );
	}

	function scan( root ) {
		if ( ! root ) {
			return;
		}
		if ( 3 === root.nodeType ) {
			if ( ! skipped( root ) ) {
				linkify( root );
			}
			return;
		}
		if ( 1 !== root.nodeType ) {
			return;
		}
		// Collected before anything is changed, so replacing a
		// text node cannot disturb the walk that found it.
		var walker = document.createTreeWalker( root, window.NodeFilter.SHOW_TEXT );
		var nodes = [];
		var node;
		while ( null !== ( node = walker.nextNode() ) ) {
			if ( -1 !== node.nodeValue.indexOf( '[CEAM-' ) && ! skipped( node ) ) {
				nodes.push( node );
			}
		}
		nodes.forEach( function ( textNode ) {
			if ( textNode.parentNode ) {
				linkify( textNode );
			}
		} );
	}

	function start() {
		var root = document.getElementById( 'wpbody-content' ) || document.body;
		if ( ! root ) {
			return;
		}
		scan( root );

		// A refusal can arrive after the screen has loaded - the
		// shared reorder status line is filled in by script - so
		// text added later is treated the same way. A link made
		// here is a link, and links are skipped, so this cannot
		// chase its own tail.
		if ( window.MutationObserver ) {
			var observer = new window.MutationObserver( function ( records ) {
				records.forEach( function ( record ) {
					if ( 'characterData' === record.type ) {
						scan( record.target );
						return;
					}
					Array.prototype.forEach.call( record.addedNodes, scan );
				} );
			} );
			observer.observe( root, {
				childList: true,
				characterData: true,
				subtree: true
			} );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
