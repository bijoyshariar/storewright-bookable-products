(function ($) {
	'use strict';

	function toggleBookingFields() {
		var enabled = $('#_bookingpro_enabled').is(':checked');
		$('.bookingpro-booking-fields').toggle(enabled);
	}

	$(document).ready(function () {
		toggleBookingFields();
		$('#_bookingpro_enabled').on('change', toggleBookingFields);
	});
})(jQuery);
