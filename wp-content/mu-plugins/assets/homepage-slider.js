(function () {
	'use strict';

	var sliders = document.querySelectorAll('[data-ah-ad-slider]');
	var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	sliders.forEach(function (slider) {
		var slides = slider.querySelectorAll('[data-ah-ad-slide]');
		var dots = slider.querySelectorAll('[data-ah-ad-dot]');
		var previous = slider.querySelector('[data-ah-ad-prev]');
		var next = slider.querySelector('[data-ah-ad-next]');
		var toggle = slider.querySelector('[data-ah-ad-toggle]');

		if (slides.length < 2) {
			return;
		}

		var active = 0;
		var timer = null;
		var autoplayPaused = false;

		function showSlide(index) {
			active = (index + slides.length) % slides.length;

			slides.forEach(function (slide, slideIndex) {
				slide.hidden = slideIndex !== active;
			});
			dots.forEach(function (dot, dotIndex) {
				if (dotIndex === active) {
					dot.setAttribute('aria-current', 'true');
				} else {
					dot.removeAttribute('aria-current');
				}
			});
		}

		function stopAutoplay() {
			if (timer) {
				window.clearInterval(timer);
				timer = null;
			}
		}

		function startAutoplay() {
			if (reducedMotion || autoplayPaused || timer || document.hidden || slider.matches(':hover') || slider.contains(document.activeElement)) {
				return;
			}

			timer = window.setInterval(function () {
				showSlide(active + 1);
			}, 5000);
		}

		previous.addEventListener('click', function () {
			showSlide(active - 1);
		});
		next.addEventListener('click', function () {
			showSlide(active + 1);
		});
		dots.forEach(function (dot) {
			dot.addEventListener('click', function () {
				showSlide(Number(dot.getAttribute('data-ah-ad-dot')));
			});
		});
		toggle.addEventListener('click', function () {
			autoplayPaused = !autoplayPaused;
			toggle.setAttribute('aria-pressed', autoplayPaused ? 'true' : 'false');
			toggle.setAttribute('aria-label', autoplayPaused ? toggle.getAttribute('data-play-label') : toggle.getAttribute('data-pause-label'));
			toggle.textContent = autoplayPaused ? '▶' : 'Ⅱ';
			if (autoplayPaused) {
				stopAutoplay();
			} else {
				startAutoplay();
			}
		});
		if (reducedMotion) {
			toggle.hidden = true;
		}

		slider.addEventListener('mouseenter', stopAutoplay);
		slider.addEventListener('mouseleave', startAutoplay);
		slider.addEventListener('focusin', stopAutoplay);
		slider.addEventListener('focusout', function (event) {
			if (!slider.contains(event.relatedTarget)) {
				startAutoplay();
			}
		});
		document.addEventListener('visibilitychange', function () {
			if (document.hidden) {
				stopAutoplay();
			} else {
				startAutoplay();
			}
		});

		startAutoplay();
	});
})();
