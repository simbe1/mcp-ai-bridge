/**
 * MCP AI Bridge settings screen behaviour.
 *
 * Plain ES2017 against wp-api-fetch: there is deliberately no build step, so the
 * plugin folder is the distributable artifact.
 */
( function () {
	'use strict';

	var config = window.mcpAiBridge || {};
	var SNIPPETS = [
		'.mcp-ai-bridge__endpoint',
		'.mcp-ai-bridge__snippet'
	];

	/**
	 * Copies text to the clipboard.
	 *
	 * The async Clipboard API is unavailable on non-HTTPS origins, which is
	 * exactly the case on a fresh local install, so a selection-based fallback
	 * is kept.
	 *
	 * @param {string} text Text to place on the clipboard.
	 * @return {Promise<boolean>} Whether the copy succeeded.
	 */
	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text ).then(
				function () {
					return true;
				},
				function () {
					return legacyCopy( text );
				}
			);
		}

		return Promise.resolve( legacyCopy( text ) );
	}

	/**
	 * Copies via a temporary selection and execCommand.
	 *
	 * @param {string} text Text to place on the clipboard.
	 * @return {boolean} Whether the copy succeeded.
	 */
	function legacyCopy( text ) {
		var area = document.createElement( 'textarea' );

		area.value = text;
		area.setAttribute( 'readonly', 'readonly' );
		area.style.position = 'fixed';
		area.style.opacity = '0';

		document.body.appendChild( area );
		area.select();

		var copied = false;

		try {
			copied = document.execCommand( 'copy' );
		} catch ( error ) {
			copied = false;
		}

		document.body.removeChild( area );

		return copied;
	}

	/**
	 * Shows a transient confirmation next to an element.
	 *
	 * @param {Element} anchor Element to place the confirmation after.
	 * @param {string}  message Text to display.
	 */
	function flash( anchor, message ) {
		var state = anchor.parentNode.querySelector( '.mcp-ai-bridge__copy-state' );

		if ( ! state ) {
			state = document.createElement( 'span' );
			state.className = 'mcp-ai-bridge__copy-state';
			anchor.parentNode.appendChild( state );
		}

		state.textContent = message;
		state.classList.add( 'is-visible' );

		window.clearTimeout( state.timer );
		state.timer = window.setTimeout( function () {
			state.classList.remove( 'is-visible' );
		}, 2000 );
	}

	/**
	 * Wires a click handler onto every snippet and the endpoint.
	 */
	function bindCopyHandlers() {
		var text;

		SNIPPETS.forEach( function ( selector ) {
			Array.prototype.forEach.call(
				document.querySelectorAll( selector ),
				function ( node ) {
					node.setAttribute( 'title', 'Click to copy' );
					node.style.cursor = 'pointer';

					node.addEventListener( 'click', function () {
						if ( selector === '.mcp-ai-bridge__endpoint' ) {
							text = node.textContent.trim();
						} else {
							// Code blocks carry indentation from the template; strip
							// it so the copied text is usable as-is.
							text = node.textContent
								.replace( /^\s+/, '' )
								.replace( /\n\t+/g, '\n' )
								.replace( /\s+$/, '' );
						}

						copyText( text ).then( function ( copied ) {
							flash(
								node,
								copied
									? 'Copied'
									: 'Press Ctrl+C to copy'
							);
						} );
					} );
				}
			);
		} );
	}

	/**
	 * Warns before navigating away with unsaved changes.
	 */
	function bindUnsavedWarning() {
		var form = document.querySelector( '.mcp-ai-bridge form' );

		if ( ! form ) {
			return;
		}

		var initial = new FormData( form ).toString();

		form.addEventListener( 'change', function () {
			if ( new FormData( form ).toString() === initial ) {
				return;
			}

			window.addEventListener( 'beforeunload', function ( event ) {
				event.preventDefault();
				// Browsers ignore the text; the confirmation is what matters.
				event.returnValue = '';
			} );
		} );
	}

	/**
	 * Keeps the numeric bounds in step with the server-side clamps.
	 *
	 * The server is authoritative; this only stops the browser from submitting a
	 * value it is going to reject.
	 */
	function bindNumericValidation() {
		Array.prototype.forEach.call(
			document.querySelectorAll( '.mcp-ai-bridge input[type="number"]' ),
			function ( input ) {
				input.addEventListener( 'change', function () {
					var min = parseInt( input.getAttribute( 'min' ), 10 );
					var max = parseInt( input.getAttribute( 'max' ), 10 );
					var value = parseInt( input.value, 10 );

					if ( isNaN( value ) ) {
						input.setCustomValidity( 'Enter a number.' );
						return;
					}

					if ( ! isNaN( min ) && value < min ) {
						input.setCustomValidity( 'The minimum is ' + min + '.' );
						return;
					}

					if ( ! isNaN( max ) && value > max ) {
						input.setCustomValidity( 'The maximum is ' + max + '.' );
						return;
					}

					input.setCustomValidity( '' );
				} );
			}
		);
	}

	/**
	 * Verifies the endpoint answers, so an operator sees a real result.
	 *
	 * An unauthenticated request is expected to fail with 401, which still
	 * proves the route is registered and reachable.
	 */
	function probeEndpoint() {
		var target = document.querySelector( '.mcp-ai-bridge__endpoint' );

		if ( ! target || ! config.restUrl || ! window.fetch ) {
			return;
		}

		window
			.fetch( target.textContent.trim(), {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json, text/event-stream'
				},
				body: JSON.stringify( {
					jsonrpc: '2.0',
					id: 1,
					method: 'initialize',
					params: {
						protocolVersion: '2025-06-18',
						capabilities: {},
						clientInfo: { name: 'mcp-ai-bridge-admin', version: '1.2.5' }
					}
				} )
			} )
			.then( function ( response ) {
				if ( 401 === response.status ) {
					target.setAttribute(
						'data-status',
						'reachable-auth-required'
					);
				} else if ( response.ok ) {
					target.setAttribute( 'data-status', 'reachable' );
				} else {
					target.setAttribute( 'data-status', 'unreachable' );
				}
			} )
			.catch( function () {
				// A failure here is not an error: the admin screen already lists
				// connectivity in the status table above.
				target.setAttribute( 'data-status', 'unknown' );
			} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		bindCopyHandlers();
		bindUnsavedWarning();
		bindNumericValidation();
		probeEndpoint();
	} );
}() );
