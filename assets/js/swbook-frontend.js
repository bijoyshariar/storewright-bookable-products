( function () {
	'use strict';

	var params = window.swbookParams;
	var wrap = document.querySelector( '.swbook-booking' );
	if ( ! wrap || ! params ) {
		return;
	}

	var productId = wrap.dataset.productId;
	var closedDays = JSON.parse( wrap.dataset.closedDays || '[]' );
	var dateInput = wrap.querySelector( '#swbook-date' );
	var slotInput = wrap.querySelector( '#swbook-slot' );
	var slotsSection = wrap.querySelector( '.swbook-slots' );
	var slotsGrid = wrap.querySelector( '.swbook-slots-grid' );
	var message = wrap.querySelector( '.swbook-message' );
	var form = wrap.closest( 'form.cart' );
	var requestId = 0;

	if ( ! dateInput || ! slotInput || ! form ) {
		return;
	}

	function showMessage( text, isError ) {
		message.textContent = text;
		message.hidden = ! text;
		message.classList.toggle( 'swbook-message--error', !! isError );
	}

	function clearSlots() {
		slotsGrid.textContent = '';
		slotsSection.hidden = true;
		slotInput.value = '';
	}

	function selectSlot( button ) {
		var buttons = slotsGrid.querySelectorAll( '.swbook-slot' );
		Array.prototype.forEach.call( buttons, function ( other ) {
			other.classList.remove( 'is-selected' );
			other.setAttribute( 'aria-pressed', 'false' );
		} );
		button.classList.add( 'is-selected' );
		button.setAttribute( 'aria-pressed', 'true' );
		slotInput.value = button.dataset.slot;
		showMessage( '' );
	}

	function renderSlots( slots, capacity ) {
		var open = [];

		slots.forEach( function ( slot ) {
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'swbook-slot';
			button.dataset.slot = slot.slot;
			button.setAttribute( 'aria-pressed', 'false' );
			button.textContent = slot.label;

			if ( ! slot.available ) {
				button.disabled = true;
				button.classList.add( 'is-full' );
				button.title = params.i18n.full;
			} else {
				open.push( button );
				if ( capacity > 1 ) {
					var left = document.createElement( 'span' );
					left.className = 'swbook-slot-left';
					left.textContent = params.i18n.left.replace( '%d', slot.remaining );
					button.appendChild( left );
				}
				button.addEventListener( 'click', function () {
					selectSlot( button );
				} );
			}

			slotsGrid.appendChild( button );
		} );

		slotsSection.hidden = false;

		if ( ! open.length ) {
			showMessage( params.i18n.noSlots );
		} else if ( slots.length === 1 ) {
			selectSlot( open[ 0 ] );
		}
	}

	function loadSlots( date ) {
		var current = ++requestId;
		var url = new URL( params.restUrl, window.location.href );
		url.searchParams.set( 'product_id', productId );
		url.searchParams.set( 'date', date );

		clearSlots();
		showMessage( params.i18n.loading );

		window
			.fetch( url.toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( response ) {
				return response.json().then( function ( body ) {
					return { ok: response.ok, body: body };
				} );
			} )
			.then( function ( result ) {
				if ( current !== requestId ) {
					return;
				}
				if ( ! result.ok ) {
					showMessage( ( result.body && result.body.message ) || params.i18n.error, true );
					return;
				}
				if ( ! result.body.slots || ! result.body.slots.length ) {
					showMessage( params.i18n.noSlots );
					return;
				}
				showMessage( '' );
				renderSlots( result.body.slots, result.body.capacity );
			} )
			.catch( function () {
				if ( current === requestId ) {
					showMessage( params.i18n.error, true );
				}
			} );
	}

	dateInput.addEventListener( 'change', function () {
		var date = dateInput.value;

		clearSlots();
		showMessage( '' );
		if ( ! date ) {
			return;
		}

		if ( closedDays.length ) {
			var weekday = new Date( date + 'T12:00:00' ).getDay();
			if ( closedDays.indexOf( weekday ) !== -1 ) {
				requestId++;
				showMessage( params.i18n.closedDay, true );
				return;
			}
		}

		loadSlots( date );
	} );

	form.addEventListener( 'submit', function ( event ) {
		if ( ! dateInput.value ) {
			event.preventDefault();
			showMessage( params.i18n.selectDate, true );
			dateInput.focus();
			return;
		}
		if ( ! slotInput.value ) {
			event.preventDefault();
			showMessage( params.i18n.selectSlot, true );
		}
	} );
} )();
