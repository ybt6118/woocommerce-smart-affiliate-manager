/* WooCommerce Smart Affiliate Manager — store credit at the cart & checkout */
(function ($) {
	'use strict';

	var cfg = window.wsamCredit || {};
	var i18n = cfg.i18n || {};

	function text(key, fallback) {
		return i18n[key] || fallback;
	}

	function errorMessage(jqXHR) {
		if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
			return jqXHR.responseJSON.data.message;
		}
		return text('error', 'Something went wrong. Please reload and try again.');
	}

	$(document).on('click', '.wsam-credit-toggle', function () {
		var $btn = $(this);
		var apply = $btn.attr('data-apply') === '1' ? '1' : '0';

		$btn.prop('disabled', true).text(text('working', 'Working…'));

		$.post(cfg.ajaxUrl, {
			action: 'wsam_toggle_credit',
			nonce: $btn.attr('data-nonce'),
			apply: apply
		})
			.done(function () {
				if ($('form.checkout').length) {
					// Let WooCommerce redraw the totals it owns, then re-enable.
					$(document.body).trigger('update_checkout');
					$(document.body).one('updated_checkout', function () {
						$('.wsam-credit-toggle').prop('disabled', false);
					});
				} else {
					window.location.reload();
				}
			})
			.fail(function (jqXHR) {
				$btn.prop('disabled', false);
				window.alert(errorMessage(jqXHR));
			});
	});
})(jQuery);
