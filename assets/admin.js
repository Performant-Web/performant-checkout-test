( function () {
	const text = window.perfchkAdmin;
	const button = document.getElementById( 'perfchk-run' );
	if ( ! button ) {
		return;
	}
	const copy = document.getElementById( 'perfchk-copy' );
	if ( copy && window.navigator.clipboard ) {
		copy.hidden = false;
		copy.addEventListener( 'click', function () {
			const area = document.getElementById( 'perfchk-diagnostics-text' );
			window.navigator.clipboard.writeText( area.value ).then( function () {
				document.getElementById( 'perfchk-copied' ).textContent = text.copied;
			} ).catch( function () {
				// A refused write leaves the text one select-all away: the textarea is the fallback (issue #37).
				area.focus();
				area.select();
			} );
		} );
	}
	const form = document.getElementById( 'perfchk-settings' );
	if ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			const box = document.getElementById( 'perfchk-settings-notice' );
			const say = function ( kind, message ) {
				const notice = document.createElement( 'div' );
				notice.className = 'notice notice-' + kind + ' inline';
				const p = document.createElement( 'p' );
				p.textContent = message;
				notice.appendChild( p );
				box.replaceChildren( notice );
			};
			const showNext = function ( nextText ) {
				let line = document.getElementById( 'perfchk-next' );
				if ( ! nextText ) {
					if ( line ) {
						line.remove();
					}
					return;
				}
				if ( ! line ) {
					line = document.createElement( 'p' );
					line.className = 'description';
					line.id = 'perfchk-next';
					form.elements.schedule.insertAdjacentElement( 'afterend', line );
				}
				line.textContent = nextText;
			};
			const data = {
				schedule: form.elements.schedule.value,
				alert_enabled: form.elements.alert_enabled.checked,
				alert_email: form.elements.alert_email.value,
				keep_data: form.elements.keep_data.checked,
			};
			// The boxes exist only when the Run now picker does; otherwise the stored list is kept.
			const boxes = form.querySelectorAll( 'input[name="schedule_paths[]"]' );
			if ( boxes.length ) {
				data.schedule_paths = Array.from( boxes ).filter( function ( box ) {
					return box.checked;
				} ).map( function ( box ) {
					return box.value;
				} );
			}
			window.wp.apiFetch( {
				path: '/performant-checkout-test/v1/settings',
				method: 'POST',
				data: data,
			} ).then( function ( data ) {
				form.elements.alert_email.value = data.address;
				showNext( data.next_text );
				say( 'success', text.saved );
			} ).catch( function ( error ) {
				say( 'error', error && error.message ? error.message : '' );
			} );
		} );
	}
	const progress = document.getElementById( 'perfchk-progress' );
	const errorBox = document.getElementById( 'perfchk-error' );
	let timer = null;

	function showError( message ) {
		const notice = document.createElement( 'div' );
		notice.className = 'notice notice-error inline';
		const p = document.createElement( 'p' );
		p.textContent = text.failed + ' ' + message;
		notice.appendChild( p );
		errorBox.replaceChildren( notice );
	}

	// A step added through perfchk_steps has no label here: show its key, as stored.
	function stepLabel( key ) {
		return Object.prototype.hasOwnProperty.call( text.steps, key ) ? text.steps[ key ] : key;
	}

	function poll() {
		window.wp.apiFetch( { path: '/performant-checkout-test/v1/results' } ).then( function ( data ) {
			progress.textContent = data.running ? stepLabel( data.running.step ) : '';
		} ).catch( function () {} );
	}

	// The table is rendered by the server (dates in the site's timezone, escaped): take it from a fresh page.
	function refreshTable() {
		return window.fetch( window.location.href, { credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.text();
			} )
			.then( function ( html ) {
				const doc = new window.DOMParser().parseFromString( html, 'text/html' );
				[ 'perfchk-results', 'perfchk-empty' ].forEach( function ( id ) {
					const fresh = doc.getElementById( id );
					const old = document.getElementById( id );
					if ( fresh && old ) {
						old.replaceWith( fresh );
					}
				} );
			} );
	}

	button.addEventListener( 'click', function () {
		button.disabled = true;
		button.textContent = text.running;
		errorBox.replaceChildren();
		timer = window.setInterval( poll, 2000 );
		const picker = document.getElementById( 'perfchk-path' );
		const request = { path: '/performant-checkout-test/v1/run', method: 'POST' };
		if ( picker ) {
			request.data = { path: picker.value };
		}
		window.wp.apiFetch( request )
			.then( refreshTable )
			.catch( function ( error ) {
				showError( error && error.message ? error.message : '' );
			} )
			.finally( function () {
				window.clearInterval( timer );
				progress.textContent = '';
				button.disabled = false;
				button.textContent = text.runNow;
			} );
	} );
}() );
