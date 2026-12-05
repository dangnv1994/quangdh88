(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var button = document.getElementById('aah-generate-product-content');
		if (!button || typeof AAHAIContent === 'undefined') {
			return;
		}

		var spinner = document.getElementById('aah-generate-product-content-spinner');
		var status = document.getElementById('aah-generate-product-content-status');

		button.addEventListener('click', function () {
			var body = new URLSearchParams();
			body.append('action', 'aah_generate_product_content');
			body.append('post_id', button.getAttribute('data-post-id'));
			body.append('nonce', button.getAttribute('data-nonce'));

			button.disabled = true;
			spinner.classList.add('is-active');
			status.textContent = AAHAIContent.strings.working;

			fetch(AAHAIContent.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
				},
				body: body.toString()
			})
				.then(function (response) {
					return response.json().then(function (data) {
						return { response: response, data: data };
					});
				})
				.then(function (result) {
					if (!result.response.ok || !result.data.success) {
						var message = result.data.data && result.data.data.message;
						throw new Error(message || AAHAIContent.strings.failure);
					}

					Object.keys(result.data.data.content).forEach(function (field) {
						var input = document.getElementById('aah_' + field);
						if (input) {
							input.value = result.data.data.content[field];
						}
					});
					status.textContent = AAHAIContent.strings.success;
				})
				.catch(function (error) {
					status.textContent = error.message || AAHAIContent.strings.failure;
				})
				.finally(function () {
					button.disabled = false;
					spinner.classList.remove('is-active');
				});
		});
	});
}());
