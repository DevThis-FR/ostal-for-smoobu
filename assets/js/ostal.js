/**
 * Ostal for Smoobu — front-end widgets (availability calendar, quote, booking form).
 * Vanilla JavaScript, no dependency.
 */
( function () {
	'use strict';

	var C = window.ostalConfig || {};
	var T = C.i18n || {};
	var LOCALE = C.locale || document.documentElement.lang || 'en';
	var DAY = 86400000;

	/* ---------- Date helpers (all dates are UTC midnights) ---------- */

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}
	function ymd( d ) {
		return d.getUTCFullYear() + '-' + pad( d.getUTCMonth() + 1 ) + '-' + pad( d.getUTCDate() );
	}
	function parse( s ) {
		if ( ! s || ! /^\d{4}-\d{2}-\d{2}$/.test( s ) ) {
			return null;
		}
		var p = s.split( '-' );
		var d = new Date( Date.UTC( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ] ) );
		return ymd( d ) === s ? d : null;
	}
	function addDays( s, n ) {
		return ymd( new Date( parse( s ).getTime() + n * DAY ) );
	}
	function monthStart( s ) {
		return s.slice( 0, 8 ) + '01';
	}
	function addMonths( s, n ) {
		var d = parse( monthStart( s ) );
		return ymd( new Date( Date.UTC( d.getUTCFullYear(), d.getUTCMonth() + n, 1 ) ) );
	}
	function monthEnd( s ) {
		return addDays( addMonths( s, 1 ), -1 );
	}
	function nightsBetween( a, b ) {
		return Math.round( ( parse( b ) - parse( a ) ) / DAY );
	}
	function localToday() {
		var n = new Date();
		return n.getFullYear() + '-' + pad( n.getMonth() + 1 ) + '-' + pad( n.getDate() );
	}
	var TODAY = ( C.today && C.today > localToday() ) ? C.today : localToday();

	function safeFormat( opts ) {
		try {
			return new Intl.DateTimeFormat( LOCALE, Object.assign( { timeZone: 'UTC' }, opts ) );
		} catch ( e ) {
			return new Intl.DateTimeFormat( 'en', Object.assign( { timeZone: 'UTC' }, opts ) );
		}
	}
	var fmtMonth = safeFormat( { month: 'long', year: 'numeric' } );
	var fmtWeekday = safeFormat( { weekday: 'short' } );
	var fmtLong = safeFormat( { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } );
	var fmtShort = safeFormat( { weekday: 'short', day: 'numeric', month: 'short' } );

	function money( amount, currency ) {
		try {
			return new Intl.NumberFormat( LOCALE, { style: 'currency', currency: currency || 'EUR', maximumFractionDigits: 0 } ).format( amount );
		} catch ( e ) {
			return Math.round( amount ) + ' ' + ( currency || '' );
		}
	}
	function sprintf( str, n ) {
		return String( str || '' ).replace( /%d|%s/, n );
	}
	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		if ( attrs ) {
			Object.keys( attrs ).forEach( function ( k ) {
				if ( k === 'text' ) {
					node.textContent = attrs[ k ];
				} else if ( k === 'className' ) {
					node.className = attrs[ k ];
				} else if ( attrs[ k ] !== null && attrs[ k ] !== undefined && attrs[ k ] !== false ) {
					node.setAttribute( k, attrs[ k ] === true ? '' : attrs[ k ] );
				}
			} );
		}
		( children || [] ).forEach( function ( c ) {
			if ( c ) {
				node.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return node;
	}

	/* ---------- REST ---------- */

	function api( path, options ) {
		options = options || {};
		var init = { method: options.method || 'GET', headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: options.cache || 'default' };
		if ( options.body ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( options.body );
		}
		// The REST base may already contain a query string (?rest_route=…) with plain permalinks.
		var url = ( C.rest || '/wp-json/ostal/v1/' ) + path;
		var query = Object.assign( {}, options.query || {} );
		if ( path !== 'availability' ) {
			// Server messages in the page language (cacheable availability calls excluded).
			query.locale = ( LOCALE || '' ).replace( '-', '_' );
		}
		var qs = new URLSearchParams( query ).toString();
		if ( qs ) {
			url += ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + qs;
		}
		return fetch( url, init ).then( function ( r ) {
			return r.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( ! r.ok ) {
					var err = new Error( ( data && data.message ) || T.genericError );
					err.data = data && data.data ? data.data : {};
					err.status = r.status;
					throw err;
				}
				return data;
			} );
		} );
	}

	/* ---------- Proof of work (ALTCHA-style) ---------- */

	function hex( buffer ) {
		var b = new Uint8Array( buffer );
		var s = '';
		for ( var i = 0; i < b.length; i++ ) {
			s += ( b[ i ] < 16 ? '0' : '' ) + b[ i ].toString( 16 );
		}
		return s;
	}

	// Compact synchronous SHA-256, used only where crypto.subtle is unavailable (non-HTTPS).
	function sha256Sync( ascii ) {
		function rr( v, a ) {
			return ( v >>> a ) | ( v << ( 32 - a ) );
		}
		var k = [], h = [], i, j, w, result = '', words = [], bitLen = ascii.length * 8, primes = 0, cand = 2;
		while ( primes < 64 ) {
			var isP = true;
			for ( j = 2; j * j <= cand; j++ ) {
				if ( cand % j === 0 ) {
					isP = false;
					break;
				}
			}
			if ( isP ) {
				if ( primes < 8 ) {
					h[ primes ] = ( Math.pow( cand, 0.5 ) * 4294967296 ) | 0;
				}
				k[ primes++ ] = ( Math.pow( cand, 1 / 3 ) * 4294967296 ) | 0;
			}
			cand++;
		}
		ascii += '\x80';
		while ( ascii.length % 64 - 56 ) {
			ascii += '\x00';
		}
		for ( i = 0; i < ascii.length; i++ ) {
			words[ i >> 2 ] |= ascii.charCodeAt( i ) << ( ( 3 - i ) % 4 ) * 8;
		}
		words[ words.length ] = ( bitLen / 4294967296 ) | 0;
		words[ words.length ] = bitLen;
		for ( j = 0; j < words.length; ) {
			w = words.slice( j, j += 16 );
			var old = h.slice( 0 );
			for ( i = 0; i < 64; i++ ) {
				var w15 = w[ i - 15 ], w2 = w[ i - 2 ];
				var a = h[ 0 ], e = h[ 4 ];
				var t1 = h[ 7 ] + ( rr( e, 6 ) ^ rr( e, 11 ) ^ rr( e, 25 ) ) + ( ( e & h[ 5 ] ) ^ ( ~e & h[ 6 ] ) ) + k[ i ] +
					( w[ i ] = i < 16 ? w[ i ] : ( w[ i - 16 ] + ( rr( w15, 7 ) ^ rr( w15, 18 ) ^ ( w15 >>> 3 ) ) + w[ i - 7 ] + ( rr( w2, 17 ) ^ rr( w2, 19 ) ^ ( w2 >>> 10 ) ) ) | 0 );
				var t2 = ( rr( a, 2 ) ^ rr( a, 13 ) ^ rr( a, 22 ) ) + ( ( a & h[ 1 ] ) ^ ( a & h[ 2 ] ) ^ ( h[ 1 ] & h[ 2 ] ) );
				h = [ ( t1 + t2 ) | 0 ].concat( h );
				h[ 4 ] = ( h[ 4 ] + t1 ) | 0;
				h.length = 8;
			}
			for ( i = 0; i < 8; i++ ) {
				h[ i ] = ( h[ i ] + old[ i ] ) | 0;
			}
		}
		for ( i = 0; i < 8; i++ ) {
			for ( j = 3; j + 1; j-- ) {
				var b = ( h[ i ] >> ( j * 8 ) ) & 255;
				result += ( b < 16 ? '0' : '' ) + b.toString( 16 );
			}
		}
		return result;
	}

	function solveChallenge( ch ) {
		var subtle = window.crypto && window.crypto.subtle;
		var max = ch.maxnumber || 100000;
		if ( ! subtle || ! window.TextEncoder ) {
			return new Promise( function ( resolve ) {
				for ( var n = 0; n <= max; n++ ) {
					if ( sha256Sync( ch.salt + n ) === ch.challenge ) {
						return resolve( n );
					}
				}
				resolve( null );
			} );
		}
		var enc = new TextEncoder();
		var batch = 500;
		function run( start ) {
			if ( start > max ) {
				return Promise.resolve( null );
			}
			var jobs = [];
			for ( var n = start; n < start + batch && n <= max; n++ ) {
				jobs.push( subtle.digest( 'SHA-256', enc.encode( ch.salt + n ) ) );
			}
			return Promise.all( jobs ).then( function ( hashes ) {
				for ( var i = 0; i < hashes.length; i++ ) {
					if ( hex( hashes[ i ] ) === ch.challenge ) {
						return start + i;
					}
				}
				return run( start + batch );
			} );
		}
		return run( 0 );
	}

	/* ---------- Calendar ---------- */

	function Calendar( root, cfg, options ) {
		this.root = root;
		this.cfg = cfg;
		this.selectable = !! options.selectable;
		this.onSelect = options.onSelect || function () {};
		this.days = {};
		this.loaded = {};
		this.arrival = null;
		this.departure = null;
		this.hover = null;
		this.view = monthStart( TODAY );
		this.focusDate = null;
		this.error = false;
		var self = this;
		this.root.addEventListener( 'click', function ( e ) {
			self.handleClick( e );
		} );
		this.root.addEventListener( 'keydown', function ( e ) {
			self.handleKey( e );
		} );
		this.root.addEventListener( 'mouseover', function ( e ) {
			var b = e.target.closest ? e.target.closest( '[data-date]' ) : null;
			if ( self.selectable && self.arrival && ! self.departure && b ) {
				self.hover = b.getAttribute( 'data-date' );
				self.paintRange();
			}
		} );
		var resizeTimer;
		window.addEventListener( 'resize', function () {
			clearTimeout( resizeTimer );
			resizeTimer = setTimeout( function () {
				var n = self.visibleMonths();
				if ( n !== self.lastCount ) {
					self.render();
				}
			}, 150 );
		} );
	}

	Calendar.prototype.visibleMonths = function () {
		var w = this.root.clientWidth || 600;
		var fit = Math.max( 1, Math.floor( ( w + 16 ) / 296 ) );
		return Math.max( 1, Math.min( this.cfg.months || 2, fit ) );
	};

	Calendar.prototype.avail = function ( d ) {
		var row = this.days[ d ];
		return !! ( row && row[ 0 ] === 1 && d >= TODAY );
	};

	Calendar.prototype.known = function ( d ) {
		return Object.prototype.hasOwnProperty.call( this.days, d );
	};

	Calendar.prototype.ensure = function ( fromMonth, count ) {
		var self = this;
		var start = monthStart( fromMonth );
		var end = monthEnd( addMonths( start, count + 2 ) );
		var needed = false;
		for ( var m = start; m <= end; m = addMonths( m, 1 ) ) {
			if ( ! this.loaded[ m ] ) {
				needed = true;
			}
		}
		if ( ! needed ) {
			return Promise.resolve();
		}
		var key = start + '|' + end;
		this.pending = this.pending || {};
		if ( this.pending[ key ] ) {
			return this.pending[ key ];
		}
		var cache = this.forceReload ? 'reload' : 'default';
		this.forceReload = false;
		var request = api( 'availability', { query: { apartment: this.cfg.apartment, start: start, end: end }, cache: cache } ).then( function ( data ) {
			Object.keys( data.days || {} ).forEach( function ( d ) {
				self.days[ d ] = data.days[ d ];
			} );
			if ( data.currency ) {
				self.cfg.currency = data.currency;
			}
			for ( var m2 = start; m2 <= end; m2 = addMonths( m2, 1 ) ) {
				self.loaded[ m2 ] = true;
			}
			self.error = false;
		} ).catch( function () {
			self.error = true;
		} ).then( function () {
			delete self.pending[ key ];
		} );
		this.pending[ key ] = request;
		return request;
	};

	Calendar.prototype.load = function () {
		var self = this;
		var count = this.visibleMonths();
		return this.ensure( this.view, count ).then( function () {
			self.render();
		} );
	};

	Calendar.prototype.go = function ( delta ) {
		var next = addMonths( this.view, delta );
		if ( next < monthStart( TODAY ) ) {
			return;
		}
		this.view = next;
		var self = this;
		this.render();
		this.ensure( this.view, this.visibleMonths() ).then( function () {
			self.render();
		} );
	};

	// The latest valid departure for the current arrival (first unavailable night).
	Calendar.prototype.maxDeparture = function () {
		if ( ! this.arrival ) {
			return null;
		}
		var max = C.maxNights > 0 ? C.maxNights : 365;
		var d = this.arrival;
		for ( var i = 0; i < max; i++ ) {
			if ( ! this.avail( d ) ) {
				return d;
			}
			d = addDays( d, 1 );
		}
		return d;
	};

	Calendar.prototype.minStay = function () {
		var row = this.arrival ? this.days[ this.arrival ] : null;
		return row && row[ 2 ] ? row[ 2 ] : 1;
	};

	Calendar.prototype.dayState = function ( d ) {
		if ( d < TODAY ) {
			return 'past';
		}
		if ( ! this.known( d ) ) {
			return 'unknown';
		}
		var a = this.avail( d );
		var prev = addDays( d, -1 );
		var p = prev >= TODAY ? this.avail( prev ) : false;
		if ( a && ( p || prev < TODAY ) ) {
			return 'free';
		}
		if ( a ) {
			return 'checkin';
		}
		return p ? 'checkout' : 'busy';
	};

	Calendar.prototype.canClick = function ( d, state ) {
		if ( ! this.selectable || state === 'past' || state === 'unknown' ) {
			return false;
		}
		if ( this.arrival && ! this.departure && d > this.arrival ) {
			var max = this.maxDeparture();
			var minD = addDays( this.arrival, this.minStay() );
			if ( d <= max && d >= minD ) {
				return true;
			}
		}
		return state === 'free' || state === 'checkin';
	};

	Calendar.prototype.label = function ( d, state ) {
		var parts = [ fmtLong.format( parse( d ) ) ];
		var map = { free: T.available, checkin: T.checkinOnly, checkout: T.checkoutOnly, busy: T.unavailable, past: T.unavailable };
		if ( map[ state ] ) {
			parts.push( map[ state ] );
		}
		var row = this.days[ d ];
		if ( this.cfg.prices && row && row[ 1 ] && this.avail( d ) ) {
			parts.push( money( row[ 1 ], this.cfg.currency ) + ' ' + ( T.perNight || '' ) );
		}
		return parts.join( ', ' );
	};

	Calendar.prototype.render = function () {
		var self = this;
		var count = this.visibleMonths();
		this.lastCount = count;
		var hadFocus = this.root.contains( document.activeElement );
		this.root.innerHTML = '';

		if ( this.error && ! Object.keys( this.days ).length ) {
			this.root.appendChild( el( 'p', { className: 'ostal-load-error', text: T.loadError } ) );
			return;
		}

		var nav = el( 'div', { className: 'ostal-cal-nav' }, [
			el( 'button', { type: 'button', className: 'ostal-cal-prev', 'aria-label': T.prevMonth, 'data-nav': '-1', disabled: this.view <= monthStart( TODAY ) }, [ '‹' ] ),
			el( 'button', { type: 'button', className: 'ostal-cal-next', 'aria-label': T.nextMonth, 'data-nav': '1' }, [ '›' ] ),
		] );
		this.root.appendChild( nav );

		var months = el( 'div', { className: 'ostal-cal-months', style: '--ostal-cols:' + count } );
		var weekStart = parseInt( C.weekStart, 10 ) || 0;
		var focusTarget = this.focusDate || this.arrival || null;
		var firstFocusable = null;

		for ( var mi = 0; mi < count; mi++ ) {
			var m = addMonths( this.view, mi );
			var first = parse( m );
			var table = el( 'table', { className: 'ostal-cal-month', role: 'grid', 'aria-label': fmtMonth.format( first ) } );
			table.appendChild( el( 'caption', { text: fmtMonth.format( first ) } ) );
			var thead = el( 'thead' );
			var hr = el( 'tr' );
			for ( var w = 0; w < 7; w++ ) {
				var wd = new Date( Date.UTC( 2024, 0, 7 + ( ( weekStart + w ) % 7 ) ) ); // 2024-01-07 is a Sunday.
				hr.appendChild( el( 'th', { scope: 'col', abbr: wd.toISOString().slice( 0, 10 ), text: fmtWeekday.format( wd ) } ) );
			}
			thead.appendChild( hr );
			table.appendChild( thead );
			var tbody = el( 'tbody' );
			var offset = ( first.getUTCDay() - weekStart + 7 ) % 7;
			var last = monthEnd( m );
			var cursor = addDays( m, -offset );
			while ( cursor <= last || ( parse( cursor ).getUTCDay() !== weekStart ) ) {
				var tr = el( 'tr' );
				for ( var c = 0; c < 7; c++ ) {
					var td = el( 'td', { role: 'gridcell' } );
					if ( cursor.slice( 0, 7 ) === m.slice( 0, 7 ) ) {
						var state = this.dayState( cursor );
						var clickable = this.canClick( cursor, state );
						var row = this.days[ cursor ];
						var price = ( this.cfg.prices && row && row[ 1 ] && this.avail( cursor ) ) ? money( row[ 1 ], this.cfg.currency ) : '';
						var btn = el( this.selectable ? 'button' : 'span', {
							type: this.selectable ? 'button' : null,
							className: 'ostal-day is-' + state,
							'data-date': cursor,
							'aria-label': this.label( cursor, state ),
							'aria-disabled': this.selectable && ! clickable ? 'true' : null,
							tabindex: this.selectable ? '-1' : null,
						}, [ el( 'span', { className: 'ostal-day-num', 'aria-hidden': 'true', text: String( parse( cursor ).getUTCDate() ) } ), price ? el( 'span', { className: 'ostal-day-price', 'aria-hidden': 'true', text: price } ) : null ] );
						if ( this.selectable && clickable && ! firstFocusable ) {
							firstFocusable = btn;
						}
						if ( focusTarget === cursor ) {
							btn.setAttribute( 'tabindex', '0' );
						}
						td.appendChild( btn );
					}
					tr.appendChild( td );
					cursor = addDays( cursor, 1 );
				}
				tbody.appendChild( tr );
				if ( cursor > last && parse( cursor ).getUTCDay() === weekStart ) {
					break;
				}
			}
			table.appendChild( tbody );
			months.appendChild( table );
		}
		this.root.appendChild( months );
		if ( C.legend !== false ) {
			this.root.appendChild( this.legend() );
		}

		if ( this.selectable ) {
			var hint = ! this.arrival ? T.chooseArrival : ( ! this.departure ? T.chooseDepart : '' );
			var info = el( 'div', { className: 'ostal-cal-footer' }, [
				el( 'p', { className: 'ostal-cal-hint', text: hint } ),
				( this.arrival && ! this.departure && this.minStay() > 1 ) ? el( 'p', { className: 'ostal-cal-minstay', text: sprintf( T.minStay, this.minStay() ) } ) : null,
				( this.arrival ) ? el( 'button', { type: 'button', className: 'ostal-cal-clear', 'data-clear': '1', text: T.clear } ) : null,
			] );
			this.root.appendChild( info );
			if ( ! this.root.querySelector( '[tabindex="0"]' ) && firstFocusable ) {
				firstFocusable.setAttribute( 'tabindex', '0' );
			}
		}
		this.paintRange();
		if ( hadFocus ) {
			var f = this.root.querySelector( '[tabindex="0"]' );
			if ( f ) {
				f.focus();
			}
		}
	};

	// Key to the day styles: mini day cells drawn with the same colours as the calendar.
	Calendar.prototype.legend = function () {
		var days = this.days;
		// Mention prices only when some day actually shows one (Smoobu may have none yet).
		var priced = this.cfg.prices && Object.keys( days ).some( function ( k ) {
			return days[ k ] && days[ k ][ 1 ] > 0;
		} );
		var items = [
			[ 'free', priced ? T.legendFreePrice : T.legendFree ],
			[ 'busy', T.legendBusy ],
			[ 'checkin', T.legendCheckin ],
			[ 'checkout', T.legendCheckout ],
		];
		if ( this.selectable ) {
			items.push( [ 'selected', T.legendSelected ] );
		}
		var list = el( 'ul', { className: 'ostal-legend', 'aria-label': T.legend } );
		items.forEach( function ( item ) {
			if ( ! item[ 1 ] ) {
				return;
			}
			list.appendChild( el( 'li', {}, [
				el( 'span', { className: 'ostal-swatch ostal-swatch-' + item[ 0 ], 'aria-hidden': 'true' }, [ el( 'span', { text: '12' } ) ] ),
				el( 'span', { className: 'ostal-legend-label', text: item[ 1 ] } ),
			] ) );
		} );
		return list;
	};

	Calendar.prototype.paintRange = function () {
		var self = this;
		var end = this.departure || ( this.arrival && this.hover && this.hover > this.arrival && this.hover <= ( this.maxDeparture() || this.hover ) ? this.hover : null );
		this.root.classList.toggle( 'is-previewing', ! this.departure && !! end );
		this.root.querySelectorAll( '[data-date]' ).forEach( function ( b ) {
			var d = b.getAttribute( 'data-date' );
			b.classList.toggle( 'is-start', d === self.arrival );
			b.classList.toggle( 'is-end', !! end && d === end );
			b.classList.toggle( 'is-in-range', !! ( self.arrival && end && d > self.arrival && d < end ) );
			if ( b.tagName === 'BUTTON' ) {
				var sel = d === self.arrival || d === self.departure;
				b.setAttribute( 'aria-pressed', sel ? 'true' : 'false' );
			}
		} );
	};

	Calendar.prototype.handleClick = function ( e ) {
		var nav = e.target.closest( '[data-nav]' );
		if ( nav ) {
			this.go( parseInt( nav.getAttribute( 'data-nav' ), 10 ) );
			return;
		}
		if ( e.target.closest( '[data-clear]' ) ) {
			this.setRange( null, null, true );
			return;
		}
		var b = e.target.closest( 'button[data-date]' );
		if ( ! b || ! this.selectable || b.getAttribute( 'aria-disabled' ) === 'true' ) {
			return;
		}
		this.pick( b.getAttribute( 'data-date' ) );
	};

	Calendar.prototype.pick = function ( d ) {
		var state = this.dayState( d );
		this.focusDate = d;
		if ( this.arrival && ! this.departure && d > this.arrival && this.canClick( d, state ) ) {
			this.setRange( this.arrival, d, true );
		} else if ( state === 'free' || state === 'checkin' ) {
			this.setRange( d, null, true );
		}
	};

	Calendar.prototype.setRange = function ( a, b, notify ) {
		this.arrival = a;
		this.departure = b;
		this.hover = null;
		this.render();
		if ( notify ) {
			this.onSelect( a, b );
		}
	};

	Calendar.prototype.isValidRange = function ( a, b ) {
		if ( ! a || ! b || b <= a || a < TODAY ) {
			return false;
		}
		for ( var d = a; d < b; d = addDays( d, 1 ) ) {
			if ( this.known( d ) && ! this.avail( d ) ) {
				return false;
			}
		}
		return true;
	};

	Calendar.prototype.handleKey = function ( e ) {
		var b = e.target.closest ? e.target.closest( 'button[data-date]' ) : null;
		if ( ! b ) {
			return;
		}
		var map = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
		var d = b.getAttribute( 'data-date' );
		var target = null;
		if ( map[ e.key ] !== undefined ) {
			target = addDays( d, map[ e.key ] );
		} else if ( e.key === 'PageUp' ) {
			target = addMonths( d, -1 );
		} else if ( e.key === 'PageDown' ) {
			target = addMonths( d, 1 );
		} else {
			return;
		}
		e.preventDefault();
		if ( target < TODAY ) {
			target = TODAY;
		}
		this.focusDate = target;
		var lastVisible = monthEnd( addMonths( this.view, this.lastCount - 1 ) );
		if ( target < this.view ) {
			this.go( -1 );
		} else if ( target > lastVisible ) {
			this.go( 1 );
		} else {
			this.root.querySelectorAll( 'button[data-date]' ).forEach( function ( x ) {
				x.setAttribute( 'tabindex', x.getAttribute( 'data-date' ) === target ? '0' : '-1' );
			} );
		}
		var next = this.root.querySelector( 'button[data-date="' + target + '"]' );
		if ( next ) {
			next.setAttribute( 'tabindex', '0' );
			next.focus();
		}
	};

	/* ---------- Booking widget ---------- */

	function Booking( root, cfg ) {
		var self = this;
		this.root = root;
		this.cfg = cfg;
		this.q = function ( sel ) {
			return root.querySelector( sel );
		};
		this.form = this.q( '[data-ostal-form]' );
		this.quoteBox = this.q( '[data-ostal-quote]' );
		this.errorBox = this.q( '[data-ostal-error]' );
		this.statusBox = this.q( '.ostal-status' );
		this.inArrival = this.q( '[data-ostal-arrival]' );
		this.inDeparture = this.q( '[data-ostal-departure]' );
		this.inAdults = this.q( '[data-ostal-adults]' );
		this.inChildren = this.q( '[data-ostal-children]' );
		this.quote = null;
		this.quoteSeq = 0;

		this.calendar = new Calendar( this.q( '[data-ostal-calendar]' ), cfg, {
			selectable: true,
			onSelect: function ( a, b ) {
				self.syncInputs( a, b );
				self.requestQuote();
			},
		} );

		[ this.inArrival, this.inDeparture ].forEach( function ( input ) {
			if ( input ) {
				input.min = TODAY;
				input.addEventListener( 'change', function () {
					self.fromInputs();
				} );
			}
		} );
		[ this.inAdults, this.inChildren ].forEach( function ( input ) {
			if ( input ) {
				input.addEventListener( 'change', function () {
					self.requestQuote();
				} );
			}
		} );
		this.root.addEventListener( 'change', function ( e ) {
			if ( e.target.matches && e.target.matches( '[data-ostal-extra]' ) ) {
				self.requestQuote();
			}
		} );
		if ( this.form ) {
			this.form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();
				self.submit();
			} );
		}

		this.prefill();
		this.calendar.load();
		this.checkReturn();
	}

	Booking.prototype.prefill = function () {
		var p = new URLSearchParams( window.location.search );
		var a = parse( p.get( 'arrival' ) || '' ) ? p.get( 'arrival' ) : null;
		var d = parse( p.get( 'departure' ) || '' ) ? p.get( 'departure' ) : null;
		var adults = parseInt( p.get( 'adults' ) || '', 10 );
		var children = parseInt( p.get( 'children' ) || '', 10 );
		if ( this.inAdults && adults > 0 && this.inAdults.querySelector( 'option[value="' + adults + '"]' ) ) {
			this.inAdults.value = String( adults );
		}
		if ( this.inChildren && children >= 0 && this.inChildren.querySelector( 'option[value="' + children + '"]' ) ) {
			this.inChildren.value = String( children );
		}
		if ( a && a >= TODAY ) {
			this.calendar.view = monthStart( a );
			this.calendar.arrival = a;
			this.calendar.departure = d && d > a ? d : null;
			this.syncInputs( a, this.calendar.departure );
			if ( this.calendar.departure ) {
				this.requestQuote();
			}
		}
	};

	Booking.prototype.syncInputs = function ( a, b ) {
		if ( this.inArrival ) {
			this.inArrival.value = a || '';
		}
		if ( this.inDeparture ) {
			this.inDeparture.value = b || '';
			this.inDeparture.min = a ? addDays( a, 1 ) : TODAY;
		}
	};

	Booking.prototype.fromInputs = function () {
		var a = this.inArrival && parse( this.inArrival.value ) ? this.inArrival.value : null;
		var b = this.inDeparture && parse( this.inDeparture.value ) ? this.inDeparture.value : null;
		if ( a && b && b <= a ) {
			b = null;
		}
		if ( a ) {
			this.calendar.view = monthStart( a );
		}
		var self = this;
		this.calendar.ensure( this.calendar.view, this.calendar.visibleMonths() ).then( function () {
			self.calendar.setRange( a, b, false );
			self.syncInputs( a, b );
			self.requestQuote();
		} );
	};

	Booking.prototype.guests = function () {
		return {
			adults: this.inAdults ? parseInt( this.inAdults.value, 10 ) || 1 : 1,
			children: this.inChildren ? parseInt( this.inChildren.value, 10 ) || 0 : 0,
		};
	};

	// Fields added by add-ons (extras, discount code…), marked with data-ostal-extra.
	Booking.prototype.extraFields = function () {
		var extra = {};
		this.root.querySelectorAll( '[data-ostal-extra]' ).forEach( function ( input ) {
			var name = input.getAttribute( 'name' );
			if ( ! name || ( ( input.type === 'checkbox' || input.type === 'radio' ) && ! input.checked ) ) {
				return;
			}
			if ( /\[\]$/.test( name ) ) {
				var key = name.slice( 0, -2 );
				extra[ key ] = extra[ key ] || [];
				extra[ key ].push( input.value );
			} else {
				extra[ name ] = input.value;
			}
		} );
		return extra;
	};

	Booking.prototype.showQuoteMessage = function ( text, cls ) {
		this.quoteBox.innerHTML = '';
		this.quoteBox.appendChild( el( 'p', { className: cls || 'ostal-hint', text: text } ) );
	};

	Booking.prototype.requestQuote = function () {
		var self = this;
		var a = this.calendar.arrival;
		var b = this.calendar.departure;
		this.quote = null;
		if ( ! a || ! b ) {
			this.form.hidden = true;
			this.showQuoteMessage( a ? T.chooseDepart : T.chooseArrival );
			return;
		}
		if ( C.maxNights > 0 && nightsBetween( a, b ) > C.maxNights ) {
			this.form.hidden = true;
			this.showQuoteMessage( T.tooLong, 'ostal-unavailable' );
			return;
		}
		var seq = ++this.quoteSeq;
		this.showQuoteMessage( T.checking, 'ostal-hint is-busy' );
		this.root.dispatchEvent( new CustomEvent( 'ostal:quote:start', { bubbles: true } ) );
		var g = this.guests();
		var body = Object.assign( { apartment: this.cfg.apartment, arrival: a, departure: b, adults: g.adults, children: g.children }, this.extraFields() );
		clearTimeout( this.quoteTimer );
		this.quoteTimer = setTimeout( function () {
			api( 'quote', { method: 'POST', body: body } ).then( function ( q ) {
				if ( seq !== self.quoteSeq ) {
					return;
				}
				self.renderQuote( q );
			} ).catch( function ( err ) {
				if ( seq !== self.quoteSeq ) {
					return;
				}
				self.form.hidden = true;
				self.showQuoteMessage( err.message || T.genericError, 'ostal-unavailable' );
			} );
		}, 200 );
	};

	Booking.prototype.renderQuote = function ( q ) {
		this.quoteBox.innerHTML = '';
		if ( ! q.available ) {
			this.quote = null;
			this.form.hidden = true;
			this.quoteBox.appendChild( el( 'p', { className: 'ostal-unavailable', text: q.message || T.unavailable } ) );
			return;
		}
		this.quote = q;
		var nights = q.nights || 1;
		var nightsText = sprintf( nights > 1 ? T.nightsMany : T.nightsOne, nights );
		var dl = el( 'dl', { className: 'ostal-quote-lines' } );
		dl.appendChild( el( 'dt', { text: fmtShort.format( parse( q.arrival ) ) + ' → ' + fmtShort.format( parse( q.departure ) ) } ) );
		dl.appendChild( el( 'dd', { text: nightsText } ) );
		( q.lines || [] ).forEach( function ( line ) {
			dl.appendChild( el( 'dt', { text: line.label } ) );
			dl.appendChild( el( 'dd', { text: line.amount_formatted || '' } ) );
		} );
		dl.appendChild( el( 'dt', { className: 'ostal-total-label', text: T.total } ) );
		dl.appendChild( el( 'dd', { className: 'ostal-total', text: q.total_formatted || q.price_formatted || '' } ) );
		if ( q.deposit_formatted ) {
			dl.appendChild( el( 'dt', { text: q.deposit_label || '' } ) );
			dl.appendChild( el( 'dd', { text: q.deposit_formatted } ) );
		}
		this.quoteBox.appendChild( dl );
		this.form.hidden = false;
		if ( ! this.prefetched ) {
			var self = this;
			this.challenge().catch( function () {
				self.prefetched = null;
			} );
		}
		this.root.dispatchEvent( new CustomEvent( 'ostal:quote', { bubbles: true, detail: q } ) );
	};

	Booking.prototype.setError = function ( message, fields ) {
		var self = this;
		this.form.querySelectorAll( '[aria-invalid]' ).forEach( function ( f ) {
			f.removeAttribute( 'aria-invalid' );
		} );
		if ( ! message ) {
			this.errorBox.hidden = true;
			this.errorBox.textContent = '';
			return;
		}
		this.errorBox.textContent = message;
		this.errorBox.hidden = false;
		( fields || [] ).forEach( function ( name ) {
			var f = self.form.querySelector( '[name="' + name + '"]' );
			if ( f ) {
				f.setAttribute( 'aria-invalid', 'true' );
			}
		} );
		var first = this.form.querySelector( '[aria-invalid="true"]' );
		( first || this.errorBox ).focus && ( first || this.errorBox ).focus();
	};

	Booking.prototype.submit = function () {
		var self = this;
		if ( this.busy ) {
			return;
		}
		this.setError( '' );
		var invalid = [];
		this.form.querySelectorAll( '[required]' ).forEach( function ( f ) {
			var ok = f.type === 'checkbox' ? f.checked : ( f.value || '' ).trim() !== '' && ( ! f.checkValidity || f.checkValidity() );
			if ( ! ok ) {
				invalid.push( f.name );
			}
		} );
		if ( invalid.length ) {
			var label = this.form.querySelector( '[name="' + invalid[ 0 ] + '"]' );
			var msg = label && label.validationMessage ? label.validationMessage : T.genericError;
			this.setError( msg, invalid );
			return;
		}
		if ( ! this.quote ) {
			this.setError( T.chooseArrival );
			return;
		}
		var button = this.form.querySelector( '.ostal-submit' );
		var original = button ? button.textContent : '';
		function busy( text ) {
			self.busy = !! text;
			if ( button ) {
				button.disabled = !! text;
				button.textContent = text || original;
			}
		}
		busy( T.securing );
		var fd = new FormData( this.form );
		var g = this.guests();
		var payload = {
			apartment: this.cfg.apartment,
			arrival: this.calendar.arrival,
			departure: this.calendar.departure,
			adults: g.adults,
			children: g.children,
			locale: ( LOCALE || '' ).replace( '-', '_' ),
			page_url: window.location.href.split( '#' )[ 0 ],
		};
		var extraNames = {};
		this.root.querySelectorAll( '[data-ostal-extra]' ).forEach( function ( input ) {
			extraNames[ input.getAttribute( 'name' ) ] = true;
		} );
		fd.forEach( function ( value, key ) {
			if ( extraNames[ key ] ) {
				return;
			}
			if ( /\[\]$/.test( key ) ) {
				var k = key.slice( 0, -2 );
				payload[ k ] = payload[ k ] || [];
				payload[ k ].push( value );
			} else {
				payload[ key ] = value;
			}
		} );
		Object.assign( payload, this.extraFields() );

		this.challenge().then( function ( pre ) {
			var ch = pre.data;
			self.prefetched = null;
			return solveChallenge( ch ).then( function ( number ) {
				payload.altcha = { algorithm: ch.algorithm, challenge: ch.challenge, number: number, salt: ch.salt, signature: ch.signature };
				busy( T.sending );
				// Respect the server's minimum fill time (only waits if the challenge is brand new).
				return new Promise( function ( resolve ) {
					setTimeout( resolve, Math.max( 0, 3200 - ( Date.now() - pre.at ) ) );
				} );
			} );
		} ).then( function () {
			return api( 'bookings', { method: 'POST', body: payload } );
		} ).then( function ( res ) {
			if ( res.redirect ) {
				busy( T.redirecting );
				window.location.assign( res.redirect );
				return;
			}
			busy( '' );
			self.done( res );
		} ).catch( function ( err ) {
			busy( '' );
			self.prefetched = null;
			self.setError( err.message || T.genericError, err.data && err.data.fields ? err.data.fields : [] );
		} );
	};

	// Fetches the anti-spam challenge early (when the form appears) so that submitting is instant.
	Booking.prototype.challenge = function () {
		var fresh = this.prefetched && ( Date.now() - this.prefetched.at ) < 15 * 60000;
		if ( ! fresh ) {
			var at = Date.now();
			this.prefetched = { at: at, promise: api( 'challenge' ) };
		}
		var pre = this.prefetched;
		return pre.promise.then( function ( data ) {
			return { data: data, at: pre.at };
		} );
	};

	Booking.prototype.done = function ( res ) {
		this.form.hidden = true;
		this.form.reset();
		this.statusBox.hidden = false;
		this.statusBox.className = 'ostal-status is-' + ( res.status || 'request' );
		this.statusBox.textContent = res.message || '';
		this.statusBox.setAttribute( 'tabindex', '-1' );
		this.statusBox.focus();
		this.statusBox.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		this.quote = null;
		this.syncInputs( null, null );
		this.showQuoteMessage( T.chooseArrival );
		this.calendar.loaded = {};
		this.calendar.days = {};
		this.calendar.forceReload = true;
		this.calendar.focusDate = null;
		this.calendar.setRange( null, null, false );
		this.calendar.load();
		this.root.dispatchEvent( new CustomEvent( 'ostal:booked', { bubbles: true, detail: res } ) );
	};

	Booking.prototype.checkReturn = function () {
		var p = new URLSearchParams( window.location.search );
		var id = p.get( 'ostal_booking' );
		var key = p.get( 'ostal_key' );
		if ( ! id || ! key || ! /^\d+$/.test( id ) ) {
			return;
		}
		var self = this;
		var tries = 0;
		this.statusBox.hidden = false;
		this.statusBox.className = 'ostal-status is-pending';
		this.statusBox.textContent = T.statusPending;
		function poll() {
			api( 'bookings/' + id + '/status', { query: { key: key } } ).then( function ( s ) {
				if ( s.status === 'confirmed' ) {
					self.statusBox.className = 'ostal-status is-confirmed';
					self.statusBox.textContent = T.statusDone + ' ' + s.property + ' — ' + fmtLong.format( parse( s.arrival ) ) + ' → ' + fmtLong.format( parse( s.departure ) ) + ' — ' + s.total;
					return;
				}
				if ( s.status === 'pending_payment' && tries++ < 40 ) {
					setTimeout( poll, 3000 );
					return;
				}
				if ( s.status !== 'pending_payment' ) {
					self.statusBox.className = 'ostal-status is-failed';
					self.statusBox.textContent = s.status === 'conflict' ? T.statusConflict : T.statusFailed;
				}
			} ).catch( function () {
				self.statusBox.hidden = true;
			} );
		}
		poll();
		this.statusBox.scrollIntoView( { block: 'center' } );
	};

	/* ---------- Smoobu booking engine ---------- */

	var engineScript = null;
	function loadEngineScript() {
		if ( engineScript ) {
			return engineScript;
		}
		engineScript = new Promise( function ( resolve, reject ) {
			var s = document.createElement( 'script' );
			s.src = 'https://login.smoobu.com/js/Settings/BookingToolIframe.js';
			s.async = true;
			s.onload = resolve;
			s.onerror = reject;
			document.head.appendChild( s );
		} );
		return engineScript;
	}

	function initEngine( node ) {
		var url = node.getAttribute( 'data-ostal-engine' );
		var target = node.querySelector( '.ostal-engine-target' );
		function start() {
			var consent = node.querySelector( '.ostal-engine-consent' );
			if ( consent ) {
				consent.remove();
			}
			loadEngineScript().then( function () {
				if ( window.BookingToolIframe ) {
					window.BookingToolIframe.initialize( { url: url, baseUrl: 'https://login.smoobu.com', target: '#' + target.id } );
				}
			} ).catch( function () {
				target.textContent = T.loadError;
			} );
		}
		if ( node.getAttribute( 'data-ostal-consent' ) === '1' ) {
			var btn = node.querySelector( '[data-ostal-engine-load]' );
			if ( btn ) {
				btn.addEventListener( 'click', start );
			}
		} else {
			start();
		}
	}

	/* ---------- Boot ---------- */

	function boot() {
		document.querySelectorAll( '[data-ostal]' ).forEach( function ( node ) {
			if ( node.__ostal ) {
				return;
			}
			var cfg;
			try {
				cfg = JSON.parse( node.getAttribute( 'data-ostal' ) );
			} catch ( e ) {
				return;
			}
			if ( cfg.type === 'booking' ) {
				node.__ostal = new Booking( node, cfg );
			} else if ( cfg.type === 'calendar' ) {
				node.__ostal = new Calendar( node.querySelector( '[data-ostal-calendar]' ), cfg, { selectable: false } );
				node.__ostal.load();
			}
		} );
		document.querySelectorAll( '[data-ostal-engine]' ).forEach( function ( node ) {
			if ( ! node.__ostal ) {
				node.__ostal = true;
				initEngine( node );
			}
		} );
	}

	window.Ostal = { boot: boot, api: api, Calendar: Calendar, Booking: Booking };

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
	// Elementor editor preview re-renders widgets.
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/global', boot );
		}
	} );
}() );
