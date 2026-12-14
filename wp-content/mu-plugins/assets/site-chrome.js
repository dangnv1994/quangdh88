(function () {
	'use strict';

	var menuToggle = document.querySelector('.ah-menu-toggle');
	var primaryMenu = document.getElementById('ah-primary-menu');

	function closeMobileMenu() {
		if (!menuToggle || !primaryMenu) {
			return;
		}

		menuToggle.setAttribute('aria-expanded', 'false');
		menuToggle.setAttribute('aria-label', 'Mở menu');
		primaryMenu.classList.remove('is-open');
		document.body.classList.remove('ah-menu-open');
	}

	if (menuToggle && primaryMenu) {
		menuToggle.addEventListener('click', function () {
			var isOpen = menuToggle.getAttribute('aria-expanded') === 'true';

			if (isOpen) {
				closeMobileMenu();
				return;
			}

			menuToggle.setAttribute('aria-expanded', 'true');
			menuToggle.setAttribute('aria-label', 'Đóng menu');
			primaryMenu.classList.add('is-open');
			document.body.classList.add('ah-menu-open');
		});

		document.addEventListener('click', function (event) {
			if (!event.target.closest('.ah-header') && primaryMenu.classList.contains('is-open')) {
				closeMobileMenu();
			}
		});

		window.addEventListener('resize', function () {
			if (window.innerWidth > 760) {
				closeMobileMenu();
			}
		});
	}

	var menuItems = document.querySelectorAll('.ah-nav-menu .menu-item-has-children > a');

	menuItems.forEach(function (link) {
		var item = link.parentElement;

		link.setAttribute('aria-haspopup', 'true');
		link.setAttribute('aria-expanded', 'false');

		link.addEventListener('click', function (event) {
			if (window.matchMedia('(max-width: 760px)').matches) {
				event.preventDefault();

				var isOpen = item.classList.toggle('is-open');
				link.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

				item.parentElement.querySelectorAll(':scope > li.is-open').forEach(function (openItem) {
					if (openItem !== item) {
						openItem.classList.remove('is-open');
						openItem.querySelector(':scope > a').setAttribute('aria-expanded', 'false');
					}
				});
			}
		});
	});

	document.querySelectorAll('.ah-nav-menu .sub-menu a').forEach(function (link) {
		link.addEventListener('click', function () {
			if (window.matchMedia('(max-width: 760px)').matches) {
				closeMobileMenu();
			}
		});
	});

	document.addEventListener('click', function (event) {
		if (!event.target.closest('.ah-nav-menu')) {
			document.querySelectorAll('.ah-nav-menu .is-open').forEach(function (item) {
				item.classList.remove('is-open');
				var link = item.querySelector(':scope > a');
				if (link) {
					link.setAttribute('aria-expanded', 'false');
				}
			});
		}
	});
})();
