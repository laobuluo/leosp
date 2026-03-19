/**
 * LEOSP Admin JS
 */
(function ($) {
	'use strict';
	var i18n = leospAdmin.i18n || {};

	function updateActionResult(message, isError) {
		var $result = $('#leosp-log-action-result');
		$result.removeClass('success error').addClass(isError ? 'error' : 'success').text(message || '').show();
	}

	function requestRetry(attachmentId, $btn) {
		if (!attachmentId || attachmentId < 1) {
			updateActionResult(i18n.failed || 'Failed', true);
			return;
		}
		var oldText = $btn ? $btn.text() : '';
		if ($btn) {
			$btn.prop('disabled', true).text(i18n.retrying || 'Retrying...');
		}

		$.post(leospAdmin.ajaxUrl, {
			action: 'leosp_retry_attachment',
			nonce: leospAdmin.nonce,
			attachment_id: attachmentId
		})
			.done(function (res) {
				if (res.success) {
					updateActionResult(res.data.message || i18n.retry_ok || 'Retry queued', false);
				} else {
					updateActionResult(res.data && res.data.message ? res.data.message : (i18n.failed || 'Failed'), true);
				}
			})
			.fail(function () {
				updateActionResult(i18n.request_failed || 'Request failed', true);
			})
			.always(function () {
				if ($btn) {
					$btn.prop('disabled', false).text(oldText || i18n.retry || 'Retry');
				}
			});
	}

	$('#leosp-test-connection').on('click', function () {
		var $btn = $(this);
		var $result = $('#leosp-test-result');
		$result.removeClass('success error').text('').show();

		var data = {
			action: 'leosp_test_connection',
			nonce: leospAdmin.nonce,
			bucket: $('#leosp-bucket').val(),
			region: $('#leosp-region').val(),
			endpoint: $('#leosp-endpoint').val(),
			access_key: $('#leosp-access-key').val(),
			secret_key: $('#leosp-secret-key').val()
		};

		// Save form first so backend has latest values for test
		$btn.prop('disabled', true).text(i18n.testing || 'Testing...');

		$.post(leospAdmin.ajaxUrl, data)
			.done(function (res) {
				if (res.success) {
					$result.addClass('success').text(res.data.message || i18n.success || 'Success');
				} else {
					$result.addClass('error').text(res.data && res.data.message ? res.data.message : (i18n.failed || 'Failed'));
				}
			})
			.fail(function () {
				$result.addClass('error').text(i18n.request_failed || 'Request failed');
			})
			.always(function () {
				$btn.prop('disabled', false).text(i18n.test_connection || 'Test Connection');
			});
	});

	$('#leosp-clear-logs').on('click', function () {
		var $btn = $(this);
		if (!window.confirm(i18n.confirm_clear || 'Confirm clear logs?')) {
			return;
		}
		$btn.prop('disabled', true).text(i18n.clearing || 'Clearing...');
		$.post(leospAdmin.ajaxUrl, {
			action: 'leosp_clear_logs',
			nonce: leospAdmin.nonce
		})
			.done(function (res) {
				if (res.success) {
					updateActionResult(res.data.message || i18n.logs_cleared || 'Logs cleared', false);
					window.location.reload();
				} else {
					updateActionResult(res.data && res.data.message ? res.data.message : (i18n.failed || 'Failed'), true);
				}
			})
			.fail(function () {
				updateActionResult(i18n.request_failed || 'Request failed', true);
			})
			.always(function () {
				$btn.prop('disabled', false).text(i18n.clear_logs || 'Clear Logs');
			});
	});

	$('#leosp-retry-attachment').on('click', function () {
		var attachmentId = parseInt($('#leosp-retry-attachment-id').val(), 10) || 0;
		requestRetry(attachmentId, $(this));
	});

	$(document).on('click', '.leosp-retry-from-log', function () {
		var attachmentId = parseInt($(this).data('attachment-id'), 10) || 0;
		requestRetry(attachmentId, $(this));
	});
})(jQuery);
