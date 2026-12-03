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
			var items = root.querySelectorAll( '.sflt-item[data-start]' );
			for ( var i = 0; i < items.length; i++ ) {
				var li = items[ i ];
				var s = +li.getAttribute( 'data-start' );
				var e = +li.getAttribute( 'data-end' );
				li.classList.toggle( 'is-live', s <= now && now < e );
				if ( hidePast ) {
					li.hidden = e > s ? e <= now : s < now;
				}
			}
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

	function initPlayer( btn ) {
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
