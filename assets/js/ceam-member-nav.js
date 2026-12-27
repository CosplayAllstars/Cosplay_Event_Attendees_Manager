/*
 * Members Menu grouping (0.98.0).
 *
 * The Members Menu on the member pages is a WordPress
 * navigation block carrying the class ceam-member-nav; its
 * markup belongs to the pages, not the plugin. This script
 * tidies that menu in the browser only: it regroups the flat
 * list into Mine, Events, Characters and People, each with a
 * heading that folds the group away, and leaves Log out
 * standing on its own at the bottom, as it does now.
 *
 * Items are matched by their label, so renaming a group
 * heading in the plugin is impossible to get wrong: if too
 * few of the menu's labels are recognised (fewer than four),
 * the script leaves the menu exactly as it found it. Any
 * item whose label is not recognised lands in a More group
 * rather than being lost. With no JavaScript the menu stays
 * the flat list it has always been.
 *
 * On wide screens every group starts open. On narrow
 * screens (921px and below, the site's own breakpoint, where
 * the sidebar stacks above the content) every group except
 * the one holding the current page starts folded, so the
 * menu is four headings tall instead of ten links.
 */
( function () {
	'use strict';

	var GROUPS = [
		{ key: 'mine', label: 'Mine', items: [ 'My Dashboard', 'My Profile' ] },
		{ key: 'events', label: 'Events', items: [ 'Upcoming Events', 'My Event Registrations', 'Event Registration' ] },
		{ key: 'characters', label: 'Characters', items: [ 'Character Directory', 'Character Proposal', 'Event Characters' ] },
		{ key: 'people', label: 'People', items: [ 'Members Directory', 'Cosplay Groups' ] }
	];
	var LOGOUT_LABELS = [ 'Logout', 'Log Out' ];
	var MIN_MATCHED = 4;

	function normalise( text ) {
		return String( text || '' ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' ).toLowerCase();
	}

	/*
	 * Pure grouping plan over a list of labels, kept separate
	 * from the DOM work so it can be tested on its own.
	 * Returns null when too few labels are recognised.
	 * Otherwise: { groups: [ { key, label, indexes } ],
	 * more: [ indexes ], logout: [ indexes ] }, with indexes
	 * in the menu's own order inside each group.
	 */
	function plan( labels ) {
		var wanted = {};
		GROUPS.forEach( function ( group ) {
			group.items.forEach( function ( item ) {
				wanted[ normalise( item ) ] = group.key;
			} );
		} );
		var logoutWanted = {};
		LOGOUT_LABELS.forEach( function ( item ) {
			logoutWanted[ normalise( item ) ] = true;
		} );
		var byGroup = {};
		GROUPS.forEach( function ( group ) {
			byGroup[ group.key ] = [];
		} );
		var more = [];
		var logout = [];
		var matched = 0;
		labels.forEach( function ( label, index ) {
			var key = normalise( label );
			if ( logoutWanted[ key ] ) {
				logout.push( index );
			} else if ( wanted[ key ] ) {
				byGroup[ wanted[ key ] ].push( index );
				matched++;
			} else {
				more.push( index );
			}
		} );
		if ( matched < MIN_MATCHED ) {
			return null;
		}
		var groups = [];
		GROUPS.forEach( function ( group ) {
			if ( byGroup[ group.key ].length ) {
				groups.push( { key: group.key, label: group.label, indexes: byGroup[ group.key ] } );
			}
		} );
		return { groups: groups, more: more, logout: logout };
	}

	function itemLabel( li ) {
		var link = li.querySelector( 'a' );
		return link ? link.textContent : li.textContent;
	}

	function isCurrent( li ) {
		if ( li.classList.contains( 'current-menu-item' ) ) {
			return true;
		}
		var link = li.querySelector( 'a' );
		return !! ( link && link.getAttribute( 'aria-current' ) === 'page' );
	}

	function buildGroup( doc, groupLabel, items, startClosed ) {
		var wrap = doc.createElement( 'li' );
		wrap.className = 'ceam-mnav-group' + ( startClosed ? ' ceam-mnav-closed' : '' );
		var toggle = doc.createElement( 'button' );
		toggle.type = 'button';
		toggle.className = 'ceam-mnav-toggle';
		toggle.setAttribute( 'aria-expanded', startClosed ? 'false' : 'true' );
		var text = doc.createElement( 'span' );
		text.className = 'ceam-mnav-toggle-label';
		text.textContent = groupLabel;
		var chevron = doc.createElement( 'span' );
		chevron.className = 'ceam-mnav-chevron';
		chevron.setAttribute( 'aria-hidden', 'true' );
		chevron.textContent = '▾';
		toggle.appendChild( text );
		toggle.appendChild( chevron );
		var list = doc.createElement( 'ul' );
		list.className = 'ceam-mnav-items';
		items.forEach( function ( li ) {
			list.appendChild( li );
		} );
		toggle.addEventListener( 'click', function () {
			var closed = wrap.classList.toggle( 'ceam-mnav-closed' );
			toggle.setAttribute( 'aria-expanded', closed ? 'false' : 'true' );
		} );
		wrap.appendChild( toggle );
		wrap.appendChild( list );
		return wrap;
	}

	function enhance( nav ) {
		var container = nav.querySelector( 'ul.wp-block-navigation__container' );
		if ( ! container ) {
			return;
		}
		var items = Array.prototype.slice.call( container.children );
		if ( ! items.length ) {
			return;
		}
		var labels = items.map( itemLabel );
		var grouped = plan( labels );
		if ( ! grouped ) {
			return;
		}
		var narrow = window.matchMedia && window.matchMedia( '(max-width: 921px)' ).matches;
		var doc = nav.ownerDocument;
		var fragment = doc.createDocumentFragment();
		grouped.groups.forEach( function ( group ) {
			var groupItems = group.indexes.map( function ( index ) {
				return items[ index ];
			} );
			var holdsCurrent = groupItems.some( isCurrent );
			fragment.appendChild( buildGroup( doc, group.label, groupItems, narrow && ! holdsCurrent ) );
		} );
		if ( grouped.more.length ) {
			var moreItems = grouped.more.map( function ( index ) {
				return items[ index ];
			} );
			fragment.appendChild( buildGroup( doc, 'More', moreItems, narrow && ! moreItems.some( isCurrent ) ) );
		}
		grouped.logout.forEach( function ( index ) {
			items[ index ].classList.add( 'ceam-mnav-standalone' );
			fragment.appendChild( items[ index ] );
		} );
		container.appendChild( fragment );
		nav.classList.add( 'ceam-mnav-enhanced' );
	}

	function init() {
		var navs = document.querySelectorAll( 'nav.ceam-member-nav' );
		Array.prototype.forEach.call( navs, enhance );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}

	/* Exposed for the build harness only. */
	if ( typeof window !== 'undefined' ) {
		window.CEAMMemberNav = { plan: plan };
	}
}() );
