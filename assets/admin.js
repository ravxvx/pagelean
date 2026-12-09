/* global PageLeanAdmin, wp */
( function () {
	'use strict';

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;

	function post( data ) {
		var body = new FormData();
		body.append( 'nonce', PageLeanAdmin.nonce );
		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return fetch( PageLeanAdmin.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( json ) {
				if ( ! json || ! json.success ) {
					throw new Error( json && json.data && json.data.message ? json.data.message : __( 'Request failed.', 'pagelean' ) );
				}
				return json.data;
			} );
	}

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			node.setAttribute( k, attrs[ k ] );
		} );
		if ( text !== undefined && text !== null ) {
			node.textContent = String( text );
		}
		return node;
	}

	function size( bytes ) {
		if ( bytes === null || bytes === undefined ) {
			return '–';
		}
		if ( bytes < 1024 ) {
			return bytes + ' B';
		}
		if ( bytes < 1048576 ) {
			return ( bytes / 1024 ).toFixed( 1 ) + ' KB';
		}
		return ( bytes / 1048576 ).toFixed( 2 ) + ' MB';
	}

	/* ---------- Audit ---------- */
	var form = document.getElementById( 'pagelean-audit-form' );
	if ( form ) {
		var select = document.getElementById( 'pagelean-audit-page' );
		var custom = document.getElementById( 'pagelean-audit-url' );
		var out = document.getElementById( 'pagelean-audit-result' );

		select.addEventListener( 'change', function () {
			custom.hidden = select.value !== '';
			if ( ! custom.hidden ) {
				custom.focus();
			}
		} );

		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var url = select.value || custom.value;
			if ( ! url ) {
				custom.focus();
				return;
			}
			var btn = form.querySelector( 'button' );
			btn.disabled = true;
			out.textContent = '';
			out.appendChild( el( 'p', { class: 'pagelean-loading' }, __( 'Measuring… this can take up to a minute.', 'pagelean' ) ) );
			post( {
				action: 'pagelean_audit',
				url: url,
				compare: document.getElementById( 'pagelean-audit-compare' ).checked ? 1 : 0,
			} )
				.then( function ( data ) {
					renderAudit( out, data.before, data.after );
				} )
				.catch( function ( err ) {
					out.textContent = '';
					out.appendChild( el( 'div', { class: 'notice notice-error inline' } ) ).appendChild( el( 'p', {}, err.message ) );
				} )
				.finally( function () {
					btn.disabled = false;
				} );
		} );
	}

	function renderAudit( out, a, b ) {
		out.textContent = '';

		var metrics = [
			[ __( 'HTML size', 'pagelean' ), 'html_bytes', size ],
			[ __( 'Server response (HTML)', 'pagelean' ), 'response_ms', function ( v ) { return v + ' ms'; } ],
			[ __( 'DOM elements', 'pagelean' ), 'dom_nodes' ],
			[ __( 'DOM depth', 'pagelean' ), 'max_depth' ],
			[ __( 'Elementor elements', 'pagelean' ), 'elementor_elements' ],
			[ __( 'CSS files', 'pagelean' ), 'styles', function ( v ) { return v.length; } ],
			[ __( 'JavaScript files', 'pagelean' ), 'scripts', function ( v ) { return v.length; } ],
			[ __( 'Render-blocking scripts', 'pagelean' ), 'render_blocking_js' ],
			[ __( 'Elementor files', 'pagelean' ), 'elementor_assets' ],
			[ __( 'Elementor files size', 'pagelean' ), 'elementor_bytes', size ],
			[ __( 'Local CSS + JS size', 'pagelean' ), 'local_asset_bytes', size ],
			[ __( 'Inline CSS', 'pagelean' ), 'inline_style_bytes', size ],
			[ __( 'Inline JavaScript', 'pagelean' ), 'inline_script_bytes', size ],
			[ __( 'Google Fonts stylesheets', 'pagelean' ), 'google_fonts' ],
			[ __( 'Images', 'pagelean' ), 'images' ],
			[ __( 'Images without width/height', 'pagelean' ), 'images_no_size' ],
		];

		out.appendChild( el( 'h2', {}, __( 'Findings', 'pagelean' ) ) );
		var ul = el( 'ul', { class: 'pagelean-findings' } );
		a.findings.forEach( function ( f ) {
			ul.appendChild( el( 'li', { class: 'is-' + f.level }, f.text ) );
		} );
		out.appendChild( ul );

		out.appendChild( el( 'h2', {}, __( 'Measurements', 'pagelean' ) ) );
		var table = el( 'table', { class: 'widefat striped pagelean-table' } );
		var head = el( 'tr' );
		head.appendChild( el( 'th', {}, __( 'Metric', 'pagelean' ) ) );
		head.appendChild( el( 'th', {}, __( 'Now', 'pagelean' ) ) );
		if ( b ) {
			head.appendChild( el( 'th', {}, __( 'With PageLean settings', 'pagelean' ) ) );
		}
		table.appendChild( el( 'thead' ) ).appendChild( head );
		var tbody = el( 'tbody' );
		metrics.forEach( function ( m ) {
			var fmt = m[ 2 ] || function ( v ) { return v; };
			var tr = el( 'tr' );
			tr.appendChild( el( 'td', {}, m[ 0 ] ) );
			tr.appendChild( el( 'td', {}, fmt( a[ m[ 1 ] ] ) ) );
			if ( b ) {
				var cell = el( 'td', {}, fmt( b[ m[ 1 ] ] ) );
				var va = Array.isArray( a[ m[ 1 ] ] ) ? a[ m[ 1 ] ].length : a[ m[ 1 ] ];
				var vb = Array.isArray( b[ m[ 1 ] ] ) ? b[ m[ 1 ] ].length : b[ m[ 1 ] ];
				if ( m[ 1 ] !== 'response_ms' && typeof va === 'number' && vb < va ) {
					cell.className = 'pagelean-better';
				}
				tr.appendChild( cell );
			}
			tbody.appendChild( tr );
		} );
		table.appendChild( tbody );
		out.appendChild( table );
		if ( b ) {
			out.appendChild( el( 'p', { class: 'description' }, __( 'Server response time changes from request to request and is shown for information only.', 'pagelean' ) ) );
		}

		var widgets = Object.keys( a.widgets || {} );
		if ( widgets.length ) {
			out.appendChild( el( 'h2', {}, __( 'Widgets on this page', 'pagelean' ) ) );
			out.appendChild(
				el( 'p', {}, widgets.map( function ( w ) {
					return w + ' × ' + a.widgets[ w ];
				} ).join( ', ' ) )
			);
		}

		assetTable( out, __( 'CSS files', 'pagelean' ), a.styles );
		assetTable( out, __( 'JavaScript files', 'pagelean' ), a.scripts );
	}

	function assetTable( out, title, rows ) {
		var details = el( 'details', { class: 'pagelean-assets' } );
		details.appendChild( el( 'summary', {}, sprintf( '%1$s (%2$d)', title, rows.length ) ) );
		var table = el( 'table', { class: 'widefat striped' } );
		var head = el( 'tr' );
		[ __( 'Handle', 'pagelean' ), __( 'File', 'pagelean' ), __( 'Size', 'pagelean' ), __( 'Source', 'pagelean' ) ].forEach( function ( h ) {
			head.appendChild( el( 'th', {}, h ) );
		} );
		table.appendChild( el( 'thead' ) ).appendChild( head );
		var tbody = el( 'tbody' );
		rows.slice().sort( function ( x, y ) {
			return ( y.bytes || 0 ) - ( x.bytes || 0 );
		} ).forEach( function ( r ) {
			var tr = el( 'tr' );
			tr.appendChild( el( 'td', {}, r.handle || '–' ) );
			var file = el( 'td', { class: 'pagelean-url' }, r.url.replace( /^https?:\/\/[^/]+/, '' ) );
			tr.appendChild( file );
			tr.appendChild( el( 'td', {}, r.local ? size( r.bytes ) : __( 'external', 'pagelean' ) ) );
			var src = r.elementor ? 'Elementor' : ( r.local ? __( 'this site', 'pagelean' ) : __( 'other host', 'pagelean' ) );
			if ( r.blocking ) {
				src += ' · ' + __( 'render-blocking', 'pagelean' );
			}
			tr.appendChild( el( 'td', {}, src ) );
			tbody.appendChild( tr );
		} );
		table.appendChild( tbody );
		details.appendChild( table );
		out.appendChild( details );
	}

	/* ---------- Cleanup ---------- */
	var cleanup = document.getElementById( 'pagelean-cleanup' );
	if ( cleanup ) {
		var keepInput = document.getElementById( 'pagelean-keep' );
		var confirmBox = document.getElementById( 'pagelean-confirm' );

		var recount = function () {
			return post( { action: 'pagelean_cleanup', task: 'recount', keep: keepInput.value } ).then( function ( data ) {
				Object.keys( data.counts ).forEach( function ( task ) {
					var row = cleanup.querySelector( 'tr[data-task="' + task + '"]' );
					if ( row ) {
						row.querySelector( '.pagelean-count' ).textContent = Number( data.counts[ task ] ).toLocaleString();
						row.querySelector( '.pagelean-run' ).disabled = Number( data.counts[ task ] ) === 0 && task !== 'css_cache';
					}
				} );
			} );
		};
		document.getElementById( 'pagelean-recount' ).addEventListener( 'click', recount );

		cleanup.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '.pagelean-run' );
			if ( ! btn ) {
				return;
			}
			var row = btn.closest( 'tr' );
			var status = row.querySelector( '.pagelean-run-status' );
			var destructive = row.getAttribute( 'data-destructive' ) === '1';
			if ( destructive && ! confirmBox.checked ) {
				status.textContent = __( 'Tick the confirmation box above first.', 'pagelean' );
				confirmBox.focus();
				return;
			}
			btn.disabled = true;
			var total = 0;
			var step = function ( backupId ) {
				return post( {
					action: 'pagelean_cleanup',
					task: row.getAttribute( 'data-task' ),
					backup_id: backupId || '',
					keep: keepInput.value,
					confirmed: confirmBox.checked ? 1 : 0,
				} ).then( function ( data ) {
					total += data.removed;
					/* translators: 1: removed items, 2: remaining items. */
					status.textContent = sprintf( __( 'Removed %1$d, remaining %2$d…', 'pagelean' ), total, data.remaining );
					if ( ! data.done ) {
						return step( data.backup_id );
					}
					status.textContent = data.backup_id
						? /* translators: 1: removed items, 2: backup id. */ sprintf( __( 'Done. Removed %1$d. Backup: %2$s', 'pagelean' ), total, data.backup_id )
						: /* translators: %d: number of items. */ sprintf( __( 'Done (%d).', 'pagelean' ), total );
				} );
			};
			step( '' )
				.then( recount )
				.catch( function ( err ) {
					status.textContent = err.message;
					btn.disabled = false;
				} );
		} );
	}

	/* ---------- Widget scan ---------- */
	var scanBtn = document.getElementById( 'pagelean-scan' );
	if ( scanBtn ) {
		var scanStatus = document.getElementById( 'pagelean-scan-status' );
		scanBtn.addEventListener( 'click', function () {
			scanBtn.disabled = true;
			var step = function ( after ) {
				return post( { action: 'pagelean_scan', after: after } ).then( function ( data ) {
					/* translators: %d: number of documents. */
					scanStatus.textContent = sprintf( __( 'Scanned %d documents…', 'pagelean' ), data.scanned );
					if ( ! data.done ) {
						return step( data.last );
					}
					window.location.reload();
				} );
			};
			step( 0 ).catch( function ( err ) {
				scanStatus.textContent = err.message;
				scanBtn.disabled = false;
			} );
		} );
	}

	/* ---------- Confirm links ---------- */
	document.querySelectorAll( '.pagelean a[data-confirm]' ).forEach( function ( a ) {
		a.addEventListener( 'click', function ( e ) {
			// eslint-disable-next-line no-alert
			if ( ! window.confirm( a.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
} )();
