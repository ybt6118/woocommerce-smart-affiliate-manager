/* WooCommerce Smart Affiliate Manager — Share & Earn (customer sharing) */
(function ($) {
	'use strict';

	var cfg = window.wsamShare || {};
	var i18n = cfg.i18n || {};

	function text(key, fallback) {
		return i18n[key] || fallback;
	}

	function feedback($box, message, isError) {
		$box.find('.wsam-share-feedback')
			.text(message || '')
			.toggleClass('is-error', !!isError)
			.toggleClass('is-success', !!message && !isError);
	}

	function post(action, data) {
		return $.post(cfg.ajaxUrl, $.extend({ action: action, nonce: cfg.nonce }, data));
	}

	function productId($box) {
		return parseInt($box.attr('data-product'), 10) || 0;
	}

	function errorMessage(jqXHR) {
		if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
			return jqXHR.responseJSON.data.message;
		}
		return text('error', 'Something went wrong. Please try again.');
	}

	/**
	 * Fetch (and cache on the box) the customer's trackable share link.
	 */
	function activate($box) {
		var cached = $box.data('wsamShareData');
		if (cached) {
			return $.Deferred().resolve(cached).promise();
		}
		return post('wsam_share_activate', { product_id: productId($box) })
			.then(function (res) {
				if (!res || !res.success) {
					return $.Deferred().reject().promise();
				}
				var data = res.data;
				$box.data('wsamShareData', data);
				$box.attr('data-status', 'ready');
				$box.find('.wsam-share-url').val(data.url);
				$box.find('.wsam-share-whatsapp').attr('href', data.whatsapp);
				$box.find('.wsam-share-activate').hide();
				$box.find('.wsam-share-body').prop('hidden', false);
				return data;
			});
	}

	// "Get my share link" — enrols the customer, then reveals the channels.
	$(document).on('click', '.wsam-share-activate-btn', function () {
		var $btn = $(this);
		var $box = $btn.closest('.wsam-share-earn');
		var label = $btn.text();

		$btn.prop('disabled', true).text(text('working', 'Working…'));
		activate($box)
			.done(function (data) {
				feedback($box, data.activated || '', false);
			})
			.fail(function (jqXHR) {
				$btn.prop('disabled', false).text(label);
				feedback($box, errorMessage(jqXHR), true);
			});
	});

	// WhatsApp — the anchor opens normally; we log the share in the background.
	$(document).on('click', '.wsam-share-whatsapp', function () {
		var $box = $(this).closest('.wsam-share-earn');
		post('wsam_share_log', { product_id: productId($box), channel: 'whatsapp' });
	});

	// Copy link.
	$(document).on('click', '.wsam-share-copy', function () {
		var $box = $(this).closest('.wsam-share-earn');
		var $input = $box.find('.wsam-share-url');
		var value = $input.val();

		function done() {
			feedback($box, text('copied', 'Link copied!'), false);
			post('wsam_share_log', { product_id: productId($box), channel: 'copy' });
		}

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(value).then(done, function () {
				$input.trigger('select');
				feedback($box, text('copyFailed', 'Press Ctrl/Cmd + C to copy the selected link.'), true);
			});
			return;
		}

		$input.trigger('select');
		try {
			if (document.execCommand('copy')) {
				done();
				return;
			}
		} catch (e) {
			// Fall through to the manual hint.
		}
		feedback($box, text('copyFailed', 'Press Ctrl/Cmd + C to copy the selected link.'), true);
	});

	// Toggle the email form.
	$(document).on('click', '.wsam-share-email-toggle', function () {
		var $box = $(this).closest('.wsam-share-earn');
		var $form = $box.find('.wsam-share-email-form');
		$form.prop('hidden', !$form.prop('hidden'));
		if (!$form.prop('hidden')) {
			$form.find('.wsam-share-recipients').trigger('focus');
		}
	});

	// Send the share email.
	$(document).on('click', '.wsam-share-send', function () {
		var $btn = $(this);
		var $box = $btn.closest('.wsam-share-earn');
		var $form = $box.find('.wsam-share-email-form');
		var recipients = ($form.find('.wsam-share-recipients').val() || '').trim();
		var note = $form.find('.wsam-share-note').val() || '';
		var label = $btn.text();

		if (!recipients) {
			feedback($box, text('noEmail', 'Please enter at least one email address.'), true);
			return;
		}

		$btn.prop('disabled', true).text(text('sending', 'Sending…'));

		post('wsam_share_email', {
			product_id: productId($box),
			recipients: recipients,
			note: note
		})
			.done(function (res) {
				if (res && res.success) {
					feedback($box, res.data.message, false);
					$form.find('.wsam-share-recipients').val('');
					$form.find('.wsam-share-note').val('');
					$form.prop('hidden', true);
				} else {
					feedback($box, text('error', 'Something went wrong. Please try again.'), true);
				}
			})
			.fail(function (jqXHR) {
				feedback($box, errorMessage(jqXHR), true);
			})
			.always(function () {
				$btn.prop('disabled', false).text(label);
			});
	});

})(jQuery);
