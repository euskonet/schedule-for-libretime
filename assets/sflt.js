/* Schedule for LibreTime — keeps server-rendered (and possibly page-cached) markup current. No dependencies. */
( function () {
	'use strict';

	function nowSec() {
		return Date.now() / 1000;
	}

	// Mark the live show and hide finished ones, even if the page came from a cache.
	function tickSchedules() {
		var now = nowSec();
		var roots = document.querySelectorAll( '.sflt-schedule' );
		for ( var r = 0; r < roots.length; r++ ) {
			var root = roots[ r ];
			var hidePast = root.getAttribute( 'data-sflt-hide-past' ) === '1';
			var items = root.querySelectorAll( '.sflt-item[data-start], .sflt-grid-event[data-start]' );
			for ( var i = 0; i < items.length; i++ ) {
				var li = items[ i ];
				var s = +li.getAttribute( 'data-start' );
				var e = +li.getAttribute( 'data-end' );
				var past = e > s ? e <= now : s < now;
				li.classList.toggle( 'is-live', s <= now && now < e );
				li.classList.toggle( 'is-past', past );
				if ( hidePast ) {
					li.hidden = past;
				}
			}
			tickGrid( root, now );
			if ( hidePast ) {
				var days = root.querySelectorAll( '.sflt-day' );
				for ( var d = 0; d < days.length; d++ ) {
					var visible = days[ d ].querySelectorAll( '.sflt-item:not([hidden])' ).length;
					var empty = days[ d ].querySelector( '.sflt-empty' );
					if ( empty ) {
						empty.hidden = visible > 0;
					}
				}
			}
		}
	}

	// Timetable: today's column, past days and the "now" line.
	function tickGrid( root, now ) {
		var grids = root.querySelectorAll( '.sflt-grid' );
		for ( var g = 0; g < grids.length; g++ ) {
			var grid = grids[ g ];
			var cells = grid.querySelectorAll( '.sflt-grid-day[data-start], .sflt-grid-col[data-start]' );
			var todayCol = null;
			for ( var c = 0; c < cells.length; c++ ) {
				var s = +cells[ c ].getAttribute( 'data-start' );
				var e = +cells[ c ].getAttribute( 'data-end' );
				var today = s <= now && now < e;
				cells[ c ].classList.toggle( 'is-today', today );
				cells[ c ].classList.toggle( 'is-past', e <= now );
				if ( today && cells[ c ].classList.contains( 'sflt-grid-col' ) ) {
					todayCol = cells[ c ];
				}
			}
			var line = grid.querySelector( '.sflt-grid-now' );
			if ( ! line ) {
				continue;
			}
			if ( ! todayCol ) {
				line.hidden = true;
				continue;
			}
			// One grid row = 5 minutes; row 1 is the header.
			var minutes = Math.floor( ( now - +todayCol.getAttribute( 'data-start' ) ) / 60 );
			line.style.gridRow = String( 2 + Math.floor( minutes / 5 ) );
			line.style.gridColumn = todayCol.style.gridColumn;
			line.hidden = false;
		}
	}

	// Timetable: "This week" / "Next week" buttons.
	function initGridTabs( root ) {
		var nav = root.querySelector( '.sflt-grid-nav' );
		if ( ! nav ) {
			return;
		}
		var tabs = nav.querySelectorAll( '.sflt-grid-tab' );
		var weeks = root.querySelectorAll( '.sflt-grid-week' );
		function show( w ) {
			for ( var i = 0; i < weeks.length; i++ ) {
				weeks[ i ].hidden = weeks[ i ].getAttribute( 'data-week' ) !== w;
			}
			for ( var j = 0; j < tabs.length; j++ ) {
				tabs[ j ].setAttribute( 'aria-pressed', tabs[ j ].getAttribute( 'data-week' ) === w ? 'true' : 'false' );
			}
		}
		nav.addEventListener( 'click', function ( event ) {
			var tab = event.target.closest( '.sflt-grid-tab' );
			if ( tab ) {
				show( tab.getAttribute( 'data-week' ) );
			}
		} );
		nav.hidden = false;
		show( '0' );
	}

	function setText( el, text ) {
		if ( el ) {
			el.textContent = text || '';
			el.hidden = ! text;
		}
	}

	function updateNow( root, data ) {
		var live = !! ( data.show || data.track );
		root.classList.toggle( 'is-live', live );

		var show = root.querySelector( '.sflt-now-show' );
		if ( show ) {
			show.textContent = '';
			if ( data.show ) {
				var node = document.createTextNode( data.show.name );
				if ( data.show.url ) {
					var a = document.createElement( 'a' );
					a.href = data.show.url;
					a.appendChild( node );
					node = a;
				}
				show.appendChild( node );
			}
		}

		var img = root.querySelector( '.sflt-now-image' );
		if ( img && root.getAttribute( 'data-sflt-image' ) === '1' ) {
			var src = data.image || '';
			if ( src ) {
				img.src = src;
			}
			img.hidden = ! src;
		}

		setText( root.querySelector( '.sflt-now-track' ), data.track ? data.track.text : '' );

		var next = root.querySelector( '.sflt-now-next' );
		if ( next ) {
			next.hidden = ! data.next;
			if ( data.next ) {
				next.querySelector( '.sflt-now-next-time' ).textContent = data.next.time;
				next.querySelector( '.sflt-now-next-name' ).textContent = data.next.name;
			}
		}

		// Pill: long lines are cut with an ellipsis, so keep the full text in the tooltip.
		var body = root.querySelector( '.sflt-now-body[title]' );
		if ( body ) {
			var main = root.querySelector( '.sflt-now-main' );
			var title = main ? main.textContent.replace( /\s+/g, ' ' ).trim() : '';
			if ( next && ! next.hidden ) {
				title += '\n' + next.textContent.replace( /\s+/g, ' ' ).trim();
			}
			body.title = title;
		}
	}

	function pollNow( root ) {
		var every = parseInt( root.getAttribute( 'data-sflt-refresh' ), 10 ) || 0;
		var url = root.getAttribute( 'data-sflt-endpoint' );
		if ( ! every || ! url || ! window.fetch ) {
			return;
		}
		function load() {
			if ( document.hidden ) {
				return;
			}
			fetch( url, { headers: { Accept: 'application/json' } } )
				.then( function ( r ) {
					return r.ok ? r.json() : null;
				} )
				.then( function ( data ) {
					if ( data ) {
						updateNow( root, data );
					}
				} )
				.catch( function () {} );
		}
		setInterval( load, every * 1000 );
		document.addEventListener( 'visibilitychange', function () {
			if ( ! document.hidden ) {
				load();
			}
		} );
	}

	// One shared audio element, so two players on a page never play at once.
	// Button states: idle (play icon), loading (spinner), playing (stop icon), error (play icon + message).
	var audio = null;
	var current = null; // Stream URL the audio element is working on.
	var loadTimer = null;

	function buttons() {
		return document.querySelectorAll( '.sflt-play' );
	}

	function setState( state, url ) {
		var all = buttons();
		for ( var i = 0; i < all.length; i++ ) {
			var btn = all[ i ];
			var mine = btn.getAttribute( 'data-sflt-stream' ) === url;
			var s = mine ? state : 'idle';
			btn.classList.toggle( 'is-loading', s === 'loading' );
			btn.classList.toggle( 'is-playing', s === 'playing' );
			btn.classList.toggle( 'is-error', s === 'error' );
			btn.setAttribute( 'aria-pressed', s === 'loading' || s === 'playing' ? 'true' : 'false' );
			btn.setAttribute( 'aria-busy', s === 'loading' ? 'true' : 'false' );
			var label = btn.getAttribute(
				{ loading: 'data-label-loading', playing: 'data-label-pause', error: 'data-label-error' }[ s ] || 'data-label-play'
			);
			btn.setAttribute( 'aria-label', label );
			btn.title = s === 'error' ? label : '';
		}
	}

	function stop() {
		clearTimeout( loadTimer );
		if ( audio ) {
			audio.pause();
			audio.removeAttribute( 'src' ); // Stop downloading the stream.
			audio.load();
		}
		var url = current;
		current = null;
		setState( 'idle', url );
	}

	function fail() {
		var url = current;
		stop();
		setState( 'error', url );
	}

	function ensureAudio() {
		if ( audio ) {
			return audio;
		}
		audio = new Audio();
		audio.preload = 'none';
		audio.addEventListener( 'playing', function () {
			clearTimeout( loadTimer );
			if ( current ) {
				setState( 'playing', current );
			}
		} );
		// Buffering again after a network hiccup: show the spinner, don't give up.
		audio.addEventListener( 'waiting', function () {
			if ( current && ! audio.paused ) {
				setState( 'loading', current );
			}
		} );
		audio.addEventListener( 'error', function () {
			if ( current && audio.getAttribute( 'src' ) ) {
				fail();
			}
		} );
		return audio;
	}

	function start( url ) {
		var a = ensureAudio();
		current = url;
		setState( 'loading', url );
		// Cache-buster: some browsers would otherwise resume a stale buffer of a live stream.
		a.src = url + ( url.indexOf( '?' ) < 0 ? '?' : '&' ) + '_=' + Date.now();
		var p = a.play(); // Must run inside the click handler for mobile browsers.
		if ( p && p.catch ) {
			p.catch( function ( err ) {
				// AbortError just means we stopped or switched before it started.
				if ( current === url && ( ! err || err.name !== 'AbortError' ) ) {
					fail();
				}
			} );
		}
		// A stream that never starts (server down, blocked by the browser...) should not spin forever.
		clearTimeout( loadTimer );
		loadTimer = setTimeout( function () {
			if ( current === url && ( a.paused || a.readyState < 3 ) ) {
				fail();
			}
		}, 20000 );
	}

	// While the stream plays (or is connecting), ask before the page is closed, reloaded or left:
	// leaving would cut the programme the visitor is listening to. Browsers show their own message.
	var confirmLeave = false;
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( confirmLeave && current && audio && ! audio.paused ) {
			event.preventDefault();
			event.returnValue = ''; // Older browsers need this to show the prompt.
			return '';
		}
	} );

	function initPlayer( btn ) {
		if ( btn.getAttribute( 'data-sflt-confirm-leave' ) === '1' ) {
			confirmLeave = true;
		}
		btn.addEventListener( 'click', function () {
			var url = btn.getAttribute( 'data-sflt-stream' );
			if ( current === url ) {
				stop(); // Pressing while loading or playing stops it.
			} else {
				start( url );
			}
		} );
	}

	function init() {
		var players = document.querySelectorAll( '.sflt-play' );
		for ( var k = 0; k < players.length; k++ ) {
			initPlayer( players[ k ] );
		}
		var grids = document.querySelectorAll( '.sflt-layout-grid' );
		for ( var gi = 0; gi < grids.length; gi++ ) {
			initGridTabs( grids[ gi ] );
		}
		tickSchedules();
		setInterval( tickSchedules, 30000 );
		var nows = document.querySelectorAll( '.sflt-now' );
		for ( var i = 0; i < nows.length; i++ ) {
			pollNow( nows[ i ] );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
