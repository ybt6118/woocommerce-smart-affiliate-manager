/* WooCommerce Smart Affiliate Manager - public scripts */
(function ($) {
	'use strict';

	$(function () {
		// Tab switching.
		function activateTab(tab) {
			if (!tab || !$('.wsam-tab[data-tab="' + tab + '"]').length) { return; }
			$('.wsam-tab').removeClass('active');
			$('.wsam-tab[data-tab="' + tab + '"]').addClass('active');
			$('.wsam-panel').removeClass('active');
			$('.wsam-panel[data-panel="' + tab + '"]').addClass('active');
		}
		$('.wsam-tabs').on('click', '.wsam-tab', function (e) {
			e.preventDefault();
			activateTab($(this).data('tab'));
		});

		// Open the tab named in the URL hash (e.g. after a link action redirects
		// to #links) so the user stays exactly where they were.
		if (window.location.hash) {
			activateTab(window.location.hash.replace('#', ''));
		}

		// After a Previous / Next tap, return to the history tables.
		if (/[?&]wsam_[rp]page=/.test(window.location.search) && $('.wsam-reports').is(':visible')) {
			$('.wsam-reports')[0].scrollIntoView();
		}

		// Bulk select: header checkbox toggles all rows; keep a live count.
		function bulkCount() {
			var n = $('.wsam-row-check:checked').length;
			var word = (window.wsamPublic && wsamPublic.selected) || 'selected';
			$('.wsam-bulk-count').text(n ? (n + ' ' + word) : '');
		}
		$(document).on('change', '.wsam-select-all', function () {
			$('.wsam-row-check').prop('checked', $(this).prop('checked'));
			bulkCount();
		});
		$(document).on('change', '.wsam-row-check', function () {
			var all = $('.wsam-row-check').length;
			var chk = $('.wsam-row-check:checked').length;
			$('.wsam-select-all').prop('checked', all > 0 && all === chk);
			bulkCount();
		});

		// Confirm a single-row delete.
		$(document).on('click', '.wsam-row-delete', function () {
			return window.confirm(
				(window.wsamPublic && wsamPublic.confirmDelete) || 'Delete this link? This cannot be undone.'
			);
		});

		// Validate + confirm bulk actions.
		$(document).on('click', '.wsam-bulk-apply', function () {
			var action = $('.wsam-bulk-action').val();
			var n = $('.wsam-row-check:checked').length;
			if (!action) {
				window.alert((window.wsamPublic && wsamPublic.pickAction) || 'Please choose a bulk action.');
				return false;
			}
			if (n === 0) {
				window.alert((window.wsamPublic && wsamPublic.pickLinks) || 'Please select at least one link.');
				return false;
			}
			if (action === 'delete') {
				return window.confirm(
					(window.wsamPublic && wsamPublic.confirmBulkDelete) || ('Delete ' + n + ' selected link(s)? This cannot be undone.')
				);
			}
			return true;
		});

		// Copy to clipboard.
		$(document).on('click', '.wsam-copy-btn', function () {
			var text = $(this).data('clip');
			var btn = $(this);
			var original = btn.text();

			var done = function () {
				btn.text(wsamPublic.copied || 'Copied!');
				setTimeout(function () { btn.text(original); }, 1500);
			};

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(done, function () { fallbackCopy(text, done); });
			} else {
				fallbackCopy(text, done);
			}
		});

		function fallbackCopy(text, cb) {
			var tmp = $('<textarea>').val(text).appendTo('body').select();
			try { document.execCommand('copy'); } catch (e) {}
			tmp.remove();
			if (cb) { cb(); }
		}

		// Show/hide link-generator conditional fields.
		function refreshLinkForm() {
			var type = $('.wsam-link-type').val();
			$('.wsam-field-product').toggle(type === 'product');
			$('.wsam-field-category').toggle(type === 'category');
		}
		function refreshDiscountForm() {
			var dt = $('.wsam-discount-type').val();
			$('.wsam-field-discount').toggle(dt === 'percentage' || dt === 'fixed');
		}

		$(document).on('change', '.wsam-link-type', refreshLinkForm);
		$(document).on('change', '.wsam-discount-type', refreshDiscountForm);
		refreshLinkForm();
		refreshDiscountForm();
	});
})(jQuery);
