/* BrandGrove Booking: loads book.brandgrove.net/embed.js for each queued widget.
   Config is supplied with wp_add_inline_script (window.brandgroveBookingEmbed). */
(function () {
	'use strict';
	var d = document;
	var cfg = window.brandgroveBookingEmbed || { src: '', queue: [] };
	var src = cfg.src;
	var queue = cfg.queue || [];
	if (!src) {
		return;
	}

	var text = cfg.text || {};

	/* The booking form never came up (the script could not be loaded, or nothing appeared in about 10 seconds):
	   say so where the blank space would be, with a link to the hosted booking page. */
	function showFailure(item) {
		var box;
		try {
			box = d.querySelector(item.target);
		} catch (e) {
			box = null;
		}
		if (!box || box.querySelector('iframe') || box.querySelector('.bg-booking-failed')) {
			return;
		}
		var p = d.createElement('p');
		p.className = 'bg-booking-failed';
		p.setAttribute('role', 'alert');
		p.appendChild(d.createTextNode((text.failed || "The booking form didn't load.") + ' '));
		if (item.url && /^https?:\/\//.test(item.url)) {
			var a = d.createElement('a');
			a.href = item.url;
			a.textContent = text.link || 'Open the booking page';
			a.rel = 'noopener';
			a.target = '_blank';
			p.appendChild(a);
			p.appendChild(d.createTextNode('.'));
		}
		box.appendChild(p);
	}

	function add(item) {
		if (!item || !item.key || !item.target) {
			return;
		}
		var s = d.createElement('script');
		var timer = setTimeout(function () {
			showFailure(item);
		}, 10000);
		s.onerror = function () {
			clearTimeout(timer);
			showFailure(item);
		};
		s.onload = function () {
			/* The script ran. From here the shared embed script looks after its own failure message. */
			clearTimeout(timer);
			var box = null;
			try {
				box = d.querySelector(item.target);
			} catch (e) {
				box = null;
			}
			var m = box && box.querySelector('.bg-booking-failed');
			if (m && box.querySelector('iframe')) {
				m.parentNode.removeChild(m);
			}
		};
		s.src = src;
		s.async = true;
		s.setAttribute('data-bg-key', item.key);
		s.setAttribute('data-bg-target', item.target);
		if (item.height) {
			s.setAttribute('data-bg-height', String(item.height));
		}
		d.head.appendChild(s);
	}

	function run() {
		var i;
		for (i = 0; i < queue.length; i++) {
			add(queue[i]);
		}
	}

	if (d.readyState === 'loading') {
		d.addEventListener('DOMContentLoaded', run);
	} else {
		run();
	}
})();
