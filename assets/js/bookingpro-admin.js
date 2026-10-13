(function ($) {
	'use strict';

	function toggleBookingFields() {
		var enabled = $('#_bookingpro_enabled').is(':checked');
		$('.bookingpro-booking-fields').toggle(enabled);
	}

	function toggleRowInputs($row) {
		var type = $row.find('.bookingpro-rule-type').val();
		$row.find('.bookingpro-rule-day').toggle(type === 'day');
		$row.find('.bookingpro-rule-from').toggle(type !== 'day');
		$row.find('.bookingpro-rule-to').toggle(type === 'daterange');
		$row.find('.bookingpro-rule-repeat-label').toggle(type !== 'day');
	}

	$(document).ready(function () {
		toggleBookingFields();
		$('#_bookingpro_enabled').on('change', toggleBookingFields);

		$('.bookingpro-rules-wrap').each(function () {
			var $wrap = $(this);
			var counter = $wrap.find('.bookingpro-rules-rows .bookingpro-rule-row').length;

			$wrap.on('click', '.bookingpro-add-rule', function (e) {
				e.preventDefault();
				var template = $wrap.find('.bookingpro-rule-template').html();
				var html = template.replace(/__i__/g, 'new' + counter++);
				var $row = $(html);
				$wrap.find('.bookingpro-rules-rows').append($row);
				toggleRowInputs($row);
			});

			$wrap.on('click', '.bookingpro-remove-rule', function (e) {
				e.preventDefault();
				$(this).closest('.bookingpro-rule-row').remove();
			});

			$wrap.on('change', '.bookingpro-rule-type', function () {
				toggleRowInputs($(this).closest('.bookingpro-rule-row'));
			});
		});
	});
})(jQuery);
