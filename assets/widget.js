/**
 * Softtara Live Chat: visitor widget.
 *
 * Plain JavaScript, no build step. Renders inside a Shadow DOM so the host
 * theme cannot break it. All message text is inserted with textContent; links
 * are created as elements with http(s) hrefs only. Nothing personal is stored
 * in the browser except the panel's open/closed state for this tab.
 */
( function () {
	'use strict';

	var C = window.SofttaraChat;
	if ( ! C || window.__softtaraChatLoaded ) {
		return;
	}
	window.__softtaraChatLoaded = true;

	/* ---------------------------------------------------------------- */
	/* Helpers                                                           */
	/* ---------------------------------------------------------------- */

	function fmt( str, args ) {
		var i = 0;
		return String( str )
			.replace( /%(\d+)\$[sd]/g, function ( m, n ) { return String( args[ n - 1 ] ); } )
			.replace( /%[sd]/g, function () { return String( args[ i++ ] ); } )
			.replace( /%%/g, '%' );
	}

	function t( key ) {
		return fmt( C.i18n[ key ] || key, Array.prototype.slice.call( arguments, 1 ) );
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
			} else {
				el.setAttribute( k, v === true ? '' : v );
			}
		} );
		( children || [] ).forEach( function ( c ) {
			if ( c ) {
				el.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return el;
	}

	function svg( path ) {
		var s = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		s.setAttribute( 'viewBox', '0 0 24 24' );
		s.setAttribute( 'aria-hidden', 'true' );
		s.setAttribute( 'fill', 'none' );
		s.setAttribute( 'stroke', 'currentColor' );
		s.setAttribute( 'stroke-width', '2' );
		s.setAttribute( 'stroke-linecap', 'round' );
		s.setAttribute( 'stroke-linejoin', 'round' );
		var p = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		p.setAttribute( 'd', path );
		s.appendChild( p );
		return s;
	}

	var ICON = {
		close: 'M6 6l12 12M18 6L6 18',
		send: 'M4 12l16-8-6 16-2-7-8-1z',
		clip: 'M20 12l-7.5 7.5a5 5 0 01-7-7L13 5a3.5 3.5 0 015 5l-7.5 7.5a2 2 0 01-3-3L14 8',
		back: 'M15 6l-6 6 6 6',
		chat: 'M4 5h16v11H10l-6 4z M8.5 10.5h.01 M12 10.5h.01 M15.5 10.5h.01'
	};

	/** Initials avatar; the colour comes from the name. */
	function av( name, cls ) {
		var clean = String( name || '' ).replace( /[^\p{L}\p{N} ]/gu, ' ' ).trim();
		var parts = clean.split( /\s+/ ).filter( Boolean );
		var ini = ( parts.length > 1 ? parts[ 0 ].charAt( 0 ) + parts[ parts.length - 1 ].charAt( 0 ) : clean.slice( 0, 2 ) ).toUpperCase() || '?';
		var hash = 0;
		for ( var i = 0; i < clean.length; i++ ) {
			hash = ( hash * 31 + clean.charCodeAt( i ) ) % 360;
		}
		var el = h( 'span', { class: 'av' + ( cls ? ' ' + cls : '' ), 'aria-hidden': 'true', text: ini } );
		el.style.setProperty( '--hue', String( hash ) );
		return el;
	}

	function uuid() {
		if ( window.crypto && crypto.randomUUID ) {
			return crypto.randomUUID().replace( /-/g, '' );
		}
		var a = new Uint8Array( 16 );
		( window.crypto || window.msCrypto ).getRandomValues( a );
		return Array.prototype.map.call( a, function ( b ) { return ( '0' + b.toString( 16 ) ).slice( -2 ); } ).join( '' );
	}

	/** REST URL that works with pretty permalinks and with ?rest_route=. */
	function api( path, query ) {
		var root = C.rest;
		var url;
		if ( root.indexOf( 'rest_route=' ) !== -1 ) {
			url = root.replace( /\/?$/, '' ) + '/' + path;
		} else {
			url = root + path;
		}
		var qs = Object.keys( query || {} ).filter( function ( k ) { return query[ k ] !== null && query[ k ] !== undefined; } ).map( function ( k ) {
			return encodeURIComponent( k ) + '=' + encodeURIComponent( query[ k ] );
		} ).join( '&' );
		return qs ? url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + qs : url;
	}

	/**
	 * Calls the API. Uses XHR when sending files so upload progress can be shown.
	 * Resolves to { status, data }; rejects only on network failure.
	 */
	function request( method, path, opts ) {
		opts = opts || {};
		if ( C.preview && method !== 'GET' ) {
			// Settings preview: show the real widget, but never send anything.
			return Promise.resolve( { status: 403, data: { code: 'preview', message: t( 'previewOnly' ) } } );
		}
		return new Promise( function ( resolve, reject ) {
			var xhr = new XMLHttpRequest();
			xhr.open( method, api( path, opts.query ) );
			xhr.withCredentials = true;
			xhr.setRequestHeader( 'X-Softtara-Request', '1' );
			if ( C.nonce ) {
				xhr.setRequestHeader( 'X-WP-Nonce', C.nonce );
			}
			var body = null;
			if ( opts.form ) {
				body = opts.form;
				if ( opts.onProgress && xhr.upload ) {
					xhr.upload.addEventListener( 'progress', function ( e ) {
						if ( e.lengthComputable ) {
							opts.onProgress( Math.round( ( e.loaded / e.total ) * 100 ) );
						}
					} );
				}
			} else if ( opts.json ) {
				xhr.setRequestHeader( 'Content-Type', 'application/json' );
				body = JSON.stringify( opts.json );
			}
			xhr.onload = function () {
				var data = null;
				try {
					data = JSON.parse( xhr.responseText );
				} catch ( e ) {}
				resolve( { status: xhr.status, data: data || {} } );
			};
			xhr.onerror = function () { reject( new Error( 'network' ) ); };
			xhr.ontimeout = function () { reject( new Error( 'timeout' ) ); };
			xhr.timeout = opts.form ? 120000 : 20000;
			xhr.send( body );
		} );
	}

	/**
	 * A short, soft two-note chime made in the browser (no sound file), only
	 * when the site owner turned sounds on. Browsers allow it after the visitor
	 * has interacted with the page; otherwise it is silently skipped.
	 */
	function chime() {
		if ( ! C.sound || ! ( window.AudioContext || window.webkitAudioContext ) ) {
			return;
		}
		try {
			S.audio = S.audio || new ( window.AudioContext || window.webkitAudioContext )();
			var ctx = S.audio;
			[ 660, 880 ].forEach( function ( freq, i ) {
				var o = ctx.createOscillator();
				var g = ctx.createGain();
				var at = ctx.currentTime + i * 0.12;
				o.frequency.value = freq;
				g.gain.setValueAtTime( 0.0001, at );
				g.gain.exponentialRampToValueAtTime( 0.08, at + 0.02 );
				g.gain.exponentialRampToValueAtTime( 0.0001, at + 0.25 );
				o.connect( g ).connect( ctx.destination );
				o.start( at );
				o.stop( at + 0.3 );
			} );
			S.chimes = ( S.chimes || 0 ) + 1;
		} catch ( e ) {}
	}

	function luminance( hex ) {
		var m = /^#?([0-9a-f]{6})$/i.exec( hex || '' );
		if ( ! m ) {
			return 0;
		}
		var n = parseInt( m[ 1 ], 16 );
		return [ ( n >> 16 ) & 255, ( n >> 8 ) & 255, n & 255 ].map( function ( c ) {
			c /= 255;
			return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
		} ).reduce( function ( sum, c, i ) { return sum + c * [ 0.2126, 0.7152, 0.0722 ][ i ]; }, 0 );
	}

	function timeLabel( iso ) {
		if ( ! iso ) {
			return '';
		}
		var d = new Date( iso );
		try {
			var sameDay = d.toDateString() === new Date().toDateString();
			return new Intl.DateTimeFormat( C.lang || undefined, sameDay ? { hour: 'numeric', minute: '2-digit' } : { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' } ).format( d );
		} catch ( e ) {
			return d.toLocaleString();
		}
	}

	/** Text with clickable http(s) links, built without innerHTML. */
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

	function errorText( res ) {
		if ( res && res.status === 429 ) {
			return ( res.data && res.data.message ) || t( 'error' );
		}
		return ( res && res.data && res.data.message ) || t( 'error' );
	}

	/* ---------------------------------------------------------------- */
	/* State                                                             */
	/* ---------------------------------------------------------------- */

	var S = {
		status: null,
		open: false,
		view: null,
		convId: null,
		conv: null,
		msgs: {},
		order: [],
		lastId: 0,
		seenUpTo: 0,
		unread: 0,
		files: [],
		timer: null,
		failures: 0,
		lastActivity: Date.now(),
		lastTypingPing: 0,
		lastReadSent: 0,
		history: null
	};

	var store = {
		get: function ( k ) { try { return window.sessionStorage.getItem( 'softtara-chat-' + k ); } catch ( e ) { return null; } },
		set: function ( k, v ) { try { window.sessionStorage.setItem( 'softtara-chat-' + k, v ); } catch ( e ) {} }
	};

	/* ---------------------------------------------------------------- */
	/* Shell                                                             */
	/* ---------------------------------------------------------------- */

	var host = h( 'div', { id: 'softtara-chat', dir: C.rtl ? 'rtl' : 'ltr' } );
	document.body.appendChild( host );
	var root = host.attachShadow ? host.attachShadow( { mode: 'open' } ) : host;

	var lum = luminance( C.accent );
	host.style.setProperty( '--off-x', ( C.offsetX === undefined ? 20 : C.offsetX ) + 'px' );
	host.style.setProperty( '--off-y', ( C.offsetY === undefined ? 20 : C.offsetY ) + 'px' );
	// On phones the panel fills the visible area, so the on-screen keyboard
	// shrinks the panel instead of covering the message box.
	if ( window.visualViewport ) {
		var fitViewport = function () {
			host.style.setProperty( '--vvh', Math.round( window.visualViewport.height ) + 'px' );
		};
		window.visualViewport.addEventListener( 'resize', fitViewport );
		fitViewport();
	}
	host.style.setProperty( '--accent', C.accent );
	host.style.setProperty( '--accent-ink', lum > 0.45 ? '#1d2320' : '#ffffff' );
	// Links on white need 4.5:1; very light accents fall back to ink.
	host.style.setProperty( '--accent-text', ( 1.05 / ( lum + 0.05 ) ) >= 4.5 ? C.accent : '#1d2320' );

	root.appendChild( h( 'link', { rel: 'stylesheet', href: C.css } ) );

	var els = {};
	els.statusDot = h( 'span', { class: 'dot', 'aria-hidden': 'true' } );
	els.statusText = h( 'span' );
	els.close = h( 'button', { class: 'icon-btn', type: 'button', 'aria-label': t( 'close' ), on: { click: function () { setOpen( false, true ); } } }, [ svg( ICON.close ) ] );
	els.notice = h( 'p', { class: 'notice', role: 'status', hidden: true, text: t( 'reconnecting' ) } );
	els.body = h( 'div', { class: 'body' } );
	els.footer = h( 'div' );
	els.panel = h( 'section', { class: 'panel', id: 'softtara-chat-panel', role: 'dialog', 'aria-labelledby': 'softtara-chat-title', hidden: true }, [
		h( 'header', { class: 'head' }, [
			h( 'span', { class: 'head-mark', 'aria-hidden': 'true', text: ( C.brand || C.title || '?' ).trim().charAt( 0 ).toUpperCase() } ),
			h( 'div', { class: 'head-text' }, [
				h( 'h2', { class: 'title', id: 'softtara-chat-title', text: C.title } ),
				C.brand ? h( 'p', { class: 'brand', text: C.brand } ) : null,
				h( 'p', { class: 'status' }, [ els.statusDot, els.statusText ] )
			] ),
			els.close
		] ),
		els.notice,
		els.body,
		els.footer
	] );

	els.launchDot = h( 'span', { class: 'dot away', 'aria-hidden': 'true' } );
	els.badge = h( 'span', { class: 'badge', hidden: true } );
	els.launcher = h( 'button', {
		class: 'launcher',
		type: 'button',
		'aria-controls': 'softtara-chat-panel',
		'aria-expanded': 'false',
		on: { click: function () { setOpen( ! S.open, true ); } }
	}, [
		h( 'span', { class: 'launch-icon', 'aria-hidden': 'true' }, [ svg( ICON.chat ), els.launchDot ] ),
		h( 'span', { class: 'label-open', text: C.title } ),
		h( 'span', { class: 'label-close', text: t( 'close' ) } ),
		els.badge
	] );

	els.root = h( 'div', { class: 'root' + ( C.position === 'left' ? ' left' : '' ) }, [ els.panel, els.launcher ] );
	root.appendChild( els.root );

	root.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && S.open ) {
			setOpen( false, true );
		}
	} );

	function available() {
		return !! ( S.status && S.status.agents_available );
	}

	function paintPresence() {
		var on = available();
		els.statusDot.className = 'dot' + ( on ? '' : ' away' );
		els.statusText.textContent = on ? t( 'online' ) : t( 'away' );
		els.launchDot.className = 'dot' + ( on ? ' live' : ' away' );
		els.launcher.setAttribute( 'aria-label', C.title + '. ' + ( on ? t( 'online' ) : t( 'away' ) ) + ( S.unread ? '. ' + t( 'unread', S.unread ) : '' ) );
	}

	function paintBadge() {
		var n = S.open ? 0 : S.unread;
		els.badge.hidden = ! n;
		els.badge.textContent = n > 9 ? '9+' : String( n );
		paintPresence();
	}

	function setOpen( open, byUser ) {
		S.open = open;
		store.set( 'open', open ? '1' : '0' );
		els.panel.hidden = ! open;
		els.root.classList.toggle( 'is-open', open );
		els.launcher.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open ) {
			if ( ! S.view ) {
				route();
			} else if ( S.view === 'chat' ) {
				scrollDown();
				markRead();
			}
			if ( byUser ) {
				focusFirst();
			}
		} else if ( byUser ) {
			els.launcher.focus();
		}
		paintBadge();
		schedule( 0 );
	}

	function focusFirst() {
		window.setTimeout( function () {
			var target = els.panel.querySelector( 'textarea, input:not([type=file]):not([type=radio]), .primary' );
			if ( target ) {
				target.focus();
			}
		}, 30 );
	}

	function showNotice( show ) {
		els.notice.hidden = ! show;
	}

	/* ---------------------------------------------------------------- */
	/* Routing between views                                             */
	/* ---------------------------------------------------------------- */

	function route() {
		if ( ! S.status ) {
			return;
		}
		if ( S.convId ) {
			openChat( S.convId );
		} else if ( S.status.identified ) {
			renderHome();
		} else {
			renderPrechat();
		}
	}

	function setBody( nodes, footer ) {
		// Was focus inside the part we are about to replace?
		var had = root.activeElement && ( els.body.contains( root.activeElement ) || els.footer.contains( root.activeElement ) );
		els.body.textContent = '';
		nodes.forEach( function ( n ) { if ( n ) { els.body.appendChild( n ); } } );
		els.footer.textContent = '';
		if ( footer ) {
			els.footer.appendChild( footer );
		}
		// Replacing the focused element would drop keyboard and screen-reader
		// users onto the page body, outside the chat. Keep them in it.
		if ( had && S.open ) {
			// querySelector with a list returns the first match in page order (the
			// header's close button), so prefer the reply box explicitly.
			var target = els.footer.querySelector( 'textarea' ) || els.body.querySelector( 'input:not([type=hidden]), textarea, button, a[href]' ) || els.close;
			if ( target ) {
				target.focus();
			}
		}
	}

	function moreLinks() {
		var links = [];
		if ( C.formUrl ) {
			links.push( h( 'a', { href: C.formUrl, text: t( 'ticketLink' ) } ) );
		}
		if ( C.portalUrl && C.portalUrl !== C.formUrl ) {
			links.push( h( 'a', { href: C.portalUrl, text: t( 'portalLink' ) } ) );
		}
		return links.length ? h( 'p', { class: 'more' }, links ) : null;
	}

	/* Pre-chat: who you are and your first message, in one step. ------- */

	function field( id, label, input, help ) {
		var err = h( 'p', { class: 'error', id: id + '-err', hidden: true } );
		input.id = id;
		var describedBy = [ help ? id + '-help' : null, id + '-err' ].filter( Boolean ).join( ' ' );
		input.setAttribute( 'aria-describedby', describedBy );
		return {
			wrap: h( 'div', { class: 'field' }, [
				h( 'label', { for: id, text: label } ),
				input,
				help ? h( 'p', { class: 'help', id: id + '-help', text: help } ) : null,
				err
			] ),
			input: input,
			error: function ( msg ) {
				err.hidden = ! msg;
				err.textContent = msg || '';
				if ( msg ) {
					input.setAttribute( 'aria-invalid', 'true' );
				} else {
					input.removeAttribute( 'aria-invalid' );
				}
			}
		};
	}

	function renderPrechat() {
		S.view = 'prechat';
		var offline = ! available();
		var needEmail = offline || ( S.status.requires && S.status.requires.email );
		var name = field( 'stlc-name', t( 'name' ), h( 'input', { type: 'text', autocomplete: 'name', maxlength: '120' } ) );
		var email = field( 'stlc-email', t( 'email' ), h( 'input', { type: 'email', autocomplete: 'email', maxlength: '190' } ), t( 'emailHelp' ) );
		var msg = field( 'stlc-msg', t( 'message' ), h( 'textarea', { maxlength: String( S.status.max_message_length || 2000 ) } ) );
		var formErr = h( 'p', { class: 'error', role: 'alert', hidden: true } );
		var submit = h( 'button', { class: 'primary wide', type: 'submit', text: offline ? t( 'leaveMessage' ) : t( 'start' ) } );
		var consent = consentBlock();

		// Busy flag instead of disabling the button: disabling a focused button
		// throws keyboard and screen-reader users out of the chat.
		var busy = false;
		var form = h( 'form', { novalidate: true, on: { submit: function ( e ) {
			e.preventDefault();
			if ( busy ) {
				return;
			}
			var ok = true;
			name.error( '' );
			email.error( '' );
			msg.error( '' );
			formErr.hidden = true;
			var n = name.input.value.trim();
			var em = email.input.value.trim();
			var m = msg.input.value.trim();
			if ( ! m ) {
				msg.error( t( 'required' ) );
				ok = false;
			}
			if ( em && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( em ) ) {
				email.error( t( 'emailInvalid' ) );
				ok = false;
			} else if ( ! em && needEmail ) {
				email.error( offline ? t( 'emailNeeded' ) : t( 'required' ) );
				ok = false;
			}
			if ( ! n && S.status.requires && S.status.requires.name ) {
				name.error( t( 'required' ) );
				ok = false;
			}
			if ( consent.box && ! consent.box.checked ) {
				consent.error( t( 'consentNeeded' ) );
				ok = false;
			} else {
				consent.error( '' );
			}
			if ( ! ok ) {
				var bad = form.querySelector( '[aria-invalid="true"]' );
				if ( bad ) {
					bad.focus();
				}
				return;
			}
			busy = true;
			submit.setAttribute( 'aria-disabled', 'true' );
			submit.textContent = t( 'sending' );
			var tz = '';
			try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch ( err ) {}
			request( 'POST', 'visitor/identify', { json: { name: n, email: em, locale: navigator.language || '', timezone: tz, consent: !! ( consent.box && consent.box.checked ) } } ).then( function ( res ) {
				if ( res.status !== 200 ) {
					var f = res.data && res.data.data && res.data.data.field;
					if ( f === 'email' ) {
						email.error( res.data.message );
					} else if ( f === 'name' ) {
						name.error( res.data.message );
					} else if ( f === 'consent' ) {
						consent.error( res.data.message );
					} else {
						throw res;
					}
					busy = false;
					submit.removeAttribute( 'aria-disabled' );
					submit.textContent = offline ? t( 'leaveMessage' ) : t( 'start' );
					return null;
				}
				S.status.identified = true;
				S.status.visitor = res.data.visitor;
				return startConversation( m );
			} ).catch( function ( res ) {
				formErr.textContent = errorText( res );
				formErr.hidden = false;
				busy = false;
					submit.removeAttribute( 'aria-disabled' );
				submit.textContent = offline ? t( 'leaveMessage' ) : t( 'start' );
			} );
		} } }, [ name.wrap, email.wrap, msg.wrap, consent.el, formErr, submit ] );

		if ( C.nonce && S.status.visitor ) {
			name.input.value = S.status.visitor.name || '';
			email.input.value = S.status.visitor.email || '';
		}
		setBody( [ welcome(), h( 'p', { class: 'intro', text: offline ? C.offline : C.greeting } ), form, moreLinks() ] );
	}

	/** Privacy notice or required "I agree" box, as configured. */
	function consentBlock() {
		var cfg = C.consent || { mode: 'off' };
		if ( cfg.mode === 'off' ) {
			return { el: null, box: null, error: function () {} };
		}
		var link = cfg.policy_url ? h( 'a', { href: cfg.policy_url, target: '_blank', rel: 'noopener', text: t( 'privacyPolicy' ) } ) : null;
		var err = h( 'p', { class: 'error', id: 'stlc-consent-err', hidden: true } );
		var error = function ( msg ) {
			err.textContent = msg || '';
			err.hidden = ! msg;
		};
		if ( cfg.mode === 'notice' ) {
			return { el: h( 'p', { class: 'help consent' }, [ cfg.text + ' ', link ] ), box: null, error: error };
		}
		var box = h( 'input', { type: 'checkbox', id: 'stlc-consent', 'aria-describedby': 'stlc-consent-text stlc-consent-err' } );
		return {
			el: h( 'div', { class: 'field consent' }, [
				h( 'p', { class: 'help', id: 'stlc-consent-text' }, [ cfg.text + ' ', link ] ),
				h( 'p', { class: 'check' }, [ box, ' ', h( 'label', { for: 'stlc-consent', text: t( 'consentAgree' ) } ) ] ),
				err
			] ),
			box: box,
			error: error
		};
	}

	function startConversation( text ) {
		var ref = uuid();
		return request( 'POST', 'visitor/conversations', {
			json: {
				message: text,
				client_ref: ref,
				context: {
					page_url: location.href.split( '#' )[ 0 ],
					page_title: document.title,
					referrer: document.referrer,
					locale: navigator.language || ''
				}
			}
		} ).then( function ( res ) {
			if ( res.status !== 200 && res.status !== 201 ) {
				throw res;
			}
			S.status.open_conversation_id = res.data.conversation.id;
			resetConversation( res.data.conversation.id );
			S.conv = res.data.conversation;
			renderChat();
			merge( [ res.data.message ] );
			schedule( 0 );
			return res;
		} );
	}

	/* Home: earlier chats and a new message box. ----------------------- */

	function renderHome() {
		S.view = 'home';
		resetConversation( null );
		var list = h( 'ul', { class: 'history' } );
		var title = h( 'h3', { class: 'history-title', text: t( 'history' ), hidden: true } );
		request( 'GET', 'visitor/conversations' ).then( function ( res ) {
			var items = ( res.data && res.data.items ) || [];
			title.hidden = ! items.length;
			items.slice( 0, 5 ).forEach( function ( c ) {
				list.appendChild( h( 'li', {}, [
					h( 'button', { type: 'button', on: { click: function () { openChat( c.id ); } } }, [
						h( 'span', { class: 'preview', text: c.preview || '…' } ),
						c.unread ? h( 'span', { class: 'badge count', text: String( c.unread ) } ) : h( 'span', { class: 'state', text: c.can_reply ? t( 'statusOpen' ) : t( 'statusDone' ) } ),
						h( 'span', { class: 'when', text: timeLabel( c.created_at ) } )
					] )
				] ) );
			} );
		} ).catch( function () {} );
		setBody( [ welcome(), h( 'p', { class: 'intro', text: available() ? C.greeting : C.offline } ), title, list, moreLinks() ], composer( true ) );
	}

	/* Chat view. ------------------------------------------------------- */

	function resetConversation( id ) {
		S.convId = id;
		S.conv = null;
		S.msgs = {};
		S.order = [];
		S.lastId = 0;
		S.seenUpTo = 0;
		S.files = [];
		S.lastActivity = Date.now();
	}

	function openChat( id ) {
		if ( S.convId !== id || S.view !== 'chat' ) {
			resetConversation( id );
			renderChat();
		}
		request( 'GET', 'visitor/conversations/' + id + '/messages', { query: { limit: 100 } } ).then( function ( res ) {
			if ( res.status === 404 ) {
				S.status.open_conversation_id = null;
				renderHome();
				return;
			}
			applyPoll( res.data );
			scrollDown();
			markRead();
		} ).catch( function () { showNotice( true ); } );
		schedule( 3000 );
	}

	function renderChat() {
		S.view = 'chat';
		els.log = h( 'ol', { class: 'log', role: 'log', 'aria-live': 'polite', 'aria-relevant': 'additions' } );
		els.typing = h( 'p', { class: 'typing', 'aria-live': 'polite' } );
		els.state = h( 'div' );
		els.after = h( 'div' );
		var back = S.status && S.status.identified ? h( 'button', { class: 'linkish', type: 'button', on: { click: renderHome } }, [ t( 'back' ) ] ) : null;
		setBody( [ back ? h( 'p', { class: 'more' }, [ back ] ) : null, els.log, els.typing, els.state, els.after ], composer( false ) );
		paintChatState();
	}

	function paintChatState() {
		if ( S.view !== 'chat' || ! els.state ) {
			return;
		}
		var c = S.conv;
		els.state.textContent = '';
		els.after.textContent = '';
		if ( ! c ) {
			return;
		}
		if ( c.can_reply && c.waiting && ! ( c.agents && c.agents.length ) ) {
			var email = S.status && S.status.visitor && S.status.visitor.email;
			els.state.appendChild( h( 'p', { class: 'state-note', text: c.is_offline && email ? t( 'offlineSaved', email ) : t( 'waiting' ) } ) );
		}
		if ( c.can_rate ) {
			els.after.appendChild( ratingForm() );
		}
		if ( ! c.can_reply ) {
			var actions = h( 'div', { class: 'actions' } );
			actions.appendChild( h( 'button', { class: 'primary', type: 'button', text: t( 'newChat' ), on: { click: renderHome } } ) );
			if ( C.transcripts ) {
				actions.appendChild( transcriptButton() );
			}
			els.after.appendChild( actions );
			els.footer.textContent = '';
		} else if ( S.order.length > 2 && C.transcripts ) {
			els.after.appendChild( h( 'div', { class: 'actions' }, [ transcriptButton() ] ) );
		}
	}

	function welcome() {
		return C.heading ? h( 'h3', { class: 'welcome', text: C.heading } ) : null;
	}

	function transcriptButton() {
		var out = h( 'span', { class: 'help', role: 'status' } );
		var btn = h( 'button', { class: 'secondary', type: 'button', text: t( 'transcript' ), on: { click: function () {
			if ( btn.getAttribute( 'aria-disabled' ) === 'true' ) {
				return;
			}
			btn.setAttribute( 'aria-disabled', 'true' );
			request( 'POST', 'visitor/conversations/' + S.convId + '/transcript' ).then( function ( res ) {
				out.textContent = res.status === 200 ? t( 'transcriptSent', res.data.sent_to ) : errorText( res );
				if ( res.status !== 200 ) {
					btn.removeAttribute( 'aria-disabled' );
				}
			} ).catch( function () {
				out.textContent = t( 'error' );
				btn.removeAttribute( 'aria-disabled' );
			} );
		} } } );
		return h( 'span', {}, [ btn, ' ', out ] );
	}

	function ratingForm() {
		var labels = C.i18n.rateLabels || [];
		var scale = h( 'div', { class: 'scale' } );
		for ( var i = 1; i <= 5; i++ ) {
			var id = 'stlc-rate-' + i;
			scale.appendChild( h( 'input', { type: 'radio', name: 'stlc-rate', id: id, value: String( i ) } ) );
			scale.appendChild( h( 'label', { for: id }, [ h( 'b', { text: String( i ) } ), labels[ i - 1 ] || '' ] ) );
		}
		var comment = h( 'textarea', { id: 'stlc-rate-comment', maxlength: '2000', rows: '2' } );
		var err = h( 'p', { class: 'error', role: 'alert', hidden: true } );
		var form = h( 'form', { class: 'rate', on: { submit: function ( e ) {
			e.preventDefault();
			var picked = form.querySelector( 'input[name="stlc-rate"]:checked' );
			if ( ! picked ) {
				err.textContent = t( 'required' );
				err.hidden = false;
				return;
			}
			request( 'POST', 'visitor/conversations/' + S.convId + '/rating', { json: { rating: Number( picked.value ), comment: comment.value } } ).then( function ( res ) {
				if ( res.status !== 200 ) {
					throw res;
				}
				S.conv = res.data;
				form.replaceWith( h( 'p', { class: 'state-note', role: 'status', text: t( 'rateThanks' ) } ) );
			} ).catch( function ( res ) {
				err.textContent = errorText( res );
				err.hidden = false;
			} );
		} } }, [
			h( 'fieldset', { class: 'bare' }, [ h( 'legend', { text: t( 'rateTitle' ) } ), scale ] ),
			h( 'div', { class: 'field' }, [ h( 'label', { for: 'stlc-rate-comment', text: t( 'rateComment' ) } ), comment ] ),
			err,
			h( 'button', { class: 'primary', type: 'submit', text: t( 'rateSubmit' ) } )
		] );
		return form;
	}

	/* Composer --------------------------------------------------------- */

	function composer( starting ) {
		var up = C.uploads || {};
		var chips = h( 'ul', { class: 'chips', hidden: true } );
		var err = h( 'p', { class: 'error', role: 'alert', hidden: true } );
		var input = h( 'textarea', { rows: '1', placeholder: t( 'placeholder' ), 'aria-label': t( 'message' ), maxlength: String( ( S.status && S.status.max_message_length ) || 2000 ) } );
		var fileInput = h( 'input', { type: 'file', multiple: true, hidden: true, accept: ( up.types || [] ).map( function ( x ) { return '.' + x; } ).join( ',' ) } );

		function showError( msg ) {
			err.textContent = msg || '';
			err.hidden = ! msg;
		}

		function paintChips() {
			chips.textContent = '';
			chips.hidden = ! S.files.length;
			S.files.forEach( function ( f, i ) {
				chips.appendChild( h( 'li', {}, [
					h( 'span', { text: f.name } ),
					h( 'button', { class: 'icon-btn', type: 'button', 'aria-label': t( 'remove', f.name ), on: { click: function () {
						S.files.splice( i, 1 );
						paintChips();
						input.focus();
					} } }, [ svg( ICON.close ) ] )
				] ) );
			} );
		}

		fileInput.addEventListener( 'change', function () {
			showError( '' );
			Array.prototype.forEach.call( fileInput.files, function ( f ) {
				var ext = ( f.name.split( '.' ).pop() || '' ).toLowerCase();
				if ( S.files.length >= ( up.maxFiles || 5 ) ) {
					showError( t( 'tooMany', up.maxFiles || 5 ) );
				} else if ( ( up.types || [] ).indexOf( ext ) === -1 ) {
					showError( t( 'badType', f.name ) );
				} else if ( f.size > ( up.maxMb || 5 ) * 1048576 ) {
					showError( t( 'tooLarge', f.name, up.maxMb || 5 ) );
				} else {
					S.files.push( f );
				}
			} );
			fileInput.value = '';
			paintChips();
		} );

		function grow() {
			input.style.height = 'auto';
			input.style.height = Math.min( input.scrollHeight + 2, 140 ) + 'px';
		}

		input.addEventListener( 'input', function () {
			grow();
			pingTyping( true );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' && ! e.shiftKey && ! e.isComposing ) {
				e.preventDefault();
				form.requestSubmit ? form.requestSubmit() : form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
			}
		} );

		var row = [ input ];
		if ( up.enabled && ! starting ) {
			row.push( h( 'button', { class: 'icon-btn', type: 'button', 'aria-label': t( 'attach' ), on: { click: function () { fileInput.click(); } } }, [ svg( ICON.clip ) ] ) );
		}
		row.push( h( 'button', { class: 'send', type: 'submit', 'aria-label': t( 'send' ) }, [ svg( ICON.send ) ] ) );

		var form = h( 'form', { class: 'composer', on: { submit: function ( e ) {
			e.preventDefault();
			showError( '' );
			var text = input.value.trim();
			if ( ! text && ! S.files.length ) {
				return;
			}
			if ( starting || ! S.convId ) {
				if ( ! text ) {
					showError( t( 'required' ) );
					return;
				}
				input.value = '';
				grow();
				startConversation( text ).catch( function ( res ) {
					input.value = text;
					showError( errorText( res ) );
				} );
				return;
			}
			var files = S.files.slice();
			S.files = [];
			paintChips();
			input.value = '';
			grow();
			sendMessage( text, files, uuid() );
			pingTyping( false );
		} } }, [ chips, err, h( 'div', { class: 'composer-row' }, row ), fileInput ] );
		return form;
	}

	function sendMessage( text, files, ref ) {
		var pending = {
			id: 'p-' + ref,
			client_ref: ref,
			type: 'message',
			author: { type: 'visitor', name: '' },
			body: text,
			attachments: [],
			created_at: new Date().toISOString(),
			_pending: true,
			_files: files,
			_text: text
		};
		upsertPending( pending );
		S.lastActivity = Date.now();

		var fd = new FormData();
		fd.append( 'body', text );
		fd.append( 'client_ref', ref );
		files.forEach( function ( f ) { fd.append( 'files[]', f, f.name ); } );

		request( 'POST', 'visitor/conversations/' + S.convId + '/messages', {
			form: fd,
			onProgress: files.length ? function ( pct ) { setPendingMeta( pending, t( 'uploading', pct ) ); } : null
		} ).then( function ( res ) {
			if ( res.status !== 200 && res.status !== 201 ) {
				throw res;
			}
			merge( [ res.data.message ] );
			schedule( 1500 );
		} ).catch( function ( res ) {
			pending._failed = true;
			pending._error = errorText( res );
			upsertPending( pending );
		} );
	}

	function pingTyping( on ) {
		if ( ! S.convId ) {
			return;
		}
		var now = Date.now();
		if ( on && now - S.lastTypingPing < 3000 ) {
			return;
		}
		S.lastTypingPing = on ? now : 0;
		request( 'POST', 'visitor/conversations/' + S.convId + '/typing', { json: { typing: on } } ).catch( function () {} );
	}

	/* Messages --------------------------------------------------------- */

	function upsertPending( m ) {
		var existing = S.msgs[ m.id ];
		S.msgs[ m.id ] = m;
		if ( ! existing ) {
			S.order.push( m.id );
		}
		paintMessage( m );
		scrollDown();
	}

	function setPendingMeta( m, text ) {
		if ( m._el ) {
			m._el.querySelector( '.meta' ).textContent = text;
		}
	}

	/** Adds server messages, replacing optimistic ones by client_ref and ignoring repeats. */
	function merge( list ) {
		var added = false;
		var incremental = S.lastId > 0;
		var heard = false;
		var nearBottom = els.body.scrollHeight - els.body.scrollTop - els.body.clientHeight < 80;
		( list || [] ).forEach( function ( m ) {
			if ( S.msgs[ m.id ] ) {
				return;
			}
			if ( m.client_ref && S.msgs[ 'p-' + m.client_ref ] ) {
				var p = S.msgs[ 'p-' + m.client_ref ];
				delete S.msgs[ p.id ];
				S.order.splice( S.order.indexOf( p.id ), 1 );
				if ( p._el ) {
					p._el.remove();
				}
			}
			S.msgs[ m.id ] = m;
			S.order.push( m.id );
			S.lastId = Math.max( S.lastId, m.id );
			added = true;
			if ( m.author && m.author.type !== 'visitor' && m.type !== 'event' ) {
				S.lastActivity = Date.now();
				heard = heard || incremental;
			}
		} );
		if ( ! added ) {
			return false;
		}
		if ( heard && ( document.hidden || ! S.open ) ) {
			chime();
		}
		// Server order by id; pending (string ids) stay last.
		S.order.sort( function ( a, b ) {
			var pa = typeof a === 'string';
			var pb = typeof b === 'string';
			return pa === pb ? ( pa ? 0 : a - b ) : ( pa ? 1 : -1 );
		} );
		S.order.forEach( function ( id ) {
			if ( ! S.msgs[ id ]._el || ! S.msgs[ id ]._el.isConnected ) {
				paintMessage( S.msgs[ id ] );
			}
		} );
		paintSeen();
		if ( nearBottom || S.open ) {
			scrollDown();
		}
		return true;
	}

	/** Inserts (or re-renders) one message at its place, leaving the others untouched. */
	function paintMessage( m ) {
		if ( ! els.log ) {
			return;
		}
		var fresh = renderMessage( m );
		if ( m._el && m._el.isConnected ) {
			m._el.replaceWith( fresh );
			m._el = fresh;
			return;
		}
		m._el = fresh;
		var idx = S.order.indexOf( m.id );
		for ( var i = idx + 1; i < S.order.length; i++ ) {
			var next = S.msgs[ S.order[ i ] ];
			if ( next && next._el && next._el.isConnected ) {
				els.log.insertBefore( fresh, next._el );
				return;
			}
		}
		els.log.appendChild( fresh );
	}

	function renderMessage( m ) {
		if ( m.type === 'event' ) {
			var ev = m.event || {};
			var text = {
				agent_joined: t( 'joined', ev.agent_name || '' ),
				conversation_resolved: t( 'resolved' ),
				conversation_closed: t( 'ended' ),
				conversation_reopened: t( 'reopened' ),
				ticket_created: t( 'ticketCreated', ev.ticket_number || '' )
			}[ ev.type ];
			return h( 'li', { class: 'event', text: text || '' } );
		}
		var mine = m.author && m.author.type === 'visitor';
		var bubble = h( 'div', { class: 'bubble' } );
		if ( m.body ) {
			bubble.appendChild( linkify( m.body ) );
		}
		var files = ( m.attachments || [] ).map( function ( a ) {
			return h( 'li', {}, [ h( 'a', { href: a.url, target: '_blank', rel: 'noopener' }, [
				a.is_image ? h( 'img', { src: a.url, alt: a.name, loading: 'lazy' } ) : a.name
			] ) ] );
		} );
		( m._files || [] ).forEach( function ( f ) {
			files.push( h( 'li', { text: f.name } ) );
		} );
		if ( files.length ) {
			bubble.appendChild( h( 'ul', { class: 'files' }, files ) );
		}
		var meta = h( 'p', { class: 'meta' } );
		if ( m._failed ) {
			meta.appendChild( document.createTextNode( ( m._error || t( 'failed' ) ) + ' ' ) );
			meta.appendChild( h( 'button', { class: 'linkish', type: 'button', text: t( 'retry' ), on: { click: function () {
				delete S.msgs[ m.id ];
				S.order.splice( S.order.indexOf( m.id ), 1 );
				m._el.remove();
				sendMessage( m._text, m._files || [], m.client_ref );
			} } } ) );
		} else {
			meta.textContent = m._pending ? t( 'sending' ) : timeLabel( m.created_at );
		}
		// Name only when the speaker changes; screen readers still hear it each time.
		var prev = null;
		var idx = S.order.indexOf( m.id );
		for ( var i = idx - 1; i >= 0; i-- ) {
			var p = S.msgs[ S.order[ i ] ];
			if ( p && p.type !== 'event' ) {
				prev = p;
				break;
			}
			if ( p && p.type === 'event' ) {
				break;
			}
		}
		var name = ( m.author && m.author.name ) || '';
		var sameSpeaker = prev && prev.author && m.author && prev.author.type === m.author.type && prev.author.name === m.author.name;
		var label = mine
			? h( 'span', { class: 'sr', text: t( 'you' ) + ':' } )
			: ( sameSpeaker ? h( 'span', { class: 'sr', text: name + ':' } ) : h( 'p', { class: 'who' }, [ av( name, 'sm' ), name ] ) );
		return h( 'li', { class: 'msg' + ( mine ? ' mine' : '' ) + ( m._pending ? ' pending' : '' ) + ( m._failed ? ' failed' : '' ), 'data-id': String( m.id ) }, [
			label,
			bubble,
			meta
		] );
	}

	function paintSeen() {
		var lastMine = null;
		S.order.forEach( function ( id ) {
			var m = S.msgs[ id ];
			if ( typeof id === 'number' && m.author && m.author.type === 'visitor' ) {
				lastMine = m;
			}
		} );
		if ( ! els.seen ) {
			els.seen = h( 'span', { class: 'seen', text: t( 'seen' ) } );
		}
		if ( lastMine && S.seenUpTo >= lastMine.id && lastMine._el ) {
			lastMine._el.querySelector( '.meta' ).appendChild( els.seen );
		} else {
			els.seen.remove();
		}
	}

	function applyPoll( data ) {
		if ( ! data || ! data.conversation ) {
			return;
		}
		var before = S.conv;
		S.conv = data.conversation;
		if ( typeof data.agents_online === 'boolean' && S.status ) {
			S.status.agents_available = data.agents_online;
		}
		S.unread = S.open ? 0 : ( data.conversation.unread || 0 );
		if ( typeof data.seen_up_to === 'number' ) {
			S.seenUpTo = data.seen_up_to;
		}
		var added = merge( data.messages || [] );
		if ( els.typing ) {
			var who = S.conv.can_reply ? ( data.typing || [] ) : [];
			els.typing.textContent = who.length === 1 ? t( 'typingOne', who[ 0 ] ) : ( who.length ? t( 'typing' ) : '' );
		}
		if ( ! before || before.status !== S.conv.status || before.can_rate !== S.conv.can_rate || before.agents.length !== S.conv.agents.length || added ) {
			paintChatState();
		}
		paintSeen();
		paintBadge();
		if ( added ) {
			markRead();
		}
	}

	function markRead() {
		if ( ! S.open || ! S.convId || ! S.lastId || document.hidden || S.lastReadSent >= S.lastId ) {
			return;
		}
		S.lastReadSent = S.lastId;
		request( 'POST', 'visitor/conversations/' + S.convId + '/read', { json: { message_id: S.lastId } } ).catch( function () {} );
	}

	function scrollDown() {
		window.requestAnimationFrame( function () {
			els.body.scrollTop = els.body.scrollHeight;
		} );
	}

	/* ---------------------------------------------------------------- */
	/* Polling: fast while chatting, slow in the background, paused when  */
	/* the tab is hidden, backing off after errors.                       */
	/* ---------------------------------------------------------------- */

	function schedule( delay ) {
		window.clearTimeout( S.timer );
		if ( document.hidden ) {
			return;
		}
		if ( delay === undefined ) {
			if ( S.failures ) {
				delay = Math.min( 60000, 3000 * Math.pow( 2, S.failures ) );
			} else if ( S.convId && S.open && S.view === 'chat' ) {
				var active = Math.max( 2, Math.min( 15, C.poll || 3 ) ) * 1000;
				delay = Date.now() - S.lastActivity > 120000 ? Math.max( 8000, active * 2 ) : active;
			} else if ( S.convId ) {
				delay = 20000;
			} else {
				delay = 60000;
			}
		}
		S.timer = window.setTimeout( tick, delay );
	}

	function tick() {
		var job;
		if ( S.convId && S.open && S.view === 'chat' ) {
			job = request( 'GET', 'visitor/conversations/' + S.convId + '/messages', { query: { after_id: S.lastId, limit: 100 } } ).then( function ( res ) {
				if ( res.status === 404 ) {
					S.convId = null;
					renderHome();
					return;
				}
				if ( res.status !== 200 ) {
					throw res;
				}
				applyPoll( res.data );
			} );
		} else if ( S.convId ) {
			job = request( 'GET', 'visitor/conversations/' + S.convId ).then( function ( res ) {
				if ( res.status !== 200 ) {
					throw res;
				}
				S.conv = res.data;
				if ( ( res.data.unread || 0 ) > S.unread ) {
					chime();
				}
				S.unread = res.data.unread || 0;
				if ( typeof res.data.agents_online === 'boolean' ) {
					S.status.agents_available = res.data.agents_online;
				}
				paintBadge();
			} );
		} else {
			job = refreshStatus();
		}
		job.then( function () {
			S.failures = 0;
			showNotice( false );
			schedule();
		} ).catch( function () {
			S.failures = Math.min( S.failures + 1, 5 );
			showNotice( S.open );
			schedule();
		} );
	}

	function refreshStatus() {
		return request( 'GET', 'visitor/status' ).then( function ( res ) {
			if ( res.status !== 200 ) {
				throw res;
			}
			var first = ! S.status;
			S.status = res.data;
			paintPresence();
			if ( first && S.status.open_conversation_id ) {
				S.convId = S.status.open_conversation_id;
			}
			// The visitor may have opened the panel before this first answer arrived.
			if ( first && S.open && ! S.view ) {
				route();
				focusFirst();
			}
			return res;
		} );
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden ) {
			window.clearTimeout( S.timer );
		} else {
			schedule( 300 );
			markRead();
		}
	} );

	/* ---------------------------------------------------------------- */
	/* Start                                                             */
	/* ---------------------------------------------------------------- */

	refreshStatus().then( function () {
		if ( ! S.status.chat_enabled ) {
			host.remove();
			return;
		}
		paintBadge();
		if ( C.preview || store.get( 'open' ) === '1' ) {
			setOpen( true );
		} else {
			schedule( S.convId ? 500 : undefined );
		}
	} ).catch( function () {
		paintPresence();
		schedule();
	} );
}() );
