/**
 * Softtara Live Chat: public ticket form and customer portal.
 *
 * Mounted on elements with data-stlc="ticket-form" or data-stlc="portal".
 * Plain JavaScript, no build step. All user-written text is inserted with
 * textContent. Access secrets arrive in the URL fragment (#access=…), are
 * exchanged for a session cookie, then removed from the address bar.
 */
( function () {
	'use strict';

	var C = window.SofttaraSupport;
	if ( ! C ) {
		return;
	}

	/* Helpers ----------------------------------------------------------- */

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

	function uuid() {
		if ( window.crypto && crypto.randomUUID ) {
			return crypto.randomUUID();
		}
		var a = new Uint8Array( 16 );
		crypto.getRandomValues( a );
		return Array.prototype.map.call( a, function ( b ) { return ( '0' + b.toString( 16 ) ).slice( -2 ); } ).join( '' );
	}

	function api( path, query ) {
		var root = C.rest;
		var url = root.indexOf( 'rest_route=' ) !== -1 ? root.replace( /\/?$/, '' ) + '/' + path : root + path;
		var qs = Object.keys( query || {} ).filter( function ( k ) { return query[ k ] !== null && query[ k ] !== undefined; } ).map( function ( k ) {
			return encodeURIComponent( k ) + '=' + encodeURIComponent( query[ k ] );
		} ).join( '&' );
		return qs ? url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + qs : url;
	}

	function request( method, path, opts ) {
		opts = opts || {};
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
			xhr.timeout = opts.form ? 120000 : 20000;
			xhr.ontimeout = function () { reject( new Error( 'timeout' ) ); };
			xhr.send( body );
		} );
	}

	function message( res ) {
		if ( res && res.status === 429 ) {
			return t( 'rateLimited' );
		}
		return ( res && res.data && res.data.message ) || t( 'error' );
	}

	function dateLabel( iso ) {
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

	function clear( el ) {
		while ( el.firstChild ) {
			el.removeChild( el.firstChild );
		}
	}

	var counter = 0;
	function uid( prefix ) {
		counter += 1;
		return 'stlc-' + prefix + '-' + counter;
	}

	/* File picker shared by the form and replies ------------------------ */

	function filePicker() {
		var up = C.uploads || {};
		var files = [];
		var id = uid( 'files' );
		var list = h( 'ul', { class: 'stlc-chips', hidden: true } );
		var err = h( 'p', { class: 'stlc-error', role: 'alert', hidden: true } );
		var input = h( 'input', { type: 'file', id: id, multiple: true, class: 'stlc-file-input', accept: ( up.types || [] ).map( function ( x ) { return '.' + x; } ).join( ',' ) } );

		function paint() {
			clear( list );
			list.hidden = ! files.length;
			files.forEach( function ( f, i ) {
				list.appendChild( h( 'li', {}, [
					h( 'span', { text: f.name } ),
					h( 'button', { type: 'button', class: 'stlc-chip-remove', 'aria-label': t( 'remove', f.name ), text: '×', on: { click: function () {
						files.splice( i, 1 );
						paint();
						input.focus();
					} } } )
				] ) );
			} );
		}

		input.addEventListener( 'change', function () {
			err.hidden = true;
			Array.prototype.forEach.call( input.files, function ( f ) {
				var ext = ( f.name.split( '.' ).pop() || '' ).toLowerCase();
				var problem = null;
				if ( files.length >= ( up.maxFiles || 5 ) ) {
					problem = t( 'tooMany', up.maxFiles || 5 );
				} else if ( ( up.types || [] ).indexOf( ext ) === -1 ) {
					problem = t( 'badType', f.name );
				} else if ( f.size > ( up.maxMb || 5 ) * 1048576 ) {
					problem = t( 'tooLarge', f.name, up.maxMb || 5 );
				}
				if ( problem ) {
					err.textContent = problem;
					err.hidden = false;
				} else {
					files.push( f );
				}
			} );
			input.value = '';
			paint();
		} );

		var wrap = up.enabled ? h( 'div', { class: 'stlc-field' }, [
			h( 'label', { for: id, class: 'stlc-attach-label', text: t( 'attach' ) } ),
			input,
			h( 'p', { class: 'stlc-help', text: t( 'attachHelp', up.maxFiles || 5, up.maxMb || 5 ) } ),
			list,
			err
		] ) : null;

		return {
			el: wrap,
			files: function () { return files.slice(); },
			reset: function () { files = []; paint(); }
		};
	}

	/* Ticket form ------------------------------------------------------- */

	function ticketForm( mount, onDone ) {
		clear( mount );
		mount.appendChild( h( 'p', { class: 'stlc-muted', text: t( 'loading' ) } ) );

		request( 'GET', 'tickets/form' ).then( function ( res ) {
			if ( res.status !== 200 ) {
				throw res;
			}
			if ( res.data.login_required ) {
				clear( mount );
				mount.appendChild( h( 'div', { class: 'stlc-card' }, [
					h( 'p', { text: t( 'loginRequired' ) } ),
					h( 'p', {}, [ h( 'a', { class: 'stlc-button', href: res.data.login_url, text: t( 'signIn' ) } ) ] )
				] ) );
				return;
			}
			buildForm( mount, res.data, onDone );
		} ).catch( function ( res ) {
			clear( mount );
			mount.appendChild( h( 'p', { class: 'stlc-error', role: 'alert', text: message( res ) } ) );
		} );
	}

	function buildForm( mount, def, onDone ) {
		clear( mount );
		var controls = {};
		var key = uuid();
		var summary = h( 'div', { class: 'stlc-summary', role: 'alert', tabindex: '-1', hidden: true } );
		var picker = filePicker();
		var submit = h( 'button', { type: 'submit', class: 'stlc-button', text: t( 'submit' ) } );
		var form = h( 'form', { class: 'stlc-form', novalidate: true } );

		form.appendChild( summary );

		def.fields.forEach( function ( f ) {
			var id = uid( f.key );
			var helpId = f.help ? id + '-help' : null;
			var errId = id + '-err';
			var control;
			var labelText = f.label || f.key;

			if ( f.type === 'textarea' ) {
				control = h( 'textarea', { id: id, name: f.key, rows: f.key === 'description' ? '7' : '4' } );
			} else if ( f.type === 'select' || f.type === 'category' || f.type === 'priority' ) {
				control = h( 'select', { id: id, name: f.key }, [ h( 'option', { value: '', text: t( 'choose' ) } ) ].concat( ( f.options || [] ).map( function ( o ) {
					var value = typeof o === 'object' ? o.value : o;
					var label = typeof o === 'object' ? o.label : o;
					return h( 'option', { value: String( value ), text: label } );
				} ) ) );
			} else if ( f.type === 'radio' || ( f.type === 'checkbox' && ( f.options || [] ).length ) ) {
				control = h( 'fieldset', { class: 'stlc-choices', id: id }, [ h( 'legend', { text: labelText + ( f.required ? '' : ' (' + t( 'optional' ) + ')' ) } ) ].concat( f.options.map( function ( o, i ) {
					var oid = id + '-' + i;
					return h( 'div', { class: 'stlc-choice' }, [
						h( 'input', { type: f.type, id: oid, name: f.key + ( f.type === 'checkbox' ? '[]' : '' ), value: o } ),
						h( 'label', { for: oid, text: o } )
					] );
				} ) ) );
			} else if ( f.type === 'checkbox' ) {
				control = h( 'div', { class: 'stlc-choice' }, [ h( 'input', { type: 'checkbox', id: id, name: f.key, value: '1' } ), h( 'label', { for: id, text: labelText } ) ] );
			} else {
				control = h( 'input', {
					id: id,
					name: f.key,
					type: f.type === 'email' ? 'email' : 'text',
					autocomplete: { name: 'name', email: 'email' }[ f.key ] || null,
					maxlength: f.key === 'name' ? '120' : '255'
				} );
			}

			var focusable = control.matches( 'input, select, textarea' ) ? control : control.querySelector( 'input' );
			focusable.setAttribute( 'aria-describedby', [ helpId, errId ].filter( Boolean ).join( ' ' ) );
			if ( f.required ) {
				focusable.setAttribute( 'aria-required', 'true' );
			}
			if ( def.prefill && def.prefill[ f.key ] && 'value' in focusable ) {
				focusable.value = def.prefill[ f.key ];
			}

			var grouped = control.tagName === 'FIELDSET' || ( f.type === 'checkbox' && ! ( f.options || [] ).length );
			var err = h( 'p', { class: 'stlc-error', id: errId, hidden: true } );
			form.appendChild( h( 'div', { class: 'stlc-field' }, [
				grouped ? null : h( 'label', { for: id }, [ labelText, f.required ? null : h( 'span', { class: 'stlc-optional', text: ' (' + t( 'optional' ) + ')' } ) ] ),
				control,
				f.help ? h( 'p', { class: 'stlc-help', id: helpId, text: f.help } ) : null,
				err
			] ) );
			controls[ f.key ] = { def: f, control: control, focusable: focusable, err: err };
		} );

		// Privacy notice or required "I agree" box, as configured.
		var consentCfg = def.consent || { mode: 'off' };
		if ( consentCfg.mode !== 'off' ) {
			var policy = consentCfg.policy_url ? h( 'a', { href: consentCfg.policy_url, target: '_blank', rel: 'noopener', text: t( 'privacyPolicy' ) } ) : null;
			if ( consentCfg.mode === 'notice' ) {
				form.appendChild( h( 'p', { class: 'stlc-help stlc-consent' }, [ consentCfg.text + ' ', policy ] ) );
			} else {
				var cid = uid( 'consent' );
				var cbox = h( 'input', { type: 'checkbox', id: cid, name: 'consent', value: '1', 'aria-describedby': cid + '-text ' + cid + '-err', 'aria-required': 'true' } );
				var cerr = h( 'p', { class: 'stlc-error', id: cid + '-err', hidden: true } );
				form.appendChild( h( 'div', { class: 'stlc-field stlc-consent' }, [
					h( 'p', { class: 'stlc-help', id: cid + '-text' }, [ consentCfg.text + ' ', policy ] ),
					h( 'div', { class: 'stlc-choice' }, [ cbox, h( 'label', { for: cid, text: t( 'consentAgree' ) } ) ] ),
					cerr
				] ) );
				controls.consent = { def: { key: 'consent', type: 'checkbox', required: true, options: [] }, control: cbox.parentNode, focusable: cbox, err: cerr, message: t( 'consentNeeded' ) };
			}
		}

		// Honeypot: hidden from people and screen readers, filled only by bots.
		var trap = h( 'div', { class: 'stlc-trap', 'aria-hidden': 'true' }, [
			h( 'label', { for: uid( 'hp' ), text: 'Website' } ),
			h( 'input', { type: 'text', name: def.honeypot, tabindex: '-1', autocomplete: 'off' } )
		] );
		form.appendChild( trap );
		if ( picker.el ) {
			form.appendChild( picker.el );
		}
		var progress = h( 'p', { class: 'stlc-muted', role: 'status' } );
		form.appendChild( h( 'div', { class: 'stlc-actions' }, [ submit, progress ] ) );

		function value( c ) {
			var f = c.def;
			if ( f.type === 'radio' ) {
				var r = c.control.querySelector( 'input:checked' );
				return r ? r.value : '';
			}
			if ( f.type === 'checkbox' && ( f.options || [] ).length ) {
				return Array.prototype.map.call( c.control.querySelectorAll( 'input:checked' ), function ( i ) { return i.value; } );
			}
			if ( f.type === 'checkbox' ) {
				return c.focusable.checked ? '1' : '';
			}
			return c.focusable.value.trim();
		}

		function setError( c, msg ) {
			c.err.textContent = msg || '';
			c.err.hidden = ! msg;
			if ( msg ) {
				c.focusable.setAttribute( 'aria-invalid', 'true' );
			} else {
				c.focusable.removeAttribute( 'aria-invalid' );
			}
		}

		function showErrors( map ) {
			var first = null;
			Object.keys( controls ).forEach( function ( k ) {
				setError( controls[ k ], map[ k ] );
				if ( map[ k ] && ! first ) {
					first = controls[ k ].focusable;
				}
			} );
			summary.textContent = t( 'fixErrors' );
			summary.hidden = false;
			if ( first ) {
				first.focus();
			}
		}

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			summary.hidden = true;
			var errors = {};
			Object.keys( controls ).forEach( function ( k ) {
				var c = controls[ k ];
				var v = value( c );
				setError( c, '' );
				if ( c.def.required && ( ! v || ( Array.isArray( v ) && ! v.length ) ) ) {
					errors[ k ] = c.message || t( 'required' );
				} else if ( c.def.type === 'email' && v && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v ) ) {
					errors[ k ] = t( 'emailInvalid' );
				}
			} );
			if ( Object.keys( errors ).length ) {
				showErrors( errors );
				return;
			}

			var fd = new FormData();
			Object.keys( controls ).forEach( function ( k ) {
				var v = value( controls[ k ] );
				if ( Array.isArray( v ) ) {
					v.forEach( function ( x ) { fd.append( k + '[]', x ); } );
				} else {
					fd.append( k, v );
				}
			} );
			fd.append( 'form_token', def.form_token );
			fd.append( def.honeypot, trap.querySelector( 'input' ).value );
			fd.append( 'idempotency_key', key );
			picker.files().forEach( function ( f ) { fd.append( 'files[]', f, f.name ); } );

			submit.disabled = true;
			submit.textContent = t( 'submitting' );
			request( 'POST', 'tickets', {
				form: fd,
				onProgress: picker.files().length ? function ( pct ) { progress.textContent = t( 'uploading', pct ); } : null
			} ).then( function ( res ) {
				if ( res.status === 400 && res.data && res.data.data && res.data.data.fields ) {
					showErrors( res.data.data.fields );
					throw null;
				}
				if ( res.status !== 200 && res.status !== 201 ) {
					throw res;
				}
				var email = '';
				if ( controls.email ) {
					email = value( controls.email );
				}
				done( mount, res.data, email || ( def.prefill && def.prefill.email ) || '', onDone );
			} ).catch( function ( res ) {
				submit.disabled = false;
				submit.textContent = t( 'submit' );
				progress.textContent = '';
				if ( res !== null ) {
					summary.textContent = message( res );
					summary.hidden = false;
					summary.focus();
				}
			} );
		} );

		mount.appendChild( form );
	}

	function done( mount, data, email, onDone ) {
		clear( mount );
		var ticket = data.ticket;
		var heading = h( 'h2', { class: 'stlc-title', tabindex: '-1', text: t( 'doneTitle' ) } );
		var actions = h( 'div', { class: 'stlc-actions' } );
		if ( onDone ) {
			actions.appendChild( h( 'button', { type: 'button', class: 'stlc-button', text: t( 'doneView' ), on: { click: function () { onDone( ticket.number ); } } } ) );
		} else if ( C.portalUrl ) {
			actions.appendChild( h( 'a', { class: 'stlc-button', href: C.portalUrl + '#ticket=' + encodeURIComponent( ticket.number ), text: t( 'doneView' ) } ) );
		}
		actions.appendChild( h( 'button', { type: 'button', class: 'stlc-button stlc-quiet', text: t( 'doneAnother' ), on: { click: function () { ticketForm( mount, onDone ); } } } ) );
		mount.appendChild( h( 'div', { class: 'stlc-done' }, [
			heading,
			h( 'p', { class: 'stlc-number', text: ticket.number } ),
			h( 'p', { text: t( 'doneBody', email ) } ),
			data.files_failed ? h( 'p', { class: 'stlc-error', text: t( 'filesFailed', data.files_failed ) } ) : null,
			actions
		] ) );
		heading.focus();
	}

	/* Portal ------------------------------------------------------------ */

	function portal( mount ) {
		var state = { session: null, timer: null, lastId: 0, number: null };

		function stop() {
			window.clearTimeout( state.timer );
			state.poll = null;
		}

		/** Keeps the open request in the address (#ticket=…) so reload and bookmarks work. Never a secret. */
		function remember( number ) {
			var url = location.pathname + location.search + ( number ? '#ticket=' + encodeURIComponent( number ) : '' );
			if ( url !== location.pathname + location.search + location.hash ) {
				history.replaceState( null, '', url );
			}
		}

		function start() {
			var match = /(?:^|[#&])access=([A-Za-z0-9_-]{43})/.exec( location.hash );
			var wanted = /(?:^|[#&])ticket=([A-Za-z0-9-]+)/.exec( location.hash );
			if ( match ) {
				// Remove the secret from the address bar and history straight away.
				history.replaceState( null, '', location.pathname + location.search );
				request( 'POST', 'portal/session', { json: { token: match[ 1 ] } } ).then( function ( res ) {
					if ( res.status !== 200 ) {
						var code = res.data && res.data.code;
						signIn( code === 'expired' || code === 'used_up' || code === 'revoked' ? t( 'linkExpired' ) : t( 'linkInvalid' ) );
						return;
					}
					state.session = res.data;
					if ( res.data.ticket_number ) {
						showTicket( res.data.ticket_number );
					} else {
						list();
					}
				} ).catch( function () { signIn( t( 'error' ) ); } );
				return;
			}
			request( 'GET', 'portal/session' ).then( function ( res ) {
				state.session = res.data;
				if ( ! res.data.signed_in ) {
					signIn();
				} else if ( wanted ) {
					showTicket( decodeURIComponent( wanted[ 1 ] ) );
				} else {
					list();
				}
			} ).catch( function () { signIn( t( 'error' ) ); } );
		}

		function header( title ) {
			var s = state.session || {};
			var who = s.email ? t( 'signedInAs', s.email ) : ( s.scope === 'ticket' ? t( 'signedInTicket' ) : '' );
			var tools = h( 'div', { class: 'stlc-tools' } );
			tools.appendChild( h( 'button', { type: 'button', class: 'stlc-button stlc-quiet', text: t( 'newRequest' ), on: { click: newRequest } } ) );
			if ( s.scope ) {
				tools.appendChild( h( 'button', { type: 'button', class: 'stlc-link', text: t( 'signOut' ), on: { click: function () {
					stop();
					request( 'DELETE', 'portal/session' ).then( function ( res ) {
						state.session = res.data;
						if ( res.data.signed_in ) {
							list();
						} else {
							signIn();
						}
					} );
				} } } ) );
			}
			return h( 'div', { class: 'stlc-head' }, [
				h( 'div', {}, [ h( 'h2', { class: 'stlc-title', tabindex: '-1', text: title } ), who ? h( 'p', { class: 'stlc-muted', text: who } ) : null ] ),
				tools
			] );
		}

		function signIn( notice ) {
			stop();
			remember( null );
			clear( mount );
			var id = uid( 'email' );
			var input = h( 'input', { type: 'email', id: id, autocomplete: 'email', 'aria-describedby': id + '-err' } );
			var err = h( 'p', { class: 'stlc-error', id: id + '-err', hidden: true } );
			var status = h( 'p', { class: 'stlc-notice', role: 'status', hidden: ! notice, text: notice || '' } );
			var button = h( 'button', { type: 'submit', class: 'stlc-button', text: t( 'sendLink' ) } );
			var form = h( 'form', { class: 'stlc-form', novalidate: true, on: { submit: function ( e ) {
				e.preventDefault();
				err.hidden = true;
				input.removeAttribute( 'aria-invalid' );
				var v = input.value.trim();
				if ( ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( v ) ) {
					err.textContent = t( 'emailInvalid' );
					err.hidden = false;
					input.setAttribute( 'aria-invalid', 'true' );
					input.focus();
					return;
				}
				button.disabled = true;
				request( 'POST', 'portal/request-link', { json: { email: v } } ).then( function ( res ) {
					button.disabled = false;
					if ( res.status !== 200 ) {
						throw res;
					}
					status.textContent = t( 'linkSent' );
					status.hidden = false;
				} ).catch( function ( res ) {
					button.disabled = false;
					err.textContent = message( res );
					err.hidden = false;
				} );
			} } }, [
				h( 'div', { class: 'stlc-field' }, [ h( 'label', { for: id, text: t( 'email' ) } ), input, err ] ),
				h( 'div', { class: 'stlc-actions' }, [ button ] )
			] );
			mount.appendChild( h( 'div', { class: 'stlc-head' }, [
				h( 'h2', { class: 'stlc-title', text: t( 'signInTitle' ) } ),
				h( 'div', { class: 'stlc-tools' }, [ h( 'button', { type: 'button', class: 'stlc-button stlc-quiet', text: t( 'newRequest' ), on: { click: newRequest } } ) ] )
			] ) );
			mount.appendChild( status );
			mount.appendChild( h( 'p', { text: t( 'signInBody' ) } ) );
			mount.appendChild( form );
		}

		function newRequest() {
			stop();
			remember( null );
			clear( mount );
			var back = h( 'button', { type: 'button', class: 'stlc-link', text: t( 'allRequests' ), on: { click: function () { start(); } } } );
			var holder = h( 'div' );
			mount.appendChild( h( 'p', {}, [ back ] ) );
			mount.appendChild( h( 'h2', { class: 'stlc-title', text: t( 'newRequest' ) } ) );
			mount.appendChild( holder );
			ticketForm( holder, function ( number ) {
				request( 'GET', 'portal/session' ).then( function ( res ) {
					state.session = res.data;
					showTicket( number );
				} );
			} );
		}

		function list() {
			stop();
			remember( null );
			clear( mount );
			mount.appendChild( header( t( 'myRequests' ) ) );
			var body = h( 'div', { class: 'stlc-muted', text: t( 'loading' ) } );
			mount.appendChild( body );
			request( 'GET', 'portal/tickets' ).then( function ( res ) {
				var items = ( res.data && res.data.items ) || [];
				if ( ! res.data.signed_in ) {
					signIn();
					return;
				}
				if ( ! items.length ) {
					body.textContent = t( 'noRequests' );
					return;
				}
				var ul = h( 'ul', { class: 'stlc-list' } );
				items.forEach( function ( tk ) {
					ul.appendChild( h( 'li', {}, [
						h( 'button', { type: 'button', class: 'stlc-row', on: { click: function () { showTicket( tk.number ); } } }, [
							h( 'span', { class: 'stlc-row-subject', text: tk.subject } ),
							h( 'span', { class: 'stlc-status stlc-status-' + tk.status, text: tk.status_label } ),
							h( 'span', { class: 'stlc-row-meta' }, [ h( 'span', { text: tk.number } ), h( 'span', { text: t( 'updated', dateLabel( tk.last_activity ) ) } ) ] )
						] )
					] ) );
				} );
				body.replaceWith( ul );
			} ).catch( function () { body.textContent = t( 'error' ); } );
		}

		function showTicket( number ) {
			stop();
			remember( number );
			state.number = number;
			state.lastId = 0;
			clear( mount );
			var top = h( 'p', {}, [ h( 'button', { type: 'button', class: 'stlc-link', text: t( 'allRequests' ), on: { click: list } } ) ] );
			var head = h( 'div' );
			var thread = h( 'ol', { class: 'stlc-thread', 'aria-live': 'polite' } );
			var foot = h( 'div' );
			mount.appendChild( top );
			mount.appendChild( head );
			mount.appendChild( thread );
			mount.appendChild( foot );

			function paintHead( tk ) {
				clear( head );
				head.appendChild( h( 'div', { class: 'stlc-head' }, [
					h( 'div', {}, [
						h( 'h2', { class: 'stlc-title', tabindex: '-1', text: tk.subject } ),
						h( 'p', { class: 'stlc-meta' }, [
							h( 'span', { class: 'stlc-status stlc-status-' + tk.status, text: tk.status_label } ),
							h( 'span', { text: tk.number } ),
							h( 'span', { text: t( 'opened', dateLabel( tk.created_at ) ) } )
						] )
					] )
				] ) );
				if ( tk.fields && tk.fields.length ) {
					head.appendChild( h( 'details', { class: 'stlc-details' }, [
						h( 'summary', { text: t( 'details' ) } ),
						h( 'dl', {}, tk.fields.reduce( function ( acc, f ) {
							acc.push( h( 'dt', { text: f.label } ) );
							acc.push( h( 'dd', { text: Array.isArray( f.value ) ? f.value.join( ', ' ) : ( f.value === true ? '✓' : String( f.value ) ) } ) );
							return acc;
						}, [] ) )
					] ) );
				}
			}

			function paintFoot( tk ) {
				clear( foot );
				if ( ! tk.can_reply ) {
					foot.appendChild( h( 'p', { class: 'stlc-notice', text: t( 'closedHint', tk.number ) } ) );
					return;
				}
				var id = uid( 'reply' );
				var area = h( 'textarea', { id: id, rows: '5' } );
				var err = h( 'p', { class: 'stlc-error', role: 'alert', hidden: true } );
				var picker = filePicker();
				var progress = h( 'p', { class: 'stlc-muted', role: 'status' } );
				var button = h( 'button', { type: 'submit', class: 'stlc-button', text: t( 'sendReply' ) } );
				foot.appendChild( h( 'form', { class: 'stlc-form stlc-reply', novalidate: true, on: { submit: function ( e ) {
					e.preventDefault();
					err.hidden = true;
					var files = picker.files();
					if ( ! area.value.trim() && ! files.length ) {
						err.textContent = t( 'required' );
						err.hidden = false;
						area.focus();
						return;
					}
					var fd = new FormData();
					fd.append( 'body', area.value );
					fd.append( 'client_ref', uuid().replace( /-/g, '' ) );
					files.forEach( function ( f ) { fd.append( 'files[]', f, f.name ); } );
					button.disabled = true;
					request( 'POST', 'portal/tickets/' + encodeURIComponent( number ) + '/replies', {
						form: fd,
						onProgress: files.length ? function ( pct ) { progress.textContent = t( 'uploading', pct ); } : null
					} ).then( function ( res ) {
						button.disabled = false;
						progress.textContent = '';
						if ( res.status !== 201 && res.status !== 200 ) {
							throw res;
						}
						area.value = '';
						picker.reset();
						paintHead( res.data.ticket );
						paintFoot( res.data.ticket );
						poll( 0 );
					} ).catch( function ( res ) {
						button.disabled = false;
						progress.textContent = '';
						err.textContent = message( res );
						err.hidden = false;
					} );
				} } }, [
					tk.reply_reopens ? h( 'p', { class: 'stlc-notice', text: t( 'reopenHint' ) } ) : null,
					h( 'div', { class: 'stlc-field' }, [ h( 'label', { for: id, text: t( 'reply' ) } ), area ] ),
					picker.el,
					err,
					h( 'div', { class: 'stlc-actions' }, [ button, progress ] )
				] ) );
			}

			function entry( r ) {
				if ( r.type === 'event' ) {
					var ev = r.event || {};
					var text = ev.type === 'reopened' ? t( 'reopened' ) : ( ev.to_label ? t( 'statusChanged', ev.to_label ) : '' );
					return text ? h( 'li', { class: 'stlc-event', text: text } ) : null;
				}
				var mine = r.author && r.author.type === 'customer';
				var files = ( r.attachments || [] ).map( function ( a ) {
					return h( 'li', {}, [ h( 'a', { href: a.url, target: '_blank', rel: 'noopener' }, [
						a.is_image ? h( 'img', { src: a.url, alt: a.name, loading: 'lazy' } ) : a.name
					] ) ] );
				} );
				var body = h( 'div', { class: 'stlc-body' } );
				if ( r.body ) {
					body.appendChild( linkify( r.body ) );
				}
				return h( 'li', { class: 'stlc-entry' + ( mine ? ' stlc-mine' : '' ) }, [
					h( 'p', { class: 'stlc-entry-head' }, [
						h( 'strong', { text: mine ? t( 'you' ) : ( ( r.author && r.author.name ) || t( 'support' ) ) } ),
						h( 'span', { class: 'stlc-muted', text: dateLabel( r.created_at ) } )
					] ),
					body,
					files.length ? h( 'ul', { class: 'stlc-files' }, files ) : null
				] );
			}

			function poll( delay ) {
				stop();
				state.timer = window.setTimeout( function () {
					if ( document.hidden ) {
						poll( 5000 );
						return;
					}
					var query = state.lastId ? { after_id: state.lastId, limit: 100 } : { limit: 100 };
					request( 'GET', 'portal/tickets/' + encodeURIComponent( number ) + '/replies', { query: query } ).then( function ( res ) {
						if ( res.status === 404 ) {
							clear( mount );
							mount.appendChild( h( 'p', { class: 'stlc-notice', text: t( 'notFound' ) } ) );
							mount.appendChild( h( 'p', {}, [ h( 'button', { type: 'button', class: 'stlc-button', text: t( 'sendLink' ), on: { click: function () { signIn(); } } } ) ] ) );
							return;
						}
						var first = ! state.lastId;
						var seen = {};
						Array.prototype.forEach.call( thread.children, function ( li ) { seen[ li.dataset.id ] = true; } );
						( res.data.replies || [] ).forEach( function ( r ) {
							if ( seen[ r.id ] ) {
								return;
							}
							var li = entry( r );
							if ( li ) {
								li.dataset.id = String( r.id );
								thread.appendChild( li );
							}
							state.lastId = Math.max( state.lastId, r.id );
						} );
						if ( res.data.ticket ) {
							var before = foot.dataset.status;
							paintHead( res.data.ticket );
							if ( first || before !== res.data.ticket.status ) {
								foot.dataset.status = res.data.ticket.status;
								paintFoot( res.data.ticket );
							}
						}
						if ( first ) {
							var title = head.querySelector( '.stlc-title' );
							if ( title ) {
								title.focus();
							}
						}
						poll( 30000 );
					} ).catch( function () { poll( 60000 ); } );
				}, delay );
			}

			state.poll = poll;
			poll( 0 );
		}

		// A sign-in link pasted into a tab that already shows the portal.
		window.addEventListener( 'hashchange', function () {
			if ( /(?:^|[#&])access=/.test( location.hash ) ) {
				start();
			}
		} );

		// Catch up when the customer returns to the tab, without touching a draft reply.
		document.addEventListener( 'visibilitychange', function () {
			if ( ! document.hidden && state.poll && mount.querySelector( '.stlc-thread' ) ) {
				state.poll( 0 );
			}
		} );

		start();
	}

	/* Boot -------------------------------------------------------------- */

	function boot() {
		Array.prototype.forEach.call( document.querySelectorAll( '.stlc-support[data-stlc]' ), function ( mount ) {
			if ( mount.dataset.ready ) {
				return;
			}
			mount.dataset.ready = '1';
			if ( mount.dataset.stlc === 'ticket-form' ) {
				ticketForm( mount, null );
			} else if ( mount.dataset.stlc === 'portal' ) {
				portal( mount );
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
}() );
