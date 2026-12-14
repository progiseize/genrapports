/* Copyright (C) 2026 ProgiSeize <contact@progiseize.fr>
 *
 * This program and files/directory inner it is free software: you can
 * redistribute it and/or modify it under the terms of the
 * GNU Affero General Public License (AGPL) as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU AGPL for more details.
 *
 * You should have received a copy of the GNU AGPL
 * along with this program.  If not, see <https://www.gnu.org/licenses/agpl-3.0.html>.
 */

/* Page des rapports : paramètres, dépliage des groupes, recherche et lignes à zéro. Tout se passe dans la page, rien n'est envoyé au serveur. */
(function () {
	'use strict';

	var STORAGE_KEY = 'genrapports_hidezero';

	function init() {
		var form = document.getElementById('gr-form');
		if (form) {
			// Changer de rapport ou de détail affiche tout de suite le rapport
			form.addEventListener('change', function (e) {
				if (e.target.classList.contains('gr-autosubmit') && form.reportValidity()) {
					form.submit();
				}
			});
			// Raccourcis de période
			form.querySelectorAll('.gr-quick button').forEach(function (button) {
				button.addEventListener('click', function () {
					document.getElementById('gr-start').value = button.dataset.start;
					document.getElementById('gr-end').value = button.dataset.end;
					form.submit();
				});
			});
		}

		var table = document.getElementById('gr-table');
		if (!table) {
			return;
		}
		var groups = [];
		var byCode = {};
		table.querySelectorAll('tbody tr').forEach(function (tr) {
			if (tr.dataset.code !== undefined) {
				var group = { row: tr, accounts: [], open: false, section: null };
				groups.push(group);
				byCode[tr.dataset.code] = group;
			} else if (tr.dataset.parent !== undefined && byCode[tr.dataset.parent]) {
				byCode[tr.dataset.parent].accounts.push(tr);
			}
		});
		var sections = table.querySelectorAll('tr.gr-section');
		var nomatch = table.querySelector('tr.gr-nomatch');
		var filter = document.getElementById('gr-filter');
		var hidezero = document.getElementById('gr-hidezero');

		try {
			if (window.localStorage.getItem(STORAGE_KEY) === '0') {
				hidezero.checked = false;
			}
		} catch (err) {
			// Stockage local indisponible : on garde la valeur par défaut
		}

		// Section (Actif / Passif) de chaque groupe
		var current = null;
		table.querySelectorAll('tbody tr').forEach(function (tr) {
			if (tr.classList.contains('gr-section')) {
				current = tr;
			} else if (tr.dataset.code !== undefined) {
				byCode[tr.dataset.code].section = current;
			}
		});

		function apply() {
			var text = filter.value.trim().toLowerCase();
			var shown = 0;
			var visibleSections = [];
			groups.forEach(function (group) {
				var rowMatch = !text || group.row.dataset.search.indexOf(text) !== -1;
				var accountMatches = text ? group.accounts.filter(function (tr) {
					return tr.dataset.search.indexOf(text) !== -1;
				}) : [];
				var visible;
				if (text) {
					visible = rowMatch || accountMatches.length > 0;
				} else {
					visible = !(hidezero.checked && group.row.classList.contains('is-zero'));
				}
				var open = visible && group.accounts.length > 0 && (group.open || accountMatches.length > 0);
				group.row.hidden = !visible;
				group.row.classList.toggle('is-open', open);
				var button = group.row.querySelector('.gr-fold');
				if (button) {
					button.setAttribute('aria-expanded', open ? 'true' : 'false');
				}
				group.accounts.forEach(function (tr) {
					tr.hidden = !open || (text !== '' && !rowMatch && accountMatches.indexOf(tr) === -1);
				});
				if (visible) {
					shown++;
					if (group.section && visibleSections.indexOf(group.section) === -1) {
						visibleSections.push(group.section);
					}
				}
			});
			sections.forEach(function (tr) {
				tr.hidden = visibleSections.indexOf(tr) === -1;
			});
			if (nomatch) {
				nomatch.hidden = shown > 0;
			}
		}

		table.addEventListener('click', function (e) {
			var tr = e.target.closest('tr.has-acc');
			if (!tr || !byCode[tr.dataset.code]) {
				return;
			}
			var group = byCode[tr.dataset.code];
			group.open = !tr.classList.contains('is-open');
			apply();
		});

		document.querySelectorAll('.gr-tools [data-fold]').forEach(function (button) {
			button.addEventListener('click', function () {
				var open = button.dataset.fold === 'open';
				groups.forEach(function (group) {
					group.open = open && group.accounts.length > 0;
				});
				apply();
			});
		});

		hidezero.addEventListener('change', function () {
			try {
				window.localStorage.setItem(STORAGE_KEY, hidezero.checked ? '1' : '0');
			} catch (err) {
				// Stockage local indisponible
			}
			apply();
		});
		filter.addEventListener('input', apply);

		apply();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
