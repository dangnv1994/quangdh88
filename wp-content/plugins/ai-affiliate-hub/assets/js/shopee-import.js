(function () {
	'use strict';

	var button = document.getElementById('aah-shopee-import-all');
	var status = document.getElementById('aah-shopee-import-status');

	if (!button || !status || typeof AAHShopeeImport === 'undefined') {
		return;
	}

	button.addEventListener('click', async function () {
		if (!window.confirm(AAHShopeeImport.confirm)) {
			return;
		}

		button.disabled = true;
		status.textContent = AAHShopeeImport.working;
		var offset = 0;
		var imported = 0;
		var limitReached = false;

		try {
			while (true) {
				var body = new URLSearchParams({
					action: 'aah_shopee_import_all',
					nonce: AAHShopeeImport.nonce,
					offset: String(offset)
				});
				var response = await fetch(AAHShopeeImport.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString()
				});
				var result = await response.json();

				if (!response.ok || !result.success || !result.data) {
					var message = result && result.data && result.data.message ? result.data.message : AAHShopeeImport.failed;
					throw new Error(message);
				}

				imported += Number(result.data.created) || 0;
				limitReached = limitReached || Boolean(result.data.limit_reached);
				status.textContent = AAHShopeeImport.working + ' ' + imported + ' sản phẩm.';

				if (!result.data.has_more) {
					status.textContent = (limitReached ? AAHShopeeImport.limit : AAHShopeeImport.complete) + ' ' + imported + ' sản phẩm.';
					break;
				}

				offset = Number(result.data.next_offset) || (offset + 20);
				await new Promise(function (resolve) {
					window.setTimeout(resolve, 300);
				});
			}
		} catch (error) {
			status.textContent = AAHShopeeImport.failed + ' ' + error.message;
		} finally {
			button.disabled = false;
		}
	});
})();
