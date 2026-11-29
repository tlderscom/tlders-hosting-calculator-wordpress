/* TLDers Hosting Calculator: recalculates as the visitor types (debounced), via the REST endpoint. */
(function (T) {
	'use strict';
	var t = (window.TLDersCalc || { i18n: {} }).i18n;
	var esc = T.esc;

	function stat(label, value) {
		return value == null || value === '' ? '' : '<div class="tlders-calc__stat"><span>' + esc(label) + '</span><b>' + esc(value) + '</b></div>';
	}

	function render(r) {
		var html = '<div class="tlders-calc__plan"><span>' + esc(t.we) + '</span><strong>' + esc(r.plan_label) + '</strong><em>' + esc(t.price) + ': ' + esc(r.price_label) + '</em></div>';
		html += '<div class="tlders-calc__stats">' +
			stat(t.views, r.pageviews.toLocaleString()) +
			stat(t.bandwidth, r.bandwidth_label) +
			stat(t.storage, r.storage + ' GB') +
			stat(t.peak, r.peak.toLocaleString()) +
			stat(t.ram, r.ram ? r.ram + ' GB' : '') +
			stat(t.cpu, r.vcpu) + '</div>';
		if (r.reasons.length) html += '<ul class="tlders-calc__why"><li>' + r.reasons.map(esc).join('</li><li>') + '</li></ul>';
		if (r.providers.length) {
			html += '<h3 class="tlders-calc__match">' + esc(t.matches) + '</h3><ul class="tlders-calc__hosts">' + r.providers.map(function (p) {
				return '<li><a href="' + esc(p.url) + '">' + esc(p.name) + '</a>' + (p.price ? ' <small>' + esc(t.from) + ' ' + esc(p.price) + '</small>' : '') +
					(p.visit ? ' <a class="tlders-btn" href="' + esc(p.visit) + '" target="_blank" rel="' + (p.aff ? 'sponsored nofollow noopener' : 'noopener') + '">' + esc(t.visit) + '</a>' : '') + '</li>';
			}).join('') + '</ul>';
		}
		return html;
	}

	document.querySelectorAll('.tlders-calc').forEach(function (root) {
		var form = root.querySelector('form');
		var out = root.querySelector('.tlders-calc__out');
		var timer, seq = 0;

		function run() {
			var mine = ++seq;
			out.setAttribute('aria-busy', 'true');
			T.api('hosting-calculator', Object.fromEntries(new FormData(form)))
				.then(function (r) {
					if (mine !== seq) return;
					out.innerHTML = render(r);
					/* For TLDers Pro (email results, report). */
					root.dispatchEvent(new CustomEvent('tlders:calc', { bubbles: true, detail: { result: r, inputs: Object.fromEntries(new FormData(form)) } }));
				})
				.catch(function (e) { if (mine === seq) out.innerHTML = '<p class="tlders-error" role="alert">' + esc(e.message) + '</p>'; })
				.finally(function () { if (mine === seq) out.removeAttribute('aria-busy'); });
		}
		form.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 300); });
		if (form.type.tagName === 'SELECT') form.type.addEventListener('change', function () {
			var mb = form.type.options[form.type.selectedIndex].getAttribute('data-mb');
			if (mb) form.page_mb.value = mb; // Sensible default page size per site type.
		});
		form.addEventListener('submit', function (e) { e.preventDefault(); run(); });
		run();
	});
})(window.TLDers);
