/**
 * MorasDash payments: builds PayPal.me and UPI links through the server (never client-side).
 */
(function ($) {
	'use strict';

	var cfg = window.morasDash || {};

	function ajax(action, data) {
		return $.post(cfg.ajaxUrl, $.extend({ action: action, nonce: cfg.nonce }, data));
	}

	function showError($out, res, fallback) {
		$out.empty().append(
			$('<span class="is-error"></span>').text((res && res.data && res.data.message) || fallback)
		);
	}

	$(function () {
		// PayPal.me (Global payments)
		$('#morasdash-pay-global-go').on('click', function () {
			var $out = $('#morasdash-pay-global-out').text('Creating link…');
			ajax('morasdash_global_pay', {
				provider: $(this).data('provider') || 'paypal',
				amount: $('#morasdash-pay-amount').val(),
				currency: $('#morasdash-pay-currency').val()
			}).done(function (res) {
				if (res && res.success) {
					$out.empty().append(
						$('<a target="_blank" rel="noopener noreferrer"></a>').attr('href', res.data.link).text(res.data.link)
					);
				} else {
					showError($out, res, 'Could not create the link.');
				}
			}).fail(function () {
				$out.text('Connection error.');
			});
		});

		// UPI deep link (India payments)
		$('#morasdash-upi-go').on('click', function () {
			var $out = $('#morasdash-upi-out').text('Creating link…');
			ajax('morasdash_india_pay', {
				upi_id: $('#morasdash-upi-id').val(),
				amount: $('#morasdash-upi-amount').val(),
				name: $('#morasdash-upi-name').val()
			}).done(function (res) {
				if (res && res.success) {
					var nodes = [
						$('<a></a>').attr('href', res.data.link).text('Open in a UPI app'),
						$('<p class="description"></p>').text('Works on phones with a UPI app installed. Scan the QR code from a phone camera or a UPI app to pay.')
					];
					if (res.data.qr) {
						nodes.push($('<img alt="UPI payment QR code" width="240" height="240" class="mds-qr">').attr('src', res.data.qr));
					}
					$out.empty().append(nodes);
				} else {
					showError($out, res, 'Could not create the link.');
				}
			}).fail(function () {
				$out.text('Connection error.');
			});
		});
	});
})(jQuery);
