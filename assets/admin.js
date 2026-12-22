/**
 * Small conveniences for the plugin's own screens. Everything also works
 * without this file. Talks only to this site's admin-ajax.php.
 */
( function () {
	'use strict';

	var texts = window.aivdAdmin || {};

	function post( data ) {
		return window.fetch( texts.ajax, {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams( data ),
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( answer ) {
			if ( ! answer || ! answer.success ) {
				throw new Error( 'aivd' );
			}
			return answer.data;
		} );
	}

	/* Copy button, hidden unless this script runs. */
	document.querySelectorAll( '[data-aivd-copy]' ).forEach( function ( button ) {
		var field = document.getElementById( button.getAttribute( 'data-aivd-copy' ) );
		var status = button.parentNode.querySelector( '[data-aivd-copy-status]' );
		var label = button.getAttribute( 'data-aivd-lines' );

		// The whole text or, with a label, only what follows it on each line.
		function wanted() {
			if ( ! label ) {
				return field.value;
			}
			return field.value.split( '\n' ).filter( function ( line ) {
				return 0 === line.indexOf( label + ':' );
			} ).map( function ( line ) {
				return line.slice( label.length + 1 ).trim();
			} ).filter( Boolean ).join( '\n' );
		}

		function done( ok ) {
			status.textContent = ok ? texts.copied : texts.notCopied;
		}
		function fallback() {
			var ok = false;
			var source = field;
			if ( label ) {
				source = document.createElement( 'textarea' );
				source.value = wanted();
				document.body.appendChild( source );
			}
			source.focus();
			source.select();
			try {
				ok = document.execCommand( 'copy' );
			} catch ( e ) {}
			if ( label ) {
				document.body.removeChild( source );
				button.focus();
			}
			done( ok );
		}

		button.hidden = false;
		button.addEventListener( 'click', function () {
			status.textContent = '';
			if ( window.navigator.clipboard && window.isSecureContext ) {
				window.navigator.clipboard.writeText( wanted() ).then( function () {
					done( true );
				}, fallback );
			} else {
				fallback();
			}
		} );
	} );

	/* Analysis: one batch after another while the screen stays open. */
	var overview = document.querySelector( '[data-aivd-scan]' );
	if ( overview ) {
		var stopped = false;
		var waits = 0;

		var step = function () {
			if ( stopped ) {
				return;
			}
			post( { action: 'aivd_scan_step', _ajax_nonce: overview.getAttribute( 'data-aivd-scan' ) } ).then( function ( data ) {
				if ( stopped ) {
					return;
				}
				// Do not pull a button from under somebody who is using the keyboard.
				if ( ! overview.contains( document.activeElement ) || ! data.running ) {
					overview.innerHTML = data.html;
				}
				waits = data.busy ? waits + 1 : 0;
				if ( data.running && waits < 20 ) {
					window.setTimeout( step, data.busy ? 5000 : 300 );
				}
			} ).catch( function () {
				var note = document.createElement( 'p' );
				note.className = 'aivd-status aivd-status--stale';
				note.setAttribute( 'role', 'alert' );
				note.textContent = texts.paused;
				overview.appendChild( note );
			} );
		};

		overview.addEventListener( 'submit', function () {
			stopped = true;
		} );
		window.setTimeout( step, 300 );
	}

	/* Box in the editors. */
	var box = document.querySelector( '[data-aivd-box]' );
	if ( box ) {
		var body = box.querySelector( '[data-aivd-box-body]' );
		var unsaved = box.querySelector( '[data-aivd-unsaved]' );
		var editor = window.wp && window.wp.data && window.wp.data.select ? window.wp.data.select( 'core/editor' ) : null;
		var isBlockEditor = document.body.classList.contains( 'block-editor-page' ) && editor;

		var refresh = function () {
			post( {
				action: 'aivd_box',
				post_id: box.getAttribute( 'data-aivd-box' ),
				_wpnonce: box.getAttribute( 'data-aivd-nonce' ),
			} ).then( function ( data ) {
				body.innerHTML = data.html;
			} ).catch( function () {
				unsaved.textContent = texts.failed;
				unsaved.hidden = false;
			} );
		};
		var showDirty = function ( dirty ) {
			// Without a result there is nothing to warn about.
			dirty = dirty && !! body.querySelector( '[data-aivd-recheck]' );
			if ( unsaved.hidden === dirty ) {
				unsaved.textContent = texts.unsaved;
				unsaved.hidden = ! dirty;
			}
		};

		box.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-aivd-recheck]' ) ) {
				event.preventDefault();
				refresh();
			}
		} );

		if ( isBlockEditor ) {
			var saving = false;
			window.wp.data.subscribe( function () {
				var now = editor.isSavingPost() && ! editor.isAutosavingPost();
				if ( saving && ! now && editor.didPostSaveRequestSucceed() ) {
					refresh();
				}
				saving = now;
				showDirty( !! editor.isEditedPostDirty() );
			} );
		} else {
			var title = document.getElementById( 'title' );
			var content = document.getElementById( 'content' );
			var before = [ title && title.value, content && content.value ].join( '\n' );
			window.setInterval( function () {
				var visual = window.tinymce && window.tinymce.get( 'content' );
				var dirty = visual && ! visual.isHidden() ? visual.isDirty() || ( title && 0 !== before.indexOf( title.value + '\n' ) ) : before !== [ title && title.value, content && content.value ].join( '\n' );
				showDirty( !! dirty );
			}, 2000 );
		}
	}
}() );
