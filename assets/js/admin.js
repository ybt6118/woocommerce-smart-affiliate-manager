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

		// Reports: tick affiliates and export them.
		var $exportForm = $('#wsam-affiliate-export');
		if ($exportForm.length) {
			var $exportBtn = $('#wsam-export-selected');
			var $checks = $exportForm.find('.wsam-aff-check');
			var $all = $('#wsam-aff-check-all');
			var syncExport = function () {
				var n = $checks.filter(':checked').length;
				$exportBtn.prop('disabled', n === 0);
				$all.prop('checked', n > 0 && n === $checks.length);
			};
			$checks.on('change', syncExport);
			$all.on('change', function () {
				$checks.prop('checked', this.checked);
				syncExport();
			});
			syncExport();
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
