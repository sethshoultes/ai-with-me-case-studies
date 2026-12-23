/**
 * The click-to-load cover. The rendered cover is a plain link to the video; only a click swaps it for the player
 * (a youtube-nocookie.com iframe, or this site's own video file), so nothing loads from YouTube before then.
 * A modified click (new tab, new window) is left to the browser.
 */
( function () {
	'use strict';

	function youtubeId( url ) {
		if ( url.hostname !== 'www.youtube.com' || url.pathname !== '/watch' ) {
			return null;
		}
		var id = url.searchParams.get( 'v' ) || '';
		return /^[A-Za-z0-9_-]{11}$/.test( id ) ? id : null;
	}

	function player( link ) {
		var url;
		try {
			url = new URL( link.href );
		} catch ( e ) {
			return null;
		}
		var title = ( link.textContent || '' ).trim();
		var id = youtubeId( url );
		var el;
		if ( id ) {
			el = document.createElement( 'iframe' );
			el.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1';
			el.allow = 'autoplay; encrypted-media; picture-in-picture';
			// YouTube refuses a player that does not say which site it is on (its Error 153), and a site whose own
			// Referrer-Policy is same-origin or no-referrer sends nothing. This one request sends the site's origin only.
			el.referrerPolicy = 'strict-origin-when-cross-origin';
			el.setAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );
			el.allowFullscreen = true;
			el.title = title;
			return el;
		}
		if ( /\.(mp4|webm)$/i.test( url.pathname ) ) {
			el = document.createElement( 'video' );
			el.src = url.href;
			el.controls = true;
			el.autoplay = true;
			el.playsInline = true;
			el.setAttribute( 'aria-label', title );
			return el;
		}
		return null;
	}

	document.addEventListener( 'click', function ( event ) {
		if ( event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}
		var link = event.target.closest ? event.target.closest( 'a.aiwm-cs-play' ) : null;
		if ( ! link ) {
			return;
		}
		var el = player( link );
		if ( ! el ) {
			return;
		}
		event.preventDefault();
		link.replaceWith( el );
		el.focus();
	} );
} )();
