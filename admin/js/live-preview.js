/* Live preview for MorasDash forms. Sends the current form values to a preview frame.
 * Nothing is saved: the preview endpoint renders only. Loads only on billing screens. */
(function () {
	'use strict';

	var DELAY = 600;

	function previewFor(form) {
		var frameName = form.getAttribute('data-mds-live-preview');
		var frame = frameName ? document.querySelector('iframe[name="' + frameName + '"]') : null;
		var actionName = form.getAttribute('data-mds-action-field') || 'action';
		var actionField = form.querySelector('input[name="' + actionName + '"]');
		var previewAction = form.getAttribute('data-mds-preview-action');
		var normalAction = form.getAttribute('data-mds-action-normal');
		if (!frame || !actionField || !previewAction) {
			return;
		}
		var pane = frame.closest('.mds-preview-pane');
		var status = pane ? pane.querySelector('[data-mds-preview-status]') : null;
		if (status) {
			status.textContent = 'Updating…';
		}

		var prevTarget = form.getAttribute('target');
		actionField.value = previewAction;
		form.setAttribute('target', frameName);
		form.submit();
		// Form values are read when the request is built, so the form can be restored straight away.
		actionField.value = normalAction || actionField.value;
		if (prevTarget === null) {
			form.removeAttribute('target');
		} else {
			form.setAttribute('target', prevTarget);
		}
	}

	function init(form) {
		var timer = null;
		var touched = false;
		var frameName = form.getAttribute('data-mds-live-preview');
		var frame = document.querySelector('iframe[name="' + frameName + '"]');
		if (frame) {
			frame.addEventListener('load', function () {
				var pane = frame.closest('.mds-preview-pane');
				var status = pane ? pane.querySelector('[data-mds-preview-status]') : null;
				if (status && touched) {
					status.textContent = 'Up to date';
				}
			});
		}
		function schedule() {
			touched = true;
			window.clearTimeout(timer);
			timer = window.setTimeout(function () { previewFor(form); }, DELAY);
		}
		form.addEventListener('input', schedule);
		form.addEventListener('change', schedule);
		if (form.hasAttribute('data-mds-preview-initial')) {
			window.setTimeout(function () { touched = true; previewFor(form); }, 80);
		}
	}

	function start() {
		document.querySelectorAll('form[data-mds-live-preview]').forEach(init);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
