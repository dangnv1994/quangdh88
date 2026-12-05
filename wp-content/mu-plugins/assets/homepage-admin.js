(function ($) {
	'use strict';

	$(function () {
		$('.ah-color-field').wpColorPicker();

		$(document).on('click', '[data-ah-media-select]', function (event) {
			event.preventDefault();

			var button = $(this);
			var field = button.closest('.ah-admin-media-field');
			var frame = wp.media({
				title: window.affiliateHubHomepageMedia.title,
				button: { text: window.affiliateHubHomepageMedia.button },
				library: { type: 'image' },
				multiple: false
			});

			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				var imageUrl = attachment.sizes && attachment.sizes.medium ? attachment.sizes.medium.url : attachment.url;

				field.find('[data-ah-media-id]').val(attachment.id);
				field.find('.ah-admin-media-preview').html($('<img>', { src: imageUrl, alt: '' })).prop('hidden', false);
				field.find('[data-ah-media-remove]').prop('hidden', false);
			});

			frame.open();
		});

		$(document).on('click', '[data-ah-media-remove]', function (event) {
			event.preventDefault();

			var field = $(this).closest('.ah-admin-media-field');
			field.find('[data-ah-media-id]').val('');
			field.find('.ah-admin-media-preview').empty().prop('hidden', true);
			$(this).prop('hidden', true);
		});

		$(document).on('click', '[data-ah-banner-add]', function (event) {
			event.preventDefault();

			var button = $(this);
			var panel = button.closest('.ah-admin-panel');
			var list = panel.find('[data-ah-banner-list]');
			var rows = list.find('[data-ah-banner-row]');
			if (rows.length >= 10) {
				button.prop('disabled', true);
				return;
			}

			var maxIndex = -1;
			rows.each(function () {
				var index = parseInt($(this).attr('data-ah-banner-index'), 10);
				if (!isNaN(index)) {
					maxIndex = Math.max(maxIndex, index);
				}
			});

			var templateElement = panel.find('[data-ah-banner-template]')[0];
			if (!templateElement || typeof templateElement.innerHTML !== 'string') {
				return;
			}

			list.append(templateElement.innerHTML.replace(/__INDEX__/g, String(maxIndex + 1)));
			button.prop('disabled', list.find('[data-ah-banner-row]').length >= 10);
		});

		$(document).on('click', '[data-ah-banner-remove]', function (event) {
			event.preventDefault();

			var panel = $(this).closest('.ah-admin-panel');
			$(this).closest('[data-ah-banner-row]').remove();
			panel.find('[data-ah-banner-add]').prop('disabled', false);
		});

		$(document).on('click', '[data-ah-menu-add]', function (event) {
			event.preventDefault();

			var button = $(this);
			var panel = button.closest('.ah-admin-panel');
			var list = panel.find('[data-ah-menu-list]');
			var rows = list.find('[data-ah-menu-row]');
			if (rows.length >= 10) {
				button.prop('disabled', true);
				return;
			}

			var maxIndex = -1;
			rows.each(function () {
				var index = parseInt($(this).attr('data-ah-menu-index'), 10);
				if (!isNaN(index)) {
					maxIndex = Math.max(maxIndex, index);
				}
			});

			var templateElement = panel.find('[data-ah-menu-template]')[0];
			if (!templateElement || typeof templateElement.innerHTML !== 'string') {
				return;
			}

			list.append(templateElement.innerHTML.replace(/__INDEX__/g, String(maxIndex + 1)));
			button.prop('disabled', list.find('[data-ah-menu-row]').length >= 10);
		});

		$(document).on('click', '[data-ah-menu-remove]', function (event) {
			event.preventDefault();

			var panel = $(this).closest('.ah-admin-panel');
			$(this).closest('[data-ah-menu-row]').remove();
			panel.find('[data-ah-menu-add]').prop('disabled', false);
		});
	});
})(jQuery);
