/* MorasDash setup wizard: reveals the fields for the chosen option and shows progress on submit.
 * The page works without it; every field is still in the form. */
(function () {
	'use strict';

	function each(list, fn) {
		Array.prototype.forEach.call(list, fn);
	}

	/* Show only the field group that matches the selected radio (email provider). */
	function initChoice(form) {
		var radios = form.querySelectorAll('input[name="provider"]');
		if (!radios.length) {
			return;
		}
		function sync() {
			var value = '';
			each(radios, function (r) {
				if (r.checked) {
					value = r.value;
				}
			});
			each(form.querySelectorAll('[data-mds-when]'), function (el) {
				el.hidden = el.getAttribute('data-mds-when') !== value;
			});
		}
		each(radios, function (r) { r.addEventListener('change', sync); });
		sync();
	}

	/* AI provider: fill sensible defaults and show the base URL only where it applies. */
	function initAi(form) {
		var select = form.querySelector('#mds-ai-provider');
		if (!select) {
			return;
		}
		var model = form.querySelector('#mds-ai-model');
		var base = form.querySelector('#mds-ai-base');
		var firstRun = true;
		function sync() {
			var opt = select.options[select.selectedIndex];
			each(form.querySelectorAll('[data-mds-when-ai]'), function (el) {
				el.hidden = el.getAttribute('data-mds-when-ai').split(' ').indexOf(select.value) === -1;
			});
			if (firstRun) {
				firstRun = false;
				return;
			}
			if (model && opt) {
				model.value = opt.getAttribute('data-model') || '';
			}
			if (base && opt) {
				base.value = opt.getAttribute('data-base') || '';
			}
		}
		select.addEventListener('change', sync);
		sync();
	}

	/* The button that was pressed shows a spinner while the next step loads. */
	function initSubmit(form) {
		form.addEventListener('submit', function (e) {
			var btn = e.submitter;
			if (btn && btn.classList.contains('mds-wiz__go')) {
				btn.classList.add('is-loading');
			}
		});
	}

	function start() {
		each(document.querySelectorAll('[data-mds-wiz-form]'), function (form) {
			initChoice(form);
			initAi(form);
			initSubmit(form);
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
