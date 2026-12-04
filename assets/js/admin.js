/* WooCommerce Smart Affiliate Manager - admin scripts */
(function ($) {
	'use strict';
	$(function () {
		// Tier free gifts: add / remove gift rows.
		var $rows = $('#wsam-gift-rows');
		if ($rows.length) {
			$('#wsam-gift-add').on('click', function () {
				var i = parseInt($rows.attr('data-next'), 10) || 0;
				var html = $('#wsam-gift-row-template').html().replace(/__i__/g, i);
				$rows.attr('data-next', i + 1).append(html);
				$(document.body).trigger('wc-enhanced-select-init');
			});
			$rows.on('click', '.wsam-gift-remove', function () {
				var $row = $(this).closest('.wsam-gift-row');
				if ($rows.find('.wsam-gift-row').length > 1) {
					$row.remove();
				} else {
					$row.find('select').val('').trigger('change');
					$row.find('input[type=number]').val(1);
				}
			});
		}

		// Confirm destructive bulk actions.
		$('form').on('submit', function () {
			var action = $(this).find('select[name="action"]').val();
			if (action === 'delete') {
				return window.confirm('Are you sure you want to delete the selected items?');
			}
			return true;
		});
	});
})(jQuery);
