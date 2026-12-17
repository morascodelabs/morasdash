/* MorasDash admin: theme toggle and notifications. Loaded only on MorasDash screens. */
(function () {
	'use strict';

	var STORAGE_KEY = 'morasdash-theme';

	function readTheme() {
		try {
			var v = window.localStorage.getItem(STORAGE_KEY);
			return v === 'light' || v === 'dark' ? v : '';
		} catch (e) {
			return '';
		}
	}

	function saveTheme(v) {
		try {
			window.localStorage.setItem(STORAGE_KEY, v);
		} catch (e) {
			/* Storage can be blocked; the choice then lasts for this page only. */
		}
	}

	function applyTheme(v) {
		if (v) {
			document.body.setAttribute('data-mds-theme', v);
		} else {
			document.body.removeAttribute('data-mds-theme');
		}
		document.querySelectorAll('[data-mds-theme-toggle]').forEach(function (btn) {
			var light = document.body.getAttribute('data-mds-theme') === 'light' ||
				(!document.body.hasAttribute('data-mds-theme') && window.matchMedia &&
					window.matchMedia('(prefers-color-scheme: light)').matches);
			btn.setAttribute('aria-pressed', light ? 'true' : 'false');
			var label = btn.querySelector('[data-mds-theme-label]');
			if (label) {
				label.textContent = light ? btn.getAttribute('data-label-dark') : btn.getAttribute('data-label-light');
			}
		});
	}

	function initTheme() {
		if (!document.body.classList.contains('mds-ui')) {
			return;
		}
		applyTheme(readTheme());
		document.querySelectorAll('[data-mds-theme-toggle]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var light = document.body.getAttribute('data-mds-theme') === 'light';
				var next = light ? 'dark' : 'light';
				saveTheme(next);
				applyTheme(next);
			});
		});
	}

	/* Notification: text only, never HTML, so dynamic messages cannot inject markup. */
	window.morasDashNotify = function (msg, type) {
		var el = document.createElement('div');
		el.className = 'mds-toast mds-toast-' + (type === 'error' ? 'error' : 'success');
		el.setAttribute('role', type === 'error' ? 'alert' : 'status');
		el.textContent = String(msg);
		document.body.appendChild(el);
		window.setTimeout(function () {
			el.classList.add('is-leaving');
			window.setTimeout(function () {
				if (el.parentNode) {
					el.parentNode.removeChild(el);
				}
			}, 300);
		}, 3200);
	};

	/* Links marked data-mds-confirm ask before they act. */
	function initConfirm() {
		document.addEventListener('click', function (e) {
			var el = e.target.closest ? e.target.closest('[data-mds-confirm]') : null;
			if (el && !window.confirm(el.getAttribute('data-mds-confirm'))) {
				e.preventDefault();
			}
		});
	}

	function init() {
		initTheme();
		initConfirm();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();

/* Count-up numbers and progress rings: animate once on load, skipped for reduced motion. */
(function () {
	'use strict';
	var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var rings = document.querySelectorAll('[data-mds-ring]');
	Array.prototype.forEach.call(rings, function (el) {
		var pct = parseFloat(el.getAttribute('data-mds-ring')) || 0;
		if (calm) { el.style.setProperty('--mds-pct', pct); return; }
		requestAnimationFrame(function () { requestAnimationFrame(function () { el.style.setProperty('--mds-pct', pct); }); });
	});
	if (calm) { return; }
	var nums = document.querySelectorAll('[data-mds-count]');
	Array.prototype.forEach.call(nums, function (el) {
		var end = parseInt(el.getAttribute('data-mds-count'), 10);
		if (!isFinite(end) || end <= 0) { return; }
		var start = null, text = el.textContent;
		function tick(t) {
			if (start === null) { start = t; }
			var k = Math.min(1, (t - start) / 700), eased = 1 - Math.pow(1 - k, 3);
			el.textContent = k < 1 ? Math.round(end * eased).toLocaleString() : text;
			if (k < 1) { requestAnimationFrame(tick); }
		}
		requestAnimationFrame(tick);
	});
})();
