/**
 * Softtara Live Chat: agent workspace (chats and saved replies).
 *
 * A small single-page app in plain JavaScript (no build step) that talks only
 * to the plugin's REST API. All user-written text is inserted with
 * textContent; nothing is built from HTML strings.
 */
( function () {
	'use strict';

	var C = window.SofttaraDesk;
	var mount = document.getElementById( 'stlc-workspace' );
	if ( ! C || ! mount ) {
		return;
	}
	document.body.classList.add( 'stlc-ws-active' );

	/* Helpers ----------------------------------------------------------- */

	function fmt( str, args ) {
		var i = 0;
		return String( str )
			.replace( /%(\d+)\$[sd]/g, function ( m, n ) { return String( args[ n - 1 ] ); } )
			.replace( /%[sd]/g, function () { return String( args[ i++ ] ); } )
			.replace( /%%/g, '%' );
	}

	function t( key ) {
		var parts = key.split( '.' );
		var v = C.i18n;
		parts.forEach( function ( p ) { v = v ? v[ p ] : undefined; } );
		return fmt( v === undefined ? key : v, Array.prototype.slice.call( arguments, 1 ) );
	}

	function h( tag, attrs, children ) {
		var el = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( k === 'text' ) {
				el.textContent = v;
			} else if ( k === 'on' ) {
				Object.keys( v ).forEach( function ( ev ) { el.addEventListener( ev, v[ ev ] ); } );
			} else if ( k === 'class' ) {
				el.className = v;
			} else if ( k === 'value' ) {
				el.value = v;
			} else {
				el.setAttribute( k, v === true ? '' : v );
			}
		} );
		( children || [] ).forEach( function ( c ) {
			if ( c !== null && c !== undefined && c !== false ) {
				el.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return el;
	}

	function clear( el ) {
		while ( el.firstChild ) {
			el.removeChild( el.firstChild );
		}
		return el;
	}

	function svg( d ) {
		var s = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		s.setAttribute( 'viewBox', '0 0 24 24' );
		s.setAttribute( 'aria-hidden', 'true' );
		s.setAttribute( 'fill', 'none' );
		s.setAttribute( 'stroke', 'currentColor' );
		s.setAttribute( 'stroke-width', '2' );
		s.setAttribute( 'stroke-linecap', 'round' );
		s.setAttribute( 'stroke-linejoin', 'round' );
		var p = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		p.setAttribute( 'd', d );
		s.appendChild( p );
		return s;
	}

	var ICON = {
		clip: 'M20 12l-7.5 7.5a5 5 0 01-7-7L13 5a3.5 3.5 0 015 5l-7.5 7.5a2 2 0 01-3-3L14 8',
		saved: 'M6 3h12v18l-6-4-6 4z',
		back: 'M15 6l-6 6 6 6',
		overview: 'M4 4h7v7H4zM13 4h7v4h-7zM13 10h7v10h-7zM4 13h7v7H4z',
		chats: 'M4 5h16v11H10l-6 4z M8 9h8M8 12h5',
		tickets: 'M4 7a2 2 0 002-2h12a2 2 0 002 2v3a2 2 0 000 4v3a2 2 0 00-2 2H6a2 2 0 00-2-2v-3a2 2 0 000-4z M10 5v14',
		contacts: 'M9 11a4 4 0 100-8 4 4 0 000 8z M2 21v-1a6 6 0 0112 0v1 M16 3.5a4 4 0 010 7.5 M22 21v-1a6 6 0 00-4-5.6',
		reports: 'M4 20V11 M10 20V5 M16 20v-6 M21 20H3',
		replies: 'M5 5h14v10H9l-4 4z M9 9h6',
		team: 'M12 11a4 4 0 100-8 4 4 0 000 8z M5 21v-1a7 7 0 0114 0v1',
		me: 'M12 12a4 4 0 100-8 4 4 0 000 8z M4 21a8 8 0 0116 0 M18 4l2 2-2 2',
		settings: 'M4 6h9 M17 6h3 M4 12h3 M11 12h9 M4 18h11 M19 18h1 M15 4v4 M9 10v4 M17 16v4',
		status: 'M3 12h4l3-7 4 14 3-7h4',
		sound: 'M4 9v6h4l5 4V5L8 9z M17 9.5a3.5 3.5 0 010 5',
		soundOff: 'M4 9v6h4l5 4V5L8 9z M17 10l4 4 M21 10l-4 4',
		bell: 'M6 16v-5a6 6 0 0112 0v5l1.5 2h-15z M10 20.5a2 2 0 004 0',
		send: 'M4 12l16-8-6 16-2-7z M12 13l8-9',
		check: 'M5 12l5 5 9-10',
		info: 'M12 8h.01 M11 12h1v5h1 M12 21a9 9 0 100-18 9 9 0 000 18z',
		alert: 'M12 8v5 M12 16h.01 M12 3l9.5 17h-19z',
		whatsapp: 'M4 20l1.4-4.2A8 8 0 1 1 8.2 18.6z M9 9.5c0 3 2.5 5.5 5.5 5.5',
		globe: 'M12 21a9 9 0 100-18 9 9 0 000 18z M3 12h18 M12 3a14 14 0 010 18a14 14 0 010-18z',
		close: 'M6 6l12 12 M18 6L6 18'
	};

	/** Decorative drawing from simple shapes (hidden from screen readers). */
	function drawing( cls, box, shapes ) {
		var art = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		art.setAttribute( 'viewBox', box );
		art.setAttribute( 'aria-hidden', 'true' );
		art.setAttribute( 'class', cls );
		shapes.forEach( function ( x ) {
			var el = document.createElementNS( 'http://www.w3.org/2000/svg', x[ 0 ] );
			Object.keys( x[ 1 ] ).forEach( function ( k ) { el.setAttribute( k, x[ 1 ][ k ] ); } );
			art.appendChild( el );
		} );
		return art;
	}

	/**
	 * Optional note from the plugin's authors (administrators only; the server
	 * decides when it shows). "Remind me later" and close put it off for
	 * 7, 20, then 30 days; "Don't show again" is permanent.
	 */
	function servicesBanner( cfg ) {
		var tx = cfg.text;
		var slim = cfg.variant === 'slim';
		var section;
		function choose( choice ) {
			request( 'POST', 'services-banner', { json: { choice: choice } } ).then( function () {
				section.classList.add( 'leaving' );
				window.setTimeout( function () { section.remove(); }, 220 );
			} ).catch( failAlert );
		}
		function textBtn( label, choice ) {
			return h( 'button', { type: 'button', class: 'ws-promo-link', text: label, on: { click: function () { choose( choice ); } } } );
		}
		var actions = h( 'div', { class: 'ws-promo-actions' }, [
			h( 'a', { class: 'ws-promo-wa', href: cfg.whatsapp, target: '_blank', rel: 'noopener noreferrer' }, [ svg( ICON.whatsapp ), slim ? tx.whatsappShort : tx.whatsapp ] ),
			h( 'a', { class: 'ws-promo-site', href: cfg.site, target: '_blank', rel: 'noopener noreferrer' }, [ svg( ICON.globe ), slim ? tx.visitShort : tx.visit ] ),
			slim ? null : h( 'span', { class: 'ws-promo-call', text: fmt( tx.call, [ cfg.phone ] ) } ),
			h( 'span', { class: 'ws-spacer' } ),
			h( 'span', { class: 'ws-promo-dismiss' }, [ slim ? null : textBtn( tx.later, 'later' ), textBtn( tx.never, 'never' ) ] )
		] );
		var body = slim
			? h( 'div', { class: 'ws-promo-body' }, [ h( 'p', { class: 'ws-promo-text' }, [ h( 'strong', { id: 'ws-promo-title', text: tx.slimTitle } ), ' ' + tx.slimBody ] ), actions ] )
			: h( 'div', { class: 'ws-promo-body' }, [
				h( 'p', { class: 'ws-promo-from', text: tx.from } ),
				h( 'h3', { class: 'ws-promo-title', id: 'ws-promo-title', text: tx.title } ),
				h( 'p', { class: 'ws-promo-text', text: tx.body } ),
				actions
			] );
		var art = slim ? null : drawing( 'ws-promo-art', '0 0 216 144', [
			[ 'rect', { x: 1, y: 1, width: 214, height: 142, rx: 12, class: 'frame' } ],
			[ 'rect', { x: 1, y: 1, width: 214, height: 22, rx: 12, class: 'bar' } ],
			[ 'circle', { cx: 15, cy: 12, r: 3.5, class: 'dim' } ], [ 'circle', { cx: 27, cy: 12, r: 3.5, class: 'dim' } ], [ 'circle', { cx: 39, cy: 12, r: 3.5, class: 'dim' } ],
			[ 'rect', { x: 14, y: 34, width: 112, height: 10, rx: 5, class: 'ink' } ],
			[ 'rect', { x: 14, y: 51, width: 88, height: 7, rx: 3.5, class: 'dim' } ],
			[ 'rect', { x: 14, y: 64, width: 54, height: 16, rx: 8, class: 'go' } ],
			[ 'rect', { x: 138, y: 32, width: 64, height: 50, rx: 8, class: 'sky' } ],
			[ 'path', { d: 'M146 74l14-16 10 10 8-7 16 13z', class: 'hill' } ],
			[ 'rect', { x: 14, y: 94, width: 56, height: 36, rx: 7, class: 'card' } ],
			[ 'rect', { x: 80, y: 94, width: 56, height: 36, rx: 7, class: 'card' } ],
			[ 'rect', { x: 146, y: 94, width: 56, height: 36, rx: 7, class: 'card' } ]
		] );
		section = h( 'section', { class: 'ws-promo' + ( slim ? ' is-slim' : '' ), 'aria-labelledby': 'ws-promo-title' }, [
			h( 'span', { class: 'ws-promo-mark', 'aria-hidden': 'true', text: 'S' } ),
			body,
			art,
			h( 'button', { type: 'button', class: 'ws-promo-close', 'aria-label': tx.close, title: tx.close, on: { click: function () { choose( 'later' ); } } }, [ svg( ICON.close ) ] )
		] );
		return section;
	}


	/** Initials avatar; the colour comes from the name, so it stays the same everywhere. */
	function avatar( name, size ) {
		var clean = String( name || '?' ).replace( /[^\p{L}\p{N} ]/gu, ' ' ).trim();
		var parts = clean.split( /\s+/ ).filter( Boolean );
		var ini = ( parts.length > 1 ? parts[ 0 ].charAt( 0 ) + parts[ parts.length - 1 ].charAt( 0 ) : clean.slice( 0, 2 ) ).toUpperCase() || '?';
		var hash = 0;
		for ( var i = 0; i < clean.length; i++ ) {
			hash = ( hash * 31 + clean.charCodeAt( i ) ) % 360;
		}
		var el = h( 'span', { class: 'ws-avatar' + ( size ? ' ' + size : '' ), 'aria-hidden': 'true', text: ini } );
		el.style.setProperty( '--hue', String( hash ) );
		return el;
	}

	/**
	 * Avatar inside a ring that fills as a visitor waits and changes colour:
	 * teal under 2 minutes, amber under 5, red after that. Full at 10 minutes.
	 */
	function waitRing( name, since ) {
		var mins = Math.max( 0, ( Date.now() - new Date( since ).getTime() ) / 60000 );
		var ring = h( 'span', { class: 'ws-ring ' + ( mins < 2 ? 'calm' : ( mins < 5 ? 'warm' : 'hot' ) ) }, [ avatar( name ) ] );
		ring.style.setProperty( '--fill', String( Math.min( 1, mins / 10 ) ) );
		return ring;
	}

	/** Short message in the corner instead of a browser pop-up. */
	function toast( message, kind ) {
		var host = document.getElementById( 'ws-toasts' );
		if ( ! host ) {
			host = h( 'div', { id: 'ws-toasts', class: 'ws-toasts stlc-ws' } );
			document.body.appendChild( host );
		}
		var el = h( 'div', { class: 'ws-toast ' + ( kind || 'info' ), role: kind === 'error' ? 'alert' : 'status' }, [ svg( kind === 'error' ? ICON.alert : ( kind === 'ok' ? ICON.check : ICON.info ) ), h( 'span', { text: message } ) ] );
		host.appendChild( el );
		window.setTimeout( function () {
			el.classList.add( 'leaving' );
			window.setTimeout( function () { el.remove(); }, 300 );
		}, kind === 'error' ? 7000 : 3500 );
	}

	function uid() {
		if ( window.crypto && crypto.randomUUID ) {
			return crypto.randomUUID().replace( /-/g, '' );
		}
		var a = new Uint8Array( 16 );
		crypto.getRandomValues( a );
		return Array.prototype.map.call( a, function ( b ) { return ( '0' + b.toString( 16 ) ).slice( -2 ); } ).join( '' );
	}

	function api( path, query ) {
		var root = C.rest;
		var url = root.indexOf( 'rest_route=' ) !== -1 ? root.replace( /\/?$/, '' ) + '/' + path : root + path;
		var qs = Object.keys( query || {} ).filter( function ( k ) {
			return query[ k ] !== null && query[ k ] !== undefined && query[ k ] !== '';
		} ).map( function ( k ) {
			return encodeURIComponent( k ) + '=' + encodeURIComponent( query[ k ] );
		} ).join( '&' );
		return qs ? url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + qs : url;
	}

	function request( method, path, opts ) {
		opts = opts || {};
		return new Promise( function ( resolve, reject ) {
			var xhr = new XMLHttpRequest();
			xhr.open( method, api( path, opts.query ) );
			xhr.setRequestHeader( 'X-WP-Nonce', C.nonce );
			var body = null;
			if ( opts.form ) {
				body = opts.form;
			} else if ( opts.json ) {
				xhr.setRequestHeader( 'Content-Type', 'application/json' );
				body = JSON.stringify( opts.json );
			}
			xhr.onload = function () {
				var data = null;
				try {
					data = JSON.parse( xhr.responseText );
				} catch ( e ) {}
				var res = { status: xhr.status, data: data || {} };
				if ( xhr.status >= 200 && xhr.status < 300 ) {
					resolve( res );
				} else {
					reject( res );
				}
			};
			xhr.onerror = function () { reject( { status: 0, data: {} } ); };
			xhr.timeout = opts.form ? 120000 : 20000;
			xhr.ontimeout = function () { reject( { status: 0, data: {} } ); };
			xhr.send( body );
		} );
	}

	function errorText( res ) {
		return ( res && res.data && res.data.message ) || t( 'error' );
	}

	function ago( iso ) {
		if ( ! iso ) {
			return '';
		}
		var secs = Math.round( ( Date.now() - new Date( iso ).getTime() ) / 1000 );
		var units = [ [ 'day', 86400 ], [ 'hour', 3600 ], [ 'minute', 60 ] ];
		try {
			var rtf = new Intl.RelativeTimeFormat( C.lang || undefined, { numeric: 'auto', style: 'short' } );
			for ( var i = 0; i < units.length; i++ ) {
				if ( Math.abs( secs ) >= units[ i ][ 1 ] ) {
					return rtf.format( -Math.floor( secs / units[ i ][ 1 ] ), units[ i ][ 0 ] );
				}
			}
			return rtf.format( 0, 'minute' );
		} catch ( e ) {
			return new Date( iso ).toLocaleString();
		}
	}

	function span( iso ) {
		var mins = Math.max( 0, Math.floor( ( Date.now() - new Date( iso ).getTime() ) / 60000 ) );
		return mins < 60 ? mins + 'm' : Math.floor( mins / 60 ) + 'h ' + ( mins % 60 ) + 'm';
	}

	function clock( iso ) {
		if ( ! iso ) {
			return '';
		}
		try {
			return new Intl.DateTimeFormat( C.lang || undefined, { hour: 'numeric', minute: '2-digit' } ).format( new Date( iso ) );
		} catch ( e ) {
			return new Date( iso ).toLocaleTimeString();
		}
	}

	function dateTime( iso ) {
		if ( ! iso ) {
			return '';
		}
		try {
			return new Intl.DateTimeFormat( C.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' } ).format( new Date( iso ) );
		} catch ( e ) {
			return new Date( iso ).toLocaleString();
		}
	}

	function linkify( text ) {
		var frag = document.createDocumentFragment();
		var re = /\bhttps?:\/\/[^\s<>"']+[^\s<>"'.,;:!?)\]]/gi;
		var last = 0;
		var m;
		while ( ( m = re.exec( text ) ) ) {
			frag.appendChild( document.createTextNode( text.slice( last, m.index ) ) );
			frag.appendChild( h( 'a', { href: m[ 0 ], target: '_blank', rel: 'noopener noreferrer nofollow', text: m[ 0 ] } ) );
			last = m.index + m[ 0 ].length;
		}
		frag.appendChild( document.createTextNode( text.slice( last ) ) );
		return frag;
	}

	/* State ------------------------------------------------------------- */

	var S = {
		route: C.route,
		view: 'mine',
		q: '',
		page: 1,
		items: [],
		total: 0,
		fingerprint: '',
		counts: {},
		selected: null,
		conv: null,
		msgs: {},
		order: [],
		lastId: 0,
		firstId: 0,
		hasOlder: false,
		visitorRead: 0,
		mode: 'reply',
		files: [],
		agents: [],
		teams: [],
		canned: null,
		presence: C.me.presence,
		failures: 0,
		timers: {},
		seenQueued: null,
		seenUnread: {},
		alerts: false,
		sound: !! C.soundDefault,
		lastTyping: 0
	};

	try {
		S.alerts = window.localStorage.getItem( 'stlc-desk-alerts' ) === '1' && window.Notification && Notification.permission === 'granted';
		var savedSound = window.localStorage.getItem( 'stlc-desk-sound' );
		if ( savedSound !== null ) {
			S.sound = savedSound === '1';
		}
		var savedView = window.localStorage.getItem( 'stlc-desk-view' );
		if ( savedView ) {
			S.view = savedView;
		}
	} catch ( e ) {}

	/* Shell ------------------------------------------------------------- */

	var els = {};

	function shell() {
		clear( mount );
		var root = mount;
		root.classList.add( 'ws-app' );
		var nav = h( 'ul', { class: 'ws-nav' } );
		var titles = {};
		// Main tabs stay in the bar; setup pages live in the Manage menu.
		var MANAGE = [ 'replies', 'team', 'settings', 'status', 'me' ];
		var manageItems = [];
		[
			[ 'overview', t( 'navOverview' ), C.urls.overview ],
			[ 'chats', t( 'chats' ), C.urls.chats ],
			[ 'tickets', t( 'navTickets' ), C.urls.tickets ],
			[ 'contacts', t( 'navContacts' ), C.urls.contacts ],
			[ 'reports', t( 'navReports' ), C.urls.reports ],
			[ 'replies', t( 'replies' ), C.urls.replies ],
			[ 'team', t( 'navTeam' ), C.urls.team ],
			[ 'me', t( 'navMe' ), C.urls.me ],
			[ 'settings', t( 'navSettings' ), C.urls.settings ],
			[ 'status', t( 'status' ), C.urls.status ]
		].forEach( function ( n ) {
			titles[ n[ 0 ] ] = n[ 1 ];
			if ( n[ 2 ] ) {
				var link = h( 'a', { href: n[ 2 ], 'aria-current': S.route === n[ 0 ] ? 'page' : null, title: n[ 1 ] }, [ svg( ICON[ n[ 0 ] ] || ICON.info ), h( 'span', { class: 'ws-nav-label', text: n[ 1 ] } ) ] );
				if ( n[ 0 ] === 'chats' ) {
					els.navCount = h( 'span', { class: 'ws-nav-count', hidden: true, 'aria-hidden': 'true' } );
					link.appendChild( els.navCount );
				}
				if ( MANAGE.indexOf( n[ 0 ] ) !== -1 ) {
					manageItems.push( [ n[ 0 ], link ] );
				} else {
					nav.appendChild( h( 'li', {}, [ link ] ) );
				}
			}
		} );
		if ( manageItems.length ) {
			nav.appendChild( manageMenu( manageItems ) );
		}
		els.presenceDot = h( 'span', { class: 'dot', 'aria-hidden': 'true' } );
		var presence = null;
		if ( C.me.isAgent ) {
			els.presence = h( 'select', { id: 'ws-presence', on: { change: function () { setPresence( els.presence.value ); } } }, [
				h( 'option', { value: 'online', text: t( 'presenceOnline' ) } ),
				h( 'option', { value: 'away', text: t( 'presenceAway' ) } ),
				h( 'option', { value: 'offline', text: t( 'presenceOffline' ) } )
			] );
			els.presence.value = S.presence;
			presence = h( 'div', { class: 'ws-presence' }, [
				h( 'span', { class: 'ws-me-avatar' }, [ avatar( C.me.name ), els.presenceDot ] ),
				h( 'span', { class: 'ws-me-text' }, [ h( 'strong', { text: C.me.name } ), h( 'label', { for: 'ws-presence', text: t( 'presence' ) } ) ] ),
				els.presence
			] );
		} else {
			presence = h( 'p', { class: 'ws-muted', text: t( 'notAgent' ) } );
		}
		els.alerts = h( 'button', { type: 'button', class: 'ws-alerts ws-iconbtn', on: { click: toggleAlerts } } );
		els.sound = h( 'button', { type: 'button', class: 'ws-alerts ws-iconbtn', on: { click: function () {
			S.sound = ! S.sound;
			store( 'stlc-desk-sound', S.sound ? '1' : '0' );
			paintSound();
			if ( S.sound ) {
				chime();
			}
		} } } );
		els.banner = h( 'p', { class: 'ws-banner', role: 'status', hidden: true, text: t( 'offlineBanner' ) } );
		els.body = h( 'div', { class: 'ws-body' } );
		var brand = h( 'div', { class: 'ws-brand' }, [ h( 'span', { class: 'ws-brand-mark', 'aria-hidden': 'true' }, [ svg( ICON.chats ) ] ), h( 'span', { class: 'ws-brand-name', text: t( 'brandName' ) } ) ] );
		// One bar across the top: brand, navigation, then sound, alerts and status.
		var content = h( 'div', { class: 'ws-content' } );
		root.appendChild( els.topbar = h( 'header', { class: 'ws-top' }, [
			brand,
			h( 'nav', { class: 'ws-topnav', 'aria-label': t( 'brandName' ) }, [ nav ] ),
			h( 'span', { class: 'ws-spacer' } ),
			C.caps.chat_view ? els.sound : null,
			window.Notification ? els.alerts : null,
			presence
		] ) );
		root.appendChild( content );
		// The highlighted tab shows where you are; the heading stays for screen readers.
		content.appendChild( h( 'h2', { class: 'ws-title', text: titles[ S.route ] || t( 'chats' ) } ) );
		content.appendChild( els.banner );
		if ( C.servicesBanner ) {
			content.appendChild( servicesBanner( C.servicesBanner ) );
		}
		// Screens draw into the content column from here on.
		mount = content;
		fitTopbar();
		window.addEventListener( 'resize', function () {
			window.clearTimeout( S.timers.fit );
			S.timers.fit = window.setTimeout( fitTopbar, 120 );
		} );
		paintPresence();
		paintAlerts();
		paintSound();
	}

	/**
	 * "Manage" dropdown: a button that shows and hides a list of links
	 * (disclosure pattern). Escape, a click elsewhere or leaving it closes it.
	 * The list is positioned against the window so nothing can clip it.
	 */
	function manageMenu( items ) {
		// Personal settings go last, after a divider.
		items.sort( function ( a, b ) { return ( a[ 0 ] === 'me' ) - ( b[ 0 ] === 'me' ); } );
		var current = items.some( function ( x ) { return x[ 0 ] === S.route; } );
		var list = h( 'ul', { class: 'ws-more-menu', id: 'ws-more-menu', hidden: true }, items.map( function ( x ) {
			return h( 'li', { class: x[ 0 ] === 'me' ? 'ws-more-sep' : null }, [ x[ 1 ] ] );
		} ) );
		var btn = h( 'button', { type: 'button', class: 'ws-more-btn' + ( current ? ' is-current' : '' ), 'aria-expanded': 'false', 'aria-controls': 'ws-more-menu' }, [
			svg( ICON.settings ),
			h( 'span', { class: 'ws-nav-label', text: t( 'navManage' ) } ),
			svg( 'M7 10l5 5 5-5' )
		] );
		var wrap = h( 'li', { class: 'ws-nav-more' }, [ btn, list ] );
		function place() {
			var r = btn.getBoundingClientRect();
			list.style.top = Math.round( r.bottom + 6 ) + 'px';
			list.style.left = Math.round( Math.max( 8, Math.min( r.left, window.innerWidth - list.offsetWidth - 8 ) ) ) + 'px';
		}
		function setOpen( open, focusBtn ) {
			list.hidden = ! open;
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			if ( open ) {
				place();
			} else if ( focusBtn ) {
				btn.focus();
			}
		}
		btn.addEventListener( 'click', function () { setOpen( list.hidden ); } );
		wrap.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && ! list.hidden ) {
				e.stopPropagation();
				setOpen( false, true );
			}
		} );
		wrap.addEventListener( 'focusout', function ( e ) {
			if ( ! wrap.contains( e.relatedTarget ) ) {
				setOpen( false );
			}
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! wrap.contains( e.target ) ) {
				setOpen( false );
			}
		} );
		window.addEventListener( 'resize', function () { if ( ! list.hidden ) { place(); } } );
		window.addEventListener( 'scroll', function () { if ( ! list.hidden ) { place(); } }, true );
		return wrap;
	}

	/**
	 * Tabs always show their icon and name. When they do not fit beside the
	 * brand and status, they move to their own full-width row (which scrolls
	 * sideways only if even that is too narrow).
	 */
	function fitTopbar() {
		var bar = els.topbar;
		if ( ! bar ) {
			return;
		}
		bar.classList.remove( 'stacked' );
		var row = bar.querySelector( '.ws-topnav' );
		if ( window.matchMedia( '(max-width: 782px)' ).matches || row.scrollWidth > row.clientWidth + 1 ) {
			bar.classList.add( 'stacked' );
		}
	}

	function paintSound() {
		clear( els.sound );
		els.sound.appendChild( svg( S.sound ? ICON.sound : ICON.soundOff ) );
		els.sound.appendChild( h( 'span', { class: 'ws-iconbtn-label', text: S.sound ? t( 'soundOn' ) : t( 'soundOff' ) } ) );
		els.sound.setAttribute( 'aria-pressed', S.sound ? 'true' : 'false' );
		els.sound.title = S.sound ? t( 'soundOn' ) : t( 'soundOff' );
	}

	/** A short two-note chime made in the browser; no sound file. */
	function chime() {
		if ( ! S.sound || ! ( window.AudioContext || window.webkitAudioContext ) ) {
			return;
		}
		try {
			S.audio = S.audio || new ( window.AudioContext || window.webkitAudioContext )();
			[ 587, 784 ].forEach( function ( freq, i ) {
				var o = S.audio.createOscillator();
				var g = S.audio.createGain();
				var at = S.audio.currentTime + i * 0.14;
				o.frequency.value = freq;
				g.gain.setValueAtTime( 0.0001, at );
				g.gain.exponentialRampToValueAtTime( 0.1, at + 0.02 );
				g.gain.exponentialRampToValueAtTime( 0.0001, at + 0.3 );
				o.connect( g ).connect( S.audio.destination );
				o.start( at );
				o.stop( at + 0.35 );
			} );
			S.chimes = ( S.chimes || 0 ) + 1;
		} catch ( e ) {}
	}

	function paintPresence() {
		if ( els.presenceDot ) {
			els.presenceDot.className = 'dot' + ( S.presence === 'online' ? '' : ' ' + S.presence );
		}
	}

	function setPresence( value ) {
		S.presence = value;
		paintPresence();
		request( 'POST', 'agent/presence', { json: { presence: value } } ).then( loadAgents ).catch( function () {} );
	}

	/** Agent list with live presence, for the assign menu. */
	function loadAgents() {
		return request( 'GET', 'agents' ).then( function ( r ) {
			S.agents = r.data.items || [];
			var owner = document.getElementById( 'ws-owner' );
			if ( S.conv && owner && document.activeElement !== owner ) {
				paintSide();
			}
		} ).catch( function () {} );
	}

	function heartbeat() {
		if ( C.me.isAgent && S.presence !== 'offline' ) {
			request( 'POST', 'agent/presence', { json: { presence: S.presence } } ).then( function () {
				banner( false );
			} ).catch( function () { banner( true ); } );
		}
		S.timers.beat = window.setTimeout( heartbeat, C.heartbeat * 1000 );
	}

	function paintAlerts() {
		if ( ! els.alerts ) {
			return;
		}
		var blocked = window.Notification && Notification.permission === 'denied';
		var label = blocked ? t( 'alertsBlocked' ) : ( S.alerts ? t( 'alertsOn' ) : t( 'alertsOff' ) );
		clear( els.alerts );
		els.alerts.appendChild( svg( ICON.bell ) );
		els.alerts.appendChild( h( 'span', { class: 'ws-iconbtn-label', text: label } ) );
		els.alerts.title = label;
		els.alerts.setAttribute( 'aria-pressed', S.alerts ? 'true' : 'false' );
		els.alerts.disabled = blocked;
	}

	function toggleAlerts() {
		if ( S.alerts ) {
			S.alerts = false;
			store( 'stlc-desk-alerts', '0' );
			paintAlerts();
			return;
		}
		Notification.requestPermission().then( function ( p ) {
			S.alerts = p === 'granted';
			store( 'stlc-desk-alerts', S.alerts ? '1' : '0' );
			paintAlerts();
		} );
	}

	function store( k, v ) {
		try {
			window.localStorage.setItem( k, v );
		} catch ( e ) {}
	}

	function notify( title, body, id ) {
		if ( ! S.alerts || ! document.hidden ) {
			return;
		}
		try {
			var n = new Notification( title, { body: body || '', tag: 'stlc-' + id } );
			n.onclick = function () {
				window.focus();
				select( id );
				n.close();
			};
		} catch ( e ) {}
	}

	function banner( show ) {
		els.banner.hidden = ! show;
	}

	/* Summary: tab counts, title badge and alerts ----------------------- */

	function summary() {
		request( 'GET', 'agent/summary' ).then( function ( res ) {
			S.failures = 0;
			banner( false );
			var d = res.data;
			S.counts = d.counts;
			paintCounts();
			var queuedIds = d.queued.map( function ( q ) { return q.id; } );
			if ( S.seenQueued ) {
				d.queued.forEach( function ( q ) {
					if ( S.seenQueued.indexOf( q.id ) === -1 ) {
						chime();
						notify( t( 'alertNew', q.name || t( 'visitor' ) ), q.preview, q.id );
					}
				} );
				d.unread.forEach( function ( u ) {
					if ( u.owner_id === C.me.id && S.seenUnread[ u.id ] !== u.last_activity && u.id !== ( document.hidden ? null : S.selected ) ) {
						chime();
						notify( t( 'alertReply', u.name || t( 'visitor' ) ), u.preview, u.id );
					}
				} );
			}
			S.seenQueued = queuedIds;
			d.unread.forEach( function ( u ) { S.seenUnread[ u.id ] = u.last_activity; } );
			var n = ( d.counts.queued || 0 ) + ( d.counts.unread || 0 );
			if ( els.navCount ) {
				els.navCount.hidden = ! n;
				els.navCount.textContent = n > 99 ? '99+' : String( n );
			}
			document.title = document.title.replace( /^\(\d+\)\s/, '' );
			if ( n ) {
				document.title = '(' + n + ') ' + document.title;
			}
		} ).catch( function () {
			S.failures++;
			banner( true );
		} ).then( function () {
			S.timers.summary = window.setTimeout( summary, document.hidden ? 15000 : 5000 );
		} );
	}

	function paintCounts() {
		if ( ! els.views ) {
			return;
		}
		Array.prototype.forEach.call( els.views.querySelectorAll( 'button' ), function ( b ) {
			var key = b.dataset.view;
			var badge = b.querySelector( '.ws-count' );
			var n = S.counts[ key ];
			if ( badge ) {
				badge.hidden = ! n;
				badge.textContent = n > 99 ? '99+' : String( n || '' );
			}
		} );
	}

	/* Chats screen ------------------------------------------------------ */

	var VIEWS = [ [ 'mine', 'viewMine' ], [ 'queued', 'viewQueued' ], [ 'all', 'viewAll' ], [ 'unread', 'viewUnread' ], [ 'closed', 'viewClosed' ] ];

	function chatsScreen() {
		els.views = h( 'ul', { class: 'ws-views', 'aria-label': t( 'chats' ) } );
		VIEWS.forEach( function ( v ) {
			var hasCount = [ 'mine', 'queued', 'unread' ].indexOf( v[ 0 ] ) !== -1;
			els.views.appendChild( h( 'li', {}, [
				h( 'button', { type: 'button', 'data-view': v[ 0 ], 'aria-pressed': S.view === v[ 0 ] ? 'true' : 'false', on: { click: function () { setView( v[ 0 ] ); } } }, [
					t( v[ 1 ] ),
					hasCount ? h( 'span', { class: 'ws-count', hidden: true } ) : null
				] )
			] ) );
		} );
		els.search = h( 'input', { type: 'search', placeholder: t( 'searchHint' ), 'aria-label': t( 'search' ), on: { input: debounce( function () {
			S.q = els.search.value.trim();
			S.page = 1;
			S.fingerprint = '';
			loadList( true );
		}, 300 ) } } );
		els.rows = h( 'ul', { class: 'ws-rows', 'aria-label': t( 'chats' ) } );
		try {
			S.team = window.localStorage.getItem( 'stlc-desk-team' ) || '';
		} catch ( e ) {}
		els.teamFilter = h( 'select', { id: 'ws-inbox-team', 'aria-label': t( 'teamFilter' ), hidden: true, on: { change: function () {
			S.team = els.teamFilter.value;
			store( 'stlc-desk-team', S.team );
			S.fingerprint = '';
			loadList( true );
		} } }, [ h( 'option', { value: '', text: t( 'allTeams' ) } ) ] );
		for ( var sk = 0; sk < 6; sk++ ) {
			els.rows.appendChild( h( 'li', { class: 'ws-skeleton', 'aria-hidden': 'true' }, [ h( 'span' ), h( 'span' ), h( 'span' ) ] ) );
		}
		els.list = h( 'section', { class: 'ws-list' }, [ els.views, h( 'div', { class: 'ws-search' }, [ els.search, h( 'div', { class: 'ws-filters' }, [ els.teamFilter ] ) ] ), els.rows ] );
		els.thread = h( 'section', { class: 'ws-thread', 'aria-live': 'off' } );
		els.side = h( 'aside', { class: 'ws-side', 'aria-label': t( 'secHandling' ) } );
		els.main = h( 'div', { class: 'ws-main' }, [ els.list, els.thread, els.side ] );
		mount.appendChild( els.main );
		emptyThread();
		loadList( true );
		summary();
		loadAgents();
		S.timers.agents = window.setInterval( loadAgents, 30000 );
		request( 'GET', 'teams' ).then( function ( r ) {
			S.teams = r.data.items || [];
			S.teams.filter( function ( tm ) { return tm.status !== 'archived'; } ).forEach( function ( tm ) {
				els.teamFilter.appendChild( h( 'option', { value: String( tm.id ), text: tm.name } ) );
			} );
			els.teamFilter.hidden = ! S.teams.length;
			els.teamFilter.value = S.team && S.teams.some( function ( tm ) { return String( tm.id ) === S.team; } ) ? S.team : '';
		} ).catch( function () {} );

		var m = /(?:^|#)chat=(\d+)/.exec( location.hash );
		if ( m ) {
			select( Number( m[ 1 ] ) );
		}
	}

	/** Active-chat polling from Settings (2–15 seconds, validated on the server). */
	function pollMs() {
		return Math.max( 2, Math.min( 15, C.poll || 3 ) ) * 1000;
	}

	function debounce( fn, ms ) {
		var timer;
		return function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( fn, ms );
		};
	}

	function setView( view ) {
		S.view = view;
		S.page = 1;
		S.fingerprint = '';
		store( 'stlc-desk-view', view );
		Array.prototype.forEach.call( els.views.querySelectorAll( 'button' ), function ( b ) {
			b.setAttribute( 'aria-pressed', b.dataset.view === view ? 'true' : 'false' );
		} );
		loadList( true );
	}

	function loadList( reset ) {
		window.clearTimeout( S.timers.list );
		var query = { view: S.view, q: S.q, team_id: S.team || null, page: 1, per_page: Math.min( 50, 25 * S.page ), fingerprint: reset ? '' : S.fingerprint };
		request( 'GET', 'agent/conversations', { query: query } ).then( function ( res ) {
			if ( res.data.changed !== false ) {
				S.items = res.data.items;
				S.total = res.data.total;
				S.fingerprint = res.data.fingerprint;
				paintList();
			}
		} ).catch( function () { banner( true ); } ).then( function () {
			S.timers.list = window.setTimeout( function () { loadList( false ); }, document.hidden ? 15000 : 5000 );
		} );
	}

	function paintList() {
		clear( els.rows );
		if ( ! S.items.length ) {
			var empty = C.i18n.emptyList;
			els.rows.appendChild( h( 'li', {}, [ h( 'p', { class: 'ws-empty', text: S.q ? empty.search : ( empty[ S.view ] || '' ) } ) ] ) );
			return;
		}
		S.items.forEach( function ( it ) {
			var name = it.contact.name || it.contact.email || t( 'visitor' ) + ' #' + it.id;
			var meta = [];
			if ( it.status === 'queued' ) {
				meta.push( h( 'span', { class: 'wait', text: t( 'waitingFor', span( it.created_at ) ) } ) );
			} else {
				meta.push( h( 'span', { text: it.owner ? ( it.owner.id === C.me.id ? t( 'you' ) : it.owner.name ) : t( 'unassigned' ) } ) );
			}
			if ( it.priority === 'high' || it.priority === 'urgent' ) {
				meta.push( h( 'span', { class: it.priority, text: t( 'pr.' + it.priority ) } ) );
			}
			if ( it.is_offline ) {
				meta.push( h( 'span', { text: t( 'offlineMsg' ) } ) );
			}
			if ( [ 'resolved', 'closed', 'spam', 'pending' ].indexOf( it.status ) !== -1 ) {
				meta.push( h( 'span', { text: t( 'st.' + it.status ) } ) );
			}
			els.rows.appendChild( h( 'li', {}, [
				h( 'button', {
					type: 'button',
					class: 'ws-row' + ( it.unread ? ' unread' : '' ),
					'aria-current': S.selected === it.id ? 'true' : null,
					on: { click: function () { select( it.id ); } }
				}, [
					it.status === 'queued' ? waitRing( name, it.created_at ) : avatar( name ),
					h( 'span', { class: 'ws-row-name', text: name } ),
					h( 'span', { class: 'ws-row-time', text: ago( it.last_activity ) } ),
					h( 'span', { class: 'ws-row-preview', text: ( it.preview_from === 'agent' ? t( 'you' ) + ': ' : '' ) + ( it.preview || '' ) } ),
					h( 'span', { class: 'ws-row-meta' }, meta ),
					it.unread ? h( 'span', { class: 'sr', text: ', ' + t( 'viewUnread' ) } ) : null
				] )
			] ) );
		} );
		if ( S.total > S.items.length && S.page < 2 ) {
			els.rows.appendChild( h( 'li', {}, [ h( 'button', { type: 'button', class: 'ws-btn quiet ws-more', text: t( 'loadMore' ), on: { click: function () {
				S.page++;
				S.fingerprint = '';
				loadList( true );
			} } } ) ] ) );
		}
	}

	/* Conversation ------------------------------------------------------ */

	function emptyThread() {
		clear( els.thread );
		clear( els.side );
		els.main.classList.remove( 'has-chat' );
		els.thread.appendChild( emptyState( t( 'pickChat' ) ) );
	}

	/** Empty pane: a small drawing of a conversation and what to do next. */
	function emptyState( text ) {
		var art = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		art.setAttribute( 'viewBox', '0 0 120 90' );
		art.setAttribute( 'aria-hidden', 'true' );
		art.setAttribute( 'class', 'ws-empty-art' );
		[ [ 'rect', { x: 8, y: 14, width: 62, height: 34, rx: 12, class: 'a' } ], [ 'path', { d: 'M22 48l-6 12 16-12z', class: 'a' } ], [ 'rect', { x: 46, y: 40, width: 66, height: 34, rx: 12, class: 'b' } ], [ 'path', { d: 'M98 74l6 10-16-10z', class: 'b' } ], [ 'circle', { cx: 66, cy: 57, r: 3, class: 'c' } ], [ 'circle', { cx: 78, cy: 57, r: 3, class: 'c' } ], [ 'circle', { cx: 90, cy: 57, r: 3, class: 'c' } ] ].forEach( function ( x ) {
			var el = document.createElementNS( 'http://www.w3.org/2000/svg', x[ 0 ] );
			Object.keys( x[ 1 ] ).forEach( function ( k ) { el.setAttribute( k, x[ 1 ][ k ] ); } );
			art.appendChild( el );
		} );
		return h( 'div', { class: 'ws-placeholder ws-empty-state' }, [ art, h( 'p', { text: text } ) ] );
	}

	function select( id ) {
		window.clearTimeout( S.timers.thread );
		S.selected = id;
		S.conv = null;
		S.msgs = {};
		S.order = [];
		S.lastId = 0;
		S.firstId = 0;
		S.files = [];
		history.replaceState( null, '', location.pathname + location.search + '#chat=' + id );
		paintList();
		els.main.classList.add( 'has-chat' );
		buildThread();
		Promise.all( [
			request( 'GET', 'agent/conversations/' + id ),
			request( 'GET', 'agent/conversations/' + id + '/messages', { query: { limit: 60 } } )
		] ).then( function ( res ) {
			if ( S.selected !== id ) {
				return;
			}
			S.conv = res[ 0 ].data;
			S.hasOlder = res[ 1 ].data.has_more;
			applyMessages( res[ 1 ].data );
			paintHead();
			paintSide();
			paintComposer();
			scrollDown();
			markRead();
			if ( els.input ) {
				els.input.focus();
			}
		} ).catch( function ( res ) {
			clear( els.thread );
			els.thread.appendChild( h( 'p', { class: 'ws-placeholder', text: errorText( res ) } ) );
		} );
		S.timers.thread = window.setTimeout( pollThread, pollMs() );
	}

	function buildThread() {
		els.composerKey = null;
		els.input = null;
		clear( els.thread );
		clear( els.side );
		els.head = h( 'div', { class: 'ws-thread-head' } );
		els.older = h( 'li', { hidden: true } );
		// Focusable so keyboard users can scroll a long conversation with the arrow keys.
		els.msgList = h( 'ol', { class: 'ws-messages', tabindex: '0', 'aria-label': t( 'msgListLabel' ), 'aria-live': 'polite', 'aria-relevant': 'additions' }, [ els.older ] );
		els.typing = h( 'p', { class: 'ws-typing', 'aria-live': 'polite' } );
		els.composerWrap = h( 'div' );
		els.thread.appendChild( els.head );
		els.thread.appendChild( els.msgList );
		els.thread.appendChild( els.typing );
		els.thread.appendChild( els.composerWrap );
	}

	function contactName() {
		var c = S.conv && S.conv.contact;
		return ( c && ( c.name || c.email ) ) || t( 'visitor' );
	}

	function paintHead() {
		var c = S.conv;
		clear( els.head );
		els.head.appendChild( h( 'button', { type: 'button', class: 'ws-icon ws-back', 'aria-label': t( 'back' ), on: { click: function () {
			S.selected = null;
			history.replaceState( null, '', location.pathname + location.search );
			emptyThread();
			paintList();
		} } }, [ svg( ICON.back ) ] ) );
		els.head.appendChild( avatar( contactName() ) );
		els.head.appendChild( h( 'div', {}, [
			h( 'h2', { text: contactName() } ),
			h( 'span', { class: 'meta', text: '#' + c.id + ( c.contact && c.contact.email && c.contact.name ? '  ' + c.contact.email : '' ) } )
		] ) );
		els.head.appendChild( h( 'span', { class: 'ws-pill ' + c.status, text: t( 'st.' + c.status ) } ) );
		els.head.appendChild( h( 'span', { class: 'ws-spacer' } ) );
		if ( ! c.owner && C.caps.chat_assign && [ 'queued', 'open', 'pending' ].indexOf( c.status ) !== -1 ) {
			els.head.appendChild( h( 'button', { type: 'button', class: 'ws-btn', text: t( 'claim' ), on: { click: function () { act( 'claim' ); } } } ) );
		}
		if ( c.status === 'open' || c.status === 'pending' || c.status === 'queued' ) {
			els.head.appendChild( h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'resolve' ), on: { click: function () { act( 'status', { status: 'resolved' } ); } } } ) );
		} else if ( c.status === 'resolved' || c.status === 'closed' ) {
			els.head.appendChild( h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'reopen' ), on: { click: function () { act( 'status', { status: 'open' } ); } } } ) );
		}
	}

	/** Runs a conversation action and refreshes the detail. */
	function act( action, json ) {
		var id = S.selected;
		return request( 'POST', 'agent/conversations/' + id + '/' + action, { json: json || {} } ).then( function ( res ) {
			if ( S.selected !== id ) {
				return;
			}
			S.conv = res.data;
			paintHead();
			paintSide();
			paintComposer();
			S.fingerprint = '';
			loadList( false );
			pollThread( true );
		} ).catch( function ( res ) {
			toast( errorText( res ), 'error' );
		} );
	}

	function applyMessages( data ) {
		var added = false;
		var nearBottom = els.msgList.scrollHeight - els.msgList.scrollTop - els.msgList.clientHeight < 80;
		( data.messages || [] ).forEach( function ( m ) {
			if ( S.msgs[ m.id ] ) {
				return;
			}
			if ( m.client_ref && S.msgs[ 'p-' + m.client_ref ] ) {
				var p = S.msgs[ 'p-' + m.client_ref ];
				if ( p._el ) {
					p._el.remove();
				}
				delete S.msgs[ p.id ];
				S.order.splice( S.order.indexOf( p.id ), 1 );
			}
			S.msgs[ m.id ] = m;
			S.order.push( m.id );
			S.lastId = Math.max( S.lastId, m.id );
			S.firstId = S.firstId ? Math.min( S.firstId, m.id ) : m.id;
			added = true;
		} );
		if ( typeof data.visitor_read_up_to === 'number' ) {
			S.visitorRead = data.visitor_read_up_to;
		}
		if ( added ) {
			S.order.sort( function ( a, b ) {
				var pa = typeof a === 'string';
				var pb = typeof b === 'string';
				return pa === pb ? ( pa ? 0 : a - b ) : ( pa ? 1 : -1 );
			} );
			S.order.forEach( function ( id, i ) {
				var m = S.msgs[ id ];
				if ( m._el && m._el.isConnected ) {
					return;
				}
				m._el = renderMessage( m, i );
				var next = null;
				for ( var j = i + 1; j < S.order.length; j++ ) {
					if ( S.msgs[ S.order[ j ] ]._el && S.msgs[ S.order[ j ] ]._el.isConnected ) {
						next = S.msgs[ S.order[ j ] ]._el;
						break;
					}
				}
				els.msgList.insertBefore( m._el, next );
			} );
			if ( nearBottom ) {
				scrollDown();
			}
		}
		paintSeen();
		els.older.hidden = ! S.hasOlder;
		clear( els.older );
		if ( S.hasOlder ) {
			els.older.appendChild( h( 'p', { class: 'ws-event' }, [ h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'olderMessages' ), on: { click: loadOlder } } ) ] ) );
		}
		var typing = [];
		if ( data.visitor_typing ) {
			typing.push( t( 'visitorTyping', contactName() ) );
		}
		( data.agents_typing || [] ).forEach( function ( n ) { typing.push( t( 'agentsTyping', n ) ); } );
		if ( 'visitor_typing' in data ) {
			els.typing.textContent = typing.join( ' ' );
		}
		return added;
	}

	function loadOlder() {
		var id = S.selected;
		request( 'GET', 'agent/conversations/' + id + '/messages', { query: { before_id: S.firstId, limit: 60 } } ).then( function ( res ) {
			if ( S.selected !== id ) {
				return;
			}
			var height = els.msgList.scrollHeight;
			S.hasOlder = res.data.has_more;
			applyMessages( { messages: res.data.messages } );
			els.msgList.scrollTop += els.msgList.scrollHeight - height;
		} );
	}

	function renderMessage( m, index ) {
		if ( m.type === 'event' ) {
			var ev = m.event || {};
			var before = index > 0 ? S.msgs[ S.order[ index - 1 ] ] : null;
			if ( ev.type === 'agent_joined' && before && before.type === 'event' && before.event && [ 'claimed', 'routed', 'assigned' ].indexOf( before.event.type ) !== -1 && before.event.agent_name === ev.agent_name ) {
				return h( 'li', { hidden: true } ); // Same moment as "took the chat"; one line is enough.
			}
			var arg = ev.agent_name || ev.ticket_number || ( ev.to ? t( 'st.' + ev.to ) : '' ) || ev.rating || '';
			var label = C.i18n.ev[ ev.type ] ? t( 'ev.' + ev.type, arg ) : '';
			return h( 'li', { class: 'ws-event' }, label ? [ h( 'span', { class: 'ws-event-pill', text: label + '  ' + clock( m.created_at ) } ) ] : [] );
		}
		var isNote = m.type === 'note' || m.visibility === 'private';
		var mine = m.author && m.author.type === 'agent';
		var prev = index > 0 ? S.msgs[ S.order[ index - 1 ] ] : null;
		var same = prev && prev.type === m.type && prev.author && m.author && prev.author.name === m.author.name && prev.author.type === m.author.type;
		var who = isNote ? t( 'privateLabel', m.author.name || '' ) : ( same ? null : ( mine ? ( m.author_id === C.me.id ? t( 'you' ) : m.author.name ) : contactName() ) );
		var bubble = h( 'div', { class: 'ws-bubble' } );
		if ( m.body ) {
			bubble.appendChild( linkify( m.body ) );
		}
		var files = ( m.attachments || [] ).map( function ( a ) {
			return h( 'li', {}, [ h( 'a', { href: a.url, target: '_blank', rel: 'noopener' }, [ a.is_image ? h( 'img', { src: a.url, alt: a.name, loading: 'lazy' } ) : a.name ] ) ] );
		} ).concat( ( m._files || [] ).map( function ( f ) { return h( 'li', { text: f.name } ); } ) );
		if ( files.length ) {
			bubble.appendChild( h( 'ul', { class: 'ws-files' }, files ) );
		}
		var time = h( 'span', { class: 'time' } );
		if ( m._failed ) {
			time.appendChild( document.createTextNode( ( m._error || t( 'failed' ) ) + ' ' ) );
			time.appendChild( h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'retry' ), on: { click: function () {
				m._el.remove();
				delete S.msgs[ m.id ];
				S.order.splice( S.order.indexOf( m.id ), 1 );
				send( m._text, m._files || [], m._mode, m.client_ref );
			} } } ) );
		} else {
			time.textContent = m._pending ? t( 'sending' ) : clock( m.created_at );
		}
		return h( 'li', { class: 'ws-msg' + ( mine ? ' agent' : ' visitor' ) + ( isNote ? ' note' : '' ) + ( m._pending ? ' pending' : '' ) + ( m._failed ? ' failed' : '' ) }, [
			who ? h( 'span', { class: 'who' }, [ avatar( mine || isNote ? m.author.name : contactName(), 'xs' ), who ] ) : h( 'span', { class: 'sr', text: ( isNote ? t( 'note' ) : ( mine ? m.author.name : contactName() ) ) + ':' } ),
			bubble,
			time
		] );
	}

	function paintSeen() {
		var last = null;
		S.order.forEach( function ( id ) {
			var m = S.msgs[ id ];
			if ( typeof id === 'number' && m.author && m.author.type === 'agent' && m.visibility === 'public' && m.type !== 'event' ) {
				last = m;
			}
		} );
		if ( ! els.seen ) {
			els.seen = h( 'span', { text: '  ' + t( 'seenByVisitor' ) } );
		}
		if ( last && S.visitorRead >= last.id && last._el ) {
			last._el.querySelector( '.time' ).appendChild( els.seen );
		} else {
			els.seen.remove();
		}
	}

	function scrollDown() {
		window.requestAnimationFrame( function () {
			els.msgList.scrollTop = els.msgList.scrollHeight;
		} );
	}

	function markRead() {
		if ( S.selected && S.lastId && ! document.hidden ) {
			request( 'POST', 'agent/conversations/' + S.selected + '/read', { json: { message_id: S.lastId } } ).catch( function () {} );
		}
	}

	function pollThread( once ) {
		window.clearTimeout( S.timers.thread );
		var id = S.selected;
		if ( ! id ) {
			return;
		}
		request( 'GET', 'agent/conversations/' + id + '/messages', { query: { after_id: S.lastId, limit: 100 } } ).then( function ( res ) {
			if ( S.selected !== id ) {
				return;
			}
			if ( applyMessages( res.data ) ) {
				markRead();
			}
			if ( S.conv && ( res.data.status !== S.conv.status || res.data.owner_id !== ( S.conv.owner ? S.conv.owner.id : null ) ) ) {
				return request( 'GET', 'agent/conversations/' + id ).then( function ( r ) {
					S.conv = r.data;
					paintHead();
					paintSide();
					paintComposer();
				} );
			}
		} ).catch( function ( res ) {
			if ( res && res.status === 404 ) {
				S.selected = null;
				emptyThread();
				return;
			}
			banner( true );
		} ).then( function () {
			if ( ! once && S.selected === id ) {
				S.timers.thread = window.setTimeout( pollThread, document.hidden ? 15000 : pollMs() );
			}
		} );
		if ( once ) {
			S.timers.thread = window.setTimeout( pollThread, pollMs() );
		}
	}

	/* Composer ---------------------------------------------------------- */

	/**
	 * Reply / private-note composer shared by chats and tickets.
	 *
	 * opts: canReply, canNote, mode, replyLabel, replyPlaceholder, replyHelp,
	 * onSend(text, files, mode), onTyping(mode), onMode(mode), canned (context
	 * for placeholders: { conversation_id } or { ticket_id }), draft.
	 */
	function makeComposer( opts ) {
		var mode = opts.canReply ? ( opts.mode || 'reply' ) : 'note';
		if ( ! opts.canNote ) {
			mode = 'reply';
		}
		var files = [];
		var form = h( 'form', { class: 'ws-composer' } );
		var modeBtns = [];
		var modes = h( 'div', { class: 'ws-mode', role: 'group', 'aria-label': t( 'reply' ) + ' / ' + t( 'note' ) } );
		[ [ 'reply', opts.replyLabel || t( 'reply' ), opts.canReply ], [ 'note', t( 'note' ), opts.canNote ] ].forEach( function ( m ) {
			if ( ! m[ 2 ] ) {
				return;
			}
			var b = h( 'button', { type: 'button', text: m[ 1 ], on: { click: function () { setMode( m[ 0 ] ); } } } );
			b.dataset.mode = m[ 0 ];
			modeBtns.push( b );
			modes.appendChild( b );
		} );
		var helpId = 'ws-help-' + uid().slice( 0, 6 );
		var help = h( 'p', { class: 'ws-note-help', id: helpId, text: t( 'noteHelp' ) } );
		var replyHelp = opts.replyHelp ? h( 'p', { class: 'ws-help ws-reply-help', text: opts.replyHelp } ) : null;
		var input = h( 'textarea', { 'aria-describedby': helpId, maxlength: String( opts.maxLength || C.maxLength ) } );
		// Unsent text is kept per chat or request in this browser, so switching
		// to another conversation does not lose a half-written reply.
		var draftKey = opts.draftKey ? 'stlc-draft-' + opts.draftKey : null;
		var stored = '';
		try {
			stored = draftKey ? window.localStorage.getItem( draftKey ) || '' : '';
		} catch ( e ) {}
		input.value = opts.draft || stored;
		var saveDraft = function () {
			if ( ! draftKey ) {
				return;
			}
			try {
				if ( input.value.trim() ) {
					window.localStorage.setItem( draftKey, input.value );
				} else {
					window.localStorage.removeItem( draftKey );
				}
			} catch ( e ) {}
		};
		var chips = h( 'ul', { class: 'ws-chips', hidden: true } );
		var err = h( 'p', { class: 'ws-error', role: 'alert', hidden: true } );
		var sendBtn = h( 'button', { type: 'submit', class: 'ws-btn ws-send' } );
		var fileInput = h( 'input', { type: 'file', multiple: true, hidden: true } );
		var picker = h( 'ul', { class: 'ws-picker', role: 'listbox', hidden: true, 'aria-label': t( 'insertReply' ) } );
		var pick = { items: [], index: 0, open: false, seq: 0 };

		function setMode( next ) {
			mode = next;
			form.classList.toggle( 'note', mode === 'note' );
			modeBtns.forEach( function ( b ) { b.setAttribute( 'aria-pressed', b.dataset.mode === mode ? 'true' : 'false' ); } );
			input.placeholder = mode === 'note' ? t( 'notePlaceholder' ) : ( opts.replyPlaceholder || t( 'replyPlaceholder' ) );
			input.setAttribute( 'aria-label', mode === 'note' ? t( 'note' ) : ( opts.replyLabel || t( 'reply' ) ) );
			sendBtn.textContent = mode === 'note' ? t( 'addNote' ) : t( 'send' );
			if ( replyHelp ) {
				replyHelp.hidden = mode === 'note';
			}
			if ( opts.onMode ) {
				opts.onMode( mode );
			}
		}

		function showError( msg ) {
			err.textContent = msg || '';
			err.hidden = ! msg;
		}

		function paintChips() {
			clear( chips );
			chips.hidden = ! files.length;
			files.forEach( function ( f, i ) {
				chips.appendChild( h( 'li', {}, [ h( 'span', { text: f.name } ), h( 'button', { type: 'button', 'aria-label': t( 'remove', f.name ), text: '×', on: { click: function () {
					files.splice( i, 1 );
					paintChips();
				} } } ) ] ) );
			} );
		}

		fileInput.addEventListener( 'change', function () {
			var up = C.uploads;
			showError( '' );
			Array.prototype.forEach.call( fileInput.files, function ( f ) {
				var ext = ( f.name.split( '.' ).pop() || '' ).toLowerCase();
				if ( files.length >= up.maxFiles ) {
					showError( t( 'tooMany', up.maxFiles ) );
				} else if ( up.types.indexOf( ext ) === -1 ) {
					showError( t( 'badType', f.name ) );
				} else if ( f.size > up.maxMb * 1048576 ) {
					showError( t( 'tooLarge', f.name, up.maxMb ) );
				} else {
					files.push( f );
				}
			} );
			fileInput.value = '';
			paintChips();
		} );

		/* Saved replies: "/" at the start of a word opens the picker. */
		function openPicker( q ) {
			// Each opening gets a number; a slow response for an older keystroke,
			// or one arriving after the picker was closed, is ignored.
			var mine = ++pick.seq;
			loadCanned().then( function () {
				if ( mine !== pick.seq ) {
					return;
				}
				var needle = q.toLowerCase();
				pick.items = S.canned.filter( function ( r ) {
					return ! needle || ( r.shortcut || '' ).indexOf( needle ) === 0 || r.title.toLowerCase().indexOf( needle ) !== -1 || ( r.category || '' ).toLowerCase().indexOf( needle ) !== -1;
				} ).slice( 0, 8 );
				pick.index = 0;
				pick.open = true;
				paintPicker();
			} );
		}

		function closePicker() {
			pick.seq++;
			pick.open = false;
			picker.hidden = true;
			input.removeAttribute( 'aria-activedescendant' );
		}

		function paintPicker() {
			clear( picker );
			picker.hidden = false;
			if ( ! pick.items.length ) {
				picker.appendChild( h( 'li', { class: 'ws-muted', text: t( 'noSaved' ) } ) );
				return;
			}
			pick.items.forEach( function ( r, i ) {
				picker.appendChild( h( 'li', { role: 'option', id: helpId + '-pick-' + i, 'aria-selected': i === pick.index ? 'true' : 'false', on: {
					mousedown: function ( e ) {
						e.preventDefault();
						choose( r );
					}
				} }, [
					h( 'span', { class: 'short', text: r.shortcut ? '/' + r.shortcut : '' } ),
					h( 'strong', { text: r.title } ),
					h( 'span', { class: 'text', text: r.body } )
				] ) );
			} );
			input.setAttribute( 'aria-activedescendant', helpId + '-pick-' + pick.index );
		}

		function choose( r ) {
			closePicker();
			request( 'POST', 'canned-replies/' + r.id + '/use', { json: opts.canned || {} } ).then( function ( res ) {
				var pos = input.selectionStart;
				var before = input.value.slice( 0, pos ).replace( /(^|\s)\/[\w-]*$/, '$1' );
				input.value = before + res.data.text + input.value.slice( pos );
				input.focus();
				input.selectionStart = input.selectionEnd = ( before + res.data.text ).length;
			} ).catch( function ( res ) { showError( errorText( res ) ); } );
		}

		input.addEventListener( 'input', function () {
			saveDraft();
			var m = /(?:^|\s)\/([\w-]*)$/.exec( input.value.slice( 0, input.selectionStart ) );
			if ( m ) {
				openPicker( m[ 1 ] );
			} else if ( pick.open ) {
				closePicker();
			}
			if ( opts.onTyping ) {
				opts.onTyping( mode );
			}
		} );

		input.addEventListener( 'keydown', function ( e ) {
			if ( pick.open && pick.items.length ) {
				if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
					e.preventDefault();
					pick.index = ( pick.index + ( e.key === 'ArrowDown' ? 1 : -1 ) + pick.items.length ) % pick.items.length;
					paintPicker();
					return;
				}
				if ( e.key === 'Enter' || e.key === 'Tab' ) {
					e.preventDefault();
					choose( pick.items[ pick.index ] );
					return;
				}
			}
			if ( pick.open && e.key === 'Escape' ) {
				e.preventDefault();
				closePicker();
				return;
			}
			if ( e.key === 'Enter' && ! e.isComposing && ( opts.multiline ? ( e.ctrlKey || e.metaKey ) : ! e.shiftKey ) ) {
				e.preventDefault();
				form.requestSubmit();
			}
		} );
		input.addEventListener( 'blur', function () { window.setTimeout( closePicker, 150 ); } );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			showError( '' );
			var text = input.value.trim();
			if ( ! text && ! files.length ) {
				input.focus();
				return;
			}
			var sending = files.slice();
			files = [];
			paintChips();
			input.value = '';
			saveDraft();
			opts.onSend( text, sending, mode );
			input.focus();
		} );

		var savedBtn = h( 'button', { type: 'button', class: 'ws-icon', 'aria-label': t( 'insertReply' ), title: t( 'insertReply' ), on: { click: function () {
			input.focus();
			openPicker( '' );
		} } }, [ svg( ICON.saved ) ] );
		var attachBtn = C.uploads.enabled ? h( 'button', { type: 'button', class: 'ws-icon', 'aria-label': t( 'attach' ), title: t( 'attach' ), on: { click: function () { fileInput.click(); } } }, [ svg( ICON.clip ) ] ) : null;

		form.appendChild( picker );
		form.appendChild( modes );
		form.appendChild( help );
		if ( replyHelp ) {
			form.appendChild( replyHelp );
		}
		form.appendChild( chips );
		form.appendChild( input );
		form.appendChild( err );
		form.appendChild( h( 'div', { class: 'ws-composer-row' }, [ savedBtn, attachBtn, h( 'span', { class: 'hint' } ), sendBtn ] ) );
		form.appendChild( fileInput );
		setMode( mode );
		return { el: form, input: input, showError: showError };
	}

	function paintComposer() {
		var c = S.conv;
		var active = [ 'queued', 'open', 'pending' ].indexOf( c.status ) !== -1;
		var canReply = C.caps.chat_reply && active;
		// Rebuilding would drop the agent's focus and an open picker mid-sentence,
		// so only rebuild when the chat or what is allowed actually changes.
		var key = c.id + '|' + canReply;
		if ( els.input && els.composerWrap.contains( els.input ) && els.composerKey === key ) {
			return;
		}
		els.composerKey = key;
		var draft = els.input ? els.input.value : '';
		clear( els.composerWrap );
		els.input = null;
		if ( ! canReply && ! C.caps.chat_note ) {
			return;
		}
		var comp = makeComposer( {
			canReply: canReply,
			canNote: C.caps.chat_note,
			mode: S.mode,
			draft: draft,
			draftKey: 'c-' + S.selected,
			canned: { conversation_id: S.selected },
			onMode: function ( m ) { S.mode = m; },
			// Typing is only shown to the visitor for replies, never for notes.
			onTyping: function ( m ) {
				if ( m === 'reply' && Date.now() - S.lastTyping > 3000 ) {
					S.lastTyping = Date.now();
					request( 'POST', 'agent/conversations/' + S.selected + '/typing', { json: { typing: true } } ).catch( function () {} );
				}
			},
			onSend: function ( text, files, m ) { send( text, files, m, uid() ); }
		} );
		els.composerWrap.appendChild( comp.el );
		els.input = comp.input;
	}

	/** Sends a reply or a note with optimistic display and retry. */
	function send( text, files, mode, ref ) {
		var id = S.selected;
		var pending = {
			id: 'p-' + ref,
			client_ref: ref,
			type: mode === 'note' ? 'note' : 'message',
			visibility: mode === 'note' ? 'private' : 'public',
			author: { type: 'agent', name: C.me.name },
			author_id: C.me.id,
			body: text,
			attachments: [],
			created_at: new Date().toISOString(),
			_pending: true,
			_files: files,
			_text: text,
			_mode: mode
		};
		S.msgs[ pending.id ] = pending;
		S.order.push( pending.id );
		pending._el = renderMessage( pending, S.order.length - 1 );
		els.msgList.appendChild( pending._el );
		scrollDown();

		var fd = new FormData();
		fd.append( 'body', text );
		fd.append( 'visibility', mode === 'note' ? 'private' : 'public' );
		fd.append( 'client_ref', ref );
		files.forEach( function ( f ) { fd.append( 'files[]', f, f.name ); } );
		request( 'POST', 'agent/conversations/' + id + '/messages', { form: fd } ).then( function ( res ) {
			if ( S.selected !== id ) {
				return;
			}
			applyMessages( { messages: [ res.data.message ] } );
			if ( ! S.conv.owner && mode === 'reply' ) {
				request( 'GET', 'agent/conversations/' + id ).then( function ( r ) {
					S.conv = r.data;
					paintHead();
					paintSide();
				} );
			}
			S.fingerprint = '';
		} ).catch( function ( res ) {
			pending._pending = false;
			pending._failed = true;
			pending._error = errorText( res );
			var fresh = renderMessage( pending, S.order.indexOf( pending.id ) );
			pending._el.replaceWith( fresh );
			pending._el = fresh;
		} );
	}

	function loadCanned( force ) {
		if ( S.canned && ! force ) {
			return Promise.resolve( S.canned );
		}
		return request( 'GET', 'canned-replies' ).then( function ( res ) {
			S.canned = res.data.items || [];
			S.cannedMeta = res.data;
			return S.canned;
		} );
	}

	/* Context panel ----------------------------------------------------- */

	function section( title, children ) {
		return h( 'section', { class: 'ws-sec' }, [ h( 'h3', { text: title } ) ].concat( children ) );
	}

	function dl( pairs ) {
		var list = h( 'dl', { class: 'ws-dl' } );
		pairs.forEach( function ( p ) {
			if ( p[ 1 ] ) {
				list.appendChild( h( 'dt', { text: p[ 0 ] } ) );
				list.appendChild( h( 'dd', {}, [ p[ 1 ] ] ) );
			}
		} );
		return list;
	}

	/**
	 * Rebuilds a panel without losing what someone is typing in it: text
	 * fields keep their value, and the focused one keeps focus and caret.
	 */
	function keepTyping( container, rebuild ) {
		var saved = {};
		var focused = document.activeElement && container.contains( document.activeElement ) ? document.activeElement.id : null;
		var caret = focused ? [ document.activeElement.selectionStart, document.activeElement.selectionEnd ] : null;
		Array.prototype.forEach.call( container.querySelectorAll( 'input[type=text][id], input[type=search][id], textarea[id]' ), function ( el ) {
			if ( el.value ) {
				saved[ el.id ] = el.value;
			}
		} );
		rebuild();
		Object.keys( saved ).forEach( function ( id ) {
			var el = document.getElementById( id );
			if ( el && container.contains( el ) && ! el.value ) {
				el.value = saved[ id ];
			}
		} );
		if ( focused ) {
			var el = document.getElementById( focused );
			if ( el && container.contains( el ) ) {
				el.focus();
				if ( caret && typeof el.setSelectionRange === 'function' && el.type !== 'email' ) {
					try { el.setSelectionRange( caret[ 0 ], caret[ 1 ] ); } catch ( e ) {}
				}
			}
		}
	}

	function paintSide() {
		keepTyping( els.side, paintSideNow );
	}

	function paintSideNow() {
		var c = S.conv;
		clear( els.side );
		var contact = c.contact || {};
		var ctx = c.context || {};
		var localTime = '';
		if ( contact.timezone ) {
			try {
				localTime = new Intl.DateTimeFormat( C.lang || undefined, { hour: 'numeric', minute: '2-digit', timeZone: contact.timezone } ).format( new Date() ) + ' (' + contact.timezone + ')';
			} catch ( e ) {}
		}
		els.side.appendChild( h( 'div', { class: 'ws-profile' }, [
			avatar( contactName(), 'lg' ),
			h( 'div', { class: 'ws-profile-text' }, [ h( 'strong', { text: contactName() } ), contact.email ? h( 'span', { text: contact.email } ) : null, localTime ? h( 'span', { text: localTime } ) : null ] )
		] ) );
		els.side.appendChild( section( t( 'secVisitor' ), [ dl( [
			[ t( 'email' ), contact.email ? h( 'a', { href: 'mailto:' + contact.email, text: contact.email } ) : null ],
			[ t( 'localTime' ), localTime ],
			[ t( 'language' ), contact.locale || ctx.locale ],
			[ t( 'firstSeen' ), contact.first_seen ? dateTime( contact.first_seen ) : '' ]
		] ) ] ) );
		if ( ctx.page_url || ctx.browser ) {
			els.side.appendChild( section( t( 'secPage' ), [ dl( [
				[ t( 'page' ), ctx.page_url ? h( 'a', { href: ctx.page_url, target: '_blank', rel: 'noopener noreferrer', text: ctx.page_title || ctx.page_url } ) : null ],
				[ t( 'referrer' ), ctx.referrer ],
				[ t( 'device' ), [ ctx.browser, ctx.os, ctx.device ].filter( Boolean ).join( ', ' ) ],
				[ t( 'ip' ), ctx.ip_address ]
			] ) ] ) );
		}

		var handling = [];
		var active = [ 'queued', 'open', 'pending' ].indexOf( c.status ) !== -1;
		if ( C.caps.chat_assign && active ) {
			var owner = h( 'select', { id: 'ws-owner', on: { change: function () {
				if ( owner.value === '' ) {
					act( 'unassign' );
				} else {
					act( 'assign', { user_id: Number( owner.value ) } );
				}
			} } }, [ h( 'option', { value: '', text: t( 'unassigned' ) } ) ].concat( S.agents.filter( function ( a ) { return a.is_active; } ).map( function ( a ) {
				return h( 'option', { value: String( a.user_id ), text: a.name + ( a.presence === 'online' ? '' : '  (' + t( 'presence' + a.presence.charAt( 0 ).toUpperCase() + a.presence.slice( 1 ) ) + ')' ) } );
			} ) ) );
			owner.value = c.owner ? String( c.owner.id ) : '';
			handling.push( h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-owner', text: t( 'owner' ) } ), owner ] ) );
			if ( S.teams.length ) {
				var team = h( 'select', { id: 'ws-team', on: { change: function () {
					act( 'transfer', { team_id: team.value ? Number( team.value ) : null } );
				} } }, [ h( 'option', { value: '', text: t( 'noTeam' ) } ) ].concat( S.teams.map( function ( tm ) {
					return h( 'option', { value: String( tm.id ), text: tm.name } );
				} ) ) );
				team.value = c.team_id ? String( c.team_id ) : '';
				handling.push( h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-team', text: t( 'team' ) } ), team ] ) );
			}
		} else {
			handling.push( dl( [ [ t( 'owner' ), c.owner ? c.owner.name : t( 'unassigned' ) ] ] ) );
		}
		if ( C.caps.chat_reply ) {
			var prio = h( 'select', { id: 'ws-priority', on: { change: function () { act( 'priority', { priority: prio.value } ); } } }, [ 'low', 'normal', 'high', 'urgent' ].map( function ( p ) {
				return h( 'option', { value: p, text: t( 'pr.' + p ) } );
			} ) );
			prio.value = c.priority;
			handling.push( h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-priority', text: t( 'priority' ) } ), prio ] ) );
			var buttons = h( 'div', { class: 'ws-actions' } );
			var statusBtn = function ( label, status ) {
				buttons.appendChild( h( 'button', { type: 'button', class: 'ws-btn quiet', text: label, on: { click: function () { act( 'status', { status: status } ); } } } ) );
			};
			if ( c.status === 'open' ) {
				statusBtn( t( 'markPending' ), 'pending' );
			}
			if ( active ) {
				statusBtn( t( 'resolve' ), 'resolved' );
				statusBtn( t( 'close' ), 'closed' );
			}
			if ( c.status === 'resolved' ) {
				statusBtn( t( 'close' ), 'closed' );
			}
			if ( c.status === 'resolved' || c.status === 'closed' ) {
				statusBtn( t( 'reopen' ), 'open' );
			}
			if ( c.status === 'spam' ) {
				statusBtn( t( 'notSpam' ), 'queued' );
			} else {
				statusBtn( t( 'spam' ), 'spam' );
			}
			if ( C.caps.chat_assign && c.owner && c.owner.id !== C.me.id && active ) {
				var inIt = ( c.participants || [] ).some( function ( p ) { return p.user_id === C.me.id; } );
				buttons.appendChild( h( 'button', { type: 'button', class: 'ws-btn quiet', text: inIt ? t( 'leave' ) : t( 'join' ), on: { click: function () { act( inIt ? 'leave' : 'join' ); } } } ) );
			}
			handling.push( buttons );
		}
		els.side.appendChild( section( t( 'secHandling' ), handling ) );

		// Tags
		var tagList = h( 'ul', { class: 'ws-tags' } );
		( c.tags || [] ).forEach( function ( tag ) {
			tagList.appendChild( h( 'li', {}, [ tag, C.caps.chat_reply ? h( 'button', { type: 'button', 'aria-label': t( 'removeTag', tag ), text: '×', on: { click: function () { act( 'tags', { remove: [ tag ] } ); } } } ) : null ] ) );
		} );
		var tagInput = h( 'input', { type: 'text', id: 'ws-tag', maxlength: '80', placeholder: t( 'addTag' ), 'aria-label': t( 'addTag' ) } );
		var tagForm = C.caps.chat_reply ? h( 'form', { class: 'ws-inline', on: { submit: function ( e ) {
			e.preventDefault();
			var tag = tagInput.value.trim();
			tagInput.value = '';
			if ( tag ) {
				act( 'tags', { add: [ tag ] } );
			}
		} } }, [ tagInput, h( 'button', { type: 'submit', class: 'ws-btn quiet', text: '+', 'aria-label': t( 'addTag' ) } ) ] ) : null;
		els.side.appendChild( section( t( 'secTags' ), [ tagList, tagForm ] ) );

		// Linked support requests
		var links = h( 'ul', { class: 'ws-links' } );
		( c.linked_tickets || [] ).forEach( function ( tk ) {
			links.appendChild( h( 'li', {}, [
				h( 'span', {}, [ h( 'strong', { text: tk.number } ), ' ' + tk.subject ] ),
				C.caps.chat_reply ? h( 'button', { type: 'button', text: t( 'unlinkShort' ), 'aria-label': t( 'unlink', tk.number ), on: { click: function () {
					request( 'DELETE', 'agent/conversations/' + c.id + '/links/' + tk.id ).then( refreshDetail ).catch( failAlert );
				} } } ) : null
			] ) );
		} );
		var ticketBits = [ ( c.linked_tickets || [] ).length ? links : h( 'p', { class: 'ws-muted', text: t( 'noTickets' ) } ) ];
		if ( C.caps.ticket_create ) {
			ticketBits.push( h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'convert' ), on: { click: convertDialog } } ) );
		}
		if ( C.caps.chat_reply && C.caps.ticket_view ) {
			var num = h( 'input', { type: 'text', id: 'ws-link-number', placeholder: 'ST-XXXXXX', 'aria-label': t( 'ticketNumber' ) } );
			var linkErr = h( 'p', { class: 'ws-error', hidden: true } );
			ticketBits.push( h( 'p', { class: 'ws-muted', text: t( 'linkTicket' ) } ) );
			ticketBits.push( h( 'form', { class: 'ws-inline', on: { submit: function ( e ) {
				e.preventDefault();
				linkErr.hidden = true;
				request( 'POST', 'agent/conversations/' + c.id + '/links', { json: { ticket_number: num.value.trim() } } ).then( refreshDetail ).catch( function ( res ) {
					linkErr.textContent = errorText( res );
					linkErr.hidden = false;
				} );
			} } }, [ num, h( 'button', { type: 'submit', class: 'ws-btn quiet', text: t( 'link' ) } ) ] ) );
			ticketBits.push( linkErr );
		}
		els.side.appendChild( section( t( 'secTickets' ), ticketBits ) );

		if ( C.caps.chat_reply && c.contact && c.contact.email ) {
			var sentNote = h( 'p', { class: 'ws-help', role: 'status' } );
			els.side.appendChild( h( 'section', { class: 'ws-sec' }, [
				h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'transcriptSend' ), on: { click: function () {
					request( 'POST', 'agent/conversations/' + c.id + '/transcript' ).then( function ( r ) {
						sentNote.textContent = t( 'transcriptSentTo', r.data.sent_to );
						pollThread( true );
					} ).catch( function ( res ) { sentNote.textContent = errorText( res ); } );
				} } } ),
				sentNote
			] ) );
		}
		if ( c.rating ) {
			els.side.appendChild( section( t( 'secRating' ), [ h( 'p', { text: t( 'ratingOf', c.rating.score ) } ), c.rating.comment ? h( 'p', { class: 'ws-muted', text: c.rating.comment } ) : null ] ) );
		}
		if ( C.caps.chat_delete ) {
			els.side.appendChild( h( 'section', { class: 'ws-sec' }, [ h( 'button', { type: 'button', class: 'ws-btn danger', text: t( 'delete' ), on: { click: function () {
				if ( window.confirm( t( 'deleteConfirm' ) ) ) { // eslint-disable-line no-alert
					request( 'DELETE', 'agent/conversations/' + c.id, { query: { confirm: 'true' } } ).then( function () {
						S.selected = null;
						history.replaceState( null, '', location.pathname + location.search );
						emptyThread();
						S.fingerprint = '';
						loadList( true );
					} ).catch( failAlert );
				}
			} } } ) ] ) );
		}
	}

	function refreshDetail() {
		return request( 'GET', 'agent/conversations/' + S.selected ).then( function ( r ) {
			S.conv = r.data;
			paintSide();
			pollThread( true );
		} );
	}

	function convertDialog() {
		var c = S.conv;
		if ( ! c.contact || ! c.contact.email ) {
			toast( t( 'noEmail' ), 'error' );
			return;
		}
		var subject = h( 'input', { type: 'text', id: 'ws-conv-subject', maxlength: '255', value: c.subject || '' } );
		var notifyBox = h( 'input', { type: 'checkbox', id: 'ws-conv-notify', checked: true } );
		var err = h( 'p', { class: 'ws-error', role: 'alert', hidden: true } );
		var dialog = h( 'dialog', { class: 'ws-dialog stlc-ws', 'aria-labelledby': 'ws-conv-title' } );
		var form = h( 'form', { method: 'dialog', on: { submit: function ( e ) {
			e.preventDefault();
			request( 'POST', 'agent/conversations/' + c.id + '/convert', { json: { subject: subject.value, notify_customer: notifyBox.checked } } ).then( function () {
				dialog.close();
				dialog.remove();
				refreshDetail();
			} ).catch( function ( res ) {
				err.textContent = errorText( res );
				err.hidden = false;
			} );
		} } }, [
			h( 'h2', { id: 'ws-conv-title', text: t( 'convertTitle' ) } ),
			h( 'p', { class: 'ws-muted', text: t( 'convertHelp' ) } ),
			h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-conv-subject', text: t( 'subject' ) } ), subject ] ),
			h( 'p', {}, [ notifyBox, ' ', h( 'label', { for: 'ws-conv-notify', text: t( 'notifyCustomer' ) } ) ] ),
			err,
			h( 'div', { class: 'ws-actions' }, [
				h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'create' ) } ),
				h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'cancel' ), on: { click: function () {
					dialog.close();
					dialog.remove();
				} } } )
			] )
		] );
		dialog.appendChild( form );
		document.body.appendChild( dialog );
		dialog.showModal();
		subject.focus();
	}

	/* Saved replies screen ---------------------------------------------- */

	function repliesScreen() {
		var page = h( 'div', { class: 'ws-page' } );
		var inner = h( 'div', { class: 'ws-page-inner' } );
		var listWrap = h( 'div' );
		var formWrap = h( 'div' );
		inner.appendChild( listWrap );
		inner.appendChild( formWrap );
		page.appendChild( inner );
		mount.appendChild( page );

		function refresh() {
			loadCanned( true ).then( function () {
				clear( listWrap );
				listWrap.appendChild( h( 'h2', { text: t( 'replies' ) } ) );
				if ( ! S.canned.length ) {
					listWrap.appendChild( h( 'p', { class: 'ws-muted', text: t( 'noReplies' ) } ) );
					return;
				}
				var ul = h( 'ul', { class: 'ws-replies' } );
				S.canned.forEach( function ( r ) {
					ul.appendChild( h( 'li', {}, [
						h( 'div', { class: 'ws-reply-head' }, [
							h( 'strong', { text: r.title } ),
							r.shortcut ? h( 'span', { class: 'short', text: '/' + r.shortcut } ) : null,
							r.category ? h( 'span', { class: 'ws-pill', text: r.category } ) : null,
							h( 'span', { class: 'meta', text: t( 'scopes.' + r.scope ) } ),
							h( 'span', { class: 'meta', text: t( 'usedTimes', r.usage_count ) } )
						] ),
						h( 'p', { class: 'ws-reply-body', text: r.body } ),
						r.can_edit ? h( 'div', { class: 'ws-actions' }, [
							h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'edit' ), on: { click: function () { editForm( r ); } } } ),
							h( 'button', { type: 'button', class: 'ws-btn danger', text: t( 'deleteReply' ), on: { click: function () {
								if ( window.confirm( t( 'deleteReplyQ', r.title ) ) ) { // eslint-disable-line no-alert
									request( 'DELETE', 'canned-replies/' + r.id ).then( function () {
										refresh();
										editForm( null );
									} );
								}
							} } } )
						] ) : null
					] ) );
				} );
				listWrap.appendChild( ul );
			} );
		}

		function editForm( r ) {
			clear( formWrap );
			var share = S.cannedMeta && S.cannedMeta.can_share;
			var title = h( 'input', { type: 'text', id: 'ws-r-title', maxlength: '190', value: r ? r.title : '' } );
			var shortcut = h( 'input', { type: 'text', id: 'ws-r-short', maxlength: '40', value: r ? r.shortcut : '', 'aria-describedby': 'ws-r-short-help' } );
			var cats = [];
			( S.canned || [] ).forEach( function ( x ) { if ( x.category && cats.indexOf( x.category ) === -1 ) { cats.push( x.category ); } } );
			var category = h( 'input', { type: 'text', id: 'ws-r-cat', maxlength: '80', list: 'ws-r-cats', value: r ? r.category || '' : '', 'aria-describedby': 'ws-r-cat-help' } );
			var catList = h( 'datalist', { id: 'ws-r-cats' }, cats.sort().map( function ( x ) { return h( 'option', { value: x } ); } ) );
			var body = h( 'textarea', { id: 'ws-r-body', 'aria-describedby': 'ws-r-body-help' } );
			body.value = r ? r.body : '';
			var scope = h( 'select', { id: 'ws-r-scope' }, [ 'personal', 'team', 'global' ].filter( function ( s ) { return s === 'personal' || share; } ).map( function ( s ) {
				return h( 'option', { value: s, text: t( 'scopes.' + s ) } );
			} ) );
			scope.value = r ? r.scope : 'personal';
			var team = h( 'select', { id: 'ws-r-team' }, S.teams.map( function ( tm ) { return h( 'option', { value: String( tm.id ), text: tm.name } ); } ) );
			if ( r && r.team_id ) {
				team.value = String( r.team_id );
			}
			var teamField = h( 'div', { class: 'ws-field', hidden: scope.value !== 'team' }, [ h( 'label', { for: 'ws-r-team', text: t( 'team' ) } ), team ] );
			scope.addEventListener( 'change', function () { teamField.hidden = scope.value !== 'team'; } );
			var err = h( 'p', { class: 'ws-error', role: 'alert', hidden: true } );
			var status = h( 'p', { class: 'ws-help', role: 'status' } );
			formWrap.appendChild( h( 'form', { class: 'ws-form', on: { submit: function ( e ) {
				e.preventDefault();
				err.hidden = true;
				if ( ! title.value.trim() || ! body.value.trim() ) {
					err.textContent = t( 'required' );
					err.hidden = false;
					( title.value.trim() ? body : title ).focus();
					return;
				}
				var data = { title: title.value, shortcut: shortcut.value, category: category.value, body: body.value, scope: scope.value };
				if ( scope.value === 'team' ) {
					data.team_id = Number( team.value );
				}
				request( r ? 'PATCH' : 'POST', 'canned-replies' + ( r ? '/' + r.id : '' ), { json: data } ).then( function ( res ) {
					status.textContent = t( 'saved' );
					refresh();
					editForm( res.data );
				} ).catch( function ( res ) {
					err.textContent = errorText( res );
					err.hidden = false;
				} );
			} } }, [
				h( 'h2', { text: r ? t( 'editReply' ) : t( 'newReply' ) } ),
				h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-r-title', text: t( 'title' ) } ), title ] ),
				h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-r-short', text: t( 'shortcut' ) } ), shortcut, h( 'p', { class: 'ws-help', id: 'ws-r-short-help', text: t( 'shortcutHelp' ) } ) ] ),
				h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-r-cat', text: t( 'replyCategory' ) } ), category, catList, h( 'p', { class: 'ws-help', id: 'ws-r-cat-help', text: t( 'replyCategoryHelp' ) } ) ] ),
				h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-r-body', text: t( 'body' ) } ), body, h( 'p', { class: 'ws-help', id: 'ws-r-body-help', text: t( 'bodyHelp', ( S.cannedMeta ? S.cannedMeta.placeholders : [] ).join( ', ' ) ) } ) ] ),
				h( 'div', { class: 'ws-field' }, [ h( 'label', { for: 'ws-r-scope', text: t( 'scope' ) } ), scope ] ),
				teamField,
				err,
				h( 'div', { class: 'ws-actions' }, [
					h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'save' ) } ),
					r ? h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'newReply' ), on: { click: function () { editForm( null ); } } } ) : null
				] ),
				status
			] ) );
		}

		request( 'GET', 'teams' ).then( function ( res ) { S.teams = res.data.items || []; } ).catch( function () {} ).then( function () {
			refresh();
			loadCanned().then( function () { editForm( null ); } );
		} );
	}


	/* Shared bits for the new screens ---------------------------------- */

	function page( title, tools ) {
		var body = h( 'div', { class: 'ws-page-body' } );
		var wrap = h( 'div', { class: 'ws-page' }, [
			// The top bar already shows the page title; this row only holds tools.
			tools && tools.length ? h( 'div', { class: 'ws-page-head' }, [ h( 'span', { class: 'ws-spacer' } ) ].concat( tools ) ) : null,
			body
		] );
		mount.appendChild( wrap );
		return body;
	}

	function dropdown( id, options, value, onChange, label ) {
		var el = h( 'select', { id: id, 'aria-label': label || null, on: { change: function () { onChange( el.value ); } } }, options.map( function ( o ) {
			return h( 'option', { value: String( o[ 0 ] ), text: o[ 1 ] } );
		} ) );
		el.value = value === null || value === undefined ? '' : String( value );
		return el;
	}

	function field( id, label, control, help ) {
		return h( 'div', { class: 'ws-field' }, [ h( 'label', { for: id, text: label } ), control, help ? h( 'p', { class: 'ws-help', text: help } ) : null ] );
	}

	function slaBadge( sla ) {
		var parts = [];
		[ [ 'first_response', t( 'slaFirst' ) ], [ 'resolution', t( 'slaResolve' ) ] ].forEach( function ( p ) {
			var s = sla && sla[ p[ 0 ] ];
			if ( ! s || s.state === 'none' ) {
				return;
			}
			var text = s.state === 'breached' ? t( 'sla.breached' ) : ( s.state === 'on_track' || s.state === 'due_soon' ? t( 'sla.' + s.state, ago( s.due_at ? s.due_at.replace( ' ', 'T' ) + 'Z' : null ) ) : t( 'sla.' + s.state ) );
			parts.push( { label: p[ 1 ], state: s.state, text: text } );
		} );
		return parts;
	}

	/** The single most urgent target, for list rows. */
	function slaShort( sla ) {
		var parts = slaBadge( sla ).filter( function ( p ) { return p.state !== 'met' && p.state !== 'missed'; } );
		if ( ! parts.length ) {
			return null;
		}
		var order = { breached: 0, due_soon: 1, on_track: 2, paused: 3 };
		parts.sort( function ( a, b ) { return order[ a.state ] - order[ b.state ]; } );
		return h( 'span', { class: 'ws-sla ' + parts[ 0 ].state, text: parts[ 0 ].label + ' ' + parts[ 0 ].text } );
	}

	function failAlert( res ) {
		toast( errorText( res ), 'error' );
	}

	/* Overview ---------------------------------------------------------- */

	function overviewScreen() {
		var body = page( t( 'navOverview' ) );
		function paint( d ) {
			clear( body );
			var grid = h( 'div', { class: 'ws-ov' } );
			if ( d.chats ) {
				var list = h( 'ul', { class: 'ws-ov-list' } );
				d.chats.oldest_waiting.forEach( function ( c ) {
					list.appendChild( h( 'li', {}, [
						h( 'a', { href: C.urls.chats + '#chat=' + c.id, text: c.name || t( 'visitor' ) } ),
						h( 'span', { class: 'wait', text: t( 'waitingFor', span( c.since ) ) } ),
						h( 'span', { class: 'ws-muted', text: c.preview || '' } )
					] ) );
				} );
				var today = d.chats.today;
				var todayText = [ t( 'ovStarted', today.started ), t( 'ovResolved', today.resolved ),
					today.avg_first_response_sec === null ? t( 'ovNoReplies' ) : t( 'ovFirstResp', today.avg_first_response_sec < 60 ? today.avg_first_response_sec + 's' : Math.round( today.avg_first_response_sec / 60 ) + 'm' ) ].join( '. ' ) + '.';
				grid.appendChild( h( 'section', { class: 'ws-ov-col' }, [
					h( 'h3', { text: t( 'chats' ) } ),
					h( 'p', { class: 'ws-ov-big' + ( d.chats.waiting ? ' alert' : '' ) }, [ h( 'strong', { text: String( d.chats.waiting ) } ), ' ' + t( 'ovWaiting' ) ] ),
					h( 'p', { class: 'ws-ov-line', text: d.chats.mine + ' ' + t( 'ovMine' ).toLowerCase() + ', ' + d.chats.open + ' ' + t( 'ovOpen' ).toLowerCase() } ),
					h( 'h4', { text: t( 'ovOldest' ) } ),
					d.chats.oldest_waiting.length ? list : h( 'p', { class: 'ws-muted', text: t( 'ovNobody' ) } ),
					h( 'h4', { text: t( 'ovToday' ) } ),
					h( 'p', { class: 'ws-ov-line', text: todayText } )
				] ) );
			}
			if ( d.tickets ) {
				var tl = h( 'ul', { class: 'ws-ov-list' } );
				d.tickets.urgent.forEach( function ( tk ) {
					tl.appendChild( h( 'li', {}, [
						h( 'a', { href: C.urls.tickets + '#ticket=' + tk.id, text: tk.number + ' ' + tk.subject } ),
						slaShort( tk.sla ) || h( 'span', { class: 'ws-sla due_soon', text: t( 'pr.' + tk.priority ) } ),
						h( 'span', { class: 'ws-muted', text: tk.owner ? tk.owner.name : t( 'unassigned' ) } )
					] ) );
				} );
				var c = d.tickets.counts;
				grid.appendChild( h( 'section', { class: 'ws-ov-col' }, [
					h( 'h3', { text: t( 'navTickets' ) } ),
					h( 'p', { class: 'ws-ov-big' + ( c.overdue ? ' alert' : '' ) }, [ h( 'strong', { text: String( c.overdue ) } ), ' ' + t( 'ovOverdue' ) ] ),
					h( 'p', { class: 'ws-ov-line', text: c.unassigned + ' ' + t( 'ovUnassigned' ).toLowerCase() + ', ' + c.mine + ' ' + t( 'ovMyTickets' ).toLowerCase() } ),
					h( 'h4', { text: t( 'ovAttention' ) } ),
					d.tickets.urgent.length ? tl : h( 'p', { class: 'ws-muted', text: t( 'ovAllClear' ) } )
				] ) );
			}
			var ag = h( 'ul', { class: 'ws-ov-list' } );
			d.agents.forEach( function ( a ) {
				ag.appendChild( h( 'li', {}, [ h( 'span', { class: 'ws-me-avatar' }, [ avatar( a.name, 'sm' ), h( 'span', { class: 'dot', 'aria-hidden': 'true' } ) ] ), h( 'strong', { text: a.name } ), h( 'span', { class: 'ws-muted', text: a.max ? t( 'ovLoad', a.chats, a.max ) : t( 'ovLoadNoMax', a.chats ) } ) ] ) );
			} );
			grid.appendChild( h( 'section', { class: 'ws-ov-col' }, [
				h( 'h3', { text: t( 'ovOnline' ) } ),
				d.agents.length ? ag : h( 'p', { class: 'ws-muted', text: t( 'ovNoneOnline' ) } )
			] ) );
			body.appendChild( grid );
		}
		function load() {
			request( 'GET', 'agent/overview' ).then( function ( r ) {
				banner( false );
				paint( r.data );
			} ).catch( function () { banner( true ); } ).then( function () {
				S.timers.overview = window.setTimeout( load, document.hidden ? 60000 : 15000 );
			} );
		}
		load();
	}

	/* Tickets ----------------------------------------------------------- */

	var T = { view: 'mine', q: '', sort: 'updated', category: '', priority: '', items: [], fingerprint: '', selected: null, ticket: null, replies: {}, order: [], lastId: 0, categories: [], mode: 'reply' };

	function ticketsScreen() {
		try {
			T.view = window.localStorage.getItem( 'stlc-desk-tview' ) || 'mine';
		} catch ( e ) {}
		var views = [ [ 'mine', 'tvMine' ], [ 'unassigned', 'tvUnassigned' ], [ 'all', 'tvAll' ], [ 'overdue', 'tvOverdue' ], [ 'waiting_customer', 'tvWaiting' ], [ 'resolved', 'tvResolved' ], [ 'closed', 'tvClosed' ] ];
		if ( C.caps.ticket_delete ) {
			views.push( [ 'spam', 'tvSpam' ] );
		}
		var viewList = h( 'ul', { class: 'ws-views', 'aria-label': t( 'navTickets' ) } );
		views.forEach( function ( v ) {
			viewList.appendChild( h( 'li', {}, [ h( 'button', { type: 'button', 'data-view': v[ 0 ], 'aria-pressed': T.view === v[ 0 ] ? 'true' : 'false', text: t( v[ 1 ] ), on: { click: function () {
				T.view = v[ 0 ];
				try { window.localStorage.setItem( 'stlc-desk-tview', T.view ); } catch ( e ) {}
				Array.prototype.forEach.call( viewList.querySelectorAll( 'button' ), function ( b ) { b.setAttribute( 'aria-pressed', b.dataset.view === T.view ? 'true' : 'false' ); } );
				loadQueue( true );
			} } } ) ] ) );
		} );
		var search = h( 'input', { type: 'search', placeholder: t( 'tSearch' ), 'aria-label': t( 'tSearch' ), on: { input: debounce( function () {
			T.q = search.value.trim();
			loadQueue( true );
		}, 300 ) } } );
		var sorts = Object.keys( C.i18n.sorts ).map( function ( k ) { return [ k, C.i18n.sorts[ k ] ]; } );
		var filters = h( 'div', { class: 'ws-filters' }, [
			dropdown( 'ws-t-sort', sorts, T.sort, function ( v ) { T.sort = v; loadQueue( true ); }, t( 'sortBy' ) ),
			els.tCat = dropdown( 'ws-t-cat', [ [ '', t( 'allCategories' ) ] ], '', function ( v ) { T.category = v; loadQueue( true ); }, t( 'category' ) ),
			dropdown( 'ws-t-pri', [ [ '', t( 'allPriorities' ) ] ].concat( [ 'urgent', 'high', 'normal', 'low' ].map( function ( p ) { return [ p, t( 'pr.' + p ) ]; } ) ), '', function ( v ) { T.priority = v; loadQueue( true ); }, t( 'priority' ) )
		] );
		els.tRows = h( 'ul', { class: 'ws-rows', 'aria-label': t( 'navTickets' ) } );
		var newBtn = C.caps.ticket_create ? h( 'button', { type: 'button', class: 'ws-btn ws-new', text: t( 'newTicket' ), on: { click: newTicketDialog } } ) : null;
		els.tList = h( 'section', { class: 'ws-list' }, [ viewList, h( 'div', { class: 'ws-search' }, [ search, filters, newBtn ] ), els.tRows ] );
		els.tThread = h( 'section', { class: 'ws-thread' } );
		els.tSide = h( 'aside', { class: 'ws-side', 'aria-label': t( 'secDetails' ) } );
		els.tMain = h( 'div', { class: 'ws-main' }, [ els.tList, els.tThread, els.tSide ] );
		mount.appendChild( els.tMain );
		ticketEmpty();
		request( 'GET', 'ticket-categories' ).then( function ( r ) {
			T.categories = ( r.data.items || [] ).filter( function ( c ) { return c.status === 'active'; } );
			T.categories.forEach( function ( c ) { els.tCat.appendChild( h( 'option', { value: String( c.id ), text: c.name } ) ); } );
		} ).catch( function () {} );
		loadAgents();
		request( 'GET', 'teams' ).then( function ( r ) { S.teams = r.data.items || []; } ).catch( function () {} );
		loadQueue( true );
		var m = /(?:^|#)ticket=(\d+)/.exec( location.hash );
		if ( m ) {
			openTicket( Number( m[ 1 ] ) );
		}
	}

	function loadQueue( reset ) {
		window.clearTimeout( S.timers.queue );
		var q = { view: T.view, q: T.q, sort: T.sort, category_id: T.category, priority: T.priority, per_page: 50, fingerprint: reset ? '' : T.fingerprint };
		request( 'GET', 'agent/tickets', { query: q } ).then( function ( r ) {
			banner( false );
			if ( r.data.changed !== false ) {
				T.items = r.data.items;
				T.fingerprint = r.data.fingerprint;
				paintQueue();
			}
		} ).catch( function () { banner( true ); } ).then( function () {
			S.timers.queue = window.setTimeout( function () { loadQueue( false ); }, document.hidden ? 30000 : 10000 );
		} );
	}

	function paintQueue() {
		clear( els.tRows );
		if ( ! T.items.length ) {
			els.tRows.appendChild( h( 'li', {}, [ h( 'p', { class: 'ws-empty', text: t( 'tEmpty' ) } ) ] ) );
			return;
		}
		T.items.forEach( function ( tk ) {
			var meta = [ h( 'span', { text: tk.number } ), h( 'span', { text: t( 'ts.' + tk.status ) } ), h( 'span', { text: tk.owner ? ( tk.owner.id === C.me.id ? t( 'you' ) : tk.owner.name ) : t( 'unassigned' ) } ) ];
			if ( tk.priority === 'high' || tk.priority === 'urgent' ) {
				meta.push( h( 'span', { class: tk.priority, text: t( 'pr.' + tk.priority ) } ) );
			}
			var sla = slaShort( tk.sla );
			if ( sla ) {
				meta.push( sla );
			}
			els.tRows.appendChild( h( 'li', {}, [ h( 'button', { type: 'button', class: 'ws-row', 'aria-current': T.selected === tk.id ? 'true' : null, on: { click: function () { openTicket( tk.id ); } } }, [
				h( 'span', { class: 'ws-row-name', text: tk.subject } ),
				h( 'span', { class: 'ws-row-time', text: ago( tk.last_activity ) } ),
				h( 'span', { class: 'ws-row-preview', text: tk.requester.name + ( tk.category ? '  ' + tk.category.name : '' ) } ),
				h( 'span', { class: 'ws-row-meta' }, meta )
			] ) ] ) );
		} );
	}

	function ticketEmpty() {
		clear( els.tThread );
		clear( els.tSide );
		els.tMain.classList.remove( 'has-chat' );
		els.tThread.appendChild( h( 'p', { class: 'ws-placeholder', text: t( 'tPick' ) } ) );
	}

	function openTicket( id ) {
		window.clearTimeout( S.timers.ticket );
		T.selected = id;
		T.ticket = null;
		T.replies = {};
		T.order = [];
		T.lastId = 0;
		history.replaceState( null, '', location.pathname + location.search + '#ticket=' + id );
		paintQueue();
		els.tMain.classList.add( 'has-chat' );
		clear( els.tThread );
		clear( els.tSide );
		els.tComposerKey = null;
		els.tInput = null;
		els.tHead = h( 'div', { class: 'ws-thread-head' } );
		els.tEntries = h( 'ol', { class: 'ws-messages ws-entries', tabindex: '0', 'aria-label': t( 'ticketListLabel' ), 'aria-live': 'polite', 'aria-relevant': 'additions' } );
		els.tComposer = h( 'div' );
		els.tThread.appendChild( els.tHead );
		els.tThread.appendChild( els.tEntries );
		els.tThread.appendChild( els.tComposer );
		Promise.all( [ request( 'GET', 'agent/tickets/' + id ), request( 'GET', 'agent/tickets/' + id + '/replies', { query: { limit: 100 } } ) ] ).then( function ( r ) {
			if ( T.selected !== id ) {
				return;
			}
			T.ticket = r[ 0 ].data;
			addEntries( r[ 1 ].data.replies );
			paintTicket();
			window.requestAnimationFrame( function () { els.tEntries.scrollTop = els.tEntries.scrollHeight; } );
		} ).catch( function ( res ) {
			clear( els.tThread );
			els.tThread.appendChild( h( 'p', { class: 'ws-placeholder', text: errorText( res ) } ) );
		} );
		S.timers.ticket = window.setTimeout( pollTicket, 15000 );
	}

	function pollTicket() {
		// Cancel any pending check first: actions call this directly, and without
		// this each one would start another polling loop on top of the last.
		window.clearTimeout( S.timers.ticket );
		var id = T.selected;
		if ( ! id ) {
			return;
		}
		request( 'GET', 'agent/tickets/' + id + '/replies', { query: { after_id: T.lastId, limit: 100 } } ).then( function ( r ) {
			if ( T.selected !== id ) {
				return;
			}
			if ( addEntries( r.data.replies ) || ( T.ticket && r.data.status !== T.ticket.status ) ) {
				return refreshTicket();
			}
		} ).catch( function () {} ).then( function () {
			if ( T.selected === id ) {
				S.timers.ticket = window.setTimeout( pollTicket, document.hidden ? 60000 : 15000 );
			}
		} );
	}

	function refreshTicket() {
		var id = T.selected;
		return request( 'GET', 'agent/tickets/' + id ).then( function ( r ) {
			if ( T.selected === id ) {
				T.ticket = r.data;
				paintTicket( true );
				T.fingerprint = '';
				loadQueue( false );
			}
		} );
	}

	function addEntries( list ) {
		var added = false;
		( list || [] ).forEach( function ( r ) {
			if ( T.replies[ r.id ] ) {
				return;
			}
			T.replies[ r.id ] = r;
			T.order.push( r.id );
			T.lastId = Math.max( T.lastId, r.id );
			var el = ticketEntry( r );
			if ( el ) {
				els.tEntries.appendChild( el );
			}
			added = true;
		} );
		return added;
	}

	function ticketEntry( r ) {
		if ( r.type === 'event' ) {
			var ev = r.event || {};
			var arg = ev.agent_name || ( ev.to ? ( C.i18n.ts[ ev.to ] || C.i18n.pr[ ev.to ] || ev.to ) : '' ) || ev.conversation_id || '';
			var label = C.i18n.tev[ ev.type ] ? t( 'tev.' + ev.type, arg ) : '';
			return label ? h( 'li', { class: 'ws-event' }, [ h( 'span', { class: 'ws-event-pill', text: label + '  ' + dateTime( r.created_at ) } ) ] ) : null;
		}
		var isNote = r.type === 'note';
		var who = r.type === 'description' ? t( 'description' ) + ': ' + ( r.author.name || '' ) : ( isNote ? t( 'privateLabel', r.author.name || '' ) : ( r.author.type === 'agent' && r.author_id === C.me.id ? t( 'you' ) : r.author.name ) );
		var body = h( 'div', { class: 'ws-entry-body' } );
		if ( r.body ) {
			body.appendChild( linkify( r.body ) );
		}
		var files = ( r.attachments || [] ).map( function ( a ) {
			return h( 'li', {}, [ h( 'a', { href: a.url, target: '_blank', rel: 'noopener' }, [ a.is_image ? h( 'img', { src: a.url, alt: a.name, loading: 'lazy' } ) : a.name ] ) ] );
		} );
		return h( 'li', { class: 'ws-entry ' + ( isNote ? 'note' : r.author.type ) + ( r.type === 'description' ? ' description' : '' ) }, [
			h( 'p', { class: 'ws-entry-head' }, [ avatar( r.author.name || who, 'sm' ), h( 'strong', { text: who } ), h( 'span', { class: 'ws-muted', text: dateTime( r.created_at ) } ) ] ),
			body,
			files.length ? h( 'ul', { class: 'ws-files' }, files ) : null
		] );
	}

	function paintTicket( keepComposer ) {
		var tk = T.ticket;
		clear( els.tHead );
		els.tHead.appendChild( h( 'button', { type: 'button', class: 'ws-icon ws-back', 'aria-label': t( 'back' ), on: { click: function () {
			T.selected = null;
			history.replaceState( null, '', location.pathname + location.search );
			ticketEmpty();
			paintQueue();
		} } }, [ svg( ICON.back ) ] ) );
		els.tHead.appendChild( h( 'div', {}, [ h( 'h2', { text: tk.subject } ), h( 'span', { class: 'meta', text: tk.number + '  ' + tk.requester.name } ) ] ) );
		els.tHead.appendChild( h( 'span', { class: 'ws-pill', text: t( 'ts.' + tk.status ) } ) );
		slaBadge( tk.sla ).forEach( function ( b ) {
			els.tHead.appendChild( h( 'span', { class: 'ws-sla ' + b.state, text: b.label + ' ' + b.text } ) );
		} );
		els.tHead.appendChild( h( 'span', { class: 'ws-spacer' } ) );
		if ( ! tk.owner && C.caps.ticket_assign && [ 'new', 'open', 'in_progress', 'waiting_customer', 'waiting_staff' ].indexOf( tk.status ) !== -1 ) {
			els.tHead.appendChild( h( 'button', { type: 'button', class: 'ws-btn', text: t( 'claim' ), on: { click: function () { tAct( 'claim' ); } } } ) );
		}
		paintTicketSide();
		if ( ! keepComposer || ! els.tInput ) {
			paintTicketComposer();
		} else {
			paintTicketComposer( els.tInput.value );
		}
	}

	function paintTicketComposer( draft ) {
		var tk = T.ticket;
		var canReply = C.caps.ticket_reply && [ 'closed', 'spam' ].indexOf( tk.status ) === -1;
		var key = tk.id + '|' + canReply;
		if ( els.tInput && els.tComposer.contains( els.tInput ) && els.tComposerKey === key ) {
			return; // Keep focus, caret and any open picker.
		}
		els.tComposerKey = key;
		clear( els.tComposer );
		els.tInput = null;
		if ( ! canReply && ! C.caps.ticket_note ) {
			return;
		}
		var comp = makeComposer( {
			canReply: canReply,
			canNote: C.caps.ticket_note,
			mode: T.mode,
			draft: draft || '',
			draftKey: 't-' + tk.id,
			multiline: true,
			maxLength: 50000,
			replyLabel: t( 'tReply' ),
			replyPlaceholder: t( 'tReply' ),
			replyHelp: t( 'tReplyHelp' ),
			canned: { ticket_id: tk.id },
			onMode: function ( m ) { T.mode = m; },
			onSend: function ( text, files, mode ) {
				var fd = new FormData();
				fd.append( 'body', text );
				fd.append( 'visibility', mode === 'note' ? 'private' : 'public' );
				fd.append( 'client_ref', uid() );
				files.forEach( function ( f ) { fd.append( 'files[]', f, f.name ); } );
				var id = tk.id;
				request( 'POST', 'agent/tickets/' + id + '/replies', { form: fd } ).then( function ( r ) {
					if ( T.selected !== id ) {
						return;
					}
					addEntries( [ r.data.reply ] );
					T.ticket = r.data.ticket;
					paintTicket( true );
					els.tEntries.scrollTop = els.tEntries.scrollHeight;
					T.fingerprint = '';
					pollTicket();
				} ).catch( function ( res ) {
					comp.input.value = text;
					comp.showError( errorText( res ) );
				} );
			}
		} );
		if ( ! canReply ) {
			comp.el.insertBefore( h( 'p', { class: 'ws-help', text: t( 'tClosedReply' ) } ), comp.el.firstChild );
		}
		els.tComposer.appendChild( comp.el );
		els.tInput = comp.input;
	}

	function tAct( action, json ) {
		var id = T.selected;
		return request( 'POST', 'agent/tickets/' + id + '/' + action, { json: json || {} } ).then( function ( r ) {
			if ( T.selected === id ) {
				T.ticket = r.data;
				paintTicket( true );
				T.fingerprint = '';
				loadQueue( false );
				pollTicket();
			}
		} ).catch( function ( res ) {
			failAlert( res );
			refreshTicket();
		} );
	}

	function paintTicketSide() {
		keepTyping( els.tSide, paintTicketSideNow );
	}

	function paintTicketSideNow() {
		var tk = T.ticket;
		var side = els.tSide;
		clear( side );
		var requester = [ dl( [
			[ t( 'title' ), tk.requester.name ],
			[ t( 'email' ), tk.requester.email ? h( 'a', { href: 'mailto:' + tk.requester.email, text: tk.requester.email } ) : null ],
			[ t( 'source' ), C.i18n.sources[ tk.source ] || tk.source ],
			[ t( 'firstSeen' ), dateTime( tk.created_at ) ],
			[ '', tk.reopen_count ? t( 'reopened', tk.reopen_count ) : '' ]
		] ) ];
		if ( C.urls.contacts && tk.contact_id ) {
			requester.push( h( 'p', {}, [ h( 'a', { href: C.urls.contacts + '#contact=' + tk.contact_id, text: t( 'contactLink' ) } ) ] ) );
		}
		side.appendChild( h( 'div', { class: 'ws-profile' }, [
			avatar( tk.requester.name || tk.requester.email, 'lg' ),
			h( 'div', { class: 'ws-profile-text' }, [ h( 'strong', { text: tk.requester.name } ), tk.requester.email ? h( 'span', { text: tk.requester.email } ) : null ] )
		] ) );
		side.appendChild( section( t( 'secRequester' ), requester ) );

		var details = [];
		var active = [ 'new', 'open', 'in_progress', 'waiting_customer', 'waiting_staff' ].indexOf( tk.status ) !== -1;
		if ( C.caps.ticket_manage ) {
			var statuses = [ 'new', 'open', 'in_progress', 'waiting_customer', 'waiting_staff', 'resolved', 'closed', 'spam' ].filter( function ( st ) { return st !== 'spam' || C.caps.ticket_delete || tk.status === 'spam'; } );
			details.push( field( 'ws-t-status', t( 'statusLabel' ), dropdown( 'ws-t-status', statuses.map( function ( st ) { return [ st, t( 'ts.' + st ) ]; } ), tk.status, function ( v ) { tAct( 'status', { status: v } ); } ) ) );
			details.push( field( 'ws-t-priority', t( 'priority' ), dropdown( 'ws-t-priority', [ 'low', 'normal', 'high', 'urgent' ].map( function ( p ) { return [ p, t( 'pr.' + p ) ]; } ), tk.priority, function ( v ) { tAct( 'priority', { priority: v } ); } ) ) );
			details.push( field( 'ws-t-category', t( 'category' ), dropdown( 'ws-t-category', [ [ '', t( 'noCategory' ) ] ].concat( T.categories.map( function ( c ) { return [ c.id, c.name ]; } ) ), tk.category ? tk.category.id : '', function ( v ) { tAct( 'category', { category_id: v ? Number( v ) : null } ); } ) ) );
		} else {
			details.push( dl( [ [ t( 'statusLabel' ), t( 'ts.' + tk.status ) ], [ t( 'priority' ), t( 'pr.' + tk.priority ) ], [ t( 'category' ), tk.category ? tk.category.name : t( 'noCategory' ) ] ] ) );
		}
		if ( C.caps.ticket_assign && active ) {
			details.push( field( 'ws-t-owner', t( 'owner' ), dropdown( 'ws-t-owner', [ [ '', t( 'unassigned' ) ] ].concat( S.agents.filter( function ( a ) { return a.is_active; } ).map( function ( a ) { return [ a.user_id, a.name ]; } ) ), tk.owner ? tk.owner.id : '', function ( v ) {
				tAct( v ? 'assign' : 'unassign', v ? { user_id: Number( v ) } : {} );
			} ) ) );
			if ( S.teams.length ) {
				details.push( field( 'ws-t-team', t( 'team' ), dropdown( 'ws-t-team', [ [ '', t( 'noTeam' ) ] ].concat( S.teams.map( function ( tm ) { return [ tm.id, tm.name ]; } ) ), tk.team_id || '', function ( v ) {
					tAct( 'transfer', { team_id: v ? Number( v ) : null } );
				} ) ) );
			}
		} else {
			details.push( dl( [ [ t( 'owner' ), tk.owner ? tk.owner.name : t( 'unassigned' ) ] ] ) );
		}
		side.appendChild( section( t( 'secDetails' ), details ) );

		var badges = slaBadge( tk.sla );
		if ( badges.length ) {
			side.appendChild( section( t( 'secSla' ), [ dl( badges.map( function ( b ) {
				var due = tk.sla[ b.label === t( 'slaFirst' ) ? 'first_response' : 'resolution' ].due_at;
				return [ b.label, h( 'span', {}, [ h( 'span', { class: 'ws-sla ' + b.state, text: b.text } ), due ? ' ' + dateTime( due.replace( ' ', 'T' ) + 'Z' ) : '' ] ) ];
			} ) ) ] ) );
		}
		if ( tk.custom_fields && tk.custom_fields.length ) {
			side.appendChild( section( t( 'secFields' ), [ dl( tk.custom_fields.map( function ( f ) {
				return [ f.label, Array.isArray( f.value ) ? f.value.join( ', ' ) : ( f.value === true ? '✓' : String( f.value ) ) ];
			} ) ) ] ) );
		}

		var tagList = h( 'ul', { class: 'ws-tags' } );
		( tk.tags || [] ).forEach( function ( tag ) {
			tagList.appendChild( h( 'li', {}, [ tag, C.caps.ticket_manage ? h( 'button', { type: 'button', 'aria-label': t( 'removeTag', tag ), text: '×', on: { click: function () { tAct( 'tags', { remove: [ tag ] } ); } } } ) : null ] ) );
		} );
		var tagInput = h( 'input', { type: 'text', id: 'ws-t-tag', maxlength: '80', placeholder: t( 'addTag' ), 'aria-label': t( 'addTag' ) } );
		side.appendChild( section( t( 'secTags' ), [ tagList, C.caps.ticket_manage ? h( 'form', { class: 'ws-inline', on: { submit: function ( e ) {
			e.preventDefault();
			var tag = tagInput.value.trim();
			tagInput.value = '';
			if ( tag ) {
				tAct( 'tags', { add: [ tag ] } );
			}
		} } }, [ tagInput, h( 'button', { type: 'submit', class: 'ws-btn quiet', text: '+', 'aria-label': t( 'addTag' ) } ) ] ) : null ] ) );

		var followers = ( tk.followers || [] ).map( function ( f ) { return f.name; } );
		side.appendChild( section( t( 'secFollowers' ), [
			h( 'p', { class: 'ws-muted', text: followers.length ? followers.join( ', ' ) : t( 'noFollowers' ) } ),
			h( 'button', { type: 'button', class: 'ws-btn quiet', text: tk.following ? t( 'unfollow' ) : t( 'follow' ), on: { click: function () { tAct( tk.following ? 'unfollow' : 'follow' ); } } } )
		] ) );

		var chats = h( 'ul', { class: 'ws-links' } );
		( tk.linked_chats || [] ).forEach( function ( c ) {
			chats.appendChild( h( 'li', {}, [ C.urls.chats ? h( 'a', { href: C.urls.chats + '#chat=' + c.id, text: t( 'openChat', c.id ) } ) : t( 'openChat', c.id ), h( 'span', { class: 'ws-muted', text: c.subject || '' } ) ] ) );
		} );
		side.appendChild( section( t( 'secChats' ), [ ( tk.linked_chats || [] ).length ? chats : h( 'p', { class: 'ws-muted', text: t( 'noChats' ) } ) ] ) );

		var historyList = h( 'ol', { class: 'ws-history' } );
		var details2 = h( 'details', { on: { toggle: function () {
			if ( details2.open && ! historyList.childNodes.length ) {
				request( 'GET', 'agent/tickets/' + tk.id + '/history' ).then( function ( r ) {
					r.data.items.forEach( function ( it ) {
						historyList.appendChild( h( 'li', { text: dateTime( it.created_at ) + '  ' + it.actor.name + ': ' + it.action + ( it.old !== null ? ' ' + it.old : '' ) + ( it.new !== null ? ' → ' + it.new : '' ) } ) );
					} );
				} );
			}
		} } }, [ h( 'summary', { text: t( 'secHistory' ) } ), historyList ] );
		side.appendChild( h( 'section', { class: 'ws-sec' }, [ details2 ] ) );

		if ( C.caps.ticket_delete ) {
			side.appendChild( h( 'section', { class: 'ws-sec' }, [ h( 'button', { type: 'button', class: 'ws-btn danger', text: t( 'deleteTicket' ), on: { click: function () {
				if ( window.confirm( t( 'deleteTicketQ' ) ) ) { // eslint-disable-line no-alert
					request( 'DELETE', 'agent/tickets/' + tk.id, { query: { confirm: 'true' } } ).then( function () {
						T.selected = null;
						history.replaceState( null, '', location.pathname + location.search );
						ticketEmpty();
						loadQueue( true );
					} ).catch( failAlert );
				}
			} } } ) ] ) );
		}
	}

	function newTicketDialog() {
		var name = h( 'input', { type: 'text', id: 'ws-nt-name', maxlength: '190' } );
		var email = h( 'input', { type: 'email', id: 'ws-nt-email', maxlength: '190' } );
		var subject = h( 'input', { type: 'text', id: 'ws-nt-subject', maxlength: '255' } );
		var desc = h( 'textarea', { id: 'ws-nt-desc', rows: '5' } );
		var cat = dropdown( 'ws-nt-cat', [ [ '', t( 'noCategory' ) ] ].concat( T.categories.map( function ( c ) { return [ c.id, c.name ]; } ) ), '', function () {} );
		var notify = h( 'input', { type: 'checkbox', id: 'ws-nt-notify', checked: true } );
		var err = h( 'p', { class: 'ws-error', role: 'alert', hidden: true } );
		var dialog = h( 'dialog', { class: 'ws-dialog stlc-ws', 'aria-labelledby': 'ws-nt-title' } );
		var close = function () { dialog.close(); dialog.remove(); };
		dialog.appendChild( h( 'form', { on: { submit: function ( e ) {
			e.preventDefault();
			err.hidden = true;
			request( 'POST', 'agent/tickets', { json: {
				name: name.value, email: email.value, subject: subject.value, description: desc.value,
				category_id: cat.value ? Number( cat.value ) : undefined, notify_customer: notify.checked, idempotency_key: uid()
			} } ).then( function ( r ) {
				close();
				loadQueue( true );
				openTicket( r.data.id );
			} ).catch( function ( res ) {
				err.textContent = errorText( res );
				err.hidden = false;
			} );
		} } }, [
			h( 'h2', { id: 'ws-nt-title', text: t( 'newTicketTitle' ) } ),
			field( 'ws-nt-name', t( 'custName' ), name ),
			field( 'ws-nt-email', t( 'custEmail' ), email ),
			field( 'ws-nt-subject', t( 'subject' ), subject ),
			field( 'ws-nt-desc', t( 'tDescription' ), desc ),
			field( 'ws-nt-cat', t( 'category' ), cat ),
			h( 'p', {}, [ notify, ' ', h( 'label', { for: 'ws-nt-notify', text: t( 'notifyNew' ) } ) ] ),
			err,
			h( 'div', { class: 'ws-actions' }, [ h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'create' ) } ), h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'cancel' ), on: { click: close } } ) ] )
		] ) );
		document.body.appendChild( dialog );
		dialog.showModal();
		name.focus();
	}

	/* Contacts ---------------------------------------------------------- */

	function contactsScreen() {
		var q = '';
		var rows = h( 'ul', { class: 'ws-rows', 'aria-label': t( 'navContacts' ) } );
		var detail = h( 'section', { class: 'ws-thread ws-contact' } );
		var search = h( 'input', { type: 'search', placeholder: t( 'cSearch' ), 'aria-label': t( 'cSearch' ), on: { input: debounce( function () {
			q = search.value.trim();
			load();
		}, 300 ) } } );
		var main = h( 'div', { class: 'ws-main two' }, [ h( 'section', { class: 'ws-list' }, [ h( 'div', { class: 'ws-search ws-search-top' }, [ search ] ), rows ] ), detail ] );
		mount.appendChild( main );
		var current = null;

		function load() {
			request( 'GET', 'contacts', { query: { q: q, per_page: 50 } } ).then( function ( r ) {
				clear( rows );
				if ( ! r.data.items.length ) {
					rows.appendChild( h( 'li', {}, [ h( 'p', { class: 'ws-empty', text: t( 'cEmpty' ) } ) ] ) );
				}
				r.data.items.forEach( function ( c ) {
					rows.appendChild( h( 'li', {}, [ h( 'button', { type: 'button', class: 'ws-row', 'aria-current': current === c.id ? 'true' : null, on: { click: function () { show( c.id ); } } }, [
						h( 'span', { class: 'ws-row-name', text: c.name || c.email } ),
						h( 'span', { class: 'ws-row-time', text: ago( c.last_seen ) } ),
						h( 'span', { class: 'ws-row-preview', text: c.name ? c.email : '' } ),
						h( 'span', { class: 'ws-row-meta', text: t( 'cCounts', c.chats, c.tickets ) } )
					] ) ] ) );
				} );
			} ).catch( function () { banner( true ); } );
		}

		function show( id ) {
			current = id;
			history.replaceState( null, '', location.pathname + location.search + '#contact=' + id );
			main.classList.add( 'has-chat' );
			Array.prototype.forEach.call( rows.querySelectorAll( '.ws-row' ), function ( b ) { b.removeAttribute( 'aria-current' ); } );
			request( 'GET', 'contacts/' + id ).then( function ( r ) {
				var c = r.data;
				clear( detail );
				var chats = h( 'ul', { class: 'ws-links' } );
				c.chats.forEach( function ( ch ) {
					chats.appendChild( h( 'li', {}, [ C.urls.chats ? h( 'a', { href: C.urls.chats + '#chat=' + ch.id, text: t( 'openChat', ch.id ) } ) : t( 'openChat', ch.id ), h( 'span', { class: 'ws-muted', text: t( 'st.' + ch.status ) + '  ' + dateTime( ch.created_at ) } ) ] ) );
				} );
				var tickets = h( 'ul', { class: 'ws-links' } );
				c.tickets.forEach( function ( tk ) {
					tickets.appendChild( h( 'li', {}, [ C.urls.tickets ? h( 'a', { href: C.urls.tickets + '#ticket=' + tk.id, text: tk.number + ' ' + tk.subject } ) : tk.number, h( 'span', { class: 'ws-muted', text: tk.status_label } ) ] ) );
				} );
				detail.appendChild( h( 'div', { class: 'ws-thread-head' }, [
					h( 'button', { type: 'button', class: 'ws-icon ws-back', 'aria-label': t( 'back' ), on: { click: function () { main.classList.remove( 'has-chat' ); } } }, [ svg( ICON.back ) ] ),
					h( 'div', {}, [ h( 'h2', { text: c.name || c.email } ), h( 'span', { class: 'meta', text: c.email } ) ] )
				] ) );
				detail.appendChild( h( 'div', { class: 'ws-contact-body' }, [
					section( t( 'secVisitor' ), [ dl( [
						[ t( 'email' ), c.email ? h( 'a', { href: 'mailto:' + c.email, text: c.email } ) : null ],
						[ '', c.email ? ( c.verified ? t( 'verified' ) : t( 'unverified' ) ) : '' ],
						[ t( 'language' ), c.locale ],
						[ t( 'timezone' ), c.timezone ],
						[ t( 'firstSeen' ), dateTime( c.first_seen ) ],
						[ t( 'lastSeen' ), dateTime( c.last_seen ) ],
						[ t( 'wpAccount' ), c.wp_user ? ( c.wp_user.edit_url ? h( 'a', { href: c.wp_user.edit_url, text: c.wp_user.login } ) : c.wp_user.login ) : '' ]
					] ) ] ),
					section( t( 'secChats' ), [ c.chats.length ? chats : h( 'p', { class: 'ws-muted', text: t( 'noneYet' ) } ) ] ),
					section( t( 'secTickets' ), [ c.tickets.length ? tickets : h( 'p', { class: 'ws-muted', text: t( 'noneYet' ) } ) ] )
				] ) );
			} ).catch( function ( res ) {
				clear( detail );
				detail.appendChild( h( 'p', { class: 'ws-placeholder', text: errorText( res ) } ) );
			} );
		}

		detail.appendChild( h( 'p', { class: 'ws-placeholder', text: t( 'cPick' ) } ) );
		load();
		var m = /(?:^|#)contact=(\d+)/.exec( location.hash );
		if ( m ) {
			show( Number( m[ 1 ] ) );
		}
	}

	/* Team -------------------------------------------------------------- */

	function teamScreen() {
		var body = page( t( 'navTeam' ) );
		var agentsBox = h( 'section', { class: 'ws-block' } );
		var teamsBox = h( 'section', { class: 'ws-block' } );
		if ( C.caps.agents_manage ) {
			body.appendChild( agentsBox );
		}
		body.appendChild( teamsBox );

		// Quick successive changes each trigger a refresh; only the latest may paint,
		// so an older response arriving late cannot show stale data.
		var refreshSeq = 0;
		function refresh() {
			var mine = ++refreshSeq;
			return Promise.all( [ request( 'GET', 'agents' ), request( 'GET', 'teams' ) ] ).then( function ( r ) {
				if ( mine !== refreshSeq ) {
					return;
				}
				S.agents = r[ 0 ].data.items || [];
				S.teams = r[ 1 ].data.items || [];
				if ( C.caps.agents_manage ) {
					paintAgents();
				}
				paintTeams();
			} ).catch( failAlert );
		}

		function patchAgent( id, data ) {
			return request( 'PATCH', 'agents/' + id, { json: data } ).then( refresh ).catch( function ( res ) {
				failAlert( res );
				refresh();
			} );
		}

		function paintAgents() {
			clear( agentsBox );
			agentsBox.appendChild( h( 'h3', { text: t( 'agents' ) } ) );
			var table = h( 'table', { class: 'ws-table' } );
			table.appendChild( h( 'thead', {}, [ h( 'tr', {}, [ t( 'title' ), t( 'role' ), t( 'active' ), t( 'maxChats' ), t( 'maxTickets' ), t( 'teams' ), '' ].map( function ( th ) { return h( 'th', { scope: 'col', text: th } ); } ) ) ] ) );
			var tbody = h( 'tbody' );
			S.agents.forEach( function ( a ) {
				var presets = Object.keys( C.presets ).map( function ( k ) { return [ k, C.presets[ k ] ]; } );
				var active = h( 'input', { type: 'checkbox', checked: a.is_active, 'aria-label': t( 'active' ) + ': ' + a.name, on: { change: function () { patchAgent( a.user_id, { is_active: active.checked } ); } } } );
				var num = function ( key, label ) {
					var el = h( 'input', { type: 'number', min: '0', max: '500', class: 'ws-num', value: String( a[ key ] ), 'aria-label': label + ': ' + a.name, title: t( 'zeroNoLimit' ), on: { change: function () {
						var data = {};
						data[ key ] = Number( el.value );
						patchAgent( a.user_id, data );
					} } } );
					return el;
				};
				var teams = S.teams.filter( function ( tm ) { return a.team_ids.indexOf( tm.id ) !== -1; } ).map( function ( tm ) { return tm.name; } ).join( ', ' );
				tbody.appendChild( h( 'tr', {}, [
					h( 'td', {}, [ h( 'strong', { text: a.name } ), h( 'br' ), h( 'span', { class: 'ws-muted', text: a.email || '' } ), ' ', h( 'span', { class: 'dot' + ( a.presence === 'online' ? '' : ' ' + a.presence ), title: t( 'presence' + a.presence.charAt( 0 ).toUpperCase() + a.presence.slice( 1 ) ) } ) ] ),
					h( 'td', {}, [ dropdown( 'ws-role-' + a.user_id, presets, a.role_preset, function ( v ) { patchAgent( a.user_id, { role_preset: v } ); }, t( 'role' ) + ': ' + a.name ) ] ),
					h( 'td', {}, [ active, ' ', a.is_active ? t( 'active' ) : t( 'inactive' ) ] ),
					h( 'td', {}, [ num( 'max_chats', t( 'maxChats' ) ) ] ),
					h( 'td', {}, [ num( 'max_tickets', t( 'maxTickets' ) ) ] ),
					h( 'td', { text: teams } ),
					h( 'td', { class: 'ws-row-actions' }, [
						h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'editAgent' ), on: { click: function () { agentDialog( a ); } } } ),
						a.user_id === C.me.id ? null : h( 'button', { type: 'button', class: 'ws-btn danger', text: t( 'removeAgent' ), on: { click: function () {
							if ( window.confirm( t( 'removeAgentQ', a.name ) ) ) { // eslint-disable-line no-alert
								request( 'DELETE', 'agents/' + a.user_id ).then( refresh ).catch( failAlert );
							}
						} } } )
					] )
				] ) );
			} );
			table.appendChild( tbody );
			agentsBox.appendChild( h( 'div', { class: 'ws-scroll' }, [ table ] ) );
			agentsBox.appendChild( h( 'p', { class: 'ws-help', text: t( 'zeroNoLimit' ) } ) );

			// Add an agent from existing WordPress users.
			var results = h( 'ul', { class: 'ws-links' } );
			var find = h( 'input', { type: 'search', id: 'ws-find-user', placeholder: t( 'findUser' ), on: { input: debounce( function () {
				clear( results );
				if ( find.value.trim().length < 2 ) {
					return;
				}
				request( 'GET', 'users/search', { query: { q: find.value.trim() } } ).then( function ( r ) {
					r.data.items.forEach( function ( u ) {
						results.appendChild( h( 'li', {}, [
							h( 'span', {}, [ h( 'strong', { text: u.name } ), ' ', h( 'span', { class: 'ws-muted', text: u.email } ) ] ),
							u.is_agent ? h( 'span', { class: 'ws-muted', text: t( 'alreadyAgent' ) } ) : h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'add' ), on: { click: function () {
								request( 'POST', 'agents', { json: { user_id: u.user_id, role_preset: 'agent' } } ).then( function () {
									find.value = '';
									clear( results );
									refresh();
								} ).catch( failAlert );
							} } } )
						] ) );
					} );
				} ).catch( failAlert );
			}, 300 ) } } );
			agentsBox.appendChild( h( 'div', { class: 'ws-add' }, [ field( 'ws-find-user', t( 'addAgent' ), find ), results ] ) );
		}

		function agentDialog( a ) {
			var name = h( 'input', { type: 'text', id: 'ws-ag-name', maxlength: '120', value: a.name } );
			var rows = [];
			var overrides = a.cap_overrides || {};
			Object.keys( C.capLabels ).forEach( function ( cap ) {
				var cur = Object.prototype.hasOwnProperty.call( overrides, cap ) ? ( overrides[ cap ] ? 'allow' : 'deny' ) : '';
				var sel = dropdown( 'ws-ov-' + cap, [ [ '', t( 'permDefault' ) ], [ 'allow', t( 'permAllow' ) ], [ 'deny', t( 'permDeny' ) ] ], cur, function () {}, C.capLabels[ cap ] );
				sel.dataset.cap = cap;
				rows.push( h( 'tr', {}, [ h( 'td', { text: C.capLabels[ cap ] } ), h( 'td', {}, [ sel ] ) ] ) );
			} );
			var err = h( 'p', { class: 'ws-error', role: 'alert', hidden: true } );
			var dialog = h( 'dialog', { class: 'ws-dialog wide stlc-ws', 'aria-labelledby': 'ws-ag-title' } );
			var close = function () { dialog.close(); dialog.remove(); };
			dialog.appendChild( h( 'form', { on: { submit: function ( e ) {
				e.preventDefault();
				var ov = {};
				Array.prototype.forEach.call( dialog.querySelectorAll( 'select[data-cap]' ), function ( s ) {
					if ( s.value ) {
						ov[ s.dataset.cap ] = s.value === 'allow';
					}
				} );
				request( 'PATCH', 'agents/' + a.user_id, { json: { display_name: name.value, cap_overrides: ov } } ).then( function () {
					close();
					refresh();
				} ).catch( function ( res ) {
					err.textContent = errorText( res );
					err.hidden = false;
				} );
			} } }, [
				h( 'h2', { id: 'ws-ag-title', text: t( 'editAgentTitle', a.name ) } ),
				field( 'ws-ag-name', t( 'displayName' ), name ),
				h( 'details', {}, [ h( 'summary', { text: t( 'extraPerms' ) } ), h( 'table', { class: 'ws-table compact' }, [ h( 'tbody', {}, rows ) ] ) ] ),
				err,
				h( 'div', { class: 'ws-actions' }, [ h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'saveAgent' ) } ), h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'cancel' ), on: { click: close } } ) ] )
			] ) );
			document.body.appendChild( dialog );
			dialog.showModal();
			name.focus();
		}

		function paintTeams() {
			clear( teamsBox );
			teamsBox.appendChild( h( 'h3', { text: t( 'teams' ) } ) );
			var manage = C.caps.teams_manage;
			if ( ! S.teams.length ) {
				teamsBox.appendChild( h( 'p', { class: 'ws-muted', text: t( 'noTeamsYet' ) } ) );
			}
			var list = h( 'ul', { class: 'ws-teams' } );
			S.teams.forEach( function ( tm ) {
				var members = h( 'ul', { class: 'ws-tags' } );
				tm.member_ids.forEach( function ( id ) {
					var ag = S.agents.find( function ( a ) { return a.user_id === id; } );
					var nm = ag ? ag.name : '#' + id;
					members.appendChild( h( 'li', {}, [ nm, manage ? h( 'button', { type: 'button', 'aria-label': t( 'removeMember', nm ), text: '×', on: { click: function () {
						request( 'DELETE', 'teams/' + tm.id + '/members/' + id ).then( refresh ).catch( failAlert );
					} } } ) : null ] ) );
				} );
				var candidates = S.agents.filter( function ( a ) { return tm.member_ids.indexOf( a.user_id ) === -1; } );
				var addSel = manage && candidates.length ? dropdown( 'ws-add-m-' + tm.id, [ [ '', t( 'addMember' ) ] ].concat( candidates.map( function ( a ) { return [ a.user_id, a.name ]; } ) ), '', function ( v ) {
					if ( v ) {
						request( 'PUT', 'teams/' + tm.id + '/members/' + v ).then( refresh ).catch( failAlert );
					}
				}, t( 'addMember' ) ) : null;
				var routes = Object.keys( C.i18n.routes ).map( function ( k ) { return [ k, C.i18n.routes[ k ] ]; } );
				list.appendChild( h( 'li', { class: tm.status === 'archived' ? 'archived' : null }, [
					h( 'div', { class: 'ws-team-head' }, [
						h( 'strong', { text: tm.name } ),
						tm.status === 'archived' ? h( 'span', { class: 'ws-pill', text: t( 'archived' ) } ) : null,
						h( 'span', { class: 'ws-spacer' } ),
						manage ? h( 'button', { type: 'button', class: 'ws-btn quiet', text: tm.status === 'archived' ? t( 'unarchive' ) : t( 'archive' ), on: { click: function () {
							request( 'PATCH', 'teams/' + tm.id, { json: { status: tm.status === 'archived' ? 'active' : 'archived' } } ).then( refresh ).catch( failAlert );
						} } } ) : null,
						manage ? h( 'button', { type: 'button', class: 'ws-btn danger', text: t( 'deleteTeam' ), on: { click: function () {
							if ( window.confirm( t( 'deleteTeamQ', tm.name ) ) ) { // eslint-disable-line no-alert
								request( 'DELETE', 'teams/' + tm.id, { query: { confirm: 'true' } } ).then( refresh ).catch( failAlert );
							}
						} } } ) : null
					] ),
					manage ? field( 'ws-route-' + tm.id, t( 'routing' ), dropdown( 'ws-route-' + tm.id, routes, tm.routing_mode, function ( v ) {
						request( 'PATCH', 'teams/' + tm.id, { json: { routing_mode: v } } ).then( refresh ).catch( failAlert );
					} ) ) : h( 'p', { class: 'ws-muted', text: C.i18n.routes[ tm.routing_mode ] } ),
					h( 'p', { class: 'ws-label', text: t( 'members' ) } ),
					tm.member_ids.length ? members : h( 'p', { class: 'ws-muted', text: t( 'noMembers' ) } ),
					addSel
				] ) );
			} );
			teamsBox.appendChild( list );
			if ( manage ) {
				var tname = h( 'input', { type: 'text', id: 'ws-new-team', maxlength: '120' } );
				teamsBox.appendChild( h( 'form', { class: 'ws-inline ws-add', on: { submit: function ( e ) {
					e.preventDefault();
					if ( ! tname.value.trim() ) {
						tname.focus();
						return;
					}
					request( 'POST', 'teams', { json: { name: tname.value.trim() } } ).then( function () {
						tname.value = '';
						refresh();
					} ).catch( failAlert );
				} } }, [ h( 'label', { for: 'ws-new-team', class: 'sr', text: t( 'teamName' ) } ), tname, h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'createTeam' ) } ) ] ) );
			}
		}

		refresh();
	}

	/* Your settings ----------------------------------------------------- */

	function meScreen() {
		var body = page( t( 'meTitle' ) );
		request( 'GET', 'agent/me' ).then( function ( r ) {
			var me = r.data;
			if ( ! me.is_agent ) {
				body.appendChild( h( 'p', { class: 'ws-muted', text: t( 'meNotAgent' ) } ) );
				return;
			}
			var name = h( 'input', { type: 'text', id: 'ws-me-name', maxlength: '120', value: me.display_name } );
			var boxes = Object.keys( C.i18n.prefs ).map( function ( key ) {
				var box = h( 'input', { type: 'checkbox', id: 'ws-pref-' + key, checked: !! me.notification_prefs[ key ] } );
				box.dataset.key = key;
				return h( 'p', { class: 'ws-check' }, [ box, ' ', h( 'label', { for: 'ws-pref-' + key, text: C.i18n.prefs[ key ] } ) ] );
			} );
			var status = h( 'p', { class: 'ws-help', role: 'status' } );
			var limit = function ( n ) { return n ? String( n ) : t( 'noLimit' ); };
			body.appendChild( h( 'form', { class: 'ws-form ws-me', on: { submit: function ( e ) {
				e.preventDefault();
				var prefs = {};
				Array.prototype.forEach.call( body.querySelectorAll( 'input[data-key]' ), function ( b ) { prefs[ b.dataset.key ] = b.checked; } );
				request( 'PATCH', 'agent/me', { json: { display_name: name.value, notification_prefs: prefs } } ).then( function () {
					status.textContent = t( 'saved' );
				} ).catch( function ( res ) { status.textContent = errorText( res ); } );
			} } }, [
				field( 'ws-me-name', t( 'displayName' ), name ),
				h( 'fieldset', { class: 'ws-fieldset' }, [ h( 'legend', { text: t( 'meEmails' ) } ) ].concat( boxes ) ),
				h( 'p', { class: 'ws-help', text: t( 'meLimits', limit( me.max_chats ), limit( me.max_tickets ) ) } ),
				h( 'div', { class: 'ws-actions' }, [ h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'saveSettings' ) } ) ] ),
				status
			] ) );
		} ).catch( failAlert );
	}


	/* Settings ---------------------------------------------------------- */

	function settingsScreen() {
		var body = page( t( 'navSettings' ) );
		var tabs = Object.keys( C.i18n.setTabs );
		var m = /(?:^|#)tab=([a-z]+)/.exec( location.hash );
		var ST = { tab: m && tabs.indexOf( m[ 1 ] ) !== -1 ? m[ 1 ] : 'widget', data: null, work: {}, dirty: false };
		var nav = h( 'div', { class: 'ws-tabs', role: 'tablist', 'aria-label': t( 'navSettings' ) } );
		var panel = h( 'div', { class: 'ws-tabpanel', role: 'tabpanel', id: 'ws-tabpanel', tabindex: '0' } );
		body.appendChild( nav );
		body.appendChild( panel );

		window.addEventListener( 'beforeunload', function ( e ) {
			if ( ST.dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		} );

		// A tab link opened in a page that already shows Settings changes only the hash.
		window.addEventListener( 'hashchange', function () {
			var hm = /(?:^|#)tab=([a-z]+)/.exec( location.hash );
			if ( hm && tabs.indexOf( hm[ 1 ] ) !== -1 && hm[ 1 ] !== ST.tab ) {
				if ( ST.dirty && ! window.confirm( t( 'unsaved' ) ) ) { // eslint-disable-line no-alert
					return;
				}
				discard();
				ST.tab = hm[ 1 ];
				paintNav();
				paintTab();
			}
		} );

		function selectTab( key, focus ) {
			if ( key === ST.tab ) {
				return;
			}
			if ( ST.dirty && ! window.confirm( t( 'unsaved' ) ) ) { // eslint-disable-line no-alert
				return;
			}
			discard();
			ST.tab = key;
			history.replaceState( null, '', location.pathname + location.search + '#tab=' + key );
			paintNav();
			paintTab();
			if ( focus ) {
				document.getElementById( 'ws-tab-' + key ).focus();
			}
		}

		/** ARIA tabs: only the active tab is in the Tab order; arrows, Home and End move between tabs. */
		function paintNav() {
			clear( nav );
			tabs.forEach( function ( key, i ) {
				nav.appendChild( h( 'button', {
					type: 'button',
					role: 'tab',
					id: 'ws-tab-' + key,
					'aria-selected': ST.tab === key ? 'true' : 'false',
					'aria-controls': 'ws-tabpanel',
					tabindex: ST.tab === key ? '0' : '-1',
					text: C.i18n.setTabs[ key ],
					on: {
						click: function () { selectTab( key, false ); },
						keydown: function ( e ) {
							var next = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[ e.key ];
							if ( next !== undefined ) {
								e.preventDefault();
								selectTab( tabs[ ( next + tabs.length ) % tabs.length ], true );
							}
						}
					}
				} ) );
			} );
			panel.setAttribute( 'aria-labelledby', 'ws-tab-' + ST.tab );
		}

		function load() {
			return request( 'GET', 'settings' ).then( function ( r ) {
				ST.data = r.data;
				ST.work = JSON.parse( JSON.stringify( r.data.values ) );
			} );
		}

		function markDirty() {
			ST.dirty = true;
			// The save bar only sticks to the bottom once something has changed,
			// so at rest it never sits over a field.
			var f = panel.querySelector( '.ws-settings' );
			if ( f ) {
				f.classList.add( 'is-dirty' );
			}
		}

		/** Leaving a tab drops its unsaved edits, so they cannot reappear or be saved later by accident. */
		function discard() {
			ST.dirty = false;
			if ( ST.data ) {
				ST.work = JSON.parse( JSON.stringify( ST.data.values ) );
			}
		}

		function paintTab() {
			clear( panel );
			if ( ST.tab === 'emails' ) {
				emailsTab( panel );
				return;
			}
			if ( ST.tab === 'form' ) {
				formTab( panel );
				return;
			}
			var keys = C.i18n.setGroups[ ST.tab ] || [];
			var form = h( 'form', { class: 'ws-settings', novalidate: true } );
			var preview = null;
			if ( ST.tab === 'widget' ) {
				preview = widgetPreview();
				form.appendChild( preview.el );
			}
			keys.forEach( function ( key ) {
				form.appendChild( renderSetting( key, function () {
					markDirty();
					if ( preview ) {
						preview.paint();
					}
				} ) );
			} );
			if ( ST.tab === 'privacy' ) {
				form.appendChild( h( 'div', { class: 'ws-note' }, [
					h( 'p', { text: t( 'retentionWarn' ) } ),
					h( 'p', { text: t( 'privacyTools' ) } ),
					C.urls.privacyTools ? h( 'p', {}, [ h( 'a', { href: C.urls.privacyTools, text: t( 'openTools' ) } ) ] ) : null,
					h( 'p', {}, [ t( 'uninstallNote' ) + ' ', C.urls.status ? h( 'a', { href: C.urls.status, text: t( 'status' ) } ) : null ] )
				] ) );
			}
			var status = h( 'p', { class: 'ws-help', role: 'status' } );
			form.appendChild( h( 'div', { class: 'ws-actions ws-save-row' }, [ h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'saveTab' ) } ), status ] ) );
			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				var values = {};
				keys.forEach( function ( k ) { values[ k ] = ST.work[ k ]; } );
				request( 'PATCH', 'settings', { json: { values: values } } ).then( function ( r ) {
					ST.data.values = r.data.values;
					ST.work = JSON.parse( JSON.stringify( r.data.values ) );
					ST.dirty = false;
					paintTab();
					var msg = r.data.adjusted.length ? t( 'adjustedTab', r.data.adjusted.map( function ( k ) { return C.i18n.setFields[ k ] ? C.i18n.setFields[ k ].label : k; } ).join( ', ' ) ) : t( 'savedTab' );
					var st = panel.querySelector( '.ws-save-row [role=status]' );
					st.textContent = msg;
				} ).catch( function ( res ) { status.textContent = errorText( res ); } );
			} );
			panel.appendChild( form );
		}

		/** One setting, rendered by its type. onChange marks the tab dirty. */
		function renderSetting( key, onChange ) {
			var def = ST.data.schema[ key ] || {};
			var meta = C.i18n.setFields[ key ] || { label: key, help: '', unit: '' };
			var id = 'ws-set-' + key;
			var val = ST.work[ key ];
			var set = function ( v ) {
				ST.work[ key ] = v;
				onChange();
			};
			var help = meta.help ? h( 'p', { class: 'ws-help', id: id + '-help', text: key === 'business_hours' ? fmt( meta.help, [ ST.data.timezone ] ) : meta.help } ) : null;
			var described = meta.help ? id + '-help' : null;

			if ( def.type === 'bool' ) {
				var box = h( 'input', { type: 'checkbox', id: id, checked: !! val, 'aria-describedby': described, on: { change: function () { set( box.checked ); } } } );
				return h( 'div', { class: 'ws-setting ws-setting-check' }, [ box, h( 'div', {}, [ h( 'label', { for: id, text: meta.label } ), help ] ) ] );
			}
			var control;
			if ( key === 'portal_page_id' || key === 'ticket_form_page_id' ) {
				control = dropdown( id, [ [ 0, t( 'automatic' ) ] ].concat( ST.data.pages.map( function ( p ) { return [ p.id, p.title ]; } ) ), val, function ( v ) { set( Number( v ) ); } );
			} else if ( def.type === 'int' ) {
				control = h( 'span', { class: 'ws-unit' }, [
					h( 'input', { type: 'number', id: id, min: String( def.min ), max: String( def.max ), value: String( val ), 'aria-describedby': described, on: { input: function ( e ) { set( e.target.value === '' ? '' : Number( e.target.value ) ); } } } ),
					meta.unit ? h( 'span', { text: meta.unit } ) : null
				] );
			} else if ( def.type === 'enum' ) {
				var choices = C.i18n.setChoices[ key ] || {};
				control = dropdown( id, def.choices.map( function ( c ) { return [ c, choices[ c ] || c ]; } ), val, set );
			} else if ( def.type === 'color' ) {
				var text = h( 'input', { type: 'text', value: val, maxlength: '7', class: 'ws-color-text', 'aria-label': meta.label } );
				var picker = h( 'input', { type: 'color', id: id, value: val } );
				picker.addEventListener( 'input', function () { text.value = picker.value; set( picker.value ); } );
				text.addEventListener( 'input', function () {
					if ( /^#[0-9a-f]{6}$/i.test( text.value ) ) {
						picker.value = text.value;
						set( text.value.toLowerCase() );
					}
				} );
				control = h( 'span', { class: 'ws-color' }, [ picker, text ] );
			} else if ( def.type === 'text' && def.max > 100 ) {
				control = h( 'textarea', { id: id, rows: '2', maxlength: String( def.max ), 'aria-describedby': described, on: { input: function ( e ) { set( e.target.value ); } } } );
				control.value = val;
			} else if ( def.type === 'post_types' ) {
				control = h( 'div', { class: 'ws-checks', role: 'group', 'aria-labelledby': id + '-label' }, ST.data.post_types.map( function ( pt ) {
					var box = h( 'input', { type: 'checkbox', id: id + '-' + pt.name, checked: ( val || [] ).indexOf( pt.name ) !== -1, on: { change: function () {
						var list = ( ST.work[ key ] || [] ).filter( function ( x ) { return x !== pt.name; } );
						if ( box.checked ) {
							list.push( pt.name );
						}
						set( list );
					} } } );
					return h( 'p', { class: 'ws-check' }, [ box, ' ', h( 'label', { for: id + '-' + pt.name, text: pt.label } ) ] );
				} ) );
			} else if ( def.type === 'id_list' ) {
				control = pagePicker( id, val || [], set );
			} else if ( def.type === 'sla_targets' ) {
				control = slaTable( val, set );
			} else if ( def.type === 'business_hours' ) {
				control = hoursTable( val, set );
			} else if ( def.type === 'dates' ) {
				control = datesEditor( val, set );
			} else {
				control = h( 'input', { type: 'text', id: id, value: val, maxlength: def.max ? String( def.max ) : null, 'aria-describedby': described, on: { input: function ( e ) { set( e.target.value ); } } } );
			}
			var grouped = [ 'sla_targets', 'business_hours', 'dates', 'post_types', 'id_list' ].indexOf( def.type ) !== -1;
			return h( 'div', { class: 'ws-setting' }, [
				grouped ? h( 'p', { class: 'ws-setting-label', id: id + '-label', text: meta.label } ) : h( 'label', { for: id, text: meta.label } ),
				control,
				help
			] );
		}

		/** Checklist of published pages, ticked ones first, with a filter box. */
		function pagePicker( id, val, set ) {
			var chosen = val.slice();
			var filter = h( 'input', { type: 'search', id: id + '-filter', placeholder: t( 'pickPages' ), 'aria-label': t( 'pickPages' ) } );
			var list = h( 'div', { class: 'ws-pagelist', role: 'group', 'aria-labelledby': id + '-label' } );
			function paint() {
				clear( list );
				var q = filter.value.trim().toLowerCase();
				ST.data.pages.slice().sort( function ( a, b ) {
					return ( chosen.indexOf( b.id ) !== -1 ) - ( chosen.indexOf( a.id ) !== -1 );
				} ).forEach( function ( p ) {
					if ( q && p.title.toLowerCase().indexOf( q ) === -1 && chosen.indexOf( p.id ) === -1 ) {
						return;
					}
					var box = h( 'input', { type: 'checkbox', id: id + '-p' + p.id, checked: chosen.indexOf( p.id ) !== -1, on: { change: function () {
						chosen = chosen.filter( function ( x ) { return x !== p.id; } );
						if ( box.checked ) {
							chosen.push( p.id );
						}
						set( chosen.slice() );
					} } } );
					list.appendChild( h( 'p', { class: 'ws-check' }, [ box, ' ', h( 'label', { for: id + '-p' + p.id, text: p.title } ) ] ) );
				} );
			}
			filter.addEventListener( 'input', paint );
			paint();
			return h( 'div', {}, [ filter, list ] );
		}

		function slaTable( val, set ) {
			var copy = JSON.parse( JSON.stringify( val ) );
			var rows = [ 'urgent', 'high', 'normal', 'low' ].map( function ( p ) {
				var cell = function ( kind ) {
					var input = h( 'input', { type: 'number', min: '0.1', step: '0.25', value: String( Math.round( copy[ p ][ kind ] / 60 * 100 ) / 100 ), 'aria-label': t( 'pr.' + p ) + ': ' + ( kind === 'first_response' ? t( 'firstCol' ) : t( 'resolveCol' ) ), on: { input: function ( e ) {
						var hours = parseFloat( e.target.value );
						if ( hours > 0 ) {
							copy[ p ][ kind ] = Math.max( 5, Math.round( hours * 60 ) );
							set( JSON.parse( JSON.stringify( copy ) ) );
						}
					} } } );
					return h( 'td', {}, [ h( 'span', { class: 'ws-unit' }, [ input, h( 'span', { text: t( 'hoursUnit' ) } ) ] ) ] );
				};
				return h( 'tr', {}, [ h( 'th', { scope: 'row', text: t( 'pr.' + p ) } ), cell( 'first_response' ), cell( 'resolution' ) ] );
			} );
			return h( 'div', { class: 'ws-scroll' }, [ h( 'table', { class: 'ws-table' }, [
				h( 'thead', {}, [ h( 'tr', {}, [ h( 'th', { scope: 'col', text: t( 'priorityCol' ) } ), h( 'th', { scope: 'col', text: t( 'firstCol' ) } ), h( 'th', { scope: 'col', text: t( 'resolveCol' ) } ) ] ) ] ),
				h( 'tbody', {}, rows )
			] ) ] );
		}

		function hoursTable( val, set ) {
			var copy = JSON.parse( JSON.stringify( val ) );
			var rows = Object.keys( C.i18n.days ).map( function ( d ) {
				var ranges = copy[ d ] || [];
				var first = ranges[ 0 ] || [ '09:00', '17:00' ];
				var closed = h( 'input', { type: 'checkbox', id: 'ws-closed-' + d, checked: ! ranges.length } );
				var from = h( 'input', { type: 'time', value: first[ 0 ], 'aria-label': C.i18n.days[ d ] + ' ' + t( 'openFrom' ), disabled: ! ranges.length } );
				var until = h( 'input', { type: 'time', value: first[ 1 ] === '24:00' ? '23:59' : first[ 1 ], 'aria-label': C.i18n.days[ d ] + ' ' + t( 'openUntil' ), disabled: ! ranges.length } );
				var update = function () {
					from.disabled = until.disabled = closed.checked;
					if ( closed.checked ) {
						copy[ d ] = [];
					} else {
						var end = until.value === '23:59' ? '24:00' : until.value;
						copy[ d ] = [ [ from.value, end ] ].concat( ( val[ d ] || [] ).slice( 1 ) );
					}
					set( JSON.parse( JSON.stringify( copy ) ) );
				};
				[ closed, from, until ].forEach( function ( el ) { el.addEventListener( 'change', update ); } );
				return h( 'tr', {}, [
					h( 'th', { scope: 'row', text: C.i18n.days[ d ] } ),
					h( 'td', {}, [ closed, ' ', h( 'label', { for: 'ws-closed-' + d, text: t( 'closedDay' ) } ) ] ),
					h( 'td', {}, [ from ] ),
					h( 'td', {}, [ until, ranges.length > 1 ? h( 'span', { class: 'ws-help', text: ' ' + t( 'extraRanges' ) } ) : null ] )
				] );
			} );
			return h( 'div', { class: 'ws-scroll' }, [ h( 'table', { class: 'ws-table' }, [
				h( 'thead', {}, [ h( 'tr', {}, [ h( 'th', {} ), h( 'th', {} ), h( 'th', { scope: 'col', text: t( 'openFrom' ) } ), h( 'th', { scope: 'col', text: t( 'openUntil' ) } ) ] ) ] ),
				h( 'tbody', {}, rows )
			] ) ] );
		}

		function datesEditor( val, set ) {
			var list = h( 'ul', { class: 'ws-tags' } );
			var dates = ( val || [] ).slice();
			var paint = function () {
				clear( list );
				if ( ! dates.length ) {
					list.appendChild( h( 'li', { class: 'ws-empty-tag', text: t( 'noHolidays' ) } ) );
				}
				dates.forEach( function ( d, i ) {
					list.appendChild( h( 'li', {}, [ d, h( 'button', { type: 'button', 'aria-label': t( 'removeDate', d ), text: '×', on: { click: function () {
						dates.splice( i, 1 );
						set( dates.slice() );
						paint();
					} } } ) ] ) );
				} );
			};
			var input = h( 'input', { type: 'date', id: 'ws-holiday', 'aria-label': t( 'addHoliday' ) } );
			paint();
			return h( 'div', {}, [ list, h( 'div', { class: 'ws-inline ws-narrow' }, [ input, h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'addHoliday' ), on: { click: function () {
				if ( input.value && dates.indexOf( input.value ) === -1 ) {
					dates.push( input.value );
					dates.sort();
					set( dates.slice() );
					paint();
				}
				input.value = '';
			} } } ) ] ) ] );
		}

		/**
		 * The real widget on the real site (the brief allows a preview only if it
		 * uses the same components and styles). Unsaved values are passed to the
		 * site, validated there like saved ones, and nothing can be sent from it.
		 */
		function widgetPreview() {
			var keys = [ 'widget_accent', 'widget_title', 'widget_greeting', 'widget_offline_message', 'widget_position', 'widget_offset_x', 'widget_offset_y', 'widget_heading', 'widget_brand' ];
			var frame = h( 'iframe', { class: 'ws-prev-frame', title: t( 'prevFrame' ), loading: 'lazy' } );
			var contrast = h( 'p', { class: 'ws-help', role: 'status' } );
			var el = h( 'figure', { class: 'ws-preview' }, [
				h( 'figcaption', {}, [ t( 'prevNote' ), ' ', h( 'a', { href: C.urls.siteFront, target: '_blank', rel: 'noopener', text: t( 'viewSite' ) } ) ] ),
				frame,
				contrast
			] );
			function lum( hex ) {
				var n = parseInt( String( hex ).slice( 1 ), 16 );
				return [ ( n >> 16 ) & 255, ( n >> 8 ) & 255, n & 255 ].map( function ( c ) {
					c /= 255;
					return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
				} ).reduce( function ( a, c, i ) { return a + c * [ 0.2126, 0.7152, 0.0722 ][ i ]; }, 0 );
			}
			var timer;
			function paint() {
				var accent = /^#[0-9a-f]{6}$/i.test( ST.work.widget_accent ) ? ST.work.widget_accent : '#1e4d3b';
				// Non-text contrast (WCAG 1.4.11): the button against a white page.
				var ratio = Math.round( ( 1.05 / ( lum( accent ) + 0.05 ) ) * 10 ) / 10;
				contrast.textContent = ratio < 3 ? t( 'contrastLow', ratio ) : t( 'contrastOk', ratio );
				contrast.className = ratio < 3 ? 'ws-help ws-warn' : 'ws-help';
				window.clearTimeout( timer );
				timer = window.setTimeout( function () {
					var cfg = {};
					keys.forEach( function ( k ) { cfg[ k ] = ST.work[ k ]; } );
					frame.src = C.previewUrl + '&stlc_cfg=' + encodeURIComponent( JSON.stringify( cfg ) );
				}, 600 );
			}
			paint();
			return { el: el, paint: paint };
		}

		/* Emails ------------------------------------------------------ */
		function emailsTab( holder ) {
			var wrap = h( 'div', { class: 'ws-split' } );
			var list = h( 'ul', { class: 'ws-tpl-list' } );
			var editor = h( 'div', { class: 'ws-form' } );
			wrap.appendChild( list );
			wrap.appendChild( editor );
			holder.appendChild( h( 'p', { class: 'ws-help', text: t( 'tplPlain' ) } ) );
			holder.appendChild( wrap );
			var items = [];
			var current = null;
			function refresh( select ) {
				return request( 'GET', 'email-templates' ).then( function ( r ) {
					items = r.data.items;
					paintList();
					edit( select || ( current ? current.key : items[ 0 ].key ) );
				} ).catch( failAlert );
			}
			function paintList() {
				clear( list );
				items.forEach( function ( it ) {
					list.appendChild( h( 'li', {}, [ h( 'button', { type: 'button', 'aria-current': current && current.key === it.key ? 'true' : null, on: { click: function () { edit( it.key ); } } }, [
						C.i18n.tpl[ it.key ] || it.key,
						it.customized ? h( 'span', { class: 'ws-pill', text: t( 'tplCustom' ) } ) : null
					] ) ] ) );
				} );
			}
			function edit( key ) {
				current = items.filter( function ( i ) { return i.key === key; } )[ 0 ];
				paintList();
				clear( editor );
				var subject = h( 'input', { type: 'text', id: 'ws-tpl-subject', maxlength: '200', value: current.subject } );
				var body2 = h( 'textarea', { id: 'ws-tpl-body', rows: '12' } );
				body2.value = current.body;
				var status = h( 'p', { class: 'ws-help', role: 'status' } );
				var lastFocus = body2;
				subject.addEventListener( 'focus', function () { lastFocus = subject; } );
				body2.addEventListener( 'focus', function () { lastFocus = body2; } );
				var chips = h( 'p', { class: 'ws-placeholders' }, [ t( 'tplInsert' ) + ' ' ].concat( current.placeholders.map( function ( ph ) {
					return h( 'button', { type: 'button', class: 'ws-chip', text: '{' + ph + '}', on: { click: function () {
						var el = lastFocus;
						var pos = el.selectionStart || el.value.length;
						el.value = el.value.slice( 0, pos ) + '{' + ph + '}' + el.value.slice( el.selectionEnd || pos );
						el.focus();
						el.selectionStart = el.selectionEnd = pos + ph.length + 2;
					} } } );
				} ) ) );
				editor.appendChild( h( 'form', { on: { submit: function ( e ) {
					e.preventDefault();
					request( 'PATCH', 'email-templates/' + current.key, { json: { subject: subject.value, body: body2.value } } ).then( function ( r ) {
						return refresh( current.key ).then( function () {
							var st = editor.querySelector( '[role=status]' );
							st.textContent = r.data.unknown_placeholders.length ? t( 'tplUnknown', r.data.unknown_placeholders.map( function ( p ) { return '{' + p + '}'; } ).join( ', ' ) ) : t( 'savedTab' );
						} );
					} ).catch( function ( res ) { status.textContent = errorText( res ); } );
				} } }, [
					h( 'h3', { text: C.i18n.tpl[ current.key ] || current.key } ),
					field( 'ws-tpl-subject', t( 'tplSubject' ), subject ),
					field( 'ws-tpl-body', t( 'tplBody' ), body2 ),
					chips,
					h( 'div', { class: 'ws-actions' }, [
						h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'tplSave' ) } ),
						h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'tplTest' ), on: { click: function () {
							request( 'POST', 'email-templates/' + current.key + '/test' ).then( function ( r ) {
								status.textContent = t( 'tplTestSent', r.data.sent_to );
							} ).catch( function ( res ) { status.textContent = errorText( res ); } );
						} } } ),
						current.customized ? h( 'button', { type: 'button', class: 'ws-btn danger', text: t( 'tplReset' ), on: { click: function () {
							if ( window.confirm( t( 'tplResetQ' ) ) ) { // eslint-disable-line no-alert
								request( 'DELETE', 'email-templates/' + current.key ).then( function () { refresh( current.key ); } ).catch( failAlert );
							}
						} } } ) : null
					] ),
					status
				] ) );
			}
			refresh();
		}

		/* Request form and topics ------------------------------------- */
		function formTab( holder ) {
			var formBox = h( 'section', { class: 'ws-block' } );
			var topicBox = h( 'section', { class: 'ws-block' } );
			holder.appendChild( formBox );
			holder.appendChild( topicBox );
			var formId = null;
			var fields = [];

			request( 'GET', 'ticket-forms' ).then( function ( r ) {
				formId = r.data.items[ 0 ].id; // The default form is listed first.
				return request( 'GET', 'ticket-forms/' + formId );
			} ).then( function ( r ) {
				fields = r.data.fields;
				paintFields();
			} ).catch( failAlert );

			function paintFields() {
				clear( formBox );
				formBox.appendChild( h( 'h3', { text: t( 'formFields' ) } ) );
				formBox.appendChild( h( 'p', { class: 'ws-help', text: t( 'formHelp' ) } ) );
				var list = h( 'ol', { class: 'ws-fields' } );
				fields.forEach( function ( f, i ) {
					var id = 'ws-ff-' + i;
					var custom = ! f.locked;
					var label = h( 'input', { type: 'text', id: id + '-label', value: f.label, maxlength: '120', on: { input: function ( e ) { f.label = e.target.value; } } } );
					var help = h( 'input', { type: 'text', id: id + '-help', value: f.help || '', maxlength: '300', on: { input: function ( e ) { f.help = e.target.value; } } } );
					var always = [ 'name', 'email', 'subject', 'description' ].indexOf( f.key ) !== -1;
					var req = h( 'input', { type: 'checkbox', id: id + '-req', checked: !! f.required, disabled: always, on: { change: function ( e ) { f.required = e.target.checked; } } } );
					var vis = h( 'input', { type: 'checkbox', id: id + '-vis', checked: f.visible !== false, disabled: always, on: { change: function ( e ) { f.visible = e.target.checked; } } } );
					var typeSel = custom ? dropdown( id + '-type', [ 'text', 'email', 'textarea', 'select', 'radio', 'checkbox' ].map( function ( ty ) { return [ ty, C.i18n.types[ ty ] ]; } ), f.type, function ( v ) {
						f.type = v;
						paintFields();
					}, t( 'fieldType' ) + ': ' + ( f.label || f.key ) ) : h( 'span', { class: 'ws-muted', text: C.i18n.types[ f.type ] + ' (' + t( 'fieldBuilt' ) + ')' } );
					var opts = null;
					if ( [ 'select', 'radio', 'checkbox' ].indexOf( f.type ) !== -1 ) {
						opts = h( 'textarea', { id: id + '-opts', rows: '3', on: { input: function ( e ) { f.options = e.target.value.split( '\n' ).map( function ( o ) { return o.trim(); } ).filter( Boolean ); } } } );
						opts.value = ( f.options || [] ).join( '\n' );
					}
					var name = f.label || f.key;
					list.appendChild( h( 'li', { class: 'ws-ffield' }, [
						h( 'div', { class: 'ws-ffield-head' }, [
							h( 'strong', { text: name } ),
							h( 'code', { text: f.key } ),
							h( 'span', { class: 'ws-spacer' } ),
							i > 0 ? h( 'button', { type: 'button', class: 'ws-icon', 'aria-label': t( 'fieldUp', name ), text: '↑', on: { click: function () { move( i, -1 ); } } } ) : null,
							i < fields.length - 1 ? h( 'button', { type: 'button', class: 'ws-icon', 'aria-label': t( 'fieldDown', name ), text: '↓', on: { click: function () { move( i, 1 ); } } } ) : null,
							custom ? h( 'button', { type: 'button', class: 'ws-btn danger', text: t( 'deleteT' ), 'aria-label': t( 'fieldRemove', name ), on: { click: function () {
								fields.splice( i, 1 );
								paintFields();
							} } } ) : null
						] ),
						h( 'div', { class: 'ws-ffield-grid' }, [
							field( id + '-label', t( 'fieldLabel' ), label ),
							h( 'div', { class: 'ws-field' }, [ h( 'span', { class: 'ws-field-label', text: t( 'fieldType' ) } ), typeSel ] ),
							field( id + '-help', t( 'fieldHelp' ), help ),
							opts ? field( id + '-opts', t( 'fieldOpts' ), opts ) : null,
							h( 'p', { class: 'ws-check' }, [ req, ' ', h( 'label', { for: id + '-req', text: t( 'fieldReq' ) } ), '   ', vis, ' ', h( 'label', { for: id + '-vis', text: t( 'fieldShow' ) } ) ] )
						] )
					] ) );
				} );
				formBox.appendChild( list );
				var status = h( 'p', { class: 'ws-help', role: 'status' } );
				formBox.appendChild( h( 'div', { class: 'ws-actions' }, [
					h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'fieldAdd' ), on: { click: function () {
						var n = 1;
						while ( fields.some( function ( f ) { return f.key === 'field_' + n; } ) ) {
							n++;
						}
						fields.push( { key: 'field_' + n, type: 'text', label: t( 'newField' ), help: '', required: false, visible: true, options: [] } );
						paintFields();
						var inputs = formBox.querySelectorAll( '.ws-ffield input[type=text]' );
						if ( inputs.length ) {
							inputs[ inputs.length - 2 ].focus();
						}
					} } } ),
					h( 'button', { type: 'button', class: 'ws-btn', text: t( 'formSave' ), on: { click: function () {
						request( 'PATCH', 'ticket-forms/' + formId, { json: { fields: fields } } ).then( function ( r ) {
							fields = r.data.fields;
							paintFields();
							formBox.querySelector( '[role=status]' ).textContent = t( 'savedTab' );
						} ).catch( function ( res ) { status.textContent = errorText( res ); } );
					} } } ),
					status
				] ) );
			}

			function move( i, by ) {
				var tmp = fields[ i ];
				fields[ i ] = fields[ i + by ];
				fields[ i + by ] = tmp;
				paintFields();
			}

			function paintTopics() {
				Promise.all( [ request( 'GET', 'ticket-categories' ), request( 'GET', 'teams' ) ] ).then( function ( r ) {
					var cats = r[ 0 ].data.items;
					var teams = r[ 1 ].data.items;
					clear( topicBox );
					topicBox.appendChild( h( 'h3', { text: t( 'topics' ) } ) );
					topicBox.appendChild( h( 'p', { class: 'ws-help', text: t( 'topicsHelp' ) } ) );
					var tbody = h( 'tbody' );
					cats.forEach( function ( c ) {
						var patch = function ( data ) {
							request( 'PATCH', 'ticket-categories/' + c.id, { json: data } ).then( paintTopics ).catch( failAlert );
						};
						tbody.appendChild( h( 'tr', { class: c.status === 'archived' ? 'archived' : null }, [
							h( 'td', {}, [ h( 'strong', { text: c.name } ), c.status === 'archived' ? h( 'span', { class: 'ws-pill', text: t( 'archived' ) } ) : null ] ),
							h( 'td', {}, [ dropdown( 'ws-ct-team-' + c.id, [ [ '', t( 'noTeam' ) ] ].concat( teams.map( function ( tm ) { return [ tm.id, tm.name ]; } ) ), c.default_team_id || '', function ( v ) { patch( { default_team_id: v ? Number( v ) : null } ); }, t( 'defTeam' ) + ': ' + c.name ) ] ),
							h( 'td', {}, [ dropdown( 'ws-ct-pri-' + c.id, [ [ '', t( 'siteDefault' ) ] ].concat( [ 'low', 'normal', 'high', 'urgent' ].map( function ( p ) { return [ p, t( 'pr.' + p ) ]; } ) ), c.default_priority || '', function ( v ) { patch( { default_priority: v } ); }, t( 'defPriority' ) + ': ' + c.name ) ] ),
							h( 'td', { class: 'ws-row-actions' }, [
								h( 'button', { type: 'button', class: 'ws-btn quiet', text: c.status === 'archived' ? t( 'restoreT' ) : t( 'archiveT' ), on: { click: function () { patch( { status: c.status === 'archived' ? 'active' : 'archived' } ); } } } ),
								h( 'button', { type: 'button', class: 'ws-btn danger', text: t( 'deleteT' ), on: { click: function () {
									if ( window.confirm( t( 'deleteTopicQ', c.name ) ) ) { // eslint-disable-line no-alert
										request( 'DELETE', 'ticket-categories/' + c.id, { query: { confirm: 'true' } } ).then( paintTopics ).catch( failAlert );
									}
								} } } )
							] )
						] ) );
					} );
					topicBox.appendChild( h( 'div', { class: 'ws-scroll' }, [ h( 'table', { class: 'ws-table' }, [
						h( 'thead', {}, [ h( 'tr', {}, [ t( 'title' ), t( 'defTeam' ), t( 'defPriority' ), '' ].map( function ( x ) { return h( 'th', { scope: 'col', text: x } ); } ) ) ] ),
						tbody
					] ) ] ) );
					var name = h( 'input', { type: 'text', id: 'ws-new-topic', maxlength: '120' } );
					topicBox.appendChild( h( 'form', { class: 'ws-inline ws-add', on: { submit: function ( e ) {
						e.preventDefault();
						if ( ! name.value.trim() ) {
							name.focus();
							return;
						}
						request( 'POST', 'ticket-categories', { json: { name: name.value.trim() } } ).then( paintTopics ).catch( failAlert );
					} } }, [ h( 'label', { for: 'ws-new-topic', class: 'sr', text: t( 'topicName' ) } ), name, h( 'button', { type: 'submit', class: 'ws-btn', text: t( 'addTopic' ) } ) ] ) );
				} ).catch( failAlert );
			}
			paintTopics();
		}

		paintNav();
		load().then( paintTab ).catch( failAlert );
	}


	/* Reports ----------------------------------------------------------- */

	function duration( secs ) {
		if ( secs === null || secs === undefined ) {
			return t( 'dash' );
		}
		var u = C.i18n.units;
		if ( secs < 60 ) {
			return fmt( u.s, [ secs ] );
		}
		if ( secs < 3600 ) {
			return fmt( u.m, [ Math.round( secs / 60 ) ] );
		}
		if ( secs < 86400 ) {
			return fmt( u.h, [ Math.floor( secs / 3600 ), Math.round( ( secs % 3600 ) / 60 ) ] );
		}
		return fmt( u.d, [ Math.floor( secs / 86400 ), Math.round( ( secs % 86400 ) / 3600 ) ] );
	}

	function num( n ) {
		try {
			return new Intl.NumberFormat( C.lang || undefined ).format( n );
		} catch ( e ) {
			return String( n );
		}
	}

	/**
	 * Comparison with the previous period, in words, judged by what the
	 * measure means: kind "count" is neutral, "rate" is better when higher,
	 * "time" is better when lower.
	 */
	function delta( cur, prev, kind, earlier ) {
		var text;
		var tone = 'neutral';
		if ( cur === null || cur === undefined || prev === null || prev === undefined || ( kind === 'count' && ! prev && cur ) ) {
			return h( 'p', { class: 'ws-delta neutral', text: t( 'noPrevDays', earlier ) } );
		} else if ( cur === prev ) {
			text = t( 'noChange' );
		} else if ( kind === 'time' ) {
			text = cur < prev ? t( 'faster', duration( prev - cur ) ) : t( 'slower', duration( cur - prev ) );
			tone = cur < prev ? 'good' : 'bad';
		} else if ( kind === 'rate' ) {
			var pts = Math.round( Math.abs( cur - prev ) * 10 ) / 10;
			text = ( cur > prev ? t( 'up', t( 'points', pts ) ) : t( 'down', t( 'points', pts ) ) );
			tone = cur > prev ? 'good' : 'bad';
		} else {
			var pct = Math.round( Math.abs( cur - prev ) / prev * 100 );
			text = cur > prev ? t( 'up', pct + '%' ) : t( 'down', pct + '%' );
		}
		return h( 'p', { class: 'ws-delta ' + tone }, [ t( 'vsPrev', text, earlier ) ] );
	}

	function card( label, value, sub, deltaEl, sub2 ) {
		return h( 'div', { class: 'ws-card' }, [ h( 'p', { class: 'ws-card-label', text: label } ), h( 'p', { class: 'ws-card-value', text: value } ), sub ? h( 'p', { class: 'ws-card-sub', text: sub } ) : null, sub2 ? h( 'p', { class: 'ws-card-sub', text: sub2 } ) : null, deltaEl ] );
	}

	function svgEl( tag, attrs ) {
		var el = document.createElementNS( 'http://www.w3.org/2000/svg', tag );
		Object.keys( attrs ).forEach( function ( k ) { el.setAttribute( k, attrs[ k ] ); } );
		return el;
	}

	/**
	 * Daily bars with a table alternative. series: [{key,label,cls}];
	 * mode "overlay" draws the second series inside the first (e.g. answered
	 * within started); "pair" draws them side by side.
	 */
	function dayChart( title, rows, series, mode ) {
		var max = 1;
		rows.forEach( function ( r ) { series.forEach( function ( s ) { max = Math.max( max, r[ s.key ] ); } ); } );
		var n = rows.length;
		var slot = 10;
		var w = n * slot;
		var hgt = 120;
		var svg = svgEl( 'svg', { viewBox: '0 0 ' + w + ' ' + hgt, preserveAspectRatio: 'none', class: 'ws-chart-svg', role: 'img', 'aria-label': title } );
		rows.forEach( function ( r, i ) {
			if ( mode === 'pair' ) {
				series.forEach( function ( s, j ) {
					var bh = r[ s.key ] / max * ( hgt - 4 );
					svg.appendChild( svgEl( 'rect', { x: i * slot + 1 + j * 4, y: hgt - bh, width: 3.6, height: bh, class: s.cls } ) );
				} );
			} else {
				series.forEach( function ( s ) {
					var bh = r[ s.key ] / max * ( hgt - 4 );
					svg.appendChild( svgEl( 'rect', { x: i * slot + 1.5, y: hgt - bh, width: slot - 3, height: bh, class: s.cls } ) );
				} );
			}
		} );
		var axis = h( 'div', { class: 'ws-chart-axis' }, [ h( 'span', { text: shortDay( rows[ 0 ].day ) } ), n > 2 ? h( 'span', { text: shortDay( rows[ Math.floor( n / 2 ) ].day ) } ) : null, h( 'span', { text: shortDay( rows[ n - 1 ].day ) } ) ] );
		var legend = h( 'p', { class: 'ws-legend' }, series.map( function ( s ) { return h( 'span', {}, [ h( 'i', { class: 'sw ' + s.cls, 'aria-hidden': 'true' } ), s.label ] ); } ).concat( [ h( 'span', { class: 'ws-muted', text: t( 'peak', num( max ) ) } ) ] ) );
		var table = h( 'table', { class: 'ws-table compact', hidden: true }, [
			h( 'thead', {}, [ h( 'tr', {}, [ h( 'th', { scope: 'col', text: t( 'day' ) } ) ].concat( series.map( function ( s ) { return h( 'th', { scope: 'col', text: s.label } ); } ) ) ) ] ),
			h( 'tbody', {}, rows.map( function ( r ) { return h( 'tr', {}, [ h( 'th', { scope: 'row', text: shortDay( r.day ) } ) ].concat( series.map( function ( s ) { return h( 'td', { text: num( r[ s.key ] ) } ); } ) ) ); } ) )
		] );
		var chart = h( 'div', { class: 'ws-chart-box' }, [ svg, axis ] );
		var toggle = h( 'button', { type: 'button', class: 'ws-link', text: t( 'asTable' ), 'aria-expanded': 'false', on: { click: function () {
			var showTable = table.hidden;
			table.hidden = ! showTable;
			chart.hidden = showTable;
			toggle.textContent = showTable ? t( 'asChart' ) : t( 'asTable' );
			toggle.setAttribute( 'aria-expanded', showTable ? 'true' : 'false' );
		} } } );
		return h( 'figure', { class: 'ws-chart' }, [ h( 'figcaption', {}, [ h( 'strong', { text: title } ), toggle ] ), legend, chart, h( 'div', { class: 'ws-scroll' }, [ table ] ) ] );
	}

	function shortDay( ymd ) {
		try {
			return new Intl.DateTimeFormat( C.lang || undefined, { day: 'numeric', month: 'short', timeZone: 'UTC' } ).format( new Date( ymd + 'T00:00:00Z' ) );
		} catch ( e ) {
			return ymd;
		}
	}

	/** Horizontal bars for a few categories. */
	function barList( title, items ) {
		var max = Math.max.apply( null, [ 1 ].concat( items.map( function ( i ) { return i.count; } ) ) );
		return h( 'div', { class: 'ws-barlist' }, [ h( 'h4', { text: title } ), items.length ? h( 'ul', {}, items.map( function ( i ) {
			return h( 'li', {}, [
				h( 'span', { class: 'name', text: i.label } ),
				h( 'span', { class: 'track', 'aria-hidden': 'true' }, [ h( 'span', { class: 'fill', style: 'width:' + Math.round( i.count / max * 100 ) + '%' } ) ] ),
				h( 'span', { class: 'n', text: num( i.count ) } )
			] );
		} ) ) : h( 'p', { class: 'ws-muted', text: t( 'none' ) } ) ] );
	}

	function heatmap( grid ) {
		var max = 1;
		grid.forEach( function ( row ) { row.forEach( function ( v ) { max = Math.max( max, v ); } ); } );
		var head = [ h( 'th', {} ) ];
		for ( var hr = 0; hr < 24; hr++ ) {
			head.push( h( 'th', { scope: 'col', text: hr % 3 === 0 ? String( hr ) : '' } ) );
		}
		var rows = grid.map( function ( row, d ) {
			return h( 'tr', {}, [ h( 'th', { scope: 'row', text: C.i18n.weekdays[ d ] } ) ].concat( row.map( function ( v, hr2 ) {
				var level = v ? Math.ceil( v / max * 4 ) : 0;
				return h( 'td', { class: 'l' + level, title: t( 'hourCell', C.i18n.weekdays[ d ], ( hr2 < 10 ? '0' : '' ) + hr2, v ) }, [ h( 'span', { class: 'sr', text: t( 'hourCell', C.i18n.weekdays[ d ], ( hr2 < 10 ? '0' : '' ) + hr2, v ) } ) ] );
			} ) ) );
		} );
		return h( 'div', { class: 'ws-heat-wrap' }, [ h( 'h4', { text: t( 'cBusiest' ) } ), h( 'p', { class: 'ws-help', text: t( 'cBusiestHelp' ) } ), h( 'div', { class: 'ws-scroll' }, [ h( 'table', { class: 'ws-heat' }, [ h( 'thead', {}, [ h( 'tr', {}, head ) ] ), h( 'tbody', {}, rows ) ] ) ] ) ] );
	}

	function reportsScreen() {
		var tools = [];
		var body = page( t( 'navReports' ), tools );
		var R = { preset: '30', from: '', to: '', team: '' };
		try {
			var saved = JSON.parse( window.localStorage.getItem( 'stlc-desk-report' ) || 'null' );
			if ( saved && C.i18n.rpPresets[ saved.preset ] ) {
				R = saved;
			}
		} catch ( e ) {}

		function range( preset ) {
			var today = new Date( C.today + 'T00:00:00Z' );
			var iso = function ( d ) { return d.toISOString().slice( 0, 10 ); };
			var back = function ( n ) { var d = new Date( today ); d.setUTCDate( d.getUTCDate() - n ); return d; };
			if ( preset === 'month' ) {
				return [ C.today.slice( 0, 8 ) + '01', C.today ];
			}
			if ( preset === 'last' ) {
				var first = new Date( Date.UTC( today.getUTCFullYear(), today.getUTCMonth() - 1, 1 ) );
				var last = new Date( Date.UTC( today.getUTCFullYear(), today.getUTCMonth(), 0 ) );
				return [ iso( first ), iso( last ) ];
			}
			return [ iso( back( Number( preset ) - 1 ) ), C.today ];
		}
		if ( R.preset !== 'custom' ) {
			var r0 = range( R.preset );
			R.from = r0[ 0 ];
			R.to = r0[ 1 ];
		}

		var from = h( 'input', { type: 'date', id: 'ws-rp-from', value: R.from, max: C.today } );
		var to = h( 'input', { type: 'date', id: 'ws-rp-to', value: R.to, max: C.today } );
		var preset = dropdown( 'ws-rp-preset', Object.keys( C.i18n.rpPresets ).map( function ( k ) { return [ k, C.i18n.rpPresets[ k ] ]; } ), R.preset, function ( v ) {
			R.preset = v;
			if ( v !== 'custom' ) {
				var r = range( v );
				from.value = r[ 0 ];
				to.value = r[ 1 ];
				load();
			}
			paintDates();
		} );
		var team = dropdown( 'ws-rp-team', [ [ '', t( 'rpAllTeams' ) ] ], R.team, function ( v ) { R.team = v; load(); }, t( 'team' ) );
		var dates = h( 'span', { class: 'ws-rp-dates' }, [ h( 'label', { for: 'ws-rp-from', text: t( 'rpFrom' ) } ), from, h( 'label', { for: 'ws-rp-to', text: t( 'rpTo' ) } ), to, h( 'button', { type: 'button', class: 'ws-btn quiet', text: t( 'rpApply' ), on: { click: function () { load(); } } } ) ] );
		function paintDates() {
			dates.hidden = R.preset !== 'custom';
		}
		paintDates();
		var exportBox = null;
		if ( C.caps.reports_export ) {
			exportBox = h( 'details', { class: 'ws-export' }, [ h( 'summary', { class: 'ws-btn quiet', text: t( 'export' ) } ), h( 'div', { class: 'ws-export-menu' }, Object.keys( C.i18n.exports ).map( function ( k ) {
				var a = h( 'a', { text: C.i18n.exports[ k ], 'data-type': k } );
				return a;
			} ).concat( [ h( 'p', { class: 'ws-help', text: t( 'exportNote' ) } ) ] ) ) ] );
		}
		body.appendChild( h( 'div', { class: 'ws-rp-bar' }, [ h( 'label', { for: 'ws-rp-preset', class: 'sr', text: t( 'rpPeriod' ) } ), preset, dates, team, h( 'span', { class: 'ws-spacer' } ), exportBox ] ) );
		body.appendChild( h( 'p', { class: 'ws-help', text: t( 'rpTz', C.timezone ) } ) );
		var out = h( 'div', { class: 'ws-report', 'aria-live': 'polite', 'aria-busy': 'false' } );
		body.appendChild( out );

		request( 'GET', 'teams' ).then( function ( res ) {
			( res.data.items || [] ).forEach( function ( tm ) { team.appendChild( h( 'option', { value: String( tm.id ), text: tm.name } ) ); } );
			team.value = R.team || '';
			team.hidden = ! ( res.data.items || [] ).length;
		} ).catch( function () { team.hidden = true; } );

		var seq = 0;
		function load() {
			R.from = from.value;
			R.to = to.value;
			store( 'stlc-desk-report', JSON.stringify( R ) );
			var q = { from: R.from, to: R.to, team_id: R.team || null };
			if ( exportBox ) {
				Array.prototype.forEach.call( exportBox.querySelectorAll( 'a[data-type]' ), function ( a ) {
					a.href = api( 'reports/export', { type: a.dataset.type, from: R.from, to: R.to, team_id: R.team || null, _wpnonce: C.nonce } );
				} );
			}
			var mine = ++seq;
			out.setAttribute( 'aria-busy', 'true' );
			clear( out );
			out.appendChild( h( 'p', { class: 'ws-muted', text: t( 'rpLoading' ) } ) );
			request( 'GET', 'reports', { query: q } ).then( function ( res ) {
				if ( mine === seq ) {
					paint( res.data );
				}
			} ).catch( function ( res ) {
				if ( mine === seq ) {
					clear( out );
					out.appendChild( h( 'p', { class: 'ws-error', role: 'alert', text: errorText( res ) } ) );
				}
			} ).then( function () { out.setAttribute( 'aria-busy', 'false' ); } );
		}

		function paint( d ) {
			clear( out );
			// Comparisons name the earlier dates (plural-safe in every language).
			var days = shortDay( d.previous.from ) + ' – ' + shortDay( d.previous.to );
			var c = d.chats;
			var tk = d.tickets;
			var pc = c.previous;
			var pt = tk.previous;
			if ( d.capped ) {
				out.appendChild( h( 'p', { class: 'ws-note', text: t( 'rpCapped' ) } ) );
			}

			if ( C.caps.chat_view ) {
				out.appendChild( h( 'section', { class: 'ws-rp-section' }, [
					h( 'h3', { text: t( 'rpChats' ) } ),
					h( 'div', { class: 'ws-cards' }, [
						card( t( 'mChats' ), num( c.total ), c.offline ? t( 'mOffline', c.offline ) : null, delta( c.total, pc.total, 'count', days ) ),
						card( t( 'mAnswered' ), c.answered_rate === null ? t( 'dash' ) : c.answered_rate + '%', null, delta( c.answered_rate, pc.answered_rate, 'rate', days ) ),
						card( t( 'mFirst' ), duration( c.first_response_median ), c.first_response_p90 !== null ? t( 'mFirstP90', duration( c.first_response_p90 ) ) : null, delta( c.first_response_median, pc.first_response_median, 'time', days ), c.first_response_avg !== null ? t( 'mAvg', duration( c.first_response_avg ) ) : null ),
						card( t( 'mSatisfied' ), c.satisfaction === null ? t( 'dash' ) : c.satisfaction + '%', c.ratings ? t( 'mRatingsOf', c.ratings, c.rating_average ) : t( 'mNoRatings' ), delta( c.satisfaction, pc.satisfaction, 'rate', days ) )
					] ),
					c.total ? dayChart( t( 'cPerDay' ), c.by_day, [ { key: 'started', label: t( 'cStarted' ), cls: 'b-soft' }, { key: 'answered', label: t( 'cAnswered' ), cls: 'b-main' } ], 'overlay' ) : h( 'p', { class: 'ws-muted', text: t( 'empty' ) } ),
					c.total ? h( 'div', { class: 'ws-rp-grid' }, [
						heatmap( c.busiest ),
						barList( t( 'cRatings' ), [ 5, 4, 3, 2, 1 ].map( function ( s ) { return { label: t( 'cStars', s ), count: c.rating_split[ s - 1 ] }; } ) )
					] ) : null,
					c.total ? h( 'div', { class: 'ws-rp-grid three' }, [
						barList( t( 'cByStatus' ), c.by_status.map( function ( x ) { return { label: t( 'st.' + x.status ), count: x.count }; } ) ),
						barList( t( 'cTopPages' ), c.top_pages.map( function ( x ) { return { label: x.page, count: x.count }; } ) )
					] ) : null
				] ) );
			}

			if ( C.caps.ticket_view ) {
				var slaCard = function ( label, x, prev ) {
					var total = x.met + x.missed;
					return card( label, x.rate === null ? t( 'dash' ) : x.rate + '%', total ? t( 'mSlaOf', x.met, total ) : t( 'mNoTargets' ), delta( x.rate, prev.rate, 'rate', days ) );
				};
				out.appendChild( h( 'section', { class: 'ws-rp-section' }, [
					h( 'h3', { text: t( 'rpTickets' ) } ),
					h( 'div', { class: 'ws-cards' }, [
						card( t( 'mCreated' ), num( tk.created ), t( 'mResolvedN', tk.resolved, tk.backlog_now ), delta( tk.created, pt.created, 'count', days ) ),
						card( t( 'mResolution' ), duration( tk.resolution_median ), tk.resolution_avg !== null ? t( 'mAvg', duration( tk.resolution_avg ) ) : null, delta( tk.resolution_median, pt.resolution_median, 'time', days ), tk.reopen_rate !== null ? t( 'mReopenRate', tk.reopen_rate + '%' ) : null ),
						slaCard( t( 'mSlaFirst' ), tk.sla_first, pt.sla_first ),
						slaCard( t( 'mSlaRes' ), tk.sla_resolution, pt.sla_resolution )
					] ),
					tk.created || tk.resolved ? dayChart( t( 'tPerDay' ), tk.by_day, [ { key: 'created', label: t( 'tOpened' ), cls: 'b-main' }, { key: 'resolved', label: t( 'tResolved' ), cls: 'b-amber' } ], 'pair' ) : h( 'p', { class: 'ws-muted', text: t( 'empty' ) } ),
					tk.backlog_now ? h( 'h4', { class: 'ws-rp-sub', text: t( 'tOpenNow' ) } ) : null,
					tk.backlog_now ? h( 'div', { class: 'ws-rp-grid three' }, [
						barList( t( 'tByStatus' ), tk.backlog.by_status.map( function ( x ) { return { label: t( 'ts.' + x.status ), count: x.count }; } ) ),
						barList( t( 'tByPriority' ), tk.backlog.by_priority.map( function ( x ) { return { label: t( 'pr.' + x.priority ), count: x.count }; } ) ),
						barList( t( 'tByTeam' ), tk.backlog.by_team.map( function ( x ) { return { label: x.name || t( 'noTeam' ), count: x.count }; } ) )
					] ) : null,
					tk.created ? h( 'h4', { class: 'ws-rp-sub', text: t( 'tOpenedPeriod' ) } ) : null,
					tk.created ? h( 'div', { class: 'ws-rp-grid three' }, [
						barList( t( 'tByTopic' ), tk.by_category.map( function ( x ) { return { label: x.name || t( 'noTopic' ), count: x.count }; } ) ),
						barList( t( 'tByPriority' ), tk.by_priority.map( function ( x ) { return { label: t( 'pr.' + x.priority ), count: x.count }; } ) ),
						barList( t( 'tBySource' ), tk.by_source.map( function ( x ) { return { label: C.i18n.sources[ x.source ] || x.source, count: x.count }; } ) )
					] ) : null
				] ) );
			}

			var rows = d.agents.map( function ( a ) {
				return h( 'tr', {}, [
					h( 'th', { scope: 'row', text: a.name } ),
					h( 'td', { text: num( a.chats ) } ),
					h( 'td', { text: num( a.chat_replies ) } ),
					h( 'td', { text: duration( a.first_response_median ) } ),
					h( 'td', { text: a.rating_average === null ? t( 'dash' ) : a.rating_average + ' (' + a.ratings + ')' } ),
					h( 'td', { text: num( a.tickets_owned ) } ),
					h( 'td', { text: num( a.ticket_replies ) } ),
					h( 'td', { text: num( a.tickets_resolved ) } ),
					h( 'td', { text: a.sla_rate === null ? t( 'dash' ) : a.sla_rate + '%' } )
				] );
			} );
			out.appendChild( h( 'details', { class: 'ws-rp-defs' }, [
				h( 'summary', { text: t( 'defsTitle' ) } ),
				h( 'dl', { class: 'ws-dl' }, C.i18n.defs.map( function ( d ) { return [ h( 'dt', { text: d[ 0 ] } ), h( 'dd', { text: d[ 1 ] } ) ]; } ).reduce( function ( a, b ) { return a.concat( b ); }, [] ) )
			] ) );
			out.appendChild( h( 'section', { class: 'ws-rp-section' }, [
				h( 'h3', { text: t( 'rpAgents' ) } ),
				h( 'p', { class: 'ws-help', text: t( 'aNote' ) } ),
				rows.length ? h( 'div', { class: 'ws-scroll' }, [ h( 'table', { class: 'ws-table ws-num-table' }, [
					h( 'thead', {}, [ h( 'tr', {}, [ 'aName', 'aChats', 'aReplies', 'aFirst', 'aRating', 'aTickets', 'aReplies', 'aResolved', 'aSla' ].map( function ( k ) { return h( 'th', { scope: 'col', text: t( k ) } ); } ) ) ] ),
					h( 'tbody', {}, rows )
				] ) ] ) : h( 'p', { class: 'ws-muted', text: t( 'aEmpty' ) } )
			] ) );
		}

		load();
	}

	/* Boot -------------------------------------------------------------- */

	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden ) {
			window.clearTimeout( S.timers.summary );
			summary();
			if ( S.selected ) {
				pollThread();
				markRead();
			}
		}
	} );

	shell();
	( {
		replies: repliesScreen,
		overview: overviewScreen,
		tickets: ticketsScreen,
		contacts: contactsScreen,
		team: teamScreen,
		me: meScreen,
		settings: settingsScreen,
		reports: reportsScreen
	}[ S.route ] || chatsScreen )();
	if ( S.route !== 'chats' && C.caps.chat_view ) {
		summary(); // Keeps the tab-title count and alerts working on every screen.
	}
	heartbeat();
}() );
