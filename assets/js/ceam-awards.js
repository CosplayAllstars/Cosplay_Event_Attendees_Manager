/*
 * Award matrix search, filter and unsaved changes (0.83.0).
 *
 * Search and filtering only hide rows already on the page,
 * so they can never lose an unsaved tick. Changed fields are
 * highlighted and counted from the values the page loaded
 * with, so putting a field back clears it. Only this form
 * can make the page dirty, and saving it clears the warning.
 * On save, unchanged rows are disabled and the expected row
 * count is set to the changed rows, so only changed members
 * are submitted and a large matrix stays well inside PHP
 * input limits. The server checks everything again.
 */
(function () {
	'use strict';
	var form = document.querySelector('[data-ceam-awards-matrix]');
	if (!form) {
		return;
	}
	var search = document.getElementById('ceam-awards-matrix-search');
	var filter = document.getElementById('ceam-awards-matrix-filter');
	var showing = document.getElementById('ceam-awards-matrix-showing');
	var expected = document.getElementById('ceam-matrix-expected-rows');
	var counts = Array.prototype.slice.call(form.querySelectorAll('[data-ceam-matrix-unsaved]'));
	var rows = Array.prototype.slice.call(form.querySelectorAll('[data-ceam-matrix-row]')).map(function (row) {
		var fields = Array.prototype.slice.call(row.querySelectorAll('[data-ceam-matrix-field]')).map(function (input) {
			return {
				input: input,
				cell: input.closest('td'),
				initial: 'checkbox' === input.type ? input.checked : input.value
			};
		});
		return { row: row, fields: fields };
	});
	var saving = false;

	function fieldChanged(field) {
		return 'checkbox' === field.input.type ? field.input.checked !== field.initial : field.input.value !== field.initial;
	}
	function rowChanged(item) {
		return item.fields.some(fieldChanged);
	}
	function unsavedCount() {
		var total = 0;
		rows.forEach(function (item) {
			item.fields.forEach(function (field) {
				if (fieldChanged(field)) {
					total += 1;
				}
			});
		});
		return total;
	}
	function updateChanged() {
		rows.forEach(function (item) {
			item.fields.forEach(function (field) {
				if (field.cell) {
					field.cell.classList.toggle('ceam-awards-matrix-changed', fieldChanged(field));
				}
			});
		});
		var total = unsavedCount();
		counts.forEach(function (count) {
			count.textContent = String(total);
		});
	}
	function updateFilter() {
		var text = search ? search.value.trim().toLowerCase() : '';
		var choice = filter ? filter.value : 'all';
		var visible = 0;
		rows.forEach(function (item) {
			var matchesSearch = !text || -1 !== (item.row.getAttribute('data-ceam-search') || '').toLowerCase().indexOf(text);
			var hasAwards = '1' === item.row.getAttribute('data-ceam-has-awards');
			var matchesFilter = 'all' === choice || ('with' === choice && hasAwards) || ('no' === choice && !hasAwards);
			item.row.hidden = !(matchesSearch && matchesFilter);
			if (!item.row.hidden) {
				visible += 1;
			}
		});
		if (showing) {
			showing.textContent = String(visible);
		}
	}

	form.addEventListener('input', updateChanged);
	form.addEventListener('change', updateChanged);
	if (search) {
		search.addEventListener('input', updateFilter);
	}
	if (filter) {
		filter.addEventListener('change', updateFilter);
	}
	form.addEventListener('submit', function () {
		var changed = 0;
		rows.forEach(function (item) {
			if (rowChanged(item)) {
				changed += 1;
				return;
			}
			Array.prototype.slice.call(item.row.querySelectorAll('input')).forEach(function (input) {
				input.disabled = true;
			});
		});
		if (expected) {
			expected.value = String(changed);
		}
		saving = true;
	});
	window.addEventListener('pageshow', function () {
		// A back button restore can keep the rows a submit
		// disabled. Put the whole matrix back in use.
		saving = false;
		rows.forEach(function (item) {
			Array.prototype.slice.call(item.row.querySelectorAll('input')).forEach(function (input) {
				input.disabled = false;
			});
		});
		if (expected) {
			expected.value = String(rows.length);
		}
		updateChanged();
	});
	window.addEventListener('beforeunload', function (event) {
		if (saving || !unsavedCount()) {
			return;
		}
		event.preventDefault();
		event.returnValue = '';
	});
	updateChanged();
	updateFilter();
})();
