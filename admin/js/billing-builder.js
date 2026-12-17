/* Drag-and-drop builders for billing: email blocks and the invoice's bottom-section order. No dependencies. */
(function () {
	'use strict';

	var LABELS = { heading: 'Heading', text: 'Text', button: 'Button', details: 'Details table', image: 'Image', divider: 'Divider', spacer: 'Spacer' };
	var DEFAULTS = {
		heading: { level: 2, text: 'Heading' },
		text: { text: 'Your text. Placeholders such as {{customer_name}} are filled when the email is sent.' },
		button: { label: 'Pay now', url: '{{payment_link}}' },
		details: { rows: [ { label: 'Invoice', value: '{{invoice_no}}' }, { label: 'Amount', value: '{{amount}}' } ] },
		image: { src: '', alt: '', width: 200 },
		divider: {},
		spacer: { height: 16 }
	};

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function rowsToText(rows) {
		return (rows || []).map(function (r) { return (r.label || '') + ': ' + (r.value || ''); }).join('\n');
	}

	function textToRows(text) {
		return String(text || '').split('\n').filter(function (l) { return l.trim() !== ''; }).slice(0, 20).map(function (l) {
			var i = l.indexOf(':');
			return i < 0 ? { label: l.trim(), value: '' } : { label: l.slice(0, i).trim(), value: l.slice(i + 1).trim() };
		});
	}

	function fieldHtml(b, key) {
		var v = b[key] == null ? '' : b[key];
		switch (key) {
			case 'text':
				return '<label>Text<textarea rows="4" data-key="text">' + esc(v) + '</textarea></label>';
			case 'rows':
				return '<label>Rows (one per line, "Label: value")<textarea rows="4" data-key="rows">' + esc(rowsToText(b.rows)) + '</textarea></label>';
			case 'level':
				return '<label>Size<select data-key="level">' +
					[ [ 1, 'Large' ], [ 2, 'Medium' ], [ 3, 'Small' ] ].map(function (o) {
						return '<option value="' + o[0] + '"' + (Number(v) === o[0] ? ' selected' : '') + '>' + o[1] + '</option>';
					}).join('') + '</select></label>';
			case 'width':
			case 'height':
				return '<label>' + (key === 'width' ? 'Width (px)' : 'Height (px)') + '<input type="number" data-key="' + key + '" value="' + esc(v) + '"></label>';
			case 'src':
				return '<label>Image URL (https)<input type="url" data-key="src" value="' + esc(v) + '"></label>';
			case 'alt':
				return '<label>Alt text<input type="text" data-key="alt" value="' + esc(v) + '"></label>';
			case 'url':
				return '<label>Link (https, or a placeholder such as {{payment_link}})<input type="text" data-key="url" value="' + esc(v) + '"></label>';
			default:
				return '<label>' + esc(key) + '<input type="text" data-key="' + key + '" value="' + esc(v) + '"></label>';
		}
	}

	var FIELDS = {
		heading: [ 'level', 'text' ], text: [ 'text' ], button: [ 'label', 'url' ], details: [ 'rows' ],
		image: [ 'src', 'alt', 'width' ], divider: [], spacer: [ 'height' ]
	};

	function initEmailBuilder(root) {
		var hidden = root.querySelector('input[data-blocks-json]');
		var list = root.querySelector('.mds-blocks');
		if (!hidden || !list) { return; }
		var blocks = [];
		try { blocks = JSON.parse(root.getAttribute('data-blocks') || '[]'); } catch (e) { blocks = []; }

		function sync() {
			hidden.value = JSON.stringify(blocks);
			hidden.dispatchEvent(new Event('input', { bubbles: true }));
		}

		function blockEl(b, i) {
			var el = document.createElement('div');
			el.className = 'mds-block';
			el.draggable = true;
			el.setAttribute('data-index', i);
			var html = '<div class="mds-head"><span class="mds-handle" title="Drag to reorder">&#x2630;</span> <strong>' + LABELS[b.type] + '</strong> ' +
				'<span class="mds-tools"><button type="button" data-act="up">&uarr;</button> <button type="button" data-act="down">&darr;</button> ' +
				'<button type="button" data-act="del">Remove</button></span></div><div class="mds-fields">';
			(FIELDS[b.type] || []).forEach(function (k) { html += fieldHtml(b, k); });
			html += '<label>Show only if this placeholder is filled<input type="text" data-key="only_if" value="' + esc(b.only_if || '') + '" placeholder="for example payment_link"></label>';
			el.innerHTML = html + '</div>';
			return el;
		}

		function render() {
			list.innerHTML = '';
			blocks.forEach(function (b, i) { list.appendChild(blockEl(b, i)); });
			sync();
		}

		function move(from, to) {
			if (to < 0 || to >= blocks.length || from === to) { return; }
			var b = blocks.splice(from, 1)[0];
			blocks.splice(to, 0, b);
		}

		root.addEventListener('click', function (e) {
			var add = e.target.closest('[data-add]');
			if (add) {
				var t = add.getAttribute('data-add');
				blocks.push(JSON.parse(JSON.stringify(Object.assign({ type: t }, DEFAULTS[t]))));
				render();
				return;
			}
			var act = e.target.closest('[data-act]');
			if (act) {
				var i = Number(act.closest('.mds-block').getAttribute('data-index'));
				var a = act.getAttribute('data-act');
				if (a === 'del') { blocks.splice(i, 1); }
				if (a === 'up') { move(i, i - 1); }
				if (a === 'down') { move(i, i + 1); }
				render();
			}
		});

		function onField(e) {
			var key = e.target.getAttribute && e.target.getAttribute('data-key');
			var block = e.target.closest && e.target.closest('.mds-block');
			if (!key || !block) { return; }
			var b = blocks[Number(block.getAttribute('data-index'))];
			if (key === 'rows') { b.rows = textToRows(e.target.value); }
			else if (key === 'width' || key === 'height' || key === 'level') { b[key] = parseInt(e.target.value, 10) || 0; }
			else { b[key] = e.target.value; }
			sync();
		}
		list.addEventListener('input', onField);
		list.addEventListener('change', onField);

		var dragFrom = null;
		list.addEventListener('dragstart', function (e) {
			var el = e.target.closest('.mds-block');
			if (!el) { return; }
			dragFrom = Number(el.getAttribute('data-index'));
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData('text/plain', String(dragFrom));
		});
		list.addEventListener('dragover', function (e) { e.preventDefault(); });
		list.addEventListener('drop', function (e) {
			e.preventDefault();
			var el = e.target.closest('.mds-block');
			if (dragFrom === null || !el) { return; }
			move(dragFrom, Number(el.getAttribute('data-index')));
			dragFrom = null;
			render();
		});

		var form = root.closest('form');
		if (form) { form.addEventListener('submit', sync); }
		render();
	}

	/* Ordered checklist: the checked items, in order, are saved as a comma list (for the PDF bottom sections). */
	function initOrder(root) {
		var list = root.querySelector('ol.mds-order');
		var hidden = root.querySelector('input[data-order-value]');
		if (!list || !hidden) { return; }
		var dragEl = null;

		function sync() {
			var keys = [];
			list.querySelectorAll('li').forEach(function (li) {
				if (li.querySelector('input[type=checkbox]').checked) { keys.push(li.getAttribute('data-key')); }
			});
			hidden.value = keys.join(',');
			hidden.dispatchEvent(new Event('input', { bubbles: true }));
		}

		list.addEventListener('change', sync);
		function clearHighlights() {
			list.querySelectorAll('li.is-over, li.is-dragging').forEach(function (li) {
				li.classList.remove('is-over', 'is-dragging');
			});
		}

		list.addEventListener('dragstart', function (e) {
			dragEl = e.target.closest('li');
			if (!dragEl) { return; }
			e.dataTransfer.effectAllowed = 'move';
			dragEl.classList.add('is-dragging');
		});
		list.addEventListener('dragover', function (e) {
			e.preventDefault();
			var target = e.target.closest('li');
			list.querySelectorAll('li.is-over').forEach(function (li) {
				if (li !== target) { li.classList.remove('is-over'); }
			});
			if (target && target !== dragEl) { target.classList.add('is-over'); }
		});
		list.addEventListener('dragend', clearHighlights);
		list.addEventListener('drop', function (e) {
			e.preventDefault();
			var target = e.target.closest('li');
			clearHighlights();
			if (!dragEl || !target || dragEl === target) { return; }
			var items = Array.prototype.slice.call(list.querySelectorAll('li'));
			if (items.indexOf(dragEl) < items.indexOf(target)) { list.insertBefore(dragEl, target.nextSibling); }
			else { list.insertBefore(dragEl, target); }
			sync();
		});
		var form = root.closest('form');
		if (form) { form.addEventListener('submit', sync); }
		sync();
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-mds-email-builder]').forEach(initEmailBuilder);
		document.querySelectorAll('[data-mds-order]').forEach(initOrder);
		document.querySelectorAll('[data-mds-mode]').forEach(function (group) {
			var radios = group.querySelectorAll('input[type=radio]');
			function show() {
				var v = group.querySelector('input[type=radio]:checked').value;
				group.querySelectorAll('[data-mds-panel]').forEach(function (p) {
					p.style.display = p.getAttribute('data-mds-panel') === v ? '' : 'none';
				});
			}
			radios.forEach(function (r) { r.addEventListener('change', show); });
			show();
		});
	});
})();
