(function () {
	'use strict';
	if (typeof window.eositeWcspData === 'undefined') {
		return;
	}
	var cfg = window.eositeWcspData;
	var toastEl = document.getElementById('eosite-wcsp-toast');

	function showToast(msg) {
		if (!toastEl) {
			return;
		}
		toastEl.textContent = msg;
		toastEl.classList.add('is-visible');
		window.clearTimeout(toastEl._t);
		toastEl._t = window.setTimeout(function () {
			toastEl.classList.remove('is-visible');
		}, 2800);
	}

	function api(endpoint, payload) {
		return window.fetch(cfg.restUrl + endpoint, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify(payload || {})
		}).then(function (r) {
			if (!r.ok) {
				throw new Error('HTTP ' + r.status);
			}
			return r.json();
		});
	}

	function pillClass(status) {
		if (status === 'pass') {
			return 'eosite-wcsp-pill is-good';
		}
		if (status === 'fail') {
			return 'eosite-wcsp-pill is-crit';
		}
		return 'eosite-wcsp-pill is-warn';
	}

	function renderChecks(run) {
		var tbody = document.getElementById('eosite-wcsp-checks-body');
		if (!tbody || !run || !Array.isArray(run.checks)) {
			return;
		}
		while (tbody.firstChild) {
			tbody.removeChild(tbody.firstChild);
		}
		run.checks.forEach(function (chk) {
			var tr = document.createElement('tr');
			var c1 = document.createElement('td');
			var st = document.createElement('strong');
			st.textContent = String(chk.label || '');
			c1.appendChild(st);

			var c2 = document.createElement('td');
			var cd = document.createElement('code');
			cd.textContent = String(chk.url || '');
			c2.appendChild(cd);

			var c3 = document.createElement('td');
			c3.textContent = chk.latency_ms ? String(chk.latency_ms) + ' ms' : '—';

			var c4 = document.createElement('td');
			var pl = document.createElement('span');
			pl.className = pillClass(chk.status);
			pl.textContent = String(chk.status || '').toUpperCase();
			c4.appendChild(pl);

			var c5 = document.createElement('td');
			c5.textContent = String(chk.message || '');

			tr.appendChild(c1);
			tr.appendChild(c2);
			tr.appendChild(c3);
			tr.appendChild(c4);
			tr.appendChild(c5);
			tbody.appendChild(tr);
		});

		var elScore = document.getElementById('eosite-wcsp-kpi-score');
		if (elScore) {
			elScore.textContent = '';
			elScore.appendChild(document.createTextNode(String(run.score)));
			var sp = document.createElement('span');
			sp.textContent = '/100';
			elScore.appendChild(sp);
		}
		var elLat = document.getElementById('eosite-wcsp-kpi-latency');
		if (elLat) {
			elLat.textContent = '';
			elLat.appendChild(document.createTextNode(String(run.avg_latency)));
			var spL = document.createElement('span');
			spL.textContent = 'ms';
			elLat.appendChild(spL);
		}
	}

	document.querySelectorAll('.eosite-wcsp-tab').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var tab = btn.getAttribute('data-tab');
			document.querySelectorAll('.eosite-wcsp-tab').forEach(function (b) {
				b.classList.toggle('is-active', b === btn);
				b.setAttribute('aria-selected', b === btn ? 'true' : 'false');
			});
			document.querySelectorAll('.eosite-wcsp-tab-pane').forEach(function (p) {
				p.classList.toggle('is-active', p.getAttribute('data-pane') === tab);
			});
		});
	});

	var runBtn = document.getElementById('eosite-wcsp-run-btn');
	if (runBtn) {
		runBtn.addEventListener('click', function () {
			showToast(cfg.i18n.running);
			api('run', { dispatch_alerts: false }).then(function (res) {
				renderChecks(res.run);
				showToast(cfg.i18n.done);
			}).catch(function () {
				showToast(cfg.i18n.error);
			});
		});
	}

	var saveBtn = document.getElementById('eosite-wcsp-save-btn');
	if (saveBtn) {
		saveBtn.addEventListener('click', function () {
			var sched = document.getElementById('eosite-wcsp-schedule');
			var lat = document.getElementById('eosite-wcsp-latency-warn');
			var maxF = document.getElementById('eosite-wcsp-max-failed');
			var email = document.getElementById('eosite-wcsp-email');
			var hook = document.getElementById('eosite-wcsp-webhook');
			var deg = document.getElementById('eosite-wcsp-alert-degraded');

			api('settings', {
				probe_schedule: sched ? sched.value : 'daily',
				latency_warn_ms: lat ? parseInt(lat.value, 10) : 2500,
				max_failed_actions: maxF ? parseInt(maxF.value, 10) : 25,
				alert_email: email ? email.value.trim() : '',
				alert_webhook_url: hook ? hook.value.trim() : '',
				alert_on_degraded: deg ? !!deg.checked : true
			}).then(function () {
				showToast(cfg.i18n.saved);
			}).catch(function () {
				showToast(cfg.i18n.error);
			});
		});
	}

	var testBtn = document.getElementById('eosite-wcsp-test-alert-btn');
	if (testBtn) {
		testBtn.addEventListener('click', function () {
			api('test-alert', {}).then(function (res) {
				showToast(String(res.message || cfg.i18n.alertSent));
			}).catch(function () {
				showToast(cfg.i18n.error);
			});
		});
	}
})();
