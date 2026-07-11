/* WooCommerce Smart Affiliate Manager - admin scripts */
(function ($) {
	'use strict';
	$(function () {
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
