/**
 * Penalis Platform — Standalone #KalimatHariIni Hybrid Reactions
 *
 * Hydrates per-visitor quote-scoped cookies locally so full-page-cached
 * surfaces (homepage strip & author archive) stay cache-safe, and toggles
 * reactions via `POST /penalis/v1/quotes/{user_id}/reaction`.
 */
( function () {
	'use strict';

	var COOKIE_PREFIX = 'penalis_qreact_';
	var TYPES = [ 'like', 'love', 'haha', 'wow', 'sad', 'angry' ];
	var LABELS = {
		like: 'Like',
		love: 'Love',
		haha: 'Haha',
		wow: 'Wow',
		sad: 'Sad',
		angry: 'Angry'
	};
	var inFlight = {};

	function isValidType( value ) {
		return typeof value === 'string' && TYPES.indexOf( value ) !== -1;
	}

	function readCookie( name ) {
		var prefix = name + '=';
		var parts = document.cookie ? document.cookie.split( ';' ) : [];

		for ( var i = 0; i < parts.length; i++ ) {
			var item = parts[ i ].trim();
			if ( item.indexOf( prefix ) === 0 ) {
				try {
					return decodeURIComponent( item.slice( prefix.length ) );
				} catch ( err ) {
					return item.slice( prefix.length );
				}
			}
		}

		return null;
	}

	function readQuoteReactionCookie( authorId, createdAt ) {
		var raw = readCookie( COOKIE_PREFIX + authorId );
		if ( ! raw ) {
			return '';
		}

		var idx = raw.indexOf( ':' );
		if ( idx === -1 ) {
			return '';
		}

		var cookieCreated = parseInt( raw.slice( 0, idx ), 10 ) || 0;
		if ( cookieCreated !== createdAt ) {
			return '';
		}

		var slug = raw.slice( idx + 1 ).trim().toLowerCase();
		if ( slug === 'none' || ! isValidType( slug ) ) {
			return '';
		}

		return slug;
	}

	function writeQuoteReactionCookie( authorId, createdAt, reaction ) {
		var slug = isValidType( reaction ) ? reaction : 'none';
		var value = createdAt + ':' + slug;
		var attrs = '; path=/; max-age=86400; SameSite=Lax';
		if ( window.location && window.location.protocol === 'https:' ) {
			attrs += '; Secure';
		}
		document.cookie = COOKIE_PREFIX + authorId + '=' + encodeURIComponent( value ) + attrs;
	}

	function formatCount( count ) {
		var num = Math.max( 0, parseInt( count, 10 ) || 0 );
		if ( typeof Intl !== 'undefined' && typeof Intl.NumberFormat === 'function' ) {
			try {
				return new Intl.NumberFormat( 'id-ID' ).format( num );
			} catch ( err ) {
				return String( num );
			}
		}
		return String( num );
	}

	function parseCounts( container ) {
		var counts = { like: 0, love: 0, haha: 0, wow: 0, sad: 0, angry: 0 };
		var raw = container.getAttribute( 'data-counts' );
		if ( ! raw ) {
			return counts;
		}
		try {
			var parsed = JSON.parse( raw );
			if ( parsed && typeof parsed === 'object' ) {
				for ( var i = 0; i < TYPES.length; i++ ) {
					var key = TYPES[ i ];
					counts[ key ] = Math.max( 0, parseInt( parsed[ key ], 10 ) || 0 );
				}
			}
		} catch ( err ) {
			// Fallback to zeroed counts.
		}
		return counts;
	}

	function computeOptimistic( counts, currentReaction, requestedType ) {
		var nextCounts = {
			like: counts.like || 0,
			love: counts.love || 0,
			haha: counts.haha || 0,
			wow: counts.wow || 0,
			sad: counts.sad || 0,
			angry: counts.angry || 0
		};
		var nextReaction = requestedType;

		if ( currentReaction === requestedType ) {
			nextCounts[ requestedType ] = Math.max( 0, nextCounts[ requestedType ] - 1 );
			nextReaction = '';
		} else {
			if ( isValidType( currentReaction ) ) {
				nextCounts[ currentReaction ] = Math.max( 0, nextCounts[ currentReaction ] - 1 );
			}
			nextCounts[ requestedType ] = nextCounts[ requestedType ] + 1;
		}

		return {
			counts: nextCounts,
			userReaction: nextReaction
		};
	}

	function getContainers( authorId ) {
		return document.querySelectorAll( '[data-penalis-quote-reactions][data-author-id="' + authorId + '"]' );
	}

	function closePicker( container ) {
		var picker = container.querySelector( '[data-qr-picker]' );
		var trigger = container.querySelector( '[data-qr-trigger]' );
		if ( picker ) {
			picker.hidden = true;
		}
		if ( trigger ) {
			trigger.setAttribute( 'aria-expanded', 'false' );
			trigger.classList.remove( 'is-open' );
		}
	}

	function closeAllPickers( exceptContainer ) {
		var all = document.querySelectorAll( '[data-penalis-quote-reactions]' );
		for ( var i = 0; i < all.length; i++ ) {
			if ( all[ i ] !== exceptContainer ) {
				closePicker( all[ i ] );
			}
		}
	}

	function cloneIconFromPicker( container, type ) {
		var option = container.querySelector( '[data-qr-option="' + type + '"] svg' );
		if ( ! option ) {
			return null;
		}
		var clone = option.cloneNode( true );
		clone.setAttribute( 'width', '15' );
		clone.setAttribute( 'height', '15' );
		return clone;
	}

	function renderContainerState( container, counts, userReaction ) {
		container.setAttribute( 'data-counts', JSON.stringify( counts ) );
		container.setAttribute( 'data-user-reaction', userReaction );

		var entries = [];
		for ( var i = 0; i < TYPES.length; i++ ) {
			var type = TYPES[ i ];
			var count = Math.max( 0, parseInt( counts[ type ], 10 ) || 0 );
			if ( count > 0 ) {
				entries.push( { type: type, count: count, order: i } );
			}
		}
		entries.sort( function ( a, b ) {
			if ( b.count !== a.count ) {
				return b.count - a.count;
			}
			return a.order - b.order;
		} );

		var pillsWrap = container.querySelector( '[data-qr-pills]' );
		if ( pillsWrap ) {
			pillsWrap.textContent = '';
			for ( var j = 0; j < entries.length; j++ ) {
				var entry = entries[ j ];
				var isActive = userReaction === entry.type;
				var label = LABELS[ entry.type ] || entry.type;
				var formatted = formatCount( entry.count );

				var btn = document.createElement( 'button' );
				btn.type = 'button';
				btn.className = 'penalis-qr__pill' + ( isActive ? ' is-active' : '' );
				btn.setAttribute( 'data-qr-type', entry.type );
				btn.setAttribute( 'aria-pressed', isActive ? 'true' : 'false' );
				btn.setAttribute( 'aria-label', label + ' (' + formatted + ')' );
				btn.title = isActive ? 'Batalkan ' + label : label;

				var svg = cloneIconFromPicker( container, entry.type );
				if ( svg ) {
					btn.appendChild( svg );
				}

				var countSpan = document.createElement( 'span' );
				countSpan.className = 'penalis-qr__count';
				countSpan.setAttribute( 'data-qr-count', entry.type );
				countSpan.textContent = formatted;
				btn.appendChild( countSpan );

				pillsWrap.appendChild( btn );
			}
		}

		var hasAny = entries.length > 0;
		var trigger = container.querySelector( '[data-qr-trigger]' );
		var triggerLabel = container.querySelector( '[data-qr-add-label]' );
		if ( trigger ) {
			trigger.classList.toggle( 'is-compact', hasAny );
		}
		if ( triggerLabel ) {
			triggerLabel.textContent = hasAny ? '+' : 'Reaksi';
		}

		var options = container.querySelectorAll( '[data-qr-option]' );
		for ( var k = 0; k < options.length; k++ ) {
			var opt = options[ k ];
			var optType = opt.getAttribute( 'data-qr-option' );
			var selected = userReaction !== '' && optType === userReaction;
			opt.classList.toggle( 'is-selected', selected );
			opt.setAttribute( 'aria-pressed', selected ? 'true' : 'false' );
		}
	}

	function applyStateToAuthor( authorId, counts, userReaction ) {
		var containers = getContainers( authorId );
		for ( var i = 0; i < containers.length; i++ ) {
			renderContainerState( containers[ i ], counts, userReaction );
		}
	}

	function setBusy( authorId, busy ) {
		var containers = getContainers( authorId );
		for ( var i = 0; i < containers.length; i++ ) {
			var buttons = containers[ i ].querySelectorAll( 'button' );
			for ( var j = 0; j < buttons.length; j++ ) {
				buttons[ j ].disabled = busy;
			}
		}
	}

	function announce( authorId, message ) {
		var containers = getContainers( authorId );
		for ( var i = 0; i < containers.length; i++ ) {
			var statusEl = containers[ i ].querySelector( '[data-qr-status]' );
			if ( statusEl ) {
				statusEl.textContent = message;
			}
		}
	}

	function handleReact( container, type ) {
		var authorId = container.getAttribute( 'data-author-id' );
		var createdAt = parseInt( container.getAttribute( 'data-created-at' ), 10 ) || 0;
		var endpoint = container.getAttribute( 'data-endpoint' );

		if ( ! authorId || ! createdAt || ! endpoint || ! isValidType( type ) || inFlight[ authorId ] ) {
			return;
		}

		closePicker( container );

		var prevCounts = parseCounts( container );
		var prevReaction = container.getAttribute( 'data-user-reaction' ) || '';
		var optimistic = computeOptimistic( prevCounts, prevReaction, type );

		inFlight[ authorId ] = true;
		applyStateToAuthor( authorId, optimistic.counts, optimistic.userReaction );
		setBusy( authorId, true );

		window.fetch( endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				Accept: 'application/json'
			},
			body: JSON.stringify( { type: type } )
		} )
			.then( function ( response ) {
				return response.json().catch( function () {
					return null;
				} ).then( function ( body ) {
					return { ok: response.ok, body: body };
				} );
			} )
			.then( function ( res ) {
				if ( ! res.ok || ! res.body || ! res.body.reactions || ! res.body.reactions.counts ) {
					applyStateToAuthor( authorId, prevCounts, prevReaction );
					var msg = ( res.body && res.body.message ) ? String( res.body.message ) : 'Reaksi gagal disimpan. Silakan coba lagi.';
					announce( authorId, msg );
					return;
				}

				var nextReaction = isValidType( res.body.userReaction ) ? res.body.userReaction : '';
				writeQuoteReactionCookie( authorId, createdAt, nextReaction );
				applyStateToAuthor( authorId, res.body.reactions.counts, nextReaction );

				if ( nextReaction !== '' ) {
					announce( authorId, 'Reaksi ' + ( LABELS[ nextReaction ] || nextReaction ) + ' tersimpan.' );
				} else {
					announce( authorId, 'Reaksi dibatalkan.' );
				}
			} )
			.catch( function () {
				applyStateToAuthor( authorId, prevCounts, prevReaction );
				announce( authorId, 'Koneksi bermasalah. Coba lagi beberapa saat lagi.' );
			} )
			.then( function () {
				inFlight[ authorId ] = false;
				setBusy( authorId, false );
			} );
	}

	function init() {
		var containers = document.querySelectorAll( '[data-penalis-quote-reactions]' );
		if ( ! containers.length ) {
			return;
		}

		for ( var i = 0; i < containers.length; i++ ) {
			var container = containers[ i ];
			var authorId = container.getAttribute( 'data-author-id' );
			var createdAt = parseInt( container.getAttribute( 'data-created-at' ), 10 ) || 0;
			var saved = authorId && createdAt ? readQuoteReactionCookie( authorId, createdAt ) : '';
			renderContainerState( container, parseCounts( container ), saved );

			container.addEventListener( 'click', function ( event ) {
				var target = event.target;
				if ( ! target || ! target.closest ) {
					return;
				}

				var trigger = target.closest( '[data-qr-trigger]' );
				if ( trigger && this.contains( trigger ) ) {
					var picker = this.querySelector( '[data-qr-picker]' );
					if ( picker ) {
						var willOpen = picker.hidden;
						closeAllPickers( this );
						picker.hidden = ! willOpen;
						trigger.setAttribute( 'aria-expanded', willOpen ? 'true' : 'false' );
						trigger.classList.toggle( 'is-open', willOpen );
					}
					return;
				}

				var pill = target.closest( '[data-qr-type]' );
				if ( pill && this.contains( pill ) ) {
					handleReact( this, pill.getAttribute( 'data-qr-type' ) );
					return;
				}

				var option = target.closest( '[data-qr-option]' );
				if ( option && this.contains( option ) ) {
					handleReact( this, option.getAttribute( 'data-qr-option' ) );
				}
			} );
		}

		document.addEventListener( 'pointerdown', function ( event ) {
			var target = event.target;
			if ( ! target || ! target.closest || ! target.closest( '[data-penalis-quote-reactions]' ) ) {
				closeAllPickers( null );
			}
		} );

		document.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Escape' ) {
				var openPicker = document.querySelector( '[data-penalis-quote-reactions] [data-qr-picker]:not([hidden])' );
				if ( openPicker ) {
					var parent = openPicker.closest( '[data-penalis-quote-reactions]' );
					closeAllPickers( null );
					if ( parent ) {
						var trigger = parent.querySelector( '[data-qr-trigger]' );
						if ( trigger ) {
							trigger.focus();
						}
					}
				}
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
