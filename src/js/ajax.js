(function ($) {
	$(function () {
		let previewGeneration = 0;
		let previewToken = null;
		const $log = $('.wpt_log');
		const $preview = $('<div class="wpt-send-preview" aria-live="polite"></div>').insertAfter('.tweet-buttons');
		const $confirm = $('<button type="button" class="button-primary wpt-confirm-send"></button>')
			.text(wpt_data.confirm)
			.insertAfter('button.tweet[data-action="tweet"]')
			.hide();

		function clearPreview() {
			previewGeneration++;
			previewToken = null;
			$preview.empty();
			$confirm.hide();
		}

		function requestData(action) {
			let date = $('#wpt_set_tweet_time .date');
			let time = $('#wpt_set_tweet_time .time');
			let auth = $('#wpt_authorized_users');
			let upload = $('input:radio[name=_wpt_image]:checked');
			let imageId = $('input[name=_wpt_custom_image]');
			let selected = $('input[name="_wpt_omit_services[]"]:checked');
			let services = [];
			if (selected.length) {
				selected.each(function () {
					services.push($(this).val());
				});
			} else {
				let hidden = $('input[type="hidden"][name="_wpt_omit_services[]"]');
				if (hidden.length && hidden.val()) {
					services.push(hidden.val());
				}
			}
			return {
				'action': wpt_data.action,
				'tweet_post_id': wpt_data.post_ID,
				'tweet_text': $('#wpt_custom_tweet').val(),
				'x_text': $('#wpt_custom_tweet_x').val(),
				'mastodon_text': $('#wpt_custom_tweet_mastodon').val(),
				'bluesky_text': $('#wpt_custom_tweet_bluesky').val(),
				'tweet_schedule': (date.length ? date.val() : '') + ' ' + (time.length ? time.val() : ''),
				'tweet_action': action,
				'tweet_auth': auth.length ? auth.val() : '',
				'tweet_upload': upload.length ? upload.val() : '',
				'image_id': imageId.length ? imageId.val() : '',
				'omit': services,
				'security': wpt_data.security
			};
		}

		$log.hide();
		$('#wpt_set_tweet_time').hide();
		$('button.time').on('click', function (e) {
			e.preventDefault();
			if ($('#wpt_set_tweet_time').is(':visible')) {
				$('#wpt_set_tweet_time').hide(250);
				$('button.schedule').attr('disabled', 'disabled');
			} else {
				$('#wpt_set_tweet_time').show(250);
				$('#wpt_date').focus();
				$('button.schedule').removeAttr('disabled');
			}
		});

		$('.wp-to-twitter').on('input change', ':input:not(button)', clearPreview);
		$('button.tweet').on('click', function (e) {
			e.preventDefault();
			clearPreview();
			$log.hide();
			const $button = $(this);
			const action = $button.attr('data-action');
			const generation = previewGeneration;
			$button.prop('disabled', true);

			if (action === 'tweet') {
				$.ajax({
					url: ajaxurl,
					method: 'POST',
					dataType: 'json',
					data: requestData('preview')
				}).done(function (response) {
					if (generation !== previewGeneration) {
						return;
					}
					if (!response.success) {
						$log.text(response.data || wpt_data.preview_error).show();
						return;
					}
					previewToken = response.data.token;
					response.data.previews.forEach(function (item, index) {
						const id = 'wpt-send-preview-' + index;
						$('<label></label>').attr('for', id).text(item.label).appendTo($preview);
						$('<textarea readonly class="widefat" rows="3"></textarea>')
							.attr('id', id).val(item.text).appendTo($preview);
					});
					$confirm.show();
					$preview.find('textarea').first().focus();
				}).fail(function () {
					if (generation === previewGeneration) {
						$log.text(wpt_data.preview_error).show();
					}
				}).always(function () {
					$button.prop('disabled', false);
				});
			} else {
				$.post(ajaxurl, requestData('schedule')).done(function (response) {
					$log.text(response).show(300);
				}).fail(function () {
					$log.text(wpt_data.schedule_error).show();
				}).always(function () {
					$button.prop('disabled', false);
				});
			}
		});

		$confirm.on('click', function () {
			if (!previewToken) {
				return;
			}
			const data = requestData('tweet');
			data.preview_token = previewToken;
			previewToken = null;
			$confirm.prop('disabled', true);
			$('button.tweet').prop('disabled', true);
			$.post(ajaxurl, data).done(function (response) {
				$log.text(response).show(300);
			}).fail(function () {
				$log.text(wpt_data.send_error).show();
			}).always(function () {
				const restoreFocus = document.activeElement === $confirm[0];
				clearPreview();
				$confirm.prop('disabled', false);
				$('button.tweet[data-action="tweet"]').prop('disabled', false);
				$('button.schedule').prop('disabled', !$('#wpt_set_tweet_time').is(':visible'));
				if (restoreFocus) {
					$('button.tweet[data-action="tweet"]').focus();
				}
			});
		});
	});
}(jQuery));
