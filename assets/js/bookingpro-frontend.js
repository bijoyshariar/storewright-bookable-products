(function () {
	'use strict';

	var wrap = document.querySelector('.bookingpro-booking-wrap');
	if (!wrap) return;

	var productId    = wrap.dataset.productId;
	var disabledDays = JSON.parse(wrap.dataset.disabledDays || '[]');
	var dateInput    = document.getElementById('bookingpro-date');
	var timeInput    = document.getElementById('bookingpro-time');
	var slotsSection = wrap.querySelector('.bookingpro-slots-section');
	var slotsGrid    = document.getElementById('bookingpro-slots-grid');
	var form         = wrap.closest('form.cart');

	if (!dateInput || !form) return;

	var isFullDay  = !slotsSection;
	var dateStatus = document.getElementById('bookingpro-date-status');
	var submitBtn  = form ? form.querySelector('.single_add_to_cart_button') : null;

	dateInput.addEventListener('change', function () {
		var date = this.value;
		if (!date) return;

		if (disabledDays.length > 0) {
			var dayOfWeek = new Date(date + 'T12:00:00').getDay();
			if (disabledDays.indexOf(dayOfWeek) !== -1) {
				clearSlots();
				if (isFullDay) {
					setDateStatus(bookingpro_params.i18n.date_unavailable, false);
				} else {
					showMessage(bookingpro_params.i18n.no_slots, 'no-slots');
				}
				this.value = '';
				return;
			}
		}

		if (isFullDay) {
			timeInput.value = 'full-day';
			checkDate(date);
			return;
		}

		loadSlots(date);
	});

	function checkDate(date) {
		setDateStatus(bookingpro_params.i18n.loading, true);

		var data = new FormData();
		data.append('action', 'bookingpro_check_date');
		data.append('nonce', bookingpro_params.nonce);
		data.append('product_id', productId);
		data.append('date', date);

		fetch(bookingpro_params.ajax_url, {
			method: 'POST',
			body: data,
			credentials: 'same-origin'
		})
		.then(function (response) { return response.json(); })
		.then(function (result) {
			if (!result.success) {
				setDateStatus((result.data && result.data.message) || bookingpro_params.i18n.error, false);
				return;
			}

			if (!result.data.available) {
				setDateStatus(bookingpro_params.i18n.date_unavailable, false);
				return;
			}

			var text = bookingpro_params.i18n.date_available;
			if (result.data.remaining !== '' && typeof result.data.remaining !== 'undefined') {
				text += ' (' + bookingpro_params.i18n.remaining.replace('%d', result.data.remaining) + ')';
			}
			setDateStatus(text, true, result.data.price_html);
		})
		.catch(function () {
			setDateStatus(bookingpro_params.i18n.error, false);
		});
	}

	function setDateStatus(text, available, priceHtml) {
		if (!dateStatus) return;
		dateStatus.style.display = '';
		dateStatus.className = 'bookingpro-date-status ' + (available ? 'is-available' : 'is-unavailable');
		dateStatus.textContent = text;

		if (priceHtml) {
			var priceSpan = document.createElement('span');
			priceSpan.className = 'bookingpro-date-price';
			priceSpan.innerHTML = ' ' + priceHtml;
			dateStatus.appendChild(priceSpan);
		}

		if (submitBtn && isFullDay) {
			submitBtn.disabled = !available;
			submitBtn.classList.toggle('disabled', !available);
		}
	}

	if (form) {
		form.addEventListener('submit', function (e) {
			if (!dateInput.value) {
				e.preventDefault();
				alert(bookingpro_params.i18n.select_date);
				dateInput.focus();
				return;
			}
			if (!timeInput.value) {
				e.preventDefault();
				alert(bookingpro_params.i18n.select_time);
				return;
			}
		});
	}

	function loadSlots(date) {
		clearSlots();
		showLoading(true);

		if (slotsSection) {
			slotsSection.style.display = '';
		}

		var data = new FormData();
		data.append('action', 'bookingpro_get_slots');
		data.append('nonce', bookingpro_params.nonce);
		data.append('product_id', productId);
		data.append('date', date);

		fetch(bookingpro_params.ajax_url, {
			method: 'POST',
			body: data,
			credentials: 'same-origin'
		})
		.then(function (response) {
			return response.json();
		})
		.then(function (result) {
			showLoading(false);

			if (!result.success) {
				showMessage(result.data.message || bookingpro_params.i18n.error, 'error');
				return;
			}

			var slots = result.data.slots;
			if (!slots || slots.length === 0) {
				showMessage(bookingpro_params.i18n.no_slots, 'no-slots');
				return;
			}

			renderSlots(slots);
		})
		.catch(function () {
			showLoading(false);
			showMessage(bookingpro_params.i18n.error, 'error');
		});
	}

	function renderSlots(slots) {
		if (!slotsGrid) return;

		timeInput.value = '';

		slots.forEach(function (slot) {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'bookingpro-slot';
			btn.textContent = slot.label;
			btn.dataset.time = slot.time;

			if (!slot.available) {
				btn.classList.add('unavailable');
				btn.title = bookingpro_params.i18n.fully_booked;
			} else {
				btn.addEventListener('click', function () {
					var selected = slotsGrid.querySelector('.bookingpro-slot.selected');
					if (selected) {
						selected.classList.remove('selected');
					}
					this.classList.add('selected');
					timeInput.value = this.dataset.time;
				});
			}

			slotsGrid.appendChild(btn);
		});
	}

	function clearSlots() {
		if (!slotsGrid) return;
		slotsGrid.innerHTML = '';
		if (timeInput) timeInput.value = '';
	}

	function showLoading(show) {
		if (!slotsGrid) return;

		var loader = slotsGrid.querySelector('.bookingpro-loading');
		if (show) {
			if (!loader) {
				var div = document.createElement('div');
				div.className = 'bookingpro-loading';
				div.innerHTML = '<span class="bookingpro-spinner"></span><span>' + bookingpro_params.i18n.loading + '</span>';
				slotsGrid.appendChild(div);
			}
		} else if (loader) {
			loader.remove();
		}
	}

	function showMessage(text, type) {
		if (!slotsGrid) return;
		var cls = type === 'error' ? 'bookingpro-error' : 'bookingpro-no-slots';
		var div = document.createElement('div');
		div.className = cls;
		div.textContent = text;
		slotsGrid.appendChild(div);
	}
})();
