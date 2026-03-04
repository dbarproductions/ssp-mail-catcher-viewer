/* global wmcData */
/**
 * SSP Mail Catcher & Viewer — inbox panel JS.
 *
 * No dependencies (no jQuery). Uses the Fetch API.
 */
( function () {
	'use strict';

	var d = wmcData; // localised data from wp_localize_script

	// Panel elements (populated on DOMContentLoaded)
	var panel, overlay, listView, detailView, closeBtn, adminBarItem;

	// -----------------------------------------------------------------------
	// Init
	// -----------------------------------------------------------------------

	document.addEventListener( 'DOMContentLoaded', function () {
		panel       = document.getElementById( 'wmc-panel' );
		overlay     = document.getElementById( 'wmc-overlay' );
		listView    = document.getElementById( 'wmc-list-view' );
		detailView  = document.getElementById( 'wmc-detail-view' );
		closeBtn    = panel ? panel.querySelector( '.wmc-panel-close' ) : null;
		adminBarItem = document.getElementById( 'wp-admin-bar-wmc-inbox' );

		if ( ! panel ) {
			return;
		}

		// Toggle panel when admin bar icon is clicked.
		if ( adminBarItem ) {
			adminBarItem.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				isPanelOpen() ? closePanel() : openPanel();
			} );
		}

		if ( closeBtn ) {
			closeBtn.addEventListener( 'click', closePanel );
		}

		if ( overlay ) {
			overlay.addEventListener( 'click', closePanel );
		}

		// Close on Escape key.
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && isPanelOpen() ) {
				closePanel();
			}
		} );
	} );

	// -----------------------------------------------------------------------
	// Panel open / close
	// -----------------------------------------------------------------------

	function isPanelOpen() {
		return panel && panel.classList.contains( 'wmc-panel--open' );
	}

	function openPanel() {
		panel.classList.add( 'wmc-panel--open' );
		overlay.classList.add( 'wmc-overlay--open' );
		document.documentElement.classList.add( 'wmc-noscroll' );
		showListView();
		loadList();
	}

	function closePanel() {
		panel.classList.remove( 'wmc-panel--open' );
		overlay.classList.remove( 'wmc-overlay--open' );
		document.documentElement.classList.remove( 'wmc-noscroll' );
	}

	// -----------------------------------------------------------------------
	// View switching
	// -----------------------------------------------------------------------

	function showListView() {
		listView.style.display  = '';
		detailView.style.display = 'none';
	}

	function showDetailView() {
		listView.style.display   = 'none';
		detailView.style.display = '';
	}

	// -----------------------------------------------------------------------
	// AJAX helper
	// -----------------------------------------------------------------------

	function ajax( action, data, callback ) {
		var formData = new FormData();
		formData.append( 'action', action );
		formData.append( 'nonce',  d.nonce );

		for ( var key in data ) {
			if ( Object.prototype.hasOwnProperty.call( data, key ) ) {
				formData.append( key, data[ key ] );
			}
		}

		fetch( d.ajaxurl, { method: 'POST', body: formData } )
			.then( function ( r ) { return r.json(); } )
			.then( callback )
			.catch( function () {
				callback( { success: false, data: { message: d.i18n.error } } );
			} );
	}

	// -----------------------------------------------------------------------
	// List view
	// -----------------------------------------------------------------------

	function loadList() {
		listView.innerHTML = '<p class="wmc-loading">' + escHtml( d.i18n.loading ) + '</p>';

		ajax( 'wmc_get_list', { page: 1 }, function ( response ) {
			if ( ! response.success ) {
				listView.innerHTML =
					'<p class="wmc-error">' + escHtml( ( response.data && response.data.message ) || d.i18n.error ) + '</p>';
				return;
			}
			renderList( response.data );
		} );
	}

	function renderList( data ) {
		var items = data.items || [];

		if ( items.length === 0 ) {
			listView.innerHTML = '<p class="wmc-empty">' + escHtml( d.i18n.no_emails ) + '</p>';
			return;
		}

		var html = '<ul class="wmc-email-list">';
		for ( var i = 0; i < items.length; i++ ) {
			var email   = items[ i ];
			var unread  = email.is_read === '0' || email.is_read === 0;
			var classes = 'wmc-email-item' + ( unread ? ' wmc-unread' : '' );

			html += '<li class="' + classes + '" data-id="' + escAttr( email.id ) + '">';
			html += '<div class="wmc-item-subject">' + escHtml( email.subject || d.i18n.no_subject ) + '</div>';
			html += '<div class="wmc-item-meta">';
			html += '<span class="wmc-item-to">' + escHtml( email.to_email ) + '</span>';
			html += '<span class="wmc-item-time">' + formatTime( email.captured, false ) + '</span>';
			html += '</div>';
			html += '</li>';
		}
		html += '</ul>';

		html += '<div class="wmc-list-footer">';
		html += '<button class="wmc-btn wmc-btn-clear">' + escHtml( d.i18n.clear_all ) + '</button>';
		html += '</div>';

		listView.innerHTML = html;

		// Bind email item clicks.
		var listItems = listView.querySelectorAll( '.wmc-email-item' );
		for ( var j = 0; j < listItems.length; j++ ) {
			listItems[ j ].addEventListener( 'click', function () {
				loadEmail( this.dataset.id );
			} );
		}

		// Bind Clear All.
		var clearBtn = listView.querySelector( '.wmc-btn-clear' );
		if ( clearBtn ) {
			clearBtn.addEventListener( 'click', function () {
				if ( ! window.confirm( d.i18n.confirm_all ) ) {
					return;
				}
				clearAll();
			} );
		}
	}

	// -----------------------------------------------------------------------
	// Detail view
	// -----------------------------------------------------------------------

	function loadEmail( id ) {
		showDetailView();
		detailView.innerHTML = '<p class="wmc-loading">' + escHtml( d.i18n.loading ) + '</p>';

		ajax( 'wmc_get_email', { id: id }, function ( response ) {
			if ( ! response.success ) {
				detailView.innerHTML =
					'<p class="wmc-error">' + escHtml( ( response.data && response.data.message ) || d.i18n.error ) + '</p>';
				return;
			}
			renderDetail( response.data );
			// Update badge with server-provided unread count.
			if ( typeof response.data.unread_count !== 'undefined' ) {
				updateBadge( response.data.unread_count );
			}
		} );
	}

	function renderDetail( email ) {
		var subject = email.subject || d.i18n.no_subject;

		var html = '<div class="wmc-detail-toolbar">';
		html += '<button class="wmc-btn wmc-btn-back">' + escHtml( d.i18n.back ) + '</button>';
		html += '<button class="wmc-btn wmc-btn-delete" data-id="' + escAttr( email.id ) + '">' + escHtml( d.i18n.delete ) + '</button>';
		html += '</div>';

		html += '<div class="wmc-detail-meta">';
		html += '<p class="wmc-detail-subject">' + escHtml( subject ) + '</p>';
		html += '<p class="wmc-detail-to"><strong>' + escHtml( d.i18n.to ) + '</strong> ' + escHtml( email.to_email ) + '</p>';
		html += '<p class="wmc-detail-time">' + formatTime( email.captured, true ) + '</p>';
		html += '</div>';

		// Iframe for rendering email body (sandboxed — JS disabled inside).
		html += '<div class="wmc-detail-body">';
		html += '<iframe class="wmc-email-frame" sandbox title="' + escAttr( subject ) + '"></iframe>';
		html += '</div>';

		detailView.innerHTML = html;

		// Set iframe srcdoc after inserting into DOM.
		var iframe = detailView.querySelector( '.wmc-email-frame' );
		if ( iframe ) {
			// Wrap plain text bodies so they display readably.
			var body = email.body || '';
			if ( body.trim() && ! /^\s*</i.test( body ) ) {
				body = '<html><body style="font-family:sans-serif;font-size:14px;padding:16px;white-space:pre-wrap;">'
				     + escHtml( body )
				     + '</body></html>';
			}
			iframe.srcdoc = body;
		}

		// Back button.
		detailView.querySelector( '.wmc-btn-back' ).addEventListener( 'click', function () {
			showListView();
			loadList(); // Reload to reflect updated read status.
		} );

		// Delete button.
		detailView.querySelector( '.wmc-btn-delete' ).addEventListener( 'click', function () {
			if ( ! window.confirm( d.i18n.confirm_del ) ) {
				return;
			}
			deleteEmail( this.dataset.id );
		} );
	}

	// -----------------------------------------------------------------------
	// Actions
	// -----------------------------------------------------------------------

	function deleteEmail( id ) {
		ajax( 'wmc_delete_email', { id: id }, function ( response ) {
			if ( ! response.success ) {
				window.alert( ( response.data && response.data.message ) || d.i18n.error );
				return;
			}
			if ( typeof response.data.unread_count !== 'undefined' ) {
				updateBadge( response.data.unread_count );
			}
			showListView();
			loadList();
		} );
	}

	function clearAll() {
		ajax( 'wmc_clear_all', {}, function ( response ) {
			if ( ! response.success ) {
				window.alert( ( response.data && response.data.message ) || d.i18n.error );
				return;
			}
			updateBadge( 0 );
			loadList();
		} );
	}

	// -----------------------------------------------------------------------
	// Admin bar badge
	// -----------------------------------------------------------------------

	function updateBadge( count ) {
		var badgeEl  = document.querySelector( '#wp-admin-bar-wmc-inbox .wmc-badge' );
		var labelEl  = document.querySelector( '#wp-admin-bar-wmc-inbox .wmc-ab-label' );

		if ( count > 0 ) {
			if ( badgeEl ) {
				badgeEl.textContent = count;
			} else if ( labelEl ) {
				var newBadge = document.createElement( 'span' );
				newBadge.className   = 'wmc-badge';
				newBadge.textContent = count;
				labelEl.appendChild( newBadge );
			}
		} else {
			if ( badgeEl ) {
				badgeEl.parentNode.removeChild( badgeEl );
			}
		}
	}

	// -----------------------------------------------------------------------
	// Utilities
	// -----------------------------------------------------------------------

	function escHtml( str ) {
		if ( ! str && str !== 0 ) { return ''; }
		return String( str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	function escAttr( str ) {
		return escHtml( str );
	}

	/**
	 * Format a MySQL datetime string ("YYYY-MM-DD HH:MM:SS") for display.
	 *
	 * @param {string}  datetimeStr  MySQL datetime (treated as UTC).
	 * @param {boolean} full         If true, return a full locale string; else return a short relative label.
	 * @return {string}
	 */
	function formatTime( datetimeStr, full ) {
		if ( ! datetimeStr ) { return ''; }

		// MySQL format → ISO 8601. Append 'Z' so Date() treats it as UTC.
		var isoStr = datetimeStr.replace( ' ', 'T' ) + 'Z';
		var date   = new Date( isoStr );
		if ( isNaN( date.getTime() ) ) { return datetimeStr; }

		if ( full ) {
			return date.toLocaleString();
		}

		var now       = new Date();
		var yesterday = new Date( now );
		yesterday.setDate( yesterday.getDate() - 1 );

		if ( date.toDateString() === now.toDateString() ) {
			return date.toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } );
		}
		if ( date.toDateString() === yesterday.toDateString() ) {
			return d.i18n.yesterday;
		}
		return date.toLocaleDateString( [], { month: 'short', day: 'numeric' } );
	}

}() );
