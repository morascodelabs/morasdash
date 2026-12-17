/**
 * MorasDash app: one site's home, invoices, site health and activity, for administrators.
 * Plain JavaScript, no build step. Data comes from the morasdash/v1 REST API; window.MDS (API root,
 * nonce, interface text) is printed by the plugin. All site data is shown with textContent.
 */
(function () {
	'use strict';

	var C = window.MDS;
	var T = C.t;
	var root = document.getElementById('app');
	var main;

	/* ---------- Small helpers ---------- */

	function h(tag, attrs) {
		var el = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (k) {
			var v = attrs[k];
			if (v === null || v === undefined || v === false) {
				return;
			}
			if (k.indexOf('on') === 0) {
				el.addEventListener(k.slice(2), v);
			} else if (k === 'class') {
				el.className = v;
			} else {
				el.setAttribute(k, v === true ? '' : v);
			}
		});
		for (var i = 2; i < arguments.length; i++) {
			add(el, arguments[i]);
		}
		return el;
	}

	function add(el, kid) {
		if (kid === null || kid === undefined || kid === false) {
			return;
		}
		if (Array.isArray(kid)) {
			kid.forEach(function (k) { add(el, k); });
		} else {
			el.appendChild(kid instanceof Node ? kid : document.createTextNode(String(kid)));
		}
	}

	/** printf-style text: %s, %d and numbered %1$d. */
	function fmt(s) {
		var args = Array.prototype.slice.call(arguments, 1);
		var n = 0;
		return String(s).replace(/%(?:(\d)\$)?[sd]/g, function (_, i) {
			return String(args[i ? i - 1 : n++]);
		});
	}

	var locale = C.locale || 'en-IN';

	function money(minor, cur) {
		try {
			return new Intl.NumberFormat(cur === 'INR' ? 'en-IN' : locale, { style: 'currency', currency: cur }).format(minor / 100);
		} catch (e) {
			return cur + ' ' + (minor / 100).toFixed(2);
		}
	}

	function day(ts) {
		return ts ? new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(new Date(ts * 1000)) : '';
	}

	function today() {
		var d = new Date();
		d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
		return d.toISOString().slice(0, 10);
	}

	function uuid() {
		if (window.crypto && crypto.randomUUID) {
			return crypto.randomUUID();
		}
		var a = new Uint8Array(16);
		crypto.getRandomValues(a);
		return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
	}

	/** API URL that works with pretty and plain permalinks (?rest_route=). */
	function apiUrl(path, params) {
		var url = C.root + path;
		var q = Object.keys(params || {}).filter(function (k) { return params[k] !== '' && params[k] !== undefined; })
			.map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
		return q ? url + (url.indexOf('?') === -1 ? '?' : '&') + q : url;
	}

	function api(path, opts) {
		opts = opts || {};
		var headers = { 'X-WP-Nonce': C.nonce, Accept: 'application/json' };
		if (opts.body) {
			headers['Content-Type'] = 'application/json';
		}
		Object.assign(headers, opts.headers || {});
		return fetch(apiUrl(path, opts.params), {
			method: opts.method || 'GET',
			credentials: 'same-origin',
			headers: headers,
			body: opts.body ? JSON.stringify(opts.body) : undefined
		}).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (data) {
				if (res.ok) {
					return data;
				}
				// An expired sign-in token: reload once to get a fresh one.
				if (data.code === 'rest_cookie_invalid_nonce' && !sessionStorage.getItem('mdsReloaded')) {
					sessionStorage.setItem('mdsReloaded', '1');
					location.reload();
				}
				throw new Error(data.message || T.error);
			});
		}).then(function (data) {
			sessionStorage.removeItem('mdsReloaded');
			return data;
		});
	}

	function pill(status) {
		return h('span', { class: 'pill pill-' + status }, T[status] || status);
	}

	function loading() {
		return h('div', { class: 'skeleton', 'aria-label': '\u2026' }, h('span'), h('span'), h('span'));
	}

	function failed(err, retry) {
		return h('div', { class: 'card error', role: 'alert' },
			h('p', null, navigator.onLine ? (err && err.message) || T.error : T.offline),
			h('button', { class: 'btn', onclick: retry }, T.retry));
	}

	function show(view) {
		main.replaceChildren(view);
		main.focus({ preventScroll: true });
	}

	function load(promise, build, retry) {
		show(loading());
		promise.then(function (data) { show(build(data)); }, function (err) { show(failed(err, retry)); });
	}

	/* ---------- Screens ---------- */

	function home() {
		load(api('summary'), function (s) {
			var cards = [];
			var totals = s.invoices.totals || {};
			Object.keys(totals).forEach(function (cur) {
				var t = totals[cur];
				cards.push(h('a', { class: 'card stat', href: '#/invoices' },
					h('span', { class: 'label' }, T.owed),
					h('strong', null, money(t.outstanding, cur)),
					h('span', { class: 'sub' }, fmt(T.open_invoices, t.open_count)),
					t.overdue ? h('span', { class: 'sub danger' }, T.overdue + ' ' + money(t.overdue, cur)) : null));
			});
			var u = s.updates;
			var count = u.plugins + u.themes + (u.core ? 1 : 0);
			cards.push(h('a', { class: 'card stat', href: '#/site' },
				h('span', { class: 'label' }, T.updates),
				h('strong', { class: count ? 'warn' : 'ok' }, String(count)),
				h('span', { class: 'sub' }, fmt(T.plugins_themes, u.plugins, u.themes))));
			cards.push(h('a', { class: 'card stat', href: '#/site' },
				h('span', { class: 'label' }, T.last_backup),
				h('strong', { class: s.last_backup ? '' : 'warn' }, s.last_backup ? day(s.last_backup) : T.never)));
			cards.push(h('a', { class: 'card stat', href: '#/site' },
				h('span', { class: 'label' }, T.warnings),
				h('strong', { class: s.security.warnings ? 'warn' : 'ok' }, String(s.security.warnings))));
			return h('section', null, h('h1', null, fmt(T.hello, C.user)), h('div', { class: 'grid' }, cards));
		}, home);
	}

	var inv = { status: 'unpaid', search: '' };

	function invoices() {
		var list = h('ul', { class: 'list' });
		var more = h('button', { class: 'btn ghost', hidden: true }, T.more);
		var page = 1;
		var timer;

		function row(i) {
			return h('li', null, h('a', { href: '#/invoices/' + i.id, class: 'row' },
				h('span', { class: 'main' }, h('strong', null, i.invoice_no), h('span', { class: 'sub' }, i.customer.name)),
				h('span', { class: 'end' },
					h('strong', null, money(i.amount, i.currency)),
					i.balance && i.balance < i.amount ? h('span', { class: 'sub' }, T.balance + ' ' + money(i.balance, i.currency)) : pill(i.status))));
		}

		function fetchPage(reset) {
			if (reset) {
				page = 1;
				list.replaceChildren(h('li', null, loading()));
			}
			api('invoices', { params: { status: inv.status, search: inv.search, page: page, per_page: 25 } }).then(function (d) {
				if (reset) {
					list.replaceChildren();
				}
				d.items.forEach(function (i) { list.appendChild(row(i)); });
				if (!list.children.length) {
					list.appendChild(h('li', { class: 'empty' }, T.none));
				}
				more.hidden = list.querySelectorAll('a.row').length >= d.total;
			}, function (err) {
				list.replaceChildren(h('li', null, failed(err, function () { fetchPage(true); })));
			});
		}

		more.addEventListener('click', function () { page++; fetchPage(false); });

		var chips = h('div', { class: 'chips', role: 'tablist' }, ['unpaid', 'overdue', 'paid', 'all'].map(function (st) {
			return h('button', {
				class: 'chip', role: 'tab', 'aria-selected': st === inv.status ? 'true' : 'false',
				onclick: function (e) {
					inv.status = st;
					chips.querySelectorAll('.chip').forEach(function (c) { c.setAttribute('aria-selected', 'false'); });
					e.currentTarget.setAttribute('aria-selected', 'true');
					fetchPage(true);
				}
			}, T[st]);
		}));
		var search = h('input', {
			type: 'search', class: 'input', placeholder: T.search, 'aria-label': T.search, value: inv.search,
			oninput: function (e) {
				clearTimeout(timer);
				timer = setTimeout(function () { inv.search = e.target.value.trim(); fetchPage(true); }, 300);
			}
		});
		show(h('section', null, h('h1', null, T.invoices), search, chips, list, more));
		fetchPage(true);
	}

	function invoice(id) {
		load(api('invoices/' + id), function (i) {
			var payments = (i.payments || []).map(function (p) {
				return h('li', { class: 'row' },
					h('span', { class: 'main' }, h('strong', null, day(p.paid_on)),
						h('span', { class: 'sub' }, (C.methods[p.method] || p.method) + (p.reference ? ' \u00b7 ' + p.reference : ''))),
					h('span', { class: 'end' }, h('strong', null, money(+p.amount, i.currency)),
						+p.tds ? h('span', { class: 'sub' }, 'TDS ' + money(+p.tds, i.currency)) : null));
			});
			var open = i.balance > 0 && i.status !== 'cancelled' && i.status !== 'paid';
			return h('section', null,
				h('a', { href: '#/invoices', class: 'back' }, '\u2039 ' + T.back),
				h('div', { class: 'card' },
					h('div', { class: 'head' }, h('h1', null, i.invoice_no), pill(i.status)),
					h('p', null, i.customer.name, i.customer.email ? h('span', { class: 'sub' }, ' \u00b7 ' + i.customer.email) : null),
					i.description ? h('p', { class: 'sub' }, i.description) : null,
					h('dl', { class: 'facts' },
						h('dt', null, T.total), h('dd', null, money(i.amount, i.currency)),
						h('dt', null, T.balance), h('dd', null, money(i.balance, i.currency)),
						i.due_date ? [h('dt', null, T.due_label), h('dd', null, day(i.due_date))] : null)),
				payments.length ? h('div', { class: 'card' }, h('h2', null, T.payments), h('ul', { class: 'list' }, payments)) : null,
				open ? paymentForm(i) : null,
				h('a', { class: 'btn ghost', href: C.admin + 'admin.php?page=morasdash-billing', target: '_blank', rel: 'noopener' }, T.open_admin));
		}, function () { invoice(id); });
	}

	function field(label, input) {
		return h('label', { class: 'field' }, h('span', null, label), input);
	}

	function paymentForm(i) {
		var key = uuid(); // one key per form: a retried save cannot post twice
		var status = h('p', { class: 'status', role: 'status' });
		var methods = h('select', { name: 'method', class: 'input' }, Object.keys(C.methods).map(function (m) {
			return h('option', { value: m }, C.methods[m]);
		}));
		var sections = h('select', { name: 'tds_section', class: 'input' }, C.sections.map(function (s) {
			return h('option', { value: s, selected: s === '194J' }, s);
		}));
		var form = h('form', { class: 'card form', novalidate: true },
			h('h2', null, T.record),
			field(T.amount, h('input', { name: 'amount', class: 'input', inputmode: 'decimal', required: true, value: (i.balance / 100).toFixed(2) })),
			field(T.date, h('input', { name: 'paid_on', class: 'input', type: 'date', value: today(), max: today() })),
			field(T.method, methods),
			field(T.reference, h('input', { name: 'reference', class: 'input', maxlength: 64, autocomplete: 'off' })),
			field(T.tds, h('input', { name: 'tds', class: 'input', inputmode: 'decimal', placeholder: '0' })),
			field(T.tds_section, sections),
			h('button', { class: 'btn primary', type: 'submit' }, T.save),
			status);
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var btn = form.querySelector('button[type=submit]');
			var body = {};
			new FormData(form).forEach(function (v, k) { body[k] = v; });
			btn.disabled = true;
			status.textContent = '';
			api('invoices/' + i.id + '/payments', { method: 'POST', body: body, headers: { 'Idempotency-Key': key } }).then(function () {
				status.textContent = T.saved;
				setTimeout(function () { invoice(i.id); }, 600);
			}, function (err) {
				btn.disabled = false;
				status.textContent = err.message;
			});
		});
		return form;
	}

	function site() {
		load(Promise.all([api('updates'), api('security'), api('backups')]), function (r) {
			var up = r[0], sec = r[1].checks, bk = r[2].backups;
			var upd = [];
			if (up.core) {
				upd.push(h('li', { class: 'row' }, fmt(T.core_update, up.core)));
			}
			up.plugins.concat(up.themes).forEach(function (u) {
				upd.push(h('li', { class: 'row' }, h('span', { class: 'main' }, u.slug || u.file), h('span', { class: 'end sub' }, u.new_version)));
			});
			var bstatus = h('p', { class: 'status', role: 'status' });
			var bbtn = h('button', {
				class: 'btn', onclick: function () {
					bbtn.disabled = true;
					api('backups', { method: 'POST' }).then(function () {
						bstatus.textContent = T.backup_done;
						setTimeout(site, 800);
					}, function (err) {
						bbtn.disabled = false;
						bstatus.textContent = err.message;
					});
				}
			}, T.backup_now);
			var warn = sec.filter(function (c) { return c.status !== 'pass'; });
			return h('section', null,
				h('h1', null, T.site),
				h('div', { class: 'card' }, h('h2', null, T.updates),
					upd.length ? h('ul', { class: 'list' }, upd) : h('p', { class: 'sub' }, T.no_updates),
					upd.length ? h('a', { class: 'btn ghost', href: C.admin + 'update-core.php', target: '_blank', rel: 'noopener' }, T.update_now) : null),
				h('div', { class: 'card' }, h('h2', null, T.backups),
					h('p', null, T.last_backup + ': ', h('strong', null, bk.length ? day(bk[0].time) : T.never)), bbtn, bstatus),
				h('div', { class: 'card' }, h('h2', null, T.security),
					warn.length ? h('ul', { class: 'list' }, warn.map(function (c) {
						return h('li', { class: 'row col' }, h('strong', null, c.label), h('span', { class: 'sub' }, c.detail));
					})) : h('p', { class: 'sub' }, T.all_good)));
		}, site);
	}

	function activity() {
		var list = h('ul', { class: 'list' });
		var more = h('button', { class: 'btn ghost', hidden: true }, T.more);
		var page = 1;
		function next() {
			api('activity', { params: { page: page, per_page: 30 } }).then(function (d) {
				d.items.forEach(function (a) {
					list.appendChild(h('li', { class: 'row col' },
						h('strong', null, a.action),
						h('span', { class: 'sub' }, a.details),
						h('span', { class: 'sub' }, new Date(a.created_at.replace(' ', 'T') + 'Z').toLocaleString(locale))));
				});
				if (!list.children.length) {
					list.appendChild(h('li', { class: 'empty' }, T.none));
				}
				more.hidden = list.children.length >= d.total;
			}, function (err) { list.appendChild(h('li', null, failed(err, next))); });
		}
		more.addEventListener('click', function () { page++; next(); });
		show(h('section', null, h('h1', null, T.activity), list, more));
		next();
	}

	/* ---------- Shell and routing ---------- */

	var tabs = [['#/', T.home, 'home'], ['#/invoices', T.invoices, 'invoices'], ['#/site', T.site, 'site'], ['#/activity', T.activity, 'activity']];
	var nav;

	function route() {
		var hash = location.hash || '#/';
		var m = hash.match(/^#\/invoices\/(\d+)$/);
		nav.querySelectorAll('a').forEach(function (a) {
			var on = a.getAttribute('href') === '#/' ? hash === '#/' : hash.indexOf(a.getAttribute('href')) === 0;
			a.setAttribute('aria-current', on ? 'page' : 'false');
		});
		if (m) {
			invoice(m[1]);
		} else if (hash === '#/invoices') {
			invoices();
		} else if (hash === '#/site') {
			site();
		} else if (hash === '#/activity') {
			activity();
		} else {
			home();
		}
	}

	var banner = h('div', { class: 'offline', role: 'status', hidden: navigator.onLine }, T.offline);
	main = h('main', { tabindex: '-1' });
	nav = h('nav', { class: 'tabs', 'aria-label': C.site }, tabs.map(function (t) {
		return h('a', { href: t[0], class: 'tab tab-' + t[2] }, h('span', { class: 'ico', 'aria-hidden': 'true' }), h('span', null, t[1]));
	}));
	root.replaceChildren(
		h('header', { class: 'top' },
			h('span', { class: 'site' }, C.site),
			h('button', { class: 'btn icon', 'aria-label': T.retry, title: T.retry, onclick: route }, '\u21bb')),
		banner, main, nav);

	window.addEventListener('online', function () { banner.hidden = true; });
	window.addEventListener('offline', function () { banner.hidden = false; });
	window.addEventListener('hashchange', route);
	route();

	if ('serviceWorker' in navigator) {
		navigator.serviceWorker.register(C.sw, { scope: new URL(C.home).pathname }).catch(function () {});
	}
}());
